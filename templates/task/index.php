<?php
use voku\AgentLoop\Execution\AttentionRequest;
use voku\AgentLoop\Workflow\TaskContract;
use voku\AgentLoop\Workflow\Transparency\ContextCoverage;
use voku\AgentLoop\Workflow\Transparency\TaskTransparencyProjection;
use voku\AgentLoop\Workflow\WorkflowHumanDecisionProjection;
use voku\AgentUi\Feature\Task\ContractRevisionDelta;
use voku\AgentUi\Integration\AgentKanban\CardSnapshot;
use voku\AgentUi\Integration\AgentLoop\WorkflowSnapshot;
use voku\AgentUi\Integration\AgentLoopRunner\RunnerSnapshot;
use voku\AgentUi\Integration\AgentRecallCompiler\ContextExplanationSnapshot;
use voku\AgentUi\Runtime\TerminalCockpit;
use voku\AgentUi\Runtime\TerminalCockpitStatus;
use voku\AgentUi\View\Presentation;
use voku\AgentUi\View\TemplateRenderer;
/** @var array{card: CardSnapshot, workflow: WorkflowSnapshot, human_decisions: WorkflowHumanDecisionProjection, decision_card?: ?\voku\AgentUi\Integration\AgentLoop\DecisionCardSnapshot, pending_attention?: ?AttentionRequest, attention_available?: bool, contract?: ?TaskContract, contract_delta?: ?ContractRevisionDelta, runner: RunnerSnapshot, terminal: TerminalCockpitStatus, context_explanation: ContextExplanationSnapshot, context_coverage: ContextCoverage, task_transparency: TaskTransparencyProjection, csrf_token: string} $model */
$card = $model['card'];
$taskContext = $model['task_context'];
$workflow = $model['workflow'];
$decisions = $model['human_decisions'];
$decisionCard = $model['decision_card'] ?? null;
$pendingAttention = $model['pending_attention'] ?? null;
$attentionAvailable = $model['attention_available'] ?? true;
$contract = $model['contract'] ?? null;
$contractDelta = $model['contract_delta'] ?? null;
$runner = $model['runner'];
$terminal = $model['terminal'];
$context = $model['context_explanation'];
$contextCoverage = $model['context_coverage'];
$transparency = $model['task_transparency'];
$csrf = $model['csrf_token'];
$contextOmittedCount = 0;
foreach ($contextCoverage->omitted as $omission) {
    $contextOmittedCount += $omission->count;
}
$contextIntegrityProblem = $context->explanation?->hasIntegrityFailures() ?? false;
$contextTone = $context->status === ContextExplanationSnapshot::INVALID || $contextIntegrityProblem
    ? 'blocked'
    : ($context->status === ContextExplanationSnapshot::MISSING ? 'attention' : 'ok');
$workObserved = $transparency->scopeCoverage->observed;
$workHasDrift = $transparency->scopeCoverage->changedOutsideScope !== [];
$workReviewProblem = $transparency->review->invalid || $transparency->review->currency->value === 'stale';
$workTone = !$workObserved
    ? 'attention'
    : ($workHasDrift || $workReviewProblem ? 'blocked' : Presentation::tone($transparency->review->currency->value));
$title = $card->id . ' · ' . $card->title . ' · agent-ui';
$nav = null;
$projectLabel = null;
require __DIR__ . '/../layout/header.php';
?>
<p class="crumbs"><a href="/board">Board</a></p>
<?php $taskNavCurrent = ''; require __DIR__ . '/../layout/task-context.php'; ?>
<div class="page-head">
    <div>
        <h1>Task overview</h1>
        <?php if ($card->summary !== ''): ?><p class="lede"><?= TemplateRenderer::escape($card->summary) ?></p><?php endif; ?>
    </div>
</div>

<?php if ($workflow->disagreements !== []): ?>
    <p class="eyebrow">Disagreements between owners</p>
    <section class="panel panel--danger stack">
        <?php foreach ($workflow->disagreements as $d): ?>
            <div>
                <p class="mono small" style="margin:0;color:var(--blocked)"><?= TemplateRenderer::escape($d['code']) ?></p>
                <p style="margin:2px 0 0"><?= TemplateRenderer::escape($d['message']) ?></p>
                <p class="note" style="margin-top:2px">owner: <?= TemplateRenderer::escape($d['owner']) ?></p>
            </div>
        <?php endforeach; ?>
    </section>
<?php endif; ?>

<?php if (!$attentionAvailable): ?>
    <section class="panel" role="status" id="attention-availability" aria-label="Attention availability">
        <p class="note" style="margin:0">
            <strong>Attention visibility incomplete.</strong>
            agent-loop could not verify whether execution Attention is pending for this task.
            The absence of an Attention decision on this page is not confirmation that none is waiting;
            inspect the owner state before relying on it.
        </p>
    </section>
<?php endif; ?>

