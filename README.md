# Bizeon

Multi-tenant B2B SaaS business management platform for small and medium-sized businesses globally. The initial MVP focuses on product-based retail and wholesale businesses.

## Status

**Phase 0 (Initialization) Complete:** Laravel `13.48.0` with the official React Starter Kit (React 19, TypeScript, Inertia.js 3, Tailwind CSS 4, Vite, built-in authentication, and Pest 5) is initialized and verified against PostgreSQL `18.6`. No business modules or business migrations are implemented yet; Phase 1 begins after review and approval.

## Stack and Architecture

- **Architecture:** Modular monolith (`app/Domain/{ModuleName}/`: `Workspaces`, `Catalog`, `Inventory`, `Sales`, `Finance`, `Contacts`, `Reporting`, `Billing` [post-MVP])
- **Backend:** Laravel `13.48.0`, PHP `8.4.27`, PostgreSQL `18.6` (shared database/schema with URL-scoped `workspace_id` isolation)
- **Frontend:** React 19, TypeScript, Inertia.js 3, Tailwind CSS 4, Vite (light-only theme for MVP)
- **Testing:** Pest 5 (against PostgreSQL)

## Verified Local Environment

| Component  | Version                                                                                |
| ---------- | -------------------------------------------------------------------------------------- |
| PHP        | `8.4.27` (Laragon CLI; avoid XAMPP PHP `8.2.12` on system `PATH`)                      |
| Composer   | `2.11.4`                                                                               |
| Node.js    | `24.22.2`                                                                              |
| npm        | `11.19.1`                                                                              |
| PostgreSQL | `18.6`                                                                                 |
| Laravel    | `13.48.0`                                                                              |
| Extensions | `bcmath`, `pdo_pgsql`, `pgsql`, `intl`, `mbstring`, `openssl`, `gd`, `zip`, `fileinfo` |

## Installation and Local Setup

1. Ensure PostgreSQL `18.6` is running on `127.0.0.1:5432` and create both the development database (`bizeon`) and testing database (`bizeon_test`).
2. Install dependencies using Laragon PHP `8.4.27` and Node.js `24.22.2`:

```bash
composer install
npm install
```

_(In Windows PowerShell, use `npm.cmd` if script execution policy blocks `npm.ps1`.)_

3. Copy `.env.example` to `.env`, generate the application key, and verify the PostgreSQL variables:

```bash
cp .env.example .env
php artisan key:generate
```

```dotenv
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=bizeon
DB_USERNAME=postgres
DB_PASSWORD=
```

_(Set `DB_PASSWORD` if your PostgreSQL instance requires password authentication. `phpunit.xml` targets the separate `bizeon_test` database so automated tests never touch `bizeon`.)_

4. Run database migrations and build frontend assets:

```bash
php artisan migrate
npm run build
```

## Development and Validation Commands

- Start local development processes: `composer dev` (or run `php artisan serve` alongside `npm run dev`)
- Frontend production build: `npm run build`
- TypeScript check: `npm run types:check`
- Automated tests (Pest against PostgreSQL `bizeon_test`): `php artisan test` (or `php vendor/bin/pest`)
- PHP style check (Laravel Pint): `vendor/bin/pint --test` (or `composer lint:check`)
- Static analysis (PHPStan / Larastan): `composer types:check`

## Documentation

- [AGENTS.md](AGENTS.md) — AI agent instructions and project guidelines
- [docs/PRD.md](docs/PRD.md) — Product requirements and MVP scope
- [docs/TECH_STACK.md](docs/TECH_STACK.md) — Technical stack, architecture, and environment
- [docs/DATABASE_SCHEMA.md](docs/DATABASE_SCHEMA.md) — PostgreSQL schema and integrity constraints
- [docs/USER_FLOW.md](docs/USER_FLOW.md) — User journeys and navigation model
- [docs/UI_DESIGN_GUIDELINES.md](docs/UI_DESIGN_GUIDELINES.md) — Visual, responsive, and accessibility standards
- [docs/DEVELOPMENT_ROADMAP.md](docs/DEVELOPMENT_ROADMAP.md) — Phased MVP roadmap
- [docs/CODING_RULES.md](docs/CODING_RULES.md) — Coding, security, and testing rules
