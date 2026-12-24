# Appendix — Build-along commands (how each layer was created)

> The lessons explain the **finished** code. This appendix collects the
> commands that produced each layer, for readers who prefer to rebuild the
> project step by step instead of cloning it. The cloned repo is always the
> reference implementation — if a snippet and a file disagree, trust the file.
> Note: this project hand-writes its controllers/entities (no MakerBundle is
> installed); the `make:*` commands below are an *optional* shortcut — the
> resulting files are what matters, and they are all in this repo.

| Step | Create / edit | Run | Done when (invariant) |
|---|---|---|---|
| 1 | `Dockerfile`, `docker-compose.yml`, `public/router.php`, `config/packages/ai.yaml` | `composer create-project symfony/skeleton:"7.4.*" symfony-ai-lab` (or `symfony new`), then `composer require symfony/ai-bundle symfony/ai-agent symfony/ai-ollama-platform symfony/ai-lm-studio-platform symfony/ai-open-ai-platform` | `docker compose up -d --build` starts; `bin/console list ai` shows the `ai:` commands |
| 2 | — (config only) | `docker compose exec ollama ollama pull qwen2.5:3b`, then the two console calls in [02](02-first-ai-call.md) | agent answers a question (exact wording will vary) |
| 3 | `src/Controller/ChatController.php`, `templates/chat/index.html.twig` | — | asking two related questions in the web UI: the second answer uses the first's context |
| 4 | `src/Agent/Tool/CurrentTimeTool.php`, `src/Agent/Tool/OrderStatusTool.php`, register both under `ai.agent.default.tools` in `ai.yaml` | agent call asking time + order 1002 | answer contains the real time and the fake order data — i.e. tools fired |
| 5 | `src/Entity/{Company,Contact,Deal,Activity}.php`, `src/Repository/*`, `src/Command/SeedCommand.php`, `DATABASE_URL` in `.env.local` | `doctrine:migrations:diff` (answer its prompts), `doctrine:migrations:migrate --no-interaction`, `crm:seed` | `/crm` renders with 4 companies / 5 deals after seeding |
| 6 | `src/Controller/CrmController.php`, `templates/crm/*` | — | `/crm/company/1` and `/crm/contact/1` render (Step 6 is taught inside [05](05-crm-database.md) §7) |
| 7 | `src/Agent/Tool/{PipelineTool,CompanySearchTool,CompanyProfileTool}.php`, `src/Command/TestToolsCommand.php`, toolbox aliases in `config/services.yaml` | `ai:tools:test` (no model needed) | tool output matches `SELECT` results from the `crm` database |
| 8 | `src/Ai/{DealDraft,DealDrafter}.php`, `src/Crm/DealIntake.php`, `src/Controller/DealIntakeController.php`, `findOneByName()` in `CompanyRepository` | `composer require "symfony/validator:7.4.*"` (works in the container now that the image ships `zip`/`unzip`/`git`), then `crm:deal:draft "…"` | CLI prints a validated `DealDraft` and the `deal` table is unchanged; after web confirm, exactly one new row exists |
| 8.5 | `src/Demo/DemoContent.php`, `src/Controller/HomeController.php`, chips/deep-link/clear wiring in Twig + JS, stage quick-edit forms + `CrmController::updateDealStage()`, `DealStageChange` log entity/repository/migration (logged on seed, intake and quick-edit; shown on the company page) | `migrations:diff` → migrate | home chips, Ask-AI buttons and New chat all work without a page reload; changing a stage updates dashboard, home and AI answers, and appends to the deal's stage log |
| 9 | `src/Entity/Conversation.php`, `ConversationMessage.php`, both repositories, rewritten `ChatController` (session = conversation id only) | `doctrine:migrations:diff` → `migrate` | after New chat + a new message, `conversation` has 2 rows and both histories survive in the DB |
| 10 | `db` image → `pgvector/pgvector:pg16`, hand-written pgvector migration, `src/Ai/TextEmbedder.php`, `VectorLiteral.php`, embedding methods on `ActivityRepository`, `SearchNotesTool`, `EmbedActivitiesCommand` | `ollama pull nomic-embed-text`, `migrate`, `crm:embed-activities` | `ai:tools:test` search returns the pricing note for a discount/CFO query; chat answers from it |

Fresh-clone reminder (the step everyone trips on): after cloning, run
`cp .env.local.example .env.local`, set a real `APP_SECRET`, then the
ordered quickstart in the [README](../README.md#run-ordered-quickstart) —
build, pull the model, migrate, seed. `vendor/` is installed by the
Dockerfile now; after editing `composer.lock`, refresh it with
`docker compose exec app composer install`.
