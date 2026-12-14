<?php
use voku\AgentUi\View\ClientScript;
use voku\AgentUi\View\TemplateRenderer;

$t ??= TemplateRenderer::english();
?>
</main>
<div class="wrap" style="padding-top:0">
    <p class="footer">
        <?= $t('agent-ui presents and invokes owner capabilities. It owns no workflow, setup, context,
        board, execution, approval, verification, review or Learning truth — every fact on these
        pages is rendered from the package that owns it.') ?>

    </p>
</div>
<?php $clientTexts = isset($plain) ? ClientScript::translationsJson($plain) : ''; ?>
<?php if ($clientTexts !== ''): ?>
<script type="application/json" id="agent-ui-texts"><?= $clientTexts ?></script>
<?php endif; ?>
<script><?= ClientScript::code() ?></script>
</body>
</html>
