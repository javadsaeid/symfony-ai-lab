# گام ۵ — پروژهٔ واقعی: CRM روی PostgreSQL

> **هدف این درس:** جایگزین کردن کد اسباب‌بازی با یک **دامنهٔ واقعی** — شرکت‌ها، مخاطب‌ها، معامله‌ها، فعالیت‌ها — ماندگار در یک دیتابیس واقعی، با رابط کاربری working. از حالا هرچه هوش مصنوعی انجام می‌دهد *همین* داده را می‌خواند.

---

## ۱. چه چیزی ساختیم

```
Step 5  PostgreSQL + Doctrine entities + migration + seed   ✅
Step 6  CRM UI: dashboard, company page, contact page       ✅
Step 7  AI tools that query the CRM (next)
```

```
┌─────────────────────────────  browser  ─────────────────────────────┐
│  /crm            /crm/company/{id}       /crm/contact/{id}          │
│  dashboard       profile + deals         profile + timeline         │
└──────────────┬──────────────────────────────────────────────────────┘
               │ HTTP
┌──────────────▼────────── Symfony (app container) ──────────────────┐
│  CrmController  ──►  Repositories  ──►  Doctrine ORM               │
│                                          │                          │
│  AI tools (Step 7) ──────────────────────┤  same repositories       │
└──────────────────────────────────────────┼──────────────────────────┘
                                           │ SQL (DATABASE_URL)
                    ┌──────────────────────▼───────────────────────┐
                    │  Postgres 16 — the `db` service in           │
                    │  docker-compose.yml @ host:15432             │
                    │  └── database: crm  (4 tables)               │
                    └──────────────────────────────────────────────┘
```

---

## ۲. تصمیم دیتابیس: سرویس خودمان (پیش‌فرض) — یا استفادهٔ مجدد از یکی موجود

**پیش‌فرض (کاری که یک کلون تازه انجام می‌دهد):** ‏`docker-compose.yml`‎ یک سرویس ‏`db`‎ دارد (PostgreSQL 16، دیتابیس/کاربر ‏`crm`‎، پورت میزبان ۱۵۴۳۲) با healthcheck؛ سرویس ‏`app`‎ با ‏`depends_on: condition: service_healthy`‎ منتظرش می‌ماند. اعتبارنامه‌ها پیش‌فرض‌های نمایشی محلی‌اند — برای هر چیز واقعی عوضشان کنید. نیازی به ‏`CREATE DATABASE`‎ دستی نیست: ایمیج هنگام اولین شروع دیتابیس ‏`crm`‎ را می‌سازد.

**گزینهٔ جایگزین (راه‌اندازی اصلی نویسنده):** به‌جای دانلود یک ایمیج دیگر، از یک کانتینر PostgreSQL *موجود* استفادهٔ مجدد کنید. دقیقاً پروژه همین‌طور شروع شد — کانتینر ‏`cleaningservice-db-1`‎ روی ماشین نویسنده، که از کانتینر اپ با ‏`host.docker.internal:15432`‎ در دسترس بود (با ‏`fsockopen`‎ اعتبارسنجی شده)، با یک ‏`CREATE DATABASE crm;`‎ یک‌باره داخلش:

```bash
# only for the reuse-an-existing-server path:
docker exec cleaningservice-db-1 psql -U cleaningservice -d cleaningservice \
  -c "CREATE DATABASE crm;"
```

هر مسیری را که بروید، تفاوت فقط ‏`DATABASE_URL`‎ در ‏`.env.local`‎ است (بخش بعدی). **یکی** را انتخاب کنید — اگر هر دو سرور بخواهند پورت میزبان ۱۵۴۳۲ را ببندند، Docker از شروع دومی امتناع می‌کند.

### اعتبارنامه‌ها کجا زندگی می‌کنند

```ini
# .env            (committed) — NO password
DATABASE_URL=

# .env.local      (git-ignored) — real value; default `db` service:
DATABASE_URL="postgresql://crm:crm_dev@db:5432/crm?serverVersion=16&charset=utf8"
# (reuse-an-existing-server path instead:
#  DATABASE_URL="postgresql://<user>:<password>@host.docker.internal:15432/crm?serverVersion=16&charset=utf8")
```

