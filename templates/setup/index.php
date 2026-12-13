<?php
use voku\AgentLoop\Init\ManagedAssetChangePlan;
use voku\AgentLoop\Init\RepositorySetupOperation;
use voku\AgentLoop\Init\RepositorySetupProjection;
use voku\AgentUi\View\Presentation;
use voku\AgentUi\Integration\AgentLoop\ReviewPolicyGateway;
use voku\AgentUi\Integration\AgentLoop\ReviewPolicySnapshot;
use voku\AgentUi\View\TemplateRenderer;
/** @var array{hosts: array<string, array{projection?: RepositorySetupProjection, legal?: list<RepositorySetupOperation>, install?: ManagedAssetChangePlan, remove?: ManagedAssetChangePlan, error?: string}>, reviewPolicy?: ?ReviewPolicySnapshot, csrf: string} $model */
$hosts = $model['hosts'];
$reviewPolicy = $model['reviewPolicy'] ?? null;
$renderFacts = static function (array $facts): void {
    /** @var list<array{label: string, value: string|list<string>}> $facts */
    foreach ($facts as $fact) {
        echo '<div><dt>', TemplateRenderer::escape($fact['label']), '</dt><dd>';
        if (is_array($fact['value'])) {
            echo $fact['value'] === [] ? '<span class="faint">[]</span>' : '';
            foreach ($fact['value'] as $item) {
                echo '<code class="decision-facts__chip">', TemplateRenderer::escape($item), '</code>';
            }
        } elseif (str_contains($fact['value'], "\n")) {
            echo '<pre class="small">', TemplateRenderer::escape($fact['value']), '</pre>';
        } else {
            echo TemplateRenderer::escape($fact['value']);
        }
        echo '</dd></div>';
    }
};
$csrf = $model['csrf'];
$title = 'Setup · agent-ui';
$nav = 'setup';
$projectLabel = 'repository setup';
require __DIR__ . '/../layout/header.php';
?>
<div class="page-head">
    <h1>Repository setup</h1>
    <p class="lede">These states and legal actions come from <code>agent-loop</code>. The UI does not infer setup authority or parse manifests.</p>
</div>

