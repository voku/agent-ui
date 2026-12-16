# Browser workbench and terminal cockpit (experimental)

This page moved here from the top-level [README](../README.md). Everything on it is
**local-only and experimental**; read the security model before using it.


## Unified browser workbench (live workflow + CLI + decisions)

Start the cockpit with a task that already exists in the project's agent-kanban board:

```bash
vendor/bin/agent-ui session serve UI-145 --root=.
```

Open the printed local access URL. The task's **Workflow** view combines a
server-rendered developer briefing, live Loop state and graph, the current exact
canonical action, required human decisions, and a persistent terminal.
Choose **Interactive shell (any CLI)** and **Start session**; the shell has
`AGENT_LOOP_TASK_ID` and `AGENT_UI_PROJECT_ROOT` available.

Inside that browser terminal, use the installed coding host you already prefer
(for example Codex, Claude, agy or OpenCode). That host, **not agent-ui**,
continues the existing Loop lifecycle:

```bash
vendor/bin/agent-loop enter UI-145 --format=json
# Follow next_action_kind and the exact owner-projected next_action.
# Use your normal host tools to implement only after the owner permits mutation.
vendor/bin/agent-loop finish UI-145 --format=json
# Repeat until the owner reports completion or a genuine human decision.
```

After a decision, check **Next action details**. For a single-line command,
**Insert in terminal** pastes the displayed command into the running session.
Check that the terminal is at an empty shell prompt in the project root before
inserting, then review the line and press Enter yourself. If a coding agent is
already reading input, ask it to resume the task instead. The cockpit never
presses Enter for you. When the project has an executable `vendor/bin/agent-loop`,
the cockpit shows that path in place of a bare `agent-loop` command.
Decision requests and templates stay available for inspection and copying.

The browser polls `progress.json`, updating the HTML briefing, visual graph and
decision card without replaying a terminal transcript. The briefing names the
Contract goal, active stage, authorization status, paths in scope, explicit
non-goals and *planned* validation, and links to actual evidence/review.
Those summaries are deliberately **owner projections, not generated claims
about what the agent is thinking**. If an agent runs in PhpStorm or SSH instead,
the same Workflow view still observes its Loop state without launching a shell.

A human can inspect the exact Contract revision, then submit **Approve Contract**
in the browser. The JavaScript enhancement sends the form to the existing
revision-checked, CSRF-protected Loop service and refreshes the owner state
without reloading the terminal; the no-JavaScript form still works normally.
When available, the same workbench presents exact review-report acknowledgement
and supported Learning disposition forms through the existing typed routes.
A failed/stale decision shows an error, never simulated success. Approving a
Contract does **not** approve the subsequent implementation, tests or review.

This is a **local-only experimental** shell with the privileges of your OS user.
Do not expose the access URL or bind it to public interfaces. The terminal and
its optional image upload require independent security review and authenticated
host end-to-end acceptance before production deployment.

## Resume after Contract approval

When the coding host reaches a Contract approval, have it run the command under
**Let the CLI wait for this approval** in the cockpit. For example, give the host
this instruction before starting work:

> When Loop requests Contract approval, show me the decision. While I decide in
> the browser, run the following command from the project root using the actual
> task ID and revision. Continue only as directed by the returned Loop JSON.

```sh
vendor/bin/agent-ui session wait UI-145 --revision=1 && vendor/bin/agent-loop enter UI-145 --format=json
```

The first command reads the current Contract every half second. It exits 0 only
for the approved revision, including an approval recorded just before the wait
began. The second command rechecks current authority. No input is sent to a
terminal and no stopped agent is restarted. An idle agent that never started
the wait still needs a prompt.

The default wait is 300 seconds. Set `--timeout=30` for a host with a short
command limit (range 1–3600 seconds). Timeout exits 2. A different revision,
rejection or change request exits 3. Invalid options or unavailable state exit 1.
For any nonzero result, inspect current workflow status before proceeding.
The wait needs no terminal server and observes approvals from any supported
surface. It does not answer other human decisions or coding-host prompts.

## Open a task terminal from the control plane

Instead of running `agent-ui session serve TASK` per task, start the regular control plane with
launching enabled:

```bash
AGENT_UI_TERMINAL_LAUNCH=1 vendor/bin/agent-ui serve --root=.
```

Every task page then offers **Execution → Coding-agent session → Open terminal**. Choose `codex`,
`claude`, `agy` or a plain shell. The control plane starts this task's cockpit in the background on a
free loopback port (`--port=auto`), starts the chosen coding host in the task's tmux session if none
is running yet (an existing session keeps its own host and is attached), and opens the cockpit in a
new tab through a short same-origin hand-off page. Pressing it again reopens the running
cockpit. **Stop terminal transport** ends the browser transport only; the tmux session and its coding
host keep running, and *Stop session* inside the cockpit stops those.

The cockpit and its security model are the same as below. Launching is **opt-in** because whoever can
reach the control plane's port then gets a shell with your OS user's privileges. Only enable it on a
single-user machine, bound to `127.0.0.1`. The launch request is POST-only and CSRF-checked, and it is
refused unless the `Host` header is a loopback name (`127.0.0.1`, `localhost`, `[::1]`), so DNS
rebinding cannot reach it. To let the control plane reopen a running cockpit, the cockpit writes its
access URL to `access.json` in its private 0700 lock directory, which is removed together with the
transport. Launch output goes to `$TMPDIR/agent-ui-cockpit-<uid>/<id>.log`.

