# Product Requirements Document (PRD)

> **Product name:** `Bizeon`  
> **Status:** Draft v1.1 (Aligned)  
> **Product type:** Multi-tenant B2B SaaS  
> **Initial market:** Small and medium-sized businesses globally  
> **Primary interface language:** English  
> **Initial product scope:** Web application

## 1. Product vision

Build a reliable, approachable business operations platform that gives small and medium-sized businesses one place to manage products, inventory, sales, customers, suppliers, income, expenses, and operational reporting.

The product should reduce fragmented spreadsheets and manual workflows without attempting to replace a full ERP or accounting suite in its first release.

## 2. Problem statement

Target businesses may manage daily operations across spreadsheets, messaging apps, paper records, and disconnected tools. This can cause:
- Inconsistent product and stock records.
- Slow sales and expense reporting.
- Limited visibility into cash movement and business performance.
- Repeated manual data entry.
- Poor traceability of changes and transactions.

These are hypotheses to validate through interviews and pilot users, not assumptions that every business experiences.

## 3. Target customers and personas

### Initial customer segment
Owner-operated and small teams in retail, wholesale, and service businesses that need lightweight operational management. The initial release should prioritize product-based businesses because inventory and sales workflows provide a coherent MVP.

### Personas
- **Owner:** Needs a quick overview of business performance and control over settings, users, and records.
- **Manager:** Handles daily operations, stock, sales, and reports.
- **Staff:** Records permitted transactions and maintains assigned records.
- **Platform administrator (post-MVP):** Future capability for supporting tenants, plans, platform configuration, and operational monitoring; strictly separate from tenant roles and not implemented as a console in MVP.

## 4. Goals and non-goals

### Product goals
1. Allow a business to create a workspace and invite team members.
2. Keep each business's data isolated from every other business.
3. Maintain dependable product, stock, sales, customer, supplier, and basic finance records.
4. Provide useful date-filtered summaries and exports.
5. Establish a foundation for subscription plans and future integrations.
6. Deliver a polished, responsive, accessible interface.

### MVP non-goals
- Full double-entry accounting, tax calculation, tax filing, jurisdiction-specific tax compliance, or statutory reporting.
- Payroll, HR, manufacturing, procurement automation, purchase orders, or complex warehouse management.
- Native iOS/Android applications.
- Multi-currency accounting or automatic foreign-exchange conversion.
- AI-generated financial advice or autonomous transaction execution.
- Complex multi-branch stock transfers.
- SaaS subscription billing and platform administration console (post-MVP).
- PDF and XLSX exports (streamed CSV export only in MVP).
- Dark mode / light-dark theme toggle (light-only theme for MVP).

## 5. MVP scope and requirements

### 5.1 Authentication and workspace onboarding
- Register, sign in, sign out, verify email, and reset password.
- Create a business workspace during onboarding.
- Capture business name, country, single `default_currency`, timezone, locale, and business type.
- Resolve workspace context via URL-scoped routes (e.g., `/w/{workspace:slug}/dashboard`).
- Support multiple workspace memberships in the data model from Phase 1. Display a static workspace label for users with one workspace; a sidebar multi-workspace switcher for users with 2+ active workspaces was implemented early in Phase 1 (originally scheduled for Phase 6).
- Team member invitations by email are scheduled for Phase 6.

### 5.2 Dashboard
- Phase 1 ships an empty-state Overview shell with no fake metrics.
- Phase 5 adds date-filtered sales total, recorded income, expenses, and gross profit estimate based on real source records (using `unit_cost_snapshot` on `sale_items`).
- Display sales trend, recent transactions, best-selling products, and low-stock products.
- Clearly label metrics and date ranges.
- Respect the active workspace and the signed-in user's permissions.
- Provide useful empty states for new workspaces.

### 5.3 Products and inventory
- Create, view, update, archive, and search products.
- Store optional SKU (unique within its workspace when provided), name, description, category, unit, cost price, selling price, reorder threshold, and active status.
- Support fractional quantities using `NUMERIC(19,4)`.
- Record stock movements with reason, quantity, timestamp, actor, and source reference.
- Support opening stock, stock-in, stock-out, and adjustment operations.
- Maintain cached `stock_balances` together with immutable `stock_movements` inside concurrency-safe transactions; never allow arbitrary edits that bypass stock history.
- Warn when stock reaches or falls below its reorder threshold.
- **Negative stock is not allowed in MVP.**

### 5.4 Sales
- Create a sale with one or more line items using the workspace's `default_currency`.
- Capture customer (optional), quantity (`NUMERIC(19,4)`), unit price, discount, payment status, payment method, and sale date.
- **Tax calculation is deferred in MVP.** Do not imply jurisdiction-specific tax compliance.
- Snapshot product name, SKU, unit price, and `unit_cost_snapshot` on each sale item to preserve historical invoices and gross profit estimates.
- Generate a unique human-readable invoice/reference number per workspace using a safe workspace-scoped sequence mechanism (never `MAX(invoice_number) + 1`).
- Require idempotency keys for sales and payment creation to prevent duplicate submissions.
- On confirmation, atomically persist the sale, line items, payment record if applicable, and stock movements.
- Support draft, confirmed, partially paid, paid, and voided states, plus refund workflows.
- Prevent payments from exceeding the sale's outstanding balance.
- Voiding or refunding a confirmed sale must preserve original records and create compensating records (and stock movements where goods are returned/reversed); do not physically delete posted transactions.
- Provide searchable transaction history and printable invoice/receipt.

