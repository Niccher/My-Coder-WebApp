# My-Coder-WebApp (Multi-Model AI Orchestration Platform)

A self-hosted multi-model AI coding and research workspace built on **PHP 8.4**, **CodeIgniter 4**, **CodeIgniter Shield**, and **MySQL 8.4**. Send one prompt concurrently across up to **6 AI worker slots** (OpenAI, Anthropic Claude, Google Gemini, DeepSeek, Grok, Kimi, MiniMax, Groq, OpenRouter, or Custom/Local Ollama, LM Studio & vLLM — Bring Your Own API Key) via PHP `curl_multi`, and have a **7th Master Model** compare, critique, and synthesize those responses into one authoritative answer.

| Attribute | Value |
| :--- | :--- |
| **Repository** | `My-Coder-WebApp` |
| **Backend & Auth** | PHP `8.4` (Apache 2.4), CodeIgniter 4, CodeIgniter Shield (`SessionAuth`, `TokenAuth`, `ChainAuth`, `JWTAuth`) |
| **Frontend Workspace** | Vanilla JS, `marked.js`, `DOMPurify`, `Prism.js`, `KaTeX`, `Mermaid.js`, Sandboxed Artifact Drawer |
| **Database & Logs** | MySQL `8.4` (`db_my_coder`, `utf8mb4`), Dozzle `v8.12.2` |
| **Container Runtime** | 3 Docker containers on `hosts-shared-network` (`docker-compose.yml`) |
| **Target Scale** | Personal, family, or small dev teams (`1`–`20` users out of the box) with Docker scaling path |
| **Git History** | `34` commits (`2026-04-01` to `2026-12-13`), active branch `dev` |
| **Branches** | `master`, `dev` |
| **License** | MIT License ([`LICENSE`](LICENSE)) |

---

## 1. The Problem & Final Goal

When debugging a subtle concurrency bug or comparing architectural designs, relying on a single LLM often means copying the same prompt across four browser tabs, comparing answers by eye, and paying multiple overlapping web subscriptions when you already have pay-as-you-go API keys.

**My-Coder-WebApp** started on `2026-04-01` (commit `9cdea1f`: *"Base C14 shell."*) and evolved across `34` commits through `2026-12-13` (commit `c4d385f`) with four clear engineering goals:

1. **Concurrent 6-slot fan-out + 7th Master synthesis:** Dispatch a single prompt in parallel via PHP `curl_multi` across up to 6 BYOK provider slots, then pass the collected answers to a 7th Master Model to spot contradictions and produce a single synthesized response.
2. **Strict per-user BYOK key encryption:** Store provider API keys encrypted at rest in MySQL per user (`AES-256-CTR` + `SHA512` HMAC), decrypting them only in memory per outbound request—never inside `.env` and never returned in plaintext responses.
3. **Organized multi-tenant workspace:** Give each authenticated Shield user isolated conversations, folders, reusable system-prompt personas, and configurable history limits scoped strictly to `auth()->id()`.
4. **Zero-friction secure bootstrap:** Let `scripts/deploy.sh` generate unique per-installation MySQL passwords and a 256-bit `hex2bin:` `encryption.key` inside a `chmod 600` `.env`, run migrations, and verify health in one command.

### Key Capabilities at a Glance

