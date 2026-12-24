# Step 9 — Memory: chat history persisted in Doctrine

> **Goal of this lesson:** replace the PHP-session history from Step 3 with
> real database tables. The agent is still stateless (that never changes) —
> what changes is *where* the application keeps the turns it re-sends:
> PostgreSQL, via two new entities.

## 1. What we built

```
conversation            conversation_message
────────────            ────────────────────
id                      id
title (nullable)        conversation_id ──► conversation.id  ON DELETE CASCADE
created_at              role   (user | assistant)
updated_at              content (TEXT)
                        created_at
```

| File | Role |
|---|---|
| `src/Entity/Conversation.php` | One chat thread; owns its messages (inverse side), `touch()` maintains `updatedAt` |
| `src/Entity/ConversationMessage.php` | One turn; owning side (holds the FK); `role` locked to `user`/`assistant` like `Deal::STAGES` |
| `src/Repository/ConversationRepository.php` | Lookups by id (`find()`) — the session stores only this id |
| `src/Repository/ConversationMessageRepository.php` | `findRecentByConversation()` — newest N turns, flipped back to chronological |
| `src/Controller/ChatController.php` | Get-or-create conversation → persist user turn → load recent history → agent → persist assistant turn |

The session now holds **one integer**: `chat_conversation_id`. Everything
else — including what `/chat` renders after a reload — comes from the
database. (Titles are filled from the first user message, truncated to 80
chars, mostly so `psql` debugging stays readable.)

## 2. The request flow (diff vs Step 3)

1. `POST /chat/message` validates the question (422 if empty — unchanged).
2. Get the session's conversation, or create a new `Conversation`.
3. **Persist the user turn first** (`flush()`), then update the session
   pointer. If the model call then fails, the question is still recorded;
   only the answer is missing. (Step 3's session code saved nothing on
   failure — decide consciously which behaviour you want.)
4. Load the **most recent `HISTORY_LIMIT` (20)** turns from the database
   and map them to `MessageBag` exactly as before.
5. Call the agent, persist the assistant turn, `touch()`, return JSON.

Rendering (`GET /chat`) uses the same repository query, so the page and
the prompt can never disagree about what the history is.

> **Why only the recent 20?** The agent only sees what you send it
> (Step 2/3). Sending a forever-growing history grows latency, cost and
> the chance of blowing the model's context window. 20 turns is a demo
> default, not a law of nature — production systems summarise older turns
> or retrieve selectively (Step 10's search is a cousin of that idea).

## 3. "New chat" semantics changed — on purpose

`POST /chat/clear` now only removes the session pointer. The conversation
and its messages **stay in the database** (archived), and the next message
starts a brand-new `Conversation` row. Deleting rows would be answering a
different question ("forget") than the button asks ("new chat").

Verified against the seeded demo database:

```
POST /chat/message "Say hi in exactly two words."   → conversation 1 (2 messages)
POST /chat/clear                                    → {"ok":true}, /chat renders empty
POST /chat/message "Second conversation, say yo."   → conversation 2 (2 messages)
SELECT count(*) FROM conversation;                  → 2   (nothing was deleted)
```

## 4. Gotchas we hit

### a) Don't lazy-load the whole collection to check emptiness

`$conversation->getMessages()` on a repository-loaded entity initialises
the full collection — every message, ever — even if you only wanted to
know whether any exist. Load through the repository's limited query
(`findRecentByConversation`) instead; it's cheaper *and* it's the same
data the prompt uses.

### b) The pointer can dangle — handle it

If rows are truncated/reseeded while a browser session still points at
conversation #1, `find($id)` returns `null`. The controller treats that as
"no current conversation" and creates a fresh one on the next message
instead of crashing. Any session-stored id has this failure mode; plan
for it.

### c) There is deliberately no conversation-list UI (yet)

Persistence ≠ browsability. Old conversations are in the database but the
chat page can't reopen them — see Exercise 1. That's a scope choice for
this lesson, not an oversight to discover by accident.

## 5. Verification checklist

```bash
# 1. Ask something, reload /chat — history comes from the DB
curl -s -c cookies.txt -X POST http://localhost:8000/chat/message \
  -H 'Content-Type: application/json' -d '{"message":"Remember: my favourite colour is teal. Say ok."}'
curl -s -b cookies.txt http://localhost:8000/chat | grep -c 'class="message'   # → 2

# 2. The rows are really there
docker compose exec db psql -U crm -d crm \
  -c "SELECT id, title FROM conversation;" \
  -c "SELECT conversation_id, role, left(content, 40) FROM conversation_message ORDER BY id;"

# 3. New chat archives, doesn't delete
curl -s -b cookies.txt -c cookies.txt -X POST http://localhost:8000/chat/clear
# → ask again, then re-run query 2: conversation count grows, old rows intact
```

*Pass invariants, not literals: the model's exact wording varies; row
counts, roles and the reload behaviour must not.*

## 6. Exercises

1. **Conversation list page:** `/chat/conversations` listing archived
   conversations (title, updatedAt, message count) with a "continue"
   button that sets the session pointer. *Done when:* after New chat, the
   old conversation is listed and reopenable with its history intact.
2. **Hard delete:** a `POST /chat/conversation/{id}/delete` that removes a
   conversation and relies on `ON DELETE CASCADE` for its messages
   (verify the message count actually drops; add CSRF thinking from
   Step 8 Exercise 5 first). *Done when:* deleting conversation 1 leaves
   conversation 2 untouched.
3. **Tune the window:** make `HISTORY_LIMIT` a parameter instead of a
   constant, and demonstrate with a scripted 25-turn exchange where turn
   1's fact is forgotten at limit 20 but remembered at limit 30.
   *Done when:* you can show both outcomes and explain the cost trade-off.

---

**Next lesson →** [10-rag-pgvector.md](10-rag-pgvector.md): searching CRM
notes by *meaning* with pgvector instead of by name or keyword.
