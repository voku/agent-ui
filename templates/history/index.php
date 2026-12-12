<?php
use voku\AgentUi\Feature\History\TaskActivity;
use voku\AgentUi\Integration\AgentLoop\TaskAuditSnapshot;
use voku\AgentUi\View\TemplateRenderer;
/** @var array{audit: TaskAuditSnapshot, activity: TaskActivity} $model */
$audit = $model['audit'];
$activity = $model['activity'];
$taskContext = $model['task_context'];
$title = $audit->taskId . ' · History · agent-ui';
$nav = null;
$projectLabel = null;
require __DIR__ . '/../layout/header.php';
?>
<p class="crumbs"><a href="/board">Board</a><span>/</span><a href="/task/<?= TemplateRenderer::escape($audit->taskId) ?>"><?= TemplateRenderer::escape($audit->taskId) ?></a><span>/</span>History</p>
<?php $taskNavCurrent = '/history'; require __DIR__ . '/../layout/task-context.php'; ?>
<div class="page-head">
    <h1>Task history</h1>
    <p class="lede">Newest first. Every entry is a timestamped fact read from an owner record — absence is left
        as absence rather than filled in with an inferred event.</p>
</div>

<?php if (!empty($model['decisions'])): ?>
    <p class="eyebrow">Contract decisions</p>
    <section class="panel">
        <p class="small">An associated explanation does not establish that anyone read or endorsed it.</p>
        <?php foreach (array_reverse($model['decisions']) as $row): ?>
            <details>
                <summary>
                    <strong>r<?= (int) $row['revision'] ?> · <?= TemplateRenderer::escape($row['outcome']) ?></strong>
                    <span class="pill pill--neutral"><?= TemplateRenderer::escape($row['association']) ?></span>
                    <?= TemplateRenderer::escape($row['goal']) ?>
                </summary>
                <p><?= TemplateRenderer::escape($row['actor'] ?? 'No recorded actor') ?> · <?= TemplateRenderer::escape($row['at'] ?? 'Time unknown') ?></p>
                <p>Reason · <?= TemplateRenderer::escape($row['reason'] ?? 'Not recorded') ?></p>
                <?php foreach ($row['delta'] ?? [] as $field => $delta): ?>
                    <strong><?= TemplateRenderer::escape($field) ?></strong>
                    <?php foreach (['added' => '+', 'removed' => '−'] as $side => $sign): ?>
                        <?php foreach ($delta[$side] as $entry): ?>
                            <div><code><?= $sign ?> <?= TemplateRenderer::escape($entry) ?></code></div>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                <?php endforeach; ?>
                <?php if ($row['association'] === 'associated'): ?>
                    <a href="/task/<?= rawurlencode($audit->taskId) ?>/explanation.html?digest=<?= rawurlencode($row['explanation_digest']) ?>">Open archived explanation</a>
                <?php endif; ?>
            </details>
        <?php endforeach; ?>
    </section>
<?php endif; ?>

<?php if ($activity->events === []): ?>
    <section class="panel"><p class="empty">No owner has published a timestamped fact for this task yet.</p></section>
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
    <p class="eyebrow">Known, but not placed in time</p>
    <section class="panel">
        <p class="note" style="margin-top:0">These facts belong to this task, and their owners either publish no time
            for them or publish something that does not name a moment. Putting them on the timeline would mean this page
            deciding when they happened, so each one is listed with what its owner said instead.</p>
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
