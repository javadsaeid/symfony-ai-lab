# Step 5 — The real project: CRM on PostgreSQL

> **Goal of this lesson:** replace toy code with a **real domain** —
> companies, contacts, deals, activities — persisted in a real database,
> with a working UI. Everything the AI does from now on reads *this* data.

---

## 1. What we built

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

## 2. The database decision: a service of our own (default) — or reuse one

**Default (what a fresh clone does):** `docker-compose.yml` ships a `db`
service (PostgreSQL 16, database/user `crm`, host port 15432) with a
healthcheck; the `app` service waits for it via
`depends_on: condition: service_healthy`. The credentials are local-demo
defaults — override them for anything real. No manual `CREATE DATABASE`
is needed: the image creates the `crm` database on first start.

**Alternative (the author's original setup):** reuse an *existing*
Postgres container instead of downloading another image. That is exactly
how this project started — the `cleaningservice-db-1` container on the
author's machine, reached from the app container as
`host.docker.internal:15432` (verified with `fsockopen`), with a
one-time `CREATE DATABASE crm;` inside it:

```bash
# only for the reuse-an-existing-server path:
docker exec cleaningservice-db-1 psql -U cleaningservice -d cleaningservice \
  -c "CREATE DATABASE crm;"
```

Whichever path you take, `DATABASE_URL` in `.env.local` is the only
difference (next section). Pick **one** — if both servers try to bind
host port 15432, Docker will refuse to start the second one.

### Where the credentials live

```ini
# .env            (committed) — NO password
DATABASE_URL=

# .env.local      (git-ignored) — real value; default `db` service:
DATABASE_URL="postgresql://crm:crm_dev@db:5432/crm?serverVersion=16&charset=utf8"
# (reuse-an-existing-server path instead:
#  DATABASE_URL="postgresql://<user>:<password>@host.docker.internal:15432/crm?serverVersion=16&charset=utf8")
```

> **Rule:** `.env` documents *what* is needed; `.env.local` holds the
> *secret*. Never commit passwords — `.env.local` is git-ignored.

---

## 3. Entities: PHP classes ↔ tables

Four entities in `src/Entity/`:

```
company 1 ──── * contact 1 ──── * activity
   │                │
   └──── * deal * ──┘
```

| Entity | Table | Key columns |
|---|---|---|
| `Company` | `company` | name, industry, website |
| `Contact` | `contact` | first/last name, email (UNIQUE), phone, `company_id` |
| `Deal` | `deal` | title, value `NUMERIC(10,2)`, stage, `expected_close_date`, `company_id`, `contact_id` |
| `Activity` | `activity` | type, subject, `body TEXT`, `happened_at`, `contact_id` |

### The mapping in one glance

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

### Owning side vs inverse side (the #1 Doctrine concept)

```
contact.company_id  ──►  company.id
      ▲
      │  OWNING SIDE = Contact (it holds the FK column)
      │  setCompany($c) is what actually writes company_id on flush()
      │
      INVERSE SIDE = Company (only keeps an in-memory array)
      addContact($ct) keeps the array in sync for object-oriented code
```

- **ManyToOne** (`Contact → Company`) = the FK column lives on *this* table.
- **OneToMany** (`Company → Contacts`) = no column; a virtual collection.
- Always keep **both sides in sync** in the setters (see `addContact()`).

### Deletion rules, declared in the schema

```php
#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
```
→ deleting a company deletes its contacts in SQL (PostgreSQL does it,
not PHP). `Deal.contact` uses `onDelete: 'SET NULL'` — a deleted contact
doesn't destroy the deal.

---

## 4. Migrations: schema changes as versioned code

```bash
# 1. compare entities vs actual DB → generate migration file
docker compose exec app php bin/console doctrine:migrations:diff

# 2. apply it
docker compose exec app php bin/console doctrine:migrations:migrate
# → 1 migrations executed, 13 sql queries
```

Generated `migrations/Version20261217184213.php`:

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

Why migrations beat `schema:create`:
- **repeatable** on any machine (staging, teammate, CI),
- **auditable** — git history of your schema,
- **safe** — existing data survives via `up()`/`down()` steps.

> Never edit an already-migrated file: generate a new diff instead.

---

## 5. Repositories: where SQL lives

Controllers never write SQL. Each entity gets a repository
(`src/Repository/`) — the "file cabinet" for that table:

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

> Why not PostgreSQL's `ILIKE`? DQL is not SQL — Doctrine's parser rejects
> `ILIKE` outright. This exact bug was hit and fixed in Step 7; the full
> story (and the `LOWER(...) LIKE lowercased-pattern` emulation used above
> and in the real `CompanyRepository::search()`) is in
> [06 §5](06-ai-meets-crm.md). The snippet above already shows the
> *working* version so you don't have to hit the bug first.

**The two money queries** (aggregate + AI-friendly summaries):

```php
// DealRepository::pipelineByStage() — ONE query for the dashboard
SELECT stage, COUNT(*), COALESCE(SUM(value),0) FROM deal GROUP BY stage

// DealRepository::openPipelineForAi() — text the model can read
SELECT d.title, d.stage, d.value, c.name FROM deal d
JOIN company c ON c.id = d.company_id
WHERE d.stage NOT IN ('won','lost') ORDER BY d.value DESC
```

That second method is the bridge to Step 7: instead of dumping raw rows,
we hand the model **exactly the context it needs**, formatted as text.

---

## 6. Seeding: realistic demo data

```bash
docker compose exec app php bin/console crm:seed
# [OK] Seeded 4 companies, 5 contacts, 5 deals, 6 activities.
```

Design points worth copying:
- **Idempotent** — checks `count([])` first, so running twice is harmless.
- **One `flush()`** — Doctrine batches everything into one transaction.
- **Realistic free-text notes** ("Wants a 10% discount… CFO next week") —
  this is the data that makes AI summaries impressive later.
- **Relative dates** — close dates/activity timestamps are computed from
  the seeding day (open deals in the future, won/lost recently), so the
  demo works in any year. Expected tool output in later lessons therefore
  shows *your* seed date, not a fixed calendar date.
- Deals cover **all 5 stages** so the dashboard shows a full pipeline.

---

## 7. The UI (Step 6)

| Route | Page | Shows |
|---|---|---|
| `/crm` | dashboard | pipeline by stage (aggregate), latest deals, companies |
| `/crm/company/{id}` | company | profile, contacts, deals, activity timeline |
| `/crm/contact/{id}` | contact | profile, activity timeline |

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

Verified:

```
GET /crm            → 200   pipeline: proposal €48.000, lead €22.000, won €15.600 …
GET /crm/company/1  → 200   "Acme Manufacturing" + Maria Schmidt + timeline
GET /crm/contact/1  → 200   Maria Schmidt + her activities
```

> Money formats differ by layer on purpose: the **UI** groups thousands
> (`€48.000`), while text handed to the model and stored values are plain
> (`48000.00`). Don't "fix" one to match the other.

---

## 8. Troubleshooting we actually hit

| Problem | Cause | Fix |
|---|---|---|
| `service "database" has neither an image nor a build context` | Doctrine recipe added a `database` service to `compose.override.yaml` **and** `docker-compose.yml` | removed the duplicates at the time (the author was reusing an existing Postgres) — the repo now ships exactly **one** intentional `db` service; don't let a recipe add a second one |
| `Role "postgres" does not exist` | guessed the wrong superuser | read real credentials: `docker inspect <container> \| grep POSTGRES` |
| Connection refused from container | used `127.0.0.1` (that's the container itself) | use `host.docker.internal` |
| `doctrine:query:sql is not defined` | command name differs by version | use `doctrine:migrations:*` / custom commands |

---

## 9. Exercises

1. Add a nullable `description` field to `Company` (property + getter/setter)
   → `migrations:diff` → migrate.
   *Done when:* the new column exists (`doctrine:schema:validate` passes)
   and the field survives a page reload after you set it in seed/fixtures.
2. Use the existing `CompanyRepository::findOneByName()` (Step 8's exact,
   case-insensitive lookup) behind a route such as
   `/crm/company/by-name/{name}` that redirects to the company page — or
   404s when there is no match. (No new repository method needed.)
   *Done when:* `/crm/company/by-name/acme manufacturing` (any case)
   lands on Acme's page.
3. Add a `/crm/search?q=` page using `search()`, rendering matching
   companies as links to their pages.
   *Done when:* `?q=acme` lists Acme Manufacturing and `?q=zzz` shows an
   explicit "no results" message (not an error).

---

**Next lesson →** Step 7: AI tools over the CRM (the model will answer
*"what's stuck in my pipeline?"* using `openPipelineForAi()`).
