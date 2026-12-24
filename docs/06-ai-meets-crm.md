# Step 7 — AI meets the CRM: tools over real tables

> **Goal of this lesson:** the agent stops guessing and starts answering
> questions from your actual database — pipeline, companies, contacts,
> activity notes — plus how to debug tools *without* a model.

---

## 1. What we built

Three new tools that read the `crm` database:

| Tool | Arguments | Reads |
|---|---|---|
| `pipeline_summary` | — | `deal` (aggregate) + open deals joined with `company` |
| `find_companies` | `query` | `company` (+ contact/deal counts) |
| `company_profile` | `company` | `company` + `contact` + `deal` + `activity` |

Registered in `config/packages/ai.yaml`:

```yaml
agent:
    default:
        tools:
            - 'App\Agent\Tool\CurrentTimeTool'      # Step 4 (clock)
            - 'App\Agent\Tool\PipelineTool'         # Step 7 (DB)
            - 'App\Agent\Tool\CompanySearchTool'    # Step 7 (DB)
            - 'App\Agent\Tool\CompanyProfileTool'   # Step 7 (DB)
```

The old toy `OrderStatusTool` was removed from the agent's tool list —
fake data has no place in the real project anymore. (The class file is
kept as the teaching example for lesson 04.)

---

## 2. The tool = repository + formatting

```php
#[AsTool(
    name: 'pipeline_summary',
    description: 'Returns the current sales pipeline: how many deals and how much money '
        .'is in each stage ... Use it for ANY question about sales, revenue, deals ...',
)]
final class PipelineTool
{
    // Constructor injection: the service container hands us the repository.
    public function __construct(private readonly DealRepository $deals) {}

    public function __invoke(): string
    {
        $lines = ['SALES PIPELINE BY STAGE'];
        foreach ($this->deals->pipelineByStage() as $row) {
            $lines[] = \sprintf('- %s: %d deal(s), €%s', $row['stage'], $row['cnt'], ...);
        }
        ...
        return implode("\n", $lines);
    }
}
```

**Division of labor** (keep it strict):

```
Repository  → knows SQL/DQL, returns entities or arrays
Tool        → orchestrates repositories, formats TEXT for the model
Model       → reads text, decides, speaks
```

The model never sees SQL, entities, or JSON schemas of your domain — it
sees a short, labeled text block. Plain text with newlines survives the
round-trip better than nested JSON.

---

## 3. Design decisions worth stealing

### a) Resolve human names, not IDs
```php
public function __invoke(string $company): string   // ✅ "acme"
public function __invoke(int $companyId): string    // ❌ model has no IDs
```
The model only knows what the user typed. The tool maps `company` → entity
via `CompanyRepository::search()`.

### b) Ambiguity → ask, don't guess
```php
if (\count($matches) > 1 && 0 !== strcasecmp($name, $company)) {
    return \sprintf('"%s" matches %d companies (%s). Ask the user which one...',
        $company, count($matches), implode(', ', $others));
}
```
Returning *"ask the user"* as a tool result makes the model clarify instead
of silently picking the wrong row.

### c) Helpful errors for the model
```php
if (!$matches) {
    return \sprintf('No company named "%s" in the CRM. Use find_companies to list candidates.', $company);
}
```
The error tells the model **what to do next** — that's prompt engineering
inside your PHP.

### d) Ambiguity guard on the search too
`find_companies` returns *all* candidates with counts, so the model can
disambiguate before calling `company_profile`.

---

## 4. Test tools WITHOUT a model — `ai:tools:test`

The hardest debugging mistake is blaming the model for your broken tool.
This command drives the agent's own toolbox with hand-built `ToolCall`s:

```bash
docker compose exec app php bin/console ai:tools:test     # normal
docker compose exec app php bin/console ai:tools:test -v   # strict: real exceptions
```

Output (abbreviated):

