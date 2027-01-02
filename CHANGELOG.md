# Changelog

All notable changes to `voku/agent-ui` will be documented in this file.

The format follows Keep a Changelog, and this project uses semantic versioning where practical.

## [Unreleased]

## [0.38.3] - 2027-01-02

### Added

- `agent-ui --version` prints the installed version.

### Fixed

- A `TERM` signal to `agent-ui` now ends its PHP server too. Before, the server went on and kept the port.
- The board page of a project without a board shows the command that creates one, `vendor/bin/agent-loop setup scaffold`. Before, it led to the Setup page, which cannot create a board. The quickstart names the same step.

## [0.38.2] - 2027-01-02

### Changed

- Requires `voku/agent-loop` `^0.29.10` (was `^0.29.1`). Its setup skill is for projects in every language and is called `agent-loop-setup`; the committed copies of the skills and agents belong to that version.

## [0.38.1] - 2026-12-31

### Changed

- Requires `voku/agent-loop` `^0.29.1` (was `^0.29.0`). A task that began without a board goes on when the project gets a board later, and a task whose board disappeared stops instead of going on without it.

## [0.38.0] - 2026-12-31

### Changed

- **Breaking:** Requires `voku/agent-loop` `^0.29.0` (was `>=0.27.0 <0.29.0`), whose short JSON of a decision has other fields. A script of yours that reads `workflow status --all` adds `--details`. A project with `voku/agent-loop-runner` needs its version 0.3.2.

## [0.37.1] - 2026-12-31

### Changed

- Accepts `voku/agent-loop` 0.28 as well as 0.27.

## [0.37.0] - 2026-12-31

### Changed

- **Breaking:** Requires `voku/agent-loop` `^0.27.0` (was `^0.26.9`), which no longer installs `voku/agent-edit`. If your project uses `agent-loop edit`, run `composer require --dev voku/agent-edit` once. agent-ui itself does not use it. A project with `voku/agent-loop-runner` needs its version 0.3.0.
- The committed `simulated-user-testing` skill copies are regenerated from `voku/agent-skills` v0.3.9, which no longer ships that skill's `AGENTS.md`. Versions below 0.3.9 are now a conflict.

## [0.36.2] - 2026-12-31

### Changed

- Requires `voku/agent-loop` `^0.26.9` (was `^0.26.8`). The committed setup skill now says that `setup apply --answers` writes the reviewed answers of the setup wizard.

## [0.36.1] - 2026-12-30

### Changed

- Requires `voku/agent-loop` `^0.26.8` (was `^0.26.0`) and `voku/agent-learning` `^0.28.1`. After the update, run `vendor/bin/agent-loop map refresh`: a project map that an older version built counts as stale.

## [0.36.0] - 2026-12-30

### Changed

- **Breaking:** Requires `voku/agent-loop` `^0.26.0` (was `^0.25.0`). A card that a named human moves from a lane of work to `BLOCKED` now pauses its task, and the board, the task page and the docs say so. The default board allows that move, so a pause no longer needs a changed topology.

## [0.35.0] - 2026-12-30

### Changed

- **Breaking:** Requires `voku/agent-loop` `^0.25.0` (was `^0.24.13`), `voku/agent-kanban` `^0.6.0`, `voku/agent-learning` `^0.28.0` and `voku/agent-recall-compiler` `^0.32.0`. They no longer read the files of earlier versions: after the update run `vendor/bin/agent-loop setup migrate` once in your project.

## [0.34.7] - 2026-12-28

### Changed

- Requires `voku/agent-loop` `^0.24.13` (was `^0.24.12`). The checked-in skills of this repository are synced to it.

## [0.34.6] - 2026-12-28

### Changed

- The workflow graph names the Attention kind agent-loop reports, draws a human-only route in the attention colour, and marks a way back to an earlier stage. The legend now names taken and not-taken routes and the stage statuses, and a human decision, a review round or a way back when the graph shows one. The graph still draws only the stages and routes of the execution plan.

## [0.34.5] - 2026-12-28

### Fixed

- The form that revises the Contract of a `quick` task no longer fills in the non-goals and acceptance criteria that `quick` wrote by itself. A revision leaves the fast path, so they do not apply to it, and the form sent them back as if you had stated them. Lines that you or the agent stated stay.

### Changed

- Requires `voku/agent-loop` `^0.24.12` (was `^0.24.11`) and `voku/agent-learning` `^0.27.5` (was `^0.27.4`). A Finding whose LearningNote has no proof file stays available to later tasks. The checked-in skills of this repository are synced to these versions.

## [0.34.4] - 2026-12-28

### Fixed

- A live refresh of the workflow graph leaves the reader alone: a paused replay no longer scrolls back to its stage, the keyboard focus stays on the results list and on the scroll area, and the replay text goes away when the graph does. When the task starts another Run, the replay and the selected stage are reset instead of being applied to the new results.
- A focused stage is visible during a replay.
- A very large graph is left out of the live refresh, with a note to reload the page. Together with the other content it could exceed the size limit, and then the open decision and the next action were not refreshed either.
- The graph's SVG no longer carries an ARIA role that is not meant for it.

## [0.34.3] - 2026-12-28

### Fixed

- The workflow graph shows the execution plan as agent-loop runs it. It used to join neighbouring steps with an arrow, so reviews that run in any order looked like a sequence and a way back to the build was missing. Now every line is a route agent-loop reports: solid when the Run took it, dashed when the plan only allows it. All open reviews are marked at the same time, inside one frame. Before a Run starts, and in the manual profile, there is no plan, and the page says so instead of drawing one.

### Added

- The workflow graph can replay the results agent-loop accepted, step by step. A click on a stage, or Enter on it, shows its role and the routes it allows. The graph and the list of accepted results are part of the page, so they also work without JavaScript.

### Changed

- Requires `voku/agent-loop` `^0.24.11` (was `^0.24.10`), which reports the routes of a Run. The checked-in agent-loop skills and subagents of this repository are synced to this version.
- The workflow graph is an SVG from the server. The bundled Cytoscape library (about 370 KB on the Workflow page) is gone, and with it dragging and zooming.

## [0.34.2] - 2026-12-28

### Changed

- Renovate groups `voku/agent-loop`, `voku/agent-learning` and `voku/agent-recall-compiler` into one skill-owner PR, and rebases that PR when `main` moves. Separate PRs could unlock a newer agent-loop on the newest graph while `lowest-supported` still resolved the old floor, so `managed-assets-sync` committed assets that `ManagedSkillProjectionTest` then rejected. Other direct `voku/agent-*` Composer bumps are grouped separately.
- `managed-assets-sync` now refuses to commit regenerated assets when `ManagedSkillProjectionTest` fails on the lowest-supported graph, and prints the newest and floor resolutions. After a sync it dispatches CI, the Runner optional matrix, the host-native workflow and the live workflow browser, and comments on the PR with the dispatched CI URL. `pull_request` runs for the sync commit still wait for approval because the push uses `GITHUB_TOKEN`.
- Pull-request runs of CI, the Runner optional matrix, the host-native workflow and the live workflow browser cancel an older in-progress run of the same workflow on the same PR.
- Requires `voku/agent-loop` `^0.24.10` (was `^0.24.8`). The UI itself behaves as before. The checked-in agent-loop skills of this repository are synced to this version: an agent has the plan reviewed before it asks for a risky approval.

## [0.34.1] - 2026-12-28

### Changed

- Requires `voku/agent-loop` `^0.24.8` (was `^0.24.0`), `voku/agent-learning` `^0.27.4` (was `^0.27.2`) and `voku/agent-recall-compiler` `^0.31.7` (was `^0.31.4`). The UI itself behaves as before. The checked-in agent-loop skills, subagents and project instructions of this repository are synced to these versions.

## [0.34.0] - 2026-12-25

### Changed

- Requires `voku/agent-loop` `^0.24.0` (was `^0.23.3`): `agent-loop quick` prints a short context for the fix. Only if a script of yours reads `context.lines` from its JSON answer: add `--details` to get the former lines.
- The optional `voku/agent-loop-runner` has to be 0.1.28 or newer, because older versions do not allow agent-loop 0.24.

## [0.33.2] - 2026-12-24

### Changed

- Requires `voku/agent-loop` `^0.23.3` (was `^0.23.2`): `githooks.json` always stays in `.agent-loop/`, also when `paths.state_root` moves the state folder. Only if your project sets `paths.state_root`: `workflow_hooks` in a `githooks.json` in the moved folder no longer run and there is no message about it, so move them to `.agent-loop/githooks.json` and run `vendor/bin/agent-loop githooks trust`.

## [0.33.1] - 2026-12-23

### Changed

- Requires `voku/agent-loop` `^0.23.2` (was `^0.23.0`): two agents that claim the same session at the same moment can no longer both be told that they own it, and project text in a stage prompt can no longer pass for a part of the prompt.
- Requires `voku/agent-recall-compiler` `^0.31.4` (was `^0.31.2`) and `voku/agent-learning` `^0.27.2` (was `^0.27.1`), which fix how project text is embedded in prompts and which passwords and keys the redaction guard refuses.

## [0.33.0] - 2026-12-22

### Changed

- **Breaking:** requires `voku/agent-loop` `^0.23.0` (was `^0.22.0`). It renames commands, for example `init` to `setup`, and does not continue unfinished tasks last used before 0.20.108, so finish those before you update. agent-loop's `UPGRADING.md` lists what to change. The setup page and the docs use the new names. With the optional `voku/agent-loop-runner`, use version 0.1.23 or newer.
- The task page shows the mode `unplanned` for a task without a plan. agent-loop called it `legacy_inferred` before.

## [0.32.0] - 2026-12-22

### Changed

- **Breaking:** requires `voku/agent-loop` `^0.22.0` (was `^0.21.74`). The JSON answers of its commands are shorter, and scripts that read them may need `--details`; agent-loop's `UPGRADING.md` names what to change. agent-ui does not read those answers. The optional `voku/agent-loop-runner` needs 0.1.22 or newer. The checked-in agent-loop skills are synced to this version.

## [0.31.1] - 2026-12-22

### Changed

- Requires `voku/agent-map` `^0.26.14` (was `^0.22.3` to `^0.26.0`): a map built without `--paths` no longer picks up agent-map's own PHPStan cache (voku/agent-map#272). The next full `agent-loop map build` removes such files from an existing map.

### Fixed

- The Learning page of a task opens without a card. Knowledge links there for every task a Finding, Proposal or note names, and the link answered 404 when the card was gone, the project had no board, or the task id is no card id, such as `GH-12-DOCS`. The page then says that no card was found and leaves out the links to the pages that need one.

## [0.31.0] - 2026-12-22

### Removed

