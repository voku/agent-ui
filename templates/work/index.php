<?php
use voku\AgentLoop\Workflow\TaskContract;
use voku\AgentLoop\Workflow\Transparency\TaskTransparencyProjection;
use voku\AgentUi\Integration\AgentKanban\CardSnapshot;
use voku\AgentUi\View\Presentation;
use voku\AgentUi\View\TemplateRenderer;
$t ??= TemplateRenderer::english();
$plain ??= TemplateRenderer::englishPlainText();
$stateLabel ??= TemplateRenderer::englishStateLabel();

/** @var array{card: CardSnapshot, transparency: TaskTransparencyProjection} $model */
$card = $model['card'];
$taskContext = $model['task_context'];
$transparency = $model['transparency'];
$contract = $transparency->contract;
$observation = $transparency->observation;
$scope = $transparency->scopeCoverage;
$implementation = $transparency->implementation;
$review = $transparency->review;
$title = $card->id . ' · ' . $plain('Work & review') . ' · agent-ui';
$nav = null;
$projectLabel = null;
require __DIR__ . '/../layout/header.php';
?>
<p class="crumbs"><a href="/board"><?= $t('Board') ?></a><span>/</span><a href="/task/<?= TemplateRenderer::escape($card->id) ?>"><?= TemplateRenderer::escape($card->id) ?></a><span>/</span><?= $t('Work &amp; review') ?></p>
<?php $taskNavCurrent = '/work'; require __DIR__ . '/../layout/task-context.php'; ?>
<div class="page-head">
    <h1><?= $t('Work, scope &amp; review') ?></h1>
    <p class="lede"><?= $t('Approved scope, current Git observation and the exact persisted review are shown side by side without turning repository activity into workflow truth.') ?></p>
</div>

<p class="eyebrow"><?= $t('Work ↔ Architecture') ?></p>
<section class="panel">
    <div class="action__head">
        <div>
            <h2 style="margin:0"><?= $t('Follow owner-declared paths into the code map') ?></h2>
            <p class="muted" style="margin:6px 0 0"><?= $t('Contract scope remains Loop authority; changed paths remain Git observation. These links only carry either fact into agent-map search, where source, symbols and impact stay Map-owned.') ?></p>
        </div>
        <a class="btn" href="/map/graph"><?= $t('Architecture overview') ?></a>
    </div>
    <div class="split" style="margin-top:16px">
        <div>
            <p class="provenance provenance--authority"><?= $t('Loop · approved scope') ?></p>
            <?php if (!$contract->exists || !$contract->isApproved() || $contract->scope === []): ?>
                <p class="empty"><?= $t('No approved Contract scope is available to navigate.') ?></p>
            <?php else: ?>
                <div class="stack">
                    <?php foreach ($contract->scope as $path): ?>
                        <div><a href="/map?q=<?= rawurlencode($path) ?>"><code><?= TemplateRenderer::escape($path) ?></code> <span aria-hidden="true">→</span></a></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        <div>
            <p class="provenance provenance--observation"><?= $t('Git · changed paths') ?></p>
            <?php if (!$observation->isObserved() || $observation->changedFiles === []): ?>
                <p class="empty"><?= $t('No changed paths are currently observed.') ?></p>
            <?php else: ?>
                <div class="stack">
                    <?php foreach ($observation->changedFiles as $path): ?>
                        <div><a href="/map?q=<?= rawurlencode($path) ?>"><code><?= TemplateRenderer::escape($path) ?></code> <span aria-hidden="true">→</span></a></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<p class="eyebrow"><?= $t('Approved Contract boundary') ?></p>
