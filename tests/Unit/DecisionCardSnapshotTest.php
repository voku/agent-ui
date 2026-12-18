<?php

declare(strict_types=1);

namespace voku\AgentUi\Tests\Unit;

use PHPUnit\Framework\TestCase;
use voku\AgentUi\Integration\AgentLoop\DecisionCardSnapshot;
use voku\AgentUi\View\TemplateRenderer;

/**
 * A card the UI does not understand is no card, never a partial one.
 *
 * The decision card states what a human is about to authorize. Printing half of
 * it - say the subject without the "authorizes" boundary - would misstate the
 * decision, so any unexpected shape falls back to the typed forms alone.
 */
final class DecisionCardSnapshotTest extends TestCase
{
    public function testBriefDrawsItsTypedSectionsEscapedWithReadOnlyChoices(): void
    {
        $raw = self::card();
        $brief = [
            'language' => 'en',
            'choices' => $raw['choices'],
            'blocks' => [
                [
                    ['kind' => 'field', 'label' => 'Decision', 'values' => ['Approve <script>alert(1)</script>?'], 'literal' => false],
                    ['kind' => 'field', 'label' => 'May change', 'values' => ['src/A.php', 'tests/<B>Test.php'], 'literal' => true],
                    ['kind' => 'field', 'label' => 'Validation', 'values' => ['composer ci'], 'literal' => true],
                ],
                [
                    ['kind' => 'proof', 'label' => 'Proof', 'values' => ['"a|b\'', '<img>'], 'literal' => false],
                    ['kind' => 'text', 'label' => null, 'values' => ['What approval authorizes: work only.'], 'literal' => false],
                ],
            ],
        ];
        $card = DecisionCardSnapshot::fromOwnerArray($raw, $brief);
        self::assertNotNull($card);
        $rendered = self::renderCard($card);
        // Markup between tags only; the space between a label and its value is content and is asserted as rendered.
        $html = (string) preg_replace('/>\s+</', '><', $rendered);

        self::assertSame(2, substr_count($html, '<section class="decision-brief__section">'));
        self::assertStringContainsString('<p><strong>Decision:</strong> Approve &lt;script&gt;alert(1)&lt;/script&gt;?</p>', $html);
        self::assertStringNotContainsString('<script>alert(1)</script>', $html);
        self::assertStringContainsString('<p><strong>May change (2):</strong></p><ul><li><code>src/A.php</code></li><li><code>tests/&lt;B&gt;Test.php</code></li></ul>', $html);
        self::assertStringContainsString('<p><strong>Validation:</strong> <code>composer ci</code></p>', $rendered);
        self::assertStringContainsString('<thead><tr><th scope="col">Validation</th><th scope="col">Review</th></tr></thead><tbody><tr><td>&quot;a|b&#039;</td><td>&lt;img&gt;</td></tr></tbody>', $html);
        self::assertStringContainsString('<p>What approval authorizes: work only.</p>', $html);
        self::assertLessThan(strpos($html, '<table>'), strpos($html, 'May change (2)'), 'sections keep the owner\'s order');
        self::assertSame(1, substr_count($html, 'data-brief-choice'));
        self::assertMatchesRegularExpression('~data-brief-choice><summary><strong>Approve</strong><span class="small">Work may begin.</span>~', $html);
        self::assertSame(1, substr_count($html, 'class="choice-command"'));
        self::assertStringNotContainsString('<form', $html);

        // One entry of a kind this page does not draw: the card keeps its own lead and no brief is shown.
        $brief['blocks'][1][] = ['kind' => 'chart', 'label' => null, 'values' => ['x'], 'literal' => false];
        $fallback = DecisionCardSnapshot::fromOwnerArray($raw, $brief);
        self::assertNotNull($fallback);
        self::assertStringNotContainsString('data-decision-brief', self::renderCard($fallback));
        self::assertStringContainsString('data-decision-first', self::renderCard($fallback));
        self::assertStringContainsString('Work may begin.', self::renderCard($fallback));
    }

