# Member Subscription Massaction for Dolibarr

Manage and book membership contributions for multiple members in a single workflow directly from the Dolibarr Members list.

The module reduces repetitive manual work by combining subscription preview, confirmation, booking, optional invoicing, PDF generation, and email communication. It integrates with Dolibarr's standard business processes without modifying the Dolibarr Core.

The interface is available in German, English and French. All four transaction profiles support the same business workflow when their runtime requirements are met.

Visit [GitHub Releases](https://github.com/iLLixM/dolibarr-member-subscription-massaction/releases) for verified installation packages. Prefer the latest stable release for normal use; pre-releases are intended for testing and evaluation. You can also build an installation ZIP directly from source.

## Main features

- Bulk processing of selected members directly from the Dolibarr Members list.
- Automatic determination of individual subscription amounts and suggested subscription periods, with optional per-member amount editing in the preview and read-only confirmation.
- Individual adjustment of subscription start and end dates, application of a common start date to all selected members, and recalculation of suggested end dates.
- Optional alignment of subscription end dates with the configured calendar rules.
- Detection of overlapping subscription periods, with individual approval of overlaps before booking. Unconfirmed overlaps are skipped.
- Optional automatic creation and validation of customer invoices. The invoice line carries the membership period as service period (start and end date).
- Reuse of existing linked third parties and optional creation and linking of missing third parties when required for invoicing and permitted by the operator's permissions.
- Automatic generation and verification of invoice PDFs after confirmed booking.
- Optional subscription confirmation emails, with or without invoicing. When both options are selected, the email requires a verified invoice PDF attachment.
- Customisable subscription descriptions using dynamic placeholders: `{Member type}`, `{Start date}` and `{End date}`.
- Detailed per-member processing results, including separate booking, invoice, PDF, email and attachment outcomes, with links to saved contributions and invoices subject to access permissions.
- Administratively configurable maximum number of members per batch, taking into account the existing Dolibarr mass-action limit.

## Integration with the existing Dolibarr configuration

The module takes into account Dolibarr's existing membership management settings and relevant system variables.

These include, for example:

- Subscription amounts and durations according to the configured member types, including applicable fallback to previous subscription amounts.
- Settings used to determine suggested subscription start dates, taking into account previous membership periods and member validation dates.
- Options to align subscription periods with the end of the month or year. The configured calendar rule can be explicitly applied to the proposed periods in the preview.
- The product or service configured for membership subscriptions.
- Supported VAT settings for membership subscriptions.
- Relevant third-party and invoice settings, including payment terms, payment methods, bank account settings, invoice numbering and PDF models.
- Configured membership email templates, member-type-specific email content, sender settings and mail transport configuration.

Dolibarr's normal membership end-date rules remain applicable, including retaining a later existing end date when appropriate. Configured membership-related Agenda events are also recorded.

Invoice creation, PDF generation and email communication use standard Dolibarr functionality and the relevant system settings, subject to the module's supported configuration, permission and transaction requirements.

The aim is to extend the existing membership management functionality with convenient bulk processing, rather than introducing a separate management process or modifying the Dolibarr Core.

## Compatibility

| Component | Requirements and coverage |
| --- | --- |
| Dolibarr | Target versions: 22, 23 and 24. Real integration has been verified in selected Dolibarr 22 and 24 environments. Dolibarr 23 is covered by synthetic tests. |
| Minimum Dolibarr version | 21 — technical admission only, not qualified compatibility. |
| PHP | 7.4 or later, subject to the requirements of the installed Dolibarr version. |
| Oracle MySQL | 8.4 or later, using native `mysqli` and InnoDB for affected tables. |
| MariaDB | 10.11 or later, using native `mysqli` and InnoDB for affected tables. |
| PostgreSQL | 15 or later, using native `pgsql` and suitable regular permanent tables. Native technical verification covers PostgreSQL 15 and 17. Real PostgreSQL business qualification was performed on PostgreSQL 17.12 with Dolibarr 24.0.3 and PHP 8.2.35. Other PostgreSQL major versions have not been separately qualified. |

Choose the transaction profile that matches your database system and hosting capabilities.

Compatibility is subject to the operating requirements of the selected transaction profile. Qualification of individual reference environments does not imply verification of every possible database, Dolibarr and PHP combination.

| Profile | Database | Requirements |
| --- | --- | --- |
| `CoreGuarded` | Oracle MySQL | Suitable for environments without Performance Schema access, including restricted hosting. Requires supported PHP file sessions in a writable local directory, standard Dolibarr file-only logging, and the ability to set the next transaction to `REPEATABLE READ`. |
| `EnhancedMySQL` | Oracle MySQL | Requires enabled Performance Schema transaction instrumentation, corresponding read permissions and REPEATABLE READ transaction isolation. |
| `MariaDBSnapshot` | MariaDB | Uses sampled connection and transaction state to provide transaction safeguards. |
| `PostgreSQLGuarded` | PostgreSQL | Direct native connection, required XID functions and table access, `fsync=on`, `synchronous_commit` set to `local`, `on`, `remote_write` or `remote_apply`, supported local PHP file sessions and standard Dolibarr file-only logging. Use regular permanent tables. PostgreSQL connection pooling, database wrappers and shared-hosting configurations are outside the qualified scope. |

PostgreSQLGuarded checks local WAL durability before transaction admission and again before COMMIT. It leaves the database settings in place. Replica guarantees depend on PostgreSQL configuration. Required relations must not be partitioned, inherited or subject to row-level security. Ordinary application privileges suffice in the qualified configuration when all required function and business data permissions are present; no additional administrative or monitoring role is required.

Compatibility and qualification details for individual releases, including the accepted limitations of the PostgreSQL rollback evidence, are available in the [qualification records](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/105).

This module supports the standard Dolibarr DebugBar database wrapper with the three mysqli profiles when it uses the original driver and the site's database and table prefix. This configuration has synthetic coverage. If Massaction rejects the DebugBar connection, disable DebugBar before opening the workflow again. Restrict DebugBar access to trusted operators. Its captures may contain sensitive SQL, request or session data, and full tracing can increase memory use and processing time. Some Massaction SQL bypasses the collector, so its output is incomplete.

## Transaction safety

Each member's financial operations run in a separate guarded database transaction. Each profile checks the database state using the capabilities of its platform. Uncertain database completion stops further bookings.

PDF generation and email are separate effects after booking. A confirmed booking remains saved if either outcome is uncertain. A database rollback may leave filesystem changes, including moves of provisional invoice directories. A successful standard send call alone cannot confirm transport acceptance or delivery. If invoice PDF verification blocks standard sending after a mail hook ran, check the hook’s own evidence.

CoreGuarded stops after terminal database completion or an uncertain PDF outcome. Continuation after an uncertain email outcome is only permitted for a positively isolated SMTP failure when all required safeguards remain satisfied. PostgreSQLGuarded stops after an uncertain PDF or mail outcome. Before starting a new run, reconcile uncertain results against the saved records, documents and mail evidence.

For technical details, see the [transaction architecture](https://github.com/iLLixM/dolibarr-member-subscription-massaction/blob/main/docs/adr/ADR-0001-core-first-transaction-profiles.md).

## Install and configure

1. Verify the installation ZIP against its `SHA256SUMS`. Check the Core and custom module descriptors for a collision with module ID `230900`, reserved for Member Subscription Massaction.
2. Install a release ZIP with a numeric version (`module_membersubscriptionmassaction-X.Y.Z.zip`) via **Setup → Modules/Applications → Deploy/install external module**. For a verified ZIP with a development or prerelease suffix that the installer rejects, extract the archive manually and place its complete `membersubscriptionmassaction/` directory in the configured custom modules directory. Keep the original ZIP filename and checksum together.
3. Enable **Members** and **Member Subscription Massaction**. In module setup, use **Check profile prerequisites** for a read-only suggestion, then select and save the profile separately. The check samples database and hosting prerequisites. Booking still performs the runtime checks for the chosen options.
4. Use internal Dolibarr accounts with permission to read members and create subscriptions. Grant the applicable third-party and invoice permissions for invoicing, including creation, validation, and sending where required by the selected options and Dolibarr’s permission settings.
5. For invoicing, enable **Third Parties** and **Customer Invoices**, configure invoice numbering and a PDF model, and ensure Dolibarr can write to its document storage. For email, configure Dolibarr’s mail transport and a valid sender, and verify the intended recipients.

When an invoice PDF directory is initially absent, the module may need to list the canonical invoice document root to verify the directory's absence before generation. If that validation fails, the module refuses PDF generation, preserves confirmed booking results and blocks invoice email without a verified attachment. Use only the document-storage permissions needed by the Dolibarr process.

Under **Batch processing** in module setup, administrators can set a maximum of 1–1000 members per batch. An empty field saves the default of 100. The effective limit is the lowest of the module setting, the Dolibarr mass-action limit and 1000. The setup shows the effective value. Configuration changes apply to subsequent requests through Dolibarr's normal configuration loading. Deployment-level environment overrides retain their Core-defined precedence. A booking request already running keeps the settings it loaded.

Under **Mass actions**, **Replace standard mass action** is off by default. When enabled for the current entity, it removes the standard subscription mass action for users who can use the module action and refuses old or direct requests for the standard action. Users without module access retain the standard action according to their Dolibarr permissions. Individual subscription creation remains available.

## Update or restore the module files

1. Finish active bookings and reconcile uncertain results before replacing any files. Pause new module activity. Back up the module directory, record the effective entity settings, and take verified backups of the relevant database and Documents storage.
2. Stage the verified ZIP outside the active module path. Replace the whole module directory in one maintenance window. Keep the previous directory outside all module search paths. Clear stale PHP opcode caches or refresh the serving workers as appropriate for the installation.
3. In a fresh request, verify the module identity and activation, profile, batch limit and optional mass-action replacement. The change from ID `584620` to `230900` uses the same module directory, activation constant and configuration keys. A coherent replacement is sufficient according to the Core lifecycle contract. If the module is inactive, use native activation and recheck the settings. Create fresh previews after updating.
4. If the update cannot be verified, keep activity paused. Restore the complete verified previous module directory, refresh the serving code and check activation, settings, permissions and representative records. This is a rollback of the module code. Completed contributions, invoices, PDFs and mail effects remain subject to normal business reconciliation.

## Book subscriptions

1. Open **Members**, select eligible members, and choose **Bulk process subscriptions**.
2. In the preview, check dates, amounts, and invoice, customer-creation, and email options. Use **Edit amounts** to set an individual contribution. Confirm each intended overlap. Unchecked overlaps are skipped.
3. Review the read-only confirmation, submit it once and check the per-member results.

Automatic amounts are used initially. Select **Edit amounts** beside **Refresh preview** above the table. The full preview stays visible while you edit the amount column. For each eligible member, select **Custom amount**, enter the amount and choose **Apply amounts**. Select **Default** and apply to restore that member’s current automatic amount. **Cancel** discards your pending edits. The total reflects the applied amounts. Review it before confirming.

Custom amounts allow up to six digits before and after the decimal separator. Dolibarr’s configured unit, total and display precision may further limit decimal places. Use a comma in German or French and a dot in English. Enter digits and, where needed, a decimal separator followed by digits. Explicit zero and amounts equal to the default are valid custom amounts. With invoicing selected, the amount must also fit the configured total rounding rule. Mixed totals combine the amounts before rounding for display. The displayed total uses Dolibarr’s configured decimal places, separators and grouping.

Overrides apply to the current run. If a member type has no configured fee, a booked custom amount may become the next automatic amount through Dolibarr’s existing last-subscription fallback.

The results show links to the confirmed contribution and any invoice you can open. Review visible warnings even when a contribution was saved. Use **Show details** to expand the technical results for the whole batch.

**Successful** means the contribution was saved with confirmed completion. **Skipped** includes the reason, such as an unchecked overlap. **Failed** indicates a definite failure, and **Unknown** indicates an outcome that could not be confirmed. A stopped batch preserves the results already reached. **Not processed** identifies members it never reached.

### Result retention and capacity

Selections expire after 15 minutes. A preview has an original 60-minute deadline that also limits its confirmation. Once consumed, results remain available only in the original authorized session, for 60 minutes from successfully saved consumption, progress or completion. Older consumed runs without a result deadline use their original deadline.

The session holds up to five runs. Active processing and retained completed results occupy protected slots. Interrupted runs can keep a slot even after their results become unavailable. Review existing results and reconcile uncertain runs before starting another batch. Session loss prevents automatic recovery. An unavailable or expired result gives no evidence that nothing was booked. Check existing contributions, invoices and applicable document and mail evidence. There is no automatic replay, rebooking or resend.

## Operating limits

Use this version with a single active Dolibarr business entity and consistent member, customer, invoice, and document access. MultiCompany and cross-entity business sharing are outside the qualified scope. The module creates neither standalone third parties nor payments or bank entries.

For an **Unknown** result or unexpected stop, check saved contributions, membership dates, invoices, documents, and mail evidence before taking further action. The module performs no automatic retries, resends, or compensation.

## Build the installation ZIP

You need **Git** and **Python 3**. Clone the repository and run the builder from the checkout.

```bash
git clone https://github.com/iLLixM/dolibarr-member-subscription-massaction.git
cd dolibarr-member-subscription-massaction
python3 tools/build-release.py
```

The builder uses committed files at `HEAD`. For a release, download the published ZIP, check out its local release tag before building, or pass that tag to the builder with `python3 tools/build-release.py TAG`. The builder checks explicitly selected versioned tags against the module metadata, including pre-release versions such as `0.1.1-beta1` and development versions such as `0.1.1-dev`. Builds from development commits may contain unreleased changes.

The default output is `build-output/<module-version>/<full-source-commit-sha>/` under the repository root. Git ignores this directory. The builder creates the directory when needed and replaces the versioned module ZIP and `SHA256SUMS` on subsequent builds in the same directory. The JSON report on standard output includes the exact source and output path. From that directory, run `sha256sum -c SHA256SUMS` before installing the ZIP.

Use `--output-dir ../msm-build` for a custom output directory. Its parent must exist. Other files in the output directory stay in place. You can also pass an exact local commit as the source. The builder leaves the checkout unchanged and reads only local Git data.

Install the generated module ZIP using the steps above. GitHub's automatically generated **Source code** archives are repository snapshots and cannot be installed as Dolibarr modules.

## License and documentation

Licensed under GPL-3.0-or-later. See [COPYING](COPYING), the [documentation guide](https://github.com/iLLixM/dolibarr-member-subscription-massaction/blob/main/docs/documentation-guide.md) or [Contributing](https://github.com/iLLixM/dolibarr-member-subscription-massaction/blob/main/CONTRIBUTING.md).
