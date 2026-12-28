# Running agent-ui and its pages

This page holds the install, run and page reference that used to live in the
top-level [README](../README.md).

## Install

```bash
composer require --dev voku/agent-ui
```

Requirements: PHP 8.3+ and Composer, in a project that uses `voku/agent-loop`
(installed as a dependency).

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

`status` checks that the endpoint is agent-ui serving this project. When it is
ready, it also reports `language`: the language agent-ui's pages render in, as
the running server resolves it (agent-loop's session, default or
project language, else English). agent-loop's `enter` offers the agent-ui
decision overview only when that matches the language the CLI renders.

### Let a coding agent wait for your approval

Decide in the browser while the agent waits in its own terminal. When Loop asks
for Contract approval, the agent runs this from the project root with the actual
task ID and revision:

```sh
vendor/bin/agent-ui session wait UI-145 --revision=1 && vendor/bin/agent-loop enter UI-145 --format=json
```

The first command reads the current Contract every half second and exits 0 only
for the approved revision, also when the approval was recorded before the wait
began. The second command rechecks current authority. The wait needs no running
server and sees approvals from any surface.

The default wait is 300 seconds; set `--timeout=30` for a host with a short
command limit (range 1–3600 seconds). A timeout exits 2. A different revision, a
rejection or a change request exits 3. Invalid options or unavailable state exit
1. After any nonzero result, check the current workflow status before proceeding.

### Development run

```bash
composer install
AGENT_UI_PROJECT_ROOT=/path/to/project php -d opcache.jit=disable -S 127.0.0.1:8088 -t public
```

PHP's JIT compiler can crash the built-in server, so it is turned off here.
`vendor/bin/agent-ui` does the same.

The Host/Origin guard uses PHP's server-provided request scheme. If TLS terminates
before PHP, configure the trusted web server to set `HTTPS=on` for secure
requests; agent-ui does not infer the scheme from `X-Forwarded-Proto`.

## Pages

The navigation holds the **Board**, **Knowledge** and **Setup**. The current page
is marked there, and all links work without JavaScript.

| Route | What it shows |
| --- | --- |
| `/` | The board. **Needs you** on top lists every task agent-loop reports as waiting on a human, with one decision open: the owner's decision brief and the form that records the answer (`?decide={id}` opens another one). The state on a card links there too: review acknowledgements and Learning decisions, which agent-loop leaves to the agent, open that way. Below it are the cards in their lanes, a text filter and quick filters for what needs you, runs, is blocked or disagrees with the workflow. Tasks without a card are listed below the lanes; a project without a board shows its decisions and tasks all the same. `/board` is the same page. |
| `/search` | Read-only global search over what the owners publish (tasks, Findings, Proposals and Guidance). Reachable from every page's header; `/` focuses it when scripts are on. |
| `/setup` | Host runtime/integration state and only the setup operations the owner reports as legal. |
| `/knowledge` | Durable Learning/Knowledge browsing through `agent-learning`. |
| `/task/{id}` | Task page with an owner-reference ribbon of every artifact agent-loop projects. |
| `/task/{id}/progress`, `/contract`, `/context`, `/work`, `/evidence`, `/history`, `/learning`, `/edit` | Task views; every one carries the same grouped navigation. |

`/search` keeps each owner's results apart, in the owner's order, with no score,
and reports an owner it could not ask as unavailable rather than as "no matches".
Human, Runner, and Setup state changes are POST-only and CSRF-protected.

The workflow progress view refreshes its Loop-owned projection while the page is
open through the read-only, bounded `/task/{id}/progress.json` endpoint. It polls
every four seconds while visible, less frequently in a background tab or after
completion, and keeps the graph's scroll position, selection and replay. If refresh fails, the
last rendered state stays visible with an unavailable notice and retry control.
With JavaScript disabled, the server-rendered workflow and decision controls
remain available on reload.

The workflow graph on that page is agent-loop's execution plan for the Run. It has
one line for each route the plan allows: solid when the Run took it, dashed when it
did not. A route that only a human may take is drawn in the attention colour.
A route back to an earlier stage is a repair the plan already allows. Reviews that
can run in any order stand in one frame, and a review that asked for changes leads
back to the build. When agent-loop reports Attention, the graph names that kind.
The legend names taken and not-taken routes, a human decision, a review round, a
way back, and the stage statuses. The buttons above the graph replay the
results agent-loop accepted, one after the other. Before the Run starts, and in the
manual profile, there is no plan and therefore no graph.

### Commands, code and prompts

agent-ui has no pages for these. The terminal answers instead:

```bash
vendor/bin/agent-loop commands                      # all commands with their usage
vendor/bin/agent-loop workflow status <task-id>     # state and next action of a task; starts nothing
vendor/bin/agent-loop map build --paths=src,tests   # index these folders; "map refresh" updates the index
vendor/bin/agent-loop map query UserService         # where a symbol is and what it offers
vendor/bin/agent-loop map callers UserService::save # who calls it
```

