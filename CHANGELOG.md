# Changelog

## Unreleased

- Archived completed experiments and obsolete tools. Consolidated repository navigation and Git ignore rules.

- Added risk-based release procedures and GitHub Actions verification of draft and published packages.

- Added a French interface and strict validation of all three language catalogs.

- Support the standard Dolibarr DebugBar database wrapper across all three transaction profiles when it agrees with the original mysqli driver and site's database context.

- Restored configured contribution products and services in invoice workflows on older Dolibarr Core versions.

- Fixed invoice preview and booking for products whose local tax rates are returned as decimal zero strings by the database driver.
- Added specific invoice-profile guidance in German and English for rejected previews and confirmations.
- Consolidated developer and operational documentation after the initial release. Future work uses issues and focused PRs, with one release record and source-bound qualification evidence.

## 0.1.0 — 2026-11-28

- Initial release of bulk member subscription booking with preview, per-member confirmation, overlap handling and individual results.
- Optional customer invoices, conditional linked third-party creation, post-commit PDF generation and confirmation mail with verified invoice attachments.
- MariaDBSnapshot, CoreGuarded and EnhancedMySQL support within their respective compatibility, authorization and transaction boundaries.
- German and English interface, configurable batch limits and reproducible ZIP packaging.

See the [published release](https://github.com/iLLixM/dolibarr-member-subscription-massaction/releases/tag/0.1.0) and [qualification record](docs/release-qualification-v0.1.0.md). The [pre-release changelog](https://github.com/iLLixM/dolibarr-member-subscription-massaction/blob/0.1.0/CHANGELOG.md) preserves the detailed development checkpoints.
