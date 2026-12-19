# Project Engineering Workflow Rules

These workflow rules complement `AGENTS.md` (which is managed by Laravel Boost) and apply automatically across this repository.

## Fast Path for Small Tasks

For clear, self-contained requests (copy/styling tweaks, simple one-file edits, or quick questions), execute directly without unnecessary questions or ceremony.

## 1. Align on Design Before Large or Ambiguous Features

When asked to build a new feature, module, or workflow with open design decisions:
- Inspect the relevant existing code first so questions are grounded in the codebase.
- Before writing code, ask concise, targeted questions (prefer `ask_question` for multi-option trade-offs) to clarify:
  - Scope and expected user flow
  - Roles, permissions, and multi-tenant / workspace isolation
  - Edge cases, failure handling, and UI/RTL expectations
- Do not guess critical product or architectural requirements when the answer meaningfully changes the implementation.

## 2. Plan Before Multi-File or Behavioral Changes

For non-trivial changes (multiple files, new business logic, API/route changes, or schema migrations):
- Present a brief, concrete plan listing the files to create/modify, the approach, and the tests to add or run.
- Wait for the user's confirmation before editing code, unless the user explicitly asks to implement immediately without waiting.

## 3. Deep Verification for Complex or High-Stakes Changes

When modifying authentication, authorization, multi-tenancy, billing, webhooks, queues, database migrations, or Laravel Octane–sensitive code:
- Perform an impact check across related controllers, models, jobs, broadcast channels, and Inertia/React pages before editing.
- Activate the `security-auditor` skill when security or tenant boundaries are touched, and `systematic-debugging` whenever diagnosing bugs, test failures, or regressions.
- If the task is a major architectural refactor or high-risk multi-module change, recommend upfront that the user run `/boost` for deeper multi-perspective planning and review.
- Do not declare work complete without fresh verification: run the relevant PHPUnit (`php artisan test --compact ...`) or Vitest tests and run `vendor/bin/pint --dirty --format agent` after PHP edits.
