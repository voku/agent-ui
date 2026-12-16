'use strict';

// End-to-end browser smoke: a real interactive shell can run an arbitrary
// installed CLI while preserving the task context and tmux process on reload.
const assert = require('node:assert/strict');
const crypto = require('node:crypto');
const fs = require('node:fs');
const net = require('node:net');
const os = require('node:os');
const path = require('node:path');
const { spawn, spawnSync } = require('node:child_process');
const { chromium } = require('playwright');

const repo = path.resolve(__dirname, '../..');
const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'agent-ui-shell-'));
const project = path.join(temp, 'project');
const script = path.join(__dirname, 'local-cockpit.cjs');
let transport;
let browser;
let session;

function command(name, args) {
    const result = spawnSync(name, args, { cwd: repo, encoding: 'utf8', timeout: 15000 });
    if (result.error) throw result.error;
    return result;
}
function tmux(args) {
    return command('tmux', ['-L', 'agent-ui', ...args]);
}
function pane(text) {
    return tmux(['capture-pane', '-p', '-J', '-t', '=' + session + ':']).stdout.includes(text);
}
function pid() {
    const result = tmux(['display-message', '-p', '-t', '=' + session + ':', '#{pane_pid}']);
    assert.equal(result.status, 0);
    return result.stdout.trim();
}
async function until(test, label, timeoutMs = 20000) {
    const end = Date.now() + timeoutMs;
    while (Date.now() < end) {
        if (await test()) return;
        await new Promise((resolve) => setTimeout(resolve, 100));
    }
    throw new Error('Timed out: ' + label);
}
function freePort() {
    return new Promise((resolve, reject) => {
        const listener = net.createServer();
        listener.once('error', reject);
        listener.listen(0, '127.0.0.1', () => {
            const port = listener.address().port;
            listener.close(() => resolve(port));
        });
    });
}
async function stopTransport() {
    if (!transport || transport.exitCode !== null || transport.signalCode !== null) return;
    const stopped = new Promise((resolve) => transport.once('exit', resolve));
    transport.kill('SIGTERM');
    await Promise.race([stopped, new Promise((_, reject) => setTimeout(() => reject(new Error('Transport shutdown timed out')), 7000))]);
}

