<?php

declare(strict_types=1);

namespace voku\AgentUi\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use voku\AgentUi\Http\Response;
use voku\AgentUi\View\ClientScript;

#[CoversClass(ClientScript::class)]
#[CoversClass(Response::class)]
final class ClientScriptTest extends TestCase
{
    public function testTheContentSecurityPolicyPermitsTheScriptTheLayoutActuallyShips(): void
    {
        $expected = "'sha256-" . base64_encode(hash('sha256', ClientScript::code(), true)) . "'";

        self::assertStringContainsString('script-src ' . $expected, Response::contentSecurityPolicy());
    }

    public function testTheGraphLibraryIsPermittedByHashButNotShippedOnEveryPage(): void
    {
        $library = ClientScript::graphLibrary();
        self::assertNotSame('', $library);
        self::assertStringNotContainsString($library, ClientScript::code());
        self::assertStringContainsString(
            "'sha256-" . base64_encode(hash('sha256', $library, true)) . "'",
            Response::contentSecurityPolicy(),
        );
    }

    public function testTheScriptSourceIsNamedByHashRatherThanAllowingAnyInlineScript(): void
    {
        $policy = Response::contentSecurityPolicy();

        self::assertStringNotContainsString("script-src 'unsafe-inline'", $policy);
        self::assertStringNotContainsString("script-src 'self'", $policy);
        self::assertStringContainsString("script-src 'sha256-", $policy);
    }

    /**
     * Every text the script shows reaches the translator as a literal and has a German entry
     * with the same placeholders, so a German page has no English text left in the script.
     */
    public function testEveryScriptTextHasAGermanEntryWithTheSamePlaceholders(): void
    {
        /** @var array<string, string> $german */
        $german = require dirname(__DIR__, 2) . '/resources/i18n/de.php';
        $texts = ClientScript::texts();

        self::assertGreaterThan(80, count($texts));
        self::assertContains('Copied', $texts);
        self::assertContains('Working directory: %s', $texts);
        $missing = [];
        foreach ($texts as $english) {
            if (!array_key_exists($english, $german)) {
                $missing[] = $english;

                continue;
            }
            self::assertSame(substr_count($english, '%s'), substr_count($german[$english], '%s'), 'Placeholders differ for: ' . $english);
        }
        self::assertSame([], $missing, 'Script texts without a German entry');
    }

    public function testATextThatIsNotALiteralIsRefused(): void
    {
        self::assertSame(['Saved %s', "it's"], ClientScript::textsIn("function translate(english) {}\ntranslate('Saved %s', name); translate('it\\'s'); translate('Saved %s');"));

        $this->expectException(RuntimeException::class);
        ClientScript::textsIn('status.textContent = translate(message);');
    }

    /** A language without translations renders no data block, so English pages keep their bytes. */
    public function testTheTranslationsHoldOnlyTextsThatChangeAndCannotCloseTheirScriptElement(): void
    {
        self::assertSame('', ClientScript::translationsJson(static fn(string $english): string => $english));

        $json = ClientScript::translationsJson(static fn(string $english): string => $english === 'Copied' ? '</script><b>Kopiert & fertig' : $english);
        self::assertStringNotContainsString('<', $json);
        self::assertSame(['Copied' => '</script><b>Kopiert & fertig'], json_decode($json, true, flags: JSON_THROW_ON_ERROR));
    }

    public function testTheEnhancementScriptRevealsCopyButtonsRatherThanAssumingTheyAreVisible(): void
    {
        self::assertStringContainsString('button.hidden = false', ClientScript::code());
    }

    /** A decision card that arrives by refresh must get working Copy buttons too. */
    public function testRefreshedDecisionMarkupHasItsCopyButtonsRevealed(): void
    {
        self::assertStringContainsString(
            "enhanceCopyButtons(decision);\n            document.dispatchEvent(new CustomEvent('agent-ui:content-inserted', { detail: { root: decision } }));",
            ClientScript::code(),
        );
    }

    /**
     * The `/` hint ships hidden and this script is what shows it, so the page
     * cannot advertise a key that nothing is listening for.
     */
    public function testTheSearchShortcutHintIsRevealedByTheScriptThatOperatesIt(): void
    {
        self::assertStringContainsString("document.getElementById('global-search')", ClientScript::code());
        self::assertStringContainsString('hint.hidden = false', ClientScript::code());
    }

    /**
     * A shortcut that fires while someone is typing is worse than none.
     *
     * Read from the source because the behaviour was verified in a real browser
     * and this keeps the guards from being deleted unnoticed: modified keys and
     * form fields (including contenteditable) are left alone.
     */
    public function testTheSearchShortcutLeavesTypingAndModifiedKeysAlone(): void
    {
        $code = ClientScript::code();

        self::assertStringContainsString("event.key !== '/'", $code);
        self::assertStringContainsString('event.ctrlKey || event.metaKey || event.altKey', $code);
        foreach (["'input'", "'textarea'", "'select'", 'isContentEditable'] as $guard) {
            self::assertStringContainsString($guard, $code);
        }
        self::assertStringContainsString("event.key === 'Escape'", $code);
    }

    public function testTheExplorerControlsAreRevealedByTheScriptThatOperatesThem(): void
    {
        // The graph toolbar can only do anything while this script runs, so it
        // ships hidden and the script is what puts it on screen.
        self::assertStringContainsString('toolbar.hidden = false', ClientScript::code());
    }

    public function testTheWorkflowGraphControlsAreRevealedByTheScriptThatOperatesThem(): void
    {
        self::assertStringContainsString('tools.hidden = false', ClientScript::code());
        self::assertStringContainsString('window.cytoscape', ClientScript::code());
    }

    public function testHiddenChromeStaysHiddenWhateverDisplayAComponentDeclares(): void
    {
        // Browser dogfood caught the graph toolbar rendering for a reader with
        // JavaScript off: `.graph-explorer__bar { display: flex }` is an author
        // rule, and it outranks the user-agent rule behind the hidden
        // attribute. One base rule keeps every progressively-enhanced control
        // honest instead of one guard per component.
        $stylesheet = file_get_contents(dirname(__DIR__, 2) . '/templates/layout/app.css');

        self::assertIsString($stylesheet);
        self::assertMatchesRegularExpression(
            '/\[hidden\]\s*\{\s*display:\s*none\s*!important;?\s*\}/',
            $stylesheet,
        );
    }
}
