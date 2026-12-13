# What needs a decision?

[Issue #276](https://github.com/voku/agent-ui/issues/276) · Chromium, light mode, default zoom. Each pair shows the first viewport of the same route on main at `4b62fa1` and with this change. The projects use fresh runs of `tools/rendered/workflow-live-fixture.php`. IDs and commits can differ. These are sample tickets.

| View | Before · 1366 × 900 | After · 1366 × 900 |
| --- | --- | --- |
| Board | [![Board before](board-1366-before.png)](board-1366-before.png) | [![Board after](board-1366-after.png)](board-1366-after.png) |
| Ticket UI-37 | [![Ticket before](task-1366-before.png)](task-1366-before.png) | [![Ticket after](task-1366-after.png)](task-1366-after.png) |
| Contract approval UI-36 | [![Approval before](decision-1366-before.png)](decision-1366-before.png) | [![Approval after](decision-1366-after.png)](decision-1366-after.png) |
| Stopped workflow UI-38 | [![Stopped before](blocked-1366-before.png)](blocked-1366-before.png) | [![Stopped after](blocked-1366-after.png)](blocked-1366-after.png) |

## What stayed visible

- The board leads with decision and blocker counts. Creation, filters, ownership, named moves, transition buttons, disagreements and runner observations remain available. Full commands expand in place so narrow lanes no longer truncate them. Descriptions of host work open by default.
- Tickets keep the projected action, status, edit routes, recovery and links to context and review. Context and review share a row where space permits. Run identifiers and context counts expand on demand. Integrity problems open the counts.
- The workflow puts the decision ahead of the briefing. Question, authority, scope, risks, proof state, choice effects and owner warnings stay visible. A developer can expand individual CLI commands, references and default review settings. Custom and invalid review policies start open.
- The CLI remains the execution interface. The UI keeps handoff, optional runner and terminal controls because they support existing recovery and live sessions. Only repeated explanatory prose was removed. The existing CI handoff and evidence views from #277 remain available.

## Phones at 390 × 844

| View | Before | After |
| --- | --- | --- |
| Board | [Before](board-390-before.png) | [After](board-390-after.png) |
| Ticket | [Before](task-390-before.png) | [After](task-390-after.png) |
| Approval | [Before](decision-390-before.png) | [After](decision-390-after.png) |
| Stopped workflow | [Before](blocked-390-before.png) | [After](blocked-390-after.png) |

All four pages fit the viewport width. The stopped workflow still requires scrolling on a phone. Its decision shortcut remains in the header.

## Reproduce

Use the server and fixture steps in [Live workflow browser](../../.github/workflows/live-workflow-browser.yml). Before running the browser check, capture `/board`, `/task/UI-37`, `/task/UI-36` and `/task/UI-38/progress`. The check records decisions and changes the fixture. Use a fresh project for another comparison.