| Capability | Implementation Details | Status |
| :--- | :--- | :---: |
| **6-Slot Parallel AI Fan-Out** | PHP `curl_multi` sends one prompt concurrently to up to 6 configured cloud or local provider slots | Implemented |
| **7th Master Model Synthesis** | Compares, critiques, and merges worker responses into a single authoritative answer (toggleable in composer) | Implemented |
| **Grid, Tabs & Diff Workspace** | Switch between Auto/2-Col/3-Col Split Grid, Tabs, and line-by-line LCS Diff view across any two models or Master | Implemented |
| **Live Artifact / Preview Drawer** | Slide-out sandboxed `srcdoc` preview pane for HTML/CSS/JS/SVG, plus inline & drawer Mermaid diagrams and KaTeX math | Implemented |
| **Collapsible Reasoning Traces** | Captures native `reasoning_content`, Gemini thoughts, Anthropic thinking, and `<think>` tags into `"Thought for X.Xs"` accordions | Implemented |
| **Command Palette (`Ctrl+K`) & Slash Prompts** | Fuzzy quick-switcher for chats, personas, models, and `/review`, `/refactor`, `/tests`, `/fix` templates; zero native browser dialogs | Implemented |
| **Live Model Discovery & Per-Slot Tuning** | Queries provider `/models` endpoints (with Ollama `/api/tags` & custom model ID fallback) + per-slot temperature, max tokens & reasoning effort | Implemented |
| **Per-User Encrypted BYOK Keys** | Keys saved in **Settings** are encrypted per user (`AES-256-CTR`) in `user_settings` — never in `.env` | Implemented |
| **Strict Multi-Tenant Isolation** | Every `/api/v1/*` query enforces `where('user_id', auth()->id())` via CodeIgniter Shield | Implemented |
| **Dynamic Secret Bootstrap** | `scripts/deploy.sh` auto-generates unique MySQL credentials + 256-bit `encryption.key` (`chmod 600`) | Implemented |

---

## 2. System Architecture

`My-Coder-WebApp` runs a compact 3-container Docker Compose stack on `hosts-shared-network`. The Apache + PHP 8.4 container (`my-coder-webapp`) terminates browser traffic on port `80`, persists tenant data in `shared-mysql` (`127.0.0.1:3306`), and dispatches outbound HTTPS fan-out calls directly to each user's configured frontier AI providers.

```mermaid
flowchart LR
    Browser["User Browser (Multi-Tab Chat, Folders, Personas, DOMPurify, Prism.js)"] -->|"HTTP and /api/v1/* (:80)"| WebApp["my-coder-webapp (PHP 8.4 Apache, CodeIgniter 4, Shield Auth, curl_multi)"]

    subgraph DockerStack["Docker Bridge Network (hosts-shared-network)"]
        WebApp -->|"MySQLi :3306"| MySQL["shared-mysql (MySQL 8.4 db_my_coder on 127.0.0.1:3306)"]
        MySQL -->|"Encrypted Keys and History"| WebApp
        Dozzle["shared-dozzle (Dozzle v8.12.2 on Port 8080)"]
    end

    subgraph FrontierAPIs["External & Local AI APIs (BYOK HTTPS / Local HTTP)"]
        Workers["6 Parallel Worker Slots (OpenAI, Anthropic, Gemini, DeepSeek, Grok, Kimi, MiniMax, Groq, OpenRouter, Ollama/Local)"]
        Master["7th Master Synthesis Model"]
    end

    WebApp -->|"Concurrent curl_multi HTTPS Fan-Out"| Workers
    Workers -->|"Parallel Model Responses"| WebApp
    WebApp -->|"Synthesis Prompt + Worker Outputs"| Master
    Master -->|"Authoritative Comparison and Synthesis"| WebApp
```

---

## 3. Containers/Modules & Integration

