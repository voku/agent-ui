<?php
use voku\AgentUi\Integration\AgentKanban\CardSnapshot;
use voku\AgentUi\Integration\AgentLoop\WorkflowProgressSnapshot;
use voku\AgentUi\Integration\AgentLoopRunner\RunnerSnapshot;
use voku\AgentUi\View\Presentation;
use voku\AgentUi\View\TemplateRenderer;

/** @var array{card: CardSnapshot, progress: WorkflowProgressSnapshot, decision_html: string, brief_html: string, graph_html: string, runner?: ?RunnerSnapshot, csrf_token?: string} $model */
$t ??= TemplateRenderer::english();
$plain ??= TemplateRenderer::englishPlainText();
$stateLabel ??= TemplateRenderer::englishStateLabel();
$card = $model['card'];
$taskContext = $model['task_context'];
$progress = $model['progress'];
$decisionHtml = $model['decision_html'];
$briefHtml = $model['brief_html'];
$graphHtml = $model['graph_html'];
$runner = $model['runner'] ?? null;
$csrf = $model['csrf_token'] ?? '';
$title = $card->id . ' · ' . $plain('Workflow') . ' · agent-ui';
$nav = null;
$projectLabel = null;
require __DIR__ . '/../layout/header.php';
?>
<p class="crumbs"><a href="/board"><?= $t('Board') ?></a><span>/</span><a href="/task/<?= TemplateRenderer::escape($card->id) ?>"><?= TemplateRenderer::escape($card->id) ?></a><span>/</span><?= $t('Workflow') ?></p>
<?php $taskNavCurrent = '/progress'; require __DIR__ . '/../layout/task-context.php'; ?>

<?php $humanWaiting = ($model['human_waiting'] ?? false) === true; ?>
<div class="workspace" data-workspace data-workspace-task="<?= TemplateRenderer::escape($card->id) ?>">
<div class="workspace__work" data-workspace-work>
<nav class="workspace-tabs" aria-label="<?= $t('Workspace panels') ?>" data-workspace-tabs>
    <a class="workspace-tabs__tab" href="#ws-overview" data-workspace-tab="overview"><?= $t('Overview') ?><?php if ($humanWaiting): ?> <span class="pill pill--attention workspace-tabs__badge" data-workspace-decision-badge><?= $t('decision') ?></span><?php endif; ?></a>
    <a class="workspace-tabs__tab" href="#ws-steps" data-workspace-tab="steps"><?= $t('Workflow steps') ?> <span class="small faint" data-workspace-step-count><?= count($progress->steps) ?></span></a>
</nav>
<p class="visually-hidden" data-workspace-announce role="status" aria-live="polite"></p>
<section class="workspace__panel" id="ws-overview" data-workspace-panel="overview" aria-label="<?= $t('Overview') ?>">
<div class="workspace__head" data-workflow-live data-task-id="<?= TemplateRenderer::escape($card->id) ?>" data-progress-url="/task/<?= rawurlencode($card->id) ?>/progress.json">
    <h1><?= $t('Workflow') ?></h1>
    <span class="pill pill--<?= TemplateRenderer::escape(Presentation::tone($progress->state)) ?>" data-progress-state><?= TemplateRenderer::escape($stateLabel($progress->state)) ?></span>

    <p class="small note" data-workflow-live-status aria-live="polite" hidden></p>
    <button type="button" class="btn btn--small" data-workflow-live-retry hidden><?= $t('Retry updates') ?></button>
</div>

<div id="workflow-approval" data-workflow-decision data-decision-digest="<?= hash('sha256', $decisionHtml) ?>" aria-live="polite"><?= $decisionHtml ?></div>

<div id="workflow-overview" data-workflow-brief data-brief-digest="<?= hash('sha256', $briefHtml) ?>" aria-live="polite"><?= $briefHtml ?></div>

