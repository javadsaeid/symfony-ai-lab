# Step 8 — Structured output: free text → validated `DealDraft` → real row

> **Goal of this lesson:** the AI stops *reading* and starts *writing*.
> A sales rep types a sentence; the local model extracts a **typed,
> validated PHP object**; a human confirms (editable fields); only then
> does Doctrine `INSERT` a real `deal` row.

> **Prerequisites (this is the biggest lesson — take it in two sittings):**
> Parts A (§1–§3: the `DealDraft` contract + CLI drafting) and B (§4–§5:
> confirm endpoint, write path, UI) can be done on separate days.
> You should be comfortable with Symfony service autowiring /
> `#[Autowire(service: …)]` (Step 7 touched it) and have seen validator
> attributes (`#[Assert\…]`) at least in passing — §2 introduces both
> *as used here*, but not from zero. If §6's gotchas surprise you, that's
> normal: they are the lesson.

```
User note: "Acme wants 50k for a warehouse automation project, close in March"
        │
        ▼  POST /crm/deal/draft  { note }
┌─────────────────────────────────────────────────────┐
│ ai.agent.deal_drafter   (tool-free, qwen2.5:3b)      │
│   response_format => DealDraft::class                │
│   1. BEFORE: JSON Schema built from the DTO + sent   │
│      to Ollama as `format` → model MUST answer JSON  │
│   2. AFTER: JSON deserialized into a DealDraft +     │
│      Symfony Validator runs the DTO constraints      │
└─────────────────────────────────────────────────────┘
        │  DealDraft { title, company, value, stage, closeDate }
        ▼  web form (editable — human in the loop)
        ▼  POST /crm/deal/confirm  { edited fields }
┌─────────────────────────────────────────────────────┐
│ Validate the SAME DealDraft again (never trust input)│
│ App\Crm\DealIntake::save()                           │
│   resolve/create Company → new Deal → persist → flush│
└─────────────────────────────────────────────────────┘
        ▼
   INSERT INTO deal ...   →  new row in /crm (AJAX, no reload)
```

---

## 1. What we built

| File | Role |
|---|---|
| `src/Ai/DealDraft.php` | **The contract.** A DTO with `#[Assert\*]` constraints + `#[Schema]` descriptions + `toArray()` for Doctrine formats |
| `src/Ai/DealDrafter.php` | Calls the dedicated `deal_drafter` agent with `['response_format' => DealDraft::class]` |
| `src/Command/DraftDealCommand.php` | `crm:deal:draft "<note>"` — test drafting from the terminal, **no DB write** |
| `src/Crm/DealIntake.php` | The only write path: resolve company (case-insensitive), create `Deal`, `persist()` + `flush()` |
| `src/Controller/DealIntakeController.php` | `POST /crm/deal/draft` (JSON) and `POST /crm/deal/confirm` (JSON) |
| `src/Repository/CompanyRepository.php` | Added `findOneByName()` — case-insensitive exact match |
| `templates/crm/dashboard.html.twig` | "Add a deal from a note" card + `fetch()` JS (draft → edit → confirm, updates tables without reload) |
| `config/packages/ai.yaml` | Second agent `deal_drafter` (tool-free, focused prompt) |
| `config/packages/validator.yaml` | Installed `symfony/validator` (recipe) |

`composer.json` change:

```bash
composer require "symfony/validator:7.4.*"
```

---

## 2. The contract: `DealDraft`

