# گام ۸ — خروجی ساخت‌یافته: متن آزاد ← ‏`DealDraft`‎ معتبرشده ← ردیف واقعی

> **هدف این درس:** هوش مصنوعی دست از *خواندن* بردارد و شروع به *نوشتن* کند. نمایندهٔ فروش یک جمله تایپ می‌کند؛ مدل محلی یک **شیء PHP تایپ‌دار و معتبرشده** استخراج می‌کند؛ انسان تأیید می‌کند (فیلدهای قابل‌ویرایش)؛ فقط آن‌وقت Doctrine یک ردیف واقعی ‏`deal`‎ ‏`INSERT`‎ می‌کند.

> **پیش‌نیازها (این بزرگ‌ترین درس است — در دو نشست بردارید):** بخش الف (۱–۳: قرارداد ‏`DealDraft`‎ + پیش‌نویس از CLI) و بخش ب (۴–۵: اندپوینت تأیید، مسیر نوشتن، رابط) را می‌توان در روزهای جدا انجام داد. باید با autowiring سرویس‌های Symfony / ‏`#[Autowire(service: …)]`‎ راحت باشید (گام ۷ لمسش کرد) و دست‌کم اتربیوت‌های validator (‏`#[Assert\…]`‎) را گذرا دیده باشید — بخش ۲ هر دو را *همان‌طور که این‌جا استفاده می‌شوند* معرفی می‌کند، اما نه از صفر. اگر گات‌چاهای بخش ۶ غافلگیرتان می‌کنند، طبیعی است: آن‌ها همان درس‌اند.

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

## ۱. چه چیزی ساختیم

| فایل | نقش |
|---|---|
| ‏`src/Ai/DealDraft.php`‎ | **قرارداد.** یک DTO با محدودیت‌های ‏`#[Assert\*]`‎ + توضیح‌های ‏`#[Schema]`‎ + ‏`toArray()`‎ برای قالب‌های Doctrine |
| ‏`src/Ai/DealDrafter.php`‎ | ایجنت اختصاصی ‏`deal_drafter`‎ را با ‏`['response_format' => DealDraft::class]`‎ صدا می‌زند |
| ‏`src/Command/DraftDealCommand.php`‎ | ‏`crm:deal:draft "<note>"`‎ — تست پیش‌نویس از ترمینال، **بدون نوشتن در DB** |
| ‏`src/Crm/DealIntake.php`‎ | تنها مسیر نوشتن: حل شرکت (بدون حساسیت حروف)، ساخت ‏`Deal`‎، ‏`persist()` + `flush()`‎ |
| ‏`src/Controller/DealIntakeController.php`‎ | ‏`POST /crm/deal/draft`‎ (JSON) و ‏`POST /crm/deal/confirm`‎ (JSON) |
| ‏`src/Repository/CompanyRepository.php`‎ | اضافه‌شدهٔ ‏`findOneByName()`‎ — تطبیق دقیق بدون حساسیت حروف |
| ‏`templates/crm/dashboard.html.twig`‎ | کارت «Add a deal from a note» + ‏`fetch()`‎ ‏JS (پیش‌نویس ← ویرایش ← تأیید، بدون ریلود جدول‌ها به‌روز می‌شوند) |
| ‏`config/packages/ai.yaml`‎ | ایجنت دوم ‏`deal_drafter`‎ (بدون ابزار، پرامپت متمرکز) |
| ‏`config/packages/validator.yaml`‎ | نصب ‏`symfony/validator`‎ (رسیپ) |

تغییر ‏`composer.json`‎:

```bash
composer require "symfony/validator:7.4.*"
```

---

