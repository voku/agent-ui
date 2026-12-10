<?php

use voku\AgentUi\Integration\AgentLoop\DecisionCardSnapshot;
use voku\AgentUi\View\TemplateRenderer;

/**
 * The full decision card agent-loop's coordination view carries for one task, read-only.
 *
 * @var array{taskId: string, decisionCard: DecisionCardSnapshot, nextActionKind: ?string, nextAction: ?string, taskPage: string|false|null, observedAt: string} $model
 */
$taskId = $model['taskId'];
$decisionCard = $model['decisionCard'];
$taskPage = $model['taskPage'];

$title = 'Decision · ' . $taskId . ' · agent-ui';
$nav = 'coordination';
$projectLabel = 'coordination';
require __DIR__ . '/../layout/header.php';
?>
<div class="page-head">
    <span class="page-head__id">workflow status --all · agent-loop</span>
    <h1>Pending decision for <?= TemplateRenderer::escape($taskId) ?></h1>
    <p class="lede">agent-loop's decision card, as its coordination view carries it<?= $model['observedAt'] !== '' ? ' (observed ' . TemplateRenderer::escape($model['observedAt']) . ')' : '' ?>. This page is read-only: it records nothing and grants no authority.</p>
</div>

<section class="panel panel--attention" id="decision" aria-label="Pending decision" data-coordination-decision-card>
    <?php $decisionCardDomId = 'coordination-decision-card'; require __DIR__ . '/../task/_decision-card.php'; ?>
</section>

<section class="panel">
    <?php if ($model['nextAction'] !== null): ?>
        <p>Next<?php if ($model['nextActionKind'] !== null): ?> (<?= TemplateRenderer::escape($model['nextActionKind']) ?>)<?php endif; ?>: <code><?= TemplateRenderer::escape($model['nextAction']) ?></code></p>
    <?php endif; ?>
    <?php if (is_string($taskPage)): ?>
        <p>The task page records the decision: <a href="<?= TemplateRenderer::escape($taskPage) ?>"><?= TemplateRenderer::escape($taskId) ?></a>.</p>
    <?php else: ?>
        <p class="note">agent-ui has no task page for this task, so it offers no decision form. Answer the decision with the choice's agent-loop command above.</p>
    <?php endif; ?>
    <p><a href="/coordination">Back to Coordination</a></p>
</section>

<?php require __DIR__ . '/../layout/footer.php'; ?>