async function run() {
    const waiting = process.env.COCKPIT_TEST_WAIT === '1';
    if (waiting) {
        const other = path.join(temp, 'refusal');
        const make = command('php', [path.join(repo, 'tools/rendered/workflow-live-fixture.php'), other]);
        assert.equal(make.status, 0, make.stderr);
        const wait = (...args) => command('php', [path.join(repo, 'bin/agent-ui'), 'session', 'wait', 'UI-36',
            '--root=' + other, '--timeout=1', ...args]);
        assert.equal(wait().status, 1, 'a revision is required');
        assert.equal(wait('--revision=2').status, 3, 'a different revision cannot release the host');
        assert.equal(wait('--revision=1').status, 2, 'pending approval times out');
        const rejected = spawnSync('php', [path.join(repo, 'vendor/bin/agent-loop'), 'workflow', 'reject',
            'UI-36', '--revision', '1', '--by', 'synthetic-fixture', '--reason', 'Exercise refusal'], { cwd: other });
        assert.equal(rejected.status, 0);
        assert.equal(wait('--revision=1').status, 3, 'rejection cannot release the host');
    }
    const fixture = command('php', [path.join(repo, 'tools/rendered/workflow-live-fixture.php'), project]);
    assert.equal(fixture.status, 0, fixture.stderr);
    // A Composer consumer has a project-local CLI, with no global agent-loop required.
    const binaries = path.join(project, 'vendor/bin');
    fs.mkdirSync(binaries, { recursive: true });
    fs.symlinkSync(path.join(repo, 'vendor/bin/agent-loop'), path.join(binaries, 'agent-loop'));
    fs.symlinkSync(path.join(repo, 'bin/agent-ui'), path.join(binaries, 'agent-ui'));
    fs.writeFileSync(path.join(project, '.gitignore'), '/vendor\n');
    fs.mkdirSync(path.join(project, 'bin'));
    fs.writeFileSync(path.join(project, 'bin/agy'),
        '#!/bin/sh\nprintf "GENERIC_CLI_TASK=%s\\n" "$AGENT_LOOP_TASK_ID"\n', { mode: 0o755 });
    // The real Loop front door inspects a real project, not just fake JSON.
    // Give it a committed baseline and let its own CLI decide permission.
    assert.equal(spawnSync('git', ['init', '-q'], { cwd: project }).status, 0);
    assert.equal(spawnSync('git', ['-c', 'user.name=Browser Test', '-c', 'user.email=browser@example.invalid',
        'add', '.'], { cwd: project }).status, 0);
    assert.equal(spawnSync('git', ['-c', 'user.name=Browser Test', '-c', 'user.email=browser@example.invalid',
        'commit', '-qm', 'test: task fixture baseline'], { cwd: project }).status, 0);


    const port = await freePort();
    transport = spawn(process.execPath, [script, '--root=' + project, '--task=UI-36', '--serve', '--port=' + port],
        { cwd: repo, stdio: ['ignore', 'pipe', 'pipe'] });
    let output = '';
    let errors = '';
    transport.stdout.on('data', (chunk) => { output += chunk; });
    transport.stderr.on('data', (chunk) => { errors += chunk; });
    await until(() => {
        if (transport.exitCode !== null) throw new Error('Transport exited: ' + errors);
        return output.includes('Normal terminal:');
    }, 'cockpit startup');
    session = output.match(/tmux session ([^;]+)/)[1];
    const accessUrl = output.match(/http:\/\/\S+/)[0];

    browser = await chromium.launch({ headless: true, args: ['--no-sandbox'],
        ...(process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH } : {}) });
    const page = await browser.newPage({ viewport: { width: 1500, height: 920 } });
    await page.goto(accessUrl);
    await page.waitForURL('**/task/UI-36/progress');
    await page.locator('[data-terminal-host]').selectOption('shell');
    assert.equal(tmux(['has-session', '-t', '=' + session]).status, 1, 'viewing does not start a shell');
    await page.locator('[data-terminal-start-button]').click();
    await until(() => tmux(['has-session', '-t', '=' + session]).status === 0, 'browser starts generic shell');
    const originalPid = pid();
    await page.locator('[data-terminal-state]').getByText('tmux session running (shell)').waitFor();
    const frame = page.frameLocator('[data-terminal-frame]');
    await frame.locator('.xterm-helper-textarea').waitFor({ timeout: 15000 });
    await frame.locator('.xterm-helper-textarea').focus();
    await page.keyboard.type('echo TASK_FROM_SHELL=$AGENT_LOOP_TASK_ID');
    await page.keyboard.press('Enter');
    await until(() => pane('TASK_FROM_SHELL=UI-36'), 'task environment');

    await page.keyboard.type('pwd');
    await page.keyboard.press('Enter');
    await until(() => pane(project), 'project working directory');

    // agy stands in for any future CLI. No provider integration or special
    // agent-ui executable allowlist is involved in invoking it from the shell.
    await page.keyboard.type('./bin/agy');
    await page.keyboard.press('Enter');
    await until(() => pane('GENERIC_CLI_TASK=UI-36'), 'arbitrary CLI inside shell');
    // Run the installed *real* agent-loop CLI via the browser's interactive
    // shell. This is not a mocked CLI response or a managed Runner launch.
    // Read the CLI's own JSON written from the PTY, never terminal text
    // interpreted as workflow authority. The browser UI uses its own owner
    // projection independently.
    const loopCli = path.join(repo, 'vendor/bin/agent-loop');
    assert.ok(fs.existsSync(loopCli), 'real agent-loop CLI installed by Composer');
    const shellArg = (value) => "'" + value.replace(/'/g, "'\\''") + "'";
    async function enterThroughBrowser(outputFile, inserted = false) {
        await frame.locator('.xterm-helper-textarea').focus();
        const input = (inserted ? '' : 'php ' + shellArg(loopCli) + ' enter UI-36') + ' --format=json > ' +
            shellArg(outputFile) + ' 2> ' + shellArg(outputFile + '.stderr');
        await page.keyboard.insertText(input);
        await page.keyboard.press('Enter');
        let payload;
        await until(() => {
            try {
                payload = JSON.parse(fs.readFileSync(outputFile, 'utf8'));
                return typeof payload.next_action_kind === 'string';
            } catch (_) { return false; }
        }, 'real Loop CLI JSON from browser terminal');
        return payload;
    }

    const before = await enterThroughBrowser(path.join(temp, 'loop-before.json'));
    assert.equal(before.mutation_ready, false, 'unapproved Contract cannot authorize implementation');
    assert.equal(before.next_action_kind, 'decision_required', 'real Loop requests a human Contract decision');
    const insert = page.locator('[data-terminal-insert-target="task-context-next"]');
    assert.equal(await insert.evaluate(button => button.hidden), true, 'a pending decision is not a shell command');
    const originalBrief = await page.locator('[data-workflow-brief]').getAttribute('data-brief-digest');
    assert.ok((await page.locator('[data-workflow-brief]').textContent()).includes('Not approved'));
    const resultFile = path.join(temp, 'loop-after.json');
    if (waiting) {
        const line = await page.locator('#wait-for-contract').textContent();
        assert.equal(line, 'vendor/bin/agent-ui session wait UI-36 --revision=1 && vendor/bin/agent-loop enter UI-36 --format=json');
        await frame.locator('.xterm-helper-textarea').focus();
        await page.keyboard.insertText(line + ' > ' + shellArg(resultFile));
        await page.keyboard.press('Enter');
        await until(() => pane('Waiting for UI-36 revision 1'), 'host waiting before browser approval');
        assert.equal(fs.existsSync(resultFile), false);
    }
    await page.evaluate(() => { window.__shellLifecycleMarker = 'same-document'; });
    await page.locator('[data-workflow-approval-form] input[name="actor"]').fill('browser-fixture-reviewer');
    await page.locator('[data-workflow-approval-form] button[type="submit"]').click();
    await page.waitForFunction((digest) => {
        const brief = document.querySelector('[data-workflow-brief]');
        return brief && brief.getAttribute('data-brief-digest') !== digest &&
            brief.textContent.includes('Approved revision 1');
    }, originalBrief, { timeout: 15000 });
    assert.equal(await page.evaluate(() => window.__shellLifecycleMarker), 'same-document');
    assert.equal(await page.locator('[data-workflow-approval-form]').count(), 0);
    assert.equal(pid(), originalPid, 'human decision does not restart the shell');

    let after;
    if (waiting) {
        // No keyboard input after the click. Only the pre-armed host re-enters.
        await until(() => {
            try { after = JSON.parse(fs.readFileSync(resultFile, 'utf8')); return true; }
            catch (_) { return false; }
        }, 'automatic re-entry on the approved revision');
    } else {
        const commandLine = 'vendor/bin/agent-loop enter UI-36';
        assert.equal(await page.locator('[data-task-next-action]').textContent(), commandLine);
        await insert.click();
        await until(() => pane(commandLine), 'displayed command inserted into the existing shell');
        after = await enterThroughBrowser(resultFile, true);
    }
    assert.equal(after.mutation_ready, true, 'real Loop now authorizes in-scope host work');
    // Which non-human step follows (host work, or e.g. `pipeline status` for an execution
    // profile) is Loop's routing; the UI only checks that the human gate is gone.
    assert.notEqual(after.next_action_kind, 'decision_required', 'real Loop no longer asks a human after approval');
    assert.equal(pid(), originalPid, 'both CLI invocations reused the exact shell process');
    assert.ok((await page.locator('[data-workflow-brief]').textContent()).includes('Approved revision 1'));
    assert.ok((await page.locator('[data-workflow-brief]').textContent()).includes('Required validation'));


    const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGNQaLj/HwAEwgJ/1iyXeQAAAABJRU5ErkJggg==', 'base64');
    const csrf = await page.evaluate(async () => (await (await fetch('/_local/session')).json()).csrf);
    const noCsrf = await page.evaluate(async (bytes) => (await fetch('/_local/attachment', {
        method: 'POST', headers: { 'Content-Type': 'image/png', 'X-Agent-Ui-Csrf': 'wrong' },
        body: Uint8Array.from(bytes),
    })).status, [...png]);
    assert.equal(noCsrf, 403, 'image upload requires the session CSRF token');
    const malformed = await page.evaluate(async ({ token }) => (await fetch('/_local/attachment', {
        method: 'POST', headers: { 'Content-Type': 'image/png', 'X-Agent-Ui-Csrf': token },
        body: new Blob(['not actually PNG'], { type: 'image/png' }),
    })).status, { token: csrf });
    assert.equal(malformed, 415, 'fake image payload is not accepted');

    // Image attachment lives in the collapsed "Session tools" section.
    await page.locator('[data-terminal-tools] > summary').click();
    await page.locator('[data-terminal-image-file]').setInputFiles({
        name: 'screenshot.png', mimeType: 'image/png', buffer: png,
    });
    await until(async () => (await page.locator('[data-terminal-message]').textContent()).includes('Image path pasted'), 'file upload');
    const firstMessage = await page.locator('[data-terminal-message]').textContent();
    const imagePath = firstMessage.split('Image path pasted (not submitted): ')[1].trim();
    assert.ok(fs.existsSync(imagePath), 'uploaded image is available to the running agent');
    assert.deepEqual(fs.readFileSync(imagePath), png, 'image bytes are retained');
    await until(() => tmux(['capture-pane', '-p', '-J', '-t', '=' + session + ':']).stdout.includes(imagePath),
        'absolute image path pasted into terminal without pressing Enter');

    // Clipboard access is a user-gesture-only browser API. Chromium grants it
    // to the local test origin, then the button uses the same upload path.
    await page.context().grantPermissions(['clipboard-read', 'clipboard-write'],
        { origin: new URL(accessUrl).origin });
    await page.evaluate(async (encoded) => {
        const raw = atob(encoded);
        const bytes = Uint8Array.from(raw, (char) => char.charCodeAt(0));
        await navigator.clipboard.write([new ClipboardItem({
            'image/png': new Blob([bytes], { type: 'image/png' }),
        })]);
    }, png.toString('base64'));
    await page.locator('[data-terminal-image-clipboard]').click();
    await until(async () => {
        const text = await page.locator('[data-terminal-message]').textContent();
        return text.includes('Image path pasted') && text !== firstMessage;
    }, 'clipboard paste upload');
    const clipboardMessage = await page.locator('[data-terminal-message]').textContent();
    const clipboardPath = clipboardMessage.split('Image path pasted (not submitted): ')[1].trim();
    assert.ok(fs.existsSync(clipboardPath), 'clipboard image saved to private task storage');

    await page.reload();
    await frame.locator('.xterm-helper-textarea').waitFor({ timeout: 15000 });
    assert.equal(pid(), originalPid, 'reloading must not restart the shell');
    await page.locator('[data-terminal-toggle]').click();
    assert.equal(pid(), originalPid, 'disconnecting must not stop the shell');
    await page.locator('[data-terminal-toggle]').click();
    await frame.locator('.xterm-helper-textarea').waitFor({ timeout: 15000 });
    assert.equal(pid(), originalPid, 'reconnecting must not restart shell');

    const status = command(process.execPath, [script, '--root=' + project, '--task=UI-36', '--status', '--format=json']);
    assert.equal(status.status, 0, status.stderr);
    assert.deepEqual(JSON.parse(status.stdout), { state: 'session_running', host: 'shell' });

    page.once('dialog', (dialog) => dialog.accept());
    await page.locator('[data-terminal-stop]').click();
    await until(() => tmux(['has-session', '-t', '=' + session]).status !== 0, 'browser stops generic shell');
    assert.equal(fs.existsSync(imagePath), false, 'stopping the task cleans uploaded image');
    assert.equal(fs.existsSync(clipboardPath), false, 'stopping the task cleans pasted clipboard image');
    console.log('Real Loop CLI before/after HTML approval, generic shell, arbitrary CLI, images, clipboard, reconnect and stop passed.');
}

run().catch((error) => { console.error(error); process.exitCode = 1; }).finally(async () => {
    if (browser) await browser.close();
    await stopTransport();
    if (session) tmux(['kill-session', '-t', '=' + session]);
    fs.rmSync(temp, { recursive: true, force: true });
});
