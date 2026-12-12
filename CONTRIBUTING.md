# Contributing Guidelines

Thank you for your interest in contributing to **My Coder WebApp**!

This project started as a **hobby project** that is **still a work in progress**, and fellow developers of all experience levels are warmly welcome to help build, test, and scale it.

## Branching Workflow

This repository uses a two-branch model:

- **`master`** — Stable, reviewed releases. Do not push directly to `master`.
- **`dev`** — Active staging branch where all new features, bug fixes, and documentation updates land before being merged into `master` via Pull/Merge Request.

## How You Can Help

- **Add automated tests**: Help build out the PHPUnit test suite (`composer test`) for controllers, models, and encryption helpers.
- **New AI providers**: Add provider adapters in `app/Controllers/Api/ChatController.php` and UI slot options.
- **UI/UX improvements**: Enhance the chat workspace (`public/js/chat.js`, `public/css/chat.css`, `app/Views/chat/`).
- **Scalability & ops**: Redis session/caching support, rate limiting, and deployment hardening.
- **Bug reports & docs**: Report issues or improve guides in `docs/`.

## Reporting Bugs & Suggesting Enhancements

- Search existing GitHub Issues first to avoid duplicates.
- Open an issue with a clear title, reproduction steps, environment details (Docker vs. native), and expected vs. actual behavior.

## Submitting a Pull Request

1. Fork the repository and create your feature/fix branch from **`dev`**:
   ```bash
   git checkout dev
   git checkout -b feat/your-feature-name
   ```
2. Follow PSR-12 coding style and the rules in `.editorconfig`.
3. Keep secrets out of Git — never commit `.env`, `.env.docker`, or API keys.
4. Update `docs/api/openapi.yaml` or `docs/` if you change endpoints, schemas, or setup steps.
5. Open a Pull Request targeting the **`dev`** branch with a clear description of what changed and why.