    /**
     * C3 (agent-loop#1868): with a brief, the page printed the question, goal,
     * blocked and authorizes texts twice, in the brief and in the list below it.
     */
    public function testABriefIsNotFollowedByASecondCopyOfItsLead(): void
    {
        $raw = self::card();
        $lead = [$raw['question'], 'Show the <owner> goal first.', $raw['blocked'], $raw['authorizes']];
        $brief = [
            'language' => 'en',
            'choices' => $raw['choices'],
            'blocks' => [[
                ['kind' => 'field', 'label' => 'Decision', 'values' => [$lead[0]], 'literal' => false],
                ['kind' => 'field', 'label' => 'Goal', 'values' => [$lead[1]], 'literal' => false],
                ['kind' => 'field', 'label' => 'Blocked', 'values' => [$lead[2]], 'literal' => false],
                ['kind' => 'text', 'label' => null, 'values' => [$lead[3]], 'literal' => false],
                ['kind' => 'field', 'label' => 'Choices', 'values' => ['Approve: Work may begin.'], 'literal' => false],
            ]],
        ];
        $card = DecisionCardSnapshot::fromOwnerArray($raw, $brief);
        self::assertNotNull($card);
        $html = self::renderCard($card);

        self::assertSame(1, substr_count($html, 'data-decision-brief'));
        self::assertStringNotContainsString('data-decision-first', $html);
        self::assertStringNotContainsString('decision-card__authorizes', $html);
        foreach ($lead as $text) {
            self::assertSame(1, substr_count($html, TemplateRenderer::escape($text)), $text);
        }
        self::assertStringContainsString('<h4>Choices</h4>', $html);
        self::assertSame(1, substr_count($html, 'data-brief-choice'));

        // Without a brief the card keeps its own lead and boundary line.
        $plain = DecisionCardSnapshot::fromOwnerArray($raw);
        self::assertNotNull($plain);
        $html = self::renderCard($plain);
        self::assertStringContainsString('data-decision-first', $html);
        self::assertStringContainsString('decision-card__authorizes', $html);
    }

    public function testAWellFormedOwnerCardIsReadInOwnerOrder(): void
    {
        $card = DecisionCardSnapshot::fromOwnerArray(self::card());

        self::assertNotNull($card);
        self::assertSame('Decision required: Contract approval', $card->title);
        self::assertSame([
            ['label' => 'task_id', 'value' => 'APP-1'],
            ['label' => 'contract_revision', 'value' => '2'],
        ], $card->subject);
        self::assertSame('agent-loop workflow approve APP-1 --revision 2 --by <named-actor>', $card->choices[0]['command']);
        self::assertNull($card->choices[1]['command']);
        self::assertSame(['composer ci'], $card->plannedValidation);
    }

    public function testNestedSubjectFactsAreLeftOutAndNullFactsShownAsNone(): void
    {
        $raw = self::card();
        $raw['subject']['blockers'] = [['code' => 'x']];
        $raw['subject']['head_commit'] = null;

        $card = DecisionCardSnapshot::fromOwnerArray($raw);

        self::assertNotNull($card);
        self::assertSame([
            ['label' => 'task_id', 'value' => 'APP-1'],
            ['label' => 'contract_revision', 'value' => '2'],
            ['label' => 'head_commit', 'value' => 'none'],
        ], $card->subject);
    }

    public function testDeclaredSurfacesAreReadVerbatimAndAbsentSurfacesAreNone(): void
    {
        $raw = self::card();
        $raw['subject']['surfaces'] = ['cli', 'ui', 'future-surface'];

        $card = DecisionCardSnapshot::fromOwnerArray($raw);

        self::assertNotNull($card);
        self::assertSame(['cli', 'ui', 'future-surface'], $card->surfaces);
        self::assertSame([
            ['label' => 'task_id', 'value' => 'APP-1'],
            ['label' => 'contract_revision', 'value' => '2'],
        ], $card->subject);

        $without = DecisionCardSnapshot::fromOwnerArray(self::card());
        self::assertNotNull($without);
        self::assertSame([], $without->surfaces);
    }

    public function testTheCardShowsEachDeclaredSurfaceVerbatimAndNoSurfacesLineWithoutThem(): void
    {
        $raw = self::card();
        $raw['subject']['surfaces'] = ['cli', 'future-<surface>'];
        $with = DecisionCardSnapshot::fromOwnerArray($raw);
        $without = DecisionCardSnapshot::fromOwnerArray(self::card());
        self::assertNotNull($with);
        self::assertNotNull($without);

        $html = self::renderCard($with);
        self::assertStringContainsString('<dt>surfaces</dt>', $html);
        self::assertStringContainsString('<code class="decision-facts__chip">cli</code>', $html);
        self::assertStringContainsString('<code class="decision-facts__chip">future-&lt;surface&gt;</code>', $html);
        self::assertStringNotContainsString('<dt>surfaces</dt>', self::renderCard($without));
    }