> **قاعده:** ‏`.env`‎ می‌گوید *چه چیزی* لازم است؛ ‏`.env.local`‎ *راز* را نگه می‌دارد. هرگز پسورد commit نکنید — ‏`.env.local`‎ در ‏`.gitignore`‎ است.

---

## ۳. موجودیت‌ها: کلاس‌های PHP ↔ جدول‌ها

چهار موجودیت در ‏`src/Entity/`‎:

```
company 1 ──── * contact 1 ──── * activity
   │                │
   └──── * deal * ──┘
```

| موجودیت | جدول | ستون‌های کلیدی |
|---|---|---|
| `Company` | `company` | name، industry، website |
| `Contact` | `contact` | first/last name، email ‏(UNIQUE)‎، phone، ‏`company_id`‎ |
| `Deal` | `deal` | title، value ‏`NUMERIC(10,2)`‎، stage، ‏`expected_close_date`‎، ‏`company_id`‎، ‏`contact_id`‎ |
| `Activity` | `activity` | type، subject، ‏`body TEXT`‎، ‏`happened_at`‎، ‏`contact_id`‎ |

### نگاشت در یک نگاه

```php
#[ORM\Entity(repositoryClass: CompanyRepository::class)]
#[ORM\Table(name: 'company')]
class Company
{
    #[ORM\Id]
    #[ORM\GeneratedValue]          // PostgreSQL identity column
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 120)]      // VARCHAR(120)
    private string $name = '';

    #[ORM\Column(length: 80, nullable: true)]   // VARCHAR(80) NULL
    private ?string $industry = null;

    #[ORM\OneToMany(mappedBy: 'company', targetEntity: Contact::class)]
    private Collection $contacts;   // one company → many contacts
}
```

### سمت مالک در برابر سمت معکوس (مفهوم شمارهٔ ۱ Doctrine)

```
contact.company_id  ──►  company.id
      ▲
      │  OWNING SIDE = Contact (it holds the FK column)
      │  setCompany($c) is what actually writes company_id on flush()
      │
      INVERSE SIDE = Company (only keeps an in-memory array)
      addContact($ct) keeps the array in sync for object-oriented code
```

- **ManyToOne** (‏`Contact → Company`‎) = ستون FK روی *همین* جدول زندگی می‌کند.
- **OneToMany** (‏`Company → Contacts`‎) = بدون ستون؛ یک کالکشن مجازی.
- همیشه **هر دو سمت** را در setterها همگام نگه دارید (‏`addContact()`‎ را ببینید).

### قواعد حذف، اعلام‌شده در اسکیما

```php
#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
```
← حذف شرکت، مخاطب‌هایش را در SQL حذف می‌کند (PostgreSQL انجامش می‌دهد، نه PHP). ‏`Deal.contact`‎ از ‏`onDelete: 'SET NULL'`‎ استفاده می‌کند — مخاطب حذف‌شده معامله را نابود نمی‌کند.

---

## ۴. مهاجرت‌ها: تغییرات اسکیما به‌صورت کد نسخه‌دار

```bash
# 1. compare entities vs actual DB → generate migration file
docker compose exec app php bin/console doctrine:migrations:diff

# 2. apply it
docker compose exec app php bin/console doctrine:migrations:migrate
# → 1 migrations executed, 13 sql queries
```

فایل تولیدشدهٔ ‏`migrations/Version20261217184213.php`‎:

```php
public function up(Schema $schema): void
{
    $this->addSql('CREATE TABLE company (id INT GENERATED BY DEFAULT AS IDENTITY NOT NULL,
        name VARCHAR(120) NOT NULL, industry VARCHAR(80) DEFAULT NULL, ...)');
    $this->addSql('CREATE TABLE contact (..., email VARCHAR(120) NOT NULL, company_id INT NOT NULL, ...)');
    $this->addSql('CREATE UNIQUE INDEX UNIQ_4C62E638E7927C74 ON contact (email)');
    $this->addSql('CREATE INDEX IDX_4C62E638979B1AD6 ON contact (company_id)');   // FK index!
    $this->addSql('ALTER TABLE contact ADD CONSTRAINT FK_... FOREIGN KEY (company_id)
        REFERENCES company (id) ON DELETE CASCADE');
    // ... deal, activity
}

public function down(Schema $schema): void   // the undo button
{
    $this->addSql('DROP TABLE activity'); ...
}
```

