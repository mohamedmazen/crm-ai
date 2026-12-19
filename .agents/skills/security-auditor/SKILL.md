---
name: security-auditor
description: >-
  Structured application security audit and threat review workflow. Use when
  conducting security audits, reviewing authentication, authorization,
  multi-tenant isolation, IDOR risks, webhook verification, SSRF, secret
  handling, Inertia/frontend data exposure, Octane state leakage, or running
  dependency vulnerability scans (composer audit / npm audit).
license: MIT
metadata:
  source: adapted from rmyndharis/antigravity-skills & sickn33/agentic-awesome-skills (security-auditor)
---

# Security Auditor

Perform thorough, practical, evidence-backed security audits focused on real exploitability and actionable fixes. Complement (do not duplicate) baseline coding rules in `laravel-best-practices/rules/security.md`.

## When to Use

- Running a security audit or risk assessment on a module, feature, PR, or full app
- Reviewing authentication, authorization, RBAC/permissions, or multi-tenant data isolation
- Auditing third-party integrations, webhooks, file uploads, or outbound HTTP requests
- Investigating a suspected vulnerability, data leak, or dependency CVE

## Do Not Use When

- Performing intrusive/destructive testing against a live production system without explicit authorization
- Legal/formal compliance certification is requested (provide technical gap analysis only)

## Audit Workflow

Follow these steps in order:

1. **Define Scope & Trust Boundaries**
   - Identify entry points (web routes, API routes, webhooks, broadcast channels, queued jobs, console commands, Inertia shared props) and sensitive assets (tenant data, credentials, payment/billing state, tokens).
2. **Trace Data Flow Across Boundaries**
   - Follow untrusted data from input (React/Inertia/HTTP/Webhook) → Middleware → FormRequest/Controller → Service/Job → Model/DB → Response/View/Logs.
   - Check for authorization or tenant-scoping bypasses (e.g., admin/service queries, raw SQL, `withoutGlobalScopes()`, queued jobs running without user context).
3. **Adversarial Feature Analysis**
   - For each endpoint or workflow, ask: *"How could an unauthenticated user, another tenant, or a lower-privileged role read, modify, delete, or trigger this?"*
   - Specifically test mentally and via code review for **IDOR**, mass assignment, privilege escalation, and business-logic abuse (e.g., plan/quota bypass, replay attacks).
4. **Run Targeted Automated Checks**
   - Check known dependency vulnerabilities with read-only commands:
     - `composer audit`
     - `npm audit --omit=dev`
   - Search for risky sinks and patterns across the scoped files (raw SQL, unescaped HTML, disabled CSRF, hardcoded secrets, unvalidated redirects/URLs).
5. **Prioritize Findings & Recommend Concrete Fixes**
   - Rank by real severity and exploitability (**Critical / High / Medium / Low**).
   - Provide exact file paths, line numbers, attack scenario, minimal safe remediation, and a regression test idea for each finding.
6. **Verify Remediations**
   - When fixing findings, write security regression tests (unauthorized user, cross-tenant user, invalid signature/payload) and verify they pass.

## High-Priority Checklist (Laravel + Inertia React + Octane CRM)

### 1. Access Control, Multi-Tenancy & IDOR
- Every route/controller/action enforces both authentication and authorization (middleware, Policy/Gate, or FormRequest `authorize()`).
- Route model bindings and queries enforce tenant/workspace ownership (no cross-tenant IDOR via guessed IDs or UUIDs).
- Broadcast channels (`routes/channels.php`) verify the authenticated user belongs to the target tenant/conversation/resource.
- Export, bulk-action, search, and report endpoints apply the same tenant and role restrictions as standard CRUD views.

### 2. Data Exposure & Frontend (Inertia / React)
- Inertia shared props (`HandleInertiaRequests`) and page props do not leak sensitive model attributes (tokens, password hashes, webhook secrets, internal notes, other tenants' metadata).
- Prefer explicit Eloquent Resources or `->only(...)` over passing raw models with hidden/sensitive relations loaded.
- Check for XSS sinks: `dangerouslySetInnerHTML`, `{!! !!}` in Blade, dynamic `href="javascript:..."`, or unsanitized Markdown/HTML email previews.

### 3. Webhooks, External APIs & SSRF
- Inbound webhooks (Meta, WhatsApp, email, payment providers) verify cryptographic signatures using `hash_equals()` and protect against replay/forged payloads before processing.
- Outbound HTTP requests using user-supplied URLs (webhooks, media fetch, link previews) validate scheme (`https`/`http` only), block private/loopback/link-local IP ranges (`127.0.0.0/8`, `10.0.0.0/8`, `169.254.169.254`, `::1`, etc.), and guard against redirects/DNS rebinding.

### 4. Octane, Queues & State Isolation
- No request-specific user, tenant, or auth state stored in container `singleton()` bindings or static class properties (prevents cross-request data leakage under Laravel Octane).
- Queued jobs serialize explicit IDs/tenant context and re-validate permissions or scoping as needed; failed job payloads and logs do not dump raw secrets.

### 5. Secrets, Crypto & Session Security
- Secrets, OAuth tokens, and API keys are stored encrypted at rest where stored in DB (`encrypted` cast), never committed to VCS, and never logged.
- Sensitive endpoints (login, password reset, OTP, webhook/API endpoints, exports) have appropriate rate limiting.
- File uploads validate MIME/content and size, store outside public execution paths, and prevent path traversal.

## Output Format for Audit Reports

For each finding, report:
- **Severity:** Critical | High | Medium | Low
- **Location:** Exact file path and line range
- **Issue & Exploit Scenario:** Concrete step-by-step explanation of what can go wrong
- **Remediation:** Minimal, idiomatic fix matching project conventions
- **Verification:** How to test/prove the fix (preferably a PHPUnit/Vitest security test)

## Safety Rules

- Never print raw `.env` secrets, API keys, or private tokens in audit reports.
- Never run destructive or live exploitation payloads against production environments.
- Clearly distinguish verified vulnerabilities (confirmed in code) from potential risks needing runtime/config verification.
