<?php
use voku\AgentLoop\Execution\AttentionRequest;
use voku\AgentLoop\Execution\AttentionResolution;
use voku\AgentLoop\Workflow\WorkflowAttentionProjection;
use voku\AgentLoop\Workflow\TaskContract;
use voku\AgentLoop\Workflow\WorkflowHumanDecisionProjection;
use voku\AgentUi\Integration\AgentKanban\CardSnapshot;
use voku\AgentUi\View\Presentation;
use voku\AgentUi\View\TemplateRenderer;

/** @var array{card: CardSnapshot, human_decisions: WorkflowHumanDecisionProjection, decision_card?: ?\voku\AgentUi\Integration\AgentLoop\DecisionCardSnapshot, decision_explanation?: ?\voku\AgentUi\Integration\AgentLoop\DecisionExplanationSnapshot, contract: ?TaskContract, csrf_token: string, pending_attention?: ?AttentionRequest, attention_decision?: ?WorkflowAttentionProjection, attention_history?: list<AttentionResolution>, head_commit?: ?string} $model */
/** @var \Closure(string, string|int...): string $t */
$t ??= TemplateRenderer::english();
$stateLabel ??= TemplateRenderer::englishStateLabel();
$card = $model['card'];
$decisions = $model['human_decisions'];
$blocks = null; // Filled by the shared card only when it renders a supported brief.
$decisionCard = $model['decision_card'] ?? null;
$explanation = $model['decision_explanation'] ?? null;
$contract = $model['contract'];
$csrf = $model['csrf_token'];
$pendingAttention = $model['pending_attention'] ?? null;
$attentionDecision = $model['attention_decision'] ?? null;
$attentionHistory = $model['attention_history'] ?? [];
$headCommit = $model['head_commit'] ?? null;
$reviewUrl = '/task/' . rawurlencode($card->id) . '/review.html';
$explanationUrl = '/task/' . rawurlencode($card->id) . '/explanation.html';
if ($explanation?->digest !== null) {
    $explanationUrl .= '?digest=' . rawurlencode($explanation->digest);
}
?>
<?php if ($decisionCard !== null): ?>
    <h2 class="eyebrow"><?= $t('Decision agent-loop is waiting for') ?></h2>
    <section class="panel panel--attention">
        <?php $decisionCardDomId = 'progress-decision-card'; require __DIR__ . '/_decision-card.php'; ?>
    </section>
<?php endif; ?>
<?php if ($explanation !== null): ?>
    <h2 class="eyebrow"><?= $t('Agent\'s explanation of this decision') ?></h2>
    <section class="panel" data-decision-explanation="<?= TemplateRenderer::escape($explanation->status) ?>">
        <?php if ($explanation->error !== null): ?>
            <p class="small note"><span class="pill pill--attention"><?= $t('unreadable') ?></span> <?= $t('agent-loop could not read the saved explanation: %s', $explanation->error) ?></p>
        <?php else: ?>
            <div class="action__head">
                <strong><?= TemplateRenderer::escape($explanation->title ?? '') ?></strong>
                <span class="pill pill--<?= TemplateRenderer::escape($explanation->status === 'current' ? 'ok' : 'attention') ?>"><?= TemplateRenderer::escape($explanation->status) ?></span>
            </div>
            <?php if ($explanation->status !== 'current' && $explanation->reason !== null): ?>
                <p class="small note"><?= TemplateRenderer::escape($explanation->reason) ?></p>
            <?php endif; ?>
            <details class="review-frame"<?= $explanation->status === 'current' ? ' open' : '' ?>>
                <summary><?= $t('agent-loop explanation page') ?></summary>
                <p class="small" style="margin:6px 0 0"><a href="<?= TemplateRenderer::escape($explanationUrl) ?>" target="_blank" rel="noopener"><?= $t('Open the explanation in a new tab ↗') ?></a></p>
                <iframe title="<?= $t('agent-loop decision explanation') ?>" src="<?= TemplateRenderer::escape($explanationUrl) ?>" sandbox="allow-scripts" loading="lazy"></iframe>
                <p class="small faint"><?= $t('Written by an agent and rendered by agent-loop in an isolated sandbox, diagrams included. It is a reading aid, not authority; only the decision forms record a decision.') ?></p>
            </details>
        <?php endif; ?>
    </section>
