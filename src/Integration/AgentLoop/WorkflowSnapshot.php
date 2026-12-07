<?php

declare(strict_types=1);

namespace voku\AgentUi\Integration\AgentLoop;

/**
 * UI read model projected verbatim from agent-loop-owned lifecycle output.
 *
 * @phpstan-type Reference array<string, mixed>
 * @phpstan-type Disagreement array{code: string, owner: string, message: string}
 */
final readonly class WorkflowSnapshot
{
    /**
     * @param array<string, Reference> $references
     * @param list<Disagreement> $disagreements
     */
    public function __construct(
        public string $taskId,
        public string $runId,
        public string $mode,
        public string $state,
        public array $references,
        public array $disagreements,
        public string $nextAction,
        public string $nextActionKind,
        /** agent-loop's decision card, read only for single-task projections. */
        public ?DecisionCardSnapshot $decisionCard = null,
        /**
         * agent-loop's advisory developer hints (ContractSurface), read only for single-task
         * projections: empty when the owner offers none, null when it could not be read.
         *
         * @var ?list<array{surface: string, activity: string, entry_points: list<string>, authority: string}>
         */
        public ?array $developerHints = [],
    ) {
    }
}
