<?php

declare(strict_types=1);

namespace voku\AgentUi\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use voku\AgentUi\Feature\Terminal\TerminalAction;
use voku\AgentUi\Http\Request;
use voku\AgentUi\Runtime\TerminalCockpit;
use voku\AgentUi\Runtime\TerminalCockpitStatus;
use voku\AgentUi\Security\CsrfTokenManager;

final class TerminalCockpitTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $_SESSION = [];
        $this->root = sys_get_temp_dir() . '/agent-ui-cockpit-test-' . bin2hex(random_bytes(6));
        mkdir($this->root, 0o700, true);
        putenv(TerminalCockpit::ENABLE_ENV . '=1');
        putenv('AGENT_UI_TERMINAL_TASK');
    }

    protected function tearDown(): void
    {
        putenv(TerminalCockpit::ENABLE_ENV);
        putenv('AGENT_UI_TERMINAL_TASK');
        exec('rm -rf ' . escapeshellarg($this->root));
        $_SESSION = [];
    }

    public function testLaunchingIsOptIn(): void
    {
        putenv(TerminalCockpit::ENABLE_ENV);
        $cockpit = new TerminalCockpit($this->root);

        self::assertSame(TerminalCockpitStatus::DISABLED, $cockpit->status('ABC-1')->state);
        $this->expectException(RuntimeException::class);
        $cockpit->open('ABC-1', 'shell');
    }

    public function testTheCockpitBackendNeverOffersAnotherCockpit(): void
    {
        putenv('AGENT_UI_TERMINAL_TASK=ABC-1');

        self::assertSame(TerminalCockpitStatus::DISABLED, (new TerminalCockpit($this->root))->status('ABC-1')->state);
    }

    public function testAnUnsupportedHostIsRefusedBeforeAnythingStarts(): void
    {
        $this->expectException(RuntimeException::class);
        (new TerminalCockpit($this->root))->open('ABC-1', 'rm -rf /');
    }

    public function testAPreservedSessionIsAttachedInsteadOfStartingAnotherHost(): void
    {
        $this->requireCockpitTools();
        putenv('FAKE_SESSION_RUNNING=1');
        $script = $this->fakeCockpit();
        $cockpit = new TerminalCockpit($this->root, $script);
        $task = 'ABC-' . random_int(1000, 999999);

        try {
            $cockpit->open($task, 'shell');
            $argv = json_decode((string) file_get_contents(dirname($script) . '/last-argv.json'), true);

            self::assertIsArray($argv);
            self::assertContains('--serve', $argv);
            self::assertNotContains('--start=shell', $argv);
        } finally {
            putenv('FAKE_SESSION_RUNNING');
            $cockpit->stop($task);
        }
    }

    public function testOpeningAnswersWithASameOriginHandoffPage(): void
    {
        $this->requireCockpitTools();
        $csrf = new CsrfTokenManager();
        $cockpit = new TerminalCockpit($this->root, $this->fakeCockpit());
        $task = 'ABC-' . random_int(1000, 999999);

        try {
            $response = (new TerminalAction($cockpit, $csrf))($task, 'terminal_open', new Request('POST', '/task/' . $task . '/terminal', [], ['_csrf' => $csrf->token(), 'host' => 'codex'], '127.0.0.1:8088'));
            $url = $cockpit->status($task)->accessUrl;

            // A 303 to the cockpit's origin would be blocked by the page's `form-action 'self'`.
            self::assertSame(200, $response->status);
            self::assertArrayNotHasKey('Location', $response->headers);
            self::assertSame('no-store', $response->headers['Cache-Control']);
            self::assertNotNull($url);
            self::assertStringContainsString('content="0;url=' . htmlspecialchars($url, ENT_QUOTES) . '"', $response->body);
        } finally {
            $cockpit->stop($task);
        }
    }

    public function testOpenLaunchesReopensAndStopsTheTaskTransport(): void
    {
        $this->requireCockpitTools();
        $cockpit = new TerminalCockpit($this->root, $this->fakeCockpit());
        $task = 'ABC-' . random_int(1000, 999999);

        try {
            self::assertSame(TerminalCockpitStatus::STOPPED, $cockpit->status($task)->state);
            $url = $cockpit->open($task, 'codex');

            self::assertMatchesRegularExpression('#\Ahttp://127\.0\.0\.1:4[0-9]{4}/_local/access\#[A-Za-z0-9_-]{43}\z#', $url);
            self::assertSame(TerminalCockpitStatus::RUNNING, $cockpit->status($task)->state);
            self::assertSame($url, $cockpit->open($task, 'shell'), 'A running transport is reopened, not duplicated.');
        } finally {
            $cockpit->stop($task);
        }
        $deadline = microtime(true) + 5;
        do {
            usleep(100_000);
            clearstatcache();
            $state = $cockpit->status($task)->state;
        } while ($state !== TerminalCockpitStatus::STOPPED && microtime(true) < $deadline);
        self::assertSame(TerminalCockpitStatus::STOPPED, $state);
    }

    public function testTheActionRefusesANonLoopbackHostName(): void
    {
        $csrf = new CsrfTokenManager();
        $action = new TerminalAction(new TerminalCockpit($this->root), $csrf);

        $this->expectException(InvalidArgumentException::class);
        $action('ABC-1', 'terminal_open', new Request('POST', '/task/ABC-1/terminal', [], ['_csrf' => $csrf->token()], 'rebound.example:8088'));
    }

    public function testTheActionRequiresTheCsrfToken(): void
    {
        $action = new TerminalAction(new TerminalCockpit($this->root), new CsrfTokenManager());

        $this->expectException(InvalidArgumentException::class);
        $action('ABC-1', 'terminal_open', new Request('POST', '/task/ABC-1/terminal', [], [], '127.0.0.1:8088'));
    }

    /**
     * A stand-in with the real cockpit's file contract: the lock directory derived from
     * realpath(root) and the task, its pid file, and the access record it writes once ready.
     */
    private function fakeCockpit(): string
    {
        $directory = $this->root . '/fake';
        mkdir($directory);
        $script = $directory . '/local-cockpit.cjs';
        file_put_contents($script, <<<'JS'
            const crypto = require('node:crypto'), fs = require('node:fs'), path = require('node:path');
            const option = (name) => process.argv.find((a) => a.startsWith('--' + name + '=')).slice(name.length + 3);
            const root = fs.realpathSync(option('root')), task = option('task');
            if (process.argv.includes('--status')) {
                console.log(JSON.stringify({ state: process.env.FAKE_SESSION_RUNNING === '1' ? 'session_running' : 'session_not_found', host: null }));
                process.exit(0);
            }
            fs.writeFileSync(path.join(__dirname, 'last-argv.json'), JSON.stringify(process.argv.slice(2)));
            const lock = path.join(fs.realpathSync('/tmp'), `agent-ui-terminal-${process.getuid()}-` + crypto.createHash('sha256').update(root + '\0' + task).digest('hex').slice(0, 24));
            fs.mkdirSync(lock, { mode: 0o700 });
            fs.writeFileSync(path.join(lock, 'pid'), String(process.pid), { mode: 0o600 });
            const url = `http://127.0.0.1:${40000 + Math.floor(Math.random() * 9999)}/_local/access#` + crypto.randomBytes(32).toString('base64url');
            fs.writeFileSync(path.join(lock, 'access.json'), JSON.stringify({ url, pid: process.pid, task, root }), { mode: 0o600 });
            const quit = () => { fs.rmSync(lock, { recursive: true, force: true }); process.exit(0); };
            process.on('SIGTERM', quit);
            setTimeout(quit, 30000);
            JS);

        return $script;
    }

    private function requireCockpitTools(): void
    {
        if (!$this->onPath('node') || !is_dir('/proc') || !function_exists('posix_kill')) {
            self::markTestSkipped('Needs node and a Linux /proc.');
        }
        foreach (['tmux', 'ttyd'] as $tool) {
            if (!$this->onPath($tool)) {
                self::markTestSkipped('Needs ' . $tool . ' on PATH for the availability check.');
            }
        }
    }

    private function onPath(string $tool): bool
    {
        foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $directory) {
            if (is_file($directory . '/' . $tool) && is_executable($directory . '/' . $tool)) {
                return true;
            }
        }

        return false;
    }
}
