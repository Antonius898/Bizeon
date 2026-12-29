# Development Roadmap

> **Product:** `Bizeon`  
> **Approach:** Incremental AI-assisted development  
> **Status:** Aligned v1.1

## 1. Delivery principles

- Build a vertical slice at a time: database, backend, UI, authorization, and tests together.
- Keep pull requests and AI tasks small.
- Do not start the next module while critical integrity tests are failing.
- Validate product assumptions with real prospective users.
- Treat generated code as a proposal that must be reviewed and tested.
- Keep a working application at the end of every phase.

## 2. Phases and deliverables

### Phase 0 – Alignment
Deliverables:
- Finalize documentation (name `Bizeon`, architecture, schema, roadmap, UI decisions).
- Commit documentation baseline to Git.
- Verify local development environment (Laragon PHP 8.4.27 with required extensions, PostgreSQL 18 readiness, Node.js 24.22.2, Composer 2.9.5).

Exit criteria:
- Documentation is internally consistent and approved.
- Local runtime and PostgreSQL connectivity are verified.

### Phase 1 – Foundation & Tenancy
Deliverables:
- Laravel initialization (React, TypeScript, Inertia.js, Tailwind CSS, Pest against PostgreSQL) and CI.
- Authentication (register, sign in/out, email verification, password reset).
- Workspace creation and onboarding (name, country, single `default_currency`, timezone, locale, business type).
- URL-scoped workspace middleware (`/w/{workspace:slug}/...`) verifying active workspace and active membership.
- Owner, Manager, and Staff roles (`workspace_memberships.role`).
- Authorization via Laravel Policies and append-only audit logging (`audit_logs`).
- Base application shell (light-only theme, `ENERGY: 1 / RHYTHM: 1 / MOTION: 1`, static workspace label for single-workspace users, no dead links or notification icons).
- Empty-state dashboard without fake metrics.
- *Early Phase 1 implementations (originally scheduled in Phase 6):* multi-workspace switcher in the sidebar for users with 2+ active workspaces (`POST /w/{workspace:slug}/switch`), owner profile edit dialog (`PATCH /w/{workspace:slug}/settings`), and backend role-update endpoint (`PATCH /w/{workspace:slug}/memberships/{membership}/role`).

Exit criteria:
- User can register, create a workspace, and access only authorized workspace data.
- Cross-tenant isolation tests pass on PostgreSQL (including `404` responses).

### Phase 2 – Catalog & Inventory
Deliverables:
- Categories and products (optional SKU with workspace-scoped partial unique index; fractional `NUMERIC(19,4)` quantities).
- Cached `stock_balances` and immutable `stock_movements`.
- Opening stock on product creation.
- Stock-in, stock-out, and adjustments (concurrency-safe, no negative stock).
- Search, filtering, and pagination.

Exit criteria:
- Stock changes are atomic, concurrency-safe, and traceable.
- Users cannot access or reference another workspace's products or categories.
- Inventory calculations pass automated Pest tests.

### Phase 3 – Sales & Payments
Deliverables:
- Sales and sale items (with `unit_cost_snapshot`, product/SKU/price snapshots; tax deferred in MVP).
- Workspace-scoped invoice numbering via `invoice_sequences` (no `MAX(invoice_number) + 1`).
- Payments (single `default_currency`, overpayment prevented).
- Workspace-scoped idempotency keys for sales and payments.
- Draft, confirmation, partial payment, paid, void, and refund workflows (preserving original records).
- Transactional inventory updates and printable receipt/invoice view.

Exit criteria:
- Sale, payment, refund, and stock changes remain consistent.
- Duplicate submission protection and failure rollbacks pass automated tests.

### Phase 4 – Contacts & Basic Finance
Deliverables:
- Customers and suppliers (CRUD, archive, search, transaction history).
- Income and expense categories and entries (optional customer/supplier links, workspace `default_currency`, separated from sales payments).
- Financial history and void/reversal workflows (no physical deletion of posted entries).

