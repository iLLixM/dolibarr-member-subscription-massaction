# Issue #75 — Bounded release-preparation qualification

## Test identity and admission

| Item | Observed scope |
| --- | --- |
| Date and environment | 2026-11-30, local A, one active entity, MariaDBSnapshot |
| Runtime | Dolibarr 24.0.3, PHP 8.2.35 in protected CLI and Web/FPM, MariaDB 10.11.19 |
| Real-tested commit | `a2d655e997b9f03be4c260fd88f7063569d5dd34` |
| Real-tested tree | `01f68e9e9124f9aafa9e82a5c73338f792bdd241` |
| Development package | Version 0.1.1-dev, 34 files, 361726 bytes, SHA-256 `c34ff72f7eecb275f07a612efec87c5207c988f2fe61c45b939cc02d1062107d` |
| Admission | Fixed target-user preflight and bound CLI/Web database identity, isolated administrator and scoped booking operator, private evidence storage and independent SELECT reader |
| Backup | Fresh A database and Documents archives. SHA-256 manifest, gzip integrity and tar traversal independently verified. No restore exercise. |

Two committed-source development ZIP builds were identical. The complete
installed inventory matched the package before and after the cases. The
protected FPM check found no relevant Core environment override. Temporary
settings were also checked against effective authenticated page displays or a
fresh loaded Core connection as applicable.

## D71-03 — Administrative batch configuration

**COMPLETED.** The initial authenticated setup and separate database connection
agreed on an existing active-entity row with value 100, effective limit 100 and
Core limit 1000. The original row and its metadata were captured privately.
Two ordinary CSRF-protected SAVE requests set 73 and submitted an empty field.
Both saves were acknowledged. Independent DB reads and fresh HTTP requests
confirmed stored and effective 73, then canonical stored and effective 100.

The original row and metadata were verified after scoped closeout. Fresh
setup again showed 100 and the original effective limit. The profile revision,
Core setting, unrelated constant rows and 24 business tables were unchanged.
An initial browser login stopped before any SAVE. The original baseline was
reused after correcting the fixture and confirming authentication.

This case qualifies ordinary administrative persistence in A. D71-01's
Oracle MySQL observation limitation remains in force.

## D69-04 — Stored and effective no-product sentinel

**COMPLETED.** After administrative closeout, a fresh eligible synthetic member
and existing linked synthetic customer were bound to one scoped operator.
Stored and freshly loaded `ADHERENT_PRODUCT_ID_FOR_SUBSCRIPTIONS` were exactly
`-1`. The authenticated preview/confirmation showed one eligible member, an
invoice without a configured product, and no customer autocreation or email.
An initial browser interruption occurred before any module POST. Protected
HTTP reconciliation showed zero module POSTs and the independent 24-table
comparison showed no change before the first booking submission.

| Check | Independent observation |
| --- | --- |
| Business acknowledgement | One booking POST and one confirmed contribution for 2093-01-01 through 2093-12-31, EUR 120.00, with the expected persisted membership end |
| Invoice | One validated unpaid invoice for the existing customer, EUR 120.00 with zero VAT, and one free service line of quantity 1 with the expected description and no product link |
| Relation and scope | Confirmed contribution-to-invoice link and active entity |
| Document | Verified physical PDF, 8,554 bytes. Authenticated download matched its SHA-256 and size. |
| Core effects | One changed member row, two Agenda events and two resources, and one document metadata row |
| Excluded effects | Zero new customers, contacts, payments, bank entries or local captured messages. Existing rows were preserved apart from the bound member. |

Exact restoration of the original product configuration and unrelated
settings was independently checked using a separate loaded Core process.
The synthetic contribution, invoice and PDF remain available as evidence.

## Operational closeout and limits

The ten fixed temporary registrations and the private FPM probe were removed.
The tested package remains installed in A. Its previous module package and
fresh archives are retained in protected recovery storage. Detailed readbacks
remain private. This record includes no private identifiers or raw evidence.

The two cases cover A only. The sentinel case covers one ordinary zero-VAT
invoice with a free service line. B/C/D, other tax/product configurations,
replay, fault paths, mail delivery and final release package qualification
retain their existing source-bound scope. The development ZIP does not supply
final exact-release-package acceptance or Owner Release GO.
