<?php

declare(strict_types=1);

namespace voku\AgentUi\Http;

use Closure;
use InvalidArgumentException;
use Throwable;

/**
 * agent-ui's own refusal of a request, kept as its English text and its arguments.
 *
 * The error page shows an exception's message, and a finished English string
 * cannot be translated there. This keeps the source text, so the error page
 * translates it into the page's language, while getMessage() stays the English
 * text it always was: logs, status codes and English pages are unchanged.
 * An owner's message is passed as an argument and stays as the owner gave it.
 */
final class RequestRejected extends InvalidArgumentException
{
    /**
     * @param string $english the refusal in English, with sprintf placeholders for the arguments
     * @param list<string|int> $arguments
     */
    public function __construct(
        public readonly string $english,
        public readonly array $arguments = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct(
            $arguments === [] ? $english : vsprintf($english, array_map(static fn(string|int $argument): string => (string) $argument, $arguments)),
            0,
            $previous,
        );
    }

    /**
     * @param Closure(string, string|int...): string $translate plain text in the page's language, as
     *                                                          TemplateRenderer::plainText() gives it
     */
    public function translated(Closure $translate): string
    {
        return $translate($this->english, ...$this->arguments);
    }
}
