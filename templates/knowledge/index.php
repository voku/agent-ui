<?php
use voku\AgentLearning\Catalog\FindingProjection;
use voku\AgentLearning\Catalog\LearningOverview;
use voku\AgentLearning\Catalog\ProposalProjection;
use voku\AgentLearning\CorpusAnalysisResult;
use voku\AgentUi\Integration\AgentLearning\FindingPromotionSnapshot;
use voku\AgentUi\View\Presentation;
use voku\AgentUi\View\TemplateRenderer;
$t ??= TemplateRenderer::english();
$plain ??= TemplateRenderer::englishPlainText();
$stateLabel ??= TemplateRenderer::englishStateLabel();

/** @var array{
 *     overview: LearningOverview,
 *     recent_findings: list<FindingProjection>,
 *     recent_proposals: list<ProposalProjection>,
 *     all_findings: list<FindingProjection>,
 *     all_proposals: list<ProposalProjection>,
 *     memory_rules: list<array{subject: string, rule: string, canonicalHome: string}>,
 *     archived_tasks: list<array{archivedOn: string, task: string, summary: string, reason: string, candidate: string, promotedTo: string}>,
 *     current_tab: string,
 *     current_status: ?string,
 *     promotion_candidates: list<FindingPromotionSnapshot>|null,
 *     corpus_analytics: ?CorpusAnalysisResult
 * } $model */
$overview = $model['overview'];
$promotionCandidates = $model['promotion_candidates'];
$promotableCount = 0;
foreach ($promotionCandidates ?? [] as $candidate) {
    if ($candidate->promotable) {
        ++$promotableCount;
    }
}
$findings = $model['recent_findings'];
$proposals = $model['recent_proposals'];
$allFindings = $model['all_findings'] ?? [];
$allProposals = $model['all_proposals'] ?? [];
$memoryRules = $model['memory_rules'] ?? [];
$archivedTasks = $model['archived_tasks'] ?? [];
$currentTab = $model['current_tab'] ?? 'overview';
$currentStatus = $model['current_status'] ?? null;
$analytics = $model['corpus_analytics'] ?? null;

$totalFindingCount = array_sum($overview->findingCounts);
$totalProposalCount = array_sum($overview->proposalCounts);

$title = $plain('Knowledge') . ' · agent-ui';
$nav = 'knowledge';
$projectLabel = $model['project_label'] ?? null;
require __DIR__ . '/../layout/header.php';
?>
<div class="page-head">
    <span class="page-head__id"><?= $t('Learning & Guidance truth') ?></span>
    <h1><?= $t('Knowledge') ?></h1>
    <p class="lede"><?= $t('What coding sessions taught this repository, what became durable in MEMORY.md and skills, what still needs judgment, and historical findings and proposals from agent-learning.') ?></p>
</div>

<?php
$knowledgeTab = static function (string $tab, string $label, string $href, ?int $count = null) use ($currentTab): string {
    $current = $currentTab === $tab;

    return '<a class="board-switcher__tab' . ($current ? ' board-switcher__tab--active' : '') . '"'
        . ($current ? ' aria-current="page"' : '') . ' href="' . $href . '">' . $label
        . ($count !== null ? ' <span class="board-switcher__count">' . $count . '</span>' : '') . '</a>';
};
?>
<nav class="knowledge-nav" aria-label="<?= $t('Knowledge views') ?>">
    <div class="knowledge-nav__group">
        <ul class="board-switcher knowledge-nav__list" aria-label="<?= $t('Start') ?>">
            <li><?= $knowledgeTab('overview', $t('Overview'), '/knowledge') ?></li>
        </ul>
    </div>
    <div class="knowledge-nav__group">
        <p class="knowledge-nav__label" id="knowledge-nav-flow"><?= $t('Learning flow') ?></p>
        <ul class="board-switcher knowledge-nav__list" aria-labelledby="knowledge-nav-flow">
            <li><?= $knowledgeTab('findings', $t('Findings'), '/knowledge?tab=findings', (int) $totalFindingCount) ?></li>
            <li class="knowledge-nav__step" aria-hidden="true">&rarr;</li>
            <li><?= $knowledgeTab('proposals', $t('Proposals'), '/knowledge?tab=proposals', (int) $totalProposalCount) ?></li>
            <li class="knowledge-nav__step" aria-hidden="true">&rarr;</li>
            <li><?= $knowledgeTab('rules', $t('Durable Rules'), '/knowledge?tab=rules', count($memoryRules)) ?></li>
        </ul>
    </div>
    <div class="knowledge-nav__group">
        <p class="knowledge-nav__label" id="knowledge-nav-history"><?= $t('History &amp; analysis') ?></p>
        <ul class="board-switcher knowledge-nav__list" aria-labelledby="knowledge-nav-history">
            <li><?= $knowledgeTab('archived', $t('Archived Tasks'), '/knowledge?tab=archived', count($archivedTasks)) ?></li>
            <li><?= $knowledgeTab('analytics', $t('Analytics &amp; Evolution'), '/knowledge?tab=analytics') ?></li>
            <li><a class="board-switcher__tab" href="/knowledge/dream"><?= $t('Dream') ?></a></li>
        </ul>
    </div>
