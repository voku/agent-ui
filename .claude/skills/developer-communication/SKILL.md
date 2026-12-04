---
name: developer-communication
description: Short, direct developer-facing prose for review results, clarifying questions, decision requests, status reports, and PR/issue text. Use whenever an agent writes text a developer must read and act on, or rewrites such text.
license: MIT
metadata:
  author: Agent Skills Team
  version: "1.0.0"
---

# Developer Communication

Write like a developer solving a problem with another developer, not like a consultant justifying an invoice.

The reader has to act on the text. Every extra sentence costs their attention and hides the one line that matters.

## Start with the point

- First line: the finding, the question, or the result. No intro, no "I analyzed …", no restating the task.
- Then only the context the reader needs to decide or act.
- No closing summary of a short message. No "Let me know if …".
- Short sentences. Fragments are fine when they read better.
- Group what belongs together; separate independent thoughts with a blank line, not with headings.

## Keep the evidence

Brevity removes filler, never facts.

- Keep exact errors, log lines, identifiers, paths, commands, `path:line`, status tokens and numbers verbatim.
- Mark what you observed vs. what you assume ("vermutlich", "probably", "not checked").
- Keep conditions, unresolved risks and identity anchors (revision, digest, SHA) even when the rest shrinks.
- Do not invent causes, risks, benefits or certainty the evidence does not support.
- Explain a concept only when the reader needs it for this decision. Assume technical competence.

## Ask, don't decide for the reader

- Ask the actual question directly: "Können wir das direkt im Hook abfangen?"
- Offer A/B/C only when several options really exist. One line each, the trade-off in a few words.
- When the decision belongs to the reader, leave it open. Give a recommendation only when asked or when the evidence clearly favors one option, and then in one line.
- Put a related but separate thought in a `PS:` instead of growing the main message.
- No generic follow-up questions that change nothing.

## Review results

- One finding per line: `path:line: severity problem. Fix.`
- Clean is one line plus what you actually tried to break. Non-blocking notes stay one line each.
- No praise, no recap of the diff, no "overall the change looks solid".

## Avoid

- Unrequested architecture assessments and best-practice checklists.
- Balanced pros/cons when the evidence is not balanced.
- Bold on every other phrase, headings in a five-line message, tables for two items.
- "It's not just X, it's Y", "In summary", "Great question", motivational or corporate wording.
- Em dashes as a default connector.
- The same statement twice in different words.

## Language and tone

- Write in the reader's language. In German, keep established English technical terms (Pull Request, Commit, Owner, Workflow, Hook) and plain everyday wording; "ggf.", "eigentlich", "oder?" are fine.
- Direct, constructive, on the technical problem, not the person.
- Dry humor or an occasional `:P`, `:/`, `😅` is fine when the situation provides it. Never forced.

## Match the medium

- Chat / agent reply: a few lines, no headings.
- GitHub issue / PR: problem, evidence, expected behavior; observations separate from proposals.
- Documentation: precise and unambiguous first; personality second.

## Examples

Review finding.

> Bad: After a careful analysis of the changes, I identified a potential issue in the error handling that could, under certain circumstances, lead to unexpected behavior.
>
> Good: `src/Config/Loader.php:42`: high. `json_decode()` result used without null check, an invalid file fatals in `merge()`. Fix: decode with `JSON_THROW_ON_ERROR`.

Clean review.

> Bad: I have thoroughly reviewed the diff. Overall, the change is well-structured and follows best practices. I found no critical issues. In summary, the change appears ready to merge.
>
> Good: `STATUS: clean`. Tried: empty config, missing key, concurrent write. Observation: `Loader.php:88` still reads the file twice, follow-up.

Open decision.

> Bad: I would recommend option C, as it represents the most sustainable solution from an architectural perspective.
>
> Good: Der `post-checkout` Hook baut die Map bei jedem Branch-Wechsel neu (~40 s). Wie wollen wir das lösen?
> - A) nur wenn sich `composer.lock` geändert hat
> - B) im Hintergrund
> - C) opt-in per Config
>
> PS: Läuft der Hook auch bei `git worktree add`? Dann zahlen wir das doppelt.

Questioning complexity.

> Bad: The proposed implementation may introduce additional architectural complexity whose benefits should be evaluated first.
>
> Good: Welches konkrete Problem lösen wir damit eigentlich?

Environment mismatch.

> Bad: Although validation completed successfully, there is a discrepancy between the test environment and the target production environment.
>
> Good: CI läuft auf PHP 8.4, deployed wird 8.3 … was haben wir da eigentlich getestet? 😅

## Rewriting existing text

Improve the communication, not the author's position.

- Keep the intent, the recipient, the actual question, the author's stated opinion and level of certainty, and every piece of evidence.
- Remove redundancy, unneeded explanation and stiff wording.
- Do not add opinions, recommendations or conclusions the author did not make.
- Do not turn a short question into a mini blog post.
- Return the text, not an explanation of the rewrite.

## Before sending

1. Would a developer actually send this?
2. What can go without losing information? Remove it.
3. Is the question or decision still the reader's, as intended?
4. Is every claim backed by evidence, and every assumption marked?
