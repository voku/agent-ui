<?php

declare(strict_types=1);

namespace voku\AgentUi\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use voku\AgentUi\Http\Request;
use voku\AgentUi\Http\Router;

final class RouterTest extends TestCase
{
    /** @return iterable<string, array{Request, array<string, string>}> */
    public static function routes(): iterable
    {
        yield 'health' => [new Request('GET', '/__agent-ui/health'), ['route' => 'health']];
        yield 'home' => [new Request('GET', '/'), ['route' => 'board']];
        yield 'home head' => [new Request('HEAD', '/'), ['route' => 'board']];
        yield 'setup' => [new Request('GET', '/setup'), ['route' => 'setup']];
        yield 'board' => [new Request('GET', '/board'), ['route' => 'board']];
        yield 'board new' => [new Request('GET', '/board/new'), ['route' => 'board_new']];
        yield 'task new' => [new Request('GET', '/task/new'), ['route' => 'board_new']];
        yield 'board create' => [new Request('POST', '/board/new'), ['route' => 'board_create']];
        yield 'task new post' => [new Request('POST', '/task/new'), ['route' => 'board_create']];
        yield 'knowledge' => [new Request('GET', '/knowledge'), ['route' => 'knowledge']];
        yield 'knowledge finding' => [new Request('GET', '/knowledge/findings/finding.2026-08-26.ab12cd'), ['route' => 'knowledge_finding', 'knowledge_id' => 'finding.2026-08-26.ab12cd']];
        yield 'knowledge proposal' => [new Request('GET', '/knowledge/proposals/proposal.2026-08-26.123'), ['route' => 'knowledge_proposal', 'knowledge_id' => 'proposal.2026-08-26.123']];
        yield 'knowledge guidance' => [new Request('GET', '/knowledge/guidance/proposal.2026-08-26.123'), ['route' => 'knowledge_guidance', 'knowledge_id' => 'proposal.2026-08-26.123']];
        yield 'task' => [new Request('GET', '/task/abc-12'), ['route' => 'task', 'task_id' => 'ABC-12']];
        yield 'task progress' => [new Request('GET', '/task/abc-12/progress'), ['route' => 'task_progress', 'task_id' => 'ABC-12']];
        yield 'task edit' => [new Request('GET', '/task/abc-12/edit'), ['route' => 'task_edit', 'task_id' => 'ABC-12']];
        yield 'task update' => [new Request('POST', '/task/abc-12/edit'), ['route' => 'task_update', 'task_id' => 'ABC-12']];
        yield 'task move' => [new Request('POST', '/task/abc-12/move'), ['route' => 'task_move', 'task_id' => 'ABC-12']];
        yield 'task claim' => [new Request('POST', '/task/abc-12/claim'), ['route' => 'task_claim', 'task_id' => 'ABC-12']];
        yield 'task release' => [new Request('POST', '/task/abc-12/release'), ['route' => 'task_release', 'task_id' => 'ABC-12']];
        yield 'task archive' => [new Request('POST', '/task/abc-12/archive'), ['route' => 'task_archive', 'task_id' => 'ABC-12']];
        yield 'task restore' => [new Request('POST', '/task/abc-12/restore'), ['route' => 'task_restore', 'task_id' => 'ABC-12']];
        yield 'task contract' => [new Request('GET', '/task/abc-12/contract'), ['route' => 'task_contract', 'task_id' => 'ABC-12']];
        yield 'task contract propose' => [new Request('POST', '/task/abc-12/contract'), ['route' => 'task_contract_propose', 'task_id' => 'ABC-12']];
        yield 'task learning' => [new Request('GET', '/task/ABC-12/learning'), ['route' => 'task_learning', 'task_id' => 'ABC-12']];
        yield 'task learning needs no card id' => [new Request('GET', '/task/GH-1588-CACHE/learning'), ['route' => 'task_learning', 'task_id' => 'GH-1588-CACHE']];
        yield 'context' => [new Request('GET', '/task/ABC-12/context'), ['route' => 'context', 'task_id' => 'ABC-12']];
        yield 'work' => [new Request('GET', '/task/ABC-12/work'), ['route' => 'work', 'task_id' => 'ABC-12']];
        yield 'evidence' => [new Request('GET', '/task/ABC-12/evidence'), ['route' => 'evidence', 'task_id' => 'ABC-12']];
        yield 'history' => [new Request('GET', '/task/ABC-12/history'), ['route' => 'history', 'task_id' => 'ABC-12']];
        yield 'task review html' => [new Request('GET', '/task/ABC-12/review.html'), ['route' => 'task_review_html', 'task_id' => 'ABC-12']];
        yield 'task explanation html' => [new Request('GET', '/task/ABC-12/explanation.html'), ['route' => 'task_explanation_html', 'task_id' => 'ABC-12']];
        yield 'approve' => [new Request('POST', '/task/ABC-12/approve'), ['route' => 'approve', 'task_id' => 'ABC-12']];
        yield 'a decision keeps the exact id' => [new Request('POST', '/task/gh-7/reject'), ['route' => 'reject', 'task_id' => 'gh-7']];
        yield 'a decision needs no card id' => [new Request('POST', '/task/GH-1588-CACHE/approve'), ['route' => 'approve', 'task_id' => 'GH-1588-CACHE']];
        yield 'agent-loop review page' => [new Request('GET', '/task/GH-1588-CACHE/review.html'), ['route' => 'task_review_html', 'task_id' => 'GH-1588-CACHE']];
        yield 'reject' => [new Request('POST', '/task/ABC-12/reject'), ['route' => 'reject', 'task_id' => 'ABC-12']];
        yield 'review ack' => [new Request('POST', '/task/ABC-12/review-ack'), ['route' => 'review_ack', 'task_id' => 'ABC-12']];
        yield 'learning decision' => [new Request('POST', '/task/ABC-12/learning'), ['route' => 'learning', 'task_id' => 'ABC-12']];
        yield 'attention' => [new Request('POST', '/task/ABC-12/attention'), ['route' => 'attention', 'task_id' => 'ABC-12']];
        yield 'runner run' => [new Request('POST', '/task/ABC-12/runner/run'), ['route' => 'runner_run', 'task_id' => 'ABC-12']];
        yield 'runner resume' => [new Request('POST', '/task/ABC-12/runner/resume'), ['route' => 'runner_resume', 'task_id' => 'ABC-12']];
        yield 'runner cancel' => [new Request('POST', '/task/ABC-12/runner/cancel'), ['route' => 'runner_cancel', 'task_id' => 'ABC-12']];
        yield 'setup install' => [new Request('POST', '/setup/codex/install'), ['route' => 'setup_install', 'agent' => 'codex']];
        yield 'setup remove' => [new Request('POST', '/setup/claude/remove'), ['route' => 'setup_remove', 'agent' => 'claude']];
        yield 'setup policy' => [new Request('POST', '/setup/opencode/sync-policy'), ['route' => 'setup_sync_policy', 'agent' => 'opencode']];
        yield 'setup git' => [new Request('POST', '/setup/sync-git'), ['route' => 'setup_sync_git']];
    }

