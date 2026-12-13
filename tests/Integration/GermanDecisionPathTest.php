<?php

declare(strict_types=1);

namespace voku\AgentUi\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use voku\AgentLoop\Presentation\MessageCatalog;
use voku\AgentLoop\Workflow\TaskContractStore;
use voku\AgentUi\Application\Application;
use voku\AgentUi\Http\Request;
use voku\AgentUi\Integration\AgentLoop\DecisionCardSnapshot;
use voku\AgentUi\Security\CsrfTokenManager;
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
    }

    protected function tearDown(): void
    {
        // Restore the suite's isolation (phpunit.xml.dist) for the tests that follow.
        putenv($this->interactionDir === false ? 'AGENT_LOOP_INTERACTION_DIR' : 'AGENT_LOOP_INTERACTION_DIR=' . $this->interactionDir);
        $this->removeDirectory($this->root);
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
            preg_match_all('/\$t\(\s*\'((?:[^\'\\\\]|\\\\.)*)\'/', $source, $matches);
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
        $decisionCardDomId = 'card-test';
        ob_start();
        try {
            require dirname(__DIR__, 2) . '/templates/task/_decision-card.php';

            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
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