| Container / Layer | Image / Core Files | Port / Binding | Persistence & Health | Role |
| :--- | :--- | :--- | :--- | :--- |
| **`my-coder-webapp`** | `Dockerfile` (`my-coder-webapp:latest`, PHP 8.4 Apache) | Host `80:80` | Bind mount `.:/var/www/html` + isolated `/var/www/html/vendor`; `depends_on: mysql (healthy)` | Serves Web UI, Shield auth, `/api/v1/*` REST API, `curl_multi` fan-out, and `AES-256-CTR` encryption |
| **`shared-mysql`** | `mysql:8.4` | `${MYSQL_BIND_IP:-127.0.0.1}:3306:3306` | `mysql-data` volume; `mysqladmin ping` + `SELECT 1` on `db_my_coder` (`5s` interval) | Persists Shield users, `user_settings`, `conversations`, `messages`, `personas`, and `folders` |
| **`shared-dozzle`** | `amir20/dozzle:v8.12.2` | `${DOZZLE_BIND_IP:-0.0.0.0}:8080:8080` | Read-only `/var/run/docker.sock` mount | Live browser container log viewer (`restart: unless-stopped`) |
| **API Controllers** | `ChatController`, `ConversationsController`, `FoldersController`, `PersonasController`, `SettingsController`, `UserController` | `/api/v1/*` | Scoped by `auth()->id()` + global CSRF + `secureheaders` | Handles chat execution, paginated search, folder management, persona defaults, and encrypted settings |
| **Frontend Workspace** | `public/`, `app/Views/`, `marked.js`, `DOMPurify`, `Prism.js` | Browser client | Renders sanitized Markdown and syntax-highlighted code blocks | Multi-tab model comparison, folder sidebar, persona selector, Settings modal |

---

## 4. How It Works Under the Hood

### 4.1 6-Slot Concurrent Fan-Out & 7th Master Synthesis
When a user submits a coding prompt, `ChatController` loads the authenticated user's enabled model slots (up to 6 worker slots plus the 7th Master slot added in commit `0c925b9`), decrypts each provider API key in memory using CodeIgniter's `AES-256-CTR` OpenSSL encrypter (`app/Config/Encryption.php`), and dispatches all worker HTTP requests concurrently via PHP `curl_multi`. Once worker outputs return, the 7th Master Model receives the prompt and worker answers to synthesize a final comparison, while every model reply is stored in `messages` linked to the conversation.

### 4.2 Strict Multi-Tenant Data Isolation (`auth()->id()`)
Every REST endpoint enforces ownership directly in SQL queries rather than trusting client-supplied IDs:
- `ConversationsController::listPaginated()` joins `messages` with `GROUP_CONCAT(DISTINCT messages.model_name)` filtered by `conversations.user_id = auth()->id()`, supporting `page` and `search` parameters.
- `ConversationsController::show($id)` accepts either numeric `id` or string `uuid`, joining `personas` while strictly requiring `conversations.user_id = $userId`.
- `FoldersController::delete(int $id)` verifies folder ownership first, safely unlinks child conversations (`folder_id => null`) strictly for `$userId`, and then deletes the folder.
- `PersonasController::save()` enforces required `name` and `instructions` (`422`), clears prior defaults via `$model->clearDefaults($userId)` when `is_default` is toggled, and checks ownership before updates or deletes.

### 4.3 Security & Filter Pipeline (`app/Config/Filters.php`)
CodeIgniter 4 enforces global `csrf` on incoming requests and `secureheaders` on outgoing responses, paired with Shield filter aliases (`session`, `tokens`, `hmac`, `chain`, `auth-rates`, `group`, `permission`, `force-reset`, `jwt`) and framework required filters (`forcehttps`, `pagecache`, `performance`, `toolbar`). Frontend Markdown output passes through `DOMPurify` before rendering with `Prism.js` to block XSS from untrusted model output.

### 4.4 REST API Endpoints Reference (`/api/v1/*`)

