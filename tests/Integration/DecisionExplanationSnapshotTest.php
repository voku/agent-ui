<?php

declare(strict_types=1);

namespace voku\AgentUi\Tests\Integration;

use PHPUnit\Framework\TestCase;
use voku\AgentLoop\ProjectLayout;
use voku\AgentLoop\Workflow\Explanation\DecisionBinding;
use voku\AgentLoop\Workflow\Explanation\DecisionExplanationStore;
use voku\AgentLoop\Workflow\TaskContractStore;
use voku\AgentUi\Integration\AgentLoop\DecisionExplanationSnapshot;

/**
 * The decision page shows the explanation agent-loop saved, with the owner's
 * binding status, and serves the owner's own page. agent-ui never decides
 * whether an explanation still matches the decision.
 */
final class DecisionExplanationSnapshotTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/agent-ui-explanation-' . bin2hex(random_bytes(4));
        mkdir($this->root, 0o775, true);
        (new TaskContractStore($this->root))->create(
            taskId: 'EXPLAIN-1',
            goal: 'Pick the ownership model for shared asset roots.',
            scope: ['src/Init'],
            nonGoals: [],
            validation: ['composer ci'],
            plannedBy: 'codex',
        );
    }

    protected function tearDown(): void
    {
        $this->remove($this->root);
    }

    public function testOldLinkNeverReturnsReplacementExplanation(): void
    {
        $store = new DecisionExplanationStore($this->root);
        $store->save('EXPLAIN-1', self::document());
        $original = DecisionExplanationSnapshot::forTask($this->root, 'EXPLAIN-1');
        self::assertNotNull($original);
        self::assertNotNull($original->digest);
        $store->save('EXPLAIN-1', str_replace('Copy or share?', 'Replacement', self::document()));
        $html = DecisionExplanationSnapshot::html($this->root, 'EXPLAIN-1', $original->digest);
        if ($html !== null) {
            self::assertStringContainsString('Copy or share?', $html);
            self::assertStringNotContainsString('Replacement', $html);
        }
        self::assertNotSame(DecisionExplanationSnapshot::html($this->root, 'EXPLAIN-1'), $html);
    }

    public function testNoSavedExplanationIsNone(): void
    {
        self::assertNull(DecisionExplanationSnapshot::forTask($this->root, 'EXPLAIN-1'));
        self::assertNull(DecisionExplanationSnapshot::html($this->root, 'EXPLAIN-1'));
    }

    public function testASavedExplanationCarriesTheOwnersBindingAndPage(): void
    {
        (new DecisionExplanationStore($this->root))->save('EXPLAIN-1', self::document());

        $snapshot = DecisionExplanationSnapshot::forTask($this->root, 'EXPLAIN-1');
        self::assertNotNull($snapshot);
        self::assertSame('Copy or share?', $snapshot->title);
        // The document names no decision, so the owner reports it as not linked to the pending one.
        self::assertSame(DecisionBinding::UNBOUND, $snapshot->status);
        self::assertNotSame('', (string) $snapshot->reason);
        self::assertNull($snapshot->error);

        $html = DecisionExplanationSnapshot::html($this->root, 'EXPLAIN-1');
        self::assertIsString($html);
        self::assertStringStartsWith('<!DOCTYPE html>', $html);
        self::assertStringContainsString('Copy or share?', $html);
    }

    public function testAnUnreadableSavedExplanationShowsTheOwnersError(): void
    {
        $path = (new ProjectLayout($this->root))->decisionExplanationPath('EXPLAIN-1');
        mkdir(dirname($path), 0o775, true);
        file_put_contents($path, '{"schema":');

        $snapshot = DecisionExplanationSnapshot::forTask($this->root, 'EXPLAIN-1');
        self::assertNotNull($snapshot);
        self::assertSame(DecisionExplanationSnapshot::UNREADABLE, $snapshot->status);
        self::assertStringContainsString('The saved explanation for EXPLAIN-1 is invalid', (string) $snapshot->error);
        self::assertNull(DecisionExplanationSnapshot::html($this->root, 'EXPLAIN-1'));
    }

    private static function document(): string
    {
        return json_encode([
            'schema' => 'agent-loop.decision-explanation/1',
            'title' => 'Copy or share?',
            'decision' => null,
            'blocks' => [
                ['kind' => 'facts', 'items' => [['statement' => 'Two projects remove each other\'s files.', 'basis' => 'reproduced', 'evidence' => ['#1440']]]],
                ['kind' => 'diagram', 'title' => 'Flow', 'mermaid' => "flowchart LR\n  a[Old] -->|copy| b[New]"],
            ],
        ], JSON_THROW_ON_ERROR);
    }

    private function remove(string $path): void
    {
        if (is_dir($path) && !is_link($path)) {
            foreach (scandir($path) ?: [] as $entry) {
                if ($entry !== '.' && $entry !== '..') {
                    $this->remove($path . '/' . $entry);
                }
            }
            rmdir($path);
        } elseif (file_exists($path) || is_link($path)) {
            unlink($path);
        }
    }
}