### 5.5 Basic finance
- Record income and expenses using the workspace's `default_currency`, with category, amount, date, description, optional customer/supplier reference where relevant, and optional external reference.
- Link sales payments strictly to sales; keep standalone income entries separate to avoid double-counting sales as separate income.
- Do not physically delete posted income or expense records; use void/reversal workflows to preserve transaction history.
- Provide cash movement summaries and a clearly qualified basic gross profit estimate.
- Do not present the MVP as a complete accounting ledger.
- Support date, status, and category filters.

### 5.6 Customers and suppliers
- Create, view, edit, archive, and search customer and supplier records.
- Store name, contact details, address, notes, and optional business identifiers.
- Show relevant transaction history.
- Avoid collecting unnecessary personal data.

### 5.7 Reports and exports
- Provide sales, inventory, income, and expense reports.
- Filter by date range, category, product, and status where relevant.
- Export authorized report data via **streamed CSV** in MVP; PDF and XLSX exports are deferred to Post-MVP.
- Exports (including background exports, if added) must explicitly carry and verify the active workspace context and user permissions.

### 5.8 Team, roles, and settings
- Workspace roles: Owner, Manager, Staff (`workspace_memberships.role`).
- Enforce permissions on the server using Laravel Policies (do not install Spatie Laravel Permission unless future requirements justify it).
- Allow owners to manage workspace profile and team membership (invitations and full team management UI remain scheduled for Phase 6; core role enforcement, owner profile edit dialog, and backend role-update endpoint were implemented early in Phase 1).
- Keep platform administration strictly separate from tenant roles as a future post-MVP capability (no platform admin console in MVP).
- Record important administrative and financial actions in an append-only audit log.

## 6. User stories and acceptance criteria

### Workspace isolation
**As an owner**, I want my workspace data private so that other businesses cannot access it.

Acceptance:
- Every tenant-owned record is associated with a non-null `workspace_id`.
- Workspace context is URL-scoped (e.g., `/w/{workspace:slug}/dashboard`) and validated against active workspace status and active membership on every relevant request.
- Never trust a client-provided `workspace_id` as authorization.
- Requests that reference another tenant's resource return `404` where appropriate.
- Queued jobs and exports explicitly carry and verify workspace context.
- Automated tests cover cross-tenant read, create, update, delete, export, and relationship access.

### Inventory
**As a manager**, I want stock movements recorded so that current stock and its history are explainable.

Acceptance:
- Every posted movement has a reason, quantity, actor, and timestamp.
- Stock changes and related business operations are atomic.
- A stock adjustment creates a movement record.
- Unauthorized users cannot post adjustments.

### Sales
**As a staff member**, I want to record a sale so that sales history and stock stay synchronized.

Acceptance:
- The server recalculates totals from trusted product prices and validated inputs.
- The client cannot dictate authoritative totals or tenant IDs.
- Sale confirmation, payment, and stock movement are committed in one database transaction.
- Duplicate submissions do not create duplicate sales.

## 7. Non-functional requirements

- **Security:** Strong authentication, authorization, tenant isolation, CSRF protection, safe validation, rate limiting, secure secrets, and encrypted transport.
- **Reliability:** Database transactions for critical workflows, backups, error monitoring, and documented recovery procedures.
- **Performance:** Paginate large tables; index tenant and frequently filtered columns; avoid N+1 queries.
- **Accessibility:** Aim for WCAG 2.2 AA practices, validated color contrast, keyboard navigation, visible focus, and proper labels.
- **Responsiveness:** Support mobile, tablet, and desktop layouts (light-only theme in MVP).
- **Maintainability:** Modular domain-oriented code, automated tests, migrations, and documented decisions.
- **Localization:** Store timestamps consistently (UTC recommended) and render in workspace timezone; use ISO currency codes and locale-aware formatting.
- **Privacy:** Collect only required data; provide a retention and deletion policy before public launch.

## 8. Success metrics

Instrument these metrics without collecting unnecessary personal data:
- Workspace onboarding completion rate.
- Time to first product and first sale.
- Weekly active workspaces.
- Number of completed sales per active workspace.
- Percentage of active workspaces using inventory and reports.
- Trial-to-paid conversion once billing is enabled.
- Monthly logo churn and reasons for cancellation.
- Support requests and critical error rate.

Set numeric targets only after baseline pilot data exists.

## 9. Risks and mitigations

| Risk | Mitigation |
|---|---|
| Scope becomes too broad | Keep MVP limited to core retail operations |
| Cross-tenant data leakage | Central tenant context, policies, scoped services, and isolation tests |
| Incorrect stock or totals | Server-side calculations, ledger records, database transactions |
| Global market complexity | Start with locale, timezone, and single `default_currency` configuration; defer tax calculation and compliance |
| AI-generated code inconsistency | Small tasks, written rules, code review, and tests |
| Low willingness to pay | Interview target users and run pilots before building advanced modules |

## 10. Release strategy

1. Internal prototype with seeded demo data.
2. Private pilot with a small number of businesses.
3. Fix workflow, usability, and data integrity issues.
4. Add billing only after value and usage are validated.
5. Public launch with clear support, privacy, and service terms.

## 11. Open decisions

- Final domain name and branding assets.
- Countries and supported `default_currency` list at launch (Phase 1 currently uses a provisional ICU ISO 4217 validation excluding known synthetic/metal codes).
- Subscription pricing and trial structure (post-MVP).
- Payment provider(s) based on launch geography (post-MVP).
- Tax calculation scope and jurisdiction rules if introduced post-MVP.
- Data retention and account/workspace deletion policy before public launch.
