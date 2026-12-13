<?php

declare(strict_types=1);

namespace voku\AgentUi\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use voku\AgentLoop\Workflow\TaskContractStore;
use voku\AgentLoop\Workflow\WorkflowReportCommand;
use voku\AgentUi\Integration\AgentLoop\AuditTrailGateway;
use voku\AgentUi\Integration\AgentLoop\ValidationAuditSnapshot;

final class AuditTrailGatewayTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/agent-ui-audit-' . bin2hex(random_bytes(6));
        mkdir($this->root . '/src', 0o775, true);
        file_put_contents($this->root . '/src/Foo.php', "<?php\nfinal class Foo {}\n");
    }

    protected function tearDown(): void
    {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->root, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($iterator as $item) {
            if (!$item instanceof SplFileInfo) {
                continue;
            }
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($this->root);
    }

    public function testAdaptsPublicOwnerReportWithoutParsingOwnerFiles(): void
    {
        $contracts = new TaskContractStore($this->root);
        $contracts->create(
            'TASK-1',
            'Make audit facts readable.',
            ['src/Foo.php'],
            [],
            ['php -l src/Foo.php'],
            'planner',
        );
        $contracts->approve('TASK-1', 'approver', $contracts->load('TASK-1')->revision);

        $audit = (new AuditTrailGateway($this->root))->task('TASK-1');

        self::assertSame('TASK-1', $audit->taskId);
        self::assertSame('approved', $audit->contractStatus);
        self::assertSame(1, $audit->contractRevision);
        self::assertSame('approver', $audit->approvalBy);
        self::assertCount(1, $audit->validation);
        self::assertSame('missing', $audit->validation[0]->status);
        self::assertSame('Contract approved', $audit->timeline[0]->title);
        self::assertFalse($audit->reviewExists);
        self::assertNull($audit->reviewStatus);
        self::assertNull($audit->learningDecision);
    }

    public function testRemoteProofIsIndependentOfReuseAndOnlyActionsLinksAreRendered(): void
    {
        $report = (new WorkflowReportCommand($this->root))->buildReport('TASK-2');
        $gateway = new AuditTrailGateway($this->root);
        self::assertSame([], $gateway->fromReport($report)->remoteVerification);
        $report['remote_verification'] = null;
        self::assertTrue($gateway->fromReport($report)->verificationEvidenceUnreadable);
        $url = 'https://github.com/acme/project/actions/runs/321/attempts/2';
        $row = ['url' => $url, 'command' => 'composer <ci>', 'coverage' => 'declared', 'observed_jobs_and_steps' => 'test / lint'];
        $report['remote_verification'] = [
            $row,
            ['url' => 'javascript:alert(1)'] + $row,
            ['url' => $url, 'command' => 'composer check', 'coverage' => 'human_attested', 'attested_by' => '<name>'],
        ];
        $audit = $gateway->fromReport($report);
        self::assertCount(2, $audit->remoteVerification);
        $renderer = new \voku\AgentUi\View\TemplateRenderer(dirname(__DIR__, 2) . '/templates');
        $html = $renderer->render('evidence/_remote', ['audit' => $audit]);
        foreach ([$url, 'Observed CI steps', 'test / lint', 'Human attestation', '&lt;name&gt;', 'composer &lt;ci&gt;'] as $label) {
            self::assertStringContainsString($label, $html);
        }
        self::assertStringNotContainsString('javascript:', $html);
    }

    public function testAReusedPassIsShownAsReusedNotAsAnExecution(): void
    {
        $report = $this->ownerReportWithOneValidationRow([
            'status' => 'passed',
            'exit_code' => 0,
            'duration_ms' => null,
            'executed_at' => '2026-11-29T09:35:55+00:00',
            'source' => 'session',
            'note' => 'Recorded CI URL',
            'reused' => true,
        ]);

        $audit = (new AuditTrailGateway($this->root))->fromReport($report);

        self::assertSame('Recorded CI URL', $audit->validation[0]->note);
        self::assertTrue($audit->validation[0]->reused);
        self::assertSame('reused, not executed · recorded 2026-11-29T09:35:55+00:00', $audit->validation[0]->executedLabel());
        $entries = array_values(array_filter($audit->timeline, static fn($entry): bool => $entry->at === '2026-11-29T09:35:55+00:00'));
        self::assertCount(1, $entries);
        self::assertSame('validation_reused', $entries[0]->kind);
        self::assertSame('Validation reused (not executed)', $entries[0]->title);
    }

    public function testAnExecutedPassAndAnOlderOwnerRowWithoutTheFieldRenderAsBefore(): void
    {
        foreach ([['reused' => false], []] as $extra) {
            $report = $this->ownerReportWithOneValidationRow([
                'status' => 'passed',
                'exit_code' => 0,
                'duration_ms' => 1200,
                'executed_at' => '2026-11-29T09:30:00+00:00',
                'source' => 'session',
            ] + $extra);

            $audit = (new AuditTrailGateway($this->root))->fromReport($report);

            self::assertFalse($audit->validation[0]->reused);
            self::assertSame('2026-11-29T09:30:00+00:00', $audit->validation[0]->executedLabel());
            $entries = array_values(array_filter($audit->timeline, static fn($entry): bool => $entry->at === '2026-11-29T09:30:00+00:00'));
            self::assertSame('Validation passed', $entries[0]->title);
        }
    }

    public function testExecutedLabelForEveryState(): void
    {
        self::assertSame('not executed', (new ValidationAuditSnapshot('c', 1, 'missing', null, null, null, 'session'))->executedLabel());
        self::assertSame('not executed', (new ValidationAuditSnapshot('c', 1, 'missing', null, null, null, 'session', true))->executedLabel());
        self::assertSame('t', (new ValidationAuditSnapshot('c', 1, 'passed', 0, 5, 't', 'session'))->executedLabel());
        self::assertSame('reused, not executed · recorded t', (new ValidationAuditSnapshot('c', 1, 'passed', 0, null, 't', 'session', true))->executedLabel());
    }

    /**
     * A real owner report for an approved Contract, with its validation row replaced by the given owner-shaped row.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function ownerReportWithOneValidationRow(array $row): array
    {
        $contracts = new TaskContractStore($this->root);
        if ($contracts->find('TASK-2') === null) {
            $contracts->create('TASK-2', 'Show reused validation honestly.', ['src/Foo.php'], [], ['php -l src/Foo.php'], 'planner');
            $contracts->approve('TASK-2', 'approver', $contracts->load('TASK-2')->revision);
        }
        $report = (new WorkflowReportCommand($this->root))->buildReport('TASK-2');
        self::assertIsArray($report['validation']);
        self::assertIsArray($report['validation'][0]);
        self::assertArrayHasKey('reused', $report['validation'][0], 'agent-loop 0.21.2 reports the reused field');
        $report['validation'] = [['command' => 'php -l src/Foo.php', 'contract_revision' => 1] + $row];

        return $report;
    }
}
