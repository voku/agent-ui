<?php

declare(strict_types=1);

namespace voku\AgentUi\Feature\Task;

use InvalidArgumentException;
use RuntimeException;
use voku\AgentLoop\Workflow\TaskContract;
use voku\AgentLoop\Workflow\TaskContractStore;
use voku\AgentUi\Http\FlashNotice;
use voku\AgentUi\Http\Request;
use voku\AgentUi\Http\Response;
use voku\AgentUi\Integration\AgentKanban\BoardProjectionGateway;
use voku\AgentUi\Integration\AgentKanban\CardMutationGateway;
use voku\AgentUi\Integration\AgentLoop\HumanDecisionGateway;
use voku\AgentUi\Integration\AgentLoop\TaskTransparencyGateway;
use voku\AgentUi\Integration\AgentLoop\WorkflowProjectionReader;
use voku\AgentUi\Integration\AgentLoopRunner\RunnerGateway;
use voku\AgentUi\Integration\AgentMap\MapProjectionGateway;
use voku\AgentUi\Integration\AgentRecallCompiler\ContextExplanationGateway;
use voku\AgentUi\Runtime\TerminalCockpit;
use voku\AgentUi\Runtime\TerminalCockpitStatus;
use voku\AgentUi\Security\CsrfTokenManager;
use voku\AgentUi\View\TemplateRenderer;