| Endpoint | Controller & Method | Auth & Isolation | Purpose |
| :--- | :--- | :--- | :--- |
| `POST /api/v1/chat` | `Api/ChatController` | Shield `auth()->id()` + CSRF | Runs 6-slot `curl_multi` fan-out and 7th Master synthesis |
| `GET /api/v1/conversations` | `ConversationsController::index()` | `where('user_id', auth()->id())` | Lists sidebar conversations for the signed-in user |
| `GET /api/v1/conversations/paginated` | `ConversationsController::listPaginated()` | `where('user_id', auth()->id())` | Paginated search (`page`, `search`) with `GROUP_CONCAT` model badges |
| `GET /api/v1/conversations/{id}` | `ConversationsController::show($id)` | Numeric ID or UUID + `user_id` | Returns a conversation, linked persona name, and messages |
| `GET /api/v1/folders` | `FoldersController::index()` | `where('user_id', auth()->id())` | Lists all folders owned by the authenticated user |
| `POST/PUT /api/v1/folders[/{id}]` | `FoldersController::save(?int $id)` | `user_id` ownership check | Creates or renames a folder (`422` on empty name) |
| `DELETE /api/v1/folders/{id}` | `FoldersController::delete(int $id)` | `user_id` ownership check | Unlinks conversations (`folder_id => null`) and deletes folder |
| `GET /api/v1/personas` | `PersonasController::index()` | `where('user_id', auth()->id())` | Lists custom system-prompt personas for the user |
| `POST/PUT /api/v1/personas[/{id}]` | `PersonasController::save(?int $id)` | `user_id` ownership check | Creates/updates persona; clears prior defaults when `is_default` is set |
| `DELETE /api/v1/personas/{id}` | `PersonasController::delete(int $id)` | `user_id` ownership check | Deletes a custom persona strictly for the owning user |
| `GET/POST/PUT/PATCH /api/v1/settings` | `SettingsController` | Shield `auth()->id()` | Manages encrypted BYOK keys, `base_url`, model slots, and per-slot tuning (`temperature`, `max_tokens`, `reasoning_effort`, `history_limit`) |
| `PATCH /api/v1/settings/slot/{slot}/toggle` | `SettingsController::toggleSlot()` | Shield `auth()->id()` | Persists quick mute/unmute toggles for worker slots 1–6 and Master slot 7 from the composer |
| `POST /api/v1/models/discover` | `SettingsController::discoverModels()` | Shield `auth()->id()` | Queries a provider's live `/models` endpoint (or Ollama `/api/tags`) with curated fallback |
| `POST/PUT/PATCH /api/v1/user/profile` | `UserController::updateProfile()` | Shield `auth()->id()` | Updates display name, bio, and avatar |

### 4.5 Database Schema & Chronological Migrations (`db_my_coder`)
MySQL 8.4 runs with `utf8mb4` / `utf8mb4_general_ci` and strict SQL mode (`STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION`). `entrypoint.sh` applies all migrations automatically on startup:

| Migration File | Schema Change |
| :--- | :--- |
| `2020-12-28-223112` .. `223118` | CodeIgniter Shield users, identities, logins, token logins, remember tokens, groups, permissions |
| `2026-04-04-000001_CreateUserSettingsTable.php` | Per-user encrypted BYOK provider keys and model slot settings |
| `2026-04-04-000002_CreateConversationsTable.php` | Multi-tenant conversation threads scoped by `user_id` |
| `2026-04-04-000003_CreateMessagesTable.php` | User prompts, parallel AI worker replies, and 7th Master synthesis messages |
| `2026-04-04-160006_AddUuidToConversations.php` | Adds non-sequential `uuid` identifiers to conversations |
| `2026-04-06-000001_CreatePersonasTable.php` | Reusable per-user system-prompt personas (`is_default` support) |
| `2026-04-06-000002_AddPersonaIdToConversations.php` | Links conversations to an active persona |
| `2026-04-10-000001_AddHistoryLimitToUserSettings.php` | Configurable conversation context window limit per user |
| `2026-05-09-080000_CreateFoldersTable.php` | Per-user folders for organizing conversation threads |
| `2026-12-22-000001_AddSlotTuningAndEndpointToUserSettings.php` | Adds `base_url`, `temperature`, `max_tokens`, `reasoning_effort`, and `is_enabled` to `user_settings` |
| `2026-12-22-000002_AddReasoningToMessages.php` | Adds `reasoning` trace and `reasoning_ms` duration columns to `messages` |

### 4.6 Per-User Encryption & Multi-Tenant Ownership Snippet
```php
// app/Controllers/Api/FoldersController.php — verify ownership before mutating
$folder = $folderModel->where('id', $id)->where('user_id', $userId)->first();
if (!$folder) {
    return $this->failNotFound('Folder not found.');
}
$db->table('conversations')
    ->where('folder_id', $id)
    ->where('user_id', $userId)
    ->update(['folder_id' => null]);
$folderModel->delete($id);
```

