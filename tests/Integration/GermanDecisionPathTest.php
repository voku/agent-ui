<?php

declare(strict_types=1);

namespace voku\AgentUi\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use voku\AgentLearning\FindingCreator;
use voku\AgentLearning\LearningNotePromotionReadiness;
use voku\AgentLoop\Execution\AttentionKind;
use voku\AgentLoop\Execution\AttentionRequest;
use voku\AgentLoop\Presentation\MessageCatalog;
use voku\AgentLoop\ProjectLayout;
use voku\AgentLoop\Run\RunProgressStep;
use voku\AgentLoop\Workflow\HostFrontDoorApplication;
use voku\AgentLoop\Workflow\TaskContractStore;
use voku\AgentLoop\Workflow\Transparency\ReviewCurrency;
use voku\AgentLoopRunner\Runtime\AttemptStatus;
use voku\AgentRecallCompiler\CanonicalJson;
use voku\AgentUi\Application\Application;
use voku\AgentUi\Http\FlashNotice;
use voku\AgentUi\Http\Request;
use voku\AgentUi\Integration\AgentKanban\CardSnapshot;
use voku\AgentUi\Integration\AgentLearning\FindingPromotionSnapshot;
use voku\AgentUi\Integration\AgentLoop\DecisionCardSnapshot;
use voku\AgentUi\Integration\AgentLoop\ValidationAuditSnapshot;
use voku\AgentUi\Integration\AgentLoopRunner\RunnerSnapshot;
use voku\AgentUi\Security\CsrfTokenManager;
use voku\AgentUi\View\ClientScript;
use voku\AgentUi\View\TemplateRenderer;

/**
 * agent-ui's decision path renders in the project's presentation language when
 * agent-ui ships a catalog for it (resources/i18n/<lang>.php, read through
 * agent-loop's MessageCatalog) and stays English otherwise.
 */
final class GermanDecisionPathTest extends TestCase
{
    private const array TEMPLATES = [
        'layout/header.php',
        'layout/task-nav.php',
        'layout/task-context.php',
        'task/_decision-card.php',
        'task/_progress-decision.php',
        'coordination/decision.php',
        'task/index.php',
        'error/index.php',
        'home/index.php',
        'board/index.php',
        'board/new.php',
        'task/progress.php',
        'task/contract.php',
        'layout/footer.php',
        'task/_workflow-brief.php',
        'work/index.php',
        'evidence/index.php',
        'evidence/_remote.php',
        'context/index.php',
        'history/index.php',
        'task/edit.php',
        'task/attention-unavailable.php',
        'knowledge/index.php',
        'knowledge/finding.php',
        'knowledge/proposal.php',
        'knowledge/guidance.php',
        'knowledge/dream.php',
        'knowledge/task.php',
        'map/index.php',
        'map/context.php',
        'map/graph.php',
        'map/impact.php',
        'map/source.php',
        'map/symbol.php',
        'map/_source-lines.php',
        'search/index.php',
        'setup/index.php',
        'coordination/index.php',
        'prompts/index.php',
        'prompts/_form.php',
        'prompts/_result.php',
        'commands/index.php',
    ];

    /** Templates that print only owner text and agent-ui markup, so they have nothing to translate. */
    private const array TEMPLATES_WITHOUT_OWN_TEXT = [
        'task/_decision-brief.php',
    ];

    /** Sources outside the templates that write agent-ui's own text through a $plain('...') closure. */
    private const array PLAIN_TEXT_SOURCES = [
        'src/Feature/Search/GlobalSearch.php',
        'src/Feature/Knowledge/DeliveredPrecedentComposer.php',
        'src/Integration/AgentLearning/FindingPromotionSnapshot.php',
        'src/Integration/AgentLoop/ValidationAuditSnapshot.php',
    ];

    /** Sources whose notices (FlashNotice::record) and error pages read in the page's language. */
    private const array NOTICE_SOURCES = [
        'src/Feature/Task/TaskAction.php',
        'src/Feature/Board/BoardAction.php',
        'src/Feature/HumanDecision/HumanDecisionAction.php',
        'src/Feature/Setup/SetupAction.php',
        'src/Feature/Knowledge/DreamAction.php',
        'src/Feature/Terminal/TerminalAction.php',
    ];

    private string $root;
    private string|false $interactionDir;

    protected function setUp(): void
    {
        $this->interactionDir = getenv('AGENT_LOOP_INTERACTION_DIR');
        $this->root = sys_get_temp_dir() . '/agent-ui-german-' . bin2hex(random_bytes(6));
        if (!mkdir($this->root . '/.agent-loop/todo/cards', 0o775, true) || !mkdir($this->root . '/interaction', 0o775, true)) {
            throw new RuntimeException('Unable to create the fixture root.');
        }
        file_put_contents($this->root . '/.agent-loop/todo/board.md', "# Board Metadata\n\n- **Project prefix:** APP\n");
        // No host session or user default language: the project setting decides.
        putenv('AGENT_LOOP_INTERACTION_DIR=' . $this->root . '/interaction');
        putenv('AGENT_LOOP_HOST_SESSION_ID');
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        // Restore the suite's isolation (phpunit.xml.dist) for the tests that follow.
        putenv($this->interactionDir === false ? 'AGENT_LOOP_INTERACTION_DIR' : 'AGENT_LOOP_INTERACTION_DIR=' . $this->interactionDir);
        $this->removeDirectory($this->root);
        $_SESSION = [];
    }

    public function testAGermanProjectRendersTheMastheadInGerman(): void
    {
        $this->configureLanguage('de');
        $german = self::catalog('de');

        $html = $this->page('/');

        self::assertStringContainsString('<html lang="de">', $html);
        foreach (['Skip to content', 'More', 'Overview'] as $english) {
            self::assertNotSame($english, $german->text($english), $english . ' needs a German translation');
            self::assertStringContainsString('>' . $german->text($english) . '<', $html);
        }
    }

    public function testAnEnglishOrUntranslatedProjectRendersEnglish(): void
    {
        foreach ([null, 'en', 'fr'] as $language) {
            if ($language !== null) {
                $this->configureLanguage($language);
            }

            $html = $this->page('/');

            self::assertStringContainsString('<html lang="en">', $html, (string) $language);
            self::assertStringContainsString('>Skip to content<', $html, (string) $language);
            self::assertStringContainsString('>More<', $html, (string) $language);
        }
    }

    public function testTheDecisionCardShowsGermanLabelsAndKeepsTheOwnersText(): void
    {
        $card = DecisionCardSnapshot::fromOwnerArray([
            'schema_version' => '1.0',
            'type' => 'contract_approval',
            'language' => 'de',
            'requested_language' => 'de',
            'title' => 'Entscheidung erforderlich: Contract-Freigabe',
            'question' => 'Contract-Revision 2 von APP-1 freigeben?',
            'goal' => 'Das <Ziel> zuerst zeigen.',
            'blocked' => 'Die Umsetzung von APP-1 wartet auf diese Entscheidung.',
            'subject' => ['task_id' => 'APP-1', 'contract_revision' => 2],
            'why_now' => ['kind' => 'first_revision', 'summary' => 'Revision 1 ist die erste Revision.', 'changes' => []],
            'may_change' => ['src'],
            'out_of_scope' => [],
            'proof' => [
                'validation' => ['state' => 'not_run', 'detail' => null, 'planned' => ['composer ci']],
                'review' => ['state' => 'not_run', 'detail' => null],
            ],
            'authorizes' => 'Freigabe erlaubt Arbeit nur im Contract-Umfang.',
            'choices' => [
                ['id' => 'approve', 'label' => 'Freigeben', 'effect' => 'Die Arbeit darf beginnen.', 'command' => 'agent-loop workflow approve APP-1 --revision 2 --by <named-actor>'],
            ],
            'unknown' => [],
        ]);
        self::assertNotNull($card);
        $german = self::catalog('de');

        $html = self::renderCard($card, new TemplateRenderer(dirname(__DIR__, 2) . '/templates', $german));

        self::assertStringContainsString('<h4>' . $german->text('Choices') . '</h4>', $html);
        self::assertNotSame('Choices', $german->text('Choices'));
        self::assertStringNotContainsString('<h4>Choices</h4>', $html);
        self::assertStringContainsString('Das &lt;Ziel&gt; zuerst zeigen.', $html, 'owner text stays the owner\'s and escaped');
        self::assertStringContainsString('Freigeben', $html);

        $english = self::renderCard($card, new TemplateRenderer(dirname(__DIR__, 2) . '/templates'));
        self::assertStringContainsString('<h4>Choices</h4>', $english);
    }

