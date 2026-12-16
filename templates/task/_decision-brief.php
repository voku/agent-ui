<?php

use voku\AgentUi\View\TemplateRenderer;

/** @var array{text: string, table: list<list<string>>, after: ?string} $blocks */
?>
<div class="decision-brief" lang="<?= TemplateRenderer::escape($decisionCard->language) ?>" data-decision-brief>
    <pre><?= TemplateRenderer::escape($blocks['text']) ?></pre>
    <?php if ($blocks['after'] !== null): ?>
        <table>
            <thead><tr><?php foreach ($blocks['table'][0] as $heading): ?><th scope="col"><?= TemplateRenderer::escape($heading) ?></th><?php endforeach; ?></tr></thead>
            <tbody><tr><?php foreach ($blocks['table'][1] as $cell): ?><td><?= TemplateRenderer::escape($cell) ?></td><?php endforeach; ?></tr></tbody>
        </table>
        <pre><?= TemplateRenderer::escape($blocks['after']) ?></pre>
    <?php endif; ?>
</div>
