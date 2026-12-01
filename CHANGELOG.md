# Changelog

## Unreleased

## 0.1.1-beta1

Pre-release for testing and evaluation of the upcoming 0.1.1 release, including the first complete automated release cycle. Not the current stable release or a production deployment recommendation.

### User-visible changes

- Added French interface support and strict validation of the German, English and French language catalogs.
- Added an advisory read-only transaction profile compatibility check in module setup. Runtime admission remains authoritative.
- Added an administrative batch-size setting (1–1000, default 100), bounded by the Dolibarr mass-action limit and the module ceiling.
- Improved preview, confirmation and result navigation, native theme styling, invoice labels and booking progress feedback. Repeated client-side submission is suppressed while processing.
- Restored configured contribution product and service access across supported Dolibarr Core versions.
- Supported the normal no-product setting (-1, as well as unset, empty and zero) for subscription invoices using a free service line.
- Fixed invoice preview and booking for supported products whose local tax rates are returned as decimal zero strings, and improved localized invoice-profile diagnostics.
- Added support for the standard Dolibarr DebugBar database wrapper across all three profiles, subject to the original mysqli connection and matching database context safeguards.

### Maintenance and qualification

- Strengthened synthetic transaction-completion regression coverage and completed bounded release-preparation checks. Existing qualification limitations remain applicable.
- Consolidated development and operational documentation, archived completed experiments and obsolete tools, and updated Git ignore rules.
- Introduced risk-based release procedures and deterministic GitHub Actions draft preparation and publication verification.

See the [product guide](README.md) for supported use and operating limits, and [current qualification boundaries](docs/current-development-baseline.md). Older-Core configured-product end-to-end testing remains waived; French live UI verification and actual release workflow first-use verification remain pending at versioning.

## 0.1.0 — 2026-11-28

- Initial release of bulk member subscription booking with preview, per-member confirmation, overlap handling and individual results.
- Optional customer invoices, conditional linked third-party creation, post-commit PDF generation and confirmation mail with verified invoice attachments.
- MariaDBSnapshot, CoreGuarded and EnhancedMySQL support within their respective compatibility, authorization and transaction boundaries.
- German and English interface, configurable batch limits and reproducible ZIP packaging.

See the [published release](https://github.com/iLLixM/dolibarr-member-subscription-massaction/releases/tag/0.1.0) and [qualification record](docs/release-qualification-v0.1.0.md). The [pre-release changelog](https://github.com/iLLixM/dolibarr-member-subscription-massaction/blob/0.1.0/CHANGELOG.md) preserves the detailed development checkpoints.
