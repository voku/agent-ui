# Interface, architecture and boundaries

This page moved here from the top-level [README](../README.md). The binding rules
for contributors and agents are in [AGENTS.md](../AGENTS.md).


## Interface

The interface is one hand-written stylesheet ([`templates/layout/app.css`](../templates/layout/app.css)), inlined
by the layout. No framework, no build step, no asset pipeline — the same
constraint the rest of the project works under, and one fewer thing to keep alive
for a tool you run locally.

Two ideas drive the visual design, because both are product decisions rather than
decoration:

- **Provenance is visible.** Owner authority and Runner observation sit in
  separate, differently marked columns, so a green process exit can never be
  misread as a passed gate.
- **State carries colour, and unknown states do not.** [`src/View/Presentation.php`](../src/View/Presentation.php)
  is the only place that interprets an owner state string, and it interprets it
  for colour and wording only. A state agent-loop adds tomorrow renders as neutral
  rather than being guessed at.

The task page opens with an owner-reference ribbon: every artifact agent-loop
projects, with the state its owning package reports for it. It reads as a
lifecycle at a glance, and none of it is derived here.

Light and dark themes follow the operating system. JavaScript enhances copy,
search, graphs and live workflow refresh; the server-rendered pages remain usable
without it. The script is inlined and named in the Content-Security-Policy by
hash, so [`src/View/ClientScript.php`](../src/View/ClientScript.php) is the single place both the shipped script
and the policy that admits it come from; enhanced controls stay hidden until it
runs.

The board is read through `agent-loop`'s `ProjectLayout::boardRoot()` rather than
a path spelled here, so a repository scaffolded by `agent-loop setup scaffold` —
which keeps its board below the state root — is read correctly.

## Architecture and boundaries

```text
browser
  -> tiny HTTP adapter
  -> vertical feature action
  -> typed owner adapter
  -> immutable UI read model
  -> server-rendered HTML
```

The lifecycle rule is intentionally severe: **the UI never derives what happens
next or which human/Runner/Setup control is legal.** `voku/agent-loop` projects
workflow/setup state and human decisions; `voku/agent-loop-runner` projects
managed-execution controls and keeps process state observational; Recall and
Learning retain their own truth.

`agent-ui` deliberately does **not**:

- own workflow, setup, board, context selection, approval, execution, verification, review, or Learning truth;
- parse board cards (that comes from `voku/agent-kanban`) or infer lane policy;
- keep a database, ORM, JavaScript framework, or frontend build pipeline;
- grant governed workflow authority through a browser control: owner-state
  mutations use the typed owner API and CSRF-protected POST routes;
- run a shell or a coding agent itself: the agent works in its own terminal and
  reads the recorded decision from `agent-loop`; only the optional
  `voku/agent-loop-runner` starts an agent process;
- merge Runner observations into Loop decisions.
