<?php

declare(strict_types=1);

namespace voku\AgentUi\Integration\AgentLoop;

use InvalidArgumentException;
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

        // Only the single-task read builds the card and the hints; list pages never show them.
        return $this->snapshot(
            $manifest,
            DecisionCardSnapshot::fromManifest($this->projectRoot, $manifest),
            $this->developerHints($manifest),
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

    /**
     * Project a card list against one owner read snapshot.
     *
     * agent-loop shares its expensive observations (artifact digests, session
     * scan, Map readiness) for the duration of one batch only, so a page that
     * lists many cards no longer repeats them per card. Invalid task ids and
     * runtime projection failures map to null so one bad card never hides the
     * others. Programming errors are deliberately not downgraded to absence.
     *
     * @param list<string> $taskIds
     * @return array<string, WorkflowSnapshot|null> keyed by task id, in input order
     */
    public function tasks(array $taskIds): array
    {
        $valid = [];
        foreach ($taskIds as $taskId) {
            try {
                $valid[$taskId] = (new WorkflowTaskId($taskId))->value;
            } catch (InvalidArgumentException) {
                // Rendered as unprojectable below.
            }
        }

        $projector = new RunManifestProjector($this->projectRoot);
        $manifests = [];
        try {
            foreach ($projector->projectMany(array_values($valid)) as $manifest) {
                $manifests[$manifest->taskId] = $manifest;
            }
        } catch (RuntimeException) {
            // A data/runtime projection failure may abort the batch. Re-project
            // one by one so only the affected card is lost; programming errors
            // such as TypeError remain visible to the caller.
            foreach ($valid as $value) {
                try {
                    $manifests[$value] = $projector->project($value);
                } catch (RuntimeException) {
                    // Unprojectable card: stays null.
                }
            }
        }

        $snapshots = [];
        foreach ($taskIds as $taskId) {
            $value = $valid[$taskId] ?? null;
            $snapshots[$taskId] = $value !== null && isset($manifests[$value]) ? $this->snapshot($manifests[$value]) : null;
        }

        return $snapshots;
    }

    /** @param ?list<array{surface: string, activity: string, entry_points: list<string>, authority: string}> $developerHints */
    private function snapshot(RunManifest $manifest, ?DecisionCardSnapshot $decisionCard = null, ?array $developerHints = []): WorkflowSnapshot
    {
        return new WorkflowSnapshot(
            taskId: $manifest->taskId,
            runId: $manifest->runId,
            mode: $manifest->mode,
            state: $manifest->state,
            references: $manifest->references,
            disagreements: $manifest->disagreements,
            nextAction: $manifest->nextAction,
            nextActionKind: $manifest->nextActionKind,
            decisionCard: $decisionCard,
            developerHints: $developerHints,
        );
    }
}
