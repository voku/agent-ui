<?php
/**
 * Renders one bounded, hash-verified source window.
 *
 * Included with a `$view` in scope. A window that agent-map refused to
 * materialize renders its refusal instead of its lines, because a stale or
 * unindexed file has no source this page is entitled to show.
 */

use voku\AgentUi\Integration\AgentMap\SourceView;
use voku\AgentUi\View\TemplateRenderer;
$t ??= TemplateRenderer::english();
$plain ??= TemplateRenderer::englishPlainText();
$stateLabel ??= TemplateRenderer::englishStateLabel();

/** @var SourceView $view */
?>
<?php if (!$view->isRendered()): ?>
    <p class="note source__note source__note--<?= TemplateRenderer::escape($view->status) ?>">
        <?php if ($view->status === 'stale'): ?>
            <strong><?= $t('Source not shown.') ?></strong>
            <?php if ($view->staleReason === 'missing'): ?>
                <?= $t('agent-map records <code>%s</code> as stale because the indexed file is gone.', $view->path) ?>

            <?php elseif ($view->staleReason === 'hash'): ?>
                <?= $t('agent-map records <code>%s</code> as stale because its contents changed since the map was built.', $view->path) ?>

            <?php else: ?>
                <?= $t('agent-map records <code>%s</code> as stale.', $view->path) ?>

            <?php endif; ?>
            <?= $t('Refresh with <code>vendor/bin/agent-map refresh --root=.</code>.') ?>

        <?php elseif ($view->status === 'not_indexed'): ?>
            <strong><?= $t('Not in the map.') ?></strong> <?= $t('<code>%s</code> is outside the indexed paths.', $view->path) ?>

        <?php elseif ($view->status === 'missing'): ?>
            <strong><?= $t('No map index.') ?></strong> <?= $t('Build one with <code>vendor/bin/agent-map build --root=.</code>.') ?>

        <?php else: ?>
            <strong><?= $t('Source unavailable.') ?></strong> <?= $t('agent-map could not materialize this window and does not record the file as stale:') ?>

            <span class="mono"><?= TemplateRenderer::escape($view->failure ?? $plain('no reason reported.')) ?></span>
        <?php endif; ?>
    </p>
<?php else: ?>
    <div class="source">
        <?php if ($view->hasMoreBefore): ?>
            <p class="source__edge"><?= $t('… %d earlier line(s) not shown', (int) ($view->lineStart - 1)) ?></p>
        <?php endif; ?>
        <ol class="source__lines" start="<?= (int) $view->lineStart ?>">
            <?php foreach ($view->lines as $line): ?>
                <li class="source__line<?= $line->focus ? ' source__line--focus' : '' ?>" value="<?= (int) $line->number ?>" id="L<?= (int) $line->number ?>"><code><?= TemplateRenderer::escape($line->text) ?></code></li>
            <?php endforeach; ?>
        </ol>
        <?php if ($view->hasMoreAfter): ?>
            <p class="source__edge"><?= $t('… more lines below') ?></p>
        <?php endif; ?>
    </div>
<?php endif; ?>
