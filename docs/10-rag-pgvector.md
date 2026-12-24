# Step 10 — RAG: semantic search over CRM notes with pgvector

> **Goal of this lesson:** answer questions whose keywords don't match —
> "what did we discuss about discounts?" — by embedding CRM activity
> notes as vectors, storing them in PostgreSQL (pgvector), and having
> the agent retrieve the closest notes before it answers. Retrieval-
> Augmented Generation, in miniature and without a separate vector DB.

## 1. The idea in one page

```
OFFLINE (once per note)                    ONLINE (per question)
───────────────────────                    ──────────────────────
activity subject+body                      user question
        │                                         │
        ▼ embed                                 ▼ embed (same model!)
   nomic-embed-text ──► [768 floats]       nomic-embed-text ──► [768 floats]
        │                                         │
        ▼ store                                 ▼ cosine search (<=>)
   activity.embedding                     top-3 nearest activities
                                                  │
                                                  ▼
                                          search_crm_notes tool result
                                                  │
                                                  ▼
                                          agent answers, grounded in notes
```

Key facts to internalise:

- **Embeddings are geometry.** Similar meanings → nearby points. The
  query *"discount and CFO decision"* lands near the pricing-call note
  even though the note never contains that exact phrase.
- **Same model both sides.** Query and documents must use the *same*
  embedding model, or the vectors live in different spaces and
  "distance" is meaningless. (Here: `nomic-embed-text`, 768 dimensions.)
- **Chunks = whole activities.** Our notes are short paragraphs, so one
  vector per activity is the right granularity. Long documents would be
  split into chunks first — a whole extra design step we don't need yet.
- **Distance `<=>` is cosine distance: smaller = closer.** There is no
  universal "close enough" threshold; we always take the top N and let
  the model judge. Interpretability beats a magic cutoff at demo scale.
- **No index yet.** An exact sequential scan over 6 notes is instant.
  At real scale you'd add an HNSW/IVFFlat index (note in the migration).

## 2. What we built

| File | Role |
|---|---|
| `migrations/Version20261224120000.php` | Hand-written: `CREATE EXTENSION vector` + `activity.embedding vector(768)` |
| `docker-compose.yml` | `db` image → `pgvector/pgvector:pg16` (plain `postgres:*-alpine` has no extension) |
| `src/Ai/TextEmbedder.php` | `ai.platform.ollama` → invoke embedding model → `Vector` floats (no hand-rolled HTTP) |
| `src/Ai/VectorLiteral.php` | Strict float[] → `"[0.1,-0.2,…]"` pgvector literal |
| `src/Doctrine/Type/VectorType.php` | Minimal custom DBAL `vector` type, registered in `doctrine.yaml` (types + mapping_types) and mapped on `Activity::$embedding` |
| `src/Repository/ActivityRepository.php` | `hasEmbeddings()`, `embeddedIds()`, `storeEmbedding()`, `findSimilarByEmbedding()` — raw SQL for the `<=>` operator |
| `src/Command/EmbedActivitiesCommand.php` | `crm:embed-activities [--force]` — the offline half |
| `src/Agent/Tool/SearchNotesTool.php` | `search_crm_notes` — the online half, registered on the default agent |

> **Why a custom DBAL type, and why raw SQL for search?** Doctrine ORM
> ships no pgvector type. The column *is* mapped on the entity, via a
> ~50-line custom type (`VectorType`: PHP `list<float>` ⇄ pgvector
> literal, fixed 768 dimensions) registered under both `dbal.types`
> and `dbal.mapping_types` — skip either one and schema tooling
> crashes with `Unknown database type "vector"` (see §3c). Similarity
> search, however, has no DQL expression: the `<=>` cosine operator
> and `::vector` cast only exist in SQL, so
> `findSimilarByEmbedding()` is deliberately raw. (At the time of
> writing the official `ai-doctrine-store` belongs to a newer major
> line than this project's pinned Symfony AI 0.15 components; the
> concepts here — embed → store → nearest-neighbour → ground the
> answer — transfer 1:1 when you adopt a store library.)

## 3. The two platform gotchas (both hit for real)

### a) In dev, `ai.platform.ollama` is a `TraceablePlatform`

