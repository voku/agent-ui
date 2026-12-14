<?php
use voku\AgentLearning\Catalog\FindingProjection;
use voku\AgentUi\Integration\AgentLearning\FindingPromotionSnapshot;
use voku\AgentUi\View\Presentation;
use voku\AgentUi\View\TemplateRenderer;
$t ??= TemplateRenderer::english();
$plain ??= TemplateRenderer::englishPlainText();
$stateLabel ??= TemplateRenderer::englishStateLabel();
/** @var array{finding: FindingProjection, promotion: ?FindingPromotionSnapshot, derived_notes?: list<array{note: \voku\AgentLearning\LearningNoteProjection, deliveries: list<string>}>} $model */
$finding = $model['finding'];
$promotion = $model['promotion'];
$derivedNotes = $model['derived_notes'] ?? [];
$title = $finding->id . ' · ' . $plain('Finding') . ' · agent-ui';
$nav = 'knowledge';
$projectLabel = $model['project_label'] ?? null;
require __DIR__ . '/../layout/header.php';
?>
<p class="crumbs"><a href="/knowledge"><?= $t('Knowledge') ?></a><span>/</span><?= $t('Finding') ?></p>
<div class="page-head"><span class="page-head__id"><?= TemplateRenderer::escape($finding->id) ?></span><h1><?= $t('Finding') ?></h1><p class="lede"><?= TemplateRenderer::escape($finding->observation) ?></p></div>
<section class="panel">
    <div class="action__head"><span class="pill pill--<?= TemplateRenderer::escape(Presentation::tone($finding->status)) ?>"><?= TemplateRenderer::escape($stateLabel($finding->status)) ?></span><span class="small faint"><?= TemplateRenderer::escape($finding->createdAt) ?></span></div>
    <dl class="kv" style="margin-top:12px"><dt><?= $t('Task') ?></dt><dd><a href="/task/<?= TemplateRenderer::escape($finding->taskId) ?>/learning"><?= TemplateRenderer::escape($finding->taskId) ?></a></dd><dt><?= $t('Session') ?></dt><dd class="mono"><?= TemplateRenderer::escape($finding->session) ?></dd><?php if ($finding->validatedConclusion !== null): ?><dt><?= $t('Validated conclusion') ?></dt><dd><?= TemplateRenderer::escape($finding->validatedConclusion) ?></dd><?php endif; ?></dl>
</section>
<?php if ($promotion !== null): ?>
    <?php // agent-learning decided this; the UI renders its verdict and its
          // blocker vocabulary, and offers no way to promote from here. ?>
    <p class="eyebrow" style="margin-top:20px"><?= $t('Will this be seen again?') ?></p>
    <section class="panel <?= $promotion->promotable ? 'panel--accent' : 'panel--attention' ?>" aria-label="<?= $t('Promotion readiness') ?>">
        <div class="action__head">
            <strong>
                <?php if ($promotion->promotable): ?>
                    <?= $t('This Finding can become a LearningNote') ?>

                <?php else: ?>
                    <?= $t('Nothing will ever surface this Finding') ?>

                <?php endif; ?>
            </strong>
            <span class="pill pill--neutral">agent-learning</span>
        </div>
        <?php if ($promotion->promotable): ?>
            <p class="small" style="margin-top:10px">
                <?= $t('It carries everything <code>LearningNoteService::prepare()</code> requires') ?>

                <?php if ($promotion->patternKey !== null): ?>
                    <?= $t('and would be filed under <code>%s</code>', $promotion->patternKey) ?>

                <?php endif; ?>.
                <?= $t('Promotion is still a human decision and is not offered here.') ?>

            </p>
        <?php else: ?>
            <p class="small" style="margin-top:10px">
                <?= $t('Only a LearningNote can be returned as a precedent to a later task. Until this Finding becomes one it
                is recorded and never read back, however good the lesson is.') ?>

            </p>
            <p class="small faint" style="margin:8px 0 0"><?= $t('agent-learning reports %d reason(s):', count($promotion->blockers)) ?></p>
            <div class="stack" style="margin-top:6px">
                <?php foreach ($promotion->blockers as $blocker): ?>
                    <p class="small" style="margin:0">
                        &bull; <?= TemplateRenderer::escape(FindingPromotionSnapshot::blockerLabel($blocker, $plain)) ?>
                        <span class="faint mono">(<?= TemplateRenderer::escape($blocker) ?>)</span>
                    </p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php if ($derivedNotes !== []): ?>
    <p class="eyebrow" style="margin-top:20px"><?= $t('Derived Learning Notes &amp; Downstream Reuse') ?></p>
    <section class="panel" aria-label="<?= $t('Derived Learning Notes') ?>">
        <div class="stack">
            <?php foreach ($derivedNotes as $derived): ?>
                <article>
                    <div class="action__head">
                        <span class="mono"><strong><?= TemplateRenderer::escape($derived['note']->id) ?></strong></span>
                        <span class="pill pill--ok"><?= $t('active note') ?></span>
                    </div>
                    <p style="margin:4px 0 0"><strong><?= TemplateRenderer::escape($derived['note']->content->title) ?></strong></p>
                    <p class="small" style="margin:2px 0 0"><?= TemplateRenderer::escape($derived['note']->content->guidance) ?></p>
                    <?php if ($derived['deliveries'] !== []): ?>
                        <p class="small note" style="margin-top:6px">
                            <strong><?= $t('Delivered to downstream tasks (Recall):') ?></strong>
                            <?php foreach ($derived['deliveries'] as $idx => $downstreamTaskId): ?>
                                <?= $idx > 0 ? ', ' : '' ?><a class="mono" href="/task/<?= TemplateRenderer::escape($downstreamTaskId) ?>/learning"><?= TemplateRenderer::escape($downstreamTaskId) ?></a>
                            <?php endforeach; ?>
                        </p>
                    <?php else: ?>
                        <p class="small faint" style="margin-top:4px"><?= $t('No subsequent tasks have been delivered this precedent yet.') ?></p>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>

<p class="eyebrow"><?= $t('Scope') ?></p><section class="panel"><?php if ($finding->scope === []): ?><p class="empty"><?= $t('No scope recorded.') ?></p><?php else: ?><div class="stack"><?php foreach ($finding->scope as $scope): ?><code><?= TemplateRenderer::escape($scope) ?></code><?php endforeach; ?></div><?php endif; ?></section>
<p class="eyebrow"><?= $t('Evidence') ?></p><section class="panel"><?php if ($finding->evidence === []): ?><p class="empty"><?= $t('No evidence references recorded.') ?></p><?php else: ?><div class="codeblock"><pre><?= TemplateRenderer::escape((string) json_encode($finding->evidence, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)) ?></pre></div><?php endif; ?><p class="note"><?= $t('Rendered from Learning\'s validated projection; agent-ui does not reinterpret evidence as acceptance.') ?></p></section>
<p class="eyebrow"><?= $t('Derived proposals') ?></p><section class="panel"><?php if ($finding->proposalIds === []): ?><p class="empty"><?= $t('No proposal is linked to this Finding.') ?></p><?php else: ?><div class="stack"><?php foreach ($finding->proposalIds as $id): ?><a class="mono" href="/knowledge/proposals/<?= TemplateRenderer::escape($id) ?>"><?= TemplateRenderer::escape($id) ?></a><?php endforeach; ?></div><?php endif; ?></section>
<?php require __DIR__ . '/../layout/footer.php'; ?>
