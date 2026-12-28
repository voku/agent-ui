<?php

declare(strict_types=1);

namespace voku\AgentUi\Feature\Task;

use InvalidArgumentException;
use RuntimeException;
use Throwable;
use voku\AgentLoop\Execution\AttentionRequest;
use voku\AgentLoop\Workflow\TaskContract;
use voku\AgentLoop\Workflow\WorkflowHumanDecisionProjection;
use voku\AgentUi\Http\RequestRejected;
use voku\AgentUi\Http\Response;
use voku\AgentUi\Integration\AgentKanban\BoardProjectionGateway;
use voku\AgentUi\Integration\AgentKanban\CardSnapshot;
use voku\AgentUi\Integration\AgentLoop\HumanDecisionGateway;
use voku\AgentUi\Integration\AgentLoop\WorkflowProgressGateway;
use voku\AgentUi\Integration\AgentLoop\WorkflowProgressSnapshot;
use voku\AgentUi\Integration\AgentLoopRunner\RunnerGateway;
use voku\AgentUi\Security\CsrfTokenManager;
use voku\AgentUi\View\Presentation;
use voku\AgentUi\View\TemplateRenderer;

final readonly class WorkflowProgressAction
{
    private const int MAXIMUM_STEPS = 100;
    private const int MAXIMUM_REFRESH_BYTES = 262144;

    /** The graph's share of a refresh. A larger one is left out, so it never holds back a decision or the next action. */
    private const int MAXIMUM_REFRESH_GRAPH_BYTES = 65536;

    /**
     * The CSP sandbox for owner-rendered pages: an opaque origin with no network,
     * forms or navigation, so the owner's own inline scripts can run but cannot
     * read this control plane's session or act on its behalf.
     */
    private const string OWNER_PAGE_POLICY = "sandbox allow-scripts; default-src 'none'; script-src 'unsafe-inline'; style-src 'unsafe-inline'; img-src data:; base-uri 'none'; form-action 'none'; frame-ancestors 'self'";

    public function __construct(
        private BoardProjectionGateway $board,
        private WorkflowProgressGateway $progress,
        private HumanDecisionGateway $decisions,
        private RunnerGateway $runner,
        private CsrfTokenManager $csrf,
        private TaskContextComposer $taskContext,
        private TemplateRenderer $templates,
    ) {
    }

    public function __invoke(string $taskId): Response
    {
        $card = $this->board->card($taskId);
        $decisions = $this->decisions->available($taskId);
        $contract = $this->decisions->contract($taskId);
        $pendingAttention = $this->decisions->pendingAttention($taskId);
        $progress = $this->progress->task($taskId);
        $decisionHtml = $this->decisionHtml($card, $progress, $decisions, $contract, $pendingAttention);
        $briefHtml = $this->briefHtml($card, $progress, $decisions, $contract, $pendingAttention);

        return Response::html($this->templates->render('task/progress', [
            'card' => $card,
            'progress' => $progress,
            'decision_html' => $decisionHtml,
            'brief_html' => $briefHtml,
            'graph_html' => $this->graphHtml($progress),
            // The owner's own signal; the badge must not be inferred from markup.
            'human_waiting' => $decisions->actions !== [] || $pendingAttention !== null || $progress->decisionCard !== null,
            'runner' => $this->runner->observeStatus($taskId),
            'csrf_token' => $this->csrf->token(),
            'task_context' => $this->taskContext->forCard($card),
        ]));
    }

    /**
     * agent-loop's disposable human review page, served as an isolated document.
     *
     * The CSP sandbox gives the owner's HTML an opaque origin with no network,
     * forms or navigation, so its own small script can run but cannot read this
     * control plane's session or act on its behalf. The HTML is not authority:
     * decisions are still recorded only through the typed forms of the workspace.
     */
    public function reviewHtml(string $taskId): Response
    {
        $html = $this->decisions->reviewHtml($taskId);
        if ($html === null) {
            throw new RequestRejected('agent-loop has no human review page for this task in its current state.');
        }

        return new Response($html, 200, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Cache-Control' => 'no-store',
            'Content-Security-Policy' => self::OWNER_PAGE_POLICY,
        ]);
    }

    /**
     * The agent-written decision explanation agent-loop saved for the task, as
     * the owner renders it (Mermaid diagrams included), served as an isolated
     * document like the review page. A stale or unlinked explanation is marked
     * by agent-loop on the page itself.
     */
    public function explanationHtml(string $taskId, ?string $digest = null): Response
    {
        $html = $this->decisions->explanationHtml($taskId, $digest);
        if ($html === null) {
            throw new RequestRejected('agent-loop has no saved decision explanation for this task.');
        }

        return new Response($html, 200, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Cache-Control' => 'no-store',
            'Content-Security-Policy' => self::OWNER_PAGE_POLICY,
        ]);
    }

    /** A bounded, read-only refresh of the same owner projections as the page. */
    public function json(string $taskId): Response
    {
        $headers = ['Cache-Control' => 'no-store'];
        try {
            $card = $this->board->card($taskId);
        } catch (InvalidArgumentException) {
            return Response::json(['error' => 'Task not found.'], 404, $headers);
        } catch (Throwable $exception) {
            error_log('agent-ui workflow refresh failed: ' . $exception->getMessage());

            return Response::json(['error' => 'Workflow projection unavailable.'], 503, $headers);
        }

        try {
            $progress = $this->progress->task($taskId);
            $decisions = $this->decisions->available($taskId);
            if ($progress->taskId !== $card->id || $decisions->taskId !== $card->id) {
                throw new RuntimeException('Workflow projections refer to different tasks.');
            }
            if (count($progress->steps) > self::MAXIMUM_STEPS) {
                throw new RuntimeException('Workflow progress exceeds the refresh limit.');
            }

            $steps = [];
            $seenIds = [];
            foreach ($progress->steps as $step) {
                if ($step->id === '' || isset($seenIds[$step->id])) {
                    throw new RuntimeException('Workflow progress contains an empty or duplicate step identity.');
                }
                $seenIds[$step->id] = true;
                $steps[] = [
                    'id' => $step->id,
                    'label' => $step->label,
                    'status' => $step->status,
                    'status_label' => $this->templates->stateLabel($step->status),
                    'owner' => $step->owner,
                    'reason' => $step->reason,
                ];
            }

            $contract = $this->decisions->contract($taskId);
            $pendingAttention = $this->decisions->pendingAttention($taskId);
            $decisionHtml = $this->decisionHtml($card, $progress, $decisions, $contract, $pendingAttention);
            $briefHtml = $this->briefHtml($card, $progress, $decisions, $contract, $pendingAttention);
            $graphHtml = $this->refreshGraphHtml($progress);
            $response = Response::json([
                'schema_version' => 1,
                'task_id' => $progress->taskId,
                'state' => $progress->state,
                'state_label' => $this->templates->stateLabel($progress->state),
                'state_tone' => Presentation::tone($progress->state),
                'next_action' => $progress->nextAction,
                'next_action_kind' => $progress->nextActionKind,
                'next_action_kind_label' => $this->templates->stateLabel($progress->nextActionKind),
                'next_action_kind_tone' => Presentation::tone($progress->nextActionKind),
                'next_action_hint' => $this->templates->nextActionHint($progress->nextActionKind),
                'has_human_decision' => $decisions->actions !== [] || $pendingAttention !== null || $progress->decisionCard !== null,
                'decision_html' => $decisionHtml,
                'decision_digest' => hash('sha256', $decisionHtml),
                'brief_html' => $briefHtml,
                'brief_digest' => hash('sha256', $briefHtml),
                'graph_html' => $graphHtml,
                'graph_digest' => hash('sha256', $graphHtml),
                'steps' => $steps,
            ], headers: $headers);

            if (strlen($response->body) > self::MAXIMUM_REFRESH_BYTES) {
                throw new RuntimeException('Workflow progress exceeds the refresh size limit.');
            }

            return $response;
        } catch (Throwable $exception) {
            error_log('agent-ui workflow refresh failed: ' . $exception->getMessage());

            return Response::json(['error' => 'Workflow projection unavailable.'], 503, $headers);
        }
    }

    private function refreshGraphHtml(WorkflowProgressSnapshot $progress): string
    {
        $html = $this->graphHtml($progress);

        // The size counts as JSON, which escapes the quotes of the markup.
        return strlen(json_encode($html, JSON_THROW_ON_ERROR)) <= self::MAXIMUM_REFRESH_GRAPH_BYTES
            ? $html
            : $this->templates->render('task/_workflow-graph', ['graph' => null, 'graph_too_large' => true]);
    }

    private function graphHtml(WorkflowProgressSnapshot $progress): string
    {
        return $this->templates->render('task/_workflow-graph', ['graph' => $progress->graph, 'graph_unreadable' => $progress->graphUnreadable]);
    }

    private function briefHtml(
        CardSnapshot $card,
        WorkflowProgressSnapshot $progress,
        WorkflowHumanDecisionProjection $decisions,
        ?TaskContract $contract,
        ?AttentionRequest $pendingAttention = null,
    ): string {
        return $this->templates->render('task/_workflow-brief', [
            'card' => $card,
            'progress' => $progress,
            'human_decisions' => $decisions,
            'contract' => $contract,
            'pending_attention' => $pendingAttention,
        ]);
    }

    private function decisionHtml(
        CardSnapshot $card,
        WorkflowProgressSnapshot $progress,
        WorkflowHumanDecisionProjection $decisions,
        ?TaskContract $contract,
        ?AttentionRequest $pendingAttention = null,
    ): string {
        return $this->templates->render('task/_progress-decision', [
            'task_id' => $card->id,
            'human_decisions' => $decisions,
            'decision_card' => $progress->decisionCard,
            'decision_explanation' => $this->decisions->explanation($card->id),
            'contract' => $contract,
            'pending_attention' => $pendingAttention,
            'attention_decision' => $pendingAttention === null ? null : $this->decisions->attentionDecision($card->id),
            'attention_history' => $this->decisions->attentionResolutions($card->id),
            'head_commit' => $this->decisions->headCommit(),
            'csrf_token' => $this->csrf->token(),
        ]);
    }
}
