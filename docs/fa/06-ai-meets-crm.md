# گام ۷ — هوش مصنوعی + CRM: ابزارها روی جدول‌های واقعی

> **هدف این درس:** ایجنت دست از حدس زدن بردارد و از دیتابیس واقعی شما به پرسش‌ها جواب بدهد — پایپ‌لاین، شرکت‌ها، مخاطب‌ها، یادداشت‌های فعالیت — به‌همراه اینکه چطور ابزارها را *بدون* مدل دیباگ کنید.

---

## ۱. چه چیزی ساختیم

سه ابزار تازه که دیتابیس ‏`crm`‎ را می‌خوانند:

| ابزار | آرگومان‌ها | می‌خواند |
|---|---|---|
| `pipeline_summary` | — | ‏`deal`‎ (تجمیعی) + معامله‌های باز join‌شده با ‏`company`‎ |
| `find_companies` | `query` | ‏`company`‎ (+ تعداد مخاطب/معامله) |
| `company_profile` | `company` | ‏`company` + `contact` + `deal` + `activity`‎ |

ثبت‌شده در ‏`config/packages/ai.yaml`‎:

```yaml
agent:
    default:
        tools:
            - 'App\Agent\Tool\CurrentTimeTool'      # Step 4 (clock)
            - 'App\Agent\Tool\PipelineTool'         # Step 7 (DB)
            - 'App\Agent\Tool\CompanySearchTool'    # Step 7 (DB)
            - 'App\Agent\Tool\CompanyProfileTool'   # Step 7 (DB)
```

ابزار اسباب‌بازی قدیمی ‏`OrderStatusTool`‎ از فهرست ابزار ایجنت حذف شد — دادهٔ جعلی دیگر جایی در پروژهٔ واقعی ندارد. (فایل کلاس به‌عنوان مثال آموزشی درس ۰۴ نگه داشته شده.)

---

## ۲. ابزار = ریپازیتوری + قالب‌بندی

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

**تقسیم کار** (سفت نگهش دارید):

```
Repository  → knows SQL/DQL, returns entities or arrays
Tool        → orchestrates repositories, formats TEXT for the model
Model       → reads text, decides, speaks
```

مدل هرگز SQL، موجودیت یا اسکیمای دامنهٔ شما را نمی‌بیند — یک بلوک متن کوتاهِ برچسب‌دار می‌بیند. متن ساده با newline در رفت‌وبرگشت بهتر از JSON تو‌در‌تو زنده می‌ماند.

---

## ۳. تصمیم‌های طراحی ارزشمندِ دزدیدن

### الف) نام انسانی حل کنید، نه شناسه
```php
public function __invoke(string $company): string   // ✅ "acme"
public function __invoke(int $companyId): string    // ❌ model has no IDs
```
مدل فقط می‌داند کاربر چه تایپ کرده. ابزار ‏`company`‎ را با ‏`CompanyRepository::search()`‎ به موجودیت نگاشت می‌کند.

### ب) ابهام ← بپرسید، حدس نزنید
```php
if (\count($matches) > 1 && 0 !== strcasecmp($name, $company)) {
    return \sprintf('"%s" matches %d companies (%s). Ask the user which one...',
        $company, count($matches), implode(', ', $others));
}
```
برگرداندن *«از کاربر بپرس»* به‌عنوان نتیجهٔ ابزار باعث می‌شود مدل به‌جای انتخاب خاموشِ ردیف اشتباه شفاف‌سازی کند.

### ج) خطاهای مفید برای مدل
```php
if (!$matches) {
    return \sprintf('No company named "%s" in the CRM. Use find_companies to list candidates.', $company);
}
```
خطا به مدل می‌گوید **بعدش چه کار کند** — این مهندسی پرامپت داخل PHP شماست.

### د) نگهبان ابهام روی جست‌وجو هم
‏`find_companies`‎ *همهٔ* نامزدها را با تعداد برمی‌گرداند، پس مدل می‌تواند قبل از ‏`company_profile`‎ ابهام‌زدایی کند.

---

