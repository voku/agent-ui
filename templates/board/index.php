<?php
use voku\AgentUi\Feature\Board\BoardAction;
use voku\AgentUi\Integration\AgentKanban\BoardSnapshot;
use voku\AgentUi\Integration\AgentKanban\CardSnapshot;
use voku\AgentUi\Integration\AgentLoop\CoordinationSnapshot;
use voku\AgentUi\Integration\AgentLoopRunner\RunnerSnapshot;
use voku\AgentUi\View\Presentation;
use voku\AgentUi\View\TemplateRenderer;

$t ??= TemplateRenderer::english();
$plain ??= TemplateRenderer::englishPlainText();
$stateLabel ??= TemplateRenderer::englishStateLabel();
/**
 * @phpstan-import-type CoordinationEntry from CoordinationSnapshot
 * @var array{
 *     board: ?BoardSnapshot,
 *     board_error: ?string,
 *     cards: list<CardSnapshot>,
 *     tasks: array<string, array<string, mixed>>,
 *     titles: array<string, string>,
 *     needs_you: array<string, array<string, mixed>>,
 *     without_card: list<array<string, mixed>>,
 *     unreadable: list<array{source: string, error: string}>,
 *     open_task_id: ?string,
 *     selected: ?array<string, mixed>,
 *     decision_html: ?string,
 *     url_parameters: array<string, ?string>,
 *     runners: array<string, RunnerSnapshot|null>,
 *     counts: array<string, int>,
 *     query: string,
 *     filter: string,
 *     csrf_token: string
 * } $model
 */
$board = $model['board'];
$tasks = $model['tasks'];
$needsYou = $model['needs_you'];
$query = $model['query'];
$filter = $model['filter'];
$boardUrl = static fn(array $change): string => BoardAction::url([...$model['url_parameters'], ...$change]);
// Opens the task above the lanes: its decision, or the word that there is none.
$decideUrl = static fn(string $taskId): string => $boardUrl(['decide' => $taskId]) . (isset($needsYou[$taskId]) ? '#needs-you' : '#selected');
$projectLabel = $board->projectPrefix ?? $plain('No board');
$title = $plain('Board') . ' · ' . $projectLabel . ' · agent-ui';
$nav = 'board';
// agent-loop's own groups for a task, in words a reader of the board needs. A group added later shows its own name.
$groupLabels = ['human_decision' => $plain('Needs you'), 'runnable_or_repairable' => $plain('Agent can continue'), 'blocked' => $plain('Blocked'), 'completed' => $plain('Completed'), 'unknown' => $plain('Unknown')];
require __DIR__ . '/../layout/header.php';
?>
<div class="board-head">
    <h1><?= TemplateRenderer::escape($board->title ?? $plain('Board')) ?></h1>
    <label class="board-actor" title="<?= $t('Moving work back to a waiting lane or to BLOCKED with your name pauses it until you resume. Moves without a name or JavaScript are unattributed.') ?>"><span><?= $t('Your name') ?></span> <input maxlength="200" autocomplete="name" data-remember-actor></label>
    <?php if ($board !== null): ?><a class="btn btn--primary" href="/board/new<?= $board->id !== null ? '?board=' . rawurlencode($board->id) : '' ?>"><?= $t('+ New card') ?></a><?php endif; ?>
</div>

<?php if (count($board->boards ?? []) > 1): ?>
<nav class="board-switcher" aria-label="<?= $t('Boards') ?>">
    <?php foreach ($board->boards as $b): ?>
        <a href="/?board=<?= rawurlencode($b->id) ?>"<?= $b->active ? ' aria-current="page"' : '' ?>><?= TemplateRenderer::escape($b->title) ?> <span class="pill pill--muted"><?= $b->cardCount ?></span></a>
    <?php endforeach; ?>
</nav>
<?php endif; ?>

<?php if ($model['unreadable'] !== []): ?>
<section class="panel panel--attention" data-unreadable-sources>
    <strong><?= $t('agent-loop could not read everything; this page may be incomplete.') ?></strong>
    <ul class="small">
        <?php foreach ($model['unreadable'] as $source): ?><li><?= TemplateRenderer::escape($source['source']) ?>: <?= TemplateRenderer::escape($source['error']) ?></li><?php endforeach; ?>
    </ul>
</section>
<?php endif; ?>

