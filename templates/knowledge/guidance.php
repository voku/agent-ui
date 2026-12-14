<?php
use voku\AgentLearning\Catalog\GuidanceProjection;
use voku\AgentUi\View\Presentation;
use voku\AgentUi\View\TemplateRenderer;
$t ??= TemplateRenderer::english();
$plain ??= TemplateRenderer::englishPlainText();
$stateLabel ??= TemplateRenderer::englishStateLabel();
/** @var array{guidance: GuidanceProjection} $model */
$guidance = $model['guidance'];
$title = $guidance->id . ' · ' . $plain('Guidance') . ' · agent-ui';
$nav = 'knowledge';
$projectLabel = $model['project_label'] ?? null;
require __DIR__ . '/../layout/header.php';
?>
<p class="crumbs"><a href="/knowledge"><?= $t('Knowledge') ?></a><span>/</span><?= TemplateRenderer::escape($guidance->type->value) ?></p>
<div class="page-head"><span class="page-head__id"><?= TemplateRenderer::escape($guidance->id) ?></span><h1><?= TemplateRenderer::escape(ucfirst($guidance->type->value)) ?></h1><p class="lede"><?= $t('Durable guidance projected by agent-learning, with its source lineage and observed usefulness kept visible.') ?></p></div>
<section class="panel<?= $guidance->type->value === 'constraint' ? ' panel--attention' : '' ?>">
    <div class="action__head"><span class="pill pill--<?= TemplateRenderer::escape(Presentation::tone($guidance->status)) ?>"><?= TemplateRenderer::escape($stateLabel($guidance->status)) ?></span><span class="provenance provenance--authority">Learning · <?= TemplateRenderer::escape($guidance->type->value) ?></span></div>
    <dl class="kv" style="margin-top:12px"><dt><?= $t('Source proposal') ?></dt><dd><a class="mono" href="/knowledge/proposals/<?= TemplateRenderer::escape($guidance->sourceProposalId) ?>"><?= TemplateRenderer::escape($guidance->sourceProposalId) ?></a></dd><dt><?= $t('Canonical target') ?></dt><dd><code><?= TemplateRenderer::escape($guidance->canonicalTarget ?? $plain('not recorded')) ?></code></dd></dl>
    <?php if ($guidance->type->value === 'constraint'): ?><p class="note"><?= $t('<strong>Hard constraint.</strong> This is intentionally not displayed as generic memory or advice.') ?></p><?php endif; ?>
</section>
<p class="eyebrow"><?= $t('Content') ?></p><section class="panel"><?php if ($guidance->content === null): ?><p class="empty"><?= $t('No safe content projection is available.') ?></p><?php else: ?><div class="codeblock"><pre><?= TemplateRenderer::escape($guidance->content) ?></pre></div><?php endif; ?></section>
<p class="eyebrow"><?= $t('Scope &amp; source findings') ?></p><div class="split"><section class="panel"><h2><?= $t('Scope') ?></h2><?php if ($guidance->scope === []): ?><p class="empty"><?= $t('No scope recorded.') ?></p><?php else: ?><div class="stack"><?php foreach ($guidance->scope as $scope): ?><code><?= TemplateRenderer::escape($scope) ?></code><?php endforeach; ?></div><?php endif; ?></section><section class="panel"><h2><?= $t('Finding lineage') ?></h2><?php if ($guidance->sourceFindingIds === []): ?><p class="empty"><?= $t('No finding lineage recorded.') ?></p><?php else: ?><div class="stack"><?php foreach ($guidance->sourceFindingIds as $id): ?><a class="mono" href="/knowledge/findings/<?= TemplateRenderer::escape($id) ?>"><?= TemplateRenderer::escape($id) ?></a><?php endforeach; ?></div><?php endif; ?></section></div>
<p class="eyebrow"><?= $t('Usefulness evidence') ?></p><section class="panel"><div class="grid"><div><p class="note"><?= $t('Selected') ?></p><p class="metric"><?= $guidance->usage->selected ?></p></div><div><p class="note"><?= $t('Applied') ?></p><p class="metric"><?= $guidance->usage->applied ?></p></div><div><p class="note"><?= $t('Helpful') ?></p><p class="metric"><?= $guidance->usage->helpful ?></p></div><div><p class="note"><?= $t('Irrelevant') ?></p><p class="metric"><?= $guidance->usage->irrelevant ?></p></div><div><p class="note"><?= $t('Harmful') ?></p><p class="metric"><?= $guidance->usage->harmful ?></p></div><div><p class="note"><?= $t('Violations') ?></p><p class="metric"><?= $guidance->usage->violationDetected ?></p></div></div><dl class="kv" style="margin-top:16px"><dt><?= $t('Eligible') ?></dt><dd><?= $guidance->usage->eligible ?></dd><dt><?= $t('Not used') ?></dt><dd><?= $guidance->usage->notUsed ?></dd><dt><?= $t('Unknown outcome') ?></dt><dd><?= $guidance->usage->unknown ?></dd><dt><?= $t('Validation success') ?></dt><dd><?= $guidance->usage->validationSuccess ?></dd></dl><?php if ($guidance->usage->taskIds !== []): ?><p class="note"><?= $t('Observed tasks') ?></p><div class="stack"><?php foreach ($guidance->usage->taskIds as $taskId): ?><a class="mono" href="/task/<?= TemplateRenderer::escape($taskId) ?>/learning"><?= TemplateRenderer::escape($taskId) ?></a><?php endforeach; ?></div><?php endif; ?><p class="note"><?= $t('These are Learning-owned outcome observations. They do not turn guidance into workflow authority or auto-retire it.') ?></p></section>
<?php require __DIR__ . '/../layout/footer.php'; ?>
