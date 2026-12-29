# System architecture · 0.4

```mermaid
flowchart TD
  U[Browser] --> P[PHP API and request limits]
  P --> M[(MySQL private workspace)]
  P --> G{Scope and safety}
  G -->|Blocked| H[No answer]
  G -->|Public research| C{Redis result}
  C -->|Hit| R[Source viewer]
  C -->|Miss| F[PHP or LangGraph]
  G -->|Private workspace| F
  F --> L[Indexed lexical search]
  F --> E[RI1 query projection]
  E --> V[(Pinecone documents)]
  L --> I[Merge and hydrate sources]
  V --> I
  I --> A{Source note available}
  A -->|Yes| R
  A -->|No| S[Model selects a passage]
  S --> X{Valid selection}
  X -->|Yes| R
  X -->|No| H
```

## Source integrity and privacy

The default public service provides offline research. A private workspace can send opt-in requests to approved model processors. Redis is optional and limited to public API research. The cache key is an HMAC over the exact prompt, language, category, online flag, corpus revision, policy, model, provider and retrieval configuration. Results carry an authenticated expiry with a 15-minute maximum. They are encrypted with a per-key secretbox key. Corrupt data, Redis downtime and timeouts fall back to live work. No fuzzy prompt matching or cross-account reuse. Bump the policy version in cacheIdentity when the prompt or corpus changes. Provider prompt billing is independent.

The guard blocks selected injection and out-of-domain patterns. It is deliberately narrow. The model has no write tools, arbitrary network access or SQL. It sees a shortlist, returning an integer evidence choice and a draft. PHP checks the choice against the supplied keys. The web application drops model-authored prose and copies the selected source directly from the immutable database. The CLI can separately record drafts for public test cases. A zero or invalid choice yields no answer. Full text is a click away. For long materials an excerpt can end mid-clause. Scope, amendments and exception handling still need legal review.

The 12 editorial notes are attached to specific provisions. The gate requires a topic match, a top-three retrieved source, the first chunk and an exact wording marker. A note is human-readable material written during development, without independent lawyer sign-off. It cannot replace review of the full provision. Never score these notes as out-of-sample model improvements.

## Index and performance

The verified serving namespace is nyaya-v4-ri1-2149d57ac280. RI1 is a 768-dimensional projection built with random indexing over field-weighted lexical postings. Each token has a deterministic signed projection and adds a weighted sum of its passage context projections. The document vector combines token vectors with capped term weights and inverse document frequency. The PHP side reconstructs the token vectors and normalizes the query without a separate embedding host. This encoder is specific to the current corpus and tokenizer. It does not share a coordinate space with a neural embedding model. It is less suited to vocabulary absent from the index.

The corpus contains 696 documents, 33,455 source units and 41,217 passages. Both RI1 and the optional Gemini encoder use Pinecone's document API. Metadata includes provision ID and category. Full fetched ID coverage and checks of three self-queries are operational checks. They do not measure semantic recall. The Gemini path is separately namespaced and incomplete. Use bin/populate.py --write only with sufficient quota. For RI1 reproduction install NumPy and SciPy and run bin/project.py locally to build a diagnostic matrix, or pass --write for a resumable upload. Only missing IDs are written. Use a new prefix and encoder version for any changed embedding recipe. The recovery path rejects existing IDs with conflicting metadata. It does not validate every vector value.

Named-law queries resolve a document title and filter candidate passages. Precomputed lower and upper row IDs limit SQLite FTS5 scans. The query still verifies title, category and any requested section. The new public benchmark supplies category filters. The 0.4 final range filter was replayed locally on all positive cases before packaging.

## Historical 0.3 design
The optional read-only SQLite index in var/retrieval.sqlite stores the top 400 posting weights per token per category. Build it from the pinned FTS5 instance vocabulary. Term frequency in each passage is length-normalized and saturated. Heading and law matches add 3.3 and 1.65 respectively. Lookup weights the results by clipped inverse document frequency and distinct term coverage. The server hydrates only the best 40 chunk IDs. Very common terms may miss a candidate beyond the per-category cutoff. A missing or mismatched index falls back to the earlier FTS query. Numbered Constitution lookups skip remote embeddings. The Nepali and English dictionary and topic rules are visible in src/search.php and do not use expected IDs.

Weighted reciprocal rank fusion gives the first list weight 1 and the second 0.85 with rank offset 8. Rewrite is limited to sparse English signals, short follow-ups and missing results. The first three passages after expansion are split into numbered spans on newlines, sentence boundaries and a 500-character cap. A model can cite the span index. PHP restores the exact quote and rejects unknown spans or disagreeing text. Verbatim quotes from the older format are still accepted if present. The reviewer sees the cited sources and original question. Self-review can miss relevant exceptions in other passages. The user can inspect all six candidates.

Before accepting a generated response, PHP also applies a narrow set of conservative checks for invented digits and references, list headings used alone, unsupported authority names and dropped qualifications. These checks operate on the cited text. They can reject a correct paraphrase or miss a material omission. A rejection returns the original search results. The release keeps public AI opt-in and lets the operator restrict the workspace with an invitation code.

## Earlier design choices

