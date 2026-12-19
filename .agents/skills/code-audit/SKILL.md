---
name: code-audit
description: Audits the codebase for bugs, dead code, performance enhancements, and structural improvements. Use when reviewing a repository, cleaning up technical debt, or preparing for a release.
---

# Codebase Audit Protocol

Perform a thorough, read-only audit of the target files or workspace before making any edits.

## 1. Scope & Discovery
- Inspect the project structure, entry points, and configuration files.
- Identify the language, framework, and test suite.

## 2. Audit Categories
Analyze the codebase across four areas and cite exact file paths and line numbers for every finding:

1. **Bugs & Edge Cases:** Logic errors, race conditions, unhandled nulls/exceptions, memory leaks, and security vulnerabilities.
2. **Dead Code:** Unused functions, variables, imports, unreachable branches, orphaned files, and obsolete feature flags.
3. **Enhancements:** Missing validation, error-handling gaps, type-safety improvements, and UX/API ergonomics.
4. **Improvements (Refactoring & Performance):** Redundant loops/queries, overly complex functions, duplicated logic, and architectural bottlenecks.

## 3. Output Format
Present findings grouped by **Severity** (`Critical`, `High`, `Medium`, `Low`) in a summary table, followed by detailed recommendations.

## 4. Execution Guardrail
- Do **not** modify files automatically.
- End by asking which findings to fix first, and propose a step-by-step plan for approved changes.