<section class="panel<?= $contract->exists && !$contract->isApproved() ? ' panel--attention' : '' ?>">
    <div class="action__head">
        <span class="pill pill--<?= TemplateRenderer::escape(Presentation::tone($contract->status)) ?>"><?= TemplateRenderer::escape($stateLabel($contract->status ?? 'missing')) ?></span>
        <?php if ($contract->revision !== null): ?><span class="small faint"><?= $t('revision %d', $contract->revision) ?></span><?php endif; ?>
    </div>
    <?php if (!$contract->exists): ?>
        <p class="empty"><?= $t('No durable Contract exists. There is no approved scope to compare repository changes against.') ?></p>
    <?php else: ?>
        <dl class="kv" style="margin-top:12px">
            <dt><?= $t('Goal') ?></dt><dd><?= TemplateRenderer::escape($contract->goal ?? $plain('not recorded')) ?></dd>
            <dt><?= $t('Base commit') ?></dt><dd><code><?= TemplateRenderer::escape($contract->baseCommit ?? $plain('not recorded')) ?></code></dd>
            <dt><?= $t('Approved by') ?></dt><dd><?= TemplateRenderer::escape($contract->approvedBy ?? $plain('not approved')) ?><?php if ($contract->approvedBy !== null && $contract->approvalPolicy === TaskContract::APPROVAL_POLICY_DELEGATED): ?><?= $t(' (delegated approval, not a human approval)') ?><?php endif; ?></dd>
            <dt><?= $t('Approved at') ?></dt><dd><?= TemplateRenderer::escape($contract->approvedAt ?? $plain('not approved')) ?></dd>
        </dl>
        <div class="grid" style="margin-top:14px">
            <div>
                <h2><?= $t('In scope') ?></h2>
                <?php if ($contract->scope === []): ?><p class="empty"><?= $t('No paths declared.') ?></p><?php else: ?>
                    <div class="stack"><?php foreach ($contract->scope as $path): ?><code><?= TemplateRenderer::escape($path) ?></code><?php endforeach; ?></div>
                <?php endif; ?>
            </div>
            <div>
                <h2><?= $t('Explicit non-goals') ?></h2>
                <?php if ($contract->nonGoals === []): ?><p class="empty"><?= $t('None recorded.') ?></p><?php else: ?>
                    <div class="stack"><?php foreach ($contract->nonGoals as $nonGoal): ?><p class="small" style="margin:0"><?= TemplateRenderer::escape($nonGoal) ?></p><?php endforeach; ?></div>
                <?php endif; ?>
            </div>
            <div>
                <h2><?= $t('Acceptance criteria') ?></h2>
                <?php if ($contract->acceptanceCriteria === []): ?><p class="empty"><?= $t('None recorded.') ?></p><?php else: ?>
                    <div class="stack"><?php foreach ($contract->acceptanceCriteria as $criterion): ?><p class="small" style="margin:0"><?= TemplateRenderer::escape($criterion) ?></p><?php endforeach; ?></div>
                <?php endif; ?>
                <p class="note"><?= $t('These are required outcomes, not evidence that the outcomes were reached.') ?></p>
            </div>
        </div>
    <?php endif; ?>
</section>

<p class="eyebrow"><?= $t('Repository observation') ?></p>
<section class="panel<?= !$observation->isObserved() ? ' panel--attention' : ($scope->changedOutsideScope !== [] ? ' panel--danger' : '') ?>">
    <div class="action__head">
        <span class="pill pill--<?= TemplateRenderer::escape(Presentation::tone($observation->status->value)) ?>"><?= TemplateRenderer::escape($stateLabel($observation->status->value)) ?></span>
        <?php if ($observation->isObserved()): ?>
            <span class="small faint"><?= $t('%d changed path(s) observed', count($observation->changedFiles)) ?></span>
        <?php endif; ?>
    </div>
    <?php if (!$observation->isObserved()): ?>
        <p class="muted"><?= TemplateRenderer::escape($observation->unavailableReason ?? 'Repository observation is unavailable.') ?></p>
        <p class="note"><?= $t('Unavailable observation is not rendered as a clean working tree.') ?></p>
    <?php else: ?>
        <dl class="kv" style="margin-top:12px">
            <dt><?= $t('Contract base') ?></dt><dd><code><?= TemplateRenderer::escape($observation->baseCommit ?? $plain('unknown')) ?></code></dd>
            <dt><?= $t('Current HEAD') ?></dt><dd><code><?= TemplateRenderer::escape($observation->headCommit ?? $plain('unborn / unavailable')) ?></code></dd>
            <dt><?= $t('Committed') ?></dt><dd><?= count($observation->committed) ?></dd>
            <dt><?= $t('Staged') ?></dt><dd><?= count($observation->staged) ?></dd>
            <dt><?= $t('Unstaged') ?></dt><dd><?= count($observation->unstaged) ?></dd>
            <dt><?= $t('Untracked') ?></dt><dd><?= count($observation->untracked) ?></dd>
        </dl>
        <div class="split" style="margin-top:16px">
            <div>
                <p class="provenance provenance--observation"><?= $t('changed inside approved scope') ?></p>
                <?php if ($scope->changedInScope === []): ?><p class="empty"><?= $t('No changed path observed in scope.') ?></p><?php else: ?>
                    <div class="stack"><?php foreach ($scope->changedInScope as $path): ?><code><?= TemplateRenderer::escape($path) ?></code><?php endforeach; ?></div>
                <?php endif; ?>
            </div>
            <div>
                <p class="provenance provenance--observation"><?= $t('changed outside approved scope') ?></p>
                <?php if ($scope->changedOutsideScope === []): ?><p class="empty"><?= $t('No outside-scope change observed.') ?></p><?php else: ?>
                    <div class="stack"><?php foreach ($scope->changedOutsideScope as $path): ?><code><?= TemplateRenderer::escape($path) ?></code><?php endforeach; ?></div>
                    <p class="note"><?= $t('This is scope-drift observation. agent-ui does not decide whether it is acceptable.') ?></p>
                <?php endif; ?>
            </div>
        </div>
        <details class="raw" style="margin-top:16px">
            <summary><?= $t('Git observation by source') ?></summary>
            <div class="grid">
                <?php foreach ([
                    $plain('Committed since base') => $observation->committed,
                    $plain('Staged') => $observation->staged,
                    $plain('Unstaged') => $observation->unstaged,
                    $plain('Untracked') => $observation->untracked,
                ] as $label => $paths): ?>
                    <section class="panel">
                        <h2><?= TemplateRenderer::escape($label) ?></h2>
                        <?php if ($paths === []): ?><p class="empty"><?= $t('None observed.') ?></p><?php else: ?>
                            <div class="stack"><?php foreach ($paths as $path): ?><code><?= TemplateRenderer::escape($path) ?></code><?php endforeach; ?></div>
                        <?php endif; ?>
                    </section>
                <?php endforeach; ?>
            </div>
        </details>
    <?php endif; ?>
    <p class="note"><?= $t('Git observation answers what changed. It does not prove implementation completeness or acceptance.') ?></p>
