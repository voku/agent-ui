<?php
use voku\AgentUi\Integration\AgentKanban\CardSnapshot;
use voku\AgentUi\Integration\AgentLoop\WorkflowProgressSnapshot;
use voku\AgentUi\Integration\AgentLoopRunner\RunnerSnapshot;
use voku\AgentUi\Runtime\LocalTerminal;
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
$terminalTask = getenv('AGENT_UI_TERMINAL_TASK');
$terminalOrigin = LocalTerminal::origin();
$showTerminal = is_string($terminalTask) && $terminalTask === $card->id && $terminalOrigin !== null;
$title = $card->id . ' · ' . $plain('Workflow') . ' · agent-ui';
$nav = null;
$projectLabel = null;
require __DIR__ . '/../layout/header.php';
?>
<p class="crumbs"><a href="/board"><?= $t('Board') ?></a><span>/</span><a href="/task/<?= TemplateRenderer::escape($card->id) ?>"><?= TemplateRenderer::escape($card->id) ?></a><span>/</span><?= $t('Workflow') ?></p>
<?php $taskNavCurrent = '/progress'; require __DIR__ . '/../layout/task-context.php'; ?>

<?php $humanWaiting = ($model['human_waiting'] ?? false) === true; ?>
<div class="workspace<?= $showTerminal ? ' workspace--terminal' : '' ?>" data-workspace data-workspace-task="<?= TemplateRenderer::escape($card->id) ?>">
<?php if ($showTerminal): ?>
<div class="workspace__toolbar" data-workspace-toolbar hidden role="toolbar" aria-label="<?= $t('Workspace layout') ?>">
    <span class="small faint"><?= $t('Layout') ?></span>
    <div class="segmented" role="group" aria-label="<?= $t('Arrange panels') ?>">
        <button type="button" class="btn btn--small" data-workspace-layout="split" aria-pressed="true" title="<?= $t('Workflow and terminal side by side') ?>"><?= $t('Side by side') ?></button>
        <button type="button" class="btn btn--small" data-workspace-layout="stack" aria-pressed="false" title="<?= $t('Terminal below the workflow, full width') ?>"><?= $t('Stacked') ?></button>
        <button type="button" class="btn btn--small" data-workspace-layout="terminal" aria-pressed="false" title="<?= $t('Only the terminal') ?>"><?= $t('Terminal only') ?></button>
        <button type="button" class="btn btn--small" data-workspace-layout="work" aria-pressed="false" title="<?= $t('Only the workflow panels') ?>"><?= $t('Workflow only') ?></button>
    </div>
    <span class="small faint"><?= $t('Terminal height') ?></span>
    <div class="segmented" role="group" aria-label="<?= $t('Terminal height') ?>">
        <button type="button" class="btn btn--small" data-workspace-height="-1" title="<?= $t('Shorter terminal') ?>" aria-label="<?= $t('Shorter terminal') ?>">−</button>
        <output class="small mono" data-workspace-height-value aria-live="polite"></output>
        <button type="button" class="btn btn--small" data-workspace-height="1" title="<?= $t('Taller terminal') ?>" aria-label="<?= $t('Taller terminal') ?>">+</button>
        <button type="button" class="btn btn--small" data-workspace-height="fit" title="<?= $t('Fill the visible window') ?>"><?= $t('Fit window') ?></button>
    </div>
    <button type="button" class="btn btn--small" data-workspace-fullscreen><?= $t('Fullscreen terminal') ?></button>
    <button type="button" class="btn btn--small btn--ghost" data-workspace-reset><?= $t('Reset layout') ?></button>
</div>
<?php endif; ?>
<div class="workspace__work workflow-cockpit__progress" data-workspace-work>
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
            <p style="margin:0"><?= $t('Pick an agent-recall-compiler recipe, fill only the arguments it declares, and generate a deterministic prompt for this task. Copy it into your terminal; multi-line prompts are never inserted for you.') ?></p>
            <p class="btn-row" style="margin:12px 0 0"><a class="btn btn--primary btn--small" href="/task/<?= rawurlencode($card->id) ?>/prompts"><?= $t('Open the Prompt Workbench') ?></a> <a class="btn btn--small" href="/task/<?= rawurlencode($card->id) ?>/prompts?recipe=continue-until-done"><?= $t('Continue until done') ?></a></p>
        </section>
    </div>
