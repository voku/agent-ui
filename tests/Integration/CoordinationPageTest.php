<?php

declare(strict_types=1);

namespace voku\AgentUi\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use voku\AgentKanban\Repository\BoardConfigurationWriter;
use voku\AgentKanban\Repository\BoardContextResolver;
use voku\AgentUi\Application\Application;
use voku\AgentUi\Feature\Coordination\CoordinationAction;
use voku\AgentUi\Http\Request;
use voku\AgentUi\Http\Router;
use voku\AgentUi\Integration\AgentKanban\BoardProjectionGateway;
use voku\AgentUi\Integration\AgentLoop\HumanDecisionGateway;
use voku\AgentUi\Integration\AgentLoop\WorkflowCoordinationGateway;
use voku\AgentUi\Security\CsrfTokenManager;
use voku\AgentUi\View\TemplateRenderer;

/** GET /coordination renders agent-loop's `workflow status --all` view read-only, with all owner text escaped. */
final class CoordinationPageTest extends TestCase
{
    private string $root;
    private Application $app;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/agent-ui-coordination-page-' . bin2hex(random_bytes(6));
        if (!mkdir($this->root . '/.agent-loop/todo/cards', 0o775, true)) {
            throw new RuntimeException('Unable to create board fixture root.');
        }
        file_put_contents($this->root . '/.agent-loop/todo/board.md', "# Board Metadata\n\n- **Project prefix:** APP\n");
        $this->app = new Application($this->root, dirname(__DIR__, 2) . '/templates');
        $response = $this->app->handle(new Request('POST', '/board/new', body: [
            '_csrf' => (new CsrfTokenManager())->token(),
            'card_id' => 'APP-1',
            'title' => 'Card APP-1',
            'lane' => 'BACKLOG',
            'status' => 'todo',
        ]));
        self::assertSame(303, $response->status);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->root);
    }

    public function testThePageRendersEveryOwnerGroupAndTheTask(): void
    {
        $response = $this->app->handle(new Request('GET', '/coordination'));

        self::assertSame(200, $response->status);
        foreach (['Human decision required', 'Runnable or repairable', 'Blocked', 'Completed', 'Unknown'] as $label) {
            self::assertStringContainsString($label, $response->body);
        }
        self::assertStringContainsString('href="/task/APP-1"', $response->body);
        self::assertStringContainsString('Host runtime: <strong>unknown</strong>', $response->body);
        self::assertStringContainsString('grants no authority', $response->body);
        self::assertStringNotContainsString('<form', $this->main($response->body), 'the view offers no action');
    }

    public function testOwnerTextIsEscaped(): void
    {
        $view = WorkflowCoordinationGateway::fromOwnerArray([
            'schema_version' => '1.0',
            'note' => '<script>note</script>',
            'host_runtime' => 'unknown',
            'counts' => ['human_decision' => 1],
            'groups' => ['human_decision' => [[
                'task_id' => 'APP-<b>2',
                'next_action_kind' => 'decision_required',
                'next_action' => 'agent-loop workflow approve "<x>"',
                'human_decision' => ['card' => ['title' => '<img src=x>']],
            ]]],
            'unreadable_sources' => [['source' => 'board', 'error' => '<i>bad</i>']],
        ]);

        $html = (new TemplateRenderer(dirname(__DIR__, 2) . '/templates'))->render('coordination/index', ['view' => $view, 'taskPages' => ['APP-<b>2' => false]]);

        self::assertStringNotContainsString('<script>note', $html);
        self::assertStringContainsString('&lt;script&gt;note&lt;/script&gt;', $html);
        self::assertStringNotContainsString('<img src=x>', $html);
        self::assertStringNotContainsString('<i>bad</i>', $html);
        self::assertStringContainsString('&lt;i&gt;bad&lt;/i&gt;', $html);
        self::assertStringContainsString('agent-loop workflow approve &quot;&lt;x&gt;&quot;', $html);
        self::assertStringContainsString('&lt;img src=x&gt;', $html);
        self::assertStringContainsString('<strong>APP-&lt;b&gt;2</strong> (no task page in agent-ui)', $html);
        self::assertStringNotContainsString('href="/task/', $html, 'an id the task route cannot open gets no link');
    }

    public function testEveryOwnerFactRendersInTheOwnersGroupOrder(): void
    {
        $view = WorkflowCoordinationGateway::fromOwnerArray([
            'schema_version' => '1.0',
            'observed_at' => '2026-12-07T12:00:00+00:00',
            'host_runtime' => 'unknown',
            'workspace_attribution' => 'unknown',
            'note' => 'Owner note.',
            'counts' => ['blocked' => 1, 'future_group' => 1, 'human_decision' => 0, 'counted_only' => 2],
            'groups' => [
                'blocked' => [[
                    'task_id' => 'APP-7',
                    'run_id' => 'run-7',
                    'state' => 'blocked',
                    'contract_revision' => 4,
                    'board' => ['card_id' => 'APP-7', 'lane' => 'DOING'],
                    'claim' => ['actor' => 'alice', 'expires_at' => '2026-12-08T00:00:00+00:00', 'expired' => true],
                    'sessions' => [['session_id' => 's-1', 'status' => 'open', 'claimed_by' => 'bob']],
                    'next_action_kind' => 'command',
                    'next_action' => 'agent-loop enter APP-7',
                    'next_action_invocation' => ['executable' => 'agent-loop', 'arguments' => ['enter', 'APP-7', '--by', '<actor name>'], 'template' => true],
                    'blockers' => [['code' => 'x', 'owner' => 'agent-kanban', 'message' => 'Card is blocked.']],
                    'disagreements' => [['code' => 'board.ready_with_governed_run', 'owner' => 'agent-kanban', 'message' => 'Card waits in READY.']],
                    'error' => 'Owner error text.',
                ]],
                'future_group' => [['task_id' => 'APP-8']],
                'human_decision' => [],
            ],
            'unreadable_sources' => [['source' => 'board:main', 'error' => 'broken card']],
        ]);

        $html = (new TemplateRenderer(dirname(__DIR__, 2) . '/templates'))->render('coordination/index', [
            'view' => $view,
            'taskPages' => ['APP-7' => '/task/APP-7', 'APP-8' => false],
        ]);

        foreach ([
            'Owner note.',
            'observed 2026-12-07T12:00:00+00:00',
            '· blocked',
            '· revision 4',
            '· DOING',
            'Next (command): <code>agent-loop enter APP-7</code>',
            'Invocation <span class="pill pill--attention">template</span>: <code class="decision-facts__chip">agent-loop</code><code class="decision-facts__chip">enter</code><code class="decision-facts__chip">APP-7</code><code class="decision-facts__chip">--by</code><code class="decision-facts__chip">&lt;actor name&gt;</code>',
            'Claim: alice (expired), expires 2026-12-08T00:00:00+00:00',
            'Session s-1: open (bob)',
            'Blocker (agent-kanban): Card is blocked.',
            'Disagreement (agent-kanban, <code>board.ready_with_governed_run</code>): Card waits in READY.',
            '· Run <code>run-7</code>',
            'workspace attribution: <strong>unknown</strong>',
            '2 counted by agent-loop but not listed: agent-ui could not read their entries.',
            'Error: Owner error text.',
            'Unreadable sources',
            'board:main: broken card',
            '<a href="/task/APP-7"><strong>APP-7</strong></a>',
            '<strong>APP-8</strong> (no task page in agent-ui)',
        ] as $fact) {
            self::assertStringContainsString($fact, $html);
        }
        $order = [];
        foreach (['Blocked <span', 'future group <span', 'Human decision required <span', 'counted only <span'] as $heading) {
            $position = strpos($html, $heading);
            self::assertIsInt($position, $heading . ' is rendered');
            $order[] = $position;
        }
        $sorted = $order;
        sort($sorted);
        self::assertSame($sorted, $order, 'groups render in the owner order, counted-only groups last');
        self::assertStringContainsString('counted only <span class="board-switcher__count">2</span>', $html);
        self::assertSame(1, substr_count($html, 'data-coordination-not-listed'), 'a group listing all it counts gets no hint');
        self::assertStringNotContainsString('Blocked by', $html, 'the owner text is not prefixed with a claim the group may not make');
        self::assertStringContainsString('Human decision required <span class="board-switcher__count">0</span>', $html);
        self::assertSame(1, substr_count($html, 'data-coordination-invocation'), 'only the entry with an owner invocation shows one');
    }

    public function testAnInvocationOfAnotherShapeIsNotShown(): void
    {
        foreach ([
            'arguments not strings' => ['executable' => 'agent-loop', 'arguments' => ['enter', 7], 'template' => false],
            'template not a bool' => ['executable' => 'agent-loop', 'arguments' => [], 'template' => 'yes'],
            'no executable' => ['arguments' => [], 'template' => false],
            'not a map' => 'agent-loop enter',
        ] as $case => $invocation) {
            $view = WorkflowCoordinationGateway::fromOwnerArray([
                'schema_version' => '1.0',
                'groups' => ['runnable' => [['task_id' => 'APP-7', 'next_action' => 'agent-loop enter APP-7', 'next_action_invocation' => $invocation]]],
            ]);
            $entry = $view->groups['runnable'][0] ?? null;
            self::assertNotNull($entry, $case);
            self::assertNull($entry['next_action_invocation'], $case);
            self::assertSame('agent-loop enter APP-7', $entry['next_action'], $case);
        }
    }

    public function testTheTaskPathAcceptsOnlyIdsTheTaskRouteOpensUnchanged(): void
    {
        $router = new Router();
        foreach (['APP-1', 'UI-21'] as $taskId) {
            $path = Router::taskPath($taskId);
            self::assertNotNull($path);
            self::assertSame(['route' => 'task', 'task_id' => $taskId], $router->match(new Request('GET', $path)));
        }
        foreach (['UI-COORD', '123', 'app-1', 'APP-1.2', 'GH-1487-WS'] as $taskId) {
            self::assertNull(Router::taskPath($taskId), $taskId);
        }
    }

    public function testATaskIsLinkedExactlyWhenItsTaskPageOpens(): void
    {
        $root = sys_get_temp_dir() . '/agent-ui-coordination-links-' . bin2hex(random_bytes(6));
        try {
            if (!mkdir($root . '/.agent-loop/todo', 0o775, true)) {
                throw new RuntimeException('Unable to create board fixture root.');
            }
            (new BoardConfigurationWriter())->bootstrapConventional($root . '/.agent-loop', 'APP');
            $app = new Application($root, dirname(__DIR__, 2) . '/templates');
            foreach (['APP-1', 'APP-2'] as $cardId) {
                $created = $app->handle(new Request('POST', '/board/new', body: [
                    '_csrf' => (new CsrfTokenManager())->token(),
                    'card_id' => $cardId,
                    'title' => 'Card ' . $cardId,
                    'lane' => 'BACKLOG',
                    'status' => 'todo',
                ]));
                self::assertSame(303, $created->status);
            }
            // APP-2 is archived, as agent-loop's close archives a completed card; the owner's board fact then reads null.
            $context = (new BoardContextResolver())->resolve($root . '/.agent-loop');
            $archived = glob($root . '/.agent-loop/' . $context->config->cardDirectory . '/APP-2*.md') ?: [];
            self::assertCount(1, $archived);
            rename($archived[0], $root . '/.agent-loop/' . $context->config->archiveDirectory . '/' . basename($archived[0]));
            foreach (['APP-2', 'APP-5', 'UI-COORD'] as $contractOnly) {
                mkdir($root . '/.agent-loop/contracts/' . $contractOnly, 0o775, true);
            }

            $body = $app->handle(new Request('GET', '/coordination'))->body;

            preg_match_all('#href="(/task/[^"]+)"#', $body, $matches);
            $linked = array_values(array_unique($matches[1]));
            sort($linked);
            self::assertSame(['/task/APP-1', '/task/APP-2'], $linked, 'the active and the archived card are linked');
            foreach ($linked as $path) {
                self::assertSame(200, $app->handle(new Request('GET', $path))->status, $path . ' opens');
            }
            self::assertStringContainsString('<strong>APP-5</strong> (no task page in agent-ui)', $body);
            self::assertStringContainsString('<strong>UI-COORD</strong> (no task page in agent-ui)', $body);
            self::assertSame(404, $app->handle(new Request('GET', '/task/APP-5'))->status, 'the unlinked card-style id really has no page');
        } finally {
            $this->removeDirectory($root);
        }
    }

    public function testATaskIsNeitherLinkedNorMarkedWithoutAPageWhenTheBoardCannotBeAsked(): void
    {
        // The board configuration is broken: agent-kanban refuses to build the board, which is not "no card".
        file_put_contents($this->root . '/.agent-loop/todo/kanban.config.json', '{not json');
        $gateway = new WorkflowCoordinationGateway($this->root, static fn(): array => [
            'schema_version' => '1.0',
            'counts' => ['runnable_or_repairable' => 1],
            'groups' => ['runnable_or_repairable' => [['task_id' => 'APP-1', 'claim' => null]]],
        ]);

        $response = (new CoordinationAction($gateway, new BoardProjectionGateway($this->root), new TemplateRenderer(dirname(__DIR__, 2) . '/templates')))();

        self::assertSame(200, $response->status);
        self::assertStringNotContainsString('href="/task/APP-1"', $response->body);
        self::assertStringNotContainsString('(no task page in agent-ui)', $response->body);
        self::assertStringContainsString('<strong>APP-1</strong> (task page not known: agent-ui could not ask the board)', $response->body);
        self::assertStringNotContainsString('Claim:', $response->body);
    }

    /** A Contract-only id has no task page; its pending decision is shown whole on a read-only page agent-ui links to. */
    public function testThePendingDecisionOfATaskWithoutATaskPageIsShownWhole(): void
    {
        // A real Contract proposal for an id no board card holds: agent-loop's next action is the human approval.
        (new HumanDecisionGateway($this->root))->proposeContract(
            taskId: 'UI-COORD',
            goal: 'Coordinate the <sessions>.',
            scope: ['src/Coordination.php'],
            nonGoals: ['no new store'],
            validation: ['php -l src/Coordination.php'],
            plannedBy: 'planner-agent',
            acceptanceCriteria: ['Each session sees <one> owner view.'],
        );

        $coordination = $this->app->handle(new Request('GET', '/coordination'))->body;
        self::assertStringContainsString('<strong>UI-COORD</strong> (no task page in agent-ui)', $coordination);
        self::assertStringContainsString('href="/coordination/decision?task=UI-COORD" data-coordination-decision>full card</a>', $coordination);
        self::assertStringNotContainsString('data-coordination-decision>', str_replace('UI-COORD" data-coordination-decision>', '', $coordination), 'only the task without a task page gets the link');

        $response = $this->app->handle(new Request('GET', '/coordination/decision', query: ['task' => 'UI-COORD']));

        self::assertSame(200, $response->status);
        $view = WorkflowCoordinationGateway::fromOwnerArray((new \voku\AgentLoop\Workflow\WorkflowCoordinationProjector($this->root))->project(new \DateTimeImmutable()));
        $card = null;
        foreach ($view->groups as $entries) {
            foreach ($entries as $entry) {
                $card = $entry['task_id'] === 'UI-COORD' ? $entry['decision_card'] : $card;
            }
        }
        self::assertNotNull($card, "agent-loop's coordination view carries the card");
        self::assertStringContainsString('data-decision-brief', $response->body);
        self::assertStringContainsString('data-brief-choice', $response->body);
        self::assertStringContainsString('data-coordination-decision-card', $response->body);
        self::assertStringContainsString(TemplateRenderer::escape($card->title), $response->body);
        self::assertStringContainsString(TemplateRenderer::escape($card->authorizes), (string) preg_replace('/\s+/', ' ', $response->body), 'the brief states what approval authorizes, wrapped across lines');
        self::assertStringContainsString('Coordinate the &lt;sessions&gt;.', $response->body, 'the goal is shown, escaped');
        self::assertNotSame([], $card->choices);
        foreach ($card->choices as $choice) {
            self::assertStringContainsString(TemplateRenderer::escape($choice['label']), $response->body);
            if ($choice['command'] !== null) {
                self::assertStringContainsString(TemplateRenderer::escape($choice['command']), $response->body);
            }
        }
        // The criteria approval would declare stand next to the approval command (agent-ui#256).
        self::assertNotNull($card->proposedOutcomes, "agent-loop's card proposes outcomes for a Contract approval");
        self::assertSame(['Each session sees <one> owner view.'], $card->proposedOutcomes['acceptance_criteria']);
        self::assertStringContainsString('<li>Each session sees &lt;one&gt; owner view.</li>', $response->body);
        self::assertStringNotContainsString('data-previous-contract-declaration', $response->body, 'revision 1 has no previous declaration');
        self::assertStringContainsString('agent-ui has no task page for this task, so it offers no decision form.', $response->body);
        self::assertStringNotContainsString('<form', $this->main($response->body), 'the page records nothing');
    }

    /** After a revision, the decision page shows the previous declaration agent-loop compares against. */
    public function testARevisedContractShowsThePreviousDeclarationOnTheDecisionPage(): void
    {
        $gateway = new HumanDecisionGateway($this->root);
        $gateway->proposeContract(
            taskId: 'UI-COORD',
            goal: 'Coordinate the sessions.',
            scope: ['src/Coordination.php'],
            nonGoals: [],
            validation: ['php -l src/Coordination.php'],
            plannedBy: 'planner <one>',
            acceptanceCriteria: ['Sessions share one view.'],
        );
        $gateway->reviseContract(
            taskId: 'UI-COORD',
            goal: 'Coordinate the sessions.',
            scope: ['src/Coordination.php'],
            nonGoals: [],
            validation: ['php -l src/Coordination.php'],
            plannedBy: 'planner-two',
            acceptanceCriteria: ['Sessions share one <owner> view.'],
        );

        $response = $this->app->handle(new Request('GET', '/coordination/decision', query: ['task' => 'UI-COORD']));

        self::assertSame(200, $response->status);
        self::assertStringContainsString('<li>Sessions share one &lt;owner&gt; view.</li>', $response->body);
        self::assertStringContainsString('data-previous-contract-declaration', $response->body);
        self::assertStringContainsString('revision 1 · not runtime evidence · approval metadata: not recorded as approved', $response->body);
        self::assertStringContainsString('<li>Sessions share one view.</li>', $response->body, 'the previous criteria are shown');
        self::assertStringContainsString('Acceptance criteria unchanged since revision 1: <strong>no</strong>', $response->body);
        self::assertStringContainsString('revision 1 <code>planned_by</code>: planner &lt;one&gt;', $response->body);
        self::assertStringContainsString('data-owner-note-review', $response->body);
    }

    /** A Contract approval's interview and focused-test summary reach the decision page from the real owner card. */
    public function testTheDecisionPageShowsTheInterviewAndFocusedTestPathsOfTheOwnerCard(): void
    {
        (new HumanDecisionGateway($this->root))->proposeContract(
            taskId: 'UI-COORD',
            goal: 'Coordinate the sessions.',
            scope: ['src/Coordination.php'],
            nonGoals: [],
            validation: ['php -l src/Coordination.php'],
            plannedBy: 'planner-agent',
        );
        $interviews = new \voku\AgentLoop\Workflow\ContractInterviewStore($this->root);
        $interviews->ask('UI-COORD', [['question' => 'Must each <session> be named?', 'why' => 'Two sessions share one account.', 'evidence' => ['src/Coordination.php']]], 'planner-agent');
        $questionId = $interviews->find('UI-COORD')?->questions[0]->id;
        self::assertIsString($questionId);
        $interviews->answer('UI-COORD', $questionId, 'Yes, by <name>.', 'Lars');

        $response = $this->app->handle(new Request('GET', '/coordination/decision', query: ['task' => 'UI-COORD']));

        self::assertSame(200, $response->status);
        self::assertStringContainsString('data-developer-interview', $response->body);
        self::assertStringContainsString('Must each &lt;session&gt; be named?', $response->body);
        self::assertStringContainsString('<strong>Answer</strong> by Lars', $response->body);
        self::assertStringContainsString('Yes, by &lt;name&gt;.', $response->body);
        self::assertStringContainsString('data-focused-test-paths', $response->body, 'agent-loop always sends the focused-test summary for a Contract approval');
        self::assertStringNotContainsString('data-unreadable-subject-blocks', $response->body);
    }

    public function testADecisionPageForATaskWithoutAPendingDecisionIsNotFound(): void
    {
        foreach (['APP-1', 'NOPE-9', '<x>'] as $taskId) {
            $response = $this->app->handle(new Request('GET', '/coordination/decision', query: ['task' => $taskId]));
            self::assertSame(404, $response->status, $taskId);
            self::assertStringContainsString('holds no decision card for task ' . TemplateRenderer::escape($taskId), $response->body);
        }
        self::assertSame(404, $this->app->handle(new Request('GET', '/coordination/decision'))->status);
    }

    public function testAMissingOwnerCountIsShownAsNotReportedInsteadOfComputed(): void
    {
        $view = WorkflowCoordinationGateway::fromOwnerArray([
            'schema_version' => '1.0',
            'groups' => ['blocked' => [['task_id' => 'APP-9']]],
        ]);

        $html = (new TemplateRenderer(dirname(__DIR__, 2) . '/templates'))->render('coordination/index', ['view' => $view]);

        self::assertStringContainsString('Blocked <span class="board-switcher__count">count not reported</span>', $html);
    }

    public function testAnUnsupportedSchemaShowsTheReasonInsteadOfAGenericFailure(): void
    {
        $gateway = new WorkflowCoordinationGateway($this->root, static fn(): array => ['schema_version' => '2.0', 'groups' => []]);
        $response = (new CoordinationAction($gateway, new BoardProjectionGateway($this->root), new TemplateRenderer(dirname(__DIR__, 2) . '/templates')))();

        self::assertSame(503, $response->status);
        self::assertStringContainsString('schema 2.0 is not supported', $response->body);
        self::assertStringContainsString('was read but not rendered', $response->body);
    }

    private function main(string $body): string
    {
        $start = strpos($body, '<div class="page-head">');

        return $start === false ? $body : substr($body, $start);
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
