<?php
use voku\AgentUi\View\TemplateRenderer;
$t ??= TemplateRenderer::english();
$plain ??= TemplateRenderer::englishPlainText();
$stateLabel ??= TemplateRenderer::englishStateLabel();
/** @var array{audit: \voku\AgentUi\Integration\AgentLoop\TaskAuditSnapshot} $model */
$audit = $model['audit'];
?>
<?php if ($audit->verificationEvidenceUnreadable): ?>
    <p class="pill pill--attention"><?= $t('Verify evidence unavailable or inconsistent.') ?></p>
<?php endif; ?>
<?php foreach ($audit->remoteVerification as $proof): ?>
<section class="panel" aria-label="<?= $t('Accepted remote verification') ?>">
    <p class="eyebrow"><?= $t('Accepted remote verification') ?> · <?= $proof['coverage'] === 'declared' ? $t('Observed CI steps') : $t('Human attestation') ?></p>
    <h2><code><?= TemplateRenderer::escape($proof['command']) ?></code></h2>
    <p><a rel="noreferrer" href="<?= TemplateRenderer::escape($proof['url']) ?>"><?= $t('Open GitHub Actions run ↗') ?></a></p>
    <details><summary><?= $t('Coverage and evidence') ?></summary>
    <dl>
        <?php foreach (array_diff_key($proof, array_flip(['command', 'url', 'coverage'])) as $key => $value): ?>
            <dt class="small faint"><?= TemplateRenderer::escape(ucfirst(str_replace('_', ' ', $key))) ?></dt>
            <dd style="overflow-wrap:anywhere"><?= TemplateRenderer::escape($value) ?></dd>
        <?php endforeach; ?>
    </dl>
    </details>
</section>
<?php endforeach; ?>
