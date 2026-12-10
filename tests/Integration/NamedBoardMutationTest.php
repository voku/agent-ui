<?php

declare(strict_types=1);

namespace voku\AgentUi\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use voku\AgentKanban\Domain\ArchiveDisposition;
use voku\AgentKanban\Domain\CardMove;
use voku\AgentKanban\Domain\CardRestore;
use voku\AgentUi\Application\Application;
use voku\AgentUi\Http\Request;
use voku\AgentUi\Security\CsrfTokenManager;

/**
 * A move or an archive made in the UI is a named human's: agent-kanban records the name
 * (`Moved by`, `Archived by`), and agent-loop reads it to pause, close or retire the task's Run.
 */
final class NamedBoardMutationTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $_SESSION = [];
        $this->root = sys_get_temp_dir() . '/agent-ui-named-' . bin2hex(random_bytes(6));
        if (!mkdir($this->root . '/.agent-loop/todo/cards', 0o775, true) || !mkdir($this->root . '/.agent-loop/todo/archive', 0o775, true)) {
            throw new RuntimeException('Unable to create board fixture root.');
        }
        file_put_contents($this->root . '/.agent-loop/todo/board.md', "# Board Metadata\n\n- **Project prefix:** NAM\n");
        file_put_contents($this->root . '/.agent-loop/todo/kanban.config.json', json_encode([
            'projectPrefix' => 'NAM',
            'cardDirectory' => 'todo/cards',
            'archiveDirectory' => 'todo/archive',
            'lanes' => ['READY', 'DOING'],
            'transitions' => ['READY' => ['DOING'], 'DOING' => ['READY']],
        ], JSON_THROW_ON_ERROR));
        file_put_contents($this->root . '/.agent-loop/todo/cards/NAM-1.md', "# NAM-1: Named work\n\n- **Lane:** DOING\n- **Summary:** In progress.\n\n## Agent Task Brief\nShip the named move.\n");
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    public function testANamedMoveRecordsTheMover(): void
    {
        $response = $this->app()->handle(new Request('POST', '/task/NAM-1/move', body: [
            '_csrf' => (new CsrfTokenManager())->token(),
            'target_lane' => 'READY',
            'actor' => 'Lars',
            'return_to' => '/board',
        ]));

        self::assertSame(303, $response->status);
        self::assertSame('/board', $response->headers['Location']);
        $card = (string) file_get_contents($this->root . '/.agent-loop/todo/cards/NAM-1.md');
        self::assertStringContainsString('- **Lane:** READY', $card);
        self::assertStringContainsString('- **' . CardMove::MOVED_BY_LABEL . ':** Lars', $card);
        self::assertStringContainsString('- **' . CardMove::MOVED_FROM_LABEL . ':** DOING', $card);
    }

    /** A move or archive made from a page that showed an older card is refused: the card stays as it is now. */
    public function testAStaleRevisionIsRefusedAndChangesNothing(): void
    {
        $live = $this->root . '/.agent-loop/todo/cards/NAM-1.md';
        $before = hash_file('sha256', $live);
        $stale = str_repeat('0', 64);

        foreach ([
            ['/task/NAM-1/move', ['target_lane' => 'READY', 'actor' => 'Lars', 'expected_revision' => $stale]],
            ['/task/NAM-1/archive', ['disposition' => 'completed', 'actor' => 'Lars', 'expected_revision' => $stale]],
        ] as [$path, $fields]) {
            $response = $this->app()->handle(new Request('POST', $path, body: ['_csrf' => (new CsrfTokenManager())->token(), ...$fields]));

            self::assertSame(409, $response->status, $path);
            self::assertStringContainsString('The card changed', $response->body, $path);
            self::assertSame($before, hash_file('sha256', $live), $path);
        }
        self::assertFileDoesNotExist($this->root . '/.agent-loop/todo/archive/NAM-1.md');
    }

    public function testAMoveTheBoardDoesNotPermitIsRejected(): void
    {
        $response = $this->app()->handle(new Request('POST', '/task/NAM-1/move', body: [
            '_csrf' => (new CsrfTokenManager())->token(),
            'target_lane' => 'DONE',
            'actor' => 'Lars',
        ]));

        self::assertSame(400, $response->status);
        self::assertStringContainsString('- **Lane:** DOING', (string) file_get_contents($this->root . '/.agent-loop/todo/cards/NAM-1.md'));
    }

    public function testTheBoardOffersOneNamedMoveFormPerCardAndDropTargets(): void
    {
        $page = $this->app()->handle(new Request('GET', '/board'));

        self::assertSame(200, $page->status);
        self::assertStringContainsString('data-board-mover', $page->body);
        self::assertStringContainsString('data-board-lane="READY"', $page->body);
        self::assertStringContainsString('draggable="true" data-board-card="NAM-1"', $page->body);
        self::assertSame(1, substr_count($page->body, 'action="/task/NAM-1/move"'));
        self::assertMatchesRegularExpression('/name="expected_revision" value="[0-9a-f]{64}"/', $page->body, 'a drop names the revision the board showed');
        self::assertStringContainsString('<input type="hidden" name="actor" value="" data-remember-actor>', $page->body);
        self::assertStringContainsString('name="target_lane" value="READY"', $page->body);
    }

    public function testTheTaskPageOffersANamedMoveAndANamedArchive(): void
    {
        $page = $this->app()->handle(new Request('GET', '/task/NAM-1'));

        self::assertSame(200, $page->status);
        self::assertStringContainsString('data-task-move', $page->body);
        self::assertStringContainsString('action="/task/NAM-1/archive"', $page->body);
        self::assertStringContainsString('<option value="completed">', $page->body);
        self::assertStringContainsString('<option value="dropped">', $page->body);
    }

    public function testANamedArchiveRecordsTheDispositionAndTheArchiver(): void
    {
        $response = $this->app()->handle(new Request('POST', '/task/NAM-1/archive', body: [
            '_csrf' => (new CsrfTokenManager())->token(),
            'disposition' => 'completed',
            'actor' => 'Lars',
        ]));

        self::assertSame(303, $response->status);
        self::assertSame('/task/NAM-1', $response->headers['Location']);
        self::assertFileDoesNotExist($this->root . '/.agent-loop/todo/cards/NAM-1.md');
        $archived = (string) file_get_contents($this->root . '/.agent-loop/todo/archive/NAM-1.md');
        self::assertStringContainsString('- **' . ArchiveDisposition::FIELD_LABEL . ':** completed', $archived);
        self::assertStringContainsString('- **' . ArchiveDisposition::ARCHIVED_BY_LABEL . ':** Lars', $archived);

        $page = $this->app()->handle(new Request('GET', '/task/NAM-1'));
        self::assertSame(200, $page->status);
        self::assertStringContainsString('data-task-archived-note', $page->body);
        self::assertStringNotContainsString('action="/task/NAM-1/archive"', $page->body);
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function refusedArchives(): iterable
    {
        yield 'no name' => [['disposition' => 'completed']];
        yield 'blank name' => [['disposition' => 'dropped', 'actor' => '   ']];
        yield 'unknown disposition' => [['disposition' => 'standing', 'actor' => 'Lars']];
        yield 'no disposition' => [['actor' => 'Lars']];
        yield 'a name of two lines' => [['disposition' => 'completed', 'actor' => "Lars\nsomeone else"]];
    }

    /**
     * @param array<string, string> $fields
     */
    #[DataProvider('refusedArchives')]
    public function testAnArchiveWithoutANameOrADispositionIsRefusedAndChangesNothing(array $fields): void
    {
        $live = $this->root . '/.agent-loop/todo/cards/NAM-1.md';
        $before = hash_file('sha256', $live);

        $response = $this->app()->handle(new Request('POST', '/task/NAM-1/archive', body: [
            '_csrf' => (new CsrfTokenManager())->token(),
            ...$fields,
        ]));

        self::assertSame(400, $response->status);
        self::assertSame($before, hash_file('sha256', $live));
        self::assertFileDoesNotExist($this->root . '/.agent-loop/todo/archive/NAM-1.md');
    }

    public function testANamedRestoreBringsTheCardBackAndRecordsTheRestorer(): void
    {
        $this->archiveAsLars();

        $response = $this->app()->handle(new Request('POST', '/task/NAM-1/restore', body: [
            '_csrf' => (new CsrfTokenManager())->token(),
            'actor' => 'Maria <QA>',
        ]));

        self::assertSame(303, $response->status);
        self::assertSame('/task/NAM-1', $response->headers['Location']);
        self::assertFileDoesNotExist($this->root . '/.agent-loop/todo/archive/NAM-1.md');
        $card = (string) file_get_contents($this->root . '/.agent-loop/todo/cards/NAM-1.md');
        self::assertStringContainsString('- **' . CardRestore::RESTORED_BY_LABEL . ':** Maria <QA>', $card);
        self::assertStringContainsString('- **' . CardRestore::RESTORED_AT_LABEL . ':** ', $card);
        self::assertStringNotContainsString(ArchiveDisposition::ARCHIVED_BY_LABEL, $card, 'the archive fields no longer apply');

        $page = $this->app()->handle(new Request('GET', '/task/NAM-1'));
        self::assertSame(200, $page->status);
        self::assertStringContainsString('Restored from the archive by <strong>Maria &lt;QA&gt;</strong> at ', $page->body);
        self::assertStringNotContainsString('<details data-task-restore', $page->body);
        self::assertStringContainsString('action="/task/NAM-1/archive"', $page->body, 'the live card can be archived again');
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function refusedRestores(): iterable
    {
        yield 'no name' => [[]];
        yield 'blank name' => [['actor' => '   ']];
        yield 'a name of two lines' => [['actor' => "Lars\nsomeone else"]];
        yield 'a stale revision' => [['actor' => 'Lars', 'expected_revision' => str_repeat('0', 64)]];
    }

    /**
     * @param array<string, string> $fields
     */
    #[DataProvider('refusedRestores')]
    public function testARestoreWithoutANameOrFromAStalePageIsRefusedAndChangesNothing(array $fields): void
    {
        $this->archiveAsLars();
        $archive = $this->root . '/.agent-loop/todo/archive/NAM-1.md';
        $before = hash_file('sha256', $archive);

        $response = $this->app()->handle(new Request('POST', '/task/NAM-1/restore', body: [
            '_csrf' => (new CsrfTokenManager())->token(),
            ...$fields,
        ]));

        self::assertContains($response->status, [400, 409]);
        self::assertSame($before, hash_file('sha256', $archive));
        self::assertFileDoesNotExist($this->root . '/.agent-loop/todo/cards/NAM-1.md');
    }

    public function testTheArchivedTaskPageOffersANamedRestoreWithItsRevision(): void
    {
        $this->archiveAsLars();

        $page = $this->app()->handle(new Request('GET', '/task/NAM-1'));

        self::assertSame(200, $page->status);
        self::assertStringContainsString('<details data-task-restore', $page->body);
        self::assertStringContainsString('action="/task/NAM-1/restore"', $page->body);
        self::assertMatchesRegularExpression('/action="\/task\/NAM-1\/restore".*?name="expected_revision" value="[0-9a-f]{64}"/s', $page->body);
        self::assertStringNotContainsString('data-task-restored', $page->body);
    }

    private function archiveAsLars(): void
    {
        $response = $this->app()->handle(new Request('POST', '/task/NAM-1/archive', body: [
            '_csrf' => (new CsrfTokenManager())->token(),
            'disposition' => 'completed',
            'actor' => 'Lars',
        ]));
        self::assertSame(303, $response->status);
    }

    public function testABoardWithoutAnArchiveOffersNoArchive(): void
    {
        file_put_contents($this->root . '/.agent-loop/todo/kanban.config.json', json_encode([
            'projectPrefix' => 'NAM',
            'cardDirectory' => 'todo/cards',
            'lanes' => ['READY', 'DOING'],
            'transitions' => ['READY' => ['DOING'], 'DOING' => ['READY']],
        ], JSON_THROW_ON_ERROR));

        $page = $this->app()->handle(new Request('GET', '/task/NAM-1'));

        self::assertSame(200, $page->status);
        self::assertStringNotContainsString('action="/task/NAM-1/archive"', $page->body);
    }

    private function app(): Application
    {
        return new Application($this->root, dirname(__DIR__, 2) . '/templates');
    }
}
