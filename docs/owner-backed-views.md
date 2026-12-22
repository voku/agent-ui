# Owner-backed views

This page moved here from the top-level [README](../README.md). It explains, per
view, which owner each page reads and what the UI refuses to infer.


## Setup

`/setup` consumes `voku\AgentLoop\Init\RepositorySetupService` through a thin
typed gateway. It does not shell out to `agent-loop setup`, capture stdout, scan
owner directories, or parse sync manifests.

The page shows each supported host's runtime/integration projection, canonical
repository-owned next action, and only the operations the owner currently reports
as legal. Install/update/remove plans carry the owner's stable plan identity and
expected-state token back through the POST. The gateway re-plans immediately
before mutation and the owner revalidates again before writing, so stale browser
state cannot become setup authority.

Removal remains deliberately narrow: package-managed unchanged assets may be
removed; locally modified/unverifiable managed assets remain blocked;
project-owned/unmanaged files and host/user settings such as trust or Auto Mode
stay outside this UI's authority.

## Context, work and knowledge

`/task/{id}/context` reads only the persisted Recall explanation. Viewing it never
recompiles Recall. Hard constraints, selected Guidance, deterministic exclusions,
skipped inputs, budget omissions and integrity failures remain distinct owner
facts.

`/task/{id}/work` renders the approved Contract boundary separately from Git
repository observation, implementation snapshot and exact review evidence. Scope
drift is visible but never mutates the Contract or advances lifecycle state.

`/knowledge` and `/task/{id}/learning` use `agent-learning`'s bounded typed
catalog. Findings, proposals, durable guidance/constraints, rejected/superseded
history and owner-recorded usefulness signals remain Learning truth rather than
workflow authority.

## Execution modes

The task page makes the executor distinction explicit:

- **Guided coding-agent session**: open the Workflow page for agent-loop's next action and let your own agent do the work;
- **Managed runner**: when `voku/agent-loop-runner` is installed, render its typed authority/observation status and invoke only controls that Runner currently projects as legal.

Runner remains optional at runtime and a development dependency here only so
tests/PHPStan can prove the integration. Because Runner is still pre-release, this
root project declares its GitHub VCS repository explicitly. `agent-ui` never
parses Runner CLI JSON.

`run` and `resume` are synchronous. The one-process PHP development server
therefore cannot service a Cancel request while its own Run/Resume request is
blocked. Cancel remains useful when another worker/session observes the owned
process; the UI states this limitation instead of pretending it has background
execution.

## Evidence and history

`/task/{id}/evidence` adapts `agent-loop`'s public
`WorkflowReportCommand::buildReport()` plus typed review-acknowledgement and
Learning-decision records into immutable UI snapshots. Raw lifecycle references
remain available as a disclosure, but the primary view presents Contract,
validation, verification, Recall, review and Learning facts directly.

A validation pass that `finish` reused from the execution pipeline instead of
running the command again carries the owner's typed `reused: true` field. The
evidence view's Executed column then says `reused, not executed · recorded <time>`,
and the history entry says "Validation reused (not executed)". A row without the
field (an older owner) is shown as executed; `recorded_by` is never parsed.

`/task/{id}/history` sorts only timestamped owner facts: Contract approval,
validation executions, exact review acknowledgement, and Learning decisions. It
does not infer missing events or treat generated evidence as authority.