- **Breaking:** the experimental browser terminal and everything that belonged to it: `agent-ui session serve|start|attach|status|stop`, **Open terminal** on the task page, the terminal panel and its layout controls on the Workflow page, `tools/terminal/`, and the environment variables `AGENT_UI_TERMINAL_LAUNCH`, `AGENT_UI_TERMINAL_TASK` and `AGENT_UI_INTERNAL_PROXY_SECRET`. agent-ui no longer needs Node.js, tmux or ttyd and no longer offers a shell of your OS user in the browser. Run the coding agent in your own terminal; the browser shows the board and records decisions. What was still open survives the update, so end it yourself. Both steps affect every project of your OS user. Stop a terminal gateway with `pkill -f 'tools/terminal/[l]ocal-cockpit.cjs'`; until then anyone with its access URL can still reach a shell, even though the page no longer shows one. Terminal sessions run on their own tmux server: `env -u TMUX_TMPDIR tmux -L agent-ui ls` lists them and `env -u TMUX_TMPDIR tmux -L agent-ui kill-server` ends all of them. Then delete what is left in the system temp directory: `agent-ui-attachments-*` holds images attached to a terminal, `agent-ui-cockpit-*` holds gateway logs.
- The **Overview** page and the read-only `/coordination` pages. The board now shows what needs you, what is blocked, what runs, and which source agent-loop could not read. The Overview's status lines for Learning, Setup, the map and the Runner are gone; Learning and Setup have their own pages.
- The pages **Commands**, **Map** (code search, graph, source, symbol, impact) and **Prompts**, with the Prompts tab of the Workflow page and the `/task/{id}/prompts` and `/task/{id}/handoff` links. In the terminal, `agent-loop commands` lists the commands, `agent-loop map` answers questions about code, and `agent-loop recall compile` writes a prompt recipe to a file; [docs/usage.md](docs/usage.md#commands-code-and-prompts) shows how. The global search covers tasks, Findings, Proposals and Guidance and no longer symbols, code or prompt recipes. The Contract page still lists which files outside the scope depend on it. **More** is gone: **Setup** stands next to **Board** and **Knowledge**.

### Changed

- The start page is the board. **Needs you** on top lists every task agent-loop reports as waiting on a human and opens one of them with agent-loop's decision brief and the form that records the answer, so a Contract can be approved without leaving the board. The lanes below hold compact cards with one state each, a text filter and quick filters. A click on the state of any other card opens that task on top: agent-loop leaves review acknowledgements and Learning decisions to the agent, and there you can record them yourself. Tasks without a card and projects without a board are shown too, and their decisions work with any task id agent-loop accepts, such as `GH-12-DOCS`. `/board` is the same page.
- Requires `voku/agent-loop` `^0.21.74` (was `^0.21.73`): it no longer reads the whole search index for every page (voku/agent-loop#2010). A board with 85 cards renders in about 0.2 instead of 1.3 seconds. It is tested with `voku/agent-loop-runner` 0.1.21; an older installed runner from 0.1.13 on still works.

### Fixed

- agent-ui could stop with a segmentation fault when PHP's JIT compiler was turned on in `php.ini`. `vendor/bin/agent-ui` now starts its server without JIT (#345). PHP has JIT turned off by default.
- When agent-loop refuses a review acknowledgement or a Learning decision, for example because the review report is outdated, the page shows agent-loop's reason instead of "Operation failed".

## [0.30.5] - 2026-12-22

### Changed

- Requires `voku/agent-loop` `^0.21.73` (was `^0.21.62`), `voku/agent-learning` `^0.27.1` (was `^0.26.5`) and `voku/agent-recall-compiler` `^0.31.2` (was `^0.29.36`). It is tested with `voku/agent-loop-runner` 0.1.20; an older installed runner from 0.1.13 on still works.
- The checked-in Claude and Codex skills and subagents are synced with agent-loop 0.21.73 and agent-learning 0.27.1 (voku/agent-loop#1868). One review now gets one set of rules and one result format, and the Learning skills leave the validation of a Finding to a human.

## [0.30.4] - 2026-12-18

### Changed

- Requires `voku/agent-loop` `^0.21.62` (was `^0.21.61`), `voku/agent-learning` `^0.26.5` (was `^0.26.4`) and `voku/agent-recall-compiler` `^0.29.36` (was `^0.29.34`). agent-loop 0.21.62 reviews the stages of a `standard` Run as one review round; the installed `agent-loop-workflow` skill is synced to that release.
- When the local cockpit stops because one of its child processes ended, its message says how: `php exited with code 255; …` or `php was stopped by SIGSEGV; …` instead of `php exited; …`. A failed `Local terminal browser` run on a dependency-update branch showed only that the PHP backend was gone, not why.

## [0.30.3] - 2026-12-18

### Fixed

- The task overview no longer repeats a pending Attention's message below the decision brief when the brief already shows that message whole, as the progress page already did. When the brief shortens the message or there is no brief, the full message stays under "Reason".

## [0.30.2] - 2026-12-18

### Changed

- Requires `voku/agent-loop` `^0.21.61` (was `^0.21.56`), `voku/agent-learning` `^0.26.4` (was `^0.26.3`) and `voku/agent-recall-compiler` `^0.29.34` (was `^0.29.33`).
- The decision card draws agent-loop's decision brief from its typed sections (`brief.blocks`): bold labels, a list for a field with several values, paths and commands as code, and the proof as a Validation/Review table. Since agent-loop 0.21.58 the brief is GitHub-flavored Markdown and no longer fenced text; agent-ui accepted only the old format, so with a newer agent-loop the card fell back to its own lead and showed no brief (voku/agent-loop#1868). A brief with an entry agent-ui cannot draw is still not shown in part: the card then keeps its own lead.
- The checked-in Claude and Codex managed assets and the router text in `AGENTS.md` are re-synced with agent-loop 0.21.61 and agent-recall-compiler 0.29.36 (`setup install-assets`).

### Fixed

- The Composer dist archive no longer ships development files: `.agent-loop/`, `.claude/`, `.codex/`, `.release/`, `docs/`, `AGENTS.md`, `CLAUDE.md`, `CODE_OF_CONDUCT.md`, `CONTRIBUTING.md`, `SECURITY.md`, `.php-cs-fixer.dist.php`, `renovate.json` and the dev scripts under `tools/` (`dogfood/`, `perf/`, `rendered/`, `architecture-evidence-dogfood.php`, `runner-optional-smoke.php`). `bin/`, `public/`, `resources/`, `templates/` and `tools/terminal/`, which agent-ui loads at runtime, still ship. The README's links into `docs/` resolve on GitHub, not in `vendor/`.

## [0.30.1] - 2026-12-17

### Changed

- Requires `voku/agent-loop` `^0.21.56`. With it the task and Work pages no longer count agent-loop's own records under the state root (the Contract, run records, the board card) as changed outside the Contract scope. In the C3 fresh-consumer run on 0.30.0 a clean close showed 26 files outside the scope while the review said 2, all inside (voku/agent-loop#1868).
- The German translation checks now fail when a template, a `$plain()` source or a notice source is missing from their hand-kept lists. Two `$plain()` sources (`FindingPromotionSnapshot`, `ValidationAuditSnapshot`) were missing; their texts already had German entries. In the review census of voku/agent-loop#1868, missing translations were the most frequent review finding (11 of 45), each costing a repair loop.

### Fixed

- A decision card with agent-loop's brief no longer repeats the brief's lead below it: the question, goal, what is blocked and what approval authorizes now appear once, in the brief. A card without a brief keeps its own lead and boundary line. Found in the C3 fresh-consumer run on 0.30.0, where the Contract approval showed both copies one under the other (voku/agent-loop#1868).

## [0.30.0] - 2026-12-16

### Added

- A coding host can use `agent-ui session wait TASK --revision=N` to wait for Contract approval. The cockpit shows a copyable command that rechecks Loop after approval.

### Known limitations

- When the `managed-assets-sync` workflow pushes regenerated assets to a Renovate PR, GitHub (since 2026-06-11) creates that head's `pull_request` runs in an approval-required state, because the push uses `GITHUB_TOKEN`. They show as "action_required" or as failures without jobs, and are not test results. The workflow dispatches CI for exactly that commit instead. GitHub documents that such dispatched checks do not appear in the PR's checks section and do not satisfy required checks. `[skip ci]` would leave expected checks pending, so it is not used. Removing the noise would need a GitHub App or PAT token, which is not used for now.

### Changed

- Conflicts with `voku/agent-skills` `<0.3.5` (was `<0.3.1`). The managed `code-review-performance` skill for Claude and Codex is re-synced from agent-skills v0.3.5 with `setup install-assets`: 3.0.1 has a shorter entry point, puts the ban on load-testing shared systems there, fixes a stampede example that could cache `false` while the lock was busy, and reports a small collection only when each item costs real time. Its scope and output contract are unchanged. The floor keeps the lowest-supported job from resolving an older release against the new copies (voku/agent-skills#108, #110).
- Requires `voku/agent-loop` `^0.21.53`. Both approve forms (task page and progress page) now send the `contentSha256()` agent-loop gives the displayed Contract, and agent-loop refuses the approval when the Contract holds other content under the same revision number, for example after another checkout wrote a different candidate. The UI only carries the digest; agent-loop computes and checks it, as for its own approval commands. The task-page form also sends the revision it shows. Before, it sent none, so agent-ui refused every approval from that form.
- Requires `voku/agent-loop` `^0.21.52` (was `^0.21.51`). The managed `agent-loop-learning-boundary` skill for Claude and Codex is re-synced from that release with `setup install-assets`: it now explains optional post-close Learning work and how a Finding's scope decides where Recall offers the lesson. No UI code changes.
- Requires `voku/agent-loop` `^0.21.51` so task pages reuse one workflow context manifest and stay within the existing file access budgets.
- Requires `voku/agent-loop` `^0.21.48` (was `^0.21.46`) and `voku/agent-learning` `^0.26.3` (was `^0.26.2`). The managed skills for Claude and Codex are re-synced from those releases with `setup install-assets`; no UI code changes.
- Task and coordination pages render Loop decision briefs, proof tables and expandable choices. Unsupported briefs keep the existing decision card.
- Requires voku/agent-loop `^0.21.46` (was `^0.21.44`). The Contract approval card now also shows Loop's *Pause* and *Abandon* choices, and *Approve and continue autonomously* where Loop offers it for a bound host session; the card renders each choice's label, effect and command as before (voku/agent-loop#1851). The managed `.claude`/`.codex` skills and the AGENTS.md router block are synced from 0.21.46.
- A Contract that the acting agent approved under agent-loop's delegated approval policy reads "Approved by <agent> (delegated approval, not a human approval)" on the task, Contract, Work, Evidence and History pages, and the Evidence page's audit snapshot carries `approvalDelegated`. A human approval reads as before. agent-ui now requires voku/agent-loop ^0.21.43, which records the policy (voku/agent-loop#1821).
- Renovate PRs for the direct skill owners now bring their managed assets along. Renovate raises the `voku/agent-loop`, `voku/agent-learning` and `voku/agent-recall-compiler` floors on each release, and the new `managed-assets-sync` workflow regenerates the committed Claude and Codex skills, subagents and instructions with `agent-loop setup install-assets` on Renovate's own PRs, adding them to the same PR and dispatching CI for that head. It commits nothing when nothing changed, and refuses when the sync would overwrite locally edited or project-owned content or touch other files. Releases of `voku/agent-session` and `voku/agent-skills`, which reach agent-ui only through agent-loop, are not covered and still need a manual sync. `ManagedSkillProjectionTest` names the exact command on drift.

### Fixed

- After a browser decision, the cockpit uses the project’s executable `vendor/bin/agent-loop` for the next command. Insert is hidden for next actions that still need a decision or template values.
- Setup no longer offers "update managed assets" right after an install when the managed skills and subagents are already byte-identical to their sources: agent-ui now requires voku/agent-loop ^0.21.41, whose install plan leaves such entries out (#274 finding 8, voku/agent-loop#1809).

## [0.29.0] - 2026-12-14

### Changed

- With German, the Knowledge pages read German: the overview (`/knowledge`) and its Findings, Proposals, rules, archive and analytics tabs, a Finding, a Proposal, a guidance item, the Dream review and a task's Learning tab. This covers headings, labels, notes, empty states, buttons, aria labels and titles, and the sentences that say why a Finding cannot become a LearningNote yet (`FindingPromotionSnapshot::blockerLabel()` takes the page's plain-text translator). Finding, Proposal, guidance and LearningNote states use the page's state labels, with new German labels for `acknowledged`, `applied`, `archived`, `consolidated`, `invalidated`, `validated`, `review_needed`, `source_missing` and `no_hashable_repository_evidence`; an unknown token keeps its neutral English label. Owner text stays as recorded: observations, reasons, proposed changes, Dream warnings and decisions, identifiers, blocker identifiers and status-filter values. The Learning tab explains in German why no notes or delivered precedents can be listed; its note on why a delivered precedent's origin cannot be followed still reads English, because `DeliveredPrecedentComposer` builds it outside this slice's scope. English and other untranslated pages render the same bytes as before (voku/agent-loop#1699).
- With German, a task's Work, Evidence, Context, History and Edit pages read German, as does the read-only page shown when agent-loop cannot provide the workflow projection. This covers headings, labels, notes, buttons, placeholders, aria labels and titles, and the Evidence page's Executed column. Owner text stays as the owner wrote it: goals, paths, commands, reasons, recorded actors, event texts and the Recall policy values.
- State words on these pages use the page's state labels. New German labels cover:
  - review and Learning states such as `unacknowledged`, `passed`, `no_durable_learning` and `not_decided`;
  - Git observation states such as `no_base_commit` and `not_a_git_work_tree`;
  - implementation identity states such as `captured` and `refused`;
  - the Contract decision outcomes `rejection`, `unrecorded` and `carried`, and the explanation association `associated`.

  An unknown token keeps its neutral English label.
- With German, the Code Search pages read German: the search page (`/map`), the architecture graph, a symbol, its source window, its impact rings and its edit context. This covers headings, labels, notes, empty states, buttons, aria labels, SVG titles and page titles. The graph's titles come from the projection's scope, not from the English title the projection carries. Owner text stays as agent-map reports it: symbol names and ids, kinds, paths, source lines, search modes and match reasons, blind spots, and agent-map's readiness and failure messages. The readiness of the map, the search index and a source window use the page's state labels, with new German labels for `absent`, `unsupported` and `not_indexed`; an English page keeps the token. Link values that prefill a new card (title, summary, brief) stay English, because they become card data.
- With German, the global search page (`/search`) reads German, including the source names, the field names a hit matched in, the reasons a source could not be searched and the caveats about a stale or degraded index. `GlobalSearch::search()` takes the page's plain-text translator and state labels and writes English without them; the readiness state in those sentences uses the same label as the Map pages, so a stale map reads „veraltet“ on both. The failure text agent-map gives stays as reported.
- With German, the remaining pages read German: Setup (`/setup`) with its review policy, Coordination (`/coordination`) with its group names, the Prompt Workbench (`/prompts` and a task's Prompts panel) with its recipe groups, and Commands (`/commands`). Owner states on them (setup runtime, selection and integration, a Coordination entry's state and next-step kind, the Workbench's workflow state) use the page's state labels; an English page keeps the token. Recipe titles, descriptions and arguments, rendered prompts and their digests, commands and every other owner text stay as the owner gives them: a generated prompt differs between an English and a German page only in the line where agent-loop's envelope names the project language.
- The notices after a Setup install, removal, policy or Git sync, after writing Dream candidates and after stopping the Terminal cockpit or a cockpit failure read German on a German page; the cockpit's own failure message stays as given. So does the origin note agent-ui writes for a delivered precedent on a task's Learning page; a problem text agent-learning gives stays as given. `DeliveredPrecedentComposer::forTask()` takes the page's plain-text translator and writes English without it.
- With German, agent-ui's own refusals read German: the message on the error page when agent-ui rejects a request (for example an expired form token, an unknown page, an unconfirmed removal, a task agent-kanban holds no card for, a stale code map or a decision agent-loop refused) and the reasons the Prompt Workbench lists under "Prompt not generated". agent-ui raises these as the new `RequestRejected` (an `InvalidArgumentException` that keeps its English source text and arguments; `getMessage()` is unchanged), and `PromptWorkbenchViewModel::$errors` and `PromptApplicabilityEvaluator::errors()` now hold `RequestRejected` values instead of strings. An owner's message stays an argument, as given: agent-loop's reason for a refused decision, Recall's validation errors, Loop's disagreements and Recall's context problem.

English and other untranslated pages render the same bytes as before (voku/agent-loop#1699).

### Fixed

- The committed Claude and Codex skills match agent-loop 0.21.40 again (`agent-loop-blindspot-review`, `agent-loop-solution-triage`, `agent-loop-surgical-edit`, `agent-loop-workflow` and its new `examples/`). agent-ui now requires agent-loop 0.21.40, so the lowest-supported job resolves the same skills as the test job.
- The committed Claude and Codex skills match agent-learning 0.26.2 and agent-skills v0.3.1 again (`agent-learning-consumer`, `agent-learning-ctx-evidence`, `agent-skill-promotion`, `code-review-simplicity`); agent-ui now requires agent-learning `^0.26.2` and conflicts with agent-skills below v0.3.1, so the lowest supported install ships the same skill sources.
- **+ New card** no longer suggests an ID that an archived card still holds. agent-kanban refuses to create a card under such an ID, so the suggestion skips every ID the owner reports as taken, active or archived (voku/agent-ui#274, finding 5).
- On a project with several boards, the empty-board CLI hint names the board shown (`--board=<id>`), on the board page and the overview. Before, it created the card on the default board, even from `?board=<id>` (voku/agent-ui#274, finding 6).
- A board whose cards are all archived no longer says it "has no cards yet". It says it has no active cards and how many archived cards agent-kanban holds for it (voku/agent-ui#274, finding 7).

## [0.28.0] - 2026-12-14

### Changed

- With German, the Overview, the board, the new-card form, the Workflow tab (its developer briefing included, also in `progress.json`) and the Contract page read German, as does the footer on every page: headings, labels, buttons, help text, filter options, placeholders, aria labels and titles. Owner text stays as the owner wrote it: card titles, lanes, board statuses, the Contract's goal and paths, commands and step labels.
- State words on these pages use the page's state labels and next-step hints. New German labels cover the Contract statuses `candidate`, `approved`, `rejected` and `change_request`, the Run modes `governed`, `planned`, `ephemeral` and `legacy_inferred`, search readiness `ready`, the runner states `running`, `idle` and `not installed`, and the runner's observation states on the board (`unverified` and agent-loop-runner's attempt statuses such as `process_started`, `failed` and `cancelled`). An unknown token keeps its neutral English label.
- The German live-update announcer now names the Overview tab by its German name, „Übersicht“.
- The test that every template text has a German entry now also covers the texts templates pass to `$plain`, such as page titles.

English and other untranslated pages render the same bytes as before (voku/agent-loop#1699).

## [0.27.0] - 2026-12-14

### Changed

- With German, the text the page script writes reads German too:
  - status and error messages, button labels, aria labels and confirm prompts;
  - in decision recording, live workflow updates, the Copy buttons, the prompt preview, the local terminal session, image upload and the coding-agent panel.

  The layout sends the page language's translations of the script's texts as a JSON data block. The script itself stays the same bytes, so the Content-Security-Policy hash still allows it. A text without a translation, and every English page, keeps the English source; host names, paths, counts and the owner's own messages are filled in as given.
- The Workflow graph's inspector shows the same translated step label as the step list, when the page loads and after a live update. The raw step status still sets its tone. On an English page the label is the status with spaces for underscores, as in the step list.
- German state labels for the Run retirement statuses `superseded`, `abandoned` and `board_completed`, and for the interview question states `open`, `answered` and `waived` (voku/agent-loop#1699).

## [0.26.2] - 2026-12-14

### Changed

- With German, the rest of the task path reads German too:
  - the state words on the task page, its decision card and the task context (workflow state, next-step kind, Attention kind, review currency, why-now kind, outcome and proof states);
  - the next-step hint;
  - the same labels and hint in `/task/<id>/progress.json`, and the state and step pills of the Workflow tab (`/task/<id>/progress`), which polls it, so a live update keeps their language;
  - the notice after a card, board or decision action;
  - the error page's heading, explanation and navigation.

  A notice is kept as its English text and arguments and translated when it is shown. A state agent-ui has no label for keeps its neutral English label, and owner text, such as the exception message on an error page, stays as the owner sent it. English output is unchanged (voku/agent-loop#1699).

### Fixed

- The Code Map context page now displays blind-spot warnings without failing to render the page.

## [0.26.1] - 2026-12-13

### Fixed

- With German, the runner's Run control on the task page reads "Starten"; it shared the German entry of the noun "Run" (agent-loop's Run) and read "Run". Templates get `$tc(context, text)`, which reads agent-loop's `MessageCatalog` context entries (`context\x04text`), for an English text that translates differently by context. English output is unchanged.

## [0.26.0] - 2026-12-13

### Added

- The health response (`/__agent-ui/health`) states `language`, the language the server's pages render in: the agent-loop presentation language when agent-ui has a catalog for it, else `en`. `agent-ui status` passes it on when ready (`language` in `--format=json`, a `Language:` line in text) and gives `null` otherwise. agent-loop's front door uses it to offer the agent-ui decision overview only when it matches the CLI language (voku/agent-loop#1699). The health schema stays 1.

### Changed

- The task page (`/task/<id>`) renders its own headings, notes, labels, placeholders and buttons in the presentation language. With German, the page's own text around agent-loop's German decision card is German too; it was English. Owner text (card summary, Contract terms, hints, states, the delta's list labels) stays as the owner wrote it, and the footer and flash messages stay English. English output is unchanged (voku/agent-loop#1699).

### Fixed

- Requires voku/agent-learning 0.26.1 and syncs its extended `agent-learning-note` skill into `.claude/` and `.codex/`. CI installs 0.26.1, so the committed copies were stale and `ManagedSkillProjectionTest` failed.
- The test suite no longer depends on the developer's saved agent-loop session or default language. Since 0.25.0, a saved German language made tests that assert agent-ui and agent-loop labels fail locally (11 of 598); PHPUnit now points `AGENT_LOOP_INTERACTION_DIR` at an empty folder under `var/`.

## [0.25.0] - 2026-12-13

### Changed

- Requires agent-loop 0.21.38, which ships `MessageCatalog`.
- Board summaries and pending decisions appear earlier. Expand CLI commands, decision references and default review settings on demand (#276).
- A pending Contract decision is stated once on the Workflow page. Under agent-loop's decision card, the restated goal, scope, non-goals and acceptance criteria open on demand. Without an owner card they stay open. The approve and reject forms stay visible (#276).
- Setup shows each host's state first. Its prose, plans, install, sync and destructive removal open on demand. Removal still needs its confirmation (#276).

### Fixed

- The task overview no longer shows an empty box when the card has no status, priority or assignee.
- Long paths in decision-card facts wrap inside their column instead of overlapping the next one.
- The review-policy value field shows the input hint agent-loop's wizard gives for reviewer lists only on those questions, not on the integer question (#274).

### Added

- The decision path follows the project's presentation language. With `prompting.language: de` (or a German host-session or user default in agent-loop), the masthead, task navigation and context, decision card, Workflow decision block and `/coordination/decision` page show agent-ui's own labels in German; `<html lang>` names the rendered language. agent-ui's text is translated by its English source through agent-loop's `MessageCatalog` from `resources/i18n/<lang>.php`; a language without a catalog, or a configuration agent-loop cannot read, renders English. Owner text (the decision card's question, choices and details) stays as agent-loop wrote it. Other pages stay English for now.
- Contract cards show proposed GitHub Actions coverage. With a Loop version exposing publication and remote verification, the live briefing shows the exact candidate waiting for CI and Evidence links to the accepted Actions attempt (#274).

## [0.24.0] - 2026-12-13

### Added

- Contract explanations stay pinned to the card the developer saw (#270). Explanation links and decision forms carry the digest of the displayed explanation, so a newer save cannot replace the page or the decision behind it. A mismatched page is shown as unavailable on agent-loop releases before 0.21.35. With agent-loop 0.21.35 the task history shows the owner's recorded Contract decisions, field changes and links to the archived explanations.
- A read-only Coordination page (`GET /coordination`, under More → Tools) shows agent-loop's workspace-wide coordination view, the projection behind `agent-loop workflow status --all` (agent-loop #1406). Tasks appear in the owner's groups and order (human decision required, runnable or repairable, blocked, completed, unknown; a group it only counts is listed too, and a count it does not report says so) with the owner's counts, next action, claim, Sessions, blockers and the title of a pending decision; a task links to its task page, where the full decision card is shown, when that page opens: agent-kanban holds its card, active or archived, and the task route accepts its id. Any other task (one known only by its Contract, Run or Session, or an id such as `UI-COORD`) is marked as having no task page instead of linking to one that would not open; when the board cannot be asked at all (for example a board configuration agent-kanban refuses), the task is marked "task page not known" instead. Each task shows its Run id and agent-loop's board disagreements (owner, code and message) next to its blockers; a blocker is shown as "Blocker (owner)", not "Blocked by", because it also appears outside the blocked group. Unreadable sources and the owner's note are shown, and host runtime and workspace attribution are reported as unknown, as agent-loop reports them. A group whose owner count exceeds the entries agent-ui could read says how many it could not list (voku/agent-ui#256). The page has no actions and derives nothing itself; a coordination schema other than 1.0 is refused instead of rendered.

- A pending decision of a task agent-ui has no task page for (an id only a Contract, Run or Session knows, such as `UI-COORD`) is shown whole on a read-only page, `GET /coordination/decision?task=<id>`. The Coordination page links it as "full card". The page renders agent-loop's `human_decision.card` from its coordination view with the same decision card as the task page (question, goal, what is blocked, choices with their exact commands, then the details) and the owner's next action. It offers no form and records nothing: without a task page, the decision is answered with the choice's agent-loop command. A task without a pending decision card is a 404 (voku/agent-ui#256, item 2).

- The decision card shows agent-loop's proposed outcomes, on the task page and on `/coordination/decision`, next to the choices that would approve them. They are the acceptance criteria and declared behavior anchors approval would declare. After a revision, they also include the previous Contract declaration: its revision, whether an approval is recorded for it, and its criteria and anchors. Loop's verdict on whether the acceptance criteria changed is shown, as are the self-asserted attribution text and Loop's guidance to clarify before approving. Everything is the owner's wording, marked as not verified. Before this, the card parser dropped `proposed_outcomes`, so the page showed an approval command without the criteria it approves. A block agent-ui cannot read keeps the rest of the card and says so instead of disappearing (voku/agent-ui#256, item 2).

- The decision card also shows a Contract approval's other nested subject blocks, which agent-ui used to drop:
  - the developer interview: each question with its id, status, asker and role, why and evidence, and its answer or waiver, with who gave it, who recorded it, its evidence and `authority: none` where Loop says so; a round waiver; a record Loop could not read;
  - the focused test paths: Loop's summary, the committed globs and their warnings;
  - the validation guidance: project checks, preparation, Loop's findings by code, entry, executable and command, and warnings; it is shown only when Loop reports something;
  - the validation policy: the pre-review and acceptance commands, in order.

  They follow Loop's own order. A block in a shape agent-ui does not read is named as unreadable instead of being dropped (voku/agent-ui#256).

- The Coordination page shows agent-loop's `next_action_invocation` under a task's next action. The executable and each argument appear as separate tokens, as Loop hands them to a host, and a "template" mark appears where Loop marks the invocation as a template. A different shape shows no invocation, and the `next_action` text stays (voku/agent-ui#256, item 3).

- The board's lane moves are a named human's (agent-loop #1406). A "Moving as" field above the lanes remembers your name (in the browser, shared with the decision forms), and every move button and the task page's move form send it as the actor. agent-kanban records it as `Moved by` and `Moved from`. agent-loop reads them: a named move from work back to a waiting lane pauses the task until you move it on. Without a name, or without JavaScript, a move stays unattributed as before.
- Drag a card onto another lane to move it. A card can be dropped only on a lane its move buttons offer, and a drop sends the same form as that lane's button, so agent-kanban still checks the transition and agent-loop sees the same move. The buttons remain for keyboards and pages without JavaScript.
- The task page can archive a live card in a human's name (`POST /task/<id>/archive`): a disposition (`completed` or `dropped`) and a required "Archived by" name. agent-kanban records `Archive disposition` and `Archived by`, and agent-loop settles the task's open Run from them at its next command (retired as `board_completed`, or as abandoned). The form appears only on boards with an archive directory, and an archive without a name or with another disposition is refused before agent-kanban is called.

- A move or archive sent from a page that showed an older card is refused: the board's buttons and drops now send the revision they showed, as the task page already did, and agent-kanban's refusal (the card changed, or someone else holds it) is shown as "The card changed" (409) with its message instead of a generic error. A move or archive agent-kanban rejects as invalid (a transition the board does not permit) is a 400 with its message.

- `docs/usage.md` documents moving and archiving cards: the "Moving as" name, stale-revision and disallowed-move refusals, the named pause and resume, and that a board-completed Run is not a verified close. A pause needs a board whose transitions allow work to move back to a waiting lane; agent-kanban's default topology does not (`DOING` goes only to `VERIFY` or `BLOCKED`), and the page shows the transition to add.

- An archived card's task page can restore it in a human's name (`POST /task/<id>/restore`). A restore without a name, with a name of more than one line, or from a page that showed an older archive is refused before anything is written. agent-kanban records `Restored by` and `Restored at` and removes the archive fields. The live card's task page shows who restored it and when (agent-loop #1406). agent-loop leaves a card that a named human restored after the task's Run closed; a later Run of the task archives it as usual.

- The task page shows agent-loop's retirement of the task's Run, when it reports one: its status (`board completed`, `abandoned`, `superseded`), who retired it and when, and agent-loop's reason verbatim. A Run a named human ended by archiving its card as completed is thereby told apart from a Run closed through its validation and review gates: agent-loop's reason says it verified nothing.

### Changed

- Requires `voku/agent-loop ^0.21.35`, the release with decision history and provenance (voku/agent-loop#1741), and `voku/agent-learning ^0.26.0` (was `^0.25.1`): the checked-in `agent-learning-note` skill copies come from agent-learning 0.26.0, so an older release would no longer match them. The router block in `AGENTS.md` and the checked-in `.claude` and `.codex` copies of the agent-loop and agent-learning skills are regenerated with `init install-assets`. The router now routes pending decisions to the workflow skill and says that a complete `finish` reporting `isolated_workspace` leaves the reviewed change in that Run worktree for the host to integrate (voku/agent-loop#1735, #1745). The history page now calls agent-loop's `DecisionHistory` directly instead of probing for it, since every allowed release has it.
- Requires `voku/agent-loop ^0.21.34`. The router block in `AGENTS.md` is regenerated with `init sync-instructions`. It now ends each message to the developer with the question of every open decision, in a final paragraph of its own (voku/agent-loop#1723, #1726). It also includes 0.21.33's refactor line, which names `map refresh` and the bundle path printed by apply, and allows a short local label outside a governed task (voku/agent-loop#1709, #1710). Since 0.21.34, a Run that went back to build after a failed validation names that failure in its `verification` reason (voku/agent-loop#1722).
- Requires `voku/agent-loop ^0.21.32`. The checked-in `.claude` and `.codex` copies of `agent-loop-php-setup` are regenerated with `setup install-assets`: the skill now tells the host to start the setup wizard without an answers file and to re-run it between applied changes (voku/agent-loop#1705).
- Requires `voku/agent-loop ^0.21.31`. The checked-in `.claude` and `.codex` copies of `agent-loop-php-setup` are regenerated with `setup install-assets`: the skill now routes requests to configure project settings to `setup wizard --next` (voku/agent-loop#1697). Without the refresh, `ManagedSkillProjectionTest` fails as soon as 0.21.31 resolves, because agent-ui has no lock file.
- Pages that look up several cards resolve agent-loop's board root once per request instead of once per card. Resolving it walks the whole board tree, archive included, to refuse a symbolic link, and the Coordination page looked up a card for every governed task. On a workspace with 500 active cards, 500 archived cards and 200 Contracts, those lookups took 840 ms of the page; they now take 28 ms. The walk still runs once on every request, before any card is read (voku/agent-ui#256, item 5).
- The Knowledge page reads only what its selected tab shows. It used to compute the corpus analytics, the promotion readiness of every open Finding, and the full Finding and Proposal lists on every tab, and each of these reads the corpus again from agent-learning. With 500 Findings, 500 Proposals and 500 LearningNotes, the Findings, Proposals, Durable Rules, Archived Tasks and Analytics tabs now take 35–55 ms instead of about 70 ms. The HTML of every tab is unchanged. The overview still reads everything it shows (voku/agent-ui#256, item 5).

### Dependencies

- Require `voku/agent-kanban ^0.5.5`, for `Moved by`/`Moved from`, the named archive and the named restore (`Restored by`, `Restored at`; agent-kanban #84). 0.5.4 writes the archive fields into the live card before moving it, so an archive that fails part-way leaves a live card that a retry archives, and an already archived card is refused before anything is written (agent-kanban #82).
- Require `voku/agent-loop ^0.21.28`, the release that reads them: a card a named human restored after the task's Run closed stays on the board (agent-loop #1677; a restore in the same second as the close is archived again, and can be restored once more), and a named move back to a waiting lane pauses the Run, a named move on resumes it, and a named archive retires it as `board_completed` or as abandoned (agent-loop #1666, #1668, #1670). An end-to-end test drives this through the UI against the real Loop. The checked-in managed skills and subagents are regenerated from it (`setup install-assets`), and its coordination projection hands an all-digit task id over as a string.

## [0.23.0] - 2026-12-07

### Added

- The progress page shows the decision explanation an agent saved with agent-loop's `workflow explain <task-id> --from <file> --save` (agent-loop 0.21.17, `DecisionExplanationSurface`): its title, agent-loop's binding status (`current`, `stale` or `unbound`, with the owner's reason when it is not current) and agent-loop's own offline page, Mermaid diagrams included, at `/task/<id>/explanation.html`. The page is served under the same CSP sandbox as the review page (an opaque origin with no network, forms or navigation) and is a reading aid, not authority. When agent-loop cannot read the saved document, the page shows its error instead. Requires `voku/agent-loop ^0.21.17`.

### Changed

- The decision card leads with agent-loop's decision-first facts (agent-loop#1185): the decision as one question, the Contract goal and what is blocked, then what approval authorizes and the choices, and the rest of the owner's card under Details, in the order of Loop's own text output. The text stays verbatim. An owner that sends none of the three shows no lead block, and a value of another type yields no card.

## [0.22.0] - 2026-12-07

### Added

- The Setup page has a Review policy panel (#243). It shows agent-loop's committed review section (the one plans read), the working tree's, and the three review questions with their owner facts. Answers use the owner's own actions (keep, recommended, skip, change to a value) and are previewed through `InitWizardCommand::inspect()`: the page shows the owner's proposed values, the `init.json` fragment and the instruction, or the owner's refusal verbatim. Nothing is written; you apply the fragment and commit it.
- The Contract decision card shows the owner's `subject.review_budget` (agent-loop#1511): the attention budget, reviewers and required reviewers, each with its source and the profiles it applies to, the allowed range, and the owner's error when the policy is invalid. An absent or unreadable budget drops only that block, not the card. An unset reviewer list is shown as the owner's `preset` (each profile keeps its own reviewers), not as "none", and when the owner reports an invalid policy every unset value is shown as unavailable.
- The task page shows the owner's advisory developer hints for the current Contract (#241, `ContractSurface::developerHintsForManifest()`): each declared surface with its activity and entry points, verbatim. When the owner cannot read them the page says so instead of showing none.

### Changed

- Refreshed the checked-in Claude and Codex skills and the AGENTS.md router with `agent-loop setup install-assets`: the agent-learning 0.25 skills (`agent-hard-constraint-author`, `agent-learning-consumer`, `agent-learning-note`, `agent-skill-promotion`), agent-loop 0.21.16's `agent-loop-workflow` (the question first for every goal length when relaying an owner's printed decision, agent-loop#1577, for the finding on #247) and the router's rule for answering a host or hook that asks for a commit or push during a governed task, from `pipeline status`'s `commit_authority` (agent-loop#1481). Requires `voku/agent-loop ^0.21.16` and `voku/agent-learning ^0.25.0`; agent-loop 0.21.16 needs `voku/agent-map ^0.26.5`.
- Revising a Contract from the UI uses agent-loop's `TaskContractStore::reviseKeeping()` (agent-loop#1546). Fields the form does not edit (tags, behaviour anchors, pre-review validation, surfaces, operating prompts, base commit and still-matching observations) are kept by the owner under its lock instead of being dropped.
- The managed-asset drift test covers Claude and Codex skills and subagents, not only Claude skills.
- Refreshed the checked-in Claude and Codex skills from agent-loop 0.21.13 with `agent-loop setup install-assets`: adds `simulated-user-testing` and the `perf-empirical-scaling` and `sec-adversarial-verification` review rules.
- Requires `voku/agent-loop ^0.21.13` (for `reviseKeeping()`). `voku/agent-map ^0.26.0` stays allowed, which agent-loop needs since 0.21.9.
- The Review policy panel offers, per review question, only the answer actions agent-loop allows for it (`allowed_actions`, agent-loop#1531), in the owner's order: a required question has no `skip`, and one without a current value has no `keep`. The owner still decides every refusal, and the field is no longer repeated under Owner facts. Without the field (an older agent-loop) every action is offered as before. Requires `voku/agent-loop ^0.21.14`.
- Refreshed the checked-in Claude and Codex `agent-loop-workflow` skill and the AGENTS.md router from agent-loop 0.21.14 with `agent-loop setup install-assets`: decisions are presented decision first (agent-loop#1185).
- Allows `voku/agent-kanban ^0.5.0`, which agent-loop needs once it observes issue status through kanban (voku/agent-loop#1479). Kanban 0.5.0 only adds API, so `^0.4.9` stays allowed.
- Refreshed the checked-in Claude skills and subagents from agent-loop 0.21.9 (`agent-loop-code-review`, `agent-loop-workflow`, `agent-loop-blindspot-reviewer`, `agent-loop-code-reviewer`) with `agent-loop init install-assets --agent=claude`.

### Fixed

- A Contract decision that agent-loop projects as reject-only is now reachable (#242). While the board no longer wants a task, agent-loop allows only the plain rejection that gives it up, without approval or a change request. Before, the progress panel and the task page showed a Contract decision only when approval was allowed, so the reject form never appeared. Now both render a reject form posting to the existing CSRF-protected reject action, with kind `rejection` only and no approve button. With approval allowed, the controls are unchanged.

## [0.21.3] - 2026-12-02

### Fixed

- A Learning repository that agent-learning refuses to validate no longer turns the Knowledge pages into a bare "Something went wrong" 500. The page now returns 503 with agent-learning's own message, which names the record and the repair, and says that nothing was changed. One way to cause this is editing a durable guidance file such as `MEMORY.md` directly: an applied proposal pins the file's content hash, so the edit makes that proposal invalid.

## [0.21.2] - 2026-12-02

### Changed

- The Setup page asks the setup owner once for all hosts (`RepositorySetupService::reviewHosts()`, agent-loop 0.21.8) instead of four times per host. Owner planning for six hosts dropped from 1.86 s to 0.70 s on a downstream checkout, and the page renders in about 0.9 s under Xdebug. It shows the same projections, legal operations and plans as before, and install, remove and sync still re-plan through the owner before mutating.
- Requires `voku/agent-loop ^0.21.8`.

## [0.21.1] - 2026-12-02

### Added

- A task's terminal can be opened from its task page: **Execution → Coding-agent session → Open terminal**, choosing `codex`, `claude`, `agy` or a plain shell. Before, it took a separate `agent-ui session serve TASK` per task. The control plane starts the existing local cockpit for that task in the background on a free loopback port (new `--port=auto`) and opens it through a same-origin hand-off page, because the task page's `form-action 'self'` blocks a cross-origin redirect after a form POST. A running cockpit is reopened, not duplicated. A preserved tmux session is attached with its own host instead of being asked to start the chosen one; **Stop terminal transport** ends only the browser transport, and the task's tmux session and coding host keep running. The cockpit's security model is unchanged. Launching is opt-in: start the control plane with `AGENT_UI_TERMINAL_LAUNCH=1`, because anyone who can reach it then gets a shell with your OS user's privileges. The POST is CSRF-checked and refused unless the Host header is a loopback name, so a rebound DNS name cannot use it. The cockpit records its access URL in its private 0700 lock directory, which is removed with the transport. Nothing here starts, advances or closes the agent-loop lifecycle; the coding host does that through `enter` and `finish`.

### Fixed

- The Knowledge page no longer times out on a large Learning root. It read the catalog 40+ times per render, and every read re-validated the whole repository, including every Recall-selection history line. On a downstream project (~12,000 lines) it exceeded PHP's 30 s limit; it now takes one `LearningCatalog::snapshot()` (agent-learning 0.23.5) per render and loads in under half a second.
- The home page and board render about twice as fast on projects with a long Run history, thanks to agent-loop 0.21.7, which stops redoing per-task work in `projectMany()` (8.7 s → 3.9 s on a project with 236 Runs).

### Changed

- Requires `voku/agent-learning` `^0.23.5` (was `^0.23.0`) and `voku/agent-loop` `^0.21.7`.

- A validation pass that agent-loop's `finish` reused from the execution pipeline instead of executing the command (voku/agent-loop#1324) is shown as reused. The owner's report row carries `reused: true`; the evidence view's Executed column says `reused, not executed · recorded <time>` and the audit timeline says "Validation reused (not executed)" instead of an execution at that time. A report row without the field is treated as executed, as before. agent-ui reads only the owner's typed report field and never interprets `recorded_by`.

## [0.21.0] - 2026-11-29

### Changed

- agent-ui now requires agent-loop `^0.21.0`. agent-loop 0.21.0 removed its optional decision-advice integration (`human_decision.recommendation`, `agent-loop decision route`) together with its runtime dependency on `voku/agent-decision` (voku/agent-loop#1312). agent-ui never read that key or ran that command, so no UI code changes. The committed Claude/Codex skill projections are refreshed with `agent-loop init install-assets`, so `ManagedSkillProjectionTest` matches the 0.21 skills, and the removed decision-advice guidance is gone from them.

## [0.20.9] - 2026-11-29

### Fixed

- Revising a rejected Contract follows agent-loop 0.20.112, where a rejection stops autonomous re-planning (voku/agent-loop#1241, #1277). For a rejection (not a change request), the Revise Contract form now shows who rejected which revision and why, and needs an explicit checkbox that names that revision; the gateway passes it to `TaskContractStore::revise()` as `replanRejectedRevision`. Without it, or with a revision that is not the current rejected one, agent-loop refuses and the UI answers 400 with agent-loop's message instead of a generic 500; nothing is written. Resubmitting the form after the task was already re-planned still ends in the generic 500 page (nothing is written): agent-loop's refusal for that case carries no typed code yet. A change request revises as before. The decision form and the rejection notice no longer say that a rejection routes the agent to a new revision. Requires `voku/agent-loop` `^0.20.112`; the Claude and Codex projections of `agent-loop-workflow` are refreshed from it, and the local-terminal browser check no longer pins the step Loop routes to after approval (0.20.112 routes an execution profile to `pipeline status`), only that no human decision is pending.
- Viewing a task (`GET /task/{id}`) or its Workflow page (`GET /task/{id}/progress`) with `agent-loop-runner` installed no longer creates a missing ExecutionPlan or ExecutionState. Both pages read the Runner through its read-only `observeStatus()` (agent-loop-runner 0.1.13, built on agent-loop 0.20.111's `observeProjection()`), not through `status()`, which prepares execution. When nothing is prepared, the page says so and offers no Runner control. Run, Resume and Cancel still check their legality through `status()` on POST (#189).
- CI would fail with agent-loop 0.20.111: its router block and `agent-loop-surgical-edit` skill changed (#1251). The Claude/Codex projections and `AGENTS.md` are refreshed with `agent-loop init install-assets`. The floors are now agent-loop `^0.20.111` and agent-loop-runner `^0.1.13` (`conflict` `<0.1.13`).
- `ControlPlaneHostGuardTest` could fail with "Could not connect to the PHP development server" on a busy machine. The test released its probe port before `php -S` bound it, so a parallel test server could take the port: our server then exited with "Address already in use", while the readiness check connected to the other server. The test now waits for its own server's start line on that port and retries on a new port when it loses the race.
- CI failed once `voku/agent-loop` 0.20.109 was released: its `agent-loop-l2-context` and `agent-loop-task-start` skills changed, so `ManagedSkillProjectionTest` no longer matched the committed projections on the highest graph. The Claude/Codex projections are refreshed with `agent-loop init install-assets`, and the Loop floor is now `^0.20.109`, so the lowest supported graph projects the same skills.
- "Work & review" failed with a server error for a task whose Learning decision deferred a follow-up without a reason: agent-loop's `DeferredFollowUp::$reason` is nullable. The page now shows "not recorded".
- The Workflow page's runner panel said "Human decisions are satisfied" and offered to continue whenever `agent-loop-runner` was installed, even while a human decision waited. The UI was asserting a readiness it had not checked. The panel now appears only when the Runner reports Run or Resume as legal and no human decision waits. It is labelled as a Runner observation.
- Board and Overview cards showed an "unknown" status pill on every card without a kanban status. An empty status is no longer rendered.
- The Runner-optional matrix (`runner-absent`, `runner-installed`) failed after the home page heading became "Overview": `tools/runner-optional-smoke.php` still expected the removed "Developer Cockpit" text on `/`. The smoke now checks the Overview heading.
- CI failed on `main` once `voku/agent-loop` 0.20.108 was released: its `agent-loop-l2-context`, `agent-loop-task-start` and `agent-loop-workflow` skills, its subagents and its router instructions changed, so `ManagedSkillProjectionTest` no longer matched the committed projections on the highest graph. The Claude/Codex skill and subagent projections and `AGENTS.md` are refreshed with `agent-loop init install-assets`, and the Loop floor is now `^0.20.108` so the lowest supported graph projects the same skills.

### Added

- A task whose card was archived on the board opens read-only instead of answering "Page not found". The card comes from agent-kanban's archive through its typed `findArchived()` (0.4.9), so its Contract, workflow, evidence and history stay reachable. The header marks it "archived". No lane move is offered and Edit card is hidden; `/edit` answers 404, and a move, claim or edit POST is still refused by agent-kanban. The agent-kanban floor is now `^0.4.9`.
- A candidate Contract revision can get a change request from the UI, not only an approval or a rejection. The decline form next to the approval asks you to pick "Request changes" (the default) or "Reject", and records the change request through agent-loop's `WorkflowHumanDecisionService::requestContractChanges()`, so the revision is stored with `rejection_kind` = `change_request`, as `workflow request-changes` stores it. The agent-loop floor is now `^0.20.110`, the first release with that API.
- Where a human decision waits, the task page and the Workflow workspace now show agent-loop's typed decision card (`WorkflowDecisionCard`) verbatim before any form: title, subject, why now (including the revision delta), what may change, what is out of scope, proof, what approval authorizes, the choices with their exact commands, and what the owner does not know. Gates without a UI form, such as risk acceptance or Contract supersession, now show their card instead of only the raw next action. The card is read through Loop's `projectManifest()` from the manifest the page already projects, so it carries the same run-policy blockers as the CLI card. An unknown schema major version or field shape yields no card rather than a partial one. A gate that has only a card now also raises the task's decision link and the Workspace's waiting badge.

### Changed

- This repository records that agents may publish. `.agent-loop/init.json` sets `host_policy.publication` to `host_managed`, with the maintainer's reason, and the projected `git push`, `gh pr create` and `gh pr merge` deny rules are removed from `.claude/settings.json`. `init host-status` reports `policy: waived`, and `init sync-policy` no longer writes them back. agent-loop's Contract approval, review, exact-head CI and merge gates are unchanged. The setting is recorded attribution, not an authenticated permission.
- Overview board cards show agent-loop's next-action kind and a "board ≠ workflow" mark when owners disagree, so workflow changes are visible on the board without opening each task.
- One name for the task's workflow page: "Workspace", "Cockpit" and "Task Cockpit" are now "Workflow", as in the task navigation.
- The task page's Execution section (coding-agent handoff and Runner controls) is a disclosure. It opens on its own only when the Runner reports a legal control.
- The masthead leads with the workflow: Overview, Tasks and Knowledge. Map, Prompts, Commands and Setup moved under a native "More" disclosure. It stays closed and marks itself current while you are on one of those pages. No route was removed.
- Task navigation leads with the task story (Task, Workflow, Contract, Work & review, Evidence, History). Context & constraints, Prompts, Learning and Edit card are under "More".
- The task page opens with owner disagreements and the waiting decision, ahead of current state and the context and work summaries. Owner reference marks are collapsed by default. The UI-authored "Decision briefing" is replaced by the owner card, and the full Contract terms beside the approval form are collapsed while the card is shown.
- The Overview is focused on work: "Needs you", current work, the board and Learning, followed by one compact "Supporting tools" line each for Map, Runner and Setup.

### Removed

- The Overview's "Kanban Flow" tile, which counted guessed lane names (`in_progress`, `review`, `done`) that this board does not use. Also removed: the "Attention Radar" tile, which duplicated "Needs you" and linked to a missing anchor, and the "Architecture Pulse" panel, along with the Map graph build it needed on every Overview load.

## [0.20.8] - 2026-11-21

### Changed

- Require `voku/agent-learning` `^0.21.0` and `voku/agent-loop` `^0.20.102`. The previous `^0.20.0` Learning range held the UI at Loop 0.20.101, because every later Loop release requires Learning `^0.21.0`; under 0.x caret semantics the two ranges did not overlap. The Loop floor now names the oldest release that resolves with this Learning range instead of an unsatisfiable `^0.20.98`. Supersedes the Renovate update #193.
- Require `voku/agent-recall-compiler` `^0.29.5` and refresh the committed Claude/Codex projections of the `agent-learning-consumer`, `agent-learning-note` and `agent-recall-consumer` skills from those owners. `ManagedSkillProjectionTest` compares the projections byte-for-byte with the installed owner sources, and the Recall skill changed in 0.29.5 (identical through 0.29.8), so the lowest supported graph must not resolve an older Recall.

## [0.20.7] - 2026-11-19

### Fixed

- The managed `agent-recall-consumer` skill linked the Recall package embedding documentation with a relative `../../../docs/embedding.md`, which resolved against this repository once projected. It now uses the absolute package URL from `voku/agent-recall-compiler` 0.29.2 (voku/agent-recall-compiler#284); both Claude and Codex projections are refreshed with `agent-loop init install-assets`.

### Dependencies

- Require `voku/agent-recall-compiler ^0.29.2`, the release that ships the fixed skill, so the lowest supported graph matches the committed projection.

## [0.20.6] - 2026-11-19

### Dependencies

- Allow `voku/agent-map ^0.23.0` alongside `^0.22.3`. It resolves with `voku/agent-loop` 0.20.99, `voku/agent-recall-compiler` 0.29.1 and `voku/agent-edit` 0.6.4, the first owner releases that accept it (supersedes #190). agent-map 0.23.0 only adds pluggable template dialects, an experimental Smarty evidence API and Smarty/Blade template-reference fixes; the UI uses none of the changed APIs and does not consume the experimental Smarty API.
- Require `voku/agent-recall-compiler ^0.29.1`: the committed managed `agent-recall-consumer` skill projection comes from 0.29.1, so the lowest supported graph must install that release; the skill is refreshed from the released owner sources.

## [0.20.5] - 2026-11-19

### Fixed

- Board shows owner-backed pending Execution Attention inside the existing cards and counts it in "Needs my decision", read through agent-loop's read-only `observePendingAttention()`. An unreadable owner observation is reported as "Decision visibility incomplete" with links to every affected card, never as "no decision" (#184).
- The task overview distinguishes unavailable Attention from confirmed absence, and when the workflow projection fails while Execution still reports pending Attention it opens a read-only fallback with the escaped owner facts and no invented next action or approval control (#184).
- `GET /board` and `GET /` read Runner state only through its read-only journal observation, so they no longer recreate missing ExecutionPlan/ExecutionState artifacts (#184). Runner observations are bound to agent-loop's current execution identity through the typed `ExecutionGateway::observeCurrentExecutionBinding()`; a different Run, Contract revision or plan is shown as `stale`, an unprovable binding as `unverified`, and neither counts as current execution or grants a control (voku/agent-loop#1062).
- Board "executing" / Runner-"blocked" filters and the Home active-runner list classify Runner observations by Runner's `AttemptStatus` (`process_started` running; `failed` / `cancelled` interrupted) instead of status strings Runner never emits (#188).

### Dependencies

- Require `voku/agent-loop ^0.20.98` and `voku/agent-learning ^0.20.0` (#187 already required `voku/agent-recall-compiler ^0.29.0`). The optional `voku/agent-loop-runner` stays optional but conflicts with releases below 0.1.11, which lack the read-only journal observation (#184).
- Refresh the managed Claude/Codex skills and project-instruction router from the released owner sources.

### Known limitations

- With Runner installed, `GET /task/{id}` and `GET /task/{id}/progress` still use Runner's authority-bearing `status()` and can prepare missing execution artifacts (#189). Host-native installations without Runner are not affected.

## [0.20.4] - 2026-11-11

### Added

- Visual work and attention cockpit on the Kanban board (`/board`, #183):
  - Card view surfaces orthogonal dimensions side by side: authoritative Kanban lane/status, Loop workflow state, canonical next action, outstanding human decisions, and optional fresh Runner execution observations.
  - Prominent 1-click decision button ("Needs Human Decision →") directly linking to the decision surface (`/task/{id}/progress#ws-overview`) when `decision_required` is projected.
  - Cockpit quick-filters for "Needs my decision", "Currently executing", "Blocked / Interrupted", and "Board and workflow disagree".
  - Canonical next action displayed with executable command preview on each card.
  - Disagreements between owners clearly highlighted with deep-link navigation to the task progress cockpit.

## [0.20.3] - 2026-11-11

### Fixed

- A project whose agent-kanban configuration cannot be resolved now shows a "Board not configured" page with agent-kanban's own message and a link to Setup (HTTP 503) instead of a generic 500 (UI-8128371174099913012).
- A decision that was just recorded is never shown as an unsubmitted draft for the decision that follows it.
- A human decision that appears while the Workflow steps or Prompts tab is open is announced through a live status region, in addition to the Overview badge.
- Decision reasons and responses enforce agent-loop's 4000-byte limit in the browser, counting multi-byte characters; the server check stays authoritative.

## [0.20.2] - 2026-11-11

### Added

- Task workspace (`/task/{id}/progress`) reworked around the CLI terminal (UI-483895334605852449):
  - Resizable terminal beside the workflow: keyboard- and pointer-operable width splitter and height handle, side-by-side / stacked / terminal-only / workflow-only layouts, fit-to-window and fullscreen, remembered per viewer (localStorage, best effort); the same tmux session is kept throughout.
  - Workflow panels as tabs (Overview with decisions, Workflow steps with graph and list, Prompts); without JavaScript every panel renders in order and the tabs are in-page links.
  - Prompt Workbench embedded in the Prompts panel from the same server-rendered form (`GET /task/{id}/prompts?_fragment=form`).
  - "Insert in terminal" for single-line text such as the canonical next action and the quick `enter`/`finish` commands, via a CSRF-protected `POST /_local/session/insert` (never presses Enter; works the same for any CLI or shell). Multi-line prompts stay Copy-only, because a newline can act as Enter in programs without bracketed paste.
- Human decisions on owner-typed APIs:
  - Reject a candidate Contract revision with a reason (`POST /task/{id}/reject`), bound to the reviewed revision and repository HEAD.
  - Resolve Attention with an optional response for the resumed stage, bound to the reviewed run, Contract revision, plan digest, attempt, candidate and HEAD; the workspace shows that identity and the Attention history.
  - agent-loop's human review page rendered in a CSP-sandboxed document (`GET /task/{id}/review.html`), shown inline with the review acknowledgement as a reading aid only.
  - Owner refusals (stale revision, moved HEAD, …) are shown verbatim on enhanced decision forms and stay visible across the live refresh; typed reasons/responses are restored only into the same decision and otherwise shown complete and read-only, never carried into a newer decision; the approver name is remembered per viewer.
  - A pending decision always reveals the workflow panels, even when the viewer saved the terminal-only layout.

### Changed

- Require `voku/agent-loop` `^0.20.91` for the typed human-decision API.
- Attention resolutions are read through `WorkflowHumanDecisionService` instead of parsing agent-loop's private resolution files; Contract approval passes the expected revision (and, from the workspace, the reviewed HEAD) directly to the owner.
- The task overview links to the workspace for Attention resolution instead of rendering a second, identity-less form.
- `POST /task/{id}/attention` now requires the reviewed identity (`revision`, `execution_plan_digest`, `attempt`, `candidate_revision`, `head_commit`) rendered by the workspace form; requests without it, including pages opened before the upgrade, are refused and nothing is recorded.

## [0.20.1] - 2026-11-10

### Fixed

- Preserve same-origin form Origin header under strict referrer policy (#168):
  - Change page `Referrer-Policy` to `same-origin` so that native browser forms in Chromium with JavaScript disabled send an acceptable Origin rather than `Origin: null`, preventing false HTTP 403 cross-origin rejections while keeping cross-site referrer information suppressed.
  - Add Playwright browser integration tests in Chromium for both native no-JS POST and JavaScript-enhanced Attention resolution, verifying freshness, re-entry, and rejection of stale and invalid CSRF submissions.

## [0.20.0] - 2026-11-10

### Added

- Human Attention Resolution (#167, #59):
  - Direct browser-based resolution of `agent-loop` Attention requirements (`POST /task/{id}/attention`) with CSRF protection, explicit non-empty human actor requirements, and zero-JS accessibility.
  - Decision context, consequence explanations, authority boundaries, and fresh state refresh without manual CLI invocation.
  - Fail-closed validation rejecting empty actors, invalid IDs, unauthorized transitions, and stale execution attempts.
  - Strict heading accessibility hierarchy (`h1` -> `h2` -> `h3`) across decision panels and workflow subviews.
- End-to-End Workflow Dogfood (#169, #59):
  - Comprehensive integration test (`tests/Integration/EndToEndWorkflowDogfoodTest.php`) verifying the entire multi-attempt governed task lifecycle on real git and loop fixtures.
  - Task creation, Contract proposal & human approval, governed enter, attention interruption, browser attention resolution, stage continuation attempt 2, stage verify pass, review report check, human review acknowledgement gate, learning finding & note publication, through downstream task Recall delivery.
- Learning → Recall Lineage (#169, #59):
  - Bidirectional precedent lineage tracking across tasks and knowledge views:
    - Forward lineage: `ContextExplanationGateway::deliveredPrecedentsByNote()` parses selection reports in `.agent-loop/recall/` to determine which downstream tasks received notes derived from a given task or finding.
    - Backward lineage: `DeliveredPrecedentComposer` shows which preceding tasks taught each delivered precedent with direct links back to origin tasks and findings.
    - Exposed downstream task deliveries in `templates/knowledge/task.php` (under Learning notes) and `templates/knowledge/finding.php` (under Derived Learning Notes & Downstream Reuse).
    - Hyperlinked `sourceProposal`, `sourceRef`, and `subjectId` in `templates/context/index.php` directly to canonical `/knowledge/proposals/{id}` and `/knowledge/findings/{id}` views.
- Session Recovery, History Timeline & Re-Entry Continuation (#170, #59):
  - Authoritative Attention requirements and human resolutions recorded and placed on `/task/{id}/history` timeline with timestamps, actors, stage identities, and attempts via `HumanDecisionGateway::attentionResolutions()`.
  - Injected `RunnerGateway` into `WorkflowProgressAction` to expose an Execution Continuation panel directly on `/task/{id}/progress`, enabling one-click `Resume execution` or `Run stage` via the managed runner without manual CLI reconstruction.
  - Support `?recipe=` query parameter in `PromptWorkbenchAction`, automatically defaulting to `continue-until-done` with pre-populated acceptance criteria for governed task handoffs (`/task/{id}/handoff`).

## [0.19.1] - 2026-11-09

### Added

- Terminal Workbench developer ergonomics:
  - Add `--host=agy` (Antigravity) support to `agent-ui session start` CLI command.
  - Interactive shell resolution: detect and prefer user's configured `$SHELL` (e.g. `/bin/bash` or `/bin/zsh` with full line editing, readline history, and tab completion), falling back cleanly to `/bin/bash`, `/usr/bin/bash`, or `/bin/sh`.
  - Fallback search in `$HOME/.local/bin` for CLI tools (`agy`, `codex`, `claude`) when started from minimal PATH environments.
  - Dynamically adapt tmux window sizing (`window-size latest`) to client browser viewport dimensions.
  - Provide one-click Copy buttons for `vendor/bin/agent-loop enter <task-id> --format=json` and `vendor/bin/agent-loop finish <task-id> --format=json` directly in the terminal workbench briefing.
  - Project active external terminal attach command (`tmux -L agent-ui attach-session -t =...`) with one-click Copy in the web UI for seamless switching between browser and local native terminal.
  - Prominently position interactive terminal iframe above observational activity panel for immediate access.

### Fixed

- Support HTTP `HEAD` requests across all routes complying with RFC 9110 by matching read routes and suppressing response bodies while preserving status codes and headers (UI-14).
- Display the project prefix in the masthead meta across Knowledge pages (`index`, `finding`, `proposal`, `guidance`, `dream`, `task`) via `BoardProjectionGateway` (UI-14).
- Bound the home overview "Current work" listing to at most 10 active tasks, filtering out completed/terminal items, and provide a direct link to the full Board when additional tasks are active (UI-14).
- Archive completed backlog card `UI-14`.
- Acknowledge UI review, record learning, and archive completed blindspot card `UI-1`.
- Archive workflow cards `UI-18` and `UI-19` with resolution handoff notes (upstream owner boundaries and proxy bootstrap documentation), clearing the active Kanban board.

## [0.19.0] - 2026-11-09

### Added

- Unified workflow terminal workbench (`vendor/bin/agent-ui session serve <task-id>`):
  - Embed an interactive PTY beside the live Loop workflow timeline and human decision briefing (#138, #139, #140, #150).
  - Loopback-bound (`127.0.0.1`), origin-verified, and CSRF-authenticated local gateway (`local-cockpit.cjs`) isolating the terminal transport and private PHP backend (#152).
  - Open, agent-agnostic interactive shell (`/bin/sh -i`) running in persistent `tmux`, with automatic injection of `AGENT_LOOP_TASK_ID` and `AGENT_UI_PROJECT_ROOT` (#141).
  - First-class shortcuts for `agy` (Antigravity), `codex`, and `claude` with dynamic PATH detection (#141, #156).
  - Private task-scoped image and screenshot attachment bridge supporting PNG, JPEG, WebP, and GIF with signature validation and clipboard paste (#142, #146, #148).
- Structured coding-agent activity & observational panel:
  - Multi-provider activity feed operating strictly as observational state beside authoritative `agent-loop` progress (#154, #156).
  - Codex App Server JSON-RPC integration (`codex app-server`) supporting active thread/turn tracking, streaming deltas, and one-time deliberate HTML approvals for command execution and file changes (#154).
  - Claude Code stream-json adapter launching `claude -p --input-format stream-json --output-format stream-json` with fail-closed permissions and secret redaction (#156).

### Fixed

- ControlPlaneHostGuard socket client race condition on PHP 8.4 dev server startup (#156).
- Neutralize provider prompt helper copy across all structured coding agents (#156).

## [0.18.17] - 2026-10-24

### Changed

- Require the security-fixed Loop, Runner, Kanban, Learning, Map, and Recall release floors, and exercise the released owner stack in cross-use tests.
- Align cross-owner tests with revision-bound approvals and Map's explicit `outside-root` stale diagnosis; refresh the installed Claude and Codex assets from the released owners.

### Added

- A `Rendered verification` workflow (`.github/workflows/rendered-verification.yml`, runs on `ci/**` branches and on demand) that builds a realistic Learning fixture, starts the app and measures the Knowledge navigation in Chromium at 320, 375 and 1280px in light and dark: horizontal overflow, `aria-current` count, numeric text contrast, keyboard reachability with a visible focus indicator on every link, and zero-JS destinations. It is evidence for agent-ui#58 Slice E, not a conformance claim; the screenshots are uploaded as an artifact.

### Fixed

- The Host/Origin guard now compares the complete normalized origin (scheme, host, and effective port) and rejects malformed Origin values instead of accepting any Origin with the same hostname.
- The Knowledge navigation group labels ("Learning flow", "History & analysis") were 3.49:1 against the light background, below the 4.5:1 minimum for small text; the rendered check measured this, and the labels now use `--ink-soft`. The same audit then measured every main page and found 917 low-contrast text elements in 10 colour pairs, nearly all `--ink-faint` (3.49:1 light, 4.12-4.41:1 dark), the half-transparent Copy button (2.36:1) and the breadcrumb separators (1.98:1). `--ink-faint` is now `#5f6880` / `#868fa6`, the Copy button is no longer hover-faded, and the audit runs `--strict` so a regression fails CI. Text on gradients or images (about 800 elements) is not judged. `DesignTokenContrastTest` also pins the token contrast in `composer test` without a browser: `--ink`, `--ink-soft` and `--ink-faint` against every surface token in light and dark must stay at least 4.5:1, and the Copy button and breadcrumb separators must not be faded at rest (a regression of each fails it).

## [0.18.16] - 2026-10-20

### Fixed

- Long, unbroken owner-provided history details now wrap within their container on narrow screens instead of overflowing.

### Changed

- The README describes the current Work, Knowledge, Code and Tools navigation and every task route, including progress, contract, edit and the handoff redirect.
- Regenerate the managed Claude skills and subagents from their first-party sources; executable hooks remain unregistered.
- Require released `voku/agent-learning` `^0.18.35` and synchronize the managed Claude consumer skill projection to its approved-before-supersession guidance.

## [0.18.15] - 2026-10-19

### Fixed

- The `agent-ui` launcher now passes the consuming Composer autoloader to the built-in server router, so installed packages can serve UI routes without depending on a checkout-local `vendor/` directory.

### Changed

- Update the minimum released `agent-learning` and `agent-loop` versions to match the managed skill sources, and align the optional Runner test with Runner-owned cancel capability.
- Remove the SSH-only Runner VCS override now that `voku/agent-loop-runner` is available from Packagist; raise the PHPStan floor to a release that supports the repository's repeatable PHPUnit coverage attributes.
- Refresh the checked-in Claude skills from the current released owner sources.


### Changed

- Knowledge navigation is grouped by learning lifecycle instead of seven equal peer tabs: Overview, then a labelled "Learning flow" list (Findings → Proposals → Durable Rules), then a labelled "History & analysis" list (Archived Tasks, Analytics & Evolution, Dream). Presentation only (agent-ui#58 Slice D): every route and query parameter, every agent-learning projection and the `aria-current` marker on the active destination are unchanged, and no JavaScript is involved.
## [0.18.14] - 2026-10-09

### Changed

- Require `voku/agent-map` `^0.22.0` with the releases that resolve together with it: `voku/agent-loop` `^0.20.64`, `voku/agent-learning` `^0.18.32` and `voku/agent-recall-compiler` `^0.25.8`. No UI behavior change; the suite and PHPStan pass against this release set.

## [0.18.13] - 2026-10-08

### Added

- `/task/{id}/learning` has a "Precedents Recall delivered" panel: the LearningNote precedents Recall's persisted context for that task reports, each as delivered or not delivered with Recall's own reason, with the evidence state and, where agent-learning's own chain can be followed (note → source Finding → task), a link to the task that taught it. Together with the "Learning notes" panel this closes the Finding → LearningNote → delivered-to-a-later-task rung of the learning ladder on one page, from owner facts only (#59).
- Delivery is the only claim made. The panel says so ("Delivery is shown, not effect") and says nothing about use, application or outcome, because no owner records any.
- Unknown stays unknown: a task whose Recall context was never compiled, one that could not be verified, and one that was read and holds no precedent are three different messages; an item Recall recorded without a note id, or naming a note Learning does not return, shows why its origin cannot be followed instead of an empty "taught by".

### Changed

- Requires `voku/agent-map` `^0.21.0`, `voku/agent-loop` `^0.20.63` and `voku/agent-recall-compiler` `^0.25.6`: agent-loop 0.20.63 requires agent-map `^0.21.0`, so the previous `^0.20.0` could not resolve next to it. The suite, PHPStan, template lint and cs-check pass against agent-map 0.21.0.
- Earlier: required `voku/agent-map` `^0.20.0`, matching the Map dependency of `voku/agent-loop` `0.20.57` and allowing both packages to resolve in consuming projects.
- The page lede no longer claims that only agent-learning lineage appears: delivery facts come from agent-recall-compiler and are labelled as such.
- `KnowledgeAction` takes a `DeliveredPrecedentComposer`; the four test constructions were updated.
- Requires `voku/agent-recall-compiler` `^0.25.2` for the typed `CompiledContextExplainItem::$subjectId` (voku/agent-recall-compiler#220, #221), so the note is joined by a field, not by taking apart Recall's `learning-precedent:<id>` format.

### Validation

- PR #100 passed the PHP 8.3/8.4/8.5 `composer ci` matrix, the PHP 8.3 lowest-supported dependency graph and the Runner optional matrix against agent-map 0.21.0, agent-loop 0.20.63 and agent-recall-compiler 0.25.6 (two jobs needed a re-run after Packagist served stale agent-loop metadata to some runners).
- `LearningReturnLoopPageTest` runs the whole ladder through agent-loop's real front door: APP-1 is entered and finished, a Finding is recorded and a note published from it, then APP-2 is entered and Recall compiles the note. It reads `/task/APP-2/learning` and asserts the note, "delivered", the link back to APP-1, the caveat and the absence of any claim of effect; that a never-compiled task says so rather than "no precedents"; and that the teaching task is not handed its own note. `DeliveredPrecedentComposerTest` covers a precedent held back by active guidance (Recall's reason verbatim), an item with no note id, a note Learning does not return, non-precedent items, and missing context. Six mutants (delivery always true, reason dropped, no kind filter, unresolved origin shown as empty, caveat removed, wrong origin link) each fail the suite.
- Rendered the ladder in Chromium and read it: APP-2 has no Findings or notes of its own, and its page shows the note, "delivered", "evidence verified" and "Taught by APP-1". That reading found the stale lede above.
- Not provided: the reverse direction (from a note, every later task it was delivered to). It would mean reading every task's persisted Recall context per page view, which is a UI-side index; it needs an owner projection first.
- Local `composer ci`: 352 tests, PHPStan and php-cs-fixer clean, against a local copy of the unreleased Recall change; re-run against the released package before merging.

## [0.18.12] - 2026-10-03

### Added

- Every task view carries a "Go to the decision agent-loop is waiting for" link to `/task/{id}#decision` while agent-loop's human-decision projection lists a recordable action, and the decision panel is its target. The controls sit well below the header on the overview and the Contract, Work, Evidence and History views have none, so a returning reader saw "command template" in the header and had to know that the owner models "a human must acknowledge this report" as a command a human runs, and where the form lives. The link follows the owner's action list, not the next-action kind: the kind alone would miss the review acknowledgement and the Learning decision.

### Fixed

- The task overview returned a 500 whenever the review report being acknowledged had a finding. The panel read `->severity->value`, but agent-loop projects a finding's severity as a string, so the first review with one finding broke the page at the moment the human was asked to act (present since the panel was added; no earlier test ran a governed task far enough to have a review report). Findings now print with the owner's severity word.
- Lists of paths, commands and ids ran together on one line. `.stack` separates its children with a top margin, which does nothing to inline elements, so a Contract scope of `src/Greeter.php` and `tests/GreeterTest.php` read as the single path `src/Greeter.phptests/GreeterTest.php` on the screen where a human approves it, and likewise on the Contract and Work pages and wherever the Knowledge pages list ids. Such entries are now block-level, as wide as their text, wrap when long, and leave buttons and pills alone.
- The Contract delta in the decision panel puts each added or removed entry on its own line. A reworded criterion is one removal and one addition; on one run the reader had to find where each ended.

### Validation

- Dogfooded the four decision states against a real governed task in a scratch repository (a proposed Contract, a revised Contract after an approval, a finished run awaiting review acknowledgement, and the Learning decision after it), screenshotting each and reading it against the six questions the workbench epic (#59) asks of a decision. The 500, the concatenated paths and the unreachable panel were found that way.
- `ReviewAcknowledgementDecisionTest` runs the real governed run (approved Contract, `enter`, work inside scope, `finish`) and reads the findings back from agent-loop's own projection; it fails against the previous template with the 500. Five mutants of the link (never shown, always shown, no anchor, derived from the next-action kind, wrong anchor) each fail it. `StackListLayoutTest` (four mutants killed) and `ContractDecisionDeltaPageTest` pin the other two fixes. The stylesheet rule was also checked in Chromium by walking every `.stack` on the Task, Contract, Work and History views and finding no remaining inline siblings.
- PR #92 exact head `4266bc2858146a2c68f6ac86bbd8a6d97afe5515` passed the PHP 8.3/8.4/8.5 `composer ci` matrix, the PHP 8.3 lowest-supported dependency graph and the Runner optional matrix (12 check runs across the two workflows), and its merge commit `f90f585597d14ebd39f4c7257d768d77d8336593` passed the same six checks on `main`. The first run of that head had five jobs fail identically at `composer install` with `Could not authenticate against github.com`, before any test ran; they were re-run once and passed, and no code changed in between. CodeRabbit's review raised no blocking finding; its one nitpick (strip CSS comments before `StackListLayoutTest` matches a rule) is correct but trivial and was not applied.
- Local `composer ci`: 343 tests, 1705 assertions, PHPStan and php-cs-fixer clean.

### Known gap, not addressed here

- agent-loop projects which human action is recordable (and the review digest) but not the decision's subject, why authority is required, the evidence that bears on it, or the consequence of each choice. The panel shows the owner facts it already has (the Contract, its delta, the findings, the digest); choosing which other facts are material to a decision would be a policy the UI does not own, so it is left for a typed owner projection.

## [0.18.11] - 2026-10-03

### Added

- `/task/{id}/learning` shows the LearningNote a task taught, between its Findings and its Proposals, completing the Finding → LearningNote rung of the learning ladder on the page that lists the others. Each note carries its title, guidance, status, evidence state, pattern key and links to its source Findings, and is labelled as precedent rather than policy.
- Only notes with an explicit note-derivation relation in the task's lineage are listed. agent-learning's precedent query also tops its result up with every other active note so Recall can match them by scope; listing those would claim lineage nobody recorded.
- The page never repairs Learning's cache. The lineage projection is read in agent-learning's non-repairing mode, so an absent, empty or stale projection is reported on the page (announced as a status message) instead of being rebuilt by a GET or rendered as an empty list that reads as "this task taught nothing". A project with no Learning root and an unreadable answer each get their own message.

### Changed

- Requires `voku/agent-learning` `^0.18.28` for `LearningLineageService`'s `$repairProjection` option (voku/agent-learning#144, #145).

### Validation

- `TaskLearningNotesPageTest` (6 tests) builds a real Finding and published note through the owner APIs and renders the page through the router. It pins that the note and its source Finding link appear; that an active note outside the task's lineage does not; that a stale projection is reported, announced and left byte- and mtime-identical, and that `verifyCurrent()` still reports it stale afterwards; that an absent projection is not created; that Findings still render when the projection is behind; and that a project without Learning does not say "no notes". Four of five mutants fail (repair on read, listing all precedents, collapsing stale into empty, dropping the status announcement); the fifth, ignoring the relation kind, is equivalent against today's graph and is kept as a guard.
- PR #90 exact head `ce8a5ae697300fba13479be343cf6f740237c208` passed the PHP 8.3/8.4/8.5 `composer ci` matrix, the PHP 8.3 lowest-supported dependency graph and the Runner optional matrix (12 check runs across the two workflows), and its merge commit `e5b2e213c0d631ededacf4dd035454287cc8a211` passed the same six checks on `main`. CodeRabbit's review of that head was still in progress and had posted no findings when it was merged, so this change has no second bot pass; the tests above are its coverage.
- Local `composer ci` against the released 0.18.28 (334 tests, 1633 assertions, PHPStan and php-cs-fixer clean); page rendered and inspected in a browser for the normal and stale states.

## [0.18.10] - 2026-10-03

### Added

- A global search at `/search` (#59 step 4), with a search form in the header of every page. It takes the command style the workbench epic sketches — `task UI-58`, `/proposal provenance`, `symbol WorkflowProgressProjector`, `/find memory` — and searches tasks (agent-kanban), Findings, Proposals and Guidance (agent-learning), symbols and code chunks (agent-map) and prompt recipes (agent-recall-compiler). Results stay grouped under the owner that published them, each hit links to its existing page, and the query is the URL, so it works with scripts off, bookmarks and the back button.
- The `/` key focuses the header search, as optional enhancement only: modified keys and typing in any field, including the search box, are left alone, and the hint glyph ships hidden for the script to reveal so the page never advertises a key it cannot deliver.

### Changed

- The Finding page's "does not offer to promote" test now forbids a `method="post"` form instead of any `<form`. Every state-changing form in this UI is a POST; the old assertion stopped being a faithful proxy for "no write control" once every page carried the GET search form.

### Search boundaries

- **No index, no ranking, no second store.** Owners are asked through their typed gateways and answer in their own order. Where an owner has a search (agent-map) the term goes to it; where it publishes typed lists and none (tasks, Findings, Proposals, recipes) the match is a literal case-insensitive filter, every word of which must appear, over the fields named in each hit as "matched in …". If semantic text search over those records is wanted, that is an agent-kanban/agent-learning API to request, not a matching policy to grow here.
- **An owner that could not be asked is never "no matches".** agent-learning answers an absent Learning root with the same empty list as an empty one, so the UI asks first (`LearningCatalogGateway::isAvailable()`) and says "Unavailable — not searched" with the reason. One owner failing is shown under its own name with its own message and the others still answer; only `Exception` is caught, so a programming `Error` still fails loudly.
- **A stale index is searched but not trusted.** This repository's own agent-map index is `stale` (58 changed files), and the first version of this page reported "No matches" from it without a word. Results from an index that is not `ready`, or from a degraded search, now carry "Possibly incomplete" and the owner's reason.
- **Every board is searched**, not only the default one: a task that exists on another board would otherwise read as "no such task". Each hit names its board when the project has several.
- **Truncation reports the truth.** "Showing 8 of 10" for the lists this page filters; "Showing 8 of more than 8" for agent-map, which caps what it returns, so the page asks for one more than it shows and prints the count as a lower bound.
- **Whether a Proposal is guidance is agent-learning's projection to answer** (`guidance($id)`), not a rule re-derived from its target type; a proposal with a target type that is not a guidance type is correctly not guidance.
- **Code chunks are searched only when asked for** (`code <term>`). The combined view already shows agent-map's symbols, and chunk search returns the same records again with previews; running both would print one fact twice under two names.
- **An unavailable Code panel leads with agent-map's readable sentence** and keeps its machine identifier beside it (`… (map_missing)`); a scoped list that is cut says to narrow the term instead of offering a "search only" link back to itself (both found by CodeRabbit on the first push).
- **Recipes link to the Prompt Workbench, not to a recipe**, because recipes are chosen by POST and have no URL.

### Not covered

- The keyboard behaviour was verified in a real browser (focus, typing, modified keys, Escape, other fields, back button, JavaScript disabled) and is guarded in the unit suite only by assertions on the script's source; the repository has no browser tests.

### Validation

- PR #88 exact head `b4eaf3355bf42df03c54588d201425688ea3ba84` passed the PHP 8.3/8.4/8.5 `composer ci` matrix, the PHP 8.3 lowest-supported dependency graph and the Runner optional matrix (12 check runs), and its merge commit `3f016d037b5639896e70ded14ef8bb79dce9a842` passed the same six checks on `main`. CodeRabbit reviewed the first head and found three issues, all fixed and resolved; it did not re-review the final head because its hourly allowance was spent, so the fixes are covered by the tests written for them, not by a second bot pass.
- `composer ci` passed with 328 tests, 1579 assertions, clean template linting and 0 PHPStan errors, against `voku/agent-loop` 0.20.52, `voku/agent-learning` 0.18.27, `voku/agent-map` 0.18.3 and `voku/agent-recall-compiler` 0.25.1.
- Fifteen mutations of the search logic were run; the four that first survived (guidance decided by target type, every leading slash stripped, code chunks searched in the combined view, no overfetch for the symbol cap) each got a test and are now killed, as is skipping non-default boards.
- Rendered in Chromium at 1280px and 390px with no horizontal overflow, against this repository's own state.

## [0.18.9] - 2026-10-02

### Fixed

- Keep batched workflow projection fail-closed for programming errors: invalid task ids still degrade per card, and runtime projection failures still fall back to individual projection, but `TypeError` and other programming errors are no longer swallowed as an apparently missing workflow snapshot. Home and Board batch callbacks also keep explicit `CardSnapshot` parameter types (#86).

### Validation

- PR #86 exact head `45936dd40bf67d23d41933c58fc3fe5e036a7d30` passed the PHP 8.3/8.4/8.5 `composer ci` matrix, the PHP 8.3 lowest-supported dependency graph, and the Runner optional matrix before merge.

## [0.18.8] - 2026-10-02

### Added

- Compose the task history from every owner that holds part of the story, not only agent-loop: the board card's creation (agent-kanban), each Contract revision's proposal and approval including superseded ones (agent-loop), and Findings and Proposals produced by the work (agent-learning). Each entry names the owner that published its timestamp (#59 step 3).
- Show facts whose owner publishes no timestamp in a separate **Known, but not placed in time** list, naming the owner and what is missing, rather than omitting them or giving them a position.
- Place each proposal's acknowledgement, application and retirement on the task history, at the moment and with the actor agent-learning records (requires `voku/agent-learning` `^0.18.26`, which added them to `ProposalProjection` for this, voku/agent-learning#140). Durable guidance is its source proposal promoted, so the moment it became durable is that proposal's `proposal_applied` event — placed once, not again as a guidance event. Guidance approved but not yet applied contributes nothing, since that transition has not happened; only guidance recorded as applied with no applied time is still listed as untimed.

### Fixed

- Project the home page and board card lists in one agent-loop batch (`RunManifestProjector::projectMany()`) instead of one projection per card. Each projection re-hashed the Map Search database and rescanned every session, so a board of 85 cards took ~12 s to render and, on PHP's single-threaded dev server, blocked every other request. The same board now renders in ~0.4 s. Requires `voku/agent-loop` `^0.20.52`. A card agent-loop cannot project is still skipped on its own; nothing is cached or skipped by the UI.
- Render the current Contract revision's approval once. The audit report and the Contract store both publish it, and reading both put it on the page twice.
- Never order a fact by the spelling of a string that names no moment. The sort fell back to `strcmp()` for anything it could not parse, which is not a weaker ordering but a different one: mixed with real timestamps it stopped being transitive, so the rendered order depended on which owner was read first. Such a value now goes to **Known, but not placed in time** with what its owner said, and the guard lives on `TaskActivityEvent` so a placed event cannot carry an unplaceable time. The check also rejects `now`/`tomorrow`, which `DateTimeImmutable` resolves against the clock; rollovers like `2026-02-30`, which it silently turns into March 2nd; and a relative suffix after a real moment such as `2026-09-24T08:00:00+00:00 +1 week`, which opens with a date an owner did write and parses, without a warning, to October 1st.
- Order facts that share an instant by the facts themselves rather than by the order the composer happens to read owners in, so reordering the read calls can no longer reorder a rendered page with nothing in the diff to say so.
- List a board card that has no parsable Created line under **Known, but not placed in time** instead of dropping its row. A card with no Created line is still a card, and omitting it read as "this task was never on a board".
- Read the audit snapshot once per request. The page head and the timeline each asked the gateway for it, which meant two sets of four owner store reads (~21 ms each here) and two chances to disagree if a run wrote in between. `TaskActivityComposer::forTask()` now takes the snapshot the action already read.
- Restore the separator between entries in the untimed list, which was written as `var(--line)` where the palette defines `--rule`. An unresolvable custom property makes the browser drop the whole declaration silently, so the rule was simply absent; `WorkspaceShellTest` now asserts every property the stylesheet reads is one it defines.

### Changed

- Name the page **Task history** rather than **Audit history**. It has not been only the audit report's timeline since it started composing agent-kanban, agent-loop and agent-learning facts.

### Validation

- `composer ci` passed with 285 tests, 0 PHPStan errors and clean cs-check on the batch-projection change. Measured against a real 85-card project: the per-card loop took 11.79 s, `tasks()` 0.24 s, the home page 0.44 s; all 85 batch snapshots equal the single `task()` snapshots.
- `composer ci` passed with 280 tests, 1234 assertions, clean template linting, and 0 PHPStan errors, against the released `voku/agent-learning` 0.18.26.
- The proposal fixtures are written in agent-learning's own record shape and pass its validators: owner-format ids, a scope no broader than the source finding, and — for applied guidance — a real target file whose sha256 matches, rather than a record dated before the proof policy to avoid the check. Eight mutations of the new placement logic are each killed.
- Rendered against this repository's own `.agent-loop` state: `/task/UI-1/history` shows one `task_created` (agent-kanban), one `contract_proposed` and one `contract_approved` (agent-loop), `validation_passed`, `review_acknowledged` and `learning_decided`, newest first and with no repeated entry.
- Rendered `/task/UI-21/history` in Chromium against a copy of this repository's state with the card's Created line removed, to see the untimed entry and its separator on the page rather than in a fixture.

## [0.18.7] - 2026-09-24

### Changed

- Board cards show agent-loop's workflow projection next to agent-kanban's card facts, in labelled **Board** and **Workflow** rows: lifecycle state, mode (`governed`, `legacy_inferred`, …) and the next-action kind. A card whose next step is `decision_required` is highlighted, and a board/workflow disagreement is shown on the card with agent-loop's own message instead of staying invisible.
- A summary strip above the lanes counts decisions waiting on a human, board/workflow disagreements and cards per next-action kind; each count links to the matching filter. A new Workflow filter selects by next-action kind or by disagreement.

### Fixed

- The Board status filter offered `open`, `in_progress`, `blocked` and `done` from a hard-coded list, so it could never select `todo` or `in_review` cards and its `open`/`done` options matched nothing. Its options now come from the statuses the board's cards actually carry.
### Validation

- Local checks passed (242 tests including the new `BoardPageTest`, PHPStan, template lint, cs-check, `composer validate --strict --no-check-lock`); exact-head PR CI is the release gate.

## [0.18.6] - 2026-09-24

### Fixed

- Map pages no longer report "no map" when a repository-local `.agent-map/` directory exists without an index: `MapArtifactLocator` prefers `.agent-map/` only when it holds `php-symbols.json` or `php-symbols.toon`, otherwise it reads the governed `.agent-loop/map/` index. Code Search, Search readiness and the Architecture graph share this resolution, so all three recover together.

### Validation

- Local `composer ci` checks passed (239 tests, PHPStan, template lint, cs-check); the new regression test fails without the fix. Exact-head PR CI is the release gate.

## [0.18.5] - 2026-09-24

### Added

- Knowledge → Dream (`/knowledge/dream`) runs agent-loop's `WorkflowDreamService` preview and shows agent-learning's reviewable decisions, warnings and metrics as the owner reports them; viewing writes nothing. A CSRF-protected, explicitly confirmed POST re-runs Dream through the owner and writes candidate Proposals only, which still need review before becoming guidance.
- Require `voku/agent-loop ^0.20.44` and `voku/agent-learning ^0.18.25` for the typed Dream API.

### Changed

- Rebrand the control plane with the agent-loop identity from `voku/agent_loop_demo`: the gradient infinity mark as logo and favicon, a deep-navy masthead banner with a brand-gradient hairline, the violet → blue → cyan palette (owner authority now reads in brand blue), Inter / JetBrains Mono type stacks, and a gradient primary action. Everything stays inlined — no asset route, no build step, no web-font fetch — and the semantic state colours (attention, blocked) are unchanged.

### Fixed

- Prompt Workbench no longer jumps: the recipe catalog and the chosen recipe's inputs plus result sit side by side, choosing a recipe applies immediately, and the result is previewed live from the same POST endpoint as a server-rendered fragment (`_fragment=result`), so the preview is byte-identical to Generate. Without JavaScript each submit targets `#recipe-fields` / `#prompt-result`, so the browser lands on what changed instead of the page top. An out-of-date prompt is removed rather than left copyable.
- Knowledge no longer prints statistics frozen into the template from another corpus (`88.5% → 12.9%`, `80.7%`, `63.4%`, `117 / 145`, a hard-coded `0.0%` churn card) or internal issue numbers; every figure now comes from this repository's agent-learning analytics.
- The Knowledge tab, finding/proposal filter and Map region filter now show which one is selected; `pill--selected`, `pill--accent`, `pill--muted`, `.metric` and `.board-switcher__count` had no styles, and two templates referenced undefined colour tokens.
- The ~370 KB graph library is inlined only on the workflow progress page instead of every page (~470 KB → ~105 KB per page); the CSP names both scripts by hash.
- The workflow graph reads its colours from the design tokens instead of hard-coded values from the previous palette.
- The favicon is no longer blocked by the Content-Security-Policy (`img-src 'self' data:`).
- Task views use a compact tab row and no longer repeat the task title as the page heading, so each view's own content starts above the fold; the pinned masthead no longer wraps into a double-height bar at mid widths or covers a sixth of a phone screen.
- Map search readiness, its reason and the recovery command now come from agent-map's `SearchReadinessInspector` instead of a UI-side fingerprint comparison that ignored the chunk policy version, reported a fingerprintless map as ready, and hard-coded `search-index build|refresh --root=.` (#76).

### Validation

- Local `composer ci` checks passed (238 tests, PHPStan, template lint, cs-check) against `voku/agent-loop 0.20.44` and `voku/agent-learning 0.18.25`; exact-head PR CI is the release gate.

## [0.18.4] - 2026-09-23

### Changed

- Align the released first-party dependency graph with `voku/agent-loop ^0.20.40`, `voku/agent-learning ^0.18.24`, and `voku/agent-recall-compiler ^0.25.0`. This removes the direct Recall 0.24 constraint that prevented Composer from resolving Loop 0.20.40 and keeps the UI on typed owner projections without reconstructing sparse Learning or Recall semantics (#74).
- Prove the coordinated graph on PHP 8.3, 8.4, and 8.5, including the lowest-supported dependency graph and both Runner-installed and Runner-absent integration matrices (#74).

## [0.18.3] - 2026-09-23

### Changed

- Require `voku/agent-loop ^0.20.32` and `voku/agent-recall-compiler ^0.23.0`, following the Loop line that moved to Recall 0.23; `^0.22.0` made the UI uninstallable next to `voku/agent-loop >=0.20.32`.

## [0.18.2] - 2026-09-21

### Changed

- Require `voku/agent-loop ^0.20.30`, `voku/agent-map ^0.18.0`, and `voku/agent-recall-compiler ^0.22.0`, keeping the UI's first-party dependency graph compatible with the current released Loop line.

## [0.18.1] - 2026-09-20

### Changed

- Require `voku/agent-loop ^0.20.27`, `voku/agent-map ^0.17.0`, and `voku/agent-recall-compiler ^0.21.0`, aligning the UI with the current released first-party dependency graph without compatibility unions or VCS fallbacks.

## [0.18.0] - 2026-09-18

### Added

- Typed `CommandCatalogGateway` in `src/Integration/AgentLoop/` consuming the authoritative `CommandCatalog` from `voku/agent-loop` 0.20.18 (#63).
- `/commands` route and server-rendered reference view displaying all 21 top-level loop commands grouped by `CommandGroup` (Workflow & Lifecycle, Evidence & Learning, Inspection & Navigation, Setup & Operational) with owner badges, usage codeblocks with copy buttons, quick-jump anchor pills, and server-rendered group/owner/search filtering (#63).
- Added `Commands` navigation link under `Tools` in the workspace shell header (#63).
- Exact `next_action` → command-reference link resolving canonical loop command identities from action strings across the persistent task context header, developer cockpit workgroups, and prompt workbench (#63).

### Changed

- Bumped `voku/agent-loop` constraint to `^0.20.18` to require the typed Command Catalog release (#63).

## [0.17.0] - 2026-09-17

### Added

- Carry a persistent task context across all ten task views: task identity, agent-kanban's lane, agent-loop's run state and agent-loop's canonical next action, each labelled with the owner it came from and rendered verbatim, with the task navigation directly beneath it (#58, part of the #59 workbench epic).

### Changed

- Group the primary navigation into a workspace shell by developer intent - Work, Knowledge, Code, Tools - instead of six peer links, so choosing a destination no longer requires knowing which package owns the answer (#58).
- Group the ten peer task views into Summary, Intent, Execution, Evidence and Tools, so "Edit card" no longer sits beside "Workflow" as an equal weight.
- Mark the current section and the current task view with a weight and shape cue in addition to colour, and announce the group name to assistive technology without printing it on screen.
- Move the task navigation from the very bottom of each task page to the top, where the context it belongs to is.
- Order the Overview by the questions a returning developer asks: what needs a person, then current work, then the board, then knowledge, with system vitals and architecture pulse last under `System & tooling` (#58 slice C).
- Group Current work by agent-loop's own `next_action_kind` instead of listing one identical placeholder command per task. Each group's exact commands stay verbatim behind a keyboard-operable disclosure; the cockpit is ~20% shorter than before the grouping.
- Give the workspace a clearer visual hierarchy: larger page headings, section labels carried by a hairline, roomier panels, and lanes and execution modes sized to their own content instead of stretching to the tallest sibling.

Presentation and HTTP normalization only: every route and deep link keeps its URL, no lifecycle is inferred, no owner semantics are added, and navigation still works with JavaScript disabled.

### Fixed

- Render a 404 page instead of a 500 for a task id no board holds - the case a governed task with a Contract and a Run but no agent-kanban card actually reaches.
- Render agent-loop's canonical next action exactly once per task view. The persistent task context left the earlier copies in place, so `/task/{id}` and `/task/{id}/progress` each printed it twice.
- Drop the task-summary duplication the persistent context replaced: the breadcrumb lane, the page-head links now in the task navigation, and the repeated run state and lane in `Current state`. The page keeps its own H1 and everything summary-specific.
- Stop the task title breaking one character per line on a phone. The task-context grid had no floor on its identity column, so at 390px the facts took the width and `overflow-wrap: anywhere` did the rest.

### Validation

- `composer ci` passed with 215 tests, 963 assertions, clean template linting, and 0 PHPStan errors.
- Differential render probes against `1ee94ad` and `64e7fed`: 16 pages served side by side in each case, identical HTTP statuses, and no previously emitted route lost.
- Rendered evidence, not source inspection: full-page screenshots of `/`, `/board`, `/task/UI-1`, `/task/UI-1/progress`, `/knowledge`, `/map`, `/setup` and `/prompts` at 1440px, plus `/` and `/task/UI-1` in dark mode and at 390px.

## [0.16.0] - 2026-09-16

### Added

- Add workflow progress projection view at `/task/{id}/progress`, exposing deterministic stage transitions, task completion status, and active decision context directly from `voku/agent-loop`'s `RunProgressProjector` (#57).
- Render interactive workflow stage diagram using Cytoscape.js, featuring zoom, fit, reset controls, light/dark mode styling, active node auto-selection, node inspection panel, and smooth scrolling to detail cards.
- Support complete zero-JS fallback accessibility with pure CSS status badges and sequential stage cards for environments without client-side script execution.
- Wire human decision actions (`APPROVED`, `APPROVED_WITH_MODIFICATIONS`, `REJECTED`) directly within the workflow progress view, redirecting seamlessly back to `/task/{id}/progress`.
- Add workflow progress navigation links across task headers, detail panels, and task navigation menus.
- Bump `voku/agent-loop` dependency to `^0.20.14`.

### Validation

- `composer ci` passed with 197 tests, 738 assertions, clean template linting, and 0 PHPStan errors.

## [0.15.3] - 2026-09-14

### Fixed

- Rename "Permanent Graduation" to "Durable Handoff" to accurately reflect that landed guidance and active constraints are evolving lifecycle checkpoints, not immutable endpoints (#116).
- Format unobserved cohort latencies cleanly as dashes instead of `0.0d` / `0.0h` (#115).

### Validation

- `composer ci` passed with 192 tests, 702 assertions, clean template linting, and 0 PHPStan errors.

## [0.15.2] - 2026-09-14

### Fixed

- Align Knowledge Analytics tab with `voku/agent-learning` 0.18.13: render strict retirement buckets (`RATIONALE_CORRECTED`, `OTHER_AUDITED_REASON`, `UNKNOWN_LEGACY_REASON`) and handle optional consolidation classification gracefully.

### Validation

- `composer ci` passed with 192 tests, 702 assertions, clean template linting, and 0 PHPStan errors.

## [0.15.1] - 2026-09-14

### Added

- Add **Analytics & Evolution** tab to `/knowledge` rendering `voku/agent-learning`'s `CorpusAnalysisResult`:
  - Visualise monthly workflow evolution across epochs (Issue #115), highlighting the collapse of single-session proposal generation (88.5% -> 12.9%) as LearningNotes and deterministic compile-down were adopted.
  - Deconstruct the aggregate 80.7% terminal proposal rate (Issue #116) into 63.4% permanent graduation into skills/docs/constraints, 14.5% human review triage, 9.7% NO_DURABLE_LEARNING acknowledgement, and 0% unexplained churn.
  - Expose consolidation diagnostics and Dream recurrence distributions (Issue #117).
  - Add a Corpus Evolution overview teaser linking from `/knowledge` to the full analytics view.
- Expose typed `corpusAnalytics()` method on `LearningCatalogGateway` backed by `voku/agent-learning: ^0.18.12`.

### Validation

- `composer ci` passed with 192 tests, 702 assertions, clean template linting, and 0 PHPStan errors.

## [0.15.0] - 2026-09-11

### Added

- Show, beside the approve form, what the Contract revision in front of the reader changes relative to the revision they already approved. `agent-loop` has always archived the revision each `revise()` replaces, and `TaskContractStore::supersededRevisions()` now lets it be read; the page names the earlier revision and who approved it, then lists what moved in goal, scope, validation, non-goals and acceptance criteria. The comparison is mechanical set difference over two owner-provided Contracts and judges nothing about whether a change is significant, safe or acceptable — that is the judgement being asked for. It always compares against the revision being replaced rather than the original, a revision that changed none of those fields says so rather than rendering nothing, and a first revision shows no comparison at all.

- Answer, on the Knowledge pages, whether a Finding will ever be seen again. `agent-learning` decides: a Finding becomes reusable only by becoming a LearningNote, and only a LearningNote is ever returned as a precedent to a later task, so a Finding that cannot be promoted is recorded and never read back however good the lesson is. The Finding page renders the owner's verdict with every missing input it names, keeping the owner's identifier beside each label so a newer vocabulary is never silently reworded, and the Knowledge overview counts those verdicts — a root where none of the open Findings can be promoted now says it is write-only instead of looking like accumulating knowledge. The UI computes no part of this, offers no way to promote, and distinguishes a project with no readable Learning from one whose Learning holds nothing reusable.

- Answer, on a task's Contract page, what outside the declared scope can notice this change. Each declared path is asked of `agent-map`'s new file-level impact, and every file that traversal reaches is partitioned by `agent-loop`'s own `ApprovedScope` — the same rule the task page's Git-observed scope drift already uses, so the two cannot disagree over a trailing slash. Reading a Contract no longer means opening each path in Code Search and comparing the callers by eye. Reaching outside the declared scope is rendered as an observation, never as a verdict on the Contract: the traversal is bounded, its uncertainty is preserved, a path `agent-map` does not index is reported as an absent projection rather than as "nothing depends on it", and a snapshot behind the working tree says so.

- Make `/map/source` a junction instead of a terminus: each indexed symbol continues into its own impact, and the file carries the architecture region `agent-map` placed it in, with every other file in that region one click from its own source. A reader who found one relevant file can keep reading without starting another search. The region is shown only when the owner answers about that exact path — asking the graph projection about an unindexed file answers with the whole architecture instead of nothing, and rendering that would invent a placement `agent-map` never made — and it carries the map's own staleness when the snapshot is behind the working tree.
- Add an interactive explorer to `/map/graph`: pan, zoom, fit and neighbourhood focus over the exact same `MapGraphSnapshot` the static drawing and the evidence tables already render. Focus dims the drawing only — the node and edge tables always list the complete bounded projection — and every detail panel it reveals, including its Search, Source and region links, is server-rendered from that snapshot, so the browser never resolves a navigation target or derives an adjacency of its own. Activating a node with the keyboard moves focus into the panel it reveals, and neighbour identities travel as JSON because a file node's id is its repository path and a path may contain a space. No graph library, no build step, and drawing state stays ephemeral: only the SVG `viewBox` moves, never a node.
- Answer code search on `/map` through `agent-map`'s `HybridSearch` over its derived chunk index, so a query reaches method bodies, comments and error strings instead of symbol names alone. Every result set renders the owner-reported channel mode, degraded reason, recognised structural terms, and both the map and search-index snapshots, and every hit lists the per-channel ranks it earned.
- Fall back to `AgentMapIndex::query()`, which needs no derived index, whenever the chunk index is missing, unusable or unreadable, so an unindexed repository never looks like a repository with no matching code. The fallback is labelled as the consumer's own composition: agent-ui marks its mode and reason as its own labels, reports the absent channel ranks, structural terms and search-index snapshot as absent instead of synthesizing owner-shaped values, and carries through only the map snapshot, which is genuinely owner-derived.
- Add `/map/source`: bounded repository source windows materialized by `agent-map`'s own `SourceMaterializer` and refused when the recorded file hash no longer matches the working tree, so a stale map is reported as stale instead of rendering code the rest of the page is not describing. A refusal is classified from `AgentMapIndex::staleEntries()` rather than from the exception: a file agent-map names stale renders as stale with the owner's reason (`hash` or `missing`), and any other materialization failure stays `unavailable` with the owner's message. Search hits and symbol pages carry the same verified windows inline.
- Add `/map/impact`: `agent-map`'s bounded reverse-dependency traversal drawn as concentric depth rings with dashed uncertain paths, backed by the same nodes listed as text with their relation kinds and evidence counts. Depth, node bounds, truncation and uncertainty stay exactly as the owner reported them.
- Add a search-index readiness projection alongside map readiness, separating "no FTS5 in this PHP build", "index never built", "index behind the map" and "index reports integrity failures", each with the command that repairs it.
- Add task-level Map navigation and a `Work ↔ Architecture` bridge: task actions link to code search, architecture and history, while the work page keeps Loop-approved scope and Git-observed changed paths separately attributed before linking either into Map-owned evidence. Candidate Contract scope does not become approved Map navigation before approval.

### Changed

- Neutralize the `hidden` attribute in the base stylesheet. An author `display` rule outranks the user-agent rule behind `hidden`, so a control that ships hidden for progressive enhancement rendered — and did nothing — for a reader without JavaScript.
- Resolve agent-map artifact locations once through a shared `MapArtifactLocator`, so the map, source and search gateways cannot disagree about which index this repository's map is.
- Restore the semantic channel through `agent-map`'s typed `SearchIndexStore::semanticProvider()` factory: when stored vectors and sqlite-vec are available, `HybridSearch` automatically uses the restored provider; when absent, it gracefully degrades and reports `semantic_channel_unavailable` as owner-reported.

## [0.14.1] - 2026-09-07

### Fixed

- Require `voku/agent-loop ^0.20.1` so lowest-supported installs include the released Recall-floor bridge instead of falling back to Loop 0.20.0.
- Exclude the broken Recall 0.17.0 patch while preserving the older supported lines: `voku/agent-recall-compiler ^0.15.0 || ^0.16.0 || ^0.17.1`.
- Require `voku/agent-learning ^0.18.2`, the first released owner patch that returns active LearningNotes as precedents for new tasks without direct findings, matching the UI return-loop dogfood.

### Validation

- PR #37 passed `composer ci` on PHP 8.3, 8.4 and 8.5; its PHP 8.3 `--prefer-lowest --prefer-stable` lane resolved released Learning 0.18.2, Loop 0.20.1, Recall 0.17.1, Map 0.10.0 and Runner 0.1.1, then passed the real LearningNote return-loop dogfood.
- The Runner optional-installation matrix passed on the same PR head.

## [0.14.0] - 2026-09-05

### Added

- Add bounded human-readable architecture and file-coupling graph projection from agent-map owner projections with deterministic SVG rendering, region drill-down, evidence tables, file-path lookup, region navigation, quick jumps, and bounded node/edge controls on `/map/graph` (#30).
- Transform the home overview into a unified Developer Cockpit with an Action Deck, System Vitals, Architecture Pulse, Code Map health, Kanban flow, attention state, and optional Loop Runner status.
- Add released-consumer dogfood for the LearningNote return loop: a completed task can expose optional LearningNote work, lose its transient Session, and a later normal `enter` deterministically receives the current precedent through Recall without private Learning storage access (#31, #32).
- Add the Runner optional-installation matrix: a `--no-dev` consumer proves the UI remains usable with Runner absent, while the installed shape proves the tagged Runner owner projection remains observational and cannot advance Loop authority (#33).
- Add repository contribution, security, issue/PR template, funding, editor, and release-archive metadata for the public package.

### Changed

- Raise the released owner floors to `voku/agent-learning ^0.16.1` and `voku/agent-loop ^0.20.0` for the LearningNote return-loop contract exercised by the UI.
- Require released `voku/agent-loop-runner ^0.1.1` instead of `dev-main`. Keep the stable Runner VCS discovery entry because normal Composer discovery still does not resolve the tagged package; `minimum-stability: dev` remains removed.
- Keep Runner optional in `require-dev`/`suggest`: normal production installation and read-only UI use do not require the managed-execution package.

### Validation

- PR #31 exact head `2b6be113cfad6b4650b0dae975148eee222adf63` passed PHP 8.3/8.4/8.5 plus `prefer-lowest` against released Learning `0.16.1`, Loop `0.20.0`, Recall `0.15.0`, and Runner `0.1.1`; follow-up #32 kept the observed Run-B outcome evidence-bound as `NO_EFFECT` because delivery was proven but downstream use was not observed.
- PR #33 exact head `62922e186d18130bde7e0ebe3d3fb8bea48d1ab1` passed PHP 8.3/8.4/8.5 plus `prefer-lowest`, and its dedicated Runner matrix passed both the production `--no-dev` absent shape and released tagged installed shape.

## [0.13.0] - 2026-09-04

### Changed

- Adopt the coordinated pre-1.0 release set: `voku/agent-kanban ^0.4.0`,
  `voku/agent-learning ^0.16.0`, `voku/agent-loop ^0.19.0`,
  `voku/agent-map ^0.10.0`, `voku/agent-recall-compiler ^0.15.0`.

### Added

- Add standalone `bin/agent-ui` executable CLI command supporting `serve` (default), `--port=PORT`, `--host=HOST`, and `--root=PATH` options to easily start the local developer control plane from any project.
- Expose `"bin": ["bin/agent-ui"]` in `composer.json` for installed Composer consumers.
- Add CLI application unit test coverage in `tests/Unit/CliApplicationTest.php`.
- Document standalone `bin/agent-ui` CLI usage and installation in `README.md`.

## [0.12.2] - 2026-09-04

### Fixed

- Raise the released owner floors to `voku/agent-kanban ^0.3.4` and `voku/agent-learning ^0.14.1`, matching the APIs already used by the 0.12.1 UI instead of advertising older incompatible versions.
- Require the maintained `voku/agent-loop ^0.18.6` release so the published dependency graph can resolve Learning 0.14 without pulling the breaking resource-layout changes already present on Loop `main`.
- Remove two redundant runtime guards exposed by the stronger released owner types, keeping PHPStan clean on both the current and lowest-supported dependency graphs without weakening analysis.

### Changed

- Add a PHP 8.3 lowest-supported CI lane using `composer update --prefer-lowest --prefer-stable`, so declared dependency floors are executed rather than merely documented.

## [0.12.1] - 2026-09-01

### Added

- Support multi-board configurations from `agent-kanban`. When multiple boards are configured in `todo/kanban.config.json`, the Board view and Overview render a board switcher with card counts, and individual task routes resolve card details across all available boards.
- Add complete catalog browsing, status filtering, and `MEMORY.md` durable rules / archived task learnings to the Knowledge view (`/knowledge?tab=rules|findings|proposals|archived`).

## [0.12.0] - 2026-09-01

### Fixed

- Read the board through `agent-loop`'s `ProjectLayout::boardRoot()` instead of the project root. A repository scaffolded by `agent-loop init scaffold` keeps its board below the state root, and every page of the control plane answered HTTP 500 there.
- Name the bundled enhancement script in the Content-Security-Policy by hash. `script-src 'self'` had been refusing the layout's inline script on every page, so no Copy button ever worked in a browser. `src/View/ClientScript.php` is now the single source of both the script and the policy source expression that admits it, and a test fails if they drift apart.
- Render errors, 404s and CSRF rejections through the normal layout with a status, an honest message and navigation, replacing an unstyled stub that dropped the operator out of the control plane.
- Close the setup host panel on the projection-error path; a `continue` inside the loop had been skipping the closing tag.
- Wrap wide evidence and work tables in their own scroll container, and let the masthead navigation wrap, so no page scrolls horizontally at a 390px viewport.
- Reproject the managed Claude assets from released `voku/agent-loop 0.18.4`, replacing machine-specific manifest provenance with schema-v3 package-relative `source_reference` values and picking up the owner-fixed ungoverned first-draft review entry path.

### Added

- Report the outcome of every recorded owner mutation — Contract approval, review acknowledgement, Learning decision, and each setup operation — through a one-shot notice on the page the redirect lands on. These say only what the UI invoked; they are never rendered as owner state.
- Require an explicit confirmation for managed-asset removal and mark it as destructive, so the only setup operation a mis-click cannot undo no longer looks like the install action above it.
- Give every task view the same navigation across all seven task routes. `/task/{id}/learning` was previously reachable only from Knowledge detail pages, and the task Prompt Workbench offered no way back.
- Gloss `command_template`, the `next_action_kind` agent-loop emits most often, which had been falling through to the unknown-vocabulary wording. Genuinely unknown kinds still render neutrally.
- Explain the empty board on Overview and Board, naming the owning package's card-creation command instead of showing a fresh repository five empty lanes and no next step.

### Changed

- Style `dl.facts` and the form controls on Setup and the Prompt Workbench through the existing design system; both pages had been falling back to browser defaults.
- Render Copy buttons hidden until the enhancement script reveals them, instead of showing controls that do nothing without it.

### Validation

- PR #25 final exact head `b774f31b1521b472b22e962e500bd28e8b6817fb` passed the PHP 8.3/8.4/8.5 `composer ci` matrix after the managed assets were regenerated by GitHub Actions from an installed `voku/agent-loop 0.18.4`; the remaining upstream-owned review findings were then resolved against those generated artifacts before squash merge.

## [0.11.0] - 2026-08-26

### Added

- Publish the first tagged `agent-ui` control plane after the completed v0.1→v0.10 roadmap: repository setup/readiness, board and task lifecycle views, persisted Recall context explainability, work/scope transparency, review/evidence/history, durable Learning/knowledge browsing, and the attention-first integrated cockpit all remain projections over their typed domain owners.
- Add deterministic `/prompts` and `/task/{id}/prompts` Prompt Workbench routes that compose an `agent-loop` workflow prompt envelope with an explicitly selected `agent-recall-compiler` operating-prompt preview. Same normalized inputs and owner state produce the same prompt bytes and provenance digests; no LLM generates the prompt.
- Add intent-first recipe presentation grouped by Recall-owned `purpose`. Task-aware pages surface the `recover` group as “Need help moving forward?” while recipe choice remains explicit and no recipe id, keyword classifier, ranking policy, or hidden auto-selection is introduced.
- Show owner-declared required prompt arguments plus task-context and mutation-authority requirements before selection, then preserve exact workflow, Contract, Run and Recall lineage in generated prompt provenance.

### Changed

- Require stable `voku/agent-loop ^0.18.2` and `voku/agent-recall-compiler ^0.13.15` owner APIs for workflow envelopes, delegated post-approval task authority, typed prompt catalog/preview validation and applicability metadata.
- Replace the legacy hand-written coding-agent handoff prompt with a redirect into the owner-backed task Prompt Workbench, removing duplicated workflow/prompt semantics from the UI.

### Safety and authority

- `agent-ui` remains a presentation/invocation layer: workflow authority stays in `agent-loop`, prompt/context semantics stay in `agent-recall-compiler`, Learning truth stays in `agent-learning`, board truth stays in `agent-kanban`, and Runner state remains observation. The UI does not parse owner CLI output or private state to recreate those decisions.
- Prompt Copy remains fail-closed on owner disagreements, missing required task/mutation authority, invalid recipe arguments, and unverifiable persisted Recall context.

### Validation

- Prompt Workbench PR #18 exact head `0c750012cd939a259f0944cfc907c11418bcf488` passed `composer ci` on PHP 8.3, 8.4 and 8.5 against released Loop 0.18.2 and Recall 0.13.15 before squash merge.
- Intent-first follow-up PR #22 exact head `8b3bb1c9f109d026c130cdd721dcc4c8bb2f344e` passed the same PHP 8.3/8.4/8.5 matrix, including 61 PHPUnit tests / 129 assertions, PHPStan, template lint and CS check before squash merge.
