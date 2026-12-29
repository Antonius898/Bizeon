# AI Agent Instructions (Vibe Coding Context)

# Project Development Guidelines

## 1. Project Overview

**Bizeon** is a multi-tenant B2B SaaS business management platform designed for small and medium-sized businesses (SMBs) globally.

The initial MVP focuses on **product-based retail and wholesale businesses**, helping them manage daily operations through one centralized web application.

The product scope includes:
- Business dashboard
- Product and inventory management
- Sales and payment management
- Customer and supplier management
- Basic income and expense tracking
- Business reports and CSV exports
- Team and role management
- Subscription management and platform administration (post-MVP)

The product must have a professional, minimalist, calm, and user-friendly interface.

**Official product name:** `Bizeon`. Use `Bizeon` consistently across documentation, code comments, and UI copy.

## 2. Technology Stack

Use the following technology stack:

### Backend
- Laravel (latest stable release compatible with PHP 8.4)
- PHP (intended local runtime: Laragon PHP 8.4.27)
- PostgreSQL (intended local runtime: PostgreSQL 18)

### Frontend
- React
- TypeScript
- Inertia.js
- Tailwind CSS

### Development Tools
- Google Antigravity for AI-assisted development
- GitHub for version control
- GitHub Desktop for Git operations
- Laragon for the local development environment

Intended local development environment:
- Laragon PHP 8.4.27 (avoid accidentally invoking XAMPP PHP 8.2.12 via the system `PATH`)
- PostgreSQL 18 (verify server readiness before Laravel initialization)
- Node.js 24.22.2
- Composer 2.9.5 (verify execution under Laragon PHP 8.4.27)
- Required PHP extensions: `bcmath`, `pdo_pgsql`, `pgsql`, `intl`, `mbstring`, `openssl`, `gd`, `zip`, `fileinfo`

Do not claim the local environment is fully operational until it has been verified directly.

### Testing and Additional Libraries
- **Pest** for automated testing (standardized test runner; run against PostgreSQL)
- **Recharts** for dashboard charts and data visualization (Phase 5)
- **Streamed CSV export** using standard PHP/Laravel streaming for initial reports
- **Authorization:** Use `workspace_memberships.role` and Laravel Policies for MVP. Do **not** install Spatie Laravel Permission unless future requirements justify it.
- **Deferred dependencies (do not install in MVP):** Laravel Excel, DomPDF, Redis, S3 SDKs, and other packages without an immediate approved requirement.

Do not install unnecessary dependencies.

## 3. Project Architecture

Use a **Modular Monolith Architecture** inside one Laravel application. Do not introduce microservices.

Organize domain logic under `app/Domain/{ModuleName}/` using exactly these eight modules:
- `Workspaces`
- `Catalog`
- `Inventory`
- `Sales`
- `Finance`
- `Contacts`
- `Reporting`
- `Billing` (reserved for future post-MVP SaaS subscription functionality; not implemented in MVP)

Keep the code maintainable, reusable, and easy to understand. Do not introduce unnecessary architectural complexity or empty abstractions.

## 4. Multi-Tenancy Requirements

Bizeon uses a **shared database and shared schema** architecture with `workspace_id` tenant isolation.

Core rules:

1. Every tenant-owned record must be associated with the appropriate non-null `workspace_id`.
2. Users can belong to multiple workspaces via `workspace_memberships`.
3. Workspace context must be **URL-scoped** (for example: `/w/{workspace:slug}/dashboard`).
4. Never trust a client-provided `workspace_id` as authorization.
5. Verify both active workspace status and active membership on every relevant request.
6. Every tenant-scoped query must enforce workspace isolation (never rely on frontend filtering).
7. Validate workspace ownership in backend policies, services, Form Requests, and controllers.
8. Use PostgreSQL composite unique constraints and composite foreign keys where appropriate to strengthen tenant data integrity.
9. Return `404` responses for resources belonging to another workspace where appropriate.
10. Queued jobs and exports must explicitly carry and verify workspace context.
11. Display a static workspace label for users with only one workspace; when a user belongs to 2+ active workspaces, an interactive multi-workspace switcher in the sidebar is implemented early in Phase 1 (originally scheduled for Phase 6) with verified server-side switching (`POST /w/{workspace:slug}/switch`).

Platform administration is kept separate from tenant roles and is documented as a future post-MVP capability (no platform admin console in MVP).

**Tenant isolation is mandatory and must be treated as a critical security requirement.**

## 5. Coding Standards

### General Rules
- Write clean, readable, and maintainable code.
- Prefer simple solutions over unnecessarily complex implementations.
- Use meaningful names for variables, functions, classes, and components.
- Avoid duplicated code.
- Keep functions and components focused on one responsibility.
- Follow Laravel, React, and TypeScript conventions.
- Use reusable components when appropriate.
- Do not modify unrelated files without a clear reason.