چرا مهاجرت‌ها از ‏`schema:create`‎ بهترند:
- **تکرارپذیر** روی هر ماشین (staging، هم‌تیمی، CI)،
- **قابل‌ممیزی** — تاریخچهٔ git اسکیمای شما،
- **امن** — دادهٔ موجود با گام‌های ‏`up()`‎/‏`down()`‎ زنده می‌ماند.

> هرگز فایل از قبل مهاجرت‌یافته را ویرایش نکنید: به‌جای آن diff تازه تولید کنید.

---

## ۵. ریپازیتوری‌ها: جایی که SQL زندگی می‌کند

کنترلرها هرگز SQL نمی‌نویسند. هر موجودیت یک ریپازیتوری دارد (‏`src/Repository/`‎) — «کمد» آن جدول:

```php
// CompanyRepository — simple query via the query builder
public function search(string $query): array
{
    return $this->createQueryBuilder('c')
        ->where('LOWER(c.name) LIKE :q')        // case-insensitive, portable (see note below)
        ->orWhere('LOWER(c.industry) LIKE :q')
        ->setParameter('q', '%'.mb_strtolower($query).'%')   // bind lowercase too; parameter = no SQL injection
        ->orderBy('c.name')
        ->getQuery()
        ->getResult();                    // rows → Company objects (hydration)
}
```

> چرا ‏`ILIKE`‎ خود PostgreSQL نه؟ DQL خود SQL نیست — پارس‌کنندهٔ Doctrine ‏`ILIKE`‎ را کاملاً رد می‌کند. همین باگ دقیقاً در گام ۷ زده و رفع شد؛ داستان کامل (و شبیه‌سازی ‏`LOWER(...) LIKE lowercased-pattern`‎ که بالا و در ‏`CompanyRepository::search()`‎ واقعی استفاده شده) در [06 بخش ۵](06-ai-meets-crm.md) است. اسنیپت بالا از قبل نسخهٔ *کارکننده* را نشان می‌دهد تا لازم نباشد اول به باگ بخورید.

**دو کوئری پولی** (تجمیعی + خلاصه‌های سازگار با هوش مصنوعی):

```php
// DealRepository::pipelineByStage() — ONE query for the dashboard
SELECT stage, COUNT(*), COALESCE(SUM(value),0) FROM deal GROUP BY stage

// DealRepository::openPipelineForAi() — text the model can read
SELECT d.title, d.stage, d.value, c.name FROM deal d
JOIN company c ON c.id = d.company_id
WHERE d.stage NOT IN ('won','lost') ORDER BY d.value DESC
```

آن متد دوم پل به گام ۷ است: به‌جای ریختن ردیف‌های خام، به مدل **دقیقاً بافتی که نیاز دارد** را می‌دهیم، قالب‌بندی‌شده به‌صورت متن.

---

## ۶. Seed کردن: دادهٔ نمایشی واقعی‌گرایانه

```bash
docker compose exec app php bin/console crm:seed
# [OK] Seeded 4 companies, 5 contacts, 5 deals, 6 activities.
```

نکته‌های طراحی که ارزش کپی کردن دارند:
- **ایدempotent** — اول ‏`count([])`‎ را چک می‌کند، پس اجرای دوبار بی‌ضرر است.
- **یک ‏`flush()`‎** — Doctrine همه‌چیز را در یک تراکنش دسته می‌کند.
- **یادداشت‌های متنی واقعی‌گرایانه** («Wants a 10% discount… CFO next week») — این داده‌ای است که خلاصه‌های هوش مصنوعی را بعداً چشمگیر می‌کند.
- **تاریخ‌های نسبی** — تاریخ‌های بستن و فعالیت از روز seed محاسبه می‌شوند (معامله‌های باز در آینده، won/lost اخیراً)، پس دمو در هر سالی کار می‌کند. خروجی موردانتظار در درس‌های بعدی بنابراین *تاریخ seed شما* را نشان می‌دهد، نه یک تاریخ تقویمی ثابت.
- معامله‌ها **هر ۵ مرحله** را پوشش می‌دهند تا داشبورد پایپ‌لاین کامل نشان دهد.

---

## ۷. رابط کاربری (گام ۶)

