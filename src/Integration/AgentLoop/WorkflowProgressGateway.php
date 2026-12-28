<?php

declare(strict_types=1);

namespace voku\AgentUi\Integration\AgentLoop;

use Throwable;
use voku\AgentLoop\Execution\ExecutionFlowProjector;
use voku\AgentLoop\Run\RunManifestProjector;
use voku\AgentLoop\Run\RunProgressProjector;
use voku\AgentLoop\Workflow\WorkflowTaskId;

/** Read-only adapter for the Loop-owned per-task workflow progress projection. */
final readonly class WorkflowProgressGateway
{
    public function __construct(private string $projectRoot)
    {
    }

    public function task(string $taskId): WorkflowProgressSnapshot
    {
        $validated = new WorkflowTaskId($taskId);
        $manifest = (new RunManifestProjector($this->projectRoot))->project($validated->value);
        $progress = (new RunProgressProjector())->projectManifest($manifest);

        $publication = null;
        $pipeline = $manifest->references['execution_plan']['pipeline'] ?? null;
        if (is_array($pipeline) && ($pipeline['state'] ?? null) === 'in_progress' && ($pipeline['current_stage'] ?? null) === 'verify') {
            $publication = $this->publication(new \voku\AgentLoop\Workflow\WorkflowPipelineCommand($this->projectRoot), $validated->value, $manifest->runId);
        }

        $flow = null;
        $graphUnreadable = false;
        try {
            $flow = (new ExecutionFlowProjector())->forTask($this->projectRoot, $validated->value);
        } catch (Throwable $exception) {
            // agent-loop refuses to read a damaged plan or state. The page stays usable and says so.
            $graphUnreadable = true;
            error_log('agent-ui has no workflow graph for ' . $validated->value . ': ' . $exception->getMessage());
        }

        return WorkflowProgressSnapshot::fromOwner(
            $progress,
            DecisionCardSnapshot::fromManifest($this->projectRoot, $manifest),
            $publication,
            $flow === null ? null : WorkflowGraphSnapshot::fromOwner($flow),
            $graphUnreadable,
        );
    }

    /** @return array{workflow: string, candidate_tree: string, base_commit: string, instruction: string, restriction: string}|null */
    private function publication(object $owner, string $taskId, string $runId): ?array
    {
        // Loop 0.21.36 has no host projection. Never infer publication authority from the stage.
        $read = [$owner, 'pendingPublication'];
        $view = is_callable($read) ? $read($taskId, $runId) : null;
        if (!is_array($view) || !is_string($view['workflow'] ?? null) || !is_string($view['candidate_tree'] ?? null)
            || !is_string($view['base_commit'] ?? null) || !is_string($view['instruction'] ?? null) || !is_string($view['restriction'] ?? null)) {
            return null;
        }

        return $view;
    }
}
