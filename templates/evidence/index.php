<?php
use voku\AgentUi\Integration\AgentLoop\TaskAuditSnapshot;
use voku\AgentUi\Integration\AgentLoop\WorkflowSnapshot;
use voku\AgentUi\View\Presentation;
use voku\AgentUi\View\TemplateRenderer;
$t ??= TemplateRenderer::english();
$plain ??= TemplateRenderer::englishPlainText();
$stateLabel ??= TemplateRenderer::englishStateLabel();
/** @var array{workflow: WorkflowSnapshot, audit: TaskAuditSnapshot} $model */
$workflow = $model['workflow'];
$taskContext = $model['task_context'];
$audit = $model['audit'];
$title = $workflow->taskId . ' · ' . $plain('Evidence') . ' · agent-ui';
$nav = null;
$projectLabel = null;
require __DIR__ . '/../layout/header.php';
?>
<p class="crumbs"><a href="/board"><?= $t('Board') ?></a><span>/</span><a href="/task/<?= TemplateRenderer::escape($workflow->taskId) ?>"><?= TemplateRenderer::escape($workflow->taskId) ?></a><span>/</span><?= $t('Evidence') ?></p>
<?php $taskNavCurrent = '/evidence'; require __DIR__ . '/../layout/task-context.php'; ?>
<div class="page-head">
    <h1><?= $t('Evidence &amp; audit') ?></h1>
    <p class="lede"><?= $t('Every fact below comes from an owner projection or store. Generated evidence stays evidence —
        it is not approval, and it is not workflow authority.') ?></p>
</div>

<p class="eyebrow"><?= $t('Contract') ?></p>
<section class="panel">
    <div class="action__head" style="margin-bottom:12px">
        <span class="pill pill--<?= TemplateRenderer::escape(Presentation::tone($audit->contractStatus)) ?>"><?= TemplateRenderer::escape($stateLabel($audit->contractStatus)) ?></span>
        <?php if ($audit->contractRevision !== null): ?>
            <span class="small faint"><?= $t('revision %d', (int) $audit->contractRevision) ?></span>
        <?php endif; ?>
    </div>
    <dl class="kv">
        <dt><?= $t('Goal') ?></dt><dd><?= TemplateRenderer::escape($audit->contractGoal ?? $plain('— none planned —')) ?></dd>
        <dt><?= $t('Approved by') ?></dt><dd><?= TemplateRenderer::escape($audit->approvalBy ?? $plain('not approved')) ?><?php if ($audit->approvalBy !== null && $audit->approvalDelegated): ?><?= $t(' (delegated approval, not a human approval)') ?><?php endif; ?></dd>
        <dt><?= $t('Approved at') ?></dt><dd><?= TemplateRenderer::escape($audit->approvalAt ?? $plain('not approved')) ?></dd>
    </dl>
</section>

<p class="eyebrow"><?= $t('Session, verification and recall') ?></p>
<div class="grid">
    <section class="panel">
        <h2><?= $t('Session') ?></h2>
        <dl class="kv">
            <dt><?= $t('Status') ?></dt><dd><span class="pill pill--<?= TemplateRenderer::escape(Presentation::tone($audit->sessionStatus)) ?>"><?= TemplateRenderer::escape($stateLabel($audit->sessionStatus)) ?></span></dd>
            <dt><?= $t('Active') ?></dt><dd><?= $t('%d of %d', (int) $audit->activeSessionCount, (int) $audit->sessionCount) ?></dd>
        </dl>
    </section>
    <section class="panel">
        <h2><?= $t('Verification') ?></h2>
        <dl class="kv">
            <dt><?= $t('Status') ?></dt><dd><span class="pill pill--<?= TemplateRenderer::escape(Presentation::tone($audit->verificationStatus)) ?>"><?= TemplateRenderer::escape($stateLabel($audit->verificationStatus)) ?></span></dd>
            <dt><?= $t('Receipt') ?></dt><dd><code><?= TemplateRenderer::escape($audit->verificationPath) ?></code></dd>
        </dl>
    </section>
    <section class="panel">
        <h2><?= $t('Recall') ?></h2>
        <dl class="kv">
            <dt><?= $t('Status') ?></dt><dd><span class="pill pill--<?= TemplateRenderer::escape(Presentation::tone($audit->recallStatus)) ?>"><?= TemplateRenderer::escape($stateLabel($audit->recallStatus)) ?></span></dd>
            <dt><?= $t('Outcome draft') ?></dt><dd><?= $audit->recallOutcomeDraft ? $t('present') : $t('none') ?></dd>
            <dt><?= $t('Logged outcomes') ?></dt><dd><?= (int) $audit->recallLoggedOutcomes ?></dd>
        </dl>
        <?php if ($audit->recallTaskFiles !== []): ?>
            <p class="note" style="margin-bottom:4px"><?= $t('Task files') ?></p>
            <dl class="kv"><?php foreach ($audit->recallTaskFiles as $file): ?>
                <dt></dt><dd><code><?= TemplateRenderer::escape($file) ?></code></dd>
            <?php endforeach; ?></dl>
        <?php endif; ?>
    </section>
</div>

<p class="eyebrow"><?= $t('Declared validation') ?></p>
<section class="panel">
    <?php if ($audit->validation === []): ?>
        <p class="empty"><?= $t('No Contract validation obligations are projected.') ?></p>
    <?php else: ?>
        <div class="table-scroll">
        <table class="table">
            <thead><tr><th><?= $t('Command') ?></th><th><?= $t('Status') ?></th><th><?= $t('Exit') ?></th><th><?= $t('Executed') ?></th><th><?= $t('Source') ?></th></tr></thead>
            <tbody>
            <?php foreach ($audit->validation as $validation): ?>
                <tr>
                    <td class="mono"><?= TemplateRenderer::escape($validation->command) ?></td>
                    <td><span class="pill pill--<?= TemplateRenderer::escape(Presentation::tone($validation->status)) ?>"><?= TemplateRenderer::escape($stateLabel($validation->status)) ?></span></td>
                    <td class="num"><?= TemplateRenderer::escape($validation->exitCode === null ? '—' : (string) $validation->exitCode) ?></td>
                    <td class="small faint"><?= TemplateRenderer::escape($validation->executedLabel($plain)) ?></td>
                    <td class="small faint"><?= $t('rev %d · %s', (int) $validation->contractRevision, $validation->source) ?>
                        <?php if ($validation->note !== null && $validation->note !== ''): ?>
                            <details><summary><?= $t('Session note') ?></summary><?= TemplateRenderer::escape($validation->note) ?></details>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/_remote.php'; ?>

<p class="eyebrow"><?= $t('Review and Learning') ?></p>
<div class="grid">
    <section class="panel<?= $audit->reviewInvalid ? ' panel--danger' : '' ?>">
        <h2><?= $t('Human review') ?></h2>
        <dl class="kv">
            <dt><?= $t('Report') ?></dt>
            <dd><span class="pill pill--<?= TemplateRenderer::escape(Presentation::tone($audit->reviewExists ? ($audit->reviewStatus ?? 'present') : 'missing')) ?>"><?= TemplateRenderer::escape($stateLabel($audit->reviewExists ? ($audit->reviewStatus ?? 'present') : 'missing')) ?></span></dd>
            <dt><?= $t('Acknowledged by') ?></dt><dd><?= TemplateRenderer::escape($audit->reviewAcknowledgedBy ?? $plain('not acknowledged')) ?></dd>
            <dt><?= $t('Acknowledged at') ?></dt><dd><?= TemplateRenderer::escape($audit->reviewAcknowledgedAt ?? $plain('not acknowledged')) ?></dd>
            <dt><?= $t('Path') ?></dt><dd><code><?= TemplateRenderer::escape($audit->reviewPath) ?></code></dd>
        </dl>
        <p class="note"><?= $t('A report\'s verdict and a human acknowledgement are separate facts. Neither is workflow authority.') ?></p>
    </section>
    <section class="panel">
        <h2><?= $t('Learning') ?></h2>
        <dl class="kv">
            <dt><?= $t('Status') ?></dt><dd><span class="pill pill--<?= TemplateRenderer::escape(Presentation::tone($audit->learningStatus)) ?>"><?= TemplateRenderer::escape($stateLabel($audit->learningStatus)) ?></span></dd>
            <dt><?= $t('Decision') ?></dt><dd><?= TemplateRenderer::escape($stateLabel($audit->learningDecision ?? 'not decided')) ?></dd>
            <dt><?= $t('Decided by') ?></dt><dd><?= TemplateRenderer::escape($audit->learningDecidedBy ?? '—') ?></dd>
            <dt><?= $t('Decided at') ?></dt><dd><?= TemplateRenderer::escape($audit->learningDecidedAt ?? '—') ?></dd>
            <dt><?= $t('Findings') ?></dt><dd><?= $t('%d · %d proposal(s) · %d outcome(s)', (int) $audit->learningFindings, (int) $audit->learningProposals, (int) $audit->learningOutcomes) ?></dd>
            <?php if ($audit->learningReason !== null): ?><dt><?= $t('Reason') ?></dt><dd><?= TemplateRenderer::escape($audit->learningReason) ?></dd><?php endif; ?>
            <?php if ($audit->learningFollowUpRef !== null): ?><dt><?= $t('Follow-up') ?></dt><dd><code><?= TemplateRenderer::escape($audit->learningFollowUpRef) ?></code></dd><?php endif; ?>
            <?php if ($audit->learningFindingIds !== []): ?><dt><?= $t('Finding IDs') ?></dt><dd class="mono small"><?= TemplateRenderer::escape(implode(', ', $audit->learningFindingIds)) ?></dd><?php endif; ?>
        </dl>
    </section>
</div>

<details class="raw">
    <summary><?= $t('Raw lifecycle references (%d)', count($workflow->references)) ?></summary>
    <div class="stack">
        <?php foreach ($workflow->references as $name => $reference): ?>
            <section class="panel">
                <h2><?= TemplateRenderer::escape(str_replace('_', ' ', (string) $name)) ?></h2>
                <div class="codeblock"><pre><?= TemplateRenderer::escape((string) json_encode($reference, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)) ?></pre></div>
            </section>
        <?php endforeach; ?>
    </div>
</details>

<?php require __DIR__ . '/../layout/footer.php'; ?>
