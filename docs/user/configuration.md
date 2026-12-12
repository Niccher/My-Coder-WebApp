# User Guide: Configuration Reference

## How Secrets & Configuration Work

**My Coder WebApp** separates configuration into three clear layers:

1. **Template (`.env.example`)** — Committed to Git with safe placeholders only (never real passwords or keys).
2. **Infrastructure Secrets (`.env`, `chmod 600`, gitignored)** — Automatically created and populated by `bash scripts/deploy.sh`:
   - `MYSQL_ROOT_PASSWORD` & `database.default.password` use the dynamic pattern `<container_name>_YYYY_MM_DD_<8-char-random-hex>` (e.g., `shared-mysql_2026_12_12_a9f3c21b`). Re-running `deploy.sh` preserves existing credentials so your initialized `mysql-data` volume stays accessible.
   - `encryption.key` uses a cryptographically random 256-bit `hex2bin:` key (`openssl rand -hex 32`) required by CodeIgniter 4 `AES-256-CTR`.
3. **AI Provider API Keys (MySQL `user_settings`)** — Frontier model keys (Gemini, OpenAI, DeepSeek, Grok, Kimi, MiniMax, Groq, OpenRouter) are **never stored in `.env`**. Each user enters their own keys in the web UI (**Settings**), where they are encrypted at rest per user with `encryption.key`.

---

## Environment Variables (`.env`)

| Variable | Default / Generated Value | Purpose |
|---|---|---|
| `MYSQL_ROOT_PASSWORD` | Auto-generated (`shared-mysql_YYYY_MM_DD_<8hex>`) | Root password consumed by `docker-compose.yml` for `shared-mysql` and `my-coder-webapp` |
| `MYSQL_BIND_IP` | `127.0.0.1` | Host interface for MySQL port `3306` (`127.0.0.1` prevents external LAN/WAN exposure) |
| `DOZZLE_BIND_IP` | `0.0.0.0` | Host interface for Dozzle port `8080` (set to `127.0.0.1` in production to restrict to localhost/VPN) |
| `CI_ENVIRONMENT` | `production` | `production` (disables debugbar & `/debug/*`) or `development` |
| `app.baseURL` | `http://localhost/` | Public base URL of the web application (auto-synced by `deploy.sh`) |
| `app.forceGlobalSecureRequests` | `false` | Set `true` when serving behind HTTPS/TLS |
| `database.default.hostname` | `mysql` | Hostname of the MySQL container (`mysql` in Docker, `127.0.0.1` natively) |
| `database.default.database` | `db_my_coder` | Application database name |
| `database.default.username` | `root` | Database username |
| `database.default.password` | Synced with `MYSQL_ROOT_PASSWORD` | Database password used by CodeIgniter 4 |
| `database.default.port` | `3306` | MySQL internal port |
| `encryption.key` | Auto-generated (`hex2bin:...`) | 256-bit key used to encrypt user AI API keys at rest (`AES-256-CTR`) |
| `AUTH_SEND_EMAIL_ON_REGISTER` | `false` | Set `true` to require email verification on new registrations |
