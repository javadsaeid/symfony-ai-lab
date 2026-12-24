# Step 1 — Project scaffold + full Docker setup + providers

> **Goal of this lesson:** understand *how* an AI-capable Symfony app is wired
> together: the Docker image, the two services (`app`, `ollama`), where API
> keys live, and how Symfony AI talks to 4 different providers.

---

## 1. What we built

```
symfony-ai-lab/
├── Dockerfile              ← builds the PHP 8.4 image
├── docker-compose.yml      ← declares 2 services: app + ollama
├── .env                    ← committed defaults (NO secrets)
├── .env.local              ← your real keys (git-ignored)
├── config/
│   ├── packages/ai.yaml    ← platforms + agent (the heart of Symfony AI)
│   └── services.yaml       ← extra service definitions (model catalog)
├── src/Controller/         ← HomeController, ChatController
├── public/router.php       ← router for PHP's built-in server
├── templates/              ← Twig templates
└── docs/                   ← these lesson files
```

---

## 2. The Dockerfile — line by line

```dockerfile
FROM php:8.4-cli
```
Base image: official PHP 8.4 **CLI** (not Apache/FPM). We run Symfony's
built-in dev server, so we don't need a web server image. Smaller = faster.

```dockerfile
RUN apt-get update && apt-get install -y --no-install-recommends \
        libonig-dev \      # needed to compile the mbstring extension
        libpq-dev \        # needed to compile the PostgreSQL driver
    && docker-php-ext-install -j"$(nproc)" mbstring pdo_pgsql \
    && rm -rf /var/lib/apt/lists/*
```
- `mbstring` — Unicode string handling; Symfony requires it.
- `pdo_pgsql` — PostgreSQL driver, installed *now* so later steps (chat
  memory, vector store for RAG) need no image rebuild.
- `rm -rf /var/lib/apt/lists/*` — keeps the image small.

```dockerfile
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
```
Multi-stage copy: grab the Composer binary from the official `composer:2`
image without installing Composer by hand.

```dockerfile
WORKDIR /app
EXPOSE 8000
CMD ["php", "-S", "0.0.0.0:8000", "-t", "public", "public/router.php"]
```
The container's default command: PHP's built-in server, serving the `public/`
directory, using `public/router.php` as the front-controller router.

---

## 3. `public/router.php` — why it exists

PHP's built-in server serves **static files directly** and needs a hint for
everything else:

```php
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$file = realpath(__DIR__.$path);

// If the request maps to a real file (CSS, JS, image) → return false
// → PHP serves it itself, cheaply.
if (false !== $file && str_starts_with($file, __FILE__) && is_file($file)) {
    return false;
}

// Otherwise → hand the request to Symfony's front controller (index.php),
// which routes it to a controller.
require __DIR__.'/index.php';
```

> **Concept — front controller:** every request enters one PHP file
> (`public/index.php`), which boots Symfony and dispatches it to the right
> controller. This is how all modern PHP frameworks work.

---

## 4. `docker-compose.yml` — the two services

```yaml
services:
  app:                        # ← the Symfony application
    build: .                  # build image from ./Dockerfile
    ports:
      - "8000:8000"           # host:container → http://localhost:8000
    volumes:
      - .:/app                # mount source code → live reload, no rebuild
    environment:
      LMSTUDIO_HOST_URL: http://host.docker.internal:1234
      OLLAMA_HOST_URL: http://ollama:11434      # "ollama" = service name!
    command: php -S 0.0.0.0:8000 -t public public/router.php

  ollama:                     # ← local LLM server (no cloud, no API key)
    image: ollama/ollama:latest
    ports:
      - "11434:11434"         # Ollama's REST API
    volumes:
      - ollama-data:/root/.ollama   # models survive container restarts

volumes:
  ollama-data:                # named volume → ~2.5 GB image + models
```

> **Two updates since this step (the cloned repo already includes both):**
> Step 5 adds a third service, `db` (PostgreSQL 16 — see
> [05](05-crm-database.md) §2), and the `app` service mounts a named
> `vendor` volume (`vendor:/app/vendor`) so the bind mount `.:/app` doesn't
> hide the dependencies the Dockerfile installs. Without that volume a
> fresh clone would crash on the missing `vendor/autoload.php`.

