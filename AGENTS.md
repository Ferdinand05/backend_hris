<laravel-boost-guidelines>
## Strict Execution & Scope Rules
- Do **only** what is requested in the current task. Do not improvise, add features, over-engineer abstractions, or touch files outside the task scope.
- Prioritize **modifying existing files** over creating unnecessary new files.
- Before writing code, inspect related files in the repository to keep naming conventions, folder structure, and relationships consistent.
- This is a **Single-Company HRIS** (not multi-tenant). Never add `tenant_id` columns or multi-company logic.
- All PHP, Composer, and Artisan commands **must** be executed via Sail (`vendor/bin/sail ...`; interactive WSL shell has a `sail` alias).

## Mandatory Tooling: Skills & MCP
- Before starting a task, check whether any **Skill** or **MCP tool** is relevant and use it if available.
- Laravel Boost is installed (`laravel/boost`) and configured in `opencode.json` / `.mcp.json` via `vendor/bin/sail artisan boost:mcp`. Generated guidelines live in `CLAUDE.md`; skills live in `.agents/skills` (`laravel-best-practices`, `tailwindcss-development`, `deploying-to-cloud`) and `.claude/skills` (also `testing-best-practices`, `infer-conventions`). Do not hand-edit generated skill files.
- Use **Laravel Boost MCP** to inspect the actual database schema, route list, configuration, error logs, and official Laravel documentation instead of guessing.
- Never assume table structures or uninstalled packages—verify them first via MCP or the terminal.

## Environment & Commands
- Repo lives in WSL (Ubuntu) at `/home/ferdinand/projects/backend_hris`. From Windows/UNC shells run `wsl bash -c "cd /home/ferdinand/projects/backend_hris; <command>"` — native Windows PHP/Composer fail on UNC paths.
- Stack: Laravel 13, PHP 8.5 in Sail (`docker/8.5/Dockerfile`, image `sail-8.5/app`, `compose.yaml`), PostgreSQL 18, Redis, Mailpit, Pest 4 / PHPUnit 12, Vite 8 + Tailwind 4.
- Keep PHP 8.5: locked Pest 4.7 / paratest 7.20 only supports `~8.3 || ~8.4 || ~8.5`; PHP 8.6 breaks `composer require`/`update`.
- Sail containers: `vendor/bin/sail ps` to check, `vendor/bin/sail up -d` to start. `.env` needs `WWWUSER=1000` and `WWWGROUP=1000`.
- Prefix PHP, Artisan, Composer, and npm commands with `vendor/bin/sail` (e.g. `vendor/bin/sail artisan migrate`, `vendor/bin/sail composer require <pkg>`, `vendor/bin/sail npm run build`).
- Tests: `vendor/bin/sail artisan test --compact` (all), `vendor/bin/sail artisan test --compact tests/Feature/ExampleTest.php` or `--filter=TestName` (single), direct runner `vendor/bin/sail bin pest`. `phpunit.xml` uses PostgreSQL database `testing`; use `RefreshDatabase` in tests that touch the DB.
- Format changed PHP files before finishing: `vendor/bin/sail bin pint --dirty --format agent` (run Pint to fix, not `--test`).

## API, Auth & Docs
- API routes live in `routes/api.php` (auto `/api` prefix); `bootstrap/app.php` registers API routing and JSON exception rendering for `api/*`.
- Sanctum is installed and configured: `config/sanctum.php`, `personal_access_tokens` migration, `Laravel\Sanctum\HasApiTokens` on `App\Models\User`. Current `GET /api/user` route uses `auth:sanctum`.
- Auth is **not global**: the user will configure access middleware themselves later. Do not add global auth or guest-redirect middleware to `bootstrap/app.php` unless explicitly requested.
- Scramble (`dedoc/scramble`) serves auto-generated docs at `/docs/api` (UI) and `/docs/api.json` (OpenAPI), only when `APP_ENV=local`; config in `config/scramble.php`. Follow the Scramble rules below; group routes by access level in `routes/api.php`.

