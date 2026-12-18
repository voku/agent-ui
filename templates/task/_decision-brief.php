<?php

use voku\AgentUi\Integration\AgentLoop\DecisionBriefSnapshot;
use voku\AgentUi\Integration\AgentLoop\DecisionCardSnapshot;
use voku\AgentUi\View\TemplateRenderer;

/**
 * agent-loop's decision brief, drawn from its typed sections in the owner's order. Every label and value is the
 * owner's text; agent-ui adds the markup and the two headings of the proof table.
 *
 * @var DecisionBriefSnapshot                   $brief
 * @var DecisionCardSnapshot                    $decisionCard
 * @var \Closure(string, string|int...): string $t
 */
$briefValue = static fn (string $text, bool $literal): string => $literal
    ? '<code>' . TemplateRenderer::escape($text) . '</code>'
    : TemplateRenderer::escape($text);
?>
<div class="decision-brief" lang="<?= TemplateRenderer::escape($decisionCard->language) ?>" data-decision-brief>
    <?php foreach ($brief->sections as $section): ?>
        <section class="decision-brief__section">
            <?php foreach ($section as $entry): ?>
                <?php if ($entry['kind'] === 'proof'): ?>
                    <table>
                        <thead><tr><th scope="col"><?= $t('Validation') ?></th><th scope="col"><?= $t('Review') ?></th></tr></thead>
                        <tbody><tr><td><?= TemplateRenderer::escape($entry['values'][0]) ?></td><td><?= TemplateRenderer::escape($entry['values'][1]) ?></td></tr></tbody>
                    </table>
                <?php elseif ($entry['label'] === null): ?>
                    <p><?= $briefValue($entry['values'][0], $entry['literal']) ?></p>
                <?php elseif (count($entry['values']) === 1): ?>
                    <p><strong><?= TemplateRenderer::escape($entry['label']) ?>:</strong> <?= $briefValue($entry['values'][0], $entry['literal']) ?></p>
                <?php else: ?>
                    <p><strong><?= TemplateRenderer::escape($entry['label']) ?> (<?= count($entry['values']) ?>):</strong></p>
                    <ul>
                        <?php foreach ($entry['values'] as $entryValue): ?>
                            <li><?= $briefValue($entryValue, $entry['literal']) ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            <?php endforeach; ?>
        </section>
    <?php endforeach; ?>
</div>
