# گام ۴ — ابزارها: آموزش ایجنت برای *انجام دادن* کارها

> **هدف این درس:** دسترسی مدل به توانایی‌های واقعی — ساعت فعلی، دادهٔ اپلیکیشن شما — با استفاده از ‏`#[AsTool]`‎.

---

## ۱. چرا ابزارها وجود دارند

یک مدل فقط این‌ها را می‌داند:
- **دادهٔ آموزشی‌اش** (در یک تاریخ گذشته منجمد شده)، و
- **پیام‌هایی که می‌فرستید**.

نمی‌تواند بداند *الان* ساعت چند است، نه چیزی در دیتابیس *شما*. **ابزارها** این شکاف را پر می‌کنند: کد شما یک متد PHP عرضه می‌کند، مدل تصمیم می‌گیرد کی صدایش بزند، Symfony AI آن را اجرا می‌کند و نتیجه را برمی‌گرداند.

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

> **بینش کلیدی:** مدل هرگز چیزی را خودش اجرا نمی‌کند. فقط *انتخاب* می‌کند کدام متد صدا زده شود و آرگومان‌ها را *برمی‌گزیند*. کد شما کار را می‌کند؛ مدل تصمیم می‌گیرد. به همین دلیل طراحی ابزار — نام‌ها و توضیح‌های روشن — از کد داخلش مهم‌تر است.

---

## ۲. نوشتن یک ابزار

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

### هر بخش چه چیزی می‌شود

| بخش | تبدیل می‌شود به |
|---|---|
| ‏`#[AsTool(name: ...)]`‎ | نام ابزار در منوی JSON |
| ‏`#[AsTool(description: ...)]`‎ | **تنها سرنخ مدل** دربارهٔ اینکه کی از آن استفاده کند |
| ‏`__invoke(string $timezone)`‎ | پارامتر JSON Schema ‏`{timezone: {type: "string"}}`‎ |
| مقدار پیش‌فرض ‏`= 'UTC'`‎ | پارامتر اختیاری (مدل می‌تواند حذفش کند) |
| ‏`return` رشته‌ای | پیام «نتیجهٔ ابزار» فرستاده‌شده به مدل |

### توضیح، مهندسی پرامپت است

بد: ‏`"Returns the time."`‎ — مدل نمی‌داند *کی* از آن استفاده کند.
خوب: *«Use it whenever the user asks what time or date it is now.»* — یک جملهٔ ماشهٔ صریح. توضیح در **هر** فراخوانی خوانده می‌شود، پس بخشی از بودجهٔ پرامپت شماست.

---

## ۳. ابزاری که *دادهٔ شما* را می‌خواند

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

درس‌های این‌جا:
- **خطاهای مفید برگردانید** — «No order found. Known orders: …» مدل را راهنمایی می‌کند خودش را اصلاح کند به‌جای توهم (hallucination).
- **JSON برگردانید** — دادهٔ ساخت‌یافته در رفت‌وبرگشت بهتر از نثر زنده می‌ماند.
- این آرایهٔ جعلی وقتی جدول‌های CRM وجود داشته باشند **با کوئری‌های واقعی Doctrine جایگزین می‌شود** ( [05-crm-database.md](05-crm-database.md) را ببینید).

---

## ۴. ثبت ابزارها روی ایجنت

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

**فرایند دومرحله‌ای:** (۱) کلاس چون ‏`#[AsTool]‎` در ‏`AiBundle`‎ برای autoconfiguration ثبت شده autoconfigure می‌شود (یک تگ اضافه می‌شود)، و (۲) پیکربندی ایجنت *انتخاب می‌کند* کدام ابزارهای تگ‌خورده به آن تعلق دارند. یک کلاس ابزار می‌تواند وجود داشته باشد بدون اینکه به هیچ ایجنتی وصل باشد.

> دام: اگر مدل/پلتفرم شما قابلیت ‏`TOOL_CALLING`‎ را اعلام نکرده باشد، این ابزارها بی‌صدا نادیده گرفته می‌شوند (کاتالوگ مدل در گام ۲ را ببینید).

---

## ۵. اثبات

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

هر دو پاسخ نیازمند ابزار بودند: ساعت واقعی (از دادهٔ آموزشی ناممکن) و دادهٔ سفارش که فقط در کد PHP ما وجود دارد. ✅

> عبارت دقیق و قالب تاریخ بین مدل‌ها و ماشین‌ها فرق می‌کند — *ناورداها* را اعتبارسنجی کنید (زمان تقریباً الان در تهران، سفارش ۱۰۰۲ در حال پردازش + دو قلم)، نه متن لفظی بالا.

---

## ۶. آناتومی یک نوبت ایجنت (با ابزار)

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

کل این آرایه در **هر** رفت‌وبرگشت مدل دوباره ساخته و ارسال می‌شود. توجه: فراخوانی ابزار *پیام* است، نه اجرای کد — پروتکل متن خالص است.

---

## ۷. تمرین‌ها

1. یک ابزار ‏`weather`‎ اضافه کنید که برای یک شهر پیش‌بینی جعلی برمی‌گرداند.
   *تمام‌شده وقتی:* «What's the weather in Berlin?» ابزار را ماشه کند و پاسخ پیش‌بینی جعلی شما را داشته باشد (نه یک پیش‌بینی واقعی ساختگی).
2. به یک ابزار **دو پارامتر بدهید، یکی اختیاری با مقدار پیش‌فرض** (مثلاً ‏`forecast(city: string, days: int = 3)`‎)، با توضیحی که عبارت‌های ماشهٔ صریح نام می‌برد، مثل بخش ۲.
   *تمام‌شده وقتی:* پرسیدن با و بدون تعداد روز هر دو کار کنند.
   (پارامترهای DTO غنی با ‏`#[Schema]`‎ در گام ۸ می‌آیند — خروجی ساخت‌یافته سازوکاری متفاوت از آرگومان‌های ابزار است، پس این‌جا هنوز لازم نیست.)
3. یک ابزار را از ‏`ai.yaml`‎ حذف کنید و ببینید مدل سعی می‌کند از حافظه جواب بدهد (ساعت را حدس می‌زند — یک دموی توهم خوب).
   *تمام‌شده وقتی:* بتوانید به یک «الانِ» غلط در پاسخ اشاره کنید و توضیح دهید چرا هیچ دادهٔ آموزشی نمی‌توانسته آن را داشته باشد.

---

**درس بعدی ←** [05-crm-database.md](05-crm-database.md)