- **Source identity.** The [dataset](https://huggingface.co/datasets/chhatramani/Nepal_Existing_Laws_Corpus_Structured) is pinned to revision 2149d57ac280cdac87393b51a77f1c3d4ad263ee. The builder verifies the all.jsonl digest, unique IDs, count and FTS integrity before atomic replacement. Passage positions count Unicode code points. Chunk length is at most 1,400 with 160 overlap. Prefer newlines, sentence endings and whitespace. Never cross unit boundaries. A long clause can still be divided.
- **Nepali retrieval.** [SQLite FTS5](https://www.sqlite.org/fts5.html) retains combining marks using L*, N* and M*. Normalize Devanagari digits for provision lookup. A small English glossary and Nepali suffix rules help lexical coverage. For broad questions, title and heading matches rerank the first 40 candidates. Explicit Constitution numbers bypass term matching.
- **Hybrid search.** [Reciprocal rank fusion](https://cormack.uwaterloo.ca/cormack/cormacksigir09-rrf.pdf) in the original 0.2 comparison sums 1/(60 + one-based rank). It combines unlike scoring scales without calibration. The actual service combines up to 40 lexical and 30 vector candidates, limits repeated units and returns six passages. Test alternate fusion constants against independent data before changing defaults.
- **Tools and agency.** The [LangChain quickstart](https://docs.langchain.com/oss/python/langchain/quickstart) and [LangGraph routing guide](https://docs.langchain.com/oss/python/langgraph/workflows-agents) informed a bounded implementation. The local Python process receives Boolean flags and requests predefined steps over a pipe. PHP retains credentials, permissions, SQL and HTTP. The model may propose a Nepali search string on sparse English queries, short follow-ups or missing results. An explicit provision number avoids rewriting. One retry is fused with the first pass. A long top section triggers up to two additional passages, prioritizing exception markers. This heuristic does not resolve all cross-referenced laws.
- **Generation.** [Gemma 4 31B](https://ai.google.dev/gemma/docs/core/gemma_on_gemini_api) uses the Google REST endpoint. [Groq](https://console.groq.com/docs/openai) and [OpenRouter](https://openrouter.ai/docs/api/reference/overview) use chat completions. Providers are selected server-side. Failover follows operator opt-in order on service failure. Unsupported claims do not trigger a search for a more agreeable provider. Five claims maximum. Each must point to a real source with an exact 12–500 character substring. With review enabled a second call to the same model can veto the whole answer. This is correlated self-review. It cannot certify entailment.
- **Embeddings.** [EmbeddingGemma 2](https://developers.googleblog.com/embeddinggemma-2-the-developer-guide/) runs on the included separate Python service in text-only mode. [Gemini Embedding 2](https://ai.google.dev/gemini-api/docs/embeddings) is a distinct Google API model. Both use 768 dimensions and asymmetric prompts. Separate namespaces prevent intermixing. [Pinecone document searches](https://docs.pinecone.io/reference/api/2026-10/data-plane/search_documents) return chunk identifiers. The application hydrates source text from its immutable database and rejects missing IDs or mismatched source identifiers. Indexing uses idempotent [upserts](https://docs.pinecone.io/reference/api/2026-10/data-plane/upsert_documents). A namespace includes the model and corpus revision. Change the prefix after any chunking, model or prompt change.
- **Why a secondary reviewer.** Legal RAG research documents groundedness and correctness failures even when sources are available. See [Magesh et al.](https://arxiv.org/abs/2405.20362) and the [Ragas quoted spans definition](https://docs.ragas.io/en/stable/quoted_spans_metric/). Their results do not establish accuracy in Nepal.

## Threat model and operations

Treat corpus text, user input and model output as untrusted. Fixed provider URLs, validated hosts, prepared SQL, escaped DOM text, a source URL allowlist, no general-purpose agent tools and exact quote checks limit exposure. See [OWASP prompt injection](https://cheatsheetseries.owasp.org/cheatsheets/LLM_Prompt_Injection_Prevention_Cheat_Sheet.html) and [tenant isolation](https://cheatsheetseries.owasp.org/cheatsheets/Multi_Tenant_Security_Cheat_Sheet.html).

One account is one tenant. Entries inherit ownership through their matter. Every private operation checks the owner using the authenticated session. Password hashes use PHP PASSWORD_DEFAULT. Matter titles, memory and entry payloads use libsodium secretbox with random nonces and per-owner keys derived from APP_SECRET. This protects stored fields against a database-only leak. It is not end-to-end encryption. Email, IDs, due dates, plan state, timestamps, categories of entries and usage counters remain visible to database operators.

The PHP session cookie is HttpOnly, SameSite Lax and secure by default. Session IDs rotate on authentication. POST requires JSON and a CSRF header after boot. Idle timeout is 30 minutes or the host's shorter session lifetime. SQLite rate buckets use HMAC of the connection IP and atomic updates. Do not trust arbitrary forwarding headers. Set real remote addresses at your proxy. This implementation assumes a single host with local file locking. Distribute counters and sessions before scaling horizontally.

When AI is selected, configured providers may receive questions, enabled context and passages. Embedding services receive query text, Pinecone receives vectors and IDs, and the selected model sees extracted passages. Free routers may select downstream providers dynamically. Disable them for sensitive work. Audit access logs, server backups, processor retention, consent and data transfers before accepting client files. Review the Privacy Act with Nepali counsel via the [Nepal Law Commission](https://lawcommission.gov.np/). No compliance certification is implied.