<?php endif; ?>
<?php if ($pendingAttention !== null): ?>
    <h2 class="eyebrow"><?= $t('Human attention required') ?></h2>
    <section class="panel panel--attention">
        <div class="action__head">
            <div>
                <span class="pill pill--<?= TemplateRenderer::escape(Presentation::tone($pendingAttention->kind->value)) ?>"><?= TemplateRenderer::escape($stateLabel($pendingAttention->kind->value)) ?></span>
                <strong style="margin-left:8px"><?= $t('Attention required: stage %s', $pendingAttention->stageId ?? 'execution') ?></strong>
            </div>
            <span class="small faint"><?= $t('created %s', $pendingAttention->createdAt) ?></span>
        </div>

        <?php // Keep the entire message when Loop shortens or wraps it in the brief. ?>
        <?php if ($blocks === null || (!str_contains($blocks['text'], $pendingAttention->message) && !str_contains($blocks['after'] ?? '', $pendingAttention->message))): ?>
        <div class="workflow-brief__next" style="margin-top:12px">
            <strong><?= $t('What this attention means') ?></strong>
            <p class="small" style="margin:5px 0 0"><?= TemplateRenderer::escape($pendingAttention->message) ?></p>
        </div>
        <?php endif; ?>

        <dl class="decision-facts">
            <div><dt><?= $t('Attention') ?></dt><dd><code><?= TemplateRenderer::escape($pendingAttention->id) ?></code></dd></div>
            <div><dt><?= $t('Run') ?></dt><dd><code><?= TemplateRenderer::escape($pendingAttention->runId) ?></code></dd></div>
            <?php if ($attentionDecision !== null): ?>
                <div><dt><?= $t('Contract revision') ?></dt><dd><?= (int) $attentionDecision->contractRevision ?></dd></div>
                <div><dt><?= $t('Attempt') ?></dt><dd><?= (int) $attentionDecision->attempt ?></dd></div>
                <div><dt><?= $t('Repository HEAD') ?></dt><dd><code><?= TemplateRenderer::escape($attentionDecision->headCommit === null ? $t('unavailable') : substr($attentionDecision->headCommit, 0, 12)) ?></code></dd></div>
                <div><dt><?= $t('Scope') ?></dt><dd><?php foreach ($attentionDecision->scope as $path): ?><code class="decision-facts__chip"><?= TemplateRenderer::escape($path) ?></code><?php endforeach; ?></dd></div>
            <?php endif; ?>
        </dl>
        <p class="small note"><?= $t('Resolving records a human decision in agent-loop, bound to exactly this run, Contract revision, plan, attempt and HEAD. The stage then resumes in a new attempt and receives your response. Agents cannot resolve their own Attention.') ?></p>

        <?php if ($attentionDecision !== null && in_array(WorkflowAttentionProjection::RESOLVE, $attentionDecision->actions, true)): ?>
        <form class="form" method="post" data-workflow-approval-form data-workflow-decision-form action="/task/<?= TemplateRenderer::escape($card->id) ?>/attention" style="margin-top:12px">
            <input type="hidden" name="_csrf" value="<?= TemplateRenderer::escape($csrf) ?>">
            <input type="hidden" name="return_to" value="progress">
            <input type="hidden" name="attention_id" value="<?= TemplateRenderer::escape($pendingAttention->id) ?>">
            <input type="hidden" name="revision" value="<?= (int) $attentionDecision->contractRevision ?>">
            <input type="hidden" name="execution_plan_digest" value="<?= TemplateRenderer::escape($attentionDecision->executionPlanDigest) ?>">
            <input type="hidden" name="attempt" value="<?= (int) $attentionDecision->attempt ?>">
            <input type="hidden" name="candidate_revision" value="<?= TemplateRenderer::escape($attentionDecision->candidateRevision) ?>">
            <input type="hidden" name="head_commit" value="<?= TemplateRenderer::escape($attentionDecision->headCommit ?? '') ?>">
            <label class="field field--wide"><span><?= $t('Response for the resumed stage · optional') ?></span>
                <textarea name="response" maxlength="4000" rows="3" placeholder="<?= $t('e.g. Use the existing helper instead of adding a new one; keep the public API unchanged.') ?>"></textarea>
            </label>
            <div class="form__row">
                <label class="field"><span><?= $t('Resolved by') ?></span><input required maxlength="200" name="actor" autocomplete="name" placeholder="<?= $t('who is resolving') ?>" data-remember-actor></label>
                <button class="btn btn--primary" type="submit"><?= $t('Resolve Attention') ?></button>
            </div>
            <p class="small note" data-workflow-approval-status aria-live="polite" hidden></p>
        </form>
        <?php else: ?>
        <p class="note"><?= $t('agent-loop does not currently project a resolvable decision for this Attention, for example because the Contract revision changed since the stage paused. Nothing can be recorded here; follow the canonical next action instead.') ?></p>
        <?php endif; ?>
    </section>