### 4.7 Supported BYOK Cloud & Local AI Providers
Users configure any mix of up to 6 parallel worker slots plus a 7th Master Synthesis Model inside **Settings**, managed through `App\Libraries\ProviderRegistry`:
- **Cloud Providers:** **OpenAI**, **Anthropic (Claude)**, **Google Gemini**, **DeepSeek**, **xAI Grok**, **Kimi (Moonshot)**, **MiniMax**, **Groq**, and **OpenRouter**.
- **Custom / Local OpenAI-Compatible:** **Ollama**, **LM Studio**, **vLLM**, or any OpenAI-compatible server via configurable `base_url` (API key optional).
- **Live Model Discovery & Per-Slot Tuning:** Click the refresh button on any slot to fetch live model IDs from the provider's `/models` endpoint (with custom model ID override), and tune `temperature`, `max_tokens`, `reasoning_effort` (`low`/`medium`/`high`), and `history_limit` per slot.
- Keys are encrypted via OpenSSL `AES-256-CTR` + `SHA512` HMAC (`app/Config/Encryption.php`) using the 256-bit `encryption.key` generated into `.env` by `scripts/deploy.sh`, and are never printed in logs or returned in plaintext JSON responses.

### 4.8 Automated 13-Stage Bootstrap (`scripts/deploy.sh` & `entrypoint.sh`)
Running `bash scripts/deploy.sh` handles fresh setup and idempotent re-deployments without overwriting active credentials:
- Detects the host IP address and initializes `.env` from `.env.example` with `chmod 600` permissions.
- Generates a unique MySQL password (`<container>_YYYY_MM_DD_<8hex>`) and a 256-bit `hex2bin:` `encryption.key` on first run while preserving existing values on re-run.
- Builds `my-coder-webapp:latest`, brings up `shared-mysql`, waits for the `mysqladmin ping` + `SELECT 1` healthcheck on `db_my_coder`, enforces `writable/` permissions, executes CodeIgniter migrations in `entrypoint.sh`, and probes HTTP readiness.

### 4.9 Frontend Rendering, Workspace Views & Artifact Sandboxing
The browser workspace avoids heavy bundler build steps by using modular Vanilla JS paired with focused client libraries:
- **`marked.js`, `DOMPurify` & `Prism.js`:** Parses and sanitizes Markdown from all worker slots and the Master model, with language-aware syntax highlighting and one-click code copy/preview.
- **Grid, Tabs & Diff Modes:** Switch any multi-model turn between Auto/2-Col/3-Col Split Grid, Tabs, or a zero-dependency line-by-line LCS Diff view comparing any two models or Master synthesis.
- **Sandboxed Artifact Drawer, `Mermaid.js` & `KaTeX`:** Renders HTML/CSS/JS/SVG inside a `sandbox="allow-scripts"` `srcdoc` iframe alongside inline and drawer Mermaid diagrams and KaTeX math.
- **Reasoning Accordions, `Ctrl+K` Palette & Quick Slot Toggles:** Displays captured reasoning traces in collapsible `"Thought for X.Xs"` accordions, provides a `Ctrl+K` quick-switcher with `/review`–`/docs` slash prompts and modal dialogs, and lets users mute/unmute worker slots and the Master evaluator directly from the composer.

---

## 5. Repository Structure & Git Branches

