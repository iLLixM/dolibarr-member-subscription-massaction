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

## Select a runner

Run from the repository root. The table gives entry points by change area. Choose the smallest set that covers the changed contract.

| Change area | Existing runners under `test/unit/` | Setup |
| --- | --- | --- |
| Module metadata, hook entry points, translations | `run.php` | Standalone PHP with mysqli and Python 3 for the private member-list test peer |
| Preview, dates, submission and confirmation | `preview.php` for preview alone, `booking.php` for booking, `request.php` for request and instrumented controller paths | Pinned Core |
| Profile, database admission and checkpoint | `database.php`, `coreguarded.php`, `coreguarded-session.php` for focused offline coverage. `profile.php` covers profile orchestration | First three standalone. `profile.php` loads booking fixtures and needs pinned Core. |
| Standard DebugBar database wrapper | `traceable-db.php` through `python3 test/fixtures/mysql-wire.py php test/unit/traceable-db.php` | Pinned Core, native mysqli and a private Unix socket with a scripted SQL peer. Run `cf05-finance.php` through the same peer for the combined context-loss cases. |
| Invoice configuration, customer and finance | `invoiceprofile.php` for invoice configuration, `invoice.php` for invoice workflow, `cf05-finance.php` for synthetic cross-service orchestration | Pinned Core |
| Core-parity source checks | `cf05-core-parity.php` | Standalone module checks. Set both `DOLIBARR_TEST_ROOT` and `DOLIBARR_TEST_VERSION` to include the pinned Core API checks. |
| PDF, mail and batch STOP | `invoicepdf.php` for PDF verification, `maildelivery.php` for SMTP/hook and attachment outcomes, `postcommit.php` for effects and terminal STOP | `maildelivery.php` standalone. PDF and post-commit tests need pinned Core. |
| Runbook and workflow paths | `cf03-runbook.php` parses the actual marked examples. `ci-triggers.php` checks workflow path coverage. | Standalone PHP. Neither executes operator commands. |
| Browser loading behavior and packaging | `node test/unit/loading.js` for loading UI. `python3 test/build_release.py` for isolated builder fixtures and `python3 test/release.py` for release workflow decisions and mocked GitHub API cases. | Node.js or Python 3 and Git respectively |

The `coreguarded-session.php` runner requires an actual unprivileged effective user and a filesystem that enforces directory permissions. It verifies that directory listing is denied while known session files remain accessible. Do not weaken the permission assertions or broaden permissions to make the test pass.

For booking placeholder changes, run `request.php` on pinned Core. Its retention
composition checks complete original-session result rows through the actual
controller. Use `postcommit.php` for terminal and effect-order regressions.

The former Composer test aliases are retired. Run the existing commands
directly from the source-checkout root with the prerequisites in the table
above. The installation ZIP omits the test files.

```bash
php test/unit/run.php
DOLIBARR_TEST_ROOT=/path/to/pinned-core php test/unit/preview.php
```

Use a pinned source checkout with `htdocs/`, following the
[CI source pins](../.github/workflows/ci.yml). These checks load only the
required source or use synthetic fixtures. Run `preview.php`, `booking.php`,
`invoice.php` and `request.php` separately for their respective scenarios.
The matching files under `test/fixtures/` supply the pinned Core bootstrap,
synthetic objects and assertion helpers without executing those suites.
`cf05-finance.php` uses CoreGuarded and invoice fixtures. Use the private SQL
peer command in the table for its scripted-wire cases.

The deliberate compositions remain explicit. `request.php` runs profile,
isolated controller and original file-session retention cases. `postcommit.php`
runs the terminal boundary suite. The native PostgreSQL effects runner runs
preview and booking prerequisites once in the same process, then its distinct
effect cases. The standalone booking runner also runs the five Core-version
label cases in isolated PHP subprocesses. Controller fixtures preserve separate
PHP processes and temporary native file sessions.

The retention fixture tests expiry during readiness on all four profiles.
CoreGuarded and PostgreSQLGuarded also use the concrete file checkpoint for
post-reopen progress failure. The CoreGuarded ADR-08A case tests the additional
write after exact readback. Faults are injected only at named write sites in a
private source copy. Successful checkpoints use native PHP file persistence.
The fixture supplies numeric Core amount-precision settings for retained-result
rendering, including the supported PHP 7.4 and Core 22 lanes.

### Native Windows PDF filesystem witness

