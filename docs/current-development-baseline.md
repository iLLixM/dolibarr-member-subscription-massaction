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

Actual draft creation, asset upload and re-download, preparation-record
persistence and retrieval, manual Owner publication, post-publication
verification and latest stable status confirmation remain first-use checks
under separate authorization. Release `0.1.1` remains NO-GO.

<a id="next-deliverables-and-release-gates"></a>

## Planning new work

Use the [live issue backlog](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues?q=is%3Aissue+is%3Aopen) and the [contributor workflow](../CONTRIBUTING.md). The selected issue and explicit authorization determine scope and validation. Open status alone assigns neither work nor a target release. Historical pre-release roadmaps remain at the [published tag](https://github.com/iLLixM/dolibarr-member-subscription-massaction/blob/0.1.0/docs/current-development-baseline.md).