## ۲. قرارداد: ‏`DealDraft`‎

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
}
```

سه چیز کار سنگین را می‌کنند:

1. **خود کلاس پرامپت است.** ‏`JsonSchema\Factory`‎ در Symfony AI پراپرتی‌ها را رفلکت می‌کند و هرکدام را به یک پراپرتی JSON Schema تبدیل می‌کند. رشته‌های ‏`#[Schema]`‎ می‌شوند ‏`description`‎ اسکیما که مدل می‌خواند — آن‌ها را به‌صورت **دستور** بنویسید، نه مستندات (‏`"50k" means 50000`‎، ‏`prefer an exact known CRM company name`‎).
2. **محدودیت‌ها دوبرابر به‌صورت قواعد اسکیما کار می‌کنند.** اسکیمای تولیدشده شامل ‏`minLength: 3`‎، ‏`maxLength: 140`‎، ‏`minimum: 0`‎ و ‏`enum`‎ مراحل است — و همان اتربیوت‌ها بعد از رسیدن پاسخ دوباره توسط Symfony Validator چک می‌شوند.
3. **بدون رشته‌های nullable.** ‏`?string`‎ می‌شود اجتماع ‏`["string", "null"]`‎ در JSON-Schema که مدل‌های محلی کوچک بد مدیریت می‌کنند. برای «گمشده» از ‏`string`‎ با ‏`''`‎ استفاده کنید و در اعتبارسنجی بپذیریدش/اجبارش کنید.

اسکیمای تولیدشده (خط‌های اول — خودتان با ‏`(new \Symfony\AI\Platform\StructuredOutput\ResponseFormatFactory())->create(DealDraft::class)`‎Inspect کنید):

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

## ۳. ایجنت چطور از آن استفاده می‌کند

ایجنت تازه در ‏`config/packages/ai.yaml`‎:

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
            - closeDate: YYYY-MM-DD if a date/period is mentioned, "" otherwise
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

زیر کاپوت چه می‌شود:

- ‏`response_format => DealDraft::class`‎، ‏`StructuredOutput\PlatformSubscriber`‎ در Symfony AI را ماشه می‌کند:
  - **قبل** از فراخوانی، اسکیما به‌عنوان پارامتر ‏`format`‎ به Ollama فرستاده می‌شود ← خروجی مدل محدود به آن شکل JSON می‌شود؛
  - **بعد** از فراخوانی، ‏`StructuredOutput\Serializer`‎ JSON را به ‏`DealDraft`‎ دیسریالایز می‌کند؛
  - ‏`StructuredOutput\Validator\ValidatorSubscriber`‎ محدودیت‌های ‏`#[Assert\*]`‎ را اجرا می‌کند ← نقض‌ها ‏`Symfony\AI\Platform\Exception\ValidationException`‎ پرتاب می‌کنند.
- ‏`getContent()`‎ مقدار ‏`DealDraft`‎ برمی‌گرداند (نه رشته). تحلیل استاتیک تایپ را می‌داند؛ در کد ما هیچ ‏`json_decode`‎ای نیست.

### چرا ایجنت جدا به‌جای استفادهٔ دوباره از ‏`default`‎؟

1. **استخراج پرامپت متمرکز می‌خواهد** بدون تاریخچهٔ چت یا دستورهای ابزار CRM.
2. ‏`format`‎ ‏JSON-schema در Ollama با tool calling ترکیب نمی‌شود — از مدل خواسته می‌شود JSON منطبق با اسکیما ساطع کند، نه اینکه تصمیم بگیرد تابع صدا بزند. ایجنت بدون ابزار از آن درگیری کاملاً اجتناب می‌کند.

### چرا «فقط JSON را خودت پارس کن» نه؟