    public function testTheOwnersReviewBudgetIsReadAndShownVerbatimWithItsSources(): void
    {
        $raw = self::card();
        $raw['subject']['review_budget'] = self::reviewBudget();

        $card = DecisionCardSnapshot::fromOwnerArray($raw);

        self::assertNotNull($card);
        $budget = $card->reviewBudget;
        self::assertNotNull($budget);
        self::assertSame(3, $budget['attention_every_changes_required']);
        self::assertSame(['correctness-review', 'future-<stage>'], $budget['reviewers']);
        self::assertNull($budget['required_reviewers']);
        self::assertSame('default', $budget['required_reviewers_source']);
        self::assertSame([
            ['label' => 'task_id', 'value' => 'APP-1'],
            ['label' => 'contract_revision', 'value' => '2'],
        ], $card->subject);

        $html = self::renderCard($card);
        self::assertStringContainsString('data-review-budget', $html);
        self::assertStringContainsString('source committed', $html);
        self::assertStringContainsString('allowed 1–10 · profiles standard, hardened', $html);
        self::assertStringContainsString('source committed · profiles standard</span>', $html, 'reviewers keep their own profile scope');
        self::assertStringContainsString('future-&lt;stage&gt;', $html);
        self::assertStringNotContainsString('invalid', $html);
    }

    public function testAnInvalidReviewPolicyShowsTheOwnersMessage(): void
    {
        $raw = self::card();
        $raw['subject']['review_budget'] = ['error' => 'review.<x> is not allowed', 'attention_every_changes_required' => null, 'reviewers' => null] + self::reviewBudget();

        $card = DecisionCardSnapshot::fromOwnerArray($raw);

        self::assertNotNull($card);
        $html = self::renderCard($card);
        self::assertMatchesRegularExpression('/data-review-budget>\s*<details open>/', $html);
        self::assertStringContainsString('review.&lt;x&gt; is not allowed', $html);
        self::assertStringContainsString('<dt>attention_every_changes_required</dt><dd>unavailable', $html);
        self::assertStringContainsString('<dt>reviewers</dt><dd>unavailable', $html);
        self::assertStringContainsString('<dt>required_reviewers</dt><dd>unavailable', $html);
        self::assertStringNotContainsString('preset', $html);
        self::assertStringNotContainsString('<dd>none', $html);
    }

    public function testAnUnsetReviewerListIsTheOwnersPresetAndNoRequiredReviewersIsNone(): void
    {
        $raw = self::card();
        $raw['subject']['review_budget'] = ['reviewers' => null, 'reviewers_source' => 'default'] + self::reviewBudget();

        $card = DecisionCardSnapshot::fromOwnerArray($raw);

        self::assertNotNull($card);
        $html = self::renderCard($card);
        self::assertStringContainsString('<dt>reviewers</dt><dd>preset <span class="faint">(each profile keeps its own reviewers)</span>', $html);
        self::assertStringContainsString('<dt>required_reviewers</dt><dd>none', $html);
        self::assertStringContainsString('<dt>attention_every_changes_required</dt><dd>3', $html);
        self::assertStringNotContainsString('unavailable', $html);
    }

    public function testAnAbsentOrMalformedReviewBudgetDropsOnlyThatBlock(): void
    {
        $without = DecisionCardSnapshot::fromOwnerArray(self::card());
        self::assertNotNull($without);
        self::assertNull($without->reviewBudget);
        self::assertStringNotContainsString('data-review-budget', self::renderCard($without));

        foreach ([
            'not a map' => 'three',
            'budget not an int' => ['attention_every_changes_required' => '3'] + self::reviewBudget(),
            'source missing' => array_diff_key(self::reviewBudget(), ['source' => true]),
            'reviewers not strings' => ['reviewers' => [1]] + self::reviewBudget(),
            'error not a string' => ['error' => 7] + self::reviewBudget(),
        ] as $case => $budget) {
            $raw = self::card();
            $raw['subject']['review_budget'] = $budget;
            $card = DecisionCardSnapshot::fromOwnerArray($raw);
            self::assertNotNull($card, $case);
            self::assertNull($card->reviewBudget, $case);
        }
    }

