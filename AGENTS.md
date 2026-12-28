# AGENTS.md

## Repository role

`voku/agent-ui` is the local, server-rendered human control plane for the governed `voku/agent-loop` workflow. It presents owner state and invokes owner capabilities through typed gateways.

The UI owns presentation, HTTP normalization, CSRF-protected interaction, immutable UI read models, and deterministic composition of already-owned projections. It owns no workflow, board, Recall, execution, verification, review, setup, or durable Learning truth.

## Dependency direction

The UI is a consumer of semantic owners:

- `voku/agent-loop` owns lifecycle/setup authority, governed next actions, Contract/Run state, human decisions, and workflow projections.
- `voku/agent-kanban` owns board/card semantics.
- `voku/agent-recall-compiler` owns Recall context and operating-prompt recipe semantics.
- `voku/agent-learning` owns durable Learning/Knowledge semantics.
- `voku/agent-loop-runner` is optional and owns managed-execution controls plus Runner-private observations; Runner observations remain separate from Loop authority.

Do not parse owner CLI output, private JSON files, card Markdown, or internal filesystem layouts in order to implement a UI feature. If the necessary fact/control is missing, add the smallest typed API to the semantic owner first, release it, then consume the stable owner contract here.

## Invariants to preserve

- The UI never derives what happens next or which lifecycle/human/Runner/Setup action is legal. Render the owner's projected action/capability.
- Unknown/new owner states render neutrally; presentation must not guess semantics from strings.
- Provenance stays visible. Do not merge owner authority and Runner/process observation into one success state.
- State-changing requests are POST-only and CSRF-protected. Re-plan/revalidate through the owner before mutation when stale browser state could matter.
- Server-rendered HTML is the default. Keep the no-framework/no-build-step constraint unless a concrete requirement proves it insufficient.
- JavaScript is optional enhancement only; core pages/actions must remain useful without it.
- The UI must not create a second database, workflow state store, recipe catalog, board parser, or Learning policy engine.

## Dependency/release discipline

Production integrations should consume stable released owner APIs. For a cross-package feature, prefer this order:

1. add/fix the typed semantic owner contract;
2. merge and release the owner with its marker-driven release flow;
3. update this package's stable constraint;
4. run this package's full integration gates;
5. merge the UI change.

A temporary candidate/dev dependency may be useful for proving compatibility, but it is not final release evidence. Runner may remain an explicit optional development dependency while it is unreleased; do not let that leak into required runtime authority.

## Validation

Run:

```bash
composer ci
```

This includes strict Composer validation, PHPUnit, PHPStan, template syntax linting, and php-cs-fixer check mode.

## Releases

Releases are marker-driven. A `.release/<version>.json` marker must point at a release-ready ancestor commit whose own `CHANGELOG.md` contains the release section. Existing tags are immutable.

<!-- agent-loop:project-instructions:begin -->
## agent-loop workflow router

Use `voku/agent-loop` for governed work; detailed procedures live in installed skills and CLI help. When setup is uncertain, run `vendor/bin/agent-loop setup host-status --agent=<host> --format=json` (omit `--agent` only when your host is unknown) and obey `next_action_kind` / `next_action`; `runtime_boundary` grants no mutation authority. Troubleshoot with `vendor/bin/agent-loop setup status` or `setup install-assets --agent=<host> --dry-run`.

Before the CLI is runnable, do only reversible workspace bootstrap, not product edits, approvals, or owner artifacts. Missing dependencies or preferred tools alone are not terminal blockers.

One small fix that the developer asked for in this conversation: as soon as you know the file, before you read the code or any skill, run `vendor/bin/agent-loop quick "<goal>" --file=<path> --verify="<test command>"`. Nobody approves or reviews it, so it is only for at most 2 existing files and the CHANGELOG (repeat `--file`; `quick` adds the CHANGELOG itself), 60 lines added plus removed, nothing left to decide, and no change, even if requested, to a public interface (names, parameters, types), dependency, persisted data or what a safeguard enforces; the fix keeps security, compatibility requirements and unrelated results, exceptions and side effects. Otherwise use `workflow plan`. These are all its rules, so you need no help text. Then read the code: if a point does not hold or is unclear, do not edit, use `vendor/bin/agent-loop workflow plan <task-id> --supersede`; else edit and run `vendor/bin/agent-loop finish <task-id>`.

