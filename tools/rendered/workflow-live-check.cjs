'use strict';

const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const path = require('node:path');
const { chromium } = require('playwright');

const base = process.argv[2] || 'http://127.0.0.1:8080';
const projectRoot = process.argv[3];
assert.ok(projectRoot, 'usage: workflow-live-check.cjs <base url> <fixture project root>');

(async () => {
    const options = { headless: true };
    if (process.env.CHROMIUM_PATH) {
        options.executablePath = process.env.CHROMIUM_PATH;
        options.args = ['--no-sandbox'];
    }
    const browser = await chromium.launch(options);
    try {
        const staticContext = await browser.newContext({ javaScriptEnabled: false });
        const staticPage = await staticContext.newPage();
        // Without a script the start page still offers the decision on top and the lane moves.
        await staticPage.goto(base + '/');
        assert.ok(await staticPage.locator('.inbox form[action$="/approve"] button[type=submit]').isVisible());
        const move = staticPage.locator('.card__move').first();
        assert.equal(await move.locator('button').first().isVisible(), false);
        await move.locator('summary').click();
        assert.ok(await move.locator('button').first().isVisible());

        await staticPage.goto(base + '/task/UI-36/progress');
        const decision = staticPage.locator('[data-workflow-decision]');
        const brief = decision.locator('[data-decision-brief]');
        assert.ok(await brief.isVisible());
        assert.match((await brief.innerText()).replace(/\s+/g, ' '), /What approval authorizes: /);
        assert.equal(await decision.locator('[data-decision-first], .decision-card__authorizes').count(), 0);
        await decision.locator('.decision-more > summary').click();
        assert.ok(await decision.locator('.decision-card__choices li').first().locator('span').first().isVisible());
        assert.equal(await staticPage.locator('[data-task-next-action]').isVisible(), false);
        const choice = decision.locator('.choice-command').first();
        assert.equal(await choice.locator('pre').isVisible(), false);
        await choice.locator('summary').click();
        assert.match(await choice.locator('pre').innerText(), /workflow approve UI-36/);
        const references = decision.locator('.decision-metadata');
        assert.equal(await references.locator('dl').isVisible(), false);
        await references.locator('summary').click();
        assert.ok(await references.locator('dl').isVisible());
        assert.ok(await staticPage.locator('[data-progress-list] > li').count() > 0);
        assert.equal(await staticPage.locator('[data-workflow-decision] form[action$="/approve"] button[type=submit]').count(), 1);
        assert.equal(await staticPage.locator('[data-workflow-decision] form[action$="/reject"] textarea[name="reason"]').count(), 1);
        assert.equal(await staticPage.locator('[data-workflow-brief]').count(), 1);
        await staticPage.locator('[data-workflow-brief]').getByText('Contract authority').waitFor();
        assert.equal(await staticPage.locator('[data-workflow-brief]').getByText('Not approved · revision 1').count(), 1);
        assert.equal(await staticPage.locator('[data-workflow-live-status]').isVisible(), false);

        // No-JS path: the browser renders owner Attention, performs a native
        // form POST, and re-enters the task from fresh canonical state.
        const staticAttention = await staticContext.newPage();
        await staticAttention.goto(base + '/task/UI-39/progress');
        assert.equal(await staticAttention.locator('[data-workflow-graph-attention]').getAttribute('data-workflow-graph-attention'), 'clarification_required');
        const staticForm = staticAttention.locator('form[action="/task/UI-39/attention"]');
        assert.equal(await staticForm.count(), 1);
        assert.equal(await staticAttention.getByText('Browser fixture needs a human clarification.').count(), 1);
        const staticAttentionId = await staticForm.locator('[name="attention_id"]').inputValue();
        const staticCsrf = await staticForm.locator('[name="_csrf"]').inputValue();
        await staticForm.locator('[name="actor"]').fill('browser-no-js-human');
        const [staticNavigation] = await Promise.all([
            staticAttention.waitForNavigation({ waitUntil: 'domcontentloaded' }),
            staticForm.getByRole('button', { name: 'Resolve Attention' }).click()
        ]);
        assert.equal(staticNavigation.status(), 200, `Native Attention POST returned: ${await staticNavigation.text()} (Origin: ${await staticNavigation.request().headerValue('origin')})`);
        assert.equal(await staticAttention.locator('form[action="/task/UI-39/attention"]').count(), 0);
        await staticAttention.reload();
        assert.equal(await staticAttention.locator('form[action="/task/UI-39/attention"]').count(), 0);
        const staleNoJs = await staticContext.request.post(base + '/task/UI-39/attention', {
            form: { _csrf: staticCsrf, attention_id: staticAttentionId, actor: 'browser-no-js-human' },
            maxRedirects: 0
        });
        assert.equal(staleNoJs.status(), 400);

        // The graph needs no script: both reviews, the taken way back and the list of results are in the page.
        const staticGraph = await staticContext.newPage();
        await staticGraph.goto(base + '/task/UI-40/progress');
        assert.ok(await staticGraph.locator('svg.wf-graph').isVisible());
        const staticLegend = await staticGraph.locator('.workflow-graph__legend').innerText();
        assert.ok(staticLegend.includes('taken by the Run'));
        assert.ok(staticLegend.includes('Review round · any order'));
        assert.ok(staticLegend.includes('way back to an earlier stage'));
        assert.equal(await staticGraph.locator('.wf-route--taken[data-wf-from="blindspot-review"][data-wf-to="build"]').count(), 1);
        assert.equal(await staticGraph.locator('[data-wf-from="correctness-review"][data-wf-to="blindspot-review"]').count(), 0);
        assert.equal(await staticGraph.locator('[data-workflow-tools]').isVisible(), false);
        await staticGraph.locator('[data-workflow-history] > summary').click();
        assert.ok(await staticGraph.locator('[data-workflow-transitions] > li').first().isVisible());
        await staticContext.close();

        const mobileContext = await browser.newContext({ viewport: { width: 390, height: 844 } });
        const mobilePage = await mobileContext.newPage();
        await mobilePage.goto(base + '/task/UI-36/progress');
        await mobilePage.locator('.decision-more > summary').click();
        await mobilePage.locator('.choice-command summary').first().click();
        assert.ok(await mobilePage.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        await mobilePage.goto(base + '/task/UI-40/progress');
        await mobilePage.click('[data-workspace-tab="steps"]');
        assert.ok(await mobilePage.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'the graph scrolls in its own box');
        await mobilePage.waitForFunction(() => {
            const outer = document.querySelector('[data-workflow-scroll]').getBoundingClientRect();
            const node = document.querySelector('[data-wf-status="current"]').getBoundingClientRect();
            return node.left >= outer.left && node.right <= outer.right;
        }, null, { timeout: 5000 }); // a small screen starts at the open stage
        await mobileContext.close();

        const context = await browser.newContext();
        const page = await context.newPage();
        await page.goto(base + '/task/UI-36/progress');
        await page.waitForFunction(() => document.querySelector('[data-workflow-live-status]').textContent === 'Live workflow updates connected.');
        const actorInput = page.locator('[data-workflow-decision] form[action$="/approve"] input[name="actor"]');
        await actorInput.fill('unfinished reviewer');
        const refresh = page.waitForResponse((response) => response.url().endsWith('/progress.json'));
        await page.evaluate(() => document.dispatchEvent(new Event('visibilitychange')));
        await refresh;
        assert.equal(await actorInput.inputValue(), 'unfinished reviewer');

        const originalDigest = await page.locator('[data-workflow-decision]').getAttribute('data-decision-digest');
        const originalBriefDigest = await page.locator('[data-workflow-brief]').getAttribute('data-brief-digest');
        const originalAction = await page.locator('[data-task-next-action]').textContent();
        const csrf = await page.locator('[data-workflow-decision] form[action$="/approve"] input[name="_csrf"]').inputValue();
        const approval = await context.request.post(base + '/task/UI-36/approve', {
            form: { _csrf: csrf, actor: 'browser-fixture', return_to: 'progress', revision: '1' },
            maxRedirects: 0
        });
        assert.equal(approval.status(), 303);
        await page.waitForFunction((digest) => document.querySelector('[data-workflow-decision]').getAttribute('data-decision-digest') !== digest, originalDigest, { timeout: 15000 });
        assert.equal(await page.locator('[data-workflow-decision] button[type=submit]').count(), 0);
        assert.ok(await page.locator('[data-task-next-action]').isVisible());
        assert.notEqual(await page.locator('[data-task-next-action]').textContent(), originalAction);
        await page.waitForFunction((digest) => document.querySelector('[data-workflow-brief]').getAttribute('data-brief-digest') !== digest, originalBriefDigest);
        assert.equal(await page.locator('[data-workflow-brief]').getByText('Approved revision 1').count(), 1);
        assert.equal(await page.locator('[data-workflow-brief] a[href="#workflow-approval"]').count(), 0);

        // Exercise a changed owner step set as well as changed status values.
        const currentResponse = await context.request.get(base + '/task/UI-36/progress.json');
        const reordered = await currentResponse.json();
        reordered.steps = reordered.steps.slice().reverse();
        reordered.steps.push({ id: 'future-step', label: 'Future step', status: 'pending', status_label: 'pending', owner: 'agent-loop', reason: null });
        await page.route('**/progress.json', (route) => route.fulfill({ json: reordered }));
        await page.evaluate(() => document.dispatchEvent(new Event('visibilitychange')));
        await page.waitForFunction(() => document.querySelector('[data-progress-list] > li:last-child').textContent.includes('Future step'), null, { timeout: 15000 });
        await page.unroute('**/progress.json');

        const lastAction = await page.locator('[data-task-next-action]').textContent();
        await page.route('**/progress.json', (route) => route.fulfill({ status: 503, contentType: 'application/json', body: '{"error":"unavailable"}' }));
        await page.evaluate(() => document.dispatchEvent(new Event('visibilitychange')));
        await page.waitForFunction(() => document.querySelector('[data-workflow-live-status]').textContent.includes('unavailable'), null, { timeout: 15000 });
        assert.equal(await page.locator('[data-task-next-action]').textContent(), lastAction);
        await page.unroute('**/progress.json');
        await page.getByRole('button', { name: 'Retry updates' }).click();
        await page.waitForFunction(() => document.querySelector('[data-workflow-live-status]').textContent === 'Live workflow updates connected.');

        // Simulate an empty owner projection, then let a real Contract create a timeline.
        const emptyPage = await context.newPage();
        const emptyResponse = await context.request.get(base + '/task/UI-37/progress.json');
        const emptyProjection = await emptyResponse.json();
        emptyProjection.steps = [];
        await emptyPage.route('**/progress.json', (route) => route.fulfill({ json: emptyProjection }));
        await emptyPage.goto(base + '/task/UI-37/progress');
        // The timeline lives in the workspace's "Workflow steps" panel.
        await emptyPage.click('[data-workspace-tab="steps"]');
        await emptyPage.waitForFunction(() => document.querySelector('[data-workflow-live-status]').textContent === 'Live workflow updates connected.');
        assert.equal(await emptyPage.locator('[data-progress-empty]').isVisible(), true);
        assert.equal(await emptyPage.locator('[data-workflow-graph]').isVisible(), false);
        await emptyPage.evaluate(() => { window.__pageMarker = 'same-document'; });
        await emptyPage.unroute('**/progress.json');
        const editor = await context.newPage();
        await editor.goto(base + '/task/UI-37/contract');
        const editorCsrf = await editor.locator('form input[name="_csrf"]').first().inputValue();
        const proposed = await context.request.post(base + '/task/UI-37/contract', {
            form: {
                _csrf: editorCsrf,
                contract_action: 'propose',
                goal: 'Start an owner-backed workflow',
                scope: 'src/Feature/Task',
                validation: 'composer ci',
                planned_by: 'browser-fixture'
            },
            maxRedirects: 0
        });
        assert.equal(proposed.status(), 303);
        await emptyPage.evaluate(() => document.dispatchEvent(new Event('visibilitychange')));
        await emptyPage.waitForFunction(() => document.querySelectorAll('[data-progress-list] > li').length > 0 &&
            !document.querySelector('[data-workflow-graph]').hidden &&
            document.querySelector('[data-workflow-decision] button[type=submit]'), null, { timeout: 15000 });
        assert.equal(await emptyPage.evaluate(() => window.__pageMarker), 'same-document');
        assert.ok((await emptyPage.locator('[data-task-decision-link] a').getAttribute('href')).endsWith('/task/UI-37#decision'));

        // No Run yet: the page says that there is no plan and draws nothing.
        assert.equal(await emptyPage.locator('[data-workflow-graph-empty]').isVisible(), true);
        assert.equal(await emptyPage.locator('svg.wf-graph').count(), 0);

        const nowPopulated = await (await context.request.get(base + '/task/UI-37/progress.json')).json();
        await emptyPage.route('**/progress.json', (route) => route.fulfill({ json: { ...nowPopulated, steps: [] } }));
        await emptyPage.evaluate(() => document.dispatchEvent(new Event('visibilitychange')));
        await emptyPage.waitForFunction(() => document.querySelector('[data-workflow-graph]').hidden);
        assert.equal(await emptyPage.locator('[data-workflow-graph]').isVisible(), false);
        await emptyPage.unroute('**/progress.json');
        await emptyPage.evaluate(() => document.dispatchEvent(new Event('visibilitychange')));
        await emptyPage.waitForFunction(() => !document.querySelector('[data-workflow-graph]').hidden);
        assert.equal(await emptyPage.locator('[data-workflow-graph]').isVisible(), true);
        await editor.close();

        // JavaScript-enhanced path: click the real decision form, observe the
        // live owner refresh, then verify stale and invalid posts stay rejected.
        const attentionPage = await context.newPage();
        await attentionPage.goto(base + '/task/UI-38/progress');
        await attentionPage.waitForFunction(() => document.querySelector('[data-workflow-live-status]').textContent === 'Live workflow updates connected.');
        assert.equal(await attentionPage.locator('[data-workflow-graph-attention]').getAttribute('data-workflow-graph-attention'), 'clarification_required');
        assert.match(await attentionPage.locator('[data-workflow-graph-attention]').textContent(), /clarification required/);
        const attentionForm = attentionPage.locator('form[action="/task/UI-38/attention"]');
        assert.equal(await attentionForm.count(), 1);
        assert.equal(await attentionPage.getByText('Browser fixture needs a human clarification.').count(), 1);
        const attentionId = await attentionForm.locator('[name="attention_id"]').inputValue();
        const attentionCsrf = await attentionForm.locator('[name="_csrf"]').inputValue();
        const pending = await (await context.request.get(base + '/task/UI-38/progress.json')).json();
        assert.equal(pending.has_human_decision, true);
        assert.ok(pending.decision_html.includes(attentionId));

        const rejected = await context.request.post(base + '/task/UI-38/attention', {
            form: { _csrf: 'invalid', attention_id: attentionId, actor: 'browser-human' },
            maxRedirects: 0
        });
        assert.equal(rejected.status(), 400);
        assert.equal(await attentionForm.count(), 1);

        await attentionForm.locator('[name="actor"]').fill('browser-human');
        await attentionForm.getByRole('button', { name: 'Resolve Attention' }).click();
        await attentionPage.waitForFunction(() =>
            !document.querySelector('form[action="/task/UI-38/attention"]') &&
            !document.querySelector('[data-workflow-graph-attention]'), null, { timeout: 15000 });
        const resolved = await (await context.request.get(base + '/task/UI-38/progress.json')).json();
        assert.equal(resolved.has_human_decision, false);
        assert.ok(!resolved.decision_html.includes(attentionId));

        const stale = await context.request.post(base + '/task/UI-38/attention', {
            form: { _csrf: attentionCsrf, attention_id: attentionId, actor: 'browser-human' },
            maxRedirects: 0
        });
        assert.equal(stale.status(), 400);
        await attentionPage.reload();
        assert.equal(await attentionPage.locator('form[action="/task/UI-38/attention"]').count(), 0);
        assert.equal(await attentionPage.locator('[data-task-decision-link] a').count(), 0);
        assert.equal(await attentionPage.locator('[data-workflow-graph-attention]').count(), 0);
        await attentionPage.close();

        // Replay: every step marks what the accepted result at that place names, and "Now" returns to the present.
        const graphPage = await context.newPage();
        await graphPage.goto(base + '/task/UI-40/progress');
        await graphPage.click('[data-workspace-tab="steps"]');
        const legend = await graphPage.locator('.workflow-graph__legend').innerText();
        for (const text of ['taken by the Run', 'allowed by the plan, not taken', 'Review round · any order', 'way back to an earlier stage', 'done', 'current', 'waiting', 'pending']) {
            assert.match(legend, new RegExp(text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')));
        }
        if (await graphPage.locator('.wf-route--human').count() > 0) {
            assert.match(legend, /human decision/);
            assert.notEqual(
                await graphPage.locator('.wf-route--human path').first().evaluate((path) => getComputedStyle(path).stroke),
                await graphPage.locator('.wf-route--possible:not(.wf-route--human) path').first().evaluate((path) => getComputedStyle(path).stroke),
                'a human-only route is drawn in a different colour from other unused routes',
            );
        }
        assert.deepEqual(await graphPage.locator('.wf-route__head').evaluateAll((heads) => [...new Set(heads.map((head) => getComputedStyle(head).stroke))]), ['none'], 'an arrowhead has no outline');
        const replay = (name) => graphPage.locator('[data-wf-replay="' + name + '"]');
        const marked = (kind) => graphPage.locator('[data-wf-route].' + kind).evaluateAll((lines) => lines.map((line) => line.getAttribute('data-wf-route')));
        const results = await graphPage.locator('[data-workflow-transitions] > li').evaluateAll((items) => items.map((item) => ({
            stage: item.getAttribute('data-wf-stage'), routes: (item.getAttribute('data-wf-routes') || '').split(' ').filter(Boolean)
        })));
        assert.ok(results.some((result) => result.routes.length === 0), 'a verdict that waits for the other review takes no route');
        await replay('back').click();
        for (let left = results.length - 1; left > 0; left--) { await replay('back').click(); }
        assert.ok(await replay('back').isDisabled());
        assert.deepEqual(await marked('is-visited'), []);
        // At the start of a replay the kinds of routes still look as the legend shows them.
        const colours = await graphPage.evaluate(() => {
            const colour = (element, property) => getComputedStyle(element)[property];
            const forward = document.querySelector('.wf-route--possible:not(.wf-route--back)');
            const back = document.querySelector('.wf-route--back');
            const read = (route) => [colour(route.querySelector('path'), 'stroke'), colour(route.querySelector('.wf-route__head'), 'fill')];
            const key = (name) => {
                const probe = document.body.appendChild(document.createElement('i'));
                probe.style.color = 'var(' + name + ')';
                const value = colour(probe, 'color');
                probe.remove();
                return value;
            };
            const result = { back: read(back), soft: key('--ink-soft'), attention: key('--attention') };
            forward.classList.add('wf-route--human');
            result.human = read(forward);
            forward.classList.remove('wf-route--human');
            return result;
        });
        assert.deepEqual(colours.back, [colours.soft, colours.soft]);
        assert.deepEqual(colours.human, [colours.attention, colours.attention]);
        const seen = new Set();
        for (const result of results) {
            await replay('next').click();
            result.routes.forEach((route) => seen.add(route));
            assert.deepEqual((await marked('is-active')).sort(), result.routes.slice().sort());
            assert.deepEqual((await marked('is-visited')).sort(), [...seen].sort());
            assert.equal(await graphPage.locator('[data-wf-node].is-active').getAttribute('data-wf-node'), result.stage);
        }
        assert.ok(await replay('next').isDisabled());
        assert.deepEqual((await marked('wf-route--taken')).sort(), [...seen].sort(), 'the end of the replay is the drawn present');
        await replay('play').click();
        await graphPage.waitForFunction(() => document.querySelectorAll('.wf-route.is-visited').length > 0);
        await replay('play').click();
        const paused = await marked('is-visited');

        // A stage opens by keyboard; it, the replay position and the focus survive a refresh with a changed graph.
        const build = graphPage.locator('[data-wf-node="build"]');
        await build.focus();
        await graphPage.keyboard.press('Enter');
        assert.ok(await graphPage.locator('[data-workflow-inspector]').getByText('build', { exact: true }).first().isVisible());
        const graphDigest = await graphPage.locator('[data-workflow-graph-view]').getAttribute('data-graph-digest');
        execFileSync('php', [path.join(__dirname, 'workflow-live-fixture.php'), projectRoot, 'advance'], { stdio: 'inherit' });
        await graphPage.evaluate(() => document.dispatchEvent(new Event('visibilitychange')));
        await graphPage.waitForFunction((digest) => document.querySelector('[data-workflow-graph-view]').getAttribute('data-graph-digest') !== digest, graphDigest, { timeout: 15000 });
        assert.deepEqual(await marked('is-visited'), paused);
        assert.equal(await build.getAttribute('aria-pressed'), 'true');
        assert.equal(await graphPage.evaluate(() => document.activeElement.getAttribute('data-wf-node')), 'build');
        assert.notEqual(await build.locator('rect').evaluate((rect) => getComputedStyle(rect).stroke),
            await graphPage.locator('[data-wf-node="verify"] rect').evaluate((rect) => getComputedStyle(rect).stroke), 'the focused stage shows during a replay');

        // Changed answers of the same endpoint: what the reader does stays, unless the Run is another one.
        const current = await (await context.request.get(base + '/task/UI-40/progress.json')).json();
        let digit = 0;
        const answer = async (change) => {
            const digest = String(digit++).repeat(64);
            await graphPage.unroute('**/progress.json');
            await graphPage.route('**/progress.json', (route) => route.fulfill({ json: { ...current, graph_html: change(current.graph_html), graph_digest: digest } }));
            await graphPage.evaluate(() => document.dispatchEvent(new Event('visibilitychange')));
            await graphPage.waitForFunction((value) => document.querySelector('[data-workflow-graph-view]').getAttribute('data-graph-digest') === value, digest, { timeout: 15000 });
        };
        const same = (html) => html;
        await graphPage.setViewportSize({ width: 420, height: 900 });
        const scroll = graphPage.locator('[data-workflow-scroll]');
        await scroll.evaluate((box) => { box.scrollLeft = box.scrollWidth; });
        const scrolled = await scroll.evaluate((box) => box.scrollLeft);
        assert.ok(scrolled > 0);
        await answer(same);
        assert.equal(await scroll.evaluate((box) => box.scrollLeft), scrolled, 'a paused replay does not scroll back on a refresh');
        assert.deepEqual(await marked('is-visited'), paused);
        for (const part of ['[data-workflow-history] > summary', '[data-workflow-scroll]']) {
            await graphPage.locator(part).focus();
            await answer(same);
            assert.ok(await graphPage.locator(part).evaluate((element) => element === document.activeElement), part + ' keeps the focus');
        }
        await answer((html) => html.replace(/data-workflow-run="[^"]*"/, 'data-workflow-run="run:another"'));
        assert.equal(await graphPage.locator('svg.wf-graph.is-replay, .wf-node.is-selected').count(), 0, 'another Run starts fresh');
        await answer(same);
        await replay('back').click();
        assert.ok(await graphPage.locator('[data-workflow-replay-status]').isVisible());
        await answer(() => '<p data-workflow-graph-unreadable>unreadable</p>');
        assert.equal(await graphPage.locator('[data-workflow-replay-status]').isVisible(), false);
        assert.equal(await graphPage.locator('[data-workflow-replay-status]').textContent(), '');
        await answer(same);
        await graphPage.unroute('**/progress.json');
        assert.equal(await graphPage.locator('svg.wf-graph.is-replay').count(), 0);
        assert.equal(await graphPage.locator('.wf-route--taken[data-wf-from="correctness-review"][data-wf-to="verify"]').count(), 1);
        assert.equal(await graphPage.locator('[data-wf-status="current"]').getAttribute('data-wf-node'), 'verify');
        await graphPage.close();
        await context.close();

        console.log('PASS: owner changes, Attention resolution (JS/no-JS/stale/CSRF), empty-to-live graph/recovery, graph replay and refresh, mobile graph, unavailable/retry');
    } finally {
        await browser.close();
    }
})().catch((error) => {
    console.error(error);
    process.exitCode = 1;
});
