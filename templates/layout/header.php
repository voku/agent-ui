<?php
use voku\AgentUi\Http\FlashNotice;
use voku\AgentUi\View\TemplateRenderer;
/** @var string $title */
/** @var string|null $nav */
/** @var string|null $projectLabel */
/** @var \Closure(string, string|int...): string $t */
$t ??= TemplateRenderer::english();
$plain ??= TemplateRenderer::englishPlainText();
$nav ??= null;
$projectLabel ??= null;
$searchQuery ??= '';
?>
<!doctype html>
<html lang="<?= TemplateRenderer::escape($language ?? 'en') ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="color-scheme" content="light dark">
<title><?= TemplateRenderer::escape($title) ?></title>
<?php
/*
 * The agent-loop infinity mark: one tangent-matched lemniscate stroked with the
 * brand gradient. Inlined, like the stylesheet, so the control plane stays a
 * single request with no asset route; the favicon is the same path on the
 * banner's navy tile.
 */
$loopPath = 'M 80 25 C 52.4 25, 30 47.4, 30 75 C 30 102.6, 52.4 125, 80 125 C 115 125, 132 95, 150 75 C 168 55, 185 25, 220 25 C 247.6 25, 270 47.4, 270 75 C 270 102.6, 247.6 125, 220 125 C 185 125, 168 95, 150 75 C 132 55, 115 25, 80 25 Z';
$loopStops = '<stop offset="0%" stop-color="#7C3AED"/><stop offset="22%" stop-color="#6366F1"/><stop offset="42%" stop-color="#2563EB"/><stop offset="70%" stop-color="#0284C7"/><stop offset="100%" stop-color="#00D2FF"/>';
$favicon = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><defs><linearGradient id="g" x1="0%" y1="60%" x2="100%" y2="40%">' . $loopStops . '</linearGradient></defs>'
    . '<rect width="64" height="64" rx="14" fill="#0A0F1D"/><g transform="translate(4 18) scale(0.187)"><path d="' . $loopPath . '" stroke="url(#g)" stroke-width="32" stroke-linecap="round" stroke-linejoin="round" fill="none"/></g></svg>';
?>
<link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<?= rawurlencode($favicon) ?>">
<meta name="theme-color" content="#001038">
<style><?= file_get_contents(__DIR__ . '/app.css') ?></style>
</head>
<body>
<a class="skip-link" href="#main"><?= $t('Skip to content') ?></a>
<header class="masthead">
    <div class="masthead__inner">
        <a class="brand" href="/" aria-label="<?= $t('agent-ui, agent-loop control plane — Overview') ?>">
            <svg class="brand__mark" viewBox="0 0 300 150" fill="none" aria-hidden="true" focusable="false">
                <defs><linearGradient id="brand-loop-gradient" x1="0%" y1="60%" x2="100%" y2="40%"><?= $loopStops ?></linearGradient></defs>
                <path d="<?= $loopPath ?>" stroke="url(#brand-loop-gradient)" stroke-width="30" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            <span class="brand__text"><span class="brand__name">agent-ui</span><span class="brand__tag"><?= $t('agent-loop control plane') ?></span></span>
        </a>
        <?php
        /**
         * Daily workflow work leads; everything else is one disclosure away.
         *
         * Every area used to be a peer in the masthead, so the Map, the Prompt
         * Workbench and the command reference competed with the board for the
         * same attention. Working a governed task means three questions - what
         * needs me, where do my tasks stand, what did we learn - so only those
         * stay in the primary row. The supporting tools keep their routes and
         * sit under "More", a native <details> that needs no script. It stays
         * closed - open, it would overlay the page - and its summary carries
         * the current-page cue instead, so location is never hidden.
         * Presentation only: no route was removed.
         */
        // Labels are agent-ui text; they are escaped where they are printed.
        $primaryLinks = [
            ['/', $t('Overview'), 'home'],
            ['/board', $t('Tasks'), 'board'],
            ['/knowledge', $t('Knowledge'), 'knowledge'],
        ];
        $secondarySections = [
            $t('Code') => [
                ['/map', $t('Map'), 'map'],
            ],
            $t('Tools') => [
                ['/prompts', $t('Prompts'), 'prompts'],
                ['/commands', $t('Commands'), 'commands'],
                ['/coordination', $t('Coordination'), 'coordination'],
                ['/setup', $t('Setup'), 'setup'],
            ],
        ];
        $secondaryCurrent = false;
        foreach ($secondarySections as $links) {
            foreach ($links as [, , $key]) {
                $secondaryCurrent = $secondaryCurrent || $nav === $key;
            }
        }
        ?>
        <nav class="workspace-nav" aria-label="<?= $t('Primary') ?>">
            <ul class="workspace-nav__links">
                <?php foreach ($primaryLinks as [$href, $label, $key]): ?>
                    <li><a href="<?= $href ?>"<?= $nav === $key ? ' aria-current="page"' : '' ?>><?= TemplateRenderer::escape($label) ?></a></li>
                <?php endforeach; ?>
            </ul>
            <details class="workspace-nav__more">
                <summary class="workspace-nav__summary<?= $secondaryCurrent ? ' workspace-nav__summary--current' : '' ?>"><?= $t('More') ?></summary>
                <div class="workspace-nav__panel">
                    <?php foreach ($secondarySections as $section => $links): ?>
                        <div class="workspace-nav__group">
                            <span class="workspace-nav__label" aria-hidden="true"><?= TemplateRenderer::escape($section) ?></span>
                            <ul class="workspace-nav__links">
                                <?php foreach ($links as [$href, $label, $key]): ?>
                                    <li><a href="<?= $href ?>"<?= $nav === $key ? ' aria-current="page"' : '' ?>><?php
                                        /* The group name is decoration for sighted scanning; the
                                           accessible name carries it so a screen reader hears the
                                           same grouping the eye gets. */
                                        ?><span class="visually-hidden"><?= TemplateRenderer::escape($section) ?>: </span><?= TemplateRenderer::escape($label) ?></a></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endforeach; ?>
                </div>
            </details>
        </nav>
        <?php
        /*
         * A plain GET form: it works with scripts off and the query is the URL.
         * The `/` hint is revealed by the same script that makes the key work, so
         * the page never advertises a shortcut it cannot deliver.
         */
        ?>
        <form class="masthead-search" role="search" action="/search" method="get">
            <label class="visually-hidden" for="global-search"><?= $t('Search tasks, knowledge, code and prompts') ?></label>
            <input id="global-search" class="masthead-search__input" type="search" name="q" value="<?= TemplateRenderer::escape($searchQuery) ?>" placeholder="<?= $t('Search…') ?>" autocomplete="off" spellcheck="false">
            <kbd class="masthead-search__hint" hidden aria-hidden="true">/</kbd>
            <button class="masthead-search__submit" type="submit"><span class="visually-hidden"><?= $t('Search') ?></span><svg viewBox="0 0 20 20" aria-hidden="true" focusable="false" width="16" height="16"><circle cx="8.5" cy="8.5" r="5.5" fill="none" stroke="currentColor" stroke-width="2"/><path d="M13 13l4.5 4.5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></button>
        </form>
        <?php if ($projectLabel !== null): ?>
            <div class="masthead__meta"><span class="mono"><?= TemplateRenderer::escape($projectLabel) ?></span></div>
        <?php endif; ?>
    </div>
</header>
<main class="wrap" id="main">
<?php $notice = (new FlashNotice())->take($plain); ?>
<?php if ($notice !== null): ?>
    <p class="notice" role="status"><?= TemplateRenderer::escape($notice) ?></p>
<?php endif; ?>
