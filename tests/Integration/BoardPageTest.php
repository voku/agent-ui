<?php

declare(strict_types=1);

namespace voku\AgentUi\Tests\Integration;

use DateTimeImmutable;
use DOMDocument;
use DOMElement;
use DOMXPath;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use voku\AgentLoop\Workflow\HostFrontDoorApplication;
use voku\AgentLoop\Workflow\TaskContract;
use voku\AgentLoop\Workflow\TaskContractStore;
use voku\AgentLoopRunner\Runtime\AttemptStatus;
use voku\AgentUi\Application\Application;
use voku\AgentUi\Feature\Board\BoardAction;
use voku\AgentUi\Feature\HumanDecision\DecisionPanel;
use voku\AgentUi\Http\Request;
use voku\AgentUi\Integration\AgentKanban\BoardProjectionGateway;
use voku\AgentUi\Integration\AgentKanban\CardMutationGateway;
use voku\AgentUi\Integration\AgentLoop\HumanDecisionGateway;
use voku\AgentUi\Integration\AgentLoop\WorkflowCoordinationGateway;
use voku\AgentUi\Integration\AgentLoopRunner\RunnerGatewayInterface;
use voku\AgentUi\Integration\AgentLoopRunner\RunnerSnapshot;
use voku\AgentUi\Security\CsrfTokenManager;
use voku\AgentUi\View\TemplateRenderer;

/**
 * The start page: what waits on a human with its form, above agent-kanban's cards
 * and what agent-loop says about each of them.
 */
final class BoardPageTest extends TestCase
{
    private string $root;
    private Application $app;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/agent-ui-board-' . bin2hex(random_bytes(6));
        if (!mkdir($this->root . '/.agent-loop/todo/cards', 0o775, true)) {
            throw new RuntimeException('Unable to create board fixture root.');
        }
        file_put_contents($this->root . '/.agent-loop/todo/board.md', "# Board Metadata\n\n- **Project prefix:** APP\n");
        $this->app = new Application($this->root, dirname(__DIR__, 2) . '/templates');

