# Step 4 — Tools: teaching the agent to *do* things

> **Goal of this lesson:** give the model access to real capabilities —
> the current time, your application data — using `#[AsTool]`.

---

## 1. Why tools exist

A model only knows:
- its **training data** (frozen at some past date), and
- the **messages you send it**.

It cannot know what time it is *now*, nor anything in *your* database.
**Tools** bridge that gap: your code exposes a PHP method, the model
decides when to call it, Symfony AI executes it and feeds the result back.

```
You: "What time is it in Tehran? And check order 1002."
        │
        ▼
┌─ AGENT LOOP ──────────────────────────────────────────────┐
│ 1. Send to model: message + JSON "menu" of tools          │
│      {name: current_time, parameters: {timezone: string}} │
│      {name: lookup_order, parameters: {orderNumber}}      │
│ 2. Model replies with a TOOL CALL (not text):             │
│      current_time(timezone="Asia/Tehran")                 │
│ 3. Symfony AI executes YOUR PHP method with those args    │
│ 4. Result goes back to the model as a new message         │
│ 5. Model may call more tools… or finally answer in text   │
└───────────────────────────────────────────────────────────┘
        │
        ▼
"Current time in Tehran: Thursday, December 17, 2026 at 18:23 — UTC+3:30.
 Order 1002: processing, Eco detergent 5L + HEPA filters x2, ETA 2026-12-22"
```

> **Key insight:** the model never executes anything itself. It only
> *selects* which method to call and *chooses* the arguments. Your code
> does the work; the model does the deciding. That's why tool design —
> clear names and descriptions — matters more than the code inside.

---

## 2. Writing a tool

```php
// src/Agent/Tool/CurrentTimeTool.php
#[AsTool(
    name: 'current_time',
    description: 'Returns the current date and time in the given IANA timezone
                  (e.g. "Asia/Tehran", "UTC"). Use it whenever the user asks
                  what time or date it is now.',
)]
final class CurrentTimeTool
{
    public function __invoke(string $timezone = 'UTC'): string
    {
        $now = new \DateTimeImmutable('now', new \DateTimeZone($timezone));

        return $now->format('Y-m-d H:i:s (l) T');
    }
}
```

### What each part contributes

| Part | Becomes |
|---|---|
| `#[AsTool(name: ...)]` | the tool's name in the JSON menu |
| `#[AsTool(description: ...)]` | **the model's only clue** about when to use it |
| `__invoke(string $timezone)` | JSON Schema parameter `{timezone: {type: "string"}}` |
| default value `= 'UTC'` | optional parameter (model may omit it) |
| `return` string | the "tool result" message sent back to the model |

### The description is prompt engineering

Bad: `"Returns the time."` — model won't know *when* to use it.
Good: *"Use it whenever the user asks what time or date it is now."* —
an explicit trigger sentence. The description is read on **every** call,
so it's part of your prompt budget.

---

## 3. A tool that reads *your* data

```php
// src/Agent/Tool/OrderStatusTool.php
#[AsTool(
    name: 'lookup_order',
    description: 'Looks up a customer order by its order number (e.g. "1002").
                  Returns status, items and estimated delivery as JSON.',
)]
final class OrderStatusTool
{
    private const ORDERS = [ /* fake in-memory "database" */ ];

    public function __invoke(string $orderNumber): string
    {
        $order = self::ORDERS[$orderNumber] ?? null;

        if (null === $order) {
            return \sprintf('No order found with number "%s". Known orders: %s.',
                $orderNumber, implode(', ', array_keys(self::ORDERS)));
        }

        return json_encode(['order_number' => $orderNumber] + $order, \JSON_THROW_ON_ERROR);
    }
}
```

Lessons here:
- **Return helpful errors** — "No order found. Known orders: …" guides the
  model to correct itself instead of hallucinating.
- **Return JSON** — structured data survives the round-trip better than prose.
- This fake array will be **replaced by real Doctrine queries** once the
  CRM tables exist (see [05-crm-database.md](05-crm-database.md)).

---

## 4. Registering tools on the agent

```yaml
# config/packages/ai.yaml
ai:
    agent:
        default:
            platform: 'ai.platform.ollama'
            model: 'qwen2.5:3b'
            prompt: 'You are a helpful assistant.'
            tools:
                - 'App\Agent\Tool\CurrentTimeTool'
                - 'App\Agent\Tool\OrderStatusTool'
```

**Two-step process:** (1) the class is autoconfigured because `#[AsTool]`
is registered for autoconfiguration in `AiBundle` (a tag is added), and
(2) the agent config *selects* which tagged tools belong to it. A tool
class can exist without being attached to any agent.

> Gotcha: if your model/platform doesn't declare the `TOOL_CALLING`
> capability, these tools are silently ignored (see the model catalog in
> Step 2).

---

## 5. The proof

```bash
echo "What time is it in Tehran right now? Also look up order 1002." \
  | docker compose exec -T app php bin/console ai:agent:call default
```

```
Assistant:
Here's what I found:

**Current time in Tehran:** Thursday, December 17, 2026 at 18:23 (6:23 PM) — UTC+3:30.

**Order 1002:**
- Status: Processing
- Items: Eco detergent 5L, HEPA filters x2
- Estimated delivery: December 22, 2026
```

Both answers required tools: the real clock (impossible from training
data) and order data that only exists in our PHP code. ✅

> Exact wording/date formatting varies by model and machine — verify the
> *invariants* (time is roughly now in Tehran, order 1002 shows
> processing + the two items), not the literal text above.

---

## 6. Anatomy of one agent turn (with tools)

```
messages = [
  {role: system,    content: "You are a helpful assistant."},
  {role: user,      content: "What time is it in Tehran? ..."},
  {role: assistant, content: null, tool_calls: [            ← model's choice
      {id: call_1, name: "current_time", arguments: {timezone: "Asia/Tehran"}}]},
  {role: tool,      tool_call_id: call_1,
   content: "2026-12-17 18:23 (Thursday) IRST"},           ← your PHP output
  {role: assistant, content: null, tool_calls: [ {id: call_2, name: "lookup_order", ...} ]},
  {role: tool,      tool_call_id: call_2, content: "{...order JSON...}"},
  {role: assistant, content: "Here's what I found: ..."}    ← final answer
]
```

This whole array is rebuilt and sent on **every** model round-trip.
Notice: tool calls are *messages*, not code execution — the protocol is
pure text.

---

## 7. Exercises

1. Add a `weather` tool that returns a fake forecast for a city.
   *Done when:* "What's the weather in Berlin?" triggers the tool and the
   answer contains your fake forecast (not a made-up real one).
2. Give a tool **two parameters, one optional with a default**
   (e.g. `forecast(city: string, days: int = 3)`), with a description that
   names explicit trigger phrases, like §2 teaches.
   *Done when:* asking with and without a day count both work.
   (Rich DTO parameters with `#[Schema]` arrive in Step 8 — structured
   output is a different mechanism from tool arguments, so it isn't
   needed here yet.)
3. Delete a tool from `ai.yaml` and observe the model trying to answer
   from memory instead (it will guess the time — a nice hallucination demo).
   *Done when:* you can point at a wrong "now" in the answer and explain
   why no training data could have contained it.

---

**Next lesson →** [05-crm-database.md](05-crm-database.md)