```php
final class DealDraft
{
    #[Assert\NotBlank]
    #[Assert\Length(min: 3, max: 140)]
    #[Schema(description: 'Short, human-friendly title for the opportunity ...')]
    public string $title = '';

    #[Assert\NotBlank]
    #[Assert\Length(max: 120)]
    #[Schema(description: 'Name of the customer company exactly as named by the user ...')]
    public string $company = '';

    #[Assert\PositiveOrZero]
    #[Schema(description: 'Deal value in EUR as a number without currency symbol: "50k" means 50000 ...')]
    public float $value = 0.0;

    #[Assert\Choice(choices: Deal::STAGES)]
    #[Schema(description: 'Pipeline stage of this opportunity.', enum: Deal::STAGES)]
    public string $stage = 'lead';

    #[Assert\Date]
    #[Assert\Regex(pattern: '/^\d{4}-\d{2}-\d{2}$|^$/')]
    #[Schema(description: 'Expected close date as ISO "YYYY-MM-DD", or "" when not mentioned ...')]
    public string $closeDate = '';

    public function toArray(): array { /* value → "50000.00", closeDate → ?DateTimeImmutable */ }
}
```

Three things are doing the heavy lifting:

1. **The class itself is the prompt.** Symfony AI's `JsonSchema\Factory`
   reflects the properties and turns each one into a JSON Schema property.
   `#[Schema]` strings become the schema `description` the model reads —
   write them as **instructions**, not as documentation
   (`"50k" means 50000`, `prefer an exact known CRM company name`).

2. **Constraints double as schema rules.** The generated schema contains
   `minLength: 3`, `maxLength: 140`, `minimum: 0`, and an `enum` of stages —
   and the same attributes are checked again by Symfony Validator after
   the reply arrives.

3. **No nullable strings.** `?string` becomes a JSON-Schema
   `["string", "null"]` union, which small local models handle badly.
   Use `string` with `''` for "missing" and enforce/accept it in validation.

The generated schema (first lines — inspect it yourself with
`(new \Symfony\AI\Platform\StructuredOutput\ResponseFormatFactory())->create(DealDraft::class)`):

```json
{
    "type": "json_schema",
    "json_schema": {
        "name": "DealDraft",
        "schema": {
            "type": "object",
            "properties": {
                "title": { "type": "string", "minLength": 3, "maxLength": 140,
                           "description": "Short, human-friendly title ..." },
                "value": { "type": "number", "minimum": 0,
                           "description": "Deal value in EUR ..." },
                "stage": { "type": "string", "enum": ["lead","qualified","proposal","won","lost"] },
                "closeDate": { "type": "string", "description": "..." }
            }
        }
    }
}
```

---

## 3. How the agent uses it

New agent in `config/packages/ai.yaml`:

```yaml
agent:
    default:
        platform: 'ai.platform.ollama'
        model: 'qwen2.5:3b'
        prompt: 'You are a helpful assistant.'
        tools: [ ... ]          # Step 4 + Step 7 tools

    # Step 8 — tool-free extraction agent
    deal_drafter:
        platform: 'ai.platform.ollama'
        model: 'qwen2.5:3b'
        prompt: |
            You turn a sales rep's free-text note into a CRM deal draft.
            Be conservative: extract only what the note says.
            - title: short name of the opportunity (not the whole sentence)
            - company: customer name as mentioned (prefer an exact known CRM company name)
            - value: EUR amount as a plain number; 0 if no amount is mentioned
            - stage: lead unless the note clearly says it is further along
            - closeDate: YYYY-MM-DD if a date/period is mentioned (relative to "Today" above; a vague month/period uses the last day of its nearest future occurrence), "" only when no date/period is mentioned at all
            Never invent a price or a date that the note does not support.
```

```php
// src/Ai/DealDrafter.php
#[Autowire(service: 'ai.agent.deal_drafter')]
private readonly AgentInterface $drafter,

public function draft(string $note): DealDraft
{
    $prompt = sprintf(
        "Today is %s.\nKnown CRM companies: %s.\nSales note: %s",
        $today,
        implode(', ', array_map(fn ($c) => $c->getName(), $this->companies->findAll())),
        $note,
    );

    /** @var DealDraft $draft */
    $draft = $this->drafter->call($prompt, ['response_format' => DealDraft::class])->getContent();

    return $draft;
}
```

What happens under the hood:

