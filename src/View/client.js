/* Progressive enhancement only: every command stays visible and selectable without it. */

/* The page language's translations of this script's English texts, which the layout
   renders as a JSON data block when the language has any. A text without one stays
   English. translate fills the values into the %s placeholders in order and returns
   plain text: callers write it with textContent or an attribute, never as HTML. */
var agentUiTexts = (function () {
    var block = document.getElementById('agent-ui-texts');
    if (!block) { return {}; }
    try {
        var texts = JSON.parse(block.textContent);
        return texts !== null && typeof texts === 'object' ? texts : {};
    } catch (error) {
        return {};
    }
}());
function translate(english) {
    var text = Object.prototype.hasOwnProperty.call(agentUiTexts, english) && typeof agentUiTexts[english] === 'string'
        ? agentUiTexts[english] : english;
    var values = Array.prototype.slice.call(arguments, 1);
    return text.replace(/%s/g, function () { return values.length ? String(values.shift()) : ''; });
}

function enhanceCopyButtons(root) {
    if (!navigator.clipboard) { return; }
    root.querySelectorAll('.copy').forEach(function (button) {
        if (button.dataset.copyReady === '1') { return; }
        button.dataset.copyReady = '1';
        var original = button.textContent;
        button.hidden = false;
        button.addEventListener('click', function () {
            var source = document.getElementById(button.dataset.copyTarget);
            if (!source || button.disabled) { return; }
            button.disabled = true;
            navigator.clipboard.writeText(source.textContent.trim()).then(function () {
                button.textContent = translate('Copied');
                button.dataset.copied = '1';
                setTimeout(function () {
                    button.textContent = original;
                    delete button.dataset.copied;
                    button.disabled = false;
                }, 1500);
            }, function () {
                button.textContent = original;
                delete button.dataset.copied;
                button.disabled = false;
            });
        });
    });
}
enhanceCopyButtons(document);

/* Workflow graph: selection and replay on top of the SVG the server draws.
 *
 * The drawing, its routes and the list of accepted results come from agent-loop
 * through the page; this script only marks parts of them. A replay step marks the
 * routes the result at that place of the list names, and never computes a route. */
