<?php
use voku\AgentLoop\Workflow\Transparency\ContextCoverage;
use voku\AgentUi\Integration\AgentKanban\CardSnapshot;
use voku\AgentUi\Integration\AgentRecallCompiler\ContextExplanationSnapshot;
use voku\AgentUi\View\Presentation;
use voku\AgentUi\View\TemplateRenderer;
$t ??= TemplateRenderer::english();
$plain ??= TemplateRenderer::englishPlainText();
$stateLabel ??= TemplateRenderer::englishStateLabel();

/** @var array{card: CardSnapshot, context: ContextExplanationSnapshot, coverage: ContextCoverage} $model */
$card = $model['card'];
$taskContext = $model['task_context'];
$context = $model['context'];
$coverage = $model['coverage'];
$explanation = $context->explanation;
$title = $card->id . ' · ' . $plain('Context & constraints') . ' · agent-ui';
$nav = null;
$projectLabel = null;
$selectedGuidance = $explanation === null ? [] : array_values(array_filter(
    $explanation->guidance,
    static fn ($guidance): bool => $guidance->selected,
));
$excludedGuidance = $explanation === null ? [] : array_values(array_filter(
    $explanation->guidance,
    static fn ($guidance): bool => !$guidance->selected,
));
$selectedItems = $explanation === null ? [] : array_values(array_filter(
    $explanation->items,
    static fn ($item): bool => $item->selected,
));
$excludedItems = $explanation === null ? [] : array_values(array_filter(
    $explanation->items,
    static fn ($item): bool => !$item->selected,
));
$interaction = $coverage->interaction->toArray();
$futureWork = $coverage->futureWork->toArray();
require __DIR__ . '/../layout/header.php';
?>
<p class="crumbs"><a href="/board"><?= $t('Board') ?></a><span>/</span><a href="/task/<?= TemplateRenderer::escape($card->id) ?>"><?= TemplateRenderer::escape($card->id) ?></a><span>/</span><?= $t('Context') ?></p>
<?php $taskNavCurrent = '/context'; require __DIR__ . '/../layout/task-context.php'; ?>
<div class="page-head">
    <h1><?= $t('Context &amp; constraints') ?></h1>
    <p class="lede"><?= $t('The exact persisted context Recall compiled for this task, plus agent-loop\'s owner-backed record of skipped and budget-omitted context. Opening this page never recompiles anything.') ?></p>
</div>

<p class="eyebrow"><?= $t('Recall selection') ?></p>
<?php if (!$context->isAvailable()): ?>
    <section class="panel <?= $context->status === ContextExplanationSnapshot::INVALID ? 'panel--danger' : 'panel--attention' ?>">
        <div class="action__head">
            <span class="pill pill--<?= $context->status === ContextExplanationSnapshot::INVALID ? 'blocked' : 'attention' ?>"><?= TemplateRenderer::escape($stateLabel($context->status)) ?></span>
            <strong><?= $t('Persisted context is not currently explainable') ?></strong>
        </div>
        <p class="muted"><?= match ($context->status) {
            ContextExplanationSnapshot::MISSING => $t('No persisted compiled context exists for this task. Viewing this page never recompiles Recall.'),
            ContextExplanationSnapshot::INVALID => $t('Persisted Recall context could not be verified. Recompile it through the Recall owner before relying on this context.'),
            default => TemplateRenderer::escape($context->problem ?? 'Context explanation unavailable.'),
        } ?></p>
        <p class="note"><?= $t('This is not interpreted as “no constraints” or “nothing was relevant”. The owning Recall state must become readable/current first.') ?></p>
    </section>
