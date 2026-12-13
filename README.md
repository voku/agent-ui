# agent-ui

[![Build Status](https://github.com/voku/agent-ui/actions/workflows/ci.yml/badge.svg)](https://github.com/voku/agent-ui/actions)
[![Latest Stable Version](https://poser.pugx.org/voku/agent-ui/v/stable)](https://packagist.org/packages/voku/agent-ui)
[![Total Downloads](https://poser.pugx.org/voku/agent-ui/downloads)](https://packagist.org/packages/voku/agent-ui)
[![Monthly Downloads](https://poser.pugx.org/voku/agent-ui/d/monthly)](https://packagist.org/packages/voku/agent-ui)
[![License](https://poser.pugx.org/voku/agent-ui/license)](https://packagist.org/packages/voku/agent-ui)
[![PHP Version Require](https://poser.pugx.org/voku/agent-ui/require/php)](https://packagist.org/packages/voku/agent-ui)
[![GitHub Stars](https://img.shields.io/github/stars/voku/agent-ui?style=flat-square)](https://github.com/voku/agent-ui/stargazers)
[![GitHub Forks](https://img.shields.io/github/forks/voku/agent-ui?style=flat-square)](https://github.com/voku/agent-ui/network/members)

**See and steer your governed coding-agent work in a browser, without a second source of truth: every state, next action and control on the page comes from the owner, and a state the UI does not know renders neutral instead of being guessed.**

You get:

- **Owner state, never derived.** The next action and every legal Human and
  Setup control come from `voku/agent-loop`'s typed projections (Runner controls
  from the optional `voku/agent-loop-runner`);
  `src/View/Presentation.php` interprets owner states for colour and wording only,
  and an unknown state stays neutral (`PresentationTest`).
- **Decisions that fail closed.** Approve a Contract or acknowledge a review
  through POST-only, CSRF-protected forms backed by Loop's revision-checked
  services. A failed or stale decision shows an error, never simulated success,
  and Setup re-plans through the owner before any mutation.
- **Nothing to build or host.** Plain PHP and server-rendered HTML: no framework,
  no build step, no database. JavaScript is optional enhancement, and the server
  binds to `127.0.0.1` by default.

> Part of [Agent Loop](https://github.com/voku/agent-loop) — a deterministic, local-first workflow for coding agents: approved Contracts, explicit next actions, evidence before "done". This package owns the local, server-rendered control plane for humans: presentation and CSRF-protected interaction, but no workflow, board, Recall, review or Learning truth.

## Quickstart

In a project that already uses `voku/agent-loop` (PHP 8.3+ and Composer):

```bash
composer require --dev voku/agent-ui
vendor/bin/agent-ui
```

Then open `http://127.0.0.1:8088` in your browser. Bind to loopback; this is a
local developer control plane.

```bash
vendor/bin/agent-ui --port=8080                       # custom port
vendor/bin/agent-ui status --format=json              # is this endpoint agent-ui for this project?
vendor/bin/agent-ui help                              # all commands and options
```

More run options, the development server and every route are in
[Running agent-ui](docs/usage.md).

## How it works

```text
agent-loop        = what should happen
agent-loop-runner = optionally makes an agent do it
agent-ui          = lets a developer understand and control it
```

- **Work:** an attention-first overview and per-task views of the Contract, live
  workflow graph, scope drift, evidence, review, history and Learning.
- **Knowledge and Code:** durable Learning through `agent-learning`; code search,
  hash-verified source windows and reverse-dependency impact through `agent-map`.
- **Tools:** the Prompt Workbench over Recall's recipes, commands, and Setup with
  only the operations the owner reports as legal.
- **Language:** the decision path (masthead, task navigation, decision card and
  the Workflow decision block) follows agent-loop's presentation language, for
  example `prompting.language: de`. agent-ui's labels come from
  `resources/i18n/<lang>.php`, keyed by their English text; a language without
  a catalog renders English. German is the first catalog.

The **browser workbench and terminal cockpit** (`vendor/bin/agent-ui session …`,
or **Open terminal** on a task page when the control plane runs with
`AGENT_UI_TERMINAL_LAUNCH=1`) are **local-only and experimental**: they expose a full OS-user shell and need
independent security review before production use. Read the
[security model](docs/terminal-cockpit.md) first.

## Documentation

| I want to… | Read |
| --- | --- |
| Run it, change port/root/host, or see every page | [Running agent-ui and its pages](docs/usage.md) |
| Know which owner a view reads and what it refuses to infer | [Owner-backed views](docs/owner-backed-views.md) |
| Use code search, source windows and impact rings | [Code search and code visualization](docs/owner-backed-views.md#code-search-and-code-visualization) |
| Watch a task live with a terminal beside it (experimental) | [Browser workbench and terminal cockpit](docs/terminal-cockpit.md) |
| Understand the design rules and boundaries | [Interface, architecture and boundaries](docs/architecture.md) |
| Contribute or find where a change belongs | [Development](docs/development.md), [CONTRIBUTING](CONTRIBUTING.md), [AGENTS.md](AGENTS.md) |
| Report a security issue | [Security policy](SECURITY.md) |
| See what changed | [CHANGELOG](CHANGELOG.md) |
| Read the dogfood reviews and evidence | [Documentation index](docs/README.md) |

## Part of the Agent Loop toolchain

Each package owns one concern and can be used on its own. [`voku/agent-loop`](https://github.com/voku/agent-loop) composes them into one governed workflow.

| Package | Owns |
| --- | --- |
| [agent-loop](https://github.com/voku/agent-loop) | Task Contracts, lifecycle, next actions, validation and review gates |
| [agent-kanban](https://github.com/voku/agent-kanban) | Git-native Markdown board and card semantics |
| [agent-session](https://github.com/voku/agent-session) | Per-task working memory, decisions and checkpoints |
| [agent-map](https://github.com/voku/agent-map) | Read-only repository symbol maps and typed edit plans |
| [agent-edit](https://github.com/voku/agent-edit) | Transactional, verified application of edit plans |
| [agent-graph](https://github.com/voku/agent-graph) | Deterministic SQLite graph index and runtime |
| [agent-recall-compiler](https://github.com/voku/agent-recall-compiler) | Bounded task context (Recall) and prompt recipes |
| [agent-learning](https://github.com/voku/agent-learning) | Reviewable findings, proposals and durable guidance |
| [agent-skills](https://github.com/voku/agent-skills) | Portable engineering skills for coding agents |
| **[agent-ui](https://github.com/voku/agent-ui)** | Local server-rendered control plane for humans |
| [agent-decision](https://github.com/voku/agent-decision) | Experimental bounded, advisory-only decision helper |
| [agent-dotfiles](https://github.com/voku/agent-dotfiles) | Shell dotfiles for non-interactive agent shells |

## Development

```bash
composer install
composer ci
```

`composer ci` runs Composer validation, PHPUnit, PHPStan at max level, template
syntax linting, and php-cs-fixer in check mode. See [Development](docs/development.md)
for the CI matrix and where to work in this repository.

## License

MIT. See [LICENSE](LICENSE).