### Two networking facts that trip up everyone

| Fact | Why it matters |
|---|---|
| **Inside the container, `localhost` is the container itself.** | To reach LM Studio running on your *host* machine we use `host.docker.internal:1234`. |
| **Docker Compose gives every service a DNS name.** | The `app` container reaches Ollama at `http://ollama:11434` — the *service name* is the hostname. No IP needed. |

This is exactly why the `.env` defaults (`http://127.0.0.1:...`) are
**overridden in compose**: `.env` is correct on the host, compose is correct
in Docker.

---

## 5. Environment variables & secrets

Load order (later wins):

```
.env                ← committed defaults, placeholders
.env.local          ← YOUR real keys, git-ignored
real OS env var     ← always wins over both
```

Rules we follow:

- **Never** commit a key. `.env.local` is in `.gitignore`.
- `.env` contains `SANDBASE_API_KEY=` (empty) so the app boots without it.
- If you paste a secret into a chat/issue/log → **rotate it**.

---

## 6. Symfony AI configuration — `config/packages/ai.yaml`

Three sections:

```yaml
ai:
    platform:     # ① CONNECTIONS (URL + key). No personality, no model.
        openai:  { api_key: '%env(OPENAI_API_KEY)%' }
        lmstudio: { host_url: '%env(LMSTUDIO_HOST_URL)%' }
        ollama:  { endpoint: '%env(OLLAMA_HOST_URL)%' }

    agent:        # ② ASSISTANTS = platform + model + prompt (+ tools later)
        default:
            platform: 'ai.platform.ollama'
            model: 'qwen2.5:3b'
            prompt: 'You are a helpful assistant.'

    store:        # ③ PERSISTENCE (memory / vector store) — later steps
```

**The single most important distinction in the whole tutorial:**

> **Platform** = the pipe (how to reach the API).
> **Agent** = the employee (which model, what instructions, which tools).

### Providers configured in this project

| Provider | Type | How it's reached | Status |
|---|---|---|---|
| Ollama | local, in Docker | `http://ollama:11434` | ✅ current default |
| Sandbase | OpenAI-compatible gateway | `https://api.sandbase.ai` | commented out (uncomment steps: README, Providers) |
| LM Studio | local app on your host | `http://host.docker.internal:1234` | platform ready; point an agent at it (README, Providers) |
| OpenAI | cloud | `https://api.openai.com` | platform ready; needs key + an agent pointing at it (README, Providers) |

> "Ready" means the *platform* (connection) is configured. An agent still
> needs `platform:` + `model:` changed in `ai.yaml` to actually use
> LM Studio/OpenAI/Sandbase — the exact edits are listed in the README's
> Providers section. On Linux, `host.docker.internal` also needs the
> `extra_hosts: host-gateway` entry already present in
> `docker-compose.yml`.

---

## 7. Commands you learned

```bash
# (re)build and start everything
docker compose up -d --build

# run any Symfony command inside the container
docker compose exec app php bin/console <command>

# list everything Symfony AI registered
docker compose exec app php bin/console list ai

# start just the LLM server
docker compose up -d ollama
```

---

## 8. Verification checklist

```bash
curl -s http://localhost:8000            # homepage renders
docker compose exec app php bin/console list ai   # ai: commands present
docker compose ps                         # app + ollama running
```

> At this step the homepage was a trivial page. In the **finished** code
> `/` queries PostgreSQL (Step 8.5), so on a fresh clone run the
> [README quickstart](../README.md#run-ordered-quickstart) (migrate + seed)
> before judging this checklist — otherwise you get a 500 from the missing
> database, not from Docker.

---

## 9. Common errors & fixes

| Error | Cause | Fix |
|---|---|---|
| `Connection refused` to `127.0.0.1:1234` | Called LM Studio from *inside* Docker using the `.env` default | Use `host.docker.internal` (compose already does) |
| `Connection refused` to `ollama:11434` | Ollama container not running | `docker compose up -d ollama` |
| Port 8000 already in use | Another app on 8000 | Change `ports:` to `"8080:8000"` |
| Changes to PHP not visible | — | Not an issue: `.:/app` mounts the source live |

---

**Next lesson →** [02-first-ai-call.md](02-first-ai-call.md)
