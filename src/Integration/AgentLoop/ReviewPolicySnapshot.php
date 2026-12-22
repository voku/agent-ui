<?php

declare(strict_types=1);

namespace voku\AgentUi\Integration\AgentLoop;

/**
 * The owner's review policy as the setup page shows it (agent-ui#243).
 *
 * Every value here is agent-loop's setup wizard projection, read-only: the committed
 * section plans read, the working tree's, the review questions, and - for submitted
 * answers - the proposed fragment and instruction or the owner's refusal. The UI
 * never writes `.agent-loop/init.json`; a human applies the fragment and commits it.
 *
 * Owner maps are flattened into label/value facts so a field the owner adds later is
 * shown verbatim instead of being dropped or interpreted.
 */
final readonly class ReviewPolicySnapshot
{
    /**
     * @param list<array{label: string, value: string|list<string>}> $committed
     * @param list<array{label: string, value: string|list<string>}> $workingTree
     * @param list<array{id: string, kind: string, prompt: string, required: bool, facts: list<array{label: string, value: string|list<string>}>}> $questions
     * @param list<array{label: string, value: string|list<string>}> $proposed empty when no answer changes the section
     * @param list<array{ids: list<string>, fragment: string, instruction: string, takes_effect: string}> $changes
     * @param list<string> $prerequisites what the owner needs before it can propose a change, verbatim
     * @param array<string, array{action: string, value: string}> $answers the submitted form values by question ID, echoed back for editing
     */
    public function __construct(
        public array $committed = [],
        public array $workingTree = [],
        public string $note = '',
        public array $questions = [],
        public array $proposed = [],
        public array $changes = [],
        public array $prerequisites = [],
        public array $answers = [],
        public ?string $answerError = null,
        public ?string $error = null,
    ) {
    }

    public static function unavailable(string $error): self
    {
        return new self(error: $error);
    }

    /**
     * @param array<mixed> $map
     *
     * @return list<array{label: string, value: string|list<string>}>
     */
    public static function facts(array $map): array
    {
        $facts = [];
        foreach ($map as $label => $value) {
            $facts[] = ['label' => (string) $label, 'value' => self::value($value)];
        }

        return $facts;
    }

    /** @return string|list<string> */
    private static function value(mixed $value): string|array
    {
        if ($value === null) {
            return 'none';
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_scalar($value)) {
            return (string) $value;
        }
        if (is_array($value) && array_is_list($value)) {
            $strings = [];
            foreach ($value as $item) {
                if (!is_string($item)) {
                    return self::json($value);
                }
                $strings[] = $item;
            }

            return $strings;
        }

        return self::json($value);
    }

    public static function json(mixed $value): string
    {
        return (string) json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
