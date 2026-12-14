<?php

use voku\AgentUi\Integration\AgentMap\MapGraphNode;
use voku\AgentUi\Integration\AgentMap\MapGraphSnapshot;
use voku\AgentUi\Integration\AgentMap\MapReadinessSnapshot;
use voku\AgentUi\View\TemplateRenderer;
$t ??= TemplateRenderer::english();
$plain ??= TemplateRenderer::englishPlainText();
$stateLabel ??= TemplateRenderer::englishStateLabel();

/** @var array{readiness: MapReadinessSnapshot, graph: MapGraphSnapshot|null} $model */
$readiness = $model['readiness'];
$graph = $model['graph'];
// agent-ui's own title for the projection's scope; agent-map's region label stays as the owner wrote it.
$graphTitle = static fn (MapGraphSnapshot $snapshot): string => match ($snapshot->scope) {
    'architecture' => $plain('Architecture regions'),
    'files' => $plain('File coupling overview'),
    'region' => $plain('%s · file coupling', (string) $snapshot->regionLabel),
    default => $snapshot->title,
};

$title = $plain('Architecture Graph') . ' · agent-ui';
$nav = 'map';
$projectLabel = null;
require __DIR__ . '/../layout/header.php';

/** @var array<string, array{x: float, y: float}> $positions */
$positions = [];
/** @var array<string, MapGraphNode> $nodesById */
$nodesById = [];
if ($graph !== null) {
    foreach ($graph->nodes as $node) {
        $nodesById[$node->id] = $node;
    }

    $nodeCount = count($graph->nodes);
    $centerX = 500.0;
    $centerY = 350.0;
    $start = 0;

    if ($nodeCount === 1) {
        $positions[$graph->nodes[0]->id] = ['x' => $centerX, 'y' => $centerY];
        $start = 1;
    } elseif ($nodeCount > 6) {
        $positions[$graph->nodes[0]->id] = ['x' => $centerX, 'y' => $centerY];
        $start = 1;
    }

    $remaining = $nodeCount - $start;
    for ($offset = 0; $offset < $remaining; ++$offset) {
        $node = $graph->nodes[$start + $offset];
        $outer = $offset >= 10;
        $ringIndex = $outer ? $offset - 10 : $offset;
        $ringCount = $outer ? max(1, $remaining - 10) : min(10, $remaining);
        $radius = $outer ? 310.0 : 220.0;
        $angle = (-pi() / 2.0) + (2.0 * pi() * $ringIndex / $ringCount);
        $positions[$node->id] = [
            'x' => $centerX + cos($angle) * $radius,
            'y' => $centerY + sin($angle) * $radius,
        ];
    }
}

/**
 * Adjacency for the exact nodes and edges this page already renders.
 *
 * Neighbourhood focus is a view over that same evidence, so the set is
 * derived once here rather than re-derived in the browser.
 *
 * @var array<string, list<string>> $neighbourIds
 */
$neighbourIds = [];
if ($graph !== null) {
    foreach ($graph->edges as $edge) {
        if (!isset($nodesById[$edge->sourceId], $nodesById[$edge->targetId])) {
            continue;
        }
        $neighbourIds[$edge->sourceId][] = $edge->targetId;
        $neighbourIds[$edge->targetId][] = $edge->sourceId;
    }
    foreach ($neighbourIds as $nodeId => $ids) {
        $neighbourIds[$nodeId] = array_values(array_unique($ids));
    }
}

/**
 * One target rule per node, resolved once.
 *
 * The drawing and the detail panel must lead to the same place, and two copies
 * of the same rule are two things that can drift apart.
 *
 * @var array<string, array{href: string, label: string}> $nodeTargets
 */
$nodeTargets = [];
foreach ($graph?->nodes ?? [] as $node) {
    $isRegion = $graph?->scope === 'architecture' && $node->regionId !== null;
    $nodeTargets[$node->id] = $isRegion
        ? ['href' => '/map/graph?region=' . rawurlencode((string) $node->regionId), 'label' => $plain('Drill into region')]
        : ['href' => '/map?q=' . rawurlencode($node->file ?? $node->label), 'label' => $plain('Search the code map')];
}
?>

