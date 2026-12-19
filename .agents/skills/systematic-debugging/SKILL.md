---
name: systematic-debugging
description: >-
  Structured 4-phase debugging workflow for investigating bugs, test failures,
  build errors, integration issues, and unexpected behavior before proposing
  fixes. Use when diagnosing a defect, flaky test, regression, or production
  error—especially when an obvious quick patch is tempting or a previous fix
  attempt failed.
license: MIT
metadata:
  source: adapted from sickn33/agentic-awesome-skills (systematic-debugging)
---

# Systematic Debugging

Random fixes waste time and create regressions. Quick patches mask underlying defects.

## The Iron Law

```text
NO FIXES WITHOUT ROOT CAUSE INVESTIGATION FIRST
```

Start with the observable failure and the smallest useful evidence check. If an urgent incident requires temporary containment or rollback, label it explicitly as mitigation and preserve evidence for the root-cause fix.

## When to Use

Activate for any technical defect:
- PHPUnit / Vitest test failures or flaky tests
- Backend exceptions, queue job failures, or Inertia/React UI bugs
- Build, bundling, or environment failures
- Third-party integration or webhook issues
- Any case where a previous fix attempt failed or "just one quick fix" feels tempting

## The Four Phases

Complete each phase before advancing to the next.

### Phase 1: Root Cause Investigation

Before editing application code:

1. **Read Error Evidence Completely**
   - Inspect the full stack trace, exception class, message, file path, and line numbers.
   - Use project diagnostic tools first when available (e.g., Laravel Boost `last-error`, `read-log-entries`, `browser-logs`, or failing test output).
2. **Reproduce Consistently**
   - Identify the exact input, user/tenant context, route, or test command that triggers the failure.
   - If it is not reproducible yet, gather more evidence instead of guessing.
3. **Check Recent Changes**
   - Review `git status`, `git diff`, recent commits, config changes, migrations, or dependency updates related to the failing area.
4. **Trace Across Boundaries (Multi-Component Failures)**
   - For failures spanning layers (React/Inertia → Route/Middleware → Controller/FormRequest → Service/Model → Queue/External API):
   - Verify inputs, auth/tenant context, statuses, and config presence at each boundary (redact secrets/PII before logging).
   - Pinpoint *which* layer first diverges from expected state before touching code.
5. **Trace Backward to the Source**
   - When an error surfaces deep in a call stack, trace backward: what passed the invalid value, and what called *that*?
   - Fix at the origin of the bad state, not merely where it crashes.

### Phase 2: Pattern Analysis

1. **Find Working Siblings**
   - Locate similar working code in the same codebase (controllers, jobs, models, React pages, or tests).
2. **Compare Completely**
   - Read the working reference fully; do not skim.
   - List every difference between working and failing paths (middleware, casts, scopes, props, event payloads, timing).
3. **Check Assumptions & Dependencies**
   - Verify database schema, env/config values, queued/Octane worker state, and installed package versions.

### Phase 3: Hypothesis and Minimal Testing

1. **Form One Specific Hypothesis**
   - State clearly: *"X fails because Y at Z."*
2. **Test Minimally**
   - Verify the hypothesis with the smallest possible check or single-variable change.
   - Do not bundle multiple speculative edits together.
3. **Re-evaluate on Mismatch**
   - If the evidence disproves the hypothesis, revert the probe and form a new hypothesis from Phase 1—do not stack fixes on top of unverified guesses.

### Phase 4: Root-Cause Fix & Verification

1. **Write a Failing Regression Test First**
   - Follow `testing-best-practices` to add the narrowest automated test (PHPUnit feature/unit test or Vitest test) that reproduces the bug.
   - Confirm the test fails for the expected reason.
2. **Apply One Coherent Fix**
   - Fix the verified root cause cleanly. Avoid unrelated refactoring in the same change.
   - Add defense-in-depth validation at relevant boundaries only when multiple entry points could re-trigger the invalid state.
3. **Verify Thoroughly**
   - Run the narrowest affected tests (`php artisan test --compact ...` or `npm test ...`) and confirm they pass without regressions.
   - Run project formatting/lint checks when applicable (`vendor/bin/pint --dirty --format agent`).
4. **The Three-Strikes Rule (Stop & Question Architecture)**
   - If **3 fix attempts fail** or each fix exposes a new break elsewhere: **STOP**.
   - Do not try Fix #4 blindly. Re-examine shared state, coupling, or architectural assumptions and discuss findings with the user.

## Red Flags — Stop and Return to Phase 1

- "Quick fix for now, investigate later"
- "Let me try changing X and see if it works"
- Changing multiple unrelated files at once without reproducing the failure
- Skipping the reproduction test because "it looks obvious"
- Attempting a 4th fix after 3 failed attempts

## Limitations

- Distinguish temporary incident mitigation from a verified root-cause repair.
- Never log raw credentials, tokens, or private user payloads when gathering diagnostic evidence.
- If investigation shows an external/environmental failure (third-party outage, rate limit, network flakiness), document the evidence gathered and implement resilient handling (timeouts, retries, clear errors) rather than speculative code churn.
