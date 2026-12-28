<?php
use voku\AgentUi\Integration\AgentLoop\WorkflowGraphSnapshot;
use voku\AgentUi\View\TemplateRenderer;
use voku\AgentUi\View\WorkflowGraphSvg;

/** @var array{graph: ?WorkflowGraphSnapshot, graph_unreadable?: bool, graph_too_large?: bool} $model */
$t ??= TemplateRenderer::english();
$plain ??= TemplateRenderer::englishPlainText();
$stateLabel ??= TemplateRenderer::englishStateLabel();
$graph = $model['graph'];
?>
<?php if ($model['graph_unreadable'] ?? false): ?>
<p class="note" data-workflow-graph-unreadable><?= $t('agent-loop could not read the execution plan or state of this task, so there is no graph. The server log has the reason.') ?></p>
<?php elseif ($model['graph_too_large'] ?? false): ?>
<p class="note" data-workflow-graph-too-large><?= $t('This graph is too large for live updates. Reload the page to see it.') ?></p>
<?php elseif ($graph === null): ?>
<p class="muted" data-workflow-graph-empty><?= $t('agent-loop has no current execution plan for this task, so there is no graph. The plan comes with the Run; the manual profile has none.') ?></p>
<?php else: ?>
<?php
$svg = new WorkflowGraphSvg($stateLabel, [
    'title' => $plain('Execution plan and the routes the Run took'),
    'round' => $plain('Review round · any order'),
    'end' => $plain('End'),
    'human' => $plain('human decision'),
    'attempt' => $plain('attempt %d'),
]);
?>
<div class="workflow-graph__scroll" data-workflow-scroll data-workflow-run="<?= TemplateRenderer::escape($graph->runId) ?>" tabindex="0" role="region" aria-label="<?= $t('Workflow Graph') ?>"><?= $svg->draw($graph) ?></div>
<?php if ($graph->attention !== null): ?>
<p class="note" data-workflow-graph-attention="<?= TemplateRenderer::escape($graph->attention) ?>"><?= $t('agent-loop is waiting for a human: %s', $stateLabel($graph->attention)) ?></p>
<?php endif; ?>
<?php
$order = [];
foreach ($graph->stages as $index => $stage) {
    $order[$stage['id']] = $index;
}
$hasHuman = false;
$hasBack = false;
// As in the drawing: one review alone has no order to choose, so it has no frame.
$hasRound = count(array_filter(array_column($graph->stages, 'round'))) > 1;
foreach ($graph->routes as $route) {
    $hasHuman = $hasHuman || $route['human_only'];
    $from = $order[$route['from']] ?? 0;
    $to = $route['to'] === null ? count($order) : ($order[$route['to']] ?? $from);
    $hasBack = $hasBack || $to < $from;
}
?>
<p class="note workflow-graph__legend">
    <span class="workflow-graph__key workflow-graph__key--taken"><?= $t('taken by the Run') ?></span>
    <span class="workflow-graph__key workflow-graph__key--possible"><?= $t('allowed by the plan, not taken') ?></span>
    <?php if ($hasHuman): ?>
    <span class="workflow-graph__key workflow-graph__key--human"><?= $t('human decision') ?></span>
    <?php endif; ?>
    <?php if ($hasBack): ?>
    <span class="workflow-graph__key workflow-graph__key--back"><?= $t('way back to an earlier stage') ?></span>
    <?php endif; ?>
    <?php if ($hasRound): ?>
    <span><?= $t('Review round · any order') ?></span>
    <?php endif; ?>
    <span class="workflow-graph__status workflow-graph__status--done"><?= TemplateRenderer::escape($stateLabel('done')) ?></span>
    <span class="workflow-graph__status workflow-graph__status--current"><?= TemplateRenderer::escape($stateLabel('current')) ?></span>
    <span class="workflow-graph__status workflow-graph__status--waiting"><?= TemplateRenderer::escape($stateLabel('waiting')) ?></span>
    <span class="workflow-graph__status workflow-graph__status--pending"><?= TemplateRenderer::escape($stateLabel('pending')) ?></span>
    <span><?= $t('execution profile: %s', $graph->profile) ?></span>
</p>
<details class="workflow-graph__history" data-workflow-history>
    <summary><?= $t('Accepted results (%d)', count($graph->transitions)) ?></summary>
    <?php if ($graph->transitions === []): ?>
    <p class="muted"><?= $t('agent-loop has accepted no result yet.') ?></p>
    <?php endif; ?>
    <ol data-workflow-transitions>
        <?php foreach ($graph->transitions as $transition): ?>
            <?php
            $targets = [];
            foreach ($transition['routes'] as $route) {
                $targets[$graph->routes[$route]['to'] ?? $plain('End')] = true;
            }
            ?>
        <li data-wf-stage="<?= TemplateRenderer::escape($transition['stage']) ?>" data-wf-routes="<?= implode(' ', $transition['routes']) ?>"><strong><?= TemplateRenderer::escape($transition['stage']) ?></strong> · <?= $t('attempt %d', $transition['attempt']) ?> · <?= TemplateRenderer::escape($stateLabel($transition['outcome'])) ?> → <?= $targets === [] ? $t('the Run stayed here') : TemplateRenderer::escape(implode(', ', array_keys($targets))) ?></li>
        <?php endforeach; ?>
    </ol>
</details>
<div data-workflow-stages hidden>
    <?php foreach ($graph->stages as $stage): ?>
    <div data-wf-detail="<?= TemplateRenderer::escape($stage['id']) ?>">
        <strong><?= TemplateRenderer::escape($stage['id']) ?></strong>
        <span class="small faint"><?= $stage['role'] === null ? $t('run by agent-loop') : $t('role: %s', $stage['role']) ?></span>
        <ul>
            <?php foreach ($graph->routes as $route): ?>
                <?php if ($route['from'] === $stage['id']): ?>
            <li><?= TemplateRenderer::escape($stateLabel($route['outcome'])) ?> → <?= TemplateRenderer::escape($route['to'] ?? $plain('End')) ?><?php if ($route['human_only']): ?> · <?= $t('human decision') ?><?php endif; ?></li>
                <?php endif; ?>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>
