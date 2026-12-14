<?php

declare(strict_types=1);

namespace voku\AgentUi\Integration\AgentLearning;

use Closure;
use voku\AgentLearning\LearningNotePromotionReadiness;

/**
 * agent-learning's answer to "could this Finding ever be seen again".
 *
 * The verdict and the blocker vocabulary are the owner's. This model carries
 * them and adds a label per blocker, which is presentation; it never decides
 * whether a Finding is promotable and never suggests promoting one.
 */
final readonly class FindingPromotionSnapshot
{
    /** @param list<string> $blockers owner blocker identifiers, in the owner's order */
    private function __construct(
        public string $findingId,
        public bool $promotable,
        public array $blockers,
        public ?string $patternKey,
    ) {
    }

    public static function fromOwner(LearningNotePromotionReadiness $readiness): self
    {
        return new self(
            $readiness->findingId,
            $readiness->promotable,
            $readiness->blockers,
            $readiness->patternKey,
        );
    }

    /**
     * A human label for one owner blocker.
     *
     * An identifier this build does not know is rendered as itself rather than
     * guessed at, so a newer owner never has its vocabulary silently reworded.
     *
     * @param (Closure(string, string|int...): string)|null $plain the page's plain-text translator
     */
    public static function blockerLabel(string $blocker, ?Closure $plain = null): string
    {
        // A page passes its plain-text translator; without one the label stays English.
        $plain ??= static fn(string $text): string => $text;

        return match ($blocker) {
            LearningNotePromotionReadiness::BLOCKER_MISSING => $plain('the Finding no longer exists'),
            LearningNotePromotionReadiness::BLOCKER_STATUS => $plain('its state is not one a note can come from'),
            LearningNotePromotionReadiness::BLOCKER_CLASSIFICATION => $plain('nobody classified it as one to keep'),
            LearningNotePromotionReadiness::BLOCKER_PATTERN_KEY => $plain('it has no pattern key to file it under'),
            LearningNotePromotionReadiness::BLOCKER_VALIDATION_CASE => $plain('it has no validation case saying when it applies'),
            LearningNotePromotionReadiness::BLOCKER_VALIDATED_CONCLUSION => $plain('it records no validated conclusion'),
            default => $blocker,
        };
    }
}