(function () {
    var container = document.querySelector('[data-workflow-graph]');
    if (!container) { return; }
    var view = container.querySelector('[data-workflow-graph-view]');
    var tools = container.querySelector('[data-workflow-tools]');
    var status = container.querySelector('[data-workflow-replay-status]');
    var inspector = container.querySelector('[data-workflow-inspector]');
    if (!view || !tools || !status || !inspector) { return; }

    var STEP_MS = 1400;
    var step = null; // null shows the present; a number is the count of replayed results
    var timer = null;
    var selected = null;

    function svg() { return view.querySelector('svg.wf-graph'); }
    function results() { return Array.prototype.slice.call(view.querySelectorAll('[data-workflow-transitions] > li')); }
    function nodes() { return Array.prototype.slice.call(view.querySelectorAll('[data-wf-node]')); }
    function routes() { return Array.prototype.slice.call(view.querySelectorAll('[data-wf-route]')); }
    function button(name) { return tools.querySelector('[data-wf-replay="' + name + '"]'); }
    function numbersOf(result) {
        var value = result.getAttribute('data-wf-routes') || '';
        return value === '' ? [] : value.split(' ');
    }

    function drawStep() {
        var graph = svg();
        if (!graph) {
            status.hidden = true;
            status.textContent = '';
            return;
        }
        var list = results();
        var replayed = step === null ? [] : list.slice(0, step);
        var last = replayed.length ? replayed[replayed.length - 1] : null;
        var taken = Object.create(null);
        var visited = Object.create(null);
        replayed.forEach(function (result) {
            visited[result.getAttribute('data-wf-stage')] = true;
            numbersOf(result).forEach(function (number) { taken[number] = true; });
        });
        var active = last ? numbersOf(last) : [];
        graph.classList.toggle('is-replay', step !== null);
        routes().forEach(function (route) {
            var number = route.getAttribute('data-wf-route');
            route.classList.toggle('is-visited', taken[number] === true);
            route.classList.toggle('is-active', active.indexOf(number) !== -1);
        });
        nodes().forEach(function (node) {
            var id = node.getAttribute('data-wf-node');
            node.classList.toggle('is-visited', visited[id] === true);
            node.classList.toggle('is-active', last !== null && last.getAttribute('data-wf-stage') === id);
        });
        list.forEach(function (result) {
            if (result === last) { result.setAttribute('aria-current', 'step'); }
            else { result.removeAttribute('aria-current'); }
        });
        status.hidden = step === null;
        status.textContent = step === null ? '' : (last === null
            ? translate('Start of the Run')
            : translate('Result %s of %s:', step, list.length) + ' ' + last.textContent.trim());
        button('back').disabled = step === 0 || list.length === 0;
        button('next').disabled = step === null || step >= list.length;
        button('now').disabled = step === null;
        button('play').textContent = timer === null ? translate('Replay') : translate('Pause');
    }

    /* A step of the replay, unlike a refresh, moves the graph to the stage it is about. */
    function showStep() {
        drawStep();
        var last = step ? results()[step - 1] : null;
        if (last) { reveal(last.getAttribute('data-wf-stage')); }
    }

    /* Scroll only the graph itself, never the page the reader is on. */
    function reveal(id) {
        var scroll = view.querySelector('[data-workflow-scroll]');
        var node = nodes().filter(function (item) { return item.getAttribute('data-wf-node') === id; })[0];
        if (!scroll || !node) { return; }
        var outer = scroll.getBoundingClientRect();
        var inner = node.getBoundingClientRect();
        if (inner.left < outer.left || inner.right > outer.right) {
            scroll.scrollLeft += inner.left - outer.left - (outer.width - inner.width) / 2;
        }
    }

    function stop() {
        window.clearInterval(timer);
        timer = null;
    }

    function advance() {
        if (step === null || step >= results().length) { stop(); }
        else {
            step++;
            if (step >= results().length) { stop(); }
        }
        showStep();
    }

    tools.addEventListener('click', function (event) {
        var target = event.target instanceof Element ? event.target.closest('[data-wf-replay]') : null;
        if (!target) { return; }
        var action = target.getAttribute('data-wf-replay');
        var total = results().length;
        if (action === 'play' && timer === null) {
            if (step === null || step >= total) { step = 0; }
            timer = window.setInterval(advance, STEP_MS);
        } else {
            stop();
            if (action === 'back') { step = step === null ? total - 1 : Math.max(0, step - 1); }
            if (action === 'next' && step !== null) { step = Math.min(total, step + 1); }
            if (action === 'now') { step = null; }
        }
        showStep();
    });

    function select(id) {
        selected = id;
        var detail = id === null ? null : Array.prototype.slice.call(view.querySelectorAll('[data-wf-detail]')).filter(function (item) {
            return item.getAttribute('data-wf-detail') === id;
        })[0];
        if (!detail) { selected = null; }
        nodes().forEach(function (node) {
            var chosen = selected !== null && node.getAttribute('data-wf-node') === selected;
            node.classList.toggle('is-selected', chosen);
            if (node.hasAttribute('role')) { node.setAttribute('aria-pressed', chosen ? 'true' : 'false'); }
        });
        routes().forEach(function (route) {
            route.classList.toggle('is-selected', selected !== null && route.getAttribute('data-wf-from') === selected);
        });
        inspector.hidden = selected === null;
        inspector.replaceChildren();
        if (detail) { inspector.appendChild(detail.cloneNode(true)); }
    }

    function stageOf(target) {
        var node = target instanceof Element ? target.closest('[data-wf-node]') : null;
        return node ? node.getAttribute('data-wf-node') : '';
    }
    view.addEventListener('click', function (event) {
        var id = stageOf(event.target);
        if (id !== '') { select(id === selected ? null : id); }
    });
    view.addEventListener('keydown', function (event) {
        if (event.key !== 'Enter' && event.key !== ' ') { return; }
        var id = stageOf(event.target);
        if (id === '') { return; }
        event.preventDefault();
        select(id === selected ? null : id);
    });

    /* The stages become buttons only here, where something answers them. */
    function enhance() {
        nodes().forEach(function (node) {
            if (node.getAttribute('data-wf-node') === '') { return; }
            node.setAttribute('role', 'button');
            node.setAttribute('tabindex', '0');
        });
        var total = results().length;
        tools.hidden = !svg() || total === 0;
        if (tools.hidden) { stop(); step = null; }
        if (step !== null && step > total) { step = total; }
        select(selected);
        drawStep();
    }
    enhance();

    /* The graph can sit in a closed panel, where nothing has a size. It shows the
       open stage as soon as it can be seen, and leaves later scrolling alone. */
    var placed = false;
    function place() {
        if (placed || view.getBoundingClientRect().width === 0 || !svg()) { return; }
        placed = true;
        var current = view.querySelector('[data-wf-status="current"], [data-wf-status="waiting"]');
        if (current && step === null) { reveal(current.getAttribute('data-wf-node')); }
    }
    place();
    if (window.ResizeObserver) { new ResizeObserver(place).observe(view); }

    /* What the keyboard can be on inside the drawing, as a selector that finds it again. */
    function focusedPart() {
        var active = document.activeElement;
        if (!active || !view.contains(active)) { return null; }
        if (active.hasAttribute('data-wf-node')) { return '[data-wf-node="' + CSS.escape(active.getAttribute('data-wf-node')) + '"]'; }
        if (active.hasAttribute('data-workflow-scroll')) { return '[data-workflow-scroll]'; }
        return active.matches('[data-workflow-history] > summary') ? '[data-workflow-history] > summary' : null;
    }
    function runOf(scroll) { return scroll ? scroll.getAttribute('data-workflow-run') : null; }

    /* A refresh replaces the drawing. What the reader did with it stays: the replay
       position, the selected stage, the scroll position, the focus and the open list.
       A position in one Run means nothing in the next, so another Run starts fresh. */
    document.addEventListener('agent-ui:workflow-graph', function (event) {
        container.hidden = event.detail.empty;
        if (view.getAttribute('data-graph-digest') === event.detail.digest) { return; }
        var scroll = view.querySelector('[data-workflow-scroll]');
        var history = view.querySelector('[data-workflow-history]');
        var left = scroll ? scroll.scrollLeft : null;
        var open = history ? history.open : false;
        var focused = focusedPart();
        var run = runOf(scroll);
        view.innerHTML = event.detail.html;
        view.setAttribute('data-graph-digest', event.detail.digest);
        scroll = view.querySelector('[data-workflow-scroll]');
        history = view.querySelector('[data-workflow-history]');
        if (runOf(scroll) !== run) {
            stop();
            step = null;
            selected = null;
            placed = false;
        } else if (view.getBoundingClientRect().width === 0) { placed = false; }
        else if (scroll && left !== null) { scroll.scrollLeft = left; }
        place();
        if (history) { history.open = open; }
        enhance();
        var target = focused === null ? null : view.querySelector(focused);
        if (target) { target.focus({ preventScroll: true }); }
    });
}());