</section>

<p class="eyebrow"><?= $t('Implementation identity') ?></p>
<section class="panel">
    <div class="action__head">
        <span class="pill pill--<?= TemplateRenderer::escape(Presentation::tone($implementation->status->value)) ?>"><?= TemplateRenderer::escape($stateLabel($implementation->status->value)) ?></span>
        <?php if ($implementation->contractRevision !== null): ?><span class="small faint"><?= $t('Contract rev %d', $implementation->contractRevision) ?></span><?php endif; ?>
    </div>
    <?php if ($implementation->digest === null): ?>
        <p class="muted"><?= TemplateRenderer::escape($implementation->reason ?? 'No implementation identity is available.') ?></p>
    <?php else: ?>
        <dl class="kv" style="margin-top:12px">
            <dt><?= $t('Snapshot digest') ?></dt><dd><code><?= TemplateRenderer::escape($implementation->digest) ?></code></dd>
            <dt><?= $t('Files in approved scope') ?></dt><dd><?= count($implementation->files) ?></dd>
        </dl>
        <?php if ($implementation->files !== []): ?>
            <details class="raw" style="margin-top:12px"><summary><?= $t('Exact scoped file hashes') ?></summary>
                <div class="table-scroll"><table class="table"><thead><tr><th><?= $t('Path') ?></th><th><?= $t('SHA-256') ?></th></tr></thead><tbody>
                <?php foreach ($implementation->files as $file): ?>
                    <tr><td><code><?= TemplateRenderer::escape($file['path']) ?></code></td><td class="mono small"><?= TemplateRenderer::escape($file['sha256']) ?></td></tr>
                <?php endforeach; ?>
                </tbody></table></div>
            </details>
        <?php endif; ?>
    <?php endif; ?>
    <p class="note"><?= $t('Review currency can bind to this identity. “Unavailable” and an empty captured scope remain different states.') ?></p>
</section>

<p class="eyebrow"><?= $t('Exact review report') ?></p>
<section class="panel<?= $review->invalid || $review->currency->value === 'stale' ? ' panel--danger' : '' ?>">
    <div class="action__head">
        <span class="pill pill--<?= TemplateRenderer::escape(Presentation::tone($review->currency->value)) ?>"><?= TemplateRenderer::escape($stateLabel($review->currency->value)) ?></span>
        <span class="small faint"><?= $t('%d finding(s)', count($review->findings)) ?></span>
    </div>
    <?php if (!$review->exists): ?>
        <p class="empty"><?= $t('No persisted review report exists for this task.') ?></p>
    <?php elseif ($review->invalid): ?>
        <p class="muted"><?= $t('The persisted review exists but the owner could not validate its shape. No verdict is inferred.') ?></p>
    <?php else: ?>
        <dl class="kv" style="margin-top:12px">
            <dt><?= $t('Lifecycle status') ?></dt><dd><?= TemplateRenderer::escape($stateLabel($review->lifecycleStatus)) ?></dd>
            <dt><?= $t('Report verdict') ?></dt><dd><?= TemplateRenderer::escape($stateLabel($review->reportStatus)) ?></dd>
            <dt><?= $t('Contract revision') ?></dt><dd><?= TemplateRenderer::escape($review->contractRevision === null ? $plain('not recorded') : (string) $review->contractRevision) ?></dd>
            <dt><?= $t('Implementation snapshot') ?></dt><dd><code><?= TemplateRenderer::escape($review->implementationSnapshot ?? $plain('not recorded')) ?></code></dd>
            <dt><?= $t('Report SHA-256') ?></dt><dd><code><?= TemplateRenderer::escape($review->sha256 ?? $plain('not recorded')) ?></code></dd>
            <dt><?= $t('Acknowledged by') ?></dt><dd><?= TemplateRenderer::escape($review->acknowledgedBy ?? $plain('not acknowledged')) ?></dd>
            <dt><?= $t('Acknowledged at') ?></dt><dd><?= TemplateRenderer::escape($review->acknowledgedAt ?? $plain('not acknowledged')) ?></dd>
        </dl>
    <?php endif; ?>
    <p class="note"><?= $t('The report verdict and its lifecycle acknowledgement are intentionally separate. Neither becomes workflow authority merely because it is green.') ?></p>
