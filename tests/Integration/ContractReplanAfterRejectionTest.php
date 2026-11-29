<?php

declare(strict_types=1);

namespace voku\AgentUi\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use voku\AgentLoop\Workflow\TaskContract;
use voku\AgentLoop\Workflow\TaskContractStore;
use voku\AgentUi\Application\Application;
use voku\AgentUi\Http\Request;
use voku\AgentUi\Security\CsrfTokenManager;

/**
 * A rejection stops autonomous re-planning (voku/agent-loop#1241, #1277).
 *
 * agent-loop refuses `revise()` after a rejection unless the caller passes the
 * exact rejected revision as an explicit human decision. The Revise form must
 * offer that decision only when the owner projects one, pass it only when a
 * human ticks it, and show a refusal as a rejected request rather than a 500.
 * A change request keeps the ordinary revise path.
 */
final class ContractReplanAfterRejectionTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/agent-ui-replan-' . bin2hex(random_bytes(6));
        if (!mkdir($this->root . '/.agent-loop/todo/cards', 0o775, true)) {
            throw new RuntimeException('Unable to create the fixture root.');
        }
        file_put_contents($this->root . '/.agent-loop/todo/board.md', "# Board Metadata\n\n- **Project prefix:** APP\n");
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->root);
    }

    public function testTheReviseFormOffersTheReplanDecisionForTheRejectedRevision(): void
    {
        $app = $this->contractWith(TaskContract::REJECTION);

        $page = $app->handle(new Request('GET', '/task/APP-1/contract'));

        self::assertSame(200, $page->status);
        self::assertStringContainsString('name="replan_rejected_revision" value="1"', $page->body);
        self::assertStringContainsString('I decide to re-plan rejected revision 1.', $page->body);
    }

    public function testRevisingARejectedRevisionWithoutTheDecisionIsRefusedAndWritesNothing(): void
    {
        $app = $this->contractWith(TaskContract::REJECTION);

        $response = $app->handle(new Request('POST', '/task/APP-1/contract', body: $this->reviseBody()));

        self::assertSame(400, $response->status);
        self::assertStringContainsString('Contract revision refused by agent-loop', $response->body);
        self::assertSame(1, (new TaskContractStore($this->root))->load('APP-1')->revision);
    }

    public function testTheTickedDecisionCreatesAnUnapprovedCandidate(): void
    {
        $app = $this->contractWith(TaskContract::REJECTION);

        $response = $app->handle(new Request('POST', '/task/APP-1/contract', body: $this->reviseBody([
            'replan_decision' => '1',
            'replan_rejected_revision' => '1',
        ])));

        self::assertSame(303, $response->status);
        $contract = (new TaskContractStore($this->root))->load('APP-1');
        self::assertSame(2, $contract->revision);
        self::assertSame(TaskContract::CANDIDATE, $contract->status);
    }

    public function testADecisionForAnotherRevisionIsRefused(): void
    {
        $app = $this->contractWith(TaskContract::REJECTION);

        $response = $app->handle(new Request('POST', '/task/APP-1/contract', body: $this->reviseBody([
            'replan_decision' => '1',
            'replan_rejected_revision' => '7',
        ])));

        self::assertSame(400, $response->status);
        self::assertSame(1, (new TaskContractStore($this->root))->load('APP-1')->revision);
    }

    public function testAChangeRequestKeepsTheOrdinaryRevisePath(): void
    {
        $app = $this->contractWith(TaskContract::CHANGE_REQUEST);

        $page = $app->handle(new Request('GET', '/task/APP-1/contract'));
        self::assertStringNotContainsString('replan_rejected_revision', $page->body);

        $response = $app->handle(new Request('POST', '/task/APP-1/contract', body: $this->reviseBody()));

        self::assertSame(303, $response->status);
        self::assertSame(2, (new TaskContractStore($this->root))->load('APP-1')->revision);
    }

    private function contractWith(string $rejectionKind): Application
    {
        $app = new Application($this->root, dirname(__DIR__, 2) . '/templates');
        $created = $app->handle(new Request('POST', '/board/new', body: [
            '_csrf' => (new CsrfTokenManager())->token(),
            'card_id' => 'APP-1',
            'title' => 'Greeter says hello',
            'lane' => 'BACKLOG',
            'status' => 'todo',
            'summary' => 'Make the greeter friendlier',
            'task_brief' => 'Change Greeter::hi.',
            'validation' => 'php -l src/Greeter.php',
            'priority' => '2',
            'assignee' => 'dev',
        ]));
        self::assertSame(303, $created->status);

        $contracts = new TaskContractStore($this->root);
        $contracts->create(
            taskId: 'APP-1',
            goal: 'Make the greeter friendlier.',
            scope: ['src/Greeter.php'],
            nonGoals: [],
            validation: ['php -l src/Greeter.php'],
            plannedBy: 'planner-agent',
        );
        $contracts->reject('APP-1', 'maintainer', 1, 'Not this way.', kind: $rejectionKind);

        return $app;
    }

    /**
     * @param array<string, string> $extra
     * @return array<string, string>
     */
    private function reviseBody(array $extra = []): array
    {
        return [
            '_csrf' => (new CsrfTokenManager())->token(),
            'contract_action' => 'revise',
            'goal' => 'Make the greeter friendlier, smaller.',
            'scope' => 'src/Greeter.php',
            'validation' => 'php -l src/Greeter.php',
            'planned_by' => 'maintainer',
            ...$extra,
        ];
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