    /**
     * The task page around agent-loop's decision card speaks the same language as the card,
     * and an English project still gets the English page.
     */
    public function testTheTaskPageWithAPendingContractDecisionRendersInGerman(): void
    {
        $this->createTaskWithPendingContract();
        $texts = ['Task overview', 'Your decision', 'Approve the current Contract', 'Approve Contract', 'Approval records human authority over the scope, and nothing else. It does not approve code, validation, or Learning.'];

        $english = $this->page('/task/APP-1');
        foreach ($texts as $text) {
            self::assertStringContainsString('>' . $text . '<', $english);
        }

        $this->configureLanguage('de');
        $german = self::catalog('de');
        $html = $this->page('/task/APP-1');

        self::assertStringContainsString('<html lang="de">', $html);
        foreach ($texts as $text) {
            self::assertNotSame($text, $german->text($text), $text . ' needs a German translation');
            self::assertStringContainsString('>' . $german->text($text) . '<', $html);
            self::assertStringNotContainsString('>' . $text . '<', $html);
        }
        self::assertStringContainsString('placeholder="' . $german->text('who is approving') . '"', $html);
        self::assertStringContainsString('Den Gruß freundlicher machen.', $html, 'the owner\'s Contract text stays as written');
    }

    public function testEveryTemplateTextHasAGermanTranslationWithTheSamePlaceholders(): void
    {
        /** @var array<string, string> $german */
        $german = require dirname(__DIR__, 2) . '/resources/i18n/de.php';
        $keys = [];
        foreach (self::TEMPLATES as $template) {
            $source = (string) file_get_contents(dirname(__DIR__, 2) . '/templates/' . $template);
            // $plain('...') reads the same catalog for text outside markup, such as the title.
            preg_match_all('/\$(?:t|plain)\(\s*\'((?:[^\'\\\\]|\\\\.)*)\'/', $source, $matches);
            self::assertNotEmpty($matches[1], $template . ' uses no translated text');
            // Every text reaches $t as a literal, so the keys collected here are all the template uses.
            self::assertDoesNotMatchRegularExpression('/\$t\(\s*[^\s\']/', $source, $template . ' passes $t a text this test cannot see');
            foreach ($matches[1] as $key) {
                $keys[self::literal($key)] = $template;
            }
            // $tc('context', 'text') reads the catalog entry "context\x04text"; both parts are literals too.
            preg_match_all('/\$tc\(\s*\'((?:[^\'\\\\]|\\\\.)*)\'\s*,\s*\'((?:[^\'\\\\]|\\\\.)*)\'/', $source, $contextMatches, PREG_SET_ORDER);
            self::assertSame(substr_count($source, '$tc('), count($contextMatches), $template . ' passes $tc a context or text this test cannot see');
            foreach ($contextMatches as [, $context, $key]) {
                $keys[self::literal($context) . "\x04" . self::literal($key)] = $template;
            }
        }
        foreach (self::PLAIN_TEXT_SOURCES as $file) {
            $source = (string) file_get_contents(dirname(__DIR__, 2) . '/' . $file);
            preg_match_all('/\$plain\(\s*\'((?:[^\'\\\\]|\\\\.)*)\'/', $source, $matches);
            self::assertNotEmpty($matches[1], $file . ' uses no translated text');
            self::assertSame(substr_count($source, '$plain('), count($matches[1]), $file . ' passes $plain a text this test cannot see');
            foreach ($matches[1] as $key) {
                $keys[self::literal($key)] = $file;
            }
        }

        $missing = [];
        foreach ($keys as $english => $template) {
            if (!array_key_exists($english, $german)) {
                $missing[] = $template . ': ' . $english;

                continue;
            }
            preg_match_all('/%(?:\d+\$)?[sd]/', $english, $source);
            preg_match_all('/%(?:\d+\$)?[sd]/', $german[$english], $translated);
            self::assertSame($source[0], $translated[0], 'Placeholders differ for: ' . $english);
            // Catalog text is printed as markup, attributes included: it adds no quote the source lacks.
            self::assertSame(substr_count($english, '"'), substr_count($german[$english], '"'), 'Quotes differ for: ' . $english);
        }

        self::assertSame([], $missing, 'Template texts without a German entry');
    }

