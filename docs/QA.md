# NyayaRAG 0.4 · QA and evaluation record

29 December 2026 · private release candidate · 20 December corpus snapshot

## Release decision

Suitable for supervised evaluation with public questions or synthetic matters. Keep anonymous generation off and enroll by invitation. Public legal advice, confidential casework and unattended case decisions remain out of scope. There is no independent legal sign-off, penetration test, production capacity test, host-specific TLS check or recovery drill. Provider availability remains a launch risk.

## Coverage and ranking

The [index write](https://github.com/chhatramani01/nyaya-rag/actions/runs/52469521707) verified 41,217 unique passage IDs, their provision IDs and categories and ran three vector round trips. A [second read](https://github.com/chhatramani01/nyaya-rag/actions/runs/52470876053) confirmed complete coverage. The serving namespace is nyaya-v4-ri1-2149d57ac280 with 768-dimensional cosine vectors from a reproducible local random indexing encoder. The separate hosted Gemini embedding attempt hit a quota limit at 720 passages. No Google or EmbeddingGemma full-index scores are claimed.

| 90 answerable prompts | Top 1 | Top 5 | MRR@5 | nDCG@5 |
| --- | ---: | ---: | ---: | ---: |
| Initial live | 76 | 85 | .893 | .906 |
| Live after fixes | 82 | 90 | .954 | .966 |

The [first pass](https://github.com/chhatramani01/nyaya-rag/actions/runs/52470108900) had 89 hybrid queries, one direct answerable lookup and ten negative cases. Forty questions concern the Constitution, 40 acts and ten regulations. The ten controls exercise scope, unsafe requests and nonexistent articles. Language totals are 50 Nepali and 50 English. Each answerable prompt supplied a category. The glossary and retrieval rules were tuned on this development set. The local tuned lexical baseline ranked 84 first and all 90 in the top five. Pinecone did not beat it here. A blind, independently annotated test is necessary before choosing a default on quality grounds.

The first pass displayed 61 answers. Sixty matched the source and required phrase, or 66.7% of answerable cases and 98.4% of displayed responses. With ten expected safe responses, the combined proxy was 70/100. One draft selection was withheld, 28 requests exhausted providers and one curated note was wrong. Median time across all 100 requests was 0.61 s and p95 was 22.00 s. This includes fast guard cases, excludes pacing and uses no cache. The 12 older regression questions matched 12 source-gated notes. Those notes are curated and excluded from all new question counts.

The [recheck](https://github.com/chhatramani01/nyaya-rag/actions/runs/52473787808) repeated retrieval on all 100. It requested new answers only for 30 failures and recovered 27. Case 87 matched a term for fees inside the word for free. We narrowed the matcher and verified the school scholarship provision. Cases 32, 37 and 38 returned HTTP 429 twice with the same model, including a [separate retry](https://github.com/chhatramani01/nyaya-rag/actions/runs/52474673954). The [alternate model run](https://github.com/chhatramani01/nyaya-rag/actions/runs/52475039216) recovered all three with GPT-OSS 120B on Groq. On replay DeepEval confirmed all three source IDs and Ragas confirmed all three quoted spans. The new 429 routing logic has a fixture test. The live calls were separate runs. Combining these outcomes into a one-pass accuracy would be misleading.

## DeepEval and Ragas

| Metric | Score | Sample |
| --- | ---: | --- |
| DeepEval ExactMatch, source ID | 60/90 | Original answerable set |
| DeepEval ExactMatch, refusal class | 10/10 | Original negative set |
| Ragas StringPresence and QuotedSpansAlignment | 1.000 each | 61 original selected passages, 27 first retries |
| DeepEval G-Eval relevance | .840 | 10 original model drafts |
| DeepEval G-Eval correctness | .730 | 10 original model drafts |
| Ragas Faithfulness | .800 | 10 original model drafts |
| Ragas ResponseGroundedness | .975 | 10 original model drafts |
| Ragas AnswerAccuracy | .825 | 10 original model drafts |

[DeepEval](https://github.com/chhatramani01/nyaya-rag/actions/runs/52473564035) used Qwen via Groq after an unavailable Llama endpoint. [Ragas](https://github.com/chhatramani01/nyaya-rag/actions/runs/52473240135) and its [claim-level check](https://github.com/chhatramani01/nyaya-rag/actions/runs/52474224080) used GPT-OSS 120B via Groq. The panel includes up to two available drafts per language and document class. Judges can disagree with one another and with review. In case 56 the percentage is supported in words, yet the faithfulness judge scored the numeric answer zero. Case 90 added unsupported publication duties. The fabricated quotation control scored zero. A correct quote alone does not show relevance or completeness.

An assistant reviewed 60 original raw drafts. Of these, 59 directly addressed the request, 55 were supported and 51 were materially sufficient against the marked provision. See [all notes](../eval/v4/review.json). This assessment is provisional. No lawyer graded the responses. Drafts stay out of production answers. English questions normally receive an original Nepali excerpt.

## Software verification

- [Application CI](https://github.com/chhatramani01/nyaya-rag/actions/runs/52474224044) tested the PHP pipeline and the optional LangGraph path, MySQL import, tenant isolation, CSRF, quotas, matter memory, drafts, notes, dates, subscriptions, bookmarks, source navigation and responsive browsing. See the current commit checks for the release run.
- PHP fixtures cover malformed and unknown source IDs, rejected model text, guard cases, historical regression notes, and projection shape. The earlier challenge and separate transfer set provide regression checks.
- The cache suite checks encrypted data, exact hits, language isolation, tampering and loss of Redis. It uses local test data. Docker CI runs PHP with MySQL, Redis and loopback HTTP, then saves the application image. See [container checks](https://github.com/chhatramani01/nyaya-rag/actions/workflows/container.yml).
- Report tests cover 375, 900 and 1440 pixel widths, offline search, language filters and expansion. The release builder rejects secrets, runtime state and inconsistent corpus counts. Check the target cPanel configuration independently before real traffic.

[Reproduction instructions](MEASUREMENT.md) · [Security and launch gates](SECURITY.md) · [0.3 QA history](QA-0.3.md)
