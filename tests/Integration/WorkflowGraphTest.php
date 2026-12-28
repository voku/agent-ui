<?php

declare(strict_types=1);

namespace voku\AgentUi\Tests\Integration;

use DOMDocument;
use DOMElement;
use DOMXPath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use voku\AgentLoop\Execution\AttentionKind;
use voku\AgentLoop\Execution\ExecutionFlow;
use voku\AgentLoop\Execution\ExecutionFlowProjector;
use voku\AgentLoop\Execution\ExecutionPlan;
use voku\AgentLoop\Execution\ExecutionPlanStore;
use voku\AgentLoop\Execution\ExecutionProfile;
use voku\AgentLoop\Execution\ExecutionProfileName;
use voku\AgentLoop\Execution\ExecutionStateStore;
use voku\AgentUi\Application\Application;
use voku\AgentUi\Http\Request;
use voku\AgentUi\Integration\AgentLoop\WorkflowGraphSnapshot;
use voku\AgentUi\View\TemplateRenderer;

/**
 * The drawn graph is agent-loop's execution plan: when the plan changes, the drawing changes, and a line agent-loop
 * did not report, or one that is missing, fails here. The expected lines always come from agent-loop, never from a
 * list in this test.
 */
final class WorkflowGraphTest extends TestCase
{
    private string $root = '';

    protected function tearDown(): void
    {
        if ($this->root !== '') {
            exec('rm -rf ' . escapeshellarg($this->root) . ' ' . escapeshellarg($this->root . '-ws'));
        }
    }

    /** @return iterable<string, array{ExecutionPlan}> */
    public static function plans(): iterable
    {
        $standard = ExecutionProfile::firstParty(ExecutionProfileName::STANDARD);
        yield 'surgical' => [self::plan(ExecutionProfile::firstParty(ExecutionProfileName::SURGICAL))];
        yield 'standard' => [self::plan($standard)];
        yield 'hardened' => [self::plan(ExecutionProfile::firstParty(ExecutionProfileName::HARDENED))];
        yield 'three selected reviews' => [self::plan($standard->withReviewers(['correctness', 'security', 'architecture']), ['correctness', 'security', 'architecture'])];
        yield 'one selected review' => [self::plan($standard->withReviewers(['correctness']), ['correctness'])];
        yield 'a required review after the round' => [self::plan($standard->withRequiredReviewers(['security']))];
        yield 'repair after a failed verify' => [self::plan($standard, policy: ['pre_review' => ['composer test'], 'acceptance' => ['composer ci']])];
    }

    #[DataProvider('plans')]
    public function testTheDrawingHasEveryStageAndRouteOfThePlanAndNoOther(ExecutionPlan $plan): void
    {
        $flow = (new ExecutionFlowProjector())->project($plan, null);
        $graph = WorkflowGraphSnapshot::fromOwner($flow);
        $page = self::page(self::render($graph));

        self::assertSame(
            array_map(static fn($stage): string => $stage->id, $plan->stages),
            array_values(array_filter(self::attributes($page, '//*[@data-wf-node]', 'data-wf-node'), static fn(string $id): bool => $id !== '')),
        );
        $expected = array_map(static fn($route): string => $route->from . ' ' . $route->outcome->value . ' ' . $route->to, $flow->routes);
        $drawn = [];
        foreach (self::elements($page, '//*[@data-wf-route]') as $line) {
            $number = (int) $line->getAttribute('data-wf-route');
            self::assertArrayNotHasKey($number, $drawn, 'A route is drawn once.');
            $drawn[$number] = $line->getAttribute('data-wf-from') . ' ' . $graph->routes[$number]['outcome'] . ' ' . $line->getAttribute('data-wf-to');
            self::assertStringContainsString('wf-route--possible', $line->getAttribute('class'), 'Nothing has run yet.');
        }
        self::assertSame($expected, $drawn);
        self::assertSame(self::render($graph), self::render(WorkflowGraphSnapshot::fromOwner($flow)), 'The same plan gives the same bytes.');
        self::assertSame(
            count(self::elements($page, '//*[@data-wf-round]')),
            count(self::elements($page, '//*[contains(@class, "workflow-graph__legend")]/*[normalize-space()="Review round · any order"]')),
            'The legend names a review round exactly when the graph frames one.',
        );
        self::assertNull($graph->attention, 'A plan that has not started reports no Attention.');
        self::assertStringNotContainsString('data-workflow-graph-attention', self::render($graph));
    }

