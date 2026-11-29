# Running agent-ui and its pages

This page holds the install, run and page reference that used to live in the
top-level [README](../README.md).

## Install

```bash
composer require --dev voku/agent-ui
```

Requirements: PHP 8.3+ and Composer, in a project that uses `voku/agent-loop`
(installed as a dependency). The optional terminal cockpit has extra requirements,
listed in [the terminal cockpit guide](terminal-cockpit.md#experimental-local-terminal-cockpit).

## Quickstart

Start the local control plane in your project root:

```bash
vendor/bin/agent-ui
```

Then open `http://127.0.0.1:8088` in your browser. Bind to loopback; this is a
local developer control plane.

```bash
vendor/bin/agent-ui --port=8080                       # custom port
vendor/bin/agent-ui --root=/path/to/project           # explicit project root
vendor/bin/agent-ui --host=127.0.0.1 --port=9000      # custom host binding
vendor/bin/agent-ui status --format=json              # is this endpoint agent-ui for this project?
vendor/bin/agent-ui help                              # all commands and options
```

`serve` is the default command. Defaults: `--port=8088`, `--host=127.0.0.1`,
`--root` = current working directory.

### Development run

```bash
composer install
AGENT_UI_PROJECT_ROOT=/path/to/project php -S 127.0.0.1:8088 -t public
```

The Host/Origin guard uses PHP's server-provided request scheme. If TLS terminates
before PHP, configure the trusted web server to set `HTTPS=on` for secure
requests; agent-ui does not infer the scheme from `X-Forwarded-Proto`.

## Pages

The primary navigation groups existing destinations by developer intent: **Work**
(Overview and Tasks), **Knowledge**, **Code** (Map), and **Tools** (Prompts,
Commands, and Setup). The current page is marked in the navigation, and all links
work without JavaScript.

| Route | What it shows |
| --- | --- |
| `/search` | Read-only global search over what the owners publish (tasks, Findings, Proposals and Guidance, symbols and code, prompt recipes). Reachable from every page's header; `/` focuses it when scripts are on. |
| `/setup` | Host runtime/integration state and only the setup operations the owner reports as legal. |
| `/knowledge` | Durable Learning/Knowledge browsing through `agent-learning`. |
| `/map`, `/map/source`, `/map/impact` | Code search, hash-verified source windows and reverse-dependency impact, driven by `agent-map`. |
| `/task/{id}` | Task page with an owner-reference ribbon of every artifact agent-loop projects. |
| `/task/{id}/progress`, `/contract`, `/context`, `/work`, `/evidence`, `/history`, `/prompts`, `/learning`, `/edit` | Task views; every one carries the same grouped navigation. `/task/{id}/handoff` redirects to the task's Prompt Workbench. |

`/search` keeps each owner's results apart, in the owner's order, with no score,
and reports an owner it could not ask as unavailable rather than as "no matches".
Human, Runner, and Setup state changes are POST-only and CSRF-protected.

The workflow progress view refreshes its Loop-owned projection while the page is
open through the read-only, bounded `/task/{id}/progress.json` endpoint. It polls
every four seconds while visible, less frequently in a background tab or after
completion, and keeps the graph's position and selection. If refresh fails, the
last rendered state stays visible with an unavailable notice and retry control.
With JavaScript disabled, the server-rendered workflow and decision controls
remain available on reload.

## Status

The v0.1 → v0.10 control-plane roadmap is implemented:

- read-only workflow/board/task views;
- typed human decisions and guided coding-agent handoff;
- optional typed Runner controls, with Runner observation kept separate from workflow authority;
- readable evidence, review and audit history;
- repository Setup backed by `agent-loop`'s typed setup service, including stale-plan-bound install/update/remove plus policy/Git sync;
- persisted Recall context explainability with selected/excluded Guidance, hard constraints, omissions and integrity state;
- approved-work/scope-drift/review transparency from the typed workflow projection;
- bounded durable Learning/Knowledge browsing through `agent-learning`;
- an attention-first cockpit that composes Setup, Needs you, Current work, Knowledge and the board without inventing a universal priority algorithm;
- a code search and code visualization surface driven by `agent-map`: hybrid chunk search with visible channel provenance, hash-verified source windows, and a bounded reverse-dependency impact projection.

The [browser workbench and terminal cockpit](terminal-cockpit.md) are **local-only and experimental**.