<?php elseif (($decisions->allows(WorkflowHumanDecisionProjection::APPROVE_CONTRACT) || $decisions->allows(WorkflowHumanDecisionProjection::REJECT_CONTRACT)) && $contract !== null): ?>
    <?php $approveAllowed = $decisions->allows(WorkflowHumanDecisionProjection::APPROVE_CONTRACT); ?>
    <h2 class="eyebrow"><?= $t('Human decision required') ?></h2>
    <section class="panel panel--attention">
        <div class="action__head">
            <div>
                <span class="pill pill--attention"><?= $approveAllowed ? $t('Contract approval') : $t('Contract decision') ?></span>
                <strong style="margin-left:8px"><?= $approveAllowed ? $t('Approve revision %d', (int) $contract->revision) : $t('Reject revision %d', (int) $contract->revision) ?></strong>
            </div>
            <span class="small faint"><?= $t('planned by %s', $contract->plannedBy) ?></span>
        </div>

        <div class="workflow-brief__next" style="margin-top:12px">
            <strong><?= $t('What this decision means') ?></strong>
            <?php if (!$approveAllowed): ?>
            <p class="small" style="margin:5px 0 0"><?= $t('agent-loop offers neither approval nor a change request for this revision now, because the task itself is blocked; only rejecting it is legal, which gives the task up. The rejection records who decided and why, and the revision never authorizes work.') ?></p>
            <?php else: ?>
            <p class="small" style="margin:5px 0 0"><?= $t('Approving gives the coding agent authority to work only within this exact Contract revision and its listed scope. Validation, evidence, review and closeout remain separate gates. Nothing here claims that the work or tests are done.') ?></p>
            <p class="small" style="margin:5px 0 0"><?= $t('To change the goal, allowed paths or acceptance criteria, revise the Contract instead of approving it. The agent must then follow the next owner-projected action.') ?></p>
            <?php endif; ?>
        </div>

        <?php /* With Loop's card above, the restated terms are reference, as on the Task page. */ ?>
        <details data-progress-contract-terms<?= $decisionCard === null ? ' open' : '' ?> style="margin-top:14px">
        <summary><strong><?= $t('Contract revision %d · full terms', (int) $contract->revision) ?></strong></summary>
        <p style="margin:8px 0"><strong><?= $t('Goal:') ?></strong> <?= TemplateRenderer::escape($contract->goal) ?></p>
        <div class="grid" style="font-size:12px;margin:8px 0">
            <div>
                <span class="faint"><?= $t('Scope (%d):', count($contract->scope)) ?></span>
                <div class="stack" style="margin-top:2px">
                    <?php foreach ($contract->scope as $path): ?><code><?= TemplateRenderer::escape($path) ?></code><?php endforeach; ?>
                </div>
            </div>
            <div>
                <span class="faint"><?= $t('Validation (%d):', count($contract->validation)) ?></span>
                <div class="stack" style="margin-top:2px">
                    <?php foreach ($contract->validation as $validation): ?><code><?= TemplateRenderer::escape($validation) ?></code><?php endforeach; ?>
                </div>
            </div>
        </div>

        <?php if ($contract->nonGoals !== []): ?>
            <p class="small"><span class="faint"><?= $t('Non-goals:') ?></span> <?= TemplateRenderer::escape(implode(', ', $contract->nonGoals)) ?></p>
        <?php endif; ?>
        <?php if ($contract->acceptanceCriteria !== []): ?>
            <div style="margin-top:8px">
                <span class="small faint"><?= $t('Acceptance criteria:') ?></span>
                <ul class="small" style="margin:4px 0 0;padding-left:18px">
                    <?php foreach ($contract->acceptanceCriteria as $criterion): ?>
                        <li><?= TemplateRenderer::escape($criterion) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
        </details>

        <?php if ($approveAllowed): ?>
        <?php if (getenv('AGENT_UI_TERMINAL_TASK') === $card->id && \voku\AgentUi\Runtime\LocalTerminal::origin() !== null): ?>
        <details>
            <summary><?= $t('Let the CLI wait for this approval') ?></summary>
            <p class="note"><?= $t('Run this in the project root before approving. It waits up to five minutes, then rechecks Loop only if this revision was approved.') ?></p>
            <div class="codeblock"><pre id="wait-for-contract">vendor/bin/agent-ui session wait <?= TemplateRenderer::escape($card->id) ?> --revision=<?= (int) $contract->revision ?> &amp;&amp; vendor/bin/agent-loop enter <?= TemplateRenderer::escape($card->id) ?> --format=json</pre><button type="button" class="copy" hidden data-copy-target="wait-for-contract"><?= $t('Copy') ?></button></div>
        </details>
        <?php endif; ?>
        <form class="form" method="post" data-workflow-approval-form data-workflow-decision-form action="/task/<?= TemplateRenderer::escape($card->id) ?>/approve" style="margin-top:16px">
            <input type="hidden" name="_csrf" value="<?= TemplateRenderer::escape($csrf) ?>">
            <input type="hidden" name="return_to" value="progress">
            <input type="hidden" name="revision" value="<?= (int) $contract->revision ?>">
            <input type="hidden" name="contract_sha256" value="<?= TemplateRenderer::escape($contract->contentSha256()) ?>">
            <?php if ($explanation?->status === 'current' && $explanation->digest !== null): ?>
                <input type="hidden" name="explanation_digest" value="<?= TemplateRenderer::escape($explanation->digest) ?>">
            <?php endif; ?>
            <?php if ($headCommit !== null): ?><input type="hidden" name="head_commit" value="<?= TemplateRenderer::escape($headCommit) ?>"><?php endif; ?>
            <p class="note" style="margin:0 0 10px"><?= $headCommit !== null ? $t('This records human authority over this exact Contract revision at HEAD <code>%s</code>. It does not approve implementation, validation, review, or Learning.', substr($headCommit, 0, 12)) : $t('This records human authority over this exact Contract revision. It does not approve implementation, validation, review, or Learning.') ?></p>
            <div class="form__row">
                <label class="field"><span><?= $t('Approver') ?></span><input required maxlength="200" name="actor" autocomplete="name" placeholder="<?= $t('who is approving') ?>" data-remember-actor></label>
                <button class="btn btn--primary" type="submit"><?= $t('Approve Contract') ?></button>
                <a class="btn" href="/task/<?= TemplateRenderer::escape($card->id) ?>/contract"><?= $t('Revise before approving') ?></a>
            </div>
            <p class="small note" data-workflow-approval-status aria-live="polite" hidden></p>
        </form>
        <?php endif; ?>
        <?php if ($decisions->allows(WorkflowHumanDecisionProjection::REJECT_CONTRACT)): ?>
        <details class="decision-reject"<?= $approveAllowed ? '' : ' open' ?>>
            <summary><?= $approveAllowed ? $t('Request changes or reject this revision instead') : $t('Reject this revision') ?></summary>
            <form class="form" method="post" data-workflow-decision-form action="/task/<?= TemplateRenderer::escape($card->id) ?>/reject" style="margin-top:10px">
                <input type="hidden" name="_csrf" value="<?= TemplateRenderer::escape($csrf) ?>">
                <input type="hidden" name="return_to" value="progress">
                <input type="hidden" name="revision" value="<?= (int) $contract->revision ?>">
            <?php if ($explanation?->status === 'current' && $explanation->digest !== null): ?>
                <input type="hidden" name="explanation_digest" value="<?= TemplateRenderer::escape($explanation->digest) ?>">
            <?php endif; ?>
                <?php if ($headCommit !== null): ?><input type="hidden" name="head_commit" value="<?= TemplateRenderer::escape($headCommit) ?>"><?php endif; ?>
                <?php if ($approveAllowed): ?>
                <p class="note" style="margin:0 0 10px"><?= $t('Either way, agent-loop records who decided on revision %d and why, and the revision never authorizes work. After a change request the agent is routed to propose a new revision that addresses your reason; after a rejection the task stays blocked until a human decides to re-plan it.', (int) $contract->revision) ?></p>
                <fieldset class="decision-kind">
                    <legend class="small"><?= $t('Decision') ?></legend>
                    <label><input type="radio" name="kind" value="change_request" checked> <?= $t('Request changes') ?> <span class="small faint"><?= $t('· the task is right, this revision is not yet') ?></span></label>
                    <label><input type="radio" name="kind" value="rejection"> <?= $t('Reject') ?> <span class="small faint"><?= $t('· a refusal of this revision') ?></span></label>
                </fieldset>
                <?php else: ?>
                <input type="hidden" name="kind" value="rejection">
                <?php endif; ?>
                <label class="field field--wide"><span><?= $approveAllowed ? $t('Reason · tells the agent what to change') : $t('Reason') ?></span><textarea required maxlength="4000" rows="3" name="reason"></textarea></label>
                <div class="form__row">
                    <label class="field"><span><?= $t('Decided by') ?></span><input required maxlength="200" name="actor" autocomplete="name" data-remember-actor></label>
                    <button class="btn btn--danger" type="submit"><?= $t('Record decision on revision %d', (int) $contract->revision) ?></button>
                </div>
                <p class="small note" data-workflow-approval-status aria-live="polite" hidden></p>
            </form>
        </details>
        <?php endif; ?>
    </section>
