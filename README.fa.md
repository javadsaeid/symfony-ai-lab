# آزمایشگاه هوش مصنوعی سیمفونی 🤖

یک پروژهٔ ساده و گام‌به‌گام برای **یادگیری مهندسی هوش مصنوعی** با
[Symfony](https://symfony.com) و [Symfony AI](https://symfony.com/doc/current/ai/index.html).

همه‌چیز داخل Docker اجرا می‌شود (استثناهای معدودِ سمت میزبان در ادامه مشخص شده‌اند).

> **از اینجا شروع کنید:** [0.fa.md](0.fa.md) منطق کسب‌وکار و دامنه را به زبان ساده توضیح می‌دهد. فایل‌های شماره‌دار داخل `docs/fa/` درس‌های فنی هستند.

**زبان‌ها:** [English](README.md) · فارسی (همین فایل) · [مرور دامنه (0.md)](0.md) · [نسخهٔ فارسیِ 0](0.fa.md)

## چطور از این آموزش استفاده کنم؟

این مخزن **پروژهٔ نهایی** است. درس‌های داخل `docs/fa/` کد نهایی را گام‌به‌گام توضیح می‌دهند — آن‌ها را کنار فایل‌هایی که درباره‌شان صحبت می‌کنند بخوانید (کد واقعی را نقل می‌کنند). اگر می‌خواهید هر مرحله را خودتان از صفر بسازید، فرمان‌های «ساخت‌همراه» (build-along) هر لایه در [docs/fa/build-along.md](docs/fa/build-along.md) جمع شده‌اند؛ بیشتر مراحل تمرین‌های «خودت امتحان کن» هم دارند.

> **نکتهٔ شماره‌گذاری:** به‌ازای هر درس یک فایل سند هست، اما گام ۶ (رابط کاربری CRM) داخل `docs/05` همراه گام ۵ آمده، `docs/06` همان گام ۷ است و `docs/07` همان گام ۸. یک درس کوتاه «تزئین دمو» (`docs/08`) صفحهٔ خانه، چیپ‌های پیشنهاد، دیپ‌لینک‌ها و دکمهٔ New chat را پوشش می‌دهد. گام‌های ۹ و ۱۰ به‌ترتیب `docs/09` و `docs/10` هستند.

## اسکرین‌شات‌ها

**پرسیدن از ایجنت دربارهٔ پایپ‌لاین (واقعی)** — با یک کلیک، پاسخی مبتنی بر ابزارها:

![دموی چت: پرسیدن «What's stuck in my pipeline?»](docs/screenshots/chat-demo.gif)

**خانه** — آمار زنده از PostgreSQL، نه اعداد ثابت:

![صفحهٔ خانه با آمار زندهٔ CRM](docs/screenshots/home.png)

**داشبورد CRM** — پایپ‌لاین به‌تفکیک مرحله (با نوار سهم)، آخرین معامله‌ها، ورودی معامله با هوش مصنوعی:

![داشبورد CRM با نوارهای پایپ‌لاین و ورودی معامله](docs/screenshots/dashboard.png)

**صفحهٔ شرکت** — معامله‌ها با ویرایش سریع مرحله + لاگ مراحل، تایم‌لاین فعالیت:

![صفحهٔ شرکت Acme Manufacturing](docs/screenshots/company.png)

**چت** — برچسب فرستنده، مهر زمانی، مکالمهٔ ماندگار:

![چت با ایجنت](docs/screenshots/chat.png)

## پیش‌نیازها

- **Docker** با Compose نسخهٔ ۲ (Docker Desktop روی macOS/Windows یا Docker Engine روی Linux) و Git.
- پورت‌های **8000** (اپ)، **11434** (Ollama) و **15432** (PostgreSQL) آزاد باشند — اگر 8000 اشغال است [docs/01](docs/fa/01-scaffold-and-docker.md) بخش ۹ را ببینید.
- دیسک: حدود ۲٫۵ گیگابایت برای ایمیج Ollama + حدود ۱٫۷ گیگابایت برای مدل + PHP/vendor.
- رم: ۸ گیگابایت راحت است؛ مدل پیش‌فرض (`qwen2.5:3b`) روی CPU اجرا می‌شود، پس پاسخ‌های اول ممکن است تا حدود یک دقیقه طول بکشند. نه GPU لازم است نه حساب ابری.
- دانش قبلی مفید: PHP مقدماتی و خط فرمان. مفاهیم Symfony/Doctrine همان‌جا که ظاهر می‌شوند توضیح داده می‌شوند؛ لازم نیست از قبل بلد باشید.

## اجرا (راهنمای سریعِ مرتب)

```bash
# 1. فایل محیط محلی شما (git-ignored). بعد APP_SECRET را با خروجی این فرمان جایگزین کنید:
#    openssl rand -hex 32
cp .env.local.example .env.local

# 2. ساخت و راه‌اندازی app + Ollama + PostgreSQL
docker compose up -d --build

# 3. دانلود مدل محلی برای یک بار (~1.7 GB) — اگر این کار را نکنید فراخوانی‌های هوش مصنوعی خطا می‌دهند
docker compose exec ollama ollama pull qwen2.5:3b

# 4. ساخت جدول‌های CRM و بارگذاری دادهٔ نمایشی
docker compose exec app php bin/console doctrine:migrations:migrate --no-interaction
docker compose exec app php bin/console crm:seed

# 5. فعال‌سازی جست‌وجوی معنایی یادداشت‌ها (گام ۱۰): دانلود مدل embedding برای یک بار
#    (~0.3 GB) و embedding کردن فعالیت‌های seed‌شده در pgvector
docker compose exec ollama ollama pull nomic-embed-text
docker compose exec app php bin/console crm:embed-activities

# 6. باز کردن اپ (در macOS: ‎open …‎؛ در Linux/Windows فقط مرورگر را به آن آدرس ببرید)
open http://localhost:8000
```

فرمان‌های مفید (همیشه داخل کانتینر اجرا کنید):

```bash
# کنسول Symfony
docker compose exec app php bin/console list ai

# چت تعاملی با یک ایجنت (از گام ۲ به بعد)
docker compose exec app php bin/console ai:agent:call default

# خروجی ساخت‌یافته (گام ۸): یادداشت آزاد → DealDraft معتبرشده (بدون نوشتن در دیتابیس)
docker compose exec app php bin/console crm:deal:draft "Acme wants 50k for a warehouse project, close in March"

# تست‌های واحد (اعتبارسنجی DTO + ابزارها؛ بدون نیاز به مدل یا دیتابیس)
docker compose exec app php bin/phpunit
```

> **نکتهٔ Windows:** در PowerShell نام `curl` به `Invoke-WebRequest` وصل است (alias)، پس مثال‌های `curl -d '{"json":…}'` در درس‌ها آنجا به `curl.exe …` نیاز دارند. قواعد کوتیشن هم فرق می‌کند — وقتی یک نمونهٔ `curl` فقط به‌خاطر کوتیشن شل خطا می‌دهد، رابط مرورگر یا `ai:tools:test` را ترجیح دهید.

## تور نمایشی (http://localhost:8000)

1. **خانه** — آمار زندهٔ PostgreSQL، سه جریان نمایشی و پرسش‌های یک‌کلیکی (هر کدام چت را باز می‌کند و فوری می‌پرسد).
2. **چت** (`/chat`) — چیپ‌های پیشنهاد، «New chat» یک مکالمهٔ تازه شروع می‌کند (مکالمهٔ قبلی در دیتابیس می‌ماند، گام ۹) و دیپ‌لینک‌های `/chat?q=...` پرسش را از پیش پر می‌کنند و خودکار می‌پرسند.
3. **CRM** (`/crm`) — پایپ‌لاین + آخرین معامله‌ها (نشان‌های مرحله فقط‌خواندنی)، شرکت‌ها با دکمهٔ **Ask AI** برای هر ردیف و بخش **«Add a deal from a note»**: ‎*Use example note*‎ → **Draft with AI** → ویرایش فیلدها → **Confirm & save deal** (بدون ریلود صفحه جدول‌ها به‌روز می‌شوند).
4. **صفحهٔ شرکت** (`/crm/company/{id}`) — مخاطب‌ها، معامله‌ها با **منوی کشویی مرحله برای هر معامله** (تنها جایی که مراحل ویرایش می‌شوند) به‌همراه لاگ مراحل هر معامله و **Ask AI about this company**. **صفحه‌های مخاطب** — **Ask AI about this contact** مستقیم به چت می‌رود و پرسش از پیش ارسال شده است.

## ارائه‌دهنده‌ها (Providers)

ایجنت پیش‌فرض از **Ollama** استفاده می‌کند. بقیهٔ پلتفرم‌ها پیکربندی شده‌اند اما هنوز هیچ ایجنتی به آن‌ها اشاره نمی‌کند — سوییچ یعنی ویرایش ایجنت `default` در `config/packages/ai.yaml` (پلتفرم + مدل) و، هرجا گفته شده، کاتالوگ مدل در `config/services.yaml`:

- **Ollama** (پیش‌فرض): کاملاً محلی، بدون کلید API و بدون هزینه. به‌صورت سرویس Docker اجرا می‌شود؛ مدل (`qwen2.5:3b`) یک بار در ولوم `ollama-data` دانلود می‌شود. پلتفرم Ollama فهرست مدل‌ها را از خود API ارائه‌دهنده می‌گیرد، پس نیازی به کاتالوگ مدل نیست.
- **Sandbase** (غیرفعال/کامنت‌شده): یک گیت‌وی سازگار با OpenAI که به‌صورت پلتفرم `generic.sandbase` پیکربندی شده. برای فعال‌سازی دوباره: بلوک داخل `config/packages/ai.yaml` **و** کاتالوگ مدل در `config/services.yaml` را از کامنت دربیاورید، `SANDBASE_API_KEY=…` را در `.env.local` بگذارید، بعد یک ایجنت را به آن اشاره دهید، مثلاً `platform: 'ai.platform.generic.sandbase'` و `model: 'deepseek/deepseek-v4.1-flash:free'`.
- **LM Studio**: اپ را شروع کنید، یک مدل بارگذاری کنید، بعد *Developer → Start Server* را فعال کنید (پیش‌فرض `http://localhost:1234`). از داخل Docker با `host.docker.internal:1234` در دسترس است (`docker-compose.yml`، شامل ورودی `extra_hosts` که Linux لازم دارد). یک ایجنت را به `ai.platform.lmstudio` با نام همان مدل اشاره دهید.
- **OpenAI**: مقدار `OPENAI_API_KEY=sk-…` را در `.env.local` بگذارید (به `.env.local.example` نگاه کنید — فایل `.env` را روی آن کپی نکنید، `DATABASE_URL` را از دست می‌دهید)، بعد یک ایجنت را به `ai.platform.openai` با یک شناسهٔ مدل چت که کلیدتان اجازه‌اش را دارد اشاره دهید.
- **Ollama**: `docker compose up -d ollama`، بعد یک مدل دانلود کنید (فرمان بالا).

## نقشهٔ راه یادگیری

| # | گام | سند | وضعیت |
|---|---|---|---|
| 1 | اسکافولد پروژه + راه‌اندازی کامل Docker + ۴ ارائه‌دهنده | [docs/01](docs/fa/01-scaffold-and-docker.md) | ✅ |
| 2 | اولین فراخوانی هوش مصنوعی: `ai:platform:invoke` + `ai:agent:call` | [docs/02](docs/fa/02-first-ai-call.md) | ✅ |
| 3 | صفحهٔ چت وب (رابط Twig + ‏`fetch()`‎ ‏AJAX) | [docs/03](docs/fa/03-web-chat-ajax.md) | ✅ |
| 4 | ابزارها: ابزارهای PHP سفارشی با `#[AsTool]` | [docs/04](docs/fa/04-tools.md) | ✅ |
| 5 | **CRM واقعی**: PostgreSQL + موجودیت‌های Doctrine + مهاجرت + seed | [docs/05](docs/fa/05-crm-database.md) | ✅ |
| 6 | رابط CRM: داشبورد / صفحهٔ شرکت / صفحهٔ مخاطب | [docs/05](docs/fa/05-crm-database.md) | ✅ |
| 7 | هوش مصنوعی + CRM: ابزارهایی که جدول‌های واقعی را کوئری می‌کنند | [docs/06](docs/fa/06-ai-meets-crm.md) | ✅ |
| 8 | خروجی ساخت‌یافته: متن آزاد → ‏`DealDraft`‎ تایپ‌دار → تأیید → ردیف واقعی `deal` | [docs/07](docs/fa/07-structured-output.md) | ✅ |
| 8.5 | تزئین دمو: آمار خانه، چیپ‌های پیشنهاد، دیپ‌لینک‌ها، New chat | [docs/08](docs/fa/08-demo-polish.md) | ✅ |
| 9 | حافظه: تاریخچهٔ مکالمه ماندگار در Doctrine | [docs/09](docs/fa/09-memory.md) | ✅ |
| 10 | RAG: جست‌وجوی معنایی یادداشت‌های CRM (pgvector) | [docs/10](docs/fa/10-rag-pgvector.md) | ✅ |

## پروژهٔ واقعی: یک CRM

```
company 1 ──── * contact 1 ──── * activity
   │                │
   └──── * deal * ──┘
```

- **دیتابیس:** سرویس PostgreSQL 16 + pgvector (سرویس `db`) در `docker-compose.yml`، از میزبان شما روی پورت **15432** در دسترس است. اعتبارنامه‌ها پیش‌فرض‌های محلی-نمایشی در `docker-compose.yml` / `.env.local.example` هستند — برای هر چیز واقعی آن‌ها را عوض کنید. (راه‌اندازی اصلی به‌جای آن از یک کانتینر اشتراکی موجود استفاده می‌کرد؛ آن مسیر به‌عنوان گزینهٔ جایگزین در [docs/05](docs/fa/05-crm-database.md) بخش ۲ مستند شده است.)
- **صفحه‌ها:** `/crm` (داشبورد پایپ‌لاین + «افزودن معامله از یک یادداشت» با هوش مصنوعی)، `/crm/company/{id}`، `/crm/contact/{id}`.
- **ورودی معامله با هوش مصنوعی (گام ۸):** ‏`POST /crm/deal/draft`‎ یک یادداشت را به ‏`DealDraft`‎ معتبرشده تبدیل می‌کند (خروجی ساخت‌یافته)؛ ‏`POST /crm/deal/confirm`‎ همان فیلدهای (قابل‌ویرایش) را دوباره اعتبارسنجی می‌کند و ردیف `deal` را درج می‌کند.
- **دادهٔ seed:** ‏`docker compose exec app php bin/console crm:seed`‎ (ایدempotent؛ تاریخ‌ها نسبت به روز seed شدن محاسبه می‌شوند).
- **قالب‌بندی پول:** رابط کاربری هزارگان را اروپایی گروه‌بندی می‌کند (`€48.000`)، درحالی‌که مقادیر تحویلی به مدل/Doctrine ساده‌اند (`48000.00`). هر دو یک عددند — به `0.fa.md` بخش ۵ نگاه کنید.

## مجوز

MIT — به [LICENSE](LICENSE) نگاه کنید.
