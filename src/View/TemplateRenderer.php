<?php

declare(strict_types=1);

namespace voku\AgentUi\View;

use Closure;
use RuntimeException;
use voku\AgentLoop\Presentation\MessageCatalog;

final readonly class TemplateRenderer
{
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
     * depends on where it stands, and $language, the language their text renders in.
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