/* Refresh the Loop projection without navigating away from the current graph.
 * A failed refresh leaves the last rendered state visible and labels it stale. */
(function () {
    var live = document.querySelector('[data-workflow-live]');
    if (!live) { return; }
    var url = live.getAttribute('data-progress-url');
    var taskId = live.getAttribute('data-task-id');
    var status = live.querySelector('[data-workflow-live-status]');
    var retry = live.querySelector('[data-workflow-live-retry]');
    var decision = document.querySelector('[data-workflow-decision]');
    var brief = document.querySelector('[data-workflow-brief]');
    var empty = document.querySelector('[data-progress-empty]');
    var details = document.querySelector('[data-progress-details]');
    var list = document.querySelector('[data-progress-list]');
    if (!url || !taskId || !status || !retry || !decision || !brief || !empty || !details || !list) { return; }

    status.hidden = false;
    status.textContent = translate('Connecting to live workflow updates…');
    if (typeof window.fetch !== 'function') {
        status.textContent = translate('Live updates are unavailable in this browser. Reload for the current workflow.');
        return;
    }

    var timer = null;
    var inFlight = false;
    var failures = 0;
    var currentState = '';
    var lastSteps = null;

    function text(selector, value) {
        var element = document.querySelector(selector);
        if (element) { element.textContent = value; }
    }

    function pill(selector, label, tone) {
        var element = document.querySelector(selector);
        if (!element) { return; }
        if (['ok', 'attention', 'blocked', 'neutral'].indexOf(tone) === -1) { tone = 'neutral'; }
        element.textContent = label;
        element.className = 'pill pill--' + tone;
    }

    function validSnapshot(value) {
        if (!value || value.schema_version !== 1 || value.task_id !== taskId ||
            !Array.isArray(value.steps) || value.steps.length > 100 ||
            typeof value.has_human_decision !== 'boolean' ||
            typeof value.decision_html !== 'string' ||
            typeof value.decision_digest !== 'string' || !/^[a-f0-9]{64}$/.test(value.decision_digest) ||
            typeof value.brief_html !== 'string' ||
            typeof value.brief_digest !== 'string' || !/^[a-f0-9]{64}$/.test(value.brief_digest) ||
            typeof value.graph_html !== 'string' ||
            typeof value.graph_digest !== 'string' || !/^[a-f0-9]{64}$/.test(value.graph_digest)) { return false; }
        var fields = ['state', 'state_label', 'state_tone', 'next_action', 'next_action_kind',
            'next_action_kind_label', 'next_action_kind_tone', 'next_action_hint'];
        if (!fields.every(function (field) { return typeof value[field] === 'string'; })) { return false; }
        var seen = Object.create(null);
        return value.steps.every(function (step) {
            if (!step || typeof step.id !== 'string' || step.id === '' || seen[step.id] ||
                typeof step.label !== 'string' || typeof step.status !== 'string' ||
                typeof step.status_label !== 'string' || typeof step.owner !== 'string' ||
                (step.reason !== null && typeof step.reason !== 'string')) { return false; }
            seen[step.id] = true;
            return true;
        });
    }

    function renderSteps(steps) {
        empty.hidden = steps.length !== 0;
        details.hidden = steps.length === 0;
        var fragment = document.createDocumentFragment();
        steps.forEach(function (step, index) {
            var item = document.createElement('li');
            item.id = 'step-panel-' + index;
            item.className = 'panel' + (step.status === 'blocked' ? ' panel--danger' :
                (step.status === 'current' ? ' panel--attention' : ''));
            item.style.margin = '0';
            var head = document.createElement('div');
            head.className = 'action__head';
            var left = document.createElement('div');
            left.style.cssText = 'display:flex;gap:10px;align-items:center;min-width:0';
            var number = document.createElement('span');
            number.className = 'mono small faint';
            number.textContent = String(index + 1);
            var label = document.createElement('strong');
            label.textContent = step.label;
            var state = document.createElement('span');
            var tone = step.status === 'done' ? 'ok' : (step.status === 'current' ? 'attention' :
                (step.status === 'blocked' ? 'blocked' : 'neutral'));
            state.className = 'pill pill--' + tone;
            state.textContent = step.status_label;
            left.append(number, label, state);
            var owner = document.createElement('span');
            owner.className = 'small faint';
            owner.textContent = translate('owner: %s', step.owner);
            head.append(left, owner);
            item.appendChild(head);
            if (step.reason !== null) {
                var reason = document.createElement('p');
                reason.className = 'note';
                reason.style.marginTop = '8px';
                reason.textContent = step.reason;
                item.appendChild(reason);
            }
            fragment.appendChild(item);
        });
        list.replaceChildren(fragment);
    }

    function applySnapshot(snapshot) {
        pill('[data-progress-state]', snapshot.state_label, snapshot.state_tone);
        pill('[data-task-workflow-state]', snapshot.state_label, snapshot.state_tone);
        pill('[data-task-next-kind]', snapshot.next_action_kind_label, snapshot.next_action_kind_tone);
        text('[data-task-next-hint]', snapshot.next_action_hint);
        text('[data-task-next-action]', snapshot.next_action);

        var decisionSlot = document.querySelector('[data-task-decision-slot]');
        var commandPanel = document.querySelector('[data-task-command]');
        // Respect manual disclosure across polls. Change the default only on a decision transition.
        if (commandPanel && decisionSlot && Boolean(decisionSlot.querySelector('[data-task-decision-link]')) !== snapshot.has_human_decision) {
            commandPanel.open = !snapshot.has_human_decision;
        }
        if (decisionSlot) {
            var decisionLink = decisionSlot.querySelector('[data-task-decision-link]');
            if (snapshot.has_human_decision && !decisionLink) {
                decisionLink = document.createElement('p');
                decisionLink.className = 'task-context__decision';
                decisionLink.setAttribute('data-task-decision-link', '');
                var decisionAnchor = document.createElement('a');
                decisionAnchor.className = 'btn btn--primary';
                decisionAnchor.setAttribute('href', '/task/' + encodeURIComponent(taskId));
                decisionAnchor.hash = 'decision';
                decisionAnchor.textContent = translate('Go to the decision agent-loop is waiting for');
                decisionLink.appendChild(decisionAnchor);
                decisionSlot.appendChild(decisionLink);
            } else if (!snapshot.has_human_decision && decisionLink) {
                decisionLink.remove();
            }
        }

        if (brief.getAttribute('data-brief-digest') !== snapshot.brief_digest) {
            // The Loop-backed briefing is server-rendered. No agent transcript
            // or client-derived lifecycle state is introduced by this refresh.
            brief.innerHTML = snapshot.brief_html;
            // A previously rendered resume control could start local verification.
            var runnerControls = document.querySelector('[data-managed-runner]');
            if (runnerControls && brief.querySelector('[data-pending-publication]')) {
                runnerControls.remove();
            }
            brief.setAttribute('data-brief-digest', snapshot.brief_digest);
        }

        if (decision.getAttribute('data-decision-digest') !== snapshot.decision_digest) {
            // This fragment is rendered and escaped by the same server template as the initial page.
            // Keep what the human typed and the last owner message across a
            // re-render, but only into the same decision: the key includes the
            // owner identity carried in hidden fields (revision, attempt, HEAD,
            // decision kind, …). A draft for an older decision is never moved
            // into a newer one.
            function formKey(form) {
                var identity = [];
                form.querySelectorAll('input[type="hidden"][name]').forEach(function (field) {
                    if (field.name !== '_csrf' && field.name !== 'return_to') { identity.push(field.name + '=' + field.value); }
                });
                identity.sort();
                return (form.getAttribute('action') || '') + '|' + identity.join('&');
            }
            // The complete earlier text, read-only, so nothing the human wrote
            // is lost (fields allow up to 4000 bytes). It is never submitted.
            function showDraft(status, text) {
                var copy = document.createElement('textarea');
                copy.readOnly = true;
                copy.rows = 3;
                copy.className = 'decision-draft';
                copy.setAttribute('aria-label', translate('Your earlier text (not submitted)'));
                copy.value = text;
                status.insertAdjacentElement('afterend', copy);
            }
            var kept = {};
            var byAction = {};
            decision.querySelectorAll('form').forEach(function (form) {
                if (form.dataset.recorded === '1') { return; }
                var fields = {};
                var typed = [];
                form.querySelectorAll('textarea[name], input[name]:not([type="hidden"])').forEach(function (field) {
                    if (field.value === '') { return; }
                    fields[field.name] = field.value;
                    if (!field.hasAttribute('data-remember-actor')) { typed.push(field.value); }
                });
                // A read-only earlier draft from a previous re-render stays too.
                var drafts = [];
                form.querySelectorAll('textarea.decision-draft').forEach(function (draft) {
                    if (draft.value !== '') { typed.push(draft.value); drafts.push(draft.value); }
                });
                var status = form.querySelector('[data-workflow-approval-status]');
                var message = status && !status.hidden ? (status.getAttribute('data-owner-message') || '') : '';
                kept[formKey(form)] = { fields: fields, status: message, drafts: drafts };
                var action = form.getAttribute('action') || '';
                if (message !== '' || typed.length) { byAction[action] = { status: message, typed: typed }; }
            });
            decision.innerHTML = snapshot.decision_html;
            decision.setAttribute('data-decision-digest', snapshot.decision_digest);
            decision.querySelectorAll('form').forEach(function (form) {
                var status = form.querySelector('[data-workflow-approval-status]');
                var previous = kept[formKey(form)];
                if (!previous) {
                    // The decision changed (new revision, moved HEAD, …). Nothing
                    // is carried into it, but the owner's refusal and the text
                    // the human wrote stay visible, read-only.
                    var earlier = byAction[form.getAttribute('action') || ''];
                    if (status && earlier) {
                        var parts = [];
                        if (earlier.status) { parts.push(earlier.status); }
                        parts.push(translate('The owner state changed, so this form shows the current decision and nothing was carried over.'));
                        status.hidden = false;
                        if (earlier.status) { status.setAttribute('data-owner-message', earlier.status); }
                        status.textContent = parts.join(' ');
                        if (earlier.typed.length) { showDraft(status, earlier.typed.join('\n\n')); }
                        var details = form.closest('details');
                        if (details) { details.open = true; }
                    }
                    return;
                }
                Object.keys(previous.fields).forEach(function (name) {
                    var field = form.querySelector('[name="' + name.replace(/"/g, '') + '"]:not([type="hidden"])');
                    if (field && field.value === '') { field.value = previous.fields[name]; }
                });
                if (status && previous.drafts.length) { showDraft(status, previous.drafts.join('\n\n')); }
                if (status && previous.status) {
                    status.hidden = false;
                    status.setAttribute('data-owner-message', previous.status);
                    status.textContent = previous.status;
                    var openDetails = form.closest('details');
                    if (openDetails) { openDetails.open = true; }
                }
            });
            /* The owner decision card carries Copy buttons that ship hidden. */
            enhanceCopyButtons(decision);
            document.dispatchEvent(new CustomEvent('agent-ui:content-inserted', { detail: { root: decision } }));
        }

        var serializedSteps = JSON.stringify(snapshot.steps);
        if (serializedSteps !== lastSteps) {
            renderSteps(snapshot.steps);
            document.dispatchEvent(new CustomEvent('agent-ui:workflow-progress', { detail: { steps: snapshot.steps } }));
            lastSteps = serializedSteps;
        }
        document.dispatchEvent(new CustomEvent('agent-ui:workflow-graph', {
            detail: { html: snapshot.graph_html, digest: snapshot.graph_digest, empty: snapshot.steps.length === 0 }
        }));
        document.dispatchEvent(new CustomEvent('agent-ui:human-decision', { detail: { waiting: snapshot.has_human_decision === true } }));
        currentState = snapshot.state;
    }

    function schedule(delay) {
        window.clearTimeout(timer);
        timer = window.setTimeout(poll, delay);
    }

    function poll() {
        if (inFlight) { return; }
        inFlight = true;
        var controller = typeof AbortController === 'function' ? new AbortController() : null;
        var deadline = controller ? window.setTimeout(function () { controller.abort(); }, 10000) : null;
        var options = { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } };
        if (controller) { options.signal = controller.signal; }
        window.fetch(url, options).then(function (response) {
            if (!response.ok) { throw new Error('Workflow refresh failed.'); }
            return response.json();
        }).then(function (snapshot) {
            if (!validSnapshot(snapshot)) { throw new Error('Invalid workflow projection.'); }
            applySnapshot(snapshot);
            failures = 0;
            status.textContent = translate('Live workflow updates connected.');
            retry.hidden = true;
        }).catch(function () {
            failures++;
            status.textContent = translate('Live updates unavailable. Showing the last loaded workflow state.');
            retry.hidden = false;
        }).then(function () {
            if (deadline !== null) { window.clearTimeout(deadline); }
            inFlight = false;
            var delay = document.hidden || currentState === 'complete'
                ? 30000
                : (failures > 0 ? Math.min(30000, 4000 * failures) : 4000);
            schedule(delay);
        });
    }

    document.addEventListener('agent-ui:workflow-refresh-request', function () {
        window.clearTimeout(timer);
        if (inFlight) { schedule(500); }
        else { poll(); }
    });

    // One deliberate human click; never infer approval from a progress update.
    // The existing server route owns CSRF, exact revision checks and the
    // actual workflow mutation. Progressive enhancement keeps no-JS POSTs.
    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-workflow-decision-form') ||
            typeof FormData !== 'function' || typeof URLSearchParams !== 'function') { return; }
        event.preventDefault();
        if (form.dataset.pending === '1') { return; }
        form.dataset.pending = '1';
        var button = form.querySelector('button[type="submit"]');
        var feedback = form.querySelector('[data-workflow-approval-status]');
        if (button) { button.disabled = true; }
        if (feedback) { feedback.hidden = false; feedback.textContent = translate('Recording this exact owner decision…'); }
        window.fetch(form.action, {
            method: 'POST',
            credentials: 'same-origin',
            cache: 'no-store',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams(new FormData(form)).toString()
        }).then(function (response) {
            var destination = new URL(response.url);
            if (!response.ok && response.redirected) {
                // The POST was answered with a redirect; whether the owner
                // recorded it is only known from the refreshed owner state.
                throw new Error(translate('The decision response could not be confirmed. Check the refreshed owner state before retrying.'));
            }
            if (!response.ok && typeof DOMParser === 'function') {
                // Show the owner's own refusal (stale revision, moved HEAD, …)
                // instead of a generic failure. Text only; never HTML.
                return response.text().then(function (html) {
                    var node = new DOMParser().parseFromString(html, 'text/html').querySelector('[data-error-message]');
                    var detail = node ? node.textContent.trim().slice(0, 400) : '';
                    throw new Error(response.status < 500
                        ? translate('%s Nothing was recorded; the workspace is refreshing.', detail || translate('Decision was not confirmed.'))
                        : translate('%s Check the refreshed owner state before retrying.', detail || translate('Decision was not confirmed.')));
                });
            }
            if (!response.ok || !response.redirected || destination.origin !== window.location.origin ||
                destination.pathname !== window.location.pathname) {
                throw new Error(translate('Decision was not confirmed. Reload the current owner state before retrying.'));
            }
            // This form's text is now recorded owner state, never a draft for
            // whatever decision the refresh shows next.
            form.dataset.recorded = '1';
            if (feedback) { feedback.textContent = translate('Recorded by agent-loop. Refreshing owner state…'); }
            document.dispatchEvent(new Event('agent-ui:workflow-refresh-request'));
        }).catch(function (error) {
            if (feedback) {
                feedback.textContent = error.message || translate('Could not record the decision.');
                feedback.setAttribute('data-owner-message', feedback.textContent);
            }
            document.dispatchEvent(new Event('agent-ui:workflow-refresh-request'));
        }).then(function () {
            delete form.dataset.pending;
            if (button && form.isConnected) { button.disabled = false; }
        });
    });

    retry.addEventListener('click', function () {
        window.clearTimeout(timer);
        poll();
    });
    document.addEventListener('visibilitychange', function () {
        window.clearTimeout(timer);
        if (document.hidden) { if (!inFlight) { schedule(30000); } }
        else { poll(); }
    });
    poll();
}());

