<?php

declare(strict_types=1);

namespace voku\AgentUi\Runtime;

/** Local observation of a task's terminal cockpit transport; never workflow state. */
final readonly class TerminalCockpitStatus
{
    public const string DISABLED = 'disabled';
    public const string UNAVAILABLE = 'unavailable';
    public const string STOPPED = 'stopped';
    public const string STARTING = 'starting';
    public const string RUNNING = 'running';
    public const string STALE = 'stale';

    /** @param list<string> $missingTools */
    public function __construct(
        public string $state,
        public ?string $accessUrl = null,
        public array $missingTools = [],
        public ?string $detail = null,
    ) {
    }
}
