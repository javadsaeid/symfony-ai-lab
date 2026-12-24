# گام ۳ — صفحهٔ چت وب با AJAX (‏`fetch()`‎)

> **هدف این درس:** ایجنت را در مرورگر عرضه کردن — یک صفحهٔ Twig، یک اندپوینت JSON، تاریخچهٔ پشتوانه‌دار با سشن و JavaScriptای که پیام‌ها را **بدون ریلود صفحه** می‌فرستد.

---

## ۱. معماری

```
BEFORE (classic form POST)               AFTER (AJAX)
──────────────────────────               ──────────────────────────
form submit → full page reload           form submit → preventDefault()
server renders whole HTML                  fetch('/chat/message', JSON)
user waits…                                ← JSON {role, content}
                                           JS appends the bubble instantly
```

دو روت، یک صفحه:

| روت | متد | برمی‌گرداند | هدف |
|---|---|---|---|
| ‎`/chat`‎ | GET | HTML | رندر صفحه + تاریخچهٔ موجود |
| ‎`/chat/message`‎ | POST | JSON | یک نوبت: دریافت پرسش ← فراخوانی ایجنت ← پاسخ |

---

## ۲. کنترلر

### ‏`GET /chat`‎ — رندر

```php
#[Route('/chat', name: 'app_chat', methods: ['GET'])]
public function index(Request $request): Response
{
    return new Response($this->twig->render('chat/index.html.twig', [
        'history' => $request->getSession()->get('chat_history', []),
    ]));
}
```

با هر بارگذاری صفحه مکالمه از سشن دوباره رندر می‌شود، پس رفرش هرگز چت را گم نمی‌کند.

### ‏`POST /chat/message`‎ — اندپوینت AJAX

```php
$question = trim((string) $request->getPayload()->get('message', ''));
```

‏`getPayload()`‎ راحت است: هم بدنهٔ **JSON** و هم بدنهٔ **فرم** را پارس می‌کند، پس همان اندپوینت هم از ‏`fetch()`‎ کار می‌کند هم از فرم ساده.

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

### ⚠️ مهم‌ترین جملهٔ درس

> **ایجنت بی‌حالت (stateless) است.** فقط ‏`MessageBag`‎ای را می‌بیند که پاس می‌دهید. «حافظه» کاملاً کار شماست: در *هر* درخواست کل مکالمه را از سشن بازسازی می‌کنیم.

به همین دلیل هم تاریخچهٔ چت سرانجام نیاز به هرس کردن دارد (حد توکن) — ‏**گام ۹ ([09-memory.md](09-memory.md)) این ذخیرهٔ سشنی را با جدول‌های Doctrine جایگزین می‌کند** و فقط ۲۰ نوبت اخیر را دوباره بار می‌کند — درسِ ایجنتِ بی‌حالت بالا عوض نمی‌شود، فقط محل ذخیره عوض شده است.

---

## ۳. کلاس‌های پیام — یک سلسله‌مراتب کوچک

```php
Message::ofUser('hi')        // UserMessage      implements MessageInterface
Message::ofAssistant('...')  // AssistantMessage implements MessageInterface
Message::forSystem('...')    // SystemMessage    implements MessageInterface
```

‏`Message`‎ یک **فکتوری استاتیک** است، نه کلاس پایه. پس تایپ‌هینت کلوزر ما باید ‏`MessageInterface`‎ باشد:

```php
// ❌ TypeError: UserMessage is not a Message
static fn (array $t): Message => ...

// ✅ correct
static fn (array $t): MessageInterface => ...
```

این اشتباه دقیقاً در حین درس انجام و رفع شد — مراقبش باشید.

---

## ۴. JavaScript (در ‏`templates/chat/index.html.twig`‎)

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

### نکتهٔ امنیتی

```js
div.textContent = text;    // ✅ safe — browser treats it as text
div.innerHTML = text;      // ❌ XSS — model/user output would execute HTML
```

هرگز خروجی مدل را به ‏`innerHTML`‎ ندهید. Twig با ‏`{{ }}`‎ در سمت سرور هم escape می‌کند — escape در *هر دو* مرز اتفاق می‌افتد.

---

## ۵. چه چیزی را اعتبارسنجی کردیم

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

و تست مکالمه ثابت کرد **بافت (context) کار می‌کند**:

```
You: What is the capital of France? Answer with one word.
A:   Paris
You: And what is it famous for? Answer in one short sentence, no city name.
A:   It is famous for the Eiffel Tower, the Louvre, and its vibrant café culture.
```

پاسخ دوم هیچ نام شهری ندارد — مدل «it» را از تاریخچه‌ای که **ما** دوباره فرستادیم حل کرد. ایجنت بی‌حالت، اپلیکیشن حالت‌دار. ✅

---

## ۶. تمرین

یک دکمهٔ **«Clear conversation»** اضافه کنید: روت ‏`POST /chat/clear`‎ که ‏`$session->remove('chat_history')`‎ می‌کند، بعد صفحه را ریلود کنید.
*تمام‌شده وقتی:* بعد از پاک‌کردن، چت خالی رندر شود و مدل دیگر چیزی از مکالمهٔ قبلی نداند.

> نسخهٔ نهایی در این مخزن یک قدم جلوتر می‌رود — پاسخ JSON + ‏`fetch()`‎، بدون ریلود، به‌همراه چیپ‌های پیشنهاد و دیپ‌لینک‌های ‎`/chat?q=…`‎. آن [گام ۸٫۵](08-demo-polish.md) است. نسخهٔ ریلودی شما یک گذر اول کاملاً خوب است؛ بعدش دوتا را مقایسه کنید.

---

**درس بعدی ←** [04-tools.md](04-tools.md)
