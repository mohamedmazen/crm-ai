---
name: crm-architecture
description: >-
  AYDRA CRM domain architecture, multi-tenancy invariants, route/middleware
  zones, module conventions, plan gates/limits, demo mode, white-label theming,
  and React/Inertia/i18n/RTL patterns. Activate whenever adding or modifying
  routes, modules, models, jobs, cache keys, permissions, plan limits, or
  frontend pages/components in this repository.
---

# AYDRA CRM Architecture & Project Invariants

Follow these repository-specific invariants whenever building or modifying features in this CRM. They capture non-obvious rules enforced by middleware, service providers, and automated architecture tests.

---

## 1. Route Zones, Guards & Middleware

Routes are split by trust zone in `bootstrap/app.php`:

| Zone | Route File(s) | Prefix / Name | Guard & Core Middleware |
| :--- | :--- | :--- | :--- |
| **Client App** | `routes/client.php`, `app/Modules/*/routes/web.php` | `/app` (`client.*`) | `web`, `auth`, `role:client`, `client.scope`, `client.permission`, `readonly.viewer`, `demo` (modules use the `client-app` group) |
| **Reports / Exports** | `routes/reports.php` | — | `auth`, `role:client`, `client.scope`, `client.permission` |
| **Admin Panel** | `routes/admin.php` | `/admin` (`admin.*`) | `web`, `auth:admin`, `licensed`, `ip.allowlist`, `demo` + per-route `permission:*` or `admin.super` |
| **Webhooks** | `routes/webhooks.php` | — | `web` only (no auth/CSRF — **must verify cryptographic signature inside controller**) |
| **Public / Marketing** | `routes/web.php` | `/` | `web` |
| **API** | `routes/api.php` | `/api` | Sanctum / token abilities via `api.ability` |

### Critical Route & Permission Rules
- **Client permissions are fail-closed:** `EnsureClientPermission` maps every client route name via `App\Services\ClientAccess` and `config/client_permissions.php`. Any new client route whose name is not claimed by a module prefix in `config/client_permissions.php` (or explicitly self-service) **returns 403 by default**. Always register new route prefixes/permissions there.
- **Read-only viewers:** `RestrictViewerWrites` (`readonly.viewer`) blocks state-changing requests for viewer roles on client routes.
- **Plan Feature Gates:** Gate plan-restricted routes with `middleware('feature:<key>')` (`App\Services\FeatureGate`). Returns 402 JSON or redirects with `upgrade_required`.
- **Plan Usage Limits:** Gate metered/capped write endpoints with `middleware('limit:<limitKey>,<countKey>')` (`App\Services\PlanUsage` / `UsageMeter`), e.g. `middleware('limit:lead_credits_per_month,lead_credits')`.

---

## 2. Multi-Tenancy, Cache, Queues & Pivots

Models in this codebase **do not use Eloquent global scopes** for `workspace_id`. Isolation is explicit and defence-in-depth:

1. **Workspace Ownership Checks (`TenantGuard`):**
   - Whenever loading a workspace-owned model by ID across a trust boundary (request param, queue payload, webhook body, signed URL), prefer `App\Support\Tenancy\TenantGuard::findOwned($workspaceId, Model::class, $id)`, `TenantGuard::owns()`, or `TenantGuard::assertOwned()` over bare `Model::find($id)`.
   - On client HTTP routes, `EnsureClientScope` sets `$request->attributes->get('current_client_id')` and the active workspace is resolved from the user (`$user->current_workspace_id ?? $user->workspace_id`).
2. **Tenant-Scoped Caching (`TenantCache`):**
   - For **any cache entry derived from tenant/workspace data**, use `App\Support\Cache\TenantCache::for($workspaceId)` (prefixes keys with `tenant:{workspaceId}:`).
   - Keep only platform-wide values (branding, translations, storage settings, license state) on the global `Cache` facade. (`TenantCacheUsageTest` enforces this split.)
3. **Tenant-Scoped Queued Jobs (`TenantAwareJob`):**
   - Any queued job performing workspace-owned work should implement `App\Support\Queue\TenantAwareJob` (`tenantWorkspaceId(): ?int`) and carry explicit IDs rather than relying on ambient auth state.
