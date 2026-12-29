# User Flows

> **Product:** `Bizeon`  
> **Status:** Aligned v1.1

## 1. Primary journey

```text
Sign up
  -> Verify email
  -> Create workspace
  -> Set country, default currency, timezone, locale, and business type
  -> Land on empty-state dashboard (/w/{workspace:slug}/dashboard)
  -> Add first product
  -> Record opening stock
  -> Record first sale
  -> View dashboard and reports (Phase 5)
  -> Invite team members (Phase 6)
```

The onboarding should guide the user to a meaningful first outcome quickly. Allow users to skip non-essential profile details and complete them later.

## 2. Registration and onboarding

1. User opens the public website.
2. User selects Sign up.
3. User enters name, email, and password.
4. Server validates input and creates account.
5. User verifies email.
6. User creates a workspace.
7. User selects country, single `default_currency`, timezone, locale, and business type.
8. Server creates an owner membership (`workspace_memberships.role = 'owner'`).
9. User lands on `/w/{workspace:slug}/dashboard` (empty-state Overview in Phase 1; no fake metrics).

Error and edge states:
- Email already registered.
- Verification link expired.
- Workspace slug already taken.
- Unsupported or invalid timezone/currency.
- User abandons onboarding and returns later.

## 3. Workspace selection and URL-scoped context

1. Authenticated user visits a URL-scoped workspace route (e.g., `/w/{workspace:slug}/dashboard`).
2. Server verifies active workspace status and active membership for the signed-in user.
3. Subsequent pages and mutations execute within that verified URL-scoped workspace context; client-provided `workspace_id` values are never trusted as authorization.
4. Requests for resources belonging to another workspace return `404` where appropriate.
5. For users with only one workspace, display a static workspace label (with a quiet Create workspace link). For users with 2+ active workspaces, a sidebar multi-workspace switcher (`POST /w/{workspace:slug}/switch`) was implemented early in Phase 1 (originally scheduled for Phase 6).

## 4. Product creation

1. User opens Products.
2. User selects Add Product.
3. User enters name, optional SKU, category, unit, cost price, selling price, stock tracking, and reorder threshold.
4. Server validates workspace-scoped SKU uniqueness (when provided) and values.
5. Product is saved.
6. If opening quantity is supplied (`NUMERIC(19,4)`, non-negative), create an opening stock movement and balance atomically.
7. Show success state and product detail.

## 5. Sales flow

1. Staff opens Sales and selects New Sale.
2. Staff selects or skips a customer.
3. Staff adds products and quantities (`NUMERIC(19,4)`).
4. UI may show an estimate, but server recalculates all authoritative values in the workspace's `default_currency`.
5. Staff applies permitted discount (tax calculation is deferred in MVP).
6. Staff selects payment method and amount (cannot exceed outstanding balance).
7. Staff reviews the sale.
8. Staff confirms.
9. Server checks permissions, workspace ownership, active stock, prices, and workspace-scoped idempotency key.
10. Server allocates an invoice number via `invoice_sequences`, snapshots `unit_cost_snapshot`, and commits sale, items, payment, and stock movements atomically.
11. User sees confirmation and can print/download receipt.

Void and refund flows:
- **Void:** Authorized user voids a confirmed sale with a required reason; server records actor, timestamp, and reason, posts compensating `reversal` stock movements for tracked items, and preserves the original sale record.
- **Refund:** Authorized user records a full or partial refund (`sale_refunds` / `sale_refund_items`) up to `net_paid` with a required reason, optionally restocking returned items via `return` stock movements. Original sale and payment rows are never deleted.

Failure states:
- Insufficient stock (negative stock disallowed in MVP).
- Product inactive.
- Price changed since form opened.
- Duplicate submission.
- Payment amount invalid.
- Database transaction failure.

## 6. Stock adjustment flow

1. Manager opens product inventory.
2. Manager selects Adjust Stock.
3. Manager enters quantity change and reason.
4. Server checks permission and product ownership.
5. Server locks balance row and validates resulting quantity.
6. Server records immutable movement and updates balance atomically.
7. Audit log is written.
8. Updated stock and movement history are displayed.

## 7. Income and expense flow

1. Authorized user opens Finance (Expenses or Income Entries).
2. User selects Add Expense or Add Income.
3. User enters description, amount (using workspace `default_currency`), category, date, optional supplier/customer link, and optional reference.
4. Server validates values and workspace scope.
5. Entry is saved with `status = 'posted'` (standalone income entries stay separate from sales payments to avoid double-counting).
6. Dashboard/report queries reflect `posted` entries in the correct date range.
7. To correct or reverse a posted entry, authorized users void it with a required reason (and optionally record a linked replacement entry); posted entries are never physically deleted.

## 8. Customer and supplier flow

1. User opens Customers or Suppliers.
2. User creates or imports a record.
3. Server validates and stores it within the active workspace.
4. User can view, edit, archive, and search records.
5. Detail page shows related transactions where permission allows.

## 9. Team invitation flow (Phase 6)

1. Owner opens Team Settings.
2. Owner enters invitee email and role (`owner`, `manager`, or `staff`).
3. Server creates a time-limited invitation with a hashed token (`token_hash`).
4. Email is sent asynchronously with explicit workspace context.
5. Invitee accepts and signs in or registers with matching verified email.
6. Server validates token, expiry, and invitation state.
7. Membership is activated and audited.

## 10. Platform administration (Future / Post-MVP)

Platform administration is **not part of MVP**. It is reserved as a future capability, strictly separate from tenant roles (`owner`, `manager`, `staff`), with dedicated authorization, auditing, and restrictions against casual browsing of tenant financial or personal data.

## 11. Navigation model

### Public (minimal in MVP)
- Login
- Register
- Minimal landing/auth entry (keep marketing pages such as Features, Pricing, Privacy, and Terms minimal or deferred until real product claims, pricing, and legal policies are ready)

### Tenant application (`/w/{workspace:slug}/...`)
Display **only modules that are actually implemented** in the current phase (no dead links):
- Overview (empty-state shell in Phase 1; real KPIs in Phase 5)
- Products (Phase 2)
- Inventory (Phase 2)
- Sales (Phase 3)
- Customers (Phase 4)
- Suppliers (Phase 4)
- Finance (Phase 4)
- Reports (Phase 5)
- Team (Phase 6 — invitations and full member management UI; backend role-update endpoint implemented early in Phase 1)
- Settings (Phase 6 — dedicated workspace settings page; owner profile edit dialog implemented early in Phase 1)

### Platform administration (Future / Post-MVP — not in MVP)
Deferred until post-MVP SaaS operations.

## 12. Global interaction states

Every data page should define:
- Initial loading state.
- Empty state with a relevant next action.
- Validation error state.
- Permission-denied state.
- Not-found state.
- Network/server failure state.
- Success confirmation.
- Destructive-action confirmation.
- Pagination and filter persistence where appropriate.