        $this->createCard('APP-1', 'Build login system');
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->root);
    }

    public function testTheStartPageIsTheBoardWithWhatAgentLoopSaysAboutEachCard(): void
    {
        $this->page(); // shows the notice about the card setUp() created
        $body = $this->page();

        self::assertSame($body, $this->page('/board'), 'the old address shows the same page');
        self::assertStringContainsString('<a class="card__title" href="/task/APP-1">Build login system</a>', $body);
        self::assertMatchesRegularExpression('#<a class="pill pill--[a-z]+" href="/\?decide=APP-1\#selected" title="agent-loop workflow plan APP-1 [^"]*">Agent can continue</a>#', $body);
        self::assertStringNotContainsString('id="needs-you"', $body, 'nothing waits on a human');
        self::assertStringNotContainsString('data-tasks-without-card', $body);
    }

    public function testEveryCardIsShown(): void
    {
        for ($i = 2; $i <= 15; $i++) {
            $this->createCard('APP-' . $i, 'Card ' . $i);
        }

        self::assertSame(15, substr_count($this->page(), 'data-board-card="APP-'));
    }

    /** RouterTest reads the addresses written out in the templates; the navigation builds its own. */
    public function testEveryLinkReachedFromTheBoardOpensAPage(): void
    {
        $this->contract('APP-1');
        $linkedFrom = ['/' => 'the start page'];
        for ($open = ['/']; $open !== [];) {
            $path = array_shift($open);
            $response = $this->app->handle(new Request('GET', $path));
            // 503 is a page too: /knowledge/dream says that this project has no Learning yet.
            self::assertContains($response->status, [200, 503], $path . ', linked from ' . $linkedFrom[$path]);
            preg_match_all('~href="(/[^"?\#]*)~', $response->body, $links);
            foreach (array_diff(array_unique($links[1]), array_keys($linkedFrom)) as $link) {
                $linkedFrom[$link] = $path;
                $open[] = $link;
            }
        }

        foreach (['/knowledge', '/setup', '/task/APP-1/progress', '/task/APP-1/edit'] as $reached) {
            self::assertArrayHasKey($reached, $linkedFrom);
        }
    }

    public function testTheOpenDecisionStandsAboveTheLanesWithItsForm(): void
    {
        $this->createCard('APP-2', 'Second decision');
        $contract = $this->contract('APP-1');
        $this->contract('APP-2');

        $body = $this->page();
        self::assertStringContainsString('Needs you <span class="inbox__count">2</span>', $body);
        self::assertLessThan((int) strpos($body, 'class="lanes"'), (int) strpos($body, 'action="/task/APP-1/approve"'));
        self::assertStringContainsString('name="contract_sha256" value="' . $contract->contentSha256() . '"', $body);
        self::assertStringNotContainsString('action="/task/APP-2/approve"', $body, 'one decision is open at a time');

        $second = $this->page(query: ['decide' => 'APP-2']);
        self::assertStringContainsString('action="/task/APP-2/approve"', $second);
        self::assertStringNotContainsString('action="/task/APP-1/approve"', $second);
    }

    public function testABriefNeverStandsAboveTheFormOfALaterRevision(): void
    {
        $this->contract('APP-1');
        $entry = (new WorkflowCoordinationGateway($this->root))->coordination(new DateTimeImmutable())->groups['human_decision'][0];
        $panel = new DecisionPanel(new HumanDecisionGateway($this->root), new CsrfTokenManager(), new TemplateRenderer(dirname(__DIR__, 2) . '/templates'));
        $question = 'Approve Contract APP-1 revision 1?';
        self::assertStringContainsString($question, (string) $panel->html('APP-1', $entry['decision_card'], '/'));

        (new TaskContractStore($this->root))->reviseKeeping('APP-1', 'Another goal.', ['src'], ['composer ci'], 'planner');
        $revised = (string) $panel->html('APP-1', $entry['decision_card'], '/');
        self::assertStringNotContainsString($question, $revised, 'the brief was read before the revision');
        self::assertStringContainsString('name="revision" value="2"', $revised);
        self::assertStringContainsString('<details data-progress-contract-terms open', $revised, 'the terms of the new revision show instead');
    }

    public function testApprovingOnTheBoardReturnsToTheBoardAndClosesTheDecision(): void
    {
        $this->contract('APP-1');

        $filtered = $this->page(query: ['q' => 'login system', 'show' => BoardAction::FILTER_NEEDS_YOU]);
        self::assertSame('/?q=login+system&show=needs_you', $this->submit($filtered, '/task/APP-1/approve'));
        self::assertSame(TaskContract::APPROVED, (new TaskContractStore($this->root))->load('APP-1')->status);
        self::assertStringNotContainsString('id="needs-you"', $this->page());
    }

    public function testATaskWithoutACardIsShownAndItsDecisionCanBeRecorded(): void
    {
        // agent-loop's ids need not be card ids: most tasks without a card have one of this kind.
        $this->contract('GH-7-DOCS');

        $body = $this->page();
        self::assertStringContainsString('Approve Contract GH-7-DOCS revision 1?', $body);
        self::assertStringNotContainsString('href="/task/', substr($body, 0, (int) strpos($body, 'class="lanes"')), 'there is no task page without a card');

        $this->submit($body, '/task/GH-7-DOCS/approve');
        self::assertSame(TaskContract::APPROVED, (new TaskContractStore($this->root))->load('GH-7-DOCS')->status);
        $body = $this->page();
        self::assertStringNotContainsString('id="needs-you"', $body);
        self::assertStringContainsString('data-tasks-without-card', $body);
        self::assertStringContainsString('<strong>GH-7-DOCS</strong>', $body);
    }

    public function testADecisionReachesTheExactTaskItWasShownFor(): void
    {
        $this->contract('APP-1');
        $this->contract('app-1');

        $this->submit($this->page(query: ['decide' => 'app-1']), '/task/app-1/reject', ['reason' => 'Not this one.', 'kind' => 'rejection']);

        $contracts = new TaskContractStore($this->root);
        self::assertSame(TaskContract::REJECTED, $contracts->load('app-1')->status);
        self::assertSame(TaskContract::CANDIDATE, $contracts->load('APP-1')->status);
    }

    public function testARejectedContractWithoutACardShowsTheOwnersCommands(): void
    {
        $this->contract('GH-7');
        $this->submit($this->page(), '/task/GH-7/reject', ['reason' => 'Wrong approach.', 'kind' => 'rejection']);

        $body = $this->page();
        self::assertStringContainsString('This page has no form for this decision.', $body);
        self::assertStringContainsString('agent-loop workflow plan GH-7', $body);
        self::assertStringNotContainsString('href="/task/GH-7', $body);
    }

    /**
     * agent-loop leaves both decisions to the agent, so they never wait on a human. It still lets a human record
     * them, and the state of the card opens them.
     */
    public function testAReviewCanBeAcknowledgedAndLearningRecordedFromTheCard(): void
    {
        $git = 'cd ' . escapeshellarg($this->root) . ' && git ';
        mkdir($this->root . '/src');
        file_put_contents($this->root . '/src/Greeter.php', "<?php\n");
        copy(dirname(__DIR__, 2) . '/composer.json', $this->root . '/composer.json');
        shell_exec($git . 'init -q . 2>&1 && ' . $git . 'config user.email t@example.test && ' . $git . 'config user.name t && ' . $git . 'add -A && ' . $git . 'commit -q -m base');
        $contracts = new TaskContractStore($this->root);
        $contracts->create('APP-1', 'Greet.', ['src/Greeter.php'], [], ['php -l src/Greeter.php'], 'planner', trim((string) shell_exec($git . 'rev-parse HEAD')));
        $contracts->approve('APP-1', 'maintainer', 1);
        $this->frontDoor('enter');
        file_put_contents($this->root . '/src/Greeter.php', "<?php\necho 'hello';\n");
        $this->frontDoor('finish');

        self::assertStringNotContainsString('id="needs-you"', $this->page());
        $this->submit($this->open('APP-1'), '/task/APP-1/review-ack');
        $this->frontDoor('finish');
        self::assertSame('/', $this->submit($this->open('APP-1'), '/task/APP-1/learning', ['reason' => 'Nothing to keep.']));

        $body = $this->open('APP-1');
        self::assertStringContainsString('data-no-decision', $body);
        self::assertStringNotContainsString('action="/task/APP-1/', $this->selected($body));
    }

    public function testAnAnsweredOrUnknownTaskNeverOpensTheDecisionOfAnother(): void
    {
        $this->contract('APP-1');

        $body = $this->page(query: ['decide' => 'APP-99']);
        self::assertStringContainsString('agent-loop has no decision to record for this task now.', $this->selected($body));
        self::assertStringNotContainsString('action="/task/APP-1/approve"', $body);
        self::assertStringContainsString('Needs you <span class="inbox__count">1</span>', $body);
    }

    public function testABoardThatCannotBeReadSaysWhyInsteadOfFailing(): void
    {
        $this->contract('GH-7');
        symlink($this->root . '/.agent-loop/todo/board.md', $this->root . '/.agent-loop/todo/cards/link.md');

        $body = $this->page();
        self::assertStringContainsString('must not contain symbolic links', $body);
        self::assertStringNotContainsString('class="lanes"', $body);
    }

    public function testAProjectWithoutABoardStillShowsItsDecisions(): void
    {
        unlink($this->root . '/.agent-loop/todo/cards/APP-1.md');
        unlink($this->root . '/.agent-loop/todo/board.md');
        $this->contract('GH-7');

        $body = $this->page();
        self::assertStringContainsString('data-board-missing', $body);
        self::assertStringContainsString('Could not determine the project prefix', $body, 'agent-kanban says what is missing');
        self::assertStringContainsString('<code>vendor/bin/agent-loop setup scaffold --prefix=&lt;PROJECT&gt;</code>', $body, 'the page names the command that creates a board');
        self::assertStringContainsString('<code>vendor/bin/agent-loop setup paths</code>', $body, 'and the one that shows where a board is looked for');
        self::assertStringContainsString('action="/task/GH-7/approve"', $body);
        self::assertStringNotContainsString('class="lanes"', $body);
    }

    public function testTheFiltersNarrowTheCards(): void
    {
        $this->createCard('APP-2', 'Blocked database migration', 'BLOCKED', 'blocked');
        $this->createCard('APP-3', 'Approve me');
        $this->contract('APP-3');

        self::assertSame(['APP-1'], $this->shownCards(['q' => 'LOGIN']));
        self::assertSame(['APP-2'], $this->shownCards(['show' => BoardAction::FILTER_BLOCKED]));
        self::assertSame(['APP-3'], $this->shownCards(['show' => BoardAction::FILTER_NEEDS_YOU]));
        self::assertCount(3, $this->shownCards(['show' => 'unknown']));
        self::assertStringContainsString('No card matches.', $this->page(query: ['q' => 'nothing like this']));
    }

    public function testRunnerObservationsDecideWhatIsRunningOrBlocked(): void
    {
        $page = function (AttemptStatus $status, string $filter): string {
            $runner = $this->createStub(RunnerGatewayInterface::class);
            $runner->method('isInstalled')->willReturn(true);
            $runner->method('observe')->willReturn(new RunnerSnapshot(
                installed: true,
                diagnostic: null,
                profile: 'standard',
                currentStageId: 'build',
                currentAttempt: 1,
                attentionId: null,
                complete: false,
                hostId: 'codex',
                observationStatus: $status->value,
                observationStageId: 'build',
                observationAttempt: 1,
                allowRun: false,
                allowResume: true,
                allowCancel: true,
            ));
            return $this->board(new WorkflowCoordinationGateway($this->root), $runner)(new Request('GET', '/', query: ['show' => $filter]))->body;
        };

        self::assertStringContainsString('Build login system', $page(AttemptStatus::ProcessStarted, BoardAction::FILTER_RUNNING));
        self::assertStringNotContainsString('Build login system', $page(AttemptStatus::ProcessStarted, BoardAction::FILTER_BLOCKED));
        self::assertStringContainsString('Build login system', $page(AttemptStatus::Failed, BoardAction::FILTER_BLOCKED));
        self::assertStringNotContainsString('Build login system', $page(AttemptStatus::Failed, BoardAction::FILTER_RUNNING));
    }

    public function testEmptyBoardHintLetsTheBoardOwnerChooseTheCardId(): void
    {
        // A fixed <PREFIX>-1 is refused once that ID was ever used, even by an archived card.
        $root = $this->root . '/empty';
        if (!mkdir($root . '/.agent-loop/todo/cards', 0o775, true)) {
            throw new RuntimeException('Unable to create empty board fixture root.');
        }
        file_put_contents($root . '/.agent-loop/todo/board.md', "# Board Metadata\n\n- **Project prefix:** APP\n");
        $app = new Application($root, dirname(__DIR__, 2) . '/templates');

        $response = $app->handle(new Request('GET', '/'));
        self::assertSame(200, $response->status);
        self::assertStringContainsString('board card create --generate-id --title=', $response->body);
        self::assertStringNotContainsString('APP-1 --title=', $response->body);
    }

    public function testBoardWithOnlyArchivedCardsSaysSoInsteadOfNoCardsYet(): void
    {
        $root = $this->root . '/archived-only';
        if (!mkdir($root . '/.agent-loop/todo/cards', 0o775, true) || !mkdir($root . '/.agent-loop/todo/archive', 0o775, true)) {
            throw new RuntimeException('Unable to create archived-only board fixture root.');
        }
        file_put_contents($root . '/.agent-loop/todo/board.md', "# Board Metadata\n\n- **Project prefix:** ARC\n");
        file_put_contents($root . '/.agent-loop/todo/kanban.config.json', json_encode([
            'projectPrefix' => 'ARC',
            'cardDirectory' => 'todo/cards',
            'archiveDirectory' => 'todo/archive',
        ], JSON_THROW_ON_ERROR));
        file_put_contents($root . '/.agent-loop/todo/archive/ARC-1.md', "# ARC-1: Shipped\n\n- **Lane:** BACKLOG\n- **Status:** done\n");
        file_put_contents($root . '/.agent-loop/todo/archive/ARC-2.md', "# ARC-2: Shipped too\n\n- **Lane:** BACKLOG\n- **Status:** done\n");
        $app = new Application($root, dirname(__DIR__, 2) . '/templates');

        $response = $app->handle(new Request('GET', '/'));
        self::assertSame(200, $response->status);
        self::assertStringContainsString('This board has no active cards. Archived: 2.', $response->body);
        self::assertStringNotContainsString('no cards yet', $response->body);
        self::assertSame(2, (new BoardProjectionGateway($root))->board()->archivedCount);

        // A German project reads the same state in German.
        file_put_contents($root . '/.agent-loop/init.json', json_encode(['prompting' => ['language' => 'de']], JSON_THROW_ON_ERROR));
        $app = new Application($root, dirname(__DIR__, 2) . '/templates');
        self::assertStringContainsString('Dieses Board hat keine aktiven Karten. Archiviert: 2.', $app->handle(new Request('GET', '/'))->body);
        unlink($root . '/.agent-loop/init.json');

        // A board with active cards never shows the count, so the archive is not read for it.
        file_put_contents($root . '/.agent-loop/todo/cards/ARC-3.md', "# ARC-3: Live\n\n- **Lane:** BACKLOG\n- **Status:** todo\n");
        self::assertSame(0, (new BoardProjectionGateway($root))->board()->archivedCount);
    }

    public function testEmptyNamedBoardHintTargetsThatBoard(): void
    {
        $root = $this->root . '/named';
        if (!mkdir($root . '/.agent-loop/todo/jira', 0o775, true) || !mkdir($root . '/.agent-loop/todo/followups', 0o775, true)) {
            throw new RuntimeException('Unable to create multi-board fixture root.');
        }
        file_put_contents($root . '/.agent-loop/todo/kanban.config.json', json_encode([
            'defaultBoard' => 'jira',
            'boards' => [
                ['id' => 'jira', 'title' => 'Jira Tasks', 'projectPrefix' => 'JIRA', 'cardDirectory' => 'todo/jira'],
                ['id' => 'followups', 'title' => 'Followups', 'projectPrefix' => 'FOL', 'cardDirectory' => 'todo/followups'],
            ],
        ], JSON_THROW_ON_ERROR));
        $app = new Application($root, dirname(__DIR__, 2) . '/templates');

        $followups = $app->handle(new Request('GET', '/', query: ['board' => 'followups']));
        self::assertSame(200, $followups->status);
        self::assertStringContainsString('board card create --board=&#039;followups&#039; --generate-id --title=', $followups->body);

        // A decision taken on this board comes back to it.
        (new TaskContractStore($root))->create('FOL-1', 'A goal.', ['src'], [], ['composer ci'], 'planner');
        $followups = $app->handle(new Request('GET', '/', query: ['board' => 'followups']));
        self::assertStringContainsString('name="return_to" value="/?board=followups"', $followups->body);

        // With several boards the hint names the board even when it is the default one.
        $home = $app->handle(new Request('GET', '/'));
        self::assertSame(200, $home->status);
        self::assertStringContainsString('board card create --board=&#039;jira&#039; --generate-id --title=', $home->body);
    }

    public function testAnUnreadableContractIsReportedInsteadOfHidden(): void
    {
        $contractPath = (new TaskContractStore($this->root))->path('APP-1');
        self::assertTrue(is_dir(dirname($contractPath)) || mkdir(dirname($contractPath), 0o775, true));
        self::assertNotFalse(file_put_contents($contractPath, '{broken JSON'));

        $body = $this->page();
        self::assertStringContainsString('Build login system', $body);
        self::assertStringContainsString('Invalid Contract JSON', $body, 'the card says what agent-loop could not read');
        $selected = $this->selected($this->open('APP-1'));
        self::assertStringContainsString('Invalid Contract JSON', $selected);
        self::assertStringNotContainsString('no decision to record', $selected, 'an unreadable task is no proof that nothing waits');
    }

    public function testAViewOfAnotherSchemaIsNamedAndTheCardsStay(): void
    {
        $gateway = new WorkflowCoordinationGateway($this->root, static fn(): array => ['schema_version' => '2.0', 'groups' => []]);
        $response = $this->board($gateway)(new Request('GET', '/'));

        self::assertSame(200, $response->status);
        self::assertStringContainsString('schema 2.0 is not supported', $response->body);
        self::assertStringContainsString('Build login system', $response->body);
    }

    private function board(WorkflowCoordinationGateway $coordination, ?RunnerGatewayInterface $runner = null): BoardAction
    {
        $templates = new TemplateRenderer(dirname(__DIR__, 2) . '/templates');
        $csrf = new CsrfTokenManager();

        return new BoardAction(
            new BoardProjectionGateway($this->root),
            new CardMutationGateway($this->root),
            $coordination,
            new DecisionPanel(new HumanDecisionGateway($this->root), $csrf, $templates),
            $csrf,
            $templates,
            $runner,
        );
    }

    /**
     * @param array<string, string> $query
     * @return list<string>
     */
    private function shownCards(array $query): array
    {
        preg_match_all('/data-board-card="([^"]+)"/', $this->page(query: $query), $cards);

        return $cards[1];
    }

    /** @param array<string, string> $query */
    private function page(string $path = '/', array $query = []): string
    {
        $response = $this->app->handle(new Request('GET', $path, query: $query));
        self::assertSame(200, $response->status, strip_tags($response->body));

        return $response->body;
    }

    private function createCard(string $id, string $title, string $lane = 'BACKLOG', string $status = 'todo'): void
    {
        $response = $this->app->handle(new Request('POST', '/board/new', body: [
            '_csrf' => (new CsrfTokenManager())->token(),
            'card_id' => $id,
            'title' => $title,
            'lane' => $lane,
            'status' => $status,
        ]));
        self::assertSame(303, $response->status, strip_tags($response->body));
    }

    private function contract(string $taskId): TaskContract
    {
        $contracts = new TaskContractStore($this->root);
        $contracts->create($taskId, 'A goal for ' . $taskId . '.', ['src'], [], ['composer ci'], 'planner');

        return $contracts->load($taskId);
    }

    private function open(string $taskId): string
    {
        return $this->page(query: ['decide' => $taskId]);
    }

    private function selected(string $body): string
    {
        return preg_match('#<section class="inbox" id="selected".*?</section>\s*(?=<section|<form|<details|<div)#s', $body, $section) === 1 ? $section[0] : '';
    }

    /**
     * Submits the form the page shows, with the fields a reader fills in, and follows it as a browser would.
     *
     * @param array<string, string> $fields
     */
    private function submit(string $body, string $action, array $fields = []): string
    {
        $page = new DOMDocument();
        $page->loadHTML($body, LIBXML_NOERROR | LIBXML_NOWARNING);
        $forms = (new DOMXPath($page))->query('//form[@action="' . $action . '"]');
        self::assertNotFalse($forms);
        $form = $forms->item(0);
        self::assertInstanceOf(DOMElement::class, $form, 'no form for ' . $action);
        $values = ['actor' => 'Lars', ...$fields];
        foreach ($form->getElementsByTagName('input') as $input) {
            if ($input->getAttribute('type') === 'hidden') {
                $values[$input->getAttribute('name')] = $input->getAttribute('value');
            }
        }
        $response = $this->app->handle(new Request('POST', $action, body: $values));
        self::assertSame(303, $response->status, strip_tags($response->body));

        return $response->headers['Location'] ?? '';
    }

    private function frontDoor(string $command): void
    {
        ob_start();
        try {
            (new HostFrontDoorApplication($this->root))->run($command, ['APP-1', '--format=json']);
        } finally {
            ob_end_clean();
        }
    }

    private function removeDirectory(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }
        foreach (scandir($path) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $full = $path . '/' . $entry;
            is_dir($full) ? $this->removeDirectory($full) : unlink($full);
        }
        rmdir($path);
    }
}
