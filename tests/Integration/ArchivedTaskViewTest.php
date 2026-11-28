<?php

declare(strict_types=1);

namespace voku\AgentUi\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use voku\AgentUi\Application\Application;
use voku\AgentUi\Http\Request;
use voku\AgentUi\Integration\AgentKanban\BoardProjectionGateway;
use voku\AgentUi\Security\CsrfTokenManager;

/**
 * An archived card is the board's read-only record of a finished task. The task
 * pages must stay readable from agent-kanban's archive instead of answering
 * "Page not found", and must offer no lane move, claim or edit for it.
 */
final class ArchivedTaskViewTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $_SESSION = [];
        $this->root = sys_get_temp_dir() . '/agent-ui-archived-' . bin2hex(random_bytes(6));
        if (!mkdir($this->root . '/.agent-loop/todo/cards', 0o775, true) || !mkdir($this->root . '/.agent-loop/todo/archive', 0o775, true)) {
            throw new RuntimeException('Unable to create archive fixture root.');
        }
        file_put_contents($this->root . '/.agent-loop/todo/board.md', "# Board Metadata\n\n- **Project prefix:** ARC\n");
        file_put_contents($this->root . '/.agent-loop/todo/kanban.config.json', json_encode([
            'projectPrefix' => 'ARC',
            'cardDirectory' => 'todo/cards',
            'archiveDirectory' => 'todo/archive',
            'lanes' => ['BACKLOG', 'DOING'],
            'transitions' => ['BACKLOG' => ['DOING'], 'DOING' => ['BACKLOG']],
        ], JSON_THROW_ON_ERROR));
        file_put_contents($this->root . '/.agent-loop/todo/archive/ARC-7.md', "# ARC-7: Shipped long ago\n\n- **Lane:** DOING\n- **Summary:** Finished work kept for the record.\n");
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    public function testArchivedCardIsReadOnlyAndNotReportedMissing(): void
    {
        $card = (new BoardProjectionGateway($this->root))->card('ARC-7');
        self::assertTrue($card->archived);
        self::assertSame([], $card->allowedTransitions, 'No lane move applies to an archived card.');

        $app = new Application($this->root, dirname(__DIR__, 2) . '/templates');
        $page = $app->handle(new Request('GET', '/task/ARC-7'));

        self::assertSame(200, $page->status);
        self::assertStringContainsString('Shipped long ago', $page->body);
        self::assertStringContainsString('data-task-archived', $page->body);
        self::assertStringContainsString('data-task-archived-note', $page->body);
        self::assertStringNotContainsString('action="/task/ARC-7/move"', $page->body);
        self::assertStringNotContainsString('href="/task/ARC-7/edit"', $page->body);

        self::assertSame(404, $app->handle(new Request('GET', '/task/ARC-7/edit'))->status);
    }

    public function testMovingAnArchivedCardIsRefusedAndLeavesTheArchiveUntouched(): void
    {
        $archived = $this->root . '/.agent-loop/todo/archive/ARC-7.md';
        $before = hash_file('sha256', $archived);
        $app = new Application($this->root, dirname(__DIR__, 2) . '/templates');

        $response = $app->handle(new Request('POST', '/task/ARC-7/move', body: [
            '_csrf' => (new CsrfTokenManager())->token(),
            'target_lane' => 'BACKLOG',
        ]));

        self::assertGreaterThanOrEqual(400, $response->status);
        self::assertSame($before, hash_file('sha256', $archived));
        self::assertFileDoesNotExist($this->root . '/.agent-loop/todo/cards/ARC-7.md');
    }

    public function testAnIdNoBoardHoldsIsStillNotFound(): void
    {
        $app = new Application($this->root, dirname(__DIR__, 2) . '/templates');

        self::assertSame(404, $app->handle(new Request('GET', '/task/ARC-99'))->status);
    }
}
