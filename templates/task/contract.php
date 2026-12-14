<?php
use voku\AgentLoop\Workflow\TaskContract;
use voku\AgentUi\Feature\Task\ContractScopeImpact;
use voku\AgentUi\Integration\AgentKanban\CardSnapshot;
use voku\AgentUi\Integration\AgentMap\MapReadinessSnapshot;
use voku\AgentUi\View\Presentation;
use voku\AgentUi\View\TemplateRenderer;

$t ??= TemplateRenderer::english();
$plain ??= TemplateRenderer::englishPlainText();
$stateLabel ??= TemplateRenderer::englishStateLabel();
/** @var array{card: CardSnapshot, contract: ?TaskContract, scope_impact: ContractScopeImpact, map_readiness: MapReadinessSnapshot, csrf_token: string} $model */
$card = $model['card'];
$taskContext = $model['task_context'];
$contract = $model['contract'];
$scopeImpact = $model['scope_impact'];
$mapReadiness = $model['map_readiness'];
$csrf = $model['csrf_token'];

$title = $plain('Contract') . ' · ' . $card->id . ' · ' . $card->title . ' · agent-ui';
$nav = null;
$projectLabel = null;
require __DIR__ . '/../layout/header.php';
?>
<p class="crumbs">
    <a href="/board"><?= $t('Board') ?></a>
    <span>/</span>
    <a href="/task/<?= TemplateRenderer::escape($card->id) ?>"><?= TemplateRenderer::escape($card->id) ?></a>
    <span>/</span>
    <?= $t('Contract') ?>

</p>
<?php $taskNavCurrent = '/contract'; require __DIR__ . '/../layout/task-context.php'; ?>

<div class="page-head">
    <h1><?= $t('Contract') ?></h1>
    <p class="lede"><?= $t('The governed execution contract defining goal, scope boundary, validation, and acceptance criteria.') ?></p>
</div>

