<?php
use voku\AgentUi\Feature\PromptWorkbench\PromptWorkbenchViewModel;
use voku\AgentUi\View\Presentation;
use voku\AgentUi\View\TemplateRenderer;

$t ??= TemplateRenderer::english();
$plain ??= TemplateRenderer::englishPlainText();
$stateLabel ??= TemplateRenderer::englishStateLabel();

/*
 * The generated prompt, or why none was generated.
 *
 * Rendered inside the full page and, on its own, as the fragment the live
 * preview swaps in. Both come from the same owner calls, so a preview is the
 * exact bytes Generate would produce, never an approximation built in the
 * browser.
 */

/** @var array{workbench: PromptWorkbenchViewModel} $model */
$workbench ??= $model['workbench'];
// An owner token shows as a translated label only where the catalog has one, so an English page keeps the token.
$ownerState = static fn (string $token): string => $stateLabel($token) === TemplateRenderer::englishStateLabel()($token) ? $token : $stateLabel($token);
?>
<?php if ($workbench->errors !== []): ?>
<section class="panel panel--attention" aria-labelledby="prompt-errors">
    <h2 id="prompt-errors"><?= $t('Prompt not generated') ?></h2>
    <ul class="workbench__errors">
        <?php foreach ($workbench->errors as $error): ?><li><?= TemplateRenderer::escape($error->translated($plain)) ?></li><?php endforeach; ?>
    </ul>
</section>
<?php endif; ?>

<?php if ($workbench->composition !== null): ?>
<?php $composition = $workbench->composition; $workflow = $composition->workflow; ?>
<section class="panel panel--accent" aria-labelledby="generated-prompt">
    <div class="action__head">
        <h2 id="generated-prompt" style="margin:0"><?= $t('Generated prompt') ?></h2>
        <span class="pill pill--<?= TemplateRenderer::escape(Presentation::tone($workflow->state ?? 'start')) ?>"><?= TemplateRenderer::escape($stateLabel($workflow->state ?? 'start')) ?></span>
        <?php if ($workflow->nextActionKind !== null): ?><span class="pill pill--<?= TemplateRenderer::escape(Presentation::tone($workflow->nextActionKind)) ?>"><?= TemplateRenderer::escape($stateLabel($workflow->nextActionKind)) ?></span><?php endif; ?>
    </div>
    <div class="codeblock">
        <pre id="workbench-prompt" class="workbench__prompt"><?= TemplateRenderer::escape($composition->prompt) ?></pre>
        <button type="button" class="copy" hidden data-copy-target="workbench-prompt"><?= $t('Copy prompt') ?></button>
    </div>

    <h2 style="margin-top:18px"><?= $t('Provenance') ?></h2>
    <dl class="facts">
        <div><dt><?= $t('Prompt bytes') ?></dt><dd class="mono">sha256:<?= TemplateRenderer::escape($composition->promptDigest) ?></dd></div>
        <div><dt><?= $t('Composition') ?></dt><dd class="mono">sha256:<?= TemplateRenderer::escape($composition->compositionDigest) ?></dd></div>
        <div><dt><?= $t('Workflow envelope') ?></dt><dd class="mono">sha256:<?= TemplateRenderer::escape($workflow->digest) ?></dd></div>
        <div><dt><?= $t('Recipe') ?></dt><dd><?= TemplateRenderer::escape($composition->recipe->id) ?></dd></div>
        <div><dt><?= $t('Recipe template') ?></dt><dd class="mono">sha256:<?= TemplateRenderer::escape($composition->recipe->templateSha256) ?></dd></div>
        <div><dt><?= $t('Run') ?></dt><dd><?= $workflow->runId === null ? $t('not yet created') : TemplateRenderer::escape($workflow->runId) ?></dd></div>
        <div><dt><?= $t('Contract revision') ?></dt><dd><?= $workflow->contractRevision === null ? $t('not available') : $workflow->contractRevision ?></dd></div>
        <div><dt><?= $t('Recall compilation') ?></dt><dd><?= $workflow->recallCompilationId === null ? $t('not available') : TemplateRenderer::escape($workflow->recallCompilationId) ?></dd></div>
        <div><dt><?= $t('Recall bundle') ?></dt><dd class="mono"><?= $workflow->recallBundleSha256 === null ? $t('not available') : TemplateRenderer::escape($workflow->recallBundleSha256) ?></dd></div>
        <div><dt><?= $t('Mutation authority') ?></dt><dd><?= $workflow->mutationAllowed ? $t('allowed by current owner state') : $t('not granted by current owner state') ?></dd></div>
        <?php if ($composition->context !== null): ?><div><dt><?= $t('Context projection') ?></dt><dd><?= TemplateRenderer::escape($ownerState($composition->context->status)) ?></dd></div><?php endif; ?>
    </dl>
    <?php if ($workflow->nextAction !== null): ?>
        <h2 style="margin-top:18px"><?= $t('Canonical next action') ?></h2>
        <div class="codeblock"><pre id="workbench-next"><?= TemplateRenderer::escape($workflow->nextAction) ?></pre><button type="button" class="copy" hidden data-copy-target="workbench-next"><?= $t('Copy') ?></button><button type="button" class="terminal-insert" hidden data-terminal-insert-target="workbench-next" title="<?= $t('Paste into the local terminal without pressing Enter') ?>"><?= $t('Insert in terminal') ?></button></div>
        <?php $cmdRef = Presentation::commandReference($workflow->nextAction); ?>
        <?php if ($cmdRef !== null): ?>
            <p class="small note" style="margin-top:6px"><a href="/commands#<?= TemplateRenderer::escape($cmdRef) ?>"><?= $t('View command reference: <code>%s</code> →', $cmdRef) ?></a></p>
        <?php endif; ?>
    <?php endif; ?>
</section>
<?php endif; ?>
