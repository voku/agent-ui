<?php
use voku\AgentUi\Feature\PromptWorkbench\PromptWorkbenchViewModel;
use voku\AgentUi\View\Presentation;
use voku\AgentUi\View\TemplateRenderer;

$t ??= TemplateRenderer::english();
$plain ??= TemplateRenderer::englishPlainText();
$stateLabel ??= TemplateRenderer::englishStateLabel();

/** @var array{workbench: PromptWorkbenchViewModel} $model */
$workbench = $model['workbench'];
$taskContext = $model['task_context'] ?? null;
// An owner token shows as a translated label only where the catalog has one, so an English page keeps the token.
$ownerState = static fn (string $token): string => $stateLabel($token) === TemplateRenderer::englishStateLabel()($token) ? $token : $stateLabel($token);
$title = $workbench->taskAware && $workbench->taskId !== null
    ? $workbench->taskId . ' · ' . $plain('Prompt Workbench') . ' · agent-ui'
    : $plain('Prompt Workbench') . ' · agent-ui';
$nav = 'prompts';
$projectLabel = $plain('deterministic prompt workbench');
require __DIR__ . '/../layout/header.php';
?>
<?php if ($workbench->taskAware && $workbench->taskId !== null): ?>
<p class="crumbs"><a href="/board"><?= $t('Board') ?></a><span>/</span><a href="/task/<?= TemplateRenderer::escape($workbench->taskId) ?>"><?= TemplateRenderer::escape($workbench->taskId) ?></a><span>/</span><?= $t('Prompts') ?></p>
<?php endif; ?>
<?php if ($taskContext !== null): ?>
<?php $taskNavCurrent = '/prompts'; require __DIR__ . '/../layout/task-context.php'; ?>
<?php endif; ?>
<div class="page-head">
    <h1><?= $t('Prompt Workbench') ?></h1>
    <p class="lede"><?= $t('Choose what you are trying to do, then compose a workflow-owned envelope with the explicitly selected Recall recipe. The UI owns presentation and deterministic composition, not workflow authority or recipe semantics.') ?></p>
</div>

<?php if ($workbench->context !== null): ?>
<p class="eyebrow"><?= $t('Current Recall context') ?></p>
<section class="panel">
    <dl class="facts">
        <div><dt><?= $t('Status') ?></dt><dd><?= TemplateRenderer::escape($ownerState($workbench->context->status)) ?></dd></div>
        <?php if ($workbench->context->explanation !== null): ?>
            <div><dt><?= $t('Compilation') ?></dt><dd><?= TemplateRenderer::escape($workbench->context->explanation->compilationId ?? $plain('unknown')) ?></dd></div>
            <div><dt><?= $t('Bundle') ?></dt><dd class="mono"><?= TemplateRenderer::escape($workbench->context->explanation->bundleSha256) ?></dd></div>
            <div><dt><?= $t('Selected guidance') ?></dt><dd><?= $workbench->context->selectedGuidanceCount() ?></dd></div>
            <div><dt><?= $t('Excluded guidance') ?></dt><dd><?= $workbench->context->excludedGuidanceCount() ?></dd></div>
        <?php endif; ?>
    </dl>
    <?php if ($workbench->context->problem !== null): ?><p class="note"><?= TemplateRenderer::escape($workbench->context->problem) ?></p><?php endif; ?>
</section>
<?php endif; ?>

<?php require __DIR__ . '/_form.php'; ?>

<?php require __DIR__ . '/../layout/footer.php'; ?>