</section>
</div>
<?php if ($showTerminal): ?>
<div class="workspace__splitter" data-workspace-splitter hidden role="separator" tabindex="0" aria-orientation="vertical" aria-label="<?= $t('Resize terminal width') ?>" aria-controls="workflow-terminal" aria-valuemin="20" aria-valuemax="80" aria-valuenow="50" title="<?= $t('Drag or use the arrow keys to resize') ?>"></div>
<aside id="workflow-terminal" class="workspace__terminal workflow-cockpit__terminal panel" aria-label="<?= $t('Local terminal session') ?>" data-terminal-panel>
    <div class="terminal-head">
        <strong><?= $t('Terminal') ?></strong>
        <span class="small faint" data-terminal-state aria-live="polite"><?= $t('Live session status requires JavaScript.') ?></span>
        <span class="terminal-head__actions">
            <button type="button" class="btn btn--small" data-terminal-toggle hidden><?= $t('Disconnect') ?></button>
            <button type="button" class="btn btn--small" data-terminal-stop hidden><?= $t('Stop session') ?></button>
        </span>
    </div>
    <div class="terminal-start" data-terminal-start hidden>
        <label for="terminal-host"><?= $t('Start in this task\'s project') ?></label>
        <select id="terminal-host" data-terminal-host>
            <option value="shell"><?= $t('Interactive shell (any CLI)') ?></option>
            <option value="agy"><?= $t('%s shortcut', 'Antigravity (agy)') ?></option>
            <option value="codex"><?= $t('%s shortcut', 'Codex') ?></option>
            <option value="claude"><?= $t('%s shortcut', 'Claude Code') ?></option>
        </select>
        <button type="button" class="btn btn--primary btn--small" data-terminal-start-button><?= $t('Start session') ?></button>
    </div>
    <div class="workspace__frame" data-workspace-frame>
        <iframe title="<?= $t('Local interactive terminal') ?>" sandbox="allow-scripts allow-same-origin" src="<?= TemplateRenderer::escape($terminalOrigin . '/_terminal/') ?>" data-terminal-frame data-terminal-url="<?= TemplateRenderer::escape($terminalOrigin . '/_terminal/') ?>"></iframe>
    </div>
    <div class="workspace__height-handle" data-workspace-height-handle hidden role="separator" tabindex="0" aria-orientation="horizontal" aria-label="<?= $t('Resize terminal height') ?>" title="<?= $t('Drag or use the arrow keys to resize') ?>"></div>
    <p class="small note" data-terminal-message aria-live="polite"><?= $t('Connection status appears in the terminal. Disconnecting leaves the session running.') ?></p>
    <div class="terminal-quick" aria-label="<?= $t('Quick commands') ?>">
        <span class="small faint"><?= $t('Quick commands') ?></span>
        <div class="codeblock codeblock--compact"><pre id="terminal-cmd-enter">vendor/bin/agent-loop enter <?= TemplateRenderer::escape($card->id) ?> --format=json</pre><button type="button" class="copy" hidden data-copy-target="terminal-cmd-enter"><?= $t('Copy') ?></button><button type="button" class="terminal-insert" hidden data-terminal-insert-target="terminal-cmd-enter" title="<?= $t('Paste into the local terminal without pressing Enter') ?>"><?= $t('Insert') ?></button></div>
        <div class="codeblock codeblock--compact"><pre id="terminal-cmd-finish">vendor/bin/agent-loop finish <?= TemplateRenderer::escape($card->id) ?> --format=json</pre><button type="button" class="copy" hidden data-copy-target="terminal-cmd-finish"><?= $t('Copy') ?></button><button type="button" class="terminal-insert" hidden data-terminal-insert-target="terminal-cmd-finish" title="<?= $t('Paste into the local terminal without pressing Enter') ?>"><?= $t('Insert') ?></button></div>
        <p class="small note"><?= $t('The canonical next action above can be inserted the same way; generated prompts in the <a href="#ws-prompts" data-workspace-tab-link="prompts">Prompts</a> panel are Copy-only. Nothing is submitted for you; terminal output is never workflow authority.') ?></p>
    </div>
    <details class="terminal-tools" data-terminal-tools>
        <summary><?= $t('Session tools · images, external terminal, environment') ?></summary>
        <div class="panel" data-terminal-attachment hidden>
            <label for="terminal-image-file"><?= $t('Attach screenshot or image (PNG, JPEG, WebP, GIF; max 8 MiB)') ?></label>
            <input type="file" id="terminal-image-file" data-terminal-image-file accept="image/png,image/jpeg,image/webp,image/gif">
            <button type="button" class="btn btn--small" data-terminal-image-clipboard><?= $t('Paste image from clipboard') ?></button>
            <p class="note"><?= $t('The image is stored privately for this task. Its path is pasted into the terminal without pressing Enter. Drop an image here or choose a file if clipboard access is unavailable.') ?></p>
        </div>
        <p class="small faint" data-terminal-attach-note hidden><strong><?= $t('External terminal:') ?></strong> <code id="terminal-attach-cmd" data-terminal-attach-cmd></code> <button type="button" class="copy copy--inline" hidden data-copy-target="terminal-attach-cmd"><?= $t('Copy') ?></button></p>
        <p class="small"><strong><?= $t('Task:') ?></strong> <code><?= TemplateRenderer::escape($card->id) ?></code> · <strong><?= $t('Project:') ?></strong> <code>AGENT_UI_PROJECT_ROOT</code> · <strong><?= $t('Context:') ?></strong> <code>AGENT_LOOP_TASK_ID</code></p>
    </details>
</aside>
<?php endif; ?>
</div>

<?php if (ClientScript::graphLibrary() !== ''): ?><script><?= ClientScript::graphLibrary() ?></script><?php endif; ?>
<?php require __DIR__ . '/../layout/footer.php'; ?>
