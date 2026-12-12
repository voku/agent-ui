<?php

declare(strict_types=1);

namespace voku\AgentUi\Integration\AgentLoop;

use Throwable;
use voku\AgentLoop\Workflow\Explanation\DecisionExplanationSurface;

/**
 * The agent-written explanation agent-loop saved for a task (agent-loop 0.21.17,
 * `workflow explain --from <file> --save`), as the decision page announces it.
 *
 * Only the owner decides whether the explanation still matches the decision
 * pending now: `status` is the owner's binding status (`current`, `stale` or
 * `unbound`) and `reason` its sentence. `unreadable` means the owner refused
 * the saved document; `error` then carries its message. The page itself is
 * rendered by agent-loop and served sandboxed; it is a reading aid, never
 * decision authority.
 */
final readonly class DecisionExplanationSnapshot
{
    public const string UNREADABLE = 'unreadable';

    private function __construct(
        public string $status,
        public ?string $title,
        public ?string $reason,
        public ?string $error,
        public ?string $digest = null,
    ) {
    }

    /** Null when agent-loop has no saved explanation for the task. */
    public static function forTask(string $projectRoot, string $taskId): ?self
    {
        try {
            $surface = DecisionExplanationSurface::forTask($projectRoot, $taskId);
        } catch (Throwable $exception) {
            return new self(self::UNREADABLE, null, null, $exception->getMessage());
        }
        if ($surface === null) {
            return null;
        }

        return new self($surface->binding->status, $surface->explanation->title, $surface->binding->reason, null, $surface->explanation->digest());
    }

    /** @return list<string> */
    private static function versionArguments(string $root, string $taskId, string $digest): array
    {
        return [$root, $taskId, $digest];
    }

    /** The owner's complete offline page, or null when none is saved or the owner cannot render it. */
    public static function html(string $projectRoot, string $taskId, ?string $digest = null): ?string
    {
        try {
            if ($digest === null) {
                return DecisionExplanationSurface::forTask($projectRoot, $taskId)?->html();
            }
            // Older Loop installations can only serve the current document. Never substitute it.
            $load = DecisionExplanationSurface::forTask(...);
            $surface = $load(...self::versionArguments($projectRoot, $taskId, $digest));
            if ($surface?->explanation->digest() !== $digest) {
                return null;
            }

            return $surface->html();
        } catch (Throwable) {
            return null;
        }
    }
}
