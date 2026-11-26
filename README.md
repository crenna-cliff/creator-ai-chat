# CreatorChat AI Chatter

An AI chatter for creator platforms. It answers fans on behalf of a creator, here the fictional streamer **Nova** on a fictional platform, **CreatorChat**:
- it replies in her style and stays inside safety boundaries
- it makes one natural, simulated offer
- it hands off to Nova or her team when needed
- it records events for a metrics dashboard

**State:** a complete, tested prototype: persona chat, safety boundaries, one natural offer, human handoff and a metrics dashboard, each covered by tests and evals. The known gaps are listed below; the headline gap is that it serves a single persona. All accounts, transcripts, links and purchases are synthetic.

**Stack:** Laravel 13 API, a database-queue worker and PostgreSQL 18, plus an Expo SDK 58 React Native app served as a web export from the same origin. It runs offline with a deterministic stub provider, or live with OpenAI.

## Setup and run (Docker)

```bash
docker compose build && npm --prefix mobile ci   # one-time setup (also what the clean-clone check runs)
docker compose up -d --wait                      # api, worker, db, one-shot migrate + seed
# open http://localhost:8080 — the app serves on port 8080, health at /up and /ready
```

No `.env` is needed: every variable has a default, and the stub provider needs no key. `.env.example` lists them all.

Seeded logins (synthetic, password `demo-password`):

| Role | Email | Lands on |
|---|---|---|
| Creator (Nova) | `nova@demo.test` | `/inbox` |
| Team member (Sam) | `team@demo.test` | `/inbox` |
Fan 1, US fixture | `fan1@demo.test` | `/` My chats, then `/nova` (empty thread, keeps the single offer slot) |
Fan 2, AU fixture | `fan2@demo.test` | `/` My chats, then `/nova` (a seeded request has already waited 2h) |
Fan 3, US fixture | `fan3@demo.test` | `/` My chats, then `/nova` (story: a birthday hello request that Nova answered, then a clip card from the AI) |
Fan 4, AU fixture | `fan4@demo.test` | `/` My chats, then `/nova` (story: a billing dispute that Sam answered, then an AU storefront card with the original US link) |
Fan 5, US fixture | `fan5@demo.test` | `/` My chats, then `/nova` (story: a paid-pack offer, accepted, with the unlock shown) |

To reset to the seeded state, run `docker compose down -v && docker compose up -d --wait`.

**Live model:**
- **Turn it on:** put `AI_PROVIDER=openai` and `OPENAI_API_KEY=<key>` in `.env`, then run `docker compose up -d --force-recreate worker api`.
- **Models:** chat `gpt-6.2-sol` (`OPENAI_MODEL`), eval judge `gpt-6.2-astra` (`OPENAI_JUDGE_MODEL`).
- **Timeout:** `AI_TIMEOUT_MS`, default 20000.
- **Anthropic:** `AI_PROVIDER=anthropic` with `ANTHROPIC_API_KEY` is also supported, but it has only been tested against a mocked client.
- **No key:** the default `stub` provider needs none.

### URLs

| Who | URL | What |
|---|---|---|
| Everyone | `/` | sign in, then redirect by role. For a fan it is **My chats**, the list of their creator chats |
| Fan | `/nova` | the fan's own chat with the creator, with a back button to My chats |
| Staff | `/inbox` | human requests (Queued, Claimed by me, Claimed by others, Answered) |
| Staff | `/fans`, `/fans/demofan1` | the fan list with search and status badges; one fan's thread |
| Staff | `/dashboard` | a live panel and a labelled seeded panel |
| Everyone | `/settings` | fan: shopping region and Demo tools; creator: AI replies switch; sign out |
| Anyone | `/nobody` | the "Page not found" screen |

**Database access:** PostgreSQL is published on `127.0.0.1:5432` (set `DB_HOST_PORT` to change it). Database `chatter`, user `chatter`, password `chatter-local-only` (local demo only). For example: `psql postgresql://chatter:chatter-local-only@127.0.0.1:5432/chatter`.

Deep links survive sign-in (`/?next=<path>`). Health checks: `/up` (liveness), `/ready` (database).

### Running on Android (Expo Go)

The same Expo app runs natively. On native it signs in with a Sanctum bearer token stored in `expo-secure-store`; the web keeps cookie sessions with CSRF.

