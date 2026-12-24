# Step 3 — Web chat page with AJAX (`fetch()`)

> **Goal of this lesson:** expose the agent in the browser — a Twig page, a
> JSON endpoint, session-backed history, and JavaScript that sends messages
> **without reloading the page**.

---

## 1. The architecture

```
BEFORE (classic form POST)               AFTER (AJAX)
──────────────────────────               ──────────────────────────
form submit → full page reload           form submit → preventDefault()
server renders whole HTML                  fetch('/chat/message', JSON)
user waits…                                ← JSON {role, content}
                                           JS appends the bubble instantly
```

Two routes, one page:

| Route | Method | Returns | Purpose |
|---|---|---|---|
| `/chat` | GET | HTML | render page + existing history |
| `/chat/message` | POST | JSON | one turn: receive question → call agent → answer |

---

## 2. The controller

### `GET /chat` — render

```php
#[Route('/chat', name: 'app_chat', methods: ['GET'])]
public function index(Request $request): Response
{
    return new Response($this->twig->render('chat/index.html.twig', [
        'history' => $request->getSession()->get('chat_history', []),
    ]));
}
```

On every page load the conversation is re-rendered from the session, so a
refresh never loses the chat.

### `POST /chat/message` — the AJAX endpoint

```php
$question = trim((string) $request->getPayload()->get('message', ''));
```

`getPayload()` is convenient: it parses **JSON bodies and form bodies
alike**, so the same endpoint works from `fetch()` *and* from a plain form.

```php
$history[] = ['role' => 'user', 'content' => $question];

$messages = array_map(
    static fn (array $turn): MessageInterface => 'user' === $turn['role']
        ? Message::ofUser($turn['content'])
        : Message::ofAssistant($turn['content']),
    $history,
);

$answer = $this->agent->call(new MessageBag(...$messages))->getContent();

$history[] = ['role' => 'assistant', 'content' => $answer];
$session->set('chat_history', $history);

return new JsonResponse(['role' => 'assistant', 'content' => $answer]);
```

### ⚠️ The lesson's most important sentence

> **The agent is stateless.** It only sees the `MessageBag` you pass in.
> "Memory" is entirely your job: we rebuild the whole conversation from
> the session on *every* request.

This is also why chat history eventually needs trimming (token limits).
**Step 9 ([09-memory.md](09-memory.md)) replaces this session storage
with Doctrine tables** and reloads only the recent 20 turns — the
stateless-agent lesson above is unchanged, only the storage moved.

---

## 3. Message classes — a small hierarchy

```php
Message::ofUser('hi')        // UserMessage      implements MessageInterface
Message::ofAssistant('...')  // AssistantMessage implements MessageInterface
Message::forSystem('...')    // SystemMessage    implements MessageInterface
```

`Message` is a **static factory**, not a base class. The type hint on our
closure must therefore be `MessageInterface`:

```php
// ❌ TypeError: UserMessage is not a Message
static fn (array $t): Message => ...

// ✅ correct
static fn (array $t): MessageInterface => ...
```

This exact mistake was made and fixed during the lesson — watch for it.

---

## 4. The JavaScript (in `templates/chat/index.html.twig`)

```js
form.addEventListener('submit', async (event) => {
    event.preventDefault();                 // 1. stop the page reload

    const text = input.value.trim();
    if (!text) return;
    input.value = '';
    sendButton.disabled = true;             // 2. prevent double-send

    addBubble('user', text);                // 3. optimistic: show my message now
    const typing = addBubble('assistant typing', 'Thinking…');

    try {
        const response = await fetch(form.action, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
            },
            body: JSON.stringify({ message: text }),   // 4. JSON payload
        });
        if (!response.ok) throw new Error('HTTP ' + response.status);

        const data = await response.json();
        typing.textContent = data.content;   // 5. replace "Thinking…" with answer
    } catch (error) {
        typing.classList.add('error');
        typing.textContent = '⚠️ Request failed: ' + error.message;
    } finally {
        sendButton.disabled = false;         // 6. always re-enable
    }
});
```

### Security note

```js
div.textContent = text;    // ✅ safe — browser treats it as text
div.innerHTML = text;      // ❌ XSS — model/user output would execute HTML
```

Never feed model output to `innerHTML`. Twig's `{{ }}` escapes on the
server for the same reason — escaping happens at *both* boundaries.

---

## 5. What we verified

```bash
# page contains the form + JS
curl -s http://localhost:8000/chat | grep -c "chat-form"

# JSON round-trip (save the session cookie on this first request;
# on Windows PowerShell use curl.exe, not the curl alias)
curl -s -c cookies.txt -X POST http://localhost:8000/chat/message \
  -H "Content-Type: application/json" -d '{"message":"Say AJAX works, exactly three words."}'
# → {"role":"assistant","content":"AJAX works fine."}   (wording varies)

# history persisted in the session
curl -s -b cookies.txt -c cookies.txt http://localhost:8000/chat | grep -c 'class="message'
# → 2  (user + assistant)
```

And the conversation test proved **context works**:

```
You: What is the capital of France? Answer with one word.
A:   Paris
You: And what is it famous for? Answer in one short sentence, no city name.
A:   It is famous for the Eiffel Tower, the Louvre, and its vibrant café culture.
```

The second answer contains no city name — the model resolved *"it"* from
the history **we** re-sent. Stateless agent, stateful application. ✅

---

## 6. Exercise

Add a **"Clear conversation"** button: a `POST /chat/clear` route that
`$session->remove('chat_history')`, then reload the page.
*Done when:* after clearing, the chat renders empty and the model no
longer knows anything from the previous conversation.

> The finished version in this repo goes one step further — JSON response
> + `fetch()`, no reload, plus suggestion chips and `/chat?q=…` deep
> links. That's [Step 8.5](08-demo-polish.md). Your reload version is a
> perfectly good first pass; compare the two afterwards.

---

**Next lesson →** [04-tools.md](04-tools.md)
