<?php

declare(strict_types=1);

namespace voku\AgentUi\Runtime;

use RuntimeException;
use voku\AgentLoop\Workflow\TaskContract;
use voku\AgentLoop\Workflow\TaskContractStore;
use voku\AgentLoop\Workflow\WorkflowTaskId;

/** Read-only notification for a host that explicitly waits on one revision. */
final class ContractWait
{
    public static function run(string $root, string $taskId, int $revision, int $seconds): int
    {
        $store = new TaskContractStore($root);
        $deadline = hrtime(true) + $seconds * 1_000_000_000;
        $waiting = false;
        try {
            $task = new WorkflowTaskId($taskId);
            while (true) {
                clearstatcache();
                $contract = $store->load($task->value);
                if ($contract->revision !== $revision) {
                    fwrite(STDERR, "Contract revision changed. Refresh the task before continuing.\n");

                    return 3;
                }
                if ($contract->status === TaskContract::APPROVED) {
                    fwrite(STDERR, "Approved {$taskId} revision {$revision}. Recheck agent-loop before doing work.\n");

                    return 0;
                }
                if ($contract->status !== TaskContract::CANDIDATE) {
                    fwrite(STDERR, "Contract {$taskId} revision {$revision} was not approved. Refresh the task.\n");

                    return 3;
                }
                $remaining = $deadline - hrtime(true);
                if ($remaining <= 0) {
                    fwrite(STDERR, "Timed out waiting for {$taskId} revision {$revision}.\n");

                    return 2;
                }
                if (!$waiting) {
                    fwrite(STDERR, "Waiting for {$taskId} revision {$revision}…\n");
                    $waiting = true;
                }
                usleep((int) min(500000, $remaining / 1000));
            }
        } catch (RuntimeException|\InvalidArgumentException $exception) {
            fwrite(STDERR, $exception->getMessage() . "\n");

            return 1;
        }
    }
}
