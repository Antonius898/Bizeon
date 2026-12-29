# Coding Rules for AI-Assisted Development

> **Product:** `Bizeon`  
> **Primary coding assistant:** Antigravity  
> **Status:** Aligned v1.1

These rules apply to human contributors and AI coding agents. Repository-level instructions may summarize this file, but must not contradict it.

## 1. General working agreement

1. Read `AGENTS.md` and relevant files in `docs/` before making changes.
2. Inspect the existing code before proposing edits.
3. Do not assume the repository is empty or replace working architecture without approval.
4. Work on one clearly scoped task at a time.
5. State assumptions and ask when a requirement affects security, data integrity, or product behavior.
6. Do not claim a feature works unless it has been implemented and verified.
7. Never fabricate test results, command output, API responses, or completed actions.

## 2. Planning before implementation

For each task, first provide:
- Goal and user story.
- Files/modules likely to change.
- Database changes, if any.
- Authorization and tenant-isolation implications.
- Acceptance criteria.
- Test plan.
- Risks or unresolved decisions.

For small, low-risk changes, keep the plan concise. For schema, authentication, billing, inventory, or financial changes, provide a more detailed plan and wait for approval if scope is ambiguous.

## 3. Backend rules

- Follow Laravel conventions and the modular monolith layout under `app/Domain/{ModuleName}/` (`Workspaces`, `Catalog`, `Inventory`, `Sales`, `Finance`, `Contacts`, `Reporting`, and post-MVP `Billing`).
- Keep controllers thin; move substantial business operations into focused actions/services.
- Use Form Requests or an equivalent centralized validation approach; scope every `Rule::exists` and `Rule::unique` on tenant tables by `workspace_id`.
- Use `workspace_memberships.role` and Laravel Policies/Gates for MVP authorization. Do not install Spatie Laravel Permission unless future requirements justify it.
- Never rely on frontend checks for security.
- Use mass-assignment allow-lists (`fillable`) or carefully controlled assignment.
- Use database transactions for multi-record business operations.
- Use row locks (`lockForUpdate()`) in deterministic `product_id` order where concurrent stock changes can cause race conditions, and lock parent `sales` rows before recording payments or refunds.
- Recalculate prices, discounts, and totals on the server using decimal math (`bcmath`, never float). Tax calculation is deferred in MVP.
- Allocate invoice numbers via a locked workspace-scoped `invoice_sequences` table; never use `MAX(invoice_number) + 1`.
- Use workspace-scoped idempotency keys for sales, payment, and refund creation.
- Use streamed CSV export in MVP with formula-injection neutralization; defer Laravel Excel and DomPDF.
- Avoid hidden business logic in model observers.
- Avoid unnecessary abstractions and generic repository layers without a concrete need.

## 4. Multi-tenancy rules — mandatory

- Resolve active workspace from **URL-scoped routes** (e.g., `/w/{workspace:slug}/dashboard`) validated against active workspace status and active membership.
- Never trust a client-provided `workspace_id` as authorization.
- Every tenant-owned query and mutation must be scoped to the active workspace (fail closed if unset), including raw SQL, `DB::table()`, and aggregate queries.
- Verify that related records belong to the same workspace (reinforced with PostgreSQL composite foreign keys).
- Enforce workspace-aware policies on read, create, update, delete, export, and nested routes.
- Return `404` responses for resources belonging to another workspace where appropriate.
- Queued jobs and exports must explicitly carry and verify workspace context.
- Add automated cross-tenant access tests for each new resource.
- Use UUIDv7 primary keys (never expose sequential IDs that enable enumeration).
- Keep platform administration separate from tenant roles as a future post-MVP capability (no platform admin console in MVP).

## 5. Database rules

- All schema changes use migrations targeting PostgreSQL.
- Use **UUIDv7** stored in native PostgreSQL `UUID` columns for primary keys.
- Add composite unique constraints, composite foreign keys `(workspace_id, <fk_id>)`, appropriate `CHECK` constraints, and indexes.
- Use `NUMERIC(19,4)` for money and fractional quantities; never float/double.
- Enforce a single `default_currency` per workspace in MVP; tax calculation is deferred in MVP.
- Product SKU is optional; when provided, enforce workspace-scoped uniqueness via a partial unique index.
- Disallow negative stock in MVP (`CHECK` constraint + transaction locking).
- Maintain cached `stock_balances` alongside immutable `stock_movements`.
- Do not edit an already-applied production migration; create a new migration.
- Seeders must use fictional demo data.
- Never physically delete posted sales, payments, refunds, income entries, expenses, or stock history; use void/reversal workflows.
- Keep sales payments separate from standalone income entries to prevent double-counting.
- Document any denormalized balance/cache and how it is reconciled.

## 6. Frontend rules