    public function testTheGraphNamesTheAttentionKindThePlanReportsAndInventsNone(): void
    {
        $plan = self::plan(ExecutionProfile::firstParty(ExecutionProfileName::STANDARD));
        $projected = (new ExecutionFlowProjector())->project($plan, null);
        $flow = new ExecutionFlow(
            $projected->taskId,
            $projected->runId,
            $projected->profile,
            $projected->executionPlanDigest,
            $projected->stages,
            $projected->routes,
            $projected->transitions,
            AttentionKind::VALIDATION_CONFLICT,
            false,
        );
        $graph = WorkflowGraphSnapshot::fromOwner($flow);
        self::assertSame('validation_conflict', $graph->attention);
        $html = self::render($graph);
        self::assertStringContainsString('data-workflow-graph-attention="validation_conflict"', $html);
        self::assertStringContainsString('validation conflict', $html);

        $clear = WorkflowGraphSnapshot::fromOwner($projected);
        self::assertNull($clear->attention);
        self::assertStringNotContainsString('data-workflow-graph-attention', self::render($clear));
    }

    public function testTheLegendNamesTakenHumanReviewRoundAndStageStatusMeanings(): void
    {
        $html = self::render(WorkflowGraphSnapshot::fromOwner((new ExecutionFlowProjector())->project(
            self::plan(
                ExecutionProfile::firstParty(ExecutionProfileName::STANDARD),
                policy: ['pre_review' => ['composer test'], 'acceptance' => ['composer ci']],
            ),
            null,
        )));
        foreach ([
            'taken by the Run',
            'allowed by the plan, not taken',
            'human decision',
            'Review round · any order',
            'way back to an earlier stage',
            'done',
            'current',
            'waiting',
            'pending',
        ] as $text) {
            self::assertStringContainsString($text, $html, $text);
        }
        $page = self::page($html);
        self::assertCount(1, self::elements($page, '//*[contains(@class, "wf-route--human")]'));
        self::assertNotSame([], self::elements($page, '//*[contains(@class, "wf-route--back")]'));
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/templates/layout/app.css');
        self::assertMatchesRegularExpression('/\.wf-route--human[^{]*\{[^}]*stroke:\s*var\(--attention\)/', $css);
    }

    /** Every line starts at the box it comes from and ends at the box it names, so the picture says what the data says. */
    #[DataProvider('plans')]
    public function testEveryLineTouchesItsTwoStagesAndNoBoxesOverlap(ExecutionPlan $plan): void
    {
        $page = self::page(self::render(WorkflowGraphSnapshot::fromOwner((new ExecutionFlowProjector())->project($plan, null))));
        $boxes = [];
        foreach (self::elements($page, '//*[@data-wf-node]') as $node) {
            $rect = self::elements($page, './*[local-name()="rect"]', $node)[0];
            $boxes[$node->getAttribute('data-wf-node')] = array_map(static fn(string $name): int => (int) $rect->getAttribute($name), ['x', 'y', 'width', 'height']);
        }
        foreach ($boxes as $id => [$x, $y, $width, $height]) {
            foreach ($boxes as $other => [$x2, $y2, $width2, $height2]) {
                self::assertTrue($id === $other || $x + $width < $x2 || $x2 + $width2 < $x || $y + $height < $y2 || $y2 + $height2 < $y, $id . ' overlaps ' . $other);
            }
        }
        foreach (self::elements($page, '//*[@data-wf-route]') as $line) {
            [$path, $head] = self::elements($page, './*[local-name()="path"]', $line);
            foreach (['data-wf-from' => $path, 'data-wf-to' => $head] as $side => $shape) {
                self::assertSame(2, sscanf($shape->getAttribute('d'), 'M %d %d', $x1, $y1));
                [$x, $y, $width, $height] = $boxes[$line->getAttribute($side)];
                self::assertTrue($x1 >= $x && $x1 <= $x + $width && $y1 >= $y && $y1 <= $y + $height, $line->getAttribute($side));
            }
        }
    }

