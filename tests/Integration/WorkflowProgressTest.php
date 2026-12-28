<?php

declare(strict_types=1);

namespace voku\AgentUi\Tests\Integration;

use PHPUnit\Framework\TestCase;
use voku\AgentLoop\Workflow\TaskContract;
use voku\AgentLoop\Workflow\TaskContractStore;
use voku\AgentLoop\Workflow\WorkflowHumanDecisionProjection;
use voku\AgentUi\Application\Application;
use voku\AgentUi\Feature\Task\TaskContextComposer;
use voku\AgentUi\Http\Request;
use voku\AgentUi\Integration\AgentKanban\BoardProjectionGateway;
use voku\AgentUi\Integration\AgentLoop\DecisionCardSnapshot;
use voku\AgentUi\Integration\AgentLoop\HumanDecisionGateway;
use voku\AgentUi\Integration\AgentLoop\TaskTransparencyGateway;
use voku\AgentUi\Integration\AgentLoop\WorkflowProgressGateway;
use voku\AgentUi\Integration\AgentLoop\WorkflowProgressSnapshot;
use voku\AgentUi\Integration\AgentLoop\WorkflowProgressStepSnapshot;
use voku\AgentUi\Integration\AgentLoop\WorkflowProjectionGateway;
use voku\AgentUi\Integration\AgentLoopRunner\RunnerGateway;
use voku\AgentUi\Integration\AgentRecallCompiler\ContextExplanationGateway;
use voku\AgentUi\View\TemplateRenderer;

