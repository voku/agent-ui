<?php
use voku\AgentUi\Integration\AgentKanban\BoardSnapshot;
use voku\AgentUi\View\TemplateRenderer;

$t ??= TemplateRenderer::english();
$plain ??= TemplateRenderer::englishPlainText();
/** @var array{board: BoardSnapshot, suggested_id: string, lanes: list<string>, csrf_token: string, initial_title?: string, initial_summary?: string, initial_brief?: string} $model */
$board = $model['board'];
$suggestedId = $model['suggested_id'];
$lanes = $model['lanes'];
$csrf = $model['csrf_token'];
$initialTitle = $model['initial_title'] ?? '';
$initialSummary = $model['initial_summary'] ?? '';
$initialBrief = $model['initial_brief'] ?? '';

$title = $plain('New card') . ' · ' . $board->projectPrefix . ' · agent-ui';
$nav = 'board';
$projectLabel = $board->projectPrefix;
require __DIR__ . '/../layout/header.php';
?>
<p class="crumbs"><a href="/board"><?= $t('Board') ?></a><span>/</span><?= $t('New card') ?></p>
<div class="page-head">
    <h1><?= $t('Create Kanban Card') ?></h1>
    <p class="lede"><?= $t('Add a new TODO card to the governed board via agent-kanban.') ?></p>
</div>

<?php if (count($board->boards) > 1): ?>
<nav class="board-switcher" aria-label="<?= $t('Target board') ?>">
    <?php foreach ($board->boards as $b): ?>
        <a href="/board/new?board=<?= rawurlencode($b->id) ?>"<?= $b->active ? ' aria-current="page"' : '' ?>>
            <span><?= TemplateRenderer::escape($b->title) ?></span>
            <span class="pill pill--muted" style="font-size:11px"><?= TemplateRenderer::escape($b->projectPrefix) ?></span>
        </a>
    <?php endforeach; ?>
</nav>
<?php endif; ?>

<section class="panel">
    <form class="form" method="post" action="/board/new">
        <input type="hidden" name="_csrf" value="<?= TemplateRenderer::escape($csrf) ?>">
        <?php if ($board->id !== null): ?>
            <input type="hidden" name="board_id" value="<?= TemplateRenderer::escape($board->id) ?>">
        <?php endif; ?>

        <div class="grid">
            <div>
                <label class="field">
                    <span><?= $t('Card ID') ?></span>
                    <input required maxlength="50" name="card_id" value="<?= TemplateRenderer::escape($suggestedId) ?>" placeholder="<?= $t('e.g. %s', $board->projectPrefix . '-1') ?>">
                </label>
                <p class="note"><?= $t('Identifier format: PREFIX-NUMBER. Pre-filled with the next available number.') ?></p>
            </div>
            <div>
                <label class="field">
                    <span><?= $t('Lane') ?></span>
                    <select required name="lane">
                        <?php foreach ($lanes as $lane): ?>
                            <option value="<?= TemplateRenderer::escape($lane) ?>"<?= $lane === 'BACKLOG' || $lane === ($lanes[0] ?? '') ? ' selected' : '' ?>>
                                <?= TemplateRenderer::escape($lane) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <p class="note"><?= $t('Initial lane on the board.') ?></p>
            </div>
        </div>

        <div class="form__row" style="margin-top:14px">
            <label class="field field--wide">
                <span><?= $t('Title *') ?></span>
                <input required maxlength="500" name="title" autocomplete="off" value="<?= TemplateRenderer::escape($initialTitle) ?>" placeholder="<?= $t('Short, descriptive summary of the work') ?>">
            </label>
        </div>

        <div class="grid" style="margin-top:14px">
            <div>
                <label class="field">
                    <span><?= $t('Status') ?></span>
                    <input maxlength="100" name="status" placeholder="<?= $t('e.g. %s', 'Open, Selected, In Progress') ?>">
                </label>
            </div>
            <div>
                <label class="field">
                    <span><?= $t('Priority') ?></span>
                    <select name="priority">
                        <option value=""><?= $t('None') ?></option>
                        <option value="1"><?= $t('P1 - Highest') ?></option>
                        <option value="2"><?= $t('P2 - High') ?></option>
                        <option value="3"><?= $t('P3 - Medium') ?></option>
                        <option value="4"><?= $t('P4 - Low') ?></option>
                        <option value="5"><?= $t('P5 - Lowest') ?></option>
                    </select>
                </label>
            </div>
            <div>
                <label class="field">
                    <span><?= $t('Assignee') ?></span>
                    <input maxlength="100" name="assignee" placeholder="<?= $t('username or actor') ?>">
                </label>
            </div>
        </div>

        <div class="form__row" style="margin-top:14px">
            <label class="field field--wide">
                <span><?= $t('Summary') ?></span>
                <textarea rows="2" maxlength="2000" name="summary" placeholder="<?= $t('Brief context or rationale for this task') ?>"><?= TemplateRenderer::escape($initialSummary) ?></textarea>
            </label>
        </div>

        <div class="form__row" style="margin-top:14px">
            <label class="field field--wide">
                <span><?= $t('Task Brief') ?></span>
                <textarea rows="5" maxlength="10000" name="task_brief" placeholder="<?= $t('Detailed requirements, problem statement, or scope description (Markdown format)') ?>"><?= TemplateRenderer::escape($initialBrief) ?></textarea>
            </label>
        </div>

        <div class="grid" style="margin-top:14px">
            <div>
                <label class="field">
                    <span><?= $t('Next action') ?></span>
                    <input maxlength="500" name="next_action" placeholder="<?= $t('e.g. %s', 'vendor/bin/agent-loop enter ...') ?>">
                </label>
            </div>
            <div>
                <label class="field">
                    <span><?= $t('Validation command') ?></span>
                    <input maxlength="500" name="validation" placeholder="<?= $t('e.g. %s', 'composer test') ?>">
                </label>
            </div>
        </div>

        <div class="btn-row" style="margin-top:20px">
            <button class="btn btn--primary" type="submit"><?= $t('Create Card') ?></button>
            <a class="btn" href="/board"><?= $t('Cancel') ?></a>
        </div>
    </form>
</section>
<?php require __DIR__ . '/../layout/footer.php'; ?>