| DIY: ‏`"Reply in JSON"` + `json_decode`‎ | ‏`response_format => DealDraft::class`‎ |
|---|---|
| مدل ممکن است خروجی را در فنس‌های ‏```json‎ بپیچد | هرگز — محدود به اسکیما |
| کلیدهای گمشده/غلط املایی (‏`close_date` در برابر `closeDate`‎) | اسکیما نام فیلدها را اجبار می‌کند؛ دیسریالایزر نگاشت می‌کند |
| ‏`stage`‎ می‌تواند هرچیزی باشد (‏`"thinking"`‎) | ‏`enum`‎ در اسکیما + ‏`Assert\Choice`‎ |
| منطق اعتبارسنجی را دستی می‌نویسید | اتربیوت‌ها + Validator خودکار اجرا می‌شوند |
| یک ‏`array`‎ می‌گیرید | یک شیء تایپ‌دار ‏`DealDraft`‎ می‌گیرید |

فرمان CLI نتیجه را بدون دست زدن به دیتابیس نشان می‌دهد:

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

## ۴. هرگز به مدل اعتماد نکنید — نه به فرانت‌اند هم

پیش‌نویس فقط یک **پیشنهاد** است. حتی بعد از اینکه پاسخ مدل از اعتبارسنجی DTO گذشت، انسان باید آن را ببیند قبل از اینکه رکورد کسب‌وکاری شود. و وقتی آن انسان فیلدها را ویرایش و ارسال می‌کند، سرور باید **دوباره** اعتبارسنجی کند — فیلدهای فرم را هم مثل خروجی مدل می‌شود دست‌کاری کرد.

### دو اندپوینت

```php
// POST /crm/deal/draft  { note }  → validated draft as JSON. NOTHING saved.
// POST /crm/deal/confirm { fields } → validate DealDraft → INSERT deal.
```

هر دو **همان قرارداد** را به اشتراک می‌گذارند (‏`DealDraft` + `#[Assert\*]`‎):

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

مثال شکست اعتبارسنجی (payload بد فرستاده‌شده مستقیم به اندپوینت تأیید):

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

### مسیر نوشتن: ‏`App\Crm\DealIntake`‎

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

‏`resolveCompany()`‎:

```php
$company = $this->companies->findOneByName($name);   // LOWER(c.name) = :name
if (null !== $company) return $company;              // reuse existing row
$company = (new Company())->setName($name);          // unknown → minimal row
$this->em->persist($company);
```

دو قاعدهٔ ارزشمند به‌یادسپردن:

- **نگاشت پول:** ‏`DealDraft::$value`‎ برای مدل ‏`float`‎ است، اما Doctrine ‏`NUMERIC(10,2)`‎ رشته انتظار دارد. ‏`toArray()`‎، ‏`number_format($this->value, 2, '.', '')`‎ را صدا می‌زند ← ‏`"50000.00"`‎.
- **استفادهٔ دوباره از شرکت بدون حساسیت حروف است:** تأیید با ‏`"acme manufacturing"`‎ به **Acme Manufacturing** موجود وصل می‌شود (شرکت ۱) — بدون مشتری تکراری. فقط نام کاملاً ناشناخته ردیف شرکت تازه می‌سازد.

---

## ۵. رابط کاربری: انسان در حلقه با AJAX

‏`/crm`‎ حالا یک کارت **«Add a deal from a note»** دارد:

```
[ Free-text sales note ................................................. ]
[ Draft with AI ]   Drafting with the local model… (CPU: up to ~1 min)

  ┌ Title [Warehouse Automation] ─────┐ ┌ Company [Acme Manufacturing] ──┐
  │ Value (EUR) [50000]               │ │ Stage [lead ▾]                 │
  │ Expected close date [2026-03-31]  │ │                                │
  └───────────────────────────────────┘ └────────────────────────────────┘
  [ Confirm & save deal ] [ Discard ]
```

- **فیلدهای پیش‌نویس قابل‌ویرایش‌اند** — خوانش مدل از «close end of next month» ممکن است خالی یا غلط باشد؛ نماینده می‌تواند قبل از ذخیره هرچیزی را پر/عوض کند.
- هنگام تأیید، JS ‏`/crm/deal/confirm`‎ را ‏`fetch()`‎ می‌کند؛ در موفقیت **صفحه را بدون ریلود به‌روز می‌کند**:
  - ردیف تازه را به **Latest deals** پیش‌وند می‌کند (ساخت نودهای DOM با ‏`textContent`‎، هرگز ‏`innerHTML`‎ — امن در برابر XSS)؛
  - تعداد و مجموعِ آن مرحله در جدول **Sales pipeline** را می‌جنباند (با اتربیوت‌های ‏`data-count`‎ / ‏`data-total`‎).
- در ‏`422`‎، نقض‌ها به‌صورت فهرست زیر فرم رندر می‌شوند.
- ‏`Discard`‎ پیش‌نویس را پنهان می‌کند — هرگز چیزی به دیتابیس ارسال نشده بود.

---