<p class="crumbs"><a href="/map"><?= $t('Code Map') ?></a><span>/</span><a href="/map/graph"><?= $t('Graph') ?></a><?php if ($graph?->regionLabel !== null): ?><span>/</span><?= TemplateRenderer::escape($graph->regionLabel) ?><?php endif; ?></p>

<div class="page-head">
    <h1><?= TemplateRenderer::escape($graph === null ? $plain('Architecture Graph') : $graphTitle($graph)) ?></h1>
    <p class="lede"><?= $t('Human-readable architecture and file coupling projected from agent-map. The UI presents owner-derived regions, weights and signals; it does not invent a second architecture model.') ?></p>
</div>

<?php if ($readiness->status === 'stale'): ?>
    <section class="panel panel--attention">
        <strong><?= $t('Map is stale.') ?></strong>
        <p class="note"><?= $t('This graph reflects the indexed snapshot, not necessarily the current working tree. Refresh agent-map before treating it as current evidence.') ?></p>
    </section>
<?php endif; ?>

<?php if ($graph === null): ?>
    <section class="panel <?= $readiness->status === 'missing' ? '' : 'panel--danger' ?>">
        <h2><?= $t('No usable code map') ?></h2>
        <?php if ($readiness->status === 'missing'): ?>
            <p class="muted"><?= $t('Build the project map first with <code>vendor/bin/agent-map build --root=.</code>') ?></p>
        <?php else: ?>
            <p class="muted"><?= $t('agent-map could not provide a graph projection from the current map.') ?></p>
            <?php if ($readiness->failure !== null): ?><p class="note"><?= TemplateRenderer::escape($readiness->failure) ?></p><?php endif; ?>
        <?php endif; ?>
    </section>