- `response_format => DealDraft::class` triggers Symfony AI's
  `StructuredOutput\PlatformSubscriber`:
  - **before** the call, the schema is sent as the Ollama `format`
    parameter → the model's output is constrained to that JSON shape;
  - **after** the call, `StructuredOutput\Serializer` deserializes the
    JSON into a `DealDraft` object;
  - `StructuredOutput\Validator\ValidatorSubscriber` runs the
    `#[Assert\*]` constraints → violations throw
    `Symfony\AI\Platform\Exception\ValidationException`.
- `getContent()` returns `DealDraft` (not a string). Static analysis
  knows the type; no `json_decode` anywhere in our code.

### Why a separate agent instead of reusing `default`?

1. **Extraction wants a focused prompt** without chat history or CRM tool
   instructions.
2. Ollama's JSON-schema `format` does **not** combine with tool calling —
   the model is being asked to emit schema-conforming JSON, not to decide
   to call functions. A tool-free agent avoids that fight entirely.

### Why not "just parse the JSON yourself"?

| DIY: `"Reply in JSON"` + `json_decode` | `response_format => DealDraft::class` |
|---|---|
| Model may wrap output in ` ```json ` fences | Never — schema-constrained |
| Missing keys / typos (`close_date` vs `closeDate`) | Schema enforces field names; deserializer maps them |
| `stage` can be anything (`"thinking"`) | `enum` in schema + `Assert\Choice` |
| You write validation logic by hand | Attributes + Validator run automatically |
| You get an `array` | You get a typed `DealDraft` object |

The CLI test command shows the result without touching the database:

```bash
docker compose exec app php bin/console crm:deal:draft \
  "Acme wants 50k for a warehouse automation project, close in March"
```

```
Typed result: App\Ai\DealDraft
  title       Warehouse Automation
  company     Acme Manufacturing
  value       50000.00 EUR
  stage       lead
  closeDate   2026-03-31

This is a real PHP object — the next step is mapping it to a Deal entity after confirmation.
```

---

## 4. Never trust the model — nor the frontend

The draft is only a **proposal**. Even after the model's answer passes
DTO validation, a human should see it before it becomes a business record.
And when that human edits the fields and submits them, the server must
validate **again** — form fields can be tampered with just like model
output.

### Two endpoints

```php
// POST /crm/deal/draft  { note }  → validated draft as JSON. NOTHING saved.
// POST /crm/deal/confirm { fields } → validate DealDraft → INSERT deal.
```

Both share the **same contract** (`DealDraft` + `#[Assert\*]`):

```php
// draft(): catch ValidationException from the model path
try {
    $draft = $this->drafter->draft($note);
} catch (ValidationException $e) {
    return new JsonResponse([
        'error' => 'The model draft failed validation. Try rephrasing the note.',
        'violations' => $this->describe($e->getViolations()),
    ], 422);
}

// confirm(): rebuild the DTO from human-edited JSON and validate again
$draft = new DealDraft();
$draft->title = trim((string) ($payload['title'] ?? ''));
$draft->company = trim((string) ($payload['company'] ?? ''));
$draft->value = is_numeric($payload['value'] ?? null) ? (float) $payload['value'] : -1.0;
$draft->stage = (string) ($payload['stage'] ?? '');
$draft->closeDate = trim((string) ($payload['closeDate'] ?? ''));

$violations = $this->validator->validate($draft);
if (count($violations) > 0) {
    return new JsonResponse(['error' => 'Please fix the highlighted fields.',
                             'violations' => $this->describe($violations)], 422);
}
```

Validation failure example (bad payload sent straight to the confirm endpoint):

```bash
curl -s -X POST http://localhost:8000/crm/deal/confirm \
  -H "Content-Type: application/json" \
  -d '{"title":"","company":"","value":-5,"stage":"bogus","closeDate":"next tuesday"}'
```

```json
HTTP 422
{"error":"Please fix the highlighted fields.","violations":[
  {"field":"title","message":"This value should not be blank."},
  {"field":"title","message":"This value is too short. It should have 3 characters or more."},
  {"field":"company","message":"This value should not be blank."},
  {"field":"value","message":"This value should be either positive or zero."},
  {"field":"stage","message":"The value you selected is not a valid choice."},
  {"field":"closeDate","message":"This value is not a valid date."},
  {"field":"closeDate","message":"This value is not valid."}]}
```