## Experimental local terminal cockpit

The optional terminal prototype puts a persistent, generic interactive shell beside
the workflow progress view. It is intended for a single user on a local POSIX
machine, not remote or shared deployments. It requires Node.js 22+, `tmux`, `ttyd`
1.7.4+ and PHP. The shell is `/bin/sh`; coding agents are optional programs
installed separately. The regular UI and external terminal workflows do not
require any of these terminal tools.

```bash
# Open the task cockpit without starting a coding host.
vendor/bin/agent-ui session serve UI-145 --root=.

# Start a normal shell; run any installed terminal CLI inside it.
vendor/bin/agent-ui session start UI-145 --root=.
# Within the shell: agy, codex, claude, composer ci, git status, etc.

# Optional direct host shortcut (agy, codex, claude).
vendor/bin/agent-ui session start UI-145 --host=agy --root=.

# Reopen, inspect, or explicitly stop the same task session.
vendor/bin/agent-ui session attach UI-145 --root=.
vendor/bin/agent-ui session status UI-145 --root=. --format=json
vendor/bin/agent-ui session stop UI-145 --root=.
```

**Security model.** Open the access URL printed by the command on the same
machine. Treat the URL as a password: its fragment grants access to a writable
terminal with the coding host's OS permissions. The transport binds to
`127.0.0.1`, requires a session-specific browser credential, checks Host and
Origin, isolates the terminal frontend on a separate loopback origin, and uses a
private Unix socket for `ttyd`. The cockpit also launches a second, private PHP
development server on an ephemeral loopback port; every request to that backend
requires a per-launch secret known only to the Node gateway and child PHP process.
Requests directly to its port without the secret are rejected before PHP opens a
session or reads task state, and browser-provided copies of the internal header
are overwritten by the gateway. Ordinary standalone `agent-ui` launches remain
unchanged. This controls direct HTTP bypass but is **not** a sandbox against other
software running with the same OS-user privileges. It permits one browser terminal
viewer per task. It intentionally exposes a full OS-user shell, but no
unauthenticated command API; it never automatically accepts host prompts or Loop
decisions. The task's canonical next action remains visible in the UI; follow the
normal agent-loop workflow in the coding host.

**Session lifecycle.** With `session serve`, choose **Interactive shell (any
CLI)** and **Start session** in the page; optional direct `agy`, `codex`, or
`claude` shortcuts remain available. Opening the page alone does not start one.
The **Disconnect** button closes the browser viewer only; **Stop session**
explicitly stops the coding host after confirmation and does not close the
governed task. Reload or reconnect to return to the same tmux session. Stopping
the local transport also leaves the coding host running. The UI displays the
`tmux attach-session` command with a copy button for attaching from any external
terminal emulator. The session exports `AGENT_LOOP_TASK_ID` and
`AGENT_UI_PROJECT_ROOT` for task-aware commands, but never automatically starts or
completes an agent-loop lifecycle. To switch agents, start the generic shell and
invoke whichever CLI is installed there; no vendor-specific `agent-ui` integration
is required. A missing session is reported and `session attach` never starts a
replacement. `session start` and the browser start control explicitly request a
new host if none exists. The CLI and browser use the same session operations.

**Prompts.** The workflow page intentionally uses the existing **task Prompt
Workbench** rather than launching a second Codex/Claude activity panel. Open the
task's prompts, choose the owner-provided recipe, and copy its result into the
normal terminal session. Prompt generation is not execution or approval.
Coding-host permissions stay with the host, and governed human decisions stay
with agent-loop.

**Structured transports.** The local cockpit still implements authenticated,
origin- and CSRF-guarded structured Codex App Server and Claude stream-json
endpoints for existing integrations, but it no longer exposes their separate
provider-selection, launch, activity or approval controls in the workflow page.
Those endpoints start independent provider processes, **not** the attached tmux
host. The browser-context API tests retain their security and bounded-output
checks; they do not claim a real account, native-host approval or Loop authority.
The remaining unused structured transport is a separate candidate for explicit
deprecation, not a reason to reintroduce the duplicate UI.

## Image input in the local terminal

With a running terminal session, choose an image file, drag it onto the attachment
panel, or click **Paste image from clipboard** (browser clipboard permission
required). The authenticated browser uploads PNG/JPEG/WebP/GIF only, up to 8 MiB
each, into a private task-scoped temporary directory. The server validates the
declared MIME type and file signature, uses generated filenames, limits stored
images to 32, and types **only the image's absolute path** into the tmux PTY. It
does **not** press Enter or execute a command. Whether a coding agent interprets
that path as visual input depends on the agent; the developer remains responsible
for invoking it correctly.

The files survive stopping the browser transport so a still-running tmux session
can use them, and are deleted on explicit task session stop. An uncleanly
abandoned session can leave temporary files; review and remove stale
`agent-ui-attachments-<uid>-<task-hash>` directories manually. Clipboard reads may
be restricted by the browser; the file picker remains available. Direct Ctrl+V
**inside the cross-origin terminal iframe** is not yet intercepted; use the
clipboard button above it.

## Known limitations

This is a prototype: no workflow progress is inferred from terminal output, and a
failed terminal transport is reported while workflow navigation remains
available. `tmux` may retain the environment of its existing server, so
environment changes made after that server started might not reach a new coding
host. If the transport is killed uncleanly, its private lock directory can remain
under `/tmp`; verify the PID in its `pid` file is no longer a live transport
before removing that directory. No terminal transcript is stored in Loop
projections.
