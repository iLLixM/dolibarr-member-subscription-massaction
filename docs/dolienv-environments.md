# dolienv environments and bounded acceptance

This document is the current A–E environment reference; version entries describe recorded evidence, not a live runtime probe. For an authorized new case, verify actual source, Core and PHP runtime, database identity, profile, scoped operator and evidence storage. Use the [operator prerequisites](cf03-operator-runbook.md), and keep private bindings outside Git.

The accepted normal cases retain their [source-specific results](test-coverage.md). The [completed release record](release-qualification-v0.1.0.md) covers release qualification, including Hosted D limits and operational acceptance. Historical incidents remain source-bound, including the original B finance UNKNOWN/STOP. Never replay or compensate a historical case.

<a id="post-pr-38-source-and-acceptance-handoff"></a>

## Current matrix

| Environment | Location / Core | Database server | Transaction profile | PHP evidence |
| --- | --- | --- | --- | --- |
| **A** | Local, Dolibarr 24.0.3 | MariaDB 10.11.19 (`10.11.19-MariaDB-0+deb12u1`) | **`MariaDBSnapshot`** | FPM 8.2.36 deployment smoke. F111-01 observed FPM and CLI 8.2.36. |
| **B** | Local, Dolibarr 24.0.3 | Oracle MySQL Community Server 8.4.13 | **`CoreGuarded`** | FPM 8.2.36 deployment smoke. Earlier FPM and CLI evidence 8.2.35. |
| **C** | Local, Dolibarr 24.0.3 | Oracle MySQL Community Server 8.4.13 | **`EnhancedMySQL`** | FPM 8.2.36 deployment smoke. Earlier FPM and CLI evidence 8.2.35. |
| **D** | Restricted shared hosting, Dolibarr 22.0.5 | Oracle MySQL Community Server 8.4.13 | **`CoreGuarded`** | PHP 8.4.28 (Web, `cgi-fcgi`), PHP/mysqlnd 8.3.37 (CLI) |
| **E** | Local, Dolibarr 24.0.3 | PostgreSQL 17.12 (UTF-8) | **`PostgreSQLGuarded`** | FPM 8.2.36 deployment smoke. Earlier FPM and CLI evidence 8.2.35, native `pgsql`. |

The MariaDB-branded command-line client used on D does **not** make its server
MariaDB. D's server family/version was confirmed by hosting-local SQL.
`CoreGuarded-Hosting` is a descriptive label for D's existing `CoreGuarded`
profile. E is the separate real PostgreSQL reference environment.

A/B/C have separate webroots, runtime identities, application accounts, schemas,
Documents, sessions and logs. They share the deployed module source recorded
below. B/C share a MySQL server/container and use **different schemas and
accounts**. B has no
application SELECT grant on the transaction-event Performance Schema table; C has
the targeted grant/instrumentation required by EnhancedMySQL. A keeps its bounded
MariaDB snapshot contract. These observation strengths are not equivalent.

## Frozen Main deployment smoke in A/B/C/E (2026-12-12)

A, B, C and E were bound to development Main
`02ab48fbc28eb28076e7aeb1dc97574422f3b273` (tree
`3df3b8dd97d0f447096be8faf76b8ca3fc763124`, version `0.2.1-dev`).
The 36 installed files and module bindings matched the committed distribution.
With Core 24.0.3 and PHP-FPM 8.2.36, the protected probe loaded the
module hook and verified the corrected German action label and native
pictogram. All four login endpoints returned HTTP 200. This is deployment
and localized-option smoke evidence. Earlier authenticated business, profile,
database and CLI witnesses retain their original identities and scope. Env D
was outside this deployment.

## F111-01 Env A runtime update (2026-12-10)

Under D-021-02, the first admission attempt stopped before fixture preparation and booking when shared FPM renewal exposed the installed PHP 8.2.36 instead of the earlier running 8.2.35. Both controlled Env A cases subsequently used actual Web/CLI PHP 8.2.36 with the authorized PR #111 deployment, Dolibarr 24.0.3, MariaDB 10.11.19 and MariaDBSnapshot. The original deployment and product setting were restored and coordinated A/B/C readiness was recorded. The renewed shared FPM service retained the 8.2.36 patch-level difference; no separate B/C CLI or full runtime/business requalification is claimed. [D-021-04](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/112#issuecomment-7599110045) accepts this deviation and F111-01 within its documented scope. Earlier A–C evidence on 8.2.35 and the separate E reference are not restamped. See the [qualification record](test-coverage.md#f111-01-real-core-service-period-qualification). No further environment change or test is authorized by this documentation update.