    public function testARealRunShowsParallelReviewsReworkAndOnlyTheRoutesItTook(): void
    {
        $run = $this->startRun();
        $run->build(1);

        // Both reviews are open at once, and no line leads from one to the other.
        $open = $this->graphPage();
        self::assertSame(['correctness-review', 'blindspot-review'], self::attributes($open, '//*[@data-wf-status="current"]', 'data-wf-node'));
        self::assertSame([], self::elements($open, '//*[@data-wf-from="correctness-review" and @data-wf-to="blindspot-review"]'));
        self::assertCount(1, self::elements($open, '//*[@data-wf-round]'));
        $this->assertDrawnAsOwnerReports($open);

        $run->review('blindspot-review', 'changes_required', 1);
        $half = $this->graphPage();
        self::assertSame(['correctness-review'], self::attributes($half, '//*[@data-wf-status="current"]', 'data-wf-node'));
        self::assertSame('', self::attributes($half, '//*[@data-workflow-transitions]/*[last()]', 'data-wf-routes')[0], 'One of two verdicts moves nothing.');
        $this->assertDrawnAsOwnerReports($half);

        $run->review('correctness-review', 'pass', 1);
        $rework = $this->graphPage();
        self::assertSame(['build'], self::attributes($rework, '//*[@data-wf-status="current"]', 'data-wf-node'));
        self::assertContains('blindspot-review build', self::taken($rework));
        self::assertNotContains('correctness-review verify', self::taken($rework));
        $this->assertDrawnAsOwnerReports($rework);

        $run->build(2);
        $run->review('correctness-review', 'pass', 2);
        $run->review('blindspot-review', 'pass', 2);
        $passed = $this->graphPage();
        self::assertContains('correctness-review verify', self::taken($passed));
        self::assertContains('blindspot-review verify', self::taken($passed));
        self::assertStringContainsString('completed ×2', self::elements($passed, '//*[@data-wf-from="build"]')[0]->textContent);
        $this->assertDrawnAsOwnerReports($passed);
    }