</nav>

<?php if ($currentTab === 'rules'): ?>
    <p class="eyebrow"><?= $t('Durable repository rules (MEMORY.md)') ?></p>
    <section class="panel">
        <p class="note" style="margin-bottom: 16px;"><?= $t('These %d rules guide coding agents across tasks and preserve durable engineering decisions.', count($memoryRules)) ?></p>
        <div class="stack">
            <?php foreach ($memoryRules as $rule): ?>
                <article style="padding: 12px 0; border-bottom: 1px solid var(--rule);">
                    <h3 style="margin: 0 0 6px; font-size: 15px; font-weight: 600;"><?= TemplateRenderer::escape($rule['subject']) ?></h3>
                    <p style="margin: 0 0 8px; line-height: 1.5;"><?= TemplateRenderer::escape($rule['rule']) ?></p>
                    <p class="note" style="margin: 0;"><strong><?= $t('Canonical home:') ?></strong> <code><?= TemplateRenderer::escape($rule['canonicalHome']) ?></code></p>
                </article>
            <?php endforeach; ?>
        </div>
    </section>

<?php elseif ($currentTab === 'findings'): ?>
    <p class="eyebrow"><?= $t('All Findings (agent-learning)') ?></p>
    <div style="display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 16px;">
        <a class="pill<?= $currentStatus === null ? ' pill--selected' : '' ?>"<?= $currentStatus === null ? ' aria-current="page"' : '' ?> href="/knowledge?tab=findings"><?= $t('All (%d)', (int) $totalFindingCount) ?></a>
        <?php foreach ($overview->findingCounts as $statusName => $count): ?>
            <?php if ($count > 0): ?>
                <a class="pill<?= $currentStatus === (string) $statusName ? ' pill--selected' : '' ?>"<?= $currentStatus === (string) $statusName ? ' aria-current="page"' : '' ?> href="/knowledge?tab=findings&status=<?= TemplateRenderer::escape((string) $statusName) ?>">
                    <?= TemplateRenderer::escape($stateLabel((string) $statusName)) ?> (<?= (int) $count ?>)
                </a>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
    <section class="panel">
        <?php if ($allFindings === []): ?>
            <p class="empty"><?= $t('No findings matching the selected filter.') ?></p>
        <?php else: ?>
            <div class="stack">
                <?php foreach ($allFindings as $finding): ?>
                    <article style="padding: 12px 0; border-bottom: 1px solid var(--rule);">
                        <div class="action__head">
                            <a class="mono" href="/knowledge/findings/<?= TemplateRenderer::escape($finding->id) ?>"><?= TemplateRenderer::escape($finding->id) ?></a>
                            <span class="pill pill--<?= TemplateRenderer::escape(Presentation::tone($finding->status)) ?>"><?= TemplateRenderer::escape($stateLabel($finding->status)) ?></span>
                        </div>
                        <p class="small" style="margin:6px 0 0"><?= TemplateRenderer::escape($finding->observation) ?></p>
                        <p class="note" style="margin-top:3px"><?= $t('task %s', $finding->taskId) ?> · <?= TemplateRenderer::escape($finding->createdAt) ?></p>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

