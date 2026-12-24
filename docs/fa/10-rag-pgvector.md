# گام ۱۰ — RAG: جست‌وجوی معنایی روی یادداشت‌های CRM با pgvector

> **هدف این درس:** جواب دادن به پرسش‌هایی که کلیدواژه‌هاشان منطبق نیست — «دربارهٔ تخفیف‌ها چه گفتیم؟» — با embedding کردن یادداشت‌های فعالیت CRM به‌صورت بردار، ذخیره در PostgreSQL (pgvector) و بازیابی نزدیک‌ترین یادداشت‌ها توسط ایجنت قبل از پاسخ دادن. تولید تقویت‌شده با بازیابی (RAG)، مینیاتوری و بدون دیتابیس برداری جدا.

## ۱. ایده در یک صفحه

```
OFFLINE (once per note)                    ONLINE (per question)
───────────────────────                    ──────────────────────
activity subject+body                      user question
        │                                         │
        ▼ embed                                 ▼ embed (same model!)
   nomic-embed-text ──► [768 floats]       nomic-embed-text ──► [768 floats]
        │                                         │
        ▼ store                                 ▼ cosine search (<=>)
   activity.embedding                     top-3 nearest activities
                                                  │
                                                  ▼
                                          search_crm_notes tool result
                                                  │
                                                  ▼
                                          agent answers, grounded in notes
```

حقایق کلیدی برای درونی کردن:

- **Embeddingها هندسه‌اند.** معناهای مشابه ← نقاط نزدیک. پرسش *"discount and CFO decision"* نزدیک یادداشت تماس قیمت‌گذاری فرود می‌آید حتی اگر یادداشت هرگز آن عبارت دقیق را نداشته باشد.
- **همان مدل هر دو طرف.** پرسش و اسناد باید از *همان* مدل embedding استفاده کنند، وگرنه بردارها در فضاهای متفاوت زندگی می‌کنند و «فاصله» بی‌معنا می‌شود. (این‌جا: ‏`nomic-embed-text`‎، ۷۶۸ بُعد.)
- **تکه‌ها = کل فعالیت‌ها.** یادداشت‌های ما پاراگراف‌های کوتاه‌اند، پس یک بردار برای هر فعالیت دانه‌بندی درستی است. اسناد طولانی اول به تکه‌ها تقسیم می‌شوند — یک گام طراحی اضافه که این‌جا لازم نداریم.
- **فاصلهٔ ‏`<=>`‎ فاصلهٔ کسینوسی است: کوچک‌تر = نزدیک‌تر.** هیچ «به‌اندازهٔ کافی نزدیک» جهان‌شمالی وجود ندارد؛ همیشه top N را می‌گیریم و می‌گذاریم مدل قضاوت کند. تفسیرپذیری در مقیاس دمو بر برش جادویی پیروز است.
- **ایندکس هنوز نیست.** اسکن دقیق روی ۶ یادداشت فوری است. در مقیاس واقعی یک ایندکس HNSW/IVFFlat اضافه می‌کنید (یادداشت در مهاجرت).

## ۲. چه چیزی ساختیم

| فایل | نقش |
|---|---|
| ‏`migrations/Version20261224120000.php`‎ | دست‌نویس: ‏`CREATE EXTENSION vector`‎ + ‏`activity.embedding vector(768)`‎ |
| ‏`docker-compose.yml`‎ | ایمیج ‏`db`‎ ← ‏`pgvector/pgvector:pg16`‎ (‏`postgres:*-alpine`‎ ساده اکستنشن را ندارد) |
| ‏`src/Ai/TextEmbedder.php`‎ | ‏`ai.platform.ollama`‎ ← invoke مدل embedding ← floatهای ‏`Vector`‎ (بدون HTTP دست‌ساز) |
| ‏`src/Ai/VectorLiteral.php`‎ | ‏float[]‎ سخت‌گیرانه ← لیتِرال pgvector ‏`"[0.1,-0.2,…]"`‎ |
| ‏`src/Doctrine/Type/VectorType.php`‎ | تایپ DBAL سفارشی مینیمال ‏`vector`‎، ثبت‌شده در ‏`doctrine.yaml`‎ (‏types + mapping_types) و نگاشت‌شده روی ‏`Activity::$embedding`‎ |
| ‏`src/Repository/ActivityRepository.php`‎ | ‏`hasEmbeddings()`‎، ‏`embeddedIds()`‎، ‏`storeEmbedding()`‎، ‏`findSimilarByEmbedding()`‎ — SQL خام برای عملگر ‏`<=>`‎ |
| ‏`src/Command/EmbedActivitiesCommand.php`‎ | ‏`crm:embed-activities [--force]`‎ — نیمهٔ آفلاین |
| ‏`src/Agent/Tool/SearchNotesTool.php`‎ | ‏`search_crm_notes`‎ — نیمهٔ آنلاین، ثبت‌شده روی ایجنت پیش‌فرض |