    /** A refresh carries the open decision too, so a graph that would exceed its share is left out. */
    public function testAnOversizedGraphIsLeftOutOfARefreshAndNotOfThePage(): void
    {
        $this->startRun();
        $templates = $this->root . '/templates';
        exec('cp -R ' . escapeshellarg(dirname(__DIR__, 2) . '/templates') . ' ' . escapeshellarg($templates), $output, $status);
        self::assertSame(0, $status);
        // Stands for a Run with a very long history: the graph alone would exceed the whole refresh.
        file_put_contents($templates . '/task/_workflow-graph.php', '<?= $graph === null ? "" : str_repeat("x", 300000) ?>', FILE_APPEND);
        $app = new Application($this->root, $templates);

        $refresh = $app->handle(new Request('GET', '/task/UI-1/progress.json'));
        self::assertSame(200, $refresh->status);
        $json = json_decode($refresh->body, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($json);
        self::assertNotSame('', $json['next_action'] ?? '');
        self::assertIsString($json['graph_html'] ?? null);
        self::assertStringContainsString('data-workflow-graph-too-large', $json['graph_html']);
        self::assertStringContainsString('<svg', $app->handle(new Request('GET', '/task/UI-1/progress'))->body);
    }

    public function testADamagedPlanIsReportedAndNotShownAsNoPlan(): void
    {
        $this->startRun();
        $files = glob($this->root . '/.agent-loop/runs/UI-1/*plan*.json') ?: [];
        self::assertNotSame([], $files);
        foreach ($files as $file) {
            file_put_contents($file, '{');
        }
        $log = ini_set('error_log', '/dev/null');
        try {
            $page = $this->graphPage();
        } finally {
            ini_set('error_log', (string) $log);
        }

        self::assertCount(1, self::elements($page, '//*[@data-workflow-graph-unreadable]'));
        self::assertSame([], self::elements($page, '//*[@data-workflow-graph-empty or @data-wf-route]'));
    }

    /** Compares the page with what agent-loop's own stores say, not with the projection the page was drawn from. */
    private function assertDrawnAsOwnerReports(DOMXPath $page): void
    {
        $plan = (new ExecutionPlanStore($this->root))->load('UI-1');
        $state = (new ExecutionStateStore($this->root))->find('UI-1');
        self::assertNotNull($state);
        self::assertSame(
            array_map(static fn($accepted): string => $accepted->result->stageId, $state->history),
            self::attributes($page, '//*[@data-workflow-transitions]/*[@data-wf-stage]', 'data-wf-stage'),
        );
        $open = array_keys(ExecutionStateStore::openReviewStages($plan, $state));
        self::assertSame(
            match (true) {
                $open !== [] => $open,
                $state->currentStageId === null => [],
                default => [$state->currentStageId],
            },
            self::attributes($page, '//*[@data-wf-status="current"]', 'data-wf-node'),
        );
        // A line is solid exactly when an accepted result took it.
        $numbers = [];
        foreach (self::attributes($page, '//*[@data-workflow-transitions]/*[@data-wf-stage]', 'data-wf-routes') as $routes) {
            $numbers = [...$numbers, ...array_filter(explode(' ', $routes), static fn(string $number): bool => $number !== '')];
        }
        $numbers = array_values(array_unique($numbers));
        sort($numbers, SORT_NUMERIC);
        self::assertSame($numbers, self::attributes($page, '//*[contains(@class, "wf-route--taken")]', 'data-wf-route'));
    }

    private function startRun(): ReviewRoundFixture
    {
        $this->root = sys_get_temp_dir() . '/agent-ui-graph-' . bin2hex(random_bytes(6));
        mkdir($this->root . '/src', 0o775, true);
        mkdir($this->root . '/.agent-loop/todo/cards', 0o775, true);
        file_put_contents($this->root . '/.agent-loop/todo/board.md', "# Board Metadata\n\n- **Project prefix:** UI\n");
        file_put_contents($this->root . '/.agent-loop/todo/cards/UI-1.md', "# UI-1: Graph fixture\n\n- **Lane:** BACKLOG\n- **Status:** todo\n\n## Summary\n\nA real Run.\n\n## Agent Task Brief\n\nChange the worker.\n");
        file_put_contents($this->root . '/.gitignore', "/.agent-loop/\n");
        file_put_contents($this->root . '/src/Worker.php', "<?php\nfinal class Worker {}\n");
        $git = 'git -C ' . escapeshellarg($this->root);
        exec($git . ' init -q && ' . $git . ' config user.email t@example.test && ' . $git . ' config user.name t && ' . $git . ' add -A && ' . $git . ' commit -q -m base 2>&1', $output, $status);
        self::assertSame(0, $status, implode("\n", $output));

        $run = new ReviewRoundFixture($this->root, $this->root . '-ws', 'UI-1');
        $run->start(trim((string) shell_exec($git . ' rev-parse HEAD')));

        return $run;
    }

    private function graphPage(): DOMXPath
    {
        $app = new Application($this->root, dirname(__DIR__, 2) . '/templates');
        $page = $app->handle(new Request('GET', '/task/UI-1/progress'));
        self::assertSame(200, $page->status);
        $json = json_decode($app->handle(new Request('GET', '/task/UI-1/progress.json'))->body, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($json);
        self::assertIsString($json['graph_html'] ?? null);
        self::assertStringContainsString($json['graph_html'], $page->body, 'A refresh shows the graph the page shows.');

        return self::page($json['graph_html']);
    }

    /**
     * @param non-empty-list<string>|null $reviewers
     * @param array{pre_review: non-empty-list<string>, acceptance: non-empty-list<string>}|null $policy
     */
    private static function plan(ExecutionProfile $profile, ?array $reviewers = null, ?array $policy = null): ExecutionPlan
    {
        return ExecutionPlan::resolve(
            $profile,
            'UI-1',
            'run:UI-1:1',
            1,
            ['path' => 'contract.json', 'sha256' => 'sha256:' . str_repeat('a', 64)],
            str_repeat('b', 40),
            '2026-12-28T09:00:00+00:00',
            reviewers: $reviewers,
            validationPolicy: $policy,
        );
    }

    private static function render(WorkflowGraphSnapshot $graph): string
    {
        return (new TemplateRenderer(dirname(__DIR__, 2) . '/templates'))->render('task/_workflow-graph', ['graph' => $graph]);
    }

    private static function page(string $html): DOMXPath
    {
        $document = new DOMDocument();
        self::assertTrue(@$document->loadHTML('<?xml encoding="UTF-8"><body>' . $html . '</body>'));

        return new DOMXPath($document);
    }

    /** @return list<DOMElement> */
    private static function elements(DOMXPath $page, string $query, ?DOMElement $context = null): array
    {
        $elements = [];
        foreach ($page->query($query, $context) ?: [] as $element) {
            if ($element instanceof DOMElement) {
                $elements[] = $element;
            }
        }

        return $elements;
    }

    /** @return list<string> */
    private static function attributes(DOMXPath $page, string $query, string $name): array
    {
        return array_map(static fn(DOMElement $element): string => $element->getAttribute($name), self::elements($page, $query));
    }

    /** @return list<string> */
    private static function taken(DOMXPath $page): array
    {
        return array_map(
            static fn(DOMElement $line): string => $line->getAttribute('data-wf-from') . ' ' . $line->getAttribute('data-wf-to'),
            self::elements($page, '//*[contains(@class, "wf-route--taken")]'),
        );
    }
}
