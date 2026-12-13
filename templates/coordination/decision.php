<?php

use voku\AgentUi\Integration\AgentLoop\DecisionCardSnapshot;
use voku\AgentUi\View\TemplateRenderer;

/**
 * The full decision card agent-loop's coordination view carries for one task, read-only.
 *
 * @var array{taskId: string, decisionCard: DecisionCardSnapshot, nextActionKind: ?string, nextAction: ?string, taskPage: string|false|null, observedAt: string} $model
 */
/** @var \Closure(string, string|int...): string $t */
$t ??= TemplateRenderer::english();
$taskId = $model['taskId'];
$decisionCard = $model['decisionCard'];
$taskPage = $model['taskPage'];

$title = $t('Decision') . ' · ' . $taskId . ' · agent-ui';
$nav = 'coordination';
$projectLabel = 'coordination';
require __DIR__ . '/../layout/header.php';
?>
<div class="page-head">
    <span class="page-head__id">workflow status --all · agent-loop</span>
    <h1><?= $t('Pending decision for %s', $taskId) ?></h1>
    <p class="lede"><?= $model['observedAt'] !== '' ? $t('agent-loop\'s decision card, as its coordination view carries it (observed %s). This page is read-only: it records nothing and grants no authority.', $model['observedAt']) : $t('agent-loop\'s decision card, as its coordination view carries it. This page is read-only: it records nothing and grants no authority.') ?></p>
</div>

<section class="panel panel--attention" id="decision" aria-label="<?= $t('Pending decision') ?>" data-coordination-decision-card>
    <?php $decisionCardDomId = 'coordination-decision-card'; require __DIR__ . '/../task/_decision-card.php'; ?>
</section>

<section class="panel">
    <?php if ($model['nextAction'] !== null): ?>
        <p><?= $model['nextActionKind'] !== null ? $t('Next (%s): <code>%s</code>', $model['nextActionKind'], $model['nextAction']) : $t('Next: <code>%s</code>', $model['nextAction']) ?></p>
    <?php endif; ?>
    <?php if (is_string($taskPage)): ?>
        <p><?= $t('The task page records the decision: <a href="%s">%s</a>.', $taskPage, $taskId) ?></p>
    <?php else: ?>
        <p class="note"><?= $t('agent-ui has no task page for this task, so it offers no decision form. Answer the decision with the choice\'s agent-loop command above.') ?></p>
    <?php endif; ?>
    <p><a href="/coordination"><?= $t('Back to Coordination') ?></a></p>
</section>

<?php require __DIR__ . '/../layout/footer.php'; ?>
