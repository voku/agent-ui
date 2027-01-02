<?php

declare(strict_types=1);

namespace voku\AgentUi\Tests\Unit;

use Composer\InstalledVersions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CliApplicationTest extends TestCase
{
    public function testBinHelpOutputsUsage(): void
    {
        $bin = dirname(__DIR__, 2) . '/bin/agent-ui';
        $output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($bin) . ' --help');

        self::assertStringContainsString('Usage:', $output);
        self::assertStringContainsString('agent-ui [serve]', $output);
        self::assertStringContainsString('agent-ui status', $output);
        self::assertStringContainsString('agent-ui session wait TASK', $output);
        self::assertStringContainsString('--port=PORT', $output);
    }

    public function testVersionPrintsTheInstalledPackageVersion(): void
    {
        $version = InstalledVersions::getPrettyVersion('voku/agent-ui');
        self::assertIsString($version);

        exec(sprintf('%s %s --version 2>&1', escapeshellarg(PHP_BINARY), escapeshellarg(dirname(__DIR__, 2) . '/bin/agent-ui')), $output, $exitCode);

        self::assertSame(0, $exitCode);
        self::assertSame(['agent-ui ' . $version], $output);
    }

    /** @param list<string> $phpOptions */
    #[DataProvider('provideTerminatedServers')]
    public function testTerminatingAgentUiEndsItsServer(array $phpOptions): void
    {
        if (!function_exists('pcntl_signal')) {
            self::markTestSkipped('Passing a signal on needs the pcntl extension.');
        }

        $port = $this->availablePort();
        $process = proc_open(
            [PHP_BINARY, ...$phpOptions, dirname(__DIR__, 2) . '/bin/agent-ui', '--port=' . $port],
            [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
        );
        self::assertIsResource($process);

        try {
            self::assertTrue($this->waitForPort($port, true), 'The control plane should start.');
            proc_terminate($process);
            self::assertTrue($this->waitForPort($port, false), 'The server must end with agent-ui.');
        } finally {
            proc_terminate($process);
            proc_close($process);
        }
    }

    /** @return iterable<string, array{list<string>}> */
    public static function provideTerminatedServers(): iterable
    {
        yield 'the server replaces agent-ui' => [[]];
        yield 'the server is a child, without pcntl_exec' => [['-d', 'disable_functions=pcntl_exec']];
    }

    private function waitForPort(int $port, bool $open): bool
    {
        for ($attempt = 0; $attempt < 50; ++$attempt) {
            $connection = @fsockopen('127.0.0.1', $port, $errorCode, $errorMessage, 1.0);
            $isOpen = is_resource($connection);
            if ($isOpen) {
                fclose($connection);
            }
            if ($isOpen === $open) {
                return true;
            }
            usleep(100_000);
        }

        return false;
    }

    public function testBinPassesComposerAutoloaderToRouterAndServesWithoutJit(): void
    {
        $root = dirname(__DIR__, 2);
        $temporaryRoot = sys_get_temp_dir() . '/agent-ui-router-autoload-' . bin2hex(random_bytes(5));
        self::assertTrue(mkdir($temporaryRoot, 0o700));

        $marker = $temporaryRoot . '/autoload.marker';
        $autoload = $temporaryRoot . '/consumer-autoload.php';
        $launcher = $temporaryRoot . '/consumer-agent-ui.php';
        $serverState = $temporaryRoot . '/server.txt';
        $ini = $temporaryRoot . '/jit.ini';
        $port = $this->availablePort();

        file_put_contents($autoload, sprintf(
            "<?php\nfile_put_contents(%s, \"loaded\\n\", FILE_APPEND);\n"
                . "if (PHP_SAPI === 'cli-server') { file_put_contents(%s, (function_exists('opcache_get_status') && ((opcache_get_status(false) ?: [])['jit']['on'] ?? false) ? 'jit on ' : 'jit off ') . getmypid()); }\n"
                . "require %s;\n",
            var_export($marker, true),
            var_export($serverState, true),
            var_export($root . '/vendor/autoload.php', true),
        ));
        file_put_contents($launcher, sprintf(
            "<?php\n\$_composer_autoload_path = %s;\nrequire %s;\n",
            var_export($autoload, true),
            var_export($root . '/bin/agent-ui', true),
        ));

        // A developer who turned JIT on in php.ini: the server must not use it, because it can crash there (#345).
        file_put_contents($ini, "opcache.jit=tracing\nopcache.jit_buffer_size=16M\n");

        $process = proc_open(
            [PHP_BINARY, $launcher, '--host=127.0.0.1', '--port=' . $port],
            [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $root,
            [...getenv(), 'PHP_INI_SCAN_DIR' => (getenv('PHP_INI_SCAN_DIR') ?: '') . PATH_SEPARATOR . $temporaryRoot],
        );

        self::assertIsResource($process);

        try {
            $response = false;
            for ($attempt = 0; $attempt < 50; ++$attempt) {
                $response = @file_get_contents('http://127.0.0.1:' . $port . '/knowledge/dream');
                if (is_string($response)) {
                    break;
                }
                usleep(100_000);
            }

            self::assertIsString($response, 'The launched control plane should answer the Dream route.');
            self::assertStringContainsString('Dream', $response);
            self::assertSame("loaded\nloaded\n", file_get_contents($marker), 'The selected Composer autoloader must run in both launcher and router processes.');
            self::assertStringStartsWith('jit off ', (string) file_get_contents($serverState), 'The control plane must run without JIT.');
        } finally {
            proc_terminate($process);
            // Stop the server too, should it outlive its launcher.
            $serverPid = is_file($serverState) ? (int) preg_replace('/\D/', '', (string) file_get_contents($serverState)) : 0;
            if ($serverPid > 0 && function_exists('posix_kill')) {
                posix_kill($serverPid, 15);
            }
            foreach ($pipes as $pipe) {
                if (is_resource($pipe)) {
                    fclose($pipe);
                }
            }
            proc_close($process);

            foreach ([$marker, $autoload, $launcher, $serverState, $ini] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            rmdir($temporaryRoot);
        }
    }

    private function availablePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);
        if (!is_resource($socket)) {
            throw new \RuntimeException(sprintf('Unable to reserve a local test port: %s (%d).', $errorMessage, $errorCode));
        }

        $address = stream_socket_get_name($socket, false);
        fclose($socket);

        if (!is_string($address)) {
            throw new \RuntimeException('Unable to read the reserved local test port.');
        }

        $separator = strrpos($address, ':');
        if ($separator === false) {
            throw new \RuntimeException('The reserved local socket address has no port separator.');
        }

        return (int) substr($address, $separator + 1);
    }

    public function testBinRejectsNonExistentRootDirectory(): void
    {
        $bin = dirname(__DIR__, 2) . '/bin/agent-ui';
        $command = sprintf(
            '%s %s --root=%s 2>&1',
            escapeshellarg(PHP_BINARY),
            escapeshellarg($bin),
            escapeshellarg('/non/existent/directory/path/12345'),
        );

        exec($command, $outputLines, $exitCode);
        $output = implode("\n", $outputLines);

        self::assertSame(1, $exitCode);
        self::assertStringContainsString('Project root directory does not exist', $output);
    }

    public function testStatusReturnsStructuredUnreachableResult(): void
    {
        $bin = dirname(__DIR__, 2) . '/bin/agent-ui';
        $command = sprintf(
            '%s %s status --root=%s --host=127.0.0.1 --port=1 --format=json 2>&1',
            escapeshellarg(PHP_BINARY),
            escapeshellarg($bin),
            escapeshellarg(dirname(__DIR__, 2)),
        );

        exec($command, $outputLines, $exitCode);
        $payload = json_decode(implode("\n", $outputLines), true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($payload)) {
            self::fail('Expected status to return a JSON object.');
        }

        self::assertSame(2, $exitCode);
        self::assertSame('unreachable', $payload['status'] ?? null);
        self::assertSame('http://127.0.0.1:1', $payload['url'] ?? null);
        self::assertIsString($payload['project_id'] ?? null);
    }

    /** The terminal actions are gone; only the approval wait remains, and it never starts a shell. */
    #[DataProvider('removedSessionActions')]
    public function testSessionRefusesTheRemovedTerminalActions(string $action): void
    {
        $process = proc_open(
            [PHP_BINARY, dirname(__DIR__, 2) . '/bin/agent-ui', 'session', $action, 'UI-145'],
            [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            dirname(__DIR__, 2),
        );
        self::assertIsResource($process);
        stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(1, proc_close($process));
        self::assertSame("Error: session requires the wait action and a valid task ID.\n", $stderr);
    }

    /** @return iterable<string, array{string}> */
    public static function removedSessionActions(): iterable
    {
        foreach (['serve', 'start', 'attach', 'status', 'stop'] as $action) {
            yield $action => [$action];
        }
    }
}
