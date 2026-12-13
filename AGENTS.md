# Coding-agent instructions

## Scope and authority

This repository is the standalone Member Subscription Massaction module for Dolibarr. Never modify Dolibarr Core as part of module development. The published `0.1.0` release is fixed, and `main` is the evolving development line. Use the [current baseline](docs/current-development-baseline.md) for implemented scope.

The issue defines the objective and acceptance criteria. The latest explicit Owner decision governs its stated scope. Preserve binding decisions and source-specific evidence. Earlier task instructions, plans and test outcomes retain their original context.

## Product scope and proportionality

Prioritize the module's core business purpose, practical usability and necessary financial and transaction safety. Additional compatibility, diagnostics and architectural refinements must demonstrate concrete user value proportionate to their total implementation, qualification and maintenance cost. Prefer simple supported configurations and documented limitations over unnecessary technical expansion. Escalate material scope growth to the Owner before continuing.

## Working method and required reading

1. Check the target branch, working tree and authorized scope. Preserve unrelated changes. Read the issue, applicable decisions and acceptance criteria before editing.
2. Read the relevant sections below for every affected area. Then inspect the existing entry points, callers, Core APIs and test fixtures. Trace the proposed change through its normal UI or service path.
3. Reuse existing code and tests. Make the smallest coherent change that covers the supported inputs and states. Diagnose failures narrowly before expanding the diff or test scope.

