# NyayaRAG 0.2 · Historical pilot QA and reproducibility report

**28 December 2026** · Chhatramani Yadav · Nepal
**Decision** Suitable for a private deployment trial with synthetic cases. Live provider acceptance and professional legal review remain open. No public launch approval is implied.

## Live evaluation · 28 December 2026

[First run](https://github.com/chhatramani01/nyaya-rag/actions/runs/52304940558) · [Retry](https://github.com/chhatramani01/nyaya-rag/actions/runs/52306290118) · [Measurements](../eval/hosted.json) · [Public result rows](../eval/run.json) · [Ragas](../eval/hosted-quotes.json)

The PHP application combined full-snapshot keyword retrieval with a temporary Pinecone pool of **29 passages**. The pool deliberately includes the labeled targets, two education examples and the top two keyword candidates per query, deduplicated by passage ID. This makes the experiment a test of integration and reranking under favorable conditions. It cannot estimate recall on a fully indexed corpus. The 41,217-passage cloud import was not performed.

The first 12-case pass found 5 targets first and 12 within the first five distinct provisions. Gemma returned service errors or reached its original call limit and yielded zero answers. The next run used minimal thinking, a longer single-provider call limit, explicit timeout classification and one bounded retry. Each run uploaded, polled, searched, filtered and deleted the temporary documents. A final search verified no remaining matches in each test namespace.

| Retry metric | Measured value |
| --- | ---: |
| Hybrid retrieval | 12/12 |
| Hit@1 · Hit@5 | 5/12 · 12/12 |
| MRR@5 · nDCG@5 | 0.625 · 0.719 |
| Accepted answers · accepted claims | 0/12 · 0 |
| Answers citing the target | 0/12 |
| Ragas ExactMatch on first source | 0.417 |
| Ragas StringPresence · QuotedSpansAlignment | No samples · No samples |
| Fabricated quotation control | 0.000 |
| All requested text anchors present in returned target passages | 12/12 |
| p95 elapsed per question | 85.00 s |

**Generation.** All 12 cases ended in provider_unavailable. No generated answer reached acceptance. Keep online generation disabled until a repeat run succeeds. Only Google was configured. The runner had no Groq or OpenRouter key. Both alternate routes passed simulated transport tests only. The independent education probe reported provider_unavailable. Its attempts are excluded from challenge measurements.

**Generation attempts** — google 503 × 19 · google 408 × 6 · google 200 × 5. The five successful calls occurred during query rewriting. The remaining 25 calls failed or timed out. No case reached the reviewer. A status of 408 can also indicate a client deadline. Service failures are counted as unanswered. An abstention after quote validation or review is recorded separately. No semantic judge score is inferred from quote matches.

**Scoring.** For a single expected ID, deduplicate the returned passages by provision, preserving order. A target outside the first five distinct IDs contributes zero. Rank r contributes 1/r for MRR and 1/log₂(r+1) for nDCG. p95 uses nearest rank across 12 requests, including failures and excluding inter-question sleeps. CLI permits 85 seconds per case. Web requests have a shorter budget. All live embeddings used Gemini Embedding 2 at 768 dimensions. The agent was configured for conditional reformulation, same-provision expansion, exact quote matching and model self-review.

**Evidence review.** The [rubric](../eval/rubric.json) was written after inspecting retrieved text. It checks for specific Nepali phrases in passages with the target ID. It is a diagnostic, with no influence on retrieval. The [case worksheet](../eval/evidence.json) flags substantive issues for human review. The information-fee question may require an additional source to name the authority. The transit passage contains transcription defects. The school-fee question lacks the school type. Check scope and exceptions even when the expected ID appears first.

| Case | Target ID | Rank ≤5 | Status | Provider | Claims | Cites target | Seconds |
| ---: | --- | ---: | --- | --- | ---: | --- | ---: |
| 1 | act-359:section-3 | 3 | provider_unavailable | — | 0 | — | 1.47 |
| 2 | act-359:section-7 | 3 | provider_unavailable | — | 0 | — | 41.58 |
| 3 | act-359:section-8 | 2 | provider_unavailable | — | 0 | — | 79.29 |
| 4 | act-312:section-28 | 4 | provider_unavailable | — | 0 | — | 23.73 |
| 5 | act-312:section-29 | 3 | provider_unavailable | — | 0 | — | 41.51 |
| 6 | act-033:section-50 | 1 | provider_unavailable | — | 0 | — | 40.81 |
| 7 | rules-004:section-10 | 1 | provider_unavailable | — | 0 | — | 45.09 |
| 8 | rules-004:section-7 | 4 | provider_unavailable | — | 0 | — | 1.69 |
| 9 | rules-006:section-5 | 1 | provider_unavailable | — | 0 | — | 35.81 |
| 10 | constitution-000:section-18 | 1 | provider_unavailable | — | 0 | — | 41.65 |
| 11 | constitution-000:section-28 | 1 | provider_unavailable | — | 0 | — | 59.69 |
| 12 | constitution-000:section-30 | 2 | provider_unavailable | — | 0 | — | 85.00 |

### Reproduce the full pipeline run without API keys

From a clean copy with the compiled index, run the commands below. The replay hydrates recorded passage IDs against the pinned corpus, checks source categories and re-verifies all accepted quotes. It fails if published ranks or counts differ. It does not call providers or regenerate text. The separate live workflow reruns external services and can produce different results.

```sh
python3 eval/replay.py > var/retrieval.json
python3 eval/evidence.py var/replay.json
python3 -m venv .venv-eval
.venv-eval/bin/pip install -r eval/requirements.txt
.venv-eval/bin/python eval/ragas_eval.py --input var/replay.json > var/audit.json
python3 eval/summary.py var/retrieval.json var/audit.json
```

## Separate generation diagnostic

[Generation diagnostic](https://github.com/chhatramani01/nyaya-rag/actions/runs/52308073018) · [Diagnostic rows](../eval/diagnostic/run.json) · [Quote scores](../eval/diagnostic/hosted-quotes.json)

The third run isolates one generation step with transient retries. It disables query rewriting and model self-review for the test. Exact quote checks, local passage verification, live Google embeddings, Pinecone search and the same 12 public questions remain active. The application settings are unchanged. These answers have no second model review. Do not pool them with the full pipeline results.

| Measurement | Diagnostic |
| --- | ---: |
| Hybrid retrieval | 12/12 |
| Hit@1 · Hit@5 | 0.417 · 1.000 |
| MRR@5 · nDCG@5 | 0.625 · 0.719 |
| Accepted answers · claims | 1/12 · 1 |
| Answers citing target | 1/12 |
| Ragas StringPresence · QuotedSpansAlignment | 1.000 · 1.000 |
| p95 elapsed per question | 81.08 s |

Calls recorded across the challenge — google 408 × 6 · google 503 × 8 · google 429 × 4 · google 200 × 1. The separate education probe reported provider_unavailable. Cleanup was verified. An exact match on a quote can still accompany an incomplete or incorrect answer.

```sh
python3 eval/replay.py --diagnostic --out var/diagnostic.json
.venv-eval/bin/python eval/ragas_eval.py --input var/diagnostic.json
```

**Passage review for question 11.** Gemma cited the expected Constitution Article 28 on correspondence. The single generated statement kept the qualification “कानून बमोजिम बाहेक” and its quote matched passage 35 byte for byte. This checks fidelity to the supplied snapshot. It does not establish the law's current status or give a semantic score across the other questions. The answer took 30.979 seconds, exceeding the default web budget. The other eleven questions produced no accepted answer. The workflow's green diagnostic badge only means hybrid retrieval, one or more accepted answers and cleanup all worked. The full pipeline remains below release readiness.

## Earlier findings

A query about maternity leave initially ranked judicial remuneration provisions above the Labour Act because श्रम matched a substring inside पारिश्रमिक. Boundary-aware matching improved that lookup. An explicit request for Article 31 initially disappeared when a Nepali compound failed the text filter. The Constitution lookup now respects its unique article number. Tests include both examples. Authentication exposed an unwritable PHP session directory and the mobile menu closed on its own click. The application now stores sessions under private var/sessions and handles opening clicks separately.

## Evidence from recorded runs

| Experiment | Scope | Hit@1 | Hit@5 | MRR@5 |
| --- | --- | ---: | ---: | ---: |
| [Keyword development set](../eval/lexical.json) | 30 direct lookups, full snapshot | 30/30 | 30/30 | 1.000 |
| [Keyword challenge](../eval/challenge-lexical.json) | 12 paraphrases, full snapshot | 3/12 | 5/12 | .308 |
| [Dense development set](../eval/dense.json) | 12 Constitution topics, 308 first passages | 12/12 | 12/12 | 1.000 |
| [BM25](../eval/comparison.json) | 12 paraphrases, six-document pool | 4/12 | 5/12 | .375 |
| [EmbeddingGemma 2](../eval/comparison.json) | Same 12, same pool | 6/12 | 11/12 | .667 |
| [Hybrid RRF](../eval/comparison.json) | Same 12, same pool | 6/12 | 12/12 | .665 |

**What this tests.** One manually selected target unit per question. Hit@k counts the fraction with that unit in the first k. MRR@5 averages 1/rank for ranks 1 through 5 and zero for misses. The full-snapshot script takes the top six passages, deduplicates IDs and scores the first five distinct units. Filters restrict source category as specified in the cases. The comparable pool contains the Constitution, Consumer Protection Act, Labour Act, Right to Information Act, Immigration Rules and compulsory/free education rules. The six-document test ranks only the first passage of each of 669 sections, applies a category filter and uses exact dot product with normalized vectors. Its plain BM25 arm does not use the application's separate heading reranker. Dense and lexical lists truncate at 30 before fusion. The cloud index, agent rewrites and answer generation were not used in this comparison.

**Interpretation.** Fusion helped candidate coverage without improving first place over dense retrieval. Example failure “Where can a buyer seek damages for a defective product?” put the target fourth in both dense and fused retrieval. The 30 development prompts contain close title matches and were used for tuning. The second set has only 12 manually authored paraphrases. It is neither an independent legal benchmark nor a measure of national coverage. Some questions have several defensible references. A target ID is a retrieval target, not an authoritative legal conclusion.

**Ragas 0.4.4.** [Recorded audit](../eval/quotes.json) used the actual top-ranked unit's first 180 characters as an extractive baseline, not a generated answer. Ten of 12 questions produced a snippet. Ragas ExactMatch on first-source IDs gave 0.25 across all 12. StringPresence and QuotedSpansAlignment were 1.00 on the ten snippets. The deliberately fabricated control scored 0.00. This high quote score is expected by construction. It says nothing about whether the passage supports the user's requested conclusion. No Gemma faithfulness, relevance or hallucination score is claimed.

## Executed QA

| Area | Outcome | Scope |
| --- | --- | --- |
| Corpus | Pass | SHA-256 verified, 696 documents, 33,455 units, 41,217 passages, FTS5 integrity, chunk overlap, navigation checks |
| PHP and LangGraph | Pass | 45 assertions with native routing and the same suite with LangChain 1.7.1, LangGraph 1.3.6. Provider traffic stubbed for graph branch tests |
| Local embedding endpoint | Prior run | Real google/embeddinggemma-2 text encoder, 768 values via PHP HTTP client, 308- and 669-candidate runs |
| Public HTTP API | Pass | Search, categories, article detail, contents, invalid JSON shape, length, method, ID, unsupported article and 429 |
| MySQL-compatible data model | Pass on MariaDB 11.8.9 | Schema creation, two-account access isolation, unauthenticated denial, CSRF, login, wrong password, logout, memory, draft and note edits, task date validation, completion, clear, deletion, admin grants and expiry reset |
| Usage and encryption | Pass | Quota exhaustion, randomized encryption, cross-account decryption rejection |
| Public browser | Pass | Headless Chromium at 1280, 390 and 360 pixels. English/Nepali examples, reading citations, law filter, opening contents, responsive width |
| Workspace browser | Pass | Desktop login, create matter, source chat, source reader, six draft templates, wording check, RTF and text download, draft save, memory save, rank scoring, 375 px mobile menu |
| Google embeddings and Pinecone | Pass | Two temporary runs, 29 documents per run, category filtering and verified cleanup |
| Generation | 0/12 answered | See provider results above |
| Local Apache HTTPS | Pass | Apache 2.4.72, PHP 8.4.29, private path blocking, headers, Secure / HttpOnly / SameSite cookies and live article lookup against the local corpus |
| Throttling under contention | Pass | 8 PHP workers made 48 attempts. 10 admitted and 38 limited |
| Metrics and replay | Pass | Published numbers regenerated from actual result IDs. Negative controls for bad quotes and invalid references |
| Other providers | Partial | Groq and OpenRouter request adapters and fallback simulated. No live account verification |
| Semantic judge | Partial | Ragas Faithfulness and ContextRelevance objects instantiated. Requires live responses and a separately selected judge |
| Environment | Pending | Target cPanel account, production TLS and PHP limits, physical phones, visual print/PDF inspection, load and restore drills, security and legal review |

## Runbook

Use a clean development copy with PHP 8.2+, Python 3.12 and no live user records. Never run destructive test fixtures against production. The workspace tests create fake accounts and require a database ending in _test. Import database.sql first and export DB_HOST, DB_PORT, DB_NAME, DB_USER and DB_PASSWORD for the test database.

```sh
php bin/setup.php
python3 tests/test_chunks.py
python3 tests/metrics_test.py
python3 tests/concurrency.py
php tests/test.php
python3 tests/api_test.py
GRAPH_PYTHON="$PWD/.venv-graph/bin/python" php tests/test.php
php tests/quota.php
python3 tests/workspace.py
# Install Python Playwright and Chromium on the test machine
python3 -m pip install playwright
python3 -m playwright install chromium
python3 tests/ui.py
UI_TEST=1 python3 tests/workspace.py
php eval/benchmark.php
php eval/benchmark.php --challenge
# With the local EmbeddingGemma endpoint configured
php eval/benchmark.php --embeddinggemma
php eval/compare.php
python3 -m venv .venv-eval
.venv-eval/bin/pip install -r eval/requirements.txt
.venv-eval/bin/python eval/ragas_eval.py
```

## Additional live tests

Use test keys and public challenge examples only. These commands consume external provider quota. Keep all results in var until reviewed. The PHP tool reads .env or process settings. For the Python judge, inject GEMINI_API_KEY and JUDGE_MODEL as environment variables via a secret manager. Choose a supported structured-output judge different from the generator when possible. The adapter uses Google's [OpenAI-compatible endpoint](https://ai.google.dev/gemini-api/docs/openai).

```sh
php bin/live.php --confirm-temporary-write
# After all passages have been indexed
php eval/benchmark.php --pinecone
php eval/live.php --allow-provider-calls
python3 eval/report.py var/live.json
.venv-eval/bin/python eval/ragas_eval.py --input var/live.json
.venv-eval/bin/python eval/judge.py --allow-judge-calls > var/semantic.json
```

Inspect status, provider, steps, citations and mode for every row. Record abstentions, rate limits and vector outages separately. The semantic judge reports counts alongside averages. Missing or failed judgments must not be presented as passes. Never publish user chat logs.

## Reviewer worksheet

For every evaluated response, independently label source correctness, entailment of each claim, missing exceptions, outdated amendments, Nepali clarity and appropriate abstention. A critical contradiction, unsupported deadline, invented authority or ungrounded recommendation blocks release for that workflow. Preserve disagreements for adjudication and report uncertainty with sample size. See [Ragas faithfulness](https://docs.ragas.io/en/stable/concepts/metrics/available_metrics/faithfulness/) and [quoted spans](https://docs.ragas.io/en/stable/quoted_spans_metric/).
