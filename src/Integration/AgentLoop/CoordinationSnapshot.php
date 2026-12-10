<?php

declare(strict_types=1);

namespace voku\AgentUi\Integration\AgentLoop;

/**
 * agent-loop's workspace-wide coordination view (`workflow status --all`), copied verbatim from
 * `WorkflowCoordinationProjector`. Groups keep the owner's names and order; the UI adds no grouping,
 * next action or authority of its own.
 *
 * Every entry field is the owner's value; a missing or unexpected value is null or empty, never a guessed one.
 *
 * @phpstan-type CoordinationEntry array{
 *     task_id: string,
 *     run_id: string|null,
 *     contract_revision: int|null,
 *     board: array{card_id: string, lane: string}|null,
 *     claim: array{actor: string, expires_at: string|null, expired: bool}|null,
 *     sessions: list<array{session_id: string, status: string, claimed_by: string|null}>,
 *     state: string|null,
 *     next_action_kind: string|null,
 *     next_action: string|null,
 *     next_action_invocation: array{executable: string, arguments: list<string>, template: bool}|null,
 *     blockers: list<array{code: string, owner: string, message: string}>,
 *     disagreements: list<array{code: string, owner: string, message: string}>,
 *     decision_title: string|null,
 *     decision_card: DecisionCardSnapshot|null,
 *     error: string|null
 * }
 */
final readonly class CoordinationSnapshot
{
    /**
     * @param array<string, int> $counts owner group => task count
     * @param array<string, list<CoordinationEntry>> $groups owner group => entries, in owner order
     * @param list<array{source: string, error: string}> $unreadableSources
     */
    public function __construct(
        public string $observedAt,
        public string $hostRuntime,
        public string $note,
        public array $counts,
        public array $groups,
        public array $unreadableSources,
        public string $workspaceAttribution = 'unknown',
    ) {
    }
}