<?php elseif ($decisions->allows(WorkflowHumanDecisionProjection::ACKNOWLEDGE_REVIEW) && $decisions->reviewReportSha256 !== null): ?>
    <h2 class="eyebrow"><?= $t('Human review acknowledgement') ?></h2>
    <section class="panel panel--attention">
        <div class="action__head">
            <strong><?= $t('Review the exact report before acknowledging') ?></strong>
            <span class="pill pill--attention"><?= $t('Owner decision available') ?></span>
        </div>
        <p class="note"><?= $t('This decision is bound to the current report\'s SHA-256. Open the full review to inspect its findings; acknowledging does not declare the implementation correct or waive other workflow gates.') ?></p>
        <p class="mono small" style="overflow-wrap:anywhere"><strong><?= $t('Report SHA-256:') ?></strong> <?= TemplateRenderer::escape($decisions->reviewReportSha256) ?></p>
        <details class="review-frame" open>
            <summary><?= $t('agent-loop review page') ?></summary>
            <p class="small" style="margin:6px 0 0"><a href="<?= TemplateRenderer::escape($reviewUrl) ?>" target="_blank" rel="noopener"><?= $t('Open the review page in a new tab ↗') ?></a></p>
            <iframe title="<?= $t('agent-loop human review page') ?>" src="<?= TemplateRenderer::escape($reviewUrl) ?>" sandbox="allow-scripts" loading="lazy"></iframe>
            <p class="small faint"><?= $t('Rendered by agent-loop in an isolated sandbox. It is a reading aid, not authority; only the form below records a decision.') ?></p>
        </details>
        <form class="form" method="post" data-workflow-decision-form action="/task/<?= TemplateRenderer::escape($card->id) ?>/review-ack">
            <input type="hidden" name="_csrf" value="<?= TemplateRenderer::escape($csrf) ?>">
            <input type="hidden" name="return_to" value="progress">
            <input type="hidden" name="report_sha256" value="<?= TemplateRenderer::escape($decisions->reviewReportSha256) ?>">
            <div class="form__row">
                <label class="field"><span><?= $t('Reviewed by') ?></span><input required maxlength="200" name="actor" autocomplete="name" data-remember-actor></label>
                <button class="btn btn--primary" type="submit"><?= $t('Acknowledge exact report') ?></button>
                <a class="btn" href="/task/<?= TemplateRenderer::escape($card->id) ?>/work"><?= $t('Inspect work &amp; review') ?></a>
            </div>
            <p class="small note" data-workflow-approval-status aria-live="polite" hidden></p>
        </form>
    </section>
