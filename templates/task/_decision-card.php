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
?>
<article class="decision-card" aria-label="<?= TemplateRenderer::escape($decisionCard->title) ?>">
    <p class="provenance provenance--authority">agent-loop · decision card</p>
    <h3 class="decision-card__title" lang="<?= TemplateRenderer::escape($decisionCard->language) ?>"><?= TemplateRenderer::escape($decisionCard->title) ?></h3>
    <?php if ($decisionCard->language !== $decisionCard->requestedLanguage): ?>
        <p class="small note">agent-loop wrote this card in <code><?= TemplateRenderer::escape($decisionCard->language) ?></code>; <code><?= TemplateRenderer::escape($decisionCard->requestedLanguage) ?></code> was requested. The text is shown as the owner wrote it.</p>
    <?php endif; ?>

    <?php if ($decisionCard->question !== null || $decisionCard->goal !== null || $decisionCard->blocked !== null): ?>
        <dl class="decision-card__lead" lang="<?= TemplateRenderer::escape($decisionCard->language) ?>" data-decision-first>
            <?php if ($decisionCard->question !== null): ?>
                <div class="decision-card__question"><dt>Decision</dt><dd><?= TemplateRenderer::escape($decisionCard->question) ?></dd></div>
            <?php endif; ?>
            <?php if ($decisionCard->goal !== null): ?>
                <div><dt>Goal</dt><dd><?= TemplateRenderer::escape($decisionCard->goal) ?></dd></div>
            <?php endif; ?>
            <?php if ($decisionCard->blocked !== null): ?>
                <div><dt>Blocked</dt><dd><?= TemplateRenderer::escape($decisionCard->blocked) ?></dd></div>
            <?php endif; ?>
        </dl>
    <?php endif; ?>

    <p class="decision-card__authorizes"><strong><?= TemplateRenderer::escape($decisionCard->authorizes) ?></strong></p>

    <?php if ($decisionCard->choices !== []): ?>
        <h4>Choices</h4>
        <ul class="decision-card__choices">
            <?php foreach ($decisionCard->choices as $index => $choice): ?>
                <li>
                    <strong><?= TemplateRenderer::escape($choice['label']) ?></strong>
                    <span class="small"><?= TemplateRenderer::escape($choice['effect']) ?></span>
                    <?php if ($choice['command'] !== null): ?>
                        <?php $choiceDomId = $decisionCardDomId . '-choice-' . $index; ?>
                        <div class="codeblock">
                            <pre id="<?= TemplateRenderer::escape($choiceDomId) ?>"><?= TemplateRenderer::escape($choice['command']) ?></pre>
                            <button type="button" class="copy" hidden data-copy-target="<?= TemplateRenderer::escape($choiceDomId) ?>">Copy</button>
                        </div>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <h4 class="decision-card__details-heading">Details</h4>
    <?php if ($decisionCard->proposedOutcomesUnreadable): ?>
        <p class="small note" data-proposed-outcomes-unreadable><span class="pill pill--attention">unreadable</span> agent-loop sent proposed outcomes (acceptance criteria and behavior anchors) in a shape agent-ui does not read. Read them with agent-loop's own decision output before you answer.</p>
    <?php elseif ($decisionCard->proposedOutcomes !== null): ?>
        <?php $outcomes = $decisionCard->proposedOutcomes; ?>
        <section class="decision-card__outcomes" lang="<?= TemplateRenderer::escape($decisionCard->language) ?>" data-proposed-outcomes>
            <h4>Proposed outcomes <span class="pill pill--<?= TemplateRenderer::escape(Presentation::tone($outcomes['state'])) ?>"><?= TemplateRenderer::escape(Presentation::label($outcomes['state'])) ?></span> <span class="small faint">not verified</span></h4>
            <h5>Acceptance criteria</h5>
            <?php if ($outcomes['acceptance_criteria'] === []): ?>
                <p class="small faint">none declared</p>
            <?php else: ?>
                <ul class="small" data-acceptance-criteria><?php foreach ($outcomes['acceptance_criteria'] as $criterion): ?><li><?= TemplateRenderer::escape($criterion) ?></li><?php endforeach; ?></ul>
            <?php endif; ?>
            <h5>Declared behavior anchors</h5>
            <?php if ($outcomes['behavior_anchors'] === []): ?>
                <p class="small faint">none declared</p>
            <?php else: ?>
                <ul class="small" data-behavior-anchors><?php foreach ($outcomes['behavior_anchors'] as $anchor): ?><li><?= TemplateRenderer::escape($anchor) ?></li><?php endforeach; ?></ul>
            <?php endif; ?>
            <?php if ($outcomes['previous'] !== null): ?>
                <?php $previous = $outcomes['previous']; ?>
                <div data-previous-contract-declaration>
                    <h5>Previous Contract declaration <span class="small faint">revision <?= (int) $previous['revision'] ?> · not runtime evidence · approval metadata: <?= $previous['recorded_as_approved'] ? 'recorded as approved' : 'not recorded as approved' ?></span></h5>
                    <?php if ($outcomes['criteria_unchanged_since_previous_revision'] !== null): ?>
                        <p class="small">Acceptance criteria unchanged since revision <?= (int) $previous['revision'] ?>: <strong><?= $outcomes['criteria_unchanged_since_previous_revision'] ? 'yes' : 'no' ?></strong></p>
                    <?php endif; ?>
                    <p class="small">Previous acceptance criteria:</p>
                    <?php if ($previous['acceptance_criteria'] === []): ?>
                        <p class="small faint">none declared</p>
                    <?php else: ?>
                        <ul class="small"><?php foreach ($previous['acceptance_criteria'] as $criterion): ?><li><?= TemplateRenderer::escape($criterion) ?></li><?php endforeach; ?></ul>
                    <?php endif; ?>
                    <p class="small">Previous declared behavior anchors:</p>
                    <?php if ($previous['behavior_anchors'] === []): ?>
                        <p class="small faint">none declared</p>
                    <?php else: ?>
                        <ul class="small"><?php foreach ($previous['behavior_anchors'] as $anchor): ?><li><?= TemplateRenderer::escape($anchor) ?></li><?php endforeach; ?></ul>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <?php if ($outcomes['attributions'] !== []): ?>
                <h5>Contract attribution text <span class="small faint">self-asserted; identity and intent are not authenticated</span></h5>
                <ul class="small" data-owner-attributions><?php foreach ($outcomes['attributions'] as $attribution): ?><li>revision <?= (int) $attribution['revision'] ?> <code><?= TemplateRenderer::escape($attribution['source']) ?></code>: <?= TemplateRenderer::escape($attribution['value']) ?></li><?php endforeach; ?></ul>
            <?php endif; ?>
            <?php if ($outcomes['owner_note_review'] !== null): ?>
                <h5>Clarification before approval</h5>
                <p class="small" data-owner-note-review><?= TemplateRenderer::escape($outcomes['owner_note_review']['guidance']) ?></p>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($decisionCard->subject !== [] || $decisionCard->surfaces !== []): ?>
        <dl class="decision-facts">
            <?php foreach ($decisionCard->subject as $fact): ?>
                <div><dt><?= TemplateRenderer::escape($fact['label']) ?></dt><dd><?= TemplateRenderer::escape($fact['value']) ?></dd></div>
            <?php endforeach; ?>
            <?php if ($decisionCard->surfaces !== []): ?>
                <div><dt>surfaces</dt><dd><?php foreach ($decisionCard->surfaces as $surface): ?><code class="decision-facts__chip"><?= TemplateRenderer::escape($surface) ?></code><?php endforeach; ?></dd></div>
            <?php endif; ?>
        </dl>
    <?php endif; ?>

    <?php if ($decisionCard->reviewBudget !== null): ?>
        <?php
        $budget = $decisionCard->reviewBudget;
        // With an owner error the section could not be read, so a null value is unknown, not "none".
        // Without one, a null reviewers list is the owner's "preset": each profile keeps its own reviewers.
        $unavailable = $budget['error'] !== null;
        ?>
        <section class="decision-card__review-policy" data-review-budget>
            <h4>Review policy</h4>
            <?php if ($budget['error'] !== null): ?>
                <p class="small note"><span class="pill pill--attention">invalid</span> <?= TemplateRenderer::escape($budget['error']) ?></p>
            <?php endif; ?>
            <dl class="decision-facts">
                <div><dt>attention_every_changes_required</dt><dd><?= TemplateRenderer::escape($budget['attention_every_changes_required'] === null ? ($unavailable ? 'unavailable' : 'none') : (string) $budget['attention_every_changes_required']) ?>
                    <span class="faint">· source <?= TemplateRenderer::escape($budget['source']) ?><?php if ($budget['allowed_min'] !== null && $budget['allowed_max'] !== null): ?> · allowed <?= (int) $budget['allowed_min'] ?>–<?= (int) $budget['allowed_max'] ?><?php endif; ?><?php if ($budget['applies_to_profiles'] !== []): ?> · profiles <?= TemplateRenderer::escape(implode(', ', $budget['applies_to_profiles'])) ?><?php endif; ?></span></dd></div>
                <div><dt>reviewers</dt><dd><?php if ($budget['reviewers'] === null): ?><?= $unavailable ? 'unavailable' : 'preset <span class="faint">(each profile keeps its own reviewers)</span>' ?><?php else: ?><?php foreach ($budget['reviewers'] as $reviewer): ?><code class="decision-facts__chip"><?= TemplateRenderer::escape($reviewer) ?></code><?php endforeach; ?><?php endif; ?>
                    <span class="faint">· source <?= TemplateRenderer::escape($budget['reviewers_source']) ?><?php if ($budget['reviewers_apply_to_profiles'] !== []): ?> · profiles <?= TemplateRenderer::escape(implode(', ', $budget['reviewers_apply_to_profiles'])) ?><?php endif; ?></span></dd></div>
                <div><dt>required_reviewers</dt><dd><?php if ($budget['required_reviewers'] === null): ?><?= $unavailable ? 'unavailable' : 'none' ?><?php else: ?><?php foreach ($budget['required_reviewers'] as $reviewer): ?><code class="decision-facts__chip"><?= TemplateRenderer::escape($reviewer) ?></code><?php endforeach; ?><?php endif; ?>
                    <span class="faint">· source <?= TemplateRenderer::escape($budget['required_reviewers_source']) ?><?php if ($budget['required_reviewers_apply_to_profiles'] !== []): ?> · profiles <?= TemplateRenderer::escape(implode(', ', $budget['required_reviewers_apply_to_profiles'])) ?><?php endif; ?></span></dd></div>
                <?php if ($budget['available_reviewers'] !== []): ?>
                    <div><dt>available_reviewers</dt><dd><?php foreach ($budget['available_reviewers'] as $reviewer): ?><code class="decision-facts__chip"><?= TemplateRenderer::escape($reviewer) ?></code><?php endforeach; ?></dd></div>
                <?php endif; ?>
            </dl>
        </section>
    <?php endif; ?>

    <div class="decision-card__grid">
        <section>
            <h4>Why now <span class="pill pill--<?= TemplateRenderer::escape(Presentation::tone($decisionCard->whyNowKind)) ?>"><?= TemplateRenderer::escape(Presentation::label($decisionCard->whyNowKind)) ?></span></h4>
            <p class="small"><?= TemplateRenderer::escape($decisionCard->whyNowSummary) ?></p>
            <?php if ($decisionCard->whyNowChanges !== []): ?>
                <ul class="small"><?php foreach ($decisionCard->whyNowChanges as $change): ?><li><?= TemplateRenderer::escape($change) ?></li><?php endforeach; ?></ul>
            <?php endif; ?>
        </section>
        <section>
            <h4>May change</h4>
            <?php if ($decisionCard->mayChange === []): ?>
                <p class="small faint">none listed</p>
            <?php else: ?>
                <p><?php foreach ($decisionCard->mayChange as $path): ?><code class="decision-facts__chip"><?= TemplateRenderer::escape($path) ?></code><?php endforeach; ?></p>
            <?php endif; ?>
        </section>
        <section>
            <h4>Out of scope</h4>
            <?php if ($decisionCard->outOfScope === []): ?>
                <p class="small faint">none listed</p>
            <?php else: ?>
                <ul class="small"><?php foreach ($decisionCard->outOfScope as $item): ?><li><?= TemplateRenderer::escape($item) ?></li><?php endforeach; ?></ul>
            <?php endif; ?>
        </section>
        <section>
            <h4>Proof</h4>
            <p class="small">Validation <span class="pill pill--<?= TemplateRenderer::escape(Presentation::tone($decisionCard->validationState)) ?>"><?= TemplateRenderer::escape(Presentation::label($decisionCard->validationState)) ?></span>
                <?php if ($decisionCard->validationDetail !== null): ?> <?= TemplateRenderer::escape($decisionCard->validationDetail) ?><?php endif; ?></p>
            <?php if ($decisionCard->plannedValidation !== []): ?>
                <p class="small">Planned: <?php foreach ($decisionCard->plannedValidation as $command): ?><code class="decision-facts__chip"><?= TemplateRenderer::escape($command) ?></code><?php endforeach; ?></p>
            <?php endif; ?>
            <p class="small">Review <span class="pill pill--<?= TemplateRenderer::escape(Presentation::tone($decisionCard->reviewState)) ?>"><?= TemplateRenderer::escape(Presentation::label($decisionCard->reviewState)) ?></span>
                <?php if ($decisionCard->reviewDetail !== null): ?> <?= TemplateRenderer::escape($decisionCard->reviewDetail) ?><?php endif; ?></p>
        </section>
    </div>



    <?php if ($decisionCard->unknown !== []): ?>
        <h4>Not known to agent-loop</h4>
        <ul class="small"><?php foreach ($decisionCard->unknown as $item): ?><li><?= TemplateRenderer::escape($item) ?></li><?php endforeach; ?></ul>
    <?php endif; ?>
</article>