<div class="grid">
<?php foreach ($hosts as $host => $entry): ?>
    <section class="panel">
        <h2><?= TemplateRenderer::escape(ucfirst($host)) ?></h2>
        <?php if (isset($entry['error'])): ?>
            <p><span class="pill pill--attention">Unavailable</span></p>
            <p class="small muted"><?= TemplateRenderer::escape($entry['error']) ?></p>
        <?php else: ?>
        <?php $projection = $entry['projection']; $integration = $projection->integration; $legal = $entry['legal']; ?>
        <p><span class="pill pill--<?= TemplateRenderer::escape(Presentation::tone($projection->runtime?->status->value ?? 'unavailable')) ?>"><?= TemplateRenderer::escape($projection->runtime?->status->value ?? 'unavailable') ?></span></p>
        <dl class="facts">
            <div><dt>Selection</dt><dd><?= TemplateRenderer::escape($projection->selection->value) ?></dd></div>
            <div><dt>Instructions</dt><dd><?= TemplateRenderer::escape($integration?->instructions->value ?? 'unknown') ?></dd></div>
            <div><dt>Skills</dt><dd><?= TemplateRenderer::escape($integration?->skills->value ?? 'unknown') ?></dd></div>
            <div><dt>Subagents</dt><dd><?= TemplateRenderer::escape($integration?->subagents->value ?? 'unknown') ?></dd></div>
            <div><dt>Policy</dt><dd><?= TemplateRenderer::escape($integration?->policy->value ?? 'unknown') ?></dd></div>
            <div><dt>Git integration</dt><dd><?= TemplateRenderer::escape($integration?->gitIntegration->value ?? 'unknown') ?></dd></div>
        </dl>
        <?php if (in_array(RepositorySetupOperation::REVIEW_CONFLICT, $legal, true)): ?>
            <p class="note"><strong>Review required:</strong> the owner reports a setup conflict; no force/adopt action is invented here.</p>
        <?php endif; ?>
        <details data-setup-host-details>
            <summary><?= $projection->nextAction !== null ? 'Next action and setup details' : 'Setup details' ?></summary>
        <?php if ($projection->runtimeBoundary !== null): ?>
            <p class="note"><strong>Host/user action:</strong> <?= TemplateRenderer::escape($projection->runtimeBoundary) ?></p>
        <?php endif; ?>
        <?php if ($projection->nextAction !== null): ?>
            <p class="note"><strong>Owner next action:</strong> <?= TemplateRenderer::escape($projection->nextAction) ?></p>
        <?php endif; ?>

        <?php if (!empty($projection->contributors)): ?>
            <details>
                <summary>Asset contributors (<?= count($projection->contributors) ?>)</summary>
                <ul class="small">
                    <?php foreach ($projection->contributors as $contributor): ?>
                        <li>
                            <strong><?= TemplateRenderer::escape($contributor->owner) ?></strong>
                            <span class="muted">(<?= TemplateRenderer::escape($contributor->scope) ?>)</span>:
                            <?= $contributor->skillCount ?> skill<?= $contributor->skillCount === 1 ? '' : 's' ?>, <?= $contributor->subagentCount ?> subagent<?= $contributor->subagentCount === 1 ? '' : 's' ?>, <?= $contributor->instructionCount ?> instruction<?= $contributor->instructionCount === 1 ? '' : 's' ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </details>
        <?php endif; ?>

        <?php if (in_array(RepositorySetupOperation::INSTALL_ASSETS, $legal, true) || in_array(RepositorySetupOperation::UPDATE_ASSETS, $legal, true)): ?>
            <?php $plan = $entry['install']; ?>
            <details>
                <summary>Review install/update plan (<?= count($plan->operations) ?> changes, <?= count($plan->blocked) ?> blocked)</summary>
                <ul class="small">
                    <?php foreach ($plan->operations as $operation): ?><li><?= TemplateRenderer::escape($operation->operation->value . ' · ' . $operation->kind->value . ' · ' . $operation->entry) ?></li><?php endforeach; ?>
                    <?php foreach ($plan->blocked as $operation): ?><li><strong>blocked:</strong> <?= TemplateRenderer::escape($operation->kind->value . ' · ' . $operation->entry . ' · ' . $operation->reason) ?></li><?php endforeach; ?>
                </ul>
            </details>
            <form method="post" action="/setup/<?= TemplateRenderer::escape($host) ?>/install">
                <input type="hidden" name="_csrf" value="<?= TemplateRenderer::escape($csrf) ?>">
                <input type="hidden" name="plan_id" value="<?= TemplateRenderer::escape($plan->planId()) ?>">
                <input type="hidden" name="expected_state" value="<?= TemplateRenderer::escape($plan->expectedState->value) ?>">
                <button class="btn btn--primary" type="submit">Install / update managed assets</button>
            </form>
        <?php endif; ?>

        <?php if (in_array(RepositorySetupOperation::SYNC_POLICY, $legal, true)): ?>
            <form method="post" action="/setup/<?= TemplateRenderer::escape($host) ?>/sync-policy">
                <input type="hidden" name="_csrf" value="<?= TemplateRenderer::escape($csrf) ?>">
                <button class="btn" type="submit">Sync repository policy</button>
            </form>
        <?php endif; ?>

        <?php if (in_array(RepositorySetupOperation::REMOVE_ASSETS, $legal, true)): ?>
            <?php $plan = $entry['remove']; ?>
            <details>
                <summary>Review removal plan (<?= count($plan->operations) ?> removals, <?= count($plan->blocked) ?> protected)</summary>
                <p class="small muted">Only package-managed unchanged assets are removable. Locally modified or unverifiable managed assets remain blocked; project-owned files and host/user settings stay untouched.</p>
                <ul class="small">
                    <?php foreach ($plan->operations as $operation): ?><li><?= TemplateRenderer::escape($operation->operation->value . ' · ' . $operation->kind->value . ' · ' . $operation->entry) ?></li><?php endforeach; ?>
                    <?php foreach ($plan->blocked as $operation): ?><li><strong>protected:</strong> <?= TemplateRenderer::escape($operation->kind->value . ' · ' . $operation->entry . ' · ' . $operation->reason) ?></li><?php endforeach; ?>
                </ul>
            </details>
            <form class="danger-zone" method="post" action="/setup/<?= TemplateRenderer::escape($host) ?>/remove">
                <input type="hidden" name="_csrf" value="<?= TemplateRenderer::escape($csrf) ?>">
                <input type="hidden" name="plan_id" value="<?= TemplateRenderer::escape($plan->planId()) ?>">
                <input type="hidden" name="expected_state" value="<?= TemplateRenderer::escape($plan->expectedState->value) ?>">
                <p class="danger-zone__title">Destructive</p>
                <label class="confirm">
                    <input type="checkbox" name="confirm_remove" value="remove" required>
                    <span>Remove the <?= count($plan->operations) ?> managed asset(s) the owner lists above for <?= TemplateRenderer::escape(ucfirst($host)) ?>.</span>
                </label>
                <button class="btn btn--danger" type="submit">Remove managed assets</button>
            </form>
        <?php endif; ?>

        </details>
        <?php endif; ?>
    </section>
<?php endforeach; ?>
</div>

