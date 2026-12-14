<?php

use voku\AgentUi\Integration\AgentLoop\CoordinationSnapshot;
use voku\AgentUi\View\Presentation;
use voku\AgentUi\View\TemplateRenderer;

$t ??= TemplateRenderer::english();
$plain ??= TemplateRenderer::englishPlainText();
$stateLabel ??= TemplateRenderer::englishStateLabel();

/** @var array{view: CoordinationSnapshot, taskPages?: array<string, string|false|null>} $model */
$view = $model['view'];
// Decided by CoordinationAction from the board owner: a path, false for no task page, null when not known.
$taskPages = $model['taskPages'] ?? [];
// An owner token shows as a translated label only where the catalog has one, so an English page keeps the token.
$ownerState = static fn (string $token): string => $stateLabel($token) === TemplateRenderer::englishStateLabel()($token) ? $token : $stateLabel($token);

// The labels agent-loop's `workflow status --all` prints; a group the owner adds later renders under its own name.
$groupLabels = [
    'human_decision' => $plain('Human decision required'),
    'runnable_or_repairable' => $plain('Runnable or repairable'),
    'blocked' => $plain('Blocked'),
    'completed' => $plain('Completed'),
    'unknown' => $plain('Unknown'),
];

$title = $plain('Coordination') . ' · agent-ui';
$nav = 'coordination';
$projectLabel = $plain('coordination');
require __DIR__ . '/../layout/header.php';
?>
<div class="page-head">
    <span class="page-head__id">workflow status --all · agent-loop</span>
    <h1><?= $t('Coordination') ?></h1>
    <p class="lede"><?= $t('Every task agent-loop knows of, grouped by its canonical next action. This view is read-only and grants no authority.') ?></p>
</div>

