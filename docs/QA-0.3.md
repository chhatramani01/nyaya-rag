# NyayaRAG 0.3 · Validation record

29 December 2026 · Chhatramani Yadav · Nepal

**Release decision.** Stage the search interface with public generation disabled. Keep collaboration, drafting and generated summaries in an invite-only pilot with synthetic cases. No professional legal review, external security audit or production traffic test has taken place. No production cPanel host or customer data was used.

## What the agent returned

| Live run · 12 questions each | First | Top 5 | MRR@5 | Accepted | Cited target | Median | p95 |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| [0.2 · Dec 28](https://github.com/chhatramani01/nyaya-rag/actions/runs/52306290118/attempts/2) | 7 | 12 | 0.764 | 3 | 3 | 28.44 s | 70.42 s |
| [0.3 · initial](https://github.com/chhatramani01/nyaya-rag/actions/runs/52313998687) | 11 | 12 | 0.958 | 12 | 12 | 1.26 s | 1.69 s |
| [0.3 · prompt update](https://github.com/chhatramani01/nyaya-rag/actions/runs/52463136249) | 11 | 12 | 0.958 | 12 | 12 | 1.38 s | 1.69 s |
| [0.3 · stricter checks · Dec 29](https://github.com/chhatramani01/nyaya-rag/actions/runs/52463994439) | 11 | 12 | 0.958 | 7 | 7 | 0.96 s | 1.67 s |

The [interactive report](../public/evaluation.html) contains the test prompts, exact returned text, source quotations, timings and review notes. It runs from /evaluation.html after deployment. [Frozen results](../eval/v3) contain all four runs. The 0.2 row is a fresh run with the newly configured keys. The earlier [0.2 release record](QA-0.2.md) remains historical.

One annotated provision per prompt. Rank uses the first five distinct units. A missing target contributes zero. The final nDCG@5 was 0.969. The 95th percentile is the slowest of twelve calls. All calls include failed attempts and the review stage when reached. Pauses between test cases are excluded. The revised protocol spaces requests 18 seconds apart, compared with two seconds in the baseline, changes the request budget from 85 to 22 seconds, uses different context and starts with Groq. The changes prevent attributing the end-to-end improvement to any single component.

Each run searched the entire 41,217-passage SQLite corpus. Hosted retrieval used Gemini Embedding 2 at 768 dimensions and Pinecone's document API. The baseline's temporary pool included known targets. All three new pools used up to three local results per prompt plus two probe records, deduplicated to 35 passages. This tests service integration and reranking. It cannot establish full-corpus dense recall. The cleanup check queried the temporary namespace until no matches remained. No production namespace was populated.

## Independent provider requests

All 12 final challenge requests used Groq. The median across all requests was 964 ms and the median for the seven accepted answers was 1,118 ms. Each generation route was tested separately on the same public Article 31 prompt. The client records a timeout as 408 and may use 422 for empty content. Probes are excluded from the twelve scored questions. The hosted setup used Google's gemma-4-31b-it, Groq's openai/gpt-oss-20b and openrouter/free. The optional self-hosted EmbeddingGemma service was outside this live test.

| Route | Attempt codes | Result | Total |
| --- | --- | --- | ---: |
| google | 503, 408 | provider_unavailable | 22.00 s |
| openrouter | 408 | provider_unavailable | 22.00 s |
| groq | 200, 200 | answered | 0.42 s |

## Evidence review

Ragas 0.4.4 on the final 13 accepted claims reported 1.000 quoted span alignment, 1.000 literal quote presence and 0.000 on the fabricated quotation control. Only displayed claims enter the quotation scores. Retrieval uses all twelve questions. The app copies spans from the cited source. This makes a high literal match score expected. It provides no independent assessment of legal interpretation. Model self-review shares the generator's biases. An exact quote can still fail to support a claim.

**Manual inspection of the final answers.** Case 8 makes a material error by applying a family-specific amount to a student and adds an extension condition outside the quote. Case 3 explains the fee basis without identifying the authority asked for. Case 12 adds a claim about crime victims without establishing relevance. Review [all twelve annotations](../eval/v3/review.json). No accepted answer should be assumed legally correct. These findings are why generation remains disabled for the public by default.

Initial failures included an unsupported fee-setting authority, omitted exceptions and a wrong section reference. In the prompt update run, the new filter passed isolated tests but was disconnected from the validator. Replay of that run through the repaired validator suppressed cases 1, 2, 5, 8, 9 and 11. The final run used fresh responses after integration tests. The PHP guard checks selected numeric, reference, authority and exception patterns and can over-reject. The same cases influenced development. New cases should be annotated independently by Nepal-qualified reviewers for sufficiency, current law, contradictory provisions, mixed language and abstention before enabling public AI.

## Full snapshot · local retrieval

| Set | First, 0.2 → 0.3 | Top five, 0.2 → 0.3 | MRR@5, 0.2 → 0.3 | p95 ms, 0.2 → 0.3 |
| --- | --- | --- | --- | --- |
| 30 direct prompts | 30 → 30 | 30 → 30 | 1.000 → 1.000 | 47.08 → 3.95 |
| 12 paraphrases | 3 → 10 | 5 → 12 | .308 → .917 | 70.98 → 5.89 |
| 12 additional prompts | 3 → 7 | 4 → 10 | .278 → .694 | 79.53 → 4.87 |

Three in-process passes on one development machine. Relevance counts use one pass, timings include all three. Additional prompts share topics and are exploratory. The frozen files before.json and after.json include each ranked list. Use your host's own timings for capacity planning.

## Reproduction and QA

The packaged build contains both SQLite files. For a fresh Git checkout first follow the [build guide](CPANEL.md). Run on a staging copy without real customer data.

```sh
php bin/setup.php
php bin/check.php
php tests/test.php
python3 tests/test_chunks.py
python3 tests/metrics_test.py
python3 tests/retrieval.py
python3 tests/concurrency.py
python3 tests/api_test.py
php eval/local.php
python3 eval/publish.py
python3 -m pip install playwright
python3 -m playwright install chromium
python3 tests/ui.py
python3 tests/research_ui.py
```

The local application suite passed 77 PHP checks, chunk and metric checks, the public API contract and three local retrieval sets. Eight workers made 48 concurrent quota attempts and exactly ten succeeded against a limit of ten. Browser checks passed on simulated desktop, tablet and phone widths, including a session with local storage blocked.

**GitHub validation passed.** [Run 52465018528](https://github.com/chhatramani01/nyaya-rag/actions/runs/52465018528) passed on 29 December for the 0.3 application before this documentation update. The 77 checks passed under native PHP and again with LangGraph. The runner rebuilt the corpus, reproduced the HTML report with no diff, passed the fresh MySQL authorization, CSRF, quota, memory, chat, notes, calendar, drafts, subscription and evaluation checks, and completed both browser suites. Generation in the application CI suite used fixtures. The separate live runs above used real provider calls.

The [CI workflow](../.github/workflows/tests.yml) also creates a clean MySQL schema and exercises quotas, accounts, matter isolation, history deletion, draft handling, admin workflows and responsive screens. It checks the optional LangGraph route and compares regenerated results with the committed report. Use its green run for the exact release commit as the acceptance check. The public browser tests exercise search, unit navigation, language switching, bookmarks, mobile layout, privacy and evaluation pages. These checks do not cover every browser, law or question.

For a new measured service run, dispatch the [manual workflow](../.github/workflows/preflight.yml) on trusted main with the diagnostic option off. This consumes external quotas. Save the public step log containing START, READY, PROBE, RESULT and CLEAN lines. Then run the following on a workstation in a separate Python environment.

```sh
python3 -m pip install -r eval/requirements.txt
# Recalculate all four published runs offline
python3 eval/verify.py
# Separately score a new live preflight log
python3 eval/record.py var/public-run.log RUN_ID YYYY-MM-DD
```

Replace RUN_ID with the numeric Actions run ID. Examine var/candidate-scores.json and var/candidate-run.json. Review every claim and failure before publishing updated results. Do not upload customer prompts or secrets.

## Before releasing on a domain

Verify the exact host with tests/host.py, private file boundaries, HTTPS cookies, redirects, quotas, backups and restore. Confirm dataset redistribution and current amendments. Set an invite code and operator contact. Test provider terms and privacy handling with counsel. Budget and index the complete corpus in a fresh versioned namespace, then separately measure held-out retrieval and load before enabling cloud search. Follow [deployment and rollback](CPANEL.md).