<?php elseif ($currentTab === 'proposals'): ?>
    <p class="eyebrow"><?= $t('All Proposals (agent-learning)') ?></p>
    <div style="display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 16px;">
        <a class="pill<?= $currentStatus === null ? ' pill--selected' : '' ?>"<?= $currentStatus === null ? ' aria-current="page"' : '' ?> href="/knowledge?tab=proposals"><?= $t('All (%d)', (int) $totalProposalCount) ?></a>
        <?php foreach ($overview->proposalCounts as $statusName => $count): ?>
            <?php if ($count > 0): ?>
                <a class="pill<?= $currentStatus === (string) $statusName ? ' pill--selected' : '' ?>"<?= $currentStatus === (string) $statusName ? ' aria-current="page"' : '' ?> href="/knowledge?tab=proposals&status=<?= TemplateRenderer::escape((string) $statusName) ?>">
                    <?= TemplateRenderer::escape($stateLabel((string) $statusName)) ?> (<?= (int) $count ?>)
                </a>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
    <section class="panel">
        <?php if ($allProposals === []): ?>
            <p class="empty"><?= $t('No proposals matching the selected filter.') ?></p>
        <?php else: ?>
            <div class="stack">
                <?php foreach ($allProposals as $proposal): ?>
                    <article style="padding: 12px 0; border-bottom: 1px solid var(--rule);">
                        <div class="action__head">
                            <a class="mono" href="/knowledge/proposals/<?= TemplateRenderer::escape($proposal->id) ?>"><?= TemplateRenderer::escape($proposal->id) ?></a>
                            <span class="pill pill--<?= TemplateRenderer::escape(Presentation::tone($proposal->status)) ?>"><?= TemplateRenderer::escape($stateLabel($proposal->status)) ?></span>
                        </div>
                        <p class="small" style="margin:6px 0 0"><?= TemplateRenderer::escape($proposal->reason) ?></p>
                        <p class="note" style="margin-top:3px"><?= TemplateRenderer::escape($proposal->action) ?> · <?= TemplateRenderer::escape($proposal->createdAt) ?></p>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

<?php elseif ($currentTab === 'archived'): ?>
    <p class="eyebrow"><?= $t('Archived Task Learnings (MEMORY.md)') ?></p>
    <section class="panel">
        <p class="note" style="margin-bottom: 16px;"><?= $t('Compact, commit-safe memories for %d completed tasks pruned from active boards.', count($archivedTasks)) ?></p>
        <div class="stack">
            <?php foreach ($archivedTasks as $task): ?>
                <article style="padding: 12px 0; border-bottom: 1px solid var(--rule);">
                    <div class="action__head">
                        <strong><?= TemplateRenderer::escape($task['task']) ?></strong>
                        <span class="note"><?= TemplateRenderer::escape($task['archivedOn']) ?></span>
                    </div>
                    <p class="small" style="margin:6px 0 4px"><?= TemplateRenderer::escape($task['summary']) ?></p>
                    <p style="margin: 4px 0 6px; font-size: 13px; line-height: 1.4;"><strong><?= $t('Lesson:') ?></strong> <?= TemplateRenderer::escape($task['candidate']) ?></p>
                    <p class="note" style="margin: 0;"><strong><?= $t('Promoted to:') ?></strong> <code><?= TemplateRenderer::escape($task['promotedTo']) ?></code></p>
                </article>
            <?php endforeach; ?>
        </div>
    </section>