<?php elseif ($decisions->allows(WorkflowHumanDecisionProjection::RECORD_LEARNING)): ?>
    <h2 class="eyebrow"><?= $t('Learning disposition') ?></h2>
    <section class="panel panel--attention">
        <strong><?= $t('Record the outcome of this run') ?></strong>
        <p class="note"><?= $t('Choose from the currently supported owner actions. No durable learning means there was no reusable finding; a follow-up requires a concrete reference. This is not a substitute for validation or review.') ?></p>
        <form class="form" method="post" data-workflow-decision-form action="/task/<?= TemplateRenderer::escape($card->id) ?>/learning">
            <input type="hidden" name="_csrf" value="<?= TemplateRenderer::escape($csrf) ?>">
            <input type="hidden" name="return_to" value="progress">
            <input type="hidden" name="decision" value="no_durable_learning">
            <h3><?= $t('No durable learning') ?></h3>
            <div class="form__row">
                <label class="field"><span><?= $t('Decided by') ?></span><input required maxlength="200" name="actor" autocomplete="name" data-remember-actor></label>
                <label class="field field--wide"><span><?= $t('Reason') ?></span><textarea required maxlength="2000" name="reason"></textarea></label>
                <button class="btn" type="submit"><?= $t('Record no durable learning') ?></button>
            </div>
            <p class="small note" data-workflow-approval-status aria-live="polite" hidden></p>
        </form>
        <form class="form" method="post" data-workflow-decision-form action="/task/<?= TemplateRenderer::escape($card->id) ?>/learning" style="margin-top:18px">
            <input type="hidden" name="_csrf" value="<?= TemplateRenderer::escape($csrf) ?>">
            <input type="hidden" name="return_to" value="progress">
            <input type="hidden" name="decision" value="follow_up_required">
            <h3><?= $t('Follow-up required') ?></h3>
            <div class="form__row">
                <label class="field"><span><?= $t('Decided by') ?></span><input required maxlength="200" name="actor" autocomplete="name" data-remember-actor></label>
                <label class="field"><span><?= $t('Follow-up reference') ?></span><input required maxlength="500" name="follow_up_ref"></label>
                <label class="field field--wide"><span><?= $t('Reason') ?></span><textarea required maxlength="2000" name="reason"></textarea></label>
                <button class="btn" type="submit"><?= $t('Record follow-up') ?></button>
            </div>
            <p class="small note" data-workflow-approval-status aria-live="polite" hidden></p>
        </form>
        <p class="small note"><?= $t('Validated Finding content still belongs to the Learning owner. Use the full task decision page for any other projected action.') ?></p>
    </section>