For [#110](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/110),
the [accepted qualification record](test-coverage.md#issue-110-native-windows-pdf-path-qualification)
lists the actual source identities, comparisons and omissions. For a source-bound
reproduction, run `test/unit/pdf-filesystem.php` from the FU01 checkout with native
Windows PHP 8.3 CLI and the Dolibarr 24.0.3 source pinned at
`5c6c7ff6a5112413b1c27221c8d11750afad56f8`. Use a writable temporary directory
on the same local NTFS volume as the original test where practical. The witness invokes production PDF path and attachment
checks with synthetic business doubles and temporary files.

From the existing candidate checkout in PowerShell, first confirm that the
worktree is clean. Compare the checkout's tree with the recorded FU01 tree
`aeda80dbc68f5653ad92be6cbbd85b899513f134`. Leave the baseline
checkout, original logs and supplementary diagnostic scripts in place.

```powershell
$env:DOLIBARR_TEST_ROOT = 'C:\src\dolibarr'
$baseline = 'C:\src\msm-baseline'
$candidate = '596ea6e1d56e34265860c11c32ba48a0af94e68f'
git status --short
git fetch origin fix/110-native-pdf-paths
git checkout --detach $candidate
git -C $baseline rev-parse HEAD 'HEAD^{tree}'
git rev-parse HEAD 'HEAD^{tree}'
git -C $env:DOLIBARR_TEST_ROOT rev-parse HEAD
php -v
$evidence = Join-Path $env:TEMP ('msm-pdf-fu01-' + (Get-Date -Format 'yyyyMMdd-HHmmssfff'))
New-Item -ItemType Directory $evidence | Out-Null
php test/unit/pdf-filesystem.php $baseline | Tee-Object (Join-Path $evidence 'baseline.jsonl')
"Baseline exit code $LASTEXITCODE"
php test/unit/pdf-filesystem.php | Tee-Object (Join-Path $evidence 'follow-up.jsonl')
"Candidate exit code $LASTEXITCODE"
```

The baseline is `432b117c8a71be01ab7d7b5a5b0c85ea8642fc2f`
(tree `32cc3dceb704d655aa13e51b38ead4a9292065c2`). Share the tested identities, the
sanitized JSON lines and exit codes, the Windows edition and build, the
temporary volume filesystem, case-sensitivity setting if known, and whether
the account can create symbolic links and junctions. Keep local paths private.

On the candidate, initially absent and existing empty directories must both
produce a verified PDF and accept attachment re-verification. The witness
also checks stale files, misplaced PDFs, invalid entries, linked files, wrong
identity, invalid PDF or metadata, changed bytes or descriptors and
post-generation UNKNOWN. For both inside-root and root-prefix-sibling targets,
it checks empty and populated directory redirects before generation and runs
a separate attachment case with a complete matching descriptor. The redirect
cases check the canonical target and record generator calls and target effects.
A nonzero exit signals at least one failure. Review the explicit case inventory
and `NOT EXECUTED` lines even when the exit code is zero. Target-preservation
evidence covers the recorded checks only.

The [Owner-accepted FU01 comparison](test-coverage.md#issue-110-native-windows-pdf-path-qualification)
passed all six junction cases and records seven unavailable symbolic-link cases.
The independent review was accepted under [D-021-09](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/112#issuecomment-7603281041).
Strict canonical path identity remains required. Exceptional Windows name
equivalence, aliases, case behavior, arbitrary reparse points, network shares,
volume roots and concurrent filesystem changes are outside this qualification.
The reporter's installed-module result is supplementary evidence from one
configuration. General Windows production support remains unqualified.

Lint changed PHP, run `git diff --check` and inspect applicable CI on the actual checkout SHA or integration tree. Authorized real integration uses the [operator prerequisites](cf03-operator-runbook.md) and separate case evidence.

For [Issue #117](test-coverage.md#issue-117-member-list-mass-action), use
`run.php` for the module label, member-list hook and refusal matrix, and run
`traceable-db.php` through the private SQL peer for the production setup
controller and configuration readback. For presentation, render the actual
Core mass-action form with the module hook in a clean browser. Compare native
select, Select2 and JavaScript disabled, with the setting enabled and disabled
and with and without module rights. Check the underlying option values and
selection-dependent visibility while leaving form submissions out of the
display fixture. Core dispatch order and the early server refusal are separate
from the browser observations.

The committed browser runner needs PHP CLI, Node.js, Chrome, Git, tar and
local access to the three pinned Core commits. It emits per-case JSON and
retains the disposable DOM evidence under a new output directory.

```bash
node test/fixtures/massaction-browser.js /path/to/dolibarr-git /tmp/msm-browser-check
```

Set `MSM_CHROME` when the Chrome executable has another name. The fixture
archives only the pinned renderer and asset inputs. The installed controller
check is separate. Use a disposable Core 24.0.3 installation with a synthetic
member, a private database socket, loopback HTTP and mail disabled. Use a
fresh authenticated request after each configuration save, compare the exact
entity row and selector, and reconcile business/mail tables, Documents and
module session keys before and after the refused requests. Unrelated or
cancelled requests should remain read-only at the business boundary. The
PostgreSQL 15/17 lanes run the actual setting writer and independent readback
in `test/integration/postgresql.php`.

## Development CI and packaging

- **Standard** runs nine pinned PHP/Core lanes for every PR and push to
  `main`. Its PHP 8.2 / Core 24.0.3 lane runs the builder and release
  regression suites once and validates committed distribution structure
  with `tools/build-release.py --validate-only`.
- **Full regression** runs twelve complementary lanes automatically for
  protected PR paths. Use complete attempts on the same actual integration
  tree to combine those results with Standard into Full21 coverage. For an
  independent complete 21-lane run, dispatch Full Regression manually.
- **Hosted CF03** runs the targeted PHP 8.3 / Core 22.0.5 synthetic lane
  for protected paths or on manual dispatch. Real hosting qualification
  has its own scope and evidence.

- **PostgreSQL** runs the native PostgreSQL 15 and 17 lanes on every PR
  and push to `main`.

Development workflows pin each external action to a full upstream commit
and record the upstream version in a comment. For a dependency update,
verify the upstream tag and underlying commit, review the delta and rerun
the applicable matrix on the exact candidate. Keep the existing Core pins
and job identities unless the change has separate scope. The GitHub
`ubuntu-latest` image and the PostgreSQL 15/17 Alpine tags intentionally
track hosted updates and maintained patch levels. Record the observed
runner and database image/server identities when qualifying an attempt.
Action pinning secures action source selection. Runner tools, downloaded PHP
packages and service images can still vary across attempts.

Automatic extended triggers cover executable module paths, including the
descriptor, relevant tests and fixtures, workflow code, and specified
architecture and security contracts. A descriptor-only version edit still
triggers extended CI because path filters also see permission, dependency
and hook edits in that file. Pure language catalogs, planning or status
documents and metadata such as `composer.json` have Standard coverage by
default. Assess the actual PR delta and record the reason for manual
exact-source Full and Hosted escalation when a material architecture or
security change, a sensitive translation, or another risk exceeds the
path-based default. Mixed PRs touching protected paths trigger automatically.

If the risk assessment requires additional Full or Hosted qualification,
successful completion on the exact candidate source or integration tree
is a prerequisite for development merge acceptance. Record the required
escalation and its evidence in the applicable PR or issue. Any proposed
limitation requires explicit Owner disposition before merge and must
preserve all mandatory technical gates.

For changes to the builder, distribution inventory or layout, version or
distribution metadata, or release tooling that can affect the package,
record two actual committed-source builds with identical ZIP and checksum
bytes. Verify the source/tree, package inventory and checksums. Focused
local execution is sufficient for development evidence. The routine
structural check reads the committed blobs and metadata without creating a
package. The release workflow continues to require two actual builds and
its existing asset and publication checks.

## Release qualification

The [release procedure](../CONTRIBUTING.md#release-procedure) defines the
common automated technical gates and risk-based additional qualification.
Preserve the actual source or payload boundary and limitations of reused
development evidence. Distinguish local and mocked workflow tests, actual
PR CI, the post-merge dry-run, and first-use verification on GitHub.

## Requirements and evidence

The [CSV](requirements.csv) is the single requirement-to-evidence mapping. Update an affected row when its substantive requirement, mapping, coverage or evidence changes. Use the [coverage guide](test-coverage.md) for case provenance and [browser evidence](../test/integration/browser-smoke.md) for its historical artifacts and focused read-only check.

## Compact completion report

In the PR, report the changed behavior and files, tested source, executed checks and results, unexecuted checks and remaining risks. Before acceptance, review the final diff, exact tested source, CI, target branch and applicable protections.

## Native PostgreSQL development CI

`ci-postgresql.yml` runs the PostgreSQL 15 and 17 lanes on the actual tested
checkout, with native PHP 8.2 and pinned Core 24.0.3. The disposable fixture
lets the real driver exercise connection/setup identity, backend-specific
SQL, relation locks, completion and rollback without real business writes.
The corrective cases exercise persistent invalidation after apparent
restoration, original guard and context matching in finance and effects,
and PostgreSQL-specific advisory results. Shared effect return and
profile-linearization regressions also run in the established mysqli lanes.
The separate regression for the release gate exercises exact workflow,
source and complete-attempt admission. Both native jobs are required in one
successful exact-source attempt for integrated release verification.
Standard9, Complementary12 and Hosted CF03 retain their own inventories.