/* Task workspace: the workflow panels as tabs.
 *
 * The selected tab is a per-viewer convenience kept in localStorage (best
 * effort). Nothing here reaches an owner, and without
 * JavaScript every panel simply renders in order. */
(function enhanceWorkspace() {
    var workspace = document.querySelector('[data-workspace]');
    if (!workspace) { return; }
    var storageKey = 'agent-ui.workspace.v1';
    var prefs = {};
    try { prefs = JSON.parse(window.localStorage.getItem(storageKey) || '{}') || {}; } catch (ignore) { prefs = {}; }
    function save() { try { window.localStorage.setItem(storageKey, JSON.stringify(prefs)); } catch (ignore) { /* private mode */ } }

    /* ---- tabs ---- */
    var tabs = Array.prototype.slice.call(workspace.querySelectorAll('[data-workspace-tab]'));
    var panels = Array.prototype.slice.call(workspace.querySelectorAll('[data-workspace-panel]'));
    var tablist = workspace.querySelector('[data-workspace-tabs]');
    function selectTab(name, focus) {
        if (!panels.some(function (panel) { return panel.getAttribute('data-workspace-panel') === name; })) { name = 'overview'; }
        tabs.forEach(function (tab) {
            var active = tab.getAttribute('data-workspace-tab') === name;
            tab.setAttribute('aria-selected', String(active));
            tab.tabIndex = active ? 0 : -1;
            if (active && focus) { tab.focus(); }
        });
        panels.forEach(function (panel) { panel.hidden = panel.getAttribute('data-workspace-panel') !== name; });
        prefs.tab = name; save();
        if (name === 'steps') { window.dispatchEvent(new Event('resize')); }
    }
    if (tablist && tabs.length) {
        workspace.classList.add('workspace--tabs');
        tablist.setAttribute('role', 'tablist');
        tabs.forEach(function (tab) {
            var name = tab.getAttribute('data-workspace-tab');
            tab.setAttribute('role', 'tab');
            tab.setAttribute('aria-controls', 'ws-' + name);
            tab.addEventListener('click', function (event) { event.preventDefault(); selectTab(name, false); });
            tab.addEventListener('keydown', function (event) {
                var index = tabs.indexOf(tab);
                var next = event.key === 'ArrowRight' ? index + 1 : event.key === 'ArrowLeft' ? index - 1
                    : event.key === 'Home' ? 0 : event.key === 'End' ? tabs.length - 1 : null;
                if (next === null) { return; }
                event.preventDefault();
                selectTab(tabs[(next + tabs.length) % tabs.length].getAttribute('data-workspace-tab'), true);
            });
        });
        panels.forEach(function (panel) { panel.setAttribute('role', 'tabpanel'); });
        var hash = window.location.hash.replace('#ws-', '');
        var wanted = ['overview', 'steps'].indexOf(hash) !== -1 ? hash : (prefs.tab || 'overview');
        /* An open human decision always wins over a remembered tab. */
        if (workspace.querySelector('[data-workspace-decision-badge]') || window.location.hash === '#workflow-approval') { wanted = 'overview'; }
        selectTab(wanted, false);
        document.addEventListener('agent-ui:workflow-progress', function (event) {
            var count = workspace.querySelector('[data-workspace-step-count]');
            if (count && event.detail && event.detail.steps) { count.textContent = String(event.detail.steps.length); }
        });
        /* A decision that appears while another tab is open is announced, not
           only badged, so screen-reader users learn about it too. */
        var announcer = workspace.querySelector('[data-workspace-announce]');
        var announcedWaiting = Boolean(workspace.querySelector('[data-workspace-decision-badge]'));
        document.addEventListener('agent-ui:human-decision', function (event) {
            var waiting = Boolean(event.detail && event.detail.waiting === true);
            if (announcer && waiting && !announcedWaiting) {
                var overviewTab = workspace.querySelector('[data-workspace-tab="overview"]');
                if (overviewTab && overviewTab.getAttribute('aria-selected') !== 'true') {
                    announcer.textContent = translate('agent-loop is waiting for a human decision. Open the Overview tab to review it.');
                }
            }
            if (!waiting && announcer) { announcer.textContent = ''; }
            announcedWaiting = waiting;
        });
        /* The badge follows agent-loop's has_human_decision, never the markup. */
        document.addEventListener('agent-ui:human-decision', function (event) {
            var overview = workspace.querySelector('[data-workspace-tab="overview"]');
            if (!overview) { return; }
            var waiting = event.detail && event.detail.waiting === true;
            var badge = overview.querySelector('[data-workspace-decision-badge]');
            if (waiting && !badge) {
                badge = document.createElement('span');
                badge.className = 'pill pill--attention workspace-tabs__badge';
                badge.setAttribute('data-workspace-decision-badge', '');
                badge.textContent = translate('decision');
                overview.appendChild(badge);
            } else if (!waiting && badge) { badge.remove(); }
        });
    }

    /* ---- the owner limits reasons and responses in bytes, not characters ---- */
    if (typeof TextEncoder === 'function') {
        var encoder = new TextEncoder();
        document.addEventListener('input', function (event) {
            var field = event.target;
            if (!(field instanceof HTMLTextAreaElement) || !field.closest('[data-workflow-decision]')) { return; }
            var limit = Number(field.getAttribute('maxlength'));
            if (!limit) { return; }
            var bytes = encoder.encode(field.value).length;
            field.setCustomValidity(bytes > limit
                ? translate('agent-loop accepts at most %s bytes here (this text has %s; accented and non-Latin characters count as several bytes).', limit, bytes)
                : '');
        });
    }
}());

