<?php
use voku\AgentUi\Feature\History\TaskActivity;
use voku\AgentUi\Integration\AgentLoop\TaskAuditSnapshot;
use voku\AgentUi\View\TemplateRenderer;
$t ??= TemplateRenderer::english();
$plain ??= TemplateRenderer::englishPlainText();
$stateLabel ??= TemplateRenderer::englishStateLabel();
/** @var array{audit: TaskAuditSnapshot, activity: TaskActivity} $model */
$audit = $model['audit'];
$activity = $model['activity'];
$taskContext = $model['task_context'];
$title = $audit->taskId . ' · ' . $plain('History') . ' · agent-ui';
$nav = null;
$projectLabel = null;
require __DIR__ . '/../layout/header.php';
?>
<p class="crumbs"><a href="/board"><?= $t('Board') ?></a><span>/</span><a href="/task/<?= TemplateRenderer::escape($audit->taskId) ?>"><?= TemplateRenderer::escape($audit->taskId) ?></a><span>/</span><?= $t('History') ?></p>
<?php $taskNavCurrent = '/history'; require __DIR__ . '/../layout/task-context.php'; ?>
<div class="page-head">
    <h1><?= $t('Task history') ?></h1>
    <p class="lede"><?= $t('Newest first. Every entry is a timestamped fact read from an owner record — absence is left
        as absence rather than filled in with an inferred event.') ?></p>
</div>

<?php if (!empty($model['decisions'])): ?>
    <p class="eyebrow"><?= $t('Contract decisions') ?></p>
    <section class="panel">
        <p class="small"><?= $t('An associated explanation does not establish that anyone read or endorsed it.') ?></p>
        <?php foreach (array_reverse($model['decisions']) as $row): ?>
<?php
            // The outcome is the owner's token; only a translated label replaces it, so an English page keeps the token.
            $outcome = $stateLabel($row['outcome']) === TemplateRenderer::englishStateLabel()($row['outcome']) ? $row['outcome'] : $stateLabel($row['outcome']);
?>
            <details>
                <summary>
                    <strong><?= $t('r%d · %s', (int) $row['revision'], $outcome) ?></strong>
                    <span class="pill pill--neutral"><?= TemplateRenderer::escape($stateLabel($row['association'])) ?></span>
                    <?= TemplateRenderer::escape($row['goal']) ?>
                </summary>
                <p><?= TemplateRenderer::escape($row['actor'] ?? $plain('No recorded actor')) ?> · <?= TemplateRenderer::escape($row['at'] ?? $plain('Time unknown')) ?></p>
                <p><?= $t('Reason · %s', $row['reason'] ?? $plain('Not recorded')) ?></p>
                <?php foreach ($row['delta'] ?? [] as $field => $delta): ?>
                    <strong><?= TemplateRenderer::escape($field) ?></strong>
                    <?php foreach (['added' => '+', 'removed' => '−'] as $side => $sign): ?>
                        <?php foreach ($delta[$side] as $entry): ?>
                            <div><code><?= $sign ?> <?= TemplateRenderer::escape($entry) ?></code></div>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                <?php endforeach; ?>
                <?php if ($row['association'] === 'associated'): ?>
                    <a href="/task/<?= rawurlencode($audit->taskId) ?>/explanation.html?digest=<?= rawurlencode($row['explanation_digest']) ?>"><?= $t('Open archived explanation') ?></a>
                <?php endif; ?>
            </details>
        <?php endforeach; ?>
    </section>
<?php endif; ?>

<?php if ($activity->events === []): ?>
    <section class="panel"><p class="empty"><?= $t('No owner has published a timestamped fact for this task yet.') ?></p></section>
<?php else: ?>
    <section class="panel">
        <ol class="timeline">
            <?php foreach ($activity->events as $event): ?>
                <li>
                    <span class="timeline__when"><?= TemplateRenderer::escape($event->at) ?></span>
                    <span class="pill pill--neutral" style="margin-left:8px"><?= TemplateRenderer::escape($event->kind) ?></span>
                    <p class="timeline__title"><?= TemplateRenderer::escape($event->title) ?></p>
                    <p class="timeline__detail"><?= TemplateRenderer::escape($event->detail) ?></p>
                    <p class="provenance provenance--authority"><?= TemplateRenderer::escape($event->owner) ?></p>
                </li>
            <?php endforeach; ?>
        </ol>
    </section>
<?php endif; ?>

<?php if ($activity->untimed !== []): ?>
    <p class="eyebrow"><?= $t('Known, but not placed in time') ?></p>
    <section class="panel">
        <p class="note" style="margin-top:0"><?= $t('These facts belong to this task, and their owners either publish no time
            for them or publish something that does not name a moment. Putting them on the timeline would mean this page
            deciding when they happened, so each one is listed with what its owner said instead.') ?></p>
        <div class="stack untimed">
            <?php foreach ($activity->untimed as $fact): ?>
                <article>
                    <p class="provenance provenance--authority"><?= TemplateRenderer::escape($fact->owner) ?> · <?= TemplateRenderer::escape($fact->kind) ?></p>
                    <p class="timeline__title" style="margin-top:4px"><?= TemplateRenderer::escape($fact->title) ?></p>
                    <p class="timeline__detail"><?= TemplateRenderer::escape($fact->detail) ?></p>
                    <p class="note"><?= TemplateRenderer::escape($fact->missing) ?></p>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>

<?php require __DIR__ . '/../layout/footer.php'; ?>
