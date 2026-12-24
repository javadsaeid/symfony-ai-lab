# Step 8.5 — Demo polish: home page, chips, deep links, New chat

> **Goal:** turn the working lessons into a demo a visitor can drive without
> typing anything. This is the small layer that was added after Step 8; it
> introduces no new AI concepts — it wires the existing agent, CRM pages and
> session history together with shared sample questions and URL parameters.

## 1. One source of truth for demo questions

`src/Demo/DemoContent.php` holds the four one-click questions and the
example sales note as constants. `HomeController`, `ChatController` and
`CrmController` all read from there, so the home chips, the chat
suggestions and the "Use example note" button can never drift apart.

## 2. Home page (`/`)

`HomeController` runs the same repository counts as the CRM dashboard plus
an **open-pipeline total**: `pipelineByStage()` rows minus `won`/`lost`
(the definition from [0.md](../0.md) §5). Every home chip is a link to
`/chat?q=<question>` — see §3.

> Because home stats come from PostgreSQL, `/` returns a 500 until the
> database exists and is migrated (Steps 1–4 had no such page). The
> [README quickstart](../README.md#run-ordered-quickstart) runs
> migrate + seed before you open the site for exactly this reason.

## 3. Deep links: `/chat?q=…`

Every **Ask AI** button (dashboard pipeline, per-company rows, company and
contact pages) and every home chip links to `/chat?q=…`. The flow:

1. `ChatController::index()` reads `q`, trims it and caps it at 500 chars,
   and passes it to Twig as `prefill` (also rendered into the input's
   `value`, so it is visible and editable before sending).
2. On page load, the chat JS sees a non-empty input, immediately calls
   `sendMessage(prefill)`, and then runs
   `history.replaceState(null, '', '/chat')` to strip the query string —
   so a reload does **not** ask the question again.
3. The question goes through the normal `POST /chat/message` endpoint
   (Step 3); nothing about the agent changes.

## 4. Suggestion chips

While the history is empty, the chat page shows the `DemoContent`
questions as chips. Clicking one calls the same `sendMessage(text)`
JavaScript function the form uses — one code path for typed and clicked
questions. Once a conversation exists, the chips hide.

## 5. New chat (the Step 3 exercise, finished version)

`POST /chat/clear` returns `{"ok": true}` and the button uses `fetch()`
to clear the bubbles in place and hide itself — **no page reload**.
(Since Step 9 the server side changed meaning: it forgets the session's
conversation *pointer*; the archived conversation stays in the database.
See [09 §3](09-memory.md).)

## 6. Deal stage quick-edit

Each deal on its **company page** has a stage `<select>` + Update button
(`POST /crm/deal/{id}/stage` in `CrmController`) — deliberately the
*only* place: the dashboard's Latest deals table stays read-only
(badges), so editing happens in the context of the account the deal
belongs to. This is the app's only manual UPDATE, added so
students can change system state themselves and watch *all* readers
react — home open-pipeline total, dashboard stage aggregates, company
badge, and the AI's `pipeline_summary` answer. The entity setter is the
gatekeeper (unknown stages → 422); there is no transition rule
(`lead → won` is allowed), by design ([0.md](../0.md) §5).

Each real change appends a **stage log** entry (`DealStageChange`:
from → to, source `seed`/`intake`/`manual`, timestamp), shown under the
deal on its company page — the deal's loop so far. Creation (seed or AI
intake) opens the log; re-submitting the current stage adds nothing;
direct SQL bypasses it.

## 7. What to verify (invariants, not exact text)

Model wording varies between runs and machines; check behaviour instead:

- Click a home chip → chat opens, the question is asked once, and the URL
  no longer contains `?q=` (reload: still asked only once).
- Ask a question, click **New chat** → bubbles disappear; the next answer
  no longer has the old context (ask "what did I just ask?" — it can't say).
- From any company page, **Ask AI about this company** → the answer is
  about that company (the `company_profile` tool did the lookup).

---

**Next lesson →** [09-memory.md](09-memory.md): **memory** — persist
conversations in Doctrine instead of the session.
