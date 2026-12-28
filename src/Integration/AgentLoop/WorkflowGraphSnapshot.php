<?php

declare(strict_types=1);

namespace voku\AgentUi\Integration\AgentLoop;

use voku\AgentLoop\Execution\ExecutionFlow;
use voku\AgentLoop\Execution\ExecutionFlowRoute;
use voku\AgentLoop\Execution\ExecutionFlowStage;
use voku\AgentLoop\Execution\ExecutionFlowTransition;

/**
 * Presentation copy of agent-loop's ExecutionFlow: the stages of the frozen plan, the routes it allows and the routes
 * the Run took. agent-ui adds no connection of its own; which reviews are open or parallel is copied, not derived.
 */
final readonly class WorkflowGraphSnapshot
{
    /**
     * @param list<array{id: string, kind: string, role: string|null, round: bool, status: string, attempt: int|null}> $stages
     * @param list<array{from: string, to: string|null, outcome: string, human_only: bool}> $routes a null target is the end of the plan
     * @param list<array{stage: string, attempt: int, outcome: string, at: string, routes: list<int>}> $transitions
     *        accepted results in order; `routes` indexes into $routes and is empty when the Run did not move
     * @param string|null $attention the Attention kind agent-loop reports, or null when the Run is not waiting
     */
    public function __construct(
        public string $runId,
        public string $profile,
        public array $stages,
        public array $routes,
        public array $transitions,
        public bool $complete,
        public ?string $attention = null,
    ) {
    }

    public static function fromOwner(ExecutionFlow $flow): self
    {
        return new self(
            $flow->runId,
            $flow->profile->value,
            array_map(static fn(ExecutionFlowStage $stage): array => [
                'id' => $stage->id,
                'kind' => $stage->kind->value,
                'role' => $stage->roleId,
                'round' => $stage->reviewRound,
                'status' => $stage->status->value,
                'attempt' => $stage->attempt,
            ], $flow->stages),
            array_map(static fn(ExecutionFlowRoute $route): array => [
                'from' => $route->from,
                'to' => $route->to,
                'outcome' => $route->outcome->value,
                'human_only' => $route->humanOnly,
            ], $flow->routes),
            array_map(static fn(ExecutionFlowTransition $transition): array => [
                'stage' => $transition->stageId,
                'attempt' => $transition->attempt,
                'outcome' => $transition->outcome->value,
                'at' => $transition->acceptedAt,
                'routes' => $transition->routes,
            ], $flow->transitions),
            $flow->complete,
            $flow->attention?->value,
        );
    }

    /** @return array<int, int> how often the Run took each route, by its index in $routes */
    public function takenCounts(): array
    {
        return array_count_values(array_merge(...array_column($this->transitions, 'routes')));
    }
}
