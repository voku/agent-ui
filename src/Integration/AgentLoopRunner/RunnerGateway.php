<?php

declare(strict_types=1);

namespace voku\AgentUi\Integration\AgentLoopRunner;

use InvalidArgumentException;
use RuntimeException;
use voku\AgentLoop\Execution\ExecutionBinding;
use voku\AgentLoop\Execution\ExecutionGateway;
use voku\AgentLoopRunner\Application\RunnerControlService;
use voku\AgentLoopRunner\Application\RunnerStatus;
use voku\AgentUi\Http\RequestRejected;

final readonly class RunnerGateway implements RunnerGatewayInterface
{
    public function __construct(private string $projectRoot)
    {
    }

    public function observe(string $taskId): RunnerSnapshot
    {
        if (!$this->installed()) {
            return RunnerSnapshot::notInstalled();
        }

        try {
            return RunnerSnapshot::fromObservation($this->service()->observedAttempt($taskId))
                ->boundTo($this->currentExecutionBinding($taskId));
        } catch (RuntimeException $exception) {
            return RunnerSnapshot::diagnostic($exception->getMessage());
        }
    }

    /**
     * Loop's typed read-only binding; it never prepares a plan or state. An
     * unavailable binding (corrupt or drifted owner state) is not proof of
     * anything, so the observation becomes unverified, never current.
     */
    private function currentExecutionBinding(string $taskId): ?ExecutionBinding
    {
        try {
            return (new ExecutionGateway($this->projectRoot))->observeCurrentExecutionBinding($taskId);
        } catch (RuntimeException|InvalidArgumentException) {
            return null;
        }
    }

    public function status(string $taskId): RunnerSnapshot
    {
        if (!$this->installed()) {
            return RunnerSnapshot::notInstalled();
        }

        try {
            return RunnerSnapshot::fromStatus($this->service()->status($taskId));
        } catch (RuntimeException $exception) {
            return RunnerSnapshot::diagnostic($exception->getMessage());
        }
    }

    /**
     * The Runner status for a page rendered on GET. It reads agent-loop's
     * projection without preparing it (RunnerControlService::observeStatus()),
     * so viewing a task never creates an ExecutionPlan or ExecutionState.
     * Nothing prepared yet is said as such, with no control offered; a control
     * itself still goes through status() and its legality check on POST.
     */
    public function observeStatus(string $taskId): RunnerSnapshot
    {
        if (!$this->installed()) {
            return RunnerSnapshot::notInstalled();
        }

        try {
            $status = $this->service()->observeStatus($taskId);
        } catch (RuntimeException $exception) {
            return RunnerSnapshot::diagnostic($exception->getMessage());
        }

        return $status === null
            ? RunnerSnapshot::diagnostic('agent-loop has not prepared execution for this task yet, so no Runner control is offered. agent-loop enter prepares it.')
            : RunnerSnapshot::fromStatus($status);
    }

    public function run(string $taskId): void
    {
        $service = $this->service();
        $this->assertAllowed($service->status($taskId), RunnerStatus::RUN);
        $service->run($taskId);
    }

    public function resume(string $taskId): void
    {
        $service = $this->service();
        $this->assertAllowed($service->status($taskId), RunnerStatus::RESUME);
        $service->resume($taskId);
    }

    public function cancel(string $taskId): void
    {
        $service = $this->service();
        $this->assertAllowed($service->status($taskId), RunnerStatus::CANCEL);
        $service->cancel($taskId);
    }

    public function isInstalled(): bool
    {
        return $this->installed();
    }

    private function installed(): bool
    {
        return class_exists(RunnerControlService::class);
    }

    private function service(): RunnerControlService
    {
        if (!$this->installed()) {
            throw new RequestRejected('agent-loop-runner is not installed for this project.');
        }

        return new RunnerControlService($this->projectRoot);
    }

    private function assertAllowed(RunnerStatus $status, string $control): void
    {
        if (!$status->allows($control)) {
            throw new RequestRejected('Runner control is no longer available in the current owner projection: %s.', [$control]);
        }
    }
}