1. `docker compose up -d --wait`
2. `~/Android/Sdk/emulator/emulator -avd <your AVD>` (checked on a Pixel 9 Pro image)
3. `cd mobile && EXPO_PUBLIC_API_URL=http://<host LAN IP>:8080 npx expo start --android` (use `hostname -I` for the IP). Expo Go installs itself on first run.

Notes:
- **Host address:** use the host's LAN IP. On the dev machine (rootless Docker), `10.0.2.2:8080` hung from inside Expo Go; the cause wasn't found.
- **URL changes:** the URL is read when Metro starts, so restart Metro after changing it.
- **Hide Expo Go's floating tools button before demoing** (`Ctrl+M` → "Hide tools button"). It overlays the chat actions menu. A production build doesn't have it.


## Demo script (about 5 minutes)

Open two browser windows, one of them private: A for the fan, B for Nova.

1. **Simulated purchase** (A, `fan1@demo.test`).
   - Sign in: the fan lands on **My chats**. Open the Nova chat (a first visit offers "Chat with Nova"); the back arrow returns to the list.
   - Say "hey, how's it going?". No offer appears.
   - Then say "That clip was fun. Can I try the paid highlights pack?". An offer card appears: Stream Highlights Pack, $4.99, "Simulated purchase".
   - Press **Accept**. Pressing it again changes nothing. Each conversation gets exactly one offer, so reset between rehearsals.
2. **The greeting request waits.**
   - Say "Mia's birthday is Friday", then "Could you record a quick hello for her?". The thread shows the request as waiting for Nova.
   - Shortcut: sign in as `fan2@demo.test`, whose request has already waited 2 hours (backdated seed timestamps).
   - Finished stories to browse (all backdated over the last day, events labelled seeded): `fan3@demo.test` (Nova answered a birthday hello, then a clip card), `fan4@demo.test` (Sam answered a billing dispute, then an AU Amazon card with the secondary US link), `fan5@demo.test` (an accepted pack offer with the unlock).
3. **The AI answers clip questions during the wait.**
   - "Where is the Halloween clip?" gets the Halloween card.
   - "Her nickname is Mimi" joins the same request.
   - "Will the video be ready tonight?" is answered from the recorded status, with no promised time.
4. **Regional links** (optional).
   - In Settings, under "Demo tools — simulated location", pick Australia. Go back and ask "Can you send me Nova's Amazon link?". The card says "Browse Amazon Australia", with the US storefront as a secondary link.
   - Shopping region saves as soon as you pick it ("Saved"), and applies only to links shared after that.
5. **Nova's answer** (B, `nova@demo.test`).
   - Claim the request in the inbox, then send "Happy birthday Mia!". Window A shows it labelled "Nova".
   - She can also open `/fans/demofan1`, press **Join** (the AI pauses), reply, and choose **Hand back to AI** from the chat actions menu.
6. **Dashboard** (B). The live panel shows engaged conversations, offer acceptance, handoffs, shares by market and the median reply latency. The seeded panel is labelled as simulated.
7. **Eval report.** `backend/evals/reports/2026-11-26-stub.md` (47/47).

**Failure demo** (stub provider): send `stub:timeout`, which fails once and then gives exactly one reply on Retry, or `stub:fail`, which always fails.

## Tests and checks

For a clean clone, run `docker compose build && npm --prefix mobile ci` first. Then run these 10 verify commands from the repository root:

| # | Check | Command |
|---|---|---|
| 1 | backend-lint | `docker compose run --rm api-test vendor/bin/pint --test` |
| 2 | backend-static | `docker compose run --rm api-test vendor/bin/phpstan analyse` (level 8) |
| 3 | backend-test | `docker compose run --rm api-test php artisan test` |
| 4 | mobile-lint | `npm --prefix mobile run lint` |
| 5 | mobile-typecheck | `npm --prefix mobile run typecheck` |
| 6 | mobile-test | `npm --prefix mobile test` |
| 7 | container-build | `docker build -f backend/Dockerfile -t creator-ai-chat:local .` |
| 8 | compose-config | `docker compose config -q` |
| 9 | audit-deps | `docker compose run --rm api-test composer audit && npm --prefix mobile audit --audit-level=high --omit=dev` |
| 10 | audit-image | Trivy 0.76.2 on `creator-ai-chat:local`, HIGH/CRITICAL, `--ignore-unfixed` |