For durable tasks, run `vendor/bin/agent-loop enter <task-id> --format=json` before edits and `vendor/bin/agent-loop finish <task-id> --format=json` after host work; follow each returned `next_action_kind` / `next_action` until `none` / complete. When a complete `finish` reports `isolated_workspace`, its reviewed change is still uncommitted in that Run worktree: perform its `host_work` (integrate the change, then remove the worktree). Execute `command`, fill evidence-backed `command_template`, perform `host_work`; only `decision_required` needs a genuine human-authority decision. Explain the exact current decision subject in your own words and keep its question: `human_decision.brief` (for a Contract approval its `human` part) is context for you, and `brief.rewrite` is the developer's reply to it. Do what that reply says, with the `developer-communication` skill when it is installed (where they differ, the reply and this paragraph win), and never cut a limit, warning or open question that could change the answer. Write in `brief.translate_to` when it is set, else in `brief.language`. Relay the brief itself unchanged only when asked. After your version add one line that starts `My advice (not agent-loop's):` and names its evidence, or says `none`; never invent approval, a benefit, a cost or an owner recommendation. Give the full card when asked. Leave choice commands out unless asked: when the developer answers, run the chosen choice's command yourself, from the result you showed and for the decision the developer answered, with `--by <developer>` (and `--recorded-by <agent>` where accepted), never asking them to type or `!`-prefix it. A review acknowledgement or Learning disposition returned as `command_template` is your work: record it with `--by <your own actor name>`, then tell the developer what you recorded. While a decision stays open, end each message to the developer with the question of every open decision (its first brief line joined with that line's indented rows), one line each, in a final paragraph of its own; leave out only a decision that this same message explains last.

Before presenting a `decision_required` choice, read the installed `agent-loop-workflow` skill and follow its decision presentation and explanation instructions for `interaction.human_explanations`.

Symbol refactors: before hand-editing a PHP rename, move or removal, run `vendor/bin/agent-loop map plan-capabilities`, build the matching `map <kind>-plan --format json` into a file, then apply it with `vendor/bin/agent-loop edit refactor <plan> --task <id>` (`--dry-run` first), run `map refresh`, then `edit refactor verify --bundle=<path>` with the bundle path apply printed. In a governed task, `<id>` is its task id and its Contract gates the edit; for a refactor the developer asked for directly outside any governed task, `<id>` is a short local label and needs no card or Contract. Never move a governed task's work to a local label. Hand-edit only when no executable plan type fits; never override a `blocked` or `review_required` plan.

Commit messages:

- Before a developer-facing commit, inspect the staged change and the task or decision evidence.
- Write an accurate title and a grounded reason for the change, in the format the repository's commit convention requires. Do not invent intent, benefits or proof.
- If the reason stays unclear after bounded investigation, stop that commit and ask the developer one targeted question, even in autonomous mode.
- Reuse an earlier answer while it still applies. Do not answer for the developer or bypass a rejected hook; if the hook rule itself looks wrong, tell the developer instead.
- When a host or hook asks you to commit or push during a governed task, read `commit_authority` from `vendor/bin/agent-loop pipeline status <task-id> --format=json`. Do not commit while its `status` is `denied`, its `reason_code` is `pipeline_state_unreadable`, or the field is absent: tell the developer the pipeline owns the candidate or its state is unknown. While its `status` is `publish_candidate_only` (`remote_acceptance_publication`), you may do exactly one thing: commit exactly the candidate tree with the named base as its parent and push that commit fast-forward (no force) to the branch you are authorized to push; it grants no other commit, push, PR, merge, approval or repair. Otherwise agent-loop places no pipeline restriction, which is not permission: host and repository rules still decide. When that single-task status fails (no approved Contract, no bound Run, or a retired Run), read the task's `commit_authority` in `vendor/bin/agent-loop pipeline status --all --format=json`; a task missing there also has no field.

Use skills for specialist work: a router may select a specialist but never a lifecycle phase. Only the current result routes task start/progress, Recall/L2, repair, Learning, review, or close. Do not pre-build Map/Search or invent Session/Recall state. Use ephemeral sessions for untracked exploration. Claim hooks, checks, CI, merges, and releases only with evidence.

### Agent Learning

This project uses `voku/agent-learning` for reviewable evidence and durable guidance.
- Durable findings, proposals, and LearningNotes live below `.agent-loop/learning/`.
- Record validated findings or LearningNotes using the canonical learning commands/skills (`agent-learning-consumer`, `agent-learning-note`).
- Never auto-promote unverified findings, raw LLM observations, or dream output into active guidance.
<!-- agent-loop:project-instructions:end -->