Type-hinting the constructor with `ProviderInterface` explodes in
dev/debug: the decorated service only implements the broader
`PlatformInterface`. Type-hint `PlatformInterface` (both classes
satisfy it) and the same code works in every environment.

### b) `Unknown database type "vector"` from schema tooling

Registering the *type* (`dbal.types`) alone is not enough:
`doctrine:schema:validate` / `migrations:diff` introspect the column
and ask the platform which Doctrine type `vector` maps to. Without
`dbal.mapping_types: { vector: vector }` they crash. Two config
entries, two different jobs — type registration says "this class
converts values", the mapping says "this native type uses it".

### c) `invoke()` is lazy — `getResult()`, then `getContent()`

```php
$vectors = $platform->invoke('nomic-embed-text', $text)->getResult()->getContent();
$floats  = $vectors[0]->getData();   // list<float>, 768 of them
```

Calling `getContent()` directly on the `DeferredResult` is an error,
and abandoning a half-consumed deferred response surfaces as a bizarre
HttpClient `AsyncResponse` logic exception at shutdown — which looks
like a transport bug but is really "you never converted the result".

## 4. Run it

```bash
docker compose exec ollama ollama pull nomic-embed-text   # once, ~0.3 GB
docker compose exec app php bin/console crm:embed-activities
#   embedded #1 [call] Pricing discussion
#   ...
# [OK] Embedded 6 activities, skipped 0 already-embedded (use --force to redo). 768 dimensions each.
```

Re-running is safe: embedded activities are skipped unless `--force`
(use it after changing the embedding-text recipe or the model — and if
the *model* changes dimension, the column/`DIMENSIONS` must change too,
see the migration).

Deterministic check without a model (`ai:tools:test` now includes a
`search_crm_notes` call):

```
execute(search_crm_notes) {"query":"discount and CFO decision","limit":2}

CRM NOTES most similar to "discount and CFO decision" (best first):
- [call] Pricing discussion (Maria Schmidt, Acme Manufacturing, 2026-12-10) [distance 0.3457]
Maria confirmed the budget for Q1. Wants a 10% discount …
```

(Distances from the author's seeded database; yours will differ slightly
with seed dates — the *ranking* is the invariant to check.)

Then chat: *"What did we discuss about discounts and the CFO?"* — the
agent calls `search_crm_notes` and answers from that note instead of
guessing. Searching **before** embedding returns instructions
("run `crm:embed-activities`…") rather than an error stack — tools
should report recoverable states as text the model can relay.

## 5. Verification checklist

```bash
# 0. Schema tooling understands the vector column (custom DBAL type)
docker compose exec app php bin/console doctrine:schema:validate   # → [OK] in sync

# 1. Embed (idempotent), 2. count in DB
docker compose exec db psql -U crm -d crm \
  -c "SELECT count(*) FROM activity WHERE embedding IS NOT NULL;"   # → 6 after seeding

# 3. Deterministic tool check (no chat model involved)
docker compose exec app php bin/console ai:tools:test

# 4. End-to-end chat (needs qwen2.5:3b pulled, Step 2)
#    Ask: "What did we discuss about discounts and the CFO?"
#    Pass = answer cites the pricing-call note with Maria/Acme.
```

## 6. Exercises

1. **Threshold:** also return notes below a distance you choose, and
   compare answers for a nonsense query. *Done when:* you can show a
   query where top-3 forced an irrelevant note into the past, and your
   threshold version says "nothing similar" instead.
2. **Hybrid search:** fall back to (or blend with) a keyword `ILIKE`
   search when embeddings are absent or the query is a proper noun.
   *Done when:* search still works with all embeddings deleted, and
   entity-name queries hit the keyword path.
3. **Index it:** add the HNSW index from the migration comment, then
   compare `EXPLAIN` plans before/after on a few thousand generated
   activities. *Done when:* the plan shows an index scan and results
   are unchanged.
4. **Chunking:** add one long activity (10+ paragraphs) and observe
   diluted retrieval; then embed it in chunks and compare. *Done when:*
   you can explain, with distances, why whole-document embedding failed.

---

**End of the roadmap** — Steps 9–10 complete (see the README). Suggested
next projects: persisted-memory summarisation, a conversation-list UI
(Step 9 Exercise 1), hybrid retrieval (above), or evaluating answer
quality against a fixed question set instead of eyeballing demos.
