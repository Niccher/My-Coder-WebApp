# 🚀 My Coder WebApp

A multi-model AI orchestration platform built on **CodeIgniter 4** and **MySQL 8.4**. Dispatch a single prompt concurrently across up to **6 AI worker slots** (Gemini, DeepSeek, Grok, OpenAI, Kimi, MiniMax, Groq, OpenRouter) and receive an authoritative comparison and synthesis from a **7th Master Model**.

> **Status: Work in Progress (Hobby Project, Built to Scale)**  
> This started as a personal hobby project and is actively evolving. Even as a hobby build, it uses containerized service separation, indexed MySQL 8.4 storage, AES-256-CTR encrypted API keys, and a clean upgrade path (Redis sessions/cache + object storage) to handle larger workloads. **Fellow coders are warmly welcome** — see [CONTRIBUTING.md](CONTRIBUTING.md) to help build features, add tests, or fix bugs!

[![PHP](https://img.shields.io/badge/PHP-8.4-777BB4?style=for-the-badge&logo=php&logoColor=white)](#)
[![CodeIgniter 4](https://img.shields.io/badge/CodeIgniter-4.x-EF4223?style=for-the-badge&logo=codeigniter&logoColor=white)](#)
[![MySQL](https://img.shields.io/badge/MySQL-8.4-4479A1?style=for-the-badge&logo=mysql&logoColor=white)](#)
[![Docker](https://img.shields.io/badge/Docker-Compose-2496ED?style=for-the-badge&logo=docker&logoColor=white)](#)
[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg?style=for-the-badge)](LICENSE)

**If you only need to run the system, this page is enough.**  
Software engineers and contributors: see the [Engineering Documentation](docs/README.md).

---

## 🧰 Tech Stack & Container Architecture

| Layer | Technology | Role |
|---|---|---|
| **Backend & API** | PHP 8.4, CodeIgniter 4, Shield Auth | Session/CSRF auth, REST API (`/api/v1/*`), parallel `curl_multi` AI fan-out, AES-256 key encryption |
| **Frontend** | Vanilla JS, marked.js, DOMPurify, Prism.js | Multi-tab chat UI, folders, personas, Markdown & syntax highlighting |
| **Database** | MySQL 8.4 (`shared-mysql`) | Persistent storage for users, conversations, folders, personas, messages, and encrypted model slots |
| **Observability** | Dozzle (`shared-dozzle`) | Real-time browser log viewer and container telemetry via read-only Docker socket |
| **Runtime** | Apache 2.4 + Docker Compose v2 | 3-container stack on a shared bridge network (`hosts-shared-network`) |

### How Containers Interact

- **`my-coder-webapp` (`:80`)** serves the web UI and `/api/v1/*`, connects to **`shared-mysql` (`mysql:3306`)** over `hosts-shared-network` for persistence, and fans out parallel HTTPS requests to external AI provider APIs.
- **`shared-mysql` (`:3306`)** persists all application data in the `mysql-data` volume and exposes a healthcheck waited on before migrations run.
- **`shared-dozzle` (`:8080`)** mounts `/var/run/docker.sock` read-only (`:ro`) to stream live logs from all containers.
- **Inter-repo / multi-app sharing**: This is currently a standalone single-repo stack, but `hosts-shared-network` and the `shared-mysql` / `shared-dozzle` containers allow sibling services on the same host to attach and share database/logging infrastructure. See [Architecture Overview](docs/architecture/overview.md).

---

## 🖥️ What "Running" Looks Like

| Service | URL / Port | Purpose | Default Credentials |
|---|---|---|---|
| **Web Application** | [http://localhost](http://localhost) (Port 80) | Multi-model chat interface & dashboard | Create account at `/register` |
| **Dozzle Log Viewer** | [http://localhost:8080](http://localhost:8080) (Port 8080) | Real-time container logs & resource metrics | None (open LAN access) |
| **MySQL Database** | `localhost:3306` (host) | Relational persistence (`db_my_coder`) | User: `root` / Pass: `root_password` |

---

## 📋 Prerequisites

- **Git**
- **Docker Engine** (24+) and **Docker Compose v2**

*(Native setup without Docker requires PHP 8.4+, Composer, and MySQL 8.4; see [Native Setup Guide](docs/engineering/local-development.md)).*

---

## ⚡ Setup and Run

From a fresh clone, run the automated 13-stage deployment pipeline:

```bash
git clone https://github.com/Niccher/My-Coder-WebApp.git
cd My-Coder-WebApp
bash scripts/deploy.sh
```

The script detects your host IP, checks resources, initializes `.env` from `.env.example`, generates an encryption key, builds and starts all 3 containers, runs migrations, and verifies service health.

### Stopping the Stack

```bash
docker compose down
```

---

## ⚙️ Configuration (User Editable)

Variables configurable in `.env` (initialized from [`.env.example`](.env.example)):

| Variable | Default Value | Purpose |
|---|---|---|
| `app.baseURL` | `http://localhost/` | Public address of the web application |
| `database.default.hostname` | `mysql` | MySQL container hostname |
| `database.default.database` | `db_my_coder` | Application database name |
| `database.default.password` | `root_password` | Database root password |
| `AUTH_SEND_EMAIL_ON_REGISTER` | `false` | Disable email verification for self-hosted setups |

*Full reference: [Configuration Guide](docs/user/configuration.md).*

---

## ❓ Something Went Wrong?

| Symptom | Quick Fix |
|---|---|
| **Port 80 or 8080 in use** | Stop conflicting processes (`sudo lsof -i :80`) or edit ports in `docker-compose.yml`. |
| **MySQL not ready** | Inspect logs in Dozzle (`http://localhost:8080`) or run `docker compose logs mysql`. |
| **Permission denied on `writable/`** | Run `docker compose exec my-coder chown -R www-data:www-data /var/www/html/writable`. |

*Extended diagnosis: [Troubleshooting Guide](docs/user/troubleshooting.md).*

---

## 📂 Repository Files & Branches

- **Branches**: `master` holds stable releases; `dev` is the staging branch for active work and Pull Requests.
- **Standard files**: [`LICENSE`](LICENSE) (MIT) · [`CONTRIBUTING.md`](CONTRIBUTING.md) · [`.env.example`](.env.example) · [`.gitignore`](.gitignore) · [`docker-compose.yml`](docker-compose.yml)

## 🧑‍💻 Software Engineers

- **Engineering Index**: [docs/README.md](docs/README.md)
- **Architecture & Container Topology**: [docs/architecture/overview.md](docs/architecture/overview.md)
- **Communication & Sequence Flows**: [docs/architecture/communication.md](docs/architecture/communication.md)
- **Data, Schema & Scaling Path**: [docs/architecture/data-and-storage.md](docs/architecture/data-and-storage.md)
- **REST API Contract**: [docs/api/openapi.yaml](docs/api/openapi.yaml)
- **Making Changes & Contributing**: [docs/engineering/making-changes.md](docs/engineering/making-changes.md) · [CONTRIBUTING.md](CONTRIBUTING.md)
