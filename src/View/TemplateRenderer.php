<?php

declare(strict_types=1);

namespace voku\AgentUi\View;

use Closure;
use RuntimeException;
use voku\AgentLoop\Presentation\MessageCatalog;

final readonly class TemplateRenderer
{
    /** The catalog context of owner state labels, so a state word can differ from the same English text elsewhere. */
    public const string STATE_CONTEXT = 'state';

    private MessageCatalog $catalog;

    /**
     * @param MessageCatalog|null $catalog agent-ui's text in the configured language; null renders English
     */
    public function __construct(private string $templateRoot, ?MessageCatalog $catalog = null)
    {
        $this->catalog = $catalog ?? MessageCatalog::forLanguage(MessageCatalog::SOURCE_LANGUAGE);
    }

    /**
     * Templates see $t, the translator, $tc, the translator for a text whose translation
     * depends on where it stands, $plain, the translator for text the template escapes
     * itself, $stateLabel, the label of an owner state token, $nextActionHint, the hint
     * for a next-action kind, and $language, the language their text renders in.
     *
     * @param array<string, mixed> $model
     */
    public function render(string $template, array $model): string
    {
        $path = $this->templateRoot . '/' . $template . '.php';
        if (!is_file($path)) {
            throw new RuntimeException('Template not found: ' . $template);
        }

        $t = $this->text(...);
        $tc = $this->contextText(...);
        $plain = $this->plainText(...);
        $stateLabel = $this->stateLabel(...);
        $nextActionHint = $this->nextActionHint(...);
        $language = $this->catalog->language;
        ob_start();
        try {
            require $path;
            $content = ob_get_contents();
            if (!is_string($content)) {
                throw new RuntimeException('Unable to render template: ' . $template);
            }
        } finally {
            ob_end_clean();
        }

        return $content;
    }

    /**
     * agent-ui's own text in the rendered language: the catalog's translation of the English
     * source, which may hold markup like the template itself, with each argument escaped
     * and filled in by sprintf.
     */
    public function text(string $english, string|int ...$arguments): string
    {
        return self::fill($this->catalog->text($english), $arguments);
    }

    /**
     * Like text(), for an English text that translates differently by context: the catalog
     * entry "<context>\x04<english>", as in gettext, else the English text.
     */
    public function contextText(string $context, string $english, string|int ...$arguments): string
    {
        return self::fill($this->catalog->text($english, $context), $arguments);
    }

    /**
     * Plain text in the rendered language: the catalog's translation of the English source
     * with the arguments filled in by sprintf, nothing escaped. The caller escapes the
     * result as a whole, so an English source that carries owner text stays inert.
     */
    public function plainText(string $english, string|int ...$arguments): string
    {
        $text = $this->catalog->text($english);

        return $arguments === [] ? $text : vsprintf($text, array_map(static fn(string|int $argument): string => (string) $argument, $arguments));
    }

    /**
     * The label of an owner state token in the rendered language, as plain text: the
     * catalog entry "state\x04<English label>", else the English label Presentation::label()
     * gives. A token agent-ui has no translation for keeps that neutral label.
     */
    public function stateLabel(?string $state): string
    {
        return $this->catalog->text(Presentation::label($state), self::STATE_CONTEXT);
    }

    /** The hint for a next-action kind in the rendered language, as plain text. */
    public function nextActionHint(string $kind): string
    {
        return $this->catalog->text(Presentation::nextActionKindHint($kind));
    }

    /**
     * The translator for a template included without a renderer: English.
     *
     * @return Closure(string, string|int...): string
     */
    public static function english(): Closure
    {
        return (new self(''))->text(...);
    }

    /**
     * The context translator for a template included without a renderer: English.
     *
     * @return Closure(string, string, string|int...): string
     */
    public static function englishInContext(): Closure
    {
        return (new self(''))->contextText(...);
    }

    /**
     * The state label for a template included without a renderer: English.
     *
     * @return Closure(?string): string
     */
    public static function englishStateLabel(): Closure
    {
        return (new self(''))->stateLabel(...);
    }

    /**
     * The next-action hint for a template included without a renderer: English.
     *
     * @return Closure(string): string
     */
    public static function englishNextActionHint(): Closure
    {
        return (new self(''))->nextActionHint(...);
    }

    /**
     * The plain-text translator for a template included without a renderer: English.
     *
     * @return Closure(string, string|int...): string
     */
    public static function englishPlainText(): Closure
    {
        return (new self(''))->plainText(...);
    }

    /** @param array<int|string, string|int> $arguments the variadic arguments, as vsprintf reads them */
    private static function fill(string $text, array $arguments): string
    {
        if ($arguments === []) {
            return $text;
        }

        return vsprintf($text, array_map(static fn(string|int $argument): string => self::escape((string) $argument), $arguments));
    }

    public static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