## E PostgreSQL qualification and current scope (2026-12-05)

Env E is the primary real business reference for PostgreSQLGuarded on PostgreSQL 17.12, Core 24.0.3 and PHP-FPM 8.2.35. The dedicated E FPM service and immutable candidate deployment used for E-POS-02 established executable-runtime provenance for the accepted corrected candidate `bf00d68ce6256bc318dcbddaaff92d5a910783ce`. Its tree `25b35b5e3667713366ac00cc425774e303ec5171` is identical to integrated main `53476aaf48c15220a3d65a0cd9009791b59124ae` under D-PG-20. Earlier shared-worktree statements below describe historical checkpoints, not the current E deployment.

Real contribution, concurrency, finance/customer, PDF and local SMTP cases are accepted within their recorded scopes. E-POS-02 confirmed the corrected positive finance/PDF/attachment/mail path; historical PG-E04 customer creation uses accepted bounded source transfer. PG-E05-01 direct observer trace remains INCONCLUSIVE, while the actual original XID abort, persisted rollback/STOP and independent scoped reconciliation are accepted for functional qualification under D-PG-19. No further PG-E05 execution or observer correction is required. The temporary mandatory-email policy, debugger and startup timeout were restored; the original debugger-off and 0 ms statement timeout are not prescribed production settings. Qualification mail used a controlled local capture, not external delivery. No new runtime action is authorized here.