| Work area | Read before changing it |
| --- | --- |
| Product behavior, UI or compatibility | [Product guide](README.md), [current baseline](docs/current-development-baseline.md), and the affected [requirements](docs/requirements.csv) and [coverage](docs/test-coverage.md) |
| Booking, profiles, permissions, checkpoints or post-commit effects | [Core-first ADR](docs/adr/ADR-0001-core-first-transaction-profiles.md#active-authority) and [profile observation and continuation](docs/adr/ADR-0001-risk-register.md#profile-specific-observation-and-continuation) |
| Invoice, customer, VAT or PDF behavior | [O1–O7 invoice decisions](docs/phase4-invoice-architecture.md#9-architecture-choices-and-owner-decisions) and the relevant invoice/profile contract |
| Validation, real environments or evidence | [Test strategy](docs/test-strategy.md), plus [environment matrix](docs/dolienv-environments.md), [operator prerequisites](docs/cf03-operator-runbook.md) and [privacy rules](docs/privacy-sanitization.md) for real cases |
| Packaging, versioning or publication | [Release procedure](CONTRIBUTING.md#release-procedure) and the [historical 0.1.0 release record](docs/release-qualification-v0.1.0.md) |

Read the affected sections and rows. The [documentation guide](docs/documentation-guide.md) locates additional authority and dated evidence when needed.

<a id="architecture-and-compatibility"></a>

## Coding standards and compatibility

- Keep PHP 7.4 syntax compatibility, subject to Dolibarr Core requirements. Follow established Dolibarr conventions. Use English for identifiers, comments, commit messages and PR documentation.
- Reuse Core object APIs, hooks, authenticated bootstrap and translation mechanisms. Preserve language-key parity, CSRF, input validation, output escaping and object/entity access checks. Retain GPL-3.0-or-later and source attribution.
- Use Oracle MySQL 8.4+ or MariaDB 10.11+ with mysqli and applicable InnoDB tables. PostgreSQLGuarded targets PostgreSQL 15+ using the direct native pgsql driver. Technical and real business qualification have separate evidence and acceptance scopes.
- Retain capability-based admission from Dolibarr V21, with V22–V24 as the target range. Known-version checks remain independent of capability detection. Do not add an arbitrary upper bound or exact patch/SHA allowlist. Real V22/V24 evidence is bounded. V23 coverage is synthetic only and V21 is the technical admission floor.
- Preserve actual Core R16 observation of the persisted membership-end behavior and the independent known-version contract checks, including the V24.0.2 behavior boundary. Do not replace Core R16 writes or weaken persisted postconditions.

## Business and security invariants

- Preserve the full supported workflow in CoreGuarded, EnhancedMySQL and MariaDBSnapshot. Book subscriptions through `Adherent::subscription()`. Use `Societe::create_from_member()` for an authorized invoice-dependent linked customer and `Facture::create()`, `addline()` and `validate()` for invoicing. Do not substitute direct SQL for standard Core business writes.
- [Core-Parity Variant B](docs/owner-core-parity-2026-11-22.md) retains standard Core numbering, models, Agenda, Logevents and scoped extension behavior with Massaction safeguards. Do not restore Core or trigger SHA allowlists, a blanket PROV prohibition, or a CoreGuarded finance default-deny.
- [M3.2 Cross-Entity Variant B](docs/m31-cross-entity-owner-decision.md#qualified-deployment-conditions) separately limits qualification to one active business entity with scoped actor rights and consistent member, financial and document scope. Preserve runtime authorization and entity checks. Do not introduce a new runtime veto or claim MultiCompany or cross-entity qualification.
- Keep O1–O7 binding for invoice behavior. Under D-P1-01, `ADHERENT_VAT_FOR_SUBSCRIPTIONS` accepts only empty/unset, `0` or `defaultforfoundationcountry`. Reject unsupported values explicitly without a silent zero-VAT fallback. Preserve contribution-only operation without unrelated invoice dependencies.
- Revalidate eligibility, overlap consent, permissions and business plans from current state. Require invoicing and explicit permission for customer creation. A batch option permits creation where needed. It does not require creation on a row with an authorized existing customer. Preserve the confirmed per-member plan and verify the persisted membership end, financial objects and links.

## Transaction ownership and admission

- Booking owns one controlled outer transaction per member. Invoice shares the same active owned guard and `MsmDatabaseState` bound to the original DoliDB context. The observer never owns outer transaction control.
- Bind original actor, entity, rights, profile revision, confirmation, fingerprint and full confirmed row. Consume confirmation once. Preserve durable consumption, processing and result checkpoints, required readback and one-shot admission for each effect.
- Check transactional tables and engines before BEGIN and again after required locks. Lock member/type and applicable customer/product before fresh business-state reads. Do not establish a pre-lock MySQL business read view. Include applicable standard Agenda tables in both engine checks only when the corresponding business path and auto-event are active.
- Preserve each profile's isolation admission. Do not change session/global isolation to bypass a check.

| Profile | Required observation and entry contract |
| --- | --- |
| CoreGuarded | Bind original native connection/thread, DoliDB ownership, depth and acknowledgement. Preserve the authorized next-transaction `SET TRANSACTION ISOLATION LEVEL REPEATABLE READ` followed immediately by Core BEGIN. Performance Schema event proof is neither required nor inferred. |
| EnhancedMySQL | Preserve sampled Performance Schema transaction-event identity, actual own active event `REPEATABLE READ`, and applicable SAVEPOINT continuity checks. |
| MariaDBSnapshot | Preserve sampled native connection, depth and server state including `@@in_transaction`. These samples cannot establish continuous transaction identity. |
| PostgreSQLGuarded | Bind native pgsql handle, backend, full XID and acknowledged completion. Require the existing subscription-table lock and original file-session checkpoint. |

Roll back only for a qualified failure in a fresh, positively verified eligible owned context. Zero depth or absent persisted records cannot establish rollback acknowledgement. Keep the profiles' observation guarantees and STOP triggers distinct. Never silently downgrade a profile.

## Completion, PDF, mail and STOP

| Condition | Required behavior |
| --- | --- |
| Unknown database completion | Mark UNKNOWN and stop further processing in all profiles. |
| CoreGuarded acknowledged terminal CHAIN/RELEASE | Retain the acknowledged business result. Stop further processing and database-dependent effects. Preserve the SQL-free terminal result boundary. |
| CoreGuarded PDF UNKNOWN | Preserve acknowledged business SUCCESS and stop before SMTP and later members under CPC-01 Variant A. |
| CoreGuarded SMTP UNKNOWN | Continue only when the [ADR-08A isolated standard SMTP contract](docs/adr/ADR-0001-core-first-transaction-profiles.md#adr-08a--isolated-post-commit-smtp-failure-2026-11-25) is satisfied. Unqualified uncertainty stops. |
| EnhancedMySQL or MariaDBSnapshot | Preserve the existing [post-COMMIT contracts](docs/adr/ADR-0001-risk-register.md#profile-specific-observation-and-continuation), including applicable checkpoint and exception handling. |
| PostgreSQLGuarded PDF or mail uncertainty | Preserve acknowledged business outcomes and stop according to the existing PostgreSQLGuarded effect contract. |
| Already-decided STOP | Under CPC-02, keep previous and current results and genuine SKIPPED outcomes. Mark untouched followers NOT_PROCESSED and persist the batch STOP flag even on the last member. |

Generate PDFs and send mail only after suitable acknowledged nonterminal business completion. Verify invoice, recipient and attachment identity. When invoice and mail are selected, send only with the verified invoice PDF.

ADR-08A requires positive, member-specific isolation of the standard SMTP failure, original consumed-session and effect binding, durable persistence and readback of truthful mail UNKNOWN, and a fresh qualified context with independent next-member admission. Use newly observed errors on the same Core SMTP instance through standard CMailFile dispatch. Keep acknowledged business success and verified PDF. Extension uncertainty, contradictory evidence, terminal context, failed checkpoints and uncertain database/PDF completion exclude the exception.

Never automatically retry, replay, rebook, regenerate a PDF, resend, compensate or roll back a foreign transaction after an uncertain outcome. Retain the accepted F36-02 pre-COMMIT filesystem residual risk. [D-ADR-08B-01](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/58#issuecomment-7440878659) authorizes focused read-only feasibility under #58; preserve existing profile-specific continuation/STOP rules until separately authorized implementation. No target release is assigned. Do not claim joint database/filesystem/SMTP atomicity, continuous physical equivalence or system-wide exactly-once.

## CoreGuarded sessions and hosting

Use the supported PHP `files` handler. Bind the original session identity and canonical path. Require a plain absolute path to an existing writable local directory. Preserve actual session reopen, read, write, close and readback for consumed-confirmation, processing and result checkpoints. Keep the standard Core file-logging and runtime prerequisites. Directory listing or readability is not required for the session directory under PR #45. Keep the separate checks for concrete files. Never broaden hosting filesystem permissions or database privileges merely to make a test pass or bypass a profile prerequisite.

## Validation and test selection

Use focused T1/T2 checks for changed code and risk-based T3/T4 for material boundaries. Run PHP lint for changed PHP, language parity for translation changes, and `git diff --check`. Use the [runner map](docs/test-strategy.md#select-a-runner) to select existing checks and avoid redundant runs of included suites. Verify applicable CI by actual checkout SHA or integration tree. Keep synthetic and real results distinct and label required unexecuted checks with the reason.

## Real environments and privacy

Real business writes, migrations, destructive tests, external SMTP and environment changes require explicit authorization. For an authorized real case, bind source, profile and actor, use protected target-user preflight, fresh approved fixtures, checked backups, independent readbacks and coordinated B/C windows as applicable. On UNKNOWN or STOP, preserve evidence and independently reconcile before any separately authorized recovery. Keep credentials, cookies, tokens, raw logs, private paths and operator or member identities out of public records.

## Git, releases and reporting

Work on a focused branch against `main`. Commit, push, open or update a PR, merge, tag and publish only within authorization. Never force-push or bypass protections. Development merge requires Owner authorization. Follow the [risk-based release procedure](CONTRIBUTING.md#release-procedure). Standard and Extended Release use the same exact-source CI, deterministic package and verified Draft Release gates after authorized versioning PR integration. Record applicable Extended Release risk acceptance. The Owner manually publishes the verified draft. Production deployment requires separate authorization.

Use the issue and PR for routine traceability. Update documentation and affected requirement rows when their substance or evidence changes. Report the behavior and files changed, tested source, checks and outcomes, unexecuted checks and remaining risks. [Earlier agent guidance](https://github.com/iLLixM/dolibarr-member-subscription-massaction/blob/0.1.0/AGENTS.md) remains available at the release tag.
