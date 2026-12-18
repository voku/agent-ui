<?php

declare(strict_types=1);

namespace voku\AgentUi\Integration\AgentLoop;

/**
 * agent-loop's decision brief as its typed sections (`brief.blocks`). Presentation only: no action or decision
 * state is inferred from it, and the brief's Markdown and text lines are not read.
 */
final readonly class DecisionBriefSnapshot
{
    /**
     * @param list<list<array{kind: 'field'|'proof'|'text', label: ?string, values: list<string>, literal: bool}>> $sections
     * @param list<array{id: string, label: string, effect: string, command: ?string}>                            $choices
     */
    private function __construct(
        public array $sections,
        public array $choices,
    ) {
    }

    /**
     * Null unless every entry has a shape this page knows how to draw: a brief shown in part would misstate the
     * decision, so the card then keeps its own lead.
     *
     * @param list<array{id: string, label: string, effect: string, command: ?string}> $choices
     */
    public static function read(mixed $brief, string $language, array $choices): ?self
    {
        if (!is_array($brief) || ($brief['language'] ?? null) !== $language || ($brief['choices'] ?? null) !== $choices
            || !is_array($brief['blocks'] ?? null) || !array_is_list($brief['blocks']) || $brief['blocks'] === []) {
            return null;
        }

        $sections = [];
        foreach ($brief['blocks'] as $block) {
            if (!is_array($block) || !array_is_list($block) || $block === []) {
                return null;
            }
            $section = [];
            foreach ($block as $entry) {
                $entry = self::entry($entry);
                if ($entry === null) {
                    return null;
                }
                $section[] = $entry;
            }
            $sections[] = $section;
        }

        return new self($sections, $choices);
    }

    /** Every value the brief shows, one per line, so a page can tell that a text is already visible in it. */
    public function text(): string
    {
        $values = [];
        foreach ($this->sections as $section) {
            foreach ($section as $entry) {
                $values = [...$values, ...$entry['values']];
            }
        }

        return implode("\n", $values);
    }

    /** @return array{kind: 'field'|'proof'|'text', label: ?string, values: list<string>, literal: bool}|null */
    private static function entry(mixed $entry): ?array
    {
        if (!is_array($entry) || !is_bool($entry['literal'] ?? null)
            || !is_array($entry['values'] ?? null) || !array_is_list($entry['values']) || $entry['values'] === []) {
            return null;
        }
        $values = [];
        foreach ($entry['values'] as $value) {
            if (!is_string($value)) {
                return null;
            }
            $values[] = $value;
        }
        $label = $entry['label'] ?? null;
        if ($label !== null && !is_string($label)) {
            return null;
        }
        $kind = match ($entry['kind'] ?? null) {
            'field' => $label !== null && $label !== '' ? 'field' : null,
            'text' => $label === null && count($values) === 1 ? 'text' : null,
            'proof' => count($values) === 2 ? 'proof' : null,
            default => null,
        };
        if ($kind === null) {
            return null;
        }

        return ['kind' => $kind, 'label' => $label, 'values' => $values, 'literal' => $entry['literal']];
    }
}