### The write path: `App\Crm\DealIntake`

```php
public function save(DealDraft $draft): Deal
{
    $data = $draft->toArray();                 // "50000.00", ?DateTimeImmutable

    $company = $this->resolveCompany($data['company']);

    $deal = (new Deal())
        ->setTitle($data['title'])
        ->setValue($data['value'])
        ->setStage($data['stage'])             // setter rejects unknown stages too
        ->setExpectedCloseDate($data['closeDate']);
    $company->addDeal($deal);                  // keeps BOTH sides of the relation

    $this->em->persist($deal);                 // schedule INSERT
    $this->em->flush();                        // execute inside a transaction
    return $deal;
}
```

`resolveCompany()`:

```php
$company = $this->companies->findOneByName($name);   // LOWER(c.name) = :name
if (null !== $company) return $company;              // reuse existing row
$company = (new Company())->setName($name);          // unknown → minimal row
$this->em->persist($company);
```

Two rules worth remembering:

- **Money mapping:** `DealDraft::$value` is a `float` for the model, but
  Doctrine `NUMERIC(10,2)` expects a string. `toArray()` calls
  `number_format($this->value, 2, '.', '')` → `"50000.00"`.
- **Company reuse is case-insensitive:** confirming with
  `"acme manufacturing"` attaches to the existing **Acme Manufacturing**
  (company 1) — no duplicate customer. Only a truly unknown name creates
  a new company row.

---

## 5. The UI: human-in-the-loop with AJAX

`/crm` now has an **"Add a deal from a note"** card:

```
[ Free-text sales note ................................................. ]
[ Draft with AI ]   Drafting with the local model… (CPU: up to ~1 min)

  ┌ Title [Warehouse Automation] ─────┐ ┌ Company [Acme Manufacturing] ──┐
  │ Value (EUR) [50000]               │ │ Stage [lead ▾]                 │
  │ Expected close date [2026-03-31]  │ │                                │
  └───────────────────────────────────┘ └────────────────────────────────┘
  [ Confirm & save deal ] [ Discard ]
```

- The **draft fields are editable** — the model's reading of "close end of
  next month" may be empty or wrong; the rep can fill/change anything
  before saving.
- On confirm the JS `fetch()`es `/crm/deal/confirm`; on success it
  **updates the page without reload**:
  - prepends the new row to **Latest deals** (building DOM nodes with
    `textContent`, never `innerHTML` — XSS-safe);
  - bumps the count and total of that stage in the **Sales pipeline** table
    (using `data-count` / `data-total` attributes).
- On `422`, the violations are rendered as a list under the form.
- `Discard` hides the draft — nothing was ever sent to the database.

---

## 6. Gotchas we hit (real lessons)

### a) The bundle auto-aliases `AgentInterface` only with ONE agent
With two agents configured, `private readonly AgentInterface $agent` in
`ChatController` is **ambiguous** and container compilation fails. Fix:
name the service explicitly.

```php
// ChatController — the conversational agent with tools:
#[Autowire(service: 'ai.agent.default')]
private readonly AgentInterface $agent,

// DealDrafter — the extraction agent:
#[Autowire(service: 'ai.agent.deal_drafter')]
private readonly AgentInterface $drafter,
```

### b) Ollama's schema `format` ≠ tools
`deal_drafter` intentionally has **no** `tools:`. Keep "extraction"
(schema-constrained JSON, no tools) separate from "conversation"
(tools, free text).

### c) `Assert\Date` + empty string
`closeDate = ''` is valid: most Symfony validators (including `Date`)
skip `null` and `''`. The extra `Regex` allows the empty string and
requires `YYYY-MM-DD` when present.

