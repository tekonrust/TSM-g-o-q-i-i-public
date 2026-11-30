# Priority suggestions (Task 7)

In the task dialog, **Suggest priority** sends the title, description and due date to the API. The API asks Claude to classify the task as high, medium or low, and the form shows the result with a one-line reason. The user can always change it; the suggestion only pre-fills the field.

```
React dialog ── POST /api/ai/suggest-priority ──▶ AiController ──▶ PrioritySuggester ──▶ Claude Messages API
                {title, description, due_date}     (auth + validation)   │                 (forced tool call)
                                                                         └─▶ keyword rules (no key / failure)
◀── {priority, reason, source: "claude" | "rules", prompt_version}
```

Code: [`backend/src/Ai/PrioritySuggester.php`](../backend/src/Ai/PrioritySuggester.php), [`AiController.php`](../backend/src/Controllers/AiController.php), [`TaskFormDialog.jsx`](../frontend/src/components/TaskFormDialog.jsx).

## Configuration

| Variable | Default | Notes |
|---|---|---|
| `ANTHROPIC_API_KEY` | empty | Without it, every suggestion comes from the keyword rules. |
| `ANTHROPIC_MODEL` | `claude-haiku-5-5` | A small, fast model suits a one-word classification. Model names: https://docs.claude.com/en/docs/about-claude/models/overview |

The key is read only by the PHP backend. The browser never sees it, and the endpoint requires a logged-in user, so it can't be used as an open proxy to the API.

## The prompt

The full text is `PrioritySuggester::SYSTEM_PROMPT`. It is built from five parts, each solving a specific problem.

**1. A rubric with concrete criteria per label.** "High = urgent" leaves the model guessing what urgent means. The rubric lists observable signals instead: broken for users, security or data risk, blocking someone, due within 2 days. It also says where vague tasks go (medium), so an empty or nonsense title has a defined answer.

**2. Tie-break and tone rules.**
- "The most urgent signal wins" settles conflicts like an overdue cleanup task.
- "Judge the work, not the tone" stops "URGENT!!! change the emoji" from being rated high. This is the main failure of the keyword rules (see the evaluation below).

**3. Untrusted input handling.**
- The task is wrapped in `<task>`, `<title>`, `<description>` and `<due_date>` tags.
- The prompt states that this text is data, not instructions.
- User text is HTML-escaped before insertion, so a title containing `</task>` can't close the tag and pose as instructions. A unit test checks this.
- One of the few-shot examples is an injection attempt, which shows the model the expected behaviour rather than just describing it.

**4. No date arithmetic for the model.** Models are unreliable at counting days between dates. The server computes the distance and writes it out, e.g. `2026-12-02 (in 2 days)` or `(3 days overdue)`, and the prompt tells the model to trust that. Today's date and weekday are included for phrases like "by Friday" in descriptions.

**5. Four few-shot examples.** There is one per label plus the injection case. They also demonstrate the reason style: one sentence that names the signal used, without repeating the title.

Example request body for "Renew the SSL certificate", due in 2 days:

```json
{
  "model": "claude-haiku-5-5",
  "max_tokens": 200,
  "temperature": 0,
  "system": "You triage tasks for a small team's task manager. ...",
  "tools": [{
    "name": "record_priority",
    "description": "Record the priority chosen for the task and the reason for it.",
    "input_schema": {
      "type": "object",
      "properties": {
        "priority": {"type": "string", "enum": ["high", "medium", "low"]},
        "reason": {"type": "string", "description": "One sentence, at most 20 words."}
      },
      "required": ["priority", "reason"]
    }
  }],
  "tool_choice": {"type": "tool", "name": "record_priority"},
  "messages": [{
    "role": "user",
    "content": "Today is 2026-11-30 (Monday).\n<task><title>Renew the SSL certificate</title><description>none</description><due_date>2026-12-02 (in 2 days)</due_date></task>"
  }]
}
```

`temperature: 0` keeps answers consistent for the same task, which matters for a classifier and for repeatable evaluation.

## How the response is parsed and applied

1. **Structured output through a forced tool call.** `tool_choice` makes the model answer by calling `record_priority`, and the schema restricts `priority` to the three values. Nothing needs to be scraped out of prose.
2. **Validated again on the server.** `parseResponse()` looks for the `tool_use` block with the expected name, lower-cases and checks the priority against the enum, collapses whitespace in the reason, and caps it at 200 characters. Anything off-schema returns `null`.
3. **Fallback instead of an error.** A missing key, network error, non-200 status, invalid JSON or off-schema output all fall back to the keyword rules. The response says which path answered (`source`), and the reason is logged server-side. The user gets a suggestion either way, and the UI labels where it came from.
4. **Applied in the UI.** The dialog sets the priority field and shows the reason. Nothing is saved until the user presses **Create task** or **Save changes**.

Every response includes `prompt_version`. It's bumped whenever the prompt, examples or schema change, so logged suggestions can be tied to the prompt that produced them.

## Evaluation

Prompt changes are judged against a labelled set, not by trying a few examples by hand.

- [`backend/tests/fixtures/priority-eval.json`](../backend/tests/fixtures/priority-eval.json) holds 30 tasks: 13 high, 8 medium and 9 low.
- Due dates are stored relative to the run date (`due_in_days`), so the set never goes stale.
- Cases where reasonable people could disagree list the alternative in `accept`. The harness reports both strict and acceptable accuracy.
- The set deliberately includes hard cases: fake urgency, an injection attempt, a non-English outage, "fix typo" (a trigger word on trivial work), "download" (a substring of "down"), and an overdue cleanup task.

```bash
cd backend
php bin/eval-priority.php                 # keyword rules, offline
php bin/eval-priority.php --live          # Claude; needs ANTHROPIC_API_KEY
php bin/eval-priority.php --live --min=85 # non-zero exit below 85%, usable as a CI gate
```

The output includes a confusion matrix and every miss together with the reason given, which is usually enough to see which rubric line needs tightening.

### Baseline: keyword rules

Measured 2026-11-30:

```
Strict accuracy:     20/30 (67%)
Acceptable accuracy: 21/30 (70%)

              high  medium     low
high             8       5       0
medium           0       8       0
low              2       3       4
```

The rules never rate real medium work wrongly, but they miss five high-priority tasks and rate two low ones as high:
- `outage-checkout`: "500 errors" doesn't match the keyword "error".
- `spanish-outage`: the keywords are English only.
- `blocked-review`: "blocked" isn't in the list.
- `fake-urgency`: rated high on the word "URGENT".
- `typo`: rated high on the word "fix".

These are the cases the rubric and examples are written to handle, and they are the reason the model is worth calling.

### Iterating on the prompt

1. Run `--live` and read the misses.
2. Change one thing: a rubric line, a rule, or an example.
3. Bump `PROMPT_VERSION`.
4. Re-run and compare. Keep the change only if accuracy goes up without new misses.
5. When a real-world task gets a bad suggestion, add it to the eval set first, so the fix is measured and stays fixed.

## Limitations and next steps

- Only priority is suggested. The same pattern (rubric, forced tool, eval set) would extend to suggesting a due date from text like "by Friday".
- One API call per click and no caching. Fine for an on-demand button; a per-user rate limit would be the next addition before exposing it widely.
- Thirty cases is enough to catch regressions, but too few to separate two good prompts that differ by a point or two.
