<?php

declare(strict_types=1);

namespace voku\AgentUi\Integration\AgentLoop;

/** Presentation only. No action or decision state is inferred from Markdown. */
final readonly class DecisionBriefSnapshot
{
    /**
     * @param list<array{id: string, label: string, effect: string, command: ?string}> $choices
     */
    private function __construct(
        public string $markdown,
        public array $choices,
    ) {
    }

    /** @param list<array{id: string, label: string, effect: string, command: ?string}> $choices */
    public static function read(mixed $brief, string $language, array $choices): ?self
    {
        if (!is_array($brief) || ($brief['language'] ?? null) !== $language
            || !is_array($brief['render'] ?? null)
            || ($brief['render']['format'] ?? null) !== 'gfm'
            || ($brief['render']['allowed'] ?? null) !== ['fenced_code', 'table']
            || ($brief['choices'] ?? null) !== $choices || !is_string($brief['markdown'] ?? null)) {
            return null;
        }

        return new self($brief['markdown'], $choices);
    }
}
