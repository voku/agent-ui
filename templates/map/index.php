<?php
use voku\AgentUi\Integration\AgentMap\CodeSearchResult;
use voku\AgentUi\Integration\AgentMap\MapReadinessSnapshot;
use voku\AgentUi\Integration\AgentMap\SearchReadinessSnapshot;
use voku\AgentUi\View\Presentation;
use voku\AgentUi\View\TemplateRenderer;
$t ??= TemplateRenderer::english();
$plain ??= TemplateRenderer::englishPlainText();
$stateLabel ??= TemplateRenderer::englishStateLabel();

/** @var array{readiness: MapReadinessSnapshot, searchReadiness: SearchReadinessSnapshot, query: string, limit: int, withPreviews: bool, result: CodeSearchResult|null} $model */
$readiness = $model['readiness'];
$searchReadiness = $model['searchReadiness'];
$query = $model['query'];
$limit = $model['limit'];
$withPreviews = $model['withPreviews'];
$result = $model['result'];
// An owner token shows as a translated label only where the catalog has one, so an English page keeps the token.
$ownerState = static fn (string $token): string => $stateLabel($token) === TemplateRenderer::englishStateLabel()($token) ? $token : $stateLabel($token);

$title = $plain('Code Search') . ' · agent-ui';
$nav = 'map';
$projectLabel = null;
require __DIR__ . '/../layout/header.php';
?>
<div class="page-head">
    <h1><?= $t('Code Search &amp; Architecture') ?></h1>
    <p class="lede"><?= $t('Search the PHP you actually have: agent-map ranks real code chunks, the map explains why each hit is here, and every result opens into verified source, callers, impact and a bounded edit context.') ?></p>
    <p style="margin:12px 0 0;display:flex;gap:8px;flex-wrap:wrap">
        <a class="btn btn--primary" href="/map/graph"><?= $t('Explore architecture graph') ?></a>
    </p>
</div>

