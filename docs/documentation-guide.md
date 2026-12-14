# Documentation guide

## Current source-of-truth and historical-document reading order

| Task | Start here |
| --- | --- |
| Install, update, recover, use or build the module | [Product guide](../README.md#install-and-configure), [update and restore](../README.md#update-or-restore-the-module-files) and [result retention](../README.md#result-retention-and-capacity) |
| Determine current maintenance and release authority | [Current development baseline](current-development-baseline.md), [release tracker #123](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/123) and the applicable issue and Owner decision |
| Develop or review a change | Issue and PR, then [agent instructions](../AGENTS.md), [contributor workflow](../CONTRIBUTING.md) and [current baseline](current-development-baseline.md) |
| Change a technical contract | [Core-first ADR](adr/ADR-0001-core-first-transaction-profiles.md), [profile risks](adr/ADR-0001-risk-register.md), [Core-parity decision](owner-core-parity-2026-11-22.md), [M3.2 scope](m31-cross-entity-owner-decision.md) and relevant [invoice decisions](phase4-invoice-architecture.md#9-architecture-choices-and-owner-decisions) |
| Assess PostgreSQLGuarded operating limits and evidence | [Current operating contract](../README.md#transaction-safety), [source-bound PostgreSQL qualification](test-coverage.md#postgresqlguarded-real-qualification-and-release-scope) and [release 0.2.0 qualification](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/105) |
| Select tests and trace evidence | [Test strategy](test-strategy.md), [requirements CSV](requirements.csv), [coverage guide](test-coverage.md) and [historical 0.1.0 release-closure interpretation](release-qualification-v0.1.0.md#requirements-matrix-release-closure-interpretation) |
| Prepare an authorized environment case | [Environment matrix](dolienv-environments.md), [CF03 prerequisites](cf03-qualification-plan.md), [operator runbook](cf03-operator-runbook.md) and [privacy rules](privacy-sanitization.md) |
| Prepare or audit a release | [Active risk-based release procedure](../CONTRIBUTING.md#release-procedure), [current baseline](current-development-baseline.md), [active release tracker #123](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/123), [changelog](../CHANGELOG.md) and [published releases](https://github.com/iLLixM/dolibarr-member-subscription-massaction/releases) |
| Find active release and integration tools | [Tooling index](../tools/README.md) |

## Historical index

- The [0.2.1 release tracker #112](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/112) records the historical 0.2.1 cycle.

- The [experiment archive](../experiments/README.md) links to the pre-cleanup AP3 and D-01 snapshots. The [tooling index](../tools/README.md#retained-legacy-cf02-contribution-witness) identifies the retained legacy CF02 witness and retired phase-specific tools.

- The [0.1.0 Git snapshot](https://github.com/iLLixM/dolibarr-member-subscription-massaction/tree/0.1.0) preserves the pre-consolidation instructions, plans and checkpoints. Its [completed release record](release-qualification-v0.1.0.md) and [development changelog at that tag](https://github.com/iLLixM/dolibarr-member-subscription-massaction/blob/0.1.0/CHANGELOG.md) record the historical qualification and development sequence.
- The [M3.1 review basis](m31-integrated-development-qualification.md), [review sweep](m31-review-status-and-sweep.md), [M3.2 decision](m31-cross-entity-owner-decision.md) and [M3.4 Owner acceptance](m34-integrated-owner-acceptance.md) retain original decisions and evidence.
- The [test coverage guide](test-coverage.md), [CF02/CF03 evidence](evidence/), [Phase 4 validation](phase4-implementation-validation.md), and [browser evidence](../test/integration/browser-smoke.md) record cases at their actual source and scope. Read the [privacy and historical verification rules](privacy-sanitization.md#historical-evidence-redaction-and-integrity) before using historical manifests or scripts. A matching manifest revision establishes byte integrity for that snapshot. Actual execution sources come from the case records.

## Work and acceptance boundaries

Read the latest explicit Owner decision for its stated scope. Use dated plans and verdicts to interpret the original work. Historical commands convey no execution authorization. The issue and its PR establish current work, with separate authorization for live operations, release and production deployment.