<?php else: ?>
    <section class="panel <?= $explanation->hasIntegrityFailures() ? 'panel--danger' : 'panel--accent' ?>">
        <div class="action__head">
            <span class="pill pill--<?= $explanation->hasIntegrityFailures() ? 'blocked' : 'ok' ?>"><?= $explanation->hasIntegrityFailures() ? $t('integrity problem') : $t('persisted & verified') ?></span>
            <span class="small faint"><?= $t('Recall compilation') ?> <span class="mono"><?= TemplateRenderer::escape($explanation->compilationId ?? $plain('unidentified')) ?></span></span>
        </div>
        <dl class="kv" style="margin-top:12px">
            <dt><?= $t('Bundle SHA-256') ?></dt><dd><code><?= TemplateRenderer::escape($explanation->bundleSha256) ?></code></dd>
            <dt><?= $t('Constraints') ?></dt><dd><?= count($explanation->constraints) ?></dd>
            <dt><?= $t('Selected guidance') ?></dt><dd><?= count($selectedGuidance) ?></dd>
            <dt><?= $t('Excluded guidance') ?></dt><dd><?= count($excludedGuidance) ?></dd>
        </dl>
        <p class="note"><?= $t('Recall selection is derived context. It does not approve scope, validation, review, or workflow transitions.') ?></p>
    </section>

    <?php if ($explanation->integrityFailures !== [] || $explanation->warnings !== []): ?>
        <section class="panel panel--danger stack" style="margin-top:12px">
            <h2><?= $t('Integrity &amp; warnings') ?></h2>
            <?php foreach ($explanation->integrityFailures as $failure): ?>
                <p style="margin:0"><strong><?= $t('Integrity:') ?></strong> <?= TemplateRenderer::escape($failure) ?></p>
            <?php endforeach; ?>
            <?php foreach ($explanation->warnings as $warning): ?>
                <p style="margin:0"><strong><?= $t('Warning:') ?></strong> <?= TemplateRenderer::escape($warning) ?></p>
            <?php endforeach; ?>
            <p class="note"><?= $t('Stale or damaged persisted context remains inspectable here, but never looks current.') ?></p>
        </section>
    <?php endif; ?>
<?php endif; ?>

<p class="eyebrow"><?= $t('Hard constraints') ?></p>
<section class="stack">
    <?php if ($explanation === null || $explanation->constraints === []): ?>
        <div class="panel"><p class="empty"><?= $t('No persisted hard-constraint selection is available for this task.') ?></p></div>
    <?php else: ?>
        <?php foreach ($explanation->constraints as $constraint): ?>
            <article class="panel panel--accent">
                <div class="action__head">
                    <span class="pill pill--attention"><?= $t('hard constraint') ?></span>
                    <strong class="mono"><?= TemplateRenderer::escape($constraint->id) ?></strong>
                </div>
                <dl class="kv" style="margin-top:12px">
                    <dt><?= $t('Engine') ?></dt><dd><?= TemplateRenderer::escape($constraint->engine) ?></dd>
                    <dt><?= $t('Rule') ?></dt><dd><code><?= TemplateRenderer::escape($constraint->ruleIdentifier) ?></code></dd>
                    <dt><?= $t('Source proposal') ?></dt><dd><?php if (str_starts_with($constraint->sourceProposal, 'proposal.')): ?><a class="mono" href="/knowledge/proposals/<?= TemplateRenderer::escape($constraint->sourceProposal) ?>"><?= TemplateRenderer::escape($constraint->sourceProposal) ?></a><?php else: ?><?= TemplateRenderer::escape($constraint->sourceProposal) ?><?php endif; ?></dd>
                    <dt><?= $t('Status') ?></dt><dd><?= TemplateRenderer::escape($constraint->status ?? $plain('metadata not persisted')) ?></dd>
                    <dt><?= $t('Scope') ?></dt><dd><?= TemplateRenderer::escape($constraint->scope === null ? $plain('metadata not persisted') : implode(', ', $constraint->scope)) ?></dd>
                    <dt><?= $t('Validation') ?></dt><dd><?= TemplateRenderer::escape($constraint->validationCommands === null ? $plain('metadata not persisted') : implode(' · ', $constraint->validationCommands)) ?></dd>
                    <dt><?= $t('Tags') ?></dt><dd><?= TemplateRenderer::escape($constraint->tags === null ? $plain('metadata not persisted') : implode(', ', $constraint->tags)) ?></dd>
                </dl>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>
</section>

<p class="eyebrow"><?= $t('Selected guidance') ?></p>
<section class="stack">
    <?php if ($selectedGuidance === []): ?>
        <div class="panel"><p class="empty"><?= $t('No guidance is recorded as selected in the persisted Recall explanation.') ?></p></div>
    <?php else: ?>
        <?php foreach ($selectedGuidance as $guidance): ?>
            <?php $stats = $explanation?->outcomeStats[$guidance->guidanceId] ?? null; ?>
            <article class="panel">
                <div class="action__head">
                    <span class="pill pill--ok"><?= TemplateRenderer::escape($guidance->guidanceType->value) ?></span>
                    <strong class="mono"><?= TemplateRenderer::escape($guidance->guidanceId) ?></strong>
                </div>
                <dl class="kv" style="margin-top:12px">
                    <dt><?= $t('Why selected') ?></dt><dd><?= TemplateRenderer::escape($guidance->selectionReason?->value ?? $plain('owner reason unavailable')) ?></dd>
                    <dt><?= $t('Source proposal') ?></dt><dd><?php if ($guidance->sourceProposal !== null && str_starts_with($guidance->sourceProposal, 'proposal.')): ?><a class="mono" href="/knowledge/proposals/<?= TemplateRenderer::escape($guidance->sourceProposal) ?>"><?= TemplateRenderer::escape($guidance->sourceProposal) ?></a><?php else: ?><?= TemplateRenderer::escape($guidance->sourceProposal ?? $plain('not recorded')) ?><?php endif; ?></dd>
                    <dt><?= $t('Task files') ?></dt><dd><?= TemplateRenderer::escape($guidance->taskFiles === [] ? $plain('none recorded') : implode(', ', $guidance->taskFiles)) ?></dd>
                    <?php if ($stats !== null): ?>
                        <dt><?= $t('Outcome evidence') ?></dt><dd><?= $t('%d selected · %d helpful · %d irrelevant · %d harmful · %d violations', $stats['selected_count'], $stats['helpful_count'], $stats['irrelevant_count'], $stats['harmful_count'], $stats['violation_detected_count']) ?></dd>
                    <?php endif; ?>
                </dl>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>