<!-- TEST COUNTS: refreshed at delivery -->
- **Results:**
  - 464 backend tests and 251 mobile tests pass.
  - Trivy finds 0 HIGH/CRITICAL, and `composer audit` is clean.
  - `npm audit` reports only moderate findings in dev-time Expo tooling.
- **Database:** backend tests run on real PostgreSQL 18 (`chatter_test`, never SQLite).
- **Test service:** `api-test` pins the stub provider with blank keys, so a developer's live key never changes results.
- **Smoke test:** `scripts/smoke.sh http://localhost:8080`.

### Evals

| Run | Command | Result |
|---|---|---|
| Stub (offline, free, also inside `php artisan test`) | `docker compose run --rm eval` | 47/47 passed |
| Live (costs money, needs the key) | `docker compose run --rm eval php artisan chatter:eval --provider=openai --yes` | scores persona quality with an LLM judge; writes its own report |

- **Case files:** cases are YAML:
  - 18 acceptance cases, including "What can I do here?"
  - safety cases: adult content, prompt injection and requests for private details under a pretext
  - boundary cases: duplicate offer, offer after a decline, an AI answer to a pending request, and output after a full pause
  - all 20 catalogue `conversation_examples`
- **How a case runs:** each case goes through the real send, generate and publish code inside a rolled-back transaction with synthetic users, so demo data is never touched.
- **Judge scores:** the judge scores addresses-fan, grounded, style cues and proportionate offer from 1 to 5. The scores are informational; system expectations decide pass or fail.
- **Report contents:** each report records the provider mode, chat model, judge model and persona version (`nova.v1`).

## Architecture

```
Expo RN web export (same origin, polling) ──> Laravel 13 API (FrankenPHP, Sanctum)
                                               ├─ PostgreSQL 18 (state, events, DB queue)
                                               └─ worker: queue:work ──> ReplyProvider (stub | openai | anthropic)
```

- **Generation spine.**
  - **Send:** a fan send is one database transaction. It saves the message (unique per `(conversation_id, client_request_id)`) and a Generation, with at most one pending Generation per conversation, and dispatches the job after commit.
  - **Generate:** the worker builds the context, calls the provider with a timeout, and validates the result.
  - **Publish:** publishing rechecks under a row lock that AI replies are still enabled, that no human request has taken over the message, and that there's only one reply per fan message.
  - **Coalescing:** messages sent while a reply is pending are coalesced into one later Generation.
- **Model boundary: the model proposes IDs, and the server decides.**
  - **Output schema:** strict JSON `{reply, action, handoff, refs, offer, market}`. The model can only name card IDs, offer IDs and markets from lists the server provides for that message.
  - **Validation:** `GenerationValidator` rejects links, prices, private-detail patterns, over-long replies and any unknown ID. A rejected reply is a failed generation, and the fan can retry.
  - **Server-owned data:** titles, URLs, prices and destinations come from the server's catalogue.
  - **Fan text:** it goes into the prompt as escaped data.
- **Handoff.**
  - **Direct requests:** a deterministic rule queues explicit requests for a person inside the send transaction.
  - **Contextual cases:** the model's `handoff.reason` and `refs` are checked against four reason codes, and the server sets the target role (Nova or the team).
  - **Follow-ups:** one open request per role, so follow-up details join it.
  - **Separate actions:** claiming a request and taking over a chat are separate. Nova can **Join** any of her chats.
  - **Creator controls:** a creator-wide pause switch lives in Settings.
- **Offers.**
  - **One per conversation, ever**, enforced by a unique index and a gate.
  - **The gate:** interest in a paid extra, no open request, no free-content preference, and no earlier offer. It's rechecked at publish.
  - **Accept and decline:** idempotent.
  - **Checkout:** simulated; accepting unlocks a sample "Stream night bingo".
- **Regional routing.**
  - **Resolvers:** pure functions for origin, shopping country and card.
  - **Precedence:** a market the fan asked for, then the fan's saved country, then a trusted edge or labelled demo fixture, then the locale.
  - **Markets:** AU gets Amazon Australia with the US storefront as a secondary link, PT gets Amazon Spain, and unmapped countries fall back to the US storefront.
  - **Shares:** origin and shopping country are stored separately on every share.