    public function testTheOwnersProposedOutcomesAreReadAndShownWithThePreviousDeclaration(): void
    {
        $raw = self::card();
        $raw['proposed_outcomes'] = self::proposedOutcomes();
        $raw['subject']['owner_attributions'] = [
            ['revision' => 1, 'source' => 'planned_by', 'value' => 'planner <one>', 'status' => 'self_asserted'],
            ['revision' => 2, 'source' => 'planned_by', 'value' => 'planner two', 'status' => 'self_asserted'],
        ];

        $card = DecisionCardSnapshot::fromOwnerArray($raw);

        self::assertNotNull($card);
        self::assertFalse($card->proposedOutcomesUnreadable);
        self::assertNotNull($card->proposedOutcomes);
        self::assertSame(['Archiving a <card> closes its Run.'], $card->proposedOutcomes['acceptance_criteria']);
        self::assertSame(1, $card->proposedOutcomes['previous']['revision'] ?? null);
        self::assertFalse($card->proposedOutcomes['criteria_unchanged_since_previous_revision']);
        self::assertCount(2, $card->proposedOutcomes['attributions']);

        $html = self::renderCard($card);
        self::assertStringContainsString('data-proposed-outcomes', $html);
        self::assertStringContainsString('<li>Archiving a &lt;card&gt; closes its Run.</li>', $html);
        self::assertStringContainsString('<li>board-archive-closes-run</li>', $html);
        self::assertStringContainsString('revision 1 · not runtime evidence · approval metadata: recorded as approved', $html);
        self::assertStringContainsString('Acceptance criteria unchanged since revision 1: <strong>no</strong>', $html);
        self::assertStringContainsString('<li>Archiving keeps the Run open.</li>', $html);
        self::assertStringContainsString('revision 1 <code>planned_by</code>: planner &lt;one&gt;', $html);
        self::assertStringContainsString('Compare the &lt;attribution&gt; text.', $html);
        self::assertStringNotContainsString('data-proposed-outcomes-unreadable', $html);
        self::assertLessThan(strpos($html, 'data-proposed-outcomes'), strpos($html, 'decision-card__choices'), 'details follow the choices, as in the owner order');
    }

    public function testAFirstRevisionShowsItsCriteriaAndNoPreviousDeclaration(): void
    {
        $raw = self::card();
        $raw['proposed_outcomes'] = ['state' => 'proposed', 'behavior_anchors' => [], 'acceptance_criteria' => ['Only one criterion.']];

        $card = DecisionCardSnapshot::fromOwnerArray($raw);

        self::assertNotNull($card);
        self::assertNotNull($card->proposedOutcomes);
        self::assertNull($card->proposedOutcomes['previous']);
        $html = self::renderCard($card);
        self::assertStringContainsString('<li>Only one criterion.</li>', $html);
        self::assertStringNotContainsString('data-previous-contract-declaration', $html);
        self::assertStringNotContainsString('data-owner-note-review', $html);
    }

    public function testAbsentProposedOutcomesShowNoBlock(): void
    {
        $card = DecisionCardSnapshot::fromOwnerArray(self::card());

        self::assertNotNull($card);
        self::assertNull($card->proposedOutcomes);
        self::assertFalse($card->proposedOutcomesUnreadable);
        self::assertStringNotContainsString('data-proposed-outcomes', self::renderCard($card));
    }