PostgreSQL 15+ is the D-PG-21 supported target subject to profile prerequisites. Native CI covers 15 and 17, with a focused PHP 7.4.33 / PostgreSQL 15.20 / Core 22.0.5 native witness. These supplementary tests are not full real business or hosting qualification. Single-business-entity scope, effective ordinary application rights, direct native connection and suitable permanent relations, local WAL durability, supported file sessions and standard file logging remain binding. Pooling, PostgreSQL wrappers and shared-hosting configurations remain outside qualified scope. See [#105](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/105) and the [current coverage](test-coverage.md#postgresqlguarded-real-qualification-and-release-scope).

## E PostgreSQL infrastructure acceptance (2026-12-03)

The following infrastructure and feasibility statements describe the historical acceptance checkpoint.

E runs a native Dolibarr installation at Core commit
`5c6c7ff6a5112413b1c27221c8d11750afad56f8` with a dedicated PostgreSQL
container and persistent volume. It has separate runtime, database application
and read-only identities, Documents, sessions and logs, and links the existing
shared local module worktree. Provisioning verified data retention across a
container restart, four authenticated roles, a session round trip, Documents
and logs, and HTTP protection of private paths. Start the E container and
PHP-FPM with the local E starter after reboot.

The shared loopback SMTP capture endpoint was reached through Core from E's
Web PHP with no SMTP DATA. E has no allowlisted capture recipient, and its
application mail is disabled. E has infrastructure acceptance only. The
unchanged 0.1.3 module refuses PostgreSQL admission. The scratch feasibility
assessment in [Issue #15](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/15)
covers database experiments and source analysis. Core business writes, module
booking, invoice PDF and email remain separate qualification scopes.

The [PG-LP01–08 least-privilege check](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/15#issuecomment-7384317373)
was accepted under the D-PG-03 supplement. The actual non-owner application
role used standard PUBLIC XID execution and ordinary table DML rights through
the native Web connection, including two transaction cycles without business
DML and a bounded subscription relation-lock probe. This is capability evidence,
not business or shared-hosting qualification. The AP-020-02 candidate implements PostgreSQLGuarded without activating it in E.
PostgreSQL 15+ is the target and E is the primary
real reference.

## Hosted D checkout and PR #45 validation (2026-11-24)

At the 2026-11-24 checkpoint, D was a fresh, independent shared-hosting installation with a dedicated
database schema and an active module from a direct Git checkout. The CLI
reader confirmed the configured database identity, MySQL 8.4.13 and the
saved `CoreGuarded` profile. A Chromium preflight authenticated all four
test roles. Two authorized roles saw the bulk action and two restricted
roles did not.

The PR #44 baseline refused the first contribution-only confirmation before
transaction entry. On D, Web PHP could resolve and write to the provider's
standard file-session directory, but the directory was not readable for
listing. [PR #45](https://github.com/iLLixM/dolibarr-member-subscription-massaction/pull/45)
removes that directory listing requirement. The durable session checkpoint,
replay refusal and STOP rules remain in force.

| Hosted D evidence | Result on module commit `0adc259d4739b44f9b1fb3a49574d7e1c318132c` |
| --- | --- |
| Owner browser booking | **PASS.** One contribution without invoice or mail. Independent hosting-local SQL readback confirmed exactly one contribution in the selected period, the expected amount and type, and the stored membership end. |
| Focused browser and replay follow-up | **PASS.** A fresh period for the synthetic member started with zero matching or overlapping contributions. One confirmation recorded an acknowledged commit and the saved result remained visible after reloading. The browser resubmitted the identical consumed request once and the module rejected it. Independent SQL readbacks after booking and after replay found the same one matching contribution and identical member-state SHA-256. |

**Merged source provenance:** [PR #45](https://github.com/iLLixM/dolibarr-member-subscription-massaction/pull/45) squash-merged as `b026f1504db27308fc7326e2e88ec2e53b2f48d9`, parent `e57ee41248306797678f0c5ccd5251fd13474465`, identical tree `29873481b9d24aaf56836d46c934f710af24cecc` to independent review HEAD `7e5f64d07ab3830ce355cd745782c4f0c2a955b0`. Verdict: APPROVED FOR DEVELOPMENT MERGE WITH DOCUMENTED LIMITATIONS; exact-head [Standard 9/9](https://github.com/iLLixM/dolibarr-member-subscription-massaction/actions/runs/45501058019), [Full 21/21](https://github.com/iLLixM/dolibarr-member-subscription-massaction/actions/runs/45501057921), [Hosted 1/1](https://github.com/iLLixM/dolibarr-member-subscription-massaction/actions/runs/45501057914), 31/31 SUCCESS. D real implementation `0adc259d4739b44f9b1fb3a49574d7e1c318132c`; the next commit changed only four Markdown files. No real test is relabeled as a run on the squash commit.

The tested server used its standard session configuration. These results
cover contribution booking, result persistence and replay refusal for the
recorded cases. At this 24 November PR #45 checkpoint, broader Hosted D
integration, finance, PDF and mail were still outstanding. The [25 November Hosted D development cases](evidence/cf03/phase5-hosted-d-2026-11-25.md) subsequently passed within their approved matrix. The original PR #45 scope remains as recorded.
The [completed release record](release-qualification-v0.1.0.md) documents subsequent exact-package acceptance. The real cross-entity cases remain BLOCKED / NOT EXECUTED. [Hosted D ADR-08A evidence](evidence/cf03/adr-08a-hosted-d-2026-11-26.md) is separate. The dated reference results below retain their original scope.

## Historical labels are not rewritten

| Earlier CF03 label / profile | Current dolienv label |
| --- | --- |
| Earlier A, local MySQL CoreGuarded | **B**, now separately provisioned |
| Earlier B, local MariaDBSnapshot | **A** |
| Earlier C, local EnhancedMySQL | **C**, now separately provisioned |
| Earlier D, hosted CoreGuarded | **D** |

This is a mapping of **profile meaning**, not evidence or fixture migration.
Earlier A/C shared-schema, serial-use instructions, private environment bindings,
case IDs, source pins, hashes and original PASS/INVALID/STOP outcomes remain true
for their dated installations. They must not be renamed or replayed as new dolienv
results. The archived CF03 tools retain their original bindings. **Never merely
swap letters in an old command or retarget an old one-shot fixture.**

For current operations use environment-bound protected launchers and a fresh
read-only identity/profile/source preflight. Independent B/C schemas remove the
old shared-schema reason for serial use, but do not qualify concurrent execution:
the server and local module source are still shared. Freeze the source for each
campaign; protect concurrent activity and never infer a parallel-test PASS.

## Observed bounded evidence, 2026-11-23 through 2026-11-24

The A/B/C acceptance and D reader used module implementation
`46f78d8f8f2c6f70424754d82171697e74ac4448`. Local Core was pinned to Dolibarr 24.0.3
`5c6c7ff6a5112413b1c27221c8d11750afad56f8`; D reported Core source 22.0.5 and the
same module HEAD, **without a dirty-worktree attestation**. A later documentation
commit is not a new deployment, independent review or real-test source.

| Check | A: MariaDBSnapshot | B: CoreGuarded | C: EnhancedMySQL | D: hosted CoreGuarded |
| --- | --- | --- | --- | --- |
| Real authentication / role-dependent bulk UI | PASS, bounded | PASS, bounded | PASS, bounded | PASS, four roles |
| Regular contribution and persisted end | PASS | PASS | PASS | NOT EXECUTED in this setup campaign |
| Deliberate outer Core rollback after actual contribution / standard Agenda DML | PASS | PASS | PASS | NOT EXECUTED |
| Invoice for existing synthetic customer, validation, links and actual PDF | PASS | **UNKNOWN/STOP; finance acceptance BLOCKED** | PASS, separately completed after B stopped | NOT EXECUTED |
| R16 retains later end after shorter invoiced period | PASS | NOT QUALIFIED for failed invoice attempt | PASS | NOT EXECUTED |
| Executed identical-request replay checks | PASS, invoice | PASS, contribution | PASS, contribution and invoice | NOT EXECUTED |
| Local-only SMTP capture infrastructure probe | PASS | PASS | PASS | NOT EXECUTED; local capture is not hosted delivery |
| Module email / verified attachment transport | NOT EXECUTED | NOT EXECUTED | NOT EXECUTED | NOT EXECUTED |

A/B/C independently checked 24 selected business-table snapshots and relevant
files. Six invalid-CSRF requests were rejected without business changes; four
identical consumed-POST replays were rejected without additional business-table
changes. Three controlled Core rollback cases left their inspected tables/files
unchanged, with independent SELECT confirmation. These are **Core API rollback
checks, not a complete module-exception, SQL-fault or Lost-ACK campaign**.

There were five acknowledged successful persisted contributions and two validated
invoices/physical PDFs across A/B/C. The first A contribution's original replay
was **NOT EXECUTED** after a harness STOP on blocked background pings; it was not
rebooked. A's separate invoice replay passed. The original harness STOP and its
reconciliation are retained privately, not silently turned into replay evidence.

The later C invoice/CSRF/replay/R16/PDF workflow passed independently of B. Fresh
SELECT and physical-file comparison showed A/B unchanged during that follow-up.
Each local SMTP probe was accepted by the loopback capture service with matching
capture metadata and no external delivery. **This is not a module-email, inbox,
attachment or SMTP-provider qualification.**

<a id="open-local-b-finance-observation"></a>

### Historical local B finance observation

`DOLIENV-ACC-01` blocks complete B finance acceptance on the tested implementation:
`UNKNOWN/STOP`, `MSMTransactionUnknown`, stage `finance_precheck`, rollback
**unconfirmed**. The independent readback found no persisted business delta from
that attempt; **absence of a persisted delta does not supply a missing rollback
ACK or rewrite UNKNOWN as FAILED/safe**. No retry, compensation, profile change
or product fix was performed during the acceptance campaign. Its relationship to
earlier reports is not established.

**2026-11-24 source analysis and offline correction (F38-14 candidate).**
The controller appends the boolean `manualend` to the confirmed row after the
preview fingerprint is computed. The fresh preview under the member lock has
matching business data and fingerprint but lacks this presentation field.
`MsmInvoiceService::create()` rechecks profile admission and the active guard,
then hands the fresh row to `requireFinanceContinuation()`. The exact row
comparison denies the otherwise valid continuation with
`RuntimeException(0), MSMCoreGuardedSessionUnsupported`. The synthetic
file-session/Booking/Invoice test observed that exception before any Invoice
Core call. The historical browser result stores the generic UNKNOWN code,
so the original exception was inferred from the source and reproduction.

Booking now carries that single field from the verified confirmation when
handing the fresh row to CoreGuarded Invoice. Finance parameters still come
from the fresh row, and the existing exact row, same-guard and consumed
capability checks still run. The exception does not qualify for a controlled
rollback, which explains the reproduced `UNKNOWN/STOP` classification.
The original live result stays `UNKNOWN/STOP`. A fresh independent SELECT still
found no row for diagnostic Subscription #3 and no invoice. Real testing of
the correction, independent delta review and renewed Owner approval remain
open. Development merge is blocked.

This does not cancel the separately passed A/C cases, and does not establish a D
finance failure or success. A–D complete finance/mail/attachment qualification,
CF05-07, later exact-package hosting acceptance and Owner release gates remain
open. This documentation update performs no new business tests.

## D hosting-local reader and protection

The Owner deployed a separate **CLI-only PHP reader outside the module repository**.
It tokenizes configuration without executing it, accepts fixed modes/queries only,
and emits sanitized metadata. No additional DB grants, public DB connection,
Core bootstrap, session start, BEGIN/SET/business DML, PDF or mail was used.

The recorded hosting-shell run confirmed PHP/mysqlnd 8.3.37, MySQL 8.4.13, configured
account/schema agreement, Core source version/module HEAD, eleven selected InnoDB
tables, CoreGuarded, autocommit 1 and session-default REPEATABLE-READ. Module/Agenda
and file-logger declarations were observed; actual Web logger/session/`$mysoc`
contracts, exact grant scope and business postconditions remain unqualified.

Reader-specific caveats:

- Its native connection reported `latin1`; it did not initialize a Core charset.
  This is not evidence of Dolibarr Web connection charset or an automatic reason
  to alter schema/session/global configuration.
- Its CLI file-session path was not writable. The reader needs no session;
  this does not establish an unusable Web handler or checkpoint. The report's
  uninitialized `$mysoc` and `ready_for_business_writes=false` are intentional.
- `USAGE` at global scope is not global administration. An `ALL PRIVILEGES` entry
  was at an unclassified redacted scope; exact schema-pattern/role coverage needs
  a bounded follow-up. No extra Performance Schema privileges are required.
- D has existing business and financial data. Do not treat it as empty or reuse
  existing members/history; later tests need expressly allocated synthetic objects.

The module's initially exposed Git metadata was blocked by an Owner-local hosting
rule. An external recheck of six Git paths with HEAD and GET returned **403 in all
12 cases**. PHP and static reader-directory probes also returned **403 in all six
checks**. No Git configuration content or response bodies were exported. Protection
is evidenced for those paths, not a universal hosting/security certification.

D Documents must remain under the permitted Web root according to the hosting
restriction: require direct HTTP denial and authenticated Core downloads. Virtual
paths do not turn PHP `==` into assignment `=`; the reported configuration typo
requires an independently approved valid-path correction, not a silent agent edit.
The current private profile label is canonical `CoreGuarded`.

## Operations, backups and privacy

The existing local protected MySQL/MariaDB runners and browser smoke helpers
cover A/B/C. E has a separate protected identity reader and PostgreSQL backup
helper. The local backup **all** command covers A/B/C/E. D's working reader is
hosting-local and Owner-operated; no direct agent SSH path, generalized remote
SQL endpoint or writable integration runner has been installed. Qualify
Web/CLI differences and controlled transport separately.

Timestamped local A/B/C logical database and Documents backups were created and
independently checked for SQL compression/content, archive member hashes and
private permissions. They use native server-family dump tools and source stability
checks, not a cross-resource atomic snapshot under concurrent writers. No restore
was executed; these local backups do not include D or supply hosted package/restore
acceptance. The MySQL container currently requires explicit start after reboot;
no boot-autostart claim is made. E's native PostgreSQL archive was checked with
`pg_restore` in read-only inspection and decode modes. Its Documents archive
and file checksums passed integrity checks. E restore execution remains outside
this evidence.

Public documentation contains only generic environment labels, versions, profiles,
aggregate synthetic-case outcomes and limitations. **Never publish** public hosting
origins, routes to private tools, IPs/DB endpoints, schema/account/login identities,
real filesystem paths, credential/session stores, nonce/token values, raw logs,
dumps, Documents/PDF/mail contents or private operational inventory/counts. Use
operator-maintained private bindings; do not commit a private-term blacklist.
Private evidence and original integrity manifests remain operator-held. The public
summary is **not independently reproduced or a hash attestation of redacted copies**.

## Source, review and release boundary

Bind each case to its actual installed source or package. The [recorded pre-release handoff](https://github.com/iLLixM/dolibarr-member-subscription-massaction/blob/0.1.0/docs/dolienv-environments.md#source-review-and-release-boundary) retains the November 24 review identity. Use the [release record](release-qualification-v0.1.0.md) for final package acceptance and the [current baseline](current-development-baseline.md) for current work.