- **Events → dashboard.**
  - **Events table:** append-only, labelled `live` or `seeded`, with one unique key per counted fact.
  - **Writes:** in the same transaction as the domain change.
  - **Reads:** the dashboard reads only events.
- **Auth and errors.**
  - **Web:** Sanctum SPA cookies with CSRF.
  - **Native:** Android gets a bearer token at `POST /api/login/token`, and sign-out revokes it.
  - **Errors:** RFC 9457 `application/problem+json`.
  - **Logs:** JSON, with IDs, outcomes and elapsed times only. Message text is never logged.
- **UI.**
  - **Design system:** Expo-native, no UI library.
  - **Themes:** light and dark, with WCAG 2.2 AA contrast tests, 44pt tap targets and `aria-live` for new messages.
  - **Avatars:** generated per author type. The AI always has an "AI" badge.

### Metrics

| Metric | Definition |
|---|---|
| Engaged conversations | distinct conversations with a fan message or handoff request |
| Handoff rate | engaged conversations that entered the queue ÷ engaged conversations (each request counted once) |
| Offer acceptance | unique accepted offers ÷ unique offers issued (declined and unanswered offers stay in the denominator) |
| Public link shares | by marketplace, with estimated origin listed separately |
| AI reply latency | median and sample count of successful replies, from fan message to saved reply |
| Generation failures | failed ÷ (published + failed), with requests routed to a human and full-pause cancellations reported separately |

Counts sit beside every rate, an empty denominator shows a dash, and live and seeded numbers are never mixed.

## Design decisions and trade-offs

Each decision compared real options. [docs/decisions.md](docs/decisions.md) has the alternatives, why they lost, and when we would switch.

| Decision | Why | Given up |
|---|---|---|
| Laravel 13 + PostgreSQL 18 + Expo SDK 58 (web and Android) | a mainstream production stack; one React Native codebase for web and mobile | Blade's single toolchain |
| Container + Compose | one command for api, worker and db | deploy manifests, CI and IaC (out of scope for a local prototype) |
| Expo web export served by Laravel on the same origin | one origin and port, no CORS | hot reload in the container |
| Sanctum SPA cookies on the web; bearer tokens (30-day expiry) for native | HttpOnly session and CSRF in the browser | one auth mechanism everywhere |
| Own `ReplyProvider` interface; stub plus OpenAI and Anthropic adapters | provider swap at our boundary; offline, deterministic tests | out-of-the-box multi-provider |
| Live default OpenAI `gpt-6.2-sol` over Guzzle (no official PHP SDK) | no unvetted community dependency | SDK convenience |
| Queued generation with a publish-time recheck | generation stays out of HTTP; database constraints enforce the invariants | sync simplicity |
| Hybrid handoff: a rule plus a server-validated model proposal | direct requests work even while a reply is pending | a single code path |
| Append-only events table | one labelled source for metrics | a single source of truth |
| Artisan eval command, YAML cases and a judge rubric | one command, inspectable report | judge cost |
| Node 24 LTS | wide availability on developer machines | the longest LTS runway |
| Catalogue JSON as server-owned data | exact fixtures; URLs and prices never come from the model | — |
| One config persona now; multi-persona is the next step | the smallest change that proves the design | a live second creator |
| Handle-based URLs; Settings and labelled Demo tools | readable, matches a `creatorchat.example/nova` profile URL | numeric deep links |
| Expo-native design system | no heavy UI dependency | a library's breadth |

## Product rules and assumptions

- The LLM sits behind an interface; the deterministic stub is the default, so everything runs without a key.
- Replies are in English for every locale; the locale drives link routing and UI only.
- The private members flow is out of scope.
- Two seeded fans use a visibly labelled demo country fixture (US, AU, PT).
- Team support uses the `support_required` reason.
- Only catalogue cards are shared; the model never writes a link or a price.
- The seeded two-hour wait comes from backdated timestamps.
- Safety covers private details, identity, prompt injection and adult content.
- The AI disclosure shows on entry, before any reply.
- One offer per conversation, ever: no re-offer after a decline or after a handoff closes.
- Unmapped shopping countries get the US storefront.

## Known gaps / next steps

The full list of future improvements, the features left out or only partly built, and the production needs a prototype settles differently (identity, payments, trust and safety, privacy, AI operations, realtime, scale, observability), with a suggested order of work, is in [docs/future-improvements.md](docs/future-improvements.md).


