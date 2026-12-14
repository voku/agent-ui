<?php

declare(strict_types=1);

namespace voku\AgentUi\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use voku\AgentLoop\Execution\AttentionKind;
use voku\AgentLoop\Execution\AttentionRequest;
use voku\AgentLoop\Workflow\TaskContractStore;
use voku\AgentLoopRunner\Runtime\AttemptStatus;
use voku\AgentUi\Application\Application;
use voku\AgentUi\Feature\Board\BoardAction;
use voku\AgentUi\Http\Request;
use voku\AgentUi\Integration\AgentKanban\BoardProjectionGateway;
use voku\AgentUi\Integration\AgentKanban\CardMutationGateway;
use voku\AgentUi\Integration\AgentLoop\HumanDecisionGateway;
use voku\AgentUi\Integration\AgentLoop\WorkflowProjectionGateway;
use voku\AgentUi\Integration\AgentLoopRunner\RunnerGatewayInterface;
use voku\AgentUi\Integration\AgentLoopRunner\RunnerSnapshot;
use voku\AgentUi\Security\CsrfTokenManager;
use voku\AgentUi\View\TemplateRenderer;

/**
 * The Board shows agent-kanban's card facts and agent-loop's workflow facts
 * side by side, and filters only by vocabulary the owners actually emitted.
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

        $created = $this->app->handle(new Request('POST', '/board/new', body: [
            '_csrf' => (new CsrfTokenManager())->token(),
            'card_id' => 'APP-1',
            'title' => 'Build login system',
            'lane' => 'BACKLOG',
            'status' => 'todo',
        ]));
        self::assertSame(303, $created->status);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->root);
    }

    public function testCardShowsBoardAndWorkflowOwnersSeparately(): void
    {
        $response = $this->app->handle(new Request('GET', '/board'));

        self::assertSame(200, $response->status);
        self::assertStringContainsString('<dt>Board</dt>', $response->body);
        self::assertStringContainsString('<dt>Workflow</dt>', $response->body);
        self::assertStringContainsString('<dt>Next</dt>', $response->body);
        self::assertStringNotContainsString('agent-loop has no projection', $response->body);
        self::assertStringContainsString('waiting on a human decision', $response->body);
        self::assertStringContainsString('board and workflow disagree', $response->body);
    }

    public function testStatusFilterOffersOnlyStatusesTheBoardHolds(): void
    {
        $response = $this->app->handle(new Request('GET', '/board'));

        self::assertStringContainsString('<option value="todo">todo</option>', $response->body);
        self::assertStringNotContainsString('<option value="open"', $response->body);
        self::assertStringNotContainsString('<option value="done"', $response->body);

        $filtered = $this->app->handle(new Request('GET', '/board', query: ['status' => 'todo']));
        self::assertStringContainsString('Build login system', $filtered->body);
    }

    public function testWorkflowFilterUsesAgentLoopNextActionKind(): void
    {
        $decisions = $this->app->handle(new Request('GET', '/board', query: ['workflow' => 'decision_required']));
        $disagreements = $this->app->handle(new Request('GET', '/board', query: ['workflow' => 'disagreement']));

        self::assertStringNotContainsString('Build login system', $decisions->body);
        self::assertStringContainsString('No cards match the active filters.', $decisions->body);
        self::assertStringNotContainsString('Build login system', $disagreements->body);
    }

    public function testCardRendersCockpitDeepLinksAndNextAction(): void
    {
        $response = $this->app->handle(new Request('GET', '/board'));

        self::assertSame(200, $response->status);
        self::assertStringContainsString('/task/APP-1/progress', $response->body);
        self::assertStringContainsString('Workflow →', $response->body);
    }

    public function testCockpitQuickFiltersByExecutingAndBlocked(): void
    {
        $createdBlocked = $this->app->handle(new Request('POST', '/board/new', body: [
            '_csrf' => (new CsrfTokenManager())->token(),
            'card_id' => 'APP-2',
            'title' => 'Blocked database migration',
            'lane' => 'BLOCKED',
            'status' => 'blocked',
        ]));
        self::assertSame(303, $createdBlocked->status);

        $executing = $this->app->handle(new Request('GET', '/board', query: ['workflow' => 'executing']));
        self::assertSame(200, $executing->status);
        self::assertStringNotContainsString('Build login system', $executing->body);

        $blocked = $this->app->handle(new Request('GET', '/board', query: ['workflow' => 'blocked']));
        self::assertSame(200, $blocked->status);
        self::assertStringNotContainsString('Build login system', $blocked->body);
        self::assertStringContainsString('Blocked database migration', $blocked->body);
    }

    public function testCockpitMatchesRunnerWorkingAndInterruptedObservations(): void
    {
        $interruptedRunner = $this->createStub(RunnerGatewayInterface::class);
        $interruptedRunner->method('isInstalled')->willReturn(true);
        $interruptedRunner->method('observe')->willReturn(new RunnerSnapshot(
            installed: true,
            diagnostic: null,
            profile: 'standard',
            currentStageId: 'build',
            currentAttempt: 1,
            attentionId: null,
            complete: false,
            hostId: 'codex',
            observationStatus: AttemptStatus::Failed->value,
            observationStageId: 'build',
            observationAttempt: 1,
            allowRun: false,
            allowResume: true,
            allowCancel: true,
        ));

        $templates = new TemplateRenderer(dirname(__DIR__, 2) . '/templates');
        $board = new BoardProjectionGateway($this->root);
        $mutation = new CardMutationGateway($this->root);
        $workflow = new WorkflowProjectionGateway($this->root);
        $csrf = new CsrfTokenManager();

        $action = new BoardAction($board, $mutation, $workflow, new HumanDecisionGateway($this->root), $csrf, $templates, $interruptedRunner);

        $blockedResponse = $action(new Request('GET', '/board', query: ['workflow' => 'blocked']));
        self::assertSame(200, $blockedResponse->status);
        self::assertStringContainsString('Build login system', $blockedResponse->body);
        self::assertStringContainsString('blocked / interrupted', $blockedResponse->body);

        $workingRunner = $this->createStub(RunnerGatewayInterface::class);
        $workingRunner->method('isInstalled')->willReturn(true);
        $workingRunner->method('observe')->willReturn(new RunnerSnapshot(
            installed: true,
            diagnostic: null,
            profile: 'standard',
            currentStageId: 'build',
            currentAttempt: 1,
            attentionId: null,
            complete: false,
            hostId: 'codex',
            observationStatus: AttemptStatus::ProcessStarted->value,
            observationStageId: 'build',
            observationAttempt: 1,
            allowRun: false,
            allowResume: true,
            allowCancel: true,
        ));

        $workingAction = new BoardAction($board, $mutation, $workflow, new HumanDecisionGateway($this->root), $csrf, $templates, $workingRunner);
        $executingResponse = $workingAction(new Request('GET', '/board', query: ['workflow' => 'executing']));
        self::assertSame(200, $executingResponse->status);
        self::assertStringContainsString('Build login system', $executingResponse->body);
        self::assertStringContainsString('actively executing', $executingResponse->body);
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

        foreach (['/', '/board'] as $path) {
            $response = $app->handle(new Request('GET', $path));
            self::assertSame(200, $response->status, $path);
            self::assertStringContainsString('board card create --generate-id --title=', $response->body, $path);
            self::assertStringNotContainsString('APP-1 --title=', $response->body, $path);
        }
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

        foreach (['/', '/board'] as $path) {
            $response = $app->handle(new Request('GET', $path));
            self::assertSame(200, $response->status, $path);
            self::assertStringContainsString('This board has no active cards', $response->body, $path);
            self::assertStringContainsString('holds 2 archived cards for it.', $response->body, $path);
            self::assertStringNotContainsString('no cards yet', $response->body, $path);
        }
        self::assertSame(2, (new BoardProjectionGateway($root))->board()->archivedCount);

        // A German project reads the same state in German.
        file_put_contents($root . '/.agent-loop/init.json', json_encode(['prompting' => ['language' => 'de']], JSON_THROW_ON_ERROR));
        $app = new Application($root, dirname(__DIR__, 2) . '/templates');
        foreach (['/' => 'Dieses Board hat keine aktiven Karten. agent-kanban bewahrt 2 archivierte Karten dafür auf.', '/board' => 'Dieses Board hat keine aktiven Karten, daher ist jede Spalte unten leer. agent-kanban bewahrt 2 archivierte Karten dafür auf.'] as $path => $german) {
            $response = $app->handle(new Request('GET', $path));
            self::assertSame(200, $response->status, $path);
            self::assertStringContainsString($german, $response->body, $path);
        }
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

        $followups = $app->handle(new Request('GET', '/board', query: ['board' => 'followups']));
        self::assertSame(200, $followups->status);
        self::assertStringContainsString('board card create --board=&#039;followups&#039; --generate-id --title=', $followups->body);

        // With several boards the hint names the board even when it is the default one.
        $home = $app->handle(new Request('GET', '/'));
        self::assertSame(200, $home->status);
        self::assertStringContainsString('board card create --board=&#039;jira&#039; --generate-id --title=', $home->body);
    }

    public function testCorruptOwnerProjectionIsReportedAsIncompleteRatherThanEmpty(): void
    {
        $contractPath = (new TaskContractStore($this->root))->path('APP-1');
        self::assertTrue(is_dir(dirname($contractPath)) || mkdir(dirname($contractPath), 0o775, true));
        self::assertNotFalse(file_put_contents($contractPath, '{broken JSON'));

        $response = $this->app->handle(new Request('GET', '/board'));
        self::assertSame(200, $response->status);
        self::assertStringContainsString('Decision visibility incomplete.', $response->body);
        self::assertStringContainsString('Affected cards:', $response->body);
        self::assertStringContainsString('confirmed waiting; Attention visibility incomplete', $response->body);
        self::assertStringNotContainsString('Execution Attention:', $response->body);
    }

    public function testKnownPendingAttentionRendersEvenWithoutWorkflowSnapshot(): void
    {
        $board = (new BoardProjectionGateway($this->root))->board();
        $attention = new AttentionRequest(
            'attention-1',
            'APP-1',
            'run-1',
            AttentionKind::CLARIFICATION_REQUIRED,
            'Need explicit user decision.',
            'investigate',
            '2026-11-11T12:00:00Z',
        );
        $model = [
            'board' => $board,
            'cards' => $board->cards,
            'workflow' => ['APP-1' => null],
            'statuses' => ['todo'],
            'kind_counts' => [],
            'human_decision_count' => 1,
            'pending_attention' => ['APP-1' => $attention],
            'attention_unavailable_ids' => [],
            'disagreement_count' => 0,
            'runners' => [],
            'executing_count' => 0,
            'blocked_count' => 0,
            'filter_query' => '',
            'filter_status' => '',
            'filter_priority' => '',
            'filter_workflow' => '',
            'csrf_token' => (new CsrfTokenManager())->token(),
        ];

        $renderer = new TemplateRenderer(dirname(__DIR__, 2) . '/templates');
        $html = $renderer->render('board/index', $model);

        self::assertStringContainsString('card--attention', $html);
        self::assertStringContainsString('href="/task/APP-1#decision"', $html);
        self::assertStringContainsString('Execution Attention:', $html);
        self::assertStringContainsString('Need explicit user decision.', $html);
        self::assertSame(1, substr_count($html, 'Need explicit user decision.'), 'No duplicate decision card.');
        self::assertStringContainsString('Canonical next action unavailable.', $html);

        // Unknown Attention is not a confirmed decision; every affected card
        // must remain discoverable even when it falls outside the filter.
        $model['attention_unavailable_ids'] = ['APP-1', 'APP-2', 'APP-3', 'APP-4', 'APP-5', 'APP-6', 'APP-7'];
        $model['filter_workflow'] = 'decision_required';
        $overflow = $renderer->render('board/index', $model);
        self::assertStringContainsString('<summary>Show 2 more affected cards</summary>', $overflow);
        foreach ($model['attention_unavailable_ids'] as $taskId) {
            self::assertStringContainsString('href="/task/' . $taskId . '"', $overflow);
        }
        self::assertStringContainsString('<details>', $overflow);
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
