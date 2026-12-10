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
 * The read gateway resolves agent-loop's board root once and keeps it (voku/agent-ui#256, item 5). Resolving it
 * walks the board tree to refuse a symbolic link, so the kept root must not outlive the request that read it: a
 * fresh request, which builds a fresh Application and gateway, refuses a board tree that gained a link since.
 */
final class BoardRootPerRequestTest extends TestCase
{
    private string $root;
    private string $outside;

    protected function setUp(): void
    {
        // The CSRF token below lives in the session global; start and end with an empty one, as the other tests do.
        $_SESSION = [];
        $this->root = sys_get_temp_dir() . '/agent-ui-board-root-' . bin2hex(random_bytes(6));
        $this->outside = $this->root . '-outside';
        if (!mkdir($this->root . '/.agent-loop/todo/cards', 0o775, true) || !mkdir($this->outside, 0o775, true)) {
            throw new RuntimeException('Unable to create board fixture root.');
        }
        file_put_contents($this->root . '/.agent-loop/todo/board.md', "# Board Metadata\n\n- **Project prefix:** APP\n");
        file_put_contents($this->outside . '/elsewhere.md', "# Not a card\n");

        $created = $this->app()->handle(new Request('POST', '/board/new', body: [
            '_csrf' => (new CsrfTokenManager())->token(),
            'card_id' => 'APP-1',
            'title' => 'Build login system',
            'lane' => 'BACKLOG',
            'status' => 'todo',
        ]));
        self::assertSame(303, $created->status);
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        exec('rm -rf ' . escapeshellarg($this->root) . ' ' . escapeshellarg($this->outside));
    }

    public function testAFreshRequestRefusesABoardTreeThatGainedASymbolicLink(): void
    {
        $first = $this->app()->handle(new Request('GET', '/task/APP-1'));
        self::assertSame(200, $first->status);
        self::assertStringContainsString('Build login system', $first->body);

        // The board tree gains a link after the first request kept its board root.
        self::assertTrue(symlink($this->outside . '/elsewhere.md', $this->root . '/.agent-loop/todo/cards/APP-2.md'));

        $second = $this->app()->handle(new Request('GET', '/task/APP-1'));
        self::assertNotSame(200, $second->status, 'A fresh request walks the board tree again and refuses the link.');
        self::assertStringNotContainsString('Build login system', $second->body);

        try {
            (new BoardProjectionGateway($this->root))->card('APP-1');
            self::fail('A fresh read gateway must refuse a board tree with a symbolic link.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('symbolic link', $exception->getMessage());
        }
    }

    public function testOneGatewayReadsSeveralCardsFromTheRootItResolvedOnce(): void
    {
        $this->app()->handle(new Request('POST', '/board/new', body: [
            '_csrf' => (new CsrfTokenManager())->token(),
            'card_id' => 'APP-2',
            'title' => 'Write the docs',
            'lane' => 'BACKLOG',
            'status' => 'todo',
        ]));
        $gateway = new BoardProjectionGateway($this->root);

        self::assertSame('Build login system', $gateway->card('APP-1')->title);
        self::assertSame('Write the docs', $gateway->card('APP-2')->title);
        self::assertSame(['APP-1', 'APP-2'], array_map(static fn($card): string => $card->id, $gateway->board()->cards));
    }

    private function app(): Application
    {
        return new Application($this->root, dirname(__DIR__, 2) . '/templates');
    }
}
