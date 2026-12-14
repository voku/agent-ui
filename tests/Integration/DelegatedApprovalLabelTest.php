<?php

declare(strict_types=1);

namespace voku\AgentUi\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use voku\AgentLoop\Workflow\TaskContractStore;
use voku\AgentUi\Application\Application;
use voku\AgentUi\Http\Request;
use voku\AgentUi\Security\CsrfTokenManager;

/**
 * agent-loop 0.21.43: a project may let the acting agent approve a first Contract revision. Every page that
 * names the approver says when that approval was an agent's, never only "Approved by <agent>".
 */
final class DelegatedApprovalLabelTest extends TestCase
{
    private const string LABEL = '(delegated approval, not a human approval)';
    private const array PAGES = ['/task/APP-1', '/task/APP-1/contract', '/task/APP-1/work', '/task/APP-1/evidence', '/task/APP-1/history'];

    private string $root;
    private string $head;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/agent-ui-delegated-' . bin2hex(random_bytes(6));
        if (!mkdir($this->root . '/.agent-loop/todo/cards', 0o775, true)) {
            throw new RuntimeException('Unable to create board fixture root.');
        }
        file_put_contents($this->root . '/.agent-loop/todo/board.md', "# Board Metadata\n\n- **Project prefix:** APP\n");
        // Loop reads the policy as committed at the Contract base commit and at HEAD.
        file_put_contents($this->root . '/.agent-loop/init.json', '{"contract":{"approval":"delegated"}}');
        $git = 'git -C ' . escapeshellarg($this->root);
        exec("$git init -q && $git config user.email x@y.test && $git config user.name X && $git config commit.gpgsign false && $git add -A && $git commit -qm base", $output, $exit);
        self::assertSame(0, $exit, implode("\n", $output));
        $this->head = trim((string) shell_exec("$git rev-parse HEAD"));
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    public function testEveryPageThatNamesTheApproverLabelsADelegatedApproval(): void
    {
        $app = $this->taskWithContract();

        $contract = (new TaskContractStore($this->root))->approve('APP-1', 'agent-a', 1, delegated: true);
        self::assertTrue($contract->isDelegatedApproval());

        foreach (self::PAGES as $path) {
            $response = $app->handle(new Request('GET', $path));
            self::assertSame(200, $response->status, $path);
            self::assertStringContainsString('agent-a', $response->body, $path);
            self::assertStringContainsString(self::LABEL, $response->body, $path);
        }
    }

    public function testAHumanApprovalCarriesNoDelegatedLabel(): void
    {
        $app = $this->taskWithContract();

        (new TaskContractStore($this->root))->approve('APP-1', 'lead', 1);

        foreach (self::PAGES as $path) {
            $response = $app->handle(new Request('GET', $path));
            self::assertSame(200, $response->status, $path);
            self::assertStringNotContainsString(self::LABEL, $response->body, $path);
        }
    }

    private function taskWithContract(): Application
    {
        $app = new Application($this->root, dirname(__DIR__, 2) . '/templates');
        self::assertSame(303, $app->handle(new Request('POST', '/board/new', body: [
            '_csrf' => (new CsrfTokenManager())->token(), 'card_id' => 'APP-1', 'title' => 'Build login', 'lane' => 'BACKLOG',
            'status' => 'todo', 'summary' => 'Login', 'task_brief' => 'Brief.', 'validation' => 'composer test', 'priority' => '2', 'assignee' => 'dev',
        ]))->status);
        (new TaskContractStore($this->root))->create('APP-1', 'Implement login', ['src/Auth/'], [], ['composer test'], 'architect', $this->head);

        return $app;
    }
}
