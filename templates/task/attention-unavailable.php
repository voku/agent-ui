<?php

use voku\AgentLoop\Execution\AttentionRequest;
use voku\AgentUi\Integration\AgentKanban\CardSnapshot;
use voku\AgentUi\View\TemplateRenderer;
$t ??= TemplateRenderer::english();
$plain ??= TemplateRenderer::englishPlainText();
$stateLabel ??= TemplateRenderer::englishStateLabel();

/** @var array{card: CardSnapshot, attention: AttentionRequest} $model */
$card = $model['card'];
$attention = $model['attention'];
$title = $card->id . ' · ' . $plain('Attention') . ' · agent-ui';
$nav = null;
$projectLabel = null;
require __DIR__ . '/../layout/header.php';
?>
<p class="crumbs"><a href="/board"><?= $t('Board') ?></a></p>

<div class="page-head">
    <p class="eyebrow"><?= $t('Task overview · %s', $card->id) ?></p>
    <h1><?= TemplateRenderer::escape($card->title) ?></h1>
</div>

<section class="panel panel--attention" role="status" aria-labelledby="decision-unavailable">
    <h2 id="decision-unavailable"><?= $t('Workflow projection unavailable') ?></h2>
    <p><?= $t('agent-loop cannot currently provide the canonical workflow state or next action.
        This view contains only independently observed execution Attention.
        No approval can be submitted until the current owner projection is available.') ?></p>
</section>

<section class="panel panel--attention" id="decision" aria-label="<?= $t('Observed human Attention') ?>">
    <h2><?= $t('Human Attention observed') ?></h2>
    <dl>
        <div><dt><?= $t('Task') ?></dt><dd><?= TemplateRenderer::escape($attention->taskId) ?></dd></div>
        <div><dt><?= $t('Attention') ?></dt><dd><?= TemplateRenderer::escape($attention->id) ?></dd></div>
        <div><dt><?= $t('Kind') ?></dt><dd><?= TemplateRenderer::escape($stateLabel($attention->kind->value)) ?></dd></div>
        <div><dt><?= $t('Stage') ?></dt><dd><?= TemplateRenderer::escape($attention->stageId ?? $plain('unspecified')) ?></dd></div>
    </dl>
    <p><?= TemplateRenderer::escape($attention->message) ?></p>
    <p class="note"><?= $t('This message is a read-only observation, not permission to resume execution.') ?></p>
</section>

<p><a class="btn" href="/board"><?= $t('Return to Board') ?></a></p>
<?php require __DIR__ . '/../layout/footer.php'; ?>