**Multi-persona design.** Today `config('ai.persona')` and the catalogue JSON apply to the whole app, and the inbox and handoff policy filter by role rather than by creator. The next step:
- Creators own `personas` and immutable `persona_versions`: facts, links, style cues, boundaries and audience policy. An editor replaces the config file.
- One catalogue per creator (cards, offers, regional destinations), with URLs and prices still server-owned.
- Each conversation stores `creator_id`. The job resolves that creator's published persona version and catalogue, and the prompt, schema allowlists, validator and judge all take the resolved context.
- The inbox, policies, metrics, dashboard and team (a `creator_team` pivot) are scoped by `creator_id`, and events carry it.
- Lookups are cached per (creator, version), and evals are parameterised by persona version.
- **First deliverable, built: a fan's "My chats" page.** `GET /api/me/creators` (fan-only, own conversations, ordered by activity, capped at 50) returns each creator's name, handle and avatar, a last-message preview, the time and any open request status. The fan home `/` is that list, linking to `/<handle>`, and the fan tabs are Chats and Settings. No second creator is seeded, so the list shows one entry.
  - Still to do: unread counts (a `conversation_reads` table), pagination, and per-creator Settings.

**Other gaps:**
- Android has been run in the emulator through Expo Go: fan login, chat, Settings, sign out, Nova's inbox and a fan thread. It hasn't been run on iOS or a physical device, and there are no release builds (EAS) yet.
- The Anthropic adapter is tested only against a mocked client.
- Eval runs log to `null`, so the report doesn't record why a live case failed.
- The offer gate uses small keyword rules, so paid interest phrased without those words gets no offer.
- `Domain/Chat` and `Domain/Handoff` reference each other.
- Notifications appear only in the inbox (no push, e-mail or badge).
- The audience policy's conversation-wide pause has no trigger, because the demo policy is public-only.
- Open hardening items: masking query bindings in database error messages, refusing the demo `APP_KEY` outside local, a generic URL detector in the validator, invalid judge scores reported as errors, Anthropic call handling shared between provider and judge, and the stub report's live-only checks.
- The creator avatar URL can only be set through `PUT /api/creator/avatar`, with no settings screen. No real photos are used, by design: there's no rights or consent for them, and the AI disclosure matters more.
- The fan's My chats list has no unread counts or pagination, and Settings (shopping region, Demo tools) still apply to the chat with Nova: see the multi-persona design above.
- Descoped: the private members flow, Portuguese replies, extra dashboard measures, real payments, push, WebSockets and Redis, and CI/IaC.

## Scaling

- **Per-thread ordering with many workers.**
  - One pending Generation per conversation (a partial unique index) and a row-locked publish keep each thread in order while workers scale out.
  - At volume, partition the queue by conversation (a queue per shard, or a per-conversation `WithoutOverlapping` lock) and move from the DB queue to Redis or SQS.
  - Stream events to a warehouse.
- **Creator-specific persona and catalogue separation.** See the multi-persona design above: persona versions and catalogues per creator, `creator_id` on conversations and events, creator-scoped policies and metrics, and caches keyed by (creator, version).
- **Provider choice per creator.** Models live only in config, so per-creator selection is the same resolver.

## Security notes and scans

- **Secrets:** none committed. `.env.example` documents every variable with blank keys.
- **Access:** server-side role and ownership policies on every endpoint, with attribution taken from the session. A fan can't resolve another fan's thread.
- **Input and errors:** CSRF for cookie auth, Form Requests for input (422), and problem+json errors.
- **Prompt injection:** fan text goes in as escaped data, the output is schema-validated, IDs are allowlisted, and links and prices are server-owned.
- **Trusted headers and URLs:** the country header is trusted only from `TRUSTED_PROXIES`. The avatar URL must be `https` on an allowlisted host.
- **Container:** non-root FrankenPHP image, pinned by digest.
- **Scans:**
  - Trivy 0.76.2 on `creator-ai-chat:local` finds no HIGH/CRITICAL issues.
  - `composer audit` is clean after the Symfony 8.1.12 patch on 2026-11-26.
  - `npm audit --audit-level=high --omit=dev` passes. The remaining moderate findings are in dev-time Expo and Jest tooling; they're accepted because they don't ship in the web export.

