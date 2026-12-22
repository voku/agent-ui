<?php

declare(strict_types=1);

namespace voku\AgentUi\Integration\AgentLoop;

use Throwable;
use voku\AgentLoop\Run\RunManifest;
use voku\AgentLoop\Workflow\WorkflowHumanDecisionProjector;

/**
 * agent-loop's typed decision card for the one decision_required gate a task waits on.
 *
 * The card is Loop's presentation of the decision subject: what is being
 * decided, why now, what may change, what proof exists and which choices exist.
 * agent-ui shows it verbatim before any decision form so a human reads the
 * owner's statement, not a UI paraphrase. The owner's decision-first facts
 * (question, goal, blocked) lead, followed by the choices; the rest of the card
 * follows as details, as in Loop's own text output. It is never authority: the typed
 * decision forms still revalidate everything through agent-loop.
 *
 * Parsing is deliberately strict. A schema major version or a field shape this
 * UI does not understand yields no card at all instead of a partial one that
 * could misstate the decision. The one exception is the owner-defined subject
 * map: scalar facts are shown, a null fact is shown as "none", the declared
 * `surfaces` list is shown as a list, the `review_budget` map is shown as its
 * own block (and dropped alone when unreadable), and other nested structures (such as
 * blockers, which Loop restates as `why_now` lines) are left to the owner views
 * that present them.
 *
 * A Contract approval's nested subject blocks (`developer_interview`,
 * `focused_test_paths`, `validation_guidance`, `validation_policy`) are read
 * the same way: each is shown as its own block, and one this UI cannot read is
 * named as unreadable instead of being dropped silently.
 *
 * The owner's `proposed_outcomes` (the declared behavior anchors, the acceptance
 * criteria and, after a revision, the previous Contract declaration with the
 * self-asserted attribution text) are read as their own block. A human must
 * see them next to the approval command, so a block this UI cannot read is not
 * dropped silently: the card keeps a marker and the page says so.
 */
