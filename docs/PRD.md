# NyayaRAG · Product requirements

**Owner** Chhatramani Yadav · **Release** 0.4, research preview · **Audience** Nepal

## Release scope

The new default returns exact Nepali passages selected by an AI model. Editorial notes cover a limited set of frequently misunderstood provisions. Free-form draft answers stay out of application responses. The English interface accepts English questions and preserves the original Nepali quotation. The new evaluation screen labels unverified drafts and reports errors and safe abstentions separately. The authenticated workspace bypasses the optional Redis prompt cache.

## Product decision

A practitioner should be able to take a question from a client conference, find a provision, inspect its wording, and carry a traceable reference into a working document. Each matter is a private workspace belonging to one account. Students and citizens can search without signing in.

### Outcomes and release gates

| Outcome | Pilot acceptance | Before offering a paid service |
| --- | --- | --- |
| Reproducible retrieval | Publish corpus revision, query text, target ID and per-query ranks | Blind bilingual review on a separate set, stratified by law family and exceptions |
| Verifiable answers | Numbered sources open the full unit. Invalid or absent quotes suppress the answer | Lawyer-reviewed support, scope, amendment status, incomplete exceptions and dangerous omissions |
| Confidentiality | Owner-constrained queries, session checks, encrypted payloads, deliberate external processing | Privacy impact assessment, independent security test, deletion and recovery drills, approved data processors |
| Practical reliability | Offline search, explicit provider failure, bounded calls, resumable indexing | Actual shared-host load and restore tests, outage alerts, measured service targets |
| Commercial readiness | Free and operator-granted Pro entitlements, monthly allowance | Verified billing, reconciliation, cancellation and support policies before charging anyone |

## Primary journeys

1. **Researcher.** Ask in Nepali or English, narrow by source family and compare an excerpt against its full text. Numbers inferred from the underlying document receive an asterisk. Public search works without model credentials.
2. **Lawyer.** Start an anonymized matter, save questions and open citations from the transcript. Switch cases without carrying context across them. Enable memory only when desired. Remove an entry, clear chat and memory together or delete the matter.
3. **Associate.** Create a notice, agreement, application, case brief, hearing brief or evidence register. Add parties and facts. Inspect references from the latest search. Use wording checks, edit, save, export RTF or text, or print to PDF. These are editable outlines requiring review. They do not verify statutory compliance or court formatting.
4. **Organizer.** Keep a dated checklist and notes, mark tasks complete or reopen them. Dates are Gregorian and supplied manually. No legal deadline calculation, reminders or filings.
5. **Operator.** Review upgrade requests and set or clear expiry after an external agreement. Plans are per account. No automatic payments. Administrators see subscription records and cannot browse client text through the admin endpoint.
6. **Evaluator.** Review the fixed challenge pool, inspect expected provisions, and enter an expected ID for a chat response. Distinguish the rank of the right source from the accuracy of an answer citing it.

## Rules and limits

The interface defaults to Nepali. English labels and queries are supported. Statutes retain their source language. No claim of official translation, current validity or legal advice. Search by title in Nepali for best lexical results. No model has tools for sending email, filing papers, executing code, modifying a plan or accessing a different matter.

Free provides up to five matters and 20 online chat attempts per UTC month. Pro provides up to 100 and 500 attempts. An operator can change the allowances. A separate site-wide cap defaults to 100 online attempts per UTC day. These are pilot configuration choices. No price or payment provider is assumed.

Memory defaults off. The server keeps chat history separately. Enabling memory supplies the note and up to two preceding questions from this matter. It does not train a model or build a profile across matters. Users choose AI for each message. Public online generation is disabled when the SaaS database is configured.

## Deferred work and risks

Multi-user firms, document uploads, OCR on client materials, judgments, active-law versioning, judicial prediction, court-form certification, account recovery, verified email, MFA and online payments are outside this pilot. Correct extraction failures at the source and rebuild the index. Actively monitor attempted cross-account access, unsupported claims and failed citations without recording live user text in telemetry.

Before general availability, target at least 200 independently authored questions with two Nepali legal reviewers and adjudication. Include unanswerable examples and conflicting amendments. Set release thresholds with the reviewers before measuring results. Record regressions by language and source type. Never tune against the final test split.
