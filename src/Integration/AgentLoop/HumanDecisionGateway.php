<?php

declare(strict_types=1);

namespace voku\AgentUi\Integration\AgentLoop;

use Throwable;
use voku\AgentLoop\Execution\AttentionRequest;
use voku\AgentLoop\Execution\AttentionResolution;
use voku\AgentLoop\Execution\ExecutionGateway;
use voku\AgentLoop\GitWorkTree;
use voku\AgentLoop\Workflow\TaskContract;
use voku\AgentLoop\Workflow\TaskContractStore;
use voku\AgentLoop\Workflow\WorkflowAttentionProjection;
use voku\AgentLoop\Workflow\WorkflowContractApprovalPresentation;
use voku\AgentLoop\Workflow\WorkflowHumanDecisionProjection;
use voku\AgentLoop\Workflow\WorkflowHumanDecisionProjector;
use voku\AgentLoop\Workflow\WorkflowHumanDecisionService;
use voku\AgentLoop\Workflow\WorkflowHumanReviewCommand;
use voku\AgentUi\Http\RequestRejected;

final readonly class HumanDecisionGateway
{
    private WorkflowHumanDecisionService $service;
    private TaskContractStore $contractStore;
    private WorkflowHumanDecisionProjector $approvalProjector;

    public function __construct(private string $projectRoot)
    {
        $this->service = new WorkflowHumanDecisionService($projectRoot);
        $this->contractStore = new TaskContractStore($projectRoot);
        $this->approvalProjector = new WorkflowHumanDecisionProjector($projectRoot);
    }

    public function contract(string $taskId): ?TaskContract
    {
        return $this->contractStore->find($taskId);
    }

    /**
     * @param list<string> $scope
     * @param list<string> $nonGoals
     * @param list<string> $validation
     * @param list<string> $acceptanceCriteria
     */
    public function proposeContract(
        string $taskId,
        string $goal,
        array $scope,
        array $nonGoals,
        array $validation,
        string $plannedBy,
        array $acceptanceCriteria = [],
    ): TaskContract {
        return $this->contractStore->create(
            taskId: $taskId,
            goal: $goal,
            scope: $scope,
            nonGoals: $nonGoals,
            validation: $validation,
            plannedBy: $plannedBy,
            acceptanceCriteria: $acceptanceCriteria,
        );
    }

    /**
     * @param list<string> $scope
     * @param list<string> $nonGoals
     * @param list<string> $validation
     * @param list<string> $acceptanceCriteria
     */
    public function reviseContract(
        string $taskId,
        string $goal,
        array $scope,
        array $nonGoals,
        array $validation,
        string $plannedBy,
        array $acceptanceCriteria = [],
        ?int $replanRejectedRevision = null,
    ): TaskContract {
        // agent-loop enforces the rejection gate; the UI only forwards the human's
        // explicit decision to re-plan exactly this rejected revision (agent-loop#1241).
        // The form restates only these fields. agent-loop keeps everything else the
        // current revision declares (tags, surfaces, anchors, operating prompts, base
        // commit, pre-review list, still-valid observations), read and written under
        // its own lock (agent-loop#1546).
        return $this->contractStore->reviseKeeping(
            taskId: $taskId,
            goal: $goal,
            scope: $scope,
            validation: $validation,
            plannedBy: $plannedBy,
            nonGoals: $nonGoals,
            acceptanceCriteria: $acceptanceCriteria,
            replanRejectedRevision: $replanRejectedRevision,
        );
    }

    /**
     * The archived Contract revisions this task's current revision replaced.
     *
     * agent-loop owns the archive and its ordering; the UI never reads the
     * history directory itself.
     *
     * @return list<TaskContract> oldest first
     */
    public function supersededRevisions(string $taskId): array
    {
        return $this->contractStore->supersededRevisions($taskId);
    }

    public function contractApprovalPresentation(
        string $taskId,
        string $nextAction,
        string $nextActionKind,
    ): ?WorkflowContractApprovalPresentation {
        return $this->approvalProjector->projectContractApprovalPresentation($taskId, $nextAction, $nextActionKind);
    }

    public function available(string $taskId): WorkflowHumanDecisionProjection
    {
        return $this->service->availableActions($taskId);
    }

    /**
     * The repository HEAD a human reviews a decision against.
     *
     * The value is only echoed back to agent-loop, which refuses the decision
     * when HEAD moved; the UI never compares commits itself.
     */
    public function headCommit(): ?string
    {
        try {
            return GitWorkTree::headCommit($this->projectRoot);
        } catch (Throwable) {
            return null;
        }
    }

    /** @return list<string|null> Optional trailing owner parameters, absent on older Loop releases. */
    private static function context(?string $digest): array
    {
        return $digest === null ? [] : [null, $digest];
    }

    /**
     * `$contractSha256` is the TaskContract::contentSha256() of the Contract the page showed: agent-loop refuses the
     * approval when the current Contract holds other content under the same revision.
     */
    public function approve(string $taskId, string $actor, int $expectedRevision, ?string $expectedHead = null, ?string $digest = null, ?string $contractSha256 = null): void
    {
        if ($expectedRevision < 1) {
            throw new RequestRejected('A positive expected Contract revision is required.');
        }

        try {
            $this->service->approveContract($taskId, $actor, $expectedRevision, $expectedHead, null, $digest, contractSha256: $contractSha256);
        } catch (\RuntimeException $exception) {
            throw new RequestRejected('Contract approval refused by agent-loop: %s', [$exception->getMessage()], $exception);
        }
    }

    public function reject(string $taskId, string $actor, int $expectedRevision, string $reason, ?string $expectedHead = null, ?string $digest = null): void
    {
        if ($expectedRevision < 1) {
            throw new RequestRejected('A positive expected Contract revision is required.');
        }

        try {
            $this->service->rejectContract($taskId, $actor, $expectedRevision, $reason, $expectedHead, ...self::context($digest));
        } catch (\RuntimeException $exception) {
            throw new RequestRejected('Contract rejection refused by agent-loop: %s', [$exception->getMessage()], $exception);
        }
    }

    /**
     * A change request ends the candidate revision like a rejection, with
     * agent-loop recording `rejection_kind` = `change_request`.
     */
    public function requestChanges(string $taskId, string $actor, int $expectedRevision, string $reason, ?string $expectedHead = null, ?string $digest = null): void
    {
        if ($expectedRevision < 1) {
            throw new RequestRejected('A positive expected Contract revision is required.');
        }

        try {
            $this->service->requestContractChanges($taskId, $actor, $expectedRevision, $reason, $expectedHead, ...self::context($digest));
        } catch (\RuntimeException $exception) {
            throw new RequestRejected('Change request refused by agent-loop: %s', [$exception->getMessage()], $exception);
        }
    }

    /**
     * The owner-rendered human review page, or null when agent-loop cannot
     * render one for the current task state. The HTML is a disposable view,
     * never decision authority.
     */
    public function reviewHtml(string $taskId): ?string
    {
        try {
            return (new WorkflowHumanReviewCommand($this->projectRoot))->render($taskId);
        } catch (Throwable) {
            return null;
        }
    }

    /** The explanation agent-loop saved for the task, or null when none is saved. */
    public function explanation(string $taskId): ?DecisionExplanationSnapshot
    {
        return DecisionExplanationSnapshot::forTask($this->projectRoot, $taskId);
    }

    /**
     * The owner-rendered explanation page, or null when none is saved or
     * agent-loop cannot render it. The HTML is a reading aid, never authority.
     */
    public function explanationHtml(string $taskId, ?string $digest = null): ?string
    {
        return DecisionExplanationSnapshot::html($this->projectRoot, $taskId, $digest);
    }

    public function acknowledgeReview(string $taskId, string $reportSha256, string $actor): void
    {
        try {
            $this->service->acknowledgeReview($taskId, $reportSha256, $actor);
        } catch (\RuntimeException $exception) {
            throw new RequestRejected('Review acknowledgement refused by agent-loop: %s', [$exception->getMessage()], $exception);
        }
    }

    public function recordLearning(
        string $taskId,
        string $decision,
        string $actor,
        string $reason,
        ?string $followUpRef,
    ): void {
        try {
            $this->service->recordLearning($taskId, $decision, $actor, $reason, followUpRef: $followUpRef);
        } catch (\RuntimeException $exception) {
            throw new RequestRejected('Learning decision refused by agent-loop: %s', [$exception->getMessage()], $exception);
        }
    }

    public function pendingAttention(string $taskId): ?AttentionRequest
    {
        return $this->pendingAttentionObservation($taskId)->attention;
    }

    /**
     * An unavailable owner projection is not proof that no decision is pending.
     */
    public function pendingAttentionObservation(string $taskId): PendingAttentionObservation
    {
        try {
            $attention = (new ExecutionGateway($this->projectRoot))->observePendingAttention($taskId);

            return new PendingAttentionObservation($attention);
        } catch (Throwable) {
            return new PendingAttentionObservation(null, false);
        }
    }

    /**
     * The exact owner state a human reviews before resolving Attention:
     * identity, Contract revision, scope, plan digest, attempt and HEAD.
     */
    public function attentionDecision(string $taskId): ?WorkflowAttentionProjection
    {
        try {
            return $this->service->pendingAttention($taskId);
        } catch (Throwable) {
            return null;
        }
    }

    /** @return list<AttentionResolution> oldest first, as agent-loop orders them */
    public function attentionResolutions(string $taskId): array
    {
        try {
            return $this->service->attentionResolutions($taskId);
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Resolve the Attention the human reviewed, and only that one.
     *
     * The reviewed identity comes back from the form. It must still match the
     * owner's current projection; agent-loop then re-checks the same identity
     * under its own locks, so a stale page cannot resolve a newer interruption.
     *
     * @param array{contract_revision: int, execution_plan_digest: string, attempt: int, candidate_revision: string, head_commit: ?string} $reviewed
     */
    public function resolveAttention(string $taskId, string $attentionId, string $actor, ?string $response, array $reviewed): void
    {
        $attentionId = trim($attentionId);
        if ($attentionId === '') {
            throw new RequestRejected('A non-empty attention ID is required.');
        }
        $actor = trim($actor);
        if ($actor === '') {
            throw new RequestRejected('A non-empty actor is required to resolve Attention.');
        }

        try {
            $current = $this->service->pendingAttention($taskId);
        } catch (Throwable $exception) {
            throw new RequestRejected('Attention is no longer current: %s', [$exception->getMessage()], $exception);
        }
        if ($current === null
            || $current->attention->id !== $attentionId
            || $current->contractRevision !== $reviewed['contract_revision']
            || !hash_equals($current->executionPlanDigest, $reviewed['execution_plan_digest'])
            || $current->attempt !== $reviewed['attempt']
            || $current->candidateRevision !== $reviewed['candidate_revision']
            || $current->headCommit !== $reviewed['head_commit']) {
            throw new RequestRejected('The Attention you reviewed has changed; reload the workspace before resolving it.');
        }

        try {
            $this->service->resolveAttention($taskId, $attentionId, $actor, $response, $current);
        } catch (Throwable $exception) {
            throw new RequestRejected('Attention resolution refused by agent-loop: %s', [$exception->getMessage()], $exception);
        }
    }
}
