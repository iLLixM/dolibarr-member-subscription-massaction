# CF03-W01 – Witness hardening and real-test admission

> **Historical record — current navigation after PR #45 (2026-11-24):** the dated statements, earlier PR status, old A/B/C mappings and original test identities below are retained as historical evidence, not present authorization or roadmap. PR #38 full finance implementation is merged; Owner Variant B supersedes former source/trigger allowlists, blanket PROV veto and default-deny. PR #44 consolidation and PR #45 session compatibility fix are merged. Local A/B/C bounded results, B mail and focused D contribution/session/replay are accepted within their recorded scope. Full A–D integration and release remain open / NO-GO. F36-02 remains Owner-accepted Core residual risk. See [current baseline](current-development-baseline.md), [binding Owner decision](owner-core-parity-2026-11-22.md) and [current environments](dolienv-environments.md). No old command or fixture is authorized by this record.


> **2026-11-21 final disposition:** [PR #32](https://github.com/iLLixM/dolibarr-member-subscription-massaction/pull/32) **squash-merged** as `425980c43a51a9f27073133212f18825ac6da248`; original independent final review said **CHANGES REQUIRED** for unconditional acceptance, with F32-MR-01/P2 and F32-MR-02/P3 explicitly Owner-accepted as **operational/documentary limitations, not fixed**. A/B/C future real witness work requires private launcher plus successful target-user **read-only preflight**. Historical preflights, F32-W01-01 CLOSED and POS02-A1/A2 Owner TECHNICAL PASS are SHA-specific; RB01-A is **INVALID/STOP**, not executed rollback. The **current Issue #22** v0.1.0 scope includes full contribution/Third Party/invoice/PDF/mail in all profiles but **CF05 and full CF03-NORMAL are pending**. No fresh real ZIP or release GO follows from PR32. See [current baseline](current-development-baseline.md).

**Historischer Zwischenstatus (21.11.2026):** Test-only Hardening im damals offenen [Draft PR #32](https://github.com/iLLixM/dolibarr-member-subscription-massaction/pull/32). **F32-W01-01: CLOSED** durch unabhängigen Delta-Review auf Source-HEAD `e7b911b707508e439f9acbfad43f5fd55d34cc44`. **POS02-A1 und POS02-A2: TECHNICAL PASS / COMPLETED** nach separater Prüfung der Owner-Evidence; keine erneute Buchung. Frühere A–D-Preflights PASS; Rollback, Fault-Injection, Rechnung, Concurrency, Replay und andere CF03-Gates bleiben offen. Issue #22 und PR #32 bleiben OPEN.

## Evidence-root access-policy delta (2026-11-21)

After the historical RB01-A baseline STOP `CF03EvidenceRootNotPrivate`, the test-only evidence parent policy now allows an existing canonical non-symlink parent with effective target CLI read/write access. Group and other write permission is rejected; read and traversal may be shared. A/B/C take the private operator-bound parent from mandatory `CF03_EVIDENCE_ROOT`. D supplies its separately protected parent. For all four environments the parent must be outside the webroot and checkout, without ancestor or descendant overlap, and must not be the Dolibarr site root itself. A private sibling of `htdocs` can qualify where the operator excludes HTTP aliases and untrusted ACLs, mounts, ancestors or same-UID access. The parent need not use mode 0700 or be owned by the CLI user. Private case-directory and evidence-file protections, integrity and the one-shot no-retry contract remain in force. [Current CF03 root policy](cf03-qualification-plan.md#evidence-root-permission-policy-2026-11-21-f32-mr-02-correction)

This clarification preserves the historical PR #33 PARTIAL and Owner-accepted disposition. F32-MR-01's protected target-user launcher and read-only preflight remain required before new real A/B/C work. Separate real-case authorization remains required.

This is a **new security-relevant tool delta** after the earlier W01 and F32-W01-01 reviewed code HEAD. It neither reopens the independently CLOSED member-type finding **F32-W01-01**, nor retroactively changes the POS02-A1/A2 PASS evidence from earlier immutable snapshots. Before a new *real* RB01 test, use the newly pinned tool SHA, rerun targeted CI and require bounded independent validation of the changed filesystem trust assumption and separate RB01 injection/Owner gates. The prior `CF03EvidenceRootNotPrivate` STOP must be retained as historical operator evidence; do not delete or reuse a consumed case.

## Phase 1 evidence isolation hardening and merge-review scope (2026-11-21)

The latest privacy/evidence delta preserves the approved readable, non-group-
writable evidence parent; case 0700 and file 0600 are mandatory. A/B/C/D now
share the webroot/checkout exclusion check, including the site root.
The evidence writer creates private files under temporary umask 0077 and
verifies their mode before any write, restoring the ambient umask.
Synthetic tests cover all four environments and ambient umask 0000.

The positive POS02-A1/A2 TECHNICAL PASS and F32-W01-01 CLOSED remain
tied to their original reviewed source SHA; no evidence operation is retried.
RB01-A remains INVALID as a rollback proof, with a persisted contribution.
Historical redacted D01/AP3/CF02 artifacts must not inherit prior byte hashes.
A complete exact-HEAD independent privacy/evidence and merge-readiness
review is still required: implementation claims are not independent approval
or authority for real tests, PR merge or release.

## Abschließende Disposition F32-W01-01 und POS02-A1/A2 (21.11.2026)

**F32-W01-01 – CLOSED (independent code review).** Der externe [finale Delta-Review](evidence/cf03/PR32-F32-W01-01-POS02-final-delta-review.md) bestätigt `llx_adherent_type.statut=1` ACTIVE / `0` INACTIVE für Dolibarr V22.0.5 und V24.0.3 sowie die korrekte Witness-Prüfung, positiven/negativen Tests und den echten `cf03State()`-SQL-Reader-Mappingpfad. **Standard-CI 9/9 und Hosted-CI 1/1 PASS** auf dem Original-Code-/Test-HEAD `e7b911b707508e439f9acbfad43f5fd55d34cc44`; keine neuen P0–P3 Code-Findings.

**POS02-A1 – TECHNICAL PASS; POS02-A2 – TECHNICAL PASS; Positivtestreihe A – COMPLETED.** Der [technische Abschlussbericht](evidence/cf03/CF03-POS02-A1-A2-technischer-Abschlussbericht-2026-11-21.md) dokumentiert die Owner-UI-Ergebnisse, die getrennte Prüfung der Evidence-Kopien, SHA-256-Integrität, Subscription #68/#69, Agenda ON/OFF und alle zwölf überwachten Tabellen-Deltas. Der Owner priorisiert ausdrücklich diesen späteren technischen PASS gegenüber der überlappenden älteren POS02-Einschätzung des externen Code-Reviews.

**Transparenz des Review-Widerspruchs:** Der externe Reviewbericht wird **unverändert** archiviert. Seine damalige **kombinierte POS02-Entscheidung `INSUFFICIENT EVIDENCE`** bezog sich auf die fehlende Zugänglichkeit der Original-Evidence und des technischen Abschlussberichts für **diesen** Reviewer. Sie ist **nicht** dessen Urteil über den später geprüften Evidence-Satz; der hier dokumentierte technische POS02-PASS ist eine eigenständige Evidence-Auswertung mit Owner-Disposition, **keine behauptete neue externe Freigabe**. Die externe Original-Evidence-Akzeptanz (E32-POS02-01) und der Nachweis einer vorgängigen fallbezogenen Owner-GO-Erklärung (G32-POS02-02) sind getrennte Governance-/Assurance-Themen und keine Code-Findings. Keine Roh-Evidence, Passwörter oder Konfigurationen nach GitHub übertragen.

**Grenzen:** Kein physischer COMMIT-Event- oder HTTP-ACK-Nachweis durch Readback, keine Invoice-/PDF-/SMTP-Qualifikation, kein CF03-weites GO, kein Merge/Release/Production-GO. Spätere Dokumentationscommits ändern den PR-HEAD, nicht den originalen Test-/Review-HEAD. Keine Buchung/Verify wiederholen.

## F32-W01-01 – member-type status correction after POS02-A1 check-only (2026-11-21)

The Owner's initial real A `--check-only` after ENV02 STOPped with `CF03MemberTypeMismatch` for a valid paid member type. Pinned Dolibarr V22.0.5 and V24.0.3 `AdherentType::LibStatut()` and the module's production `MsmPreviewService::validateEligibility()` agree: **`llx_adherent_type.statut=1` means ACTIVE and `0` means INACTIVE**. The earlier W01 witness, unit fixtures and historical Paket A text incorrectly reversed this contract.

This focused test-tool-only correction changes the W01 baseline type check, unit positive/negative fixtures and real `cf03State()` SQL-reader fixture, adds a dedicated inactive-type STOP regression and corrects the historical note below. **Follow-up completed: independent delta reviewer confirmed F32-W01-01 CLOSED on the exact source SHA listed above.** The previously approved real W01 test-tool admission does not automatically extend to this changed source. Standard/hosted CI and fresh A preflight/check-only are prerequisites to any POS02-A1 baseline or real UI booking. No real DB modification, booking, module business logic change, auto-retry, merge or release is implied.

## CF03-W01 Operator Readiness Hardening – targeted 2026-11-21 implementation

An independent overall review at original HEAD `3511175fc33489e7e8e89e4ae13f36db8e87aa62` confirmed technical W01 test-tool readiness but identified F32-GR-01 (runbook missing required actor for Agenda ON), F32-GR-02 (unbound PHP CLI runtime), historic source/Agenda status wording and F32-W01-12 (P3 Reader warning). The Owner accepted a **single bounded remediation**. It does not create new production booking functions or change Core-first architecture.

- A/B/C W01 real CLI execution requires PHP **8.2.x**, hosted D requires **8.3.x**. `Cf03LabContract::assertPhpRuntime()` checks the target before real DB use. Full `PHP_VERSION` and major/minor are in both before/after SQL-state contexts; missing/wrong baseline values or patch drift STOP (`CF03WrongPHPRuntime` / `CF03ContextChanged`). Web worker PHP identity is still a separate Owner observation.
- `docs/cf03-operator-runbook.md` now provides the correct required `--actor-id` for Contribution Agenda ON and for B/C Invoice-existing (including Member Agenda OFF). It has operator-specific A, B/C and D documented case patterns and a `test/unit/cf03-runbook.php` test that parses their real argument tokens through `Cf03LabContract::arguments()`. These are only example/check-only patterns; real booking requires separate Owner case admission.
- F32-W01-12: The strict fake invoice SQL-projection corruption affects only the Invoice Resultset. Even when Member Agenda ON, the member event fields remain intact, while `CF03InvoiceAgendaProjectionIncomplete` continues to STOP the damaged invoice.
- Scope boundaries remain unchanged: read-only witness; scenario-specific source/core manifest, no whole ZIP verification; independent Member and Invoice Agenda flags, fail-closed `LINEBILL_INSERT`; A/C share one schema and require serialized account/profile switching; no automatic real-case retries.

**Historical interim status (superseded for F32-W01-01 by the final disposition above):** the original independent real-test admission was limited to the original HEAD; updated standard/hosted CI and a short independent remediation-only Delta Review are necessary. Before any real test, fresh A–D read-only preflight, correct private Evidence rights, scenario-specific synthetic fixture and explicit Owner authorization are required. PR #32 remains DRAFT and all six Issue #22 qualification gates stay OPEN.

## F32-W01 Invoice-Agenda Final Delta – F32-W01-08 and F32-W01-11 (2026-11-21)

Following the independent review of fixed HEAD `7fc5898d57d7c6bba51cf7cb2c572c5dc3131217`, **9 of the 10 original findings were independently CLOSED**, F32-W01-08 P2 remained PARTIAL and new F32-W01-11 P2 OPEN. The original review authorized **conditional controlled real-test admission on that exact HEAD only** for A/B contribution and selected no-change, C/D subject to extra Owner conditions, while B/C invoice-existing remained NO-GO.

The subsequent owner-authorized **test-only** delta changes the following contracts:

- **F32-W01-08:** The production `cf03State()` Invoice-Agenda SELECT now projects `id,code,fk_element,entity,fk_user_author,fk_user_action`; missing/null required columns lead to `CF03InvoiceAgendaProjectionIncomplete` instead of silently converting absent values to 0. The existing `eventActor()` checks still require correct entity, author, owner, assigned user resource and the actual CLI-confirmed authenticated operator.
- **F32-W01-11:** `--agenda` controls ONLY `AC_MEMBER_SUBSCRIPTION_CREATE`; effective `BILL_CREATE` and `BILL_VALIDATE` flags independently determine expected invoice events. Every positive `invoice-existing` case on B/C requires `--actor-id=<ACTUAL_UI_USER_ROWID>` **even when `--agenda=off`**. The same actor and invoice expectations are bound at check-only, baseline and verify; `LINEBILL_INSERT` remains an early baseline STOP if enabled, not a workaround by disabling authentic Core settings. Counts remain exact and distinguish member/invoice deltas.
- **Actual readback regression:** `test/unit/cf03-reader.php` **requires the actual `tools/cf03-lab.php`** and invokes its real `cf03State()` SQL mapping on a strict SELECT-only in-memory DB/Resultset double; the fake projects only explicitly SELECTed actioncomm columns, so the historical omitted-column bug fails. It exercises all eight Member ON/OFF × BillCreate ON/OFF × BillValidate ON/OFF combinations (with line event disabled), missing and unexpected events, bad actor/owner/entity/resource and missing resultset columns with exact STOP reasons. No real DB, HTTP, booking or evidence writes occur. The normal CLI entrypoint remains executable only when invoked as the main script.
- Standard nine-profile, optional full and targeted PHP 8.3/V22.0.5 CI run this reader test in addition to existing W01 contracts.

**Status restriction:** A successful CI on the corrected final HEAD is implementation evidence, not an independent finding closure. The earlier partial real-test GO belongs strictly to `7fc5898d57d7c6bba51cf7cb2c572c5dc3131217`; it does **not** transfer automatically to the new source. An independent, tightly scoped F32-W01-08/-11 delta review and a fresh Owner-specific admission are required before any B/C invoice-existing case. PR #32 remains OPEN/DRAFT, Issue #22 six CF-03 gates remain OPEN, and no merge, release, production or real-DB DML action is authorized.

## F32-W01 Paket B — source provenance and invoice/Agenda contracts (2026-11-20)

Following the Owner's explicit choice of a **bounded, scenario-specific runtime source manifest** instead of a full Dolibarr tree attestation, Paket B corrects **F32-W01-02/06/07/08/09** in Draft PR #32. These are implementation claims pending independent follow-up, **not** finding closures or permission for real bookings.

- `tools/cf03-source.lib.php` inventories all PHP files in the module's production class/lib/admin/module-descriptor directories plus `subscription.php` and the CF03 harness libraries, hashes them deterministically and compares the same installed PHP inventory with the source checkout (including D). Selected version-aware Core runtime dependencies include Dolibarr version identity, DB adapter, CommonObject, User, Adherent, Subscription, ActionComm, automatic Agenda trigger, and in the invoice/preflight union Facture, PaymentTerm, Product and Societe. The manifest explicitly does **not** claim a complete ZIP payload, universal transitive third-party PHP coverage or immutable physical transaction identity.
- B/C `invoice-existing` now binds the invoice product to the actual read-only setting `ADHERENT_PRODUCT_ID_FOR_SUBSCRIPTIONS` and, when nonzero, the selected `llx_product` record and its `fk_product_type`, entity and sellable status; product type 0 (goods) and 1 (service) are both supported, and no product means default type 1. B/C customer classification is limited to `client=1` or `3`. CLI `--invoice-quantity` is limited to 1 (or 1.0), reflecting the module's actual one-unit invoice plan.
- Agenda ON for a positive action now requires `--actor-id=POSITIVE_USER_ID` from the **actual authenticated Dolibarr operator**. The witness reads the corresponding enabled entity-1 `llx_user`, and verifies both event `fk_user_author` and `fk_user_action` and the single user-resource FK match that bound actor. Core V22.0.5/V24.0.3 set the automatic event author/owner to the trigger user and ActionComm assigns the owner by default. This is a bounded Core event contract, **not** a rule that unrelated third-party user assignments universally equal author/owner. For `no-change` or Agenda OFF, no `--actor-id` option is admitted.
- The SQL schema read-only policy now includes `llx_user`, `llx_product` and event author/owner columns. New offline tests cover source mutations in previously omitted module/Core files, goods products, customer classes 0/1/2/3, quantity 0/0.5/2, missing/incorrect actor IDs and wrong event author/owner/resource assignment. Negative tests retain exact required STOP reasons per Paket A.

**Operator constraints:** A/C still share one DB and use strictly sequential manually selected accounts. D's `source_checkout` still does not qualify a ZIP release. Preflight/baseline/verify must be rerun on the final reviewed source HEAD. Actor ID must be copied from the actual UI session/user evidence and cannot be inferred from a synthetic fixture. `LINEBILL_INSERT` event attribution remains the previously accepted fail-closed STOP. Do not disable genuine Core Agenda features to force a PASS.

**Status:** W01 remains **NO REAL-TEST RELEASE** pending green CI and independent delta review of all findings (Paket A and B) at the exact final SHA. No production booking/transaction/rights/invoice/PDF/mail code changed, no real A-D DB/HTTP test, no merge/release/Issue #22 completion gate.

## F32-W01 independent review follow-up — Paket A (2026-11-20)

The independent W01 review on PR HEAD `460b75d28bedfc9f4397c0cbf314d56964e638e1` ruled **CHANGES REQUIRED / NO REAL-TEST RELEASE**, with four P1 and six P2 findings. This branch has since received a **scoped Paket A correction**, which does **not** constitute independent finding closure or real-test admission.

Paket A covers F32-W01-01 (historically incorrectly treated `statut=0` as active; later corrected to `statut=1` for V22/V24), F32-W01-05 (`adherent_type.entity=1` and `subscription='1'`), F32-W01-03 (historical 0700/effective-CLI-owner evidence-root requirement, subsequently superseded by the explicitly documented effective-read/write root policy for **all A/B/C/D**), F32-W01-04 (valid case baseline and expected state admitted, then exclusive `verify.started` **before any fresh runtime/DB/config/source access**; after this seal, early STOP attempts write a non-overwriting `verdict.json`), and the focused F32-W01-10 negative-assertion helper (requires exact `CF03...` STOP reason, not merely the prefix).

Historical Paket A restriction (superseded by the evidence-root delta above): A/B/C retain the fixed `<PRIVATE_EVIDENCE_ROOT>` path. Previously a canonical parent owned by the PHP-CLI user with mode 0700 was mandatory and group/world-accessible parents STOPped. The **current** root policy tests only effective read/write access, while the tool still does not chmod/chown a shared parent. No direct local DB, HTTP action or filesystem configuration change was made by the developer.

**One-shot boundary:** The case is sealed only after an otherwise valid local baseline/fixture is admitted and before fresh external observation starts. An invalid baseline remains STOP; a sealed case is never retried. Any early post-seal DB/config/source STOP is recorded via exclusive `verdict.json` when possible; a filesystem write failure still preserves `verify.started` as durable no-retry evidence. Do not delete/reinitialize a case directory or repeat a booked action.

**Still OPEN:** P1 F32-W01-02 (source/runtime manifest) and P2 F32-W01-06/07/08/09 plus the wider test-coverage refinement of -10. Paket B and independent follow-up review remain required. **All seven real-test families remain NO-GO**, PR #32 stays DRAFT, and Issue #22 CF-03 gates remain OPEN.

## Delivered components

- `tools/cf03-evidence.lib.php`: isolated, immutable evidence directory and file handling; no SQL/HTTP.
- `tools/cf03-lab.lib.php`: explicit and strictly validated invoice expectations, selected V22/V24 SQL schema policy, bounded Agenda event/actor reconciliation, D evidence-root argument validation.
- `tools/cf03-lab.php`: read-only information_schema column verification, source and Core hash binding, selected invoice header, line, linked pre-existing customer and attributed Agenda readback; one-shot baseline and verify.
- `test/unit/cf03-evidence.php` and `test/unit/cf03-lab.php`: pure file-state and expected/negative business contracts.
- Standard nine-profile and optional 21-profile CI invoke both unit scripts. Separate targeted PHP 8.3/Dolibarr V22.0.5 CI checks the hosting runtime without changing the established standard matrix.

No production booking/transaction/rights/invoice/PDF/mail code or Dolibarr Core file was edited.

## D – separate hosting evidence root with private case directory

**Historical W01 root wording (initial 2026-11-20 Stage-1 snapshot, superseded before PR #32 merge):** A/B/C were then described as retaining a fixed `<PRIVATE_EVIDENCE_ROOT>` parent. **This is not the merged implementation:** A/B/C now require the privately provided `CF03_EVIDENCE_ROOT` environment binding, with no fixed checkout path. D must supply **both** `--evidence-root=/PRIVATE/CANONICAL/DIRECTORY` and `--evidence-dir=/PRIVATE/CANONICAL/DIRECTORY/cf03-d-unique-case-01` for `--baseline` and `--verify`; these options are forbidden on `--preflight`/`--check-only`. No automatic account/profile switching is allowed. The current A-D parent must reject group/other **write** access (read/traverse may be allowed), and remains outside webroot/site-root/checkout. See the [current CF03 qualification policy](cf03-qualification-plan.md#evidence-root-permission-policy-2026-11-21-f32-mr-02-correction).

The operator provisions the root **in advance**, outside every served webroot and outside the CF03 checkout, with canonical non-symlink path and effective PHP-CLI **read/write access**. **No root mode-0700 or owner equality is enforced.** The harness retains path/isolation checks; it does not create the parent or modify permissions. The root cannot be the Dolibarr site parent itself, any webroot, or an ancestor of a webroot/checkout. A separate directory **beside** htdocs under the same site directory is allowed only after the operator excludes HTTP aliases, downloads and public backups; additionally assess untrusted write access to the root. Each new `cf03-d-...` case directory still requires mode 0700 and the effective owner when POSIX is available; evidence files retain mode 0600 and owner verification. Never reuse a case.

`--baseline` exclusively creates the private mode-0700 case directory, mode-0600 `baseline.json` and `baseline.sha256`. Before `--verify`, **exactly those two regular, private, same-owner files** must exist with valid SHA-256 and valid JSON. Verification writes the exclusive `verify.started` marker **before** after-state readback, followed by `after.json` and `verdict.json`. STOP or partial evidence is preserved permanently. No retry, rebooking, overwrite, cleanup, or implicit directory recovery.

Example **parameter shape only**; not a booking authorization:

~~~sh
PRIVATE_ROOT=/ACTUAL/OWNER_PRIVATE/PATH
EVIDENCE_DIR="$PRIVATE_ROOT/cf03-d-newcase001"

# Only after separate case approval and check-only PASS:
# /usr/bin/php tools/cf03-lab.php --baseline --environment=D \
#   --document-root=/ACTUAL/HOSTING/SHELL/HTDOCS \
#   --db-host=... --db-port=3306 --db-name=... --db-user=... \
#   --scenario=contribution --member-id=... --member-ref=... \
#   --marker=CF03LAB-D-... --start=2080-01-01 --end=2080-12-31 \
#   --amount=120.00 --agenda=on \
#   --evidence-root="$PRIVATE_ROOT" --evidence-dir="$EVIDENCE_DIR"
~~~

## SQL readback and invoice policy

The independent SELECT-only witness checks selected columns for adherent, type, subscription, actioncomm/resources, constants, customer, invoice, line and relation tables against pinned V22/V24 schema expectations. Column fingerprints are sorted before comparing baseline and after state. Unknown/missing columns lead to STOP rather than silently skipping validation.

The `invoice-existing` scenario remains **B/C only**, one fresh synthetic member with one *already-linked existing customer*, one subscription, one validated invoice and one invoice line. It additionally requires **all eight** explicit UI-confirmed inputs:

| Required option | Check |
| --- | --- |
| `--invoice-date=YYYY-MM-DD` | Invoice date |
| `--invoice-quantity=1` | Exact positive quantity |
| `--invoice-product=0` | Product ID (0 if no product) |
| `--invoice-vat=0` | Actual expected VAT rate |
| `--invoice-term=1` | Payment terms |
| `--invoice-payment-mode=0` | Payment mode |
| `--invoice-bank=0` | Bank account |
| `--invoice-currency=EUR` | ISO currency code |

The witness independently checks invoice ID, link to new subscription, customer/entity, validated non-provisional reference, gross amount, invoice date/term/payment/bank/currency, line ID/description marker/product/product type/quantity/VAT/start/gross total, and strict selected global table-count deltas.

Invoice Agenda `AC_BILL_CREATE` and `AC_BILL_VALIDATE` events are required **exactly when enabled** by the module/Core configuration and must link to the newly created invoice and one matching user resource each. The member Agenda contribution event is still checked separately. No unaccounted global Agenda changes are accepted. If `MAIN_AGENDA_ACTIONAUTO_LINEBILL_INSERT` is enabled, the limited witness **STOPS**, because line-level attribution needs a separate specialized witness. Do not change actual Agenda settings just to force a PASS.

**Limits:** New-customer auto-creation, multi-line invoice, tax allocation beyond specified gross/VAT, optional unrelated triggers, filesystem/PDF, SMTP, HTTP acknowledgement, real transaction COMMIT/ROLLBACK-event identity and arbitrary concurrency/fault evidence are **not** certified by W01. The no-change scenario is a selected state readback, not proof of a physical rollback.

## Acceptance and remaining stages

W01 acceptance requires the nine-profile standard CI, targeted PHP 8.3/V22.0.5 CI, pure negative/file contracts and independent tool security review. Before first actual booking: Owner must explicitly authorize a case-specific operator procedure, fresh fixture, manual UI action, check-only/baseline/verify one-shot sequence, private evidence preservation and independent reconciliation.

All six CF-03 Issue #22 qualification checkboxes remain open. The central PR stays draft until remaining real MySQL/MariaDB/Enhanced/hosted integration and external final review are complete.
