# Technical Stack and Architecture

> **Product:** `Bizeon`  
> **Status:** Aligned architecture v1.1

## 1. Architecture decision

Use a **modular monolith**: one Laravel application with React pages delivered through Inertia.js. This keeps deployment and development manageable while preserving clear domain boundaries. Do not introduce microservices for the MVP.

## 2. Proposed stack

| Layer | Technology | Notes |
|---|---|---|
| Backend | Laravel (latest stable release compatible with PHP 8.4) | PHP framework, routing, validation, jobs |
| Language | PHP 8.4 (intended local: Laragon PHP 8.4.27) | Pin in `composer.json` and CI |
| Frontend | React + TypeScript | Typed UI components |
| Bridge | Inertia.js Laravel adapter + React client | Server-driven page routing |
| Styling | Tailwind CSS | Design tokens and responsive UI (light-only in MVP) |
| UI primitives | Accessible component library, e.g. shadcn/ui where compatible | Own and review component code |
| Database | PostgreSQL (intended local: PostgreSQL 18) | Relational integrity, UUIDv7, composite FKs, transactions |
| Cache/queue | PostgreSQL `database` driver in MVP; Redis deferred | Introduce Redis only when scale requires it |
| Queue processing | Laravel queues | Email, exports, notifications |
| Authentication | Laravel-supported session authentication / Fortify if needed | Prefer secure first-party session flow |
| Authorization | `workspace_memberships.role` + Laravel Policies/Gates | Do **not** install Spatie Laravel Permission unless justified later |
| Charts | Recharts (Phase 5) | Dashboard visualizations |
| Exports | Streamed PHP/Laravel CSV | Defer Laravel Excel and DomPDF until Post-MVP |
| Testing | **Pest** (against PostgreSQL) | Unit, feature, tenancy, and transaction tests; UI/E2E tools added when justified |
| File storage | Private local disk in MVP; S3-compatible storage deferred | Store private files outside public web root |
| Email | Transactional email provider (local log/mailpit in dev) | Verification and Phase 6 invitations |
| Monitoring | Error tracker + structured logs | Avoid logging secrets or sensitive payloads |
| CI/CD | GitHub Actions | Lint, typecheck, tests (with PostgreSQL service), build |
| Hosting | Managed PHP hosting or VPS/container platform | Choose based on operational capacity |

**Version policy:** At project initialization, select mutually compatible stable releases from official documentation. Pin dependencies and runtime versions. Do not install Laravel Excel, DomPDF, Spatie Laravel Permission, Redis, or S3 SDKs during MVP initialization. Do not blindly upgrade major versions during feature work.

### 2.1 Intended local development environment

- **PHP:** Laragon PHP `8.4.27` — avoid accidentally using XAMPP PHP `8.2.12` via the system `PATH`
- **Database:** PostgreSQL `18` (server readiness must be verified before Laravel initialization)
- **Node.js:** `24.22.2`
- **Composer:** `2.9.5` (subject to verification under Laragon PHP `8.4.27`)
- **Required PHP extensions:** `bcmath`, `pdo_pgsql`, `pgsql`, `intl`, `mbstring`, `openssl`, `gd`, `zip`, `fileinfo`

Do not claim the local environment is fully operational until PHP, Composer, required extensions, Node.js, and PostgreSQL connectivity have been directly tested.

## 3. High-level system shape

```text
Browser
  |
  | HTTPS
  v
Laravel application
  |-- Authentication and URL-scoped workspace resolution (/w/{workspace:slug}/...)
  |-- Authorization / Laravel Policies (workspace_memberships.role)
  |-- Domain modules (app/Domain/{ModuleName}/)
  |     |-- Workspaces
  |     |-- Catalog
  |     |-- Inventory
  |     |-- Sales
  |     |-- Finance
  |     |-- Contacts
  |     |-- Reporting
  |     |-- Billing       # reserved for post-MVP SaaS subscriptions
  |
  |-- Inertia responses --> React + TypeScript
  |
  |-- PostgreSQL (primary DB; MVP database queue/cache/session)
  |-- Private local disk (S3 deferred)
  |-- Redis (deferred)
  |-- Email provider
```

## 4. Application organization

Organize domain logic under `app/Domain/{ModuleName}/` using **exactly these eight modules**:

- `Workspaces` — workspace profile, onboarding, settings, memberships, invitations, and audit trail
- `Catalog` — categories and products
- `Inventory` — stock balances, stock movements, and adjustments
- `Sales` — invoice sequences, sales, sale items, payments, and refunds
- `Finance` — income entries, expenses, reversals, and basic cash/profit calculations
- `Contacts` — customers and suppliers
- `Reporting` — dashboard aggregations, operational reports, and streamed CSV exports
- `Billing` — reserved for future post-MVP SaaS subscription functionality (not implemented in MVP)

Suggested structure:

```text
app/
  Domain/
    Workspaces/
    Catalog/
    Inventory/
    Sales/
    Finance/
    Contacts/
    Reporting/
    Billing/          # reserved post-MVP (not implemented in MVP)
  Http/
    Controllers/
    Middleware/
    Requests/
  Models/
  Policies/
  Support/
resources/
  js/
    components/
    layouts/
    pages/
    features/
    hooks/
    lib/
    types/
database/
  migrations/
  factories/
  seeders/
tests/
  Feature/
  Unit/
docs/
```