<?php elseif ($currentTab === 'analytics'): ?>
    <p class="eyebrow"><?= $t('Corpus Analytics &amp; Workflow Evolution') ?></p>
    <?php if ($analytics === null): ?>
        <section class="panel"><p class="empty"><?= $t('No readable learning root found to analyze.') ?></p></section>
    <?php else: ?>
        <?php
        $summary = $analytics->summary;
        $cohorts = $analytics->cohorts;
        $lifecycle = $analytics->lifecycleBreakdown;
        $consolidation = $analytics->consolidation;
        $terminal = $lifecycle['terminal_proposals'];
        $retiredBuckets = $lifecycle['retired_semantic_buckets'];
        ?>

        <section class="panel" style="margin-bottom: 24px;">
            <div class="grid">
                <div>
                    <p class="provenance provenance--authority"><?= $t('Total Findings') ?></p>
                    <p class="metric"><?= (int) $summary['total_findings'] ?></p>
                    <p class="note"><?= $t('%d with proposals (%s%%)', (int) $summary['findings_with_proposals'], number_format($summary['finding_to_proposal_rate'], 1)) ?></p>
                </div>
                <div>
                    <p class="provenance provenance--authority"><?= $t('Total Proposals') ?></p>
                    <p class="metric"><?= (int) $summary['total_proposals'] ?></p>
                    <p class="note"><?= $t('%d applied · %d approved', (int) $lifecycle['active_or_pending']['applied'], (int) $lifecycle['active_or_pending']['approved']) ?></p>
                </div>
                <div>
                    <p class="provenance provenance--authority"><?= $t('Active LearningNotes') ?></p>
                    <p class="metric"><?= (int) $summary['total_active_notes'] ?></p>
                    <p class="note"><?= $t('Precedent tier for coding agents') ?></p>
                </div>
                <div>
                    <p class="provenance provenance--authority"><?= $t('Active Constraints') ?></p>
                    <p class="metric"><?= (int) $summary['total_active_constraints'] ?></p>
                    <p class="note"><?= $t('Deterministic static analysis') ?></p>
                </div>
            </div>
        </section>

        <p class="eyebrow"><?= $t('Workflow evolution across monthly cohorts') ?></p>
        <section class="panel" style="margin-bottom: 24px;">
            <p class="note" style="margin-bottom: 16px;">
                <?= $t('Each row is one monthly cohort as agent-learning measures it. A falling finding&rarr;proposal rate means more lessons stay LearningNotes or compile down instead of becoming guidance proposals.') ?>

            </p>
            <div class="table-scroll">
                <table class="table">
                    <thead>
                        <tr>
                            <th><?= $t('Cohort') ?></th>
                            <th class="num"><?= $t('Findings') ?></th>
                            <th class="num"><?= $t('Tasks') ?></th>
                            <th class="num"><?= $t('Avg F/Task') ?></th>
                            <th class="num"><?= $t('F&rarr;P Rate') ?></th>
                            <th class="num"><?= $t('Proposals') ?></th>
                            <th class="num"><?= $t('Pure 1:1 (%)') ?></th>
                            <th class="num"><?= $t('F&rarr;P Latency (h)') ?></th>
                            <th class="num"><?= $t('Lifecycle (d)') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($cohorts as $cohortName => $cData): ?>
                            <tr>
                                <td class="mono"><strong><?= TemplateRenderer::escape($cohortName) ?></strong></td>
                                <td class="num"><?= (int) $cData['finding_count'] ?></td>
                                <td class="num"><?= (int) $cData['distinct_tasks'] ?></td>
                                <td class="num"><?= number_format($cData['findings_per_task_avg'], 2) ?></td>
                                <td class="num">
                                    <span class="pill <?= $cData['finding_to_proposal_rate'] < 35 ? 'pill--neutral' : 'pill--attention' ?>">
                                        <?= number_format($cData['finding_to_proposal_rate'], 1) ?>%
                                    </span>
                                </td>
                                <td class="num"><?= (int) $cData['proposal_count'] ?></td>
                                <td class="num"><?= number_format($cData['pure_1_to_1_pct'], 1) ?>%</td>
                                <td class="num"><?= $cData['finding_to_proposal_hours']['median'] !== null ? number_format((float)$cData['finding_to_proposal_hours']['median'], 1) . 'h' : '—' ?></td>
                                <td class="num"><?= $cData['proposal_to_terminal_days']['median'] !== null ? number_format((float)$cData['proposal_to_terminal_days']['median'], 1) . 'd' : '—' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <p class="eyebrow"><?= $t('Terminal proposal breakdown') ?></p>
        <section class="panel" style="margin-bottom: 24px;">
            <p class="note" style="margin-bottom: 16px;">
                <?= $t('How the %d proposal(s) in this corpus ended, using agent-learning\'s own retirement buckets. A terminal proposal is not churn by itself: a durable handoff into guidance or a constraint is the intended outcome.', (int) $summary['total_proposals']) ?>

            </p>
            <div class="grid" style="margin-bottom: 20px;">
                <div style="background: var(--surface-alt); padding: 12px; border-radius: var(--radius-sm); border: 1px solid var(--rule);">
                    <p class="eyebrow" style="margin: 0 0 4px;"><?= $t('Durable Handoff') ?></p>
                    <p class="metric" style="color: var(--accent);"><?= number_format((($retiredBuckets['CAPTURED_IN_TARGET_HOME'] + $retiredBuckets['COMPILED_DOWN_TO_CONSTRAINT']) / max(1, $summary['total_proposals'])) * 100, 1) ?>%</p>
                    <p class="small" style="margin: 0;"><?= $t('%d soft/canonical guidance · %d deterministic constraints', (int) ($retiredBuckets['CAPTURED_IN_TARGET_HOME'] ?? 0), (int) ($retiredBuckets['COMPILED_DOWN_TO_CONSTRAINT'] ?? 0)) ?></p>
                </div>
                <div style="background: var(--surface-alt); padding: 12px; border-radius: var(--radius-sm); border: 1px solid var(--rule);">
                    <p class="eyebrow" style="margin: 0 0 4px;"><?= $t('Human Review Triage') ?></p>
                    <p class="metric" style="color: var(--attention);"><?= number_format(($terminal['rejected_before_activation'] / max(1, $summary['total_proposals'])) * 100, 1) ?>%</p>
                    <p class="small" style="margin: 0;"><?= $t('%d candidate proposals filtered before activation', (int) $terminal['rejected_before_activation']) ?></p>
                </div>
                <div style="background: var(--surface-alt); padding: 12px; border-radius: var(--radius-sm); border: 1px solid var(--rule);">
                    <p class="eyebrow" style="margin: 0 0 4px;"><?= $t('No-Durable-Learning') ?></p>
                    <p class="metric"><?= number_format(($terminal['acknowledged_no_durable_learning'] / max(1, $summary['total_proposals'])) * 100, 1) ?>%</p>
                    <p class="small" style="margin: 0;"><?= $t('%d proposals acknowledged without polluting guidance', (int) $terminal['acknowledged_no_durable_learning']) ?></p>
                </div>
            </div>

            <h2><?= $t('Terminal Retirement Breakdown (%d retired proposals)', (int) $terminal['retired']) ?></h2>
            <dl class="kv" style="margin-top: 12px;">
                <dt><?= $t('Captured in Target Canonical Guidance') ?></dt>
                <dd><strong><?= (int) ($retiredBuckets['CAPTURED_IN_TARGET_HOME'] ?? 0) ?></strong> <span class="note"><?= $t('(Confirmed landed in skills, docs, or MEMORY.md)') ?></span></dd>
                <dt><?= $t('Compiled Down to Constraint') ?></dt>
                <dd><strong><?= (int) ($retiredBuckets['COMPILED_DOWN_TO_CONSTRAINT'] ?? 0) ?></strong> <span class="note"><?= $t('(Locked in by active PHPStan/PHPCS rules)') ?></span></dd>
                <dt><?= $t('Superseded / Corrected') ?></dt>
                <dd><strong><?= (int) ($retiredBuckets['SUPERSEDED_BY_PROPOSAL'] ?? 0) ?></strong> <span class="note"><?= $t('(Replaced by improved abstractions)') ?></span></dd>
                <dt><?= $t('Duplicate Consolidation') ?></dt>
                <dd><strong><?= (int) ($retiredBuckets['DUPLICATE_CONSOLIDATION'] ?? 0) ?></strong> <span class="note"><?= $t('(Identical lessons consolidated)') ?></span></dd>
                <dt><?= $t('Rationale Corrected') ?></dt>
                <dd><strong><?= (int) ($retiredBuckets['RATIONALE_CORRECTED'] ?? 0) ?></strong> <span class="note"><?= $t('(Abandoned in review / corrected abstraction)') ?></span></dd>
                <dt><?= $t('Other Audited Reason') ?></dt>
                <dd><strong><?= (int) ($retiredBuckets['OTHER_AUDITED_REASON'] ?? $retiredBuckets['OTHER_EXPLICIT_REASON'] ?? 0) ?></strong></dd>
                <dt><?= $t('Unknown Legacy Reason') ?></dt>
                <dd><strong><?= (int) ($retiredBuckets['UNKNOWN_LEGACY_REASON'] ?? $retiredBuckets['STALE_OR_DEFUNCT_TARGET'] ?? 0) ?></strong></dd>
            </dl>
        </section>

        <p class="eyebrow"><?= $t('Consolidation &amp; dream diagnostics') ?></p>
        <section class="panel">
            <div class="action__head" style="margin-bottom: 12px;">
                <h2><?= $t('Consolidation Distributions') ?></h2>
                <?php if (!empty($consolidation['classification'])): ?>
                    <span class="pill pill--<?= $consolidation['classification'] === 'HISTORICAL_ONLY' ? 'neutral' : 'attention' ?>">
                        <?= TemplateRenderer::escape($consolidation['classification']) ?>
                    </span>
                <?php endif; ?>
            </div>
            <p class="note" style="margin-bottom: 16px;">
                <?= $t('Empirical distributions of findings and tasks per proposal across the corpus history. Repeated recurrence across tasks provides the evidence required for durable proposals.') ?>

            </p>
            <div class="split">
                <div>
                    <h3><?= $t('Findings per Proposal Distribution') ?></h3>
                    <dl class="kv">
                        <?php foreach ($consolidation['findings_per_proposal_distribution'] as $findingCount => $proposalFreq): ?>
                            <dt><?= $t('%d finding(s)', (int) $findingCount) ?></dt>
                            <dd><?= $t('%d proposal(s)', (int) $proposalFreq) ?></dd>
                        <?php endforeach; ?>
                    </dl>
                </div>
                <div>
                    <h3><?= $t('Tasks per Proposal Distribution') ?></h3>
                    <dl class="kv">
                        <?php foreach ($consolidation['distinct_tasks_per_proposal_distribution'] as $taskCount => $proposalFreq): ?>
                            <dt><?= $t('%d task(s)', (int) $taskCount) ?></dt>
                            <dd><?= $t('%d proposal(s)', (int) $proposalFreq) ?></dd>
                        <?php endforeach; ?>
                    </dl>
                </div>
            </div>
        </section>
    <?php endif; ?>

