<?php

use voku\AgentUi\Integration\AgentLoop\DecisionCardSnapshot;
use voku\AgentUi\View\Presentation;
use voku\AgentUi\View\TemplateRenderer;

/**
 * agent-loop's decision card, printed as Loop wrote it, ahead of the decision forms.
 *
 * Every sentence below comes from the owner. agent-ui adds headings and layout
 * only. It follows Loop's decision-first order (question, goal, what is
 * blocked, then the choices, then the rest as details) and does not shorten
 * or reinterpret the subject, and a choice's
 * command is shown exactly, including its placeholders. The forms underneath
 * remain the only way this page records anything.
 *
 * @var DecisionCardSnapshot $decisionCard
 * @var string               $decisionCardDomId unique prefix for copy targets
 */
/** @var \Closure(string, string|int...): string $t */
$t ??= TemplateRenderer::english();
// Null when agent-loop sent no brief or one with a shape this page does not draw; the card then keeps its own lead.
$brief = $decisionCard->brief;
// Read by the progress page, which leaves out its own copy of an attention message the brief already shows whole.
$blocks = $brief === null ? null : ['text' => $brief->text()];
$stateLabel ??= TemplateRenderer::englishStateLabel();
?>
<article class="decision-card" aria-label="<?= TemplateRenderer::escape($decisionCard->title) ?>">
    <p class="provenance provenance--authority"><?= $t('agent-loop · decision card') ?></p>
    <h3 class="decision-card__title" lang="<?= TemplateRenderer::escape($decisionCard->language) ?>"><?= TemplateRenderer::escape($decisionCard->title) ?></h3>
    <?php if ($decisionCard->language !== $decisionCard->requestedLanguage): ?>
        <p class="small note"><?= $t('agent-loop wrote this card in <code>%s</code>; <code>%s</code> was requested. The text is shown as the owner wrote it.', $decisionCard->language, $decisionCard->requestedLanguage) ?></p>
    <?php endif; ?>

    <?php if ($brief !== null): ?>
        <?php require __DIR__ . '/_decision-brief.php'; ?>
    <?php endif; ?>
    <?php // Loop's brief already states the question, goal, what is blocked and what approval authorizes. ?>
    <?php if ($brief === null && ($decisionCard->question !== null || $decisionCard->goal !== null || $decisionCard->blocked !== null)): ?>
        <dl class="decision-card__lead" lang="<?= TemplateRenderer::escape($decisionCard->language) ?>" data-decision-first>
            <?php if ($decisionCard->question !== null): ?>
                <div class="decision-card__question"><dt><?= $t('Decision') ?></dt><dd><?= TemplateRenderer::escape($decisionCard->question) ?></dd></div>
            <?php endif; ?>
            <?php if ($decisionCard->goal !== null): ?>
                <div><dt><?= $t('Goal') ?></dt><dd><?= TemplateRenderer::escape($decisionCard->goal) ?></dd></div>
            <?php endif; ?>
            <?php if ($decisionCard->blocked !== null): ?>
                <div><dt><?= $t('Blocked') ?></dt><dd><?= TemplateRenderer::escape($decisionCard->blocked) ?></dd></div>
            <?php endif; ?>
        </dl>
    <?php endif; ?>

    <?php if ($brief === null): ?>
        <p class="decision-card__authorizes"><strong><?= TemplateRenderer::escape($decisionCard->authorizes) ?></strong></p>
    <?php endif; ?>

    <?php if ($decisionCard->choices !== []): ?>
        <h4><?= $t('Choices') ?></h4>
        <ul class="decision-card__choices">
            <?php foreach ($brief?->choices ?? $decisionCard->choices as $index => $choice): ?>
                <li>
                    <?php if ($brief === null || $choice['command'] === null): ?>
                        <strong><?= TemplateRenderer::escape($choice['label']) ?></strong>
                        <span class="small"><?= TemplateRenderer::escape($choice['effect']) ?></span>
                    <?php endif; ?>
                    <?php if ($choice['command'] !== null): ?>
                        <?php $choiceDomId = $decisionCardDomId . '-choice-' . $index; ?>
                        <details class="choice-command"<?php if ($brief !== null): ?> name="<?= TemplateRenderer::escape($decisionCardDomId) ?>" data-brief-choice<?php endif; ?>>
                            <summary><?php if ($brief !== null): ?>
                                <strong><?= TemplateRenderer::escape($choice['label']) ?></strong>
                                <span class="small"><?= TemplateRenderer::escape($choice['effect']) ?></span>
                            <?php endif; ?><?= $t('CLI command') ?></summary>
                            <div class="codeblock">
                                <pre id="<?= TemplateRenderer::escape($choiceDomId) ?>"><?= TemplateRenderer::escape($choice['command']) ?></pre>
                                <button type="button" class="copy" hidden data-copy-target="<?= TemplateRenderer::escape($choiceDomId) ?>"><?= $t('Copy') ?></button>
                            </div>
                        </details>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <h4 class="decision-card__details-heading"><?= $t('Details') ?></h4>
    <?php if ($decisionCard->proposedOutcomesUnreadable): ?>
        <p class="small note" data-proposed-outcomes-unreadable><span class="pill pill--attention"><?= $t('unreadable') ?></span> <?= $t('agent-loop sent proposed outcomes (acceptance criteria and behavior anchors) in a shape agent-ui does not read. Read them with agent-loop\'s own decision output before you answer.') ?></p>
    <?php elseif ($decisionCard->proposedOutcomes !== null): ?>
        <?php $outcomes = $decisionCard->proposedOutcomes; ?>
        <section class="decision-card__outcomes" lang="<?= TemplateRenderer::escape($decisionCard->language) ?>" data-proposed-outcomes>
            <h4><?= $t('Proposed outcomes') ?> <span class="pill pill--<?= TemplateRenderer::escape(Presentation::tone($outcomes['state'])) ?>"><?= TemplateRenderer::escape($stateLabel($outcomes['state'])) ?></span> <span class="small faint"><?= $t('not verified') ?></span></h4>
            <h5><?= $t('Acceptance criteria') ?></h5>
            <?php if ($outcomes['acceptance_criteria'] === []): ?>
                <p class="small faint"><?= $t('none declared') ?></p>
            <?php else: ?>
                <ul class="small" data-acceptance-criteria><?php foreach ($outcomes['acceptance_criteria'] as $criterion): ?><li><?= TemplateRenderer::escape($criterion) ?></li><?php endforeach; ?></ul>
            <?php endif; ?>
            <h5><?= $t('Declared behavior anchors') ?></h5>
            <?php if ($outcomes['behavior_anchors'] === []): ?>
                <p class="small faint"><?= $t('none declared') ?></p>
            <?php else: ?>
                <ul class="small" data-behavior-anchors><?php foreach ($outcomes['behavior_anchors'] as $anchor): ?><li><?= TemplateRenderer::escape($anchor) ?></li><?php endforeach; ?></ul>
            <?php endif; ?>
            <?php if ($outcomes['previous'] !== null): ?>
                <?php $previous = $outcomes['previous']; ?>
                <div data-previous-contract-declaration>
                    <h5><?= $t('Previous Contract declaration') ?> <span class="small faint"><?= $t('revision %d · not runtime evidence · approval metadata: %s', (int) $previous['revision'], $previous['recorded_as_approved'] ? $t('recorded as approved') : $t('not recorded as approved')) ?></span></h5>
                    <?php if ($outcomes['criteria_unchanged_since_previous_revision'] !== null): ?>
                        <p class="small"><?= $t('Acceptance criteria unchanged since revision %d: <strong>%s</strong>', (int) $previous['revision'], $outcomes['criteria_unchanged_since_previous_revision'] ? $t('yes') : $t('no')) ?></p>
                    <?php endif; ?>
                    <p class="small"><?= $t('Previous acceptance criteria:') ?></p>
                    <?php if ($previous['acceptance_criteria'] === []): ?>
                        <p class="small faint"><?= $t('none declared') ?></p>
                    <?php else: ?>
                        <ul class="small"><?php foreach ($previous['acceptance_criteria'] as $criterion): ?><li><?= TemplateRenderer::escape($criterion) ?></li><?php endforeach; ?></ul>
                    <?php endif; ?>
                    <p class="small"><?= $t('Previous declared behavior anchors:') ?></p>
                    <?php if ($previous['behavior_anchors'] === []): ?>
                        <p class="small faint"><?= $t('none declared') ?></p>
                    <?php else: ?>
                        <ul class="small"><?php foreach ($previous['behavior_anchors'] as $anchor): ?><li><?= TemplateRenderer::escape($anchor) ?></li><?php endforeach; ?></ul>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <?php if ($outcomes['attributions'] !== []): ?>
                <h5><?= $t('Contract attribution text') ?> <span class="small faint"><?= $t('self-asserted; identity and intent are not authenticated') ?></span></h5>
                <ul class="small" data-owner-attributions><?php foreach ($outcomes['attributions'] as $attribution): ?><li><?= $t('revision %d <code>%s</code>: %s', (int) $attribution['revision'], $attribution['source'], $attribution['value']) ?></li><?php endforeach; ?></ul>
            <?php endif; ?>
            <?php if ($outcomes['owner_note_review'] !== null): ?>
                <h5><?= $t('Clarification before approval') ?></h5>
                <p class="small" data-owner-note-review><?= TemplateRenderer::escape($outcomes['owner_note_review']['guidance']) ?></p>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php
    // Fold only known identifiers and exact repeats. New owner facts and warnings stay visible.
    $identifiers = [];
    $visibleFacts = [];
    foreach ($decisionCard->subject as $fact) {
        if (in_array($fact['label'], ['task_id', 'run_id', 'contract_path', 'execution_plan_digest', 'subject_digest', 'attention_id'], true)
            || ($fact['label'] === 'goal' && $fact['value'] === $decisionCard->goal)
            || (in_array($fact['label'], ['base_commit', 'head_commit'], true) && preg_match('/^[0-9a-f]{40,64}$/D', $fact['value']) === 1)) {
            $identifiers[] = $fact;
        } else {
            $visibleFacts[] = $fact;
        }
    }
    ?>
    <?php if ($visibleFacts !== [] || $decisionCard->surfaces !== []): ?>
        <dl class="decision-facts">
            <?php foreach ($visibleFacts as $fact): ?>
                <div><dt><?= TemplateRenderer::escape($fact['label']) ?></dt><dd><?= TemplateRenderer::escape($fact['value']) ?></dd></div>
            <?php endforeach; ?>
            <?php if ($decisionCard->surfaces !== []): ?>
                <div><dt>surfaces</dt><dd><?php foreach ($decisionCard->surfaces as $surface): ?><code class="decision-facts__chip"><?= TemplateRenderer::escape($surface) ?></code><?php endforeach; ?></dd></div>
            <?php endif; ?>
        </dl>
    <?php endif; ?>

    <?php if ($identifiers !== []): ?>
        <details class="decision-metadata">
            <summary><?= $t('Decision references') ?></summary>
            <dl class="decision-facts">
                <?php foreach ($identifiers as $fact): ?>
                    <div><dt><?= TemplateRenderer::escape($fact['label']) ?></dt><dd><?= TemplateRenderer::escape($fact['value']) ?></dd></div>
                <?php endforeach; ?>
            </dl>
        </details>
    <?php endif; ?>

    <?php if ($decisionCard->unreadableSubjectBlocks !== []): ?>
        <p class="small note" data-unreadable-subject-blocks><span class="pill pill--attention"><?= $t('unreadable') ?></span> <?= $t('agent-loop sent') ?> <?php foreach ($decisionCard->unreadableSubjectBlocks as $key): ?><code class="decision-facts__chip"><?= TemplateRenderer::escape($key) ?></code><?php endforeach; ?> <?= $t('in a shape agent-ui does not read. Read them with agent-loop\'s own decision output before you answer.') ?></p>
    <?php endif; ?>

    <?php if ($decisionCard->developerInterview !== null): ?>
        <?php $interview = $decisionCard->developerInterview; ?>
        <section class="decision-card__interview" lang="<?= TemplateRenderer::escape($decisionCard->language) ?>" data-developer-interview>
            <h4><?= $t('Developer interview') ?></h4>
            <?php if ($interview['unreadable'] !== null): ?>
                <p class="small note"><span class="pill pill--attention"><?= $t('unreadable') ?></span> <?= TemplateRenderer::escape($interview['unreadable']) ?></p>
            <?php endif; ?>
            <?php if ($interview['round_waiver'] !== null): ?>
                <p class="small"><?= $t('Round waived by <strong>%s</strong>', $interview['round_waiver']['by']) ?><?php if ($interview['round_waiver']['recorded_by'] !== null): ?> <span class="faint"><?= $t('(recorded by %s)', $interview['round_waiver']['recorded_by']) ?></span><?php endif; ?>: <?= TemplateRenderer::escape($interview['round_waiver']['reason']) ?></p>
            <?php endif; ?>
            <?php if ($interview['questions'] !== []): ?>
                <ol class="small">
                    <?php foreach ($interview['questions'] as $question): ?>
                        <li data-interview-question="<?= TemplateRenderer::escape($question['id']) ?>">
                            <code><?= TemplateRenderer::escape($question['id']) ?></code> <span class="pill pill--<?= TemplateRenderer::escape(Presentation::tone($question['status'])) ?>"><?= TemplateRenderer::escape($stateLabel($question['status'])) ?></span>
                            <?= TemplateRenderer::escape($question['question']) ?>
                            <span class="faint"><?= $t('· asked by %s (%s)', $question['asked_by'], $question['asked_by_role']) ?></span>
                            <?php if ($question['why'] !== null): ?><br><span class="faint"><?= $t('why:') ?></span> <?= TemplateRenderer::escape($question['why']) ?><?php endif; ?>
                            <?php if ($question['evidence'] !== []): ?><br><span class="faint"><?= $t('evidence:') ?></span> <?php foreach ($question['evidence'] as $reference): ?><code class="decision-facts__chip"><?= TemplateRenderer::escape($reference) ?></code><?php endforeach; ?><?php endif; ?>
                            <?php if ($question['answer'] !== null): ?>
                                <?php $answer = $question['answer']; ?>
                                <br><?= $t('<strong>Answer</strong> by %s', $answer['by']) ?><?php if ($answer['recorded_by'] !== null): ?> <span class="faint"><?= $t('(recorded by %s)', $answer['recorded_by']) ?></span><?php endif; ?><?php if ($answer['authority'] !== null): ?> <span class="faint"><?= $t('· authority: %s', $answer['authority']) ?></span><?php endif; ?>: <?= TemplateRenderer::escape($answer['text']) ?>
                                <?php if ($answer['evidence'] !== []): ?><br><span class="faint"><?= $t('evidence:') ?></span> <?php foreach ($answer['evidence'] as $reference): ?><code class="decision-facts__chip"><?= TemplateRenderer::escape($reference) ?></code><?php endforeach; ?><?php endif; ?>
                            <?php elseif ($question['waiver'] !== null): ?>
                                <br><?= $t('<strong>Waived</strong> by %s', $question['waiver']['by']) ?><?php if ($question['waiver']['recorded_by'] !== null): ?> <span class="faint"><?= $t('(recorded by %s)', $question['waiver']['recorded_by']) ?></span><?php endif; ?>: <?= TemplateRenderer::escape($question['waiver']['reason']) ?>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($decisionCard->focusedTestPaths !== null): ?>
        <?php $focused = $decisionCard->focusedTestPaths; ?>
        <section class="decision-card__focused" lang="<?= TemplateRenderer::escape($decisionCard->language) ?>" data-focused-test-paths>
            <h4><?= $t('Focused test paths') ?></h4>
            <p class="small"><?= TemplateRenderer::escape($focused['summary']) ?></p>
            <?php if ($focused['patterns'] !== []): ?>
                <p><?php foreach ($focused['patterns'] as $pattern): ?><code class="decision-facts__chip"><?= TemplateRenderer::escape($pattern) ?></code><?php endforeach; ?></p>
            <?php endif; ?>
            <?php if ($focused['warnings'] !== []): ?>
                <ul class="small"><?php foreach ($focused['warnings'] as $warning): ?><li><?= TemplateRenderer::escape($warning) ?></li><?php endforeach; ?></ul>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($decisionCard->validationGuidance !== null && ($decisionCard->validationGuidance['prepare'] !== [] || $decisionCard->validationGuidance['checks'] !== [] || $decisionCard->validationGuidance['warnings'] !== [] || $decisionCard->validationGuidance['findings'] !== [])): ?>
        <?php $guidance = $decisionCard->validationGuidance; ?>
        <section class="decision-card__validation-guidance" data-validation-guidance>
            <h4><?= $t('Validation guidance') ?> <span class="small faint"><?= $t('advisory') ?></span></h4>
            <?php if ($guidance['checks'] !== []): ?>
                <p class="small"><?= $t('Project checks:') ?> <?php foreach ($guidance['checks'] as $command): ?><code class="decision-facts__chip"><?= TemplateRenderer::escape($command) ?></code><?php endforeach; ?></p>
            <?php endif; ?>
            <?php if ($guidance['prepare'] !== []): ?>
                <p class="small"><?= $t('Preparation:') ?> <?php foreach ($guidance['prepare'] as $command): ?><code class="decision-facts__chip"><?= TemplateRenderer::escape($command) ?></code><?php endforeach; ?></p>
            <?php endif; ?>
            <?php if ($guidance['findings'] !== []): ?>
                <ul class="small">
                    <?php foreach ($guidance['findings'] as $finding): ?>
                        <li data-validation-finding="<?= TemplateRenderer::escape($finding['code']) ?>"><code><?= TemplateRenderer::escape($finding['code']) ?></code><?php if ($finding['entry'] !== null): ?> <?= $t('· validation #%d', (int) $finding['entry']) ?><?php endif; ?><?php if ($finding['executable'] !== null): ?> · <code><?= TemplateRenderer::escape($finding['executable']) ?></code><?php endif; ?>: <code><?= TemplateRenderer::escape($finding['command']) ?></code></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <?php if ($guidance['warnings'] !== []): ?>
                <ul class="small"><?php foreach ($guidance['warnings'] as $warning): ?><li><?= TemplateRenderer::escape($warning) ?></li><?php endforeach; ?></ul>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($decisionCard->reviewBudget !== null): ?>
        <?php
        $budget = $decisionCard->reviewBudget;
        // With an owner error the section could not be read, so a null value is unknown, not "none".
        // Without one, a null reviewers list is the owner's "preset": each profile keeps its own reviewers.
        $unavailable = $budget['error'] !== null;
        $defaultPolicy = !$unavailable && $budget['reviewers'] === null && $budget['required_reviewers'] === null
            && $budget['source'] === 'default' && $budget['reviewers_source'] === 'default' && $budget['required_reviewers_source'] === 'default';
        ?>
        <section class="decision-card__review-policy" data-review-budget>
            <details<?= $defaultPolicy ? '' : ' open' ?>>
                <summary><?= $t('Review policy') ?></summary>
                <?php if ($budget['error'] !== null): ?>
                    <p class="small note"><span class="pill pill--attention"><?= $t('invalid') ?></span> <?= TemplateRenderer::escape($budget['error']) ?></p>
                <?php endif; ?>
                <dl class="decision-facts">
                    <div><dt>attention_every_changes_required</dt><dd><?= TemplateRenderer::escape($budget['attention_every_changes_required'] === null ? ($unavailable ? $t('unavailable') : $t('none')) : (string) $budget['attention_every_changes_required']) ?>
                        <span class="faint"><?= $t('· source %s', $budget['source']) ?><?php if ($budget['allowed_min'] !== null && $budget['allowed_max'] !== null): ?> <?= $t('· allowed %d–%d', (int) $budget['allowed_min'], (int) $budget['allowed_max']) ?><?php endif; ?><?php if ($budget['applies_to_profiles'] !== []): ?> <?= $t('· profiles %s', implode(', ', $budget['applies_to_profiles'])) ?><?php endif; ?></span></dd></div>
                    <div><dt>reviewers</dt><dd><?php if ($budget['reviewers'] === null): ?><?= $unavailable ? $t('unavailable') : $t('preset <span class="faint">(each profile keeps its own reviewers)</span>') ?><?php else: ?><?php foreach ($budget['reviewers'] as $reviewer): ?><code class="decision-facts__chip"><?= TemplateRenderer::escape($reviewer) ?></code><?php endforeach; ?><?php endif; ?>
                        <span class="faint"><?= $t('· source %s', $budget['reviewers_source']) ?><?php if ($budget['reviewers_apply_to_profiles'] !== []): ?> <?= $t('· profiles %s', implode(', ', $budget['reviewers_apply_to_profiles'])) ?><?php endif; ?></span></dd></div>
                    <div><dt>required_reviewers</dt><dd><?php if ($budget['required_reviewers'] === null): ?><?= $unavailable ? $t('unavailable') : $t('none') ?><?php else: ?><?php foreach ($budget['required_reviewers'] as $reviewer): ?><code class="decision-facts__chip"><?= TemplateRenderer::escape($reviewer) ?></code><?php endforeach; ?><?php endif; ?>
                        <span class="faint"><?= $t('· source %s', $budget['required_reviewers_source']) ?><?php if ($budget['required_reviewers_apply_to_profiles'] !== []): ?> <?= $t('· profiles %s', implode(', ', $budget['required_reviewers_apply_to_profiles'])) ?><?php endif; ?></span></dd></div>
                    <?php if ($budget['available_reviewers'] !== []): ?>
                        <div><dt>available_reviewers</dt><dd><?php foreach ($budget['available_reviewers'] as $reviewer): ?><code class="decision-facts__chip"><?= TemplateRenderer::escape($reviewer) ?></code><?php endforeach; ?></dd></div>
                    <?php endif; ?>
                </dl>
            </details>
        </section>
    <?php endif; ?>

    <?php if ($decisionCard->remoteAcceptance !== []): ?>
        <div class="panel" data-remote-acceptance>
            <h3><?= $t('Proposed GitHub Actions coverage') ?></h3>
            <p class="small note"><?= $t('Approving this Contract accepts the mapping from command to job and steps. Verification is still required.') ?></p>
            <?php foreach ($decisionCard->remoteAcceptance as $line): ?>
                <p><code><?= TemplateRenderer::escape($line) ?></code></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php if ($decisionCard->validationPolicy !== null): ?>
        <section class="decision-card__validation-policy" data-validation-policy>
            <h4><?= $t('Validation policy') ?></h4>
            <p class="small"><?= $t('Pre-review validation:') ?></p>
            <ol class="small"><?php foreach ($decisionCard->validationPolicy['pre_review'] as $command): ?><li><code><?= TemplateRenderer::escape($command) ?></code></li><?php endforeach; ?></ol>
            <p class="small"><?= $t('Acceptance validation:') ?></p>
            <ol class="small"><?php foreach ($decisionCard->validationPolicy['acceptance'] as $command): ?><li><code><?= TemplateRenderer::escape($command) ?></code></li><?php endforeach; ?></ol>
        </section>
    <?php endif; ?>

    <div class="decision-card__grid">
        <section>
            <h4><?= $t('Why now') ?> <span class="pill pill--<?= TemplateRenderer::escape(Presentation::tone($decisionCard->whyNowKind)) ?>"><?= TemplateRenderer::escape($stateLabel($decisionCard->whyNowKind)) ?></span></h4>
            <p class="small"><?= TemplateRenderer::escape($decisionCard->whyNowSummary) ?></p>
            <?php if ($decisionCard->whyNowChanges !== []): ?>
                <ul class="small"><?php foreach ($decisionCard->whyNowChanges as $change): ?><li><?= TemplateRenderer::escape($change) ?></li><?php endforeach; ?></ul>
            <?php endif; ?>
        </section>
        <section>
            <h4><?= $t('May change') ?></h4>
            <?php if ($decisionCard->mayChange === []): ?>
                <p class="small faint"><?= $t('none listed') ?></p>
            <?php else: ?>
                <p><?php foreach ($decisionCard->mayChange as $path): ?><code class="decision-facts__chip"><?= TemplateRenderer::escape($path) ?></code><?php endforeach; ?></p>
            <?php endif; ?>
        </section>
        <section>
            <h4><?= $t('Out of scope') ?></h4>
            <?php if ($decisionCard->outOfScope === []): ?>
                <p class="small faint"><?= $t('none listed') ?></p>
            <?php else: ?>
                <ul class="small"><?php foreach ($decisionCard->outOfScope as $item): ?><li><?= TemplateRenderer::escape($item) ?></li><?php endforeach; ?></ul>
            <?php endif; ?>
        </section>
        <section>
            <h4><?= $t('Proof') ?></h4>
            <p class="small"><?= $t('Validation') ?> <span class="pill pill--<?= TemplateRenderer::escape(Presentation::tone($decisionCard->validationState)) ?>"><?= TemplateRenderer::escape($stateLabel($decisionCard->validationState)) ?></span>
                <?php if ($decisionCard->validationDetail !== null): ?> <?= TemplateRenderer::escape($decisionCard->validationDetail) ?><?php endif; ?></p>
            <?php if ($decisionCard->plannedValidation !== []): ?>
                <p class="small"><?= $t('Planned:') ?> <?php foreach ($decisionCard->plannedValidation as $command): ?><code class="decision-facts__chip"><?= TemplateRenderer::escape($command) ?></code><?php endforeach; ?></p>
            <?php endif; ?>
            <p class="small"><?= $t('Review') ?> <span class="pill pill--<?= TemplateRenderer::escape(Presentation::tone($decisionCard->reviewState)) ?>"><?= TemplateRenderer::escape($stateLabel($decisionCard->reviewState)) ?></span>
                <?php if ($decisionCard->reviewDetail !== null): ?> <?= TemplateRenderer::escape($decisionCard->reviewDetail) ?><?php endif; ?></p>
        </section>
    </div>



    <?php if ($decisionCard->unknown !== []): ?>
        <h4><?= $t('Not known to agent-loop') ?></h4>
        <ul class="small"><?php foreach ($decisionCard->unknown as $item): ?><li><?= TemplateRenderer::escape($item) ?></li><?php endforeach; ?></ul>
    <?php endif; ?>
</article>
