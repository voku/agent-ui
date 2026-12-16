<?php

declare(strict_types=1);

namespace voku\AgentUi\View;

/** Prepare Loop's GFM subset for the escaped HTML template. */
final class DecisionBriefRenderer
{
    /** @return array{text: string, table: list<list<string>>, after: ?string}|null */
    public static function blocks(string $remaining): ?array
    {
        // Match the exact variable-width fence before looking for a table outside it.
        $text = self::takeFence($remaining);
        if ($text === null) {
            return null;
        }
        if ($remaining === '') {
            return ['text' => $text, 'table' => [], 'after' => null];
        }

        if (preg_match('/\A\n\n\| ([^|\n]+) \| ([^|\n]+) \|\n\| --- \| --- \|\n\| ([^|\n]+) \| ([^|\n]+) \|\n\n/', $remaining, $cells) !== 1) {
            return null;
        }
        $remaining = substr($remaining, strlen($cells[0]));
        $after = self::takeFence($remaining);
        if ($after === null || $remaining !== '') {
            return null;
        }

        $table = [[$cells[1], $cells[2]], [html_entity_decode($cells[3], ENT_QUOTES | ENT_HTML5, 'UTF-8'), html_entity_decode($cells[4], ENT_QUOTES | ENT_HTML5, 'UTF-8')]];

        return ['text' => $text, 'table' => $table, 'after' => $after];
    }

    private static function takeFence(string &$remaining): ?string
    {
        if (preg_match('/\A(~{3,})\n/', $remaining, $match) !== 1) {
            return null;
        }
        $start = strlen($match[0]);
        $end = strpos($remaining, "\n" . $match[1], $start);
        if ($end === false || $end === $start) {
            return null;
        }
        $text = substr($remaining, $start, $end - $start);
        $remaining = substr($remaining, $end + $start);

        return $text;
    }
}
