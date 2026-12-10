<?php

declare(strict_types=1);

namespace voku\AgentUi\Tests\Integration;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use UnexpectedValueException;
use voku\AgentLoop\Workflow\WorkflowCoordinationProjector;
use voku\AgentUi\Application\Application;
use voku\AgentUi\Http\Request;
use voku\AgentUi\Integration\AgentLoop\WorkflowCoordinationGateway;
use voku\AgentUi\Security\CsrfTokenManager;

/** The coordination view is agent-loop's own projection, mapped verbatim; the UI adds no grouping or authority. */
final class WorkflowCoordinationGatewayTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/agent-ui-coordination-' . bin2hex(random_bytes(6));
        if (!mkdir($this->root . '/.agent-loop/todo/cards', 0o775, true)) {
            throw new RuntimeException('Unable to create board fixture root.');
        }
        file_put_contents($this->root . '/.agent-loop/todo/board.md', "# Board Metadata\n\n- **Project prefix:** APP\n");
        $app = new Application($this->root, dirname(__DIR__, 2) . '/templates');
        $response = $app->handle(new Request('POST', '/board/new', body: [
            '_csrf' => (new CsrfTokenManager())->token(),
            'card_id' => 'APP-1',
            'title' => 'Card APP-1',
            'lane' => 'BACKLOG',
            'status' => 'todo',
        ]));
        self::assertSame(303, $response->status);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->root);
    }

    public function testItMapsTheOwnerProjectionWithItsGroupsAndCounts(): void
    {
        $now = new DateTimeImmutable('2026-12-07T12:00:00+00:00');
        $owner = (new WorkflowCoordinationProjector($this->root))->project($now);

        $view = (new WorkflowCoordinationGateway($this->root))->coordination($now);

        $ownerGroups = $owner['groups'];
        self::assertIsArray($ownerGroups);
        self::assertSame(array_keys($ownerGroups), array_keys($view->groups), 'groups keep the owner order');
        self::assertSame($owner['counts'], $view->counts);
        self::assertSame($owner['observed_at'], $view->observedAt);
        self::assertSame('unknown', $view->hostRuntime);
        self::assertSame($owner['note'], $view->note);
        $tasks = [];
        foreach ($view->groups as $group => $entries) {
            foreach ($entries as $entry) {
                $tasks[$entry['task_id']] = $group;
            }
        }
        self::assertArrayHasKey('APP-1', $tasks);
        foreach ($view->groups as $group => $entries) {
            $ownerEntries = $ownerGroups[$group];
            self::assertIsArray($ownerEntries);
            self::assertCount(count($ownerEntries), $entries);
            foreach ($entries as $index => $mapped) {
                $entry = $ownerEntries[$index];
                self::assertIsArray($entry);
                self::assertSame($entry['task_id'], $mapped['task_id']);
                self::assertSame($entry['next_action'], $mapped['next_action']);
                self::assertSame($entry['next_action_kind'], $mapped['next_action_kind']);
                self::assertSame($entry['state'], $mapped['state']);
            }
        }
    }

    public function testAnUnsupportedSchemaIsRefusedInsteadOfRenderedOnAGuess(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('schema 2.0 is not supported');

        WorkflowCoordinationGateway::fromOwnerArray(['schema_version' => '2.0', 'groups' => []]);
    }

    public function testAnUnknownGroupAndMalformedFieldsStayNeutral(): void
    {
        $view = WorkflowCoordinationGateway::fromOwnerArray([
            'schema_version' => '1.0',
            'host_runtime' => 'unknown',
            'counts' => ['future_group' => 1],
            'groups' => [
                'future_group' => [[
                    'task_id' => 'APP-9',
                    'claim' => ['actor' => 7],
                    'sessions' => ['not-a-session'],
                    'human_decision' => ['card' => ['title' => 'Approve the Contract?']],
                    'contract_revision' => '3',
                    'disagreements' => [['code' => 'board.x', 'owner' => 'agent-kanban', 'message' => 'Kept.'], ['code' => 7], 'garbage'],
                ]],
            ],
            'unreadable_sources' => [['source' => 'board:main', 'error' => 'broken card'], 'garbage'],
        ]);

        self::assertSame(['future_group'], array_keys($view->groups));
        $entry = $view->groups['future_group'][0];
        self::assertSame('APP-9', $entry['task_id']);
        self::assertNull($entry['claim']);
        self::assertSame([], $entry['sessions']);
        self::assertNull($entry['contract_revision']);
        self::assertSame('Approve the Contract?', $entry['decision_title']);
        self::assertSame([['code' => 'board.x', 'owner' => 'agent-kanban', 'message' => 'Kept.']], $entry['disagreements']);
        self::assertSame('unknown', $view->workspaceAttribution, 'a missing attribution is unknown, never guessed');
        self::assertSame([['source' => 'board:main', 'error' => 'broken card']], $view->unreadableSources);
    }

    public function testAnAllDigitTaskIdTheOwnerHandsOverAsAnIntIsKept(): void
    {
        if (!mkdir($this->root . '/.agent-loop/contracts/123', 0o775, true)) {
            throw new RuntimeException('Unable to create contract fixture directory.');
        }
        $now = new DateTimeImmutable('2026-12-07T12:00:00+00:00');
        $owner = (new WorkflowCoordinationProjector($this->root))->project($now);

        $view = (new WorkflowCoordinationGateway($this->root))->coordination($now);

        $ownerIds = [];
        $ownerGroups = $owner['groups'];
        self::assertIsArray($ownerGroups);
        foreach ($ownerGroups as $entries) {
            self::assertIsArray($entries);
            foreach ($entries as $entry) {
                self::assertIsArray($entry);
                $ownerIds[] = $entry['task_id'];
            }
        }
        // Older owners hand an all-digit id over as an int (PHP array keys), newer ones as the string it is.
        self::assertContains('123', array_map(static fn(mixed $id): string => is_int($id) || is_string($id) ? (string) $id : '', $ownerIds), 'the owner reports the all-digit task');
        $mapped = [];
        foreach ($view->groups as $group => $entries) {
            self::assertCount((int) ($view->counts[$group] ?? 0), $entries, 'every counted task is listed');
            foreach ($entries as $entry) {
                $mapped[] = $entry['task_id'];
            }
        }
        self::assertContains('123', $mapped);
    }

    private function removeDirectory(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }
        foreach (scandir($path) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $full = $path . '/' . $entry;
            is_dir($full) ? $this->removeDirectory($full) : unlink($full);
        }
        rmdir($path);
    }
}