### d) Small model = conservative, not psychic — and the date policy
Asked *"Globex needs 18k for a logistics dashboard, close end of next
month"*, `qwen2.5:3b` returned:
`title: Logistics Dashboard, company: Globex Logistics, value: 18000,
stage: lead, closeDate: ""`.

**The one date policy (all three places agree):** if the note mentions a
date or period — including vague ones like "March" or "end of next
month" — resolve it relative to the injected "Today" (vague month/period
→ last day of its nearest future occurrence, per the `closeDate`
`#[Schema]` description in `DealDraft.php:63` and the agent prompt);
use `""` only when **no** date/period is mentioned at all. So the Globex
answer above is the model *missing* the period resolution (a 3B weakness,
not the desired behaviour) — which is precisely why the draft is editable
and why Exercise 1 asks for a deterministic helper. Never present `""`
for a mentioned period as "correct by policy". Also: the model knows
nothing about the clock or DB — we inject today's date and the list of
known companies into the prompt on every call.

### e) Cleanup test data carefully
During verification, "Globex Logistics" turned out to be an **existing
seeded company** (id 2). Deleting "the test company by name" removed a
seed row and cascaded its contact/deal/activities. The app was fine —
the cleanup wasn't. For tests, target the created row id (or a clearly
unique name like `Zeta Robotics`), and reset with:

```bash
# with the shipped `db` service:
docker compose exec db psql -U crm -d crm \
  -c "TRUNCATE activity, deal, contact, company RESTART IDENTITY CASCADE;"
docker compose exec app php bin/console crm:seed
# (on the author's original shared container it was:
#  docker exec cleaningservice-db-1 psql -U cleaningservice -d crm …)
```

