<?php

declare(strict_types=1);

namespace voku\AgentUi\Tests\Integration;

use PHPUnit\Framework\TestCase;
use voku\AgentLoop\Workflow\TaskContractStore;

/**
 * A coding agent runs `agent-ui session wait TASK --revision=N && …` and continues only on exit code 0,
 * so 0 may never mean anything but "this exact revision is approved".
 */
final class ContractWaitTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/agent-ui-contract-wait-' . bin2hex(random_bytes(5));
        self::assertTrue(mkdir($this->root . '/src', 0o700, true));
        file_put_contents($this->root . '/src/Greeter.php', "<?php\n");
        (new TaskContractStore($this->root))->create(
            taskId: 'APP-1',
            goal: 'Greet more kindly.',
            scope: ['src/Greeter.php'],
            nonGoals: [],
            validation: ['php -l src/Greeter.php'],
            plannedBy: 'planner-agent',
        );
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    public function testAnUndecidedRevisionTimesOut(): void
    {
        [$exitCode, $stderr] = $this->wait(['--revision=1', '--timeout=1']);

        self::assertSame(2, $exitCode);
        self::assertSame("Waiting for APP-1 revision 1…\nTimed out waiting for APP-1 revision 1.\n", $stderr);
    }

    public function testAnApprovalGivenWhileWaitingEndsTheWait(): void
    {
        [$exitCode, $stderr] = $this->wait(['--revision=1', '--timeout=30'], function (): void {
            (new TaskContractStore($this->root))->approve('APP-1', 'test-human', 1);
        });

        self::assertSame(0, $exitCode, $stderr);
        self::assertStringContainsString('Approved APP-1 revision 1.', $stderr);
    }

    public function testAnotherRevisionIsNeverReportedAsApproved(): void
    {
        (new TaskContractStore($this->root))->approve('APP-1', 'test-human', 1);

        [$exitCode, $stderr] = $this->wait(['--revision=2']);

        self::assertSame(3, $exitCode);
        self::assertStringContainsString('Contract revision changed.', $stderr);
    }

    public function testARejectedRevisionEndsTheWaitWithoutApproval(): void
    {
        (new TaskContractStore($this->root))->reject('APP-1', 'test-human', 1, 'Not now.');

        [$exitCode, $stderr] = $this->wait(['--revision=1']);

        self::assertSame(3, $exitCode);
        self::assertStringContainsString('was not approved', $stderr);
    }

    public function testAMissingRevisionOrContractIsAnError(): void
    {
        self::assertSame(1, $this->wait([])[0]);
        unlink((new TaskContractStore($this->root))->path('APP-1'));
        self::assertSame(1, $this->wait(['--revision=1'])[0]);
    }

    /**
     * @param list<string> $options
     *
     * @return array{int, string} exit code and stderr
     */
    private function wait(array $options, ?\Closure $whileWaiting = null): array
    {
        $process = proc_open(
            [PHP_BINARY, dirname(__DIR__, 2) . '/bin/agent-ui', 'session', 'wait', 'APP-1', '--root=' . $this->root, ...$options],
            [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        self::assertIsResource($process);
        $stderr = '';
        if ($whileWaiting !== null) {
            $stderr = (string) fgets($pipes[2]);
            $whileWaiting();
        }
        $stderr .= stream_get_contents($pipes[2]);
        fclose($pipes[2]);

        return [proc_close($process), $stderr];
    }
}