## ۴. تست ابزارها *بدون* مدل — ‏`ai:tools:test`‎

سخت‌ترین اشتباه دیباگ، سرزنش مدل به‌خاطر ابزار خراب شماست. این فرمان جعبه‌ابزار خود ایجنت را با ‏`ToolCall`‎های دست‌ساز می‌راند:

```bash
docker compose exec app php bin/console ai:tools:test     # normal
docker compose exec app php bin/console ai:tools:test -v   # strict: real exceptions
```

خروجی (خلاصه‌شده؛ تاریخ‌ها از روز seed نویسنده‌اند — مال شما نسبت به seed است، [05 بخش ۶](05-crm-database.md)):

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

### چطور کار می‌کند

```php
$active = $output->isVerbose() ? $this->strictToolbox : $this->toolbox;

$result = $active->execute(new ToolCall(id: 'test-2', name: 'find_companies',
                                        arguments: ['query' => 'acme']));
echo $result->getResult();
```

دو سرویس toolbox وجود دارد:

| سرویس | رفتار |
|---|---|
| ‏`ai.fault_tolerant_toolbox.default`‎ | استثناهای ابزار را می‌گیرد ← رشتهٔ خطا برمی‌گرداند (همان که ایجنت در production استفاده می‌کند) |
| ‏`ai.fault_tolerant_toolbox.default.inner`‎ | دوباره پرتاب می‌کند ← **استثنای واقعی** را می‌بینید (حالت دیباگ) |

چون این شناسه‌ها تولیدشده‌اند، ‏`TestToolsCommand`‎ آن‌ها را صریحاً با ‏`#[Autowire(service: ...)]`‎ پین می‌کند (و ‏`...default.inner`‎ برای حالت strict) — همان الگوی شناسهٔ صریحی که گام ۸ برای ایجنت دومش نیاز دارد. ‏`config/services.yaml`‎ هم aliasهای by-class برای دو تایپ toolbox تعریف می‌کند اما فرمان به آن‌ها تکیه نمی‌کند؛ اتربیوت‌ها را حذف نکنید و انتظار نداشته باشید aliasها برای ایجنت دوم کار کنند.

---

## ۵. باگی که خوردیم: DQL خود SQL نیست

```
[Syntax Error] line 0, col 48: Expected =, <, <=, <>, >, >=, !=, got 'ILIKE'
```

‏`ILIKE`‎ فقط PostgreSQL است. Doctrine، DQL را با گرامر خودش پارس می‌کند و فقط عملگرهای استاندارد را می‌شناسد. رفع — قابل‌حمل، روی هر دیتابیسی کار می‌کند:

```php
// ❌ ->where('c.name ILIKE :q')                       (raw SQL leaked into DQL)
// ✅
->where('LOWER(c.name) LIKE :q')
->orWhere('LOWER(c.industry) LIKE :q')
->setParameter('q', '%'.mb_strtolower($query).'%')     // lowercase the pattern too!
```

قواعد سرانگشتی:
- DQL می‌فهمد: ‏`LIKE`‎، `IN`، `JOIN`، `GROUP BY`، `LOWER()`‎، `COALESCE()`‎.
- SQL فروشنده (‏`ILIKE`‎، ‏`::casts`‎، توابع window) ← یا در DQL شبیه‌سازی کنید یا به اتصال DBAL با SQL خام بیفتید.
- **همیشه هر دو سمت را lowercase کنید** — ‏`LOWER(col) LIKE '%X%'`‎ با `'x'` تطبیق نمی‌یابد.

در ‏`CompanyRepository::search()`‎ و ‏`ContactRepository::search()`‎ رفع شد.

---

## ۶. چک‌لیست اعتبارسنجی

```bash
# 1. tools registered (tag ai.tool)
docker compose exec app php bin/console debug:container --tag=ai.tool

# 2. tools execute against the real DB (no model needed)
docker compose exec app php bin/console ai:tools:test

# 3. full agent loop (needs the Ollama model)
echo "What's stuck in my pipeline?" | docker compose exec -T app php bin/console ai:agent:call default
```