    public function testUnreadableProposedOutcomesKeepTheCardAndSaySo(): void
    {
        foreach ([
            'not a map' => [self::proposedOutcomes(), 'proposed'],
            'criteria not strings' => [['acceptance_criteria' => [1]] + self::proposedOutcomes(), null],
            'criteria missing' => [array_diff_key(self::proposedOutcomes(), ['acceptance_criteria' => true]), null],
            'previous revision not an int' => [['previous_contract_declaration' => ['revision' => '1', 'recorded_as_approved' => true, 'behavior_anchors' => [], 'acceptance_criteria' => []]] + self::proposedOutcomes(), null],
            'unchanged not a bool' => [['criteria_unchanged_since_previous_revision' => 'no'] + self::proposedOutcomes(), null],
            'guidance missing' => [['owner_note_review' => ['state' => 'host_must_assess', 'conflict_detection' => 'not_performed']] + self::proposedOutcomes(), null],
            'attribution without a value' => [self::proposedOutcomes(), [['revision' => 1, 'source' => 'planned_by', 'status' => 'self_asserted']]],
        ] as $case => [$outcomes, $attributions]) {
            $raw = self::card();
            $raw['proposed_outcomes'] = $case === 'not a map' ? 'proposed' : $outcomes;
            if (is_array($attributions)) {
                $raw['subject']['owner_attributions'] = $attributions;
            }
            $card = DecisionCardSnapshot::fromOwnerArray($raw);
            self::assertNotNull($card, $case);
            self::assertNull($card->proposedOutcomes, $case);
            self::assertTrue($card->proposedOutcomesUnreadable, $case);
            self::assertStringContainsString('data-proposed-outcomes-unreadable', self::renderCard($card), $case);
        }
    }

    public function testTheContractApprovalSubjectBlocksAreReadAndShownVerbatim(): void
    {
        $raw = self::card();
        $raw['subject'] += self::subjectBlocks();

        $card = DecisionCardSnapshot::fromOwnerArray($raw);

        self::assertNotNull($card);
        self::assertSame([], $card->unreadableSubjectBlocks);
        self::assertNotNull($card->developerInterview);
        self::assertCount(3, $card->developerInterview['questions']);
        self::assertSame(['tests/<a>Test.php', 'tests/**'], $card->focusedTestPaths['patterns'] ?? null);
        self::assertSame(['composer lint'], $card->validationPolicy['pre_review'] ?? null);

        $html = self::renderCard($card);
        self::assertStringContainsString('data-developer-interview', $html);
        self::assertStringContainsString('Must a &lt;restore&gt; name someone?', $html);
        self::assertStringContainsString('<strong>Answer</strong> by Lars', $html);
        self::assertStringContainsString('(recorded by grace-agent)', $html);
        self::assertStringContainsString(': Yes, always &lt;named&gt;.', $html);
        self::assertStringContainsString('authority: none', $html);
        self::assertStringContainsString('<strong>Waived</strong> by Lars', $html);
        self::assertStringContainsString('<code class="decision-facts__chip">src/Restore.php:12</code>', $html);
        self::assertStringContainsString('Files matching these globs may join &lt;later&gt;.', $html);
        self::assertStringContainsString('<code class="decision-facts__chip">tests/&lt;a&gt;Test.php</code>', $html);
        self::assertStringContainsString('<code>declared_check_missing</code>: <code>composer ci</code>', $html);
        self::assertStringContainsString('<code>preparation_missing</code> · validation #2 · <code>vendor/bin/phpunit</code>: <code>vendor/bin/phpunit</code>', $html);
        self::assertStringContainsString('<li><code>composer lint</code></li>', $html);
        self::assertStringNotContainsString('data-unreadable-subject-blocks', $html);
        self::assertLessThan(strpos($html, 'data-validation-guidance'), strpos($html, 'data-focused-test-paths'), 'owner order');
        self::assertLessThan(strpos($html, 'data-validation-policy'), strpos($html, 'data-validation-guidance'), 'owner order');
    }

    public function testEmptyValidationGuidanceShowsNoBlockAndAnAbsentBlockIsNotUnreadable(): void
    {
        $raw = self::card();
        $raw['subject']['validation_guidance'] = ['base_commit' => null, 'prepare' => [], 'checks' => [], 'warnings' => [], 'findings' => []];

        $card = DecisionCardSnapshot::fromOwnerArray($raw);

        self::assertNotNull($card);
        self::assertNotNull($card->validationGuidance);
        self::assertNull($card->developerInterview);
        self::assertSame([], $card->unreadableSubjectBlocks);
        $html = self::renderCard($card);
        self::assertStringNotContainsString('data-validation-guidance', $html);
        self::assertStringNotContainsString('data-developer-interview', $html);
    }