Name your code folders in `--paths`; without it, the build indexes the whole
project except folders such as `vendor`. The Contract page reads the same index to
show which files a change affects.

To search the code for text, build the search index once with
`agent-loop map search-index build`, then run `agent-loop map search "save user"`.

A prompt recipe is written to a file. This one ends up in `/tmp/prompt/system.md`:

```bash
vendor/bin/agent-loop recall compile --task PROMPT --output-dir /tmp/prompt \
  --operating-prompt-source bundled \
  --operating-prompt '{"id":"continue-until-done","arguments":{"done_condition":"composer ci passes"}}'
```

No command lists the recipes. Their ids are in
`vendor/voku/agent-recall-compiler/resources/skills/agent-recall-consumer/operating-prompts.json`.
A `{{name}}` in a recipe's text is an argument you have to pass; a recipe
without one needs only its `id`.

## Moving and archiving cards

The board and the task page move a card to another lane through `agent-kanban`.
With JavaScript, you can drag a card onto a lane. Without it, each card has one
button per lane that the board permits. Only the lanes the board's transitions
allow from the card's lane are offered.

- **Name.** Type your name in **Moving as**. The browser remembers it locally.
  `agent-kanban` records it on the card as `Moved by`, next to `Moved from`.
  Leave the field empty for an unnamed move.
- **Stale cards.** Each move and archive sends the card revision the page showed.
  If the card changed in the meantime, the request is refused with
  `409 The card changed` and nothing is written. Reload and try again.
- **Disallowed moves.** A move the board's transitions do not permit is refused
  with `400`.
- **Archive.** The task page offers **Archive** when the board has an
  `archiveDirectory`. Archiving needs a name and a disposition, `completed` or
  `dropped`. `agent-kanban` records both on the card (`Archived by`,
  `Archive disposition`).
- **Restore.** An archived card's task page offers **Restore this card to the
  board**. A restore needs a name. `agent-kanban` brings the card back, removes
  the archive fields, and records `Restored by` and `Restored at`. The task page
  then shows who restored it and when. A restore is refused with `409` when
  the archive changed since the page was shown, or when a live card with the
  same id exists.

  `agent-loop` leaves a card that a named human restored after the task's Run
  closed; a later Run of the task archives it again as usual. A restore in the
  same second as the close, or one made in `agent-loop`'s own name or a
  `standing:` name, is not such a decision. `agent-loop`'s close archives that
  card again. Archiving only moves the card into the archive, so nothing is
  lost: restore it again, once the close has finished.

### Pausing and resuming governed work

`agent-loop` decides what a move means for a task's open Run; agent-ui only
records the move. A named move that takes a card from a lane of work back to a
lane where work waits (`BACKLOG`, `READY`, `TODO` or `PLANNED`) pauses the Run.
`agent-loop enter` then reports the card as paused, names who paused it, and
prepares, continues or closes nothing for the task. Moving the card back into work
resumes the Run. A move to `BLOCKED` is not a pause, and
neither is an unnamed move.

> **The pause needs a board topology that allows moving work backwards.**
> `agent-kanban`'s default transitions only let a `DOING` card go to `VERIFY` or
> `BLOCKED`, so on a default board there is no button or drop target that pauses
> work. To use the pause, allow the backward transition in the board's
> `kanban.config.json`, for example:
>
> ```json
> "transitions": {
>   "BACKLOG": ["READY"],
>   "READY": ["DOING", "BLOCKED"],
>   "DOING": ["READY", "VERIFY", "BLOCKED"],
>   "VERIFY": ["DOING"],
>   "BLOCKED": ["READY", "DOING", "BACKLOG"]
> }
> ```

### Board-completed work is not a verified close

A named archive with the disposition `completed` ends the task's open Run as
**board completed**. `agent-loop` retires the Run and does not close it: the
work did not pass its validation and review gates. The task page shows this in a
separate panel with `agent-loop`'s retirement status (for example
**board completed**), who archived it, when, and the reason `agent-loop`
recorded. It never shows it as a verified completion. An
archive as `dropped` retires the Run as abandoned in the same way.

## Status

The v0.1 → v0.10 control-plane roadmap is implemented:

- read-only workflow/board/task views;
- typed human decisions;
- optional typed Runner controls, with Runner observation kept separate from workflow authority;
- readable evidence, review and audit history;
- repository Setup backed by `agent-loop`'s typed setup service, including stale-plan-bound install/update/remove plus policy/Git sync;
- persisted Recall context explainability with selected/excluded Guidance, hard constraints, omissions and integrity state;
- approved-work/scope-drift/review transparency from the typed workflow projection;
- bounded durable Learning/Knowledge browsing through `agent-learning`;
- one start page: the decisions that wait on a human, with their forms, above the board.
