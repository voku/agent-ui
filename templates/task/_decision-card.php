<?php

use voku\AgentUi\Integration\AgentLoop\DecisionCardSnapshot;
use voku\AgentUi\View\Presentation;
use voku\AgentUi\View\TemplateRenderer;

/**
 * agent-loop's decision card, printed as Loop wrote it, ahead of the decision forms.
 *
 * Every sentence below comes from the owner. agent-ui adds headings and layout
 * only. It follows Loop's decision-first order (question, goal, what is
 * blocked, then the choices, then the rest as details) and does not shorten
 * or reinterpret the subject, and a choice's
 * command is shown exactly, including its placeholders. The forms underneath
 * remain the only way this page records anything.
 *
 * @var DecisionCardSnapshot $decisionCard
 * @var string               $decisionCardDomId unique prefix for copy targets
 */
/** @var \Closure(string, string|int...): string $t */
$t ??= TemplateRenderer::english();
// Null when agent-loop sent no brief or one with a shape this page does not draw; the card then keeps its own lead.
$brief = $decisionCard->brief;
$stateLabel ??= TemplateRenderer::englishStateLabel();
?>
<article class="decision-card" aria-label="<?= TemplateRenderer::escape($decisionCard->title) ?>">
    <p class="provenance provenance--authority"><?= $t('agent-loop · decision card') ?></p>
    <h3 class="decision-card__title" lang="<?= TemplateRenderer::escape($decisionCard->language) ?>"><?= TemplateRenderer::escape($decisionCard->title) ?></h3>
    <?php if ($decisionCard->language !== $decisionCard->requestedLanguage): ?>
        <p class="small note"><?= $t('agent-loop wrote this card in <code>%s</code>; <code>%s</code> was requested. The text is shown as the owner wrote it.', $decisionCard->language, $decisionCard->requestedLanguage) ?></p>
    <?php endif; ?>

    <?php if ($brief !== null): ?>
        <?php require __DIR__ . '/_decision-brief.php'; ?>
    <?php endif; ?>
    <?php // Loop's brief already states the question, goal, what is blocked and what approval authorizes. ?>
    <?php if ($brief === null && ($decisionCard->question !== null || $decisionCard->goal !== null || $decisionCard->blocked !== null)): ?>
        <dl class="decision-card__lead" lang="<?= TemplateRenderer::escape($decisionCard->language) ?>" data-decision-first>
            <?php if ($decisionCard->question !== null): ?>
                <div class="decision-card__question"><dt><?= $t('Decision') ?></dt><dd><?= TemplateRenderer::escape($decisionCard->question) ?></dd></div>
            <?php endif; ?>
            <?php if ($decisionCard->goal !== null): ?>
                <div><dt><?= $t('Goal') ?></dt><dd><?= TemplateRenderer::escape($decisionCard->goal) ?></dd></div>
            <?php endif; ?>
            <?php if ($decisionCard->blocked !== null): ?>
                <div><dt><?= $t('Blocked') ?></dt><dd><?= TemplateRenderer::escape($decisionCard->blocked) ?></dd></div>
            <?php endif; ?>
        </dl>
    <?php endif; ?>

    <?php if ($brief === null): ?>
        <p class="decision-card__authorizes"><strong><?= TemplateRenderer::escape($decisionCard->authorizes) ?></strong></p>
    <?php endif; ?>
    <?php if (!($detailsBelowTheForm ?? false)) { require __DIR__ . '/_decision-card-details.php'; } ?>
</article>