    /**
     * The translation checks read the hand-kept lists above. A new template, $plain source or notice source that is
     * missing from them would print English on a German page without failing any check, so the lists must match the code.
     */
    public function testTheTranslationChecksCoverEveryTemplateAndSourceWithAgentUiText(): void
    {
        $root = dirname(__DIR__, 2);
        $templates = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/templates', \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file instanceof \SplFileInfo && $file->getExtension() === 'php') {
                $templates[] = substr($file->getPathname(), strlen($root . '/templates/'));
            }
        }
        $sources = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/src', \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file instanceof \SplFileInfo && $file->getExtension() === 'php') {
                $sources['src/' . substr($file->getPathname(), strlen($root . '/src/'))] = (string) file_get_contents($file->getPathname());
            }
        }
        $sorted = static function (array $list): array {
            sort($list);

            return $list;
        };

        self::assertSame($sorted($templates), $sorted([...self::TEMPLATES, ...self::TEMPLATES_WITHOUT_OWN_TEXT]), 'Every template is checked for German text or listed as having none');
        foreach (self::TEMPLATES_WITHOUT_OWN_TEXT as $template) {
            self::assertDoesNotMatchRegularExpression('/\$(?:t|tc|plain)\(/', (string) file_get_contents($root . '/templates/' . $template), $template . ' has text to translate; list it in TEMPLATES');
        }
        $plain = array_keys(array_filter($sources, static fn(string $code): bool => str_contains($code, '$plain(')));
        self::assertSame($sorted($plain), $sorted(self::PLAIN_TEXT_SOURCES), 'Every source that writes text through $plain() is checked');
        $notices = array_keys(array_filter($sources, static fn(string $code): bool => str_contains($code, 'FlashNotice') && str_contains($code, '->record(')));
        self::assertSame($sorted($notices), $sorted(self::NOTICE_SOURCES), 'Every source that records a notice is checked');
    }

    /**
     * One English text can need two German texts: the runner's "Run" button is a verb,
     * the "Run" that names agent-loop's Run is a noun.
     */
    public function testAContextGivesTheSameEnglishTextItsOwnTranslation(): void
    {
        $german = new TemplateRenderer(dirname(__DIR__, 2) . '/templates', self::catalog('de'));
        $english = new TemplateRenderer(dirname(__DIR__, 2) . '/templates');

        self::assertSame('Starten', $german->contextText('runner control', 'Run'));
        self::assertSame('Run', $german->text('Run'));
        self::assertSame('Run', $english->contextText('runner control', 'Run'));
        self::assertSame('Run', (TemplateRenderer::englishInContext())('runner control', 'Run'));
        self::assertSame('Move to &lt;b&gt;', $german->contextText('no entry', 'Move to %s', '<b>'), 'without an entry the English text is used, arguments escaped');
    }

    /**
     * The words around the decision follow the page: the task context's state and next-step
     * pills, its hint, the progress JSON the page polls to update them, and the notice after
     * the action that led here. An English project keeps the English text.
     */
    public function testStateWordsHintNoticeAndProgressJsonFollowTheGermanPage(): void
    {
        $this->configureLanguage('de');
        $german = new TemplateRenderer(dirname(__DIR__, 2) . '/templates', self::catalog('de'));
        $this->createTaskWithPendingContract();

        $html = $this->page('/task/APP-1');
        self::assertStringContainsString('<p class="notice" role="status">Karte APP-1 wurde angelegt.</p>', $html);
        self::assertMatchesRegularExpression('/data-task-workflow-state[^>]*>unvollständig</', $html);
        self::assertMatchesRegularExpression('/data-task-next-kind[^>]*>Entscheidung erforderlich</', $html);
        self::assertStringContainsString('>' . $german->nextActionHint('decision_required') . '<', $html);

        $progress = json_decode($this->page('/task/APP-1/progress.json'), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($progress);
        self::assertSame('unvollständig', $progress['state_label']);
        self::assertSame('Entscheidung erforderlich', $progress['next_action_kind_label']);
        self::assertSame($german->nextActionHint('decision_required'), $progress['next_action_hint']);
        self::assertIsArray($progress['steps']);
        self::assertContains('ausstehend', array_column($progress['steps'], 'status_label'));

        // The Workflow tab polls that JSON: its pills start in the language the JSON keeps them in.
        $workflow = $this->page('/task/APP-1/progress');
        self::assertMatchesRegularExpression('/data-progress-state>' . preg_quote($progress['state_label'], '/') . '</', $workflow);
        foreach (array_column($progress['steps'], 'status_label') as $statusLabel) {
            self::assertIsString($statusLabel);
            self::assertStringContainsString('">' . $statusLabel . '</span>', $workflow);
        }
        self::assertStringNotContainsString('>pending</span>', $workflow);

        $this->configureLanguage('en');
        $english = json_decode($this->page('/task/APP-1/progress.json'), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($english);
        self::assertSame('incomplete', $english['state_label']);
        self::assertSame('A human decision is required before this can run.', $english['next_action_hint']);
    }

    /**
     * Every state agent-loop's typed projections give these pages has a German label; a state
     * agent-ui does not know keeps the neutral English label in every language.
     */
    public function testKnownOwnerStatesHaveGermanLabelsAndUnknownOnesStayNeutral(): void
    {
        $german = new TemplateRenderer(dirname(__DIR__, 2) . '/templates', self::catalog('de'));
        $english = new TemplateRenderer(dirname(__DIR__, 2) . '/templates');
        $states = [
            null, 'unknown',
            'retired', 'blocked', 'complete', 'experiment', 'incomplete', 'ready_to_close',
            'command', 'command_template', 'host_work', 'decision_required', 'none',
            ...array_map(static fn(AttentionKind $kind): string => $kind->value, AttentionKind::cases()),
            ...array_map(static fn(ReviewCurrency $currency): string => $currency->value, ReviewCurrency::cases()),
            'first_revision', 'supersedes_approved', 'supersedes_change_request', 'supersedes_rejection', 'supersedes_draft',
            'review_report_ready', 'learning_required', 'execution_attention', 'blocked_close', 'contract_interview',
            'contract_rejected', 'contract_insufficient', 'human_authority', 'task_validity',
            'proposed', 'host_must_assess', 'not_run',
            RunProgressStep::STATUS_DONE, RunProgressStep::STATUS_CURRENT, RunProgressStep::STATUS_PENDING,
            RunProgressStep::STATUS_BLOCKED, RunProgressStep::STATUS_NOT_APPLICABLE,
            'superseded', 'abandoned', 'board_completed', 'open', 'answered', 'waived',
            'candidate', 'approved', 'rejected', 'change_request', 'governed', 'planned', 'ephemeral', 'legacy_inferred',
            'ready', 'running', 'idle', 'not installed',
            RunnerSnapshot::OBSERVATION_STALE, RunnerSnapshot::OBSERVATION_UNVERIFIED,
            ...array_map(static fn(AttemptStatus $status): string => $status->value, AttemptStatus::cases()),
            'active', 'ambiguous', 'closed', 'unavailable', 'valid', 'present', 'passed', 'unacknowledged', 'ok', 'warn', 'fail',
            'observed', 'no_contract', 'no_base_commit', 'project_root_unavailable', 'not_a_git_work_tree', 'base_commit_unknown', 'git_failed',
            'captured', 'refused', 'verified', 'inferred', 'no_durable_learning', 'findings_recorded', 'follow_up_required', 'not_decided',
            'unrecorded', 'carried', 'associated', 'rejection',
            'acknowledged', 'applied', 'archived', 'consolidated', 'invalidated', 'validated',
            'review_needed', 'source_missing', 'no_hashable_repository_evidence',
            // agent-map's readiness of its index, its search index and a source window
            'missing', 'stale', 'invalid', 'failed', 'absent', 'unsupported', 'not_indexed',
            // agent-loop's setup runtime, selection and integration states, and the Prompt Workbench's start state
            'available', 'unprobed', 'explicit', 'auto', 'conflict', 'manual', 'not_declared', 'start',
        ];
        foreach ($states as $state) {
            self::assertNotSame($english->stateLabel($state), $german->stateLabel($state), ($state ?? 'null') . ' needs a German label');
        }

        self::assertSame('some new state', $german->stateLabel('some_new_state'));
        self::assertSame('some new state', $english->stateLabel('some_new_state'));
        self::assertSame('Run', $german->stateLabel('Run'), 'a state label never reads a translation outside its context');

        foreach (['command', 'command_template', 'host_work', 'decision_required', 'none', 'some_new_kind'] as $kind) {
            self::assertNotSame($english->nextActionHint($kind), $german->nextActionHint($kind), $kind . ' needs a German hint');
        }
    }

    /**
     * The script's texts reach a German page as a JSON data block the script reads; the
     * script itself stays the same bytes, so the Content-Security-Policy hash still allows it.
     * An English page carries no block at all.
     */
    public function testTheScriptTextsArriveWithAGermanPageAndNotWithAnEnglishOne(): void
    {
        $this->createTaskWithPendingContract();
        $english = $this->page('/task/APP-1');
        self::assertStringNotContainsString('id="agent-ui-texts"', $english);
        self::assertStringContainsString('<script>' . ClientScript::code() . '</script>', $english);

        $this->configureLanguage('de');
        foreach (['/task/APP-1', '/task/APP-1/progress'] as $path) {
            $html = $this->page($path);
            if (preg_match('#<script type="application/json" id="agent-ui-texts">(.*?)</script>\n<script>#', $html, $block) !== 1) {
                self::fail($path . ' carries no translations right before the script');
            }
            $texts = json_decode($block[1], true, flags: JSON_THROW_ON_ERROR);
            self::assertIsArray($texts);
            self::assertSame('Kopiert', $texts['Copied'] ?? null, $path);
            self::assertSame('Owner: %s', $texts['owner: %s'] ?? null, $path);
            self::assertSame(array_keys($texts), array_values(array_intersect(ClientScript::texts(), array_keys($texts))), 'only the script\'s own texts are sent');
            self::assertStringContainsString('<script>' . ClientScript::code() . '</script>', $html, 'the script body does not change with the language');
        }
    }

    /** The graph inspector starts with the same translated step labels as the step list. */
    public function testTheWorkflowGraphCarriesTheTranslatedStepLabels(): void
    {
        $this->configureLanguage('de');
        $this->createTaskWithPendingContract();

        $workflow = $this->page('/task/APP-1/progress');

        if (preg_match('/data-workflow-elements="([^"]*)"/', $workflow, $attribute) !== 1) {
            self::fail('The Workflow tab has no graph data');
        }
        $elements = json_decode(html_entity_decode($attribute[1], ENT_QUOTES), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($elements);
        $labels = [];
        foreach ($elements as $element) {
            self::assertIsArray($element);
            if (($element['group'] ?? null) === 'nodes') {
                self::assertIsArray($element['data']);
                self::assertIsString($element['data']['status']);
                $labels[$element['data']['status']] = $element['data']['status_label'];
            }
        }
        self::assertNotSame([], $labels);
        self::assertSame('ausstehend', $labels[RunProgressStep::STATUS_PENDING] ?? null);
    }

    /** An interview question's state reads German on the decision card. */
    public function testAnAnsweredInterviewQuestionReadsGerman(): void
    {
        $card = DecisionCardSnapshot::fromOwnerArray([
            'schema_version' => '1.0',
            'type' => 'contract_approval',
            'language' => 'de',
            'requested_language' => 'de',
            'title' => 'Entscheidung erforderlich: Contract-Freigabe',
            'question' => 'Contract-Revision 1 von APP-1 freigeben?',
            'goal' => 'Den Gruß freundlicher machen.',
            'blocked' => 'Die Umsetzung von APP-1 wartet auf diese Entscheidung.',
            'subject' => [
                'task_id' => 'APP-1',
                'contract_revision' => 1,
                'developer_interview' => [
                    'questions' => [[
                        'id' => 'q1', 'question' => 'Wen grüßt Greeter?', 'why' => null, 'evidence' => [],
                        'asked_by' => 'ada-agent', 'asked_by_role' => 'agent', 'asked_at' => '2026-12-10T10:00:00+00:00',
                        'asked_on_revision' => 1, 'status' => 'answered',
                        'answer' => ['text' => 'Die Person mit Namen.', 'by' => 'Lars', 'at' => '2026-12-10T10:05:00+00:00', 'on_revision' => 1, 'recorded_by' => null, 'authority_evidence' => ['status' => 'self_asserted']],
                        'waiver' => null,
                    ]],
                    'round_waiver' => null,
                ],
            ],
            'why_now' => ['kind' => 'first_revision', 'summary' => 'Revision 1 ist die erste Revision.', 'changes' => []],
            'may_change' => ['src'],
            'out_of_scope' => [],
            'proof' => [
                'validation' => ['state' => 'not_run', 'detail' => null, 'planned' => ['composer ci']],
                'review' => ['state' => 'not_run', 'detail' => null],
            ],
            'authorizes' => 'Freigabe erlaubt Arbeit nur im Contract-Umfang.',
            'choices' => [],
            'unknown' => [],
        ]);
        self::assertNotNull($card);
        self::assertNotNull($card->developerInterview);

        $html = self::renderCard($card, new TemplateRenderer(dirname(__DIR__, 2) . '/templates', self::catalog('de')));

        self::assertMatchesRegularExpression('#data-interview-question="q1">\s*<code>q1</code> <span class="pill pill--[a-z]+">beantwortet</span>#', $html);
    }

    /**
     * A Run the board ended (a named archive as completed) shows agent-loop's retirement
     * status in German on the task page.
     */
    public function testABoardCompletedRunRetirementReadsGerman(): void
    {
        mkdir($this->root . '/src');
        file_put_contents($this->root . '/src/Greeter.php', "<?php\nfinal class Greeter {}\n");
        copy(dirname(__DIR__, 2) . '/composer.json', $this->root . '/composer.json');
        // A board that can archive: agent-kanban's default configuration names no archive directory.
        file_put_contents($this->root . '/.agent-loop/todo/kanban.config.json', json_encode([
            'projectPrefix' => 'APP',
            'cardDirectory' => 'todo/cards',
            'archiveDirectory' => 'todo/archive',
            'lanes' => ['BACKLOG', 'READY', 'DOING', 'VERIFY', 'BLOCKED'],
            'transitions' => ['BACKLOG' => ['READY'], 'READY' => ['DOING', 'BLOCKED'], 'DOING' => ['READY', 'VERIFY', 'BLOCKED'], 'VERIFY' => ['DOING'], 'BLOCKED' => ['READY', 'DOING', 'BACKLOG']],
        ], JSON_THROW_ON_ERROR));
        shell_exec('cd ' . escapeshellarg($this->root) . ' && git init -q . && git config user.email dev@example.invalid && git config user.name Developer && git add -A && git commit -q -m base 2>&1');
        $this->configureLanguage('de');
        $this->createTaskWithPendingContract();
        $app = new Application($this->root, dirname(__DIR__, 2) . '/templates');
        $this->post($app, '/task/APP-1/approve', ['actor' => 'maintainer-bob', 'revision' => '1']);
        self::assertSame(0, $this->frontDoor('enter'), 'enter prepares the Run');

        $this->post($app, '/task/APP-1/archive', ['disposition' => 'completed', 'actor' => 'Lars', 'expected_revision' => $this->cardRevision()]);
        $this->frontDoor('finish');

        $page = $this->page('/task/APP-1');
        self::assertMatchesRegularExpression('#data-run-retirement-status>auf dem Board abgeschlossen</span>#', $page);
    }

    /**
     * A notice is English text plus arguments, translated when it is shown: the arguments,
     * which can be owner or user text, stay as given and are escaped with the whole notice.
     */
    public function testNoticesAndErrorPagesHaveGermanTextAndKeepTheOwnersMessage(): void
    {
        /** @var array<string, string> $german */
        $german = require dirname(__DIR__, 2) . '/resources/i18n/de.php';
        $keys = [];
        foreach (self::NOTICE_SOURCES as $file) {
            foreach (self::literalArguments($file, 'record') as $key) {
                $keys[$key] = $file;
            }
        }
        foreach (self::literalArguments('src/Application/Application.php', 'errorPage') as $key) {
            $keys[$key] = 'Application::errorPage';
        }
        foreach (self::literalArguments('src/Application/Application.php', 'plainText') as $key) {
            $keys[$key] = 'Application::plainText';
        }
        self::assertGreaterThan(20, count($keys));
        foreach ($keys as $english => $source) {
            self::assertArrayHasKey($english, $german, $source . ' has no German entry for: ' . $english);
            preg_match_all('/%(?:\d+\$)?[sd]/', $english, $placeholders);
            preg_match_all('/%(?:\d+\$)?[sd]/', $german[$english], $translated);
            self::assertSame($placeholders[0], $translated[0], 'Placeholders differ for: ' . $english);
        }

        $this->configureLanguage('de');
        $renderer = new TemplateRenderer(dirname(__DIR__, 2) . '/templates', self::catalog('de'));
        $notice = new FlashNotice();
        $notice->record('Card %s claimed by %s.', 'APP-1', '<b>Lars</b>');
        self::assertSame('Karte APP-1 wurde von <b>Lars</b> übernommen.', $notice->take($renderer->plainText(...)));
        $notice->record('Terminal cockpit: 100% <script>');
        $html = $this->page('/');
        self::assertStringContainsString('<p class="notice" role="status">Terminal cockpit: 100% &lt;script&gt;</p>', $html, 'an untranslated notice stays as recorded, escaped');

        $response = (new Application($this->root, dirname(__DIR__, 2) . '/templates'))->handle(new Request('GET', '/task/APP-404'));
        self::assertSame(404, $response->status);
        self::assertStringContainsString('<h1>Seite nicht gefunden</h1>', $response->body);
        self::assertStringContainsString('>Übersicht</a>', $response->body);
        self::assertStringContainsString('<p class="note">' . $german['This is the UI reporting its own request handling. No owner state was read or changed.'] . '</p>', $response->body);
        if (preg_match('/<p data-error-message>([^<]*)<\/p>/', $response->body, $message) !== 1) {
            self::fail('The error page shows no message.');
        }
        self::assertSame('agent-kanban hat keine Karte für die Aufgabe APP-404.', html_entity_decode($message[1], ENT_QUOTES), 'agent-ui\'s own refusal reads German (see testAgentUiRefusalsReadGermanAndKeepTheOwnersMessage for an owner\'s message)');
    }

    /**
     * agent-ui's own refusals keep their English source text and arguments: the error page and
     * the Prompt Workbench show them in the page's language, an owner's message stays an argument
     * as given, and an English page keeps the English text it always had.
     */
    public function testAgentUiRefusalsReadGermanAndKeepTheOwnersMessage(): void
    {
        /** @var array<string, string> $german */
        $german = require dirname(__DIR__, 2) . '/resources/i18n/de.php';
        $sources = self::rejectionSources();
        self::assertGreaterThan(50, count($sources));
        foreach ($sources as $english => $file) {
            if ($english === '%s') {
                // An owner's message as the whole refusal: it stays as the owner gave it.
                continue;
            }
            self::assertArrayHasKey($english, $german, $file . ' has no German entry for: ' . $english);
            preg_match_all('/%(?:\d+\$)?[sd]/', $english, $placeholders);
            preg_match_all('/%(?:\d+\$)?[sd]/', $german[$english], $translated);
            self::assertSame($placeholders[0], $translated[0], 'Placeholders differ for: ' . $english);
        }

        $this->createTaskWithPendingContract();
        $handle = fn(Request $request) => (new Application($this->root, dirname(__DIR__, 2) . '/templates'))->handle($request);
        $message = static function (string $body): string {
            if (preg_match('/<p data-error-message>([^<]*)<\/p>/', $body, $message) !== 1) {
                self::fail('The error page shows no message.');
            }

            return html_entity_decode($message[1], ENT_QUOTES);
        };
        $requests = [
            'missing card' => [404, new Request('GET', '/task/APP-404')],
            'expired form' => [400, new Request('POST', '/task/APP-1/approve', body: ['_csrf' => 'stale', 'revision' => '1', 'actor' => 'Lars'])],
            'stale revision' => [400, new Request('POST', '/task/APP-1/approve', body: ['_csrf' => (new CsrfTokenManager())->token(), 'revision' => '7', 'actor' => 'Lars'])],
        ];
        /** @var array<string, string> $english */
        $english = [];
        foreach ($requests as $name => [$status, $request]) {
            $response = $handle($request);
            self::assertSame($status, $response->status, $name);
            $english[$name] = $message($response->body);
        }
        self::assertSame('agent-kanban holds no card for task APP-404.', $english['missing card']);
        self::assertSame('Invalid CSRF token.', $english['expired form']);
        self::assertStringStartsWith('Contract approval refused by agent-loop: ', $english['stale revision']);
        $ownerReason = substr($english['stale revision'], strlen('Contract approval refused by agent-loop: '));
        self::assertNotSame('', $ownerReason);

        $this->configureLanguage('de');
        /** @var array<string, string> $shown */
        $shown = [];
        foreach ($requests as $name => [$status, $request]) {
            $response = $handle($request);
            self::assertSame($status, $response->status, $name);
            self::assertStringContainsString('<html lang="de">', $response->body, $name);
            $shown[$name] = $message($response->body);
        }
        self::assertSame('agent-kanban hat keine Karte für die Aufgabe APP-404.', $shown['missing card']);
        self::assertSame('Ungültiges CSRF-Token.', $shown['expired form']);
        self::assertSame('agent-loop hat die Freigabe des Contracts abgelehnt: ' . $ownerReason, $shown['stale revision'], 'agent-loop\'s reason stays as agent-loop gave it');

        // The Prompt Workbench lists its own refusals in German, and Recall's or Loop's text as given.
        $workbench = static function (array $fields) use ($handle): string {
            /** @var array<string, string> $body */
            $body = ['_csrf' => (new CsrfTokenManager())->token(), ...$fields];
            $response = $handle(new Request('POST', '/prompts', body: $body));
            self::assertSame(400, $response->status);
            if (preg_match('#<ul class="workbench__errors">(.*?)</ul>#s', $response->body, $list) !== 1) {
                self::fail('The Workbench lists no refusal.');
            }
            preg_match_all('#<li>([^<]*)</li>#', $list[1], $items);

            return implode("\n", array_map(static fn(string $item): string => html_entity_decode($item, ENT_QUOTES), $items[1]));
        };
        self::assertSame("Die Aufgaben-ID ist erforderlich.\nFür den Prompt einer neuen Aufgabe ist ein Ziel erforderlich.\nWähle ausdrücklich ein Rezept für den Arbeits-Prompt.", $workbench(['action' => 'generate']));
        self::assertSame('Unbekannte Aktion der Prompt Workbench.', $workbench(['action' => 'zzz']));
        $authority = $workbench(['action' => 'generate', 'recipe' => 'test-driven-development', 'task_id' => 'APP-1', 'goal' => 'Make the greeting friendlier.']);
        self::assertSame("Das Rezept test-driven-development braucht eine bestehende Aufgabe mit aktuellem Owner-Zustand.\nDas Rezept test-driven-development braucht die aktuelle Änderungsbefugnis des Workflows.", $authority);

        $this->configureLanguage('en');
        self::assertSame("Recipe test-driven-development requires an existing task with current owner state.\nRecipe test-driven-development requires current workflow mutation authority.", $workbench(['action' => 'generate', 'recipe' => 'test-driven-development', 'task_id' => 'APP-1', 'goal' => 'Make the greeting friendlier.']));
        self::assertSame('Unknown prompt workbench action.', $workbench(['action' => 'zzz']));
    }

    /**
     * The literal English source text of every `new RequestRejected(...)` in src/, keyed by
     * text, read with PHP's tokenizer; a refusal whose text is not a literal fails the test.
     *
     * @return array<string, string>
     */
    private static function rejectionSources(): array
    {
        $root = dirname(__DIR__, 2);
        $sources = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/src', \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }
            $relative = substr($file->getPathname(), strlen($root) + 1);
            $tokens = token_get_all((string) file_get_contents($file->getPathname()));
            foreach ($tokens as $index => $token) {
                if (!is_array($token) || $token[0] !== T_NEW) {
                    continue;
                }
                $cursor = $index + 1;
                while (is_array($tokens[$cursor] ?? null) && $tokens[$cursor][0] === T_WHITESPACE) {
                    $cursor++;
                }
                if (!is_array($tokens[$cursor] ?? null) || $tokens[$cursor][1] !== 'RequestRejected') {
                    continue;
                }
                $cursor++;
                while (($tokens[$cursor] ?? null) === '(' || (is_array($tokens[$cursor] ?? null) && $tokens[$cursor][0] === T_WHITESPACE)) {
                    $cursor++;
                }
                $argument = $tokens[$cursor] ?? null;
                self::assertTrue(
                    is_array($argument) && $argument[0] === T_CONSTANT_ENCAPSED_STRING && $argument[1][0] === "'",
                    $relative . ' passes RequestRejected a text that is not a literal, so it cannot be translated',
                );
                $sources[self::literal(substr($argument[1], 1, -1))] ??= $relative;
            }
        }

        return $sources;
    }

    /**
     * The literal first arguments of every ->$method() call in $file (for errorPage, every
     * literal argument: heading, message and note), read with PHP's tokenizer.
     *
     * @return list<string>
     */
    private static function literalArguments(string $file, string $method): array
    {
        $tokens = token_get_all((string) file_get_contents(dirname(__DIR__, 2) . '/' . $file));
        $literals = [];
        foreach ($tokens as $index => $token) {
            if (!is_array($token) || $token[0] !== T_STRING || $token[1] !== $method) {
                continue;
            }
            $previous = $tokens[$index - 1] ?? null;
            if (!is_array($previous) || $previous[0] !== T_OBJECT_OPERATOR) {
                continue;
            }
            $depth = 0;
            $argument = 0;
            for ($cursor = $index + 1; isset($tokens[$cursor]); $cursor++) {
                $current = $tokens[$cursor];
                if ($current === '(') {
                    $depth++;
                } elseif ($current === ')') {
                    $depth--;
                    if ($depth === 0) {
                        break;
                    }
                } elseif ($current === ',' && $depth === 1) {
                    $argument++;
                } elseif ($depth === 1 && is_array($current) && $current[0] === T_CONSTANT_ENCAPSED_STRING
                    && ($argument === 0 || $method === 'errorPage')
                    && $current[1][0] === "'") {
                    $literals[] = self::literal(substr($current[1], 1, -1));
                }
            }
        }

        return $literals;
    }

    private static function literal(string $source): string
    {
        return str_replace(["\\'", '\\\\'], ["'", '\\'], $source);
    }

    private static function catalog(string $language): MessageCatalog
    {
        return MessageCatalog::forLanguage($language, dirname(__DIR__, 2) . '/resources/i18n');
    }

    private static function renderCard(DecisionCardSnapshot $decisionCard, TemplateRenderer $renderer): string
    {
        $t = $renderer->text(...);
        $stateLabel = $renderer->stateLabel(...);
        $decisionCardDomId = 'card-test';
        ob_start();
        try {
            require dirname(__DIR__, 2) . '/templates/task/_decision-card.php';

            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    /**
     * The Overview, the board, the new-card form, the Workflow tab and the Contract page
     * read German with a German project, around the owner's own text; an English project
     * keeps the English page. Each text is a visible text (>text<) or an attribute ("text").
     */
    public function testTheOverviewBoardWorkflowAndContractPagesReadGerman(): void
    {
        $this->createTaskWithPendingContract();
        $pages = [
            '/' => ['Needs you', 'Current work', 'Supporting tools', 'Open the full board →'],
            '/board' => ['How to read the board', 'Filter cards', 'All priorities', 'Search by ID, title, summary, assignee…', 'Needs Human Decision', 'Moving as'],
            '/board/new' => ['Create Kanban Card', 'Card ID', 'Initial lane on the board.', 'Short, descriptive summary of the work', 'Create Card'],
            '/task/APP-1/progress' => ['Workspace panels', 'Workflow steps', 'Retry updates', 'Workflow Graph', 'Zoom in', 'Owner-provided prompts', 'Open the Prompt Workbench', 'Developer briefing · owner-backed', 'Current workflow stage', 'Task workbench navigation'],
            '/task/APP-1/contract' => ['Current Contract', 'What this scope reaches', 'Declared path', 'Revise Contract', 'Scope paths * (one per line)', 'who designed this revision'],
        ];
        $footer = "agent-ui presents and invokes owner capabilities. It owns no workflow, setup, context,\n        board, execution, approval, verification, review or Learning truth — every fact on these\n        pages is rendered from the package that owns it.";

        foreach ($pages as $path => $texts) {
            $html = $this->page($path);
            foreach ([...$texts, $footer] as $text) {
                self::assertTrue(self::shows($html, $text), $path . ' shows ' . $text);
            }
        }

        $this->configureLanguage('de');
        $german = self::catalog('de');
        foreach ($pages as $path => $texts) {
            $html = $this->page($path);
            self::assertStringContainsString('<html lang="de">', $html, $path);
            foreach ([...$texts, $footer] as $text) {
                self::assertNotSame($text, $german->text($text), $text . ' needs a German translation');
                self::assertTrue(self::shows($html, $german->text($text)), $path . ' shows the German for ' . $text);
                self::assertFalse(self::shows($html, $text), $path . ' still shows ' . $text);
            }
        }
    }

    /**
     * The state words on these pages come from the owner's tokens: known ones read German,
     * the card's own board status stays as the board wrote it, and the Workflow tab's
     * decision badge and the announcer name the German Overview tab.
     */
    public function testTheStateWordsAndTheWorkflowTabFollowTheGermanPage(): void
    {
        $this->createTaskWithPendingContract();
        $this->configureLanguage('de');
        $german = self::catalog('de');

        $contract = $this->page('/task/APP-1/contract');
        self::assertMatchesRegularExpression('/<span class="pill pill--[a-z]+">\s*Kandidat\s*<\/span>/', $contract, 'the Contract status reads German');

        $board = $this->page('/board');
        self::assertStringContainsString('<span class="faint">geplant</span>', $board, 'the Run mode reads German');
        self::assertStringContainsString('>todo<', $board, 'the board\'s own status stays the board\'s');

        $home = $this->page('/');
        self::assertMatchesRegularExpression('/<span class="pill pill--[a-z]+">(?:untätig|nicht installiert)<\/span>/', $home, 'the runner pill reads German');

        $progress = $this->page('/task/APP-1/progress');
        self::assertStringContainsString('data-workspace-tab="overview">Übersicht <span', $progress);
        self::assertStringContainsString('data-workspace-decision-badge>Entscheidung</span>', $progress);
        self::assertStringNotContainsString('>incomplete<', $progress, 'the briefing\'s state pill reads German like the page\'s');
        self::assertStringContainsString('>Nicht freigegeben · Revision 1<', $progress);
        self::assertStringContainsString('„Übersicht“', $german->text('agent-loop is waiting for a human decision. Open the Overview tab to review it.'));
    }

    /**
     * The Work, Evidence, Context, History and Edit pages read German with a German
     * project around the owner's own text, and keep the English page otherwise.
     */
    public function testTheWorkEvidenceContextHistoryAndEditPagesReadGerman(): void
    {
        $this->createTaskWithPendingContract();
        $pages = [
            '/task/APP-1/work' => ['Approved Contract boundary', 'Repository observation', 'Exact review report', 'Follow owner-declared paths into the code map'],
            '/task/APP-1/evidence' => ['Session, verification and recall', 'Declared validation', 'Review and Learning', 'not executed'],
            '/task/APP-1/context' => ['Recall selection', 'Persisted context is not currently explainable', 'No persisted compiled context exists for this task. Viewing this page never recompiles Recall.', 'Context policy', 'Considered but not selected'],
            '/task/APP-1/history' => ['Task history', 'Contract decisions', 'An associated explanation does not establish that anyone read or endorsed it.'],
            '/task/APP-1/edit' => ['Save Changes', 'Moving lanes enforces configured transition rules.'],
        ];

        foreach ($pages as $path => $texts) {
            $html = $this->page($path);
            foreach ($texts as $text) {
                self::assertTrue(self::shows($html, $text), $path . ' shows ' . $text);
            }
        }

        $this->configureLanguage('de');
        $german = self::catalog('de');
        foreach ($pages as $path => $texts) {
            $html = $this->page($path);
            self::assertStringContainsString('<html lang="de">', $html, $path);
            foreach ($texts as $text) {
                self::assertNotSame($text, $german->text($text), $text . ' needs a German translation');
                self::assertTrue(self::shows($html, $german->text($text)), $path . ' shows the German for ' . $text);
                self::assertFalse(self::shows($html, $text), $path . ' still shows ' . $text);
            }
        }

        $history = $this->page('/task/APP-1/history');
        self::assertStringContainsString('<strong>R1 · nicht festgehalten</strong>', $history, 'the decision outcome reads German');
        self::assertStringContainsString('<p>Kein Akteur festgehalten · Zeit unbekannt</p>', $history);
        self::assertStringContainsString('Revision 1. Planned by planner-agent.', $history, 'the owner\'s event text stays the owner\'s');

        $titles = [
            '/task/APP-1/work' => 'APP-1 · Arbeit &amp; Review · agent-ui',
            '/task/APP-1/evidence' => 'APP-1 · Nachweise · agent-ui',
            '/task/APP-1/context' => 'APP-1 · Kontext &amp; Vorgaben · agent-ui',
            '/task/APP-1/history' => 'APP-1 · Verlauf · agent-ui',
            '/task/APP-1/edit' => 'Bearbeiten APP-1 · Greeter · agent-ui',
        ];
        foreach ($titles as $path => $title) {
            self::assertStringContainsString('<title>' . $title . '</title>', $this->page($path), $path);
        }

        $plain = (new TemplateRenderer(dirname(__DIR__, 2) . '/templates', $german))->plainText(...);
        $reused = new ValidationAuditSnapshot('c', 1, 'passed', 0, null, 't', 'session', true);
        self::assertSame('wiederverwendet, nicht ausgeführt · festgehalten t', $reused->executedLabel($plain));
        self::assertSame('reused, not executed · recorded t', $reused->executedLabel());
    }

    /**
     * A decision outcome reads German where a label exists; an English page keeps the
     * owner's token as before, underscore included.
     */
    public function testADecisionOutcomeReadsGermanAndKeepsItsTokenOnAnEnglishPage(): void
    {
        $this->createTaskWithPendingContract();
        (new TaskContractStore($this->root))->reject('APP-1', 'reviewer', 1, 'Narrow the scope.', kind: 'change_request');

        self::assertStringContainsString('<strong>r1 · change_request</strong>', $this->page('/task/APP-1/history'));

        $this->configureLanguage('de');
        self::assertStringContainsString('<strong>R1 · Änderung angefordert</strong>', $this->page('/task/APP-1/history'));
    }

    /** The page shown without a workflow projection reads German around the observed Attention. */
    public function testTheAttentionOnlyPageReadsGerman(): void
    {
        $model = [
            'card' => new CardSnapshot('APP-1', 'Greeter', 'doing', 'in_progress', '', '', '', null, null, ''),
            'attention' => new AttentionRequest('att-1', 'APP-1', 'run-1', AttentionKind::cases()[0], 'Owner message.', null, '2026-12-14T00:00:00+00:00'),
        ];
        $english = (new TemplateRenderer(dirname(__DIR__, 2) . '/templates'))->render('task/attention-unavailable', $model);
        $german = (new TemplateRenderer(dirname(__DIR__, 2) . '/templates', self::catalog('de')))->render('task/attention-unavailable', $model);

        self::assertStringContainsString('<title>APP-1 · Attention · agent-ui</title>', $english);
        foreach (['Workflow projection unavailable', 'Human Attention observed', 'unspecified', 'Return to Board'] as $text) {
            self::assertStringContainsString($text, $english);
            self::assertStringNotContainsString($text, $german);
            self::assertStringContainsString(self::catalog('de')->text($text), $german);
        }
        self::assertStringContainsString('<p>Owner message.</p>', $german, 'the owner\'s message stays the owner\'s');
    }

    /**
     * The Knowledge pages read German around agent-learning's records; the records, their
     * identifiers and the owner's own text stay as recorded.
     */
    public function testTheKnowledgePagesReadGerman(): void
    {
        $this->createTaskWithPendingContract();
        $finding = (new FindingCreator())->createValidated(
            root: (new ProjectLayout($this->root))->learningRoot(),
            taskId: 'APP-1',
            session: 'session-APP-1',
            createdBy: 'tester',
            scope: ['src/Greeter.php'],
            observation: 'Der Gruß war zu knapp.',
            evidence: [['type' => 'manual_verification', 'summary' => 'Reproduced.']],
            hypothesis: 'A longer greeting reads friendlier.',
            validatedConclusion: 'Greet by name.',
            confidence: 'high',
            sensitivity: 'public',
        )->finding->id;
        $proposal = $this->root . '/.agent-loop/learning/proposals/approved';
        if (!mkdir($proposal, 0o775, true)) {
            throw new RuntimeException('Unable to create the proposal fixture.');
        }
        file_put_contents($proposal . '/proposal.2026-03-01.001.json', json_encode([
            'id' => 'proposal.2026-03-01.001', 'created_at' => '2026-03-01T09:00:00+00:00', 'action' => 'REPLACE',
            'target_type' => 'skill', 'target' => 'greeter-skill', 'scope' => ['src/Greeter.php'], 'source_findings' => [$finding],
            'old' => 'Before.', 'new' => 'After.', 'reason' => 'Greet by name.', 'boundary' => 'Greeter only.',
            'validation' => ['php -l src/Greeter.php'], 'status' => 'approved', 'proposed_by' => 'agent',
            'approved_by' => 'maintainer', 'approved_at' => '2026-03-02T10:00:00+00:00',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");
        $pages = [
            '/knowledge' => ['Reusable knowledge', 'Needs attention', 'Status counts from Learning', 'Finding states'],
            '/knowledge?tab=analytics' => ['Terminal proposal breakdown', 'Cohort', 'Consolidation Distributions'],
            '/knowledge/findings/' . $finding => ['Will this be seen again?', 'Validated conclusion', 'Derived proposals'],
            '/knowledge/proposals/proposal.2026-03-01.001' => ['Proposed durable change', 'Source lineage', 'Proposed by'],
            '/knowledge/guidance/proposal.2026-03-01.001' => ['Usefulness evidence', 'Canonical target', 'Validation success'],
            '/knowledge/dream' => ['Reviewable decisions', 'Candidate queue', 'Outcome coverage'],
            '/task/APP-1/learning' => ['What this task taught us', 'Precedents Recall delivered', 'Outcome records', 'No persisted compiled context exists for this task. Viewing this page never recompiles Recall.'],
        ];

        foreach ($pages as $path => $texts) {
            $html = $this->knowledgePage($path);
            foreach ($texts as $text) {
                self::assertTrue(self::shows($html, $text), $path . ' shows ' . $text);
            }
        }
        self::assertStringContainsString('<span class="pill pill--attention">validated</span>', $this->knowledgePage('/knowledge/findings/' . $finding));

        $this->configureLanguage('de');
        $german = self::catalog('de');
        foreach ($pages as $path => $texts) {
            $html = $this->knowledgePage($path);
            self::assertStringContainsString('<html lang="de">', $html, $path);
            foreach ($texts as $text) {
                self::assertNotSame($text, $german->text($text), $text . ' needs a German translation');
                self::assertTrue(self::shows($html, $german->text($text)), $path . ' shows the German for ' . $text);
                self::assertFalse(self::shows($html, $text), $path . ' still shows ' . $text);
            }
        }

        $findingPage = $this->knowledgePage('/knowledge/findings/' . $finding);
        self::assertStringContainsString('<span class="pill pill--attention">validiert</span>', $findingPage, 'the Finding state reads German');
        self::assertStringContainsString('Nichts wird dieses Finding je wieder zeigen', $findingPage);
        self::assertStringContainsString('niemand hat es als behaltenswert eingestuft', $findingPage, 'the blocker sentence reads German');
        self::assertStringContainsString('(classification_not_add_learning_note)', $findingPage, 'the owner\'s blocker identifier stays as recorded');
        self::assertStringContainsString('Der Gruß war zu knapp.', $findingPage, 'the owner\'s observation stays the owner\'s');
        self::assertStringContainsString('<title>Dream · Wissen · agent-ui</title>', $this->knowledgePage('/knowledge/dream'));
        $unavailable = 'Learning\'s lineage projection is absent or behind the durable records, so the notes derived from this task cannot be listed yet. Viewing this page never rebuilds it; rebuild it through agent-learning.';
        self::assertStringContainsString('>' . TemplateRenderer::escape($german->text($unavailable)) . '<', $this->knowledgePage('/task/APP-1/learning'), 'the Learning tab explains in German why no notes are listed');

        $plain = (new TemplateRenderer(dirname(__DIR__, 2) . '/templates', $german))->plainText(...);
        self::assertSame('es hat keinen Musterschlüssel, unter dem es abgelegt werden kann', FindingPromotionSnapshot::blockerLabel(LearningNotePromotionReadiness::BLOCKER_PATTERN_KEY, $plain));
        self::assertSame('it has no pattern key to file it under', FindingPromotionSnapshot::blockerLabel(LearningNotePromotionReadiness::BLOCKER_PATTERN_KEY));
        foreach ([
            LearningNotePromotionReadiness::BLOCKER_MISSING,
            LearningNotePromotionReadiness::BLOCKER_STATUS,
            LearningNotePromotionReadiness::BLOCKER_CLASSIFICATION,
            LearningNotePromotionReadiness::BLOCKER_PATTERN_KEY,
            LearningNotePromotionReadiness::BLOCKER_VALIDATION_CASE,
            LearningNotePromotionReadiness::BLOCKER_VALIDATED_CONCLUSION,
        ] as $blocker) {
            $english = FindingPromotionSnapshot::blockerLabel($blocker);
            self::assertNotSame($blocker, $english, $blocker . ' has an English sentence');
            self::assertNotSame($english, FindingPromotionSnapshot::blockerLabel($blocker, $plain), $blocker . ' reads German');
        }
        self::assertSame('some_new_blocker', FindingPromotionSnapshot::blockerLabel('some_new_blocker', $plain), 'an unknown blocker stays the owner\'s identifier');
    }

    /**
     * The Map and Search pages read German around agent-map's answer: symbol names, paths and
     * the owners' identifiers stay as reported, and an English project keeps its English pages.
     */
    public function testTheMapAndSearchPagesReadGerman(): void
    {
        $fixture = new MapFixture('agent_ui_german_map_');
        try {
            $greeter = "<?php\n\nnamespace App;\n\nfinal class Greeter\n{\n    public function greet(string \$name): string\n    {\n        return 'hello ' . \$name;\n    }\n}\n";
            $fixture->writeMap([[
                'path' => 'src/Greeter.php',
                'sha256' => $fixture->writeFile('src/Greeter.php', $greeter),
                'namespace' => 'App',
                'symbols' => [MapFixture::classSymbol('Greeter', 'App\\Greeter', 5, 11, [MapFixture::method('greet', 7, 10)])],
            ]], sourceDigest: 'sha256:map-current');
            $fixture->writeFile('.agent-loop/todo/board.md', "# Board Metadata\n\n- **Project prefix:** APP\n");
            $pages = [
                '/map' => ['Code Search &amp; Architecture', 'Search Index Readiness', 'Show source preview for each hit'],
                '/map?q=Greeter' => ['Result Provenance', 'Channel ranks', 'none — no derived index answered'],
                '/map/graph' => ['Evidence boundaries', 'Edges &amp; evidence'],
                '/map/symbol?id=class:App\\Greeter' => ['Symbol Facts', 'Open Source', 'No incoming callers recorded in the map index.'],
                '/map/source?path=src/Greeter.php' => ['Symbols in this file', 'Indexed symbols'],
                '/map/impact?target=method:App\\Greeter::greet' => ['What can notice a change here', 'Blast Radius', 'Nothing in the indexed map depends on this node.'],
                '/search?q=symbol Greeter' => ['What are you looking for?', 'Symbols'],
                '/search?q=finding Greeter' => ['Unavailable — not searched.', 'This project has no Learning root, so agent-learning has nothing to search.'],
            ];
            $page = static function (string $path) use ($fixture): string {
                // Each page here carries at most one query parameter.
                [$route, $query] = array_pad(explode('?', $path, 2), 2, '');
                [$name, $value] = array_pad(explode('=', $query, 2), 2, '');
                $parameters = $name === '' ? [] : [$name => $value];
                $response = (new Application($fixture->root, dirname(__DIR__, 2) . '/templates'))->handle(new Request('GET', $route, query: $parameters));
                self::assertSame(200, $response->status, $path);

                return $response->body;
            };
            // Beyond self::shows(): a source's reason follows its heading on the next line.
            $shows = static fn(string $html, string $text): bool => self::shows($html, $text) || str_contains($html, "\n                    " . $text . ' ');

            foreach ($pages as $path => $texts) {
                $html = $page($path);
                foreach ($texts as $text) {
                    self::assertTrue($shows($html, $text), $path . ' shows ' . $text);
                }
            }
            self::assertStringContainsString('matched in agent-map query', $page('/search?q=symbol Greeter'));

            $fixture->writeFile('.agent-loop/init.json', json_encode(['prompting' => ['language' => 'de']], JSON_THROW_ON_ERROR));
            $german = self::catalog('de');
            foreach ($pages as $path => $texts) {
                $html = $page($path);
                self::assertStringContainsString('<html lang="de">', $html, $path);
                foreach ($texts as $text) {
                    self::assertNotSame($text, $german->text($text), $text . ' needs a German translation');
                    self::assertTrue($shows($html, $german->text($text)), $path . ' shows the German for ' . $text);
                    self::assertFalse($shows($html, $text), $path . ' still shows ' . $text);
                }
            }
            $map = $page('/map');
            self::assertStringContainsString('<title>Code-Suche · agent-ui</title>', $map);
            self::assertMatchesRegularExpression('/<span class="pill pill--ok">\s*bereit\s*<\/span>/', $map, 'agent-map\'s readiness state reads German');
            $symbols = $page('/search?q=symbol Greeter');
            self::assertStringContainsString('gefunden in Abfrage von agent-map', $symbols);
            self::assertStringContainsString('App\\Greeter', $symbols, 'the symbol name stays agent-map\'s');
            self::assertStringContainsString('<code>src/Greeter.php:5-11</code>', $page('/map/symbol?id=class:App\\Greeter'), 'the path stays as indexed');

            // A changed file leaves the map stale: /search says so with the state label /map shows.
            $fixture->writeFile('src/Greeter.php', $greeter . "// changed\n");
            self::assertMatchesRegularExpression('/<span class="pill pill--attention">\s*veraltet\s*<\/span>/', $page('/map'));
            self::assertStringContainsString('agent-map meldet für seinen Index den Zustand „veraltet“ (1 Datei(en) seit dem Aufbau geändert)', $page('/search?q=symbol Greeter'));
            $fixture->writeFile('.agent-loop/init.json', json_encode(['prompting' => ['language' => 'en']], JSON_THROW_ON_ERROR));
            self::assertStringContainsString('agent-map reports its index as stale (1 file(s) changed since it was built)', $page('/search?q=symbol Greeter'), 'an English page keeps the token');
        } finally {
            $fixture->remove();
        }
    }

    /**
     * The Setup, Coordination, Prompt Workbench and Commands pages read German around the
     * owners' text; a generated prompt keeps the owner's bytes, so it differs from the English
     * page's only where agent-loop's envelope names the project's language. The notices after a
     * Setup, Dream or Terminal action and a delivered precedent's origin note read German too.
     */
    public function testTheSetupCoordinationPromptAndCommandPagesReadGerman(): void
    {
        $this->createTaskWithPendingContract();
        $pages = [
            '/setup' => ['Repository setup', 'Install / update managed assets', 'Committed (plans read this)'],
            '/coordination' => ['Every task agent-loop knows of, grouped by its canonical next action. This view is read-only and grants no authority.', 'full card on the task page'],
            '/prompts' => ['Generate deterministic prompt', 'What do you need now?', 'Load selected recipe', 'Choose a recipe to see the inputs it declares.'],
            '/commands' => ['Commands Reference', 'Filter commands', 'All groups'],
            '/commands?q=zzzqqq' => ['No commands match your filter criteria.'],
        ];
        $page = function (string $path): string {
            [$route, $query] = array_pad(explode('?', $path, 2), 2, '');
            [$name, $value] = array_pad(explode('=', $query, 2), 2, '');
            $response = (new Application($this->root, dirname(__DIR__, 2) . '/templates'))->handle(new Request('GET', $route, query: $name === '' ? [] : [$name => $value]));
            self::assertSame(200, $response->status, $path);

            return $response->body;
        };
        $generate = function (): array {
            $response = (new Application($this->root, dirname(__DIR__, 2) . '/templates'))->handle(new Request('POST', '/prompts', body: [
                '_csrf' => (new CsrfTokenManager())->token(),
                'action' => 'generate',
                'recipe' => 'continue-until-done',
                'task_id' => 'APP-9',
                'goal' => 'Make the greeting friendlier.',
                'arg_done_condition' => 'All approved acceptance criteria pass.',
            ]));
            self::assertSame(200, $response->status, strip_tags($response->body));
            if (preg_match('#<pre id="workbench-prompt" class="workbench__prompt">([^<]*)</pre>#', $response->body, $prompt) !== 1) {
                self::fail('The page shows no generated prompt.');
            }
            // The first digest of the result is the prompt bytes' one (the form above shows each recipe's template digest).
            if (preg_match('#sha256:([0-9a-f]{64})</dd></div>#', (string) strstr($response->body, 'id="generated-prompt"'), $digest) !== 1) {
                self::fail('The page shows no prompt digest.');
            }

            return [html_entity_decode($prompt[1], ENT_QUOTES), $digest[1], $response->body];
        };

        foreach ($pages as $path => $texts) {
            $html = $page($path);
            foreach ($texts as $text) {
                self::assertTrue(self::shows($html, $text), $path . ' shows ' . $text);
            }
        }
        preg_match_all('#<p class="workbench__group">([^<]*)</p>#', $page('/prompts') . $page('/task/APP-1/prompts'), $groups);
        self::assertContains('Need help moving forward?', $groups[1]);
        [$englishPrompt, $englishDigest] = $generate();

        $this->configureLanguage('de');
        $german = self::catalog('de');
        foreach ($pages as $path => $texts) {
            $html = $page($path);
            self::assertStringContainsString('<html lang="de">', $html, $path);
            foreach ($texts as $text) {
                self::assertNotSame($text, $german->text($text), $text . ' needs a German translation');
                self::assertTrue(self::shows($html, $german->text($text)), $path . ' shows the German for ' . $text);
                self::assertFalse(self::shows($html, $text), $path . ' still shows ' . $text);
            }
        }
        $coordination = $page('/coordination');
        self::assertStringContainsString('<title>Koordination · agent-ui</title>', $coordination);
        self::assertStringContainsString('<h2>Menschliche Entscheidung erforderlich <span class="board-switcher__count">', $coordination, 'Coordination\'s own group name reads German');
        $prompts = $page('/prompts') . $page('/task/APP-1/prompts');
        foreach (array_unique($groups[1]) as $group) {
            self::assertStringContainsString('<p class="workbench__group">' . TemplateRenderer::escape($german->text($group)) . '</p>', $prompts, 'the recipe group ' . $group . ' reads German');
        }
        self::assertStringContainsString('Brauchst du Hilfe beim Weiterkommen?', $prompts);

        [$germanPrompt, $germanDigest, $germanPage] = $generate();
        self::assertStringContainsString('>Erzeugter Prompt<', $germanPage);
        self::assertSame(hash('sha256', $germanPrompt), $germanDigest, 'the shown digest is the digest of the prompt bytes');
        self::assertSame(hash('sha256', $englishPrompt), $englishDigest);
        self::assertStringContainsString('Write explanatory prose in de;', $germanPrompt, 'agent-loop\'s envelope names the project language');
        self::assertSame($englishPrompt, str_replace('Write explanatory prose in de;', 'Write explanatory prose in en;', $germanPrompt), 'agent-ui adds no German to the prompt');

        // The notices after a Setup, Dream or Terminal action; the cockpit's own message stays as given.
        $renderer = new TemplateRenderer(dirname(__DIR__, 2) . '/templates', $german);
        $notice = new FlashNotice();
        $notice->record('agent-loop applied the install/update plan for %s.', 'claude');
        self::assertSame('agent-loop hat den Installations-/Aktualisierungsplan für claude angewendet.', $notice->take($renderer->plainText(...)));
        $notice->record('agent-learning wrote %d candidate Proposal(s). They are candidates only and need review before any becomes guidance.', 2);
        self::assertStringStartsWith('agent-learning hat 2 Kandidaten-Proposal(s) geschrieben.', (string) $notice->take($renderer->plainText(...)));
        $notice->record('Terminal cockpit: %s', 'tmux is 100% <missing>');
        self::assertSame('Terminal-Cockpit: tmux is 100% <missing>', $notice->take($renderer->plainText(...)));

        // A delivered precedent Recall recorded without its note: agent-ui's origin note reads German.
        $this->writeRecallPrecedentWithoutNote('APP-1');
        $learning = $page('/task/APP-1/learning');
        self::assertStringContainsString('Recall hat nicht festgehalten, welche Notiz das ist, daher lässt sich ihre Herkunft nicht verfolgen.', $learning);
        $this->configureLanguage('en');
        self::assertStringContainsString('Recall did not record which note this is, so its origin cannot be followed.', $page('/task/APP-1/learning'));
    }

    /** A compiled Recall context for $taskId whose one Learning precedent names no note. */
    private function writeRecallPrecedentWithoutNote(string $taskId): void
    {
        $directory = $this->root . '/.agent-loop/recall/' . $taskId;
        if (!is_dir($directory) && !mkdir($directory, 0o775, true)) {
            throw new RuntimeException('Unable to create the Recall fixture.');
        }
        $bundle = ['schema_version' => '1.0', 'task' => ['id' => $taskId, 'revision' => 1], 'outcome_stats' => []];
        $bundleSha256 = CanonicalJson::digest($bundle);
        $bundleJson = CanonicalJson::pretty($bundle);
        $selectionJson = CanonicalJson::pretty([
            'schema_version' => '1.0',
            'bundle_sha256' => $bundleSha256,
            'selected_constraints' => [],
            'evaluated_guidance' => [],
            'warnings' => [],
            'context_explain' => [[
                'id' => 'learning-precedent:legacy',
                'kind' => 'learning_precedent',
                'what' => 'Written before the note field existed',
                'why' => 'Deterministic LearningNote relevance: scope_match.',
                'how' => 'LearningNoteRecallProvider exact path-scope/tag selection.',
                'authority' => 'learning_precedent',
                'use' => 'historical_precedent_not_instruction',
                'state' => 'verified',
                'selected' => true,
                'source_ref' => 'agent-learning:legacy',
                'evidence_ids' => [],
            ]],
        ]);
        file_put_contents($directory . '/recall.bundle.json', $bundleJson);
        file_put_contents($directory . '/selection-report.json', $selectionJson);
        file_put_contents($directory . '/meta.json', CanonicalJson::pretty([
            'schema_version' => '1.0',
            'task_id' => $taskId,
            'compilation_id' => 'compile.' . $taskId,
            'bundle_sha256' => $bundleSha256,
            'output_hashes' => [
                'recall.bundle.json' => hash('sha256', $bundleJson),
                'selection-report.json' => hash('sha256', $selectionJson),
            ],
        ]));
    }

    private function knowledgePage(string $path): string
    {
        // The pages here carry at most one query parameter, such as ?tab=analytics.
        [$route, $query] = array_pad(explode('?', $path, 2), 2, '');
        [$name, $value] = array_pad(explode('=', $query, 2), 2, '');
        $parameters = $name === '' ? [] : [$name => $value];
        $response = (new Application($this->root, dirname(__DIR__, 2) . '/templates'))->handle(new Request('GET', $route, query: $parameters));
        self::assertSame(200, $response->status, $path);

        return $response->body;
    }

    private static function shows(string $html, string $text): bool
    {
        return str_contains($html, '>' . $text . '<') || str_contains($html, '"' . $text . '"') || str_contains($html, "\n        " . $text . "\n");
    }

    private function createTaskWithPendingContract(): void
    {
        $created = (new Application($this->root, dirname(__DIR__, 2) . '/templates'))->handle(new Request('POST', '/board/new', body: [
            '_csrf' => (new CsrfTokenManager())->token(),
            'card_id' => 'APP-1',
            'title' => 'Greeter',
            'lane' => 'BACKLOG',
            'status' => 'todo',
            'summary' => 'Greeter',
            'task_brief' => 'Change Greeter::hi.',
            'validation' => 'php -l src/Greeter.php',
        ]));
        self::assertSame(303, $created->status);
        (new TaskContractStore($this->root))->create(
            taskId: 'APP-1',
            goal: 'Den Gruß freundlicher machen.',
            scope: ['src/Greeter.php'],
            nonGoals: [],
            validation: ['php -l src/Greeter.php'],
            plannedBy: 'planner-agent',
        );
    }

    private function configureLanguage(string $language): void
    {
        file_put_contents($this->root . '/.agent-loop/init.json', json_encode(['prompting' => ['language' => $language]], JSON_THROW_ON_ERROR));
    }

    private function page(string $path): string
    {
        $response = (new Application($this->root, dirname(__DIR__, 2) . '/templates'))->handle(new Request('GET', $path));
        self::assertSame(200, $response->status, $path);

        return $response->body;
    }

    /** @param array<string, string> $fields */
    private function post(Application $app, string $path, array $fields): void
    {
        $response = $app->handle(new Request('POST', $path, body: ['_csrf' => (new CsrfTokenManager())->token(), ...$fields]));
        self::assertSame(303, $response->status, $path . ': ' . strip_tags($response->body));
    }

    private function cardRevision(): string
    {
        return (new \voku\AgentUi\Integration\AgentKanban\BoardProjectionGateway($this->root))->card('APP-1')->revision;
    }

    private function frontDoor(string $command): int
    {
        ob_start();
        try {
            return (new HostFrontDoorApplication($this->root))->run($command, ['APP-1', '--format=json']);
        } finally {
            ob_end_clean();
        }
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
