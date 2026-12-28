<?php

declare(strict_types=1);

namespace voku\AgentUi\Tests\Integration;

use RuntimeException;
use voku\AgentLoop\Workflow\HostFrontDoorCommand;
use voku\AgentLoop\Workflow\WorkflowApproveCommand;
use voku\AgentLoop\Workflow\WorkflowExecutionProfileCommand;
use voku\AgentLoop\Workflow\WorkflowPipelineCommand;
use voku\AgentLoop\Workflow\WorkflowPlanCommand;

/**
 * A real agent-loop Run with the standard profile, whose two reviews form a review round. Only agent-loop's own
 * commands move it, so a test sees the plan, the state and the results agent-loop writes. Used by the browser fixture
 * as well.
 */
final readonly class ReviewRoundFixture
{
    public function __construct(private string $root, private string $workspace, private string $taskId)
    {
    }

    /**
     * Approves the Contract, enters the Run and finishes its investigation.
     *
     * @param string $base the commit of the Git repository $root to start from; it contains src/Worker.php
     */
    public function start(string $base): void
    {
        [$root, $workspace, $taskId] = [$this->root, $this->workspace, $this->taskId];
        exec('git -C ' . escapeshellarg($root) . ' worktree add -q --detach ' . escapeshellarg($workspace) . ' ' . escapeshellarg($base) . ' 2>&1', $output, $status);
        if ($status !== 0) {
            throw new RuntimeException(implode("\n", $output));
        }
        $this->quietly(fn(): int => (new WorkflowPlanCommand($root))->run([
            $taskId, '--by', 'planner', '--file', 'src/Worker.php', '--goal', 'Change the worker.',
            '--validation', 'php -l src/Worker.php', '--base-commit', $base,
        ]));
        $this->quietly(fn(): int => (new WorkflowApproveCommand($root))->run([$taskId, '--revision', '1', '--by', 'maintainer']));
        $this->quietly(fn(): int => (new WorkflowExecutionProfileCommand($root))->run([$taskId, '--profile', 'standard', '--by', 'maintainer']));
        $this->quietly(fn(): int => (new HostFrontDoorCommand($root))->run('enter', [$taskId, '--format=json']));
        $this->submit(['--outcome', 'completed']);
    }

    /** Builds the $number-th candidate; agent-loop validates it, which opens the review round. */
    public function build(int $number): void
    {
        file_put_contents($this->workspace . '/src/Worker.php', "<?php\nfinal class Worker { public int \$x = " . $number . "; }\n");
        $this->submit(['--outcome', 'completed', '--context-id', 'ctx:build-' . $number, '--auto-verify']);
    }

    public function review(string $stageId, string $outcome, int $number): void
    {
        $this->submit([
            '--stage', $stageId, '--outcome', $outcome, '--artifact', 'src/Worker.php',
            '--summary', 'Fixture verdict.', '--context-id', 'ctx:' . $stageId . '-' . $number,
        ]);
    }

    /** @param list<string> $arguments */
    private function submit(array $arguments): void
    {
        $this->quietly(fn(): int => (new WorkflowPipelineCommand($this->root))->run(['submit', $this->taskId, ...$arguments, '--workspace', $this->workspace, '--format=json']));
    }

    /** @param callable(): int $command */
    private function quietly(callable $command): void
    {
        $level = ob_get_level();
        ob_start();
        try {
            $status = $command();
            $output = (string) ob_get_contents();
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
        }
        if ($status !== 0) {
            throw new RuntimeException('agent-loop refused a fixture step: ' . $output);
        }
    }
}
