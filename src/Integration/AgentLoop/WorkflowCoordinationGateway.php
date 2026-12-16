<?php

declare(strict_types=1);

namespace voku\AgentUi\Integration\AgentLoop;

use Closure;
use DateTimeImmutable;
use UnexpectedValueException;
use voku\AgentLoop\Workflow\WorkflowCoordinationProjector;

/**
 * Reads agent-loop's read-only coordination view (`workflow status --all`) through its typed owner
 * class and maps it into immutable snapshots. The projector isolates a task it cannot project in
 * its `unknown` group, so a single broken task never hides the others; an unsupported schema is
 * refused here rather than rendered on a guess. The owner keys tasks by id, so PHP hands an
 * all-digit id over as an int; it is kept, as its string form.
 *
 * @phpstan-import-type CoordinationEntry from CoordinationSnapshot
 */
final readonly class WorkflowCoordinationGateway
{
    public const string SUPPORTED_SCHEMA = '1.0';

    /** @var Closure(DateTimeImmutable): array<mixed> */
    private Closure $project;

    /** @param (Closure(DateTimeImmutable): array<mixed>)|null $project the owner projection; defaults to agent-loop's projector */
    public function __construct(string $projectRoot, ?Closure $project = null)
    {
        $this->project = $project ?? static fn(DateTimeImmutable $now): array => (new WorkflowCoordinationProjector($projectRoot))->project($now);
    }

    public function coordination(DateTimeImmutable $now): CoordinationSnapshot
    {
        return self::fromOwnerArray(($this->project)($now));
    }

    /** @param array<mixed> $view */
    public static function fromOwnerArray(array $view): CoordinationSnapshot
    {
        $schema = $view['schema_version'] ?? null;
        if ($schema !== self::SUPPORTED_SCHEMA) {
            throw new UnexpectedValueException(sprintf(
                'agent-loop coordination view schema %s is not supported; agent-ui reads schema %s.',
                is_string($schema) ? $schema : 'missing',
                self::SUPPORTED_SCHEMA,
            ));
        }

        $counts = [];
        foreach (self::map($view['counts'] ?? null) as $group => $count) {
            if (is_string($group) && is_int($count)) {
                $counts[$group] = $count;
            }
        }
        $groups = [];
        foreach (self::map($view['groups'] ?? null) as $group => $entries) {
            if (!is_string($group)) {
                continue;
            }
            $groups[$group] = [];
            foreach (self::list($entries) as $entry) {
                $taskId = is_array($entry) ? ($entry['task_id'] ?? null) : null;
                if (is_int($taskId)) {
                    $taskId = (string) $taskId;
                }
                if (is_array($entry) && is_string($taskId)) {
                    $groups[$group][] = self::entry($taskId, $entry);
                }
            }
        }
        $unreadable = [];
        foreach (self::list($view['unreadable_sources'] ?? null) as $source) {
            if (is_array($source) && is_string($source['source'] ?? null) && is_string($source['error'] ?? null)) {
                $unreadable[] = ['source' => $source['source'], 'error' => $source['error']];
            }
        }

        return new CoordinationSnapshot(
            observedAt: self::string($view['observed_at'] ?? null) ?? '',
            hostRuntime: self::string($view['host_runtime'] ?? null) ?? 'unknown',
            note: self::string($view['note'] ?? null) ?? '',
            counts: $counts,
            groups: $groups,
            unreadableSources: $unreadable,
            workspaceAttribution: self::string($view['workspace_attribution'] ?? null) ?? 'unknown',
        );
    }

    /**
     * @param array<mixed> $entry
     * @return CoordinationEntry
     */
    private static function entry(string $taskId, array $entry): array
    {
        $board = $entry['board'] ?? null;
        $claim = $entry['claim'] ?? null;
        $sessions = [];
        foreach (self::list($entry['sessions'] ?? null) as $session) {
            if (is_array($session) && is_string($session['session_id'] ?? null) && is_string($session['status'] ?? null)) {
                $sessions[] = [
                    'session_id' => $session['session_id'],
                    'status' => $session['status'],
                    'claimed_by' => self::string($session['claimed_by'] ?? null),
                ];
            }
        }
        $blockers = self::findings($entry['blockers'] ?? null);
        $decision = $entry['human_decision'] ?? null;
        $card = is_array($decision) ? ($decision['card'] ?? null) : null;

        return [
            'task_id' => $taskId,
            'run_id' => self::string($entry['run_id'] ?? null),
            'contract_revision' => is_int($entry['contract_revision'] ?? null) ? $entry['contract_revision'] : null,
            'board' => is_array($board) && is_string($board['card_id'] ?? null) && is_string($board['lane'] ?? null)
                ? ['card_id' => $board['card_id'], 'lane' => $board['lane']]
                : null,
            'claim' => is_array($claim) && is_string($claim['actor'] ?? null) && is_bool($claim['expired'] ?? null)
                ? ['actor' => $claim['actor'], 'expires_at' => self::string($claim['expires_at'] ?? null), 'expired' => $claim['expired']]
                : null,
            'sessions' => $sessions,
            'state' => self::string($entry['state'] ?? null),
            'next_action_kind' => self::string($entry['next_action_kind'] ?? null),
            'next_action' => self::string($entry['next_action'] ?? null),
            'next_action_invocation' => self::invocation($entry['next_action_invocation'] ?? null),
            'blockers' => $blockers,
            'disagreements' => self::findings($entry['disagreements'] ?? null),
            'decision_title' => is_array($card) ? self::string($card['title'] ?? null) : null,
            // The whole card, parsed as the task page parses it: a shape this UI does not understand yields none.
            'decision_card' => is_array($card) ? DecisionCardSnapshot::fromOwnerArray($card, $decision['brief'] ?? null) : null,
            'error' => self::string($entry['error'] ?? null),
        ];
    }

    /**
     * The owner's findings (blockers or disagreements) that carry a code, an owner and a message; others are dropped.
     *
     * @return list<array{code: string, owner: string, message: string}>
     */
    private static function findings(mixed $value): array
    {
        $findings = [];
        foreach (self::list($value) as $finding) {
            if (is_array($finding) && is_string($finding['code'] ?? null) && is_string($finding['owner'] ?? null) && is_string($finding['message'] ?? null)) {
                $findings[] = ['code' => $finding['code'], 'owner' => $finding['owner'], 'message' => $finding['message']];
            }
        }

        return $findings;
    }

    /**
     * The owner's structured next action: the executable and its arguments as separate tokens, and whether
     * agent-loop marks it as a template. Any other shape is no invocation; the next_action text still shows.
     *
     * @return array{executable: string, arguments: list<string>, template: bool}|null
     */
    private static function invocation(mixed $value): ?array
    {
        if (!is_array($value) || !is_string($value['executable'] ?? null) || !is_bool($value['template'] ?? null)) {
            return null;
        }
        $arguments = $value['arguments'] ?? null;
        if (!is_array($arguments) || !array_is_list($arguments)) {
            return null;
        }
        foreach ($arguments as $argument) {
            if (!is_string($argument)) {
                return null;
            }
        }

        /** @var list<string> $arguments */
        return ['executable' => $value['executable'], 'arguments' => $arguments, 'template' => $value['template']];
    }

    private static function string(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    /** @return array<mixed> */
    private static function map(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    /** @return list<mixed> */
    private static function list(mixed $value): array
    {
        return is_array($value) ? array_values($value) : [];
    }
}
