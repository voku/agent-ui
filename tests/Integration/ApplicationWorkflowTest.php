<?php

declare(strict_types=1);

namespace voku\AgentUi\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use voku\AgentUi\Application\Application;
use voku\AgentUi\Http\Request;
use voku\AgentUi\Security\CsrfTokenManager;

final class ApplicationWorkflowTest extends TestCase
{
    private string $root;
    private string $templates;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/agent-ui-app-' . bin2hex(random_bytes(6));
        $this->templates = dirname(__DIR__, 2) . '/templates';

        if (!mkdir($this->root . '/.agent-loop/todo/cards', 0o775, true)) {
            throw new RuntimeException('Unable to create board fixture root.');
        }
        file_put_contents($this->root . '/.agent-loop/todo/board.md', "# Board Metadata\n\n- **Project prefix:** APP\n");
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->root);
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

    /**
     * agent-loop#1241/#1277: after a rejection only a human may decide to re-plan.
     * The Revise Contract form shows the rejection and requires that decision; without
     * it agent-loop refuses and the UI answers 400 without writing a revision. A change
     * request keeps the ordinary revision path.
     */
    public function testRevisingARejectedContractRequiresTheHumansExplicitReplanDecision(): void
    {
        $app = new Application($this->root, $this->templates);
        $csrf = (new CsrfTokenManager())->token();
        self::assertSame(303, $app->handle(new Request('POST', '/board/new', body: [
            '_csrf' => $csrf, 'card_id' => 'APP-1', 'title' => 'Build login', 'lane' => 'BACKLOG', 'status' => 'todo',
            'summary' => 'Login', 'task_brief' => 'Brief.', 'validation' => 'composer test', 'priority' => '2', 'assignee' => 'dev',
        ]))->status);
        $contracts = new \voku\AgentLoop\Workflow\TaskContractStore($this->root);
        self::assertSame(303, $app->handle(new Request('POST', '/task/APP-1/contract', body: [
            '_csrf' => $csrf, 'contract_action' => 'propose', 'goal' => 'Implement login', 'scope' => 'src/Auth/',
            'validation' => 'composer test', 'planned_by' => 'architect',
        ]))->status);

        // A change request keeps the ordinary path: no extra decision is asked for.
        self::assertSame(303, $app->handle(new Request('POST', '/task/APP-1/reject', body: [
            '_csrf' => $csrf, 'actor' => 'lead', 'revision' => '1', 'kind' => 'change_request', 'reason' => 'Narrower.',
        ]))->status);
        self::assertStringNotContainsString('name="replan_rejected_revision"', $app->handle(new Request('GET', '/task/APP-1/contract'))->body);
        self::assertSame(303, $this->reviseContract($app, $csrf, [])->status);
        self::assertSame(2, $contracts->load('APP-1')->revision);

        // A rejection stops autonomous re-planning.
        self::assertSame(303, $app->handle(new Request('POST', '/task/APP-1/reject', body: [
            '_csrf' => $csrf, 'actor' => 'lead', 'revision' => '2', 'kind' => 'rejection', 'reason' => 'Wrong approach.',
        ]))->status);
        $page = $app->handle(new Request('GET', '/task/APP-1/contract'))->body;
        self::assertStringContainsString('rejected revision 2: Wrong approach.', $page);
        self::assertStringContainsString('name="replan_rejected_revision" value="2"', $page);

        foreach ([
            'only a human may decide to re-plan' => [],
            'does not name the current rejected revision 2' => ['replan_rejected_revision' => '1'],
        ] as $ownerMessage => $extra) {
            $refused = $this->reviseContract($app, $csrf, $extra);
            self::assertSame(400, $refused->status, 'A rejected Contract is not re-planned without the human decision.');
            self::assertStringContainsString($ownerMessage, $refused->body);
            self::assertSame(2, $contracts->load('APP-1')->revision, 'A refused re-plan writes nothing.');
        }

        self::assertSame(303, $this->reviseContract($app, $csrf, ['replan_rejected_revision' => '2'])->status);
        $replanned = $contracts->load('APP-1');
        self::assertSame(3, $replanned->revision);
        self::assertSame(\voku\AgentLoop\Workflow\TaskContract::CANDIDATE, $replanned->status);
    }

    public function testRevisingAContractInTheUiKeepsWhatTheFormDoesNotEdit(): void
    {
        $app = new Application($this->root, $this->templates);
        $csrf = (new CsrfTokenManager())->token();
        self::assertSame(303, $app->handle(new Request('POST', '/board/new', body: [
            '_csrf' => $csrf, 'card_id' => 'APP-1', 'title' => 'Build login', 'lane' => 'BACKLOG', 'status' => 'todo',
            'summary' => 'Login', 'task_brief' => 'Brief.', 'validation' => 'composer test', 'priority' => '2', 'assignee' => 'dev',
        ]))->status);
        $contracts = new \voku\AgentLoop\Workflow\TaskContractStore($this->root);
        $declared = $contracts->create(
            taskId: 'APP-1',
            goal: 'Implement login',
            scope: ['src/Auth/'],
            nonGoals: [],
            validation: ['composer test'],
            plannedBy: 'architect',
            tags: ['security'],
            behaviorAnchors: ['Existing sessions stay valid'],
            preReviewValidation: ['composer test'],
            surfaces: ['cli', 'ui'],
        );
        self::assertSame(303, $app->handle(new Request('POST', '/task/APP-1/reject', body: [
            '_csrf' => $csrf, 'actor' => 'lead', 'revision' => '1', 'kind' => 'change_request', 'reason' => 'Narrower.',
        ]))->status);

        self::assertSame(303, $this->reviseContract($app, $csrf, [])->status);

        $revised = $contracts->load('APP-1');
        self::assertSame(2, $revised->revision);
        self::assertNotSame([], $declared->surfaces);
        self::assertSame('Another approach', $revised->goal);
        self::assertSame($declared->surfaces, $revised->surfaces, 'The UI does not edit surfaces, so a revision keeps them.');
        self::assertSame(['security'], $revised->tags);
        self::assertSame(['Existing sessions stay valid'], $revised->behaviorAnchors);
        self::assertSame(['composer test'], $revised->preReviewValidation);
    }

    /**
     * voku/agent-ui#241: the owner's developer hints are advisory text. The UI shows them as
     * agent-loop projects them, escaped and labelled advisory; a real, incomplete Run gets none;
     * hints the owner could not read show as unavailable instead of hiding the task page.
     */
    public function testTaskPageShowsTheOwnersAdvisoryDeveloperHintsVerbatim(): void
    {
        $app = new Application($this->root, $this->templates);
        $csrf = (new CsrfTokenManager())->token();
        self::assertSame(303, $app->handle(new Request('POST', '/board/new', body: [
            '_csrf' => $csrf, 'card_id' => 'APP-1', 'title' => 'Build login', 'lane' => 'BACKLOG', 'status' => 'todo',
            'summary' => 'Login', 'task_brief' => 'Brief.', 'validation' => 'composer test', 'priority' => '2', 'assignee' => 'dev',
        ]))->status);
        (new \voku\AgentLoop\Workflow\TaskContractStore($this->root))->create(
            taskId: 'APP-1',
            goal: 'Implement login',
            scope: ['src/Auth/'],
            nonGoals: [],
            validation: ['composer test'],
            plannedBy: 'architect',
            surfaces: ['ui'],
        );

        $owner = (new \voku\AgentUi\Integration\AgentLoop\WorkflowProjectionGateway($this->root))->task('APP-1');
        self::assertSame([], $owner->developerHints, 'agent-loop offers hints only for a complete Run.');
        self::assertStringNotContainsString('data-developer-hints', $app->handle(new Request('GET', '/task/APP-1'))->body);

        $hints = [[
            'surface' => 'ui<script>',
            'activity' => 'simulated-user & accessibility checks',
            'entry_points' => ['src/Auth/', 'composer test'],
            'authority' => 'advisory',
        ]];
        $body = $this->taskPage($this->withHints($owner, $hints))->body;
        self::assertStringContainsString('data-developer-hints', $body);
        self::assertStringContainsString('advisory', $body);
        self::assertStringContainsString('ui&lt;script&gt;', $body);
        self::assertStringNotContainsString('ui<script>', $body);
        self::assertStringContainsString('simulated-user &amp; accessibility checks', $body);
        self::assertStringContainsString('<code class="mono">composer test</code>', $body);

        $body = $this->taskPage($this->withHints($owner, null))->body;
        self::assertStringContainsString('data-developer-hints-unavailable', $body);
        self::assertStringNotContainsString('data-developer-hints>', $body);
    }

    /** @param ?list<array{surface: string, activity: string, entry_points: list<string>, authority: string}> $hints */
    private function withHints(\voku\AgentUi\Integration\AgentLoop\WorkflowSnapshot $owner, ?array $hints): \voku\AgentUi\Integration\AgentLoop\WorkflowSnapshot
    {
        return new \voku\AgentUi\Integration\AgentLoop\WorkflowSnapshot(
            taskId: $owner->taskId,
            runId: $owner->runId,
            mode: $owner->mode,
            state: $owner->state,
            references: $owner->references,
            disagreements: $owner->disagreements,
            nextAction: $owner->nextAction,
            nextActionKind: $owner->nextActionKind,
            decisionCard: $owner->decisionCard,
            developerHints: $hints,
        );
    }

    private function taskPage(\voku\AgentUi\Integration\AgentLoop\WorkflowSnapshot $snapshot): \voku\AgentUi\Http\Response
    {
        $workflow = $this->createStub(\voku\AgentUi\Integration\AgentLoop\WorkflowProjectionReader::class);
        $workflow->method('task')->willReturn($snapshot);
        $board = new \voku\AgentUi\Integration\AgentKanban\BoardProjectionGateway($this->root);
        $decisions = new \voku\AgentUi\Integration\AgentLoop\HumanDecisionGateway($this->root);

        return (new \voku\AgentUi\Feature\Task\TaskAction(
            $board,
            $workflow,
            $decisions,
            new \voku\AgentUi\Integration\AgentLoopRunner\RunnerGateway($this->root),
            new \voku\AgentUi\Integration\AgentRecallCompiler\ContextExplanationGateway($this->root),
            new \voku\AgentUi\Integration\AgentLoop\TaskTransparencyGateway($this->root),
            new \voku\AgentUi\Integration\AgentKanban\CardMutationGateway($this->root),
            new \voku\AgentUi\Integration\AgentMap\MapProjectionGateway($this->root),
            new \voku\AgentUi\Feature\Task\TaskContextComposer($board, new \voku\AgentUi\Integration\AgentLoop\WorkflowProjectionGateway($this->root), $decisions),
            new CsrfTokenManager(),
            new \voku\AgentUi\View\TemplateRenderer($this->templates),
        ))('APP-1');
    }

    /** @param array<string, string> $extra */
    private function reviseContract(Application $app, string $csrf, array $extra): \voku\AgentUi\Http\Response
    {
        return $app->handle(new Request('POST', '/task/APP-1/contract', body: [
            '_csrf' => $csrf, 'contract_action' => 'revise', 'goal' => 'Another approach', 'scope' => 'src/Auth/',
            'validation' => 'composer test', 'planned_by' => 'architect', ...$extra,
        ]));
    }

    /**
     * One pass through the governed path, driven the way an operator drives it.
     *
     * Card creation, the task page, Contract proposal and approval each go through
     * the real router and the real owner gateways, so a break in the wiring between
     * them fails here rather than in a unit test that mocks the seam away.
     */
    public function testEndToEndCardCreationAndContractApproval(): void
    {
        $app = new Application($this->root, $this->templates);
        $csrf = (new CsrfTokenManager())->token();

        // 1. GET /board/new renders create form
        $newFormResponse = $app->handle(new Request('GET', '/board/new'));
        self::assertSame(200, $newFormResponse->status);
        self::assertStringContainsString('Create Kanban Card', $newFormResponse->body);
        self::assertStringContainsString('APP-1', $newFormResponse->body);

        // 2. POST /board/new creates card APP-1
        $createResponse = $app->handle(new Request('POST', '/board/new', body: [
            '_csrf' => $csrf,
            'card_id' => 'APP-1',
            'title' => 'Build login system',
            'lane' => 'BACKLOG',
            'status' => 'todo',
            'summary' => 'Support secure user login',
            'task_brief' => 'Detailed brief for building login.',
            'validation' => 'composer test',
            'priority' => '2',
            'assignee' => 'developer',
        ]));
        self::assertSame(303, $createResponse->status);
        self::assertSame('/task/APP-1', $createResponse->headers['Location']);
        self::assertFileExists($this->root . '/.agent-loop/todo/cards/APP-1.md');

        // 3. GET /task/APP-1 shows task page with explicit Map/history targets
        $taskResponse = $app->handle(new Request('GET', '/task/APP-1'));
        self::assertSame(200, $taskResponse->status);
        self::assertStringContainsString('Build login system', $taskResponse->body);
        self::assertStringContainsString('Edit card', $taskResponse->body);
        // The Map stays reachable from the masthead's "More"; the task page no longer
        // competes with its own next action by offering a way into the code first.
        self::assertStringContainsString('href="/map"', $taskResponse->body);
        self::assertStringContainsString('History', $taskResponse->body);
        self::assertStringContainsString('href="/task/APP-1/history"', $taskResponse->body);
        self::assertStringContainsString('Move to READY', $taskResponse->body);
        self::assertStringContainsString('No Contract', $taskResponse->body);

        // 4. GET /task/APP-1/edit renders edit form
        $editResponse = $app->handle(new Request('GET', '/task/APP-1/edit'));
        self::assertSame(200, $editResponse->status);
        self::assertStringContainsString('<h1>Edit card</h1>', $editResponse->body);
        self::assertStringContainsString('Build login system', $editResponse->body);

        // 5. POST /task/APP-1/move moves card to READY
        $moveResponse = $app->handle(new Request('POST', '/task/APP-1/move', body: [
            '_csrf' => $csrf,
            'target_lane' => 'READY',
            'actor' => 'developer',
        ]));
        self::assertSame(303, $moveResponse->status);
        self::assertSame('/task/APP-1', $moveResponse->headers['Location']);

        // 6. GET /task/APP-1/contract renders contract form
        $contractViewResponse = $app->handle(new Request('GET', '/task/APP-1/contract'));
        self::assertSame(200, $contractViewResponse->status);
        self::assertStringContainsString('Propose Contract', $contractViewResponse->body);

        // 7. POST /task/APP-1/contract proposes a contract
        $proposeResponse = $app->handle(new Request('POST', '/task/APP-1/contract', body: [
            '_csrf' => $csrf,
            'contract_action' => 'propose',
            'goal' => 'Implement secure authentication module',
            'scope' => "src/Auth/\ntests/Auth/",
            'non_goals' => "Social login\nOAuth1",
            'validation' => "composer test\ncomposer run phpstan",
            'acceptance_criteria' => 'Users can log in with password',
            'planned_by' => 'architect',
        ]));
        self::assertSame(303, $proposeResponse->status);
        self::assertSame('/task/APP-1', $proposeResponse->headers['Location']);

        // 8. GET /task/APP-1 now shows candidate contract awaiting approval
        $taskCandidateResponse = $app->handle(new Request('GET', '/task/APP-1'));
        self::assertSame(200, $taskCandidateResponse->status);
        self::assertStringContainsString('Contract Revision 1 (Candidate)', $taskCandidateResponse->body);
        self::assertStringContainsString('Approve the current Contract', $taskCandidateResponse->body);
        self::assertStringContainsString('Implement secure authentication module', $taskCandidateResponse->body);
        self::assertStringContainsString('src/Auth/', $taskCandidateResponse->body);

        // 9. Candidate scope stays visible as a candidate, but must not become
        // navigable "approved scope" before Loop records human approval.
        $candidateWorkResponse = $app->handle(new Request('GET', '/task/APP-1/work'));
        self::assertSame(200, $candidateWorkResponse->status);
        self::assertStringContainsString('Work ↔ Architecture', $candidateWorkResponse->body);
        self::assertStringContainsString('Loop · approved scope', $candidateWorkResponse->body);
        self::assertStringContainsString('No approved Contract scope is available to navigate.', $candidateWorkResponse->body);
        self::assertStringNotContainsString('/map?q=src%2FAuth%2F', $candidateWorkResponse->body);

        // 10. POST /task/APP-1/approve approves the contract
        $approveResponse = $app->handle(new Request('POST', '/task/APP-1/approve', body: [
            '_csrf' => $csrf,
            'actor' => 'lead-engineer',
            'revision' => '1',
        ]));
        self::assertSame(303, $approveResponse->status);
        self::assertSame('/task/APP-1', $approveResponse->headers['Location']);

        // 11. GET /task/APP-1 now shows contract is approved!
        $taskApprovedResponse = $app->handle(new Request('GET', '/task/APP-1'));
        self::assertSame(200, $taskApprovedResponse->status);
        self::assertStringContainsString('Contract Approved', $taskApprovedResponse->body);
        self::assertStringContainsString('Approved by <strong>lead-engineer</strong>', $taskApprovedResponse->body);

        // 12. Work connects Loop-owned approved scope to Map navigation without
        // merging it with Git observation or deriving an impact result in the UI.
        $workResponse = $app->handle(new Request('GET', '/task/APP-1/work'));
        self::assertSame(200, $workResponse->status);
        self::assertStringContainsString('Work ↔ Architecture', $workResponse->body);
        self::assertStringContainsString('Loop · approved scope', $workResponse->body);
        self::assertStringContainsString('Git · changed paths', $workResponse->body);
        self::assertStringContainsString('/map?q=src%2FAuth%2F', $workResponse->body);
        self::assertStringContainsString('/map/graph', $workResponse->body);
    }

    /**
     * Current work groups by what tasks share, which is the kind and not the sentence.
     *
     * The first attempt grouped by the next-action string. It looked correct and
     * made the page longer: every template carries its own task id, so no two
     * tasks ever shared a string and each got a heading of its own. Counting
     * groups against tasks is the assertion that would have caught it.
     */
    public function testCurrentWorkGroupsTasksThatShareANextActionKind(): void
    {
        $app = new Application($this->root, $this->templates);
        $csrf = (new CsrfTokenManager())->token();

        foreach (['APP-1', 'APP-2', 'APP-3'] as $id) {
            $app->handle(new Request('POST', '/board/new', body: [
                '_csrf' => $csrf,
                'card_id' => $id,
                'title' => 'Card ' . $id,
                'lane' => 'BACKLOG',
                'status' => 'todo',
                'summary' => 'Fixture',
                'task_brief' => 'Fixture brief.',
                'validation' => 'composer test',
            ]));
        }

        $cockpit = $app->handle(new Request('GET', '/'));
        self::assertSame(200, $cockpit->status);
        $body = $cockpit->body;

        foreach (['APP-1', 'APP-2', 'APP-3'] as $id) {
            self::assertStringContainsString('href="/task/' . $id . '"', $body, $id . ' left Current work');
        }

        self::assertSame(
            1,
            substr_count($body, 'class="workgroup"'),
            'Three tasks waiting on the same kind of action must not produce three groups',
        );
    }

    /** The Overview leads with work; supporting tools follow and do not guess board semantics. */
    public function testOverviewLeadsWithWorkAndKeepsToolsSecondary(): void
    {
        $app = new Application($this->root, $this->templates);

        $response = $app->handle(new Request('GET', '/'));
        self::assertSame(200, $response->status);
        self::assertStringContainsString('<title>Overview · ', $response->body);
        self::assertStringContainsString('id="needs-you"', $response->body);
        self::assertStringContainsString('Supporting tools', $response->body);
        // Health explains what a page may not be able to answer; it is not the first
        // question a returning developer asks, so it reads after the work it supports.
        self::assertLessThan(
            (int) strpos($response->body, 'Supporting tools'),
            (int) strpos($response->body, 'Needs you'),
            'Tool health must not precede the work that needs a person',
        );
        self::assertStringContainsString('Code Map', $response->body);
        self::assertStringContainsString('Loop Runner', $response->body);
        self::assertStringContainsString('+ New task', $response->body);
        // Lane-name heuristics and a duplicate attention count are gone: the board's
        // lanes belong to agent-kanban and "Needs you" is the one waiting list.
        self::assertStringNotContainsString('Kanban Flow', $response->body);
        self::assertStringNotContainsString('Attention Radar', $response->body);
        self::assertStringNotContainsString('Architecture Pulse', $response->body);
    }

    public function testCommandsReferenceRouteDispatchesAndRendersCatalog(): void
    {
        $app = new Application($this->root, $this->templates);

        $response = $app->handle(new Request('GET', '/commands'));
        self::assertSame(200, $response->status);
        self::assertStringContainsString('Commands Reference', $response->body);
        self::assertStringContainsString('enter', $response->body);
        self::assertStringContainsString('finish', $response->body);
        self::assertStringContainsString('quick', $response->body);

        $filtered = $app->handle(new Request('GET', '/commands', query: ['group' => 'workflow']));
        self::assertSame(200, $filtered->status);
        self::assertStringContainsString('enter', $filtered->body);
    }

    /**
     * The workbench answers the live preview with the result region alone.
     *
     * It is the same POST and the same owner calls as Generate, so the preview
     * is the exact prompt Generate would print, and a refusal arrives as the
     * owner's reasons rather than as a page the script would have to pick apart.
     */
    public function testPromptWorkbenchServesTheResultFragmentForTheLivePreview(): void
    {
        $app = new Application($this->root, $this->templates);
        $body = [
            'task_id' => 'APP-7',
            'goal' => 'Stop the workbench from jumping',
            'recipe' => 'discovery-first',
            'action' => 'generate',
        ];

        $page = $app->handle(new Request('POST', '/prompts', body: $body));
        $fragment = $app->handle(new Request('POST', '/prompts', body: $body + ['_fragment' => 'result']));

        self::assertSame(200, $fragment->status);
        self::assertStringNotContainsString('<html', $fragment->body);
        self::assertStringNotContainsString('class="masthead"', $fragment->body);
        self::assertStringContainsString('id="workbench-prompt"', $fragment->body);
        self::assertStringContainsString('data-copy-target="workbench-prompt"', $fragment->body);
        preg_match('/sha256:([0-9a-f]{64})/', $fragment->body, $digest);
        $promptDigest = $digest[1] ?? null;
        self::assertIsString($promptDigest);
        self::assertStringContainsString('sha256:' . $promptDigest, $page->body, 'Preview and Generate must print the same prompt digest');

        $refused = $app->handle(new Request('POST', '/prompts', body: ['recipe' => 'discovery-first', 'action' => 'generate', '_fragment' => 'result']));
        self::assertSame(400, $refused->status);
        self::assertStringContainsString('Prompt not generated', $refused->body);
        self::assertStringNotContainsString('id="workbench-prompt"', $refused->body);
        self::assertStringNotContainsString('data-copy-target="workbench-prompt"', $refused->body);
    }

    /**
     * Every recipe's owner-declared fields are on the page, but only the chosen
     * recipe's are enabled, so a shared argument name is never submitted twice.
     * Each submit targets the region it changes, so a reader without the
     * script lands on the result rather than back at the top of the page.
     */
    public function testPromptWorkbenchRendersEveryRecipeFieldsetWithOnlyTheSelectedOneEnabled(): void
    {
        $app = new Application($this->root, $this->templates);

        $page = $app->handle(new Request('POST', '/prompts', body: [
            'task_id' => 'APP-7',
            'goal' => 'x',
            'recipe' => 'discovery-first',
            'action' => 'select',
        ]))->body;

        $fieldsets = preg_match_all('/<fieldset class="recipe-fields" data-recipe-fields="([^"]+)"([^>]*)>/', $page, $matches, PREG_SET_ORDER);
        self::assertGreaterThan(1, $fieldsets);
        foreach ($matches as [, $recipeId, $attributes]) {
            if ($recipeId === 'discovery-first') {
                self::assertStringNotContainsString('disabled', $attributes);
            } else {
                self::assertStringContainsString('hidden disabled', $attributes);
            }
        }
        self::assertStringContainsString('formaction="/prompts#recipe-fields"', $page);
        self::assertStringContainsString('formaction="/prompts#prompt-result"', $page);
    }
}
