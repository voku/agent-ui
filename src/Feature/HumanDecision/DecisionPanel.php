<?php

declare(strict_types=1);

namespace voku\AgentUi\Feature\HumanDecision;

use voku\AgentUi\Integration\AgentLoop\DecisionCardSnapshot;
use voku\AgentUi\Integration\AgentLoop\HumanDecisionGateway;
use voku\AgentUi\Security\CsrfTokenManager;
use voku\AgentUi\View\TemplateRenderer;

/** The one decision block: the owner's brief, then the form that records the decision. */
final readonly class DecisionPanel
{
    public function __construct(
        private HumanDecisionGateway $decisions,
        private CsrfTokenManager $csrf,
        private TemplateRenderer $templates,
    ) {
    }

    /**
     * @param string $returnTo the board address the recorded decision returns to
     * @return ?string null when agent-loop has no decision for the task
     */
    public function html(string $taskId, ?DecisionCardSnapshot $decisionCard, string $returnTo): ?string
    {
        $available = $this->decisions->available($taskId);
        $pendingAttention = $this->decisions->pendingAttention($taskId);
        if ($decisionCard === null && $available->actions === [] && $pendingAttention === null) {
            return null;
        }

        return $this->templates->render('task/_progress-decision', [
            'task_id' => $taskId,
            'return_to' => $returnTo,
            'human_decisions' => $available,
            'decision_card' => $decisionCard,
            'decision_explanation' => $this->decisions->explanation($taskId),
            'contract' => $this->decisions->contract($taskId),
            'pending_attention' => $pendingAttention,
            'attention_decision' => $pendingAttention === null ? null : $this->decisions->attentionDecision($taskId),
            'attention_history' => [],
            'head_commit' => $this->decisions->headCommit(),
            'csrf_token' => $this->csrf->token(),
        ]);
    }
}