<?php else: ?>
    <?php // agent-learning decides promotability; this panel counts its
          // verdicts so a store that can never be read back says so. ?>
    <p class="eyebrow"><?= $t('Reusable knowledge') ?></p>
    <section class="panel<?= $promotionCandidates !== null && $promotionCandidates !== [] && $promotableCount === 0 ? ' panel--attention' : '' ?>" aria-label="<?= $t('Reusable knowledge') ?>">
        <?php if ($promotionCandidates === null): ?>
            <p class="empty"><?= $t('This project has no readable Learning, so nothing was asked. That is not the same as having no reusable Findings.') ?></p>
        <?php elseif ($promotionCandidates === []): ?>
            <p class="empty"><?= $t('agent-learning reports no Finding eligible to become a LearningNote.') ?></p>
        <?php else: ?>
            <p class="metric"><?= (int) $promotableCount ?> / <?= count($promotionCandidates) ?></p>
            <?php if ($promotableCount === 0): ?>
                <p class="note">
                    <?= $t('None of the %d open Finding(s) can become a LearningNote, and only a
                    LearningNote is ever returned as a precedent to a later task. Every lesson recorded here is currently
                    write-only. Open one to see which inputs agent-learning is missing.', count($promotionCandidates)) ?>

                </p>
            <?php else: ?>
                <p class="note"><?= $t('Findings agent-learning would let become a LearningNote, out of those still eligible. The rest are recorded but cannot yet be returned as a precedent.') ?></p>
            <?php endif; ?>
            <div class="stack" style="margin-top:8px">
                <?php foreach (array_slice($promotionCandidates, 0, 8) as $candidate): ?>
                    <p class="small" style="margin:0">
                        <a class="mono" href="/knowledge/findings/<?= TemplateRenderer::escape($candidate->findingId) ?>"><?= TemplateRenderer::escape($candidate->findingId) ?></a>
                        <?php if ($candidate->promotable): ?>
                            <span class="faint"><?= $t('ready') ?></span>
                        <?php else: ?>
                            <span class="faint"><?= $t('%d missing input(s)', count($candidate->blockers)) ?></span>
                        <?php endif; ?>
                    </p>
                <?php endforeach; ?>
                <?php if (count($promotionCandidates) > 8): ?>
                    <p class="small faint" style="margin:0"><?= $t('and %d more', count($promotionCandidates) - 8) ?></p>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </section>

    <?php if ($analytics !== null): ?>
        <p class="eyebrow"><?= $t('Corpus Evolution') ?></p>
        <section class="panel">
            <div class="action__head">
                <h2><?= $t('Workflow Evolution &amp; Analytics') ?></h2>
                <a class="small" href="/knowledge?tab=analytics"><?= $t('Explore full analytics &rarr;') ?></a>
            </div>
            <p class="note" style="margin-top: 4px;">
                <?= $t('<strong>%d</strong> finding(s) and <strong>%d</strong> proposal(s) recorded;
                <strong>%s%%</strong> of findings became a proposal.
                Monthly cohorts and terminal outcomes are on the analytics view.', (int) $analytics->summary['total_findings'], (int) $analytics->summary['total_proposals'], number_format($analytics->summary['finding_to_proposal_rate'], 1)) ?>

            </p>
        </section>
    <?php endif; ?>

    <p class="eyebrow"><?= $t('Needs attention') ?></p>
    <div class="grid">
        <section class="panel<?= $overview->findingAttentionIds !== [] ? ' panel--attention' : '' ?>">
            <h2><?= $t('Findings') ?></h2>
            <p class="metric"><?= count($overview->findingAttentionIds) ?></p>
            <p class="note"><?= $t('Candidate or validated findings that Learning currently classifies as attention.') ?></p>
            <?php foreach ($overview->findingAttentionIds as $id): ?><p style="margin:6px 0"><a class="mono" href="/knowledge/findings/<?= TemplateRenderer::escape($id) ?>"><?= TemplateRenderer::escape($id) ?></a></p><?php endforeach; ?>
        </section>
        <section class="panel<?= $overview->proposalAttentionIds !== [] ? ' panel--attention' : '' ?>">
            <h2><?= $t('Proposals') ?></h2>
            <p class="metric"><?= count($overview->proposalAttentionIds) ?></p>
            <p class="note"><?= $t('Candidate proposals awaiting an owner decision.') ?></p>
            <?php foreach ($overview->proposalAttentionIds as $id): ?><p style="margin:6px 0"><a class="mono" href="/knowledge/proposals/<?= TemplateRenderer::escape($id) ?>"><?= TemplateRenderer::escape($id) ?></a></p><?php endforeach; ?>
        </section>
    </div>

    <p class="eyebrow"><?= $t('Durable guidance') ?></p>
    <section class="panel">
        <div class="grid">
            <div><p class="provenance provenance--authority"><?= $t('Durable Rules · MEMORY.md') ?></p><p class="metric"><?= count($memoryRules) ?></p></div>
            <?php foreach ($overview->guidanceCounts as $type => $count): ?>
                <div><p class="provenance provenance--authority">Learning · <?= TemplateRenderer::escape((string) $type) ?></p><p class="metric"><?= (int) $count ?></p></div>
            <?php endforeach; ?>
        </div>
        <?php if ($overview->recentDurableGuidanceIds !== []): ?>
            <h2 style="margin-top:20px"><?= $t('Recent durable changes') ?></h2>
            <div class="stack"><?php foreach ($overview->recentDurableGuidanceIds as $id): ?><a class="mono" href="/knowledge/guidance/<?= TemplateRenderer::escape($id) ?>"><?= TemplateRenderer::escape($id) ?></a><?php endforeach; ?></div>
        <?php endif; ?>
    </section>

    <p class="eyebrow"><?= $t('Recent Learning history') ?></p>
    <div class="split">
        <section class="panel">
            <h2><?= $t('Findings (%d total)', (int) $totalFindingCount) ?></h2>
            <?php if ($findings === []): ?><p class="empty"><?= $t('No findings recorded.') ?></p><?php else: ?>
                <div class="stack">
                    <?php foreach ($findings as $finding): ?>
                        <article>
                            <div class="action__head"><a class="mono" href="/knowledge/findings/<?= TemplateRenderer::escape($finding->id) ?>"><?= TemplateRenderer::escape($finding->id) ?></a><span class="pill pill--<?= TemplateRenderer::escape(Presentation::tone($finding->status)) ?>"><?= TemplateRenderer::escape($stateLabel($finding->status)) ?></span></div>
                            <p class="small" style="margin:6px 0 0"><?= TemplateRenderer::escape($finding->observation) ?></p>
                            <p class="note" style="margin-top:3px"><?= $t('task %s', $finding->taskId) ?> · <?= TemplateRenderer::escape($finding->createdAt) ?></p>
                        </article>
                    <?php endforeach; ?>
                </div>
                <p style="margin-top: 12px;"><a class="small" href="/knowledge?tab=findings"><?= $t('View all %d findings &rarr;', (int) $totalFindingCount) ?></a></p>
            <?php endif; ?>
        </section>
        <section class="panel">
            <h2><?= $t('Proposals (%d total)', (int) $totalProposalCount) ?></h2>
            <?php if ($proposals === []): ?><p class="empty"><?= $t('No proposals recorded.') ?></p><?php else: ?>
                <div class="stack">
                    <?php foreach ($proposals as $proposal): ?>
                        <article>
                            <div class="action__head"><a class="mono" href="/knowledge/proposals/<?= TemplateRenderer::escape($proposal->id) ?>"><?= TemplateRenderer::escape($proposal->id) ?></a><span class="pill pill--<?= TemplateRenderer::escape(Presentation::tone($proposal->status)) ?>"><?= TemplateRenderer::escape($stateLabel($proposal->status)) ?></span></div>
                            <p class="small" style="margin:6px 0 0"><?= TemplateRenderer::escape($proposal->reason) ?></p>
                            <p class="note" style="margin-top:3px"><?= TemplateRenderer::escape($proposal->action) ?> · <?= TemplateRenderer::escape($proposal->createdAt) ?></p>
                        </article>
                    <?php endforeach; ?>
                </div>
                <p style="margin-top: 12px;"><a class="small" href="/knowledge?tab=proposals"><?= $t('View all %d proposals &rarr;', (int) $totalProposalCount) ?></a></p>
            <?php endif; ?>
        </section>
    </div>

    <details class="raw">
        <summary><?= $t('Status counts from Learning') ?></summary>
        <div class="split">
            <section class="panel"><h2><?= $t('Finding states') ?></h2><dl class="kv"><?php foreach ($overview->findingCounts as $state => $count): ?><dt><?= TemplateRenderer::escape($stateLabel((string) $state)) ?></dt><dd><?= (int) $count ?></dd><?php endforeach; ?></dl></section>
            <section class="panel"><h2><?= $t('Proposal states') ?></h2><dl class="kv"><?php foreach ($overview->proposalCounts as $state => $count): ?><dt><?= TemplateRenderer::escape($stateLabel((string) $state)) ?></dt><dd><?= (int) $count ?></dd><?php endforeach; ?></dl></section>
        </div>
    </details>
<?php endif; ?>

<?php require __DIR__ . '/../layout/footer.php'; ?>