<?php foreach (['selected' => $model['selected'] === null ? [] : [$model['selected']], 'needs-you' => $needsYou] as $section => $entries): if ($entries === []) { continue; } ?>
<section class="inbox" id="<?= $section ?>" aria-labelledby="<?= $section ?>-title">
    <h2 class="inbox__title" id="<?= $section ?>-title"><?php if ($section === 'selected'): ?><?= $t('Your selection') ?><?php else: ?><?= $t('Needs you') ?> <span class="inbox__count"><?= count($entries) ?></span><?php endif; ?></h2>
    <?php foreach ($entries as $entry): ?>
        <?php $taskId = $entry['task_id']; $isOpen = $section === 'selected' || $taskId === $model['open_task_id']; ?>
        <div class="inbox__item<?= $isOpen ? ' inbox__item--open' : '' ?>">
            <a class="inbox__row" href="<?= TemplateRenderer::escape($decideUrl($taskId)) ?>"<?= $isOpen ? ' aria-current="true"' : '' ?>>
                <span class="card__id"><?= TemplateRenderer::escape($taskId) ?></span>
                <strong><?= TemplateRenderer::escape($model['titles'][$taskId] ?? $entry['decision_card']->question ?? $entry['decision_title'] ?? '') ?></strong>
                <span class="inbox__hint"><?= $isOpen ? '' : $t('Decide') ?></span>
            </a>
            <?php if ($isOpen): ?>
                <div class="inbox__decision">
                    <?php if ($model['decision_html'] !== null): ?><?= $model['decision_html'] ?><?php else: ?>
                        <p class="note" data-no-decision><?= isset($entry['error']) ? TemplateRenderer::escape($entry['error']) : $t('agent-loop has no decision to record for this task now.') ?></p>
                    <?php endif; ?>
                    <?php if (($entry['board'] ?? null) !== null): ?><p class="small"><a href="/task/<?= rawurlencode($taskId) ?>"><?= $t('Open the task →') ?></a></p><?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</section>
<?php endforeach; ?>

<?php if ($board === null): ?>
<section class="panel" data-board-missing>
    <strong><?= $t('No board to show') ?></strong>
    <p class="note"><?= TemplateRenderer::escape($model['board_error'] ?? '') ?></p>
    <p class="note"><?= $t('If this project has no board yet, this command makes one in .agent-loop/:') ?>
        <code>vendor/bin/agent-loop setup scaffold --prefix=&lt;PROJECT&gt;</code></p>
    <p class="note"><?= $t('If it keeps its board in another folder, this one shows where it is looked for:') ?>
        <code>vendor/bin/agent-loop setup paths</code></p>
</section>
<?php elseif ($board->cards === []): ?>
<section class="panel">
    <?php $cliBoardOption = count($board->boards) > 1 && $board->id !== null ? ' --board=' . escapeshellarg($board->id) : ''; ?>
    <p class="empty"><?= $board->archivedCount > 0 ? $t('This board has no active cards. Archived: %d.', $board->archivedCount) : $t('This board has no cards yet.') ?></p>
    <p class="note"><?= $t('Create a card with the <a href="%s">+ New card</a> form or via CLI:', '/board/new' . ($board->id !== null ? '?board=' . rawurlencode($board->id) : '')) ?>
        <code>vendor/bin/agent-loop board card create<?= TemplateRenderer::escape($cliBoardOption) ?> --generate-id --title="…"</code></p>
</section>
<?php else: ?>
<form class="board-filter" method="get" action="/" role="search">
    <?php if ($board->id !== null): ?><input type="hidden" name="board" value="<?= TemplateRenderer::escape($board->id) ?>"><?php endif; ?>
    <?php if ($filter !== ''): ?><input type="hidden" name="show" value="<?= TemplateRenderer::escape($filter) ?>"><?php endif; ?>
    <input name="q" value="<?= TemplateRenderer::escape($query) ?>" aria-label="<?= $t('Filter cards') ?>" placeholder="<?= $t('Filter cards…') ?>">
    <nav aria-label="<?= $t('Workflow summary') ?>">
        <?php foreach (['' => $t('All'), BoardAction::FILTER_NEEDS_YOU => $t('Needs you'), BoardAction::FILTER_RUNNING => $t('Running'), BoardAction::FILTER_BLOCKED => $t('Blocked'), BoardAction::FILTER_DISAGREEMENT => $t('Board ≠ workflow')] as $value => $label): ?>
            <?php $count = $value === '' ? count($board->cards) : ($model['counts'][$value] ?? 0); if ($count === 0 && $filter !== $value) { continue; } ?>
            <a class="board-summary__item" href="<?= TemplateRenderer::escape($boardUrl(['show' => $value])) ?>"<?= $filter === $value ? ' aria-current="true"' : '' ?>><?= $label ?> <strong><?= $count ?></strong></a>
        <?php endforeach; ?>
    </nav>
</form>
<?php if ($model['cards'] === []): ?><p class="empty"><?= $t('No card matches.') ?> <a href="<?= TemplateRenderer::escape($boardUrl(['q' => '', 'show' => ''])) ?>"><?= $t('Show all cards') ?></a></p><?php endif; ?>

