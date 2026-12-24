# گام ۲ — اولین فراخوانی‌های هوش مصنوعی: پلتفرم در برابر ایجنت

> **هدف این درس:** مدل را از کنسول به حرف آوردن و فهمیدن دو مفهوم هستهٔ Symfony AI — **پلتفرم** و **ایجنت**.

---

## ۱. دو مفهوم (حفظ کنید)

```
PLATFORM  = the connection      →  URL + API key + protocol details
AGENT     = the personality     →  platform + model + system prompt + tools
```

| | پلتفرم | ایجنت |
|---|---|---|
| پرسشی که جواب می‌دهد | *چطور به API برسم؟* | *با چه کسی حرف می‌زنم؟* |
| پیکربندی در | ‏`ai.platform.*`‎ | ‏`ai.agent.*`‎ |
| مثال | ‏`ai.platform.ollama`‎ | ‏`ai.agent.default`‎ |
| می‌تواند بدون دیگری وجود داشته باشد؟ | پلتفرم‌ها به‌تنهایی ✅ | ایجنت همیشه به پلتفرم نیاز دارد ❌ |

**یک پلتفرم می‌تواند پشت چند ایجنت باشد.** همان اتصال Ollama، شخصیت‌های مختلف:

```yaml
ai:
    agent:
        assistant:  { platform: 'ai.platform.ollama', model: 'qwen2.5:3b',
                      prompt: 'You are a helpful assistant.' }
        translator: { platform: 'ai.platform.ollama', model: 'qwen2.5:3b',
                      prompt: 'You translate Persian to English. Reply with the translation only.' }
```

---

## ۲. اولین فرمان: فراخوانی خام پلتفرم

پیش‌نیاز: مدل محلی باید وجود داشته باشد، وگرنه هر فراخوانی هوش مصنوعی در این درس با خطای «مدل پیدا نشد» شکست می‌خورد:

```bash
docker compose up -d --build
docker compose exec ollama ollama pull qwen2.5:3b   # once, ~1.7 GB
```

```bash
docker compose exec app php bin/console ai:platform:invoke \
    ollama "qwen2.5:3b" "Say hello in five words."
```

نتیجه (عبارت دقیق بین اجراها فرق می‌کند — چک کنید یک سلام کوتاه بگیرید، نه دقیقاً همین کلمات):

```
Response: Hello there, my dear friend
```

**چه اتفاقی افتاد:** پیام *مستقیم* به API رفت. بدون پرامپت سیستمی، بدون ابزار، بدون حافظه — فقط متن شما. این فرمان ابزار دیباگ عالی است: اگر ‏`ai:platform:invoke`‎ کار کند ولی ایجنت نه، مشکل در پیکربندی ایجنت است نه اتصال.

> **اختیاری — گونهٔ Sandbase که اول اینجا استفاده شد.** پروژه روی گیت‌وی Sandbase شروع شد، بعد به Ollama سوییچ کرد (پیش‌فرض حالا). روی کد فعلی ‏`generic.sandbase`‎ وجود ندارد تا وقتی: (۱) بلوک پلتفرم در ‏`config/packages/ai.yaml`‎ را از کامنت دربیاورید، (۲) کاتالوگ مدل در ‏`config/services.yaml`‎ را از کامنت دربیاورید و (۳) ‏`SANDBASE_API_KEY=…`‎ را در ‏`.env.local`‎ بگذارید. فقط آن‌وقت ‏`ai:platform:invoke generic.sandbase "deepseek/deepseek-v4.1-flash:free" "…"`‎ کار می‌کند. بخش ۵ توضیح می‌دهد چرا گام (۲) وجود دارد.

---

## ۳. دومین فرمان: فراخوانی ایجنت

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

**این بار چه فرقی داشت:** Symfony AI یک *فهرست پیام* ساخت:

```json
[
  {"role": "system",    "content": "You are a helpful assistant."},
  {"role": "user",      "content": "What is 2+2?"}
]
```

…آن را به مدل فرستاد و پاسخ را نمایش داد. حالت تعاملی نوبت‌ها را به همان فهرست در حافظه اضافه می‌کند (تا وقتی ‏`exit`‎ بنویسید).