final class WorkflowProgressTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $_SESSION = [];
        $this->root = sys_get_temp_dir() . '/agent_ui_workflow_progress_' . bin2hex(random_bytes(6));
        mkdir($this->root . '/.agent-loop/todo/cards', 0o775, true);
        file_put_contents($this->root . '/.agent-loop/todo/board.md', "# Board Metadata\n\n- **Project prefix:** UI\n");
        $this->writeCard('UI-36', 'Workflow progress fixture');
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        $this->removeDir($this->root);
        parent::tearDown();
    }

    public function testProgressShowsAndRecordsOnlyTheOwnerProjectedContractApproval(): void
    {
        $contracts = new TaskContractStore($this->root);
        $contracts->create(
            'UI-36',
            'Show governed workflow progress without moving authority into agent-ui.',
            ['src/Feature/Task'],
            ['no workflow percentage'],
            ['composer ci'],
            'planner',
            acceptanceCriteria: ['Contract approval is recordable from the workflow view.'],
        );

        $app = new Application($this->root, dirname(__DIR__, 2) . '/templates');
        $before = $app->handle(new Request('GET', '/task/UI-36/progress'));

        self::assertSame(200, $before->status);
        self::assertStringContainsString('action="/task/UI-36/approve"', $before->body);
        self::assertStringContainsString('data-decision-brief', $before->body);
        self::assertStringContainsString('data-brief-choice', $before->body);
        self::assertStringContainsString('data-workflow-brief', $before->body);
        self::assertStringContainsString('Developer briefing', $before->body);
        self::assertStringContainsString('Not approved', $before->body);
        self::assertStringContainsString('href="#workflow-approval"', $before->body);
        self::assertStringContainsString('name="revision" value="1"', $before->body);
        self::assertStringContainsString('Show governed workflow progress without moving authority into agent-ui.', $before->body);
        self::assertStringContainsString('src/Feature/Task', $before->body);
        self::assertStringContainsString('composer ci', $before->body);
        self::assertStringContainsString('no workflow percentage', $before->body);
        self::assertStringContainsString('Contract approval is recordable from the workflow view.', $before->body);
        self::assertStringContainsString('data-workflow-graph', $before->body);
        self::assertStringContainsString('data-workflow-graph-empty', $before->body, 'Without a Run there is no plan, and the page invents none.');
        self::assertStringNotContainsString('data-wf-route=', $before->body);

        $csrf = $_SESSION['_agent_ui_csrf'] ?? null;
        self::assertIsString($csrf);

        $recorded = $app->handle(new Request(
            'POST',
            '/task/UI-36/approve',
            body: [
                '_csrf' => $csrf,
                'actor' => 'human-reviewer',
                'return_to' => 'progress',
                'revision' => '1',
            ],
        ));

        self::assertSame(303, $recorded->status);
        self::assertSame('/task/UI-36/progress', $recorded->headers['Location'] ?? null);
        $contract = $contracts->find('UI-36');
        self::assertNotNull($contract);
        self::assertSame(TaskContract::APPROVED, $contract->status);
        self::assertSame('human-reviewer', $contract->approvedBy);

        $after = $app->handle(new Request('GET', '/task/UI-36/progress'));
        self::assertStringNotContainsString('Approve Contract</button>', $after->body);
        self::assertStringContainsString('Approved revision 1', $after->body);
        self::assertStringNotContainsString('href="#workflow-approval"', $after->body);
    }

    public function testRefreshReturnsCurrentOwnerProgressAndUpdatedDecision(): void
    {
        $contracts = new TaskContractStore($this->root);
        $contracts->create(
            'UI-36',
            '<script>alert(1)</script> workflow goal',
            ['src/Feature/Task'],
            [],
            ['composer ci'],
            'planner',
        );
        $app = new Application($this->root, dirname(__DIR__, 2) . '/templates');
        $app->handle(new Request('GET', '/task/UI-36/progress'));

        $before = $app->handle(new Request('GET', '/task/UI-36/progress.json'));
        self::assertSame(200, $before->status);
        self::assertSame('no-store', $before->headers['Cache-Control'] ?? null);
        self::assertSame('application/json; charset=utf-8', $before->headers['Content-Type'] ?? null);
        $payload = json_decode($before->body, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);
        self::assertSame(1, $payload['schema_version']);
        self::assertSame('UI-36', $payload['task_id']);
        $owner = (new WorkflowProgressGateway($this->root))->task('UI-36');
        self::assertSame($owner->state, $payload['state']);
        self::assertSame($owner->nextAction, $payload['next_action']);
        self::assertSame($owner->nextActionKind, $payload['next_action_kind']);
        self::assertIsArray($payload['steps']);
        self::assertSame(
            array_map(static fn($step): string => $step->status, $owner->steps),
            array_column($payload['steps'], 'status'),
        );
        self::assertTrue($payload['has_human_decision']);
        self::assertIsString($payload['decision_html']);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $payload['decision_html']);
        self::assertStringNotContainsString('<script>alert(1)</script>', $payload['decision_html']);
        self::assertSame(hash('sha256', $payload['decision_html']), $payload['decision_digest']);
        self::assertIsString($payload['brief_html']);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $payload['brief_html']);
        self::assertStringNotContainsString('<script>alert(1)</script>', $payload['brief_html']);
        self::assertStringContainsString('Required validation (not a passing result)', $payload['brief_html']);
        self::assertSame(hash('sha256', $payload['brief_html']), $payload['brief_digest']);
        self::assertIsString($payload['graph_html']);
        self::assertSame(hash('sha256', $payload['graph_html']), $payload['graph_digest']);

        $csrf = $_SESSION['_agent_ui_csrf'] ?? null;
        self::assertIsString($csrf);
        $approval = $app->handle(new Request('POST', '/task/UI-36/approve', body: [
            '_csrf' => $csrf,
            'actor' => 'human-reviewer',
            'return_to' => 'progress',
            'revision' => '1',
        ]));
        self::assertSame(303, $approval->status);

        $after = $app->handle(new Request('GET', '/task/UI-36/progress.json'));
        self::assertSame(200, $after->status);
        $updated = json_decode($after->body, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($updated);
        $current = (new WorkflowProgressGateway($this->root))->task('UI-36');
        self::assertSame($current->nextAction, $updated['next_action']);
        self::assertNotSame($payload['decision_digest'], $updated['decision_digest']);
        self::assertNotSame($payload['brief_digest'], $updated['brief_digest']);
        self::assertIsString($updated['brief_html']);
        self::assertStringContainsString('Approved revision 1', $updated['brief_html']);
        self::assertIsString($updated['decision_html']);
        self::assertStringNotContainsString('Approve Contract</button>', $updated['decision_html']);
    }

    public function testExactOwnerReviewAndLearningDecisionsRenderAsHtmlForms(): void
    {
        $templates = new TemplateRenderer(dirname(__DIR__, 2) . '/templates');
        $digest = str_repeat('a', 64);
        $review = $templates->render('task/_progress-decision', [
            'task_id' => 'UI-36',
            'human_decisions' => new WorkflowHumanDecisionProjection(
                'UI-36',
                [WorkflowHumanDecisionProjection::ACKNOWLEDGE_REVIEW],
                $digest,
            ),
            'contract' => null,
            'csrf_token' => 'test-csrf',
        ]);

        self::assertStringContainsString('Review the exact report before acknowledging', $review);
        self::assertStringContainsString('action="/task/UI-36/review-ack"', $review);
        self::assertStringContainsString('name="report_sha256" value="' . $digest . '"', $review);
        self::assertStringContainsString('name="return_to" value="progress"', $review);
        self::assertStringContainsString('data-workflow-decision-form', $review);

        $learning = $templates->render('task/_progress-decision', [
            'task_id' => 'UI-36',
            'human_decisions' => new WorkflowHumanDecisionProjection(
                'UI-36',
                [WorkflowHumanDecisionProjection::RECORD_LEARNING],
                null,
            ),
            'contract' => null,
            'csrf_token' => 'test-csrf',
        ]);

        self::assertStringContainsString('Learning disposition', $learning);
        self::assertSame(2, substr_count($learning, 'action="/task/UI-36/learning"'));
        self::assertStringContainsString('name="decision" value="no_durable_learning"', $learning);
        self::assertStringContainsString('name="decision" value="follow_up_required"', $learning);
        self::assertStringContainsString('name="follow_up_ref"', $learning);
        self::assertStringNotContainsString('action="/task/UI-36/approve"', $learning);
    }

    public function testARejectOnlyContractDecisionRendersOnlyThePlainRejectFormOnTheProgressPanel(): void
    {
        $contract = $this->candidateContract();
        $html = $this->renderProgressDecision([WorkflowHumanDecisionProjection::REJECT_CONTRACT], $contract);

        self::assertStringContainsString('Reject this revision', $html);
        self::assertStringContainsString('action="/task/UI-36/reject"', $html);
        self::assertStringContainsString('name="_csrf" value="test-csrf"', $html);
        self::assertStringContainsString('<details class="decision-reject" open>', $html);
        self::assertStringContainsString('<input type="hidden" name="kind" value="rejection">', $html);
        self::assertStringNotContainsString('value="change_request"', $html);
        self::assertStringNotContainsString('action="/task/UI-36/approve"', $html);
        self::assertStringNotContainsString('Approve Contract</button>', $html);
    }

    public function testAnApprovableContractDecisionStillOffersApprovalAndBothRejectKinds(): void
    {
        $contract = $this->candidateContract();
        $html = $this->renderProgressDecision(
            [WorkflowHumanDecisionProjection::APPROVE_CONTRACT, WorkflowHumanDecisionProjection::REJECT_CONTRACT],
            $contract,
        );

        self::assertStringContainsString('Approve Contract</button>', $html);
        self::assertStringContainsString('<details class="decision-reject">', $html);
        self::assertStringContainsString('<summary>Request changes or reject this revision instead</summary>', $html);
        self::assertStringContainsString('name="kind" value="change_request" checked', $html);
        self::assertStringContainsString('name="kind" value="rejection"', $html);
        self::assertStringNotContainsString('<input type="hidden" name="kind" value="rejection">', $html);
    }

    public function testWithTheOwnerCardShownTheRestatedContractTermsAreFoldedAndTheFormsStayVisible(): void
    {
        $contract = $this->candidateContract();
        $actions = [WorkflowHumanDecisionProjection::APPROVE_CONTRACT, WorkflowHumanDecisionProjection::REJECT_CONTRACT];
        $card = [
            'schema_version' => '1.0',
            'type' => 'contract_approval',
            'language' => 'en',
            'requested_language' => 'en',
            'title' => 'Decision required: Contract approval',
            'question' => 'Approve Contract UI-36 revision 1?',
            'goal' => $contract->goal,
            'blocked' => 'All work on UI-36 waits on this decision.',
            'subject' => ['task_id' => 'UI-36', 'contract_revision' => 1],
            'why_now' => ['kind' => 'first_revision', 'summary' => 'Revision 1 is the first revision.', 'changes' => []],
            'may_change' => $contract->scope,
            'out_of_scope' => [],
            'proof' => [
                'validation' => ['state' => 'not_run', 'detail' => null, 'planned' => ['composer ci']],
                'review' => ['state' => 'not_run', 'detail' => null],
            ],
            'authorizes' => 'What approval authorizes: work only within the Contract scope.',
            'choices' => [['id' => 'approve', 'label' => 'Approve', 'effect' => 'Work may begin.', 'command' => null]],
            'unknown' => [],
        ];
        $ownerCard = DecisionCardSnapshot::fromOwnerArray($card);
        self::assertNotNull($ownerCard);

        $withCard = $this->renderProgressDecision($actions, $contract, $ownerCard);
        $withoutCard = $this->renderProgressDecision($actions, $contract);

        // The owner card states the goal once; the restated terms below it are closed reference.
        self::assertStringContainsString('<details data-progress-contract-terms style=', $withCard);
        self::assertStringContainsString('Approve Contract</button>', $withCard);
        self::assertStringContainsString('<details class="decision-reject">', $withCard);
        self::assertStringNotContainsString('<details data-progress-contract-terms open', $withCard);
        // Without an owner card the terms are the only statement of the decision, so they stay open.
        self::assertStringContainsString('<details data-progress-contract-terms open', $withoutCard);
        self::assertStringContainsString('Approve Contract</button>', $withoutCard);

        // No recordable action, or one without its data: the page says it has no form and names only what it shows.
        $noCommands = $this->renderProgressDecision([], $contract, $ownerCard);
        self::assertStringContainsString('This page has no form for this decision.', $noCommands);
        self::assertStringNotContainsString('stand below', $noCommands, 'no choice of this card has a command');
        $card['choices'][0]['command'] = 'agent-loop workflow approve UI-36';
        $cardOnly = $this->renderProgressDecision([], $contract, DecisionCardSnapshot::fromOwnerArray($card));
        self::assertStringContainsString('This page has no form for this decision. The commands that record it stand below', $cardOnly);
        self::assertStringContainsString('All choices, commands and recorded facts', $cardOnly);
        $neither = $this->renderProgressDecision([WorkflowHumanDecisionProjection::ACKNOWLEDGE_REVIEW], $contract);
        self::assertStringContainsString('This page has no form for this decision.', $neither);
        self::assertStringNotContainsString('stand below', $neither);
    }

    public function testARejectOnlyContractDecisionRendersThePlainRejectFormOnTheTaskPage(): void
    {
        $contract = $this->candidateContract();
        $html = $this->renderTaskPage([WorkflowHumanDecisionProjection::REJECT_CONTRACT], $contract);

        self::assertStringContainsString('Reject Contract revision 1', $html);
        self::assertStringContainsString('action="/task/UI-36/reject"', $html);
        self::assertStringContainsString('<input type="hidden" name="kind" value="rejection">', $html);
        self::assertStringContainsString('name="revision" value="1"', $html);
        self::assertStringNotContainsString('value="change_request"', $html);
        self::assertStringNotContainsString('action="/task/UI-36/approve"', $html);

        $approvable = $this->renderTaskPage(
            [WorkflowHumanDecisionProjection::APPROVE_CONTRACT, WorkflowHumanDecisionProjection::REJECT_CONTRACT],
            $contract,
        );
        self::assertStringContainsString('action="/task/UI-36/approve"', $approvable);
        self::assertStringNotContainsString('action="/task/UI-36/reject"', $approvable);
    }

    public function testBriefShowsPendingPublicationInsteadOfDefaultHint(): void
    {
        $progress = new WorkflowProgressSnapshot('UI-36', 'in_progress', 'status', 'command', [], pendingPublication: [
            'workflow' => '.github/workflows/ci.yml',
            'candidate_tree' => 'candidate-id',
            'base_commit' => 'base-id',
            'instruction' => 'remote-validation UI-36 --run <url>',
            'restriction' => 'Only this candidate',
        ]);
        $templates = new TemplateRenderer(dirname(__DIR__, 2) . '/templates');
        $html = $templates->render('task/_workflow-brief', [
            'card' => (new BoardProjectionGateway($this->root))->card('UI-36'),
            'progress' => $progress,
            'human_decisions' => new WorkflowHumanDecisionProjection('UI-36', [], null),
            'contract' => null,
        ]);
        foreach (['data-pending-publication', 'candidate-id', 'base-id', 'remote-validation UI-36 --run &lt;url&gt;', 'Only this candidate'] as $label) {
            self::assertStringContainsString($label, $html);
        }
        self::assertStringNotContainsString('workflow-brief__hint', $html);
    }

    public function testAReviewStageTheUiDoesNotKnowRendersVerbatimWithANeutralTone(): void
    {
        $templates = new TemplateRenderer(dirname(__DIR__, 2) . '/templates');
        $board = new BoardProjectionGateway($this->root);
        $card = $board->card('UI-36');
        $progress = new WorkflowProgressSnapshot(
            taskId: 'UI-36',
            state: 'awaiting_quorum',
            nextAction: 'wait for the <quorum> stage',
            nextActionKind: 'host_work',
            steps: [
                new WorkflowProgressStepSnapshot('correctness-review', 'Correctness review', 'done', 'agent-loop', null),
                new WorkflowProgressStepSnapshot('future-<review>', 'Future <review> stage', 'awaiting_quorum', 'agent-loop', 'needs 2 of 3'),
            ],
        );
        $composer = new TaskContextComposer($board, new WorkflowProjectionGateway($this->root), new HumanDecisionGateway($this->root));

        $html = $templates->render('task/progress', [
            'card' => $card,
            'task_context' => $composer->forCard($card),
            'progress' => $progress,
            'decision_html' => '',
            'brief_html' => '',
            'graph_html' => '',
        ]);

        self::assertStringContainsString('<strong>Future &lt;review&gt; stage</strong>', $html);
        self::assertStringContainsString('<span class="pill pill--neutral">awaiting quorum</span>', $html);
        self::assertStringContainsString('needs 2 of 3', $html);
        self::assertStringNotContainsString('<review>', $html);
        self::assertStringNotContainsString('<quorum>', $html);
    }

    public function testTheTaskPageShowsTheCardMetadataBoxOnlyWhenItHasSomethingToShow(): void
    {
        $app = new Application($this->root, dirname(__DIR__, 2) . '/templates');
        self::assertStringContainsString('data-task-card-meta', $app->handle(new Request('GET', '/task/UI-36'))->body);

        file_put_contents(
            $this->root . '/.agent-loop/todo/cards/UI-37.md',
            "# UI-37: No metadata\n\n- **Lane:** BACKLOG\n\n## Summary\n\nNo status, priority or assignee.\n",
        );
        $html = $app->handle(new Request('GET', '/task/UI-37'))->body;

        self::assertStringContainsString('UI-37', $html);
        self::assertStringNotContainsString('data-task-card-meta', $html);
    }

    public function testRefreshOfUnknownTaskIsAnUncacheableJsonError(): void
    {
        $app = new Application($this->root, dirname(__DIR__, 2) . '/templates');
        $response = $app->handle(new Request('GET', '/task/UI-999/progress.json'));

        self::assertSame(404, $response->status);
        self::assertSame('no-store', $response->headers['Cache-Control'] ?? null);
        self::assertSame(['error' => 'Task not found.'], json_decode($response->body, true, 512, JSON_THROW_ON_ERROR));
    }

    public function testRefreshReportsAnUnavailableOwnerProjection(): void
    {
        $contracts = new TaskContractStore($this->root);
        $contracts->create('UI-36', 'A task.', ['src'], [], ['composer ci'], 'planner');
        file_put_contents($contracts->path('UI-36'), '{invalid json');

        $app = new Application($this->root, dirname(__DIR__, 2) . '/templates');
        $response = $app->handle(new Request('GET', '/task/UI-36/progress.json'));

        self::assertSame(503, $response->status);
        self::assertSame('no-store', $response->headers['Cache-Control'] ?? null);
        self::assertSame(['error' => 'Workflow projection unavailable.'], json_decode($response->body, true, 512, JSON_THROW_ON_ERROR));
    }

    public function testRefreshEndpointDoesNotAcceptMutations(): void
    {
        $contracts = new TaskContractStore($this->root);
        $contracts->create('UI-36', 'A task.', ['src'], [], ['composer ci'], 'planner');
        $app = new Application($this->root, dirname(__DIR__, 2) . '/templates');

        $response = $app->handle(new Request('POST', '/task/UI-36/progress.json', body: ['actor' => 'unexpected']));

        self::assertSame(400, $response->status);
        self::assertSame(TaskContract::CANDIDATE, $contracts->find('UI-36')?->status);
    }

    public function testUnknownDecisionReturnTargetFailsBeforeRecordingApproval(): void
    {
        $contracts = new TaskContractStore($this->root);
        $contracts->create('UI-36', 'Bounded redirect.', ['src'], [], ['composer ci'], 'planner');

        $app = new Application($this->root, dirname(__DIR__, 2) . '/templates');
        $app->handle(new Request('GET', '/task/UI-36/progress'));
        $csrf = $_SESSION['_agent_ui_csrf'] ?? null;
        self::assertIsString($csrf);

        $response = $app->handle(new Request(
            'POST',
            '/task/UI-36/approve',
            body: [
                '_csrf' => $csrf,
                'actor' => 'human-reviewer',
                'return_to' => 'https://example.invalid/',
            ],
        ));

        self::assertSame(400, $response->status);
        self::assertStringContainsString('Unsupported human-decision return target.', $response->body);
        $contract = $contracts->find('UI-36');
        self::assertNotNull($contract);
        self::assertSame(TaskContract::CANDIDATE, $contract->status);
        self::assertNull($contract->approvedBy);
    }

    public function testApprovalRejectsAStaleRevisionSubmittedByTheForm(): void
    {
        $contracts = new TaskContractStore($this->root);
        $contracts->create('UI-36', 'Original goal.', ['src'], [], ['composer ci'], 'planner');
        $app = new Application($this->root, dirname(__DIR__, 2) . '/templates');
        $app->handle(new Request('GET', '/task/UI-36/progress'));
        $csrf = $_SESSION['_agent_ui_csrf'] ?? null;
        self::assertIsString($csrf);

        $contracts->revise('UI-36', 'Updated goal.', ['src'], [], ['composer ci'], 'planner');
        $response = $app->handle(new Request(
            'POST',
            '/task/UI-36/approve',
            body: [
                '_csrf' => $csrf,
                'actor' => 'human-reviewer',
                'return_to' => 'progress',
                'revision' => '1',
            ],
        ));

        self::assertSame(400, $response->status);
        self::assertStringContainsString('Contract revision changed since it was reviewed (reviewed 1, current 2)', $response->body);
        $contract = $contracts->find('UI-36');
        self::assertNotNull($contract);
        self::assertSame(2, $contract->revision);
        self::assertSame(TaskContract::CANDIDATE, $contract->status);
        self::assertNull($contract->approvedBy);
    }

    public function testApprovalBindsTheContractContentTheFormShowed(): void
    {
        $contracts = new TaskContractStore($this->root);
        $contracts->create('UI-36', 'Original goal.', ['src'], [], ['composer ci'], 'planner');
        $app = new Application($this->root, dirname(__DIR__, 2) . '/templates');
        $page = $app->handle(new Request('GET', '/task/UI-36/progress'))->body;
        $shown = $contracts->load('UI-36')->contentSha256();
        self::assertStringContainsString('name="contract_sha256" value="' . $shown . '"', $page);
        $csrf = $_SESSION['_agent_ui_csrf'] ?? null;
        self::assertIsString($csrf);

        $response = $app->handle(new Request('POST', '/task/UI-36/approve', body: [
            '_csrf' => $csrf,
            'actor' => 'human-reviewer',
            'return_to' => 'progress',
            'revision' => '1',
            'contract_sha256' => $shown,
        ]));

        self::assertSame(303, $response->status);
        $contract = $contracts->load('UI-36');
        self::assertSame(TaskContract::APPROVED, $contract->status);
        self::assertSame($shown, $contract->approvedContractSha256);
    }

    public function testTheTaskPageApproveFormNamesTheRevisionAndContentItShows(): void
    {
        $contracts = new TaskContractStore($this->root);
        $contracts->create('UI-36', 'Original goal.', ['src'], [], ['composer ci'], 'planner');

        $body = (new Application($this->root, dirname(__DIR__, 2) . '/templates'))->handle(new Request('GET', '/task/UI-36'))->body;

        $form = substr($body, (int) strpos($body, 'action="/task/UI-36/approve"'), 400);
        self::assertStringContainsString('name="revision" value="1"', $form);
        self::assertStringContainsString('name="contract_sha256" value="' . $contracts->load('UI-36')->contentSha256() . '"', $form);
    }

    public function testApprovalRefusesOtherContentUnderTheRevisionTheFormShowed(): void
    {
        $contracts = new TaskContractStore($this->root);
        $contracts->create('UI-36', 'Original goal.', ['src'], [], ['composer ci'], 'planner');
        $app = new Application($this->root, dirname(__DIR__, 2) . '/templates');
        $app->handle(new Request('GET', '/task/UI-36/progress'));
        $shown = $contracts->load('UI-36')->contentSha256();
        $csrf = $_SESSION['_agent_ui_csrf'] ?? null;
        self::assertIsString($csrf);

        // Another checkout's candidate under the same revision number, as an uncommitted .agent-loop/ allows.
        $path = $contracts->path('UI-36');
        $record = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($record);
        $record['goal'] = 'Delete the helper and its callers.';
        file_put_contents($path, json_encode($record, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        $response = $app->handle(new Request('POST', '/task/UI-36/approve', body: [
            '_csrf' => $csrf,
            'actor' => 'human-reviewer',
            'return_to' => 'progress',
            'revision' => '1',
            'contract_sha256' => $shown,
        ]));

        self::assertSame(400, $response->status);
        self::assertStringContainsString('has other content than the one that was reviewed', $response->body);
        $contract = $contracts->load('UI-36');
        self::assertSame(TaskContract::CANDIDATE, $contract->status);
        self::assertNull($contract->approvedBy);
    }

    public function testChangeRequestIsRecordedAsItsOwnKindThroughTheRejectForm(): void
    {
        $contracts = new TaskContractStore($this->root);
        $contracts->create('UI-36', 'Original goal.', ['src'], [], ['composer ci'], 'planner');
        $app = new Application($this->root, dirname(__DIR__, 2) . '/templates');
        $page = $app->handle(new Request('GET', '/task/UI-36/progress'));
        self::assertStringContainsString('name="kind" value="change_request" checked', $page->body);
        self::assertStringContainsString('name="kind" value="rejection"', $page->body);
        $csrf = $_SESSION['_agent_ui_csrf'] ?? null;
        self::assertIsString($csrf);

        $response = $app->handle(new Request('POST', '/task/UI-36/reject', body: [
            '_csrf' => $csrf,
            'actor' => 'human-reviewer',
            'return_to' => 'progress',
            'revision' => '1',
            'kind' => 'change_request',
            'reason' => 'Narrow the scope to src/Feature.',
        ]));

        self::assertSame(303, $response->status);
        $contract = $contracts->load('UI-36');
        self::assertSame(TaskContract::REJECTED, $contract->status);
        self::assertSame(TaskContract::CHANGE_REQUEST, $contract->rejectionKind);
        self::assertSame('Narrow the scope to src/Feature.', $contract->rejectionReason);
        self::assertSame('human-reviewer', $contract->rejectedBy);
    }

    public function testRejectFormRefusesAnUnknownDecisionKind(): void
    {
        $contracts = new TaskContractStore($this->root);
        $contracts->create('UI-36', 'Original goal.', ['src'], [], ['composer ci'], 'planner');
        $app = new Application($this->root, dirname(__DIR__, 2) . '/templates');
        $app->handle(new Request('GET', '/task/UI-36/progress'));
        $csrf = $_SESSION['_agent_ui_csrf'] ?? null;
        self::assertIsString($csrf);

        $response = $app->handle(new Request('POST', '/task/UI-36/reject', body: [
            '_csrf' => $csrf,
            'actor' => 'human-reviewer',
            'return_to' => 'progress',
            'revision' => '1',
            'kind' => 'approve',
            'reason' => 'Looks fine.',
        ]));

        self::assertSame(400, $response->status);
        self::assertSame(TaskContract::CANDIDATE, $contracts->load('UI-36')->status);
    }

    public function testApprovalRequiresRevisionBeforeCallingTheOwner(): void
    {
        $contracts = new TaskContractStore($this->root);
        $contracts->create('UI-36', 'Original goal.', ['src'], [], ['composer ci'], 'planner');
        $app = new Application($this->root, dirname(__DIR__, 2) . '/templates');
        $app->handle(new Request('GET', '/task/UI-36/progress'));
        $csrf = $_SESSION['_agent_ui_csrf'] ?? null;
        self::assertIsString($csrf);

        foreach ([null, '', '0', '-1', 'not-a-revision', str_repeat('9', 40)] as $revision) {
            $body = [
                '_csrf' => $csrf,
                'actor' => 'human-reviewer',
                'return_to' => 'progress',
            ];
            if ($revision !== null) {
                $body['revision'] = $revision;
            }

            $response = $app->handle(new Request('POST', '/task/UI-36/approve', body: $body));
            self::assertSame(400, $response->status);
            self::assertStringContainsString('A positive Contract revision is required', $response->body);
        }

        $contract = $contracts->find('UI-36');
        self::assertNotNull($contract);
        self::assertSame(1, $contract->revision);
        self::assertSame(TaskContract::CANDIDATE, $contract->status);
        self::assertNull($contract->approvedBy);
    }

    public function testMoveRedirectRefusesProtocolRelativeReturnTarget(): void
    {
        $app = new Application($this->root, dirname(__DIR__, 2) . '/templates');
        $app->handle(new Request('GET', '/task/UI-36/progress'));
        $csrf = $_SESSION['_agent_ui_csrf'] ?? null;
        self::assertIsString($csrf);

        $response = $app->handle(new Request(
            'POST',
            '/task/UI-36/move',
            body: [
                '_csrf' => $csrf,
                'target_lane' => 'READY',
                'return_to' => '//attacker.example/path',
            ],
        ));

        self::assertSame(303, $response->status);
        self::assertSame('/task/UI-36', $response->headers['Location'] ?? null);
    }

    private function candidateContract(): TaskContract
    {
        $contracts = new TaskContractStore($this->root);
        $contracts->create('UI-36', 'Original goal.', ['src'], [], ['composer ci'], 'planner');

        return $contracts->load('UI-36');
    }

    /** @param list<WorkflowHumanDecisionProjection::*> $actions */
    private function renderProgressDecision(array $actions, TaskContract $contract, ?DecisionCardSnapshot $decisionCard = null): string
    {
        return (new TemplateRenderer(dirname(__DIR__, 2) . '/templates'))->render('task/_progress-decision', [
            'task_id' => 'UI-36',
            'human_decisions' => new WorkflowHumanDecisionProjection('UI-36', $actions, null),
            'decision_card' => $decisionCard,
            'contract' => $contract,
            'csrf_token' => 'test-csrf',
        ]);
    }

    /**
     * The task page as TaskAction renders it, with the owner's decision projection replaced: a reject-only
     * projection needs a board that no longer wants the task, and then the page has no card to render.
     *
     * @param list<WorkflowHumanDecisionProjection::*> $actions
     */
    private function renderTaskPage(array $actions, TaskContract $contract): string
    {
        $board = new BoardProjectionGateway($this->root);
        $card = $board->card('UI-36');
        $workflow = (new WorkflowProjectionGateway($this->root))->task('UI-36');
        $decisions = new WorkflowHumanDecisionProjection('UI-36', $actions, null);
        $transparency = (new TaskTransparencyGateway($this->root))->task('UI-36');
        $composer = new TaskContextComposer($board, new WorkflowProjectionGateway($this->root), new HumanDecisionGateway($this->root));

        return (new TemplateRenderer(dirname(__DIR__, 2) . '/templates'))->render('task/index', [
            'card' => $card,
            'workflow' => $workflow,
            'human_decisions' => $decisions,
            'decision_card' => null,
            'pending_attention' => null,
            'attention_available' => true,
            'contract' => $contract,
            'contract_delta' => null,
            'runner' => (new RunnerGateway($this->root))->observeStatus('UI-36'),
            'context_explanation' => (new ContextExplanationGateway($this->root))->task('UI-36'),
            'context_coverage' => $transparency->context,
            'task_transparency' => $transparency,
            'csrf_token' => 'test-csrf',
            'task_context' => $composer->fromOwnerSnapshots($card, $workflow, $decisions, null),
        ]);
    }

    private function writeCard(string $id, string $title): void
    {
        file_put_contents(
            $this->root . '/.agent-loop/todo/cards/' . $id . '.md',
            '# ' . $id . ': ' . $title . "\n\n"
            . "- **Lane:** BACKLOG\n"
            . "- **Status:** todo\n\n"
            . "## Summary\n\n" . $title . "\n\n"
            . "## Agent Task Brief\n\nA brief required for the READY lane.\n",
        );
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            is_dir($path) ? $this->removeDir($path) : unlink($path);
        }
        rmdir($dir);
    }
}
