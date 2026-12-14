# Reading the existing requirement matrix

The [requirements CSV](requirements.csv) is authoritative for requirement-level traceability. Read its historical release classifications through the [v0.1.0 release-closure interpretation](release-qualification-v0.1.0.md#requirements-matrix-release-closure-interpretation). This guide records tests and evidence at their actual source. Dated pending or open statements below belong to their original checkpoints. The [current baseline](current-development-baseline.md) and completed release record govern current status.

## Issue #133 shared booking contracts

The [shared booking contract reference](shared-booking-contracts.md) maps state and evidence to the producers, consumers and profile boundaries. The request runner's retained-result composition exercises the real controller and original native files session. Strict comparisons cover the complete interrupted rows in the first consumed checkpoint, returned and persisted genuine skips across all four profiles, and returned and persisted STOP followers after terminal or unknown outcomes. Key order, scalar types and absence of effect evidence are part of the comparisons. The earlier retention, replay, post-reopen failure and ADR-08A checks remain in the same suite.

## Issue #126 invoice preflight read failures

C05-06 and C05-11 distinguish native invoice dictionary and product read
failures from missing, inaccessible or unsupported records. The regression
uses actual Core invoice-profile and preview methods with simulated native
read failures. It follows them through Booking and exercises positive reads,
empty results, product denial, negative returns, exceptions and context loss.
The existing Core product access boolean remains a fail-closed permission
result when Core provides no separate technical signal. [D-022-05](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/123#issuecomment-7661621647) accepts [IR128-F01 within this boundary](adr/ADR-0001-risk-register.md#product-access-refusal-residual-risk).

`invoice.php` checks acknowledged rollback and independent continuation on
MariaDBSnapshot and EnhancedMySQL, plus UNKNOWN and STOP on lost context or
unconfirmed rollback. `cf05-finance.php` checks CoreGuarded STOP, with the
prior acknowledged result and its effects preserved. The PostgreSQL
integration runner checks the actual native guard on disposable databases
with simulated dictionary reads. A technical failure with acknowledged
rollback stops the batch. An ordinary changed confirmation can continue
after acknowledged rollback. The failed preflight enters no new business
write, PDF or mail path. These regressions do not inject faults into installed
systems.

## Issue #122 positive PDF and attachment evidence

[D-022-02](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/123#issuecomment-7658856266) accepts [PR #124](https://github.com/iLLixM/dolibarr-member-subscription-massaction/pull/124) for C05-09 and C06-05. The positive descriptor requires the verified file size and modification time with a valid SHA-256. Attachment re-verification rejects incomplete evidence. The focused PHP checks exercise the actual evidence readers with synthetic inputs and files. [Integrated evidence](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/123#issuecomment-7658887375) records exact-source CI. Earlier native Windows path and installed evidence keep their own source, scope and omissions.

## Issue #117 member-list mass action

C01-08 covers the three UTF-8 action labels, the optional entity-scoped setting
and the member-list replacement contract. `run.php` checks the option values,
default OFF and invalid settings, module admission, and GET/POST refusal of
native selection and confirmation. It also checks that unrelated actions and
the module action continue through their existing paths. `traceable-db.php`
exercises the actual setup controller with a scripted SQL peer, including
enable/disable and exact entity readback, denied users, CSRF, invalid fields,
deployment override and readback failure. Existing profile and batch cases
remain covered.

The Core source check used 22.0.5 (`88ad132`), 23.0.4 (`cb82037`) and
24.0.3 (`5c6c7f`). Each member list runs `doActions` before the native
booking and before rendering the native confirmation. The individual
subscription controller is separate. `Form::selectMassAction()` appends
hook output without passing an editable Core option list.

An isolated Chrome 159 fixture using those actual Core renderers and bundled
jQuery/Select2 assets passed 18 display cases across the three versions. It
checked the native select and Select2 results, selection-dependent visibility,
unrelated Core and extension options and the replacement OFF and ineligible
variants. With scripts disabled, the server-rendered option was removed both
with Core AJAX enabled and with it disabled. The fixture did not submit forms
or exercise live booking, shared environments or external mail.

### PR #118 follow-up under D-021-12

The renderer checks on those three Core sources bind the capture from
`addMoreMassActions` to `printFieldPreListTitle`, after the selector and
confirmation area and before the list rows. The regression exercises split
flushes, cleaning, premature caller removal, re-arming, repeated invocation,
foreign buffers and incomplete or oversized output. The filter closes only
its own top frame. With a foreign frame above it, the ordered completion marker
lets the filter release the captured region when that frame flushes. Remaining
output is passed through. Missing or invalid captured output has a localized
failure message. Targeted reflection fixtures verify compatible and incompatible
request and rendering hook signatures.

The request test uses the state after Core normalizes cancellation and
unsubmitted selections. Core's default `GETPOST` takes the GET value before
the POST value for each field. Refusal applies to the actual normalized native
selection and affirmative execution. Subsequent arbitrary third-party
rewriting or replay of output taken from a buffer is outside this contract.
The guard operates at the member-list controller hook.

The reproducible Chrome fixture passed 18 cases on the three pinned renderers
with native select, Select2 and disabled JavaScript, including visibility,
unrelated options and the enabled, disabled and ineligible variants. It
invokes the real completion hook after Core renders the selector.

A separate authenticated witness used disposable Core 24.0.3
(`5c6c7ff6a5112413b1c27221c8d11750afad56f8`), PHP 8.2.36 and MariaDB 10.11.19,
with one synthetic member and mail disabled. A fresh request confirmed
default OFF, enablement and disablement. Five native invocations were refused
with HTTP 403, including direct, stale and mixed requests. Two cancellation
variants, an unsubmitted selection and an unrelated confirmation returned
HTTP 200 without business effects. An independent comparison covered 18
business/mail tables, Documents and the authenticated session after each
request. No module-processing session keys, subscriptions, invoices, PDFs or
mail resulted. The application role could read the business tables, with
writes restricted to fixture administration and authentication tables.

The MySQL wire regression verifies the descriptive notes bypass encrypted
key/value handling. The native PostgreSQL runner exercises canonical
replacement ON/OFF at entity 2, reads the exact rows from a separate backend
and verifies the entity 1 batch/profile settings and idle connection.
This scope excludes general database-encryption and third-party compatibility.

### PR #118 follow-up under D-021-13

The Core member-list sources pinned above clear the action array before calling
`Form::selectMassAction()` for `nomassaction`, `presend`, `predelete` and
`preaffecttag`. They also omit the native option when its permissions fail.
The filter now skips these paths when Core's action array lacks
`createsubscription`. With the native option present, the size limit applies
while finding and filtering the selector. Subsequent confirmation markup
passes through in order. The filter retains its own completion boundary and
leaves foreign output frames in place.

The added `test/unit/run.php` regression reproduces the form loss on FU01
(`dd7c262`) and verifies byte-identical preservation of the opener, CSRF field,
unrelated category selector and following rows on FU02. It exercises replacement
ON and OFF, the Core suppression paths, split flushes, a foreign frame and
re-arming after a selector has already been flushed. Existing cleanup,
ownership and malformed-selector cases still pass.

A targeted synthetic check used the actual Core 24.0.3 selector renderer and
342,160 bytes of category options. FU01 dropped the form, token and category
content with replacement ON, both with and without the native option from
Core. FU02 retained the output, changing only the native option when it was
offered and replacement was enabled. Static Chrome DOM checks confirmed the
controls and remaining rows belonged to the form in the expected order.

The request guard, selection dispatch, setup and business-processing sources
are byte-identical to FU01. Earlier browser, authenticated controller and
native PostgreSQL observations remain bound to their FU01 execution identities.
FU02 adds rendering evidence for IR118-F01/F06 and the presentation portions
of AC-04 and AC-06. The final independent review subsequently passed 17/17
synthetic PHP scenarios and 33/33 completion-marker split positions. The
reported FU02 Chrome execution remains implementation-reported. D-021-14
accepted FU01 and FU02 and resolved IR118-F01–F04 and F06. PR #118 merged at
`8be5638bd215d6f76a9d28b5be55c0e9ef257dfc`, with the same tree as FU02
candidate `884cf736cd39da2b81e9b2c2385fcbb60fe6f1f1` and test merge
`22f4346098a06eb74f90d411ff6c596b874fee20`. [D-021-14](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/112#issuecomment-7637826763)

### Issue #119 native mass-action pictogram

The display fixture uses the actual `img_picto()`, `Form::selectMassAction()`,
Select2 templates and HTML entity decoder from the same three Core pins.
Chrome loads the pinned Font Awesome stylesheet and solid webfont. With
replacement OFF, both subscription actions display the same payment pictogram.
With replacement ON, only the module action remains for eligible users.
The fixture checks the dropdown markup, computed glyph and loaded font, and
the text of the selected value. Native select and JavaScript-disabled cases
retain the plain localized label. The fixture records individual results and
sanitized DOM output. It does not submit forms or run business operations.

The synthetic unit runner checks the new option markup and shared recognition
tag, DE/EN/FR labels and catalog parity, and the existing refusal and output
lifecycle cases, including oversized unrelated confirmation content.
The earlier #118 tests retain their original source identities.

#### PR #120 translation-encoding follow-up under D-021-15

The original browser fixture on `f8d4adb` used a translation double that
returned plain text. Its 18 results cover the pictogram and rendering
mechanics. They do not establish the labels obtained from Core's real
translation API. The reviewed candidate `e376e93` keeps those rendering
changes and adds the Owner's README correction.

The follow-up fixture loads the actual catalogs with each pinned Core
`Translate` implementation. It reproduces literal HTML entities in German
and French native options and Select2 dropdowns on `e376e93`.
The corrected hook requests plain translated text via `transnoentities()`
before applying the existing native option and Select2 escaping.

The browser matrix covers all three locales in native select, Select2
dropdown and selection, and with JavaScript disabled. It also checks
replacement OFF, an ineligible user, the native payment glyph and an
in-memory label with HTML-sensitive punctuation. The same 39-case matrix
failed 27 cases on the reviewed candidate and passed all 39 after the
correction. The unit runner retains
the shared recognition-tag, refusal, buffer lifecycle and large confirmation
checks. These display fixtures use pinned Core code without a live
installation, authentication or business operations.

The final independent review verified all 81 manifest entries and all 78
case records and DOM documents. Browser execution remains
implementation-reported. D-021-16 accepted Issue #119 AC-01–05 and
PR120-FU01-01–05 on corrected candidate
`60a5c63bf38ccffd070b94fdeb51840b4d05344f` and resolved IR120-F01/F02.
The scope excludes arbitrary HTML-containing custom translations.
[D-021-16](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/112#issuecomment-7650337684)

## Integrated 0.2.1 development evidence

The final qualified PR #120 test merge
`04b9995c9040375ae39b6375508945e56aedab72` and integrated development Main
`02ab48fbc28eb28076e7aeb1dc97574422f3b273` share tree
`3df3b8dd97d0f447096be8faf76b8ca3fc763124`. The two evidence layers retain
their actual checkout commits. D-021-18 accepted AP-021-04 and both CI
layers, and froze this development scope for Standard Release without a
beta. The stable versioning candidate and future integrated stable Main
have their own CI gates. [Integration record](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/112#issuecomment-7650367272) · [D-021-18](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/112#issuecomment-7650742900)

| Execution source | Workflow | First attempt |
| --- | --- | --- |
| PR #120 test merge | Standard | [9/9 PASS · 48948992069/1](https://github.com/iLLixM/dolibarr-member-subscription-massaction/actions/runs/48948992069/attempts/1) |
| PR #120 test merge | Full Regression | [12/12 PASS · 48948992126/1](https://github.com/iLLixM/dolibarr-member-subscription-massaction/actions/runs/48948992126/attempts/1) |
| PR #120 test merge | Hosted CF-03 | [1/1 PASS · 48948992119/1](https://github.com/iLLixM/dolibarr-member-subscription-massaction/actions/runs/48948992119/attempts/1) |
| PR #120 test merge | PostgreSQL | [2/2 PASS · 48948992071/1](https://github.com/iLLixM/dolibarr-member-subscription-massaction/actions/runs/48948992071/attempts/1) |
| Integrated development Main | Standard push | [9/9 PASS · 48966036040/1](https://github.com/iLLixM/dolibarr-member-subscription-massaction/actions/runs/48966036040/attempts/1) |
| Integrated development Main | PostgreSQL push | [2/2 PASS · 48966036054/1](https://github.com/iLLixM/dolibarr-member-subscription-massaction/actions/runs/48966036054/attempts/1) |

## Issue #110 native Windows PDF path qualification

[PR #114](https://github.com/iLLixM/dolibarr-member-subscription-massaction/pull/114)
covers C05-09 (PDF generation and verification) and C06-05 (attachment
re-verification). [D-021-08](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/112#issuecomment-7602860036)
accepts the comparative synthetic filesystem witness on Windows 11 Pro build
26300, local NTFS, native PHP 8.3.37 CLI x64 with fileinfo and Dolibarr Core
24.0.3 at `5c6c7ff6a5112413b1c27221c8d11750afad56f8`. All three executions
used the extended FU01 witness.

| Executed module source | Commit | Tree | PASS | FAIL | NOT EXECUTED | Exit |
| --- | --- | --- | ---: | ---: | ---: | ---: |
| Baseline | `432b117c8a71be01ab7d7b5a5b0c85ea8642fc2f` | `32cc3dceb704d655aa13e51b38ead4a9292065c2` | 8 | 8 | 7 | 1 |
| Original candidate | `bf43e26a0737ec9b82d84a91c4237df0ef9abf61` | `e9daaa2bcb63f834be81e36d09e698cdee9027a8` | 10 | 6 | 7 | 1 |
| FU01 candidate | `596ea6e1d56e34265860c11c32ba48a0af94e68f` | `aeda80dbc68f5653ad92be6cbbd85b899513f134` | 16 | 0 | 7 | 0 |

All six FU01 junction cases passed. Four generation refusals had zero generator
calls and preserved the target according to the recorded checks. Two attachment
refusals used complete matching descriptors. The six directory-symbolic-link
cases and one file-symbolic-link case remain NOT EXECUTED and are accepted as
a non-blocking evidence limitation (Q114-05). Q114-01 and Q114-04a/b are
resolved within scope. Q114-02/03 are accepted and non-blocking. The evidence
archive `PR114-FU01-Windows-Evidence.zip` has SHA-256
`b12c76331be441c1ff755ab54a8b8b45c334896255fed380960aa87dc1370bd3`.

The independent review dated 10 December 2026 concluded **GO WITH EXPLICIT
CONDITIONS** on FU01 and test merge `a640883af34d2c71c2a99b360d5a620a6581529c`
with the same tree. [D-021-09 accepts that review](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/112#issuecomment-7603281041).
AC-J01–J03 and AC-J05–J06 are PASS. AC-J04, AC-J07 and AC-J08 are PASS WITH
DOCUMENTED LIMITATIONS. IR114-F01 and F04 are accepted and non-blocking.
IR114-F02 is accepted as a non-blocking residual risk. FU02 addresses
IR114-F03 through documentation and carries forward the accepted FU01 evidence
for byte-identical production code and witness. The actual native execution
remains bound to FU01. D-021-10 accepted IR114-F03 as resolved and merged
PR #114 at `6c1d5903b7e3fb021df83714b10f220468aa95b7`. Issue #110 is closed.
Strict canonical path identity and the
[witness limitations](test-strategy.md#native-windows-pdf-filesystem-witness)
remain applicable. [D-021-10](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/112#issuecomment-7634186786)

**Supplementary installed result.** The reporter confirmed that one synthetic
booking with a linked customer produced a validated invoice and displayed
“Invoice PDF verified” using the
[FU01 reporter package](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/110#issuecomment-7603095360).
The reported configuration was Dolibarr 24.0.4, Windows 11/NTFS, XAMPP,
PHP 8.3.13 and MariaDBSnapshot. Confirmation mail was not selected.
The reporter also reported 16 PASS, zero FAIL and seven unavailable
symbolic-link cases on the FU01 witness under PHP 8.3.13. This self-reported
evidence supplements the accepted comparison and is outside the required
integration gates. [Reporter confirmation](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/110#issuecomment-7616847108).

## F111-01 real-Core service-period qualification

[Issue #109](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/109) / [PR #111](https://github.com/iLLixM/dolibarr-member-subscription-massaction/pull/111) are CLOSED / MERGED. The focused real-Core witness was authorized under D-021-02 and accepted under [D-021-04](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/112#issuecomment-7599110045) following the independent evidence review dated 2026-12-10. Tested merge `98d298ab1cd210498e11236d9e06b385c115e90a`, head `638aa2088074538568beee0705575aea48bb6164`, tree `8d74a582b07dbfe428f271f5f643c3a6727eaaf9`; integrated Main `146322e68bdf8c27e062dafd78bb21685569609b` has the identical tree. Historical PR CI 24/24 PASS, attempt 2; separately integrated Standard 48637761179/1 and PostgreSQL 48637761237/1 PASS, 11/11. See the [integration verification](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/112#issuecomment-7599159421). These are not new runs on the 0.2.1-dev metadata candidate.

| Case | Confirmed and stored native service period | Real Core result |
| --- | --- | --- |
| F111-01-A (mandatory-period service) | 2088-01-01 through 2088-12-31 | Full native period visible on invoice card and original PDF; mandatory-period warning absent. AC-01–08 PASS. |
| F111-01-B (ordinary service) | 2088-02-01 through explicitly selected 2088-10-31 | Full native period visible on invoice card and original PDF; explicit end retained. AC-01–08 PASS. |

**Scope and evidence.** Env A, Dolibarr 24.0.3 (Core `5c6c7ff6a5112413b1c27221c8d11750afad56f8`), MariaDB 10.11.19/native mysqli, MariaDBSnapshot, PHP Web/CLI 8.2.36, Sponge PDF model, en_US, two synthetic members with existing linked customers. Each case created exactly one intended EUR 120.00 contribution and one linked validated invoice (quantity one, VAT zero, unpaid, no observed payment/bank row-count changes). Full native timestamp values in the confirmed subscription, member end and invoice-line start/end were independently reconciled; both original PDFs were independently rendered, visually inspected and rehashed. Native periods appear separately from the date-free description. Original persisted completed results show verified PDFs and mail unselected. The review verified 12/12 handoff manifest entries and 49/49 original-evidence entries. It independently corroborated five critical module/Core file hashes, not every pinned file or a complete opcode trace. Protected originals remain operator-held.

**Disposition and limits.** F111-01 PASS / RESOLVED (16/16); F111-02 RESOLVED; the binding rule is the full confirmed membership period for every new contribution invoice line, inclusive last covered calendar date, regardless of mandatory-period setting. No additional day/exclusive-end conversion; no retrospective invoice modification. Native period presentation is intended. Core's configuration-dependent cloning behavior was reviewed but not executed; no additional witness required for integration. IR111-F01 accepts actual PHP 8.2.36 and the retained shared FPM patch difference. IR111-F02 accepts the absent independent Case A mail-capture comparison; original confirmation, persisted not_selected and zero recorded handoffs support mail-off. Case B's unchanged capture comparison is recorded, not independently recalculated from raw inventories. No external delivery claim. IR111-F03 accepts the bounded cloning implication. IR111-F04 defers helper improvements: admission/checker/extraction interruptions were reconciled without repeating a booking or regenerating the PDF. IR111-F05 accepts evidence granularity (backup verification and restoration recorded, not independently re-verifying protected backup bytes, complete host logs, all historical helper revisions or every B/C observation). The original Env A deployment and product setting were restored; the shared PHP patch differs. D-021-06 resolved IR111-F06 with documented limitations on integration of AP-021-01. No additional real booking or cross-profile campaign required; alternative Core versions, profiles, PDF models, tax/rounding configurations, Windows, cloning and production are not newly qualified.

Synthetic `test/unit/invoice.php` success and negative `period` mode (missing end date) and PostgreSQL scratch-business adapter evidence remain distinct from the real Env A witness. This documentation update does not claim a new execution or change the prior qualification boundaries.

**Booking UI and loading (C07-03, C07-08).** Renderer and isolated Chromium checks cover edit-before-book keyboard order, the styled GET result link, Core `bills` translations and the five Eldy footer controls. Isolated Chromium used Core 22.0.5 and 24.0.3 styles, German and English, light and dark themes and a custom action color. Loader tests cover document readiness, explicit book versus edit or implicit submit, busy suppression and retention of server-disabled state. Browser requests were intercepted. The browser test dispatched a persisted `pageshow` event, and natural BFCache restoration was outside this run. Earlier source-bound evidence remains historical. [Issue #65](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/65)

**C08-02 product selection.** Unset, empty, `0` and Dolibarr’s `-1` use the existing free-line invoice path. The stored setting remains part of the confirmation fingerprint. On pinned Core 24.0.3, the new synthetic production-path case failed in preview on the accepted base and passed with the correction. The suites check retention of positive product IDs and zero/foundation-country VAT, rejection of invalid values before business writes, no product fetch/engine check/lock for free lines, stale confirmations and contribution-only independence. Live sentinel invoicing was outside this qualification. [Issue #68](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/68)

**2026-11-25 local Phase 5 delta:** See the [current A/B/C results and exact source](evidence/cf03/phase5-local-completion-2026-11-25.md). A and C mail/verified PDF attachments each passed 3/3 on `c2dc2cfdadf2c4def6bcd2f2ec20473cea3683b3`; B's earlier 3/3 remains on `ba5c9a3121754fcbd4259bb8906ad1dd17f1ce00`. These are capture-only outcomes, not external delivery or nine cases on a single source. Local CF03-NORMAL A/B/C: **PASS within the accepted case matrix**. At that checkpoint local CF03-SECURITY-BASELINE and local Phase 5 were **PARTIAL**; P5L-A/B/C-S05 real cross-entity qualification **BLOCKED** (no distinct authorized second business entity). The live Web aged-fixture expiry result does not establish natural elapsed-time expiry. Earlier results retain their exact source and scope. Further local tests are limited to outstanding cases and change-induced regression; do not repeat accepted cases without a concrete reason.

**2026-11-25 Hosted D completion:** [Bounded development qualification and live-security evidence](evidence/cf03/phase5-hosted-d-2026-11-25.md). Earlier D contribution/session/replay PASS remains on `0adc259d4739b44f9b1fb3a49574d7e1c318132c`. The new cases on merged PR #46 `c2dc2cfdadf2c4def6bcd2f2ec20473cea3683b3` establish D-F01–F03 finance/third party and D-P01–P03 PDF 3/3 PASS; D-S01–S04 live role/CSRF/stale confirmation/batch-limit PASS; D-S05 natural one-hour expiry in the original authenticated session PASS (zero booking POSTs, 11 unchanged business tables); D-S07 bounded nonterminal completion/result reload PASS; D-AOFF PASS (automatic contribution Agenda event disabled, original setting restored). D-SMTP2: three successful SMTP handoffs and Owner-confirmed external test-mail receipts with matching PDF attachment hashes (one plus two members); original D-M01/M02 isolated no-relay capture remains historically BLOCKED, zero sends in those cases. Independent raw SMTP/MIME capture is not established by SMTP2, and SMTP acceptance alone is not delivery. Historical SMTP UNKNOWN/STOP remains unchanged despite later receipt confirmation. Hosted D CF03-NORMAL: **PASS within the approved development case matrix**. Live CF03-SECURITY-BASELINE: **PARTIAL**; D-S06 real cross-entity **BLOCKED** (no authorized second entity). ADR-08A delta and exact-release-ZIP R0-04 remain separate. Earlier dated evidence retains its actual source and scope. The independent documentation review accepted the reported evidence under modified OD-P5-02; it did not repeat real tests.

## F40-M5-01/P1 CoreGuarded finance checkpoint

The batch option permits third-party creation when needed. The confirmed row determines whether to reuse a linked customer or create one. The finance checkpoint requires batch permission for a row that plans creation. The full confirmed row, fingerprint, actor, profile and one-shot session binding still govern admission.

- `test/unit/coreguarded-session.php` covers all four batch-permission and row-plan combinations on independently consumed confirmations. The valid permission-on and row-plan-off case fails on the preceding checkpoint. Fresh finance attempts also cover changed row or invoice details, foreign bindings and unavailable or already used capabilities.
- `test/unit/cf05-finance.php` covers existing customers with the option off and on, permitted creation and both mixed-batch orders through production preview, confirmation consumption, booking, invoice and checkpoint logic with synthetic Core adapters. Each mixed case verifies two acknowledged contributions and invoices, one correctly linked new customer, checkpointed PDF and mail results, and consumed-confirmation rejection.

These runners provide synthetic regression coverage. The independent review later closed F40-M5-01/P1 after the real corrective finance check. R0-04 completed within the approved scope. Earlier package outcomes retain their original source, and D-M5-03 records the exact limits of the final Hosted D evidence. See the [completed release record](release-qualification-v0.1.0.md#d-m5-decisions-and-evidence-limits) and [corrective review](https://github.com/iLLixM/dolibarr-member-subscription-massaction/pull/40).

## ADR-08A focused evidence

Implementation source `1ac1a8f2dfd7384829fa5b85235f1e4884d689db`. The
maildelivery and CF05 finance suites cover strict SMTP outcome attribution,
four-member continuation, persisted UNKNOWN, one-shot effects and fail-closed
contexts. Postcommit, file-session, invoice PDF and terminal tests retain their
boundaries. The local PHP 8.2 / V24.0.3 full synthetic suite passed. Local real
qualification **PASS in the following bounded scope**. Hosted D was outside
this original local task; subsequent separate qualification is recorded in
[Hosted D delta evidence](evidence/cf03/adr-08a-hosted-d-2026-11-26.md).

| Case | Profile | Browser and local SMTP result |
| --- | --- | --- |
| ADR08A-B | CoreGuarded | Four fresh members in one confirmation. The sink consumed the first message through the DATA terminator and closed without its final acknowledgement. The member retained acknowledged business SUCCESS and verified PDF, with mail and attachment UNKNOWN. All three subsequent members completed with confirmed transport acceptance. Four local captures total. |
| ADR08A-A | MariaDBSnapshot | Two fresh members in one confirmation, two acknowledged bookings, validated invoices, PDFs and local transport acceptances. |
| ADR08A-C | EnhancedMySQL | Two fresh members in one confirmation, two acknowledged bookings, validated invoices, PDFs and local transport acceptances. |

A/B/C ran serially on the exact behavioral commit above, Dolibarr 24.0.3 and
PHP 8.2.35. Protected preflight, fresh synthetic fixtures and SHA-256-verified
database/Documents backups preceded the windows. Each case independently
reconciled 12 business tables; stored, authenticated and MIME-decoded PDFs
matched by size and SHA-256. Each original result survived reload, the identical
consumed POST produced no duplicate state or SMTP capture, and the temporary
mail settings were restored. The original shared local source checkout was
restored after the campaign. The sink did not relay. B withheld the final reply
by closing the connection after the full message; timed-out delivery to an
external server and destructive DB faults were outside this evidence. The
reviewer receives these compact results under modified OD-P5-02.

### Hosted D delta and remaining test hardening (2026-11-26)

**2026-11-26 ADR-08A status:** ADR-08A technical implementation ACCEPTED on `8bc36c4d4aab423e644276999066339ec1a5fd3c` (independent review 2026-11-26); local controlled B and positive A/C evidence on `1ac1a8f2dfd7384829fa5b85235f1e4884d689db`; Hosted D delta PASS WITH DOCUMENTED LIMITATIONS on the reported integrated checkout `8bc36c4d4aab423e644276999066339ec1a5fd3c` (positive SMTP/replay and separate Owner-run natural-error observation). Formal development qualification CLOSED WITH DOCUMENTED LIMITATIONS; F49-01/P2 and F49-02/P3 independently closed before the verified #49 squash. F49-03/P3 INDEPENDENTLY CLOSED. No additional real tests required for this bounded acceptance. See [Hosted D delta evidence](evidence/cf03/adr-08a-hosted-d-2026-11-26.md). The [current development baseline](current-development-baseline.md) governs current qualification and supersedes earlier dated checkpoints.

F49-03/P3 INDEPENDENTLY CLOSED. See the [individual test traceability](test-coverage.md#v010-pre-release-test-hardening).

## Updated evidence legend after PR #38 merge

> This section and the dated campaign records that follow preserve original source and review boundaries. Read the completed release record for subsequent closure.

**Historical Phase 4 checkpoint (2026-11-24):** [PR #38](https://github.com/iLLixM/dolibarr-member-subscription-massaction/pull/38) was independently reviewed and **squash-merged** into `main` as `0998fbaf58155cca04d31ab99c6bb47420e53c72`; reviewed HEAD `b15b93580f995fb05a696a125c2a5fd995dd4bb3` has **identical Git tree** `a6e7256fb1572361c4dd4d850124ca7a6afff566`. The independent verdict was **APPROVED FOR DEVELOPMENT MERGE WITH DOCUMENTED LIMITATIONS**, with exact-source Standard 9/9 + Full 21/21 + Hosted 1/1 (**31/31**) synthetic CI PASS. Phase 4 development is merged; **Phase 5 real A–D integration, CF05-07, package, hosted and Owner release acceptance are NOT complete**. All older dated DRAFT/finance-default-deny/core-source-allowlist statements below are historical and not current requirements.

**Independent disposition:** F38-01–06 `CLOSED`; F38-07–09 `SUPERSEDED BY OWNER VARIANT B` (not technically closed); F38-10–13 `INDEPENDENTLY CLOSED`; F38-14/P2 `INDEPENDENTLY CLOSED` (server-confirmed `manualend` restored only after fresh fingerprint revalidation); F36-01 historically closed. **Separate real incident:** `DOLIENV-ACC-01` in B remains `UNKNOWN/STOP`, diagnostic subscription #3 and rollback unconfirmed; lack of a persisted record does not prove rollback ACK. No replay/compensation. New B01/B02 and B-mail cases on the later merged baseline have accepted positive finance outcomes; the historical incident is unchanged.

**Evidence provenance:** F38-14 `manualend` test uses production Booking/Invoice orchestration and original local file-session capability with synthetic Core/DB guard; a pre-fix RED observation was reported by the implementer, while independent reviewer did not independently rerun the pre-fix failure or inspect private raw browser logs. The source change is independently closed; subsequent bounded B finance cases are accepted as Codex results. Prior 31/31 CI on exact reviewed tree is development proof; prior A/C bounded real tests ran on source `46f78d8...`. D was read-only in that earlier campaign; PR #45 D cases and the later #48 development cases remain separately source-bound. Hosted simulation CI (PHP 8.3 / Dolibarr 22.0.5) is synthetic and does not establish real Web PHP 8.4.28 or exact-package qualification.

**Previously recorded dolienv topology (historical PHP patch levels; see the current matrix for F111-01):** A = local Dolibarr 24.0.3/PHP 8.2.35/MariaDB 10.11.19 `MariaDBSnapshot`; B = local Dolibarr 24.0.3/PHP 8.2.35/MySQL 8.4.13 `CoreGuarded`; C = same Dolibarr/PHP/MySQL versions `EnhancedMySQL`; D = hosted Dolibarr 22.0.5/MySQL 8.4.13/Web PHP 8.4.28 CGI/FastCGI and CLI PHP 8.3.37 `CoreGuarded`. A/B/C have separate schemas, webroots, accounts, sessions, document roots; B/C share MySQL server and local module source only. Legacy CF03 A/B labels and older shared A/C commands cannot be relabeled/reused. Earlier bounded real evidence on `46f78d8...` remains historical; the accepted local campaign ran on `ba5c9a3121754fcbd4259bb8906ad1dd17f1ce00`. D focused contribution/session/replay PASS on `0adc259d4739b44f9b1fb3a49574d7e1c318132c`; later D development cases PASS in the approved matrix on `c2dc2cfdadf2c4def6bcd2f2ec20473cea3683b3`. D live security remains PARTIAL; ADR-08A delta PASS with documented limitations; formal documentation follow-up closed by the verified #49 squash; exact-package qualification remains open. [Canonical matrix](dolienv-environments.md).

**Historical accepted Phase 5 checkpoint (2026-11-24; original source scope):** Owner-accepted local cases on `ba5c9a3121754fcbd4259bb8906ad1dd17f1ce00`: A/B/C protected readiness 21 checks PASS; B01/B02 and A02/C02 bounded finance/PDF PASS; additional non-mail 8/8 PASS (11 confirmations, 20 contributions, two invoices/PDFs, 18 Agenda pairs); B mail/verified attachment 3/3 PASS in two bulk confirmations, capture-only. Hosted D has a fresh independent checkout/dedicated schema (Dolibarr 22.0.5, Oracle MySQL 8.4.13, Web PHP 8.4.28 CGI/FastCGI, CLI PHP 8.3.37). On `0adc259d4739b44f9b1fb3a49574d7e1c318132c`, four role-dependent UI checks and two distinct contribution-only bookings PASS; focused follow-up persisted result after reload, rejected one consumed replay and separate hosting-local SQL readbacks confirmed unchanged member state after replay. Provider session defaults unchanged. That 24 November checkpoint did not cover D finance/PDF/mail; the later 25 November cases above do. Neither is exact-ZIP acceptance. Modified OD-P5-02 accepts authorized summaries within their recorded scope; no independent external reproduction claimed. See [local qualification register](evidence/cf03/phase5-local-qualification-2026-11-24.md) and [environment evidence](dolienv-environments.md).

**Historical PR #45 checkpoint:** Development fix squash-merged as `b026f1504db27308fc7326e2e88ec2e53b2f48d9`; see [current baseline](current-development-baseline.md) for exact source/merge provenance and F45 follow-up.

**Operational and release boundaries at the recorded M3.4 checkpoint.** The [M3.4 Owner decision](m34-integrated-owner-acceptance.md) governs formal Phase 5 development closure. For any separately authorized future real case, per-case Owner GO, protected F32-MR-01 target-user preflight, actual source/profile/role binding, fresh fixtures, controlled backups, read-only baselines and independent after-state remain required. CF03-NORMAL A–D passes within the respective accepted source-bound development matrices, not one final source or release artifact. A/B/C mail/attachments 3/3 each are capture-only on their respective sources; D-SMTP2 3/3 is Owner-confirmed external receipt and verified attachment identity on `c2dc2cfdadf2c4def6bcd2f2ec20473cea3683b3`, not independent raw MIME or isolated no-relay capture. Live security/configuration remains PARTIAL: P5L-A/B/C-S05 and D-S06 real cross-entity BLOCKED / NOT EXECUTED under [accepted M3.2 scope](m31-cross-entity-owner-decision.md); synthetic entity coverage remains separate. Accepted cases need no blanket repetition, including the historical D-M01/M02 blocked capture campaign. [PR #48](https://github.com/iLLixM/dolibarr-member-subscription-massaction/pull/48) documentation is independently accepted and squash-merged as `316e8a8d196fe908d11cf3d4409d0a5e541e6c01`. [ADR-08A / D-MAIL-01](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/22) is technically accepted in [PR #49](https://github.com/iLLixM/dolibarr-member-subscription-massaction/pull/49); local and Hosted D delta PASS within their separate evidence limits; formal documentation follow-up closed by the verified #49 squash. See [Hosted D delta evidence](evidence/cf03/adr-08a-hosted-d-2026-11-26.md). F38-02 retains historical closure; only mandatory batch termination solely for isolated mail transport uncertainty is partially superseded, with UNKNOWN/no-resend and all safety-critical STOP safeguards retained. No new behavior is attributed to earlier tested sources. Release qualification remains open. R0-04 requires the exact final ZIP, R0-05 requires separate operational readiness and operating-risk acceptance, and R0-07 and separate Owner Release GO remain mandatory. B02 mail/attachment, DOLIENV-ACC-01 (rollback unconfirmed), and historical D SMTP UNKNOWN/STOP remain unchanged; no replay, resend or compensation. CF03-FAULT destructive tests remain DEFERRED / NOT EXECUTED. No operational or release GO follows from documentation.


**PR #45 evidence boundary:** [PR #45](https://github.com/iLLixM/dolibarr-member-subscription-massaction/pull/45) squash-merged as `b026f1504db27308fc7326e2e88ec2e53b2f48d9`, parent `e57ee41248306797678f0c5ccd5251fd13474465`, identical tree `29873481b9d24aaf56836d46c934f710af24cecc` to independent review HEAD `7e5f64d07ab3830ce355cd745782c4f0c2a955b0`. Verdict: APPROVED FOR DEVELOPMENT MERGE WITH DOCUMENTED LIMITATIONS; exact-head [Standard 9/9](https://github.com/iLLixM/dolibarr-member-subscription-massaction/actions/runs/45501058019), [Full 21/21](https://github.com/iLLixM/dolibarr-member-subscription-massaction/actions/runs/45501057921), [Hosted 1/1](https://github.com/iLLixM/dolibarr-member-subscription-massaction/actions/runs/45501057914), 31/31 SUCCESS. D real implementation `0adc259d4739b44f9b1fb3a49574d7e1c318132c`; the next commit changed only four Markdown files. No real test is relabeled as a run on the squash commit. Implementer reported 96 file-session assertions and pre-fix RED/post-fix GREEN; reviewer confirmed CI/test delta but did not independently rerun RED/GREEN or real tests. PHP 8.4.28 Web is bounded real D evidence, not the PHP 8.3 CI lane. At the original #45 review F45-01/02 remained open: effective non-listability under an actual unprivileged runner and fresh original capabilities for targeted negatives. Both are now INDEPENDENTLY CLOSED by #51; see [individual test traceability](test-coverage.md#v010-pre-release-test-hardening). Preserve the productive checkpoint call and persisted result readback.

**Requirements traceability:** `requirements.csv` retains all 71 original IDs, historical row fields and source evidence. Current overlay and qualification register govern newer scope/gaps; no claim that all historical rows now PASS.

---

> **Archived date-bound content below:** previous sources/labels/admission claims reflect their original times; the [completed release record](release-qualification-v0.1.0.md) governs release closure.

> **Historical environment checkpoint — 2026-11-24:** dolienv **A = MariaDBSnapshot**,
> **B = CoreGuarded**, **C = EnhancedMySQL**, **D = hosted CoreGuarded**.
> [Current topology, bounded acceptance and privacy rules](dolienv-environments.md) control
> environment naming/readiness. Earlier CF03 labels, shared A/C bindings and dated
> evidence below retain their historical meaning; do not relabel/replay old tools.
> Current B finance acceptance is **BLOCKED (UNKNOWN/STOP)**; D has read-only
> browser/hosting-CLI evidence, not business-write qualification.


> **DOLIENV-ACC-01 / F38-14 candidate (2026-11-24):**
> `test/unit/cf05-finance.php` models the controller's persisted `manualend`
> flag in the original confirmation and a fresh service row without the flag.
> On the original code, the valid existing-customer case fails at
> `finance_precheck`. The corrected handoff passes for both UI flag values.
> The same runner still rejects a changed finance amount with the original
> fingerprint and checks UNKNOWN/STOP after loss of context or an uncertain
> Core outcome. The file-session, guard, direct-Invoice and F38-10–F38-13
> regression contracts remain covered by their existing runners. This is
> offline evidence with local file sessions and synthetic Core/DB adapters.
> The corrected flow has no new live A/B/C/D finance evidence.

> **F38-13/P2 – Core-falsy invoice numbering regression (2026-11-22):** `test/unit/invoiceprofile.php` now admits both string `'0'` and stored integer `0` via actual read-only `MsmInvoiceProfile::resolve()`, compares full canonical snapshots before/after Core normalization, and preserves real effective-model and other settings negatives plus malformed-name/traversal denial. `test/unit/invoice.php` extends originally confirmed TWO-member production Preview/fingerprint→Booking/Invoice synthetic normalizing-Core sequence to both zero representations, requiring two successes and two invoice validations. Tests are Core-source based with synthetic DB/Invoice doubles; no real numbering, SQL, triggers, PDF, filesystem or SMTP. F38-12 independently CLOSED, F38-13 external exact-HEAD closure pending.


> **F38-12/P2 (2026-11-22; external closure pending):** Invoice Profile stores the canonical effective `FACTURE_ADDON` model only in the confirmed invoice settings snapshot. `test/unit/invoiceprofile.php` validates alias/default normalization without Core global writes, plan equivalence and actual-model/other-finance-setting negatives. `test/unit/invoice.php` exercises real module Preview fingerprints and guarded Booking/Invoice path for TWO separate confirmed members, with synthetic Core `Facture::validate()` changing the raw global after member 1; also rejects truly changed effective model before any business API. Existing F38-10 direct first-call and F38-11 Core-model regressions are retained. No real database/SMTP/PDF integration or independently closed F38-12 is claimed before the follow-up review.


> **PR #38 F38-10/F38-11 synthetic delta coverage (2026-11-22; external closure pending):** `test/unit/coreguarded-session.php`: independently consumed original capabilities and mutated FIRST finance invocations with unchanged fingerprint; `test/unit/invoice.php`: public Invoice service first-call denial before any Core invoice API; `test/unit/cf05-finance.php`: synthetic Booking-to-Invoice changed-row interception; `test/unit/invoiceprofile.php`: actual production model resolver under pinned Core versions, aliases, missing/empty settings, legacy installed document root, nonexistent/traversal negative. No live Business DML, actual Core numbering generation, HTTP/SMTP effects or independent final Finding closure is claimed.


> **CURRENT BINDING OWNER DECISION — 2026-11-22 / PR #38, CORE PARITY + MASSACTION SAFETY (DRAFT, NOT YET INDEPENDENTLY REVIEWED).** The Owner expressly **supersedes the earlier CF05-06 exact-Core/trigger-blob allowlist and PROV-directory prohibition**. The module trusts Dolibarr's normal `Adherent::subscription()`, `Societe::create_from_member()`, `Facture::create()/addline()/validate()`, numbering/PDF models, enabled triggers/Agenda/Logevents and extension behavior as the Core single-member workflow does. **Full `CoreGuarded` invoice, conditional auto Third Party, post-COMMIT PDF and optional verified-attachment email stay enabled**, along with `EnhancedMySQL` and `MariaDBSnapshot`. Removed as normative admission checks: 15-version invoice source hashes, standard trigger hashes, prohibition of custom enabled triggers, Agenda file-copy/Logevents settings and `PROV` existence check. Do not rebuild those allowlists under F38-08/09. Core model lookup supports installed model roots without unsafe model-name paths.
>
> **STILL BINDING:** Massaction's per-member rights/entity, server-confirmed preview/fingerprint and user/profile revision, controlled original DoliDB Guard, effective transactional-table/engine checks, consumed one-shot session, confirmed nonterminal completion, durable post-COMMIT PDF/mail checkpoints, verified attachment/recipient identity, and `UNKNOWN/STOP` on uncertain completion or external effects with **no automatic booking/PDF/mail replay or foreign rollback**. No guarantee that Dolibarr Core SQL and filesystem are jointly atomic or that arbitrary custom extensions are benign. **F36-02/P2 = OWNER-ACCEPTED CORE RESIDUAL RISK** (conditional pre-outer-COMMIT `PROV` rename); it is not proven impossible or technically fixed. **F38-07/08/09 = SUPERSEDED BY OWNER ARCHITECTURE DECISION**, not historically falsified or independently technically CLOSED. F38-01..06 remain CLOSED per prior reviews and regressions. F36-01 remains historically CLOSED on the old default-deny branch, while its later Owner activation is binding.
>
> **HISTORICAL PR #38 EVIDENCE PLAN (2026-11-24).** Newly added `test/unit/cf05-core-parity.php`, positive/negative existing/new customer and contribution/mail orchestration, standard/custom model regression and 9-/21-/Hosted synthetic CI are development evidence, **not real A–D**. Real CF03-NORMAL A–D needs separately Owner-authorized cases, F32-MR-01 private launcher/read-only preflight, A/C serialized use, DB/invoice/PDF/file/SMTP evidence, CF05-07/Owner risk review, later exact-ZIP/hosted D and separate release GO. Purposefully destructive CF03-FAULT is DEFERRED. Earlier statements below that require Core source/trigger pinning or productive CoreGuarded default deny are preserved **only as dated history**, not current policy. [Current decision and finding map](owner-core-parity-2026-11-22.md).


**PR #38 CF05-06 corrective checkpoint — 2026-11-22 (DRAFT / NOT INDEPENDENTLY CLOSED):** The new server-owned `MsmCoreFinanceQualification` implements a bounded supported-configuration gate for the Owner-authorized CoreGuarded invoice/Third-Party/PDF/mail workflow. **15 exact pinned V22.0.0–V24.0.3 Core invoice source blobs** and version-matched standard Agenda/Logevents trigger blobs are checked against installed content before a CoreGuarded invoice's first outer BEGIN. Unknown/patched Core, enabled third-party or unqualified core triggers, Agenda automatic file copying or enabled unqualified invoice Logevents are rejected; an existing provisional `PROV` invoice file/directory is refused immediately before Core `Facture::validate()`. The original rights/confirmation/same guard/one-shot/postcommit/no-retry contracts remain in force. **The finance feature gate remains ON for supported qualified Core configurations; this is not a blanket re-lock.** **F38-04/P2:** five remaining Massaction/CSRF/Admin/Period/Preview UI security entry points added to Full+Hosted CI with broad class/lib/admin fallback and a missing-path negative check. **F36-02/P2 and F38-07/P2:** BOUNDED MITIGATION IMPLEMENTED / INDEPENDENT SOURCE REVIEW PENDING, **NOT CLOSED** and no real A–D DB/FS/SMTP qualification; custom trigger side effects and external filesystem races are not certified. See [the source-qualification report](cf05-06-standard-core-source-qualification.md). **No Owner operational GO or release GO.**


<a id="updated-cf05--cf03-coverage-interpretation-2026-11-21"></a>

## Historical CF05 / CF03 coverage interpretation (2026-11-21, before PR #38)

The historic **71 Cxx requirement rows** in [requirements.csv](requirements.csv) preserve original requirements and their dated implementation/test mapping. They are **not a substitute for the new CF05-01..07 gates in [Issue #22](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/22)**. During CF05 implementation, extend existing test IDs/evidence links without inventing a completed test status or renumbering the original requirements.

| Evidence family | Current interpretation |
| --- | --- |
| Historical Enhanced/MariaDB invoice/unit/browser | Bounded on pinned earlier code/profile; does **not** prove current full multi-profile financial workflow |
| CF02 POS01-C | Owner real positive CoreGuarded contribution only |
| CF03 POS02-A1/A2 | Owner TECHNICAL PASS for CoreGuarded contribution/Agenda ON/OFF, not invoice/physical event |
| CF03 F32-W01-01 | Independent CLOSED on earlier reviewed source |
| CF03 RB01-A | INVALID/STOP as rollback proof; a normal contribution persisted |
| PR32 CF03 witness CI | 9/9 standard + 1/1 hosted at original head; synthetic only; squash-merged to `main` |
| CF05-01/02 shared active guard and invoice checkpoints | **IMPLEMENTED / independently approved / SQUASH-MERGED** in [PR #34](https://github.com/iLLixM/dolibarr-member-subscription-massaction/pull/34), reviewed SHA `11d7dd3cf4bdcf831aa87782b7466d2378fc733f`; F34-01/P2 and F34-02/P3 CLOSED; `f29-rights.php` **113** and `invoice.php` **301** synthetic assertions PASS; 9/9 standard CI, no real qualification |
| CF05-03/04/05 development code | [PR #36](https://github.com/iLLixM/dolibarr-member-subscription-massaction/pull/36) independently `APPROVED FOR DEVELOPMENT MERGE`, reviewed `33cb3da3b389f9df2870bc8c6223c86a959cb467`, squash `d0b15785c60b74aa7ad59a1c687db94193d159c6`, same tree; **F36-01/P1 CLOSED**, **F36-02/P2 OPEN**. [Standard 9/9](https://github.com/iLLixM/dolibarr-member-subscription-massaction/actions/runs/44956004981) plus [hosted 1/1](https://github.com/iLLixM/dolibarr-member-subscription-massaction/actions/runs/44956004947), selected log assertions 101 CF01 / 303 Invoice / 78 CF05 synthetic PASS. **CoreGuarded production financial admission remains OFF** |
| Phase-4 PDF/mail status and offline matrix (DRAFT) | [PR #38](https://github.com/iLLixM/dolibarr-member-subscription-massaction/pull/38) adds separate Core completion / PDF-file / attachment / mail/hook evidence and STOP for ambiguous external effects; focused negative synthetic tests and **21-job full-matrix trigger** on Phase-4 changes; CI result must be checked on the exact final SHA. Production CoreGuarded finance remains **default denied**; not real SMTP/delivery nor F36-02 qualification |
| CF05-06/07 / CF03-NORMAL / release | **OPEN**: qualify V22/V24 Core/Agenda/trigger/engine and F36-02 conditional `PROV` filesystem rename; later separate Owner-authorized finance unlock, fresh real A–D, 21-job CI, new exact ZIP/D and release GO |
| CF03-FAULT real injections | **DEFERRED / OPEN / NOT EXECUTED**; synthetic fault contract still in release scope |

The Owner explicitly accepted F32-MR-01/P2 (private target-user launcher missing) and F32-MR-02/P3 (historical parent/root prose drift) as **limitations**, not fixes or blanket security waivers. See [current development baseline](current-development-baseline.md), [CF03 plan](cf03-qualification-plan.md) and [test strategy](test-strategy.md).

The 71 IDs and original columns in `requirements.csv` remain authoritative. Implemented/partial rows identify actual components, existing assertion labels,
real test references and explicit coverage gaps. No parallel requirement list is kept.

- `run:<label>` means the literal label (or clearly identified label prefix) in
  `test/unit/run.php`. Find it with a literal text search. Parameterized assertions
  share a label; inspect their adjacent data table for the covered cases.
- `preview:<label>` means the same in `test/unit/preview.php`. Error-key references
  identify `fails(...)` assertions. For eligibility, see the `Direct business
  eligibility contract` block: status, configured status list and subscription flag
  are separate cases even though they deliberately share one error key.
- `preview:OPT-01/02/09` cover independent mail, explicit invoice/customer consent
  and option dependencies. Adjacent failures reject malformed or forged fields.
- `ST-*` refers to `test/integration/smoke.md`; historical evidence has its date and
  baseline in `test/integration/browser-smoke.md`.
- `BR-*` refers to the historical 13 Chrome cases documented in
  `test/integration/browser-smoke.md`. Their original raw harness is unavailable;
  these references do not imply a new execution.
- `OPT-HTTP-*` refers to the targeted, real no-JavaScript HTTP test in
  `test/integration/options-http.py` and its anonymized evidence file.

**Issue #87 (LOC-01/02/04).** The invoice-profile and booking runners exercise
native Core payment terms and multilingual product data with synthetic read
fixtures, and the production Preview and Confirmation renderers with DE/EN/FR
catalogs and native overlap-date conversion. The fixtures cover optional
display reads, legacy fallback, unchanged canonical plan and fingerprint,
and preserved overlap consent. Real DE/EN/FR UI smoke remains a separate
pre-merge qualification. LOC-03 remains deferred.

A PASS applies only to the named, implemented portion. Invoice profile, transaction,
PDF, post-commit and UI runners use synthetic adapters/files; they are not real invoice,
filesystem, SMTP, browser or Multicompany integration. A fingerprint is not an atomic
replay test, and synthetic entity cases are not real Multicompany evidence.

Do not inflate assertion counts to disguise gaps. Revisit medium/high-risk missing
coverage when the relevant path changes or becomes capable of writing business data.

Phase 3B additions: `booking:<label>` references test/unit/booking.php;
`maildelivery:<label>` references test/unit/maildelivery.php. The booking runner
includes the existing preview runner once. Former OPT scenarios allowing invoice
planning are retained as history; current invoice consent has explicit Phase 4 tests.
Phase 4 references use `invoiceprofile:`, `invoice:`, `invoicepdf:`, `postcommit:` and
`loading:` for the correspondingly named runners.
`userreload:<label>` references test/unit/userreload.php. It runs the unmodified
current-user reload helpers of booking, PDF and mail against a synthetic `User`
double (inactive, missing and failed fetch, forced rights reload, denied rights)
and checks the pinned Core `User` call shape in a subprocess. It is not a real
user, permission or database integration.
The Phase 4 review-correction references intentionally use literal labels for the
critical description-encoding, permission, PDF/hook ordering, symlink-directory,
`ecm_files` and confirmed-profile rendering cases. A generic runner prefix alone is
not evidence for those boundaries.
Historical OPT-HTTP evidence is not evidence of the new booking controller.
Current evidence is separated by provenance (see `docs/phase3b-validation.md`):

- Automated synthetic coverage: preview rules, booking/transaction control paths,
  mail adapters, hook outcomes and UI rendering regressions.
- Real integration: original ten-member batch and independent database reconciliation;
  INT-01–INT-11 within their stated scopes, including controlled rollback/R16 adapters
  and two parallel database connections. INT-03 itself remains a function-boundary test.
- `HTTP-01`–`HTTP-05` and `HTTP-03-phase`: separate authenticated HTTP/session follow-up,
  classified HTTP REPLAY VALIDATED WITH LIMITATIONS; no mail selected. Guard attribution
  uses request values and source; the full-user hash comparison has a documented limitation.
- `UI-01`–`UI-09`: owner-performed manual browser acceptance, 9/9 PASS; not an automated
  or agent-reproduced browser test.
- External confirmation: the owner reported receipt of ten original emails. This is
  not an agent-observed mailbox check or validation of every template/language variant.

At the historical Phase 3B checkpoint, arbitrary external hooks, actual server/connection
loss with uncertain COMMIT replies, complete session loss and other Dolibarr versions
remained unvalidated. Later bounded MySQL fault cases are indexed below; they do not
qualify all network failures or other versions. No permanent
exactly-once guarantee or unrestricted production approval is claimed. Synthetic
mail-failure/hook tests do not become real SMTP-failure tests through successful receipts.
The owner accepted the documented R05–R09 boundaries for Phase 3B on V22.0.5; these
limits remain in force. No new requirement matrix or test execution is implied.

## Phase 4 completion and final-review provenance

Use `phase4-implementation-validation.md` for the bounded G2/G3/G4 evidence.
`G2-*` names real V22 Core/DB/PDF cases; G2-05 is a CLI mixed batch, not a
browser booking. `G3-*` separates real delivery/owner receipt from T2 synthetic
negative PDF/mail/hook cases. Core diagnostic 121 remains uncertain despite receipt.

`G4-01`–`G4-08` identify browser/UX areas, not additional business-write tests.
Owner-reported manual browser acceptance on 2026-11-12 was 9/9 PASS in Chrome
157.0.8103.38 and Firefox ESR 153.6.0esr: M01 maps to G4-06, M02 to G4-01/02/03/07,
M03 to G4-04/05/08, M04 to G4-07; M05 is the overall PASS – OWNER ACCEPTED decision,
not separate evidence for every requirement. Matrix references apply only to the
named UI aspect. Automated Playwright checks and labeled synthetic result/rendering
fixtures remain separate evidence; none establishes new rollback, SMTP fault or
Multicompany qualification. Historical Phase 3 evidence and original matrix columns
are retained; current profile limits supersede obsolete blanket Phase 4 deferrals.

FS4-01 classification warnings use the confirmed customer/configuration snapshot.
The profile setting is re-resolved in the existing fingerprint path before booking.
The client 0/1/2/3 × setting 0/1 × invoice off/on matrix is synthetic, not a new
live classification write. That V22 evidence does not qualify the V24 classification
matrix; the later bounded C3 profile is recorded below. Production is NOT QUALIFIED.

## V24.0.3 C3 references (2026-11-14)

Use the [consolidated C3 evidence index](phase4-implementation-validation.md#c3-v2403-integration-campaign-2026-11-14)
for exact Core/module SHAs, private artifact references, chronology and profile.
These IDs are integration evidence, not additional unit-runner assertion counts:

- `C32-01` / `C32-07`: real list/action/preview and separate-role direct wizard
  denial; no negative final booking POST or full rights matrix.
- `C32-02`–`C32-06`: real subscription-only, existing-customer invoice,
  new-customer consent, zero invoice and positive R16 overlap respectively.
  C32-06's missing-consent negative check is **isolated synthetic** production
  function evidence beside a real unchecked checkbox, not a second HTTP write.
- `C32-08`: real Core invoice validation followed by a controlled pre-COMMIT fault
  and observed rollback; `C32-09`: a real COMMIT succeeds, then its acknowledgement
  is withheld by the adapter. Original result stays unknown and batch stops.
  Neither is a physical network interruption or complete failure-point matrix.
- `C3.3-A`: actual canonical PDF/ECM/attachment checks, authenticated PDF download,
  anonymous denial and selected=true disabled-mail adapter; downstream mail hooks
  and transport were not executed by A.
- `C3.3-B-R1`: actual consumed byte-identical POST, original token/revision and
  authenticated session, one authorized preceding invoice booking, no duplicate
  effects. Mail was off. This supersedes the **gap**, not the original NOT EXECUTED
  history, and does not establish mail-enabled replay or crash durability.
- `C3.3-C`: automated real Chromium/Firefox preview/options/confirmation,
  overlap notice, stale revision/CSRF/invalid-key and role boundaries. The actual
  successful result and invoice link come from B-R1 in both engines. Earlier
  unavailable-outcome fixtures remain synthetic. No V24 manual BFCache, keyboard
  or exhaustive layout/selection/permission acceptance is implied.
- `C3.3-D`: existing invoice, one real production-adapter/SMTPS send, real
  sendMail/sendMailAfter dispatch without registered extra handlers, safe recipient
  and restore checks. PDF receipt/hash/content and delivery are **owner-reported**;
  no agent mailbox access. Generic template contains no amount/period text tokens;
  corresponding invoice data were checked in the attachment.

Append these references only to the actually observed requirement aspect. Real
positive cases do not establish their unexecuted negative variants. Existing V22,
synthetic, owner and risk evidence stays separate. G01 planning was recovered as a
contemporaneous owner-supplied chat attachment (2026-11-13), not a standalone
original local-development file or runtime PASS. Exact original transmission time
is unestablished; the private V2 package retains the 17-case plan/evidence comparison.

PR #6 merged on **2026-11-15** as
`96f870e789eb26b6eb8a6b8eeb0c79812018b0ab`, completing bounded compatibility
development. Final external review: **APPROVED FOR MERGE – ALL CONDITIONS
FULFILLED**; **OD-PR6-01/02 fulfilled**. Post-merge CI
[run 43660371617](https://github.com/iLLixM/dolibarr-member-subscription-massaction/actions/runs/43660371617)
passed PHP 7.4/V22.0.5, PHP 8.2/V22.0.5 and PHP 8.2/V24.0.3.
The real runtime reference remains `5a31d4c8d9cfe6733f59efaef430799df60e1902`;
the merge is a development baseline, not a replacement execution reference.
All 71 requirement mappings (53 bounded V24 partial-evidence rows and 18 dedicated
live scenarios NOT EXECUTED) and accepted evidence/risk limits are unchanged.
Version `0.1.0-dev`, temporary ID `584620` and exact profile limits remain;
production/public release remain **NOT QUALIFIED / NOT APPROVED**. Other profiles
are not generally qualified. No new test execution or expanded PASS is implied.

## Historical P2 cross-version evidence (2026-11-15; P3 was pending)

Admission >=21.0.0 is independent of qualification. P1 source analysis covers 15 tags;
P2 local PHP 8.2 runs six existing runners against every target. The workflow includes
21 pinned pairs (15 with 8.2, six V22 additionally 7.4); CI results require their actual
commit/job evidence. None are real integration tests.

New literal assertions in existing runners cover: `open admission`, `R16 boundary`,
`future uses observer, not guessed semantics`, `objective callable mismatch`,
`incompatible observer rejected before declaration`, `incompatible Core hook controlled
without inheritance fatal`, PDF availability/missing-model checks (`run.php`);
`wrong_observed` and existing actual Core R16 equality/overlap/failure fixtures
(`booking.php`); uniform rejected VAT literals, actual Core VAT hook and
`actual Core price hook override is observable` (`invoiceprofile.php`); stored VAT/
price mutation rejection and subscription-only invalid-VAT independence (`invoice.php`);
invoice line service period: stored `date_start`/`date_end` equal the booked period and a
missing `date_end` is rejected (mode `period`, `invoice.php`).
A separate 99.0.0 label subprocess reuses actual V24 Core methods and existing booking
assertions; it is future-admission evidence, not proof of an actual future Core.

No requirement matrix fields changed: 71 IDs, historical evidence and 18 dedicated live
scenarios remain. Existing real V22/V24 evidence is not retroactively assigned to
other tags or the P2 implementation. See the P2 section in the central validation
for limitations; production and public release remain unqualified.

P3 subsequently closed with Owner acceptance and documented limitations; see the
[P3 qualification guide](p3-qualification-summary.md) for the 21-job CI evidence,
PHP-8.2-only supplemental scope and separate P3-DOC01 reference addendum.
Independent overall code review and merge decisions remain separate.

## MySQL iteration 1 evidence (2026-11-17)

Use the [central MySQL history, profile and private evidence index](phase4-implementation-validation.md#mysql-iteration-1).
This legend does not create requirement assignments; all 71 IDs/18 columns in
`requirements.csv` remain unchanged.

- `database:<label>` refers to `test/unit/database.php`: synthetic server-family,
  native-identity, freshness/event/counter, bootstrap, ownership and completion
  contracts. `request:<label>` refers to `test/unit/request.php`: synthetic F01
  stored-result/readiness/session/replay contracts. Neither is a real outage test.
- FIX01's `BookingReadViewDatabase` and literal `FIX01 ...` assertions in the
  existing booking/invoice runners separate current locking reads from an old
  consistent view, reproduce the old metadata order and check pre-Core rejection,
  actual pinned Core end-date logic and invoice lock order. The unchanged 21 CI
  pairs exercise PHP/Core source combinations, not live MySQL servers.
- `G0-*` denotes technical mysqli/InnoDB observation and separately Owner-executed
  negative windows, before installed Dolibarr business qualification.
- Original I1-05 `T3-*`/`T4-*` references require the **I1-05** campaign context;
  they are not every generic T3/T4 test level or the earlier C3 campaign. Actual
  serial business/fault/PDF/HTTP cases retain their exact profiles and partial
  scopes. Original `T4-09` remains FAIL/1062, 19/20 acceptance, not a new PASS.
- `FIX-D01`–`FIX-D04` are real controlled MySQL concurrency/lock/rollback cases;
  `FIX-E01`–`FIX-E03` are real current-history/R16 cases, and `FIX-E05` includes a
  real Core invoice/customer positive and a rejected competitor with zero DML.
  D03/E01/E02 use predeclared legitimate disjoint periods; changed overlap consent
  is tested by D02/E03. No first-writer retry or new consent rule is implied.
- `FIX-E04` is **read-only** existing SQL-NULL/current-history/MAX/object/storage
  evidence, not a new Core `update_end_date()` invocation or NULL-fixture write.
  Historical real I1-05 T3-15 and current synthetic actual-Core NULL regressions
  remain separate supporting evidence.
- The D01 coordinator/diagnostic STOPs remain original artifacts. Read-only
  reconciliation establishes the normal successful writer's Core Agenda side
  effect and the passed concurrency contract; no booking was repeated.

I1-05 FAILED → FIX01 PASSED (20/20) requalifies only the stated
V24.0.3/PHP 8.2.35/MySQL Community 8.4.13 instrumented mysqli/InnoDB/RR profile.
Historical MariaDB G2/G3/G4/C3 evidence, synthetic cross-version CI and Owner mail
receipt are distinct. Original MySQL post-COMMIT PDF cases do not imply SMTP
qualification; FIX01 generated no new PDF or mail. Unexecuted variants, PostgreSQL
iteration 2 and production/public-release restrictions remain
as recorded in the central validation; no general MySQL PASS is inferred.


## I107 hardening evidence

See [I107 security hardening](phase4-implementation-validation.md#i107-security-hardening)
for the historical initial review/hardening and the completed follow-up/merge.
Existing `database:`, `booking:`, `invoice:` and `request:` assertions prefixed
`I107` cover actual-event isolation policy, known-own versus uncertain rollback,
Agenda option/event reachability, missing/MyISAM table gates and unchanged lock order.
These are synthetic adapters; no live Core-table Engine conversion is implied.
`I107-isolation` is real but read-only (seven own-event cases, no business DML).
`I107-POS-SUB`, `I107-POS-INVOICE`, `I107-AGENDA-ROLLBACK`,
`I107-CONCURRENCY` and `I107-R16-LONG/SHORT` use actual Core/MySQL on new synthetic
fixtures and independent persisted/audit checks. The retained CLI seller-context
warning does not establish other tax profiles. No new PDF or SMTP evidence, live
MariaDB rerun at that I107 checkpoint or requirement remapping; all71 IDs/18 columns remain unchanged. The later MDB campaign is distinct below.
Separate F01/F02 acceptance matrices and the final commit/CI/runtime-hash mapping
are private execution evidence, not a second requirements matrix.

## MDB-TEST-01 real MariaDB evidence and PR #13 closure

The [central closure and per-case limits](phase4-implementation-validation.md#pr-13-post-merge-closure-and-mdb-test-01--2026-11-17)
records actual MariaDB 10.11.19 / V24.0.3 / PHP 8.2.35 / mysqli/InnoDB execution
at `0999efb`, independently confirmed **9/9 PASS**. PR #13 merged on 2026-11-17
as `aaf1f3786a4c9ea7e1707ad41cb821b0bb271e3d` with the identical tested tree.
Both independent external follow-ups are complete: APPROVED FOR MERGE WITH
DOCUMENTED SCOPE; I107-F01/F02/F03 closed, I107-FU-01 remains non-blocking P3 Low.

| Reference | Real evidence; preserve this boundary |
| --- | --- |
| MDB-01 | MariaDB native state and own transaction completion; no MySQL P_S dependency, snapshot continuity only. |
| MDB-02 | Core contribution persistence and confirmed COMMIT. |
| MDB-03 | Agenda gates/events/actor links ON and process-local OFF; no persisted activation-cycle test. |
| MDB-04 | Existing-customer invoice/line/entity/subscription link, 120 EUR/VAT0. |
| MDB-05 | Auto-created customer and validated invoice within the outer transaction. |
| MDB-06 | Injected fault after real invoice/Agenda DML; confirmed atomic rollback, independent 24-table/file equality. |
| MDB-07 | Actual concurrent lock wait/current revalidation; loser no Core subscription/DML/1062. |
| MDB-08 | Actual longer history, earlier shorter period and consented overlap; Core maximum end. No new legacy NULL writer. |
| MDB-09 | Authenticated Chromium flow and identical consumed POST replay; Firefox real result, no invoice/mail. |

These are real Core/MariaDB tests on synthetic business fixtures, not the existing
synthetic `database:`, `booking:` or `request:` doubles or the 21 PHP/Core CI pairs.
The 173 read-only trace assertions and checksum validation are additional evidence
analysis, not 173 live database tests. Protected CLI/browser runs were Owner-executed;
external independent MDB confirmation is Owner-reported. Private artifact names and
integrity references are in the central validation, not public download links.
No new requirement assignment or modification of 71 IDs/18 columns is introduced.
Historical I1-05 failure, read-only E04, I107 warning and all unexecuted scenarios
retain their scopes. No new PDF/SMTP, general DB-version or production/release approval.

## Issue #8 configurable batch limit

`run.php` covers module defaults/invalid/overflow values, 25/100/150 boundaries,
the global minimum and a hook subprocess whose oversized IDs cannot be fetched:
the count-only notice proves early exit before object access. `request.php` covers
stale confirmations after reduction, pre-readiness and pre-orchestration rejection,
no truncation and preserved replay protection. These are synthetic contracts.
Real MariaDB qualification at implementation `72bed7f` passed: 100 contribution-only
bookings, independent 24-table persistence checks, DE/EN early notices, 99/100
previews, persisted module limits25/150 and a stale26-member direct POST after
reduction150→25. Temporary module configuration was restored. A small real
customer/invoice/Agenda path passed separately. See the central Issue8 evidence
section for exact metrics and CLI-versus-Apache boundaries. No blanket performance claim.

### Issue #67 module setup

`run.php` covers the shared module/Core resolution, the ceiling of 1000 and
strict submitted-value parsing. The existing `traceable-db.php` suite checks
the production admin SAVE and both setup actions with pinned Dolibarr Core and
native mysqli against a scripted local peer. DE/EN rendering uses the module
translation catalogs. The peer verifies statement scope and models save and
readback outcomes. Live administrative save/readback/restore was **NOT
EXECUTED** in the original implementation qualification. The later A case
completed the ordinary authenticated SAVE, empty reset and exact restoration
under D71-03. Its source-bound result and scope are in the
[Issue #75 evidence record](evidence/issue-75-release-preparation.md).

Configuration changes apply to subsequent requests through Dolibarr's normal
configuration loading. Deployment-level environment overrides retain their
Core-defined precedence. An already running booking request keeps the
settings it loaded. `request.php`
preserves the conservative rejection of an in-request decrease before readiness
and at orchestration, including the stored consumed state and replay refusal.
Issues #17 and #18 remain separate. Administrative admission checks actual
Core depth, autocommit and InnoDB. MariaDB also reports `@@in_transaction`.
A hidden Oracle MySQL foreign transaction may remain unobservable at this
boundary.

### PR #16 independent review and later Owner acceptance

See the [current finding statuses and evidence separation](phase4-implementation-validation.md#pr-16-documentation-follow-up--2026-11-18).
Independent review of `5f71102cc631c619496d0d6f2e002b97073ae644` completed:
**APPROVED FOR MERGE WITH DOCUMENTED SCOPE**. The new documentation follow-up is
separate from that reviewed implementation/evidence HEAD and changes no tests or
requirement assignments. New-HEAD PR/push CI is recorded separately in PR #16.

- F16-01: **CLOSED – OWNER ACCEPTED**. The I105 URL was an assignment error;
  `<PRIVATE_MARIADB_WEB_ENDPOINT>`, V24.0.3/PHP8.2.35/MariaDB10.11.19 is the accepted target.
  No I105 rerun or installation-equivalence claim.
- F16-02: **RESOLVED WITH DOCUMENTED SCOPE – OWNER-CONFIRMED HTTP TEST**.
  A later authenticated manual Owner browser booking created 100/100 subscriptions,
  no invoice/email, approximately 6 seconds confirmation-to-results. This is
  Owner-reported acceptance, not a new automated run, independent reproduction,
  memory measurement, HTTP raw trace or expansion of the original CLI evidence.
- F16-03/F16-04/F16-05 remain **P3, non-merge-blocking**: O(N) raw-ID validation;
  incomplete independent reconstruction of individual Agenda links from hashes;
  safely consumed processing state in a narrow post-consumption limit-change race.
  No code fix or additional evidence execution is claimed.

The original synthetic contracts, automated CLI100, automated browser/negative
POST tests and later manual HTTP100 are distinct evidence levels. No general
HTTP load/replay/parallel-booking/PDF/SMTP or production/release approval. Draft,
merge decision and Issue #8 closure remain with the Owner; no merge performed.

## Issue #66 advisory profile check

`traceable-db.php` executes the setup controller against the pinned Core driver,
native mysqli and the scripted Unix-socket peer. It checks DE/EN display,
profile recommendation and mismatch, refusal of active or contradictory
contexts, strict CHECK routing, and the SQL, configuration and confirmation
boundaries. CHECK reads only connection and server observations, baseline
table metadata, the optional current Performance Schema event, and the saved
profile when the context permits. The existing CoreGuarded runtime helper is
reused without opening or writing a session checkpoint. Live CHECK was
**NOT EXECUTED** by the implementation agent. The Owner later reported the
following observations on the intended corrected source
`4ce2dc5082a0e2b138a3931d844c07b6e56df031`, accepted as supplementary evidence
in [PR #72 (D72-03)](https://github.com/iLLixM/dolibarr-member-subscription-massaction/pull/72).

| Environment | Owner-reported observation |
| --- | --- |
| A | MariaDBSnapshot recommended. |
| B | CoreGuarded recommended. EnhancedMySQL was not fully verified. |
| C | EnhancedMySQL recommended. CoreGuarded prerequisites were also met. |

The actual deployed source and database identity, authenticated HTTP trace and
database/session non-mutation were not independently attested.

The observation does not establish physical transaction absence on Oracle
MySQL when event evidence is unavailable, or prove a future event's isolation
or SAVEPOINT continuity. MariaDB observations remain sampled. Business
option checks and durable checkpoints remain in the booking path. D71-02 and
D71-03 remain separate release-preparation obligations.

## CF-01 profile/readiness regression (2026-11-18)

`CF01` assertions in `test/unit/profile.php` run through the existing request runner.
They reuse the booking/protocol fixtures and exercise the production profile/CAS
logic with in-memory SQL results, including admin/CSRF, migration ambiguity,
concurrent config updates, confirmation binding, P_S denial, preview isolation,
consumed result/replay and per-member snapshot semantics. These are **synthetic**;
no real admin HTTP, DB or Core-Guarded write qualification is implied. Existing
business fixtures supply server context as the controller now does, rather than
bypassing profile admission. The old F01 preview-readiness expectation is superseded
by CF-01; historical campaign outcomes are not reclassified.

See [CF-01 contract and execution limits](phase4-implementation-validation.md#cf-01-profile-selection-and-preview-boundaries--2026-11-18).
Real CF-01 setup/configuration/race/HTTP and live Enhanced/MariaDB regression remain
**NOT EXECUTED** pending a separately authorized environment. CoreGuarded booking
and D-01 qualification remain disabled/deferred. No new assignment in the sole
71-ID requirements matrix is made by this legend.

## F27 pre-DML batch/runtime contracts (2026-11-19)

`test/unit/terminal.php`, included by existing `postcommit.php`, uses the actual
batch orchestrator, fake services/effect fences and local PHP file sessions.
It covers terminal success/rollback/unknown, E02, E15, qualified continuation,
missing classification, consumed replay, NOT_PROCESSED rendering and real runtime
session/logger/callback refusal. Optional Xdebug monitoring records call order,
never arguments. This is **synthetic service evidence plus real local session I/O**,
not real Core business DML, authenticated HTTP or Apache qualification.

The separate read-only source auditor and twelve pinned-source files document the
bounded standard Core/Agenda path. Actual selected-runtime callback closure and
new real contribution/Agenda tests are **NOT EXECUTED**. See the
[F27 finding/gate matrix and independent delta-review assignment](phase4-implementation-validation.md#f27-pre-cf-02-dml-follow-up--2026-11-19).
Historical AP3/D01 evidence is not rewritten; all six Issue22 gate tasks and
CF02–CF05/release acceptance remain open. No change to the sole71-ID matrix.

### F28-01 actual-controller ordering (2026-11-19)

The request runner includes `test/unit/controller-runtime.php`. Isolated workers
execute the real controller body with synthetic bootstrap/admission/services,
native local file sessions and layout/header observation. They test known runtime
refusal before consumption, localized redirected errors, no false pre-DML UNKNOWN,
post-close binding checks, consumed replay after possible DML, legacy profiles and
CSRF/entity protection. A negative control reproduces the old75a531d9 ordering bug.
These30 assertions and sanitized traces are **instrumented controller evidence**,
not real authenticated HTTP/Core-Guarded business DML. See the dated F28-01 section
in `phase4-implementation-validation.md`; independent final-HEAD review is pending.

### F27-01 selected-runtime evidence addendum (2026-11-19)

The earlier unexecuted-runtime statement describes the pre-addendum evidence.
`docs/evidence/f27/f27-runtime-readonly.json` now records the actual protected
configuration via seven SELECTs, without callback/business/session execution.
Three selected callbacks match the pinned Core: Logevents, ActionsAuto and
Societe ContactRoles. Five actual early-return guard calls use observed flags
and a DB-rejecting spy with no native connection. The standard Agenda write path
remains source-analyzed; no new contribution/Agenda transaction is claimed.

See the [runtime-bound qualification addendum](phase4-implementation-validation.md#f27-01-runtime-bound-qualification-addendum--2026-11-19)
for source pins, reproduction, configuration boundaries and the Stage-B decision:
**NOT EXECUTED**, because this concrete snapshot/source assessment identifies no
remaining concrete callback gap warranting a new lab run before independent
sufficiency review. This assessment does not independently close F27-01 or the
gate. `finalization-validation.json` records ten successful local regression
runners; they are synthetic/controller/session checks, not new real DB/HTTP tests.

## CF-02 Core-Guarded development (2026-11-20)

The independent no-Dolibarr runner test/unit/coreguarded.php initially executed 88 synthetic assertions against the bounded D-01 transaction coordinator, including SET/BEGIN adjacency, NO_CHAIN/CHAIN/RELEASE completion, nesting, 1568, depth/native connection faults and no Performance Schema. The separate test/unit/coreguarded-session.php initially executed 15 local file-session assertions (extended to 19 PASS after the confirmation-origin and replay-latch follow-up) for durable consumed-state readback and direct service admission. Both are included in standard CI and full CI. Neither is live MySQL/Agenda or authenticated HTTP qualification. Existing business/observer tests and the single 71-ID requirements matrix remain authoritative. See [CF-02 validation and remaining gates](cf02-implementation-validation.md). Real restricted-MySQL and Enhanced/MariaDB business regression: **NOT EXECUTED on this branch** at document creation.

### CF-02 Owner-accepted real MySQL review-entry evidence (2026-11-20)

At implementation SHA [BT]c2347f610efc1c4c160dd0b21ffaf095753e7e40[BT], [nine-profile CI #44723124036](https://github.com/iLLixM/dolibarr-member-subscription-massaction/actions/runs/44723124036) passed 9/9; synthetic CoreGuarded adapter (88), file-session (19) and POS01 witness comparison tests are distinct from the Owner's actual Dolibarr V24.0.3/MySQL 8.4.13 restricted-account HTTP booking. One real empty Core BEGIN/ROLLBACK PASS and two synthetic-member bookings (#65/#66) with standard Agenda were observed in preserved before/after SQL snapshots. A's intended start was not selected; B's contribution, dates, amount, member end and Agenda checks were positive, but both formal witness results remain STOP, B solely for the absent note marker. The Owner **waived a marker-only repeat and accepted bounded positive evidence for an independent external review**. See [CF-02 review handoff](cf02-review-handoff.md) and [evidence disposition](evidence/cf02/pos01-owner-test-acceptance-2026-11-20.md). No real CF-02 negative fault/concurrency/replay or current-source Enhanced/MySQL and MariaDB invoice regression is implied; Issue #22 CF-03 and release gates remain open. Historical CF-01/F27 statements above are time-scoped.

## CF-03 Stage 0/1 A-D shared-site qualification scaffolding (2026-11-20)

The new pure `test/unit/cf03-lab.php` exercises the four environment policy contracts, A/C one shared schema with different manually selected credentials, CoreGuarded contribution-only and normal/no-change/selected invoice-existing witness comparison, one-shot evidence parameter validation, wrong profile/source/conf drift and protected table deltas. It runs in both nine-profile standard PR CI and the optional 21-profile full CI, plus the existing offline runner. It has **no DB, HTTP, mail, PDF, fixture creation or destructive fault execution**.

`tools/cf03-lab.php` provides separate owner-run **read-only** A-D preflight/check-only/baseline/verify. Baseline/verify write only private evidence files, and the actual authenticated UI booking remains a separate owner action. This general witness is not the historical A-only POS01 witness. In particular, preflight's Performance Schema SELECT permission does **not** prove active EnhancedMySQL observer event continuity; selected invoice-row counts do **not** establish full invoice/Agenda/PDF/mail equivalence; and CoreGuarded POS database readback is **not** independent physical event identity or HTTP acknowledgement.

A and C are **one installation and same schema with manual serialized credential/profile switching**; at the **historical 2026-11-20 Stage-1 checkpoint**, D's separate deployed module copy used **nine selected runtime-PHP hashes** (not a full ZIP audit); **that file count is superseded** by the merged PR #32 witness's deterministic bounded module production-PHP inventory and version-specific critical Core dependency manifest (still not an exact ZIP installation proof); they are not independent or concurrent DB environments. B's application username and D's concrete runtime coordinates remain to be supplied and independently checked. Issue #22 CF-03 gates (six items), complete real MySQL fault/concurrency/batch/replay, current-source MariaDB and Enhanced invoices, hosted V22 ZIP installation, selected postcommit effects and full-HEAD independent review remain **OPEN / NOT EXECUTED**. The existing requirements.csv remains the sole requirements matrix. See [matrix](cf03-qualification-plan.md), [operator runbook](cf03-operator-runbook.md) and [Stage 0/1 review handoff](cf03-stage01-review-handoff.md).

## CF03-W01 Paket B follow-up regressions (2026-11-20)

The new `test/unit/cf03-source.php` verifies deterministic source inventories, formerly unbound bookingmember/preview/invoiceprofile module dependencies, additional deployed PHP, and mutation of selected Facture/Subscription/Agenda Core files without any DB/HTTP. It runs in standard nine-profile, optional full and targeted PHP 8.3/V22.0.5 CI, alongside `test/unit/cf03-lab.php` newly asserting client 0/2 STOP vs 1/3 PASS, supported goods/service line types, exactly one invoice unit, positive/negative operator identity, and event author/owner/resource attribution with exact STOP reasons. Source inventories are bounded (module production PHP and selected Core critical-path), not a universal installed ZIP or full Core tree proof. No real B/C invoice/Agenda or A–D business test executed on Paket-B source. W01 admission and all six CF-03 Issue #22 gates remain open until independent review.

## CF03-W01 Operator Readiness Hardening regressions (2026-11-21)

- `test/unit/cf03-lab.php`: per-environment PHP 8.2.x (A/B/C) and 8.3.x (D) admission, missing/invalid PHP major/minor, full PHP patch drift between baseline/verify, exact STOP code assertion; runs in the existing PHP 7.4/8.2/8.3 synthetic CI without weakening universal PHP 7.4 tool-compatibility.
- `test/unit/cf03-runbook.php`: parses **published** A contribution Agenda ON, B and C invoice-existing (Member Agenda OFF but actor mandatory), and hosted D contribution command option patterns from the real operator runbook; validates each with `Cf03LabContract::arguments()` and proves missing actor STOP. Pure CLI-argument contract checks only (no DB/HTTP).
- `test/unit/cf03-reader.php`: SQL projection fault now affects **invoice events only** and proves member events remain valid when both Agenda components are ON; expected invoice projection STOP retains its exact reason, avoiding unrelated PHP warnings.

These tests run in the nine-job standard, optional full and focused PHP8.3/V22.0.5 workflows and local pure synthetic script. Their PASS is **not** a live database/HTTP result. Independent review of the changed HEAD and fresh Owner A–D preflights remain prerequisites to any new real test.

## F32-W01 final Invoice-Agenda SQL-reader and mixed-flag regressions

New pure `test/unit/cf03-reader.php` requires the real production `tools/cf03-lab.php` and executes `cf03State()` on a strict synthetic SELECT-only DB interface that returns only columns actually named in each SQL query. Covers eight independent combinations of member Agenda ON/OFF and BillCreate/BillValidate ON/OFF, including member OFF/Bill ON, missing expected events, unexpected events, incorrect projected event entity/author/owner, wrong resource user, and absent selected columns triggering `CF03InvoiceAgendaProjectionIncomplete`. The modified `test/unit/cf03-lab.php` confirms an actual actor is compulsory even for invoice member-Agenda OFF. These run in the normal 9-profile matrix, targeted PHP 8.3/V22 CI, optional 21-profile CI and the local synthetic script. No real SQL server, HTTP or booking action is used in these tests.

The W01 independent review at HEAD `7fc5898d57d7c6bba51cf7cb2c572c5dc3131217` had 9/10 original findings CLOSED with F32-W01-08 PARTIAL and new F32-W01-11 OPEN. Corrective implementation still requires a final SHA-pinned independent delta-review. All six Issue #22 CF-03 qualification gates remain OPEN.

## CF03-W01 test tooling hardening (2026-11-20)

New pure `test/unit/cf03-evidence.php` exercises immutable private 0700 hosted evidence directories, 0600 baseline files, ownership, SHA-256 integrity, no symlinks, invalid roots, unexpected files and no retry, without DB/HTTP. Extended `test/unit/cf03-lab.php` covers explicit invoice expected values, schema-column drift, hosted D evidence-root validation, permitted A–D and B/C scoped invoices with exact member/invoice Agenda actor/count matching, and fail-closed customer/currency/quantity checks. Both run in standard nine-profile and optional full 21-profile CI, plus the new focused PHP 8.3 / Dolibarr V22.0.5 workflow. Existing CI matrix remains nine jobs.

The live read-only `tools/cf03-lab.php` now checks V22/V24 selected `information_schema.COLUMNS` fields with stable sorted hashes before baseline/verify, and includes `tools/cf03-evidence.lib.php` in source SHA-256 binding. B/C existing-customer invoice checks are narrowed to one linked validated invoice and one line with explicit known expected configuration. Enabled line-level `LINEBILL_INSERT` Agenda event attribution remains outside this witness and causes STOP. No creation of a customer, physical rollback event proof, active Enhanced observer identity, SMTP/PDF, live HTTP, ZIP-installation integrity or real fault test is claimed. See [W01 boundaries](cf03-w01-validation.md). All Issue #22 CF-03 completion gates remain open.

## CPC-02 cross-profile batch results

C04-04 is exercised through the common batch orchestrator and renderer. A
confirmed operation is SUCCESS, a definite failure is FAILED, an ordinary
business or admission exclusion is SKIPPED, an uncertain business outcome
is UNKNOWN, and an operation prevented by STOP is NOT_PROCESSED. The final
STOP flag is independent of the number of remaining selections. Only confirmed
success contributes to the booked total. Stored historic results remain readable.

Implementation source `042c917bd5d8844c33758f8c26170fd7eb7ecb87`.
Synthetic tests use the original orchestrator, test doubles and real temporary
PHP file sessions. They check all three profiles at first, intermediate and
final STOP, genuine SKIPPED and isolated FAILED, effect boundaries, rendered
totals, session reload and consumed-confirmation rejection. Existing E15,
ADR-08A and F38-01 regression cases remain applicable. The status result
does not imply equivalent transaction evidence across the profiles.

**Local development qualification, 2026-11-26.** All three cases ran on
`042c917bd5d8844c33758f8c26170fd7eb7ecb87`, Dolibarr 24.0.3 / PHP 8.2.35.
Each used fresh synthetic fixtures, verified database/Documents backups
(archive integrity; restore not tested), the protected target-user preflight
and an authenticated browser. In each three-member batch, the two active
members booked and the draft member was skipped. Invoice and mail were
disabled for the run through the normal confirmation options.

| Case | Profile / DB | Expected and verified | Outcome |
| --- | --- | --- | --- |
| CPC02-A | MariaDBSnapshot / MariaDB 10.11.19 | 2 SUCCESS, 1 SKIPPED, other outcomes zero, no STOP | PASS |
| CPC02-B | CoreGuarded / Oracle MySQL 8.4.13 | Same totals with acknowledged nonterminal Core completion | PASS |
| CPC02-C | EnhancedMySQL / Oracle MySQL 8.4.13 | 2 SUCCESS, 1 SKIPPED, other outcomes zero, no STOP | PASS |

For each case the saved result was identical on reload, the original
consumed confirmation could not book again, and a separate reader
reconciled 24 business tables before booking, after booking and after replay.
A protected runtime-user file-session readback confirmed all three final
results separately. The A driver first stopped during local request
serialization before submission. Independent SQL confirmed that the fixtures
had zero subscriptions before the sole booking submission. An A post-run
readback precondition was corrected and only the readback was resumed.
B/C ran in separate serial windows. The original source checkout was
restored. No mail, invoices, PDF or temporary application setting changes.

Live safety-critical STOP was NOT EXECUTED. The scenarios that would exercise
the changed STOP branch on real bookings require fault induction outside this
non-destructive case catalog. First, intermediate and final STOP and
checkpoint-failure evidence remain synthetic. Hosted D is outside the CPC-02
live scope; Hosted CI is synthetic.

## v0.1.0 pre-release test hardening

[PR #51](https://github.com/iLLixM/dolibarr-member-subscription-massaction/pull/51) squash `8ab803d135ac534dd2d08d28f47a8e427cd23302` matches approved HEAD `3d3cbda7e0ca46db1f2fe5651a273e7aeea4b4bf` (sole parent `f1cc6dc9ca8a274d8af8c324fe87310c84606471`, tree `cf2b1ffcf9f38baae8edf6b18e8f0b4d7348a771`). F45-01/02, F49-03, F50-02/03 and F51-01/02 are INDEPENDENTLY CLOSED. Pre-Release Test-Hardening is integrated and CLOSED WITH DOCUMENTED LIMITATIONS. The original technical review closed five findings on `500a7fe6ca5e59e2549d62af89fa62f017bfecf9`; final F51-01/02 closures and exact CI are recorded in the [M3.1 integrated review basis](m31-integrated-development-qualification.md).

| Finding | Test and verified result | Evidence boundary |
| --- | --- | --- |
| F45-01/P3 | [coreguarded-session.php](../test/unit/coreguarded-session.php) actually denied `opendir()` on mode `0300`; the production file-session checkpoint wrote, closed, reopened and read back the known session file while the directory remained non-listable. PASS on PHP 8.2.35 under effective UID 1000. | Local unprivileged filesystem and PHP session runtime. Privileged execution cannot pass this proof. No provider configuration changed. |
| F45-02/P3 | [coreguarded-session.php](../test/unit/coreguarded-session.php) rejected first-invocation amount, option, profile revision and user mismatches. Each case used a new original confirmation and untouched one-shot checkpoint; bytes and downstream effect count stayed unchanged. The same checkpoint accepted an exact-input control after refusal. PASS. | Synthetic confirmation through the actual file-session boundary; no business DML. Separate replay assertions remain. |
| F49-03/P3 | [cf05-finance.php](../test/unit/cf05-finance.php) called the production continuation method and transaction guard with native/DB doubles. Qualified context passed; terminal, uncertain, changed and unobservable contexts refused. Opaque transport failure remained UNKNOWN/STOP. [maildelivery.php](../test/unit/maildelivery.php) checked XOAUTH2, a pre-existing CMailFile error, context precedence and hook registrations while retaining qualified SMTP evidence. [coreguarded-session.php](../test/unit/coreguarded-session.php) persisted a synthetic marker through the native files handler, then rejected the deliberately non-identical reopened state. A subsequent read proved the new bytes had been written. PASS. | Synthetic transport/DB and isolated real file I/O. The readback test supplies a serialization mismatch, not a live storage fault. Existing orchestrator E15 tests cover the refusal-to-continue path. |
| F50-02/P3 | [terminal.php](../test/unit/terminal.php), executed by `postcommit.php`, rejected a false terminal-save acknowledgement in MariaDBSnapshot and EnhancedMySQL after the earlier success/PDF/mail were durably saved in a test session. Reopening returned the earlier snapshot without a persisted terminal result; replay was rejected and the effect trace ended at the failed save. PASS. | Synthetic profile/service/save responses with actual PHP file-session snapshots. No real DB or session storage outage. |
| F50-03/P3 | [terminal.php](../test/unit/terminal.php) explicitly selected invoice and mail for both A/C profiles. Effect spies allowed the predecessor's PDF and mail only and rejected any attempt for the STOP member or follower, including a confirmed business success triggering STOP. PASS. | Synthetic selected effects and terminal outcomes. No PDF rendered or SMTP sent. |

Original targeted results on `500a7fe6ca5e59e2549d62af89fa62f017bfecf9` (independently corroborated in CI): `coreguarded-session.php` 122 assertions;
`maildelivery.php` 154; `cf05-finance.php` 449 and `terminal.php` 219
against each pinned Core 22.0.5, 23.0.4 and 24.0.3.
F51-02 test refinement on `3bea1dc755d6d3e08b84fb272c1c4ca77faec70e`: original confirmation revision matches the profile binding; separate finance fixture binding matches its own original revision; each negative case requires successful string-valued file reads before byte equality. Nine additional assertions, 131 session assertions confirmed by final exact-HEAD Standard/Full CI on the applicable lanes. Hosted simulation did not execute the standalone session suite. Original results above retain their source.

The previously accepted A/B/C mixed runs remain on
`042c917bd5d8844c33758f8c26170fd7eb7ecb87`. There is no new live
qualification, Hosted D operation or release-package evidence in this follow-up.

## Issue #73 French localization

The standalone catalog gate checks syntax, UTF-8, exact template tokens,
ordered formats and production references. Negative fixtures cover shared
omissions and orphans as well as invalid entries. The pinned Core
`Translate` loader and module descriptor are exercised in `booking.php`
for DE, EN and FR, with synthetic preview, confirmation, processing and
result states. `invoiceprofile.php` maps safe diagnostics through catalog
fixtures. `traceable-db.php` uses the actual setup controller with a stub
translator and the scripted mysqli peer for French presentation checks.

The distribution inventory contains 34 files. Builder tests check all three
catalogs against committed blobs. One Standard job builds the committed ZIP
twice and compares its bytes. This qualification covers synthetic rendering
and packaging. Live UI verification and independent native-speaker review
remain unperformed.


## Issue #75 release preparation

The [bounded qualification record](evidence/issue-75-release-preparation.md)
adds one real administrative persistence case (D71-03) and one real
stored/effective `-1` invoice case (D69-04) on the exact development package
in local A. Earlier synthetic and historical unexecuted findings retain their
original scope. Final exact-release-package qualification remains separate.

## Issue #17 raw selection cardinality

C01-01 synthetic entry coverage exercises the production hook at the default
and configured boundaries. Oversized malformed or mismatched selections produce
the count-only notice before member or database context access. Permitted
selections preserve order through authorization and run creation. The CLI
fixtures verify the redirect status and route construction. Actual HTTP header
bytes and Core request parsing are outside this evidence.

## Issue #12 required-parameter inheritance

The standalone runner uses isolated PHP subprocesses to verify controlled
fallback or rejection for incompatible hook and member-adapter signatures.
Compatible abstract and concrete contracts, constructor prototypes and private
parent methods retain their supported behavior. The booking capability fixture
requires rejection before profile admission or transaction and business calls.
The pinned booking runner covers existing R16 behavior separately. These are
synthetic compatibility checks for this correction.

## Issue #14 completed-transaction isolation diagnostics

A fresh EnhancedMySQL completion result reports
`completed_transaction_isolation` from the verified completed event.
The existing `isolation` field remains the latest recognized observation and
can describe a subsequent idle event. On UNKNOWN it can reflect an earlier
observation. The new field is diagnostic only and is absent on unsuccessful
or ordinary observations and in MariaDBSnapshot and CoreGuarded.

The synthetic database observer tests cover COMMIT and ROLLBACK at all four
recognized event isolation levels, one-shot overrides, observer reuse and
failure paths. They verify the existing completion query order and the
absence of extra transaction control. The CoreGuarded tests cover field
absence for its acknowledged completion modes. These fixtures do not
extend the historical I107 live evidence or change business admission.

## Issue #99 concise booking results

The booking runner checks the summary and detail regions independently.
It covers confirmed links and access fallbacks, unchanged totals, effect
selection, visible warnings and reconciliation, historical results and the
native DE/EN/FR translation loader. The F102-01 cases distinguish required
CoreGuarded attachment evidence from its legitimate absence in other
profiles and historical results. The F102-01 and F102-02 delta matrix
covers both selection contradictions and preserves actionable recorded
mail information in the summary when required attachment evidence is
incomplete. Contradictory saved statements remain in the details.
The controller and post-commit runners
retain the consumed-result, terminal, checkpoint and effect safeguards.
The loading runner covers progressive enhancement and the confirmation
submission state.

The focused browser check uses synthetic results rendered by the production
renderer with Core Eldy styling. It covers the global toggle, keyboard
activation, accessible names, narrow widths and the JavaScript-free view.
This evidence covers presentation only. Historical booking and delivery
qualification retains its original scope.


## Issue #98 individual contribution amounts

The preview, request and booking runners cover localized input and precision,
zero and equal-to-default overrides, whole-form validation, edit and reset,
stale confirmations, and locked revalidation of the default, override and
effective amount. The combined finance runner exercises the original consumed
CoreGuarded checkpoint with synthetic invoices, PDF identities and mail
parameters. The invoice runner checks zero and nonzero VAT, TTC equality and
rollback on a stored total mismatch. Mail and post-commit runners retain the
existing dispatch and checkpoint boundaries.

A synthetic Chrome exercise uses the production preview and confirmation
renderers, the Dolibarr 24.0.3 Eldy styling and a 390 px German view with
JavaScript disabled. It covers keyboard access, invalid input and recovery,
mixed amounts and zero, cancel, read-only confirmation and per-member reset.
Real booking, PDF generation and mail delivery for this feature await
separately authorized qualification.


### PR #103 precision and inline editor follow-up

With a custom amount in the total, the module adds decimal digits before
rounding once, half up, for display. Automatic floats contribute their
native PHP decimal string, including a normalized exponent where present.
The calculation preserves the decimal representation available at this
boundary. Automatic fractions longer than six places participate in the
sum. The configured unit and total precision set the usual minimum display
scale, capped by the configured shown precision. The Core separator, grouping
and shown-precision ellipsis conventions apply. Automatic-only totals still
use Core formatting directly.

On reviewed HEAD `c1266f45e99a0578375aa6047126968153ce51c2` with Core 24.0.3,
the production helper lost a `0.000001` override beside automatic amounts
of 100 million, 1 billion and 1 trillion. On the corrective source the
same five probes from one million through one trillion retain the override.
The preview runner also checks literals for 1,000 maximum overrides, the
adjacent unequal total, DE/EN/FR grouping, zero and six displayed places and
automatic fractions beyond six places. The booking runner verifies the same
precise total in preview, confirmation and booked results, with skipped
amounts excluded.

Repeat the focused evidence with Core 24.0.3 using the pinned runner settings
described in the [test strategy](test-strategy.md).

- REV-98-B uses actual Core `calcul_price_total` in `test/unit/preview.php` with
  synthetic seller and tax settings for TTC, VAT, zero and rounding.
- REV-98-C uses `test/unit/request.php` to execute production controller branches
  with synthetic business reads and real private PHP sessions. It checks redirect
  status selection, inline form guards, draft recovery, concurrent revisions,
  fresh eligibility and precision, and confirmation return.
- REV-98-D uses the locked booking cases included in `request.php` and the finance
  runner, including changed monetary context and copied-fingerprint tampering.
- REV-98-E includes default-only controls, unchanged production financial guards,
  existing result and link assertions, and the post-commit and terminal runners.

The corrective Chrome 157 exercise at 390 px used JavaScript-disabled DE Eldy,
the production controller with synthetic bootstrap and read fixtures, and the
production renderers. It observed nine HTTP 303 responses, complete inline
context and form isolation, keyboard access, validation recovery, totals, reset
and read-only confirmation. No booking request was sent. The new checks are
synthetic. Real financial, PDF and mail qualification and independent review
remain pending.

## PostgreSQLGuarded implementation qualification

The following implementation-stage and corrective-regression sections are historical; see the current real qualification disposition below.

| Requirements | Implementation-stage evidence |
| --- | --- |
| PG-Q01–04 | `test/integration/postgresql.php` on native PostgreSQL 15/17 with pinned Core. Direct non-owner connections, supported and unqualified relations, profile CAS, CSRF, batch upsert, XID ownership/completion, owned rollback and bounded writer conflict. |
| PG-Q05–08 | Native PostgreSQL scratch fixtures with Core business API doubles exercise production Booking and Invoice admission and persisted amount, member-end, customer and invoice checks. A separate file-session test exercises PDF and mail gates, replay refusal and STOP, with effect spies. Exact results and gaps are tracked in the AP-020-02 PR. |
| PG-Q09 | Existing profile regressions and complete automatic CI attempts. Exact evidence is recorded in the AP-020-02 PR. |
| PG-Q10 | Independent review pending. Real contributions, finance, PDF, SMTP, mixed writers and hosting remain separate. |


### PostgreSQLGuarded corrective regressions

| Finding | Discriminating technical case |
| --- | --- |
| F107-01 | Native fixture rejects restored context after observed handle, mismatched backend sample, search path, relation identity and XID contradictions. The exact failed-fence INERROR rollback retains its positive control. |
| F107-02 | Actual batch with synthetic mysqli/TraceableDB boundaries distinguishes pre-entry, in-adapter and post-return context loss. Prior verified PDF remains visible; uncertain mail or PDF stops, including on the last member. |
| F107-03 | Native PostgreSQL scratch finance exercises alternate qualified guard/context objects, exact Booking call arguments and one-shot use. Effect admission also requires the originating context. Synthetic CoreGuarded finance exercises the profile selection changing after member admission. |
| F107-04 | PostgreSQL advisory keys distinguish suitability, unavailable observations and privilege/durability refusals. DE/EN/FR parity and unchanged mysqli explanations are covered. |

The targeted PHP 7.4.33 / Core 22.0.5 / PostgreSQL 15 resource-handle
witness covers native guard admission, XID completion, rollback and
persistent invalidation. The focused review comparison and CI identities
are recorded in Draft PR #107.
PG-Q10 and actual PostgreSQL Core business qualification remain pending.

## PostgreSQLGuarded real qualification and release scope

The historical implementation-stage statements above remain source- and time-bound. The current qualification disposition is recorded in [#105](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/105) under D-PG-10–21. The accepted corrected candidate `bf00d68ce6256bc318dcbddaaff92d5a910783ce` and main `53476aaf48c15220a3d65a0cd9009791b59124ae` share exact tree `25b35b5e3667713366ac00cc425774e303ec5171`. PR CI 24/24; integrated Standard 47449373053/1 (9/9) and PostgreSQL 47449372959/1 (2/2) PASS. PG-Q01–10 PASS within accepted scopes.

| Requirement | Current accepted evidence and limits |
| --- | --- |
| PG-Q01 | Native direct pgsql identity, capability and least-privilege checks; PG15/17 technical CI. |
| PG-Q02 | Native ownership/completion/rollback technical checks and actual PG-E05-01 positive Core returns, original XID 6935 independently aborted, persisted confirmed rollback and STOP, no surviving observed IDs and unchanged scoped business/effect fingerprints. Direct provisional-row/native ACK trace INCONCLUSIVE after observer interruption. Functional acceptance with documented evidence limitation under D-PG-19, not a direct observer PASS. |
| PG-Q03 | Real E03 mixed-writer fence orders and revalidation, with scoped serialization and external-writer limits. |
| PG-Q04–05 | Real E01/E02/E06 configuration, rights, confirmation, replay, contribution and amount/R16 evidence within tested scope; native and synthetic supplementary checks. |
| PG-Q06–07 | Real E04 finance and linked customer creation on predecessor (bounded source transfer); corrected E-POS-02 finance, verified PDF and authenticated access, local SMTP/MIME and verified attachment. No general external mail delivery claim. |
| PG-Q08 | Conservative UNKNOWN/STOP contracts with primarily synthetic uncertainty cases and actual PG-E05-01 persisted STOP. No destructive fault or full restore campaign claimed. |
| PG-Q09 | Existing three-profile regressions, A/B/C real positive evidence and bounded-delta transfer; historical A/C exact executable attribution remains limited. Existing Hosted D scope retained, current Hosted lane synthetic. |
| PG-Q10 | Initial and corrective independent exact-candidate reviews accepted. Additional comprehensive review identified no confirmed P1/P2; conditional disposition, incomplete remaining source/evidence checks and independence limits accepted by Owner under D-PG-20, not recast as unconditional reviewer approval. |

F107-01–06/FU01 and OBS-R01–04 remain closed within accepted scopes. OBS-R05 is deferred/non-release-blocking. IR107-01 was addressed by the stable 0.2.0 versioning candidate's README correction; other independent observations retain D-PG-20 dispositions. No further PG-E05, observer correction or general qualification required. F36-02 remains an accepted Core filesystem residual risk.

PostgreSQL 15+ supported target: real business reference E (17.12/Core 24.0.3/PHP-FPM 8.2.35), native technical CI on 15/17, focused native resource-handle witness PHP 7.4.33/PostgreSQL 15.20/Core 22.0.5. No blanket cross-product, pooled, wrapper, shared-hosted or cross-entity PostgreSQL qualification. Single-business-entity scope and all original profile-specific contracts remain binding. D-PG-21 selects Standard Release without beta and functional freeze. At the AP-020-05 preparation checkpoint, stable candidate CI and independent review, separate integration, exact integrated release CI and actual release verification were subsequent gates. The 0.2.0 release and closeout are now complete; see the [accepted release record](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/105#issuecomment-7435659531) and the [current baseline](current-development-baseline.md#stable-020-closeout-and-development-cycle-021). No new test is claimed by this documentation update.

## Issue #125 consumed booking result retention

The request runner exercises the actual controller with a controlled server clock,
synthetic authentication and services, and native temporary PHP sessions. Selection
and unconsumed confirmation retain their original deadlines. Consumed results
remain readable through the original session for 60 minutes from a saved
consumption, changed processing results, or the final saved result. Reads and
unchanged checkpoints do not advance the result deadline. Capacity cleanup
protects processing runs and completed results within their window. The
file-session runner also checks that failed ADR-08A exact readback does not
advance the deadline.

[#131](https://github.com/iLLixM/dolibarr-member-subscription-massaction/issues/131)
adds deterministic late-expiry coverage to this runner. The same confirmation
enters before its deadline on each profile. Moving the clock to the deadline
during readiness refuses it before durable consumption or business admission.
On both concrete file-checkpoint profiles, an injected warning or false return
after reopen and binding preserves the previous session bytes and deadline.
The CoreGuarded ADR-08A case separately injects failure at the additional write
after exact readback of mail UNKNOWN. It checks acknowledged business success,
the verified synthetic PDF, truthful returned STOP, and no next-member or replay
effect. Positive controls persist the same checkpoints through the native file
handler. The request evidence uses synthetic service and effect boundaries. It
does not extend the earlier real or independent qualification records.

Drain active batches before updating the module and start fresh previews after
the update. Existing unconsumed previews keep their original consent expiry and
format compatibility rules. Existing consumed states without a result deadline
remain read-only under their old expiry. The module does not infer a past
consumption or save time. Access still depends on the original authenticated
session being available. If a submitted result is unavailable, reconcile
contributions, invoices and applicable PDF and mail evidence before starting
another batch.