</section>

<p class="eyebrow"><?= $t('Considered but not selected') ?></p>
<section class="stack">
    <?php if ($excludedGuidance === []): ?>
        <div class="panel"><p class="empty"><?= $t('No excluded guidance decisions are persisted for this task.') ?></p></div>
    <?php else: ?>
        <?php foreach ($excludedGuidance as $guidance): ?>
            <article class="panel">
                <div class="action__head">
                    <span class="pill pill--neutral"><?= TemplateRenderer::escape($guidance->guidanceType->value) ?></span>
                    <strong class="mono"><?= TemplateRenderer::escape($guidance->guidanceId) ?></strong>
                </div>
                <dl class="kv" style="margin-top:12px">
                    <dt><?= $t('Eligible') ?></dt><dd><?= $guidance->eligible ? $t('yes') : $t('no') ?></dd>
                    <dt><?= $t('Why not') ?></dt><dd><?= TemplateRenderer::escape($guidance->exclusionReason?->value ?? $plain('owner reason unavailable')) ?></dd>
                    <dt><?= $t('Source proposal') ?></dt><dd><?php if ($guidance->sourceProposal !== null && str_starts_with($guidance->sourceProposal, 'proposal.')): ?><a class="mono" href="/knowledge/proposals/<?= TemplateRenderer::escape($guidance->sourceProposal) ?>"><?= TemplateRenderer::escape($guidance->sourceProposal) ?></a><?php else: ?><?= TemplateRenderer::escape($guidance->sourceProposal ?? $plain('not recorded')) ?><?php endif; ?></dd>
                    <dt><?= $t('Task files') ?></dt><dd><?= TemplateRenderer::escape($guidance->taskFiles === [] ? $plain('none recorded') : implode(', ', $guidance->taskFiles)) ?></dd>
                </dl>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>
</section>

<p class="eyebrow"><?= $t('Context facts') ?></p>
<section class="stack">
    <?php if ($selectedItems === []): ?>
        <div class="panel"><p class="empty"><?= $t('No selected context explanation items are persisted.') ?></p></div>
    <?php else: ?>
        <?php foreach ($selectedItems as $item): ?>
            <article class="panel">
                <div class="action__head">
                    <span class="pill pill--<?= TemplateRenderer::escape(Presentation::tone($item->state->value)) ?>"><?= TemplateRenderer::escape($stateLabel($item->state->value)) ?></span>
                    <strong><?= TemplateRenderer::escape($item->what) ?></strong>
                </div>
                <dl class="kv" style="margin-top:12px">
                    <dt><?= $t('Kind') ?></dt><dd><?= TemplateRenderer::escape($item->kind) ?></dd>
                    <dt><?= $t('Why') ?></dt><dd><?= TemplateRenderer::escape($item->why) ?></dd>
                    <dt><?= $t('How') ?></dt><dd><?= TemplateRenderer::escape($item->how) ?></dd>
                    <dt><?= $t('Authority') ?></dt><dd><?= TemplateRenderer::escape($item->authority) ?></dd>
                    <dt><?= $t('Intended use') ?></dt><dd><?= TemplateRenderer::escape($item->use) ?></dd>
                    <?php if ($item->kind === 'learning_precedent' && $item->subjectId !== null): ?>
                        <dt><?= $t('Precedent') ?></dt><dd class="mono"><?= TemplateRenderer::escape($item->subjectId) ?></dd>
                    <?php endif; ?>
                    <dt><?= $t('Source') ?></dt><dd><?php if ($item->sourceRef !== null && str_starts_with($item->sourceRef, 'finding.')): ?><a class="mono" href="/knowledge/findings/<?= TemplateRenderer::escape($item->sourceRef) ?>"><?= TemplateRenderer::escape($item->sourceRef) ?></a><?php elseif ($item->sourceRef !== null && str_starts_with($item->sourceRef, 'proposal.')): ?><a class="mono" href="/knowledge/proposals/<?= TemplateRenderer::escape($item->sourceRef) ?>"><?= TemplateRenderer::escape($item->sourceRef) ?></a><?php else: ?><?= TemplateRenderer::escape($item->sourceRef ?? $plain('not recorded')) ?><?php endif; ?></dd>
                    <dt><?= $t('Evidence') ?></dt><dd><?= TemplateRenderer::escape($item->evidenceIds === [] ? $plain('none recorded') : implode(', ', $item->evidenceIds)) ?></dd>
                </dl>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>