<div class="lanes">
    <?php foreach ($board->lanes as $lane): ?>
        <?php $laneCards = array_filter($model['cards'], static fn(CardSnapshot $card): bool => $card->lane === $lane); ?>
        <section class="lane<?= $laneCards === [] ? ' lane--empty' : '' ?>" data-board-lane="<?= TemplateRenderer::escape($lane) ?>">
            <header class="lane__head"><span class="lane__name"><?= TemplateRenderer::escape($lane) ?></span> <span class="lane__count"><?= count($laneCards) ?></span></header>
            <?php foreach ($laneCards as $card): ?>
                <?php
                $task = $tasks[$card->id] ?? null;
                $runner = $model['runners'][$card->id] ?? null;
                $waits = isset($needsYou[$card->id]);
                $disagreements = $task['disagreements'] ?? [];
                ?>
                <article class="card<?= $waits ? ' card--attention' : ($disagreements !== [] ? ' card--blocked' : '') ?>"<?= $card->allowedTransitions !== [] ? ' draggable="true" data-board-card="' . TemplateRenderer::escape($card->id) . '"' : '' ?>>
                    <p class="card__top"><span class="card__id"><?= TemplateRenderer::escape($card->id) ?></span><?php if ($card->priority !== null): ?> <span>P<?= $card->priority ?></span><?php endif; ?> <span class="card__who"><?= TemplateRenderer::escape($card->claimActor ?? $card->assignee ?? '') ?></span></p>
                    <a class="card__title" href="/task/<?= rawurlencode($card->id) ?>"><?= TemplateRenderer::escape($card->title) ?></a>
                    <div class="card__state">
                        <?php if ($task === null): ?>
                            <span class="faint"><?= $t('no workflow projection') ?></span>
                        <?php else: ?>
                            <a class="pill pill--<?= TemplateRenderer::escape($waits ? 'attention' : Presentation::tone($task['group'])) ?>" href="<?= TemplateRenderer::escape($decideUrl($card->id)) ?>" title="<?= TemplateRenderer::escape($task['next_action'] ?? '') ?>"><?= TemplateRenderer::escape($groupLabels[$task['group']] ?? Presentation::label($task['group'])) ?></a>
                        <?php endif; ?>
                        <?php if ($runner?->observationStatus !== null): ?><span class="faint"><?= $t('Runner: %s', $stateLabel($runner->observationStatus)) ?></span><?php endif; ?>
                        <?php if ($card->allowedTransitions !== []): ?>
                            <details class="card__move">
                                <summary aria-label="<?= $t('Move %s', $card->id) ?>"><?= $t('Move') ?></summary>
                                <form method="post" action="/task/<?= rawurlencode($card->id) ?>/move" data-board-move>
                                    <input type="hidden" name="_csrf" value="<?= TemplateRenderer::escape($model['csrf_token']) ?>">
                                    <input type="hidden" name="actor" value="" data-remember-actor>
                                    <input type="hidden" name="expected_revision" value="<?= TemplateRenderer::escape($card->revision) ?>">
                                    <input type="hidden" name="return_to" value="<?= TemplateRenderer::escape($boardUrl([])) ?>">
                                    <?php foreach ($card->allowedTransitions as $targetLane): ?>
                                        <button class="btn btn--small" type="submit" name="target_lane" value="<?= TemplateRenderer::escape($targetLane) ?>">→ <?= TemplateRenderer::escape($targetLane) ?></button>
                                    <?php endforeach; ?>
                                </form>
                            </details>
                        <?php endif; ?>
                    </div>
                    <?php if (!$waits && $disagreements === []): foreach ($task['blockers'] ?? [] as $blocker): ?>
                        <p class="card__blocker"><?= TemplateRenderer::escape($blocker['message']) ?></p>
                    <?php endforeach; endif; ?>
                    <?php if (($task['error'] ?? null) !== null): ?><p class="card__blocker"><?= TemplateRenderer::escape($task['error']) ?></p><?php endif; ?>
                    <?php foreach ($disagreements as $disagreement): ?>
                        <details class="card__disagreement"><summary><?= $t('Board ≠ workflow') ?></summary><strong><?= TemplateRenderer::escape($disagreement['owner']) ?>:</strong> <?= TemplateRenderer::escape($disagreement['message']) ?></details>
                    <?php endforeach; ?>
                </article>
            <?php endforeach; ?>
        </section>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($model['without_card'] !== []): ?>
<details class="panel" data-tasks-without-card<?= $board === null ? ' open' : '' ?>>
    <summary><strong><?= $t('Tasks without a card') ?></strong> <span class="inbox__count"><?= count($model['without_card']) ?></span></summary>
    <ul class="plain-list">
        <?php foreach ($model['without_card'] as $entry): ?>
            <li>
                <strong><?= TemplateRenderer::escape($entry['task_id']) ?></strong>
                <a class="pill pill--<?= TemplateRenderer::escape(Presentation::tone($entry['group'])) ?>" href="<?= TemplateRenderer::escape($decideUrl($entry['task_id'])) ?>"><?= TemplateRenderer::escape($groupLabels[$entry['group']] ?? Presentation::label($entry['group'])) ?></a>
                <?php foreach ($entry['blockers'] as $blocker): ?><span class="small"><?= TemplateRenderer::escape($blocker['message']) ?></span><?php endforeach; ?>
                <?php if ($entry['error'] !== null): ?><span class="small"><?= TemplateRenderer::escape($entry['error']) ?></span><?php elseif ($entry['next_action'] !== null): ?><code class="small"><?= TemplateRenderer::escape($entry['next_action']) ?></code><?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
</details>
<?php endif; ?>
<?php require __DIR__ . '/../layout/footer.php'; ?>
