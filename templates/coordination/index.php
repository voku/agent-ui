<?php

use voku\AgentUi\Integration\AgentLoop\CoordinationSnapshot;
use voku\AgentUi\View\Presentation;
use voku\AgentUi\View\TemplateRenderer;

/** @var array{view: CoordinationSnapshot, taskPages?: array<string, string|false|null>} $model */
$view = $model['view'];
// Decided by CoordinationAction from the board owner: a path, false for no task page, null when not known.
$taskPages = $model['taskPages'] ?? [];

// The labels agent-loop's `workflow status --all` prints; a group the owner adds later renders under its own name.
$groupLabels = [
    'human_decision' => 'Human decision required',
    'runnable_or_repairable' => 'Runnable or repairable',
    'blocked' => 'Blocked',
    'completed' => 'Completed',
    'unknown' => 'Unknown',
];

$title = 'Coordination · agent-ui';
$nav = 'coordination';
$projectLabel = 'coordination';
require __DIR__ . '/../layout/header.php';
?>
<div class="page-head">
    <span class="page-head__id">workflow status --all · agent-loop</span>
    <h1>Coordination</h1>
    <p class="lede">Every task agent-loop knows of, grouped by its canonical next action. This view is read-only and grants no authority.</p>
</div>

<section class="panel">
    <p><?= TemplateRenderer::escape($view->note) ?></p>
    <p>Host runtime: <strong><?= TemplateRenderer::escape($view->hostRuntime) ?></strong> · workspace attribution: <strong><?= TemplateRenderer::escape($view->workspaceAttribution) ?></strong> · observed <?= TemplateRenderer::escape($view->observedAt) ?></p>
</section>

<?php
// Every group the owner names, in its order: listed groups first, then any it only counts.
$groups = $view->groups;
foreach (array_keys($view->counts) as $countedGroup) {
    $groups[$countedGroup] ??= [];
}
?>
<?php foreach ($groups as $group => $entries): ?>
    <section class="panel" id="group-<?= TemplateRenderer::escape(rawurlencode($group)) ?>">
        <h2><?= TemplateRenderer::escape($groupLabels[$group] ?? ($group === '' ? '(unnamed group)' : Presentation::label($group))) ?> <span class="board-switcher__count"><?= isset($view->counts[$group]) ? (string) $view->counts[$group] : 'count not reported' ?></span></h2>
        <?php $notListed = isset($view->counts[$group]) ? $view->counts[$group] - count($entries) : 0; ?>
        <?php if ($notListed > 0): ?>
            <p class="note" data-coordination-not-listed><?= $notListed ?> counted by agent-loop but not listed: agent-ui could not read <?= $notListed === 1 ? 'its entry' : 'their entries' ?>.</p>
        <?php endif; ?>
        <?php if ($entries === []): ?>
            <p class="empty">None.</p>
        <?php else: ?>
            <ul>
                <?php foreach ($entries as $entry): ?>
                    <li>
                        <?php $taskPath = $taskPages[$entry['task_id']] ?? null; ?>
                        <?php if (is_string($taskPath)): ?>
                            <a href="<?= TemplateRenderer::escape($taskPath) ?>"><strong><?= TemplateRenderer::escape($entry['task_id']) ?></strong></a>
                        <?php else: ?>
                            <strong><?= TemplateRenderer::escape($entry['task_id']) ?></strong><?= $taskPath === false ? ' (no task page in agent-ui)' : ' (task page not known: agent-ui could not ask the board)' ?>
                        <?php endif; ?>
                        <?php if ($entry['state'] !== null): ?> · <?= TemplateRenderer::escape($entry['state']) ?><?php endif; ?>
                        <?php if ($entry['run_id'] !== null): ?> · Run <code><?= TemplateRenderer::escape($entry['run_id']) ?></code><?php endif; ?>
                        <?php if ($entry['contract_revision'] !== null): ?> · revision <?= (int) $entry['contract_revision'] ?><?php endif; ?>
                        <?php if ($entry['board'] !== null): ?> · <?= TemplateRenderer::escape($entry['board']['lane']) ?><?php endif; ?>
                        <?php if ($entry['decision_title'] !== null): ?>
                            <br>Decision: <?= TemplateRenderer::escape($entry['decision_title']) ?><?php if (is_string($taskPath)): ?> (<a href="<?= TemplateRenderer::escape($taskPath) ?>">full card on the task page</a>)<?php elseif ($entry['decision_card'] !== null): ?> (<a href="/coordination/decision?task=<?= TemplateRenderer::escape(rawurlencode($entry['task_id'])) ?>" data-coordination-decision>full card</a>)<?php endif; ?>
                        <?php endif; ?>
                        <?php if ($entry['next_action'] !== null): ?>
                            <br>Next<?php if ($entry['next_action_kind'] !== null): ?> (<?= TemplateRenderer::escape($entry['next_action_kind']) ?>)<?php endif; ?>: <code><?= TemplateRenderer::escape($entry['next_action']) ?></code>
                        <?php endif; ?>
                        <?php if ($entry['next_action_invocation'] !== null): ?>
                            <br><span class="small" data-coordination-invocation>Invocation<?php if ($entry['next_action_invocation']['template']): ?> <span class="pill pill--attention">template</span><?php endif; ?>: <code class="decision-facts__chip"><?= TemplateRenderer::escape($entry['next_action_invocation']['executable']) ?></code><?php foreach ($entry['next_action_invocation']['arguments'] as $argument): ?><code class="decision-facts__chip"><?= TemplateRenderer::escape($argument) ?></code><?php endforeach; ?></span>
                        <?php endif; ?>
                        <?php if ($entry['claim'] !== null): ?>
                            <br>Claim: <?= TemplateRenderer::escape($entry['claim']['actor']) ?><?= $entry['claim']['expired'] ? ' (expired)' : '' ?><?php if ($entry['claim']['expires_at'] !== null): ?>, expires <?= TemplateRenderer::escape($entry['claim']['expires_at']) ?><?php endif; ?>
                        <?php endif; ?>
                        <?php foreach ($entry['sessions'] as $session): ?>
                            <br>Session <?= TemplateRenderer::escape($session['session_id']) ?>: <?= TemplateRenderer::escape($session['status']) ?><?php if ($session['claimed_by'] !== null): ?> (<?= TemplateRenderer::escape($session['claimed_by']) ?>)<?php endif; ?>
                        <?php endforeach; ?>
                        <?php foreach ($entry['blockers'] as $blocker): ?>
                            <br>Blocker (<?= TemplateRenderer::escape($blocker['owner']) ?>): <?= TemplateRenderer::escape($blocker['message']) ?>
                        <?php endforeach; ?>
                        <?php foreach ($entry['disagreements'] as $disagreement): ?>
                            <br>Disagreement (<?= TemplateRenderer::escape($disagreement['owner']) ?>, <code><?= TemplateRenderer::escape($disagreement['code']) ?></code>): <?= TemplateRenderer::escape($disagreement['message']) ?>
                        <?php endforeach; ?>
                        <?php if ($entry['error'] !== null): ?>
                            <br>Error: <?= TemplateRenderer::escape($entry['error']) ?>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
<?php endforeach; ?>

<?php if ($view->unreadableSources !== []): ?>
    <section class="panel">
        <h2>Unreadable sources</h2>
        <ul>
            <?php foreach ($view->unreadableSources as $source): ?>
                <li><?= TemplateRenderer::escape($source['source']) ?>: <?= TemplateRenderer::escape($source['error']) ?></li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>

<?php require __DIR__ . '/../layout/footer.php'; ?>
