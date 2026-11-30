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

Two committed-source development ZIP builds were identical. The protected
case logs support ten exact path-and-hash gates against the complete 34-file
reference manifest, including phases before and after both cases. The A web
runtime and database identity were guarded by the protected FPM check before
case registration. Its standalone response was not archived. Temporary
settings were checked against effective authenticated page displays or a
fresh loaded Core connection as applicable.

The four independent SQL acceptance snapshots carry `4ce2dc5082a0e2b138a3931d844c07b6e56df031`
in `module_source.head`. The fixed reader frontend appends the clean HEAD of
its local witness worktree after the A SELECT dispatch. This field identifies
the witness checkout. The A module uses the separately bound 34-file package
at `a2d655e997b9f03be4c260fd88f7063569d5dd34`. The original snapshots are
unchanged.

## D71-03 — Administrative batch configuration

**COMPLETED.** The initial authenticated setup and separate database connection
agreed on an existing active-entity row with value 100, effective limit 100 and
Core limit 1000. The original row and its metadata were captured privately.
Two ordinary CSRF-protected SAVE requests set 73 and submitted an empty field.
Both saves were acknowledged. Independent DB reads and fresh HTTP requests
confirmed stored and effective 73, then canonical stored and effective 100.

The original row and metadata were captured. The retained historical closeout
record came from a separate Core process whose exact row, inherited value and
other-row digest checks had to pass. Fresh setup again showed 100. The runner
checked the unchanged profile revision, Core setting and other constant rows.
The browser compared all 24 business table maps in memory. The immediate
administrative after-snapshot and standalone final configuration projection
were not archived. The later invoice baseline includes fixture creation.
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

The protected original product snapshot shows no active-entity row. A separate
loaded Core process required exact restoration of the original row absence,
loaded configuration and other-row digest before it emitted the retained
historical closeout result. The final raw configuration projection was not
archived. The synthetic contribution, invoice and PDF remain available.

## Operational closeout and limits

The private supplement for PR #76 contains the protected historical baselines
and stage logs, the full reference file manifest, timestamped sanitized Apache
events, and the backup manifest and integrity comparison. The Apache sequence
corroborates two setup saves, the interrupted preview, the subsequent
confirmation and booking sequence, and the document request. It records
methods and statuses and does not include HTTP bodies, browser ACK text or
the downloaded PDF. The original capture comparison recorded a zero delta
with mail disabled for the case. Individual historical capture inventories
and a transport trace were not retained.

Current read-only observations separately confirm exact equality with the
original batch row and original product row absence, unchanged profile revision
and both applicable other-row fingerprints. They also confirm the retained
free service line and the physical PDF's recorded size and hash. All 34
installed hashes match in A. No scoped temporary registration, FPM probe or
campaign artifact under the inspected webroot is present. These current checks
do not establish the exact historical removal time or an exhaustive HTTP
exposure result. The tested package, recovery copy, archives and private
evidence remain protected.

The two cases cover A only. The sentinel case covers one ordinary zero-VAT
invoice with a free service line. B/C/D, other tax/product configurations,
replay, fault paths, mail delivery and final release package qualification
retain their existing source-bound scope. The development ZIP does not supply
final exact-release-package acceptance or Owner Release GO.
