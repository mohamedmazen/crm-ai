---
name: crm-ui-craft
description: >-
  Precision B2B SaaS and CRM application UI/UX craft for AYDRA CRM dashboards,
  inbox, tables, pipelines, forms, modals, charts, and admin screens. Use when
  designing, building, or polishing internal app pages inside ClientLayout,
  InboxLayout, or AdminLayout to enforce visual hierarchy, UX states,
  white-label tokens, dark mode, accessibility, and Arabic RTL polish.
---

# CRM UI/UX Craft (Operational App Surfaces)

Build operational CRM interfaces as **precision instruments**: high clarity, fast scannability, predictable interactions, and zero decorative clutter. Use this skill for app screens (`ClientLayout`, `InboxLayout`, `AdminLayout`); for public marketing pages use `landing-ui-craft`.

---

## 1. Design System Ground Rules (Non-Negotiable)

- **Dynamic White-Label Tokens Only:**
  - Primary actions & active accents: `bg-brand-600 hover:bg-brand-700`, `text-brand-600`, `bg-brand-50 dark:bg-brand-950/60`, `text-on-brand` where solid brand surfaces may be light.
  - Surfaces & neutrals: `bg-surface`, `bg-surface-subtle`, `bg-white dark:bg-neutral-900`, `border-neutral-200 dark:border-neutral-800`, `text-neutral-900 dark:text-neutral-100`, muted text `text-neutral-500 dark:text-neutral-400`.
  - Destructive / alerts: `coral-*` (not arbitrary reds); secondary accents: `secondary-*`.
  - Use existing radii and elevation (`rounded-soft`, `rounded-soft-lg`, `shadow-soft`, `shadow-soft-md`) and dense typography steps (`text-2xs`, `text-3xs`) from `tailwind.config.js` instead of arbitrary `text-[11px]` or hardcoded hex colors.
- **Reuse Primitives Before Inventing:**
  - Always compose from `resources/js/Components/ui` (`Button`, `Input`, `Select`, `Checkbox`, `Toggle`, `Modal`, `Drawer`, `Dropdown`, `Card`, `Badge`, `Tabs`, `Tooltip`, `DatePicker`, `Pagination`, `Skeleton`, `Spinner`, `ErrorState`) plus `PageHeader`, `DataTable`, and `EmptyState`.
  - Icons: `lucide-react` exclusively (consistent stroke weight and size: `h-4 w-4` inline, `h-5 w-5` in header tiles).
  - Feedback: `sonner` (`toast.success` / `toast.error`) for async outcomes.

---

## 2. Visual Hierarchy & Layout Craft

1. **Standard Screen Anatomy:**
   - Start pages with `PageHeader` (optional icon tile + breadcrumb + single clear `h1` + concise subtitle + primary action at row end + optional tabs/filters below).
   - Limit each view to **one clear primary CTA** (`variant="primary"`). Demote secondary actions to `secondary`, `outline`, or `ghost`, and group overflow actions inside `Dropdown`.
2. **Information Density & Scannability:**
   - Align numeric KPIs and table metrics with `tabular-nums`.
   - Keep card grids clean: generous internal padding (`p-4` or `p-5`), clear visual separation between metric label, primary value, and delta/meta.
   - Avoid nested card-inside-card boxes; use subtle dividers (`divide-y`) or `bg-neutral-50/70 dark:bg-neutral-800/40` inset panels instead.
3. **Charts & Analytics (`recharts`):**
   - Prefer clean line, area, or bar charts with muted gridlines, clear tooltips, and semantic colors (`brand`, `secondary`, `neutral`, `coral`). Never use cluttered 3D effects or unreadable legends.
4. **Forms & High-Frequency Workflows:**
   - Group related fields into logical sections with clear labels, helper text, and inline validation errors directly under each control.
   - Disable/show loading state on submit buttons during `form.processing` to prevent double submissions.
   - Keep destructive actions behind explicit confirmation (`Modal` with `variant="danger"`).

---

## 3. Mandatory Four UI States

Every data-driven screen, drawer, or widget must handle all four states intentionally:
1. **Loading:** Use matching `Skeleton` (`TableSkeleton`, `CardSkeleton`, `ListSkeleton`) or inline `Spinner`—never a blank white flash or layout shift.
2. **Empty:** Use `EmptyState` with a contextual icon, clear explanation, and a direct next action (distinguish *"no data yet"* from *"no search/filter matches"* with a reset-filters action).
3. **Error:** Use `ErrorState` or inline alert banner with a clear retry action.
4. **Populated / Interactive:** Smooth hover/focus/active transitions (`transition-colors duration-150`) and clear selected/active row states.

---

## 4. Dark Mode, RTL & Accessibility Checklist

Before finalizing any CRM UI change, verify:
- [ ] **Dark mode parity:** Every custom background, border, text, badge, and hover state has an explicit, readable `dark:` counterpart.
- [ ] **Arabic RTL mirroring:** Uses logical classes (`ms-*`, `me-*`, `ps-*`, `pe-*`, `start-*`, `end-*`, `text-start`, `text-end`) and flips directional icons (`ChevronRight`, arrows) with `rtl:rotate-180`.
- [ ] **i18n complete:** Every visible string, placeholder, aria-label, and toast uses `t('...')` with keys in both `en.json` and `ar.json`.
- [ ] **Responsive:** Works cleanly on mobile (`sm:` / `md:` / `lg:`), tables scroll horizontally inside a bounded container without overflowing the viewport.
- [ ] **Accessible:** Keyboard navigable, visible `focus-visible:ring-2 focus-visible:ring-brand-500/30`, proper `<button type="button">` vs `<Link>`, and `aria-label` on icon-only buttons.
- [ ] **Anti-Slop check:** No gratuitous gradients, neon glows, oversized emojis, fake placeholder data, or generic SaaS bloat.
