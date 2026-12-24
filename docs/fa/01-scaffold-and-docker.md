# گام ۱ — اسکافولد پروژه + راه‌اندازی کامل Docker + ارائه‌دهنده‌ها

> **هدف این درس:** فهمیدن اینکه یک اپ Symfony هوش‌مصنوعی‌دار چطور به هم وصل شده: ایمیج Docker، دو سرویس (`app`، `ollama`)، کلیدهای API کجا زندگی می‌کنند و Symfony AI چطور با ۴ ارائه‌دهندهٔ مختلف صحبت می‌کند.

---

## ۱. چه چیزی ساختیم

```
symfony-ai-lab/
├── Dockerfile              ← builds the PHP 8.4 image
├── docker-compose.yml      ← declares 2 services: app + ollama
├── .env                    ← committed defaults (NO secrets)
├── .env.local              ← your real keys (git-ignored)
├── config/
│   ├── packages/ai.yaml    ← platforms + agent (the heart of Symfony AI)
│   └── services.yaml       ← extra service definitions (model catalog)
├── src/Controller/         ← HomeController, ChatController
├── public/router.php       ← router for PHP's built-in server
├── templates/              ← Twig templates
└── docs/                   ← these lesson files
```

> **دو به‌روزرسانی از آن زمان (مخزن کلون‌شده هر دو را دارد):** گام ۵ سرویس سومی به نام `db` (PostgreSQL 16 — [05](05-crm-database.md) بخش ۲) اضافه می‌کند و سرویس `app` یک ولوم نام‌دار `vendor` سوار می‌کند (`vendor:/app/vendor`) تا مانت bind ‏`.:/app`‎ وابستگی‌هایی را که Dockerfile نصب می‌کند پنهان نکند. بدون آن ولوم، یک کلون تازه روی نبودن ‏`vendor/autoload.php`‎ کرش می‌کند.

---

## ۲. Dockerfile — خط‌به‌خط

```dockerfile
FROM php:8.4-cli
```
ایمیج پایه: PHP 8.4 رسمیِ **CLI** (نه Apache/FPM). ما سرور داخلی توسعهٔ Symfony را اجرا می‌کنیم، پس به ایمیج وب‌سرور نیاز نداریم. کوچک‌تر = سریع‌تر.

```dockerfile
RUN apt-get update && apt-get install -y --no-install-recommends \
        libonig-dev \      # needed to compile the mbstring extension
        libpq-dev \        # needed to compile the PostgreSQL driver
    && docker-php-ext-install -j"$(nproc)" mbstring pdo_pgsql \
    && rm -rf /var/lib/apt/lists/*
```
- `mbstring` — کار با رشتهٔ یونیکد؛ Symfony لازمش دارد.
- `pdo_pgsql` — درایور PostgreSQL، *همین حالا* نصب می‌شود تا گام‌های بعدی (حافظهٔ چت، vector store برای RAG) به بازسازی ایمیج نیاز نداشته باشند.
- `rm -rf /var/lib/apt/lists/*` — ایمیج را کوچک نگه می‌دارد.

```dockerfile
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
```
کپی چندمرحله‌ای: باینری Composer را از ایمیج رسمی ‏`composer:2`‎ بگیرید بدون اینکه Composer را دستی نصب کنید.

```dockerfile
WORKDIR /app
EXPOSE 8000
CMD ["php", "-S", "0.0.0.0:8000", "-t", "public", "public/router.php"]
```
فرمان پیش‌فرض کانتینر: سرور داخلی PHP روی دایرکتوری ‏`public/`‎، با ‏`public/router.php`‎ به‌عنوان روتر فرانت‌کنترلر.

---

## ۳. ‏`public/router.php`‎ — چرا وجود دارد

سرور داخلی PHP فایل‌های استاتیک را **مستقیم** سرو می‌کند و برای بقیه نیاز به راهنمایی دارد:

