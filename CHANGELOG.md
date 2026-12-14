# Changelog

## 0.2.2

### Changes

- Adopt Dolibarr-reserved module ID `230900` in place of `584620`. The module directory, activation and configuration keys remain unchanged. Check for module ID collisions before installation or update. ([#129](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/129))
- Improve mail, attachment, invoice check and run capacity messages in German, English and French. ([#129](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/129))
- Clarify verified ZIP installation, coherent module replacement, configuration checks, fresh preview requirements, recovery and result reconciliation. Follow the [update and restore procedure](README.md#update-or-restore-the-module-files) when replacing or restoring module files. ([#129](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/129))

### Fixes

- Require valid file size, modification time and SHA-256 evidence before marking invoice PDFs as verified or accepting them as mail attachments. ([#122](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/122))
- Keep accepted booking results readable in the original authorized session for one hour after successfully saved consumption, progress or completion, even if the original preview has expired. ([#125](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/125))
- Distinguish recognizable technical failures during invoice checks from ordinary business refusals, such as a missing product, an unsupported payment term or changed booking details. ([#126](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/126))

### Development

- Align package validation and derived release metadata with the reserved module ID. ([#129](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/129))
- Pin development CI actions to reviewed upstream commits. ([#129](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/129))
- Separate shared test fixtures and strengthen regression coverage for expiring confirmations, retained booking results, progress persistence and amount formatting on older supported runtimes. ([#131](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/131))
- Document shared booking state, result and evidence contracts and consolidate interrupted, skipped and unprocessed result-row construction without changing booking behavior. ([#133](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/133))
- Consolidate the current development baseline, release navigation and historical qualification documentation while preserving source-specific evidence and accepted qualification limits. ([#135](https://github.com/iLLixM/dolibarr-member-subscription-massaction/pull/135))

## 0.2.1

### Changes

- Distinguish the extension's bulk subscription action in German, English and French. Administrators can optionally replace the standard subscription mass action for users with access to the extension ([#117](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/117)).

- Newly generated contribution invoice lines now carry the full confirmed membership period as their native service period (start and end date), including ordinary services. The confirmed end is the last covered calendar date. This also resolves the missing-end-date warning for services with Dolibarr's mandatory-period option ([#109](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/109)).

### Fixes

- Use the native Dolibarr payment pictogram for the bulk subscription action and display the German, English and French labels correctly in Select2 and native select controls ([#119](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/119)).

- Use native filesystem separators and require the exact canonical invoice directory and PDF path during verification. Reject redirected invoice directories before PDF generation, including Windows junctions ([#110](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/110)).

## 0.2.0

Database compatibility and transaction safety update to 0.1.3.

### New features

- Added PostgreSQL support through PostgreSQLGuarded, including native prerequisite checks and administrative profile configuration.
- Enabled the complete membership subscription workflow on supported PostgreSQL configurations, including optional linked third-party creation, validated invoices, PDF generation and confirmation emails with verified invoice attachments.

### Transaction safety and reliability

- Added native PostgreSQL transaction identity, ownership and completion safeguards, subscription-relation locking and fresh booking-time validation.
- Hardened guarded finance admission, result handling and post-commit effect admission after database-context loss. Confirmed business results remain visible when subsequent effects fail or are uncertain.
- Added native PostgreSQL 15 and 17 CI while retaining existing MySQL and MariaDB regression coverage.

### Compatibility and operating limits

PostgreSQL 15 or later is supported subject to the documented PostgreSQLGuarded prerequisites. Native technical verification covers PostgreSQL 15 and 17; real business qualification covers PostgreSQL 17.12 with Dolibarr 24.0.3 and PHP 8.2.35 within the accepted evidence limits. Other PostgreSQL major versions have not been separately qualified.

The existing MySQL and MariaDB profiles and their operating requirements remain unchanged. See the README for compatibility, profile-specific STOP behavior and operating limits. Reconcile uncertain outcomes before further processing; no automatic retries, resends or compensation.

## 0.1.3

Usability and workflow update to 0.1.2.

### Improvements

- Added inline editing of individual contribution amounts in the subscription preview, with per-member reset, precise mixed totals and read-only confirmation.

- Made booking results easier to scan with compact confirmation links, visible warnings and one control for technical details.

## 0.1.2

Maintenance and usability update to 0.1.1.

### Improvements

- Improved localization of payment terms, deposit percentages, product and service labels, and existing subscription periods in Preview and Confirmation using native Dolibarr translations and date formatting.
- Improved handling of oversized member selections by checking the batch limit before individual ID normalization and processing.
- Improved defensive compatibility checks for inherited Dolibarr Core method signatures.
- Expanded the README to explain the module's main features and integration with existing Dolibarr configuration.
- Shortened and improved the localized module titles and descriptions in German, English and French.

### Maintenance

- Corrected completed-transaction isolation diagnostics for EnhancedMySQL without changing transaction admission or control.
- Removed development test aliases from the installed package's Composer metadata. Source checkouts can run the test suites directly.
- Optimized development CI through risk-based regression coverage and committed-source distribution validation while retaining the existing release qualification and reproducible packaging requirements.

### Compatibility and operating limits

The existing supported configurations, transaction profile boundaries and qualification limitations remain applicable.

Consumed confirmations remain non-replayable. Uncertain results must be reconciled before further processing; no automatic retry or resend is performed.

## 0.1.1

Stable update to 0.1.0.

### User-visible changes

- Added French interface support and strict validation of the German, English and French language catalogs.
- Added an advisory read-only transaction profile compatibility check in module setup. Runtime admission remains authoritative.
- Added an administrative batch-size setting (1–1000, default 100), bounded by the Dolibarr mass-action limit and the module ceiling.
- Improved preview, confirmation and result navigation, native theme styling, invoice labels and booking progress feedback. Repeated client-side submission is suppressed while processing.
- Restored configured contribution product and service access across supported Dolibarr Core versions.
- Supported the normal no-product setting (-1, as well as unset, empty and zero) for subscription invoices using a free service line.
- Fixed invoice preview and booking for supported products whose local tax rates are returned as decimal zero strings, and improved localized invoice-profile diagnostics.
- Added support for the standard Dolibarr DebugBar database wrapper across all three profiles, subject to the original mysqli connection and matching database context safeguards.

### Maintenance

- Strengthened synthetic transaction-completion regression coverage.
- Consolidated development and operational documentation, archived completed experiments and obsolete tools, and updated Git ignore rules.
- Introduced risk-based release procedures and deterministic GitHub Actions draft preparation and publication verification.

### Compatibility and operating limits

Older-Core configured-product end-to-end testing remains waived. Existing source-specific financial, transaction, compatibility and security qualification limits remain applicable. French presentation coverage is bounded; independent human native-speaker certification was not performed. Publication does not authorize production deployment.

## 0.1.0 — 2026-11-28

- Initial release of bulk member subscription booking with preview, per-member confirmation, overlap handling and individual results.
- Optional customer invoices, conditional linked third-party creation, post-commit PDF generation and confirmation mail with verified invoice attachments.
- MariaDBSnapshot, CoreGuarded and EnhancedMySQL support within their respective compatibility, authorization and transaction boundaries.
- German and English interface, configurable batch limits and reproducible ZIP packaging.

See the [published release](https://github.com/iLLixM/dolibarr-member-subscription-massaction/releases/tag/0.1.0) and [qualification record](docs/release-qualification-v0.1.0.md). The [pre-release changelog](https://github.com/iLLixM/dolibarr-member-subscription-massaction/blob/0.1.0/CHANGELOG.md) preserves the detailed development checkpoints.
