# NyayaRAG · न्याय

**A bilingual legal research workspace for Nepal**
[Chhatramani Yadav](https://chhatramani.com.np/) · [Corpus](https://huggingface.co/datasets/chhatramani/Nepal_Existing_Laws_Corpus_Structured) · [Product brief](docs/PRD.md) · [Deployment](docs/CPANEL.md) · [QA and evaluation](docs/QA.md) · [Architecture](docs/ARCHITECTURE.md) · [API](docs/API.md) · [Docker](docs/CONTAINERS.md) · [Security](docs/SECURITY.md)

**0.4 · Private research preview.** Public research and authenticated matter management run on PHP and MySQL-compatible hosting. An immutable SQLite FTS5 index covers 696 documents, 33,455 source units and 41,217 overlapping passages from a 20 December 2026 snapshot. Later amendments may be missing. Check each provision against its Ministry source and the Nepal Gazette. Use synthetic cases for the pilot.

![Nepali research page](docs/research.png)

## Where to start

- **Research** — search by Nepali keywords, a provision number or a supported English phrase. Open a result and read the complete text, adjacent units and government source.
- **Workspace** — create matters, use citation-linked chat, opt into per-matter memory, save drafts, take notes and track dated tasks. Review plan requests as an operator.
- **Evaluation** — inspect expected sources, run a manual rank check against your chats and reproduce the retrieval study. Open /benchmark.html for 100 new bilingual questions, original answers, retries and model grades. The earlier report remains at /evaluation.html.
- **Services** — PHP runs alone by default. Optional LangChain tools and LangGraph route a bounded sequence. The complete Pinecone index uses RI1, a 768-dimensional random projection of term and passage features. Google and EmbeddingGemma options use separate namespaces. Generation supports Google Gemma 4 31B, Groq and OpenRouter.

## Evidence before advice

For “Which constitutional provision recognises a right to food?”, the model wrote “Each citizen has a right to food.” The draft missed the requested provision. This release limits the model to selecting a retrieved passage for display. Users can read the exact Nepali excerpt, open the full provision, and verify its official source. Twelve earlier questions have separately authored bilingual notes guarded by source ID and wording. Incomplete evidence and outages leave search results available.

[100 prompts and targets](eval/v4/questions.tsv) · [Initial results](eval/v4/scores.json) · [Recovery](eval/v4/recheck.json) · [DeepEval and Ragas](eval/v4/judges.json) · [How to reproduce](docs/MEASUREMENT.md)

The full Pinecone [index audit](https://github.com/chhatramani01/nyaya-rag/actions/runs/52470876053) verified 41,217 IDs and their provision and category metadata. Hosted Gemini embeddings reached 720 records before a quota limit. Keep that separate namespace disabled. No third-party embedding key is needed for RI1. The deployment guide explains how to connect to the existing private index.

Results below use an annotated development set with category hints. All counts use one target per question. The final retrieval changes benefited from seeing these prompts.

| Search method | First | Top five | Questions |
| --- | ---: | ---: | ---: |
| Local 0.3 | 41 | 56 | 90 |
| Projected vectors only, local exact scan | 64 | 83 | 90 |
| Initial live hybrid and direct lookup | 76 | 85 | 90 |
| Local 0.4 tuned | 84 | 90 | 90 |
| Live recheck | 82 | 90 | 90 |

The [initial run](https://github.com/chhatramani01/nyaya-rag/actions/runs/52470108900) returned 61 answers. Sixty matched the provision and marked phrase. Ten of ten guard cases returned the intended refusal. The [recovery run](https://github.com/chhatramani01/nyaya-rag/actions/runs/52473787808) requested fresh generation only for the 30 initial misses. It recovered 27 of 30 on that attempt. The final three recovered with GPT-OSS 120B after another rate limit on Qwen. DeepEval and Ragas judged ten unpublished drafts. See [QA](docs/QA.md) for denominators and limitations. No lawyer has certified legal accuracy.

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

### Before inviting users

Restrict the web root to public/. Keep credentials in server-only files and use a separate read key for Pinecone. The invitation-only trial requires TLS, tested backups and an operator. Private chats bypass the shared cache. See [security limits](docs/SECURITY.md) and [testing instructions](docs/MEASUREMENT.md). For previous benchmarks see the [0.3 archive](docs/QA-0.3.md).

## Attribution

Corpus curated by Chhatramani Yadav from Ministry of Law, Justice and Parliamentary Affairs materials. Its license field is “other”. Review source rights before public redistribution. Keep the compiled index and raw inputs out of Git. Inter and Noto Sans Devanagari are bundled with their OFL notices. Model weights are fetched separately under their respective terms. No code license has been selected for this private project.