## ۶. گات‌چاهایی که خوردیم (درس‌های واقعی)

### الف) باندل ‏`AgentInterface`‎ را فقط با یک ایجنت auto-alias می‌کند
با دو ایجنت پیکربندی‌شده، ‏`private readonly AgentInterface $agent`‎ در ‏`ChatController`‎ **مبهم** است و کامپایل کانتینر فیل می‌شود. رفع: سرویس را صریح نام ببرید.

```php
// ChatController — the conversational agent with tools:
#[Autowire(service: 'ai.agent.default')]
private readonly AgentInterface $agent,

// DealDrafter — the extraction agent:
#[Autowire(service: 'ai.agent.deal_drafter')]
private readonly AgentInterface $drafter,
```

### ب) ‏`format`‎ اسکیمای Ollama ≠ ابزارها
‏`deal_drafter`‎ عمداً **هیچ** ‏`tools:`‎ای ندارد. «استخراج» (JSON محدود به اسکیما، بدون ابزار) را از «مکالمه» (ابزارها، متن آزاد) جدا نگه دارید.

### ج) ‏`Assert\Date`‎ + رشتهٔ خالی
‏`closeDate = ''`‎ معتبر است: بیشتر validatorهای Symfony (از جمله ‏`Date`‎) ‏`null`‎ و ‏`''`‎ را رد می‌کنند. ‏`Regex`‎ اضافه رشتهٔ خالی را اجازه می‌دهد و وقتی هست ‏`YYYY-MM-DD`‎ می‌خواهد.

### د) مدل کوچک = محافظه‌کار، نه غیب‌گو — و سیاست تاریخ واحد
پرسیدیم *"Globex needs 18k for a logistics dashboard, close end of next month"*، ‏`qwen2.5:3b`‎ برگرداند:
‏`title: Logistics Dashboard, company: Globex Logistics, value: 18000, stage: lead, closeDate: ""`‎.

**سیاست واحد تاریخ (هر سه جا توافق دارند):** اگر یادداشت تاریخ یا بازه‌ای ذکر کند — شامل مبهم‌هایی مثل «March» یا «end of next month» — آن را نسبت به «Today» تزریق‌شده حل کنید (ماه/بازهٔ مبهم ← آخرین روز نزدیک‌ترین وقوع آینده‌اش، طبق توضیح ‏`#[Schema]`‎ روی ‏`closeDate`‎ در ‏`DealDraft.php:63`‎ و پرامپت ایجنت)؛ ‏`""`‎ را فقط وقتی استفاده کنید که **هیچ** تاریخ/بازه‌ای اصلاً ذکر نشده باشد. پس پاسخ Globex بالا یعنی مدل حل بازه را از دست داده (ضعف ۳B، نه رفتار مطلوب) — دقیقاً به‌همین دلیل پیش‌نویس قابل‌ویرایش است و تمرین ۱ یک هلپر قطعی می‌خواهد. هرگز ‏`""`‎ را برای بازهٔ ذکرشده «درست بر اساس سیاست» ارائه نکنید. همچنین: مدل از ساعت یا DB چیزی نمی‌داند — تاریخ امروز و فهرست شرکت‌های شناخته‌شده را در هر فراخوانی به پرامپت تزریق می‌کنیم.

### ه) دادهٔ تست را با دقت پاک کنید
هنگام اعتبارسنجی، معلوم شد «Globex Logistics» یک **شرکت seed‌شدهٔ موجود** است (شناسهٔ ۲). حذف «شرکت تست با نام» یک ردیف seed و مخاطب/معامله/فعالیت‌های cascade‌شده‌اش را حذف کرد. اپ خوب بود — پاک‌سازی نبود. برای تست، ردیف ساخته‌شده با شناسه (یا نام یکتای واضح مثل ‏`Zeta Robotics`‎) را هدف بگیرید، و با این‌ها ریست کنید:

```bash
# with the shipped `db` service:
docker compose exec db psql -U crm -d crm \
  -c "TRUNCATE activity, deal, contact, company RESTART IDENTITY CASCADE;"
docker compose exec app php bin/console crm:seed
# (on the author's original shared container it was:
#  docker exec cleaningservice-db-1 psql -U cleaningservice -d crm …)
```