### f) Composer inside the container needs zip/unzip/git
`composer require` originally failed in the container ("zip extension and
unzip/7z missing"); it worked from the host (same `composer.lock`). The
Dockerfile now installs `zip`, `unzip` and `git`, so
`docker compose exec app composer require …` works in-container — rebuild
with `docker compose up -d --build` (and refresh the `vendor` volume with
`docker compose exec app composer install`) if you still see the error.

### g) Hidden `required` inputs block the submit button
The "Add a deal from a note" form initially hides the editable draft
fields. Because the hidden `title`/`company`/`value` inputs had
`required`, the browser's native validation refused to fire `submit`
("An invalid form control … is not focusable") — so **the button did
nothing**. Caught by a real browser click test, not by `curl`. Fix:
`<form id="draft-form" novalidate>` — the server validates the draft
(the [assert] constraints) and JS shows the messages.

### h) Still no CSRF token on JSON endpoints
Same local-lab caveat as the chat endpoint: nobody is authenticated and
the app is bound to localhost. Add CSRF (e.g. Symfony's `SameOriginCsrfTokenManager`
for JSON) before this ever faces a real network.

---

## 7. Verification checklist

> **Check invariants, not literals.** Model wording, resolved dates
> (relative to *today*, injected per call) and auto-increment ids depend
> on when/what your database already contains. A pass is: draft is a
> valid typed `DealDraft` with the right company/value/stage, confirming
> creates exactly one deal attached to the matched company, and invalid
> input yields 422 with field violations. On Windows use `curl.exe`.

```bash
# 1. Draft from the CLI — typed object, no DB write
docker compose exec app php bin/console crm:deal:draft \
  "Acme wants 50k for a warehouse automation project, close in March"

# 2. Draft over HTTP (AJAX endpoint)
curl -s -X POST http://localhost:8000/crm/deal/draft \
  -H "Content-Type: application/json" \
  -d '{"note":"Globex needs 18k for a logistics dashboard, close end of next month"}'
# → {"title":"Logistics Dashboard","company":"Globex Logistics","value":18000,
#    "stage":"lead","closeDate":""}

# 3. Confirm — existing company matched case-insensitively
curl -s -X POST http://localhost:8000/crm/deal/confirm \
  -H "Content-Type: application/json" \
  -d '{"title":"Logistics Dashboard","company":"acme manufacturing",
       "value":"18000","stage":"lead","closeDate":"2027-01-31"}'
# → HTTP 201 {"ok":true,"dealId":<new id>,"company":"Acme Manufacturing",
#             "companyUrl":"/crm/company/1", ...}

# 4. Confirm — brand-new company gets created (new company + deal ids)
curl -s -X POST http://localhost:8000/crm/deal/confirm \
  -H "Content-Type: application/json" \
  -d '{"title":"Warehouse robots pilot","company":"Zeta Robotics",
       "value":"24000","stage":"qualified","closeDate":"2027-02-15"}'

# 5. Invalid input → 422 with violations (see section 4)

# 6. DB is the truth
docker compose exec db psql -U crm -d crm -c \
  "SELECT d.id, d.title, c.name, d.value, d.stage, d.expected_close_date
     FROM deal d JOIN company c ON c.id = d.company_id ORDER BY d.id;"
```

**Actual results during development:**

- Cold model call: ~50 s; warm call: **3.3 s** (`qwen2.5:3b`, CPU-only Docker).
- `crm:deal:draft` produced `Warehouse Automation / Acme Manufacturing / 50000.00 / lead / 2026-03-31`
  (that date was the nearest future March on the author's run day —
  yours resolves relative to *your* today, per §6d).
- HTTP `draft` produced `Logistics Dashboard / Globex Logistics / 18000 / lead / ""`
  (model missed the "end of next month" period — see §6d).
- Confirm #1 (input `acme manufacturing`): `HTTP 201`, deal 6 attached to
  **company 1 Acme Manufacturing** — company count stayed 4.
- Confirm #2 (new company `Zeta Robotics`): `HTTP 201`, company 5 created,
  deal 6 inserted with value `24000.00`, stage `qualified`, date `2027-02-15`.
- Cleanup + reseed restored **4 companies / 5 contacts / 5 deals / 6 activities**.
- Regression: `/`, `/chat`, `/crm`, `/crm/company/1`, `/crm/contact/1` all **200**;
  `ai:tools:test` still shows 4 tools; chat agent (explicit `ai.agent.default
  @Autowire`) still answers from the database ("Factory automation rollout —
  €48,000.00 — proposal — Acme Manufacturing").

---

## 8. Exercises

1. **Fill in "close end of next month"**: give `deal_drafter` a tiny
   deterministic helper in the prompt (today + first/last day of next
   month) and check whether the small model uses it.
   *Done when:* the Globex note from §6d drafts with the correct
   last-day-of-next-month date (computed from your run date), and a note
   with no date still drafts `closeDate: ""`.
2. **Extract the contact too**: add an optional `contact` field to
   `DealDraft`, match it against that company's contacts in `DealIntake`,
   and set `$deal->setContact()` when found.
   *Done when:* a note naming Maria Schmidt creates a deal whose contact
   is Maria, and an unknown contact name creates the deal with no contact
   (no crash, no invented person).
3. **Duplicate guard**: in `DealIntake::save()`, refuse (or return the
   existing) deal with the same `title` + `company`; surface it as a 409.
   *Done when:* confirming the same note twice leaves exactly one new
   deal row and the second response is the documented 409 payload.
4. **The tool alternative**: write a `create_deal` tool and let the
   *default* chat agent call it. Compare: when is a tool (multi-turn,
   conversational) better than `response_format` (one-shot extraction)?
   *Done when:* you have a short written comparison (in your notes/PR
   description) naming one case each way, grounded in what you observed.
   Keep any write tool behind the confirmation pattern of §4 — chat alone
   must never insert silently.
5. **CSRF**: add a token to the confirm endpoint and verify a cross-site
   `fetch()` is rejected.
   *Done when:* a request without/with a wrong token gets 403, the real
   UI flow still confirms successfully, and you can point to the token
   check in the controller.

---

**Next lesson →** [09-memory.md](09-memory.md): **memory** — our chat
history currently grows forever in the PHP session. Persist conversations
in Doctrine (`Conversation` / `ConversationMessage` entities) and load
only the recent turns into the prompt.
