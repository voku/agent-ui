<?php

declare(strict_types=1);

namespace voku\AgentUi\Integration\AgentLoop;

use InvalidArgumentException;
use Throwable;
use voku\AgentLoop\Init\InitWizardCommand;

/**
 * Reads agent-loop's review policy through its read-only setup wizard projection.
 *
 * Answers follow the owner's own answer protocol (keep, recommended, skip, or change to
 * a value). The only thing the UI does is turn form text into the value type the
 * owner's question declares; whether that value is allowed is the owner's call, and its
 * refusal is shown verbatim.
 */
final readonly class ReviewPolicyGateway
{
    private const string QUESTION_PREFIX = 'review.';

    /** @var list<string> */
    private const array ACTIONS = ['keep', 'recommended', 'skip', 'change'];

    public function __construct(private string $projectRoot)
    {
    }

    /**
     * The form field for a question: PHP turns the dots of a top-level query key into
     * underscores, so IDs are mapped back through the owner's own question list.
     */
    public static function field(string $questionId): string
    {
        return strtr($questionId, '.', '_');
    }

    /**
     * @param array<string, string> $query the submitted form; `<field>__action` and `<field>__value` per question
     */
    public function inspect(array $query = []): ReviewPolicySnapshot
    {
        $wizard = new InitWizardCommand($this->projectRoot);
        try {
            $projection = $wizard->inspect();
        } catch (Throwable $exception) {
            return ReviewPolicySnapshot::unavailable($exception->getMessage());
        }

        $questions = self::reviewQuestions($projection['questions'] ?? null);
        $answers = [];
        $ownerAnswers = [];
        foreach ($questions as $question) {
            $field = self::field($question['id']);
            $action = $query[$field . '__action'] ?? '';
            $value = $query[$field . '__value'] ?? '';
            $answers[$question['id']] = ['action' => $action, 'value' => $value];
            if (!in_array($action, self::ACTIONS, true)) {
                continue;
            }
            $ownerAnswers[$question['id']] = $action === 'change'
                ? ['action' => 'change', 'value' => self::typed($question['kind'], $value)]
                : ['action' => $action];
        }

        $answerError = null;
        if ($ownerAnswers !== []) {
            try {
                $projection = $wizard->inspect($ownerAnswers);
            } catch (InvalidArgumentException $exception) {
                $answerError = $exception->getMessage();
            } catch (Throwable $exception) {
                return ReviewPolicySnapshot::unavailable($exception->getMessage());
            }
        }

        $policy = is_array($projection['review_policy'] ?? null) ? $projection['review_policy'] : [];

        return new ReviewPolicySnapshot(
            committed: ReviewPolicySnapshot::facts(is_array($policy['committed'] ?? null) ? $policy['committed'] : []),
            workingTree: ReviewPolicySnapshot::facts(is_array($policy['working_tree'] ?? null) ? $policy['working_tree'] : []),
            note: is_string($policy['note'] ?? null) ? $policy['note'] : '',
            questions: $questions,
            proposed: $answerError === null && is_array($policy['proposed'] ?? null) ? ReviewPolicySnapshot::facts($policy['proposed']) : [],
            changes: $answerError === null ? self::reviewChanges($projection['changes'] ?? null) : [],
            prerequisites: $answerError === null ? self::reviewPrerequisites($projection['next_actions'] ?? null) : [],
            answers: $answers,
            answerError: $answerError,
        );
    }

    /**
     * The answer actions to offer for one question: the owner's `allowed_actions`, in its
     * order, limited to the actions this form can submit. An owner without the field
     * (before voku/agent-loop 0.21.14) gets every action, and the owner still refuses
     * an answer it does not accept.
     *
     * @return list<string>
     */
    public static function offeredActions(mixed $allowed): array
    {
        if (!is_array($allowed)) {
            return self::ACTIONS;
        }

        return array_values(array_unique(array_filter(
            $allowed,
            static fn(mixed $action): bool => is_string($action) && in_array($action, self::ACTIONS, true),
        )));
    }

    /**
     * The form value as the type the owner's question declares; anything else is passed
     * as text so the owner, not the UI, decides it is wrong.
     *
     * @return int|string|list<string>
     */
    private static function typed(string $kind, string $value): int|string|array
    {
        $value = trim($value);

        return match ($kind) {
            'integer_range' => preg_match('/^-?\d{1,9}$/', $value) === 1 ? (int) $value : $value,
            'reviewer_sequence', 'reviewer_set' => $kind === 'reviewer_sequence' && $value === 'preset'
                ? $value
                : array_values(array_filter(array_map(trim(...), explode(',', $value)), static fn(string $item): bool => $item !== '')),
            default => $value,
        };
    }

    /**
     * @return list<array{id: string, kind: string, prompt: string, required: bool, facts: list<array{label: string, value: string|list<string>}>, actions: list<string>}>
     */
    private static function reviewQuestions(mixed $questions): array
    {
        $review = [];
        foreach (is_array($questions) ? $questions : [] as $question) {
            if (!is_array($question) || !is_string($question['id'] ?? null) || !str_starts_with($question['id'], self::QUESTION_PREFIX)) {
                continue;
            }
            $review[] = [
                'id' => $question['id'],
                'kind' => is_string($question['kind'] ?? null) ? $question['kind'] : '',
                'prompt' => is_string($question['prompt'] ?? null) ? $question['prompt'] : '',
                'required' => ($question['required'] ?? false) === true,
                'facts' => ReviewPolicySnapshot::facts(array_diff_key($question, array_flip(['order', 'id', 'kind', 'prompt', 'required', 'applies_to', 'allowed_actions']))),
                'actions' => self::offeredActions($question['allowed_actions'] ?? null),
            ];
        }

        return $review;
    }

    /**
     * What the owner needs before it can propose anything, such as answering every
     * question when the working-tree section is invalid.
     *
     * @return list<string>
     */
    private static function reviewPrerequisites(mixed $nextActions): array
    {
        $prerequisites = [];
        foreach (is_array($nextActions) ? $nextActions : [] as $action) {
            if (!is_array($action) || !is_string($action['id'] ?? null) || !is_string($action['prerequisite'] ?? null)) {
                continue;
            }
            if ($action['id'] === 'review' || str_starts_with($action['id'], self::QUESTION_PREFIX)) {
                $prerequisites[] = $action['prerequisite'];
            }
        }

        return $prerequisites;
    }

    /**
     * Each review change carries the whole proposed section, so changes that share one
     * fragment and instruction are shown once, with every question they answer.
     *
     * @return list<array{ids: list<string>, fragment: string, instruction: string, takes_effect: string}>
     */
    private static function reviewChanges(mixed $changes): array
    {
        $review = [];
        foreach (is_array($changes) ? $changes : [] as $change) {
            if (!is_array($change) || !is_string($change['id'] ?? null) || !str_starts_with($change['id'], self::QUESTION_PREFIX)) {
                continue;
            }
            $apply = is_array($change['apply'] ?? null) ? $change['apply'] : [];
            $fragment = ReviewPolicySnapshot::json($apply['fragment'] ?? null);
            $instruction = is_string($apply['instruction'] ?? null) ? $apply['instruction'] : '';
            $takesEffect = is_string($change['takes_effect'] ?? null) ? $change['takes_effect'] : '';
            $key = $fragment . "\0" . $instruction . "\0" . $takesEffect;
            if (isset($review[$key])) {
                $review[$key]['ids'][] = $change['id'];
                continue;
            }
            $review[$key] = ['ids' => [$change['id']], 'fragment' => $fragment, 'instruction' => $instruction, 'takes_effect' => $takesEffect];
        }

        return array_values($review);
    }
}
