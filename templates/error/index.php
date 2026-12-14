<?php
use voku\AgentUi\View\TemplateRenderer;
/** @var array{status: int, heading: string, message: string, note?: ?string} $model */
/** @var \Closure(string, string|int...): string $t */
$t ??= TemplateRenderer::english();
$status = $model['status'];
$heading = $model['heading'];
$message = $model['message'];
$note = $model['note'] ?? null;
$title = $heading . ' · agent-ui';
$nav = null;
$projectLabel = null;
require __DIR__ . '/../layout/header.php';
?>
<div class="page-head">
    <span class="page-head__id"><?= (int) $status ?></span>
    <h1><?= TemplateRenderer::escape($heading) ?></h1>
</div>
<section class="panel panel--danger">
    <p data-error-message><?= TemplateRenderer::escape($message) ?></p>
    <p class="note"><?= $note !== null ? TemplateRenderer::escape($note) : $t('This is the UI reporting its own request handling. No owner state was read or changed.') ?></p>
</section>
<div class="btn-row">
    <a class="btn btn--primary" href="/"><?= $t('Overview') ?></a>
    <a class="btn" href="/board"><?= $t('Board') ?></a>
    <a class="btn" href="/setup"><?= $t('Setup') ?></a>
    <a class="btn" href="/knowledge"><?= $t('Knowledge') ?></a>
</div>
<?php require __DIR__ . '/../layout/footer.php'; ?>
