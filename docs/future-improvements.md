# Future improvements and what this prototype leaves out

This prototype covers one creator, Nova, with synthetic data and a simulated checkout. Persona chat, safety, the natural
offer, human handoff and the metrics dashboard are complete.

This document lists what was **not** built, and why. It has three parts:

1. **Features that are descoped or only partly built** (§1), with the design for the next product steps (§2).
2. **What a production chat product generally needs** that a prototype leaves out on purpose (§3). These are standard
   production practice; where platform policy or common practice calls for them, that's stated.
3. **A suggested order of work** (§4).

Each item gives today's state, what's missing, the proposed approach and a rough size. The sizes are: S = up to 2 days,
M = up to 2 weeks, L = more than 2 weeks.

---

## 1. Features that are descoped or partly built

| Feature | Description | Status | Why | What's missing | Proposed approach | Size |
|---|---|---|---|---|---|---|
| Private members flow | An optional members-only area: a separate authenticated thread after eligibility and opt-in checks | **descoped** | optional; out of scope for the prototype; it needs legal and compliance validation before real use | the whole flow | see §2 | L |
| Extra dashboard measures | first useful action, card opens, handoff completion (median time to claim) | **descoped** | optional; after the core metrics | no `card_opened` event (card taps aren't tracked); no time-to-claim tile, although `handoff_queued` and `handoff_claimed` events already exist | add a `card_opened` event (client beacon → API); compute time-to-claim from the existing events; three dashboard tiles | S |
| Policy-triggered pause | Conversation-wide pause when the **audience policy** requires it | **partial** | the demo policy is `public_only`, so nothing triggers it | the take-over pause, the fan's human-only request and the creator pause all work. Only the policy-driven trigger is missing | evaluate the audience policy per turn; add a `PauseSource::Policy`; trigger it from the eligibility rules once the private members flow exists | S |
| Replies in other languages | Replies in the fan's language | English only, by design | scope; the persona and evals are English | Portuguese and other languages | a locale-aware persona text block, per-locale evals, and a language detected from the fan's text or chosen by the fan | M |
| Boundary-failure measure | A dashboard measure of boundary failures | in the evals only | the acceptance suite asserts zero failures | it isn't on the live dashboard | count `generation_outcome` cancellations and validator rejections by reason; show them as a tile | S |
| Report and block | Fans can **report or block** | not built | public-only demo | report a message or conversation; block AI or a creator | a `reports` table + moderation queue (§3.3); block = a fan-side reply-mode preference | M |
| Transcript retention | A **transcript retention period** | not built | demo data only | messages are kept forever | a retention policy per conversation type + a scheduled pruning job (§3.4) | S |

Everything else described in the README is built and tested. The evidence is in the test suite and the eval reports (README "Tests and checks").

## 2. Next product steps already designed

### 2.1 Multiple creators (the headline gap)

**Today:**
- One persona (`config/persona/nova.v1.php`) and one catalogue JSON serve the whole app.
- The inbox and policies filter by role, not by creator.
- The fan's "My chats" home (`GET /api/me/creators`) is the first building block.

**Next** (summarised from the README "Known gaps"):
- **Personas:** creators own `personas` and immutable `persona_versions`, edited in-app.
- **Catalogues:** a catalogue per creator.
- **Conversations and the job:** `creator_id` on conversations and events. Resolvers feed the prompt, schema, validator and judge.
- **Isolation:** creator-scoped inbox, policies and metrics, with a `creator_team` pivot.
- **Caching and evals:** caches keyed by (creator, version), and evals parameterised by persona version.
- **"My chats" follow-ups:** unread counts (`conversation_reads`), pagination, and per-creator Settings.

**Size:** L

### 2.2 Private members flow

The design follows common age-assurance, consent and data-minimisation practice for creator platforms.

**Access, decided on the server, never by the model:**
- Resolve conversation type, membership, age status, market and explicit opt-in **before** selecting context.
- Recheck all of them at publish, as we already recheck reply mode.

**Least age data:**
- Use an age-assurance provider that returns a threshold result with an expiry and a reference.
- Keep documents, selfies and precise location out of chat and analytics.

**Jurisdiction is separate from the shopping market:**
- Picking Amazon Australia never grants adult access.

**Checks everywhere restricted content can appear:**
- thread history, catalogue metadata and thumbnails
- signed delivery URLs, purchase endpoints and notifications.

**Rights and consent:**
- Record the creator's approval and distribution rights per asset.
- Record performer age, identity and consent checks.
- Provide reporting, review and removal.

**Before launch, validate per market:**
- UK Ofcom age assurance, the EU DSA guidance, Australian eSafety codes, US state laws
- payment-processor approval, App Store and Google Play policy, and the AI provider's terms.

**Size:** L, plus a legal review.

---

## 3. Production needs this prototype settles differently

Each row: what a prototype accepts, what production needs, and how we'd get there.

### 3.1 Identity and accounts

| Today (demo) | Production need | Approach | Size |
|---|---|---|---|
| Seeded logins; password login; Sanctum cookies (web) and bearer tokens (native, 30-day expiry); login rate-limited | sign-up, e-mail verification, password reset, MFA for creators and staff, device and session management, account deletion | CreatorChat's existing identity service, or Laravel Fortify; staff MFA mandatory; a token list with revoke in Settings | M |
| Roles enum (fan / creator / team) | creator team management: invite, roles, removal; audit of staff actions | `creator_team` pivot with roles; an `audit_log` table for claims, take-overs, pauses and replies | M |

### 3.2 Payments and entitlements

| Today | Production need | Approach | Size |
|---|---|---|---|
| One fictional $4.99 item; simulated checkout; idempotent accept/decline | a real PSP approved for the content model (Stripe, for example, excludes adult content; card-network rules apply); entitlements; receipts; refunds and chargebacks; tax/VAT; creator payouts | keep the offer state machine; add `payments` and `entitlements` tables driven by PSP webhooks (idempotent); delivery of the unlocked content via signed URLs | L |
| One offer per conversation, ever | creator-configured offer rules (frequency caps, cooldowns, catalogues per creator) | an offer policy per creator; the gate stays server-side | M |
| Offer interest detected by keyword rules | robust intent detection (paid interest phrased in other words is missed today) | let the model propose interest, still gated by the server; or a small intent classifier; covered by evals | S |

### 3.3 Trust and safety

| Today | Production need | Approach | Size |
|---|---|---|---|
| Prompt boundaries + strict schema + `GenerationValidator` (regex for URLs, prices, private details) + public-only audience policy + safety evals | input and output moderation by a classifier; escalation for crisis or self-harm messages to a human; abuse and spam limits; a moderation queue for reports; red-team runs | a moderation provider call before the prompt and after generation (fail closed); a `safety_escalation` handoff reason routed to trained staff; per-fan send rate limits (today only login is throttled); periodic red-team eval sets | M |
| Fan text goes into the prompt as escaped data | defence against new injection patterns | keep the schema/allowlist model; add an injection eval set per release | S |

### 3.4 Privacy and data protection

| Today | Production need | Approach | Size |
|---|---|---|---|
| Synthetic data; logs never contain message text; role-based thread access | retention periods; GDPR export and erasure; special-category data rules (for example GDPR); a DPA with the LLM provider and no training on our data; PII minimisation in prompts; data residency | a retention job per conversation type; export and delete endpoints; redact contact details before the prompt; provider zero-retention settings; record the processing basis | M |

### 3.5 AI operations and quality

| Today | Production need | Approach | Size |
|---|---|---|---|
| Persona version in config, recorded per Generation | persona and prompt versions edited and approved in-app, with rollback and A/B tests | `persona_versions` (§2.1); an experiment flag per conversation; compare versions with the eval harness | M |
| Context is the last 20 messages | long-relationship memory with a privacy budget | rolling conversation summaries the fan can see and clear; only fan-controlled preferences persist | M |
| One provider per deployment (stub / OpenAI / Anthropic); 20s timeout; fail → Retry | a provider fallback and circuit breaker; cost and token budgets per creator; latency SLOs; streamed replies | try a second provider behind `ReplyProvider`; record token usage per Generation; alert on SLO breach; stream to the client once realtime exists (§3.6) | M |
| `chatter:eval` run by hand; one committed live report; the judge score is informational; eval runs log to `null` | evals in CI on every prompt or persona change; drift monitoring on live traffic samples; failure reasons in the report | a CI job for the stub suite and a nightly live suite; sampled, anonymised live transcripts scored by the judge; capture the logs per case | S–M |
| Anthropic adapter tested only with a mocked client | every supported provider verified live | one live smoke eval per provider in the nightly run | S |

### 3.6 Realtime and notifications

| Today | Production need | Approach | Size |
|---|---|---|---|
| Polling (chat 2s, inbox 3s, dashboard 5s) | instant delivery at scale without polling load | WebSockets or SSE (Laravel Reverb or a managed service); keep polling as a fallback | M |
| Notifications only in the inbox | push for fans and staff, e-mail digests, unread badges | Expo push notifications; a notification preferences screen | M |

### 3.7 Scale, infrastructure and delivery

| Today | Production need | Approach | Size |
|---|---|---|---|
| Docker Compose (T1): one api, one worker, PostgreSQL also serving as the queue, cache and sessions | horizontal scale with per-thread ordering | Redis or SQS queues partitioned by conversation (or `WithoutOverlapping` per conversation); Horizon; Octane; Redis for cache and sessions; read replicas; the existing partial unique index and row-locked publish already keep order across workers | M |
| No CI/CD or IaC (out of scope for a local prototype) | CI on every change, CD to staging and production, infrastructure as code, managed secrets, backups and disaster recovery | run the 10 existing verify commands in CI; build and sign images; deploy to CreatorChat's platform (Cloudflare in front); a secrets manager; Postgres PITR backups | M |
| Smoke test and health/readiness endpoints | load tests and capacity planning | k6 scenarios for send → reply; queue depth alarms | S |

### 3.8 Observability

| Today | Production need | Approach | Size |
|---|---|---|---|
| JSON logs with request and generation ids, outcomes and timings | metrics, traces, error tracking and alerting | OpenTelemetry traces across HTTP → job → provider; Prometheus-style metrics (queue depth, generation latency, failure rate, cost); Sentry; on-call alerts | M |

### 3.9 Analytics

| Today | Production need | Approach | Size |
|---|---|---|---|
| Append-only `events` table (live vs seeded); six-metric dashboard | per-creator analytics, cohorts and funnels, the extra dashboard measures, revenue | stream events to a warehouse; creator-scoped dashboards; the extra measure tiles (§1) | M |

### 3.10 Clients and creator tooling

| Today | Production need | Approach | Size |
|---|---|---|---|
| Expo web export + Android run in Expo Go | store builds for iOS and Android; release channels; crash reporting | EAS Build and Update; check App Store and Google Play content policies first | M |
| Persona and catalogue edited in code; avatar only via `PUT /api/creator/avatar` | creator self-service: persona editor, catalogue and offer editor with approval, avatar and profile settings, working hours / expected response time for requests | creator Settings screens backed by §2.1 | M |
| WCAG 2.2 AA contrast tests, 44pt targets, `aria-live` | a full accessibility audit with screen readers on each platform | manual audit per release; fix the findings | S |

### 3.11 Code health

| Item | Approach | Size |
|---|---|---|
| `Domain/Chat` and `Domain/Handoff` reference each other | introduce domain events or a small application service between them | S |
| Open hardening items: mask query bindings in database errors; refuse the demo `APP_KEY` outside local; a generic URL detector in the validator; invalid judge scores reported as errors; Anthropic call handling shared between provider and judge; live-only checks in the stub report | fix them in one hardening pass before a staging release | S |

---

## 4. Suggested order of work

1. **Production-ready for one creator.**
   - Identity hardening and staff MFA (§3.1).
   - Moderation and escalation, and per-fan rate limits (§3.3).
   - Retention and export/erasure (§3.4).
   - CI with the existing checks and evals, plus observability (§3.5, §3.7, §3.8).
   - The code-health pass (§3.11).
2. **Realtime and reach.**
   - WebSockets and push (§3.6).
   - Store builds (§3.10).
   - The extra dashboard measures and the boundary-failure tile (§1).
3. **Many creators.**
   - Personas and catalogues as versioned data, with creator-scoped everything (§2.1).
   - Creator self-service tooling (§3.10).
   - Per-creator offer policies and model choice.
   - Queue partitioning at volume (§3.7).
4. **Real money.**
   - PSP integration, entitlements, payouts and tax (§3.2), after processor approval.
5. **Private members flow,** after per-market legal validation (§2.2).

Steps 1–2 make the current single-creator product safe to run. Step 3 is the architectural change this prototype was
shaped for: the provider boundary, the persona version per Generation, and server-owned catalogue data already
point that way.
