<?php
use voku\AgentUi\Integration\AgentKanban\CardSnapshot;
use voku\AgentUi\Integration\AgentLoop\WorkflowProgressSnapshot;
use voku\AgentUi\Integration\AgentLoopRunner\RunnerSnapshot;
use voku\AgentUi\View\ClientScript;
use voku\AgentUi\View\Presentation;
use voku\AgentUi\View\TemplateRenderer;

/** @var array{card: CardSnapshot, progress: WorkflowProgressSnapshot, decision_html: string, brief_html: string, runner?: ?RunnerSnapshot, csrf_token?: string} $model */
$t ??= TemplateRenderer::english();
$plain ??= TemplateRenderer::englishPlainText();
$stateLabel ??= TemplateRenderer::englishStateLabel();
$card = $model['card'];
$taskContext = $model['task_context'];
$progress = $model['progress'];
$decisionHtml = $model['decision_html'];
$briefHtml = $model['brief_html'];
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
    <a class="workspace-tabs__tab" href="#ws-prompts" data-workspace-tab="prompts"><?= $t('Prompts') ?></a>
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
            <a class="btn" href="/task/<?= rawurlencode($card->id) ?>/prompts?recipe=continue-until-done"><?= $t('Continue via Prompt Workbench →') ?></a>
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
    <?php
    $graphElements = [];
    foreach ($progress->steps as $index => $step) {
        $graphElements[] = [
            'group' => 'nodes',
            'data' => [
                'id' => 'step_' . $index,
                'index' => $index + 1,
                'step_id' => $step->id,
                'label' => ($index + 1) . '. ' . $step->label,
                'status' => $step->status,
                'status_label' => $stateLabel($step->status),
                'owner' => $step->owner,
                'reason' => $step->reason ?? '',
            ],
            'position' => [
                'x' => 100.0 + ($index * 190.0),
                'y' => 110.0,
            ],
        ];

        if ($index > 0) {
            $prevStep = $progress->steps[$index - 1];
            $graphElements[] = [
                'group' => 'edges',
                'data' => [
                    'id' => 'edge_' . ($index - 1) . '_' . $index,
                    'source' => 'step_' . ($index - 1),
                    'target' => 'step_' . $index,
                    'status' => $prevStep->status === 'done' ? 'done' : 'pending',
                ],
            ];
        }
    }
    ?>
    <section id="workflow-graph" class="panel workflow-graph-container" data-workflow-graph<?= $progress->steps === [] ? ' hidden' : '' ?> style="margin-bottom: 20px; padding: 16px;">
        <div class="action__head" style="margin-bottom: 12px;">
            <div>
                <strong style="font-size: 14px;"><?= $t('Workflow Graph') ?></strong>
                <span class="small faint" style="margin-left:8px"><?= $t('Visual pipeline &amp; active stage · drag to arrange, scroll to zoom') ?></span>
            </div>
            <div class="workflow-graph__tools" data-workflow-tools hidden style="display:flex;gap:6px;align-items:center">
                <button type="button" class="btn btn--small" data-wf-zoom="in" title="<?= $t('Zoom in') ?>">+</button>
                <button type="button" class="btn btn--small" data-wf-zoom="out" title="<?= $t('Zoom out') ?>">−</button>
                <button type="button" class="btn btn--small" data-wf-zoom="fit" title="<?= $t('Fit to viewport') ?>"><?= $t('Fit') ?></button>
                <button type="button" class="btn btn--small" data-wf-reset title="<?= $t('Reset positions') ?>"><?= $t('Reset') ?></button>
            </div>
        </div>
        <div class="workflow-graph__canvas" data-workflow-canvas
             data-workflow-elements="<?= TemplateRenderer::escape(json_encode($graphElements, JSON_THROW_ON_ERROR)) ?>"
             style="width: 100%; height: 230px; background: var(--surface-alt); border: 1px solid var(--rule); border-radius: var(--radius-sm); position: relative; overflow: hidden;">
        </div>
        <div class="workflow-graph__inspector" data-workflow-inspector hidden style="margin-top: 12px; padding: 10px 14px; background: var(--surface); border: 1px solid var(--rule); border-radius: var(--radius-sm);">
            <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px">
                <div style="display:flex;align-items:center;gap:8px">
                    <span class="mono small faint" data-wf-inspector-index></span>
                    <strong data-wf-inspector-label></strong>
                    <span class="pill" data-wf-inspector-pill></span>
                </div>
                <span class="small faint" data-wf-inspector-owner></span>
            </div>
            <p class="note" data-wf-inspector-reason style="margin:8px 0 0" hidden></p>
        </div>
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

<section class="workspace__panel" id="ws-prompts" data-workspace-panel="prompts" aria-label="<?= $t('Prompts') ?>">
    <p class="eyebrow"><?= $t('Owner-provided prompts') ?></p>
    <div data-workspace-prompts data-workspace-prompts-src="/task/<?= rawurlencode($card->id) ?>/prompts?_fragment=form">
        <section class="panel">
            <p style="margin:0"><?= $t('Pick an agent-recall-compiler recipe, fill only the arguments it declares, and generate a deterministic prompt for this task. Copy it into your coding agent.') ?></p>
            <p class="btn-row" style="margin:12px 0 0"><a class="btn btn--primary btn--small" href="/task/<?= rawurlencode($card->id) ?>/prompts"><?= $t('Open the Prompt Workbench') ?></a> <a class="btn btn--small" href="/task/<?= rawurlencode($card->id) ?>/prompts?recipe=continue-until-done"><?= $t('Continue until done') ?></a></p>
        </section>
    </div>
</section>
</div>
</div>

<?php if (ClientScript::graphLibrary() !== ''): ?><script><?= ClientScript::graphLibrary() ?></script><?php endif; ?>
<?php require __DIR__ . '/../layout/footer.php'; ?>