```
Tools registered on the default agent
  • current_time … • pipeline_summary … • find_companies … • company_profile …

execute(pipeline_summary) []
SALES PIPELINE BY STAGE
- proposal: 1 deal(s), €48000.00
- lead: 1 deal(s), €22000.00
...
OPEN DEALS (still winnable):
- "Factory automation rollout" — proposal — €48000.00 — Acme Manufacturing (close 2026-01-15)

execute(company_profile) {"company":"acme"}
COMPANY: Acme Manufacturing
CONTACTS:
- Maria Schmidt <maria@acme.example> | +49 30 1234567
DEALS:
- [proposal] Factory automation rollout — €48000.00 (close 2026-01-15)
RECENT ACTIVITIES:
- [call] Pricing discussion (Maria Schmidt, 2026-12-10)
  Maria confirmed the budget for Q1. Wants a 10% discount ...
```

### How it works

```php
$active = $output->isVerbose() ? $this->strictToolbox : $this->toolbox;

$result = $active->execute(new ToolCall(id: 'test-2', name: 'find_companies',
                                        arguments: ['query' => 'acme']));
echo $result->getResult();
```

Two toolbox services exist:

| Service | Behavior |
|---|---|
| `ai.fault_tolerant_toolbox.default` | catches tool exceptions → returns error **string** (what the agent uses in production) |
| `ai.fault_tolerant_toolbox.default.inner` | rethrows → you see the **real exception** (debug mode) |

Because these ids are generated, `config/services.yaml` adds class aliases
so the command can autowire them — with a comment warning that a second
agent would need explicit ids.

---

## 5. The bug we hit: DQL is not SQL

```
[Syntax Error] line 0, col 48: Expected =, <, <=, <>, >, >=, !=, got 'ILIKE'
```

`ILIKE` is **PostgreSQL-only**. Doctrine parses DQL with its own grammar
and only knows standard operators. The fix — portable, works on any DB:

```php
// ❌ ->where('c.name ILIKE :q')                       (raw SQL leaked into DQL)
// ✅
->where('LOWER(c.name) LIKE :q')
->orWhere('LOWER(c.industry) LIKE :q')
->setParameter('q', '%'.mb_strtolower($query).'%')     // lowercase the pattern too!
```

Rules of thumb:
- DQL understands: `LIKE`, `IN`, `JOIN`, `GROUP BY`, `LOWER()`, `COALESCE()`.
- Vendor SQL (`ILIKE`, `::casts`, `ILIKE`, window functions) → either
  emulate in DQL or drop to the DBAL connection with raw SQL.
- **Always lowercase both sides** — `LOWER(col) LIKE '%X%'` won't match `'x'`.

Fixed in `CompanyRepository::search()` and `ContactRepository::search()`.

---

## 6. Verification checklist

```bash
# 1. tools registered (tag ai.tool)
docker compose exec app php bin/console debug:container --tag=ai.tool

# 2. tools execute against the real DB (no model needed)
docker compose exec app php bin/console ai:tools:test

# 3. full agent loop (needs the Ollama model)
echo "What's stuck in my pipeline?" | docker compose exec -T app php bin/console ai:agent:call default
```

**Verified with `qwen2.5:3b` (local Ollama):** the agent called
`pipeline_summary` on its own and answered with the real numbers —
*"Factory automation rollout — Proposal — €48,000 — Acme Manufacturing
(close 2026-01-15)"* — matching `SELECT * FROM deal` row for row.
A second question (*"Tell me everything about Acme Manufacturing"*)
exercised `find_companies` → `company_profile` with the same exact result.

> Note: `ai:agent:call` drops into an interactive prompt after the first
> answer; with piped stdin it prints `Aborted` — that's just EOF, not a
> failure.

---

## 7. Exercises

1. Add a `log_activity` tool that **writes** to the database (first tool
   with side effects — think about confirmation!).
2. Add `find_contacts(query)` reusing `ContactRepository::search()`.
3. Make `company_profile` accept an optional `limit` for activities.

---

**Next lesson →** Step 8: structured output — let the model *create* a
Deal from free text ("Acme wants 50k for a warehouse project, close in
March") and validate it as a typed PHP object.