<?php if ($contract !== null): ?>
    <p class="eyebrow"><?= $t('Current Contract') ?></p>
    <section class="panel<?= $contract->status === TaskContract::APPROVED ? ' panel--accent' : ' panel--attention' ?>">
        <div class="action__head">
            <span class="pill pill--<?= TemplateRenderer::escape(Presentation::tone($contract->status)) ?>">
                <?= TemplateRenderer::escape($stateLabel($contract->status)) ?>
            </span>
            <span class="small faint"><?= $t('Revision %d · Planned by <strong>%s</strong>', (int) $contract->revision, $contract->plannedBy) ?></span>
        </div>

        <?php if ($contract->status === TaskContract::APPROVED && $contract->approvedBy !== null): ?>
            <div style="margin-top:10px;padding:8px 12px;background:var(--accent-soft);border-radius:6px">
                <span class="small"><?= $t('Approved by <strong>%s</strong> at %s', $contract->approvedBy, $contract->approvedAt ?? '') ?><?php if ($contract->isDelegatedApproval()): ?><?= $t(' (delegated approval, not a human approval)') ?><?php endif; ?></span>
            </div>
        <?php endif; ?>

        <dl class="kv" style="margin-top:14px">
            <dt><?= $t('Goal') ?></dt>
            <dd><strong><?= TemplateRenderer::escape($contract->goal) ?></strong></dd>
            <?php if ($contract->baseCommit !== null): ?>
                <dt><?= $t('Base commit') ?></dt>
                <dd><code class="mono small"><?= TemplateRenderer::escape($contract->baseCommit) ?></code></dd>
            <?php endif; ?>
        </dl>

        <div class="grid" style="margin-top:14px">
            <div>
                <h2><?= $t('In scope (%d)', count($contract->scope)) ?></h2>
                <?php if ($contract->scope === []): ?>
                    <p class="empty"><?= $t('No paths declared.') ?></p>
                <?php else: ?>
                    <div class="stack">
                        <?php foreach ($contract->scope as $path): ?>
                            <code><?= TemplateRenderer::escape($path) ?></code>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
            <div>
                <h2><?= $t('Explicit non-goals (%d)', count($contract->nonGoals)) ?></h2>
                <?php if ($contract->nonGoals === []): ?>
                    <p class="empty"><?= $t('None recorded.') ?></p>
                <?php else: ?>
                    <div class="stack">
                        <?php foreach ($contract->nonGoals as $item): ?>
                            <p class="small" style="margin:0"><?= TemplateRenderer::escape($item) ?></p>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
            <div>
                <h2><?= $t('Acceptance criteria (%d)', count($contract->acceptanceCriteria)) ?></h2>
                <?php if ($contract->acceptanceCriteria === []): ?>
                    <p class="empty"><?= $t('None recorded.') ?></p>
                <?php else: ?>
                    <div class="stack">
                        <?php foreach ($contract->acceptanceCriteria as $criterion): ?>
                            <p class="small" style="margin:0">• <?= TemplateRenderer::escape($criterion) ?></p>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
            <div>
                <h2><?= $t('Validation (%d)', count($contract->validation)) ?></h2>
                <?php if ($contract->validation === []): ?>
                    <p class="empty"><?= $t('No commands declared.') ?></p>
                <?php else: ?>
                    <div class="stack">
                        <?php foreach ($contract->validation as $cmd): ?>
                            <code class="mono small"><?= TemplateRenderer::escape($cmd) ?></code>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <?php if ($scopeImpact->available): ?>
        <?php // agent-map answered the impact for each indexed path and
              // agent-loop's ApprovedScope answered what is inside the boundary.
              // This section links the two and counts; it decides neither. ?>
        <p class="eyebrow" style="margin-top:20px"><?= $t('What this scope reaches') ?></p>
        <section class="panel<?= $scopeImpact->filesOutsideScopeCount > 0 ? ' panel--attention' : '' ?>" aria-label="<?= $t('What this scope reaches') ?>">
            <div class="action__head">
                <div>
                    <strong>
                        <?php if ($scopeImpact->nothingProjected()): ?>
                            <?= $t('agent-map has no facts about any declared path') ?>

                        <?php elseif (
                            $scopeImpact->filesOutsideScopeCount === 0
                            && ($scopeImpact->entriesTruncated || $scopeImpact->anyImpactTruncated)
                        ): ?>
                            <?= $t('No outside-scope reach was observed in the bounded analysis') ?>

                        <?php elseif ($scopeImpact->filesOutsideScopeCount === 0): ?>
                            <?= $t('No file outside the declared scope reaches it') ?>

                        <?php else: ?>
                            <?= $scopeImpact->filesOutsideScopeCount === 1 ? $t('%d file outside the declared scope can notice this change', 1) : $t('%d files outside the declared scope can notice this change', (int) $scopeImpact->filesOutsideScopeCount) ?>

                        <?php endif; ?>
                    </strong>
                    <span class="small faint" style="margin-left:8px">
                        <?= $t('%d of %d declared path(s) indexed by agent-map', (int) $scopeImpact->indexedEntryCount, count($scopeImpact->entries)) ?>

                    </span>
                </div>
                <span class="pill pill--neutral"><?= $t('agent-map impact') ?></span>
            </div>

            <p class="note" style="margin-top:10px">
                <?= $t('Reaching outside the declared scope is an observation, not a verdict on the Contract. agent-map answers
                what depends on each indexed path; agent-loop decides what counts as inside the approved boundary.') ?>

            </p>
            <?php if ($scopeImpact->nothingProjected()): ?>
                <p class="note"><?= $t('Nothing was projected here, which is not the same as nothing depending on this scope. Build or refresh agent-map before reading the table below as an answer.') ?></p>
            <?php endif; ?>

            <div class="table-scroll" style="margin-top:12px">
                <table class="table">
                    <thead><tr><th><?= $t('Declared path') ?></th><th><?= $t('Reaches outside scope') ?></th><th><?= $t('Inside') ?></th><th><?= $t('Continue') ?></th></tr></thead>
                    <tbody>
                    <?php foreach ($scopeImpact->entries as $entry): ?>
                        <tr>
                            <td><code><?= TemplateRenderer::escape($entry->path) ?></code></td>
                            <td>
                                <?php if (!$entry->indexed): ?>
                                    <span class="small faint"><?= $t('not indexed by agent-map') ?></span>
                                <?php elseif (!$entry->reachesOutsideScope()): ?>
                                    <span class="small faint"><?= $t('none') ?></span>
                                <?php else: ?>
                                    <span class="small"><strong><?= (int) $entry->reachedOutsideScopeCount ?></strong></span>
                                    <div class="stack" style="margin-top:4px">
                                        <?php foreach ($entry->reachedOutsideScope as $reached): ?>
                                            <code class="small"><a href="/map/source?path=<?= rawurlencode($reached) ?>"><?= TemplateRenderer::escape($reached) ?></a></code>
                                        <?php endforeach; ?>
                                    </div>
                                    <?php if ($entry->listTruncated()): ?>
                                        <p class="small faint" style="margin:4px 0 0"><?= $t('and %d more', (int) ($entry->reachedOutsideScopeCount - count($entry->reachedOutsideScope))) ?></p>
                                    <?php endif; ?>
                                <?php endif; ?>
                                <?php if ($entry->uncertain): ?>
                                    <p class="small faint" style="margin:4px 0 0"><?= $t('some paths are uncertain (dynamic or multiple-target)') ?></p>
                                <?php endif; ?>
                                <?php if ($entry->truncated): ?>
                                    <p class="small faint" style="margin:4px 0 0"><?= $t('agent-map bounded this traversal') ?></p>
                                <?php endif; ?>
                            </td>
                            <td class="small faint"><?= $entry->indexed ? (int) $entry->reachedInsideScopeCount : '&mdash;' ?></td>
                            <td>
                                <?php if ($entry->indexed): ?>
                                    <a class="btn btn--small" href="/map/source?path=<?= rawurlencode($entry->path) ?>"><?= $t('Source') ?></a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($scopeImpact->unindexedEntryCount > 0): ?>
                <p class="note"><?= $t('%d declared path(s) are not indexed PHP files — a directory, a manifest, or a file this task has yet to create. That is an absent projection, not a claim that nothing depends on them.', (int) $scopeImpact->unindexedEntryCount) ?></p>
            <?php endif; ?>
            <?php if ($scopeImpact->entriesTruncated): ?>
                <p class="note"><?= $t('Only the first %d declared paths were analysed.', ContractScopeImpact::MAXIMUM_ENTRIES) ?></p>
            <?php endif; ?>
            <?php if ($scopeImpact->anyImpactTruncated): ?>
                <p class="note"><?= $t('At least one traversal hit agent-map\'s node bound, so the reached set is a lower bound rather than a complete one.') ?></p>
            <?php endif; ?>
            <?php if ($mapReadiness->status === 'stale'): ?>
                <p class="note"><?= $t('The indexed snapshot is behind the working tree. Refresh agent-map before treating this reach as current.') ?></p>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <p class="eyebrow"><?= $t('Revise Contract') ?></p>
    <section class="panel">
        <form class="form" method="post" action="/task/<?= TemplateRenderer::escape($card->id) ?>/contract">
            <input type="hidden" name="_csrf" value="<?= TemplateRenderer::escape($csrf) ?>">
            <input type="hidden" name="contract_action" value="revise">

            <h3><?= $t('Propose Contract Revision %d', (int) ($contract->revision + 1)) ?></h3>
            <p class="note" style="margin:0 0 14px"><?= $t('Proposing a revision archives revision %d and places a new candidate awaiting approval.', (int) $contract->revision) ?></p>
            <?php if ($contract->status === TaskContract::REJECTED && $contract->rejectionKind !== TaskContract::CHANGE_REQUEST): ?>
                <?php /* agent-loop owns the rule (agent-loop#1241): after a rejection only a human may decide to re-plan. */ ?>
                <p class="note" style="margin:0 0 10px"><?= $t('%s rejected revision %d%s. The task stays blocked until a human decides to re-plan it.', $contract->rejectedBy ?? $plain('A human'), (int) $contract->revision, $contract->rejectionReason !== null ? ': ' . $contract->rejectionReason : '') ?></p>
                <label class="field field--wide" style="margin:0 0 14px">
                    <span><input type="checkbox" required name="replan_rejected_revision" value="<?= (int) $contract->revision ?>"> <?= $t('I decide to re-plan this task after the rejection of revision %d.', (int) $contract->revision) ?></span>
                </label>
            <?php endif; ?>

            <div class="form__row">
                <label class="field field--wide">
                    <span><?= $t('Goal *') ?></span>
                    <input required maxlength="1000" name="goal" value="<?= TemplateRenderer::escape($contract->goal) ?>">
                </label>
            </div>

            <div class="grid" style="margin-top:14px">
                <div>
                    <label class="field field--wide">
                        <span><?= $t('Scope paths * (one per line)') ?></span>
                        <textarea required rows="4" name="scope"><?= TemplateRenderer::escape(implode("\n", $contract->scope)) ?></textarea>
                    </label>
                </div>
                <div>
                    <label class="field field--wide">
                        <span><?= $t('Validation commands * (one per line)') ?></span>
                        <textarea required rows="4" name="validation"><?= TemplateRenderer::escape(implode("\n", $contract->validation)) ?></textarea>
                    </label>
                </div>
            </div>

            <div class="grid" style="margin-top:14px">
                <div>
                    <label class="field field--wide">
                        <span><?= $t('Non-goals (one per line)') ?></span>
                        <textarea rows="3" name="non_goals"><?= TemplateRenderer::escape(implode("\n", $contract->nonGoals)) ?></textarea>
                    </label>
                </div>
                <div>
                    <label class="field field--wide">
                        <span><?= $t('Acceptance criteria (one per line)') ?></span>
                        <textarea rows="3" name="acceptance_criteria"><?= TemplateRenderer::escape(implode("\n", $contract->acceptanceCriteria)) ?></textarea>
                    </label>
                </div>
            </div>

            <div class="form__row" style="margin-top:14px">
                <label class="field">
                    <span><?= $t('Planned by *') ?></span>
                    <input required maxlength="200" name="planned_by" value="<?= TemplateRenderer::escape($contract->plannedBy) ?>" placeholder="<?= $t('who designed this revision') ?>">
                </label>
            </div>

            <div class="btn-row" style="margin-top:16px">
                <button class="btn btn--primary" type="submit"><?= $t('Propose Revision %d', (int) ($contract->revision + 1)) ?></button>
                <a class="btn" href="/task/<?= TemplateRenderer::escape($card->id) ?>"><?= $t('Cancel') ?></a>
            </div>
        </form>
    </section>
<?php else: ?>
    <p class="eyebrow"><?= $t('Propose Contract') ?></p>
    <section class="panel">
        <p class="empty" style="margin-bottom:16px"><?= $t('No Contract exists yet for this task. Propose a contract to define the approved boundary before starting work.') ?></p>

        <form class="form" method="post" action="/task/<?= TemplateRenderer::escape($card->id) ?>/contract">
            <input type="hidden" name="_csrf" value="<?= TemplateRenderer::escape($csrf) ?>">
            <input type="hidden" name="contract_action" value="propose">

            <div class="form__row">
                <label class="field field--wide">
                    <span><?= $t('Goal *') ?></span>
                    <input required maxlength="1000" name="goal" value="<?= TemplateRenderer::escape($card->title) ?>" placeholder="<?= $t('What this task will achieve') ?>">
                </label>
            </div>

            <div class="grid" style="margin-top:14px">
                <div>
                    <label class="field field--wide">
                        <span><?= $t('Scope paths * (one per line)') ?></span>
                        <textarea required rows="4" name="scope" placeholder="<?= $t('e.g.') ?>&#10;src/Feature/&#10;tests/Unit/"></textarea>
                    </label>
                    <p class="note"><?= $t('At least one path is required.') ?></p>
                </div>
                <div>
                    <label class="field field--wide">
                        <span><?= $t('Validation commands * (one per line)') ?></span>
                        <textarea required rows="4" name="validation" placeholder="<?= $t('e.g.') ?>&#10;composer test&#10;composer run phpstan"><?= TemplateRenderer::escape($card->validation !== '' ? $card->validation : "composer test") ?></textarea>
                    </label>
                    <p class="note"><?= $t('At least one command is required.') ?></p>
                </div>
            </div>

            <div class="grid" style="margin-top:14px">
                <div>
                    <label class="field field--wide">
                        <span><?= $t('Non-goals (one per line)') ?></span>
                        <textarea rows="3" name="non_goals" placeholder="<?= $t('Explicit out-of-scope boundaries') ?>"></textarea>
                    </label>
                </div>
                <div>
                    <label class="field field--wide">
                        <span><?= $t('Acceptance criteria (one per line)') ?></span>
                        <textarea rows="3" name="acceptance_criteria" placeholder="<?= $t('Concrete required outcomes') ?>"></textarea>
                    </label>
                </div>
            </div>

            <div class="form__row" style="margin-top:14px">
                <label class="field">
                    <span><?= $t('Planned by *') ?></span>
                    <input required maxlength="200" name="planned_by" value="<?= TemplateRenderer::escape($card->assignee ?? '') ?>" placeholder="<?= $t('developer or planner name') ?>">
                </label>
            </div>

            <div class="btn-row" style="margin-top:16px">
                <button class="btn btn--primary" type="submit"><?= $t('Propose Contract') ?></button>
                <a class="btn" href="/task/<?= TemplateRenderer::escape($card->id) ?>"><?= $t('Cancel') ?></a>
            </div>
        </form>
    </section>
<?php endif; ?>

<?php require __DIR__ . '/../layout/footer.php'; ?>