- Use React with TypeScript; avoid `any` unless justified and documented.
- Light-only theme for MVP (no light/dark toggle) with calm operational dials (`ENERGY: 1 / RHYTHM: 1 / MOTION: 1`).
- Prefer small, reusable components with clear responsibilities.
- Keep server data authoritative.
- Use shared form, table, modal, alert, and empty-state components.
- Handle loading, validation, empty, permission, and server-error states.
- Do not hardcode business calculations that should be authoritative on the server.
- Never show non-functional buttons, dead navigation links, fake dashboard metrics, unimplemented notification controls, or unbuilt modules.
- Display a static workspace label for single-workspace users; a sidebar multi-workspace switcher for users with 2+ active workspaces was implemented early in Phase 1 (originally scheduled for Phase 6).
- Use accessible labels, semantic elements, keyboard support, visible focus, and validated contrast.
- Avoid large components that combine data fetching, business rules, and presentation.
- Keep design tokens centralized and follow `docs/UI_DESIGN_GUIDELINES.md`.
- For UI work, follow the installed Anti-Slop skills in **during mode** and run the Anti-Slop Delivery Gate before completing tasks.

## 7. Naming and formatting

- Use clear, descriptive names.
- Follow Laravel naming conventions for models, migrations, routes, and policies.
- Use consistent TypeScript naming and formatting.
- Avoid unexplained abbreviations.
- Prefer explicit code over clever one-liners in critical business logic.
- Run formatters and linters before completion.

## 8. Security and privacy

- Never commit `.env`, API keys, passwords, private keys, or real customer data.
- Do not log passwords, tokens, payment credentials, or unnecessary personal data.
- Validate and authorize file uploads; store private files privately.
- Escape untrusted content.
- Rate-limit sensitive endpoints.
- Use secure session and cookie settings.
- Review dependency changes.
- Treat user-provided files and external content as untrusted input.

## 9. Testing rules

Standardize on **Pest** running against **PostgreSQL** (not SQLite) so constraints, `NUMERIC(19,4)`, partial unique indexes, composite foreign keys, and `FOR UPDATE` locking are accurately tested.

For each feature, add tests for:
- Expected successful behavior.
- Validation failures (including workspace-scoped `exists`/`unique` rules).
- Unauthorized access.
- Cross-tenant access (returning `404` where appropriate, plus job/export context checks).
- Edge cases and boundary values.
- Transaction rollback where relevant.

Critical modules:
- Inventory: concurrent adjustments, fractional quantities, negative stock blocked, immutable movement history, optional workspace-scoped SKU.
- Sales: server-side totals, discounts, `unit_cost_snapshot`, safe `invoice_sequences` concurrency, idempotency, payment status, overpayment blocked, void/refund reversals, rollback.
- Finance: date/status filters, workspace `default_currency`, no double-counting, void/reversal preservation (no physical deletion).
- Billing (post-MVP): webhook signature, idempotency, subscription state transitions.

Do not remove or weaken a failing test just to make a build pass. Explain the failure and fix the underlying issue.

## 10. Antigravity task workflow

Use this sequence for each task:

### A. Understand
- Read requirements and relevant code.
- Identify dependencies and existing conventions.
- Ask a focused question if a critical requirement is missing.

### B. Plan
- List intended changes.
- Identify migrations and tests.
- Flag security and tenant implications.

### C. Implement
- Make the smallest coherent change.
- Do not rewrite unrelated files.
- Keep dependencies minimal.
- Preserve existing working behavior.

### D. Verify
- Run relevant backend tests.
- Run frontend lint/typecheck.
- Run production build when appropriate.
- Inspect the diff.
- Confirm no secrets or unrelated generated files were added.

### E. Report
Summarize:
- What changed.
- Files changed.
- Commands/tests actually run and their results.
- Known limitations.
- Suggested next task.

## 11. Git workflow

- Use feature branches for meaningful changes.
- Make small, descriptive commits.
- Do not force-push or rewrite shared history without approval.
- Review `git diff` before committing.
- Keep generated build output and local environment files out of commits.
- Never commit code that has not passed the relevant checks without clearly documenting why.

## 12. Prohibited shortcuts

- No fake buttons or non-functional controls presented as complete.
- No hardcoded dashboard metrics in production pages.
- No frontend-only authorization.
- No unscoped tenant queries.
- No direct stock edits that bypass movement history.
- No deletion of posted sales, payments, refunds, income, expenses, or stock history to simulate reversals/refunds.
- No `MAX(invoice_number) + 1` invoice numbering.
- No silent swallowing of exceptions.
- No speculative dependency installation (e.g., Spatie Permission, Laravel Excel, DomPDF, Redis, S3) without an approved need.
- No broad refactor unrelated to the requested task.
