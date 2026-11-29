# Owner-backed views

This page moved here from the top-level [README](../README.md). It explains, per
view, which owner each page reads and what the UI refuses to infer.


## Setup

`/setup` consumes `voku\AgentLoop\Init\RepositorySetupService` through a thin
typed gateway. It does not shell out to `agent-loop init`, capture stdout, scan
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

The Work ↔ Architecture bridge carries those existing owner facts into Map
navigation without merging them: only an approved Contract scope is linked as Loop
authority, Git-observed changed paths remain separately attributed, and either
path can open Map-owned search/graph evidence. Candidate Contract scope stays
visible as candidate state but never becomes "approved scope" navigation before
Loop records approval. Task pages also link directly to code search, the
architecture graph, and the existing history view used as the current
development-trace entry point.

`/knowledge` and `/task/{id}/learning` use `agent-learning`'s bounded typed
catalog. Findings, proposals, durable guidance/constraints, rejected/superseded
history and owner-recorded usefulness signals remain Learning truth rather than
workflow authority.

## Execution modes

The task page makes the executor distinction explicit:

- **Guided coding-agent session**: copy a governed prompt and perform host-native work manually;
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


## Code search and code visualization

The Map surface answers three questions a developer actually asks about a
repository, and `agent-map` answers all three — the UI adds routing, bounds and
rendering, nothing semantic.

Build the map and the derived search index first:

```bash
vendor/bin/agent-map build --root=. --paths=src,tests
vendor/bin/agent-map search-index build --root=.
```

**Where is this?** `/map` runs `agent-map`'s `HybridSearch` over its derived chunk
index, so a query reaches method bodies, comments and error strings rather than
only symbol names. A hybrid answer carries the channel mode agent-map reports
(`structural+lexical+semantic` when the stored semantic provider is compatible,
otherwise `structural+lexical` with `semantic_channel_unavailable`), the
structural terms it recognised, both snapshots it answered from, and the
per-channel ranks each hit earned — an opaque ranking is the first thing people
stop trusting.

When the derived index has not been built, the page falls back to
`AgentMapIndex::query()`, which needs no cache, so a miss from an unindexed
repository never reads like "no such code". That fallback is labelled as the
consumer's own: the page says it was composed by agent-ui, marks the mode and
reason as agent-ui labels, and reports that there are no channel ranks, no
structural terms and no search-index snapshot rather than inventing plausible
ones. Only the map snapshot is carried through, because only it is genuinely
owner-derived. A result set that quotes the consumer as if it were the owner is
worse than no provenance at all.

**What does it look like?** `/map/source` and the previews under each hit render
real repository source through `agent-map`'s own `SourceMaterializer`. The window
is bounded, and the file hash recorded in the map is checked before a single line
is rendered, so the code you read is always the code the callers, the impact view
and the edit context are describing. When materialization is refused,
`agent-map`'s own stale evidence decides what to call it: a file it names stale
renders as stale with the owner's reason (`hash` or `missing`), and a refusal it
does not name — a path that really escapes the repository root, an unreadable
file — stays `unavailable` with the owner's message. An unexpected failure stays
visible as one instead of being folded into a diagnosis the map never made.

**What breaks if I change it?** `/map/impact` projects `agent-map`'s
reverse-dependency traversal as concentric rings around the target: distance is
traversal depth, dashed edges are uncertain paths, and every drawn node is
repeated below as text with its relation kinds and evidence counts. The picture is
a shortcut to the evidence, never a replacement for it. Depth, node bounds,
truncation and uncertainty are agent-map's answers, preserved rather than rounded
off — a dynamic call that *might* reach the target stays marked uncertain.

The semantic channel is restored only through `agent-map`'s
`SearchIndexStore::semanticProvider()` owner API. That API returns the provider
matching the vectors already stored in the derived index, or `null` when
sqlite-vec, persisted state, vectors, or the recorded fingerprint cannot support a
truthful semantic query. The UI passes that result into `HybridSearch`; it never
reads embedding metadata, refits a provider, or silently substitutes another
vector space.