<section class="panel">
    <p><?= TemplateRenderer::escape($view->note) ?></p>
    <p><?= $t('Host runtime: <strong>%s</strong> · workspace attribution: <strong>%s</strong> · observed %s', $ownerState($view->hostRuntime), $ownerState($view->workspaceAttribution), $view->observedAt) ?></p>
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
        <h2><?= TemplateRenderer::escape($groupLabels[$group] ?? ($group === '' ? $plain('(unnamed group)') : Presentation::label($group))) ?> <span class="board-switcher__count"><?= isset($view->counts[$group]) ? (string) $view->counts[$group] : $t('count not reported') ?></span></h2>
        <?php $notListed = isset($view->counts[$group]) ? $view->counts[$group] - count($entries) : 0; ?>
        <?php if ($notListed > 0): ?>
            <p class="note" data-coordination-not-listed><?= $notListed === 1 ? $t('%d counted by agent-loop but not listed: agent-ui could not read its entry.', 1) : $t('%d counted by agent-loop but not listed: agent-ui could not read their entries.', $notListed) ?></p>
        <?php endif; ?>
        <?php if ($entries === []): ?>
            <p class="empty"><?= $t('None.') ?></p>
        <?php else: ?>
            <ul>
                <?php foreach ($entries as $entry): ?>
                    <li>
                        <?php $taskPath = $taskPages[$entry['task_id']] ?? null; ?>
                        <?php if (is_string($taskPath)): ?>
                            <a href="<?= TemplateRenderer::escape($taskPath) ?>"><strong><?= TemplateRenderer::escape($entry['task_id']) ?></strong></a>
                        <?php else: ?>
                            <strong><?= TemplateRenderer::escape($entry['task_id']) ?></strong><?= $taskPath === false ? ' ' . $t('(no task page in agent-ui)') : ' ' . $t('(task page not known: agent-ui could not ask the board)') ?>
                        <?php endif; ?>
                        <?php if ($entry['state'] !== null): ?> · <?= TemplateRenderer::escape($ownerState($entry['state'])) ?><?php endif; ?>
                        <?php if ($entry['run_id'] !== null): ?> · <?= $t('Run <code>%s</code>', $entry['run_id']) ?><?php endif; ?>
                        <?php if ($entry['contract_revision'] !== null): ?> · <?= $t('revision %d', (int) $entry['contract_revision']) ?><?php endif; ?>
                        <?php if ($entry['board'] !== null): ?> · <?= TemplateRenderer::escape($entry['board']['lane']) ?><?php endif; ?>
                        <?php if ($entry['decision_title'] !== null): ?>
                            <br><?= $t('Decision: %s', $entry['decision_title']) ?><?php if (is_string($taskPath)): ?> (<a href="<?= TemplateRenderer::escape($taskPath) ?>"><?= $t('full card on the task page') ?></a>)<?php elseif ($entry['decision_card'] !== null): ?> (<a href="/coordination/decision?task=<?= TemplateRenderer::escape(rawurlencode($entry['task_id'])) ?>" data-coordination-decision><?= $t('full card') ?></a>)<?php endif; ?>
                        <?php endif; ?>
                        <?php if ($entry['next_action'] !== null): ?>
                            <br><?php if ($entry['next_action_kind'] !== null): ?><?= $t('Next (%s): <code>%s</code>', $ownerState($entry['next_action_kind']), $entry['next_action']) ?><?php else: ?><?= $t('Next: <code>%s</code>', $entry['next_action']) ?><?php endif; ?>

                        <?php endif; ?>
                        <?php if ($entry['next_action_invocation'] !== null): ?>
                            <br><span class="small" data-coordination-invocation><?= $t('Invocation') ?><?php if ($entry['next_action_invocation']['template']): ?> <span class="pill pill--attention"><?= $t('template') ?></span><?php endif; ?>: <code class="decision-facts__chip"><?= TemplateRenderer::escape($entry['next_action_invocation']['executable']) ?></code><?php foreach ($entry['next_action_invocation']['arguments'] as $argument): ?><code class="decision-facts__chip"><?= TemplateRenderer::escape($argument) ?></code><?php endforeach; ?></span>
                        <?php endif; ?>
                        <?php if ($entry['claim'] !== null): ?>
                            <br><?= $t('Claim: %s', $entry['claim']['actor']) ?><?= $entry['claim']['expired'] ? ' ' . $t('(expired)') : '' ?><?php if ($entry['claim']['expires_at'] !== null): ?><?= $t(', expires %s', $entry['claim']['expires_at']) ?><?php endif; ?>
                        <?php endif; ?>
                        <?php foreach ($entry['sessions'] as $session): ?>
                            <br><?= $t('Session %s: %s', $session['session_id'], $ownerState($session['status'])) ?><?php if ($session['claimed_by'] !== null): ?> (<?= TemplateRenderer::escape($session['claimed_by']) ?>)<?php endif; ?>
                        <?php endforeach; ?>
                        <?php foreach ($entry['blockers'] as $blocker): ?>
                            <br><?= $t('Blocker (%s): %s', $blocker['owner'], $blocker['message']) ?>
                        <?php endforeach; ?>
                        <?php foreach ($entry['disagreements'] as $disagreement): ?>
                            <br><?= $t('Disagreement (%s, <code>%s</code>): %s', $disagreement['owner'], $disagreement['code'], $disagreement['message']) ?>
                        <?php endforeach; ?>
                        <?php if ($entry['error'] !== null): ?>
                            <br><?= $t('Error: %s', $entry['error']) ?>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
<?php endforeach; ?>

<?php if ($view->unreadableSources !== []): ?>
    <section class="panel">
        <h2><?= $t('Unreadable sources') ?></h2>
        <ul>
            <?php foreach ($view->unreadableSources as $source): ?>
                <li><?= TemplateRenderer::escape($source['source']) ?>: <?= TemplateRenderer::escape($source['error']) ?></li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>

<?php require __DIR__ . '/../layout/footer.php'; ?>