Exit criteria:
- Sales payments are not double-counted as standalone income entries.
- Date, status, and category filters are accurate.
- Reversal workflows preserve full history.

### Phase 5 – Dashboard & Reports
Deliverables:
- Real KPI metrics based on existing records (including qualified gross profit estimate using `unit_cost_snapshot`).
- Sales trends (Recharts with accessible summary alternative).
- Best-selling products and low-stock information.
- Sales, inventory, income, and expense reports.
- Streamed CSV exports (formula-safe, workspace- and permission-scoped).

Exit criteria:
- Dashboard values reconcile with source records.
- Exports explicitly carry and verify workspace context and permissions.

### Phase 6 – Team Management
Deliverables:
- Team invitations (`token_hash`, expiry, verified-email binding).
- Full member management UI and role-change workflows (last-owner protection; core backend role-update endpoint implemented early in Phase 1).
- Dedicated workspace settings page (owner profile edit dialog implemented early in Phase 1).
- Multi-workspace switcher polish (sidebar switcher for 2+ active workspaces implemented early in Phase 1).

Exit criteria:
- Invitation security and role-change audit trails pass automated tests.
- Multi-workspace switching enforces active membership on every route.

### Phase 7 – Hardening & Pilot Readiness
Deliverables:
- Security review and full tenant isolation test audit.
- Performance review (indexes, N+1 checks).
- Accessibility and responsive testing.
- Backup and restore verification on PostgreSQL.
- Anti-Slop Delivery Gate execution.
- Monitoring, privacy policy, terms, and pilot onboarding checklist.

Exit criteria:
- No known critical tenant-isolation or transaction-integrity defects.
- Recovery process is verified.
- Anti-Slop Delivery Gate passes for shipped UI.

### Post-MVP
Deferred until after pilot validation:
- SaaS subscription billing (`Billing` module: `plans`, `subscriptions`, `billing_events`, payment provider webhooks).
- Platform administration (separate from tenant roles; no console in MVP).
- Multi-branch support.
- Purchase orders and supplier bills.
- Multi-currency FX workflows.
- PDF and XLSX exports (DomPDF / Laravel Excel).
- Tax calculation / jurisdiction-specific rules (if required).
- Other advanced capabilities (integrations, forecasting, mobile companion).

## 3. Domain module mapping

MVP code is organized under `app/Domain/{ModuleName}/` using these eight modules:
- `Workspaces` — Phases 1 and 6
- `Catalog` — Phase 2
- `Inventory` — Phase 2
- `Sales` — Phase 3
- `Contacts` — Phase 4
- `Finance` — Phase 4
- `Reporting` — Phase 5 (and empty-state shell integration in Phase 1)
- `Billing` — Post-MVP only (not implemented in MVP)

## 4. Definition of done

A feature is done only when:
- Acceptance criteria are met.
- Backend validation and authorization exist.
- Tenant isolation is tested against PostgreSQL.
- Loading, empty, error, and success states are handled.
- Responsive UI is checked (light-only MVP theme) and Anti-Slop Delivery Gate passes for UI tasks.
- Relevant automated Pest tests pass.
- No dead controls or fake data remain in the completed flow.
- Documentation is updated.
- Code has been reviewed for maintainability and security.

## 5. Risk checkpoints

- **Before Phase 1:** Verify Laragon PHP 8.4.27 + extensions and PostgreSQL 18 readiness; confirm URL-scoped tenancy model.
- **Before Phase 3:** Confirm stock, `invoice_sequences`, idempotency, refund, and void semantics.
- **Before Phase 4:** Confirm financial reversal and non-double-counting reporting rules.
- **Before Phase 7 / pilot launch:** Complete security, tenant isolation, Anti-Slop Delivery Gate, backup/restore, privacy, and support readiness.
- **Before Post-MVP Billing:** Validate willingness to pay and choose launch geography.
