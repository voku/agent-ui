<?php

use voku\AgentLoop\Workflow\TaskContract;
use voku\AgentLoop\Workflow\WorkflowHumanDecisionProjection;
use voku\AgentUi\Integration\AgentKanban\CardSnapshot;
use voku\AgentUi\Integration\AgentLoop\WorkflowProgressSnapshot;
use voku\AgentUi\View\Presentation;
use voku\AgentUi\View\TemplateRenderer;

$t ??= TemplateRenderer::english();
$plain ??= TemplateRenderer::englishPlainText();
$stateLabel ??= TemplateRenderer::englishStateLabel();
$nextActionHint ??= TemplateRenderer::englishNextActionHint();
/** @var array{card: CardSnapshot, progress: WorkflowProgressSnapshot, contract: ?TaskContract, human_decisions: WorkflowHumanDecisionProjection, pending_attention?: ?\voku\AgentLoop\Execution\AttentionRequest} $model */
$card = $model['card'];
$progress = $model['progress'];
$contract = $model['contract'];
$decisions = $model['human_decisions'];
$pendingAttention = $model['pending_attention'] ?? null;

$activeStep = null;
foreach ($progress->steps as $step) {
    if ($step->status === 'blocked' || $step->status === 'current') {
        $activeStep = $step;
        break;
    }
}
$humanRequired = $decisions->actions !== [] || $pendingAttention !== null;
$contractApproved = $contract !== null && $contract->status === TaskContract::APPROVED;
?>
<section class="panel workflow-brief" aria-label="<?= $t('Current task briefing') ?>">
    <div class="action__head">
        <div>
            <p class="eyebrow" style="margin:0"><?= $t('Developer briefing · owner-backed') ?></p>
            <h2 class="workflow-brief__goal"><?= TemplateRenderer::escape($contract?->goal ?? $card->title) ?></h2>
        </div>
        <span class="pill pill--<?= TemplateRenderer::escape(Presentation::tone($progress->state)) ?>"><?= TemplateRenderer::escape($stateLabel($progress->state)) ?></span>
    </div>

    <div class="workflow-brief__facts">
        <div>
            <span class="small faint"><?= $t('Current workflow stage') ?></span>
            <strong><?= TemplateRenderer::escape($activeStep?->label ?? $plain('No active timeline stage')) ?></strong>
            <?php if ($activeStep?->reason !== null): ?>
                <p class="small note"><?= TemplateRenderer::escape($activeStep->reason) ?></p>
            <?php endif; ?>
        </div>
        <div>
            <span class="small faint"><?= $t('Contract authority') ?></span>
            <strong><?= $contract === null ? $t('No Contract yet') : ($contractApproved ? $t('Approved revision %d', (int) $contract->revision) : $t('Not approved · revision %d', (int) $contract->revision)) ?></strong>
            <p class="small note"><?= $humanRequired ? $t('A human decision is available above.') : $t('No recordable human decision is currently projected.') ?></p>
        </div>
    </div>

    <div class="workflow-brief__next">
        <span class="small faint"><?= $t('What needs to happen next · agent-loop') ?></span>
        <?php if (($publication = $progress->pendingPublication) !== null): ?>
            <div data-pending-publication style="overflow-wrap:anywhere">
                <h3><?= $t('Verify needs CI evidence') ?></h3>
                <p><?= $t('Publish the reviewed candidate if needed. Once the trusted workflow finishes, submit its run URL through the CLI.') ?></p>
                <details><summary><?= $t('Candidate and CLI instructions') ?></summary>
                <p><code><?= TemplateRenderer::escape($publication['workflow']) ?></code></p>
                <p><?= $t('Base commit → candidate tree') ?></p>
                <p><code><?= TemplateRenderer::escape($publication['base_commit']) ?></code> → <code><?= TemplateRenderer::escape($publication['candidate_tree']) ?></code></p>
                <p><?= TemplateRenderer::escape($publication['instruction']) ?></p>
                <p class="small note"><?= TemplateRenderer::escape($publication['restriction']) ?></p>
                </details>
            </div>
        <?php else: ?>
        <p class="workflow-brief__hint"><?= TemplateRenderer::escape($nextActionHint($progress->nextActionKind)) ?></p>
        <p class="small note"><?= $t('The exact command or instruction is shown in the canonical next-action panel above. This briefing does not execute it.') ?></p>
        <?php endif; ?>
    </div>

    <?php if ($contract !== null): ?>
        <details class="workflow-brief__contract">
            <summary><?= $t('Approved or proposed boundaries · %d', (int) $contract->revision) ?></summary>
            <div class="workflow-brief__facts">
                <div>
                    <span class="small faint"><?= $t('Files and paths in scope (%d)', count($contract->scope)) ?></span>
                    <?php foreach ($contract->scope as $path): ?>
                        <code class="workflow-brief__line"><?= TemplateRenderer::escape($path) ?></code>
                    <?php endforeach; ?>
                </div>
                <div>
                    <span class="small faint"><?= $t('Required validation (not a passing result)') ?></span>
                    <?php foreach ($contract->validation as $command): ?>
                        <code class="workflow-brief__line"><?= TemplateRenderer::escape($command) ?></code>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php if ($contract->nonGoals !== []): ?>
                <p class="small"><strong><?= $t('Out of scope:') ?></strong> <?= TemplateRenderer::escape(implode('; ', $contract->nonGoals)) ?></p>
            <?php endif; ?>
            <?php if ($contract->acceptanceCriteria !== []): ?>
                <p class="small"><strong><?= $t('Acceptance:') ?></strong> <?= TemplateRenderer::escape(implode('; ', $contract->acceptanceCriteria)) ?></p>
            <?php endif; ?>
            <p class="small note"><?= $t('Planned validation is not execution evidence. Check the evidence and review views for actual results.') ?></p>
        </details>
    <?php endif; ?>

    <nav class="workflow-brief__links" aria-label="<?= $t('Task workbench navigation') ?>">
        <?php if ($humanRequired): ?><a class="btn btn--primary btn--small" href="#workflow-approval"><?= $t('Review the decision') ?></a><?php endif; ?>
        <a class="btn btn--small" href="#workflow-graph"><?= $t('Workflow graph') ?></a>
        <a class="btn btn--small" href="/task/<?= rawurlencode($card->id) ?>/evidence"><?= $t('Evidence') ?></a>
        <a class="btn btn--small" href="/task/<?= rawurlencode($card->id) ?>/work"><?= $t('Work &amp; review') ?></a>
        <a class="btn btn--small" href="/task/<?= rawurlencode($card->id) ?>/prompts?recipe=continue-until-done"><?= $t('Prompts') ?></a>
        <?php if (getenv('AGENT_UI_TERMINAL_TASK') === $card->id && \voku\AgentUi\Runtime\LocalTerminal::origin() !== null): ?>
            <a class="btn btn--small" href="#workflow-terminal"><?= $t('Browser terminal') ?></a>
        <?php endif; ?>
    </nav>
    <p class="small faint"><?= $t('Source: agent-loop workflow projection + exact Contract. Terminal output is not used to infer progress, approval, or verification.') ?></p>
</section>
