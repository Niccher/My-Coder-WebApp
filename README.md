# My Coder WebApp

[![PHP](https://img.shields.io/badge/PHP-8.4-777BB4?style=for-the-badge&logo=php&logoColor=white)](composer.json)
[![CodeIgniter 4](https://img.shields.io/badge/CodeIgniter-4.x-EF4223?style=for-the-badge&logo=codeigniter&logoColor=white)](composer.json)
[![MySQL](https://img.shields.io/badge/MySQL-8.4-4479A1?style=for-the-badge&logo=mysql&logoColor=white)](docker-compose.yml)
[![Docker](https://img.shields.io/badge/Docker-Compose-2496ED?style=for-the-badge&logo=docker&logoColor=white)](docker-compose.yml)
[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg?style=for-the-badge)](LICENSE)

A multi-model AI orchestration platform built on **CodeIgniter 4** and **MySQL 8.4**. Dispatch a single prompt concurrently across up to **6 frontier AI worker slots** (Gemini, DeepSeek, Grok, OpenAI, Kimi, MiniMax, Groq, OpenRouter — Bring Your Own API Key) and receive an authoritative comparison and synthesis from a **7th Master Model**.

> **Status: Work in Progress (Hobby Project, Built to Scale)**  
> Built for small groups (**1–20 users** such as personal, family, or small dev teams) out of the box, with a clear Docker scaling path (vertical resource tuning → multi-replica + Redis + object storage) and strict per-user data isolation. **Fellow coders are warmly welcome** — see [CONTRIBUTING.md](CONTRIBUTING.md) to help build features, expand tests, or fix bugs!

**If you only need to deploy and run the system, this page is enough.**  
Software engineers & contributors: see [docs/README.md](docs/README.md) and [AGENTS.md](AGENTS.md).

---

## Key Capabilities & Feature Matrix

| Capability | Details | Status |
| :--- | :--- | :---: |
| **6-Slot Parallel AI Fan-Out** | Dispatches one prompt concurrently via PHP `curl_multi` across up to 6 BYOK frontier AI provider slots | Implemented |
| **7th Master Model Synthesis** | Compares, critiques, and synthesizes worker responses into a single authoritative answer | Implemented |
| **Encrypted Per-User BYOK Keys** | Provider API keys entered in **Settings** are encrypted at rest per user in MySQL (`AES-256-CTR`) — never stored in `.env` | Implemented |
| **Multi-Tab Workspace UI** | Conversations, folders, reusable personas, Markdown rendering (`marked.js` + `DOMPurify`), and `Prism.js` code highlighting | Implemented |
| **Strict Multi-Tenant Isolation** | Shield authentication scopes every `/api/v1/*` query to `auth()->id()` so tenant chats and keys never mix | Implemented |
| **Dynamic Secret Bootstrap** | `scripts/deploy.sh` generates unique MySQL passwords and a 256-bit `encryption.key` into git-ignored `.env` (`chmod 600`) | Implemented |

---

## High-Level Architecture

```mermaid
flowchart LR
    User["User Browser\nMulti-Tab Chat · Folders · Personas"] --> Web["my-coder-webapp (:80)\nPHP 8.4 Apache + CodeIgniter 4\nShield Auth · parallel curl_multi · AES-256-CTR"]

    subgraph LocalStack["Docker Bridge Network (hosts-shared-network)"]
        Web <-->|"MySQLi :3306"| MySQL[("shared-mysql (127.0.0.1:3306)\nMySQL 8.4 · db_my_coder")]
    end

    subgraph Providers["External Frontier AI APIs (BYOK HTTPS)"]
        P1["6 Parallel Worker Slots\n(Gemini · DeepSeek · Grok · OpenAI\nKimi · MiniMax · Groq · OpenRouter)"]
        P2["7th Master Synthesis Model"]
    end

    Web -- "Concurrent HTTPS Fan-Out" --> P1
    Web -- "Synthesis Request" --> P2
```

- **`my-coder-webapp` (`:80`)**: Serves the web UI and `/api/v1/*`, connects to `shared-mysql` (`mysql:3306`) over `hosts-shared-network`, and fans out concurrent HTTPS calls using each user's decrypted in-memory keys.
- **`shared-mysql` (`127.0.0.1:3306`)**: Persists users, conversations, folders, personas, messages, and encrypted model slots in the `mysql-data` volume with a startup healthcheck before migrations run.

---

## Tech Stack Summary

| Layer | Technology | Role |
| :--- | :--- | :--- |
| **Backend & API** | PHP 8.4, CodeIgniter 4, Shield Auth | Session/CSRF auth, `/api/v1/*` REST API, `curl_multi` parallel dispatch, AES-256-CTR encryption |
| **Frontend** | Vanilla JS, `marked.js`, `DOMPurify`, `Prism.js` | Multi-tab chat UI, folders, personas, sanitized Markdown & syntax highlighting |
| **Database** | MySQL 8.4 (`shared-mysql`) | Persistent relational storage (`db_my_coder`) bound to `127.0.0.1:3306` |
| **Observability** | Dozzle (`v8.12.2`, `shared-dozzle`) | Real-time browser container log viewer via read-only Docker socket |
| **Runtime** | Apache 2.4 + Docker Compose v2 | 3-container stack on `hosts-shared-network` with `restart: unless-stopped` |

---

## Prerequisites

- **Git**, **Docker Engine 24+**, and **Docker Compose v2**
- *(Optional)* Native PHP 8.4 + Composer 2 + MySQL 8.4 for non-Docker development — see [docs/engineering/local-development.md](docs/engineering/local-development.md)

---

## Quick Start & Deployment

```bash
# 1. Clone the repository
git clone https://github.com/Niccher/My-Coder-WebApp.git
cd My-Coder-WebApp

# 2. Auto-generate .env credentials, build, migrate, and boot
bash scripts/deploy.sh
```

`scripts/deploy.sh` detects your host IP, copies [`.env.example`](.env.example) → `.env` (`chmod 600`), generates unique infrastructure credentials (`<container>_YYYY_MM_DD_<8hex>` for MySQL + a 256-bit `hex2bin:` `encryption.key`), starts all containers, runs migrations, and checks health. Re-running `deploy.sh` preserves existing credentials safely.

```bash
# Stop containers cleanly (preserves mysql-data volume)
docker compose down
```

---

## Configuration & Ports Reference

| Core Service | URL / Port | Purpose | Access / Credentials |
| :--- | :--- | :--- | :--- |
| **Web Application** | `http://localhost` (Port `80`) | Multi-model chat UI, Settings & `/api/v1/*` | Register account at `/register` |
| **MySQL Database** | `127.0.0.1:3306` (host) | Relational persistence (`db_my_coder`) | Auto-generated `MYSQL_ROOT_PASSWORD` in `.env` |
| **Dozzle Log Viewer** | `http://localhost:8080` | Real-time container logs (`v8.12.2`) | Configurable bind via `DOZZLE_BIND_IP` |

- **BYOK Security Policy:** Frontier AI provider API keys are **never** stored in `.env` or committed to Git. Each user enters keys in the web **Settings** screen where they are encrypted per user (`AES-256-CTR`) and decrypted only in memory per request.

Full env reference: [docs/user/configuration.md](docs/user/configuration.md).

---

## Verification & Testing Commands

Run these checks locally before committing or opening a pull request:

```bash
# Validate Composer & PHP syntax
composer validate --no-check-publish
find app tests -name '*.php' -print0 | xargs -0 -r -n1 php -l

# Run PHPUnit suite (includes baseline config & routing smoke tests)
./vendor/bin/phpunit

# Validate Docker Compose & strict MkDocs build
docker compose config --quiet
mkdocs build --strict
```

---

## Troubleshooting Quick Reference

| Symptom | Likely Cause | Fix |
| :--- | :--- | :--- |
| Port `80` or `8080` already in use | Host service collision | Stop conflicting service (`sudo lsof -i :80`) or override ports in `docker-compose.yml` |
| MySQL auth / connection error | `.env` password mismatch with existing volume | Check `docker compose logs mysql` and verify `.env` matches `mysql-data` |
| Permission denied on `writable/` | Volume ownership drift | Run `docker compose exec my-coder chown -R www-data:www-data /var/www/html/writable` |

Extended troubleshooting: [docs/user/troubleshooting.md](docs/user/troubleshooting.md).

---

## Project Layout & Documentation Map

```text
My Coder WebApp/
├── app/                  # CodeIgniter 4 controllers, models, parallel AI dispatch, Shield auth
├── public/               # Webroot, Vanilla JS frontend, assets
├── tests/                # PHPUnit test suite (unit/HealthAndConfigTest.php)
├── scripts/deploy.sh     # One-click bootstrap, secret generation & healthcheck
├── docs/                 # Architecture, threat model, OpenAPI spec, ADRs, user guides
├── Dockerfile            # PHP 8.4 Apache image
├── docker-compose.yml    # 3-container orchestration on hosts-shared-network
└── AGENTS.md             # Ground-truth boundaries & commands for AI coding agents
```

| Audience | Document |
| :--- | :--- |
| **Engineers (Start Here)** | [docs/README.md](docs/README.md) · [AGENTS.md](AGENTS.md) |
| **Architecture & Scaling** | [docs/architecture/overview.md](docs/architecture/overview.md) |
| **Threat Model & Privacy** | [docs/architecture/threat-model.md](docs/architecture/threat-model.md) |
| **REST API Contract** | [docs/api/openapi.yaml](docs/api/openapi.yaml) |
| **Governance & Releases** | [CONTRIBUTING.md](CONTRIBUTING.md) · [CODE_OF_CONDUCT.md](CODE_OF_CONDUCT.md) · [SECURITY.md](SECURITY.md) · [CHANGELOG.md](CHANGELOG.md) |

---

## Roadmap, Contributing & License

- **Branch Workflow:** `master` holds stable releases & tags; **`dev`** is the active staging branch for Pull Requests.
- **License:** Released under the [MIT License](LICENSE).
