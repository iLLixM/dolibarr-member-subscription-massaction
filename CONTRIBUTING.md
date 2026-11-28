# Contributing

## From issue to PR

1. Define the objective, acceptance criteria and applicable decisions in the issue.
2. Implement the authorized scope on a short-lived branch. Target `main` and keep the PR focused.
3. Run the relevant checks in the [test strategy](docs/test-strategy.md). Record the tested source, results, and any gaps in the PR.
4. Review the final diff and applicable CI. Obtain Owner merge authorization.
5. Update documentation when requirements, behavior, compatibility, operating conditions or technical contracts change. Record release-relevant changes in the [changelog](CHANGELOG.md).

| Change | Normally sufficient |
| --- | --- |
| Bug fix | Issue, focused PR and regression evidence |
| Refactoring | Issue, PR and behavioral-equivalence evidence |
| User-visible enhancement | Acceptance criteria, PR, relevant tests and affected user guidance |
| Test maintenance | Focused test change and regression evidence |
| Packaging maintenance | Artifact delta with applicable inventory, metadata and reproducibility checks |
| Material architecture, finance or security change | One concise decision record, affected contracts and risk-based qualification |
| Release | Release PR, release notes, exact artifact identity, applicable qualification and explicit acceptance |

The issue and PR normally provide the development record. Use a separate ADR only for a material decision. Phase dossiers, milestone registers, duplicate evidence summaries and routine status synchronization are unnecessary. Update [existing requirement rows](docs/requirements.csv) when their substance or evidence changes.

Use English for code identifiers, comments and PR text. Follow Dolibarr conventions and reuse its APIs, hooks and translation keys. Preserve PHP compatibility, GPL-3.0-or-later and source attribution. Follow the [technical contracts](docs/adr/ADR-0001-core-first-transaction-profiles.md) and [privacy rules](docs/privacy-sanitization.md). Real business writes, destructive tests, external SMTP and environment changes require explicit authorization.

## Release procedure

Use a compact release PR and the [reproducible builder](README.md#build-the-installation-zip).

1. Set the release scope and applicable qualification. Prepare the exact committed candidate and deterministic installation ZIP. Record commit, tree, version, inventory and SHA-256.
2. Qualify that candidate. Include applicable exact-ZIP installation and installed-identity checks, module-ID collision checks, configuration and integration qualification, operational readiness and Owner operating-risk acceptance, and release-documentation verification. Reuse valid source-bound evidence where justified and document remaining limitations. Obtain an independent release assessment. Obtain explicit Owner Release GO for the accepted identity **before final release integration**.
3. Perform the Owner-authorized integration. Verify the integrated tree and reproduced ZIP against the accepted identity. Stop publication on unexpected differences. Changed ZIP bytes require renewed exact-artifact assessment and applicable renewed Owner Release GO.
4. Tag the accepted integrated commit and publish the exact accepted ZIP and checksum. Verify the actual download, checksum, tag and source provenance before closing the release.

Version tags equal the committed module descriptor and Composer version **without a leading `v`**, for example `0.1.1`, `0.2.0-dev`, `0.2.0-beta` and `1.0.0`. Release titles may use a `v` prefix. The published `0.1.0` tag retains its spelling. The builder accepts both input spellings.

Development merge, release acceptance, publication and production deployment have separate authorization scopes. Any departure from the release sequence requires a specific Owner decision. PR #54’s merge-before-final-build sequence was a candidate-specific exception. See the [completed initial release record](docs/release-qualification-v0.1.0.md#d-m4-01--distribution-and-release-procedure).
