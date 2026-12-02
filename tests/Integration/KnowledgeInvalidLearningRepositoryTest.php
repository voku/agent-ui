<?php

declare(strict_types=1);

namespace voku\AgentUi\Tests\Integration;

use PHPUnit\Framework\TestCase;
use voku\AgentUi\Application\Application;
use voku\AgentUi\Http\Request;

/**
 * agent-learning refuses to project a repository with an invalid record. That is the repository's
 * state, not a crash: the Knowledge page shows the owner's reason instead of a bare 500.
 */
final class KnowledgeInvalidLearningRepositoryTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/agent-ui-invalid-learning-' . bin2hex(random_bytes(6));
        $learning = $this->root . '/.agent-loop/learning';
        mkdir($learning . '/findings/validated', 0o775, true);
        file_put_contents(
            $learning . '/config.json',
            json_encode(['schema_version' => '1.0', 'task_id_pattern' => '^[A-Z]+-[0-9]+$'], JSON_THROW_ON_ERROR),
        );
        file_put_contents($learning . '/findings/validated/finding.2026-01-01.001.json', '{"id": "finding.2026-01-01.001"');
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    public function testAnInvalidLearningRecordRendersTheOwnerReasonInsteadOfAServerError(): void
    {
        $response = (new Application($this->root, dirname(__DIR__, 2) . '/templates'))
            ->handle(new Request('GET', '/knowledge'));

        self::assertSame(503, $response->status);
        self::assertStringContainsString('Learning repository is invalid', $response->body);
        self::assertStringContainsString('finding.2026-01-01.001.json', $response->body);
        self::assertStringContainsString('Reported by agent-learning', $response->body);
        self::assertStringNotContainsString('Something went wrong', $response->body);
    }
}