```php
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$file = realpath(__DIR__.$path);

// If the request maps to a real file (CSS, JS, image) → return false
// → PHP serves it itself, cheaply.
if (false !== $file && str_starts_with($file, __FILE__) && is_file($file)) {
    return false;
}

// Otherwise → hand the request to Symfony's front controller (index.php),
// which routes it to a controller.
require __DIR__.'/index.php';
```

> **مفهوم — فرانت‌کنترلر:** هر درخواست وارد یک فایل PHP می‌شود (‏`public/index.php`‎) که Symfony را بوت می‌کند و به کنترلر درست می‌فرستد. این‌طور همهٔ فریم‌ورک‌های مدرن PHP کار می‌کنند.

---

## ۴. ‏`docker-compose.yml`‎ — دو سرویس

```yaml
services:
  app:                        # ← the Symfony application
    build: .                  # build image from ./Dockerfile
    ports:
      - "8000:8000"           # host:container → http://localhost:8000
    volumes:
      - .:/app                # mount source code → live reload, no rebuild
    environment:
      LMSTUDIO_HOST_URL: http://host.docker.internal:1234
      OLLAMA_HOST_URL: http://ollama:11434      # "ollama" = service name!
    command: php -S 0.0.0.0:8000 -t public public/router.php

  ollama:                     # ← local LLM server (no cloud, no API key)
    image: ollama/ollama:latest
    ports:
      - "11434:11434"         # Ollama's REST API
    volumes:
      - ollama-data:/root/.ollama   # models survive container restarts

volumes:
  ollama-data:                # named volume → ~2.5 GB image + models
```

### دو واقعیت شبکه‌ای که همه را زمین می‌زند

| واقعیت | چرا مهم است |
|---|---|
| **داخل کانتینر، `localhost` خودِ کانتینر است.** | برای رسیدن به LM Studio روی ماشین *میزبان* از ‏`host.docker.internal:1234`‎ استفاده می‌کنیم. |
| **Docker Compose به هر سرویس یک نام DNS می‌دهد.** | کانتینر ‏`app`‎ با ‏`http://ollama:11434`‎ به Ollama می‌رسد — *نام سرویس* همان میزبان است. نیازی به IP نیست. |

دقیقاً به همین دلیل پیش‌فرض‌های `.env` (‏`http://127.0.0.1:...`‎) **در compose بازنویسی می‌شوند**: ‏`.env`‎ روی میزبان درست است، compose در Docker درست است.

---

## ۵. متغیرهای محیطی و رازها

ترتیب بارگذاری (آخری برنده است):

```
.env                ← committed defaults, placeholders
.env.local          ← YOUR real keys, git-ignored
real OS env var     ← always wins over both
```

قواعدی که دنبال می‌کنیم:

- **هرگز** کلید commit نکنید. ‏`.env.local`‎ در ‏`.gitignore`‎ است.
- ‏`.env`‎ شامل ‏`SANDBASE_API_KEY=`‎ (خالی) است تا اپ بدون آن بوت شود.
- اگر یک راز را در چت/issue/لاگ چسباندید ← آن را **عوض (rotate)** کنید.

---

## ۶. پیکربندی Symfony AI — ‏`config/packages/ai.yaml`‎

سه بخش:

```yaml
ai:
    platform:     # ① CONNECTIONS (URL + key). No personality, no model.
        openai:  { api_key: '%env(OPENAI_API_KEY)%' }
        lmstudio: { host_url: '%env(LMSTUDIO_HOST_URL)%' }
        ollama:  { endpoint: '%env(OLLAMA_HOST_URL)%' }

    agent:        # ② ASSISTANTS = platform + model + prompt (+ tools later)
        default:
            platform: 'ai.platform.ollama'
            model: 'qwen2.5:3b'
            prompt: 'You are a helpful assistant.'

    store:        # ③ PERSISTENCE (memory / vector store) — later steps
```