<?php if ($decisions->actions !== [] || $pendingAttention !== null || $decisionCard !== null): ?>
    <h2 class="eyebrow">Your decision</h2>
    <section class="panel panel--attention" id="decision" aria-label="Your decision">
        <?php if ($decisionCard !== null): ?>
            <?php $decisionCardDomId = 'task-decision-card'; require __DIR__ . '/_decision-card.php'; ?>
        <?php endif; ?>
        <?php if ($decisions->actions !== [] || $pendingAttention !== null): ?>
            <p class="note" style="margin:0 0 14px">These controls exist only because agent-loop currently projects the
                corresponding human action as recordable.</p>
        <?php else: ?>
            <p class="note" style="margin:0 0 14px">agent-ui has no form for this decision. Record it with the choice's command above, as agent-loop states it.</p>
        <?php endif; ?>

        <?php if ($pendingAttention !== null): ?>
            <div style="margin-bottom:16px;padding:12px;background:var(--surface);border:1px solid var(--rule);border-radius:6px">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px">
                    <div>
                        <span class="pill pill--<?= TemplateRenderer::escape(Presentation::tone($pendingAttention->kind->value)) ?>"><?= TemplateRenderer::escape(Presentation::label($pendingAttention->kind->value)) ?></span>
                        <strong style="margin-left:8px">Execution stage <?= TemplateRenderer::escape($pendingAttention->stageId ?? 'execution') ?> requires human attention</strong>
                    </div>
                    <span class="small faint"><?= TemplateRenderer::escape($pendingAttention->createdAt) ?></span>
                </div>
                <p style="margin:4px 0 8px"><strong>Reason:</strong> <?= TemplateRenderer::escape($pendingAttention->message) ?></p>
                <div class="small" style="margin-top:6px">
                    <p style="margin:0 0 2px"><strong>Attention ID:</strong> <code class="mono"><?= TemplateRenderer::escape($pendingAttention->id) ?></code></p>
                    <p style="margin:0 0 2px"><strong>Run ID:</strong> <code class="mono"><?= TemplateRenderer::escape($pendingAttention->runId) ?></code></p>
                    <p style="margin:0"><strong>Authority &amp; Consequences:</strong> Resolving records a human decision in agent-loop, bound to the exact run, Contract revision, plan, attempt and HEAD you review in the workspace. Stage <code class="mono"><?= TemplateRenderer::escape($pendingAttention->stageId ?? 'execution') ?></code> then resumes in a new attempt. Agents cannot resolve their own Attention.</p>
                </div>
            </div>