### و) Composer داخل کانتینر به zip/unzip/git نیاز دارد
‏`composer require`‎ اصلاً داخل کانتینر فیل شد («zip extension and unzip/7z missing»)؛ از میزبان کار کرد (همان ‏`composer.lock`‎). Dockerfile حالا ‏`zip`‎، ‏`unzip`‎ و ‏`git`‎ نصب می‌کند، پس ‏`docker compose exec app composer require …`‎ داخل کانتینر کار می‌کند — اگر هنوز خطا را می‌بینید با ‏`docker compose up -d --build`‎ بازسازی کنید (و ولوم ‏`vendor`‎ را با ‏`docker compose exec app composer install`‎ تازه کنید).

### ز) اینپوت‌های ‏`required`‎ پنهان دکمهٔ submit را بلاک می‌کنند
فرم «Add a deal from a note» ابتدا فیلدهای قابل‌ویرایش پیش‌نویس را پنهان می‌کند. چون اینپوت‌های پنهان ‏`title`/`company`/`value`‎ دارای ‏`required`‎ بودند، اعتبارسنجی بومی مرورگر از شلیک ‏`submit`‎ امتناع کرد («An invalid form control … is not focusable») — پس **دکمه هیچ کاری نمی‌کرد**. با تست کلیک مرورگر واقعی گرفته شد، نه ‏`curl`‎. رفع: ‏`<form id="draft-form" novalidate>`‎ — سرور پیش‌نویس را اعتبارسنجی می‌کند (محدودیت‌های ‏`[assert]`‎) و JS پیام‌ها را نشان می‌دهد.

### ح) هنوز بدون توکن CSRF روی اندپوینت‌های JSON
همان احتیاط آزمایشگاه محلیِ اندپوینت چت: هیچ‌کس احراز هویت نشده و اپ به localhost بسته است. قبل از اینکه هرگز روبه‌روی شبکهٔ واقعی قرار گیرد CSRF اضافه کنید (مثلاً ‏`SameOriginCsrfTokenManager`‎ در Symfony برای JSON).

---

## ۷. چک‌لیست اعتبارسنجی

> **ناورداها را چک کنید، نه لفظ‌ها را.** عبارت مدل، تاریخ‌های حل‌شده (نسبت به *امروز*، تزریق‌شده در هر فراخوانی) و شناسه‌های auto-increment به اینکه دیتابیس‌تان چه زمانی/چه چیزی دارد بستگی دارد. پاس یعنی: پیش‌نویس یک ‏`DealDraft`‎ تایپ‌دار معتبر با شرکت/ارزش/مرحلهٔ درست است، تأیید دقیقاً یک معامله متصل به شرکت منطبق می‌سازد و ورودی نامعتبر 422 با نقض‌های فیلدی می‌دهد. در Windows از ‏`curl.exe`‎ استفاده کنید.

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

**نتایج واقعی هنگام توسعه:**

- فراخوانی سرد مدل: ~50 ثانیه؛ گرم: **3.3 ثانیه** (‏`qwen2.5:3b`‎، فقط CPU در Docker).
- ‏`crm:deal:draft`‎ تولید کرد ‏`Warehouse Automation / Acme Manufacturing / 50000.00 / lead / 2026-03-31`‎ (آن تاریخ نزدیک‌ترین March آینده در روز اجرای نویسنده بود — مال شما نسبت به *امروزتان* حل می‌شود، طبق بخش ۶د).
- ‏`draft`‎ ‏HTTP تولید کرد ‏`Logistics Dashboard / Globex Logistics / 18000 / lead / ""`‎ (مدل «end of next month» را از دست داد — بخش ۶د را ببینید).
- تأیید ۱ (ورودی ‏`acme manufacturing`‎): ‏`HTTP 201`‎، معاملهٔ ۶ متصل به **شرکت ۱ Acme Manufacturing** — تعداد شرکت‌ها ۴ ماند.
- تأیید ۲ (شرکت تازهٔ ‏`Zeta Robotics`‎): ‏`HTTP 201`‎، شرکت ۵ ساخته شد، معاملهٔ ۶ با ارزش ‏`24000.00`‎، مرحلهٔ ‏`qualified`‎، تاریخ ‏`2027-02-15`‎ درج شد.
- پاک‌سازی + seed دوباره **۴ شرکت / ۵ مخاطب / ۵ معامله / ۶ فعالیت** را برگرداند.
- رگرسیون: ‎`/`‎، ‎`/chat`‎، ‎`/crm`‎، ‎`/crm/company/1`‎، ‎`/crm/contact/1`‎ همهٔ **200**؛ ‏`ai:tools:test`‎ هنوز ۴ ابزار نشان می‌دهد؛ ایجنت چت (‏`ai.agent.default`‎ صریح با ‏`@Autowire`‎) هنوز از دیتابیس جواب می‌دهد («Factory automation rollout — €48,000.00 — proposal — Acme Manufacturing»).

