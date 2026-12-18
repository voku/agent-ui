<?php

declare(strict_types=1);

namespace voku\AgentUi\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use voku\AgentLoop\Execution\AttentionKind;
use voku\AgentLoop\Execution\ExecutionGateway;
use voku\AgentLoop\Execution\ExecutionPlanStore;
use voku\AgentLoop\Execution\ExecutionStateStore;
use voku\AgentLoop\Execution\StageOutcome;
use voku\AgentLoop\Execution\StageResult;
use voku\AgentLoop\Run\GovernedRunStore;
use voku\AgentLoop\Run\RunRetirementStore;
use voku\AgentLoop\Workflow\HostFrontDoorApplication;
use voku\AgentLoop\Workflow\TaskContractStore;
use voku\AgentLoopRunner\RunnerLayout;
use voku\AgentLoopRunner\Runtime\AttemptStatus;
use voku\AgentLoopRunner\Runtime\RuntimeAttempt;
use voku\AgentLoopRunner\Runtime\RuntimeJournal;
use voku\AgentUi\Application\Application;
use voku\AgentUi\Feature\Task\TaskAction;
use voku\AgentUi\Feature\Task\TaskContextComposer;
use voku\AgentUi\Http\Request;
use voku\AgentUi\Integration\AgentKanban\BoardProjectionGateway;
use voku\AgentUi\Integration\AgentKanban\CardMutationGateway;
use voku\AgentUi\Integration\AgentLoop\HumanDecisionGateway;
use voku\AgentUi\Integration\AgentLoop\TaskTransparencyGateway;
use voku\AgentUi\Integration\AgentLoop\WorkflowProjectionGateway;
use voku\AgentUi\Integration\AgentLoop\WorkflowProjectionReader;
use voku\AgentUi\Integration\AgentLoopRunner\RunnerGateway;
use voku\AgentUi\Integration\AgentMap\MapProjectionGateway;
use voku\AgentUi\Integration\AgentRecallCompiler\ContextExplanationGateway;
use voku\AgentUi\Security\CsrfTokenManager;
use voku\AgentUi\View\TemplateRenderer;

/**
 * Human Attention Resolution workflow integration tests.
 *
 * Verifies that when an execution stage enters an Attention state in agent-loop,
 * agent-ui surfaces the decision context, consequences, and authority requirements,
 * submits through typed owner operations, increments the attempt, clears attention,
 * and safely fails closed on invalid, unauthorized, or stale resolution submissions.
 */
final class AttentionResolutionDecisionTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/agent-ui-attention-' . bin2hex(random_bytes(6));
        if (!mkdir($this->root . '/src', 0o775, true) || !mkdir($this->root . '/.agent-loop/todo/cards', 0o775, true)) {
            throw new RuntimeException('Unable to create the fixture root.');
        }
        copy(dirname(__DIR__, 2) . '/composer.json', $this->root . '/composer.json');
        file_put_contents($this->root . '/.agent-loop/todo/board.md', "# Board Metadata\n\n- **Project prefix:** APP\n");
        file_put_contents($this->root . '/src/Worker.php', "<?php\nfinal class Worker { public function run(): string { return 'idle'; } }\n");
        $this->git('init -q . && git config user.email t@example.test && git config user.name t && git add -A && git commit -q -m base');
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->root);
    }

    public function testTaskOverviewAndSubviewsSurfaceAttentionWhenStageRequiresClarification(): void
    {
        $app = $this->createTaskWithPendingAttention(
            taskId: 'APP-1',
            outcome: StageOutcome::NEEDS_CLARIFICATION,
            message: 'Ambiguity in business requirement for worker output.',
        );

        $gateway = new HumanDecisionGateway($this->root);
        $attention = $gateway->pendingAttention('APP-1');
        self::assertNotNull($attention, 'Precondition: Execution must hold pending Attention.');
        self::assertSame(AttentionKind::CLARIFICATION_REQUIRED, $attention->kind);
        self::assertSame('Ambiguity in business requirement for worker output.', $attention->message);

        // The existing Board card reflects owner Attention in its authoritative
        // Kanban lane, without duplicating the card in a second decision queue.
        $board = $app->handle(new Request('GET', '/board'));
        self::assertSame(200, $board->status);
        self::assertStringContainsString('card--attention', $board->body);
        self::assertStringNotContainsString('id="board-decision-queue"', $board->body);
        self::assertStringContainsString('waiting on a human decision', $board->body);
        $boardProjection = (new BoardProjectionGateway($this->root))->board();
        self::assertCount(1, $boardProjection->cards);
        self::assertStringContainsString(
            '<span class="lane__name">' . $boardProjection->cards[0]->lane . '</span>',
            $board->body,
        );
        self::assertStringContainsString('href="/task/APP-1#decision"', $board->body);
        self::assertStringContainsString('Execution Attention:', $board->body);
        self::assertStringContainsString('Ambiguity in business requirement for worker output.', $board->body);
        self::assertSame(1, substr_count($board->body, 'Ambiguity in business requirement for worker output.'), 'The decision message should appear only once on the Board.');
        $observed = $gateway->pendingAttentionObservation('APP-1');
        self::assertTrue($observed->available);
        self::assertNotNull($observed->attention);

        $filteredBoard = $app->handle(new Request('GET', '/board', query: ['workflow' => 'decision_required']));
        self::assertStringContainsString('card--attention', $filteredBoard->body);
        self::assertStringContainsString('href="/task/APP-1#decision"', $filteredBoard->body);

        // 1. Task overview page renders Attention in #decision
        $overview = $app->handle(new Request('GET', '/task/APP-1'));
        self::assertSame(200, $overview->status);
        $overviewMain = $this->main($overview->body);
        self::assertStringContainsString('id="decision"', $overviewMain);
        self::assertStringContainsString('Execution stage investigate requires human attention', $overviewMain);
        self::assertStringContainsString('Ambiguity in business requirement for worker output.', $overviewMain);
        self::assertSame(1, substr_count($overviewMain, 'Ambiguity in business requirement for worker output.'), 'The decision brief shows the message whole, so the overview does not repeat it.');
        self::assertStringContainsString((string) $attention->id, $overviewMain);
        // The overview leads to the one resolver that shows the bound identity.
        self::assertStringContainsString('href="/task/APP-1/progress#workflow-approval"', $overviewMain);
        self::assertStringNotContainsString('action="/task/APP-1/attention"', $overviewMain);

        // 2. Persistent header links to #decision across all task subviews
        foreach (['', '/progress', '/contract', '/context', '/work', '/evidence', '/history', '/prompts', '/learning', '/edit'] as $view) {
            $response = $app->handle(new Request('GET', '/task/APP-1' . $view));
            self::assertSame(200, $response->status, '/task/APP-1' . $view);
            self::assertStringContainsString('href="/task/APP-1#decision"', $response->body, $view . ' must lead to #decision');
            self::assertStringContainsString('Go to the decision agent-loop is waiting for', $response->body);
        }

        // 3. Workflow progress page renders the decision cockpit
        $progress = $app->handle(new Request('GET', '/task/APP-1/progress'));
        self::assertSame(200, $progress->status);
        self::assertStringContainsString('Attention required: stage investigate', $progress->body);
        self::assertSame(1, substr_count($progress->body, 'Ambiguity in business requirement for worker output.'), 'The decision brief shows the message whole, so the progress page does not repeat it.');
        self::assertStringContainsString('data-workflow-decision-form', $progress->body);
        self::assertStringContainsString('Resolve Attention', $progress->body);
        self::assertStringContainsString('data-workspace-decision-badge>decision</span>', $progress->body);
        self::assertStringContainsString('action="/task/APP-1/attention"', $progress->body);
        self::assertStringContainsString('name="response"', $progress->body);
        self::assertStringContainsString('name="execution_plan_digest"', $progress->body);
        self::assertStringContainsString('name="head_commit" value="' . trim($this->git('rev-parse HEAD')) . '"', $progress->body);

        // 4. Progress json refresh includes human decision indicator and decision HTML
        $json = $app->handle(new Request('GET', '/task/APP-1/progress.json'));
        self::assertSame(200, $json->status);
        $data = json_decode($json->body, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        self::assertTrue($data['has_human_decision'] ?? false);
        self::assertIsString($data['decision_html'] ?? null);
        self::assertStringContainsString((string) $attention->id, $data['decision_html']);
    }

    public function testBoardGetDoesNotRecreateMissingExecutionPlanOrState(): void
    {
        $app = $this->createTaskWithPendingAttention(
            taskId: 'APP-1',
            outcome: StageOutcome::NEEDS_CLARIFICATION,
            message: 'Clarify the expected output.',
        );

        $planPath = (new ExecutionPlanStore($this->root))->path('APP-1');
        $statePath = (new ExecutionStateStore($this->root))->path('APP-1');
        self::assertFileExists($planPath);
        self::assertFileExists($statePath);
        self::assertTrue(unlink($statePath));
        self::assertTrue(unlink($planPath));

        $board = $app->handle(new Request('GET', '/board'));
        self::assertSame(200, $board->status);
        self::assertFileDoesNotExist($planPath);
        self::assertFileDoesNotExist($statePath);
        self::assertStringNotContainsString('Execution Attention:', $board->body);
    }

    public function testBoardGetKeepsMultipleGovernedExecutionsReadOnly(): void
    {
        $app = $this->createTaskWithPendingAttention(
            taskId: 'APP-1',
            outcome: StageOutcome::NEEDS_CLARIFICATION,
            message: 'Decision for the first task.',
        );
        $this->createTaskWithPendingAttention(
            taskId: 'APP-2',
            outcome: StageOutcome::NEEDS_CLARIFICATION,
            message: 'Decision for the second task.',
        );

        $plans = new ExecutionPlanStore($this->root);
        $states = new ExecutionStateStore($this->root);
        $firstPlanPath = $plans->path('APP-1');
        $firstStatePath = $states->path('APP-1');
        $firstPlan = file_get_contents($firstPlanPath);
        $firstState = file_get_contents($firstStatePath);
        self::assertIsString($firstPlan);
        self::assertIsString($firstState);

        self::assertTrue(unlink($states->path('APP-2')));
        self::assertTrue(unlink($plans->path('APP-2')));

        $board = $app->handle(new Request('GET', '/board'));
        self::assertSame(200, $board->status);
        self::assertSame($firstPlan, file_get_contents($firstPlanPath));
        self::assertSame($firstState, file_get_contents($firstStatePath));
        self::assertFileDoesNotExist($plans->path('APP-2'));
        self::assertFileDoesNotExist($states->path('APP-2'));
        self::assertStringContainsString('Decision for the first task.', $board->body);
        self::assertStringNotContainsString('Decision for the second task.', $board->body);

        // The home page probes every card's Runner observation as well.
        $home = $app->handle(new Request('GET', '/'));
        self::assertSame(200, $home->status);
        self::assertSame($firstPlan, file_get_contents($firstPlanPath));
        self::assertSame($firstState, file_get_contents($firstStatePath));
        self::assertFileDoesNotExist($plans->path('APP-2'));
        self::assertFileDoesNotExist($states->path('APP-2'));
    }

    public function testBoardShowsRunnerAttemptOnlyWhileItMatchesCurrentLoopAuthority(): void
    {
        $app = $this->createTaskWithPendingAttention(
            taskId: 'APP-1',
            outcome: StageOutcome::NEEDS_CLARIFICATION,
            message: 'Clarify the expected output.',
        );
        $run = (new GovernedRunStore($this->root))->find('APP-1');
        $plan = (new ExecutionPlanStore($this->root))->find('APP-1');
        self::assertNotNull($run);
        self::assertNotNull($plan);
        $journal = new RuntimeJournal(new RunnerLayout($this->root));
        $attempt = static fn(string $runId): RuntimeAttempt => new RuntimeAttempt(
            'APP-1',
            $runId,
            $run->contractRevision,
            $plan->digest(),
            'investigate',
            1,
            'codex',
            'sha256:workspace',
            'submission-runner-1',
            AttemptStatus::ProcessStarted,
        );

        $journal->save($attempt($run->runId));
        self::assertStringContainsString('Runner: process started', $app->handle(new Request('GET', '/board'))->body);

        $journal->save($attempt('run:APP-1:replaced'));
        $stale = $app->handle(new Request('GET', '/board'))->body;
        self::assertStringContainsString('Runner: stale', $stale);
        self::assertStringNotContainsString('Runner: process started', $stale);

        $journal->save($attempt($run->runId));
        (new RunRetirementStore($this->root))->record($run, 'abandoned', 'Replaced by a new plan.', 'maintainer');
        $retired = $app->handle(new Request('GET', '/board'))->body;
        self::assertStringContainsString('Runner: unverified', $retired, 'A retired Run keeps its id in the manifest but is no longer current.');
        self::assertStringNotContainsString('Runner: process started', $retired);
    }

    public function testBoardAndHomeClassifyRealRunnerJournalStatuses(): void
    {
        $app = $this->createTaskWithPendingAttention(
            taskId: 'APP-1',
            outcome: StageOutcome::NEEDS_CLARIFICATION,
            message: 'Clarify the expected output.',
        );
        $run = (new GovernedRunStore($this->root))->find('APP-1');
        $plan = (new ExecutionPlanStore($this->root))->find('APP-1');
        self::assertNotNull($run);
        self::assertNotNull($plan);
        $journal = new RuntimeJournal(new RunnerLayout($this->root));
        $attempt = static fn(string $runId, AttemptStatus $status): RuntimeAttempt => new RuntimeAttempt(
            'APP-1',
            $runId,
            $run->contractRevision,
            $plan->digest(),
            'investigate',
            1,
            'codex',
            'sha256:workspace',
            'submission-runner-1',
            $status,
        );
        $executing = static fn(Application $app): string => $app->handle(new Request('GET', '/board', query: ['workflow' => 'executing']))->body;

        $journal->save($attempt($run->runId, AttemptStatus::ProcessStarted));
        $board = $executing($app);
        self::assertStringContainsString('<strong>1</strong> actively executing', $board);
        self::assertStringContainsString('href="/task/APP-1', $board);
        self::assertStringContainsString('APP-1 active', $app->handle(new Request('GET', '/'))->body);

        // A stale journal entry with the same status is not current execution.
        $journal->save($attempt('run:APP-1:replaced', AttemptStatus::ProcessStarted));
        $board = $executing($app);
        self::assertStringContainsString('<strong>0</strong> actively executing', $board);
        self::assertStringNotContainsString('APP-1 active', $app->handle(new Request('GET', '/'))->body);

        $journal->save($attempt($run->runId, AttemptStatus::ProcessExited));
        self::assertStringContainsString('<strong>0</strong> actively executing', $executing($app));
    }

    public function testRevisedContractMakesRunnerAttemptUnverifiedAlthoughRunIdIsUnchanged(): void
    {
        $app = $this->createTaskWithPendingAttention(
            taskId: 'APP-1',
            outcome: StageOutcome::NEEDS_CLARIFICATION,
            message: 'Clarify the expected output.',
        );
        $run = (new GovernedRunStore($this->root))->find('APP-1');
        $plan = (new ExecutionPlanStore($this->root))->find('APP-1');
        self::assertNotNull($run);
        self::assertNotNull($plan);
        (new RuntimeJournal(new RunnerLayout($this->root)))->save(new RuntimeAttempt(
            'APP-1',
            $run->runId,
            $run->contractRevision,
            $plan->digest(),
            'investigate',
            1,
            'codex',
            'sha256:workspace',
            'submission-runner-1',
            AttemptStatus::ProcessStarted,
        ));

        $contracts = new TaskContractStore($this->root);
        $contracts->revise(
            taskId: 'APP-1',
            goal: 'Execute worker correctly, revised.',
            scope: ['src/Worker.php'],
            nonGoals: ['no api changes'],
            validation: ['php -l src/Worker.php'],
            plannedBy: 'planner',
            baseCommit: trim($this->git('rev-parse HEAD')),
        );
        $contracts->approve('APP-1', 'maintainer', $contracts->load('APP-1')->revision);

        $board = $app->handle(new Request('GET', '/board'));
        self::assertSame(200, $board->status);
        self::assertSame($run->runId, (new GovernedRunStore($this->root))->find('APP-1')?->runId, 'Precondition: Loop keeps the Run id until the next prepare.');
        self::assertStringContainsString('Runner: unverified', $board->body);
        self::assertStringNotContainsString('Runner: process started', $board->body);
    }

    public function testTaskOverviewSurvivesUnavailableWorkflowWhenExecutionOwnerHasAttention(): void
    {
        $this->createTaskWithPendingAttention(
            taskId: 'APP-1',
            outcome: StageOutcome::NEEDS_CLARIFICATION,
            message: 'Please clarify <the format> & its escaping.',
        );

        $board = new BoardProjectionGateway($this->root);
        $decisions = new HumanDecisionGateway($this->root);
        self::assertNotNull($decisions->pendingAttention('APP-1'));

        // Fault injection at the manifest-projection boundary. The real
        // ExecutionGateway remains usable and owns the pending Attention.
        $unavailableWorkflow = $this->createStub(WorkflowProjectionReader::class);
        $unavailableWorkflow->method('task')->willThrowException(
            new RuntimeException('Manifest owner unavailable.'),
        );

        $action = new TaskAction(
            $board,
            $unavailableWorkflow,
            $decisions,
            new RunnerGateway($this->root),
            new ContextExplanationGateway($this->root),
            new TaskTransparencyGateway($this->root),
            new CardMutationGateway($this->root),
            new MapProjectionGateway($this->root),
            new TaskContextComposer($board, new WorkflowProjectionGateway($this->root), $decisions),
            new CsrfTokenManager(),
            new TemplateRenderer(dirname(__DIR__, 2) . '/templates'),
        );

        $response = $action('APP-1');
        self::assertSame(200, $response->status);
        self::assertStringContainsString('id="decision"', $response->body);
        self::assertStringContainsString('Workflow projection unavailable', $response->body);
        self::assertStringContainsString('Please clarify &lt;the format&gt; &amp; its escaping.', $response->body);
        self::assertStringNotContainsString('Please clarify <the format>', $response->body);
        self::assertStringNotContainsString('action="/task/APP-1/attention"', $response->body);
        self::assertStringNotContainsString('agent-loop · canonical next action', $response->body);
    }

    public function testTaskOverviewDistinguishesUnavailableAttentionFromConfirmedAbsence(): void
    {
        $app = $this->createTaskWithPendingAttention(
            taskId: 'APP-1',
            outcome: StageOutcome::NEEDS_CLARIFICATION,
            message: 'Pending clarification.',
        );
        $decisions = new HumanDecisionGateway($this->root);

        // Confirmed absence: the owner read succeeds and no Attention exists.
        $created = $app->handle(new Request('POST', '/board/new', body: [
            '_csrf' => (new CsrfTokenManager())->token(),
            'card_id' => 'APP-2',
            'title' => 'Card without execution',
            'lane' => 'BACKLOG',
            'status' => 'todo',
        ]));
        self::assertSame(303, $created->status);
        $absent = $decisions->pendingAttentionObservation('APP-2');
        self::assertTrue($absent->available);
        self::assertNull($absent->attention);
        $absentPage = $app->handle(new Request('GET', '/task/APP-2'));
        self::assertSame(200, $absentPage->status);
        self::assertStringNotContainsString('Attention visibility incomplete.', $absentPage->body);

        // Unavailable: a corrupt owner execution state also prevents the
        // canonical workflow projection. Fail closed instead of presenting
        // missing Attention as a confirmed absence or offering a mutation.
        $statePath = (new ExecutionStateStore($this->root))->path('APP-1');
        self::assertFileExists($statePath);
        self::assertNotFalse(file_put_contents($statePath, '{broken JSON'));
        $unavailable = $decisions->pendingAttentionObservation('APP-1');
        self::assertFalse($unavailable->available);
        self::assertNull($unavailable->attention);

        $page = $app->handle(new Request('GET', '/task/APP-1'));
        self::assertSame(500, $page->status);
        self::assertStringContainsString('Something went wrong', $page->body);
        self::assertStringNotContainsString('Pending clarification.', $page->body);
        self::assertStringNotContainsString('action="/task/APP-1/attention"', $page->body);
    }

    public function testAuthorizedAttentionResolutionRecordsDecisionAndResumesAttempt(): void
    {
        $app = $this->createTaskWithPendingAttention(
            taskId: 'APP-1',
            outcome: StageOutcome::NEEDS_CLARIFICATION,
            message: 'Need human approval to proceed with build.',
        );

        $gateway = new HumanDecisionGateway($this->root);
        $attention = $gateway->pendingAttention('APP-1');
        self::assertNotNull($attention);

        $execGateway = new ExecutionGateway($this->root);
        $initialAttempt = $execGateway->projection('APP-1')->currentAttempt;
        self::assertSame(1, $initialAttempt);

        $csrf = (new CsrfTokenManager())->token();
        $response = $app->handle(new Request('POST', '/task/APP-1/attention', body: [
            '_csrf' => $csrf,
            'attention_id' => $attention->id,
            'actor' => 'operator-alice',
            'response' => 'Keep the worker output format unchanged.',
            'return_to' => 'progress',
        ] + $this->reviewed('APP-1')));

        self::assertSame(303, $response->status);
        self::assertSame('/task/APP-1/progress', $response->headers['Location'] ?? '');

        // Canonical owner verification: Attention cleared and attempt incremented
        $projection = $execGateway->projection('APP-1');
        self::assertNull($projection->attention, 'Attention must be cleared in owner execution state.');
        self::assertSame(2, $projection->currentAttempt, 'Execution attempt must be incremented.');
        self::assertNull($gateway->pendingAttention('APP-1'));
        $history = $gateway->attentionResolutions('APP-1');
        self::assertCount(1, $history);
        self::assertSame('operator-alice', $history[0]->actor);
        self::assertSame('Keep the worker output format unchanged.', $history[0]->response);

        // Once Loop resolves Attention, the Board no longer presents its owner signal.
        $afterBoard = $app->handle(new Request('GET', '/board'));
        self::assertSame(200, $afterBoard->status);
        self::assertStringNotContainsString('Execution Attention:', $afterBoard->body);

        // Subsequent page view: No attention panel or decision link
        $freshProgress = $app->handle(new Request('GET', '/task/APP-1/progress'));
        self::assertSame(200, $freshProgress->status);
        self::assertStringNotContainsString('Attention required: stage investigate', $freshProgress->body);
        self::assertStringNotContainsString('href="/task/APP-1#decision"', $freshProgress->body);
        self::assertStringContainsString('Attention history', $freshProgress->body);
        // History alone is not a waiting decision: the badge follows the owner signal.
        self::assertStringNotContainsString('data-workspace-decision-badge>decision</span>', $freshProgress->body);
        self::assertStringContainsString('Keep the worker output format unchanged.', $freshProgress->body);

        $freshJson = $app->handle(new Request('GET', '/task/APP-1/progress.json'));
        $data = json_decode($freshJson->body, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        self::assertFalse($data['has_human_decision'] ?? true);
        $observedAfter = $gateway->pendingAttentionObservation('APP-1');
        self::assertTrue($observedAfter->available);
        self::assertNull($observedAfter->attention);
    }

    public function testResolutionFailsClosedOnMissingOrInvalidCsrf(): void
    {
        $app = $this->createTaskWithPendingAttention('APP-1', StageOutcome::NEEDS_CLARIFICATION, 'Clarification needed');
        $attention = (new HumanDecisionGateway($this->root))->pendingAttention('APP-1');
        self::assertNotNull($attention);

        $response = $app->handle(new Request('POST', '/task/APP-1/attention', body: [
            '_csrf' => 'invalid-token',
            'attention_id' => $attention->id,
            'actor' => 'operator',
        ]));

        self::assertSame(400, $response->status);
        self::assertStringContainsString('Invalid CSRF token.', $response->body);
    }

    public function testResolutionFailsClosedOnMissingActor(): void
    {
        $app = $this->createTaskWithPendingAttention('APP-1', StageOutcome::NEEDS_CLARIFICATION, 'Clarification needed');
        $attention = (new HumanDecisionGateway($this->root))->pendingAttention('APP-1');
        self::assertNotNull($attention);

        $response = $app->handle(new Request('POST', '/task/APP-1/attention', body: [
            '_csrf' => (new CsrfTokenManager())->token(),
            'attention_id' => $attention->id,
            'actor' => '   ',
        ]));

        self::assertSame(400, $response->status);
        self::assertStringContainsString('actor must be a non-empty value', $response->body);
    }

    public function testResolutionFailsClosedOnMismatchedAttentionId(): void
    {
        $app = $this->createTaskWithPendingAttention('APP-1', StageOutcome::NEEDS_CLARIFICATION, 'Clarification needed');

        $response = $app->handle(new Request('POST', '/task/APP-1/attention', body: [
            '_csrf' => (new CsrfTokenManager())->token(),
            'attention_id' => 'attention:non-existent-id',
            'actor' => 'operator',
        ] + $this->reviewed('APP-1')));

        self::assertSame(400, $response->status);
        self::assertStringContainsString('The Attention you reviewed has changed', $response->body);
    }

    public function testResolutionFailsClosedOnStaleResolution(): void
    {
        $app = $this->createTaskWithPendingAttention('APP-1', StageOutcome::NEEDS_CLARIFICATION, 'Clarification needed');
        $attention = (new HumanDecisionGateway($this->root))->pendingAttention('APP-1');
        self::assertNotNull($attention);

        $csrf = (new CsrfTokenManager())->token();

        $reviewed = $this->reviewed('APP-1');

        // First resolution succeeds
        $first = $app->handle(new Request('POST', '/task/APP-1/attention', body: [
            '_csrf' => $csrf,
            'attention_id' => $attention->id,
            'actor' => 'operator',
        ] + $reviewed));
        self::assertSame(303, $first->status);

        // Replaying the same reviewed page is rejected
        $stale = $app->handle(new Request('POST', '/task/APP-1/attention', body: [
            '_csrf' => $csrf,
            'attention_id' => $attention->id,
            'actor' => 'operator',
        ] + $reviewed));
        self::assertSame(400, $stale->status);
        self::assertStringContainsString('The Attention you reviewed has changed', $stale->body);
    }

    public function testResolutionFailsClosedWhenRepositoryHeadMovedSinceReview(): void
    {
        $app = $this->createTaskWithPendingAttention('APP-1', StageOutcome::NEEDS_CLARIFICATION, 'Clarification needed');
        $attention = (new HumanDecisionGateway($this->root))->pendingAttention('APP-1');
        self::assertNotNull($attention);
        $reviewed = $this->reviewed('APP-1');

        $this->git('commit --allow-empty -qm moved-head');

        $response = $app->handle(new Request('POST', '/task/APP-1/attention', body: [
            '_csrf' => (new CsrfTokenManager())->token(),
            'attention_id' => $attention->id,
            'actor' => 'operator',
        ] + $reviewed));
        self::assertSame(400, $response->status);
        self::assertStringContainsString('The Attention you reviewed has changed', $response->body);
        self::assertNotNull((new HumanDecisionGateway($this->root))->pendingAttention('APP-1'), 'Nothing may be recorded.');
    }

    /**
     * The owner identity the workspace form carries for the Attention a human reviewed.
     *
     * @return array<string, string>
     */
    private function reviewed(string $taskId): array
    {
        $decision = (new HumanDecisionGateway($this->root))->attentionDecision($taskId);
        self::assertNotNull($decision, 'Precondition: agent-loop must project a resolvable Attention.');

        return [
            'revision' => (string) $decision->contractRevision,
            'execution_plan_digest' => $decision->executionPlanDigest,
            'attempt' => (string) $decision->attempt,
            'candidate_revision' => $decision->candidateRevision,
            'head_commit' => $decision->headCommit ?? '',
        ];
    }

    private function createTaskWithPendingAttention(string $taskId, StageOutcome $outcome, string $message): Application
    {
        $app = new Application($this->root, dirname(__DIR__, 2) . '/templates');
        $created = $app->handle(new Request('POST', '/board/new', body: [
            '_csrf' => (new CsrfTokenManager())->token(),
            'card_id' => $taskId,
            'title' => 'Worker execution task',
            'lane' => 'BACKLOG',
            'status' => 'todo',
            'summary' => 'Execute worker under governance',
            'task_brief' => 'Execute Worker::run',
            'validation' => 'php -l src/Worker.php',
            'priority' => '2',
            'assignee' => 'dev',
        ]));
        self::assertSame(303, $created->status);

        $contracts = new TaskContractStore($this->root);
        $contracts->create(
            taskId: $taskId,
            goal: 'Execute worker correctly.',
            scope: ['src/Worker.php'],
            nonGoals: ['no api changes'],
            validation: ['php -l src/Worker.php'],
            plannedBy: 'planner',
            baseCommit: trim($this->git('rev-parse HEAD')),
        );
        $contract = $contracts->load($taskId);
        $contracts->approve($taskId, 'maintainer', $contract->revision);

        self::assertSame(0, $this->frontDoor('enter', $taskId));

        $gateway = new ExecutionGateway($this->root);
        $projection = $gateway->projection($taskId);
        $stageId = $projection->currentStageId ?? 'investigate';
        $bundle = $gateway->prepareStage($taskId, $stageId);

        $result = new StageResult(
            submissionId: 'sub:' . bin2hex(random_bytes(6)),
            taskId: $taskId,
            runId: $bundle->runId,
            contractRevision: $bundle->contractRevision,
            executionPlanDigest: $bundle->executionPlanDigest,
            stageId: $stageId,
            attempt: 1,
            outcome: $outcome,
            candidateRevision: $bundle->candidateRevision,
            artifactReferences: [],
            validationReferences: [],
            summary: $message,
        );
        $gateway->submitStageResult($result);

        return $app;
    }

    private function frontDoor(string $command, string $taskId): int
    {
        ob_start();
        try {
            return (new HostFrontDoorApplication($this->root))->run($command, [$taskId, '--format=json']);
        } finally {
            ob_end_clean();
        }
    }

    private function git(string $arguments): string
    {
        $output = shell_exec('cd ' . escapeshellarg($this->root) . ' && git ' . $arguments . ' 2>&1');

        return is_string($output) ? $output : '';
    }

    private function main(string $body): string
    {
        $start = strpos($body, '<main');
        $end = strpos($body, '</main>');
        self::assertNotFalse($start);
        self::assertNotFalse($end);

        return substr($body, $start, $end - $start);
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
            is_dir($full) && !is_link($full) ? $this->removeDirectory($full) : unlink($full);
        }
        rmdir($path);
    }
}