<?php if ($progress->pendingPublication === null && $runner !== null && $runner->installed && !$humanWaiting && ($runner->allowResume || $runner->allowRun)): ?>
    <?php // Shown only while agent-loop-runner reports a legal control and no human decision waits; the UI asserts no readiness of its own. ?>
    <div data-managed-runner>
    <h2 class="eyebrow"><?= $t('Managed runner') ?></h2>
    <section class="panel" aria-label="<?= $t('Managed runner') ?>">
        <div class="action__head">
            <div>
                <span class="provenance provenance--observation">agent-loop-runner</span>
                <strong style="margin-left:8px"><?= $runner->allowResume ? $t('Runner can resume this task') : $t('Runner can run the next stage') ?></strong>
            </div>
            <span class="small faint"><?= $t('stage %s · attempt %d', $runner->currentStageId ?? $plain('none pending'), (int) ($runner->currentAttempt ?? 0)) ?></span>
        </div>
        <p class="small note" style="margin:10px 0 12px"><?= $t('Optional. The runner reports this control as legal right now; a process exit is an observation that only agent-loop accepts as a transition. You can also continue with a coding agent.') ?></p>
        <div class="btn-row">
            <form method="post" action="/task/<?= TemplateRenderer::escape($card->id) ?>/runner/<?= $runner->allowResume ? 'resume' : 'run' ?>" style="margin:0">
                <input type="hidden" name="_csrf" value="<?= TemplateRenderer::escape($csrf) ?>">
                <button class="btn" type="submit"><?= $runner->allowResume ? $t('Resume execution') : $t('Run stage') ?></button>
            </form>
        </div>
    </section>
    </div>
<?php endif; ?>

</section>

<section class="workspace__panel" id="ws-steps" data-workspace-panel="steps" aria-label="<?= $t('Workflow steps') ?>">
<p class="eyebrow"><?= $t('Task workflow') ?></p>
<section class="panel" data-progress-empty<?= $progress->steps !== [] ? ' hidden' : '' ?>>
    <p class="muted"><?= $t('No governed workflow timeline applies to this task.') ?></p>
</section>
    <section id="workflow-graph" class="panel workflow-graph" data-workflow-graph<?= $progress->steps === [] ? ' hidden' : '' ?>>
        <div class="action__head">
            <div>
                <strong><?= $t('Workflow Graph') ?></strong>
                <span class="small faint"><?= $t('The execution plan of this Run, as agent-loop reports it') ?></span>
            </div>
            <div class="workflow-graph__tools" data-workflow-tools role="group" aria-label="<?= $t('Replay the accepted results') ?>" hidden>
                <button type="button" class="btn btn--small" data-wf-replay="back"><?= $t('Back') ?></button>
                <button type="button" class="btn btn--small" data-wf-replay="play"><?= $t('Replay') ?></button>
                <button type="button" class="btn btn--small" data-wf-replay="next"><?= $t('Next') ?></button>
                <button type="button" class="btn btn--small" data-wf-replay="now" disabled><?= $t('Now') ?></button>
            </div>
        </div>
        <p class="small note" data-workflow-replay-status aria-live="polite" hidden></p>
        <div data-workflow-graph-view data-graph-digest="<?= hash('sha256', $graphHtml) ?>"><?= $graphHtml ?></div>
        <div class="workflow-graph__inspector" data-workflow-inspector aria-live="polite" hidden></div>
    </section>

    <div id="workflow-steps" data-progress-details<?= $progress->steps === [] ? ' hidden' : '' ?>>
    <p class="eyebrow" style="margin-top: 24px;"><?= $t('Workflow steps detail') ?></p>
    <ol class="stack" data-progress-list style="list-style:none;padding:0;margin:0">
        <?php foreach ($progress->steps as $index => $step): ?>
            <?php
            $tone = match ($step->status) {
                'done' => 'ok',
                'current' => 'attention',
                'blocked' => 'blocked',
                default => 'neutral',
            };
            ?>
            <li id="step-panel-<?= (int) $index ?>" class="panel<?= $step->status === 'blocked' ? ' panel--danger' : ($step->status === 'current' ? ' panel--attention' : '') ?>" style="margin:0">
                <div class="action__head">
                    <div style="display:flex;gap:10px;align-items:center;min-width:0">
                        <span class="mono small faint"><?= (int) $index + 1 ?></span>
                        <strong><?= TemplateRenderer::escape($step->label) ?></strong>
                        <span class="pill pill--<?= TemplateRenderer::escape($tone) ?>"><?= TemplateRenderer::escape($stateLabel($step->status)) ?></span>
                    </div>
                    <span class="small faint"><?= $t('owner: %s', $step->owner) ?></span>
                </div>
                <?php if ($step->reason !== null): ?>
                    <p class="note" style="margin-top:8px"><?= TemplateRenderer::escape($step->reason) ?></p>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ol>
    <p class="note"><?= $t('Done, current, pending, blocked and not-applicable remain distinct owner-projected states. agent-ui does not calculate a percentage complete.') ?></p>
    </div>
</section>
</div>
</div>

<?php require __DIR__ . '/../layout/footer.php'; ?>