| روت | صفحه | نشان می‌دهد |
|---|---|---|
| ‎`/crm`‎ | داشبورد | پایپ‌لاین به‌تفکیک مرحله (تجمیعی)، آخرین معامله‌ها، شرکت‌ها |
| ‎`/crm/company/{id}`‎ | شرکت | پروفایل، مخاطب‌ها، معامله‌ها، تایم‌لاین فعالیت |
| ‎`/crm/contact/{id}`‎ | مخاطب | پروفایل، تایم‌لاین فعالیت |

```php
#[Route('/crm/company/{id}', name: 'app_crm_company', requirements: ['id' => '\d+'])]
public function company(int $id): Response
{
    $company = $this->companies->find($id);       // SELECT ... WHERE id = ?
    if (null === $company) {
        throw new NotFoundHttpException();         // → 404
    }
    ...
}
```

اعتبارسنجی‌شده:

```
GET /crm            → 200   pipeline: proposal €48.000, lead €22.000, won €15.600 …
GET /crm/company/1  → 200   "Acme Manufacturing" + Maria Schmidt + timeline
GET /crm/contact/1  → 200   Maria Schmidt + her activities
```

> قالب‌های پول به‌عمد بین لایه‌ها فرق می‌کنند: **رابط کاربری** هزارگان را گروه‌بندی می‌کند (‏`€48.000`‎)، درحالی‌که متن تحویلی به مدل و مقادیر ذخیره‌شده ساده‌اند (‏`48000.00`‎). یکی را «درست» نکنید که مثل دیگری شود.

---

## ۸. عیب‌یابی‌ای که واقعاً داشتیم

| مشکل | علت | رفع |
|---|---|---|
| ‏`service "database" has neither an image nor a build context`‎ | رسیپ Doctrine یک سرویس ‏`database`‎ به ‏`compose.override.yaml`‎ **و** ‏`docker-compose.yml`‎ اضافه کرده بود | آن‌زمان تکراری‌ها را حذف کردیم (نویسنده از یک PostgreSQL موجود استفاده می‌کرد) — مخزن حالا دقیقاً **یک** سرویس ‏`db`‎ عمدی دارد؛ نگذارید رسیپی دومی اضافه کند |
| ‏`Role "postgres" does not exist`‎ | سوپریوزر اشتباه حدس زده شد | اعتبارنامهٔ واقعی را بخوانید: ‏`docker inspect <container> \| grep POSTGRES`‎ |
| Connection refused از کانتینر | از ‏`127.0.0.1`‎ استفاده شد (آن خود کانتینر است) | از ‏`host.docker.internal`‎ استفاده کنید |
| ‏`doctrine:query:sql is not defined`‎ | نام فرمان در نسخه‌ها فرق می‌کند | از ‏`doctrine:migrations:*`‎ / فرمان‌های سفارشی استفاده کنید |

---

## ۹. تمرین‌ها

1. یک فیلد ‏`description`‎ nullable به ‏`Company`‎ اضافه کنید (پراپرتی + getter/setter) ← ‏`migrations:diff`‎ ← migrate.
   *تمام‌شده وقتی:* ستون تازه وجود داشته باشد (‏`doctrine:schema:validate`‎ پاس شود) و فیلد بعد از اینکه در seed/fixtures ست کردید در ریلود صفحه بماند.
2. از ‏`CompanyRepository::findOneByName()`‎ موجود (lookup دقیقِ بدون حساسیت حروفِ گام ۸) پشت روتی مثل ‏`/crm/company/by-name/{name}`‎ استفاده کنید که به صفحهٔ شرکت ریدایرکت کند — یا وقتی تطبیقی نیست 404 بدهد. (متد ریپازیتوری تازه‌ای لازم نیست.)
   *تمام‌شده وقتی:* ‏`/crm/company/by-name/acme manufacturing`‎ (با هر حروفی) به صفحهٔ Acme برسد.
3. یک صفحهٔ ‏`/crm/search?q=`‎ با ‏`search()`‎ اضافه کنید که شرکت‌های منطبق را به‌صورت لینک به صفحه‌هایشان رندر کند.
   *تمام‌شده وقتی:* ‏`?q=acme`‎ مقدار Acme Manufacturing را فهرست کند و ‏`?q=zzz`‎ پیام صریح «نتیجه‌ای نیست» نشان دهد (نه خطا).

---

**درس بعدی ←** گام ۷: ابزارهای هوش مصنوعی روی CRM (مدل به *«what's stuck in my pipeline?»* با ‏`openPipelineForAi()`‎ جواب می‌دهد).
