# NyayaRAG · न्याय

**A bilingual legal research workspace for Nepal**
[Chhatramani Yadav](https://chhatramani.com.np/) · [Corpus](https://huggingface.co/datasets/chhatramani/Nepal_Existing_Laws_Corpus_Structured) · [Product brief](docs/PRD.md) · [Deployment](docs/CPANEL.md) · [QA and evaluation](docs/QA.md) · [Architecture](docs/ARCHITECTURE.md) · [API](docs/API.md)

**0.3 · Research preview.** Public research and authenticated matter management run on PHP and MySQL-compatible hosting. An immutable SQLite FTS5 index covers 696 documents, 33,455 source units and 41,217 overlapping passages from a 20 December 2026 snapshot. Later amendments may be missing. Check each provision against its Ministry source and the Nepal Gazette. Use synthetic cases for the pilot.

![Nepali research page](docs/research.png)

## Where to start

- **Research** — search by Nepali keywords, a provision number or a supported English phrase. Open a result and read the complete text, adjacent units and government source.
- **Workspace** — create matters, use citation-linked chat, opt into per-matter memory, save drafts, take notes and track dated tasks. Review plan requests as an operator.
- **Evaluation** — inspect expected sources, run a manual rank check against your chats and reproduce the retrieval study. Open /evaluation.html for real prompts, model outputs, cited passages and review notes from four runs.
- **Services** — PHP runs alone by default. Optional LangChain tools and LangGraph route a bounded sequence. An optional EmbeddingGemma 2 service or Google's hosted Gemini Embedding 2 feeds Pinecone. Generation supports Google Gemma 4 31B, Groq and OpenRouter.

## Quick start

Use PHP 8.2+ with curl, mbstring, sodium, sessions, PDO MySQL and PDO SQLite with FTS5 and SQLite 3.35+. Python 3.11+ builds the corpus. The cPanel distribution already includes the compiled index.

```sh
php bin/setup.php
# Source checkout only
python3 bin/corpus.py
python3 bin/accelerate.py
# Create a blank database and import database.sql with phpMyAdmin or the MySQL CLI.
# Set DB_NAME, DB_HOST, DB_USER, DB_PASSWORD in .env.
php bin/check.php
# For local HTTP only, set COOKIE_SECURE=0. Keep 1 on HTTPS.
php -S 127.0.0.1:8000 -t public
```

Visit the root to search or /desk.html to sign up. Search works without MySQL. Leave PUBLIC_AI=0, PROVIDERS empty and VECTOR_MODE=off for local search on the server. Set INVITE_CODE before exposing the workspace. Do not expose the project root. Never commit .env, database dumps, session files, client documents or provider keys.

## Retrieval and live evaluation

[Question-level report](public/evaluation.html) · [Scores](eval/v3/live-scores.json) · [Outputs](eval/v3/live-run.json) · [QA and reproducibility](docs/QA.md)

| Live run · 12 questions each | First | Top 5 | MRR@5 | Accepted | Cited target | Median | p95 |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| [0.2 · Dec 28](https://github.com/chhatramani01/nyaya-rag/actions/runs/52306290118/attempts/2) | 7 | 12 | 0.764 | 3 | 3 | 28.44 s | 70.42 s |
| [0.3 · initial](https://github.com/chhatramani01/nyaya-rag/actions/runs/52313998687) | 11 | 12 | 0.958 | 12 | 12 | 1.26 s | 1.69 s |
| [0.3 · prompt update](https://github.com/chhatramani01/nyaya-rag/actions/runs/52463136249) | 11 | 12 | 0.958 | 12 | 12 | 1.38 s | 1.69 s |
| [0.3 · stricter checks · Dec 29](https://github.com/chhatramani01/nyaya-rag/actions/runs/52463994439) | 11 | 12 | 0.958 | 7 | 7 | 0.96 s | 1.67 s |

The revised lexical index raised local top-five hits from 5 to 12 on the 12 paraphrases. Local p95 fell from 70.98 to 5.89 ms. A second set of 12 related questions improved from 4 to 10 top-five hits. Timings exclude the network.

Live runs used the complete local corpus with small temporary Pinecone pools of 29 or 35 passages. All four verified cleanup. Groq ran first in the revised tests, followed by OpenRouter and Google on service failures. Earlier outputs missed important conditions even with exact quotations. The last run applies stricter checks before accepting a response. The tests do not measure legal accuracy or full-index cloud recall. Keep generation in a supervised trial.

### What a returned citation means

The [final provider probes](eval/v3/live-scores.json) asked each model the same question using Article 31. Groq responded in 416 ms. OpenRouter timed out after passing the previous run. The Google generation service returned 503, then timed out on retry. Google embedding requests succeeded for all 12 challenge questions.

> **Question** · आधारभूत शिक्षामा पहुँचको हक कसलाई छ?
>
> **Groq output** · प्रत्येक नागरिकलाई आधारभूत शिक्षामा पहुँचको हक हुनेछ ।
>
> **Cited text** · (१) प्रत्येक नागरिकलाई आधारभूत शिक्षामा पहुँचको हक हुनेछ ।

This probe is separate from the scored cases. In the scored set, all 13 quotations matched their passages. The answer to the study-visa question still applied a family-specific amount to the student. See [the case reviews](eval/v3/review.json) before using any generated response. Run `python3 eval/verify.py` after installing the evaluation requirements to recompute the four recorded scores from the pinned corpus.

## Earlier local retrieval comparison

The same 12 paraphrases were scored against the same six-document pool with category filters. One target per question. No live hosted generation was involved.

| Candidate ranking | Hit@1 | Hit@5 | MRR@5 |
| --- | ---: | ---: | ---: |
| BM25 | 4/12 | 5/12 | .375 |
| EmbeddingGemma 2 | 6/12 | 11/12 | .667 |
| Reciprocal rank fusion | 6/12 | 12/12 | .665 |

Fusion recovered one additional target in the top five. The dense model had slightly higher reciprocal rank. The small, selected pool makes broad conclusions unsafe. See [per-question ranks](eval/comparison.json) and [limitations](docs/QA.md).

## Reproduce

```sh
php tests/test.php
python3 tests/api_test.py
python3 tests/test_chunks.py
python3 tests/metrics_test.py
python3 tests/concurrency.py
python3 eval/publish.py
php eval/local.php
php eval/benchmark.php
php eval/benchmark.php --challenge
```

For deployment, provider setup, the full MySQL/browser tests and the Ragas command, read the linked guides. The GitHub preflight is a separate, manually triggered service check. A passing preflight does not validate legal reasoning.

## Attribution

Corpus curated by Chhatramani Yadav from Ministry of Law, Justice and Parliamentary Affairs materials. Its license field is “other”. Review source rights before public redistribution. Keep the compiled index and raw inputs out of Git. Inter and Noto Sans Devanagari are bundled with their OFL notices. Model weights are fetched separately under their respective terms. No code license has been selected for this private project.