    public function testAnUnreadableSubjectBlockKeepsTheCardAndIsNamed(): void
    {
        $blocks = self::subjectBlocks();
        foreach ([
            'developer_interview' => ['questions' => [['id' => 'q1']]] + $blocks['developer_interview'],
            'focused_test_paths' => ['patterns' => 'tests/**'] + $blocks['focused_test_paths'],
            'validation_guidance' => ['findings' => [['code' => 'x', 'command' => 'y', 'entry' => '2']]] + $blocks['validation_guidance'],
            'validation_policy' => ['pre_review' => [1]] + $blocks['validation_policy'],
        ] as $key => $broken) {
            $raw = self::card();
            $raw['subject'] += $blocks;
            $raw['subject'][$key] = $broken;
            $card = DecisionCardSnapshot::fromOwnerArray($raw);
            self::assertNotNull($card, $key);
            self::assertSame([$key], $card->unreadableSubjectBlocks, $key);
            self::assertStringContainsString('<code class="decision-facts__chip">' . $key . '</code> in a shape agent-ui does not read', self::renderCard($card), $key);
        }
    }

    public function testRemoteCoverageOnCurrentAndOlderContractCards(): void
    {
        $coverage = [
            'provider' => 'github_actions',
            'workflow' => '.github/workflows/ci.yml',
            'events' => ['push'],
            'covers' => ['composer ci' => ['tests' => ['Run <checks>']]],
        ];
        foreach ([['remote_acceptance' => $coverage], ['validation_policy' => ['pre_review' => ['lint'], 'acceptance' => ['composer ci'], 'remote_acceptance' => $coverage]]] as $subject) {
            $raw = self::card();
            $raw['subject'] = $subject;
            $card = DecisionCardSnapshot::fromOwnerArray($raw);
            self::assertNotNull($card);
            $html = self::renderCard($card);
            self::assertStringContainsString('.github/workflows/ci.yml · push', $html);
            self::assertStringContainsString('composer ci → tests → Run &lt;checks&gt;', $html);
        }
        $raw = self::card();
        $raw['subject'] = ['remote_acceptance' => ['bad']];
        self::assertSame(['remote_acceptance'], DecisionCardSnapshot::fromOwnerArray($raw)?->unreadableSubjectBlocks);
    }

    /** @return array{developer_interview: array<string, mixed>, focused_test_paths: array<string, mixed>, validation_guidance: array<string, mixed>, validation_policy: array<string, mixed>, validation_policy_source: string} */
    private static function subjectBlocks(): array
    {
        return [
            'developer_interview' => [
                'questions' => [
                    [
                        'id' => 'q1', 'question' => 'Must a <restore> name someone?', 'why' => 'The board allows anonymous moves.',
                        'evidence' => ['src/Restore.php:12'], 'asked_by' => 'ada-agent', 'asked_by_role' => 'agent', 'asked_at' => '2026-12-10T10:00:00+00:00',
                        'asked_on_revision' => 1, 'status' => 'answered',
                        'answer' => ['text' => 'Yes, always <named>.', 'by' => 'Lars', 'at' => '2026-12-10T10:05:00+00:00', 'on_revision' => 1, 'recorded_by' => 'grace-agent', 'authority_evidence' => ['status' => 'self_asserted']],
                        'waiver' => null,
                    ],
                    [
                        'id' => 'q2', 'question' => 'Which lane?', 'why' => 'Two lanes qualify.', 'evidence' => ['gap:lane'],
                        'asked_by' => 'ada-agent', 'asked_by_role' => 'agent', 'asked_at' => '2026-12-10T10:00:00+00:00', 'asked_on_revision' => 1, 'status' => 'waived',
                        'answer' => null,
                        'waiver' => ['reason' => 'Out of scope.', 'by' => 'Lars', 'at' => '2026-12-10T10:06:00+00:00', 'on_revision' => 1],
                    ],
                    [
                        'id' => 'd1', 'question' => 'Does archive still work?', 'why' => null, 'evidence' => [],
                        'asked_by' => 'Lars', 'asked_by_role' => 'developer', 'asked_at' => '2026-12-10T10:07:00+00:00', 'asked_on_revision' => 1, 'status' => 'answered',
                        'answer' => ['text' => 'Yes, tested.', 'by' => 'ada-agent', 'at' => '2026-12-10T10:08:00+00:00', 'on_revision' => 1, 'evidence' => ['tests/ArchiveTest.php:4'], 'authority' => 'none'],
                        'waiver' => null,
                    ],
                ],
                'round_waiver' => null,
            ],
            'focused_test_paths' => ['base_commit' => 'abc123', 'patterns' => ['tests/<a>Test.php', 'tests/**'], 'warnings' => [], 'summary' => 'Files matching these globs may join <later>.'],
            'validation_guidance' => [
                'base_commit' => 'abc123', 'prepare' => ['composer install'], 'checks' => ['composer ci'], 'warnings' => [],
                'findings' => [
                    ['code' => 'declared_check_missing', 'entry' => null, 'command' => 'composer ci', 'executable' => null],
                    ['code' => 'preparation_missing', 'entry' => 2, 'command' => 'vendor/bin/phpunit', 'executable' => 'vendor/bin/phpunit'],
                ],
            ],
            'validation_policy' => ['pre_review' => ['composer lint'], 'acceptance' => ['composer ci']],
            'validation_policy_source' => 'Differs from project default at Contract base',
        ];
    }