```text
My-Coder-WebApp/
├── app/
│   ├── Config/                              # Auth, AuthGroups, AuthToken, Database, Encryption, Filters, Routes
│   ├── Controllers/
│   │   ├── Api/                             # ChatController, ConversationsController, FoldersController,
│   │   │                                    # PersonasController, SettingsController, UserController
│   │   ├── Chat.php                         # Main chat workspace controller
│   │   └── Landing.php                      # Landing & architecture overview page
│   ├── Database/Migrations/                 # Shield tables + user_settings (tuning/base_url), conversations,
│   │                                        # messages (reasoning), uuid, personas, history_limit, folders
│   ├── Libraries/ProviderRegistry.php       # Canonical 10-provider catalog, model ID resolution & live /models discovery
│   ├── Models/                              # Auth/, ConversationModel, FolderModel, MessageModel, PersonaModel
│   └── Views/                               # Workspace, Settings, Artifact Drawer, Command Palette, Landing templates
├── docs/                                    # Architecture, threat model, OpenAPI spec (openapi.yaml), ADRs
├── public/                                  # Webroot, Vanilla JS frontend, assets
├── scripts/deploy.sh                        # 13-stage bootstrap, secret generation, migrations & healthcheck
├── system/                                  # CodeIgniter 4 framework system core
├── tests/unit/                              # HealthAndConfigTest.php & ProviderAndReasoningTest.php
├── Dockerfile                               # PHP 8.4 Apache image
├── docker-compose.yml                       # 3-container orchestration on hosts-shared-network
├── entrypoint.sh                            # Container entrypoint (runs migrations & permissions)
├── AGENTS.md                                # Ground-truth boundaries & verification commands
├── CONTRIBUTING.md                          # Contributor workflow & branch policy
└── mkdocs.yml                               # MkDocs documentation build configuration
```

### Git Branching Model

| Branch | Purpose |
| :--- | :--- |
| `dev` | Active development and staging branch (`HEAD` at `c4d385f`). Open all Pull Requests against `dev`. |
| `master` | Stable release and tagged production branch promoted from `dev`. |

---

## 6. Prerequisites & Configuration

### Prerequisites
- **Git**, **Docker Engine 24+**, and **Docker Compose v2**
- *(Optional)* Native PHP `8.4`, Composer 2, and MySQL `8.4` for host-based development

### Configuration & Environment Variables

| Setting / Variable | Location | Purpose |
| :--- | :--- | :--- |
| `MYSQL_ROOT_PASSWORD` | `.env` (auto-generated by `deploy.sh`, `chmod 600`) | Required by `docker-compose.yml` (`${MYSQL_ROOT_PASSWORD:?...}`) for `shared-mysql` & CI4 |
| `encryption.key` | `.env` (auto-generated 256-bit `hex2bin:`) | Master OpenSSL `AES-256-CTR` key encrypting per-user AI API keys in MySQL |
| `MYSQL_BIND_IP` | `.env` (default `127.0.0.1`) | Host bind interface for MySQL port `3306` (loopback-only by default) |
| `DOZZLE_BIND_IP` | `.env` (default `0.0.0.0`) | Host bind interface for Dozzle log viewer port `8080` |
| **AI Provider API Keys** | Web **Settings** UI (stored encrypted in MySQL) | **Never** stored in `.env` or Git; decrypted only in memory during `curl_multi` calls |

---

## 7. Running Locally

```bash
# 1. Clone the repository
git clone https://github.com/Niccher/My-Coder-WebApp.git
cd My-Coder-WebApp

# 2. Generate .env secrets, build containers, run migrations, and verify health
bash scripts/deploy.sh
```

`scripts/deploy.sh` detects your host IP, copies `.env.example` -> `.env` (`chmod 600`), creates unique infrastructure credentials (`<container>_YYYY_MM_DD_<8hex>` for MySQL plus a 256-bit `hex2bin:` `encryption.key`), boots all 3 containers, runs migrations in `entrypoint.sh`, and probes readiness. Re-running `deploy.sh` preserves existing credentials safely.

### Endpoints Once Running

| Service | URL / Port | Notes |
| :--- | :--- | :--- |
| **Web Workspace & API** | `http://localhost` (Port `80`) | Register at `/register`, add BYOK provider keys in **Settings**, start prompting |
| **MySQL Database** | `127.0.0.1:3306` | `db_my_coder` persisted in `mysql-data` volume |
| **Dozzle Log Viewer** | `http://localhost:8080` | Live container logs (`amir20/dozzle:v8.12.2`) |