</section>

<?php if ($review->findings !== []): ?>
    <p class="eyebrow"><?= $t('Review findings') ?></p>
    <section class="stack">
        <?php foreach ($review->findings as $finding): ?>
            <article class="panel<?= strtolower($finding->severity) === 'fail' ? ' panel--danger' : '' ?>">
                <div class="action__head">
                    <span class="pill pill--<?= TemplateRenderer::escape(Presentation::tone($finding->severity)) ?>"><?= TemplateRenderer::escape($finding->severity) ?></span>
                    <strong class="mono"><?= TemplateRenderer::escape($finding->id) ?></strong>
                </div>
                <p><?= TemplateRenderer::escape($finding->message) ?></p>
                <?php if ($finding->evidence !== []): ?>
                    <p class="note"><?= $t('Evidence') ?></p>
                    <div class="stack"><?php foreach ($finding->evidence as $evidence): ?><code><?= TemplateRenderer::escape($evidence) ?></code><?php endforeach; ?></div>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </section>
<?php endif; ?>

<?php if ($transparency->blocked !== null): ?>
    <p class="eyebrow"><?= $t('Explicit blocker') ?></p>
    <section class="panel panel--danger">
        <div class="action__head"><span class="pill pill--blocked"><?= TemplateRenderer::escape($stateLabel($transparency->blocked->state)) ?></span><strong><?= $t('Durable blocked/rejected record') ?></strong></div>
        <dl class="kv" style="margin-top:12px">
            <dt><?= $t('Reason') ?></dt><dd><?= TemplateRenderer::escape($transparency->blocked->reason ?? $plain('not recorded')) ?></dd>
            <dt><?= $t('Affected constraint') ?></dt><dd><?= TemplateRenderer::escape($transparency->blocked->affectedConstraint ?? $plain('not recorded')) ?></dd>
            <dt><?= $t('Minimum Contract change') ?></dt><dd><?= TemplateRenderer::escape($transparency->blocked->minimumContractChange ?? $plain('not recorded')) ?></dd>
        </dl>
        <?php if ($transparency->blocked->evidence !== []): ?><div class="stack" style="margin-top:12px"><?php foreach ($transparency->blocked->evidence as $evidence): ?><code><?= TemplateRenderer::escape($evidence) ?></code><?php endforeach; ?></div><?php endif; ?>
    </section>
<?php endif; ?>

<?php if ($transparency->deferredFollowUp !== null): ?>
    <p class="eyebrow"><?= $t('Explicitly deferred follow-up') ?></p>
    <section class="panel panel--attention">
        <dl class="kv">
            <dt><?= $t('Follow-up') ?></dt><dd><code><?= TemplateRenderer::escape($transparency->deferredFollowUp->followUpRef) ?></code></dd>
            <dt><?= $t('Reason') ?></dt><dd><?= TemplateRenderer::escape($transparency->deferredFollowUp->reason ?? $plain('not recorded')) ?></dd>
            <dt><?= $t('Decided by') ?></dt><dd><?= TemplateRenderer::escape($transparency->deferredFollowUp->decidedBy) ?></dd>
            <dt><?= $t('Decided at') ?></dt><dd><?= TemplateRenderer::escape($transparency->deferredFollowUp->decidedAt) ?></dd>
        </dl>
        <p class="note"><?= $t('Only an explicit durable Learning decision appears here. Missing work is never guessed to be deferred.') ?></p>
    </section>
<?php endif; ?>

<?php require __DIR__ . '/../layout/footer.php'; ?>