**با ‏`qwen2.5:3b`‎ (Ollama محلی) اعتبارسنجی شد:** ایجنت خودش ‏`pipeline_summary`‎ را صدا زد و با اعداد واقعی جواب داد — *«Factory automation rollout — Proposal — €48,000 — Acme Manufacturing (close …)»* — ردیف‌به‌ردیف منطبق با ‏`SELECT * FROM deal`‎. (تاریخ بستن حالا تاریخ seed شما +۳۰ روز است؛ عبارت و گروه‌بندی € بین اجراها فرق می‌کند.)
پرسش دوم (*«Tell me everything about Acme Manufacturing»*) ‏`find_companies` ← `company_profile` را با همان نتیجهٔ دقیق تمرین داد.

> **ناورداها را اعتبارسنجی کنید، نه نثر لفظی را:** یک مدل محلی کوچک ممکن است عبارت‌بندی کند، گروه‌بندی کند یا گاهی اعداد را متفاوت گرد کند و ممکن است برای انتخاب ابزار درست به تلاش دوباره نیاز داشته باشد. ‏`ai:tools:test`‎ (بخش ۴) چک قطعی است — اگر با دیتابیس منطبق است، ابزارهایتان درست‌اند حتی وقتی یک پاسخ مدل ناشیانه است.

> نکته: ‏`ai:agent:call`‎ بعد از پاسخ اول به پرامپت تعاملی می‌افتد؛ با stdin پایپ‌شده ‏`Aborted`‎ چاپ می‌کند — آن فقط EOF است، خطا نیست.

---

## ۷. تمرین‌ها

1. **اول طراحی کنید، بعد با احتیاط shipping کنید:** یک ابزار ‏`log_activity`‎ اسکچ بزنید که در دیتابیس *می‌نویسد* — اولین ابزار با اثر جانبی. این عمداً قاعدهٔ فقط‌خواندنی گام ۷ را می‌شکند (‏[0.fa.md](../../0.fa.md) بخش ۷)، پس آن را در ایجنت پیش‌فرض وصل نکنید تا طراحی تأییدش را داشته باشد: مثلاً فراخوانی اول با ‏`confirmed: false`‎ (پیش‌فرض) فقط پیش‌نمایش/خلاصه برگرداند و فراخوانی دومِ صریح با ‏`confirmed: true`‎ پس از اعتبارسنجی دوباره درج را انجام دهد.
   *تمام‌شده وقتی:* بتوانید یک فراخوانی پیش‌نمایش نشان دهید که چیزی نمی‌نویسد و یک فراخوانی تأییدشده که دقیقاً یک بار می‌نویسد — بعد ابزار را دوباره از ایجنت حذف کنید. (گام ۸ الگوی production را نشان می‌دهد: ایجنت استخراج + مسیر نوشتن تأییدشده با انسان، اصلاً بدون ابزار نوشتن.)
2. ‏`find_contacts(query)`‎ را با استفادهٔ دوباره از ‏`ContactRepository::search()`‎ اضافه کنید.
   *تمام‌شده وقتی:* اجرای مستقیم به‌سبک ‏`ai:tools:test`‎ برای ‏`"maria"`‎ مقدار Maria Schmidt را با شرکتش برگرداند و یک کوئری ناشناخته پیام مفید «مخاطبی نیست» بدهد.
3. ‏`company_profile`‎ را طوری کنید که ‏`limit`‎ اختیاری برای فعالیت‌ها بپذیرد (پیش‌فرض ۱۰، محدود به حداکثر معقول مثل ۵۰).
   *تمام‌شده وقتی:* ‏`limit: 2`‎ حداکثر ۲ خط فعالیت برگرداند و نبودن limit دقیقاً مثل حالا رفتار کند.

---

**درس بعدی ←** گام ۸: خروجی ساخت‌یافته — بگذارید مدل از متن آزاد یک Deal *بسازد* («Acme wants 50k for a warehouse project, close in March») و آن را به‌صورت شیء PHP تایپ‌دار اعتبارسنجی کنید.
