<?php

declare(strict_types=1);

namespace voku\AgentUi\Integration\AgentLoop;

/**
 * What the board shows of agent-loop's coordination view (`workflow status --all`), copied verbatim from
 * `WorkflowCoordinationProjector`. Groups keep the owner's names and order; the UI adds no grouping,
 * next action or authority of its own.
 *
 * Every entry field is the owner's value; a missing or unexpected value is null or empty, never a guessed one.
 *
 * @phpstan-type CoordinationEntry array{
 *     task_id: string,
 *     board: array{card_id: string, lane: string}|null,
 *     next_action: string|null,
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
     * @param array<string, list<CoordinationEntry>> $groups owner group => entries, in owner order
     * @param list<array{source: string, error: string}> $unreadableSources
     */
    public function __construct(
        public array $groups,
        public array $unreadableSources,
    ) {
    }
}
