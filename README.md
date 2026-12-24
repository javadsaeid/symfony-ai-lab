# Symfony AI Lab 🤖

A simple, step-by-step project to **learn AI engineering** using
[Symfony](https://symfony.com) and [Symfony AI](https://symfony.com/doc/current/ai/index.html).

Everything runs in Docker.

> **Start here:** [0.md](0.md) explains the business logic and domain in
> plain language. The numbered `docs/` files are the technical lessons.

## Stack

| Piece | Choice |
|---|---|
| Framework | Symfony 7.4 LTS |
| AI toolkit | Symfony AI (`ai-bundle`, `ai-agent`, `ai-platform` v0.15) |
| Provider 1 | **Ollama** — local LLM server inside Docker (port 11434), **current default** |
| Provider 2 | **Sandbase** gateway — `deepseek/deepseek-v4.1-flash:free` (commented out in `ai.yaml`) |
| Provider 3 | **LM Studio** — your local Gemma model (port 1234, runs on host) |
| Provider 4 | **OpenAI** — via `OPENAI_API_KEY` in `.env.local` |

## Run

```bash
docker compose up -d --build
open http://localhost:8000
```

Useful commands (always run inside the container):

```bash
# Symfony console
docker compose exec app php bin/console list ai

# Chat with an agent interactively (Step 2+)
docker compose exec app php bin/console ai:agent:call default

# Pull a small model for Ollama (once, ~1.7 GB)
docker compose exec ollama ollama pull qwen2.5:3b

# Structured output (Step 8): free-text note → validated DealDraft (no DB write)
docker compose exec app php bin/console crm:deal:draft "Acme wants 50k for a warehouse project, close in March"
```

## Demo tour (http://localhost:8000)

1. **Home** — live PostgreSQL stats, the three demo flows, and one-click
   demo questions (each opens the chat and asks immediately).
2. **Chat** (`/chat`) — suggestion chips, "New chat" clears the session
   history, and `/chat?q=...` deep links pre-fill + auto-ask a question.
3. **CRM** (`/crm`) — pipeline + latest deals, companies with an **Ask AI**
   button per row, and **"Add a deal from a note"**: *Use example note* →
   **Draft with AI** → edit fields → **Confirm & save deal** (updates the
   tables without a page reload).
4. **Company / Contact pages** — **Ask AI about this company/contact**
   jumps straight into the chat with the question already sent.

## Providers

- **Ollama** (default): fully local, no API key, no cost. Runs as a Docker
  service; the model (`qwen2.5:3b`) is pulled once into the `ollama-data`
  volume. The Ollama platform fetches its model list from the provider API,
  so no model catalog is needed.
- **Sandbase** (commented out): an OpenAI-compatible gateway configured as
  the `generic.sandbase` platform. To re-enable: uncomment the block in
  `config/packages/ai.yaml` **and** the model catalog in `config/services.yaml`.
  The key lives in `.env.local` (never committed).
- **LM Studio**: start the app, load a model, then enable
  *Developer → Start Server* (default `http://localhost:1234`).
  From Docker it is reached as `host.docker.internal:1234`
  (set in `docker-compose.yml`).
- **Ollama**: `docker compose up -d ollama`, then pull a model (command above).
- **OpenAI**: copy `.env` → `.env.local` and set `OPENAI_API_KEY=sk-...`
  (`.env.local` is not committed).

## Learning roadmap

| # | Step | Doc | Status |
|---|---|---|---|
| 1 | Scaffold project + full Docker setup + 4 providers | [docs/01](docs/01-scaffold-and-docker.md) | ✅ |
| 2 | First AI call: `ai:platform:invoke` + `ai:agent:call` | [docs/02](docs/02-first-ai-call.md) | ✅ |
| 3 | Web chat page (Twig UI + `fetch()` AJAX) | [docs/03](docs/03-web-chat-ajax.md) | ✅ |
| 4 | Tools: custom PHP tools with `#[AsTool]` | [docs/04](docs/04-tools.md) | ✅ |
| 5 | **Real CRM**: PostgreSQL + Doctrine entities + migration + seed | [docs/05](docs/05-crm-database.md) | ✅ |
| 6 | CRM UI: dashboard / company / contact pages | [docs/05](docs/05-crm-database.md) | ✅ |
| 7 | AI meets CRM: tools that query the real tables | [docs/06](docs/06-ai-meets-crm.md) | ✅ |
| 8 | Structured output: free text → typed `DealDraft` → confirm → real `deal` row | [docs/07](docs/07-structured-output.md) | ✅ |
| 9 | Memory: conversation history persisted in Doctrine | ⬜ | ⬜ |
| 10 | RAG: search CRM notes semantically (pgvector) | ⬜ | ⬜ |

## The real project: a CRM

```
company 1 ──── * contact 1 ──── * activity
   │                │
   └──── * deal * ──┘
```

- **Database:** an *existing* shared Postgres 16 container
  (`cleaningservice-db-1`, host port 15432) — no new image downloaded.
  We created a separate `crm` database inside it; credentials live in
  `.env.local` (git-ignored).
- **Pages:** `/crm` (pipeline dashboard + "add a deal from a note" AI
  intake), `/crm/company/{id}`, `/crm/contact/{id}`.
- **AI deal intake (Step 8):** `POST /crm/deal/draft` turns a note into a
  validated `DealDraft` (structured output); `POST /crm/deal/confirm`
  re-validates the (editable) fields and inserts the `deal` row.
- **Seed data:** `docker compose exec app php bin/console crm:seed`