<?php else: ?>
    <?php if ($graph->breadcrumbs !== []): ?>
        <p class="crumbs" aria-label="<?= $t('Architecture region path') ?>">
            <a href="/map/graph"><?= $t('Architecture') ?></a>
            <?php foreach ($graph->breadcrumbs as $crumb): ?>
                <span>/</span><a href="/map/graph?region=<?= rawurlencode($crumb['id']) ?>"><?= TemplateRenderer::escape($crumb['label']) ?></a>
            <?php endforeach; ?>
        </p>
    <?php endif; ?>

    <?php if ($graph->availableRegions !== []): ?>
        <nav class="panel" style="display:flex;flex-wrap:wrap;align-items:center;gap:6px;padding:8px 12px;margin-bottom:16px" aria-label="<?= $t('Available architecture regions') ?>">
            <span class="small faint" style="font-weight:600;margin-right:4px"><?= $t('Regions:') ?></span>
            <a href="/map/graph" class="pill <?= $graph->scope === 'architecture' ? 'pill--accent' : 'pill--neutral' ?>" style="text-decoration:none"><?= $t('All regions (%d)', count($graph->availableRegions)) ?></a>
            <?php foreach ($graph->availableRegions as $regionItem): ?>
                <a href="/map/graph?region=<?= rawurlencode($regionItem['id']) ?>"
                   class="pill <?= ($graph->regionId === $regionItem['id']) ? 'pill--accent' : 'pill--neutral' ?>"
                   style="text-decoration:none"
                   title="<?= $t('%s (%d files)', $regionItem['label'], $regionItem['fileCount']) ?>">
                    <?= TemplateRenderer::escape($regionItem['label']) ?> <span class="faint">(<?= $regionItem['fileCount'] ?>)</span>
                </a>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>

    <section class="panel panel--accent">
        <div class="action__head">
            <strong><?= TemplateRenderer::escape($graph->scope === 'architecture' ? $plain('Architecture overview') : $plain('File coupling')) ?></strong>
            <span class="pill pill--neutral"><?= $t('%d / %d nodes', count($graph->nodes), $graph->totalNodeCount) ?></span>
            <span class="pill pill--neutral"><?= $t('%d / %d edges', count($graph->edges), $graph->totalEdgeCount) ?></span>
        </div>
        <dl class="kv" style="margin-top:12px">
            <dt><?= $t('Source') ?></dt><dd><?= $t('agent-map discovery projection') ?></dd>
            <dt><?= $t('Map digest') ?></dt><dd><span class="mono small"><?= TemplateRenderer::escape(substr($graph->mapDigest, 0, 20)) ?>…</span></dd>
            <dt><?= $t('Ranking') ?></dt><dd><?= $t('weighted degree for nodes, coupling weight for edges') ?></dd>
        </dl>
        <?php if ($graph->isTruncated()): ?>
            <p class="note"><?= $t('The visualization is intentionally bounded. It shows the strongest %d nodes and %d connecting edges instead of asking your browser to negotiate with the entire repository at once.', count($graph->nodes), count($graph->edges)) ?></p>
        <?php endif; ?>
    </section>

    <p class="eyebrow"><?= $t('Evidence boundaries') ?></p>
    <section class="panel" aria-label="<?= $t('Map evidence coverage') ?>">
        <p class="note"><?= $t('This view is a bounded coupling projection, not a runtime trace, dependency-completeness proof or security audit. An absent edge does not establish that two components are independent.') ?></p>
        <dl class="kv">
            <dt><?= $t('Analysis backend') ?></dt><dd><code><?= TemplateRenderer::escape($readiness->backend) ?></code></dd>
            <dt><?= $t('Indexed files') ?></dt><dd><?= $readiness->fileCount ?></dd>
            <dt><?= $t('Indexed source relations') ?></dt><dd><?= $readiness->relationCount ?></dd>
            <dt><?= $t('Index diagnostics') ?></dt><dd><?= $readiness->diagnosticCount ?></dd>
            <dt><?= $t('Displayed graph') ?></dt><dd><?= $t('%d / %d nodes; %d / %d edges', count($graph->nodes), $graph->totalNodeCount, count($graph->edges), $graph->totalEdgeCount) ?></dd>
        </dl>
        <?php if (str_contains($readiness->backend, 'structural-only')): ?>
            <p class="note"><?= $t('Structural-only analysis does not resolve semantic call targets. Missing calls are unavailable evidence, not proof that calls do not exist.') ?></p>
        <?php endif; ?>
        <?php if ($readiness->relationCount === 0): ?>
            <p class="note"><?= $t('The index reports zero source relations. Check the indexed scope and backend capabilities before treating an empty graph as meaningful.') ?></p>
        <?php elseif ($graph->edges === []): ?>
            <p class="note"><?= $t('The index contains source relations, but no coupling edges connect the displayed nodes. Region filtering, graph bounds or relation coverage can explain this result.') ?></p>
        <?php endif; ?>
        <?php if ($readiness->diagnosticCount > 0): ?>
            <p class="note"><?= $t('The index contains diagnostics. Review them before making completeness claims about the graph.') ?></p>
        <?php endif; ?>
    </section>

    <?php if ($graph->nodes !== []): ?>
        <p class="eyebrow"><?= $t('Start exploring') ?></p>
        <section class="panel" aria-label="<?= $t('Map orientation') ?>">
            <p class="note"><?= $t('These are the first %d nodes in agent-map\'s coupling ranking. This is a reading order, not an application execution flow.', min(3, count($graph->nodes))) ?></p>
            <ol class="stack">
                <?php foreach (array_slice($graph->nodes, 0, 3) as $node): ?>
                    <li>
                        <a href="<?= TemplateRenderer::escape($nodeTargets[$node->id]['href']) ?>"><?= TemplateRenderer::escape($node->label) ?></a>
                        <span class="small muted"><?= $node->kind === 'file' ? $t('File') : $t('Region') ?> · <?= $t('weighted degree %s', number_format($node->weight, 2, '.', '')) ?></span>
                    </li>
                <?php endforeach; ?>
            </ol>
        </section>
    <?php endif; ?>

    <p class="eyebrow"><?= $t('Graph') ?></p>
    <section class="panel graph-explorer" style="overflow-x:auto" data-graph-explorer>
        <?php if ($graph->nodes === []): ?>
            <p class="empty"><?= $t('No graph nodes are available for this scope.') ?></p>
        <?php else: ?>
            <div class="graph-explorer__bar" data-graph-toolbar hidden>
                <span class="small faint"><?= $t('View') ?></span>
                <button type="button" class="btn btn--small" data-graph-zoom="in" aria-label="<?= $t('Zoom in') ?>">+</button>
                <button type="button" class="btn btn--small" data-graph-zoom="out" aria-label="<?= $t('Zoom out') ?>">&minus;</button>
                <button type="button" class="btn btn--small" data-graph-zoom="fit"><?= $t('Fit') ?></button>
                <span class="small faint"><?= $t('Drag to pan, scroll to zoom, click a node to focus its neighbourhood.') ?></span>
                <button type="button" class="btn btn--small" data-graph-clear hidden><?= $t('Clear focus') ?></button>
            </div>
            <?php
            $maximumEdgeWeight = 0.0;
            foreach ($graph->edges as $edge) {
                $maximumEdgeWeight = max($maximumEdgeWeight, $edge->weight);
            }
            ?>
            <svg viewBox="0 0 1000 700"
                 data-graph-viewport
                 data-graph-base-view="0 0 1000 700"
                 aria-labelledby="map-graph-title map-graph-desc"
                 style="display:block;width:100%;min-width:760px;min-height:520px;background:var(--surface-alt);border:1px solid var(--rule);border-radius:var(--radius-sm)">
                <style>
                    .graph-edge { transition: stroke 0.15s ease, stroke-opacity 0.15s ease; }
                    .graph-node-link { cursor: pointer; text-decoration: none; }
                    .graph-node-link:hover rect { fill: var(--surface-alt); stroke: var(--accent); stroke-width: 2.5px; }
                    .graph-node-link:focus rect { stroke: var(--accent); stroke-width: 3px; }
                </style>
                <title id="map-graph-title"><?= TemplateRenderer::escape($graphTitle($graph)) ?></title>
                <desc id="map-graph-desc"><?= $t('A bounded agent-map coupling graph. Nodes are ordered by weighted degree and edges by coupling weight. The tables below contain the same information.') ?></desc>

                <?php foreach ($graph->edges as $edge): ?>
                    <?php
                    $source = $positions[$edge->sourceId] ?? null;
                    $target = $positions[$edge->targetId] ?? null;
                    if ($source === null || $target === null) {
                        continue;
                    }
                    $strokeWidth = $maximumEdgeWeight > 0.0
                        ? 1.0 + (5.0 * sqrt($edge->weight / $maximumEdgeWeight))
                        : 1.0;
                    $signalParts = [];
                    foreach ($edge->signals as $signal => $signalWeight) {
                        $signalParts[] = $signal . ' ' . number_format($signalWeight, 2, '.', '');
                    }
                    $sourceLabel = $nodesById[$edge->sourceId]->label ?? $edge->sourceId;
                    $targetLabel = $nodesById[$edge->targetId]->label ?? $edge->targetId;
                    ?>
                    <line
                        class="graph-edge"
                        data-source="<?= TemplateRenderer::escape($edge->sourceId) ?>"
                        data-target="<?= TemplateRenderer::escape($edge->targetId) ?>"
                        x1="<?= number_format($source['x'], 2, '.', '') ?>"
                        y1="<?= number_format($source['y'], 2, '.', '') ?>"
                        x2="<?= number_format($target['x'], 2, '.', '') ?>"
                        y2="<?= number_format($target['y'], 2, '.', '') ?>"
                        stroke="var(--ink-faint)"
                        stroke-opacity="0.38"
                        stroke-width="<?= number_format($strokeWidth, 2, '.', '') ?>"
                    ><title><?= TemplateRenderer::escape($sourceLabel . ' ↔ ' . $targetLabel . ' · ' . $plain('weight %s', number_format($edge->weight, 2, '.', '')) . ($signalParts !== [] ? ' · ' . implode(', ', $signalParts) : '')) ?></title></line>
                <?php endforeach; ?>

                <?php foreach ($graph->nodes as $node): ?>
                    <?php
                    $position = $positions[$node->id] ?? ['x' => 500.0, 'y' => 350.0];
                    $displayLabel = strlen($node->label) > 22 ? substr($node->label, 0, 21) . '…' : $node->label;
                    $subtitle = $node->kind === 'file'
                        ? $plain('weight %s', number_format($node->weight, 1, '.', ''))
                        : $plain('%d files', $node->fileCount) . ' · ' . number_format($node->weight, 1, '.', '');
                    $nodeTitle = $node->kind === 'file' && $node->file !== null
                        ? $node->file . ' · ' . $plain('weighted degree %s', number_format($node->weight, 2, '.', ''))
                        : $node->label . ' · ' . $plain('%d files', $node->fileCount) . ' · ' . $plain('external coupling %s', number_format($node->weight, 2, '.', ''));
                    // Node identities are owner strings — a file node's id is its
                    // repository path — so the neighbour set travels as JSON
                    // rather than as a delimiter a path could contain.
                    $neighbourJson = json_encode(
                        $neighbourIds[$node->id] ?? [],
                        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
                    );
                    ?>
                    <a href="<?= TemplateRenderer::escape($nodeTargets[$node->id]['href']) ?>"
                       class="graph-node-link"
                       data-node-id="<?= TemplateRenderer::escape($node->id) ?>"
                       data-neighbours="<?= TemplateRenderer::escape($neighbourJson) ?>">
                        <g class="graph-node">
                            <title><?= TemplateRenderer::escape($nodeTitle) ?></title>
                            <rect
                                x="<?= number_format($position['x'] - 78.0, 2, '.', '') ?>"
                                y="<?= number_format($position['y'] - 27.0, 2, '.', '') ?>"
                                width="156"
                                height="54"
                                rx="8"
                                fill="var(--surface)"
                                stroke="<?= $node->kind === 'file' ? 'var(--rule-strong)' : 'var(--accent)' ?>"
                                stroke-width="<?= $node->kind === 'file' ? '1.5' : '2' ?>"
                            />
                            <text x="<?= number_format($position['x'], 2, '.', '') ?>" y="<?= number_format($position['y'] - 3.0, 2, '.', '') ?>" text-anchor="middle" fill="var(--ink)" font-size="12" font-weight="600" font-family="var(--sans)"><?= TemplateRenderer::escape($displayLabel) ?></text>
                            <text x="<?= number_format($position['x'], 2, '.', '') ?>" y="<?= number_format($position['y'] + 14.0, 2, '.', '') ?>" text-anchor="middle" fill="var(--ink-faint)" font-size="10.5" font-family="var(--sans)"><?= TemplateRenderer::escape($subtitle) ?></text>
                        </g>
                    </a>
                <?php endforeach; ?>
            </svg>
            <p class="note"><?= $graph->scope === 'architecture' ? $t('Select a region to drill down into its strongest file couplings.') : $t('Select a file to search the code map for its symbols and context.') ?></p>

            <?php // Every panel below is rendered from the same snapshot the graph
                  // and the tables use. The enhancement script only reveals one of
                  // them; it never resolves a target of its own. ?>
            <?php foreach ($graph->nodes as $node): ?>
                <div class="panel panel--accent graph-detail"
                     id="graph-detail-<?= TemplateRenderer::escape($node->id) ?>"
                     data-graph-detail="<?= TemplateRenderer::escape($node->id) ?>"
                     role="group"
                     aria-label="<?= $t('%s detail', $node->label) ?>"
                     tabindex="-1"
                     hidden>
                    <div class="action__head">
                        <strong><?= TemplateRenderer::escape($node->label) ?></strong>
                        <span class="pill pill--neutral"><?= TemplateRenderer::escape($node->kind) ?></span>
                        <span class="pill pill--neutral"><?= $node->fileCount === 1 ? $t('%d file', $node->fileCount) : $t('%d files', $node->fileCount) ?></span>
                        <span class="pill pill--neutral"><?= $t('weighted degree %s', number_format($node->weight, 3, '.', '')) ?></span>
                    </div>
                    <?php if ($node->file !== null): ?>
                        <p class="mono small" style="margin-top:8px"><?= TemplateRenderer::escape($node->file) ?></p>
                    <?php endif; ?>
                    <div class="graph-detail__links">
                        <a class="btn btn--small" href="<?= TemplateRenderer::escape($nodeTargets[$node->id]['href']) ?>"><?= TemplateRenderer::escape($nodeTargets[$node->id]['label']) ?></a>
                        <?php if ($node->file !== null): ?>
                            <a class="btn btn--small" href="/map/source?path=<?= rawurlencode($node->file) ?>"><?= $t('Open source') ?></a>
                        <?php endif; ?>
                    </div>
                    <?php $neighbours = $neighbourIds[$node->id] ?? []; ?>
                    <?php if ($neighbours === []): ?>
                        <p class="note"><?= $t('No coupling edge in this bounded view connects this node.') ?></p>
                    <?php else: ?>
                        <p class="small faint" style="margin-top:12px"><?= count($neighbours) === 1 ? $t('Coupled with %d displayed node:', count($neighbours)) : $t('Coupled with %d displayed nodes:', count($neighbours)) ?></p>
                        <div class="graph-detail__neighbours">
                            <?php foreach ($neighbours as $neighbourId): ?>
                                <button type="button" class="pill pill--neutral" data-graph-select="<?= TemplateRenderer::escape($neighbourId) ?>"><?= TemplateRenderer::escape($nodesById[$neighbourId]->label ?? $neighbourId) ?></button>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <p class="note"><?= $t('Focus dims the rest of the drawing only. The tables below always list the complete bounded projection.') ?></p>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>

    <p class="eyebrow"><?= $t('Nodes') ?></p>
    <section class="panel">
        <?php if ($graph->nodes === []): ?>
            <p class="empty"><?= $t('No nodes.') ?></p>
        <?php else: ?>
            <div class="table-scroll">
                <table class="table">
                    <thead><tr><th><?= $t('Node') ?></th><th><?= $t('Kind') ?></th><th><?= $t('Files') ?></th><th><?= $t('Weighted degree') ?></th></tr></thead>
                    <tbody>
                    <?php foreach ($graph->nodes as $node): ?>
                        <tr>
                            <td>
                                <?php if ($graph->scope === 'architecture' && $node->regionId !== null): ?>
                                    <a href="/map/graph?region=<?= rawurlencode($node->regionId) ?>"><?= TemplateRenderer::escape($node->label) ?></a>
                                <?php elseif ($node->file !== null): ?>
                                    <a href="/map?q=<?= rawurlencode($node->file) ?>"><code><?= TemplateRenderer::escape($node->file) ?></code></a>
                                <?php else: ?>
                                    <?= TemplateRenderer::escape($node->label) ?>
                                <?php endif; ?>
                            </td>
                            <td><?= TemplateRenderer::escape($node->kind) ?></td>
                            <td><?= $node->fileCount ?></td>
                            <td><?= number_format($node->weight, 3, '.', '') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <p class="eyebrow"><?= $t('Edges &amp; evidence') ?></p>
    <section class="panel">
        <?php if ($graph->edges === []): ?>
            <p class="empty"><?= $t('No coupling edges connect the displayed nodes.') ?></p>
        <?php else: ?>
            <div class="table-scroll">
                <table class="table">
                    <thead><tr><th><?= $t('Source') ?></th><th><?= $t('Target') ?></th><th><?= $t('Weight') ?></th><th><?= $t('Signals') ?></th></tr></thead>
                    <tbody>
                    <?php foreach ($graph->edges as $edge): ?>
                        <?php
                        $signalParts = [];
                        foreach ($edge->signals as $signal => $signalWeight) {
                            $signalParts[] = $signal . ' ' . number_format($signalWeight, 3, '.', '');
                        }
                        ?>
                        <tr>
                            <td><?= TemplateRenderer::escape($nodesById[$edge->sourceId]->label ?? $edge->sourceId) ?></td>
                            <td><?= TemplateRenderer::escape($nodesById[$edge->targetId]->label ?? $edge->targetId) ?></td>
                            <td><?= number_format($edge->weight, 3, '.', '') ?></td>
                            <td class="small"><?= TemplateRenderer::escape(implode(', ', $signalParts)) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php require __DIR__ . '/../layout/footer.php'; ?>
