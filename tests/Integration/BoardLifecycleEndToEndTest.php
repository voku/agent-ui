<?php

declare(strict_types=1);

namespace voku\AgentUi\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use voku\AgentLoop\Workflow\HostFrontDoorApplication;
use voku\AgentUi\Application\Application;
use voku\AgentUi\Http\Request;
use voku\AgentUi\Integration\AgentKanban\BoardProjectionGateway;
use voku\AgentUi\Security\CsrfTokenManager;

/**
 * A human works the board in the UI, and agent-loop follows (agent-loop #1406):
 * a named move back to a waiting lane pauses the governed Run, a named move on resumes it,
 * and a named archive as completed ends it as `board_completed`, which the task page shows as
 * agent-loop's retirement, not as a verified close.
 */
final class BoardLifecycleEndToEndTest extends TestCase
{
    private const string TASK = 'BRD-1';

    private string $root;

    protected function setUp(): void
    {
        $_SESSION = [];
        $this->root = sys_get_temp_dir() . '/agent-ui-board-e2e-' . bin2hex(random_bytes(6));
        if (!mkdir($this->root . '/src', 0o775, true) || !mkdir($this->root . '/.agent-loop/todo/cards', 0o775, true)) {
            throw new RuntimeException('Unable to create fixture root.');
        }
        copy(dirname(__DIR__, 2) . '/composer.json', $this->root . '/composer.json');
        file_put_contents($this->root . '/.agent-loop/todo/board.md', "# Board Metadata\n\n- **Project prefix:** BRD\n");
        // A board on which work can be put back to READY: agent-kanban's default topology only lets it go to BLOCKED.
        file_put_contents($this->root . '/.agent-loop/todo/kanban.config.json', json_encode([
            'projectPrefix' => 'BRD',
            'cardDirectory' => 'todo/cards',
            'archiveDirectory' => 'todo/archive',
            'lanes' => ['BACKLOG', 'READY', 'DOING', 'VERIFY', 'BLOCKED'],
            'transitions' => [
                'BACKLOG' => ['READY'],
                'READY' => ['DOING', 'BLOCKED'],
                'DOING' => ['READY', 'VERIFY', 'BLOCKED'],
                'VERIFY' => ['DOING'],
                'BLOCKED' => ['READY', 'DOING', 'BACKLOG'],
            ],
        ], JSON_THROW_ON_ERROR));
        file_put_contents($this->root . '/src/Greeter.php', "<?php\nfinal class Greeter {}\n");
        $this->git('init -q . && git config user.email dev@example.invalid && git config user.name Developer && git add -A && git commit -q -m base');
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    public function testANamedMovePausesAndResumesTheRunAndANamedArchiveEndsItAsBoardCompleted(): void
    {
        $app = new Application($this->root, dirname(__DIR__, 2) . '/templates');
        $this->post($app, '/board/new', [
            'card_id' => self::TASK,
            'title' => 'Greet by name',
            'lane' => 'BACKLOG',
            'status' => 'todo',
            'summary' => 'Greeter greets by name.',
            'task_brief' => 'Make Greeter greet by name.',
            'validation' => 'php -l src/Greeter.php',
        ]);
        $this->post($app, '/task/' . self::TASK . '/contract', [
            'goal' => 'Make Greeter greet by name.',
            'scope' => 'src/Greeter.php',
            'non_goals' => 'no new framework',
            'validation' => 'php -l src/Greeter.php',
            'planned_by' => 'planner-agent',
            'acceptance_criteria' => 'greet() names the person',
        ]);
        $this->post($app, '/task/' . self::TASK . '/approve', ['actor' => 'maintainer-bob', 'revision' => '1']);
        self::assertSame(0, $this->frontDoor('enter'), 'enter prepares the Run');
        self::assertSame('DOING', $this->card()->lane, 'the Run starts the card');

        // Lars moves the card back from the board: agent-loop pauses and moves nothing.
        $this->move($app, 'READY');
        self::assertNotSame(0, $this->frontDoor('enter'), 'a paused task is a human decision, not work');
        self::assertSame('READY', $this->card()->lane, 'agent-loop leaves the card where Lars put it');
        $progress = $app->handle(new Request('GET', '/task/' . self::TASK . '/progress'))->body;
        self::assertStringContainsString('the task card was moved out of work', $progress, 'the UI shows agent-loop\'s own decision card');

        // Lars moves it on: the pause is over and work continues.
        $this->move($app, 'DOING');
        self::assertSame(0, $this->frontDoor('enter'), 'the resumed task enters again');
        self::assertSame('DOING', $this->card()->lane);

        // Lars archives it as completed: agent-loop ends the Run on the board's word and says it verified nothing.
        $this->post($app, '/task/' . self::TASK . '/archive', [
            'disposition' => 'completed',
            'actor' => 'Lars',
            'expected_revision' => $this->card()->revision,
        ]);
        $this->frontDoor('finish');
        $page = $app->handle(new Request('GET', '/task/' . self::TASK))->body;
        self::assertStringContainsString('data-run-retirement', $page);
        self::assertStringContainsString('board completed', $page);
        self::assertStringContainsString('by <strong>Lars</strong>', $page);

        // Lars brings the card back from the archive in his name.
        self::assertStringContainsString('<details data-task-restore', $page, 'an archived card offers a named restore');
        $this->post($app, '/task/' . self::TASK . '/restore', [
            'actor' => 'Lars',
            'expected_revision' => $this->card()->revision,
        ]);
        self::assertFalse($this->card()->archived, 'agent-kanban holds the card on the board again');
        self::assertSame('Lars', $this->card()->restoredBy);
        $page = $app->handle(new Request('GET', '/task/' . self::TASK))->body;
        self::assertStringContainsString('Restored from the archive by <strong>Lars</strong> at ', $page);
        self::assertStringNotContainsString('<details data-task-restore', $page, 'a live card offers no restore');
        $this->frontDoor('finish');
        self::assertFalse($this->card()->archived, 'agent-loop does not archive the card a named human restored');
    }

    private function move(Application $app, string $lane): void
    {
        $this->post($app, '/task/' . self::TASK . '/move', [
            'target_lane' => $lane,
            'actor' => 'Lars',
            'expected_revision' => $this->card()->revision,
            'return_to' => '/board',
        ]);
    }

    /** @param array<string, string> $fields */
    private function post(Application $app, string $path, array $fields): void
    {
        $response = $app->handle(new Request('POST', $path, body: ['_csrf' => (new CsrfTokenManager())->token(), ...$fields]));
        self::assertSame(303, $response->status, $path . ': ' . strip_tags($response->body));
    }

    private function card(): \voku\AgentUi\Integration\AgentKanban\CardSnapshot
    {
        return (new BoardProjectionGateway($this->root))->card(self::TASK);
    }

    private function frontDoor(string $command): int
    {
        ob_start();
        try {
            return (new HostFrontDoorApplication($this->root))->run($command, [self::TASK, '--format=json']);
        } finally {
            ob_end_clean();
        }
    }

    private function git(string $arguments): void
    {
        shell_exec('cd ' . escapeshellarg($this->root) . ' && git ' . $arguments . ' 2>&1');
    }
}
