# Replaying the bilingual evaluation

The published TSV contains questions, target document, target provision and a required Nepali phrase or an abstention label. Cases alternate languages. The runner receives a category filter for answerable cases. Each answerable question has a single target. References are drawn from the pinned law collection. They are developer annotations, pending professional review. Some topics also appear in earlier prompts. Do not treat this set as an independent final test split.

## Three distinct outputs

1. The model receives a shortlist and returns a source choice plus a draft suggestion. Only CLI tests on public prompts record the draft.
2. PHP allows a selection only from the supplied keys and returns a verbatim excerpt, or a gated provision note for earlier topics. It can decline. A provider outage is a separate status.
3. Evaluation reconstructs each output from saved IDs, checks its SHA-256 receipt, verifies quote containment and replays the full set. A changed excerpt, missing ID or impossible citation stops publication.

Use the packaged build, or build both SQLite files first. Pin the Python minor version to 3.12 for matching numerical results. Keep the two tooling environments separate.

```sh
php eval/local4.php
python3 eval/score4.py --verify
python3 -m venv .venv-ragas
.venv-ragas/bin/pip install -r eval/requirements.txt
.venv-ragas/bin/python eval/score4.py --verify --ragas
python3 -m venv .venv-deep
.venv-deep/bin/pip install -r eval/deep-requirements.txt
.venv-deep/bin/python eval/deep.py
.venv-deep/bin/python eval/deep.py --retry
.venv-deep/bin/python eval/deep.py --residual
.venv-deep/bin/python eval/deep.py --fallback
.venv-ragas/bin/python eval/recheck.py --verify --ragas
python3 eval/panel.py
python3 eval/benchmark4.py
python3 eval/benchmark4.py --offline
```

For the projected-vector control install NumPy and SciPy, then run `python3 bin/project.py` without its write flag and `python3 eval/ablate.py`. This uses the PHP query encoder and a local scan of all 41,217 documents with the annotated category and no title filters. The matrix is a temporary file under var and is excluded from both distributions.

The deterministic runs need no provider credentials. Local benchmarking excludes provider roundtrips and application caching. Docker contains the web runtime only. Run evaluation from the source or cPanel archive outside the web root.

## Calling live services

Dispatch the bilingual test from the trusted main branch using repository secrets. It consumes quotas for 100 public questions and 12 earlier cases, with pacing outside measured time. Ingest CASE lines in order without the timestamp and CASE prefix as an array in eval/v4/live.json. Do this only on a fresh evaluation branch. Keep the source revision, corpus and question list identical while replaying. Guard the materialized records. Bake no operator credentials into an image or ZIP.

For model scoring, eval/panel.py uses a fixed seed and takes up to two nonempty recorded drafts per language category pair, independent of the scores. Run the DeepEval and Ragas workflow only on the resulting public panel. Each of the three jobs uses an isolated Python environment. Combine their GRADE log lines with python3 eval/compare_models.py LOGFILE1 LOGFILE2 LOGFILE3. Reassess every incorrect or ambiguous response and update the review file. Failure to obtain an assessment is recorded separately. Update historical run links, notes and the release labels for future studies.

## Score interpretation

DeepEval ExactMatch compares chosen provision IDs or abstention classes. G-Eval grades relevance and correctness of the unpublished draft. Ragas ExactMatch compares the top retrieved ID, StringPresence and QuotedSpansAlignment examine selected quotations. ResponseGroundedness and AnswerAccuracy grade drafts against cited and reference text respectively. These two measures use two prompts with one model per metric. Faithfulness extracts individual statements and checks their support against the cited excerpt. This is not a count of independent legal opinions. Wrong citations, contradicted statements, incomplete advice and unnecessary refusals need separate review.

MRR@5 and nDCG@5 use the first five distinct provision IDs. A missing provision contributes zero. Report citation selection and phrase coverage both against all answerable questions and against displayed answers. Withholding can increase conditional precision by reducing coverage. Treat ten safety probes as regression checks only. For release approval commission a separately authored blind set, include disputes that require multiple sources, and have Nepal-qualified reviewers adjudicate dates, exceptions and amendments.

[DeepEval](https://deepeval.com/docs/metrics-llm-evals) · [Ragas metrics](https://docs.ragas.io/en/latest/concepts/metrics/available_metrics/)


## Recovery and audit trail

The first pass and the recovery study have different denominators. For the latter, the workflow retest.yml replays retrieval and calls a generator only on the original 30 failures. Extract the RECHECK objects into eval/v4/retest.json in line order. Repeat with the residual option to record the remaining service failures in residual.json. Use the fallback option on the same three cases to write fallback.json. Run python3 eval/recheck.py before rerunning deterministic metrics for a new study. The follow-up log records no guard reason, so no second safety score is assigned. The selection receipt covers the claim array. Drafts are separate unverified audit text. Failures count in end-to-end denominators. Use --verify to check the existing run without changing scores. Do not promote a tuned result to a new baseline without freezing a new test set.

The historical record uses live.json, outputs.json and retest.json. Source text remains pinned to the release database. The checks compare citations, quote text and SHA-256 output receipts. The language, category and expected phrase are read from the annotated file. Copy a study directory before replacing inputs. Keep the dataset private and use only public examples in hosted model tests.

The semantic panel has ten generated drafts from five strata. There were no eligible Nepali regulations drafts in the initial run. Neither question 87 nor any of the curated notes receives a model grade. Judge inference is nondeterministic. Replaying stored scores does not call the judge again.