<?php if ($reviewPolicy !== null): ?>
<p class="eyebrow">Review policy</p>
<section class="panel" id="review-policy" data-review-policy>
    <h2>Review policy</h2>
    <p class="muted">Read from <code>agent-loop</code>'s init wizard, read-only. The UI never writes <code>.agent-loop/init.json</code>: apply a proposed fragment yourself and commit it.</p>
    <?php if ($reviewPolicy->error !== null): ?>
        <p><span class="pill pill--attention">Unavailable</span></p>
        <p class="small muted"><?= TemplateRenderer::escape($reviewPolicy->error) ?></p>
    <?php else: ?>
        <?php if ($reviewPolicy->note !== ''): ?><p class="note small"><?= TemplateRenderer::escape($reviewPolicy->note) ?></p><?php endif; ?>
        <div class="grid">
            <div data-review-policy-committed>
                <h3>Committed (plans read this)</h3>
                <dl class="decision-facts"><?php $renderFacts($reviewPolicy->committed); ?></dl>
            </div>
            <div data-review-policy-working-tree>
                <h3>Working tree</h3>
                <dl class="decision-facts"><?php $renderFacts($reviewPolicy->workingTree); ?></dl>
            </div>
        </div>

        <form method="get" action="/setup#review-policy" data-review-policy-form>
            <?php foreach ($reviewPolicy->questions as $question): ?>
                <?php $field = ReviewPolicyGateway::field($question['id']); $answer = $reviewPolicy->answers[$question['id']] ?? ['action' => '', 'value' => '']; ?>
                <fieldset>
                    <legend><code><?= TemplateRenderer::escape($question['id']) ?></code> <span class="pill pill--neutral"><?= TemplateRenderer::escape($question['kind']) ?></span><?php if ($question['required']): ?> <span class="faint">required</span><?php endif; ?></legend>
                    <p class="small"><?= TemplateRenderer::escape($question['prompt']) ?></p>
                    <details><summary class="small">Owner facts</summary><dl class="decision-facts small"><?php $renderFacts($question['facts']); ?></dl></details>
                    <label>Answer
                        <select name="<?= TemplateRenderer::escape($field) ?>__action">
                            <?php foreach (['', ...$question['actions']] as $action): ?>
                                <option value="<?= TemplateRenderer::escape($action) ?>"<?= $answer['action'] === $action ? ' selected' : '' ?>><?= TemplateRenderer::escape(match ($action) { '' => 'no answer', 'change' => 'change to', default => $action }) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Value <input type="text" name="<?= TemplateRenderer::escape($field) ?>__value" value="<?= TemplateRenderer::escape($answer['value']) ?>"<?php
                        // The hints agent-loop's own init wizard prints for these kinds; other kinds get none.
                        $hint = match ($question['kind']) {
                            'reviewer_sequence' => 'comma-separated, in order, or preset',
                            'reviewer_set' => 'comma-separated, or none',
                            default => null,
                        };
                        echo $hint === null ? '' : ' placeholder="' . TemplateRenderer::escape($hint) . '"';
                    ?>></label>
                </fieldset>
            <?php endforeach; ?>
            <button class="btn" type="submit">Preview with the owner</button>
        </form>

        <?php if ($reviewPolicy->answerError !== null): ?>
            <p class="note" data-review-policy-refused><span class="pill pill--attention">refused</span> <?= TemplateRenderer::escape($reviewPolicy->answerError) ?></p>
        <?php endif; ?>
        <?php foreach ($reviewPolicy->prerequisites as $prerequisite): ?>
            <p class="note" data-review-policy-prerequisite><span class="pill pill--attention">prerequisite</span> <?= TemplateRenderer::escape($prerequisite) ?></p>
        <?php endforeach; ?>
        <?php if ($reviewPolicy->proposed !== []): ?>
            <div data-review-policy-proposed>
                <h3>Proposed</h3>
                <dl class="decision-facts"><?php $renderFacts($reviewPolicy->proposed); ?></dl>
            </div>
        <?php endif; ?>
        <?php foreach ($reviewPolicy->changes as $change): ?>
            <div data-review-policy-change>
                <p class="small"><strong>Answers:</strong> <?php foreach ($change['ids'] as $id): ?><code class="decision-facts__chip"><?= TemplateRenderer::escape($id) ?></code><?php endforeach; ?></p>
                <?php if ($change['instruction'] !== ''): ?><p class="note"><?= TemplateRenderer::escape($change['instruction']) ?></p><?php endif; ?>
                <pre><code><?= TemplateRenderer::escape($change['fragment']) ?></code></pre>
                <?php if ($change['takes_effect'] !== ''): ?><p class="small muted"><?= TemplateRenderer::escape($change['takes_effect']) ?></p><?php endif; ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</section>
<?php endif; ?>

<?php
$canSyncGit = false;
foreach ($hosts as $entry) {
    foreach ($entry['legal'] ?? [] as $operation) {
        if ($operation === RepositorySetupOperation::SYNC_GIT_INTEGRATION) {
            $canSyncGit = true;
        }
    }
}
?>
<?php if ($canSyncGit): ?>
<p class="eyebrow">Repository Git integration</p>
<section class="panel panel--accent">
    <h2>Declared local Git integration</h2>
    <p class="muted">Applies only repository-declared hooks/commit-template integration through the owner API.</p>
    <form method="post" action="/setup/sync-git">
        <input type="hidden" name="_csrf" value="<?= TemplateRenderer::escape($csrf) ?>">
        <button class="btn" type="submit">Sync Git integration</button>
    </form>
</section>
<?php endif; ?>
<?php require __DIR__ . '/../layout/footer.php'; ?>
