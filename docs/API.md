# HTTP interface

All requests are same-origin POST with application/json. Responses and errors are JSON with no-store. Do not send passwords in query strings or record bodies in access logs.

## Changes in 0.4

An answered response includes method=model_selected for a verbatim extract or method=editorial for a manually written note. In the former, claims[].text and claims[].quote are identical. English prompts can return a Nepali excerpt. A withheld answer has no claims. Policy blocks return guard=safety or scope and no sources. A missing article never falls back to a different article. The cache flag can be hit or miss on eligible public requests. Request limits still apply. Cache hits omit upstream timings. Raw draft text is never part of a public API or stored workspace answer.

## Public api.php

| op | Input | Response |
| --- | --- | --- |
| info | none | Snapshot totals, public provider availability and timeout in seconds |
| ask | question (2–600 characters), category, lang (ne or en), online Boolean | sources, mode, steps, engine, claims, provider, status, ms |
| laws | none | Document titles and unit counts |
| contents | doc | Ordered provision headings |
| unit | uid | Full text, source URL, inferred number marker, previous and next IDs |

Use an empty category for all sources, or constitution, act, rules, ordinance, procedure, directive or records. Set API_TOKEN only for an API-only deployment with a server-side bearer client. Online public requests require PUBLIC_AI=1 or a valid configured API token on a host without MySQL. With MySQL enabled, use authenticated chat for online requests. The exact mode looks up a constitutional article by number locally. retrieval_ms times the initial search. timings contains aggregate HTTP milliseconds for each service type.

```sh
curl -H 'Content-Type: application/json' --data '{"op":"ask","question":"धारा ३१","lang":"ne","online":false}' http://127.0.0.1:8000/api.php
```

Each claim's source is one-based and indexes the returned sources. Use uid to open the whole provision. Always show status and mode. A result may be sources_only, no_sources, unverified, provider_unavailable or answered. A vector outage can yield a legitimate lexical fallback.

## Private desk-api.php

Send {"op":"boot"} to begin. Boot includes the web pipeline timeout in seconds. Retain the cookie and use the returned csrf value in X-CSRF-Token on every subsequent mutation and read. Boot again after authentication or logout. Never cache authenticated pages or responses through a CDN.

| Flow | Operations and fields |
| --- | --- |
| Account | signup with email, password, invite if required. login with email and password. logout. erase_account with password permanently removes a non-admin account and associated records |
| Matters | list, create with title, open or delete with matter ID |
| Chat | chat with matter, question, lang, category, online |
| Memory | memory with matter, text, remember. clear removes chat and memory |
| Entries | save with matter, kind, title, text, date for task. edit with matter, entry, title, text. toggle and remove with matter and entry |
| Subscription | upgrade, admin, plan with user and until in YYYY-MM-DD or blank |
| Evidence | evaluation returns the pilot's recorded metrics |

Authentication failures use 401, state or privilege checks 403, missing or foreign records 404, conflicts 409, input errors 400/413/415/422, limits 429 and infrastructure errors 503. Keep request_id for debugging. The UI loads the latest 100 entries per matter. Plan management currently lists up to 250 users, new requests first.