4. **Tenant-Scoped Pivot Tables (`WorkspacePivot`):**
   - Many-to-many relations linking workspace-owned models should use `->using(App\Support\Tenancy\WorkspacePivot::class)` so `workspace_id` is copied automatically on `attach()`/`sync()`.

---

## 3. Domain Modules & Events

- **Modular Layout (`app/Modules/{Name}`):**
  - Existing modules: `AI`, `Automation`, `Broadcasting`, `Ecommerce`, `Inbox`, `Integrations`, `Leads`, `Reporting`, `Sales`, `Shared`, `Social`, `Whatsapp`.
  - Auto-discovered by `App\Providers\ModuleServiceProvider` via `{Name}ServiceProvider` (or `ModuleServiceProvider`).
  - Scaffold a new module with `php artisan saas:make-module {Name}`.
  - Place module routes under `app/Modules/{Name}/routes/web.php` using `Route::middleware(['web', 'client-app'])->prefix('app/...')->name('client.{module}.')`.
- **Event Listeners (IMPORTANT):**
  - Event auto-discovery is explicitly **disabled** (`->withEvents(discover: false)` in `bootstrap/app.php`) to prevent duplicate execution.
  - Register every new event listener explicitly in `App\Providers\AppServiceProvider`.

---

## 4. Security & Runtime Guards

- **Outbound HTTP to User-Supplied URLs:** Always use `App\Support\Http\SafeUrlFetcher` instead of raw `Http::get()` so private IPs, metadata endpoints, and unsafe redirects are blocked.
- **Demo Mode:**
  - `EnsureNotDemoMode` (`demo`) rejects write requests server-side with `403 { code: 'demo_mode' }`, which `resources/js/app.jsx` intercepts to show a `sonner` toast. Keep action buttons clickable in the UI rather than disabling/hiding them for demo mode.
  - Use `App\Support\Concerns\MasksDemoData` when masking sensitive fields in demo mode.
- **Octane Safety:** Register per-request caches (like `ClientAccess`) as `$this->app->scoped(...)`, never as `singleton()` or static properties holding user/tenant data.

---

## 5. Frontend Architecture (Inertia + React + White-Label + i18n/RTL)

- **Layouts:** Choose the matching layout in `resources/js/Layouts/`:
  - `ClientLayout` (workspace app; navigation registered in `resources/js/Layouts/useClientNav.jsx`)
  - `InboxLayout` (omnichannel inbox)
  - `AdminLayout` (super-admin panel)
  - `AuthLayout` / `LandingLayout`
- **Reusable UI Primitives:** Reuse existing components in `resources/js/Components/ui` (`Button`, `Input`, `Select`, `Checkbox`, `Toggle`, `Modal`, `Drawer`, `Dropdown`, `Card`, `Badge`, `Tabs`, `Tooltip`, `DatePicker`, `Pagination`, `Skeleton`, `Spinner`, `ErrorState`) and shared widgets (`DataTable`, `PageHeader`, `EmptyState`) before building new ones.
- **Notifications & Icons:** Use `sonner` (`toast.success` / `toast.error`) and `lucide-react`.
- **Dynamic White-Label Theme (`App\Support\BrandPalette`):**
  - Always use semantic Tailwind palette tokens (`bg-brand-*`, `text-brand-*`, `text-on-brand`, `bg-secondary-*`, `bg-surface`, `bg-surface-subtle`, `bg-coral-*`, `neutral-*`) backed by runtime CSS variables in `resources/css/app.css`.
  - Never hardcode brand hex codes or static yellow/amber classes for primary brand actions, and never read `VITE_APP_NAME` for UI branding (use Inertia's shared `branding.app_name` prop).
- **Internationalization (`react-i18next`) & RTL:**
  - Wrap all user-facing strings in `t('...')` and add matching keys to **both** `resources/js/locales/en.json` and `resources/js/locales/ar.json`.
  - Use logical RTL-safe Tailwind utilities (`ms-*`, `me-*`, `ps-*`, `pe-*`, `start-*`, `end-*`, `text-start`, `text-end`) instead of hardcoded `ml-*`/`mr-*`/`left-*`/`right-*` where layout mirrors in Arabic.
- **CSRF & Inertia Navigation:** `resources/js/app.jsx` automatically syncs `page.props.csrf_token` into Axios and `<meta name="csrf-token">`, and caches page wrappers in a `WeakMap` to preserve `useForm` validation errors. Do not bypass this setup.