/*
 * Optional shortcut: "/" moves focus to the header search, as on most developer
 * tools. The form is a plain GET form and works without this; the hint glyph
 * ships hidden and is revealed here, so the page never advertises a key it
 * cannot deliver. Typing a "/" into any field - including the search box itself
 * - is left alone.
 */
(function enhanceSearchShortcut() {
    var input = document.getElementById('global-search');
    if (!input) { return; }
    var hint = document.querySelector('.masthead-search__hint');
    if (hint) { hint.hidden = false; }
    document.addEventListener('keydown', function (event) {
        if (event.key !== '/' || event.ctrlKey || event.metaKey || event.altKey || event.defaultPrevented) { return; }
        var target = event.target;
        var tag = target && target.tagName ? target.tagName.toLowerCase() : '';
        if (tag === 'input' || tag === 'textarea' || tag === 'select' || (target && target.isContentEditable)) { return; }
        event.preventDefault();
        input.focus();
        input.select();
    });
    input.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') { input.blur(); }
    });
})();

/* Remembered actor name for decision, move and archive forms, and the board's drag and drop.
   Pages without a workspace (the board) use them too. */
(function rememberActorAndBoardMoves() {
    var actorKey = 'agent-ui.actor.v1';
    var prefs = {};
    try {
        prefs = JSON.parse(window.localStorage.getItem(actorKey) || '{}') || {};
        // Before the board remembered it, the name was kept with the workspace layout. A name cleared since
        // is saved as '' and stays cleared.
        if (typeof prefs.actor !== 'string') { prefs.actor = (JSON.parse(window.localStorage.getItem('agent-ui.workspace.v1') || '{}') || {}).actor || ''; }
    } catch (ignore) { prefs = {}; }
    function save() { try { window.localStorage.setItem(actorKey, JSON.stringify({ actor: prefs.actor })); } catch (ignore) { /* private mode */ } }

    function fillActors(root) {
        if (!prefs.actor) { return; }
        root.querySelectorAll('input[data-remember-actor]').forEach(function (input) { if (input.value === '') { input.value = prefs.actor; } });
    }
    fillActors(document);
    document.addEventListener('agent-ui:content-inserted', function (event) { fillActors(event.detail && event.detail.root ? event.detail.root : document); });
    document.addEventListener('change', function (event) {
        var input = event.target;
        if (input instanceof HTMLInputElement && input.type !== 'hidden' && input.hasAttribute('data-remember-actor')) {
            // A cleared name is remembered too: the board then moves unattributed, as the field says.
            prefs.actor = input.value.trim().slice(0, 200); save();
            // The board's move forms carry the remembered name in a hidden field: a changed name moves as the new one.
            document.querySelectorAll('input[type="hidden"][data-remember-actor]').forEach(function (hidden) { hidden.value = prefs.actor; });
        }
    });

    /* ---- board: drag a card onto a lane its move buttons offer ---- */
    var draggedMove = null;
    function laneButton(lane) {
        if (!draggedMove || !(lane instanceof HTMLElement)) { return null; }
        var target = lane.getAttribute('data-board-lane');
        var found = null;
        draggedMove.querySelectorAll('button[name="target_lane"]').forEach(function (button) { if (button.value === target) { found = button; } });
        return found;
    }
    document.addEventListener('dragstart', function (event) {
        var card = event.target instanceof Element ? event.target.closest('[data-board-card]') : null;
        draggedMove = card ? card.querySelector('form[data-board-move]') : null;
        if (!draggedMove || !event.dataTransfer) { return; }
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', card.getAttribute('data-board-card') || '');
    });
    document.addEventListener('dragend', function () {
        draggedMove = null;
        document.querySelectorAll('[data-board-lane].lane--drop').forEach(function (lane) { lane.classList.remove('lane--drop'); });
    });
    document.addEventListener('dragover', function (event) {
        var lane = event.target instanceof Element ? event.target.closest('[data-board-lane]') : null;
        if (laneButton(lane) === null) { return; }
        event.preventDefault();
        lane.classList.add('lane--drop');
    });
    document.addEventListener('dragleave', function (event) {
        var lane = event.target instanceof Element ? event.target.closest('[data-board-lane]') : null;
        if (lane && !(event.relatedTarget instanceof Node && lane.contains(event.relatedTarget))) { lane.classList.remove('lane--drop'); }
    });
    document.addEventListener('drop', function (event) {
        var lane = event.target instanceof Element ? event.target.closest('[data-board-lane]') : null;
        var button = laneButton(lane);
        if (button === null) { return; }
        event.preventDefault();
        // The same POST as the lane's button: agent-kanban checks the transition, the revision and the name.
        var form = draggedMove;
        draggedMove = null;
        if (typeof form.requestSubmit === 'function') { form.requestSubmit(button); } else { button.click(); }
    });
}());