---

## ۸. تمرین‌ها

1. **پر کردن «close end of next month»**: به ‏`deal_drafter`‎ یک هلپر قطعی کوچک در پرامپت بدهید (امروز + اولین/آخرین روز ماه بعد) و ببینید آیا مدل کوچک از آن استفاده می‌کند.
   *تمام‌شده وقتی:* یادداشت Globex بخش ۶د با تاریخ درستِ آخرین‌روز-ماه‌بعد (محاسبه‌شده از تاریخ اجرای شما) پیش‌نویس شود و یادداشتی بدون تاریخ همچنان ‏`closeDate: ""`‎ پیش‌نویس شود.
2. **استخراج مخاطب هم**: یک فیلد اختیاری ‏`contact`‎ به ‏`DealDraft`‎ اضافه کنید، در ‏`DealIntake`‎ در برابر مخاطب‌های آن شرکت تطبیق دهید و وقتی یافت شد ‏`$deal->setContact()`‎ کنید.
   *تمام‌شده وقتی:* یادداشتی که Maria Schmidt را نام می‌برد معامله‌ای بسازد که مخاطبش Maria باشد و نام مخاطب ناشناخته معامله را بدون مخاطب بسازد (نه کرش، نه شخص ساختگی).
3. **نگهبان تکراری**: در ‏`DealIntake::save()`‎، معاملهٔ با همان ‏`title` + `company`‎ را رد کنید (یا همان موجود را برگردانید)؛ به‌صورت 409 سطح دهید.
   *تمام‌شده وقتی:* تأیید دوبارهٔ همان یادداشت دقیقاً یک ردیف معاملهٔ تازه بگذارد و پاسخ دوم payload مستند 409 باشد.
4. **جایگزینِ ابزاری**: یک ابزار ‏`create_deal`‎ بنویسید و بگذارید ایجنت *پیش‌فرض* چت صدایش بزند. مقایسه کنید: کی ابزار (چندنوبته، مکالمه‌ای) بهتر از ‏`response_format`‎ (استخراج تک‌شلیک) است؟
   *تمام‌شده وقتی:* مقایسه‌ای کوتاه نوشته (در یادداشت‌ها/PRتان) داشته باشید که یک مورد هر طرف را نام ببرد، مبتنی بر مشاهداتتان. هر ابزار نوشتن را پشت الگوی تأیید بخش ۴ نگه دارید — چت به‌تنهایی هرگز نباید بی‌صدا درج کند.
5. **CSRF**: به اندپوینت تأیید توکن اضافه کنید و اعتبارسنجی کنید ‏`fetch()`‎ بین‌سایتی رد می‌شود.
   *تمام‌شده وقتی:* درخواست بدون توکن/با توکن غلط 403 بگیرد، جریان واقعی رابط همچنان با موفقیت تأیید کند و بتوانید به چک توکن در کنترلر اشاره کنید.

---

**درس بعدی ←** [09-memory.md](09-memory.md): **حافظه** — تاریخچهٔ چت ما فعلاً برای همیشه در سشن PHP رشد می‌کند. مکالمه‌ها را در Doctrine ماندگار کنید (‏(`Conversation` / `ConversationMessage`)) و فقط نوبت‌های اخیر را در پرامپت بار کنید.
