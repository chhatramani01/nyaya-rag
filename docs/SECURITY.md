# Security and operating limits

This release is a private research preview. Public lookup, authenticated casework, private Docker networking and redacted external tests have different exposure. Use synthetic cases until data handling, contracts, legal content and retention have been reviewed.

| Boundary | Enforced controls | Remaining work |
| --- | --- | --- |
| Browser → PHP | POST-only JSON APIs, capped bodies, same-site checks, prepared SQL, CSP, safe text rendering and request limits | Configure HTTPS, edge limits, logging and a proxy suited to the hosting account. Do not trust arbitrary forwarded client IPs. |
| Accounts | Owner-scoped matter queries, strict sessions, CSRF checks, idle expiry, password hashing, invite option, per-plan usage quotas | Add MFA, verified recovery, email verification and independent access review before general sign-up. |
| Private material | Matter titles, payloads and memory are encrypted. Redis excludes workspace chat. | Back up the master secret separately. Account identifiers and operational metadata remain visible to DB administrators. Review backup retention and private session storage. |
| AI | Selection limited to displayed candidate IDs. The web app discards model prose. The CLI audit alone may collect public draft text. No dynamically executed model instructions. | Keyword injection filters are bypassable. Review evidence for ambiguous or omitted conditions. No automatic filing or case predictions. |
| Pinecone | Separate namespaces per embedding method, source ID and category validation, pinned local snapshot | Use separate read and indexing keys. Restrict GitHub access, rotate test keys and verify deletion behavior before changing hosts. |
| Redis | Local or internal network only. Authentication, HMAC keys, authenticated encryption, short expiry, no public port, no persistence in Compose | Redis traffic is not TLS inside the isolated network. Do not expose the endpoint. Rate limits are charged before cache access. |
| Docker | Non-root web process, read-only image, service-specific mounted secrets, dropped app capabilities, limited workers, loopback HTTP | Run behind a hardened TLS proxy. Scan and refresh base images. MySQL, state and secrets require a tested restore. |

## Response plan

If an upstream model starts returning misleading results, disable providers, set VECTOR_MODE=off and leave PUBLIC_AI=0. Restart the PHP process if configuration is cached. Record affected request IDs and corpus revision without storing client text. Preserve audit logs and revoke compromised keys. Restore known-good code and its matching index. Losing APP_SECRET prevents recovery of existing encrypted fields. Perform an encrypted migration before rotating it.

For compromised cache infrastructure disable it, isolate the service, replace its credential and invalidate prior entries. A model-generated draft cannot be published by the application even if the network response contains text pretending to be a system message. The system cannot guarantee that a selected passage answers the question. Always consult the complete official document.

## References

[OWASP AI agent security](https://cheatsheetseries.owasp.org/cheatsheets/AI_Agent_Security_Cheat_Sheet.html) · [Docker Compose secrets](https://docs.docker.com/compose/how-tos/use-secrets/) · [Pinecone document fetch](https://docs.pinecone.io/reference/api/2026-10/data-plane/fetch_documents)
