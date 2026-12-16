# Bizeon

Multi-tenant B2B SaaS business management platform for small and medium-sized businesses globally. The initial MVP focuses on product-based retail and wholesale businesses.

## Status

**Phase 0 (Initialization):** Laravel 13.48 React Starter Kit initialized with React 19, TypeScript, Inertia.js 3, Tailwind CSS 4, Vite, Pest 5, and PostgreSQL 18.6. Ready for Phase 1 review and approval (no business modules or business migrations implemented yet).

## Local Setup

Use Laragon PHP `8.4.27` and Node.js `24.22.2` (not XAMPP PHP `8.2.12`). Configure `.env` for PostgreSQL (`bizeon` dev DB) and `phpunit.xml` targets `bizeon_test`.

- `npm run build` / `npm run dev` (use `npm.cmd` in Windows PowerShell if script execution policy blocks `npm.ps1`)
- `npm run types:check`
- `php vendor/bin/pest` (runs against PostgreSQL `bizeon_test`)

## Stack and Architecture

- **Architecture:** Modular monolith (`app/Domain/{ModuleName}/`: `Workspaces`, `Catalog`, `Inventory`, `Sales`, `Finance`, `Contacts`, `Reporting`, `Billing` [post-MVP])
- **Backend:** Laravel, PHP, PostgreSQL (shared database/schema with URL-scoped `workspace_id` isolation)
- **Frontend:** React, TypeScript, Inertia.js, Tailwind CSS (light-only theme for MVP)
- **Testing:** Pest (against PostgreSQL)

## Intended Local Environment

- Laragon PHP 8.4.27 (avoid XAMPP PHP 8.2.12 on system `PATH`)
- PostgreSQL 18 (verify server readiness before initialization)
- Node.js 24.22.2
- Composer 2.9.5 (verify under Laragon PHP 8.4.27)
- Required PHP extensions: `bcmath`, `pdo_pgsql`, `pgsql`, `intl`, `mbstring`, `openssl`, `gd`, `zip`, `fileinfo`

Local environment readiness has not been fully verified yet.

## Documentation

- [AGENTS.md](AGENTS.md) — AI agent instructions and project guidelines
- [docs/PRD.md](docs/PRD.md) — Product requirements and MVP scope
- [docs/TECH_STACK.md](docs/TECH_STACK.md) — Technical stack, architecture, and environment
- [docs/DATABASE_SCHEMA.md](docs/DATABASE_SCHEMA.md) — PostgreSQL schema and integrity constraints
- [docs/USER_FLOW.md](docs/USER_FLOW.md) — User journeys and navigation model
- [docs/UI_DESIGN_GUIDELINES.md](docs/UI_DESIGN_GUIDELINES.md) — Visual, responsive, and accessibility standards
- [docs/DEVELOPMENT_ROADMAP.md](docs/DEVELOPMENT_ROADMAP.md) — Phased MVP roadmap
- [docs/CODING_RULES.md](docs/CODING_RULES.md) — Coding, security, and testing rules
