# Database Schema

> **Product:** `Bizeon`  
> **Status:** Aligned conceptual schema v1.1  
> **Database:** PostgreSQL (intended local runtime: PostgreSQL 18)

## 1. Conventions

- **Primary keys:** **UUIDv7** stored in native PostgreSQL `UUID` columns (`id UUID PRIMARY KEY`) for all Bizeon domain tables. (`users.id` uses `BIGINT` as initialized by Laravel's Starter Kit authentication and passkey migrations in Phase 0.)
- **Timestamps:** `created_at`, `updated_at` (`TIMESTAMPTZ`); store UTC and render in the workspace timezone.
- **Tenant-owned tables:** Include non-null `workspace_id UUID NOT NULL REFERENCES workspaces(id) ON DELETE RESTRICT`.
- **Composite tenant integrity:** Tenant-owned parent tables expose `UNIQUE (workspace_id, id)` so child tables enforce same-workspace references using PostgreSQL composite foreign keys `(workspace_id, <parent_id>) REFERENCES <parent>(workspace_id, id) ON DELETE RESTRICT`.
- **Money:** Use `NUMERIC(19,4)` plus ISO 4217 `currency CHAR(3)`. Never use floating-point types for money.
- **Currency policy (MVP):** Each workspace has one `default_currency`. All MVP transactions must use the workspace's `default_currency` (stored on transaction rows for historical integrity). Multi-currency accounting and FX conversion are excluded from MVP.
- **Tax policy (MVP):** Tax calculation and tax columns are **deferred in MVP**. Do not imply jurisdiction-specific tax compliance.
- **Quantities:** Support fractional quantities using `NUMERIC(19,4)` across products (reorder level), stock balances, stock movements, sale items, and refund items.
- **SKU policy (MVP):** `products.sku` is optional (`NULL` when blank). Enforce workspace-scoped uniqueness via a partial unique index when SKU is provided.
- **Soft deletes and history preservation:** Archive master records (`is_active = false`) instead of deleting referenced rows. Never physically delete posted sales, payments, refunds, income entries, expenses, stock movements, or audit logs.
- **Actor preservation:** Foreign keys to `users(id)` for historical actors use `ON DELETE RESTRICT`.
- **Constraints and indexes:** Enforce invariants in PostgreSQL (`UNIQUE`, composite FKs, `CHECK` constraints) as well as inside application validation and transactions.

## 2. Core entity map

```text
users --< workspace_memberships >-- workspaces
workspaces --< invitations
workspaces --- invoice_sequences
workspaces --< categories
workspaces --< products --- stock_balances
workspaces --< stock_movements >-- products
workspaces --< customers
workspaces --< suppliers
workspaces --< sales --< sale_items >-- products
sales --< payments
sales --< sale_refunds --< sale_refund_items >-- sale_items
workspaces --< expenses (optional category, optional supplier)
workspaces --< income_entries (optional category, optional customer)
workspaces --< audit_logs
```

## 3. MVP tables

### users
- `id` `BIGINT` (PK, auto-increment from Phase 0 Laravel Starter Kit)
- `name`
- `email` (unique, normalized lowercase)
- `password`
- `email_verified_at` (nullable `TIMESTAMPTZ`)
- `remember_token` (nullable)
- timestamps

*Note: Platform administration is kept separate from tenant roles and is deferred to Post-MVP. Do not add platform-admin columns or tables to the MVP schema.*

### workspaces
- `id` UUID (UUIDv7, PK)
- `name`
- `slug` (globally unique; used in URL-scoped routes `/w/{workspace:slug}/...`)
- `business_type` (nullable)
- `country_code` (ISO 3166-1 alpha-2)
- `default_currency` (ISO 4217 `CHAR(3)`)
- `timezone` (IANA timezone)
- `locale` (BCP 47, e.g. `en-US`)
- `status` (`active`, `suspended`, `pending_deletion`)
- timestamps

### workspace_memberships
- `id` UUID (UUIDv7, PK)
- `workspace_id` UUID (FK -> `workspaces.id`, `ON DELETE RESTRICT`)
- `user_id` `BIGINT` (FK -> `users.id`, `ON DELETE RESTRICT`)
- `role` (`owner`, `manager`, `staff`) — MVP authorization source (no Spatie Laravel Permission)
- `status` (`invited`, `active`, `suspended`)
- `joined_at` (nullable `TIMESTAMPTZ`)
- timestamps
- Unique: `(workspace_id, user_id)`
- Index: `(user_id, status)`

### invitations (Phase 6)
- `id` UUID (UUIDv7, PK)
- `workspace_id` UUID (FK -> `workspaces.id`, `ON DELETE RESTRICT`)
- `email`
- `role` (`owner`, `manager`, `staff`)
- `token_hash` (unique; never store raw invitation token)
- `expires_at` (`TIMESTAMPTZ`)
- `accepted_at` (nullable `TIMESTAMPTZ`)
- `invited_by_user_id` `BIGINT` (FK -> `users.id`, `ON DELETE RESTRICT`)
- timestamps

### invoice_sequences
- `workspace_id` UUID (PK, FK -> `workspaces.id`, `ON DELETE RESTRICT`)
- `prefix` `VARCHAR(16)` NOT NULL DEFAULT `'INV'`
- `next_number` `BIGINT` NOT NULL DEFAULT `1`
- `padding` `SMALLINT` NOT NULL DEFAULT `6`
- `updated_at` (`TIMESTAMPTZ`)

**Safe allocation strategy:** Allocate invoice numbers inside the sale confirmation transaction using a row-locked update (`SELECT ... FOR UPDATE` or atomic `INSERT ... ON CONFLICT (workspace_id) DO UPDATE SET next_number = invoice_sequences.next_number + 1 RETURNING next_number - 1`). Never use `MAX(invoice_number) + 1`. Format as `{prefix}-{zero-padded number}` (e.g., `INV-000001`). Assigning the final number on confirmation avoids gaps from abandoned drafts.

### categories
- `id` UUID (UUIDv7, PK)
- `workspace_id` UUID NOT NULL (FK -> `workspaces.id`, `ON DELETE RESTRICT`)
- `name`
- `type` (`product`, `income`, `expense`)
- `parent_id` UUID (nullable)
- `is_active` boolean NOT NULL DEFAULT `true`
- timestamps
- Unique: `(workspace_id, id)`
- Unique: `(workspace_id, type, name)`
- Composite FK: `(workspace_id, parent_id) -> categories(workspace_id, id)` (`ON DELETE RESTRICT`)

### products
- `id` UUID (UUIDv7, PK)
- `workspace_id` UUID NOT NULL (FK -> `workspaces.id`, `ON DELETE RESTRICT`)
- `category_id` UUID (nullable)
- `sku` (nullable; blank inputs normalized to `NULL`)
- `name`
- `description` (nullable)
- `unit`
- `cost_price` `NUMERIC(19,4)` NOT NULL
- `selling_price` `NUMERIC(19,4)` NOT NULL
- `reorder_level` `NUMERIC(19,4)` NOT NULL DEFAULT `0`
- `track_stock` boolean NOT NULL DEFAULT `true`
- `is_active` boolean NOT NULL DEFAULT `true`
- timestamps
- Unique: `(workspace_id, id)`
- Partial unique index: `(workspace_id, sku) WHERE sku IS NOT NULL AND sku <> ''`
- Composite FK: `(workspace_id, category_id) -> categories(workspace_id, id)` (`ON DELETE RESTRICT`)

### stock_balances
Cached current stock quantity per product (reconcilable against the sum of `stock_movements.quantity_delta`).
- `id` UUID (UUIDv7, PK)
- `workspace_id` UUID NOT NULL (FK -> `workspaces.id`, `ON DELETE RESTRICT`)
- `product_id` UUID NOT NULL
- `quantity_on_hand` `NUMERIC(19,4)` NOT NULL DEFAULT `0`
- `updated_at` (`TIMESTAMPTZ`)
- Unique: `(workspace_id, product_id)`
- Composite FK: `(workspace_id, product_id) -> products(workspace_id, id)` (`ON DELETE RESTRICT`)

### stock_movements
Immutable, append-only inventory ledger.
- `id` UUID (UUIDv7, PK)
- `workspace_id` UUID NOT NULL (FK -> `workspaces.id`, `ON DELETE RESTRICT`)
- `product_id` UUID NOT NULL
- `movement_type` (`opening`, `purchase`, `sale`, `adjustment`, `return`, `reversal`)
- `quantity_delta` `NUMERIC(19,4)` NOT NULL (signed, non-zero)
- `quantity_before` `NUMERIC(19,4)` NOT NULL
- `quantity_after` `NUMERIC(19,4)` NOT NULL
- `reference_type` (nullable; allow-listed source type, e.g. `sale`, `sale_refund`)
- `reference_id` UUID (nullable)
- `reason` (nullable; required for manual adjustments and reversals)
- `created_by_user_id` `BIGINT` NOT NULL (FK -> `users.id`, `ON DELETE RESTRICT`)
- `occurred_at` (`TIMESTAMPTZ`) NOT NULL
- `created_at` (`TIMESTAMPTZ`) NOT NULL
- Composite FK: `(workspace_id, product_id) -> products(workspace_id, id)` (`ON DELETE RESTRICT`)
- Index: `(workspace_id, product_id, occurred_at)`

### customers
- `id` UUID (UUIDv7, PK)
- `workspace_id` UUID NOT NULL (FK -> `workspaces.id`, `ON DELETE RESTRICT`)
- `name`
- `email` (nullable)
- `phone` (nullable)
- `address` (nullable)
- `notes` (nullable)
- `is_active` boolean NOT NULL DEFAULT `true`
- timestamps
- Unique: `(workspace_id, id)`

### suppliers
- `id` UUID (UUIDv7, PK)
- `workspace_id` UUID NOT NULL (FK -> `workspaces.id`, `ON DELETE RESTRICT`)
- `name`
- `email` (nullable)
- `phone` (nullable)
- `address` (nullable)
- `notes` (nullable)
- `is_active` boolean NOT NULL DEFAULT `true`
- timestamps
- Unique: `(workspace_id, id)`

### sales
- `id` UUID (UUIDv7, PK)
- `workspace_id` UUID NOT NULL (FK -> `workspaces.id`, `ON DELETE RESTRICT`)
- `customer_id` UUID (nullable)
- `idempotency_key` `VARCHAR(128)` NOT NULL
- `invoice_number` `VARCHAR(64)` (nullable for drafts; assigned from `invoice_sequences` on confirmation)
- `status` (`draft`, `confirmed`, `partially_paid`, `paid`, `voided`)
- `subtotal` `NUMERIC(19,4)` NOT NULL
- `discount_total` `NUMERIC(19,4)` NOT NULL DEFAULT `0`
- `grand_total` `NUMERIC(19,4)` NOT NULL
- `currency` `CHAR(3)` NOT NULL (must equal workspace `default_currency` in MVP)
- `sale_date` `DATE` NOT NULL
- `notes` (nullable)
- `created_by_user_id` `BIGINT` NOT NULL (FK -> `users.id`, `ON DELETE RESTRICT`)
- `confirmed_at` (nullable `TIMESTAMPTZ`)
- `voided_at` (nullable `TIMESTAMPTZ`)
- `voided_by_user_id` `BIGINT` (nullable FK -> `users.id`, `ON DELETE RESTRICT`)
- `void_reason` (nullable `TEXT`)
- timestamps
- Unique: `(workspace_id, id)`
- Unique: `(workspace_id, idempotency_key)`
- Partial unique index: `(workspace_id, invoice_number) WHERE invoice_number IS NOT NULL`
- Composite FK: `(workspace_id, customer_id) -> customers(workspace_id, id)` (`ON DELETE RESTRICT`)

*Tax calculation columns (`tax_total`, `tax_amount`) are intentionally deferred until Post-MVP.*

### sale_items
- `id` UUID (UUIDv7, PK)
- `workspace_id` UUID NOT NULL (FK -> `workspaces.id`, `ON DELETE RESTRICT`)
- `sale_id` UUID NOT NULL
- `product_id` UUID NOT NULL
- `product_name_snapshot` NOT NULL
- `sku_snapshot` (nullable)
- `quantity` `NUMERIC(19,4)` NOT NULL
- `unit_price` `NUMERIC(19,4)` NOT NULL
- `unit_cost_snapshot` `NUMERIC(19,4)` NOT NULL
- `discount_amount` `NUMERIC(19,4)` NOT NULL DEFAULT `0`
- `line_total` `NUMERIC(19,4)` NOT NULL
- timestamps
- Unique: `(workspace_id, id)`
- Composite FK: `(workspace_id, sale_id) -> sales(workspace_id, id)` (`ON DELETE RESTRICT`)
- Composite FK: `(workspace_id, product_id) -> products(workspace_id, id)` (`ON DELETE RESTRICT`)

Snapshot fields (`product_name_snapshot`, `sku_snapshot`, `unit_price`, and `unit_cost_snapshot`) preserve historical invoice lines and gross profit estimates when a product is later renamed, repriced, or has its cost updated.

### payments
Records customer payments applied strictly against a sale in MVP (standalone non-sale income belongs in `income_entries`).
- `id` UUID (UUIDv7, PK)
- `workspace_id` UUID NOT NULL (FK -> `workspaces.id`, `ON DELETE RESTRICT`)
- `sale_id` UUID NOT NULL
- `idempotency_key` `VARCHAR(128)` NOT NULL
- `amount` `NUMERIC(19,4)` NOT NULL
- `currency` `CHAR(3)` NOT NULL (must equal workspace `default_currency` in MVP)
- `method` (`cash`, `bank_transfer`, `card`, `other`)
- `status` (`pending`, `completed`, `failed`, `voided`)
- `reference` (nullable)
- `paid_at` (nullable `TIMESTAMPTZ`)
- `recorded_by_user_id` `BIGINT` NOT NULL (FK -> `users.id`, `ON DELETE RESTRICT`)
- `voided_at` (nullable `TIMESTAMPTZ`)
- `voided_by_user_id` `BIGINT` (nullable FK -> `users.id`, `ON DELETE RESTRICT`)
- `void_reason` (nullable `TEXT`)
- timestamps
- Unique: `(workspace_id, id)`
- Unique: `(workspace_id, idempotency_key)`
- Composite FK: `(workspace_id, sale_id) -> sales(workspace_id, id)` (`ON DELETE RESTRICT`)

**Payment status and overpayment rules:**
- `net_paid` for a sale = `SUM(payments.amount WHERE status = 'completed') - SUM(sale_refunds.amount)`.
- Before recording a completed payment, lock the `sales` row (`FOR UPDATE`) and verify `new_amount <= (sales.grand_total - net_paid)`. Overpayment is disallowed in MVP.
- Update sale status atomically inside the same transaction: `confirmed` (`net_paid = 0`), `partially_paid` (`0 < net_paid < grand_total`), `paid` (`net_paid = grand_total`).
- Use `status = 'voided'` only for erroneous entries never actually received; use `sale_refunds` when returning collected funds to a customer.

### sale_refunds
Immutable compensating records for full or partial refunds against a confirmed/partially paid/paid sale.
- `id` UUID (UUIDv7, PK)
- `workspace_id` UUID NOT NULL (FK -> `workspaces.id`, `ON DELETE RESTRICT`)
- `sale_id` UUID NOT NULL
- `payment_id` UUID (nullable; links to a specific payment when applicable)
- `idempotency_key` `VARCHAR(128)` NOT NULL
- `amount` `NUMERIC(19,4)` NOT NULL
- `currency` `CHAR(3)` NOT NULL (must equal workspace `default_currency` in MVP)
- `method` (`cash`, `bank_transfer`, `card`, `other`)
- `reference` (nullable)
- `reason` `TEXT` NOT NULL
- `restock_items` boolean NOT NULL DEFAULT `false`
- `refunded_by_user_id` `BIGINT` NOT NULL (FK -> `users.id`, `ON DELETE RESTRICT`)
- `refunded_at` (`TIMESTAMPTZ`) NOT NULL
- `created_at` (`TIMESTAMPTZ`) NOT NULL
- Unique: `(workspace_id, id)`
- Unique: `(workspace_id, idempotency_key)`
- Composite FK: `(workspace_id, sale_id) -> sales(workspace_id, id)` (`ON DELETE RESTRICT`)
- Composite FK: `(workspace_id, payment_id) -> payments(workspace_id, id)` (`ON DELETE RESTRICT`)

Before inserting a refund, lock the `sales` row (`FOR UPDATE`) and verify `refund_amount <= net_paid`. Refunds cannot exceed funds actually collected.

### sale_refund_items
Tracks per-line quantities and amounts refunded (and whether stock was returned) without modifying original `sale_items`.
- `id` UUID (UUIDv7, PK)
- `workspace_id` UUID NOT NULL (FK -> `workspaces.id`, `ON DELETE RESTRICT`)
- `sale_refund_id` UUID NOT NULL
- `sale_item_id` UUID NOT NULL
- `product_id` UUID NOT NULL
- `quantity` `NUMERIC(19,4)` NOT NULL
- `amount` `NUMERIC(19,4)` NOT NULL
- `restocked` boolean NOT NULL DEFAULT `false`
- `created_at` (`TIMESTAMPTZ`) NOT NULL
- Composite FK: `(workspace_id, sale_refund_id) -> sale_refunds(workspace_id, id)` (`ON DELETE RESTRICT`)
- Composite FK: `(workspace_id, sale_item_id) -> sale_items(workspace_id, id)` (`ON DELETE RESTRICT`)
- Composite FK: `(workspace_id, product_id) -> products(workspace_id, id)` (`ON DELETE RESTRICT`)

### expenses
- `id` UUID (UUIDv7, PK)
- `workspace_id` UUID NOT NULL (FK -> `workspaces.id`, `ON DELETE RESTRICT`)
- `category_id` UUID (nullable)
- `supplier_id` UUID (nullable; optional link to a supplier without full purchase orders)
- `description`
- `amount` `NUMERIC(19,4)` NOT NULL
- `currency` `CHAR(3)` NOT NULL (must equal workspace `default_currency` in MVP)
- `expense_date` `DATE` NOT NULL
- `payment_method` (nullable)
- `reference` (nullable)
- `status` (`posted`, `voided`) NOT NULL DEFAULT `'posted'`
- `voided_at` (nullable `TIMESTAMPTZ`)
- `voided_by_user_id` `BIGINT` (nullable FK -> `users.id`, `ON DELETE RESTRICT`)
- `void_reason` (nullable `TEXT`)
- `reversal_of_id` UUID (nullable; links a correcting entry to a prior voided entry)
- `created_by_user_id` `BIGINT` NOT NULL (FK -> `users.id`, `ON DELETE RESTRICT`)
- timestamps
- Unique: `(workspace_id, id)`
- Composite FK: `(workspace_id, category_id) -> categories(workspace_id, id)` (`ON DELETE RESTRICT`)
- Composite FK: `(workspace_id, supplier_id) -> suppliers(workspace_id, id)` (`ON DELETE RESTRICT`)
- Composite FK: `(workspace_id, reversal_of_id) -> expenses(workspace_id, id)` (`ON DELETE RESTRICT`)

### income_entries
Records standalone non-sale income only. Sales payments live strictly in `payments` to prevent double-counting.
- `id` UUID (UUIDv7, PK)
- `workspace_id` UUID NOT NULL (FK -> `workspaces.id`, `ON DELETE RESTRICT`)
- `category_id` UUID (nullable)
- `customer_id` UUID (nullable; optional link for non-sale customer receipts)
- `description`
- `amount` `NUMERIC(19,4)` NOT NULL
- `currency` `CHAR(3)` NOT NULL (must equal workspace `default_currency` in MVP)
- `income_date` `DATE` NOT NULL
- `reference` (nullable)
- `status` (`posted`, `voided`) NOT NULL DEFAULT `'posted'`
- `voided_at` (nullable `TIMESTAMPTZ`)
- `voided_by_user_id` `BIGINT` (nullable FK -> `users.id`, `ON DELETE RESTRICT`)
- `void_reason` (nullable `TEXT`)
- `reversal_of_id` UUID (nullable; links a correcting entry to a prior voided entry)
- `created_by_user_id` `BIGINT` NOT NULL (FK -> `users.id`, `ON DELETE RESTRICT`)
- timestamps
- Unique: `(workspace_id, id)`
- Composite FK: `(workspace_id, category_id) -> categories(workspace_id, id)` (`ON DELETE RESTRICT`)
- Composite FK: `(workspace_id, customer_id) -> customers(workspace_id, id)` (`ON DELETE RESTRICT`)
- Composite FK: `(workspace_id, reversal_of_id) -> income_entries(workspace_id, id)` (`ON DELETE RESTRICT`)

### audit_logs
Append-only workspace activity log (no `updated_at`; restrict update/delete in application code via Eloquent `updating`/`deleting` model events — bulk query builder updates/deletes and raw `DB::table()` mutations bypass model events and must not be used).
- `id` UUID (UUIDv7, PK)
- `workspace_id` UUID NOT NULL (FK -> `workspaces.id`, `ON DELETE RESTRICT`)
- `actor_user_id` `BIGINT` (nullable FK -> `users.id`, `ON DELETE RESTRICT` for system events)
- `action`
- `subject_type` (allow-listed entity key)
- `subject_id` UUID
- `metadata` `JSONB` (allow-listed, non-sensitive details only; never store passwords, tokens, or payment secrets)
- `ip_address` (nullable; only if justified by security policy)
- `created_at` (`TIMESTAMPTZ`) NOT NULL

*Note: If platform-level audit events are added Post-MVP, revisit making `workspace_id` nullable via a new migration.*

## 4. Required CHECK constraints (PostgreSQL)

- `workspaces`: `status IN ('active', 'suspended', 'pending_deletion')`
- `workspace_memberships`: `role IN ('owner', 'manager', 'staff')`, `status IN ('invited', 'active', 'suspended')`
- `invitations`: `role IN ('owner', 'manager', 'staff')`
- `invoice_sequences`: `next_number >= 1`, `padding BETWEEN 1 AND 12`
- `categories`: `type IN ('product', 'income', 'expense')`, `parent_id IS NULL OR parent_id <> id`
- `products`: `cost_price >= 0`, `selling_price >= 0`, `reorder_level >= 0`
- `stock_balances`: `quantity_on_hand >= 0` (negative stock disallowed in MVP)
- `stock_movements`: `movement_type IN ('opening', 'purchase', 'sale', 'adjustment', 'return', 'reversal')`, `quantity_delta <> 0`, `quantity_before >= 0`, `quantity_after >= 0`, `quantity_after = quantity_before + quantity_delta`
- `sales`: `status IN ('draft', 'confirmed', 'partially_paid', 'paid', 'voided')`, `subtotal >= 0`, `discount_total >= 0`, `discount_total <= subtotal`, `grand_total >= 0`, `grand_total = subtotal - discount_total`, void metadata required when `status = 'voided'` (`voided_at IS NOT NULL AND voided_by_user_id IS NOT NULL AND length(trim(void_reason)) > 0`), `confirmed_at IS NOT NULL` when `status IN ('confirmed', 'partially_paid', 'paid')`
- `sale_items`: `quantity > 0`, `unit_price >= 0`, `unit_cost_snapshot >= 0`, `discount_amount >= 0`, `line_total >= 0`
- `payments`: `amount > 0`, `method IN ('cash', 'bank_transfer', 'card', 'other')`, `status IN ('pending', 'completed', 'failed', 'voided')`, void metadata required when `status = 'voided'`
- `sale_refunds`: `amount > 0`, `method IN ('cash', 'bank_transfer', 'card', 'other')`, `length(trim(reason)) > 0`
- `sale_refund_items`: `quantity > 0`, `amount >= 0`
- `expenses`: `amount > 0`, `status IN ('posted', 'voided')`, void metadata required when `status = 'voided'`, `reversal_of_id IS NULL OR reversal_of_id <> id`
- `income_entries`: `amount > 0`, `status IN ('posted', 'voided')`, void metadata required when `status = 'voided'`, `reversal_of_id IS NULL OR reversal_of_id <> id`

Cross-row invariants (such as `payments` not exceeding `sales.grand_total`, `sale_refunds` not exceeding `net_paid`, and `sale_refund_items.quantity` not exceeding original sold quantity minus prior refunded quantity) are enforced inside database transactions with `FOR UPDATE` row locks on the parent `sales` row.

## 5. Financial & inventory reversal rules (no physical deletion)

| Record | Reversal / Correction Mechanism | Reporting & History Effect |
|---|---|---|
| **Draft sale** | May be edited or discarded before confirmation (no stock or payment posted). | No financial or inventory impact. |
| **Confirmed sale (void)** | Transition `status -> 'voided'` with `voided_at`, `voided_by_user_id`, `void_reason`; post compensating `stock_movements` (`movement_type = 'reversal'`) for tracked items; write `audit_logs` entry. | Original row and items remain intact; excluded from active sales totals. If payments exist, they must be voided (if erroneous) or refunded via `sale_refunds` first. |
| **Sale refund** | Insert immutable `sale_refunds` (+ `sale_refund_items`) with `reason`, actor, and timestamp; post `stock_movements` (`movement_type = 'return'`) for items with `restocked = true`; update `sales.status` atomically; write `audit_logs`. | Reduces `net_paid` and net cash collected; original sale and payment remain preserved. |
| **Payment entry** | Mark erroneous payments `status = 'voided'` with `voided_at`, `voided_by_user_id`, `void_reason` (never delete). Use `sale_refunds` for returned customer funds. | Voided payments remain in history but are excluded from `net_paid` and cash totals. |
| **Income / Expense entry** | Transition `status -> 'voided'` with `voided_at`, `voided_by_user_id`, `void_reason`; if correcting values, insert a new `posted` entry with `reversal_of_id` pointing to the voided entry; write `audit_logs`. | Reports aggregate `status = 'posted'` rows only; voided rows remain visible in history/audit trail without double-counting. |
| **Stock movement** | Append-only ledger; never update or delete. Correct mistakes via a new `adjustment`, `return`, or `reversal` movement with a reason. | `stock_balances.quantity_on_hand` always reconciles to `SUM(stock_movements.quantity_delta)`. |

**Double-counting prevention rule:** Cash inflow reports equal `(SUM(payments.amount WHERE status = 'completed') - SUM(sale_refunds.amount)) + SUM(income_entries.amount WHERE status = 'posted')`. Never add `sales.grand_total` on top of `payments`.

## 6. Future / Post-MVP tables (not created in MVP)

These tables are reserved for the `Billing` module and Post-MVP SaaS operations. Do **not** create migrations for them during MVP phases:
- `plans` (`id`, `code`, `name`, `description`, `price`, `currency`, `billing_interval`, `limits` JSONB, `features` JSONB, `is_active`, timestamps)
- `subscriptions` (`id`, `workspace_id`, `plan_id`, `provider`, `provider_customer_id`, `provider_subscription_id`, `status`, `current_period_start`, `current_period_end`, `cancel_at_period_end`, timestamps)
- `billing_events` (`id`, `workspace_id`, `provider`, `provider_event_id`, `event_type`, `processed_at`, `payload_reference`, timestamps; unique `(provider, provider_event_id)`)

Platform administration is likewise deferred to Post-MVP and kept strictly separate from tenant roles. No platform-admin tables or columns are included in the MVP schema.

## 7. Relationship and integrity rules

1. A user can belong to multiple workspaces.
2. A workspace has one or more memberships and at least one active owner.
3. Every tenant-owned foreign key is enforced for same-workspace ownership via composite FKs where appropriate.
4. Optional product SKU uniqueness is scoped to a workspace via partial unique index.
5. Invoice number uniqueness is scoped to a workspace via partial unique index and allocated via `invoice_sequences`.
6. Confirmed sale totals are calculated on the server using decimal arithmetic (`bcmath`).
7. Payment totals (net of refunds) cannot exceed `sales.grand_total`, and refunds cannot exceed `net_paid`.
8. Negative stock is disallowed in MVP.
9. Deleting/archiving a workspace must follow a documented retention and deletion policy.

## 8. Index recommendations

- `workspace_memberships(user_id, status)`
- `categories(workspace_id, type, is_active)`
- `products(workspace_id, is_active, name)`
- `products(workspace_id, sku) WHERE sku IS NOT NULL AND sku <> ''` (partial unique)
- `stock_movements(workspace_id, product_id, occurred_at)`
- `sales(workspace_id, sale_date, status)`
- `sales(workspace_id, invoice_number) WHERE invoice_number IS NOT NULL` (partial unique)
- `sales(workspace_id, idempotency_key)` (unique)
- `payments(workspace_id, sale_id, status)`
- `payments(workspace_id, idempotency_key)` (unique)
- `sale_refunds(workspace_id, sale_id, refunded_at)`
- `sale_refunds(workspace_id, idempotency_key)` (unique)
- `expenses(workspace_id, status, expense_date, category_id)`
- `income_entries(workspace_id, status, income_date, category_id)`
- `customers(workspace_id, name)`
- `suppliers(workspace_id, name)`
- `audit_logs(workspace_id, created_at)`

Validate index choices with actual PostgreSQL query plans as data grows.

## 9. Resolved decisions and remaining open items

**Resolved (standardized above):**
- Primary keys: UUIDv7 in native PostgreSQL `UUID` columns across Bizeon domain tables (`users.id` remains `BIGINT` from Phase 0 Starter Kit).
- Currency: Single `default_currency` per workspace in MVP.
- Tax: Deferred in MVP.
- Quantities: Fractional `NUMERIC(19,4)`.
- SKU: Optional; unique within workspace when provided.
- Stock strategy: Cached `stock_balances` + immutable `stock_movements`; negative stock disallowed in MVP.
- Financial history: Void/reversal workflows (no physical deletion of posted records).
- Invoice numbering: Workspace-scoped `invoice_sequences` table (no `MAX(invoice_number) + 1`).
- Authorization: `workspace_memberships.role` + Laravel Policies (no Spatie Laravel Permission in MVP).

**Remaining open before public launch:**
- Data retention and account/workspace deletion policy.
- Exact invoice prefix/format customization rules (if needed beyond `prefix` + `padding`).
