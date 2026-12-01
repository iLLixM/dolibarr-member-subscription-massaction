# Historical experiment archive

The links below open the complete pseudonymized experiment snapshots at the
pre-cleanup commit `04efd7e33761f7285e4bc05ceec80b2559ac2ab6`.
The snapshots contain source, Core pins, manifests, verifiers and retained
evidence, including failed attempts and original STOP results.

| Experiment | Purpose and recorded result | Sources |
| --- | --- | --- |
| AP3 | Examined Core completion, the standard file logger and session checkpoints around terminal outcomes. G1 and G6 remained **PARTIAL**. The report retains the original harness STOPs and the later interpretation of the foreign-entry refusal. Product booking and Apache SAPI were outside the experiment. | [Technical report](../docs/ap3-completion-gate-v1.md), [pinned AP3 snapshot](https://github.com/iLLixM/dolibarr-member-subscription-massaction/tree/04efd7e33761f7285e4bc05ceec80b2559ac2ab6/experiments/ap3) |
| D-01 | Exercised loaded Core transaction methods and restricted MySQL. The entry order worked within the observed scope, while CHAIN and RELEASE limited continuation. **D-01 CHANGES REQUIRED**. The harness STOP, partial close case and lost-acknowledgement outcomes remain in the record. Business booking and authenticated application bootstrap were outside the experiment. | [Technical report](../docs/d01-loaded-core-feasibility-v1.md), [pinned D-01 snapshot](https://github.com/iLLixM/dolibarr-member-subscription-massaction/tree/04efd7e33761f7285e4bc05ceec80b2559ac2ab6/experiments/d01) |

These experiments are historical. The archived commands convey no execution
authority. Do not rerun past starters or reuse consumed fixtures, row ranges
or one-shot markers. A new real experiment requires separate authorization and
fresh fixtures.

Historical results and checksums identify their original execution and
manifest sources. Pseudonymization can change bytes, so an original checksum
may differ from the pinned navigation copy. The archive references do not
establish renewed integrity or release qualification. Git deletion removes
the payload from the active tree and leaves previous Git objects accessible.
See the [privacy and evidence rules](../docs/privacy-sanitization.md#historical-evidence-redaction-and-integrity).
