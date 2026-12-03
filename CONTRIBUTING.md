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
| Release | Versioning PR, changelog, applicable qualification and verified Draft Release provenance |

The issue and PR normally provide the development record. Use a separate ADR only for a material decision. Phase dossiers, milestone registers, duplicate evidence summaries and routine status synchronization are unnecessary. Update [existing requirement rows](docs/requirements.csv) when their substance or evidence changes.

Use English for code identifiers, comments and PR text. Follow Dolibarr conventions and reuse its APIs, hooks and translation keys. Preserve PHP compatibility, GPL-3.0-or-later and source attribution. Follow the [technical contracts](docs/adr/ADR-0001-core-first-transaction-profiles.md) and [privacy rules](docs/privacy-sanitization.md). Real business writes, destructive tests, external SMTP and environment changes require explicit authorization.

## Development CI

Use the [development CI strategy](docs/test-strategy.md#development-ci-and-packaging)
to assess automatic and manual qualification.

If the risk assessment requires additional Full or Hosted qualification,
successful completion on the exact candidate source or integration tree
is a prerequisite for development merge acceptance. Record the required
escalation and its evidence in the applicable PR or issue. Any proposed
limitation requires explicit Owner disposition before merge and must
preserve all mandatory technical gates.

Include two reproducible committed-source builds when the change affects
the package contract.

## Release procedure

**Standard Release** is the default. Complete functional qualification in the
relevant issues and PRs. Reuse accepted source- or payload-bound evidence when
the release delta leaves it applicable, and keep its limitations visible.
Installation, financial and A–D campaigns, independent assessments and
standalone dossiers are required only when justified by a concrete risk or
evidence gap.

**Extended Release** applies when material unresolved risk requires more
qualification. Assess the actual delta and existing evidence, particularly
for changes to financial persistence, transactions, authorization, database
compatibility, installation, migrations or release infrastructure. Record
the additional tests, results, limitations and Owner acceptance in an issue
or PR. The procedure and its qualification URL record a human decision.
Both procedures enforce the same technical checks.

1. Complete applicable development qualification. Open a small versioning PR
   that updates the module descriptor, Composer version and changelog. Review
   scope and applicable CI. Use the development CI strategy for
   complementary Full and Hosted CF-03 applicability. Identify
   PR results by the actual tested checkout or integration tree. The Owner
   manually merges the versioning PR.
2. Confirm the integrated commit and successful Standard and PostgreSQL CI for the latest
   run and attempt of the push to `main`, including the complete expected
   matrix in one attempt. If the latest attempt is a partial re-run with
   missing jobs, use **Re-run all jobs**. The gate requires one complete
   attempt for each workflow on the same integrated SHA. PostgreSQL CI requires
   both native PostgreSQL 15 and 17 jobs. Any required additional exact-source Full or Hosted CI can use
   the existing manual workflows. Record its tested source and results.
3. In **Actions → Prepare release → Run workflow**, select `main`. Enter the
   committed version, the full integrated `main` SHA and the procedure. For
   Extended Release, enter the repository's issue or PR URL for the accepted
   qualification. The requested commit, dispatch commit and remote `main`
   must agree. If `main` has moved, reassess the new integrated identity.
4. Leave **Dry-run** enabled for read-only verification. It checks source,
   version, visible remote conflicts, Standard and PostgreSQL CI and two committed-source
   builds. A successful run reports **DRY-RUN — BUILD AND PACKAGE VERIFIED**
   and stores both files as workflow artifacts. It does not test GitHub
   Release writes. To prepare the release, deliberately dispatch with
   **Dry-run** disabled. The writing job rechecks the current source, CI,
   transferred bytes and remote tag and release state, including drafts
   visible with write access. It creates a draft, uploads exactly the module
   ZIP and `SHA256SUMS`, and downloads both assets again to verify their
   bytes. It then saves the verified release, assets and technical provenance
   in a GitHub Actions artifact named for that run attempt.
5. Check the successful preparation run, its **READY TO PUBLISH** result
   and the available preparation record. The workflow requests 30 days of
   retention, subject to GitHub's effective retention policy. Publish and
   verify while the record is available. A missing or expired record
   prevents verification. The artifact supports first-publication verification
   within its retention period.

   The Owner may edit the human-readable release notes outside the
   **Verified release provenance** block. The exact phrase is reserved
   for its single technical marker while the block is required. Preserve
   that block and the
   release ID, tag, target, title, prerelease flag and both verified assets.
   The Owner's deliberate use of **Publish release** is final publication
   authorization. Extended Release risk acceptance precedes publication.
   Publish only after a successful preparation run. GitHub does not enforce successful preparation as a prerequisite for manual publication; the Owner must not publish failed or technically modified drafts.
   For an intended current
   stable release, select **Set as latest release**. Leave that option
   unselected for prereleases.
6. Check the triggered **Verify published release** job. It resolves the
   actual tag, loads the exact release-source tooling and checks the
   published release against the stored record from the successful
   preparation attempt. It verifies CI and technical provenance, downloads
   both assets and reproduces the ZIP. Investigate a failed or missing
   verification. Confirm the intended latest-release status during the
   first authorized stable publication. Publication does not authorize
   production deployment.
7. Optional Owner editorial cleanup: keep the complete original **Verified
   release provenance** block, including its links and JSON, until the
   actual publication verification of this exact release has completed
   successfully and its acceptance is recorded. Do not remove it before
   or during verification, or after a failed or missing verification.
   The Owner may then manually remove the entire block, leaving the
   remaining release notes unchanged. Do not change the release ID,
   title, tag, target/source, prerelease flag, intended latest status or
   either verified asset. This is not an automated workflow action.

   Before editing, retain the source/tree, CI, preparation and publication
   verification run/attempt identities, preparation artifact identity and
   digest, and asset IDs, names, sizes and digests in the release issue.
   Optionally retain the full preparation record in a protected Owner
   archive. After editing, read back the release and tag identities,
   classification, latest status and both asset metadata records; record
   the actual edit and comparison in the issue. Stop and reconcile any
   discrepancy. Metadata equality alone is not a new byte verification.

   The successful publication workflow remains historical evidence of
   the state verified at publication. The current workflow triggers on
   publication, not release-note edits. Removing the block prevents a
   later run of the unchanged source-bound verifier from locating the
   preparation record (Missing or ambiguous release provenance).
   The Owner accepts this limitation; no automatic re-verification of
   the edited release is implied. Record retention remains finite even
   if the block is kept. Any later technical check is a separate task,
   not a claim of indefinite re-verifiability. See [Issue #85](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/85)
   for the accepted procedure and its boundaries.

Tags equal the committed module and Composer version without a leading
`v`, for example `0.1.1` or `0.2.0-beta`. Release titles use a leading
`v`. Prereleases are flagged as such and are never the latest stable release.
Development versions such as `0.1.1-dev` are permitted only in dry-run mode.
An existing matching tag, draft or published release stops preparation.
GitHub's generated source archives are separate from the installable module
ZIP. Immutable releases are optional and compatible with verifying draft
assets before publishing.

If preparation fails, do not publish or blindly rerun it. Inspect the failed
run and reconcile the reported release ID or possible partial creation with
the actual draft, tag and assets on GitHub. Obtain Owner authorization for
any cleanup. Dispatch again only after the conflict is resolved. The
workflow never deletes, overwrites or publishes a release or moves a tag.

The [completed 0.1.0 release record](docs/release-qualification-v0.1.0.md)
retains the decisions and exact qualification scope of the initial release.
