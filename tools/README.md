# Tooling index

## Active release infrastructure

| Tool | Purpose and qualification |
| --- | --- |
| [build-release.py](build-release.py) | Builds the deterministic installation ZIP from committed Git blobs. See the [product build instructions](../README.md#build-the-installation-zip) and [builder tests](../test/build_release.py). |
| [release.py](release.py) | Implements source, CI and package validation, draft preparation and read-only publication verification. See the [release procedure](../CONTRIBUTING.md#release-procedure) and [workflow tests](../test/release.py). |

A local build follows the product instructions. Actual GitHub preparation and
publication follow the release procedure and its authorization boundaries.

## Active CF03 integration qualification

| Tool | Purpose and qualification |
| --- | --- |
| [cf03-lab.php](cf03-lab.php) | Operator entry point for read-only preflight, baseline and verification. Use the [CF03 operator runbook](../docs/cf03-operator-runbook.md) and [lab contract tests](../test/unit/cf03-lab.php). |
| [cf03-lab.lib.php](cf03-lab.lib.php) | Shared environment admission and qualification contracts. Covered by the [lab tests](../test/unit/cf03-lab.php) and [independent-reader tests](../test/unit/cf03-reader.php). |
| [cf03-evidence.lib.php](cf03-evidence.lib.php) | Protected evidence paths and one-shot writes. See the [evidence tests](../test/unit/cf03-evidence.php). |
| [cf03-source.lib.php](cf03-source.lib.php) | Source binding and fingerprinting. See the [source tests](../test/unit/cf03-source.php). |

CF03 is the current framework for applicable new integration cases. Real
operations require separate authorization and the runbook prerequisites.

## Retained legacy CF02 Contribution Witness

[cf02-contribution-witness.php](cf02-contribution-witness.php) and its
[library](cf02-contribution-witness.lib.php) preserve the historical POS01
witness and support the [existing unit runner](../test/unit/cf02-contribution-witness.php)
and its CI coverage. The [historical record](../docs/cf02-implementation-validation.md)
describes the original configuration and limits. Retention supplies no
authorization for new CF02 business operations.

## Archived phase-specific tools

| Pinned source | Historical purpose |
| --- | --- |
| [cf02-lab-readonly.sh](https://github.com/iLLixM/dolibarr-member-subscription-massaction/blob/04efd7e33761f7285e4bc05ceec80b2559ac2ab6/tools/cf02-lab-readonly.sh) | Read-only database configuration and privilege inspection for CF02. |
| [cf02-loaded-core-entry.php](https://github.com/iLLixM/dolibarr-member-subscription-massaction/blob/04efd7e33761f7285e4bc05ceec80b2559ac2ab6/tools/cf02-loaded-core-entry.php) | Loaded-Core admission checks and a separately opted-in empty transaction. |
| [cf02-run-synthetic.sh](https://github.com/iLLixM/dolibarr-member-subscription-massaction/blob/04efd7e33761f7285e4bc05ceec80b2559ac2ab6/tools/cf02-run-synthetic.sh) | Phase-specific wrapper around individual test runners, which remain available under `test/`. |
| [audit-coreguarded-path.py](https://github.com/iLLixM/dolibarr-member-subscription-massaction/blob/04efd7e33761f7285e4bc05ceec80b2559ac2ab6/tools/audit-coreguarded-path.py) | Static audit of selected methods on a pinned Core source. |
| [f27-callback-guards.php](https://github.com/iLLixM/dolibarr-member-subscription-massaction/blob/04efd7e33761f7285e4bc05ceec80b2559ac2ab6/tools/f27-callback-guards.php) | Tested selected callback guards using recorded runtime flags. |
| [f27-runtime-read.php](https://github.com/iLLixM/dolibarr-member-subscription-massaction/blob/04efd7e33761f7285e4bc05ceec80b2559ac2ab6/tools/f27-runtime-read.php) | Captured a specific historical runtime configuration. |

The links refer to the pseudonymized pre-cleanup snapshot. The
[CF02 report](../docs/cf02-implementation-validation.md) and
[F27 validation](../docs/phase4-implementation-validation.md#f27-01-runtime-bound-qualification-addendum--2026-11-19)
retain the observations and their limits. The F27 checksum list retains its
original evidence identity. Consult the [privacy and evidence rules](../docs/privacy-sanitization.md#historical-evidence-redaction-and-integrity)
before interpreting hashes. Archived commands convey no execution authority.
