# Step 2 — First AI calls: platform vs agent

> **Goal of this lesson:** make the model talk from the console, and
> understand the two core Symfony AI concepts — **platform** and **agent**.

---

## 1. The two concepts (memorize these)

```
PLATFORM  = the connection      →  URL + API key + protocol details
AGENT     = the personality     →  platform + model + system prompt + tools
```

| | Platform | Agent |
|---|---|---|
| Question it answers | *How do I reach the API?* | *Who am I talking to?* |
| Configured in | `ai.platform.*` | `ai.agent.*` |
| Example | `ai.platform.ollama` | `ai.agent.default` |
| Can exist without the other? | platforms exist alone ✅ | an agent always needs a platform ❌ |

**One platform can back many agents.** Same Ollama connection, different
personalities:

```yaml
ai:
    agent:
        assistant:  { platform: 'ai.platform.ollama', model: 'qwen2.5:3b',
                      prompt: 'You are a helpful assistant.' }
        translator: { platform: 'ai.platform.ollama', model: 'qwen2.5:3b',
                      prompt: 'You translate Persian to English. Reply with the translation only.' }
```

---

## 2. The first command: raw platform call

Prerequisite: the local model must exist, otherwise every AI call in this
lesson fails with a "model not found" style error:

```bash
docker compose up -d --build
docker compose exec ollama ollama pull qwen2.5:3b   # once, ~1.7 GB
```

```bash
docker compose exec app php bin/console ai:platform:invoke \
    ollama "qwen2.5:3b" "Say hello in five words."
```

Result (exact wording varies run to run — check that you get a short
greeting, not those exact words):

```
Response: Hello there, my dear friend
```

**What happened:** the message went *directly* to the API. No system
prompt, no tools, no memory — just your text. This command is the perfect
debugging tool: if `ai:platform:invoke` works but the agent doesn't, the
problem is in the agent config, not the connection.

> **Optional — the Sandbase variant originally used here.** The project
> started on the Sandbase gateway, then switched to Ollama (the default
> now). On the current code `generic.sandbase` does not exist until you:
> (1) uncomment the platform block in `config/packages/ai.yaml`,
> (2) uncomment the model catalog in `config/services.yaml`, and
> (3) set `SANDBASE_API_KEY=…` in `.env.local`. Only then does
> `ai:platform:invoke generic.sandbase "deepseek/deepseek-v4.1-flash:free" "…"`
> work. §5 explains why step (2) exists.

---

## 3. The second command: agent call

```bash
docker compose exec app php bin/console ai:agent:call default
```

```
System Prompt
-------------
 You are a helpful assistant.

 You: What is 2+2?
 Assistant: 2 + 2 equals 4.
```

**What happened differently:** Symfony AI assembled a *message list*:

```json
[
  {"role": "system",    "content": "You are a helpful assistant."},
  {"role": "user",      "content": "What is 2+2?"}
]
```

…sent it to the model, and displayed the reply. Interactive mode keeps
adding turns to that list in memory (until you type `exit`).

> The command exits with `Aborted.` when stdin closes (e.g. piping `echo`
> into it) — that's expected, not an error.

---

## 4. How a model actually "answers"

```
   ┌──────────────┐   messages    ┌──────────┐   tokens   ┌───────────┐
   │ your PHP app │ ────────────► │  Ollama  │ ─────────► │   model   │
   │              │ ◄──────────── │  :11434  │ ◄───────── │ (weights) │
   └──────────────┘   text out    └──────────┘   logits   └───────────┘
```

1. Everything (prompt + history + tool results) is flattened to **text**.
2. The model predicts the **next token**, then the next, … (autoregression).
3. Sampling continues until an end-of-sequence token or a limit.
4. **The model has no memory** — it only sees the message list you send.
   Every "remembering" feature is your code re-sending history.

---

## 5. Why the generic platform needed a model catalog

The **Ollama platform** knows how to ask Ollama for its model list
(`/api/tags`) — zero config.

The **generic platform** (any OpenAI-compatible endpoint) *cannot* discover
models, so you must declare them in `config/services.yaml`:

```yaml
Symfony\AI\Platform\Bridge\Generic\ModelCatalog:
    $models:
        'deepseek/deepseek-v4.1-flash:free':
            class: 'Symfony\AI\Platform\Bridge\Generic\CompletionsModel'
            capabilities:
                - !php/const Symfony\AI\Platform\Capability::OUTPUT_TEXT
                - !php/const Symfony\AI\Platform\Capability::OUTPUT_STREAMING
                - !php/const Symfony\AI\Platform\Capability::TOOL_CALLING
                # ...
```

**Capabilities matter:** if `TOOL_CALLING` isn't declared, the agent will
silently ignore its tools. If `OUTPUT_STREAMING` is missing, streaming
endpoints refuse to run.

### The `base_url` gotcha

The generic bridge appends the OpenAI path itself:

```
base_url  = https://api.sandbase.ai     ✅  (no /v1!)
bridge    = base_url + /v1/chat/completions
```

Writing `https://api.sandbase.ai/v1` produces `.../v1/v1/chat/completions` → 404.

---

## 6. Key files for this lesson

| File | Role |
|---|---|
| `config/packages/ai.yaml` | platforms + agents |
| `config/services.yaml` | model catalog (generic platform) |
| `.env` / `.env.local` | keys and endpoints |

---

## 7. Exercises

1. Add a second agent `translator` in `ai.yaml` with a Persian→English
   prompt, then call it: `ai:agent:call translator`.
   *Done when:* a Persian sentence comes back as English only (no
   commentary) — if it chats back, the prompt needs "translation only".
2. Break the model name on purpose and read the error — then fix it.
   *Done when:* you can explain, from the error text, whether the failure
   was platform-side (connection/model) or agent-side (config).
3. Run `ai:platform:invoke ollama qwen2.5:3b "hi"` (once Ollama has a model).
   *Done when:* you get any short reply — exact wording is not asserted.

---

**Next lesson →** [03-web-chat-ajax.md](03-web-chat-ajax.md)