final readonly class TaskAction
{
    public function __construct(
        private BoardProjectionGateway $board,
        private WorkflowProjectionReader $workflow,
        private HumanDecisionGateway $decisions,
        private RunnerGateway $runner,
        private ContextExplanationGateway $context,
        private TaskTransparencyGateway $transparency,
        private CardMutationGateway $cardMutation,
        private MapProjectionGateway $map,
        private TaskContextComposer $taskContext,
        private CsrfTokenManager $csrf,
        private TemplateRenderer $templates,
        private FlashNotice $notice = new FlashNotice(),
        private ?TerminalCockpit $terminal = null,
    ) {
    }

    public function __invoke(string $taskId): Response
    {
        $card = $this->board->card($taskId);
        $observedAttention = $this->decisions->pendingAttentionObservation($taskId);

        try {
            $workflow = $this->workflow->task($taskId);
        } catch (RuntimeException $exception) {
            // The execution owner may still know about a real pending Attention
            // when the broader manifest projection cannot be built. Show only
            // that independently observed fact; do not invent a next action or
            // expose a decision mutation without a fresh governed projection.
            $attention = $observedAttention->attention;
            if (!$observedAttention->available || $attention === null) {
                throw $exception;
            }
            if ($attention->taskId !== $card->id) {
                throw new RuntimeException('Attention and Kanban card belong to different tasks.', previous: $exception);
            }

            return Response::html($this->templates->render('task/attention-unavailable', [
                'card' => $card,
                'attention' => $attention,
            ]));
        }

        $transparency = $this->transparency->task($taskId);
        $contract = $this->decisions->contract($taskId);
        $humanDecisions = $this->decisions->available($taskId);
        $pendingAttention = $observedAttention->attention;

        return Response::html($this->templates->render('task/index', [
            'card' => $card,
            'workflow' => $workflow,
            'human_decisions' => $humanDecisions,
            'decision_card' => $workflow->decisionCard,
            'pending_attention' => $pendingAttention,
            // Null Attention is only confirmed absence while the owner read
            // succeeded; keep the distinction visible on the task page.
            'attention_available' => $observedAttention->available,
            'contract' => $contract,
            'contract_delta' => $this->contractDelta($taskId, $contract, $workflow->nextAction, $workflow->nextActionKind),
            'runner' => $this->runner->observeStatus($taskId),
            'terminal' => $this->terminal?->status($taskId) ?? new TerminalCockpitStatus(TerminalCockpitStatus::DISABLED),
            'context_explanation' => $this->context->task($taskId),
            'context_coverage' => $transparency->context,
            'task_transparency' => $transparency,
            'csrf_token' => $this->csrf->token(),
            'task_context' => $this->taskContext->fromOwnerSnapshots($card, $workflow, $humanDecisions, $pendingAttention),
        ]));
    }

    /** Contract approval comparison is owned by the current Loop projection. */
    private function contractDelta(
        string $taskId,
        ?TaskContract $contract,
        string $nextAction,
        string $nextActionKind,
    ): ?ContractRevisionDelta {
        if ($contract === null) {
            return null;
        }

        $presentation = $this->decisions->contractApprovalPresentation($taskId, $nextAction, $nextActionKind);
        if ($presentation === null || $presentation->previousRevision === null) {
            return null;
        }

        return ContractRevisionDelta::fromPresentation($presentation);
    }

    public function edit(string $taskId): Response
    {
        $card = $this->board->card($taskId);
        if ($card->archived) {
            throw new InvalidArgumentException('agent-kanban holds ' . $taskId . ' in its archive, which is read-only. Restore the card with agent-kanban to edit it.');
        }
        $lanes = $this->cardMutation->availableLanes($card->boardId);

        return Response::html($this->templates->render('task/edit', [
            'card' => $card,
            'lanes' => $lanes,
            'csrf_token' => $this->csrf->token(),
            'task_context' => $this->taskContext->forCard($card),
        ]));
    }

    public function update(string $taskId, Request $request): Response
    {
        $this->csrf->assertValid($request->body['_csrf'] ?? null);

        $card = $this->board->card($taskId);
        $title = $this->required($request, 'title', 500);
        $lane = $this->optionalString($request, 'lane');
        $status = $this->optionalString($request, 'status');
        $summary = $this->optionalString($request, 'summary') ?? '';
        $taskBrief = $this->optionalString($request, 'task_brief') ?? '';
        $nextAction = $this->optionalString($request, 'next_action') ?? '';
        $validation = $this->optionalString($request, 'validation') ?? '';
        $assignee = $this->optionalString($request, 'assignee');
        $expectedRevision = $this->optionalString($request, 'expected_revision');

        $priority = null;
        if (isset($request->body['priority']) && $request->body['priority'] !== '') {
            $p = (int) $request->body['priority'];
            if ($p >= 1 && $p <= 5) {
                $priority = $p;
            }
        }

        if ($lane !== null && $lane !== $card->lane) {
            $this->cardMutation->move($taskId, $lane, actor: $assignee, expectedRevision: $expectedRevision);
            $updatedCard = $this->board->card($taskId);
            $expectedRevision = $updatedCard->revision;
        }

        $this->cardMutation->update(
            $taskId,
            title: $title,
            status: $status,
            summary: $summary,
            taskBrief: $taskBrief,
            nextAction: $nextAction,
            validation: $validation,
            priority: $priority,
            assignee: $assignee,
            expectedRevision: $expectedRevision,
        );

        $this->notice->record(sprintf('Card %s updated successfully.', $taskId));

        return Response::redirect('/task/' . rawurlencode($taskId));
    }

    public function move(string $taskId, Request $request): Response
    {
        $this->csrf->assertValid($request->body['_csrf'] ?? null);

        $targetLane = $this->required($request, 'target_lane', 50);
        $actor = $this->optionalString($request, 'actor');
        $expectedRevision = $this->optionalString($request, 'expected_revision');

        $this->cardMutation->move($taskId, $targetLane, actor: $actor, expectedRevision: $expectedRevision);

        $this->notice->record($actor === null
            ? sprintf('Card %s moved to %s.', $taskId, $targetLane)
            : sprintf('Card %s moved to %s by %s.', $taskId, $targetLane, $actor));

        $returnTo = $this->optionalString($request, 'return_to');
        $redirectTarget = ($returnTo !== null && str_starts_with($returnTo, '/') && !str_starts_with($returnTo, '//') && !str_contains($returnTo, '\\') && preg_match('/[\x00-\x1F\x7F]/', $returnTo) !== 1)
            ? $returnTo
            : '/task/' . rawurlencode($taskId);

        return Response::redirect($redirectTarget);
    }

    /**
     * Archive the card in the named human's name. agent-kanban records the disposition and
     * `Archived by`; agent-loop reads them and settles the task's open Run at its next command.
     */
    public function archive(string $taskId, Request $request): Response
    {
        $this->csrf->assertValid($request->body['_csrf'] ?? null);

        $disposition = $this->required($request, 'disposition', 20);
        if (!in_array($disposition, ['completed', 'dropped'], true)) {
            throw new InvalidArgumentException('The archive disposition must be completed or dropped.');
        }
        $archivedBy = $this->required($request, 'actor', 200);
        if (preg_match('/[\r\n\t]/', $archivedBy) === 1) {
            throw new InvalidArgumentException('The archiving name must be one line.');
        }
        $expectedRevision = $this->optionalString($request, 'expected_revision');

        $this->cardMutation->archive($taskId, $disposition, $archivedBy, expectedRevision: $expectedRevision);

        $this->notice->record(sprintf('Card %s archived as %s by %s.', $taskId, $disposition, $archivedBy));

        return Response::redirect('/task/' . rawurlencode($taskId));
    }

    /**
     * Bring an archived card back to the board in the named human's name. agent-kanban records
     * `Restored by` and `Restored at`; agent-loop leaves a card a named human restored after the
     * task's Run closed, and a later Run of the task archives it again as usual.
     */
    public function restore(string $taskId, Request $request): Response
    {
        $this->csrf->assertValid($request->body['_csrf'] ?? null);

        $restoredBy = $this->required($request, 'actor', 200);
        if (preg_match('/[\r\n\t]/', $restoredBy) === 1) {
            throw new InvalidArgumentException('The restoring name must be one line.');
        }
        $expectedRevision = $this->optionalString($request, 'expected_revision');

        $this->cardMutation->restore($taskId, $restoredBy, expectedRevision: $expectedRevision);

        $this->notice->record(sprintf('Card %s restored by %s.', $taskId, $restoredBy));

        return Response::redirect('/task/' . rawurlencode($taskId));
    }

    public function claim(string $taskId, Request $request): Response
    {
        $this->csrf->assertValid($request->body['_csrf'] ?? null);

        $actor = $this->required($request, 'actor', 200);
        $moveToDoing = ($request->body['move_to_doing'] ?? '') === '1';
        $expectedRevision = $this->optionalString($request, 'expected_revision');

        $this->cardMutation->claim($taskId, $actor, moveToDoing: $moveToDoing, expectedRevision: $expectedRevision);

        $this->notice->record(sprintf('Card %s claimed by %s.', $taskId, $actor));

        return Response::redirect('/task/' . rawurlencode($taskId));
    }

    public function release(string $taskId, Request $request): Response
    {
        $this->csrf->assertValid($request->body['_csrf'] ?? null);

        $actor = $this->required($request, 'actor', 200);
        $expectedRevision = $this->optionalString($request, 'expected_revision');

        $this->cardMutation->release($taskId, $actor, expectedRevision: $expectedRevision);

        $this->notice->record(sprintf('Card %s claim released.', $taskId));

        return Response::redirect('/task/' . rawurlencode($taskId));
    }

    public function contractView(string $taskId): Response
    {
        $card = $this->board->card($taskId);
        $contract = $this->decisions->contract($taskId);

        return Response::html($this->templates->render('task/contract', [
            'card' => $card,
            'contract' => $contract,
            'scope_impact' => ContractScopeImpact::compose($this->map, $contract),
            'map_readiness' => $this->map->readiness(),
            'csrf_token' => $this->csrf->token(),
            'task_context' => $this->taskContext->forCard($card),
        ]));
    }

    public function contractPropose(string $taskId, Request $request): Response
    {
        $this->csrf->assertValid($request->body['_csrf'] ?? null);

        $goal = $this->required($request, 'goal', 1000);
        $plannedBy = $this->required($request, 'planned_by', 200);
        $action = ($request->body['contract_action'] ?? '') === 'revise' ? 'revise' : 'propose';

        $scope = $this->splitLines((string) ($request->body['scope'] ?? ''));
        $nonGoals = $this->splitLines((string) ($request->body['non_goals'] ?? ''));
        $validation = $this->splitLines((string) ($request->body['validation'] ?? ''));
        $acceptance = $this->splitLines((string) ($request->body['acceptance_criteria'] ?? ''));

        if ($action === 'revise') {
            $replan = $request->body['replan_rejected_revision'] ?? null;
            try {
                $contract = $this->decisions->reviseContract(
                    taskId: $taskId,
                    goal: $goal,
                    scope: $scope,
                    nonGoals: $nonGoals,
                    validation: $validation,
                    plannedBy: $plannedBy,
                    acceptanceCriteria: $acceptance,
                    replanRejectedRevision: is_string($replan) && preg_match('/^[1-9][0-9]*$/D', $replan) === 1 ? (int) $replan : null,
                );
            } catch (RuntimeException $exception) {
                if ($exception->getCode() !== TaskContractStore::REPLANNING_REQUIRES_HUMAN_DECISION) {
                    throw $exception;
                }
                // The owner refused: a human rejected this revision and nobody decided to re-plan it.
                throw new InvalidArgumentException($exception->getMessage(), 0, $exception);
            }
        } else {
            $contract = $this->decisions->proposeContract(
                taskId: $taskId,
                goal: $goal,
                scope: $scope,
                nonGoals: $nonGoals,
                validation: $validation,
                plannedBy: $plannedBy,
                acceptanceCriteria: $acceptance,
            );
        }

        $this->notice->record(sprintf('Contract revision %d proposed and awaiting approval.', $contract->revision));

        return Response::redirect('/task/' . rawurlencode($taskId));
    }

    /**
     * @return list<string>
     */
    private function splitLines(string $raw): array
    {
        return array_values(array_filter(
            array_map('trim', preg_split('/\r?\n/', $raw) ?: []),
            static fn(string $line): bool => $line !== '',
        ));
    }

    private function required(Request $request, string $key, int $maxLength): string
    {
        $value = trim($request->body[$key] ?? '');
        if ($value === '' || strlen($value) > $maxLength || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value) === 1) {
            throw new InvalidArgumentException(sprintf('%s must be a non-empty value of at most %d bytes.', $key, $maxLength));
        }

        return $value;
    }

    private function optionalString(Request $request, string $key): ?string
    {
        $value = trim($request->body[$key] ?? '');
        if ($value === '') {
            return null;
        }
        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value) === 1) {
            throw new InvalidArgumentException(sprintf('%s contains invalid characters.', $key));
        }

        return $value;
    }
}
