# NyayaRAG · न्याय

**A bilingual legal research workspace for Nepal**
[Chhatramani Yadav](https://chhatramani.com.np/) · [Corpus](https://huggingface.co/datasets/chhatramani/Nepal_Existing_Laws_Corpus_Structured) · [Product brief](docs/PRD.md) · [Deployment](docs/CPANEL.md) · [QA and evaluation](docs/QA.md) · [Architecture](docs/ARCHITECTURE.md) · [API](docs/API.md)

**0.2 · Private pilot.** Public research and authenticated matter management run on PHP and MySQL-compatible hosting. An immutable SQLite FTS5 index covers 696 documents, 33,455 source units and 41,217 overlapping passages from a 20 December 2026 snapshot. Later amendments may be missing. Check each provision against its Ministry source and the Nepal Gazette. Use synthetic cases for the pilot.

![Nepali research page](docs/research.png)

## Where to start

- **Research** — search by Nepali keywords, a provision number or a supported English phrase. Open a result and read the complete text, adjacent units and government source.
- **Workspace** — create matters, use citation-linked chat, opt into per-matter memory, save drafts, take notes and track dated tasks. Review plan requests as an operator.
- **Evaluation** — inspect expected sources, run a manual rank check against your chats and reproduce the retrieval study. The included data represent historical runs.
- **Services** — PHP runs alone by default. Optional LangChain tools and LangGraph route a bounded sequence. An optional EmbeddingGemma 2 service or Google's hosted Gemini Embedding 2 feeds Pinecone. Generation supports Google Gemma 4 31B, Groq and OpenRouter.

## Quick start

Use PHP 8.2+ with curl, mbstring, sodium, sessions, PDO MySQL and PDO SQLite with FTS5 and SQLite 3.35+. Python 3.11+ builds the corpus. The cPanel distribution already includes the compiled index.

```sh
php bin/setup.php
# Source checkout only
python3 bin/corpus.py
# Create a blank database and import database.sql with phpMyAdmin or the MySQL CLI.
# Set DB_NAME, DB_HOST, DB_USER, DB_PASSWORD in .env.
# For local HTTP only, set COOKIE_SECURE=0. Keep 1 on HTTPS.
php -S 127.0.0.1:8000 -t public
```

Visit the root to search or /desk.html to sign up. Without MySQL, public search still works. Do not expose the project root. Never commit .env, database dumps, session files, client documents or provider keys.

## Live integration results

[Recorded run](https://github.com/chhatramani01/nyaya-rag/actions/runs/52306290118) · [Case scores](eval/hosted.json) · [Reproduce offline](docs/QA.md)

The PHP adapter uses the Pinecone 2026-10 document API with a dense field named `embedding`. It checks write counts, filters by category and verifies each source ID against the local snapshot. Google Gemma 4 31B gets one bounded retry on transient errors. A configured Groq or OpenRouter provider can take over on service failure. A rejected claim stays rejected.

| Public questions | Hybrid | Hit@1 | Hit@5 | MRR@5 | Accepted answers | Cited target |
| ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| 12 | 12/12 | 5/12 | 12/12 | 0.625 | 0/12 | 0/12 |

Both runs used the complete local keyword index and a temporary pool of 29 vectors seeded with known targets and distractors. Both verified cleanup. All 12 requests ended with a provider outage before an answer could be verified. Keep online generation disabled until a repeat run succeeds. The runner had no Groq or OpenRouter key. Both alternate routes passed simulated transport tests only.

A separate [diagnostic](docs/QA.md#separate-generation-diagnostic) accepted 1/12 responses with exact quotation checks while query rewriting and model self-review were disabled. It is excluded from the full pipeline figures.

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
python3 eval/replay.py
php eval/benchmark.php
php eval/benchmark.php --challenge
```

For deployment, provider setup, the full MySQL/browser tests and the Ragas command, read the linked guides. The GitHub preflight is a separate, manually triggered service check. A passing preflight does not validate legal reasoning.

## Attribution

Corpus curated by Chhatramani Yadav from Ministry of Law, Justice and Parliamentary Affairs materials. Its license field is “other”. Review source rights before public redistribution. Keep the compiled index and raw inputs out of Git. Inter and Noto Sans Devanagari are bundled with their OFL notices. Model weights are fetched separately under their respective terms. No code license has been selected for this private project.
