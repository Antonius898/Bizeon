# Bizeon

Multi-tenant B2B SaaS business management platform for small and medium-sized businesses globally. The initial MVP focuses on product-based retail and wholesale businesses.

## Status

**Phase 0 (Alignment):** Documentation baseline aligned. Laravel has not been initialized yet.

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