> **چرا تایپ DBAL سفارشی، و چرا SQL خام برای جست‌وجو؟** Doctrine ORM تایپ pgvector ندارد. ستون روی موجودیت *نگاشت شده*، با یک تایپ سفارشی ~۵۰ خطی (‏`VectorType`‎: ‏`list<float>`‎ در PHP ⇄ لیتِرال pgvector، با ۷۶۸ بُعد ثابت) که زیر هر دو ‏`dbal.types`‎ و ‏`dbal.mapping_types`‎ ثبت شده — یکی را جا بیندازید و ابزار اسکیما با ‏`Unknown database type "vector"`‎ کرش می‌کند (بخش ۳ج را ببینید). اما جست‌وجوی شباهت هیچ بیان DQLای ندارد: عملگر ‏`<=>`‎ کسینوسی و cast ‏`::vector`‎ فقط در SQL وجود دارند، پس ‏`findSimilarByEmbedding()`‎ عمداً خام است. (در زمان نوشتن، ‏`ai-doctrine-store`‎ رسمی به خط اصلی تازه‌تری از کامپوننت‌های پین‌شدهٔ Symfony AI 0.15 این پروژه تعلق دارد؛ مفاهیم این‌جا — embed ← store ← نزدیک‌ترین همسایه ← grounding پاسخ — وقتی یک لایبری store را برمی‌گزینید ۱:۱ منتقل می‌شوند.)

## ۳. دو گات‌چای پلتفرم (هر دو واقعاً خوردیم)

### الف) در dev، ‏`ai.platform.ollama`‎ یک ‏`TraceablePlatform`‎ است

تایپ‌دادن کانستراکتور با ‏`ProviderInterface`‎ در dev/debug منفجر می‌شود: سرویس دکورشده فقط قرارداد گسترده‌تر ‏`PlatformInterface`‎ را پیاده می‌کند. ‏`PlatformInterface`‎ را تایپ‌هینت کنید (هر دو کلاس آن را ارضا می‌کنند) و همان کد در هر محیطی کار می‌کند.

### ب) ‏`Unknown database type "vector"`‎ از ابزار اسکیما

ثبت *تایپ* (‏`dbal.types`‎) به‌تنهایی کافی نیست: ‏`doctrine:schema:validate`‎ / ‏`migrations:diff`‎ ستون را introspect می‌کنند و از پلتفرم می‌پرسند ‏`vector`‎ به کدام تایپ Doctrine نگاشت می‌شود. بدون ‏`dbal.mapping_types: { vector: vector }`‎ کرش می‌کنند. دو ورودی کانفیگ، دو کار متفاوت — ثبت تایپ می‌گوید «این کلاس مقادیر را تبدیل می‌کند»، نگاشت می‌گوید «این تایپ نیتیو از آن استفاده می‌کند».

### ج) ‏`invoke()`‎ تنبل است — ‏`getResult()`‎، بعد ‏`getContent()`‎

```php
$vectors = $platform->invoke('nomic-embed-text', $text)->getResult()->getContent();
$floats  = $vectors[0]->getData();   // list<float>, 768 of them
```

صدا زدن مستقیم ‏`getContent()`‎ روی ‏`DeferredResult`‎ خطاست، و رها کردن پاسخ deferred نیمه‌مصرف‌شده به‌صورت استثنای عجیب ‏`AsyncResponse`‎ در HttpClient هنگام shutdown سطح می‌شود — که شبیه باگ ترنسپورت به نظر می‌رسد اما واقعاً «نتیجه را هرگز convert نکردی» است.

## ۴. اجرایش کنید

```bash
docker compose exec ollama ollama pull nomic-embed-text   # once, ~0.3 GB
docker compose exec app php bin/console crm:embed-activities
#   embedded #1 [call] Pricing discussion
#   ...
# [OK] Embedded 6 activities, skipped 0 already-embedded (use --force to redo). 768 dimensions each.
```