    /** @param array<string, string> $expected */
    #[DataProvider('routes')]
    public function testMatchesSupportedRoutes(Request $request, array $expected): void
    {
        self::assertSame($expected, (new Router())->match($request));
    }

    public function testEveryLinkInTheTemplatesHasARoute(): void
    {
        $templates = dirname(__DIR__, 2) . '/templates';
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($templates, \FilesystemIterator::SKIP_DOTS));
        $links = [];
        foreach ($files as $file) {
            self::assertInstanceOf(\SplFileInfo::class, $file);
            // An output tag after a slash is an id; anywhere else in an address it is the query.
            $html = preg_replace('~(?<=/)<\?=.*?\?>~s', 'ABC-12', (string) file_get_contents($file->getPathname()));
            preg_match_all('~(?:href|src)="(/[^"?<\#\']*)["?<\#]~', (string) $html, $matches);
            foreach ($matches[1] as $path) {
                $links[$path] = substr($file->getPathname(), strlen($templates) + 1);
            }
        }

        foreach (['progress', 'review.html', 'explanation.html'] as $page) {
            self::assertArrayHasKey('/task/ABC-12/' . $page, $links);
        }
        foreach ($links as $path => $template) {
            try {
                (new Router())->match(new Request('GET', $path));
            } catch (InvalidArgumentException) {
                self::fail($template . ' links to ' . $path . ', which has no route.');
            }
        }
    }

    public function testRejectsUnsupportedMethod(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new Router())->match(new Request('PUT', '/task/ABC-1/runner/run'));
    }

    public function testRejectsUnsafeTaskIdentifier(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new Router())->match(new Request('GET', '/task/../../etc/passwd'));
    }

    public function testRejectsUnsafeKnowledgeIdentifier(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new Router())->match(new Request('GET', '/knowledge/findings/../../etc/passwd'));
    }

    public function testRejectsUnsafeSetupHostIdentifier(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new Router())->match(new Request('POST', '/setup/../../install'));
    }
}