<p class="eyebrow"><?= $t('Search Code') ?></p>
<section class="panel">
    <form class="form" method="get" action="/map">
        <div class="form__row">
            <label class="field field--wide">
                <span><?= $t('Query') ?></span>
                <input required name="q" value="<?= TemplateRenderer::escape($query) ?>" placeholder="<?= $t('A symbol (Router::match), a phrase from an error message, or what the code does') ?>">
            </label>
            <label class="field">
                <span><?= $t('Results') ?></span>
                <input name="limit" inputmode="numeric" value="<?= (int) $limit ?>" size="4">
            </label>
            <button class="btn btn--primary" type="submit"><?= $t('Search') ?></button>
            <?php if ($query !== ''): ?>
                <a class="btn" href="/map"><?= $t('Clear') ?></a>
            <?php endif; ?>
        </div>
        <?php /* The hidden 0 is submitted first so an unchecked box means "off"
                 rather than "absent"; PHP keeps the last value, so a checked box
                 still wins. No JavaScript is involved either way. */ ?>
        <input type="hidden" name="preview" value="0">
        <label class="check">
            <input type="checkbox" name="preview" value="1"<?= $withPreviews ? ' checked' : '' ?>>
            <span><?= $t('Show source preview for each hit') ?></span>
        </label>
    </form>
    <p class="note" style="margin-top:10px">
        <?= $t('agent-map owns the ranking. The structural channel identifies symbols you name, the lexical channel finds phrases inside code,
        and each hit lists the channel ranks it earned.') ?>

    </p>
</section>

<?php if ($result !== null): ?>
    <p class="eyebrow" style="margin-top:24px"><?= $t('Result Provenance') ?></p>
    <section class="panel <?= $result->failure !== null ? 'panel--danger' : ($result->degraded ? 'panel--attention' : 'panel--accent') ?>">
        <div class="action__head">
            <div>
                <span class="pill pill--<?= $result->degraded ? 'attention' : 'ok' ?>"><?= TemplateRenderer::escape($result->effectiveMode) ?></span>
                <strong style="margin-left:8px"><?= $t('%d hit(s)', count($result->hits)) ?></strong>
            </div>
            <span class="small faint">
                <?= $result->isOwnerReported()
                    ? $t('channel mode reported by agent-map')
                    : $t('composed by agent-ui; only the map snapshot below is owner-derived') ?>
            </span>
        </div>
        <?php if ($result->isOwnerReported()): ?>
            <dl class="kv" style="margin-top:12px">
                <dt><?= $t('Search mode') ?></dt><dd><span class="mono"><?= TemplateRenderer::escape($result->mode) ?></span></dd>
                <?php if ($result->degradedReason !== null): ?>
                    <dt><?= $t('Degraded') ?></dt><dd><span class="mono"><?= TemplateRenderer::escape($result->degradedReason) ?></span></dd>
                <?php endif; ?>
                <?php if ($result->structuralTerms !== []): ?>
                    <dt><?= $t('Structural terms') ?></dt><dd><span class="mono small"><?= TemplateRenderer::escape(implode(', ', $result->structuralTerms)) ?></span></dd>
                <?php endif; ?>
                <?php if ($result->mapSnapshot !== null): ?>
                    <dt><?= $t('Map snapshot') ?></dt><dd><span class="mono small"><?= TemplateRenderer::escape(substr($result->mapSnapshot, 0, 24)) ?>…</span></dd>
                <?php endif; ?>
                <?php if ($result->searchIndexSnapshot !== null): ?>
                    <dt><?= $t('Search index snapshot') ?></dt>
                    <dd>
                        <span class="mono small"><?= TemplateRenderer::escape(substr($result->searchIndexSnapshot, 0, 24)) ?>…</span>
                        <?php if (!$result->snapshotsAgree()): ?>
                            <span class="pill pill--attention" style="margin-left:6px"><?= $t('behind the map') ?></span>
                        <?php endif; ?>
                    </dd>
                <?php endif; ?>
            </dl>
        <?php else: ?>
            <dl class="kv" style="margin-top:12px">
                <dt><?= $t('Answered by') ?></dt><dd><?= $t('agent-ui fallback over <span class="mono">AgentMapIndex::query()</span>') ?></dd>
                <dt><?= $t('Fallback mode <span class="faint">(agent-ui label)</span>') ?></dt><dd><span class="mono"><?= TemplateRenderer::escape($result->mode) ?></span></dd>
                <?php if ($result->degradedReason !== null): ?>
                    <dt><?= $t('Reason <span class="faint">(agent-ui label)</span>') ?></dt><dd><span class="mono"><?= TemplateRenderer::escape($result->degradedReason) ?></span></dd>
                <?php endif; ?>
                <?php if ($result->mapSnapshot !== null): ?>
                    <dt><?= $t('Map snapshot <span class="faint">(agent-map)</span>') ?></dt><dd><span class="mono small"><?= TemplateRenderer::escape(substr($result->mapSnapshot, 0, 24)) ?>…</span></dd>
                <?php endif; ?>
                <dt><?= $t('Channel ranks') ?></dt><dd class="faint"><?= $t('none — the map query returns matches in index order, which is not a ranking') ?></dd>
                <dt><?= $t('Search index snapshot') ?></dt><dd class="faint"><?= $t('none — no derived index answered') ?></dd>
            </dl>
        <?php endif; ?>
        <?php if ($result->failure !== null): ?>
            <p class="note" style="margin-top:12px;color:var(--blocked)"><?= TemplateRenderer::escape($result->failure) ?></p>
        <?php elseif (!$result->isOwnerReported() && $result->hits !== []): ?>
            <p class="note" style="margin-top:12px">
                <?= $t('agent-map\'s derived chunk index did not answer, so these are symbol matches from the canonical map query, listed in index order.
                There is no channel ranking, no structural-term analysis and no search-index snapshot to report, because none was produced.') ?>

                <?php if ($searchReadiness->recoveryCommand !== null): ?>
                    <?= $t('Build or refresh the chunk index to search inside method bodies and comments, and to get agent-map\'s own ranked provenance:') ?>

                    <code>vendor/bin/<?= TemplateRenderer::escape($searchReadiness->recoveryCommand) ?></code>
                <?php endif; ?>
            </p>
        <?php elseif ($result->degradedReason === 'semantic_channel_unavailable'): ?>
            <p class="note" style="margin-top:12px">
                <?= $t('Structural and lexical channels answered. The semantic channel is reported unavailable by agent-map rather than silently substituted.') ?>

            </p>
        <?php endif; ?>
    </section>

    <p class="eyebrow" style="margin-top:24px"><?= $t('Results for “%s”', $result->query) ?></p>
    <?php if ($result->isEmpty()): ?>
        <section class="panel">
            <p class="empty"><?= $t('No code matched “%s”.', $result->query) ?></p>
            <p class="note"><?= $t('Try a symbol name, a literal phrase from the code, or a shorter term. A miss here is a miss in the indexed map, not proof the code does not exist.') ?></p>
        </section>
    <?php else: ?>
        <div class="stack">
            <?php foreach ($result->hits as $hitIndex => $hit): ?>
                <article class="panel">
                    <div class="action__head">
                        <div>
                            <span class="pill pill--<?= TemplateRenderer::escape(Presentation::tone($hit->kind)) ?>"><?= TemplateRenderer::escape($hit->kind) ?></span>
                            <strong style="margin-left:8px"><a href="/map/symbol?id=<?= rawurlencode($hit->symbolId) ?>"><?= TemplateRenderer::escape($hit->symbolName) ?></a></strong>
                        </div>
                        <span class="small faint">
                            <a href="/map/source?path=<?= rawurlencode($hit->file) ?>&amp;line=<?= (int) $hit->lineStart ?>"><?= TemplateRenderer::escape($hit->file) ?>:<?= (int) $hit->lineStart ?>-<?= (int) $hit->lineEnd ?></a>
                        </span>
                    </div>

                    <?php if ($hit->signature !== ''): ?>
                        <p class="small mono" style="margin:8px 0 4px;color:var(--ink-soft)"><?= TemplateRenderer::escape($hit->signature) ?></p>
                    <?php endif; ?>

                    <?php if ($hit->preview !== null): ?>
                        <?php
                        $view = $hit->preview;
                        require __DIR__ . '/_source-lines.php';
                        ?>
                    <?php endif; ?>

                    <div class="hit__meta">
                        <div class="small faint">
                            <?php if ($result->isOwnerReported()): ?>
                                <?php if ($hit->score > 0.0): ?><span class="mono"><?= $t('score %s', number_format($hit->score, 6)) ?></span> · <?php endif; ?>
                                <span><?= $t('%d line(s)', (int) $hit->lineCount()) ?></span>
                                <?php foreach ($hit->reasons as $reason): ?>
                                    · <span class="mono"><?= TemplateRenderer::escape($reason) ?></span>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <span><?= $t('map query match #%d (index order, unranked)', (int) ($hitIndex + 1)) ?></span>
                                · <span><?= $t('%d line(s)', (int) $hit->lineCount()) ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="hit__actions">
                            <a class="btn" href="/map/source?path=<?= rawurlencode($hit->file) ?>&amp;line=<?= (int) $hit->lineStart ?>"><?= $t('Source') ?></a>
                            <a class="btn" href="/map/symbol?id=<?= rawurlencode($hit->symbolId) ?>"><?= $t('Symbol') ?></a>
                            <a class="btn" href="/map/impact?target=<?= rawurlencode($hit->symbolId) ?>"><?= $t('Impact') ?></a>
                            <?php if (str_starts_with($hit->symbolId, 'method:')): ?>
                                <a class="btn" href="/map/context?target=<?= rawurlencode(substr($hit->symbolId, 7)) ?>"><?= $t('Edit Context') ?></a>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
<?php endif; ?>

<p class="eyebrow" style="margin-top:24px"><?= $t('Map Readiness') ?></p>
<section class="panel <?= $readiness->isReady() ? 'panel--accent' : ($readiness->status === 'stale' ? 'panel--attention' : 'panel--danger') ?>">
    <div class="action__head">
        <div>
            <span class="pill pill--<?= $readiness->isReady() ? 'ok' : ($readiness->status === 'stale' ? 'attention' : 'blocked') ?>">
                <?= TemplateRenderer::escape($ownerState($readiness->status)) ?>
            </span>
            <strong style="margin-left:8px"><?= TemplateRenderer::escape($readiness->backend) ?></strong>
        </div>
        <span class="small faint"><?= $t('Format:') ?> <span class="mono"><?= TemplateRenderer::escape($readiness->format) ?></span></span>
    </div>

    <dl class="kv" style="margin-top:12px">
        <dt><?= $t('Indexed files') ?></dt><dd><?= (int) $readiness->fileCount ?></dd>
        <dt><?= $t('Total symbols') ?></dt><dd><?= $t('%d (%d classes/traits, %d methods, %d functions)', (int) $readiness->symbolCount, (int) $readiness->classCount, (int) $readiness->methodCount, (int) $readiness->functionCount) ?></dd>
        <dt><?= $t('Call relations') ?></dt><dd><?= (int) $readiness->relationCount ?></dd>
        <dt><?= $t('Diagnostics') ?></dt><dd><?= (int) $readiness->diagnosticCount ?></dd>
        <?php if ($readiness->readPath !== null): ?>
            <dt><?= $t('Index read') ?></dt><dd><code><?= TemplateRenderer::escape($readiness->readPath) ?></code></dd>
        <?php else: ?>
            <dt><?= $t('Index read') ?></dt><dd class="faint"><?= $t('none — no index file at <code>%s</code> could be read', $readiness->path) ?></dd>
        <?php endif; ?>
        <?php if ($readiness->snapshot !== null): ?>
            <dt><?= $t('Fingerprint') ?></dt><dd><span class="mono small"><?= TemplateRenderer::escape(substr($readiness->snapshot, 0, 16)) ?>…</span></dd>
        <?php endif; ?>
    </dl>

    <?php if ($readiness->status === 'missing'): ?>
        <p class="note" style="margin-top:12px"><?= $t('No map index found. Generate one with:') ?>

            <code>vendor/bin/agent-map build --root=. --paths=src,tests</code>.
        </p>
    <?php elseif ($readiness->status === 'stale'): ?>
        <p class="note" style="margin-top:12px"><?= $t('The map has %d stale or changed file(s). Refresh with:', count($readiness->staleEntries)) ?>

            <code>vendor/bin/agent-map refresh --root=. --index=<?= TemplateRenderer::escape($readiness->path) ?></code>.
        </p>
    <?php elseif ($readiness->failure !== null): ?>
        <p class="note" style="margin-top:12px;color:var(--blocked)"><?= $t('Map failure: %s', $readiness->failure) ?></p>
    <?php endif; ?>

    <?php if ($readiness->hasUnreadIndexes()): ?>
        <p class="note" style="margin-top:12px"><?= count($readiness->unreadIndexes) === 1
            ? $t('This repository carries %d other agent-map
            index that this page did not read:', count($readiness->unreadIndexes))
            : $t('This repository carries %d other agent-map
            indexes that this page did not read:', count($readiness->unreadIndexes)) ?>

            <?php foreach ($readiness->unreadIndexes as $unread): ?>
                <code><?= TemplateRenderer::escape($unread) ?></code>
            <?php endforeach; ?>
            <?= $t('Building or refreshing one of those will not change anything above. Every number on this page comes from the
            index named under <em>Index read</em>.') ?>

        </p>
    <?php endif; ?>
</section>

<p class="eyebrow" style="margin-top:24px"><?= $t('Search Index Readiness') ?></p>
<section class="panel <?= $searchReadiness->isReady() ? 'panel--accent' : ($searchReadiness->isUsable() ? 'panel--attention' : '') ?>">
    <div class="action__head">
        <div>
            <span class="pill pill--<?= TemplateRenderer::escape(Presentation::tone($searchReadiness->status)) ?>"><?= TemplateRenderer::escape($ownerState($searchReadiness->status)) ?></span>
            <strong style="margin-left:8px"><?= $t('derived chunk index') ?></strong>
        </div>
        <span class="small faint">FTS5: <span class="mono"><?= $searchReadiness->fts5Supported ? $t('available') : $t('unavailable') ?></span></span>
    </div>
    <dl class="kv" style="margin-top:12px">
        <dt><?= $t('Indexed chunks') ?></dt><dd><?= (int) $searchReadiness->chunkCount ?></dd>
        <dt><?= $t('Stored vectors') ?></dt><dd><?= (int) $searchReadiness->vectorCount ?></dd>
        <dt><?= $t('Database') ?></dt><dd><code><?= TemplateRenderer::escape($searchReadiness->databasePath) ?></code></dd>
        <?php if ($searchReadiness->indexSnapshot !== null): ?>
            <dt><?= $t('Index snapshot') ?></dt>
            <dd>
                <span class="mono small"><?= TemplateRenderer::escape(substr($searchReadiness->indexSnapshot, 0, 24)) ?>…</span>
                <?php if (!$searchReadiness->snapshotsAgree()): ?><span class="pill pill--attention" style="margin-left:6px"><?= $t('behind the map') ?></span><?php endif; ?>
            </dd>
        <?php endif; ?>
    </dl>
    <?php if (in_array($searchReadiness->status, ['missing', 'stale'], true) && $searchReadiness->recoveryCommand !== null): ?>
        <p class="note" style="margin-top:12px">
            <?= $searchReadiness->status === 'missing'
                ? $t('Build the chunk index to search inside method bodies, comments and error strings. Until then, search falls back to the structural symbol query.')
                : $t('The chunk index is behind the map.') ?>
            <?= $t('agent-map\'s recovery:') ?> <code>vendor/bin/<?= TemplateRenderer::escape($searchReadiness->recoveryCommand) ?></code>
        </p>
    <?php elseif ($searchReadiness->integrityFailures !== []): ?>
        <p class="note" style="margin-top:12px;color:var(--blocked)">
            <?= $t('agent-map reports %d integrity failure(s).', count($searchReadiness->integrityFailures)) ?>

            <?php if ($searchReadiness->recoveryCommand !== null): ?><?= $t('agent-map\'s recovery:') ?> <code>vendor/bin/<?= TemplateRenderer::escape($searchReadiness->recoveryCommand) ?></code><?php endif; ?>
        </p>
    <?php elseif ($searchReadiness->failure !== null): ?>
        <p class="note" style="margin-top:12px;color:var(--blocked)">
            <?= TemplateRenderer::escape($searchReadiness->failure) ?>
            <?php if ($searchReadiness->recoveryCommand !== null): ?><?= $t('agent-map\'s recovery:') ?> <code>vendor/bin/<?= TemplateRenderer::escape($searchReadiness->recoveryCommand) ?></code><?php endif; ?>
        </p>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/../layout/footer.php'; ?>