> فرمان وقتی ورودی بسته شود (مثلاً پایپ کردن ‏`echo`‎) با ‏`Aborted.`‎ خارج می‌شود — این موردانتظار است، خطا نیست.

---

## ۴. مدل در واقع چطور «جواب» می‌دهد

```
   ┌──────────────┐   messages    ┌──────────┐   tokens   ┌───────────┐
   │ your PHP app │ ────────────► │  Ollama  │ ─────────► │   model   │
   │              │ ◄──────────── │  :11434  │ ◄───────── │ (weights) │
   └──────────────┘   text out    └──────────┘   logits   └───────────┘
```

1. همه‌چیز (پرامپت + تاریخچه + نتایج ابزار) به **متن** تخت می‌شود.
2. مدل **توکن بعدی** را پیش‌بینی می‌کند، بعد بعدی، … (خودبازگشتی).
3. نمونه‌برداری تا توکن پایان یا یک حد ادامه دارد.
4. **مدل حافظه ندارد** — فقط فهرست پیامی را می‌بیند که می‌فرستید. هر قابلیت «به‌یادآوردن» کد شماست که تاریخچه را دوباره می‌فرستد.

---

## ۵. چرا پلتفرم جنریک به کاتالوگ مدل نیاز داشت

**پلتفرم Ollama** بلد است فهرست مدل‌های Ollama را بپرسد (‏`/api/tags`‎) — بدون پیکربندی.

**پلتفرم جنریک** (هر اندپوینت سازگار با OpenAI) *نمی‌تواند* مدل‌ها را کشف کند، پس باید در ‏`config/services.yaml`‎ اعلامشان کنید:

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

**قابلیت‌ها مهم‌اند:** اگر ‏`TOOL_CALLING`‎ اعلام نشده باشد، ایجنت بی‌صدا ابزارهایش را نادیده می‌گیرد. اگر ‏`OUTPUT_STREAMING`‎ نباشد، اندپوینت‌های استریمینگ اجرا نمی‌شوند.

### دام ‏`base_url`‎

بریج جنریک مسیر OpenAI را خودش اضافه می‌کند:

```
base_url  = https://api.sandbase.ai     ✅  (no /v1!)
bridge    = base_url + /v1/chat/completions
```

نوشتن ‏`https://api.sandbase.ai/v1`‎ می‌شود ‏`.../v1/v1/chat/completions`‎ ← 404.

---

## ۶. فایل‌های کلیدی این درس

| فایل | نقش |
|---|---|
| ‏`config/packages/ai.yaml`‎ | پلتفرم‌ها + ایجنت‌ها |
| ‏`config/services.yaml`‎ | کاتالوگ مدل (پلتفرم جنریک) |
| ‏`.env`‎ / ‏`.env.local`‎ | کلیدها و اندپوینت‌ها |

---

## ۷. تمرین‌ها

1. یک ایجنت دوم به نام ‏`translator`‎ در ‏`ai.yaml`‎ با پرامپت فارسی←انگلیسی اضافه کنید، بعد صدایش بزنید: ‏`ai:agent:call translator`‎.
   *تمام‌شده وقتی:* جملهٔ فارسی فقط به‌صورت انگلیسی برگردد (بدون شرح اضافه) — اگر چت کند، پرامپت به «فقط ترجمه» نیاز دارد.
2. نام مدل را عمداً خراب کنید و خطا را بخوانید — بعد درستش کنید.
   *تمام‌شده وقتی:* از روی متن خطا بتوانید توضیح دهید شکست سمت پلتفرم (اتصال/مدل) بوده یا سمت ایجنت (پیکربندی).
3. ‏`ai:platform:invoke ollama qwen2.5:3b "hi"`‎ را اجرا کنید (وقتی Ollama مدل دارد).
   *تمام‌شده وقتی:* هر پاسخ کوتاهی بگیرید — عبارت دقیق مهم نیست.

---

**درس بعدی ←** [03-web-chat-ajax.md](03-web-chat-ajax.md)