## Database & Query Performance (Zero N+1 Policy)
- **Prevent N+1 Queries:** Always eager load required relationships using `with(...)` or `load(...)` before passing models or collections to a `JsonResource`. Never trigger lazy loading inside loops or inside `JsonResource::toArray()`.
- **Safe Conditional Relationships:** Use `$this->whenLoaded('relation')` inside `JsonResource` classes so unloaded relationships never trigger hidden queries.
- **Select Only Needed Columns & Paginate:** Avoid unbounded `->get()` on large tables; use `->paginate()` for list endpoints and constrain eager-loaded columns when appropriate (e.g., `with('department:id,name')`).
- **Use Aggregates Efficiently:** Use `withCount(...)`, `withSum(...)`, or database-level aggregates instead of loading full collections just to count or sum records in PHP.

## Scramble API Docs Rules (Mandatory for Every Endpoint)
To ensure all endpoints are automatically and accurately documented by **Dedoc Scramble** without excessive manual configuration:
1. **Route Grouping:** Group API routes by access level (`public`, `ess`/`employee`, `admin`) in `routes/api.php` using `Route::prefix(...)` and explicit middleware (`auth:sanctum`, role checks).
2. **FormRequest Required:** Every `POST`, `PUT`, `PATCH` endpoint (and `GET` endpoints with complex filters/query parameters) **must** use a dedicated `FormRequest` with explicit validation rules in `rules()`. Do not use `$request->validate(...)` inside controllers.
3. **API Resource Required:** All JSON responses **must** be returned through a `JsonResource` or `AnonymousResourceCollection` (`Resource::collection(...)`). Do not return raw arrays via `response()->json([...])` for model data.
4. **Explicit Return Types & Type Hints:**
   - Add PHP parameter type hints and explicit return types to every controller method (e.g., `public function show(Employee $employee): EmployeeResource`).
   - For list/paginated endpoints, use `->paginate()` and return `NameResource::collection($data)`.
   - Inside `JsonResource::toArray()`, use clear attribute access/casting, and add `@property` PHPDocs on Models or `@mixin Model` on Resources when needed so Scramble can infer field types accurately.
5. **Concise PHPDoc for Business Context:** Add a 1–2 line PHPDoc above controller methods to describe the endpoint's purpose and any special HTTP status codes (e.g., `422`, `403`) that may not be automatically inferred.
6. **Consistent HTTP Status Codes:**
   - Create: `201 Created`
   - Read/Update: `200 OK`
   - Delete: `204 No Content` or `200 OK` with a structured message.

## Task Completion Checklist
Before marking a task as complete, verify that:
- [ ] No files or changes exist outside the task scope.
- [ ] Every new endpoint includes a `FormRequest`, `JsonResource`, and explicit return type.
- [ ] All queries are free of N+1 issues (eager loading with `with()`/`load()` and `whenLoaded()` in resources).
- [ ] Migrations/queries are verified against PostgreSQL 18 (via `vendor/bin/sail artisan migrate:status` / MCP).
- [ ] There are no syntax errors or regressions (relevant `vendor/bin/sail artisan route:list` / `vendor/bin/sail artisan test` pass).
- [ ] Summarize only: **what changed**, **verification commands run**, and **the results**.
</laravel-boost-guidelines>

# Storage & Disk I/O Optimization Rules

To minimize excessive disk writes (SSD wear) and avoid unnecessary file operations, strictly follow these rules:

1. **Targeted File Edits Only:** Never rewrite an entire file if only a small section needs changes. Always use partial edits, diff patches, or targeted line replacements.
2. **Avoid Redundant Logging & Temp Files:** Do not create temporary debug files, log dumps, or backup copies (e.g., `.bak`, `test_output.txt`) in the workspace unless explicitly requested. Output debugging info directly to stdout/console instead.
3. **Exclude Heavy Directories:** Never scan, read, or index `node_modules/`, `vendor/`, `.git/`, `storage/logs/`, `dist/`, or `build/` directories.
4. **Prevent Infinite Loops:** If a command, test, or build fails twice with the exact same error, stop immediately. Summarize the error and ask for guidance rather than retrying repeatedly.
5. **Batch Operations:** Group related code changes together before running tests, linters, or build commands, rather than triggering heavy disk-writing processes after every single line edit.
6. **Clean Up:** If creating temporary files is strictly necessary to verify a solution, delete them immediately after verification.