This is a guide, not a reason to create empty abstractions. Add classes when they solve a concrete responsibility.

## 5. Multi-tenancy approach

Use a **shared PostgreSQL database and shared schema** for MVP, with non-null `workspace_id` on every tenant-owned row and **UUIDv7** native PostgreSQL `UUID` primary keys.

Requirements:
- **URL-scoped workspace context:** Tenant routes carry the workspace slug (e.g., `/w/{workspace:slug}/dashboard`).
- Never trust a client-provided `workspace_id` (form field, query parameter, header, or React state) as authorization.
- Verify **active workspace status** and **active membership** on every relevant request via middleware and Laravel Policies.
- Scope every tenant query in application services/models and fail closed if no active workspace context is set.
- Return `404` responses for resources belonging to another workspace where appropriate (avoiding ID existence disclosure).
- Add composite unique constraints (e.g., `UNIQUE (workspace_id, id)`, partial `UNIQUE (workspace_id, sku)` when SKU is present) and **PostgreSQL composite foreign keys** `(workspace_id, <fk_id>) REFERENCES <parent>(workspace_id, id)` where appropriate.
- Queued jobs and exports must explicitly carry and verify workspace context (and re-check actor membership/permission where applicable).
- Display a static workspace label for users with only one workspace; the sidebar multi-workspace switcher for users with 2+ active workspaces was implemented early in Phase 1 (originally scheduled for Phase 6) and enforces active membership on `POST /w/{workspace:slug}/switch`.
- Keep platform administration separate from tenant roles as a future post-MVP capability (no platform admin console in MVP).
- Test cross-tenant access against PostgreSQL for all resource endpoints, validations, jobs, and exports.
- Consider PostgreSQL row-level security only as an additional defense later after connection-pooling review; it does not replace application authorization.

## 6. Critical transaction design

For sale confirmation:
1. Begin database transaction.
2. Check workspace-scoped `idempotency_key` to prevent duplicate submissions.
3. Lock relevant `stock_balances` rows (`FOR UPDATE`) in deterministic `product_id` order to prevent deadlocks.
4. Validate active products belong to active workspace and resulting stock will remain `>= 0` (negative stock is disallowed in MVP).
5. Allocate a unique invoice number using a locked workspace-scoped `invoice_sequences` row (never `MAX(invoice_number) + 1`).
6. Recalculate line totals, discounts, and grand total on the server using decimal arithmetic (`bcmath`, no float); tax calculation is deferred in MVP.
7. Lock/validate `sale` currency matches workspace `default_currency`.
8. Persist sale and sale items including `product_name_snapshot`, `sku_snapshot`, `unit_price`, and `unit_cost_snapshot`.
9. Create payment record(s), if submitted (checking under a `sales` row lock that completed payments minus refunds never exceed `grand_total`).
10. Create immutable `stock_movements` records and update cached `stock_balances` atomically.
11. Write `audit_logs` record where required and commit transaction.
12. Dispatch notifications or external side effects after commit.

For refunds, voids, income, and expenses:
- Never physically delete posted records. Use void/reversal workflows (`status = 'voided'` with reason/actor/timestamp, or compensating `sale_refunds` / `sale_refund_items` / `stock_movements` records).
- Keep sales payments separate from standalone `income_entries` to prevent double-counting.

## 7. API and page conventions

- Use URL-scoped Inertia routes (`/w/{workspace:slug}/...`) for normal application navigation.
- Use JSON endpoints only where asynchronous interactions or external integrations justify them.
- Use streamed CSV responses for MVP report exports (with spreadsheet formula-injection neutralization).
- Validate with Form Requests or equivalent centralized validation; scope every `Rule::exists` and `Rule::unique` to the active `workspace_id`.
- Use consistent error responses and field-level validation messages.
- Paginate server-side.
- Filter and sort using allow-listed columns.
- Keep business calculations on the server.
- Use DTOs/value objects only where they improve clarity and type safety.

## 8. Security baseline

- HTTPS in every deployed environment.
- Secure, HttpOnly, SameSite cookies.
- CSRF protection for state-changing browser requests.
- Rate-limit login, password reset, invitations, and sensitive endpoints.
- Enforce authorization server-side.
- Validate file type, size, and access; store private files outside the public web root.
- Escape output and avoid unsafe HTML rendering.
- Protect against mass assignment.
- Keep secrets in environment/secret management, never in Git.
- Audit sensitive actions.
- Apply dependency updates and vulnerability checks.
- Use least-privilege database and storage credentials.

## 9. Quality gates

Before merging:
- Backend formatting and static analysis pass.
- Frontend lint and TypeScript checks pass.
- Relevant automated Pest tests pass against PostgreSQL.
- Production frontend build succeeds.
- Tenant isolation tests pass for changed modules.
- Migrations work from a clean database and upgrade an existing test database.
- No secrets or sensitive sample data are committed.

## 10. Deployment environments

Maintain separate local, staging, and production environments.
- Staging should resemble production configuration.
- Run migrations as a controlled deployment step.
- Queue workers and scheduler must be configured if used.
- Backups must be automated and restoration tested.
- Configure health checks, error alerts, and log retention.
- Never use real customer data in development fixtures.