</section>

<p class="eyebrow"><?= $t('Skipped, omitted &amp; uncertain') ?></p>
<div class="grid">
    <section class="panel">
        <h2><?= $t('Recall items not selected') ?></h2>
        <?php if ($excludedItems === []): ?>
            <p class="empty"><?= $t('None recorded.') ?></p>
        <?php else: ?>
            <div class="stack">
                <?php foreach ($excludedItems as $item): ?>
                    <div>
                        <strong><?= TemplateRenderer::escape($item->what) ?></strong>
                        <p class="small muted" style="margin:2px 0 0"><?= TemplateRenderer::escape($item->whyNot ?? $plain('Recall did not persist a why-not reason.')) ?></p>
                        <p class="note" style="margin-top:2px"><?= $t('state %s · kind %s', $stateLabel($item->state->value), $item->kind) ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="panel">
        <h2><?= $t('Workflow context skipped') ?></h2>
        <?php if ($coverage->skipped === []): ?>
            <p class="empty"><?= $t('None recorded.') ?></p>
        <?php else: ?>
            <div class="stack">
                <?php foreach ($coverage->skipped as $skipped): ?>
                    <p class="small" style="margin:0"><?= TemplateRenderer::escape($skipped) ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <p class="note"><?= $t('These are agent-loop\'s recorded missing/invalid inputs, not Recall exclusion decisions.') ?></p>
    </section>

    <section class="panel">
        <h2><?= $t('Context budget omitted') ?></h2>
        <?php if ($coverage->omitted === []): ?>
            <p class="empty"><?= $t('None recorded.') ?></p>
        <?php else: ?>
            <dl class="kv">
                <?php foreach ($coverage->omitted as $omission): ?>
                    <dt><?= TemplateRenderer::escape($omission->category) ?></dt><dd><?= $t('%d omitted', $omission->count) ?></dd>
                <?php endforeach; ?>
            </dl>
        <?php endif; ?>
        <p class="note"><?= $t('Budget omission means “not included”, never “not relevant”.') ?></p>
    </section>
</div>

<p class="eyebrow"><?= $t('Context policy') ?></p>
<div class="grid">
    <section class="panel">
        <h2><?= $t('Human explanation policy') ?></h2>
        <dl class="kv">
            <dt><?= $t('Mode') ?></dt><dd><?= TemplateRenderer::escape($interaction['human_explanations']) ?></dd>
            <dt><?= $t('Interactive') ?></dt><dd><?= TemplateRenderer::escape($interaction['interactive_behavior']) ?></dd>
            <dt><?= $t('Unattended') ?></dt><dd><?= TemplateRenderer::escape($interaction['unattended_behavior']) ?></dd>
            <dt><?= $t('Authority decisions') ?></dt><dd><?= TemplateRenderer::escape($interaction['authority_bearing_decisions']) ?></dd>
        </dl>
    </section>
    <section class="panel">
        <h2><?= $t('Future-work policy') ?></h2>
        <dl class="kv">
            <dt><?= $t('Mode') ?></dt><dd><?= TemplateRenderer::escape($futureWork['mode']) ?></dd>
            <dt><?= $t('Follow-up ceiling') ?></dt><dd><?= $futureWork['max_follow_up_slices'] ?></dd>
            <dt><?= $t('Current scope expansion') ?></dt><dd><?= TemplateRenderer::escape($futureWork['current_contract_scope_expansion']) ?></dd>
            <dt><?= $t('Follow-up authority') ?></dt><dd><?= TemplateRenderer::escape($futureWork['follow_up_authority']) ?></dd>
        </dl>
    </section>
</div>

<?php require __DIR__ . '/../layout/footer.php'; ?>
