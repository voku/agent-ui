<?php

declare(strict_types=1);

namespace voku\AgentUi\Integration\AgentLoop;

use Closure;

final readonly class ValidationAuditSnapshot
{
    public function __construct(
        public string $command,
        public int $contractRevision,
        public string $status,
        public ?int $exitCode,
        public ?int $durationMs,
        public ?string $executedAt,
        public string $source,
        /** The owner reports that finish reused an earlier pipeline pass instead of executing the command. */
        public bool $reused = false,
        public ?string $note = null,
    ) {
    }

    /**
     * What the audit shows in the "Executed" column, as plain text. A reused pass was not executed when it was
     * recorded: its time is the recording time, so it is never presented as an execution.
     *
     * @param (Closure(string, string|int...): string)|null $plain the page's plain-text translator; English without one
     */
    public function executedLabel(?Closure $plain = null): string
    {
        $plain ??= static fn(string $text, string|int ...$arguments): string => vsprintf($text, $arguments);
        if ($this->executedAt === null) {
            return $plain('not executed');
        }

        return $this->reused ? $plain('reused, not executed · recorded %s', $this->executedAt) : $this->executedAt;
    }
}
