# My Coder WebApp — Agent Ground Truth

## Stack & Layout
- **Role:** Multi-model AI orchestration platform built on CodeIgniter 4 and MySQL 8.4 (concurrent dispatch across up to 6 BYOK AI worker slots).
- **Layout:** `app/` (CodeIgniter 4 application), `public/`, `scripts/deploy.sh`, `docs/` (`mkdocs.yml`), `Dockerfile`, `docker-compose.yml`.

## System Boundaries
- **Core Services (`docker-compose.yml`):** `coder-webapp` (CodeIgniter 4 web app, image `coder-image-webapp:latest`), `mysql` (`coder-mysql`), `dozzle` (`coder-dozzle`) on `coder-network`.
- **BYOK Security:** Provider API keys (Gemini, OpenAI, DeepSeek, Grok, etc.) must be stored encrypted and never logged or returned in plaintext responses.

## Verification Commands (Run Before Finishing)
- **PHP / CI4:** `composer validate --no-check-publish`, `php -l` on modified files, `./vendor/bin/phpunit` (when `tests/` exists)
- **Infra & Docs:** `docker compose config --quiet` and `mkdocs build --strict`

## Repo-Specific Constraints
- Never commit `.env`, API keys, `vendor/`, or `writable/` logs/cache.