### Backend Rules
- Keep business logic out of controllers whenever practical.
- Use Form Requests for validation.
- Use Policies or equivalent authorization mechanisms.
- Use database transactions for operations that modify related records.
- Calculate important financial values on the server.
- Never trust totals, prices, discounts, or permissions sent by the frontend.
- Use Eloquent relationships appropriately.
- Handle errors consistently.

### Frontend Rules
- Use React with TypeScript.
- Build reusable UI components.
- Use consistent layouts, spacing, typography, and colors.
- Keep forms user-friendly and provide clear validation feedback.
- Include loading, empty, success, and error states where relevant.
- Ensure responsive behavior on desktop, tablet, and mobile.
- Avoid unnecessary animations and visual clutter.

## 6. Database and Data Integrity

- Use PostgreSQL as the primary database and migrations for all schema changes.
- Use **UUIDv7** stored in native PostgreSQL `UUID` columns for primary keys.
- Use `NUMERIC(19,4)` for monetary values and fractional inventory/line quantities. Never use floating-point values for financial calculations.
- Each workspace has one `default_currency`; MVP transactions use that currency (no multi-currency accounting or FX conversion in MVP). Currency validation currently uses a **provisional** ICU ISO 4217 filter excluding synthetic/metal codes pending a finalized launch allowlist.
- **Tax calculation is deferred in MVP.** Do not imply jurisdiction-specific tax compliance.
- SKU is optional; when provided, enforce uniqueness within its workspace.
- **Negative stock is not allowed in MVP.** Use cached `stock_balances` together with immutable `stock_movements`, updated atomically inside concurrency-safe transactions.
- Use composite unique constraints and composite foreign keys on tenant-owned parent/child records where appropriate, plus `CHECK` constraints for amounts, quantities, statuses, and roles.
- Use a workspace-scoped sequence mechanism (`invoice_sequences`) for invoice numbering. Never use `MAX(invoice_number) + 1`.
- Use idempotency keys for sales and payment creation, snapshot historical unit costs (`unit_cost_snapshot`) on sale items, and prevent payments from exceeding the sale's outstanding balance.
- **Do not physically delete posted financial or inventory records.** Use void/reversal workflows to preserve history and keep sales payments strictly separate from standalone income entries to prevent double-counting.
- Keep an append-only audit trail for important business activities.

For sales operations, ensure that sales records, sale items, payments, refunds, and inventory movements remain consistent.

## 7. Security Requirements

Security must be considered throughout development.

Mandatory practices:
- Validate all user inputs on the backend.
- Enforce authentication and authorization.
- Protect tenant-owned data.
- Use CSRF protection where applicable.
- Never expose passwords, API keys, or secrets.
- Never commit `.env` files or credentials to GitHub.
- Use environment variables for sensitive configuration.
- Avoid mass assignment vulnerabilities.
- Apply rate limiting to sensitive endpoints where appropriate.
- Return only the data required by the frontend.

## 8. UI/UX Design Guidelines

Follow the **Premium Minimalist SaaS** design direction:
- **Light-only theme for MVP** (no light/dark toggle in MVP).
- Calm operational interface with dials **`ENERGY: 1 / RHYTHM: 1 / MOTION: 1`**.
- Primary accent: deep indigo (`#4338CA`); soft off-white background (`#F8FAFC`); Inter typography; subtle borders and restrained shadows.
- Validate color contrast before implementation.
- Never display non-functional buttons, dead navigation links, fake dashboard metrics, or unimplemented notification controls.
- Show only modules that are actually available in the current phase.
- Keep public marketing pages minimal until real product claims, pricing, privacy policy, and terms are ready.
- Ensure responsive behavior and accessibility across desktop, tablet, and mobile.

Refer to `docs/UI_DESIGN_GUIDELINES.md` for the detailed design specifications.

## 9. Development Workflow

Follow an incremental development process.

Before implementing a feature:

1. Read the relevant project documentation.
2. Understand the existing project structure.
3. Identify dependencies and affected modules.
4. Explain the proposed implementation.
5. Identify potential security and data integrity concerns.

During implementation:

1. Work on one feature or logical task at a time.
2. Follow the existing architecture and coding standards.
3. Avoid changing unrelated functionality.
4. Implement backend validation and authorization.
5. Add automated tests for important functionality.
6. Run relevant tests after making changes.

After implementation:

1. Summarize the changes.
2. List the files created or modified.
3. Explain how to test the feature.
4. Report any known limitations or unresolved issues.

Do not claim that a feature is complete unless it has been implemented and appropriately verified.

## 10. Testing Requirements

Use **Pest** for automated backend testing, executed against PostgreSQL so constraints, `NUMERIC(19,4)` precision, composite foreign keys, partial unique indexes, and row locking are faithfully verified.

Prioritize tests for:
- Authentication
- Workspace access and URL-scoped context
- Tenant data isolation (including `404` responses, queued jobs, and exports)
- Role and permission checks (`owner`, `manager`, `staff`)
- Product management (including optional workspace-scoped SKU)
- Inventory operations (concurrency, no negative stock, immutable movements)
- Sales transactions (idempotency, invoice sequences, `unit_cost_snapshot`, overpayment prevention, void/refund reversals)
- Financial calculations (no double-counting, reversal workflows)
- Critical business workflows

