# Symfony AI Lab 🤖

[![CI](https://github.com/javadsaeid/symfony-ai-lab/actions/workflows/ci.yml/badge.svg)](https://github.com/javadsaeid/symfony-ai-lab/actions/workflows/ci.yml)

A simple, step-by-step project to **learn AI engineering** using
[Symfony](https://symfony.com) and [Symfony AI](https://symfony.com/doc/current/ai/index.html).

Everything runs in Docker (the few host-side exceptions are called out below).

> **Start here:** [0.md](0.md) explains the business logic and domain in
> plain language. The numbered `docs/` files are the technical lessons.

## How to use this tutorial

This repository is the **finished project**. The lessons in `docs/` explain
the final code step by step — read them alongside the files they discuss
(they quote the real code). If you want to rebuild each step yourself, the
"build-along" commands that created each piece are collected in
[docs/build-along.md](docs/build-along.md); most steps also stand alone as
"try it yourself" exercises.

> **Numbering note:** there is one doc file per lesson, but Step 6 (CRM UI)
> lives inside `docs/05` together with Step 5, `docs/06` is Step 7, and
> `docs/07` is Step 8. A short "demo polish" lesson (`docs/08`) covers the
> home page, suggestion chips, deep links and the New-chat button.
> Steps 9–10 are `docs/09` and `docs/10`, in order.

## Screenshots

**Deal intake in action** — note → AI draft → edit → confirm → row + bars update live:

![Deal intake demo: drafting and confirming a deal from a note](docs/screenshots/intake-demo.gif)

**Asking the agent about the (real) pipeline** — one click, tool-grounded answer:

![Chat demo: asking "What's stuck in my pipeline?"](docs/screenshots/chat-demo.gif)

**Home** — live stats from PostgreSQL, not static numbers:

![Home page with live CRM stats](docs/screenshots/home.png)

**CRM dashboard** — pipeline by stage (with share bars), latest deals, AI deal intake:

![CRM dashboard with pipeline bars and deal intake](docs/screenshots/dashboard.png)

**Company page** — deals with stage quick-edit + stage log, activity timeline:

![Company page for Acme Manufacturing](docs/screenshots/company.png)

**Chat** — sender labels, timestamps, persisted conversation:

![Chat with the agent](docs/screenshots/chat.png)

**Semantic search over CRM notes (Step 10)** — asking by meaning, answered from the closest notes:

![Semantic search demo: finding the discount/CFO notes by meaning](docs/screenshots/search-demo.gif)

## Prerequisites

- **Docker** with Compose v2 (Docker Desktop on macOS/Windows, or Docker
  Engine on Linux) and Git.
- Ports **8000** (app), **11434** (Ollama) and **15432** (PostgreSQL) free —
  see [docs/01](docs/01-scaffold-and-docker.md) §9 if 8000 is taken.
- Disk: ~2.5 GB for the Ollama image + ~1.7 GB for the model + PHP/vendor.
- RAM: 8 GB is comfortable; the default model (`qwen2.5:3b`) runs on CPU, so
  first answers can take up to ~1 minute. No GPU or cloud account needed.
- Helpful prior knowledge: basic PHP and the command line. Symfony/Doctrine
  concepts are explained as they appear; you don't need them up front.

## Run (ordered quickstart)

```bash
# 1. Your local environment file (git-ignored). Then replace APP_SECRET
#    with the output of:  openssl rand -hex 32
cp .env.local.example .env.local

# 2. Build and start app + Ollama + PostgreSQL
docker compose up -d --build

# 3. Pull the local model once (~1.7 GB) — skip this and AI calls fail
docker compose exec ollama ollama pull qwen2.5:3b

# 4. Create the CRM tables and load the demo data
docker compose exec app php bin/console doctrine:migrations:migrate --no-interaction
docker compose exec app php bin/console crm:seed

# 5. Enable semantic note search (Step 10): pull the embedding model
#    once (~0.3 GB) and embed the seeded activities into pgvector
docker compose exec ollama ollama pull nomic-embed-text
docker compose exec app php bin/console crm:embed-activities

# 6. Open the app (macOS: `open …`; on Linux/Windows just browse to it)
open http://localhost:8000
```

Useful commands (always run inside the container):

```bash
# Symfony console
docker compose exec app php bin/console list ai

# Chat with an agent interactively (Step 2+)
docker compose exec app php bin/console ai:agent:call default

# Structured output (Step 8): free-text note → validated DealDraft (no DB write)
docker compose exec app php bin/console crm:deal:draft "Acme wants 50k for a warehouse project, close in March"

# Unit tests (DTO validation + tools; no model or database needed)
docker compose exec app php bin/phpunit
```

> **Windows note:** PowerShell aliases `curl` to `Invoke-WebRequest`, so the
> `curl -d '{"json":…}'` examples in the lessons need `curl.exe …` there.
> Quoting rules also differ — prefer the browser UI or `ai:tools:test` when
> a lesson's `curl` snippet fails only on shell quoting.

## Demo tour (http://localhost:8000)

1. **Home** — live PostgreSQL stats, the three demo flows, and one-click
   demo questions (each opens the chat and asks immediately).
2. **Chat** (`/chat`) — suggestion chips, "New chat" starts a fresh
   conversation (the old one is kept in the database, Step 9), and
   `/chat?q=...` deep links pre-fill + auto-ask a question.
3. **CRM** (`/crm`) — pipeline + latest deals (read-only stage badges),
   companies with an **Ask AI** button per row, and
   **"Add a deal from a note"**: *Use example note* →
   **Draft with AI** → edit fields → **Confirm & save deal** (updates the
   tables without a page reload).
4. **Company page** (`/crm/company/{id}`) — contacts, deals with a
   **stage dropdown per deal** (the only place stages are edited) plus
   each deal's stage log, and **Ask AI about this company**.
   **Contact pages** — **Ask AI about this contact** jumps straight into
   the chat with the question already sent.

## Providers

The default agent uses **Ollama**. The other platforms are configured but no
agent points at them yet — switching means editing the `default` agent in
`config/packages/ai.yaml` (platform + model) and, where noted, the model
catalog in `config/services.yaml`:

- **Ollama** (default): fully local, no API key, no cost. Runs as a Docker
  service; the model (`qwen2.5:3b`) is pulled once into the `ollama-data`
  volume. The Ollama platform fetches its model list from the provider API,
  so no model catalog is needed.
- **Sandbase** (commented out): an OpenAI-compatible gateway configured as
  the `generic.sandbase` platform. To re-enable: uncomment the block in
  `config/packages/ai.yaml` **and** the model catalog in `config/services.yaml`,
  put `SANDBASE_API_KEY=…` in `.env.local`, then point an agent at it, e.g.
  `platform: 'ai.platform.generic.sandbase'`, `model: 'deepseek/deepseek-v4.1-flash:free'`.
- **LM Studio**: start the app, load a model, then enable
  *Developer → Start Server* (default `http://localhost:1234`).
  From Docker it is reached as `host.docker.internal:1234`
  (set in `docker-compose.yml`, including the `extra_hosts` entry Linux needs).
  Point an agent at `ai.platform.lmstudio` with the loaded model's name.
- **OpenAI**: set `OPENAI_API_KEY=sk-…` in `.env.local` (see
  `.env.local.example` — do not copy `.env` over it, you'd lose
  `DATABASE_URL`), then point an agent at `ai.platform.openai` with a chat
  model id your key can use.
- **Ollama**: `docker compose up -d ollama`, then pull a model (command above).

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
| 8.5 | Demo polish: home stats, suggestion chips, deep links, New chat | [docs/08](docs/08-demo-polish.md) | ✅ |
| 9 | Memory: conversation history persisted in Doctrine | [docs/09](docs/09-memory.md) | ✅ |
| 10 | RAG: search CRM notes semantically (pgvector) | [docs/10](docs/10-rag-pgvector.md) | ✅ |

## The real project: a CRM

```
company 1 ──── * contact 1 ──── * activity
   │                │
   └──── * deal * ──┘
```

- **Database:** a PostgreSQL 16 + pgvector service (`db`) in
  `docker-compose.yml`, reachable from your host on port **15432**. Credentials are local-demo
  defaults in `docker-compose.yml` / `.env.local.example` — change them for
  anything real. (The original setup reused an existing shared container
  instead; that path is documented as an alternative in
  [docs/05](docs/05-crm-database.md) §2.)
- **Pages:** `/crm` (pipeline dashboard + "add a deal from a note" AI
  intake), `/crm/company/{id}`, `/crm/contact/{id}`.
- **AI deal intake (Step 8):** `POST /crm/deal/draft` turns a note into a
  validated `DealDraft` (structured output); `POST /crm/deal/confirm`
  re-validates the (editable) fields and inserts the `deal` row.
- **Seed data:** `docker compose exec app php bin/console crm:seed`
  (idempotent; dates are relative to the day you seed).
- **Money formatting:** the UI groups thousands European-style (`€48.000`),
  while values handed to the model/Doctrine are plain (`48000.00`). Both
  mean the same number — see `0.md` §5.

## License

MIT — see [LICENSE](LICENSE).
