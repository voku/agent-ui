<?php

declare(strict_types=1);

namespace voku\AgentUi\Integration\AgentLoop;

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
     * What the audit shows in the "Executed" column. A reused pass was not executed when it was recorded: its time
     * is the recording time, so it is never presented as an execution.
     */
    public function executedLabel(): string
    {
        if ($this->executedAt === null) {
            return 'not executed';
        }

        return $this->reused ? 'reused, not executed · recorded ' . $this->executedAt : $this->executedAt;
    }
}
