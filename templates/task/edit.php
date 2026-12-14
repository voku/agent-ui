<?php
use voku\AgentUi\Integration\AgentKanban\CardSnapshot;
use voku\AgentUi\View\TemplateRenderer;
$t ??= TemplateRenderer::english();
$plain ??= TemplateRenderer::englishPlainText();
$stateLabel ??= TemplateRenderer::englishStateLabel();

/** @var array{card: CardSnapshot, lanes: list<string>, csrf_token: string} $model */
$card = $model['card'];
$taskContext = $model['task_context'];
$lanes = $model['lanes'];
$csrf = $model['csrf_token'];

$title = $plain('Edit') . ' ' . $card->id . ' · ' . $card->title . ' · agent-ui';
$nav = null;
$projectLabel = null;
require __DIR__ . '/../layout/header.php';
?>
<p class="crumbs">
    <a href="/board"><?= $t('Board') ?></a>
    <span>/</span>
    <a href="/task/<?= TemplateRenderer::escape($card->id) ?>"><?= TemplateRenderer::escape($card->id) ?></a>
    <span>/</span>
    <?= $t('Edit') ?>

</p>
<?php $taskNavCurrent = '/edit'; require __DIR__ . '/../layout/task-context.php'; ?>

<div class="page-head">
    <h1><?= $t('Edit card') ?></h1>
    <p class="lede"><?= $t('Modify TODO fields and lane placement governed by agent-kanban.') ?></p>
</div>

<section class="panel">
    <form class="form" method="post" action="/task/<?= TemplateRenderer::escape($card->id) ?>/edit">
        <input type="hidden" name="_csrf" value="<?= TemplateRenderer::escape($csrf) ?>">
        <input type="hidden" name="expected_revision" value="<?= TemplateRenderer::escape($card->revision) ?>">

        <div class="form__row">
            <label class="field field--wide">
                <span><?= $t('Title *') ?></span>
                <input required maxlength="500" name="title" value="<?= TemplateRenderer::escape($card->title) ?>">
            </label>
        </div>

        <div class="grid" style="margin-top:14px">
            <div>
                <label class="field">
                    <span><?= $t('Lane') ?></span>
                    <select name="lane">
                        <?php foreach ($lanes as $lane): ?>
                            <option value="<?= TemplateRenderer::escape($lane) ?>"<?= $lane === $card->lane ? ' selected' : '' ?>>
                                <?= TemplateRenderer::escape($lane) ?><?= $lane === $card->lane ? ' ' . $t('(current)') : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <p class="note"><?= $t('Moving lanes enforces configured transition rules.') ?></p>
            </div>
            <div>
                <label class="field">
                    <span><?= $t('Status') ?></span>
                    <input maxlength="100" name="status" value="<?= TemplateRenderer::escape($card->status) ?>" placeholder="<?= $t('e.g. %s', 'Open, Selected, In Progress') ?>">
                </label>
            </div>
            <div>
                <label class="field">
                    <span><?= $t('Priority') ?></span>
                    <select name="priority">
                        <option value=""><?= $t('None') ?></option>
                        <option value="1"<?= $card->priority === 1 ? ' selected' : '' ?>><?= $t('P1 - Highest') ?></option>
                        <option value="2"<?= $card->priority === 2 ? ' selected' : '' ?>><?= $t('P2 - High') ?></option>
                        <option value="3"<?= $card->priority === 3 ? ' selected' : '' ?>><?= $t('P3 - Medium') ?></option>
                        <option value="4"<?= $card->priority === 4 ? ' selected' : '' ?>><?= $t('P4 - Low') ?></option>
                        <option value="5"<?= $card->priority === 5 ? ' selected' : '' ?>><?= $t('P5 - Lowest') ?></option>
                    </select>
                </label>
            </div>
            <div>
                <label class="field">
                    <span><?= $t('Assignee') ?></span>
                    <input maxlength="100" name="assignee" value="<?= TemplateRenderer::escape($card->assignee ?? '') ?>" placeholder="<?= $t('username or actor') ?>">
                </label>
            </div>
        </div>

        <div class="form__row" style="margin-top:14px">
            <label class="field field--wide">
                <span><?= $t('Summary') ?></span>
                <textarea rows="2" maxlength="2000" name="summary" placeholder="<?= $t('Brief context or rationale for this task') ?>"><?= TemplateRenderer::escape($card->summary) ?></textarea>
            </label>
        </div>

        <div class="form__row" style="margin-top:14px">
            <label class="field field--wide">
                <span><?= $t('Task Brief') ?></span>
                <textarea rows="6" maxlength="10000" name="task_brief" placeholder="<?= $t('Detailed requirements, problem statement, or scope description (Markdown format)') ?>"><?= TemplateRenderer::escape($card->taskBrief) ?></textarea>
            </label>
        </div>

        <div class="grid" style="margin-top:14px">
            <div>
                <label class="field">
                    <span><?= $t('Next action') ?></span>
                    <input maxlength="500" name="next_action" value="<?= TemplateRenderer::escape($card->nextAction) ?>" placeholder="<?= $t('e.g. %s', 'vendor/bin/agent-loop enter ...') ?>">
                </label>
            </div>
            <div>
                <label class="field">
                    <span><?= $t('Validation command') ?></span>
                    <input maxlength="500" name="validation" value="<?= TemplateRenderer::escape($card->validation) ?>" placeholder="<?= $t('e.g. %s', 'composer test') ?>">
                </label>
            </div>
        </div>

        <div class="btn-row" style="margin-top:20px">
            <button class="btn btn--primary" type="submit"><?= $t('Save Changes') ?></button>
            <a class="btn" href="/task/<?= TemplateRenderer::escape($card->id) ?>"><?= $t('Cancel') ?></a>
        </div>
    </form>
</section>

<?php require __DIR__ . '/../layout/footer.php'; ?>