<?php elseif ($decisions->actions !== []): ?>
    <h2 class="eyebrow"><?= $t('Human decision available') ?></h2>
    <section class="panel panel--attention">
        <p class="note"><?= $t('The owner projects another recordable decision. Its details are available on the full task page; this cockpit will not invent a generic approval.') ?></p>
        <a class="btn btn--primary" href="/task/<?= TemplateRenderer::escape($card->id) ?>#decision"><?= $t('Open exact owner decision') ?></a>
    </section>
<?php endif; ?>

<?php if ($attentionHistory !== []): ?>
    <details class="panel attention-history">
        <summary><strong><?= $t('Attention history') ?></strong> <span class="small faint"><?= $t('· %d recorded by agent-loop', count($attentionHistory)) ?></span></summary>
        <ol class="attention-history__list">
            <?php foreach (array_reverse($attentionHistory) as $resolution): ?>
                <li>
                    <div class="action__head">
                        <span><strong><?= TemplateRenderer::escape($resolution->stageId) ?></strong> <span class="small faint"><?= $t('attempt %d · revision %d', (int) $resolution->attempt, (int) $resolution->contractRevision) ?></span></span>
                        <span class="small faint"><?= TemplateRenderer::escape($resolution->actor) ?> · <?= TemplateRenderer::escape($resolution->resolvedAt) ?></span>
                    </div>
                    <?php if ($resolution->response !== null): ?><blockquote class="attention-history__response"><?= TemplateRenderer::escape($resolution->response) ?></blockquote><?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ol>
    </details>
<?php endif; ?>
