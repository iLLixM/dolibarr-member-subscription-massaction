# v0.1.0 release qualification and provenance

**Published and verified on 2026-11-28.** M1–M7 and R0-00–09 are complete within the accepted scope and evidence limits. The Owner confirmed the actual download checksum and successful test installation and closed R0-09. Issues [#20](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/20) and [#22](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/22) are completed. [#21](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/21) was closed as not planned after the Core-first architecture superseded it. Production deployment requires separate authorization.

## Final identity and artifact history

| Item | Accepted identity |
| --- | --- |
| Published release | [Initial release v0.1.0](https://github.com/iLLixM/dolibarr-member-subscription-massaction/releases/tag/0.1.0), 2026-11-28 19:35:43 UTC |
| Published tag and integrated source | `0.1.0` → `282b8915aaa1d56766c7e13f69ca6378e15a0bf0` |
| Integrated tree and reviewed PR #54 HEAD | Tree `4ddf5bf1189367de68db1472c897f3db8647d28d`, identical to HEAD `e514d8717f66674c0f6ec413a5d5f88d8b57c848` |
| Sole parent | PR #40 squash `8841d87e5198a2aced42b3caaac69b7c60138a14` |
| Published assets | `module_membersubscriptionmassaction-0.1.0.zip` and `SHA256SUMS` |
| Published package | 288,385 bytes, 32 regular files, SHA-256 `bc4574badc4fb5101486dac3709d14c2b07c4c0999d172dcfbd49647c93284fd` |
| Integrated-source CI | [Standard CI 9/9](https://github.com/iLLixM/dolibarr-member-subscription-massaction/actions/runs/46169738555) on the integrated commit |

| Artifact | Source | ZIP bytes and SHA-256 | Evidence role |
| --- | --- | --- | --- |
| Qualified PR #40 package | `d384b540fd8110be268adf010ec13489646ce61b`, tree `fbae927ac5a3a23e05a4853bb5ff241b6526cade` | 284,408 · `99c770591cff12cb35a83d27bec8403bbe9a90fbd4e5592b74343a825b46a039` | Original qualification basis with documented limitations. |
| Superseded PR #54 package | `c984c68c4b65101f62d771ec2dda8f5079d8bccd` | 288,356 · `13654724669222bbc11db8e261be4fcb227379223a1be35bcdf08253ee2840fa` | Intermediate README and builder candidate. The earlier 288,252-byte candidate on `423e6a2f1aee63f9b6e8f2350aa9ce36a78f938a` is also historical. |
| Final published package | `282b8915aaa1d56766c7e13f69ca6378e15a0bf0` | 288,385 · `bc4574badc4fb5101486dac3709d14c2b07c4c0999d172dcfbd49647c93284fd` | Independently accepted, Owner-approved, published and verified. |

The final independent review verified the exact integrated source, CI, actual ZIP and its 32 source blobs, and reproduced the ZIP twice by independent reconstruction. DNS limited the reviewer's ability to run the builder from the integrated checkout. The original PR #40 ZIP was unavailable to that reviewer, so its comparison of the 31 non-README files used the qualified source payload. The subsequent #56 Stage 1 read-only audit downloaded the published assets and directly compared them with the preserved original PR #40 ZIP. It confirmed the committed README was the only changed package file. Functional evidence remains attributed to the original tested sources and packages. The published ZIP was subject to the final artifact assessment and the Owner's test installation. The earlier functional cases were not repeated.

## Completed release qualification

| Milestone or gate | Final disposition |
| --- | --- |
| M1–M3 development and integrated acceptance | Complete within scope. [M3.1 review basis](m31-integrated-development-qualification.md), [M3.2 operating scope](m31-cross-entity-owner-decision.md), and [M3.4 acceptance](m34-integrated-owner-acceptance.md) retain the original decisions and tested sources. |
| M4 and R0-00–03 baseline, compatibility, metadata and packaging | Complete. The controlled reproducible package was verified. The final integrated identity is above. |
| M5 and R0-04 exact-package integration | Complete within documented scope under the independent assessment and D-M5-03. The final artifact relies on the verified unchanged non-README payload. |
| M5 and R0-05 operational readiness | Complete within the accepted scope under D-M5-04. Backup integrity and reconciliation arrangements were assessed. Full restore qualification was not executed. |
| M5 and R0-06 documentation | Complete. Package documentation and metadata consistency were accepted, including the final PR #54 README and artifact supplement. |
| M6 and R0-07 independent release review | Complete. Original independent review and Owner Release GO applied to the PR #40 identity. The final PR #54 corrective review closed F54-01 and F54-02/P2, and the Owner renewed Release GO for the final artifact. |
| M7 and R0-08 publication | Complete on 2026-11-28. The Owner authorized the candidate-specific merge-before-final-build sequence for PR #54. |
| M7 and R0-09 post-publication verification | Complete and Owner-validated. The published asset, exact tag and source provenance were checked. The Owner downloaded the asset, matched SHA-256 and successfully performed a test installation. |

The final status sections are authoritative for closure, provenance and review limitations. [PR #40](https://github.com/iLLixM/dolibarr-member-subscription-massaction/pull/40) · [PR #54](https://github.com/iLLixM/dolibarr-member-subscription-massaction/pull/54) · [Issue #20](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/20) · [Issue #22](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/22)

### D-M4-01 — Distribution and release procedure

D-M4-01 established the controlled, deterministic installation ZIP from committed source, reviewed source/tree and package identity, inventory, external checksum, exact-artifact qualification, independent assessment and separate Owner Release GO. The [dated preparation record](https://github.com/iLLixM/dolibarr-member-subscription-massaction/blob/0.1.0/docs/release-qualification-v0.1.0.md#d-m4-01--distribution-and-release-procedure) preserves the original process. The [current release procedure](../CONTRIBUTING.md#release-procedure) carries its technical requirements forward. PR #54’s exception applies to the recorded candidate only. The [Owner tag decision](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/56) governs future tag spelling.

### D-M5 decisions and evidence limits

- **D-M5-01.** Defer nonblocking F40-M5-R02/P3 synthetic finance test hardening until after v0.1.0. Follow-up [#55](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/55).
- **D-M5-02.** Bound Hosted D email qualification to the approved mixed finance case with at most two messages to the controlled Owner-verified test recipient.
- **D-M5-03.** Accept positive Hosted D finance and PDF evidence and Owner-confirmed external test-mail receipts with verified attachment identity. The original application result and persisted result reload were not established. The replay was **NOT EXECUTED** for that final case. Independent raw MIME and original persisted transport status remain unproven. The approved combined evidence closes the qualification scope with those limitations. Historical D-F01/D-F01B remain functional FAIL and UNKNOWN/STOP with unconfirmed rollback.
- **D-M5-04.** Accept operating readiness and risk within scope, including B01–B08, backup and reconciliation responsibilities and separate authorization for recovery. This does not authorize production deployment.

CF03-NORMAL A–D retains accepted source-specific scope. CF03-SECURITY-BASELINE remains PARTIAL. Four real cross-entity cases remain BLOCKED / NOT EXECUTED. Destructive real CF03-FAULT remains DEFERRED / NOT EXECUTED. Selected V22/V24 cases provide real evidence, V23 has synthetic coverage and V21 is the technical admission floor. Historical 31-job CI and live campaigns retain their own source/profile attribution. [Full decisions and evidence dispositions](https://github.com/iLLixM/dolibarr-member-subscription-massaction/pull/40)

### R0-04 Cross-Entity Variant B compliance

[M3.2 Cross-Entity Variant B](m31-cross-entity-owner-decision.md#qualified-deployment-conditions) is distinct from Core-Parity Variant B. PR #52 integrated the independently verified M3.2 documentation, including F52-04 closure. R0-04 verified the seven criteria within the accepted Single-Business-Entity scope:

1. One active business entity with a valid positive ID and effective Core/module configuration.
2. No intended MultiCompany or inter-entity business sharing, including through configured extensions. Non-business global definitions are allowed.
3. Scoped actors and effective rights. Global administrator entity 0 supplies no substitute for scoped rights.
4. Consistent membership type, member, customer and invoice relationships in the financial entity.
5. Matching document roots and verified PDF/attachment identity in that entity.
6. Representative positive and negative authorization cases with bounded sanitized evidence and no unauthorized effects.
7. Exact source, tree, ZIP, environment, profile and evidence attribution.

The four real cross-entity cases remain BLOCKED / NOT EXECUTED. These criteria do not add a runtime veto or establish multi-tenant isolation. [Final R0-04 disposition](https://github.com/iLLixM/dolibarr-member-subscription-massaction/pull/40)

### Operational constraints inherited by release

Use the [environment matrix](dolienv-environments.md), [operator safeguards](cf03-operator-runbook.md) and profile-specific [risk register](adr/ADR-0001-risk-register.md#profile-specific-observation-and-continuation). Keep identified operators, scoped permissions, controlled backups and independent reconciliation of database, Documents and relevant transport evidence. A STOP or UNKNOWN requires preservation and read-only reconciliation. Recovery belongs to authorized administrators in a separate window. No automatic retry, rebooking, resend, compensation or foreign rollback is authorized. Full restore was not exercised. Materially different deployments require their own assessment.

## Requirements matrix release-closure interpretation

The [requirements CSV](requirements.csv) is the sole requirement-to-evidence matrix. Its 64 `PENDING R0-04` clauses and seven `OTHER APPLICABLE GATE` clauses describe the dated [M3.1 checkpoint](m31-integrated-development-qualification.md). The applicable release gates later completed within the scope above. This transition leaves each row’s original sources, test status, limits and residual risks intact and supplies no blanket requirement-level PASS.

| Requirement | Retained alternate gate |
| --- | --- |
| C02-10 | Applicable compatibility and configuration review |
| C04-07 | CF03-RISK / R0-05, destructive FAULT deferred |
| C04-08 | CF03-RISK / R0-05 |
| C05-09 | CF03-RISK / R0-05 and applicable normal PDF qualification under R0-04 |
| C07-03, C07-07, C07-08 | R0-07 review of applicable UI evidence |

Post-release follow-ups are separate issues [#55](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/55), [#56](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/56), [#57](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/57) and [#58](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/58). Their status lives in the issues.