**مهم‌ترین تمایز کل آموزش:**

> **پلتفرم** = لوله (چطور به API برسیم).
> **ایجنت** = کارمند (کدام مدل، چه دستورهایی، کدام ابزارها).

### ارائه‌دهنده‌های پیکربندی‌شده در این پروژه

| ارائه‌دهنده | نوع | چطور در دسترس است | وضعیت |
|---|---|---|---|
| Ollama | محلی، داخل Docker | ‏`http://ollama:11434`‎ | ✅ پیش‌فرض فعلی |
| Sandbase | گیت‌وی سازگار با OpenAI | ‏`https://api.sandbase.ai`‎ | کامنت‌شده (گام‌های برگرداندن: [README.fa](../../README.fa.md)، بخش ارائه‌دهنده‌ها) |
| LM Studio | اپ محلی روی میزبان شما | ‏`http://host.docker.internal:1234`‎ | پلتفرم آماده؛ یک ایجنت به آن اشاره دهید (README، ارائه‌دهنده‌ها) |
| OpenAI | ابری | ‏`https://api.openai.com`‎ | پلتفرم آماده؛ نیازمند کلید + یک ایجنت اشاره‌کننده به آن (README، ارائه‌دهنده‌ها) |

> «آماده» یعنی *پلتفرم* (اتصال) پیکربندی شده. ایجنت هنوز در ‏`ai.yaml`‎ به ‏`platform:`‎ + ‏`model:`‎ تغییر نیاز دارد تا واقعاً از LM Studio/OpenAI/Sandbase استفاده کند — ویرایش‌های دقیق در بخش Providersِ README فهرست شده‌اند. روی Linux، ‏`host.docker.internal`‎ همچنین به ورودی ‏`extra_hosts: host-gateway`‎ نیاز دارد که از قبل در ‏`docker-compose.yml`‎ هست.

---

## ۷. فرمان‌هایی که یاد گرفتید

```bash
# (re)build and start everything
docker compose up -d --build

# run any Symfony command inside the container
docker compose exec app php bin/console <command>

# list everything Symfony AI registered
docker compose exec app php bin/console list ai

# start just the LLM server
docker compose up -d ollama
```

---

## ۸. چک‌لیست اعتبارسنجی

```bash
curl -s http://localhost:8000            # homepage renders
docker compose exec app php bin/console list ai   # ai: commands present
docker compose ps                         # app + ollama running
```

> در این گام صفحهٔ خانه یک صفحهٔ ساده بود. در **کد نهایی** ‏`/`‎ از PostgreSQL کوئری می‌گیرد (گام ۸٫۵)، پس در یک کلون تازه [راهنمای سریع README](../../README.fa.md) (migrate + seed) را اجرا کنید قبل از قضاوت دربارهٔ این چک‌لیست — وگرنه از نبودن دیتابیس ۵۰۰ می‌گیرید، نه از Docker.

---

## ۹. خطاهای رایج و رفع آن‌ها

| خطا | علت | رفع |
|---|---|---|
| `Connection refused` به ‏`127.0.0.1:1234`‎ | فراخوانی LM Studio از *داخل* Docker با پیش‌فرض ‏`.env`‎ | از ‏`host.docker.internal`‎ استفاده کنید (compose از قبل این کار را می‌کند) |
| `Connection refused` به ‏`ollama:11434`‎ | کانتینر Ollama در حال اجرا نیست | ‏`docker compose up -d ollama`‎ |
| پورت ۸۰۰۰ از قبل در استفاده است | اپ دیگری روی ۸۰۰۰ | در ‏`ports:`‎ به ‏`"8080:8000"`‎ تغییر دهید |
| تغییرات PHP دیده نمی‌شود | — | مشکلی نیست: ‏`.:/app`‎ سورس را زنده سوار می‌کند |

---

**درس بعدی ←** [02-first-ai-call.md](02-first-ai-call.md)
