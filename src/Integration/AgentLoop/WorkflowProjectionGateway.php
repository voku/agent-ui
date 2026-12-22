<?php

declare(strict_types=1);

namespace voku\AgentUi\Integration\AgentLoop;

use RuntimeException;
use voku\AgentLoop\Run\RunManifest;
use voku\AgentLoop\Run\RunManifestProjector;
use voku\AgentLoop\Workflow\ContractSurface;
use voku\AgentLoop\Workflow\WorkflowTaskId;

final readonly class WorkflowProjectionGateway implements WorkflowProjectionReader
{
    public function __construct(private string $projectRoot)
    {
    }

    public function task(string $taskId): WorkflowSnapshot
    {
        $validated = new WorkflowTaskId($taskId);

        $manifest = (new RunManifestProjector($this->projectRoot))->project($validated->value);

        return new WorkflowSnapshot(
            taskId: $manifest->taskId,
            runId: $manifest->runId,
            mode: $manifest->mode,
            state: $manifest->state,
            references: $manifest->references,
            disagreements: $manifest->disagreements,
            nextAction: $manifest->nextAction,
            nextActionKind: $manifest->nextActionKind,
            decisionCard: DecisionCardSnapshot::fromManifest($this->projectRoot, $manifest),
            developerHints: $this->developerHints($manifest),
        );
    }

    /**
     * The owner's advisory hints for a complete Run, none in any other state. agent-loop throws
     * when the Contract exists but cannot be read; the hints are advisory, so that reads as
     * "unavailable" (null) and never hides the rest of the task.
     *
     * @return ?list<array{surface: string, activity: string, entry_points: list<string>, authority: string}>
     */
    private function developerHints(RunManifest $manifest): ?array
    {
        try {
            return ContractSurface::developerHintsForManifest($this->projectRoot, $manifest);
        } catch (RuntimeException) {
            return null;
        }
    }
}
