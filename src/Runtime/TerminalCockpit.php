<?php

declare(strict_types=1);

namespace voku\AgentUi\Runtime;

use RuntimeException;

/**
 * Launches, reopens and stops the optional per-task terminal cockpit from the main control plane.
 *
 * The cockpit itself (tools/terminal/local-cockpit.cjs) keeps its whole security model: a per-launch
 * access token in the URL fragment, loopback-only binding, Host/Origin checks and a private ttyd socket.
 * This class only replaces the manual `agent-ui session serve TASK` step. It is disabled unless the
 * operator starts the control plane with AGENT_UI_TERMINAL_LAUNCH=1, because whoever can reach the
 * control plane then gets a shell with this OS user's privileges.
 *
 * It never starts, advances or completes an agent-loop lifecycle; the coding host does that.
 */
final readonly class TerminalCockpit
{
    public const string ENABLE_ENV = 'AGENT_UI_TERMINAL_LAUNCH';

    /** @var list<string> */
    public const array HOSTS = ['shell', 'codex', 'claude', 'agy'];

    private const string ACCESS_URL_PATTERN = '#\Ahttp://127\.0\.0\.1:[1-9][0-9]{3,4}/_local/access\#[A-Za-z0-9_-]{43}\z#';

    private const float LAUNCH_TIMEOUT_SECONDS = 20.0;

    private string $projectRoot;

    public function __construct(string $projectRoot, private ?string $script = null)
    {
        $resolved = realpath($projectRoot);
        $this->projectRoot = $resolved === false ? $projectRoot : $resolved;
    }

    public static function enabled(): bool
    {
        // The cockpit's own backend never offers to launch another cockpit.
        return getenv(self::ENABLE_ENV) === '1' && getenv('AGENT_UI_TERMINAL_TASK') === false;
    }

    /** @phpstan-impure observes the transport's lock directory and process, which change between calls */
    public function status(string $taskId): TerminalCockpitStatus
    {
        if (!self::enabled()) {
            return new TerminalCockpitStatus(TerminalCockpitStatus::DISABLED);
        }
        $missing = $this->missingTools();
        $lockDir = $this->lockDirectory($taskId);
        if ($lockDir === null) {
            return new TerminalCockpitStatus(TerminalCockpitStatus::UNAVAILABLE, missingTools: $missing, detail: 'The terminal cockpit needs a local POSIX system.');
        }
        if (!is_dir($lockDir)) {
            return new TerminalCockpitStatus($missing === [] ? TerminalCockpitStatus::STOPPED : TerminalCockpitStatus::UNAVAILABLE, missingTools: $missing);
        }
        $pid = $this->transportPid($lockDir, $taskId);
        if ($pid === null) {
            return new TerminalCockpitStatus(TerminalCockpitStatus::STALE, missingTools: $missing, detail: 'A cockpit lock exists without a live transport: ' . $lockDir);
        }
        $url = $this->accessUrl($lockDir, $pid);

        return $url === null
            ? new TerminalCockpitStatus(TerminalCockpitStatus::STARTING, missingTools: $missing)
            : new TerminalCockpitStatus(TerminalCockpitStatus::RUNNING, accessUrl: $url);
    }

    /**
     * Reopen the running cockpit of this task, or launch one and wait for its access URL.
     *
     * @param string $host one of self::HOSTS: the program the task's tmux session starts if it has none yet
     */
    public function open(string $taskId, string $host): string
    {
        if (!self::enabled()) {
            throw new RuntimeException('Launching the terminal cockpit is disabled; start the control plane with ' . self::ENABLE_ENV . '=1.');
        }
        if (!in_array($host, self::HOSTS, true)) {
            throw new RuntimeException('Unsupported coding host.');
        }
        $status = $this->status($taskId);
        if ($status->state === TerminalCockpitStatus::RUNNING && $status->accessUrl !== null) {
            return $status->accessUrl;
        }
        if ($status->state === TerminalCockpitStatus::UNAVAILABLE) {
            throw new RuntimeException($status->detail ?? ('Missing required terminal tools: ' . implode(', ', $status->missingTools) . '.'));
        }
        if ($status->state === TerminalCockpitStatus::STALE) {
            throw new RuntimeException(($status->detail ?? 'A stale cockpit lock exists.') . ' Verify no transport is running, then remove that directory.');
        }
        if ($status->state === TerminalCockpitStatus::STOPPED) {
            $this->spawn($taskId, $host);
        }

        return $this->awaitAccessUrl($taskId);
    }

    /** Stop the browser transport only; the task's tmux session and its coding host keep running. */
    public function stop(string $taskId): void
    {
        $lockDir = $this->lockDirectory($taskId);
        $pid = $lockDir === null || !is_dir($lockDir) ? null : $this->transportPid($lockDir, $taskId);
        if ($pid === null) {
            return;
        }
        if (!$this->isCockpitProcess($pid, $taskId)) {
            throw new RuntimeException('The cockpit process could not be verified; stop it from its terminal instead.');
        }
        posix_kill($pid, 15);
    }

    private function spawn(string $taskId, string $host): void
    {
        $script = $this->script ?? dirname(__DIR__, 2) . '/tools/terminal/local-cockpit.cjs';
        if (!is_file($script)) {
            throw new RuntimeException('The optional terminal cockpit is not installed.');
        }
        $log = $this->launchLog($taskId);
        $arguments = ['node', $script, '--root=' . $this->projectRoot, '--task=' . $taskId, '--port=auto'];
        // A preserved tmux session keeps its own coding host: attach to it rather than ask the cockpit
        // to start a different host there, which it refuses. The host choice applies to a new session.
        $arguments[] = $this->sessionRunning($script, $taskId) ? '--serve' : '--start=' . $host;

        // `sh` backgrounds the transport and exits at once, so this request neither waits for it nor
        // owns it: the cockpit outlives the request until it is stopped. Arguments stay positional.
        $environment = getenv();
        $environment['AGENT_UI_COCKPIT_LOG'] = $log;
        unset($environment['AGENT_UI_SESSION_PARENT_PID'], $environment[self::ENABLE_ENV]);
        $process = proc_open(
            ['/bin/sh', '-c', 'nohup "$@" </dev/null >"$AGENT_UI_COCKPIT_LOG" 2>&1 &', 'sh', ...$arguments],
            [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
            $this->projectRoot,
            $environment,
        );
        if (!is_resource($process) || proc_close($process) !== 0) {
            throw new RuntimeException('The terminal cockpit could not be started.');
        }
    }

    /** Whether the task's tmux session exists, as the cockpit itself reports it. */
    private function sessionRunning(string $script, string $taskId): bool
    {
        $process = proc_open(
            ['node', $script, '--root=' . $this->projectRoot, '--task=' . $taskId, '--status', '--format=json'],
            [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
            $this->projectRoot,
        );
        if (!is_resource($process)) {
            return false;
        }
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        proc_close($process);
        $status = is_string($output) ? json_decode($output, true) : null;

        return is_array($status) && ($status['state'] ?? null) === 'session_running';
    }

    private function awaitAccessUrl(string $taskId): string
    {
        $started = microtime(true);
        do {
            usleep(150_000);
            clearstatcache();
            $status = $this->status($taskId);
            if ($status->state === TerminalCockpitStatus::RUNNING && $status->accessUrl !== null) {
                return $status->accessUrl;
            }
            $elapsed = microtime(true) - $started;
            // The transport takes its lock right after Node starts and drops it when startup fails.
            $gaveUp = $status->state === TerminalCockpitStatus::STOPPED && $elapsed > 2.0;
        } while (!$gaveUp && $elapsed < self::LAUNCH_TIMEOUT_SECONDS);

        $log = $this->launchLog($taskId);
        $output = is_file($log) ? trim((string) file_get_contents($log, length: 2000)) : '';

        throw new RuntimeException('The terminal cockpit did not start' . ($output === '' ? '.' : ': ' . $output));
    }

    /** The cockpit's own lock directory (same derivation as local-cockpit.cjs), or null off POSIX. */
    private function lockDirectory(string $taskId): ?string
    {
        $uid = self::uid();
        $tmp = realpath('/tmp');
        if ($uid === null || $tmp === false) {
            return null;
        }

        return $tmp . '/agent-ui-terminal-' . $uid . '-' . substr(hash('sha256', $this->projectRoot . "\0" . $taskId), 0, 24);
    }

    private function launchLog(string $taskId): string
    {
        $directory = rtrim(sys_get_temp_dir(), '/') . '/agent-ui-cockpit-' . (self::uid() ?? 'unknown');
        if (!is_dir($directory) && !mkdir($directory, 0o700) && !is_dir($directory)) {
            throw new RuntimeException('Unable to create the private cockpit log directory.');
        }
        $this->assertPrivate($directory);

        return $directory . '/' . substr(hash('sha256', $this->projectRoot . "\0" . $taskId), 0, 24) . '.log';
    }

    private function transportPid(string $lockDir, string $taskId): ?int
    {
        if (!$this->isPrivate($lockDir)) {
            return null;
        }
        $raw = @file_get_contents($lockDir . '/pid');
        if (!is_string($raw) || preg_match('/\A[1-9][0-9]{0,9}\z/', trim($raw)) !== 1) {
            return null;
        }
        $pid = (int) trim($raw);

        return posix_kill($pid, 0) && $this->isCockpitProcess($pid, $taskId) ? $pid : null;
    }

    private function accessUrl(string $lockDir, int $pid): ?string
    {
        $raw = @file_get_contents($lockDir . '/access.json');
        $record = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($record) || ($record['pid'] ?? null) !== $pid || ($record['root'] ?? null) !== $this->projectRoot) {
            return null;
        }
        $url = $record['url'] ?? null;

        return is_string($url) && preg_match(self::ACCESS_URL_PATTERN, $url) === 1 ? $url : null;
    }

    /** Linux exposes the command line; elsewhere a live PID in our private lock is trusted. */
    private function isCockpitProcess(int $pid, string $taskId): bool
    {
        $cmdline = @file_get_contents('/proc/' . $pid . '/cmdline');
        if (!is_string($cmdline)) {
            return !is_dir('/proc');
        }
        $arguments = explode("\0", $cmdline);

        return in_array('--task=' . $taskId, $arguments, true)
            && array_filter($arguments, static fn(string $argument): bool => str_ends_with($argument, 'local-cockpit.cjs')) !== [];
    }

    private function isPrivate(string $directory): bool
    {
        $stat = @lstat($directory);

        return is_array($stat)
            && !is_link($directory)
            && ($stat['mode'] & 0o170000) === 0o040000
            && $stat['uid'] === self::uid()
            && ($stat['mode'] & 0o077) === 0;
    }

    private function assertPrivate(string $directory): void
    {
        if (!$this->isPrivate($directory)) {
            throw new RuntimeException('The private cockpit directory has unexpected ownership or permissions: ' . $directory);
        }
    }

    /** @return list<string> */
    private function missingTools(): array
    {
        $path = getenv('PATH');
        $directories = explode(PATH_SEPARATOR, is_string($path) ? $path : '');

        return array_values(array_filter(['node', 'tmux', 'ttyd'], static function (string $tool) use ($directories): bool {
            foreach ($directories as $directory) {
                $candidate = ($directory === '' ? '.' : $directory) . '/' . $tool;
                if (is_file($candidate) && is_executable($candidate)) {
                    return false;
                }
            }

            return true;
        }));
    }

    private static function uid(): ?int
    {
        return function_exists('posix_geteuid') ? posix_geteuid() : null;
    }
}
