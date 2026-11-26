# Design decisions

Each decision compared real options. For each one this document records what we chose, why, the alternatives, why they
lost, and the condition that would make us switch.

## The three to lead with

1. **The model proposes IDs; the server decides.**
   - **Strict output:** the model returns `{reply, action, handoff, offer, refs}` as strict JSON.
   - **Allowlists built per message:** the enums come from what the server allows right now (`app/AI/ReplySchema.php`): eligible card ids, eligible offer ids (none when the offer gate is closed), allowed markets and handoff reason codes.
   - **Server validation:** `GenerationValidator` then rejects URLs, prices, private-detail patterns, over-long text and unknown IDs.
   - **Server-owned data:** titles, URLs and prices are filled in by the server from the catalogue.
   - **Why both:** the schema constrains shape, not truth. The validator is defence in depth, and it works the same for every provider.
2. **Queued generation with a publish-time recheck.** Between "job queued" and "reply ready", the creator may join, the fan may ask for a human, or a retry may race the original.
   - `PublishReply` locks the conversation and generation rows.
   - It re-checks: AI enabled → message not handed off → not already answered.
   - Otherwise it settles the generation as cancelled, with a specific outcome.
3. **Invariants in the database.** Unique and partial-unique indexes make double replies, double offers and double counting impossible, even if application code has a bug. See the table at the end.

## Decision record

| # | Decision | Why | Alternatives | Why not | Switch if |
|---|---|---|---|---|---|
| 1 | Laravel API + Expo React Native (web export, also Android) | mainstream production stack; one RN codebase for web and mobile; queues, policies, Sanctum and migrations built in | Laravel + Blade; React + Vite SPA | Blade doesn't carry over to mobile; a Vite SPA is neither as simple as Blade nor mobile-ready | Expo web blocks a feature for more than an hour → Blade for that screen |
| 2 | Docker Compose for local delivery | one command runs the api, worker and db | bare `artisan serve`; Kubernetes/IaC | the first means installing PHP, Postgres and Node by hand; the second is over-engineering for a prototype | — |
| 3 | Expo static web export served by Laravel on the same origin | one origin: no CORS, simple cookies and CSRF | Expo dev server + CORS; a Blade shell | SameSite cookie pain; two UI systems | the export breaks routing → catch-all `index.html` (done: `SpaController`) |
| 4 | Sanctum SPA cookies on the web; bearer tokens for native | HttpOnly session and CSRF in the browser; a token in the device's secure store on native | tokens everywhere; faking `Origin` from native | a token in browser storage is exposed to XSS; faked headers are brittle | — |
| 5 | Own `ReplyProvider` interface: stub, OpenAI, Anthropic | provider swap at our boundary; explicit timeout and refusal semantics; deterministic offline tests | a generic LLM package; raw HTTP everywhere | another abstraction with less explicit failure behaviour; retries re-implemented per call site | providers chosen per creator → adopt a package behind the same interface |
| 6 | Live default: OpenAI Responses API over Guzzle | strict `json_schema` output; there's no official OpenAI PHP SDK | a community PHP client; Anthropic only | an unvetted dependency; less proof that the interface is provider-neutral | the mapping becomes costly to maintain → adopt the community client |
| 7 | Queued generation + publish recheck under a row lock | the LLM never blocks HTTP; exactly one reply per fan message, even with retries and races | synchronous generation | blocks the UI; timeouts surface as HTTP errors; no clean retry | never |
| 8 | Hybrid handoff: deterministic rule + model proposal validated by the server | "let me talk to her" must be instant, even while a reply is pending; contextual cases need the model | model only; rules only | model only: a direct request waits behind generation. Rules only: contextual requests are missed | rule false positives show up in evals → narrow the rule; later a small classifier |
| 9 | Append-only `events` table, written in the same transaction | one labelled (live / seeded) source for metrics; each fact counted once via `unique_key` | query the domain tables | complex queries; mixing seeded and live data is harder | — (later: stream to a warehouse) |
| 10 | Eval harness: `php artisan chatter:eval` + YAML cases + LLM-judge rubric | one command, inspectable markdown report; the stub run is part of the test suite | test assertions only | can't score persona quality | unstable judge scores → run 3× and take the median |
| 11 | Node 24 LTS | widely available; supported by Expo SDK 58 | Node 26 | an extra setup step on most machines | — |
| 12 | Catalogue as a server-owned JSON file | exact card ids, URLs and prices; fixtures for tests; never from the model | cards typed into a seeder | error-prone; drifts from the fixtures | multiple creators → a per-creator catalogue table |
| 13 | One persona in config now; multi-persona next | smallest change that proves the design; the persona version is stored on every Generation | a minimal per-creator seam; personas as versioned data | more churn than the prototype needs | a second creator is needed → build the per-creator seam first |
| 14 | Handle-based URLs (`/nova`, `/fans/demofan1`); Settings + labelled Demo tools | readable; matches a public profile URL; no internal ids exposed | `/chat/@fanhandle` for everyone | the fan would see their own handle instead of the creator's | handles collide with routes → reserved list in validation (done) |
| 15 | Expo-native design system, no UI library | no heavy dependency; light and dark themes; accessibility under our control | React Native Paper, Tamagui | dependency size and web quirks | building primitives takes too long → Paper for inputs and lists |

## Invariants enforced by the database

| Invariant | Constraint |
|---|---|
| Resending a message is idempotent | `unique(messages.conversation_id, client_request_id)` |
| At most one AI reply per fan message | `unique(messages.origin_fan_message_id)` |
| At most one in-flight generation per conversation | partial unique index `generations(conversation_id) WHERE status='pending'` |
| One generation per attempt | `unique(generations.fan_message_id, attempt)` |
| One handoff per trigger message | `unique(handoffs.trigger_message_id)` |
| One offer per conversation | `unique(offers.conversation_id)` |
| One conversation per fan–creator pair | `unique(conversations.fan_id, creator_id)` |
| One notification per handoff per recipient | partial unique expression index on `data->>'handoff_id'` |
| Each counted fact counted once | `unique(events.unique_key)` |