اجرای دوباره امن است: فعالیت‌های embedding‌شده رد می‌شوند مگر ‏`--force`‎ (بعد از تغییر دستور متن embedding یا مدل استفاده کنید — و اگر *مدل* بُعد عوض کند، ستون/‏`DIMENSIONS`‎ هم باید عوض شوند، مهاجرت را ببینید).

چک قطعی بدون مدل (‏`ai:tools:test`‎ حالا یک فراخوانی ‏`search_crm_notes`‎ دارد):

```
execute(search_crm_notes) {"query":"discount and CFO decision","limit":2}

CRM NOTES most similar to "discount and CFO decision" (best first):
- [call] Pricing discussion (Maria Schmidt, Acme Manufacturing, 2026-12-10) [distance 0.3457]
Maria confirmed the budget for Q1. Wants a 10% discount …
```

(فاصله‌ها از دیتابیس seed‌شدهٔ نویسنده؛ مال شما با تاریخ‌های seed کمی فرق می‌کند — *رتبه‌بندی* ناوردایی است که باید چک کنید.)

بعد چت کنید: *"What did we discuss about discounts and the CFO?"* — ایجنت ‏`search_crm_notes`‎ را صدا می‌زند و از آن یادداشت جواب می‌دهد به‌جای حدس زدن. جست‌وجو **قبل** از embedding دستورالعمل برمی‌گرداند («‏`crm:embed-activities`‎ را اجرا کنید…») نه استک خطا — ابزارها باید حالت‌های قابل‌بازیابی را به‌صورت متنی گزارش کنند که مدل بتواند منتقل کند.

## ۵. چک‌لیست اعتبارسنجی

```bash
# 0. Schema tooling understands the vector column (custom DBAL type)
docker compose exec app php bin/console doctrine:schema:validate   # → [OK] in sync

# 1. Embed (idempotent), 2. count in DB
docker compose exec db psql -U crm -d crm \
  -c "SELECT count(*) FROM activity WHERE embedding IS NOT NULL;"   # → 6 after seeding

# 3. Deterministic tool check (no chat model involved)
docker compose exec app php bin/console ai:tools:test

# 4. End-to-end chat (needs qwen2.5:3b pulled, Step 2)
#    Ask: "What did we discuss about discounts and the CFO?"
#    Pass = answer cites the pricing-call note with Maria/Acme.
```

## ۶. تمرین‌ها

1. **آستانه:** همچنین یادداشت‌های زیر فاصله‌ای که شما انتخاب می‌کنید برگردانید و پاسخ‌ها را برای پرسش بی‌معنا مقایسه کنید.
   *تمام‌شده وقتی:* بتوانید پرسشی نشان دهید که top-3 یک یادداشت نامربوط را به گذشته اجبار کرد و نسخهٔ آستانه‌ای‌تان به‌جایش «چیز مشابهی نیست» بگوید.
2. **جست‌وجوی ترکیبی (Hybrid):** وقتی embeddingها غایب‌اند یا پرسش اسم خاص است، به جست‌وجوی کلمه‌کلیدی ‏`ILIKE`‎ برگردید (یا ترکیب کنید).
   *تمام‌شده وقتی:* جست‌وجو با همهٔ embeddingهای حذف‌شده همچنان کار کند و پرسش‌های نام موجودیت مسیر کلمه‌کلیدی را بزنند.
3. **ایندکسش کنید:** ایندکس HNSW از کامنت مهاجرت را اضافه کنید، بعد پلن‌های ‏`EXPLAIN`‎ قبل/بعد را روی چند هزار فعالیت تولیدشده مقایسه کنید.
   *تمام‌شده وقتی:* پلن اسکن ایندکس نشان دهد و نتایج عوض نشده باشند.
4. **تکه‌بندی:** یک فعالیت طولانی اضافه کنید (۱۰+ پاراگراف) و بازیابی رقیق‌شده را مشاهده کنید؛ بعد آن را به تکه‌ها embedding کنید و مقایسه کنید.
   *تمام‌شده وقتی:* بتوانید با فاصله‌ها توضیح دهید چرا embedding کل‌سند شکست خورد.

---

**پایان نقشهٔ راه** — گام‌های ۹–۱۰ کامل‌اند (‏[README.fa](../../README.fa.md) را ببینید). پروژه‌های بعدی پیشنهادی: خلاصه‌سازی حافظهٔ ماندگار، رابط فهرست مکالمه‌ها (تمرین ۱ گام ۹)، بازیابی ترکیبی (بالا)، یا ارزیابی کیفیت پاسخ در برابر مجموعه‌پرسش ثابت به‌جای چشم‌چرانی دموی دستی.