<p style="margin:0 0 16px"><a class="btn btn--primary" href="/task/<?= rawurlencode($card->id) ?>/progress#workflow-approval">Review and resolve in the workspace →</a></p>
            <p class="small note" style="margin:-8px 0 16px">The workspace shows the exact Contract revision, scope, attempt and repository HEAD agent-loop binds the resolution to, and lets you pass a response to the resumed stage.</p>
        <?php endif; ?>

        <?php if ($decisions->allows(WorkflowHumanDecisionProjection::APPROVE_CONTRACT)): ?>
            <?php if ($contract !== null): ?>
                <?php /* With Loop's card above, the full terms are reference, not a second briefing. */ ?>
                <details<?= $decisionCard === null ? ' open' : '' ?> style="margin-bottom:16px;padding:12px;background:var(--surface);border:1px solid var(--rule);border-radius:6px">
                    <summary style="margin-bottom:8px;cursor:pointer">
                        <strong>Contract Revision <?= (int) $contract->revision ?> (Candidate) · full terms</strong>
                        <span class="small faint" style="margin-left:8px">Planned by: <strong><?= TemplateRenderer::escape($contract->plannedBy) ?></strong></span>
                    </summary>
                    <p style="margin:4px 0 8px"><strong>Goal:</strong> <?= TemplateRenderer::escape($contract->goal) ?></p>
                    <div class="grid" style="font-size:12px;margin:8px 0">
                        <div>
                            <span class="faint">Scope (<?= count($contract->scope) ?>):</span>
                            <div class="stack" style="margin-top:2px">
                                <?php foreach ($contract->scope as $p): ?><code><?= TemplateRenderer::escape($p) ?></code><?php endforeach; ?>
                            </div>
                        </div>
                        <?php if ($contract->validation !== []): ?>
                            <div>
                                <span class="faint">Validation (<?= count($contract->validation) ?>):</span>
                                <div class="stack" style="margin-top:2px">
                                    <?php foreach ($contract->validation as $v): ?><code class="mono"><?= TemplateRenderer::escape($v) ?></code><?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                    <?php if ($contract->nonGoals !== []): ?>
                        <p class="small faint" style="margin:4px 0">Non-goals: <?= TemplateRenderer::escape(implode(', ', $contract->nonGoals)) ?></p>
                    <?php endif; ?>
                    <?php if ($contract->acceptanceCriteria !== []): ?>
                        <div style="margin-top:4px">
                            <span class="small faint">Acceptance criteria:</span>
                            <ul style="margin:2px 0;padding-left:16px" class="small">
                                <?php foreach ($contract->acceptanceCriteria as $ac): ?>
                                    <li><?= TemplateRenderer::escape($ac) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>
                    <?php if ($contract->behaviorAnchors !== []): ?>
                        <p class="small"><span class="faint">Behavior anchors:</span>
                            <?= TemplateRenderer::escape(implode(', ', $contract->behaviorAnchors)) ?></p>
                    <?php endif; ?>
                    <?php if ($contract->operatingPromptManifest !== null): ?>
                        <p class="small"><span class="faint">Operating prompt manifest:</span>
                            <code><?= TemplateRenderer::escape($contract->operatingPromptManifest) ?></code></p>
                    <?php endif; ?>
                    <?php if ($contract->operatingPrompts !== []): ?>
                        <div class="small"><span class="faint">Operating prompts:</span>
                            <div class="stack">
                                <?php foreach ($contract->operatingPrompts as $prompt): ?>
                                    <code><?= TemplateRenderer::escape($prompt['id']) ?>
                                        <?= TemplateRenderer::escape(json_encode($prompt['arguments'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)) ?></code>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </details>
            <?php endif; ?>

            <form class="form" method="post" action="/task/<?= TemplateRenderer::escape($card->id) ?>/approve">
                <input type="hidden" name="_csrf" value="<?= TemplateRenderer::escape($csrf) ?>">
                <h3>Approve the current Contract</h3>
                <?php if ($contractDelta !== null): ?>
                    <?php // Loop selects the real approval baseline and computes
                          // the delta; UI only renders this owner-backed result. ?>
                    <div style="margin:0 0 12px;padding:10px;background:var(--accent-soft);border-radius:6px">
                        <strong class="small">Revision <?= (int) $contractDelta->toRevision ?> compared with <?= $contractDelta->previousWasApproved() ? 'approved' : 'draft' ?> revision <?= (int) $contractDelta->fromRevision ?><?php
                            if ($contractDelta->previousWasApproved()) {
                                echo ', approved by ' . TemplateRenderer::escape((string) $contractDelta->previousApprovedBy);
                                if ($contractDelta->previousApprovedAt !== null) {
                                    echo ' at ' . TemplateRenderer::escape($contractDelta->previousApprovedAt);
                                }
                            }
                        ?>.</strong>
                        <?php if ($contractDelta->isEmpty()): ?>
                            <p class="small faint" style="margin:6px 0 0">Goal, scope, validation, non-goals, acceptance criteria, behavior anchors and operating prompts are unchanged between these revisions.</p>
                        <?php else: ?>
                            <?php if ($contractDelta->previousGoal !== null): ?>
                                <p class="small" style="margin:6px 0 0">Goal was: <em><?= TemplateRenderer::escape($contractDelta->previousGoal) ?></em></p>
                            <?php endif; ?>
                            <?php foreach ($contractDelta->lists as $label => $change): ?>
                                <?php // One entry per line: a reworded criterion is one removal and one
                                      // addition, and on a single run the reader cannot see where each ends. ?>
                                <div class="small" style="margin:6px 0 0"><span class="faint"><?= TemplateRenderer::escape((string) $label) ?>:</span>
                                    <div class="stack" style="margin-top:4px">
                                        <?php foreach ($change['added'] as $value): ?><code>+ <?= TemplateRenderer::escape($value) ?></code><?php endforeach; ?>
                                        <?php foreach ($change['removed'] as $value): ?><code>&minus; <?= TemplateRenderer::escape($value) ?></code><?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <p class="note" style="margin:0 0 10px">Approval records human authority over the scope, and nothing else.
                    It does not approve code, validation, or Learning.</p>
                <div class="form__row">
                    <label class="field"><span>Approver</span><input required maxlength="200" name="actor" autocomplete="name" placeholder="who is approving"></label>
                    <button class="btn btn--primary" type="submit">Approve Contract</button>
                    <a class="btn" href="/task/<?= TemplateRenderer::escape($card->id) ?>/contract">Revise before approving</a>
                </div>
            </form>
        <?php elseif ($decisions->allows(WorkflowHumanDecisionProjection::REJECT_CONTRACT) && $contract !== null): ?>
            <?php /* agent-loop projects a reject-only decision while the task itself is blocked: neither approval nor a change request is legal, only the rejection that gives the task up. */ ?>
            <form class="form" method="post" action="/task/<?= TemplateRenderer::escape($card->id) ?>/reject">
                <input type="hidden" name="_csrf" value="<?= TemplateRenderer::escape($csrf) ?>">
                <input type="hidden" name="revision" value="<?= (int) $contract->revision ?>">
                <input type="hidden" name="kind" value="rejection">
                <h3>Reject Contract revision <?= (int) $contract->revision ?></h3>
                <p class="note" style="margin:0 0 10px">agent-loop offers neither approval nor a change request for this revision now, because the task itself is blocked; only rejecting it is legal, which gives the task up. The rejection records who decided and why, and the revision never authorizes work.</p>
                <label class="field field--wide"><span>Reason</span><textarea required maxlength="4000" rows="3" name="reason"></textarea></label>
                <div class="form__row">
                    <label class="field"><span>Decided by</span><input required maxlength="200" name="actor" autocomplete="name"></label>
                    <button class="btn btn--danger" type="submit">Reject revision <?= (int) $contract->revision ?></button>
                </div>
            </form>
        <?php endif; ?>

        <?php if ($decisions->allows(WorkflowHumanDecisionProjection::ACKNOWLEDGE_REVIEW) && $decisions->reviewReportSha256 !== null): ?>
            <?php if ($transparency->review->findings !== []): ?>
                <div style="margin-bottom:12px;padding:10px;background:var(--blocked-soft);border-radius:6px">
                    <strong>Review findings (<?= count($transparency->review->findings) ?>):</strong>
                    <ul class="small" style="margin:4px 0 0;padding-left:16px">
                        <?php foreach ($transparency->review->findings as $f): ?>
                            <li>[<?= TemplateRenderer::escape($f->severity) ?>] <?= TemplateRenderer::escape($f->message) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
            <form class="form" method="post" action="/task/<?= TemplateRenderer::escape($card->id) ?>/review-ack">
                <input type="hidden" name="_csrf" value="<?= TemplateRenderer::escape($csrf) ?>">
                <input type="hidden" name="report_sha256" value="<?= TemplateRenderer::escape($decisions->reviewReportSha256) ?>">
                <h3>Acknowledge the exact review report</h3>
                <p class="note" style="margin:0 0 8px">Binds you to this exact report digest, not to "the review" in general.</p>
                <p class="mono small" style="margin:0 0 10px;overflow-wrap:anywhere"><?= TemplateRenderer::escape($decisions->reviewReportSha256) ?></p>
                <div class="form__row">
                    <label class="field"><span>Reviewer</span><input required maxlength="200" name="actor" autocomplete="name" placeholder="who reviewed it"></label>
                    <button class="btn btn--primary" type="submit">Acknowledge review</button>
                    <a class="btn" href="/task/<?= TemplateRenderer::escape($card->id) ?>/work">Inspect full review report</a>
                </div>
            </form>
        <?php endif; ?>

        <?php if ($decisions->allows(WorkflowHumanDecisionProjection::RECORD_LEARNING)): ?>
            <form class="form" method="post" action="/task/<?= TemplateRenderer::escape($card->id) ?>/learning">
                <input type="hidden" name="_csrf" value="<?= TemplateRenderer::escape($csrf) ?>">
                <input type="hidden" name="decision" value="no_durable_learning">
                <h3>Record: no durable learning</h3>
                <div class="form__row">
                    <label class="field"><span>Decided by</span><input required maxlength="200" name="actor" autocomplete="name"></label>
                </div>
                <div class="form__row" style="margin-top:10px">
                    <label class="field field--wide"><span>Reason</span><textarea required maxlength="2000" name="reason" placeholder="why this run taught nothing durable"></textarea></label>
                </div>
                <div class="form__row" style="margin-top:10px"><button class="btn" type="submit">Record no durable learning</button></div>
            </form>

            <form class="form" method="post" action="/task/<?= TemplateRenderer::escape($card->id) ?>/learning">
                <input type="hidden" name="_csrf" value="<?= TemplateRenderer::escape($csrf) ?>">
                <input type="hidden" name="decision" value="follow_up_required">
                <h3>Record: follow-up required</h3>
                <div class="form__row">
                    <label class="field"><span>Decided by</span><input required maxlength="200" name="actor" autocomplete="name"></label>
                    <label class="field"><span>Follow-up reference</span><input required maxlength="500" name="follow_up_ref" placeholder="LOOP-123 or an issue URL"></label>
                </div>
                <div class="form__row" style="margin-top:10px">
                    <label class="field field--wide"><span>Reason</span><textarea required maxlength="2000" name="reason"></textarea></label>
                </div>
                <div class="form__row" style="margin-top:10px"><button class="btn" type="submit">Record required follow-up</button></div>
            </form>

            <p class="note">Validated findings are intentionally not offered here. A <span class="mono">findings_recorded</span>
                decision requires real Finding content through the Learning owner.</p>
        <?php endif; ?>
    </section>
<?php endif; ?>

<p class="eyebrow">Current state</p>
<section class="panel action">
    <div class="action__head">
        <div>
            <details class="small faint"><summary>Run identity</summary>mode <?= TemplateRenderer::escape($workflow->mode) ?> · run <span class="mono"><?= TemplateRenderer::escape($workflow->runId) ?></span></details>
        </div>
        <a class="small" href="/task/<?= TemplateRenderer::escape($card->id) ?>/progress">View workflow progress →</a>
    </div>

    <?php if ($card->status !== '' || $card->priority !== null || ($card->assignee !== null && $card->assignee !== '')): ?>
    <div data-task-card-meta style="margin-top:14px;display:flex;gap:16px;align-items:center;flex-wrap:wrap;padding:10px 12px;background:var(--surface);border:1px solid var(--rule);border-radius:6px">
        <?php if ($card->status !== ''): ?>
            <div>
                <span class="small faint">Status:</span>
                <span class="pill pill--<?= TemplateRenderer::escape(Presentation::tone($card->status)) ?>"><?= TemplateRenderer::escape($card->status) ?></span>
            </div>
        <?php endif; ?>
        <?php if ($card->priority !== null): ?>
            <div>
                <span class="small faint">Priority:</span>
                <span class="mono small">P<?= (int) $card->priority ?></span>
            </div>
        <?php endif; ?>
        <?php if ($card->assignee !== null && $card->assignee !== ''): ?>
            <div>
                <span class="small faint">Assignee:</span>
                <strong><?= TemplateRenderer::escape($card->assignee) ?></strong>
            </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($card->allowedTransitions !== []): ?>
        <form method="post" action="/task/<?= TemplateRenderer::escape($card->id) ?>/move" data-task-move style="margin-top:12px;display:flex;align-items:center;gap:8px;flex-wrap:wrap">
            <input type="hidden" name="_csrf" value="<?= TemplateRenderer::escape($csrf) ?>">
            <input type="hidden" name="expected_revision" value="<?= TemplateRenderer::escape($card->revision) ?>">
            <label class="small faint">Moving as <input name="actor" maxlength="200" autocomplete="name" placeholder="your name (optional)" data-remember-actor></label>
            <span class="small faint">Transition lane:</span>
            <?php foreach ($card->allowedTransitions as $targetLane): ?>
                <button class="btn" type="submit" name="target_lane" value="<?= TemplateRenderer::escape($targetLane) ?>">Move to <?= TemplateRenderer::escape($targetLane) ?></button>
            <?php endforeach; ?>
        </form>
        <p class="small faint" style="margin:4px 0 0">agent-kanban records a named mover. A named move from work back to a waiting lane pauses the task in agent-loop until you move it on.</p>
    <?php endif; ?>

    <?php if ($card->archivable && !$card->archived): ?>
        <details data-task-archive style="margin-top:12px">
            <summary>Archive this card</summary>
            <form method="post" action="/task/<?= TemplateRenderer::escape($card->id) ?>/archive" style="margin-top:8px;display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                <input type="hidden" name="_csrf" value="<?= TemplateRenderer::escape($csrf) ?>">
                <input type="hidden" name="expected_revision" value="<?= TemplateRenderer::escape($card->revision) ?>">
                <label class="small">As <select name="disposition" required>
                    <option value="completed">completed</option>
                    <option value="dropped">dropped</option>
                </select></label>
                <label class="small">Archived by <input required maxlength="200" name="actor" autocomplete="name" placeholder="who is archiving" data-remember-actor></label>
                <button class="btn" type="submit">Archive card</button>
            </form>
            <p class="small faint" style="margin:4px 0 0">agent-kanban records the disposition and your name. At its next command agent-loop closes the task's open Run as <code>board_completed</code> (completed) or retires it as abandoned (dropped). agent-loop verifies nothing for a board-completed Run.</p>
        </details>
    <?php endif; ?>

    <?php if ($card->archived): ?>
        <p class="note" data-task-archived-note style="margin-top:12px">agent-kanban holds this card in its archive. The card is read-only here: no lane move, claim or edit applies. Its Contract, workflow, evidence and history remain readable from agent-loop.</p>
        <details data-task-restore style="margin-top:12px">
            <summary>Restore this card to the board</summary>
            <form method="post" action="/task/<?= TemplateRenderer::escape($card->id) ?>/restore" style="margin-top:8px;display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                <input type="hidden" name="_csrf" value="<?= TemplateRenderer::escape($csrf) ?>">
                <input type="hidden" name="expected_revision" value="<?= TemplateRenderer::escape($card->revision) ?>">
                <label class="small">Restored by <input required maxlength="200" name="actor" autocomplete="name" placeholder="who is restoring" data-remember-actor></label>
                <button class="btn" type="submit">Restore card</button>
            </form>
            <p class="small faint" style="margin:4px 0 0">agent-kanban brings the card back and records your name and the time. agent-loop leaves a card that a named human restored after the task's Run closed; a later Run of the task archives it as usual. A restore in the same second as the close is archived again by that close: restore it once more. The task's workflow status shows how agent-loop reads this restore.</p>
        </details>
    <?php elseif ($card->restoredBy !== null): ?>
        <p class="small" data-task-restored style="margin-top:12px">Restored from the archive by <strong><?= TemplateRenderer::escape($card->restoredBy) ?></strong><?php if ($card->restoredAt !== null): ?> at <?= TemplateRenderer::escape($card->restoredAt) ?><?php endif; ?> <span class="faint">(agent-kanban)</span></p>
    <?php endif; ?>

    <?php if ($workflow->developerHints === null): ?>
        <p class="note small" data-developer-hints-unavailable style="margin-top:12px">agent-loop could not read this task's Contract, so its advisory developer hints are unavailable.</p>
    <?php elseif ($workflow->developerHints !== []): ?>
        <div data-developer-hints style="margin-top:12px">
            <p class="small" style="margin:0 0 6px"><strong>Developer hints</strong> <span class="pill pill--neutral">advisory</span>
                <span class="faint">from agent-loop, for the Contract's declared surfaces. They change no gate, routing or reviewer.</span></p>
            <ul class="small" style="margin:0;padding-left:18px">
                <?php foreach ($workflow->developerHints as $hint): ?>
                    <li>
                        <code class="mono"><?= TemplateRenderer::escape($hint['surface']) ?></code>: <?= TemplateRenderer::escape($hint['activity']) ?>
                        <?php if ($hint['entry_points'] !== []): ?>
                            <span class="faint">· entry points:</span>
                            <?php foreach ($hint['entry_points'] as $entryPoint): ?><code class="mono"><?= TemplateRenderer::escape($entryPoint) ?></code> <?php endforeach; ?>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

</section>

<div class="task-inspection">
<div>
<p class="eyebrow">Context &amp; constraints</p>
<section class="panel<?= $contextTone === 'blocked' ? ' panel--danger' : ($contextTone === 'attention' ? ' panel--attention' : '') ?>">
    <div class="action__head">
        <span class="pill pill--<?= TemplateRenderer::escape($contextTone) ?>"><?= TemplateRenderer::escape($contextIntegrityProblem ? 'integrity problem' : $context->status) ?></span>
        <strong>What shaped this coding session?</strong>
    </div>
    <?php if ($context->explanation !== null): ?>
        <details class="context-counts"<?= $contextIntegrityProblem ? ' open' : '' ?>>
        <summary>Context selection counts</summary>
        <dl class="kv" style="margin-top:12px">
            <dt>Hard constraints</dt><dd><?= count($context->explanation->constraints) ?></dd>
            <dt>Guidance selected</dt><dd><?= $context->selectedGuidanceCount() ?></dd>
            <dt>Guidance excluded</dt><dd><?= $context->excludedGuidanceCount() ?></dd>
            <dt>Inputs skipped</dt><dd><?= count($contextCoverage->skipped) ?></dd>
            <dt>Budget omitted</dt><dd><?= $contextOmittedCount ?></dd>
        </dl>
        <p class="note">Counts come from persisted Recall selection plus agent-loop's typed context coverage. “Omitted” never means “irrelevant”.</p>
        </details>
    <?php else: ?>
        <p class="muted"><?= TemplateRenderer::escape($context->problem ?? 'Persisted context explanation unavailable.') ?></p>
        <p class="note">Unavailable context is not rendered as an empty or unconstrained session.</p>
    <?php endif; ?>
    <p style="margin:14px 0 0"><a class="btn btn--primary" href="/task/<?= TemplateRenderer::escape($card->id) ?>/context">Explain context &amp; constraints →</a></p>
</section>
</div>
<div>
<p class="eyebrow">Work &amp; review</p>
<section class="panel<?= $workTone === 'blocked' ? ' panel--danger' : ($workTone === 'attention' ? ' panel--attention' : '') ?>">
    <div class="action__head">
        <span class="pill pill--<?= TemplateRenderer::escape($workTone) ?>"><?= TemplateRenderer::escape($workObserved ? $transparency->review->currency->value : $transparency->observation->status->value) ?></span>
        <strong>Did the work stay inside the approved boundary?</strong>
    </div>
    <?php if (!$workObserved): ?>
        <p class="muted"><?= TemplateRenderer::escape($transparency->observation->unavailableReason ?? 'Repository observation is unavailable.') ?></p>
        <p class="note">Unavailable Git observation is not rendered as “no scope drift”.</p>
    <?php else: ?>
        <dl class="kv" style="margin-top:12px">
            <dt>Changed in scope</dt><dd><?= count($transparency->scopeCoverage->changedInScope) ?></dd>
            <dt>Changed outside scope</dt><dd><?= count($transparency->scopeCoverage->changedOutsideScope) ?></dd>
            <dt>Review currency</dt><dd><?= TemplateRenderer::escape(Presentation::label($transparency->review->currency->value)) ?></dd>
            <dt>Review findings</dt><dd><?= count($transparency->review->findings) ?></dd>
            <dt>Explicit blocker</dt><dd><?= $transparency->blocked === null ? 'none recorded' : TemplateRenderer::escape($transparency->blocked->state) ?></dd>
            <dt>Deferred follow-up</dt><dd><?= $transparency->deferredFollowUp === null ? 'none recorded' : TemplateRenderer::escape($transparency->deferredFollowUp->followUpRef) ?></dd>
        </dl>
        <?php if ($workHasDrift): ?><p class="note">Outside-scope changes are observed, not adjudicated. Open the detail view before deciding what to do.</p><?php endif; ?>
    <?php endif; ?>
    <p style="margin:14px 0 0"><a class="btn btn--primary" href="/task/<?= TemplateRenderer::escape($card->id) ?>/work">Inspect scope &amp; review →</a></p>
</section>
</div>
</div>

<?php $retirement = $workflow->references['retirement'] ?? null; ?>
<?php if (is_array($retirement) && ($retirement['state'] ?? null) === 'retired'): ?>
    <p class="eyebrow">Run retirement</p>
    <section class="panel" data-run-retirement>
        <div class="action__head">
            <span class="pill pill--<?= TemplateRenderer::escape(Presentation::tone(is_string($retirement['status'] ?? null) ? $retirement['status'] : 'retired')) ?>" data-run-retirement-status><?= TemplateRenderer::escape(Presentation::label(is_string($retirement['status'] ?? null) ? $retirement['status'] : 'retired')) ?></span>
            <span class="small faint">
                <?php if (is_string($retirement['retired_by'] ?? null)): ?>by <strong><?= TemplateRenderer::escape($retirement['retired_by']) ?></strong><?php endif; ?>
                <?php if (is_string($retirement['retired_at'] ?? null)): ?> on <?= TemplateRenderer::escape($retirement['retired_at']) ?><?php endif; ?>
            </span>
        </div>
        <?php if (is_string($retirement['reason'] ?? null) && $retirement['reason'] !== ''): ?>
            <p style="margin:8px 0 0;white-space:pre-wrap" data-run-retirement-reason><?= TemplateRenderer::escape($retirement['reason']) ?></p>
        <?php endif; ?>
        <p class="note">agent-loop retired this Run; it was not closed through its validation and review gates. The status and reason are agent-loop's own.</p>
    </section>
<?php endif; ?>

<?php if ($workflow->references !== []): ?>
    <details class="panel owner-refs">
        <summary><span class="eyebrow" style="margin:0">Owner references</span> <span class="small faint">the state each owning package reports for this task's artifacts</span></summary>
        <div class="refs">
            <?php foreach ($workflow->references as $name => $reference): ?>
                <?php $state = Presentation::referenceState($reference); ?>
                <div class="ref ref--<?= TemplateRenderer::escape(Presentation::tone($state)) ?>" title="<?= TemplateRenderer::escape((string) $name . ': ' . Presentation::label($state) . ' — owned by ' . (Presentation::referenceOwner($reference) ?? 'unknown')) ?>">
                    <span class="ref__name"><?= TemplateRenderer::escape(str_replace('_', ' ', (string) $name)) ?></span>
                    <span class="ref__state"><?= TemplateRenderer::escape(Presentation::label($state)) ?></span>
                </div>
            <?php endforeach; ?>
        </div>
        <p class="note">Each mark is the state its owning package reports for that artifact. agent-ui does not derive them.</p>
    </details>
<?php endif; ?>

<?php if ($contract !== null && $contract->status === TaskContract::APPROVED): ?>
    <p class="eyebrow">Approved Contract</p>
    <section class="panel panel--accent">
        <div class="action__head">
            <span class="pill pill--ok">Contract Approved</span>
            <span class="small faint">Revision <?= (int) $contract->revision ?><?php if ($contract->approvedBy !== null): ?> · Approved by <strong><?= TemplateRenderer::escape($contract->approvedBy) ?></strong><?php endif; ?><?php if ($contract->approvedAt !== null): ?> on <?= TemplateRenderer::escape($contract->approvedAt) ?><?php endif; ?></span>
        </div>
        <p style="margin:8px 0 4px"><strong>Goal:</strong> <?= TemplateRenderer::escape($contract->goal) ?></p>
        <p class="note" style="margin-top:4px"><a href="/task/<?= TemplateRenderer::escape($card->id) ?>/contract">View full contract details or propose revision →</a></p>
    </section>
<?php elseif ($contract === null): ?>
    <p class="eyebrow">Task Contract</p>
    <section class="panel panel--attention">
        <div class="action__head">
            <span class="pill pill--attention">No Contract</span>
            <span class="small faint">Awaiting contract definition</span>
        </div>
        <p class="muted" style="margin:8px 0 12px">No execution contract exists yet. Propose a contract to define the approved boundary before starting work.</p>
        <a class="btn btn--primary" href="/task/<?= TemplateRenderer::escape($card->id) ?>/contract">Propose Contract →</a>
    </section>
<?php endif; ?>

<?php $runnerHasControl = $runner->installed && $runner->diagnostic === null && ($runner->allowRun || $runner->allowResume || $runner->allowCancel); ?>
<?php $terminalEnabled = $terminal->state !== TerminalCockpitStatus::DISABLED; ?>
<details class="panel task-execution"<?= $runnerHasControl || $terminalEnabled ? ' open' : '' ?>>
    <summary><strong>Execution</strong> <span class="small faint">coding-agent handoff<?= $runner->installed ? ' or managed runner' : '' ?></span></summary>
    <p class="note" style="margin:12px 0 14px">The same governed workflow, two ways of doing the work.
        agent-loop owns lifecycle state and persistence in both; human approval, review acknowledgement and Learning decisions remain human authority.</p>
    <div class="modes">
        <div class="mode mode--primary">
            <h3>Coding-agent session</h3>
            <p class="small muted">A coding agent performs the host-native implementation work. agent-loop remains
                workflow authority throughout.</p>
            <?php if ($terminal->state === TerminalCockpitStatus::RUNNING): ?>
                <p class="small" style="margin:12px 0 6px"><span class="pill pill--ok">terminal running</span>
                    <span class="faint">local observation, not workflow state</span></p>
                <div class="btn-row">
                    <form method="post" action="/task/<?= TemplateRenderer::escape($card->id) ?>/terminal" target="_blank" style="margin:0">
                        <input type="hidden" name="_csrf" value="<?= TemplateRenderer::escape($csrf) ?>">
                        <button class="btn btn--primary" type="submit">Open terminal ↗</button>
                    </form>
                    <form method="post" action="/task/<?= TemplateRenderer::escape($card->id) ?>/terminal/stop" style="margin:0">
                        <input type="hidden" name="_csrf" value="<?= TemplateRenderer::escape($csrf) ?>">
                        <button class="btn" type="submit">Stop terminal transport</button>
                    </form>
                </div>
            <?php elseif ($terminal->state === TerminalCockpitStatus::STOPPED || $terminal->state === TerminalCockpitStatus::STARTING): ?>
                <form method="post" action="/task/<?= TemplateRenderer::escape($card->id) ?>/terminal" target="_blank" class="btn-row" style="margin:12px 0 0">
                    <input type="hidden" name="_csrf" value="<?= TemplateRenderer::escape($csrf) ?>">
                    <label class="small" for="terminal-host">Start in the task terminal</label>
                    <select id="terminal-host" name="host">
                        <?php foreach (TerminalCockpit::HOSTS as $hostOption): ?>
                            <option value="<?= TemplateRenderer::escape($hostOption) ?>"><?= TemplateRenderer::escape($hostOption === 'shell' ? 'shell (any CLI)' : $hostOption) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button class="btn btn--primary" type="submit">Open terminal ↗</button>
                </form>
            <?php elseif ($terminal->state === TerminalCockpitStatus::UNAVAILABLE || $terminal->state === TerminalCockpitStatus::STALE): ?>
                <p class="small muted" style="margin:12px 0 0">Terminal unavailable:
                    <?= TemplateRenderer::escape($terminal->detail ?? ('install ' . implode(', ', $terminal->missingTools) . ' on PATH')) ?></p>
            <?php endif; ?>
            <?php if ($terminalEnabled): ?>
                <p class="note">The terminal runs in this task's tmux session with <span class="mono">AGENT_LOOP_TASK_ID</span> set.
                    The coding host continues the lifecycle with <span class="mono">agent-loop enter</span> / <span class="mono">finish</span>;
                    this page never approves or advances anything for it.</p>
            <?php else: ?>
                <p class="small faint" style="margin:10px 0 0">Start the control plane with <span class="mono">AGENT_UI_TERMINAL_LAUNCH=1</span>
                    to open a task terminal (codex, claude, agy or a shell) from here.</p>
            <?php endif; ?>
            <p style="margin:14px 0 0"><a class="btn<?= $terminalEnabled ? '' : ' btn--primary' ?>" href="/task/<?= TemplateRenderer::escape($card->id) ?>/handoff">Open governed handoff →</a></p>
        </div>
        <div class="mode">
            <h3>Managed runner</h3>
            <?php if (!$runner->installed): ?>
                <p class="small muted"><span class="mono">agent-loop-runner</span> is optional and is not installed in
                    this runtime. agent-loop works without it, and so does this page.</p>
            <?php elseif ($runner->diagnostic !== null): ?>
                <p class="small muted">Runner installed; no managed projection is available for this task yet.</p>
                <div class="codeblock"><pre><?= TemplateRenderer::escape($runner->diagnostic) ?></pre></div>
            <?php else: ?>
                <div class="split">
                    <div>
                        <p class="provenance provenance--authority">agent-loop authority</p>
                        <dl class="kv">
                            <dt>Profile</dt><dd><?= TemplateRenderer::escape($runner->profile ?? 'unknown') ?></dd>
                            <dt>Stage</dt><dd><?= TemplateRenderer::escape($runner->currentStageId ?? 'none pending') ?></dd>
                            <dt>Attempt</dt><dd><?= TemplateRenderer::escape((string) ($runner->currentAttempt ?? 0)) ?></dd>
                            <dt>Attention</dt><dd><?= TemplateRenderer::escape($runner->attentionId ?? 'none') ?></dd>
                        </dl>
                    </div>
                    <div>
                        <p class="provenance provenance--observation">runner observation</p>
                        <dl class="kv">
                            <dt>Host</dt><dd><?= TemplateRenderer::escape($runner->hostId ?? 'not observed') ?></dd>
                            <dt>Process</dt><dd><?= TemplateRenderer::escape($runner->observationStatus ?? 'none') ?></dd>
                        </dl>
                        <p class="note">A process exit is an observation. Only agent-loop accepts it as a transition.</p>
                    </div>
                </div>
                <div class="btn-row">
                    <?php foreach ([
                        ['run', 'Run', $runner->allowRun],
                        ['resume', 'Resume', $runner->allowResume],
                        ['cancel', 'Cancel', $runner->allowCancel],
                    ] as [$control, $label, $allowed]): ?>
                        <?php if ($allowed): ?>
                            <form method="post" action="/task/<?= TemplateRenderer::escape($card->id) ?>/runner/<?= TemplateRenderer::escape($control) ?>" style="margin:0">
                                <input type="hidden" name="_csrf" value="<?= TemplateRenderer::escape($csrf) ?>">
                                <button class="btn" type="submit"><?= TemplateRenderer::escape($label) ?></button>
                            </form>
                        <?php else: ?>
                            <button class="btn" type="button" disabled><?= TemplateRenderer::escape($label) ?></button>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
                <p class="note">Enabled only where agent-loop-runner reports the control as legal right now.
                    Run and Resume block the current request: a single-process development server cannot service its
                    own Cancel while blocked, so Cancel is useful from another session observing the owned process.</p>
            <?php endif; ?>
        </div>
    </div>
</details>

<?php require __DIR__ . '/../layout/footer.php'; ?>
