# UI Design Guidelines

> **Product:** `Bizeon`  
> **Direction:** Premium minimalist SaaS  
> **Status:** Aligned v1.1

## 1. Design principles

1. **Clarity first:** Business information should be easy to scan.
2. **Calm visual hierarchy:** Use restrained color and consistent spacing.
3. **Data confidence:** Clearly label values, dates, currencies, and statuses.
4. **Consistency:** Reuse components and interaction patterns.
5. **Accessible by default:** Keyboard support, labels, contrast, and focus states.
6. **Responsive:** Preserve task completion on smaller screens.

## 2. Visual direction

- Overall style: premium, minimalist, calm operational interface.
- **Theme (MVP):** **Light-only theme.** No light/dark toggle in MVP.
- **Visual dials (MVP):** **`ENERGY: 1 / RHYTHM: 1 / MOTION: 1`** (calm, consistent, minimal motion).
- Background: soft neutral/off-white.
- Surfaces: white with subtle borders.
- Primary: deep indigo or blue-violet.
- Accent: restrained blue.
- Success, warning, and danger colors must be semantic and not decorative.
- Avoid excessive gradients, glassmorphism, heavy shadows, and unnecessary animation.

Approved starting palette (validated WCAG AA contrast ratios; `--muted-foreground` darkened to `#475569` and `--input` to `#738296` for >= 4.5:1 text on secondary `#F1F5F9` fills and >= 3.0:1 interactive borders):
- Primary: `#4338CA`
- Primary hover: `#3730A3`
- App background: `#F8FAFC`
- Surface: `#FFFFFF`
- Text: `#0F172A`
- Muted text: `#475569` (adjusted from `#64748B` to pass >= 4.5:1 on `#F1F5F9` muted surfaces)
- Divider border: `#E2E8F0`
- Interactive input border: `#738296` (`3.92:1` on `#FFFFFF`)
- Success: `#15803D`
- Warning: `#B45309`
- Danger: `#B91C1C`

## 3. Typography

- Primary typeface: Inter or a comparable highly legible sans-serif.
- Page title: 24–30 px, semibold.
- Section title: 16–20 px, semibold.
- Body: 14–16 px.
- Supporting labels: 12–13 px.
- Use tabular numerals for financial figures where available.
- Avoid long blocks of all-caps text.

## 4. Layout

### Desktop
- Fixed or collapsible left sidebar (showing only implemented modules) containing the **static workspace label** for single-workspace users (with a quiet Create workspace link) or the **multi-workspace switcher** when a user has 2+ active workspaces (implemented early in Phase 1; originally scheduled for Phase 6), plus the account menu.
- Top bar displaying the sidebar toggle trigger and breadcrumbs. **Do not display notification controls or search controls unless implemented.**
- Main content with clear page title, supporting description, and primary action.
- Dashboard cards arranged on a responsive grid (empty-state Overview in Phase 1; no fake metrics).
- Tables should use consistent row height and aligned numeric columns.

### Tablet and mobile
- Sidebar becomes a drawer or compact navigation.
- Tables may scroll horizontally or switch to card presentation where appropriate.
- Primary actions remain easy to reach.
- Forms use a single-column layout.
- Do not shrink desktop layouts until text becomes unreadable.

## 5. Component standards

### Buttons
- Primary, secondary, outline, ghost, and destructive variants.
- Include disabled, loading, hover, and focus states.
- Use verbs that describe the action.

### Forms
- Persistent visible labels; placeholders are examples, not labels.
- Inline validation messages.
- Explain required fields and formatting.
- Preserve safe form input after validation errors.
- Confirm irreversible actions.

### Data tables
- Search, filter, sort, and pagination where useful.
- Empty state with next step.
- Row actions grouped consistently.
- Do not rely on color alone to convey status.
- Confirm destructive operations.

### Dashboard cards
- Metric name, value, comparison period where meaningful, and date range.
- Do not imply causation from simple comparisons.
- Use skeleton loading states.
- Show an explicit no-data state.

### Charts
- Provide title, date range, axis labels, and useful tooltips.
- Use accessible colors and text alternatives.
- Avoid 3D charts and unnecessary decoration.
- Include a table or summary for key data when practical.

### Notifications
- Distinguish success, warning, and error.
- Use concise messages with a recovery action where possible.
- Do not expose stack traces or internal details.

## 6. Information architecture

Tenant sidebar under URL-scoped routes (`/w/{workspace:slug}/...`) — display **only modules that are actually available** in the current phase (no dead links):
- Overview (Phase 1 empty state; Phase 5 real KPIs)
- Products (Phase 2)
- Inventory (Phase 2)
- Sales (Phase 3)
- Customers (Phase 4)
- Suppliers (Phase 4)
- Finance (Phase 4)
- Reports (Phase 5)
- Team (Phase 6 — full member management UI; backend role-update endpoint implemented early in Phase 1)
- Settings (Phase 6 — dedicated settings page; owner profile edit dialog implemented early in Phase 1)

Public marketing pages remain minimal until actual product claims, pricing, privacy policy, and terms are ready.

Platform administration is **future / post-MVP** and kept separate from tenant navigation.

## 7. Accessibility and localization

- Target WCAG 2.2 AA practices.
- All interactive controls must be keyboard accessible.
- Visible focus indicator.
- Semantic HTML and correct form labels.
- Adequate contrast for text and controls.
- Do not use color as the only status indicator.
- Format dates, numbers, and the workspace's single `default_currency` according to workspace locale and timezone.
- Support long translated labels and different currency symbol positions.

## 8. UX content style

- Use plain, direct English initially.
- Prefer action-oriented labels: “Add product”, “Record sale”, “Adjust stock”.
- Explain unfamiliar financial terms.
- Use consistent terms throughout the application.
- Avoid vague messages such as “Something went wrong” when a safe, useful explanation is possible.

## 9. Design QA checklist

- [ ] Consistent spacing, typography, and color tokens.
- [ ] Responsive at mobile, tablet, and desktop widths.
- [ ] Loading, empty, error, and success states present.
- [ ] Forms have labels and validation feedback.
- [ ] Keyboard navigation and focus are visible.
- [ ] Tables have useful empty and pagination states.
- [ ] Currency and dates use workspace settings.
- [ ] Destructive actions require confirmation.
- [ ] Light-only MVP scope respected (no unrequested theme toggle).
- [ ] Color contrast validated (e.g., via Anti-Slop contrast checker) before shipping.
- [ ] No fake dashboard metrics, dead buttons, unimplemented notification controls, or links to unavailable modules.
- [ ] Anti-Slop **during mode** Delivery Gate executed and reported (refer to installed Anti-Slop skills; do not duplicate rules here).
- [ ] Visual regression checked for shared components.