final readonly class DecisionCardSnapshot
{
    /**
     * @param list<array{label: string, value: string}> $subject
     * @param list<string> $whyNowChanges
     * @param list<string> $mayChange
     * @param list<string> $outOfScope
     * @param list<string> $plannedValidation
     * @param list<array{id: string, label: string, effect: string, command: ?string}> $choices
     * @param list<string> $unknown
     * @param list<string> $surfaces the owner's subject.surfaces, verbatim; empty when it sends none
     * @param ?array{attention_every_changes_required: ?int, source: string, allowed_min: ?int, allowed_max: ?int, applies_to_profiles: list<string>, reviewers: ?list<string>, reviewers_source: string, reviewers_apply_to_profiles: list<string>, required_reviewers: ?list<string>, required_reviewers_source: string, required_reviewers_apply_to_profiles: list<string>, available_reviewers: list<string>, error: ?string} $reviewBudget
     *        the owner's subject.review_budget; null when it sends none or a shape this UI does not understand
     * @param ?string $question the decision in one line (agent-loop#1185); null when the owner sends none
     * @param ?string $goal the Contract goal; null without a Contract
     * @param ?string $blocked what waits on the answer; null when the owner sends none
     * @param ?array{state: string, behavior_anchors: list<string>, acceptance_criteria: list<string>, previous: ?array{revision: int, recorded_as_approved: bool, behavior_anchors: list<string>, acceptance_criteria: list<string>}, criteria_unchanged_since_previous_revision: ?bool, attributions: list<array{revision: int, source: string, value: string, status: string}>, owner_note_review: ?array{state: string, conflict_detection: string, guidance: string}} $proposedOutcomes
     *        the owner's proposed_outcomes with subject.owner_attributions; null when it sends none or a shape this UI does not understand
     * @param bool $proposedOutcomesUnreadable the owner sent proposed_outcomes this UI could not read
     * @param ?array{unreadable: ?string, round_waiver: ?array{reason: string, by: string, recorded_by: ?string}, questions: list<array{id: string, question: string, why: ?string, evidence: list<string>, asked_by: string, asked_by_role: string, status: string, answer: ?array{text: string, by: string, evidence: list<string>, authority: ?string, recorded_by: ?string}, waiver: ?array{reason: string, by: string, recorded_by: ?string}}>} $developerInterview
     * @param ?array{base_commit: ?string, patterns: list<string>, warnings: list<string>, summary: string} $focusedTestPaths
     * @param ?array{prepare: list<string>, checks: list<string>, warnings: list<string>, findings: list<array{code: string, entry: ?int, command: string, executable: ?string}>} $validationGuidance
     * @param ?array{pre_review: list<string>, acceptance: list<string>} $validationPolicy
     * @param list<string> $remoteAcceptance
     * @param list<string> $unreadableSubjectBlocks subject keys the owner sent in a shape this UI does not read
     */
    public function __construct(
        public string $type,
        public string $language,
        public string $requestedLanguage,
        public string $title,
        public string $authorizes,
        public array $subject,
        public string $whyNowKind,
        public string $whyNowSummary,
        public array $whyNowChanges,
        public array $mayChange,
        public array $outOfScope,
        public string $validationState,
        public ?string $validationDetail,
        public array $plannedValidation,
        public string $reviewState,
        public ?string $reviewDetail,
        public array $choices,
        public array $unknown,
        public array $surfaces = [],
        public ?array $reviewBudget = null,
        public ?string $question = null,
        public ?string $goal = null,
        public ?string $blocked = null,
        public ?array $proposedOutcomes = null,
        public bool $proposedOutcomesUnreadable = false,
        public ?array $developerInterview = null,
        public ?array $focusedTestPaths = null,
        public ?array $validationGuidance = null,
        public ?array $validationPolicy = null,
        public array $unreadableSubjectBlocks = [],
        public array $remoteAcceptance = [],
        public ?DecisionBriefSnapshot $brief = null,
    ) {
    }

    /** False as well when the owner names no Contract revision for this decision. */
    public function isAboutAnotherRevision(int $revision): bool
    {
        $named = array_column($this->subject, 'value', 'label')['contract_revision'] ?? 'none';

        return $named !== 'none' && $named !== (string) $revision;
    }

    /**
     * The card for the gate this manifest waits on, through Loop's own entry point.
     *
     * `projectManifest()` evaluates the run policy and passes its blockers, so
     * the card matches the one the CLI prints. A non-decision next action, a
     * card Loop could not build, or an owner failure yields null: the card is
     * presentation, and its absence must never hide the gate itself.
     */
    public static function fromManifest(string $projectRoot, RunManifest $manifest): ?self
    {
        try {
            $decision = (new WorkflowHumanDecisionProjector($projectRoot))->projectManifest($manifest);
        } catch (Throwable) {
            return null;
        }
        $card = $decision['card'] ?? null;

        return is_array($card) ? self::fromOwnerArray($card, $decision['brief'] ?? null) : null;
    }

    /** @param array<mixed> $card */
    public static function fromOwnerArray(array $card, mixed $brief = null): ?self
    {
        $schema = $card['schema_version'] ?? null;
        if (!is_string($schema) || !str_starts_with($schema, '1.')) {
            return null;
        }
        $type = $card['type'] ?? null;
        $language = $card['language'] ?? null;
        $requestedLanguage = $card['requested_language'] ?? null;
        $title = $card['title'] ?? null;
        $authorizes = $card['authorizes'] ?? null;
        $whyNow = $card['why_now'] ?? null;
        $proof = $card['proof'] ?? null;
        $choicesRaw = $card['choices'] ?? null;
        $subjectRaw = $card['subject'] ?? null;
        if (
            !is_string($type) || !is_string($title) || !is_string($authorizes)
            || !is_string($language) || !is_string($requestedLanguage)
            || !is_array($whyNow) || !is_array($proof) || !is_array($choicesRaw) || !is_array($subjectRaw)
        ) {
            return null;
        }

        $whyKind = $whyNow['kind'] ?? null;
        $whySummary = $whyNow['summary'] ?? null;
        $whyChanges = self::strings($whyNow['changes'] ?? []);
        $mayChange = self::strings($card['may_change'] ?? []);
        $outOfScope = self::strings($card['out_of_scope'] ?? []);
        $unknown = self::strings($card['unknown'] ?? []);
        $validation = $proof['validation'] ?? null;
        $review = $proof['review'] ?? null;
        if (
            !is_string($whyKind) || !is_string($whySummary) || $whyChanges === null
            || $mayChange === null || $outOfScope === null || $unknown === null
            || !is_array($validation) || !is_array($review)
            || !is_string($validation['state'] ?? null) || !is_string($review['state'] ?? null)
        ) {
            return null;
        }
        // Decision-first owner facts (agent-loop#1185). Absent means an owner that does not send
        // them; a present value of another type is a shape this UI does not understand.
        $question = self::optionalString($card['question'] ?? null);
        $goal = self::optionalString($card['goal'] ?? null);
        $blocked = self::optionalString($card['blocked'] ?? null);
        if ($question === false || $goal === false || $blocked === false) {
            return null;
        }
        $planned = self::strings($validation['planned'] ?? []);
        $validationDetail = self::optionalString($validation['detail'] ?? null);
        $reviewDetail = self::optionalString($review['detail'] ?? null);
        if ($planned === null || $validationDetail === false || $reviewDetail === false) {
            return null;
        }

        $choices = [];
        foreach ($choicesRaw as $choice) {
            if (!is_array($choice)) {
                return null;
            }
            $command = self::optionalString($choice['command'] ?? null);
            if (
                !is_string($choice['id'] ?? null) || !is_string($choice['label'] ?? null)
                || !is_string($choice['effect'] ?? null) || $command === false
            ) {
                return null;
            }
            $choices[] = [
                'id' => $choice['id'],
                'label' => $choice['label'],
                'effect' => $choice['effect'],
                'command' => $command,
            ];
        }

        // Declared surfaces are a list the owner names; absent means none were declared.
        $surfaces = array_key_exists('surfaces', $subjectRaw) ? self::strings($subjectRaw['surfaces']) : [];
        if ($surfaces === null) {
            return null;
        }

        // The review policy the plan will freeze (agent-loop#1511). Unlike the rest of the
        // card it is optional: an absent or unreadable one drops only this block.
        $reviewBudget = self::reviewBudget($subjectRaw['review_budget'] ?? null);

        // A Contract approval's nested subject blocks; each one the owner sent is read or named unreadable.
        $unreadableSubjectBlocks = [];
        $developerInterview = null;
        $focusedTestPaths = null;
        $validationGuidance = null;
        $validationPolicy = null;
        foreach (['developer_interview', 'focused_test_paths', 'validation_guidance', 'validation_policy'] as $key) {
            if (!array_key_exists($key, $subjectRaw) || $subjectRaw[$key] === null) {
                continue;
            }
            $block = match ($key) {
                'developer_interview' => $developerInterview = self::developerInterview($subjectRaw[$key]),
                'focused_test_paths' => $focusedTestPaths = self::focusedTestPaths($subjectRaw[$key]),
                'validation_guidance' => $validationGuidance = self::validationGuidance($subjectRaw[$key]),
                'validation_policy' => $validationPolicy = self::validationPolicy($subjectRaw[$key]),
            };
            if ($block === null) {
                $unreadableSubjectBlocks[] = $key;
            }
        }

        // What approval would declare as the intended outcome (agent-loop proposed_outcomes).
        $proposedOutcomes = null;
        $proposedOutcomesUnreadable = false;
        if (array_key_exists('proposed_outcomes', $card) && $card['proposed_outcomes'] !== null) {
            $proposedOutcomes = self::proposedOutcomes($card['proposed_outcomes'], $subjectRaw['owner_attributions'] ?? []);
            $proposedOutcomesUnreadable = $proposedOutcomes === null;
        }

        // Loop 0.21.35 nested this declaration under the validation policy.
        $policy = $subjectRaw['validation_policy'] ?? null;
        $remote = $subjectRaw['remote_acceptance'] ?? (is_array($policy) ? $policy['remote_acceptance'] ?? null : null);
        $coverage = [];
        if ($remote !== null) {
            try {
                $commands = is_array($remote) && is_array($remote['covers'] ?? null) ? array_map(strval(...), array_keys($remote['covers'])) : [];
                $declaration = \voku\AgentLoop\Execution\ExecutionPlan::remoteAcceptance($remote, $validationPolicy['acceptance'] ?? $commands);
                $coverage[] = $declaration['workflow'] . ' · ' . implode(', ', $declaration['events']);
                foreach ($declaration['covers'] as $command => $jobs) {
                    foreach ($jobs as $job => $steps) {
                        $coverage[] = $command . ' → ' . $job . ' → ' . implode(', ', $steps);
                    }
                }
            } catch (\InvalidArgumentException) {
                $unreadableSubjectBlocks[] = 'remote_acceptance';
            }
        }

        // The subject is an owner-defined map; only scalar facts are shown, in
        // owner order, and the key is shown as the owner wrote it.
        $subject = [];
        foreach ($subjectRaw as $key => $value) {
            if (!is_string($key) || !($value === null || is_scalar($value))) {
                continue;
            }
            $subject[] = ['label' => $key, 'value' => match (true) {
                $value === null => 'none',
                is_bool($value) => $value ? 'true' : 'false',
                default => (string) $value,
            }];
        }

        return new self(
            type: $type,
            language: $language,
            requestedLanguage: $requestedLanguage,
            title: $title,
            authorizes: $authorizes,
            subject: $subject,
            whyNowKind: $whyKind,
            whyNowSummary: $whySummary,
            whyNowChanges: $whyChanges,
            mayChange: $mayChange,
            outOfScope: $outOfScope,
            validationState: $validation['state'],
            validationDetail: $validationDetail,
            plannedValidation: $planned,
            reviewState: $review['state'],
            reviewDetail: $reviewDetail,
            choices: $choices,
            unknown: $unknown,
            surfaces: $surfaces,
            reviewBudget: $reviewBudget,
            question: $question,
            goal: $goal,
            blocked: $blocked,
            proposedOutcomes: $proposedOutcomes,
            proposedOutcomesUnreadable: $proposedOutcomesUnreadable,
            developerInterview: $developerInterview,
            focusedTestPaths: $focusedTestPaths,
            validationGuidance: $validationGuidance,
            remoteAcceptance: $coverage,
            brief: DecisionBriefSnapshot::read($brief, $language, $choices),
            validationPolicy: $validationPolicy,
            unreadableSubjectBlocks: $unreadableSubjectBlocks,
        );
    }

    /** @return ?array{unreadable: ?string, round_waiver: ?array{reason: string, by: string, recorded_by: ?string}, questions: list<array{id: string, question: string, why: ?string, evidence: list<string>, asked_by: string, asked_by_role: string, status: string, answer: ?array{text: string, by: string, evidence: list<string>, authority: ?string, recorded_by: ?string}, waiver: ?array{reason: string, by: string, recorded_by: ?string}}>} */
    private static function developerInterview(mixed $raw): ?array
    {
        if (!is_array($raw) || !is_array($raw['questions'] ?? null) || !array_is_list($raw['questions'])) {
            return null;
        }
        $unreadable = self::optionalString($raw['unreadable'] ?? null);
        $roundWaiver = ($raw['round_waiver'] ?? null) === null ? null : self::interviewDecision($raw['round_waiver'], 'reason');
        if ($unreadable === false || (($raw['round_waiver'] ?? null) !== null && $roundWaiver === null)) {
            return null;
        }
        $questions = [];
        foreach ($raw['questions'] as $question) {
            if (!is_array($question)) {
                return null;
            }
            $why = self::optionalString($question['why'] ?? null);
            $evidence = self::strings($question['evidence'] ?? []);
            $answerRaw = $question['answer'] ?? null;
            $waiverRaw = $question['waiver'] ?? null;
            $answer = null;
            if ($answerRaw !== null) {
                $decision = self::interviewDecision($answerRaw, 'text');
                $answerEvidence = is_array($answerRaw) ? self::strings($answerRaw['evidence'] ?? []) : null;
                $authority = is_array($answerRaw) ? self::optionalString($answerRaw['authority'] ?? null) : false;
                if ($decision === null || $answerEvidence === null || $authority === false) {
                    return null;
                }
                $answer = ['text' => $decision['text'], 'by' => $decision['by'], 'evidence' => $answerEvidence, 'authority' => $authority, 'recorded_by' => $decision['recorded_by']];
            }
            $waiver = $waiverRaw === null ? null : self::interviewDecision($waiverRaw, 'reason');
            if (
                !is_string($question['id'] ?? null) || !is_string($question['question'] ?? null)
                || !is_string($question['asked_by'] ?? null) || !is_string($question['asked_by_role'] ?? null)
                || !is_string($question['status'] ?? null) || $why === false || $evidence === null
                || ($waiverRaw !== null && $waiver === null)
            ) {
                return null;
            }
            $questions[] = [
                'id' => $question['id'],
                'question' => $question['question'],
                'why' => $why,
                'evidence' => $evidence,
                'asked_by' => $question['asked_by'],
                'asked_by_role' => $question['asked_by_role'],
                'status' => $question['status'],
                'answer' => $answer,
                'waiver' => $waiver === null ? null : ['reason' => $waiver['reason'], 'by' => $waiver['by'], 'recorded_by' => $waiver['recorded_by']],
            ];
        }

        return [
            'unreadable' => $unreadable,
            'round_waiver' => $roundWaiver === null ? null : ['reason' => $roundWaiver['reason'], 'by' => $roundWaiver['by'], 'recorded_by' => $roundWaiver['recorded_by']],
            'questions' => $questions,
        ];
    }

    /**
     * An answer, a waiver or a round waiver: its text under $textKey, who gave it and who recorded it.
     *
     * @return ?array{text: string, reason: string, by: string, recorded_by: ?string}
     */
    private static function interviewDecision(mixed $raw, string $textKey): ?array
    {
        if (!is_array($raw)) {
            return null;
        }
        $text = $raw[$textKey] ?? null;
        $by = $raw['by'] ?? null;
        $recordedBy = self::optionalString($raw['recorded_by'] ?? null);
        if (!is_string($text) || !is_string($by) || $recordedBy === false) {
            return null;
        }

        return ['text' => $text, 'reason' => $text, 'by' => $by, 'recorded_by' => $recordedBy];
    }

    /** @return ?array{base_commit: ?string, patterns: list<string>, warnings: list<string>, summary: string} */
    private static function focusedTestPaths(mixed $raw): ?array
    {
        if (!is_array($raw)) {
            return null;
        }
        $base = self::optionalString($raw['base_commit'] ?? null);
        $patterns = self::strings($raw['patterns'] ?? null);
        $warnings = self::strings($raw['warnings'] ?? []);
        $summary = $raw['summary'] ?? null;
        if ($base === false || $patterns === null || $warnings === null || !is_string($summary)) {
            return null;
        }

        return ['base_commit' => $base, 'patterns' => $patterns, 'warnings' => $warnings, 'summary' => $summary];
    }

    /** @return ?array{prepare: list<string>, checks: list<string>, warnings: list<string>, findings: list<array{code: string, entry: ?int, command: string, executable: ?string}>} */
    private static function validationGuidance(mixed $raw): ?array
    {
        if (!is_array($raw) || !is_array($raw['findings'] ?? []) || !array_is_list($raw['findings'] ?? [])) {
            return null;
        }
        $prepare = self::strings($raw['prepare'] ?? []);
        $checks = self::strings($raw['checks'] ?? []);
        $warnings = self::strings($raw['warnings'] ?? []);
        if ($prepare === null || $checks === null || $warnings === null) {
            return null;
        }
        $findings = [];
        foreach ($raw['findings'] ?? [] as $finding) {
            if (!is_array($finding)) {
                return null;
            }
            $entry = $finding['entry'] ?? null;
            $executable = self::optionalString($finding['executable'] ?? null);
            if (!is_string($finding['code'] ?? null) || !is_string($finding['command'] ?? null) || !($entry === null || is_int($entry)) || $executable === false) {
                return null;
            }
            $findings[] = ['code' => $finding['code'], 'entry' => $entry, 'command' => $finding['command'], 'executable' => $executable];
        }

        return ['prepare' => $prepare, 'checks' => $checks, 'warnings' => $warnings, 'findings' => $findings];
    }

    /** @return ?array{pre_review: list<string>, acceptance: list<string>} */
    private static function validationPolicy(mixed $raw): ?array
    {
        if (!is_array($raw)) {
            return null;
        }
        $preReview = self::strings($raw['pre_review'] ?? null);
        $acceptance = self::strings($raw['acceptance'] ?? null);

        return $preReview === null || $acceptance === null ? null : ['pre_review' => $preReview, 'acceptance' => $acceptance];
    }

    /**
     * @return ?array{state: string, behavior_anchors: list<string>, acceptance_criteria: list<string>, previous: ?array{revision: int, recorded_as_approved: bool, behavior_anchors: list<string>, acceptance_criteria: list<string>}, criteria_unchanged_since_previous_revision: ?bool, attributions: list<array{revision: int, source: string, value: string, status: string}>, owner_note_review: ?array{state: string, conflict_detection: string, guidance: string}}
     */
    private static function proposedOutcomes(mixed $raw, mixed $attributionsRaw): ?array
    {
        if (!is_array($raw)) {
            return null;
        }
        $state = $raw['state'] ?? null;
        $anchors = self::strings($raw['behavior_anchors'] ?? null);
        $criteria = self::strings($raw['acceptance_criteria'] ?? null);
        $unchanged = $raw['criteria_unchanged_since_previous_revision'] ?? null;
        if (!is_string($state) || $anchors === null || $criteria === null || !($unchanged === null || is_bool($unchanged))) {
            return null;
        }

        $previous = null;
        $previousRaw = $raw['previous_contract_declaration'] ?? null;
        if ($previousRaw !== null) {
            if (!is_array($previousRaw)) {
                return null;
            }
            $previousAnchors = self::strings($previousRaw['behavior_anchors'] ?? null);
            $previousCriteria = self::strings($previousRaw['acceptance_criteria'] ?? null);
            $revision = $previousRaw['revision'] ?? null;
            $approved = $previousRaw['recorded_as_approved'] ?? null;
            if (!is_int($revision) || !is_bool($approved) || $previousAnchors === null || $previousCriteria === null) {
                return null;
            }
            $previous = [
                'revision' => $revision,
                'recorded_as_approved' => $approved,
                'behavior_anchors' => $previousAnchors,
                'acceptance_criteria' => $previousCriteria,
            ];
        }

        $review = null;
        $reviewRaw = $raw['owner_note_review'] ?? null;
        if ($reviewRaw !== null) {
            if (
                !is_array($reviewRaw) || !is_string($reviewRaw['state'] ?? null)
                || !is_string($reviewRaw['conflict_detection'] ?? null) || !is_string($reviewRaw['guidance'] ?? null)
            ) {
                return null;
            }
            $review = [
                'state' => $reviewRaw['state'],
                'conflict_detection' => $reviewRaw['conflict_detection'],
                'guidance' => $reviewRaw['guidance'],
            ];
        }

        // The attribution text the owner note review compares; Loop sends it in the subject.
        if (!is_array($attributionsRaw) || !array_is_list($attributionsRaw)) {
            return null;
        }
        $attributions = [];
        foreach ($attributionsRaw as $attribution) {
            if (
                !is_array($attribution) || !is_int($attribution['revision'] ?? null) || !is_string($attribution['source'] ?? null)
                || !is_string($attribution['value'] ?? null) || !is_string($attribution['status'] ?? null)
            ) {
                return null;
            }
            $attributions[] = [
                'revision' => $attribution['revision'],
                'source' => $attribution['source'],
                'value' => $attribution['value'],
                'status' => $attribution['status'],
            ];
        }

        return [
            'state' => $state,
            'behavior_anchors' => $anchors,
            'acceptance_criteria' => $criteria,
            'previous' => $previous,
            'criteria_unchanged_since_previous_revision' => $unchanged,
            'attributions' => $attributions,
            'owner_note_review' => $review,
        ];
    }

    /**
     * @return ?array{attention_every_changes_required: ?int, source: string, allowed_min: ?int, allowed_max: ?int, applies_to_profiles: list<string>, reviewers: ?list<string>, reviewers_source: string, reviewers_apply_to_profiles: list<string>, required_reviewers: ?list<string>, required_reviewers_source: string, required_reviewers_apply_to_profiles: list<string>, available_reviewers: list<string>, error: ?string}
     */
    private static function reviewBudget(mixed $raw): ?array
    {
        if (!is_array($raw)) {
            return null;
        }
        $every = $raw['attention_every_changes_required'] ?? null;
        $allowed = $raw['allowed'] ?? null;
        $min = is_array($allowed) ? ($allowed['min'] ?? null) : null;
        $max = is_array($allowed) ? ($allowed['max'] ?? null) : null;
        $source = $raw['source'] ?? null;
        $reviewersSource = $raw['reviewers_source'] ?? null;
        $requiredSource = $raw['required_reviewers_source'] ?? null;
        $error = self::optionalString($raw['error'] ?? null);
        $profiles = self::strings($raw['applies_to_profiles'] ?? []);
        $available = self::strings($raw['available_reviewers'] ?? []);
        $reviewersProfiles = self::strings($raw['reviewers_apply_to_profiles'] ?? []);
        $requiredProfiles = self::strings($raw['required_reviewers_apply_to_profiles'] ?? []);
        $reviewers = ($raw['reviewers'] ?? null) === null ? null : self::strings($raw['reviewers']);
        $required = ($raw['required_reviewers'] ?? null) === null ? null : self::strings($raw['required_reviewers']);
        if (
            !($every === null || is_int($every)) || !($min === null || is_int($min)) || !($max === null || is_int($max))
            || !is_string($source) || !is_string($reviewersSource) || !is_string($requiredSource) || $error === false
            || $profiles === null || $available === null || $reviewersProfiles === null || $requiredProfiles === null
            || (($raw['reviewers'] ?? null) !== null && $reviewers === null)
            || (($raw['required_reviewers'] ?? null) !== null && $required === null)
        ) {
            return null;
        }

        return [
            'attention_every_changes_required' => $every,
            'source' => $source,
            'allowed_min' => $min,
            'allowed_max' => $max,
            'applies_to_profiles' => $profiles,
            'reviewers' => $reviewers,
            'reviewers_source' => $reviewersSource,
            'reviewers_apply_to_profiles' => $reviewersProfiles,
            'required_reviewers' => $required,
            'required_reviewers_source' => $requiredSource,
            'required_reviewers_apply_to_profiles' => $requiredProfiles,
            'available_reviewers' => $available,
            'error' => $error,
        ];
    }

    /** @return list<string>|null */
    private static function strings(mixed $value): ?array
    {
        if (!is_array($value) || !array_is_list($value)) {
            return null;
        }
        foreach ($value as $item) {
            if (!is_string($item)) {
                return null;
            }
        }

        /** @var list<string> $value */
        return $value;
    }

    /** @return string|null|false false when the value is neither a string nor null */
    private static function optionalString(mixed $value): string|null|false
    {
        return $value === null || is_string($value) ? $value : false;
    }
}
