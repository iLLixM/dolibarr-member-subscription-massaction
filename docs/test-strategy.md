# Risk-based test strategy

Select checks from the issue's acceptance criteria and the affected [requirements](requirements.csv), [architecture](adr/ADR-0001-core-first-transaction-profiles.md) and [risks](adr/ADR-0001-risk-register.md). Reuse existing runners and focus on changed behavior. Completed campaigns are recorded in the [coverage guide](test-coverage.md) and [release record](release-qualification-v0.1.0.md).

| Level | Scope | When to apply |
| --- | --- | --- |
| T1 · Baseline | Lint, module contracts, language parity, diff and applicable CI | As relevant to the changed files |
| T2 · Change-specific | Focused regressions, representative negative and edge cases | Functional changes and fixes |
| T3 · Integration | Actual Core/DB/HTTP behavior, permissions and effect boundaries | When integration risk requires it, with separately authorized real cases |
| T4 · Extended | Cross-version, concurrency, performance, failure and broader release coverage | Concrete risks and applicable release qualification |

## Execution rules

- Add focused tests for changed requirements, observed defects and uncovered risk. For refactoring, demonstrate behavioral equivalence. Material finance, transaction, security, compatibility and operational changes require proportionate assessment and qualification.
- Keep error and STOP boundaries distinct by profile. Check authorization, current entity, confirmation/replay, owned transaction and effect admission when they are affected. For ADR-08A changes, preserve tests for first or repeated isolated SMTP uncertainty, durable original-session readback, one-shot effects and next-member admission. Contradictory evidence, unqualified hooks, failed checkpoints, DB/PDF uncertainty and terminal context must retain their STOP rules.
- Real business writes, destructive tests, external SMTP and environment changes require explicit authorization. Apply the [operator prerequisites](cf03-operator-runbook.md), with approved fresh fixtures, verified backups, independent readbacks and controlled test windows as applicable.
- Record exact source, profile and evidence strength. Keep synthetic, real, Owner-confirmed and independent evidence distinct. Keep unexecuted, blocked, partial and deferred cases labelled. Matching row counts alone cannot establish unchanged business state or rollback acknowledgement.
- Retain sanitized evidence in protected storage. Follow the [privacy policy](privacy-sanitization.md). Do not expose credentials, cookies, tokens, DB identity or member data.

## Commands and traceability

`php test/unit/run.php` runs standalone module contracts and language parity. With a pinned Core checkout, `DOLIBARR_TEST_ROOT=/path/to/core php test/unit/preview.php` tests the Core calendar interfaces without application or database bootstrap. Lint changed PHP, run `git diff --check` and inspect applicable CI on the actual checkout SHA or integration tree. Reuse targeted runners and avoid repeating unchanged checks without a concrete reason.

The [CSV](requirements.csv) is the single requirement-to-evidence mapping. Update an affected row when its substantive requirement, mapping, coverage or evidence changes. Use the [coverage guide](test-coverage.md) for case provenance and [browser evidence](../test/integration/browser-smoke.md) for its historical artifacts and focused read-only check.

## Compact completion report

In the PR, report the changed behavior and files, tested source, executed checks and results, unexecuted checks and remaining risks. Before acceptance, review the final diff, exact tested source, CI, target branch and applicable protections.