Stop containers cleanly while keeping database data intact:

```bash
docker compose down
```

---

## 8. Production Deployment & Operations

- **Loopback Database Binding:** `shared-mysql` binds to `127.0.0.1:3306` by default so the database is never exposed to public interfaces. Lock `DOZZLE_BIND_IP=127.0.0.1` in production or place Dozzle behind an authenticated reverse proxy.
- **Vendor Preservation:** `docker-compose.yml` declares an anonymous volume at `/var/www/html/vendor` alongside the source bind mount so container-installed Composer dependencies stay intact (commit `bba25fa`).
- **Scaling Path:** Built for `1`–`20` users on a single host out of the box, with a documented scaling trajectory in `docs/architecture/overview.md` (vertical resource tuning -> multi-replica PHP workers + Redis sessions + external object storage).

### Recent Milestone Commits (`dev`)

| Date | Commit | Summary |
| :--- | :--- | :--- |
| `2026-12-13` | `c4d385f` | Add `AGENTS.md`, pin Dozzle (`v8.12.2`), add baseline PHPUnit tests, expand README |
| `2026-12-12` | `2cc7100` | Add dynamic secret generation, harden containers, document scaling & governance |
| `2026-12-11` | `0c925b9` | Add `FolderModel`, custom Shield `UserModel`, 7-slot support, harden routes |
| `2026-10-22` | `bba25fa` | Untrack `vendor/`, preserve container vendor volume, restore page scrolling |
| `2026-10-22` | `087a27b` | Restore migration execution in `entrypoint.sh`, purge legacy credentials |

---

## 9. Testing & Troubleshooting

### Verification & Quality Gate Commands

```bash
# Validate Composer manifest & PHP syntax across app/ and tests/
composer validate --no-check-publish
find app tests -name '*.php' -print0 | xargs -0 -r -n1 php -l

# Run PHPUnit unit suite (includes tests/unit/HealthAndConfigTest.php)
./vendor/bin/phpunit

# Validate Docker Compose config and strict MkDocs documentation build
docker compose config --quiet
mkdocs build --strict
```

### Troubleshooting Quick Reference

| Symptom | Likely Cause | Fix |
| :--- | :--- | :--- |
| **Port `80` or `8080` already in use** | Another web server or log viewer is bound on the host | Inspect with `sudo lsof -i :80` and stop the conflicting service or remap ports |
| **Compose refuses to start with `MYSQL_ROOT_PASSWORD` error** | `.env` not initialized yet | Run `bash scripts/deploy.sh` first so `.env` credentials are generated |
| **MySQL auth mismatch after re-deploy** | `.env` password differs from existing `mysql-data` volume | Check `docker compose logs mysql` and match `.env` to the existing volume password |
| **Permission denied on `writable/`** | Volume ownership drift on host | Run `docker compose exec my-coder chown -R www-data:www-data /var/www/html/writable` |

---

## 10. Companion Repositories & License

`My-Coder-WebApp` is a standalone, self-hosted web platform with no separate mobile companion repository.

### Engineering Documentation & Governance Map

| Audience / Topic | Document |
| :--- | :--- |
| **Engineers (Start Here)** | [`docs/README.md`](docs/README.md) & [`AGENTS.md`](AGENTS.md) |
| **Architecture & Scaling Path** | `docs/architecture/overview.md` |
| **Threat Model & BYOK Privacy** | `docs/architecture/threat-model.md` |
| **REST API Contract (OpenAPI)** | `docs/api/openapi.yaml` |
| **Local Dev & User Guides** | `docs/engineering/local-development.md`, `docs/user/configuration.md`, `docs/user/troubleshooting.md` |
| **Governance & PR Workflow** | [`CONTRIBUTING.md`](CONTRIBUTING.md) (`dev` -> `master` workflow) |

**License:** Released under the [MIT License](LICENSE).
