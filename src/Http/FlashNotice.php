<?php

declare(strict_types=1);

namespace voku\AgentUi\Http;

use Closure;

/**
 * A one-shot outcome notice carried across a POST-redirect-GET.
 *
 * Owner mutations used to redirect in complete silence, so a recorded
 * approval and a request that changed nothing looked identical. This says
 * only what the UI itself did — it is never rendered as owner state, and the
 * page it lands on still reads every fact from the owning package.
 *
 * The notice is kept as its English text and its arguments, and translated
 * when it is shown, so it reads in the language of the page it lands on.
 */
final readonly class FlashNotice
{
    private const string SESSION_KEY = '_agent_ui_notice';

    /** @param string $english the notice in English, with sprintf placeholders for the arguments */
    public function record(string $english, string|int ...$arguments): void
    {
        if (!isset($_SESSION)) {
            return;
        }

        $_SESSION[self::SESSION_KEY] = ['text' => $english, 'arguments' => array_values($arguments)];
    }

    /**
     * Reads and clears the pending notice, so a reload does not repeat it.
     *
     * @param Closure(string, string|int...): string $translate plain text in the page's language, as
     *                                                           TemplateRenderer::plainText() gives it
     */
    public function take(Closure $translate): ?string
    {
        if (!isset($_SESSION)) {
            return null;
        }

        $notice = $_SESSION[self::SESSION_KEY] ?? null;
        unset($_SESSION[self::SESSION_KEY]);

        // A notice an earlier agent-ui version stored is a finished English string.
        if (is_string($notice)) {
            $notice = ['text' => $notice, 'arguments' => []];
        }
        if (!is_array($notice) || !is_string($notice['text'] ?? null) || $notice['text'] === '' || !is_array($notice['arguments'] ?? null)) {
            return null;
        }

        $arguments = array_values(array_filter($notice['arguments'], static fn(mixed $argument): bool => is_string($argument) || is_int($argument)));
        if (count($arguments) !== count($notice['arguments'])) {
            return null;
        }

        return $translate($notice['text'], ...$arguments);
    }
}
