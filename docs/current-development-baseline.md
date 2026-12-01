# Current development baseline

## Current authoritative development, architecture and release status

The published `0.1.0` release is fixed at `282b8915aaa1d56766c7e13f69ca6378e15a0bf0`. Its [completed release record](release-qualification-v0.1.0.md) owns artifact provenance, acceptance and evidence limits. `main` evolves independently for post-release work. The [product guide](../README.md) describes supported use.

All three profiles implement bulk contributions, optional validated invoices, conditional linked third-party creation, post-commit PDF and confirmation email. Preview, confirmation, scoped rights, per-member results and bounded batch processing apply across profiles. See the [profile matrix](adr/ADR-0001-risk-register.md#profile-specific-observation-and-continuation) for observable guarantees and continuation differences.

## Binding architecture/security contract

[Core-Parity Variant B](owner-core-parity-2026-11-22.md) preserves normal Dolibarr business behavior with server-bound Massaction safeguards. [M3.2 Cross-Entity Variant B](m31-cross-entity-owner-decision.md) limits qualified operation to one active business entity. The owned-transaction, authorization, fingerprint, replay and checkpoint contracts are in the [Core-first ADR](adr/ADR-0001-core-first-transaction-profiles.md).

<a id="revised-binding-adr-decisions"></a>

Preserve the profile-specific STOP rules, CPC-01 Variant A, ADR-08A and CPC-02. The [risk register](adr/ADR-0001-risk-register.md) records F36-02 and the limits of transaction observation and external effects. ADR-08B feasibility is deferred under [#58](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/58).

## Qualification and operating scope

CF03-NORMAL A–D retains its source-specific accepted scope. CF03-SECURITY-BASELINE remains PARTIAL. The four real cross-entity cases are BLOCKED / NOT EXECUTED. Destructive real CF03-FAULT stays DEFERRED / NOT EXECUTED and full restore qualification remains NOT EXECUTED. Real V22/V24 integration evidence applies to the recorded configurations. V23 coverage is synthetic and V21 is the technical admission floor.

Use the [current environment matrix](dolienv-environments.md), [operator safeguards](cf03-operator-runbook.md) and [test strategy](test-strategy.md) for new work. Follow the [requirements matrix](requirements.csv) when evaluating evidence. Its [0.1.0 closure interpretation](release-qualification-v0.1.0.md#requirements-matrix-release-closure-interpretation) and D-M5-03/D-M5-04 retain their original scope and limits. Publication supplies no production deployment authorization or permission for new live tests.

The [risk-based release procedure](../CONTRIBUTING.md#release-procedure) governs future releases. The `0.1.1` Functional Freeze remains active. [Issue #75's accepted development evidence](evidence/issue-75-release-preparation.md) stays bound to its recorded source and payload. `0.1.1` may use Standard Release if the remaining delta is nonfunctional and that evidence remains applicable.

[PR #78](https://github.com/iLLixM/dolibarr-member-subscription-massaction/pull/78) integrated the release infrastructure at
`04efd7e33761f7285e4bc05ceec80b2559ac2ab6` (tree `f73b5afa58079ba93e8651afd6294db55d042c90`).
[Standard push CI 46479233302, attempt 1](https://github.com/iLLixM/dolibarr-member-subscription-massaction/actions/runs/46479233302/attempts/1)
passed 9/9. The actual [dry-run 46481036478, attempt 1](https://github.com/iLLixM/dolibarr-member-subscription-massaction/actions/runs/46481036478/attempts/1)
validated and built the package. Draft and publication jobs were skipped.
The [Issue #77 closeout](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/77#issuecomment-7287467976)
records unchanged tag and visible release inventories. Issue #77 is closed
and the nonmutating dry-run path is operationally qualified.

[Issue #79](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/79) is closed after [PR #80](https://github.com/iLLixM/dolibarr-member-subscription-massaction/pull/80) integrated at `9a91111fb2a551637901319f437c64dc3fef76d4` (tree `2937b420924068a995252ab4c3a85bbf04a01fec`). [Standard push CI 46608053378, attempt 1](https://github.com/iLLixM/dolibarr-member-subscription-massaction/actions/runs/46608053378/attempts/1) passed 9/9; all 34 distribution inputs and the development ZIP remained unchanged.

The one-time [Issue #81 beta qualification](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/81) is CLOSED / COMPLETED with BETA-01–13 accepted (BETA-12 with documented limitations). [PR #82](https://github.com/iLLixM/dolibarr-member-subscription-massaction/pull/82) integrated at `b509268608907b16faa6873dde40cb30a9eed3d1` (tree `1230016ec6a604b0859a66ea2639e864b398ebd2`). The beta versioning delta is restricted to metadata and documentation, plus an isolated release-test fixture correction explicitly authorized after the initial PR CI failure (seven changed paths in total). Productive business logic, release validation, the builder and CI workflow definitions remain unchanged. This corrects the former scope description under F82-02/P3.

The [published 0.1.1-beta1 prerelease](https://github.com/iLLixM/dolibarr-member-subscription-massaction/releases/tag/0.1.1-beta1) (release ID 464535831) has 34 distribution files, 361881 ZIP bytes and SHA-256 `a7f6faf50bd4d62ac3a5004f7f115dacafea9dcecbfc1b17aa6e71477c702d1c`. Integrated Standard CI 46615252843 attempt 1 passed 9/9. Actual dry-run 46615774072, preparation 46616890961 (record artifact 15470033364) and [publication verification 46619293249](https://github.com/iLLixM/dolibarr-member-subscription-massaction/actions/runs/46619293249/attempts/1), all attempt 1, succeeded. Draft/asset writes, re-download, record persistence/retrieval, editorial correction with preserved technical provenance and manual Owner publication were operationally qualified. F78-07 and F82-01 are closed. Version 0.1.0 remained latest stable.

[Issue #73](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/73) closed French localization with accepted native-loader and synthetic qualification (215 keys per DE/EN/FR catalog). [Actual beta installation and French UI evidence](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/81#issuecomment-7308468587) subsequently confirmed the exact published 34-file package in A (Dolibarr 24.0.3, PHP 8.2.35 CLI/FPM, MariaDB 10.11.19, MariaDBSnapshot), effective fr_FR and FR-01–08 (Core tile name abbreviation accepted; full name verified in DOM). Reported independent row-content comparisons across 24 tables and scoped Documents/local mail inventories were unchanged, zero final booking POSTs, original installation/configuration restored and shared source/B/C preserved. Owner decisions D-BETA-13–16 accepted the closeout, corrected private-tool findings and L81-01–07. Evidence is Codex-verified and Owner-accepted, not independently reexecuted by the coordinator. One browser/desktop viewport only; no human native-speaker certification, new finance/PDF/mail campaign or actual backup restore. Issue #75's four release-preparation obligations and all earlier qualification boundaries retain their original scope.

[Issue #83](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/83) records stable 0.1.1 under Standard Release (D-STABLE-01–08, including the stable-only changelog amendment). PR #84 integrated at `5e596c3db5272f8940c8e8bfaf8a0ac00946428d` (tree `501d51c9f5487854f16a9b264d3b6e0eaec99d88`); all 31 applicable PR CI jobs and integrated Standard CI 46633629783 attempt 1 (9/9) passed. F82-02 is closed. [Stable 0.1.1](https://github.com/iLLixM/dolibarr-member-subscription-massaction/releases/tag/0.1.1) was published 2026-12-01 11:22:35 UTC (release 464656723; ZIP asset 817066771, 34 files, 361869 bytes, SHA-256 `3325aaaea4b5ad858521f0b459b6bee578998b701e82f14ce00a7c40c02afe28`). Preparation 46634180563 attempt 1 persisted record 15481805053; publication verification 46635826202 attempt 1 succeeded on exact tag/source, and 0.1.1 became latest stable. Earlier releases, tags and assets remain unchanged. Technical closeout and formal Owner acceptance are complete; Issue #83 is closed as completed, with STABLE-01–08 accepted. No new live stable installation or finance/UI campaign; accepted beta evidence and limitations retained. No production deployment authorized.

[Issue #85](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/85) is the Owner-authorized follow-up to collapse technical provenance by default in future release notes, retaining exact technical metadata and verification. No distribution or version changes, no rewriting existing releases; new-format actual draft/publication verification and GitHub Release-page rendering belong to the next separately authorized release (D86-05). D86-01–07 authorize a bounded standalone Markdown context safeguard before draft writes and during publication verification, focused regression tests, the closure-status correction and the reserved unique marker; prior evidence limits remain applicable. Actual rendering must be checked at readiness and after publication; no additional release solely for this purpose. Functional Freeze remains active.

<a id="next-deliverables-and-release-gates"></a>

## Planning new work

Use the [live issue backlog](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues?q=is%3Aissue+is%3Aopen) and the [contributor workflow](../CONTRIBUTING.md). The selected issue and explicit authorization determine scope and validation. Open status alone assigns neither work nor a target release. Historical pre-release roadmaps remain at the [published tag](https://github.com/iLLixM/dolibarr-member-subscription-massaction/blob/0.1.0/docs/current-development-baseline.md).