Test both successful and unsuccessful scenarios. Never assume that frontend restrictions are sufficient security controls.

## 11. AI-Assisted Development Rules

Google Antigravity is used as the AI-assisted development environment.

The AI agent must:

- Read this `AGENTS.md` before starting work.
- Read relevant files inside the `docs/` directory.
- Inspect existing code before modifying it.
- Follow the documented requirements.
- Avoid inventing business requirements without clarification.
- Ask before making major architectural changes.
- Explain important technical decisions.
- Avoid generating the entire application in one large implementation.
- Prioritize correctness, security, and maintainability over coding speed.

If documentation conflicts with the existing implementation, explain the conflict and propose a solution before making significant changes.

## 12. Project Documentation

The following documents define the product requirements and development direction:

- `docs/PRD.md` — Product Requirements Document.
- `docs/TECH_STACK.md` — Technology stack and architecture.
- `docs/DATABASE_SCHEMA.md` — Database structure and relationships.
- `docs/USER_FLOW.md` — User journeys and application workflows.
- `docs/UI_DESIGN_GUIDELINES.md` — UI/UX design standards.
- `docs/DEVELOPMENT_ROADMAP.md` — Development phases and priorities.
- `docs/CODING_RULES.md` — Detailed coding standards.

Always consult the relevant documentation before implementing a feature.

## 13. MVP Development Priority

Follow the standardized roadmap defined in `docs/DEVELOPMENT_ROADMAP.md`:

- **Phase 0 – Alignment:** Finalize documentation, commit documentation baseline, verify local development environment.
- **Phase 1 – Foundation & Tenancy:** Laravel initialization, authentication, workspace creation and onboarding, URL-scoped workspace middleware, Owner/Manager/Staff roles, authorization and audit logging, application shell, and empty-state dashboard without fake metrics. *(Implemented early ahead of the original Phase 6 schedule: multi-workspace switcher for users with 2+ active workspaces, owner workspace profile edit endpoint `PATCH /w/{workspace:slug}/settings` with dialog, and backend role-update endpoint `PATCH /w/{workspace:slug}/memberships/{membership}/role`.)*
- **Phase 2 – Catalog & Inventory:** Categories and products, stock balances and immutable stock movements, opening stock, stock-in/out/adjustments, search, filtering, and pagination.
- **Phase 3 – Sales & Payments:** Sales and sale items, invoice numbering, payments, idempotency, draft/confirmation/partial payment/paid/void/refund workflows, and transactional inventory updates.
- **Phase 4 – Contacts & Basic Finance:** Customers and suppliers, income and expenses, financial history, and reversal workflows.
- **Phase 5 – Dashboard & Reports:** Real KPI metrics, sales trends, best-selling products, low-stock information, sales/inventory/income/expense reports, and CSV exports.
- **Phase 6 – Team Management:** Team invitations, full member management UI, dedicated workspace settings pages, and any remaining role/switcher polish. *(Core backend role updates, owner profile editing, and multi-workspace switching were implemented early in Phase 1.)*
- **Phase 7 – Hardening & Pilot Readiness:** Security review, tenant isolation testing, performance review, accessibility and responsive testing, backup and restore verification, and Anti-Slop Delivery Gate.
- **Post-MVP:** SaaS subscription billing, platform administration, multi-branch support, purchase orders, multi-currency FX, PDF and XLSX exports, and other advanced capabilities.

## 14. Final Principles

Always prioritize:

1. Security and tenant isolation.
2. Data integrity and accuracy.
3. Simple and maintainable architecture.
4. Consistent UI/UX.
5. Reliable business workflows.
6. Automated testing.
7. Incremental development.

Build a product that is practical, scalable, professional, and suitable for real-world small and medium-sized businesses.

## 15. Design Research and Anti-Slop Guidelines

### Anti-Slop
- Use the installed Anti-Slop plugin in **during mode** for future UI, frontend, copy, accessibility, responsive layout, and code-comment work.
- Do not duplicate the Anti-Slop rulebook in project docs; read and follow the installed Anti-Slop skills directly when working on applicable tasks.
- Do not apply visual UI audits to pure documentation or backend-only tasks.
- Run and report the required **Anti-Slop Delivery Gate** (PASS/FAIL) before completing future UI/frontend tasks.

### Mobbin
- Mobbin is registered as an MCP server for UI/UX design research, but **live authentication and account entitlement are not yet verified**. Treat it as a design research tool, not a guaranteed available service.
- When available before implementing a major UI screen, research relevant real-world references, compare patterns, and adapt useful ideas to Bizeon's own design system without cloning another product.
- If Mobbin is unavailable or refused, explain the limitation and ask for user-provided references. Never pretend Mobbin research was performed.

### Final Quality Review (Major Frontend Tasks)
Report: design references considered, key design decisions, responsive behavior, accessibility considerations, Anti-Slop Delivery Gate results, and remaining issues or limitations.