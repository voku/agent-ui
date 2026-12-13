<?php
use voku\AgentUi\View\TemplateRenderer;
/** @var array{audit: \voku\AgentUi\Integration\AgentLoop\TaskAuditSnapshot} $model */
$audit = $model['audit'];
?>
<?php if ($audit->verificationEvidenceUnreadable): ?>
    <p class="pill pill--attention">Verify evidence unavailable or inconsistent.</p>
<?php endif; ?>
<?php foreach ($audit->remoteVerification as $proof): ?>
<section class="panel" aria-label="Accepted remote verification">
    <p class="eyebrow">Accepted remote verification · <?= $proof['coverage'] === 'declared' ? 'Observed CI steps' : 'Human attestation' ?></p>
    <h2><code><?= TemplateRenderer::escape($proof['command']) ?></code></h2>
    <p><a rel="noreferrer" href="<?= TemplateRenderer::escape($proof['url']) ?>">Open GitHub Actions run ↗</a></p>
    <details><summary>Coverage and evidence</summary>
    <dl>
        <?php foreach (array_diff_key($proof, array_flip(['command', 'url', 'coverage'])) as $key => $value): ?>
            <dt class="small faint"><?= TemplateRenderer::escape(ucfirst(str_replace('_', ' ', $key))) ?></dt>
            <dd style="overflow-wrap:anywhere"><?= TemplateRenderer::escape($value) ?></dd>
        <?php endforeach; ?>
    </dl>
    </details>
</section>
<?php endforeach; ?>