    /** @return array<string, mixed> */
    private static function proposedOutcomes(): array
    {
        return [
            'state' => 'proposed',
            'behavior_anchors' => ['board-archive-closes-run'],
            'acceptance_criteria' => ['Archiving a <card> closes its Run.'],
            'previous_contract_declaration' => [
                'revision' => 1,
                'recorded_as_approved' => true,
                'behavior_anchors' => [],
                'acceptance_criteria' => ['Archiving keeps the Run open.'],
            ],
            'criteria_unchanged_since_previous_revision' => false,
            'owner_note_review' => [
                'state' => 'host_must_assess',
                'conflict_detection' => 'not_performed',
                'guidance' => 'Compare the <attribution> text.',
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function reviewBudget(): array
    {
        return [
            'attention_every_changes_required' => 3,
            'source' => 'committed',
            'allowed' => ['min' => 1, 'max' => 10],
            'default' => 3,
            'applies_to_profiles' => ['standard', 'hardened'],
            'reviewers' => ['correctness-review', 'future-<stage>'],
            'reviewers_source' => 'committed',
            'reviewers_apply_to_profiles' => ['standard'],
            'required_reviewers' => null,
            'required_reviewers_source' => 'default',
            'required_reviewers_apply_to_profiles' => [],
            'available_reviewers' => ['correctness-review'],
            'error' => null,
        ];
    }

    private static function renderCard(DecisionCardSnapshot $decisionCard): string
    {
        $decisionCardDomId = 'card-test';
        ob_start();
        try {
            require dirname(__DIR__, 2) . '/templates/task/_decision-card.php';

            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    public function testTheDecisionFirstFactsAreReadAndShownBeforeChoicesAndDetails(): void
    {
        $card = DecisionCardSnapshot::fromOwnerArray(self::card());
        self::assertNotNull($card);
        self::assertSame('Approve Contract revision 2 of APP-1?', $card->question);
        self::assertSame('Show the <owner> goal first.', $card->goal);
        self::assertSame('Implementation of APP-1 waits on this decision.', $card->blocked);

        $html = self::renderCard($card);
        $question = strpos($html, 'Approve Contract revision 2 of APP-1?');
        $goal = strpos($html, 'Show the &lt;owner&gt; goal first.');
        $blocked = strpos($html, 'Implementation of APP-1 waits on this decision.');
        $choices = strpos($html, '<h4>Choices</h4>');
        $details = strpos($html, 'Details</h4>');
        $facts = strpos($html, '<dt>task_id</dt>');
        self::assertNotFalse($question);
        self::assertNotFalse($goal);
        self::assertNotFalse($blocked);
        self::assertNotFalse($choices);
        self::assertNotFalse($details);
        self::assertNotFalse($facts);
        self::assertTrue($question < $goal && $goal < $blocked && $blocked < $choices && $choices < $details && $details < $facts);
    }

    public function testACardWithoutDecisionFirstFactsHasNoLeadBlock(): void
    {
        $raw = self::card();
        unset($raw['question'], $raw['goal'], $raw['blocked']);
        $card = DecisionCardSnapshot::fromOwnerArray($raw);
        self::assertNotNull($card);
        self::assertNull($card->question);
        self::assertNull($card->goal);
        self::assertNull($card->blocked);
        self::assertStringNotContainsString('data-decision-first', self::renderCard($card));

        $raw = self::card();
        $raw['goal'] = null;
        $withoutGoal = DecisionCardSnapshot::fromOwnerArray($raw);
        self::assertNotNull($withoutGoal);
        $html = self::renderCard($withoutGoal);
        self::assertStringContainsString('data-decision-first', $html);
        self::assertStringNotContainsString('<dt>Goal</dt>', $html);
    }

    public function testLanguagesAreKeptSoAMismatchCanBeShown(): void
    {
        $raw = self::card();
        $raw['requested_language'] = 'de';

        $card = DecisionCardSnapshot::fromOwnerArray($raw);

        self::assertNotNull($card);
        self::assertSame('en', $card->language);
        self::assertSame('de', $card->requestedLanguage);
    }

    /** @return iterable<string, array{0: array<string, mixed>}> */
    public static function malformedCards(): iterable
    {
        $c = self::card();
        $c['schema_version'] = '2.0';
        yield 'unknown schema major version' => [$c];

        $c = self::card();
        unset($c['language']);
        yield 'missing language' => [$c];

        $c = self::card();
        unset($c['authorizes']);
        yield 'missing authorizes' => [$c];

        $c = self::card();
        $c['title'] = 3;
        yield 'non-string title' => [$c];

        $c = self::card();
        $c['may_change'] = ['a' => 'src'];
        yield 'non-list may_change' => [$c];

        $c = self::card();
        unset($c['choices'][0]['effect']);
        yield 'choice without effect' => [$c];

        $c = self::card();
        $c['choices'][0]['command'] = ['x'];
        yield 'non-string command' => [$c];

        $c = self::card();
        unset($c['proof']['validation']['state']);
        yield 'validation without state' => [$c];

        $c = self::card();
        $c['proof']['review']['detail'] = 1;
        yield 'non-string review detail' => [$c];

        $c = self::card();
        $c['subject']['surfaces'] = 'cli';
        yield 'surfaces not a list' => [$c];

        $c = self::card();
        $c['subject']['surfaces'] = ['cli', 1];
        yield 'non-string surface' => [$c];

        $c = self::card();
        $c['subject']['surfaces'] = null;
        yield 'null surfaces' => [$c];

        $c = self::card();
        $c['question'] = ['Approve?'];
        yield 'non-string question' => [$c];

        $c = self::card();
        $c['blocked'] = 1;
        yield 'non-string blocked' => [$c];
    }

    /** @param array<string, mixed> $card */
    #[\PHPUnit\Framework\Attributes\DataProvider('malformedCards')]
    public function testAnUnexpectedShapeYieldsNoCard(array $card): void
    {
        self::assertNull(DecisionCardSnapshot::fromOwnerArray($card));
    }

    /**
     * @return array{
     *     schema_version: string, type: string, language: string, requested_language: string, title: string,
     *     question: string, goal: ?string, blocked: string,
     *     subject: array<string, mixed>, why_now: array<string, mixed>, may_change: list<string>, out_of_scope: list<string>,
     *     proof: array{validation: array<string, mixed>, review: array<string, mixed>},
     *     authorizes: string, choices: list<array<string, mixed>>, unknown: list<string>
     * }
     */
    private static function card(): array
    {
        return [
            'schema_version' => '1.0',
            'type' => 'contract_approval',
            'language' => 'en',
            'requested_language' => 'en',
            'title' => 'Decision required: Contract approval',
            'question' => 'Approve Contract revision 2 of APP-1?',
            'goal' => 'Show the <owner> goal first.',
            'blocked' => 'Implementation of APP-1 waits on this decision.',
            'subject' => ['task_id' => 'APP-1', 'contract_revision' => 2],
            'why_now' => ['kind' => 'first_revision', 'summary' => 'Revision 1 is the first revision.', 'changes' => []],
            'may_change' => ['src'],
            'out_of_scope' => ['No new dependencies'],
            'proof' => [
                'validation' => ['state' => 'not_run', 'detail' => null, 'planned' => ['composer ci']],
                'review' => ['state' => 'not_run', 'detail' => null],
            ],
            'authorizes' => 'What approval authorizes: work only within the Contract scope.',
            'choices' => [
                ['id' => 'approve', 'label' => 'Approve', 'effect' => 'Work may begin.', 'command' => 'agent-loop workflow approve APP-1 --revision 2 --by <named-actor>'],
                ['id' => 'request_changes', 'label' => 'Request changes', 'effect' => 'Describe what must change.', 'command' => null],
            ],
            'unknown' => [],
        ];
    }
}
