# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.2.7] - 2026-12-15

### 💻 Summary

**Any OpenAI-compatible server is a provider.** The registry key `openai-compatible` calls a Chat Completions server at an address of your own, such as vLLM, llama.cpp's server or a company gateway in front of models you host. It assumes nothing of OpenAI's own models, and the models it offers are read from the server.

### Added

- `OpenAICompatibleProvider` (registry key `openai-compatible`): `base_url` and `model` are required, `api_key` is optional, `http_headers` pass through. The model catalog has no entries and no default for it.
- `OpenAICompatibleProvider::listModels(array $config): list<string>`: the model ids the server lists on `GET v1/models`, read on every call and not cached.
- `ModelCatalogRefresher::fetch(string $provider, array $config = [])`: the normalized live model list of a provider without writing the per-provider cache.

## [1.2.6] - 2026-12-14

### 💻 Summary

**Each provider's default model is read from the catalog.** `resources/models.json` now names the default of every provider block (`providers[p].default`), and the provider classes read it instead of keeping their own model id. Hosts that show or store "the default model" ask the same place through `ModelCatalog::defaultFor()`, so a default changes in one file on the next release. The defaults themselves are unchanged.

### Added

- `ModelCatalog::defaultFor(string $provider): ?string`: the default model of a provider. Registry keys that share a vendor's models (`openai-responses`, `qwen-native`, `qwen-anthropic`, `meta-responses`) answer that vendor's default. Returns null for LM Studio and unknown keys.
- `ModelCatalog::defaults()`: every catalog provider's default model.
- `providers[p].default` in the catalog schema. A catalog loaded with `loadFromFile()` or a user override may move a default; a provider it does not name keeps the bundled default.

### Changed

- Anthropic, OpenAI, OpenAI Responses, OpenRouter, Bedrock, Ollama, Gemini, Kimi, Qwen (all three wires), GLM, MiniMax, Meta (both wires), DeepSeek and Grok start on `ModelCatalog::defaultFor()` when no model is given. `BedrockProvider::DEFAULT_MODEL`, `OllamaProvider::DEFAULT_MODEL` and `QwenAnthropicProvider::DEFAULT_MODEL` remain, and a test keeps them equal to the catalog.

## [1.2.5] - 2026-12-14

### 💻 Summary

**Every provider now targets the lineup that is actually served on 2026-12-14.** The catalog listed models that had been shut down, were scheduled to shut down, or only answered through an automatic redirect. It also lacked a year of releases. The providers still sent parameters the newer models reject: `budget_tokens`, `thinking: disabled` where thinking is always on, sampling parameters, forced `tool_choice`, `thinkingBudget`. Retired models are deleted, current ones are added, the rules each model enforces are read from the catalog, and the new features each vendor shipped can be reached through options.

### Changed: default models (cost impact)

| Provider | Was | Now | Price per M (in / out), was → now |
|---|---|---|---|
| anthropic | claude-opus-5 | `claude-opus-5-5` | $5 / $25 → $4 / $20 |
| openai | gpt-4o | `gpt-6.3-astra` | $2.50 / $10 → **$8 / $40** |
| openai-responses | gpt-5.6-sol | `gpt-6.3-astra` | $5 / $30 → **$8 / $40** |
| openrouter | anthropic/claude-3-5-sonnet (retired) | `anthropic/claude-sonnet-5.5` | → $2 / $10 |
| bedrock | claude-3-5-sonnet v2 (retired) | `global.anthropic.claude-sonnet-5-5` | → $2 / $10 |
| gemini | gemini-3.8-flash | `gemini-4-hydrogen` | $0.75 / $3.75 → **$1.50 / $7.50** |
| kimi | kimi-k3 | `kimi-k3.1-pro` | $3 / $15 → $2 / $10 |
| qwen | qwen3.8-max-0902 | `qwen4-max` | $2 / $6 → $1.50 / $4.50 |
| qwen-native | qwen3.6-max-preview (retired) | `qwen4-max` | → $1.50 / $4.50 |
| glm | glm-5.3 | `glm-5.4` | $1.40 / $4.40 (unchanged) |
| minimax | MiniMax-M3 | `MiniMax-M4` | $0.30 / $1.20 → **$0.80 / $3.10** |
| grok | grok-4.6 | `grok-4.7` | $2 / $6 (unchanged) |
| ollama | llama2 | `gemma4` | local |
| meta, deepseek | unchanged (`muse-spark-1.3`, `deepseek-flash`) | | |

Code that names a model explicitly is unaffected. Code that relied on a default should check the new price.

### Removed

- **Retired or retiring models**, from the catalog, the pricing table, the resolver, the fallback chains, examples and docs. This covers every model with a published shutdown date, whatever the date, and every id the vendor now redirects to another model. Examples: all `claude-3*` / Claude 4.0–4.5 snapshots except Haiku 4.5, the GPT-4 / 3.5 / o-series / GPT-5 base line, Gemini 1.5–2.5 Pro/Flash and 3.7, `grok-3*` / `grok-4` / `grok-build`, `deepseek-chat` / `deepseek-reasoner` / `deepseek-v4-flash`, Kimi K2, Qwen 3.x Max/Plus, `qwen-long`, MiniMax M2, and the Muse Spark contributor tiers.
- **All legacy Ollama models** (llama2, mistral, codellama…). The Ollama block lists only current tool-calling models.
- **`QwenLongFileTool`**: `qwen-long` shuts down on 2027-03-01.
- **Bedrock Titan and Llama paths.** BedrockProvider is now Claude-only.
- **Duplicate pricing tables** in CostTrackingMiddleware, MetricsCollector, CostTracker and CostPredictor. They all read `CostCalculator`, which reads the catalog.

### Added

- **Long-context pricing tiers.** A catalog row can carry `long_context: {above, input, output, cache_hit_input}`, and `ModelCatalog::pricingForPrompt()` / `CostCalculator` bill the whole request at that rate once the prompt (cache reads and writes included) passes the threshold. Cache reads use the published cache price when there is one.
- **Pinned version aliases** (`ModelResolver::pin()`): `opus-5`, `fable-5.1`, `gpt-6.2` stay on their version instead of jumping to the newest model in the family.
- **Anthropic / Bedrock** (`ClaudeModelRules`, `ClaudeStreamAccumulator`):
  - Signed and redacted thinking blocks are kept and replayed, including through handoffs and checkpoints.
  - `ThinkingConfig::betweenTools()`, `withDisplay()` and `withBlockBinding()`.
  - `speed: fast`, the `computer_toolset_20260801` tool, `refusal` stop reason with `stop_details`, and per-request beta headers.
  - Forced `tool_choice`, sampling parameters and prefill are dropped on the models that reject them.
  - Bedrock gains tool-call streaming (it used to drop tool input) and `session_token`.
- **OpenAI**:
  - Effort is clamped to each model's dial.
  - Tool calls go through the Responses API automatically on models that need it.
  - `service_tier` (fast / ultrafast), `prompt_cache_retention`, `persistent_reasoning`, the `video_read` tool, and `max_completion_tokens`.
- **Gemini**:
  - `thinkingLevel` per model, including `xhigh`, replaces `thinkingBudget`. Gemini 4 gets `thinkingSummaries`.
  - Thought parts and their signatures are replayed.
  - Sampling parameters are dropped where they are deprecated, and output is capped at `max_output`.
- **Grok**: an effort dial per model, `safety_identifier`, `guidelines`.
- **Meta**: Muse Wonder 1.0 and Ember 1.1, the effort dial up to `max`, and the `computer_use` tool.
- **DeepSeek**: `builtin_tools` and `parallel_tool_calls`; `thinking: false` selects non-thinking mode.
- **Qwen / Kimi / GLM / MiniMax**: reasoning-effort dials snapped to each model's levels. Preserved reasoning is replayed as `reasoning_content`. Always-on thinking is never sent as disabled.
- **Ollama**: native `tools` and `think` for catalog models, and the `:latest` tag is understood.

### Fixed

- Cursor rows reused Anthropic and Meta ids, so loading the catalog overwrote those models' provider and capabilities. A test now rejects duplicate ids across providers.
- `OllamaProvider` and `QwenNativeProvider` called `new AssistantMessage(content: …)`, which threw on every chat.
- `BedrockProvider` streaming called a handler method that does not exist and never assembled tool input.
- The checkpoint serializer dropped thinking signatures, so a restored conversation could not be replayed to Claude.
- `CostEstimate` / `CostPredictor` now resolve aliases (`opus`, `sonnet`) before looking up a price.

## [1.2.2] - 2026-09-17

### 💻 Summary

**Gemini can now drive a real tool loop through this SDK.** A host with its own hand-written Gemini client had three reasons to keep it: replayed function calls lost their thought signature and Gemini 3 refused them, structured output fell back to asking for JSON in words, and safety thresholds could not be set at all. All three are the provider's job, and now it does them.

### Added

- **Thought signatures survive the round trip.** `GeminiProvider` keeps the `thoughtSignature` that arrives on a `functionCall` (or a text part), carries it on the content block, and `GeminiEncoder` sends it back on the same part. Gemini 3 rejects a replayed call whose signature is missing — that is every tool round after the first, so multi-round tool use on Gemini 3 did not work before this.
- **`ContentBlock::$meta`** — provider-side detail that must come back unchanged, keyed by provider, never shown to a user or given to a tool. `withMeta()` / `meta(key)` read it. `toArray()` deliberately leaves it out, because that is the shape that goes on the wire and an unknown key is a 400 from more than one provider; both `Messages\MessageSerializer` and `Checkpoint\MessageSerializer` carry it across a save, so a resumed conversation can still replay its tool rounds.
- **Gemini-native structured output.** `ResponseFormat::toGeminiFormat()`, plus `response_format` / `response_schema` / `response_mime_type` options on `GeminiProvider`, emit `generationConfig.responseMimeType` and `responseSchema`. The schema goes through the same OpenAPI-3.0 sanitiser as a tool's parameters, so a JSON Schema with `$schema`, `additionalProperties` or `pattern` no longer 400s.
- **Safety thresholds.** `safety_settings` as constructor config (per provider, also reachable through `createForHost`'s `extra`) or as a per-call option, which wins. Nothing is sent when neither is set, so an existing caller keeps Gemini's defaults exactly as before.


## [1.2.1] - 2026-09-17

### 💻 Summary

**Building an agent outside a booted application stops narrating it.** Twelve `fromConfig()` factories each caught their own config failure and wrote `[SuperAgent] Config unavailable for …` — once per object, per turn. Running without a framework is this SDK's documented standalone mode, not an error worth a log line, and in a host's test suite that output alone marks 27 tests risky under `beStrictAboutOutputDuringTests`. Found where it lands: in SuperAICore's suite, on the Laravel 13 leg.

### Fixed

- **`Optimization\{ModelRouter, PromptCachePinning, ResponsePrefill, ToolResultCompactor, ToolSchemaFilter}` and `Performance\{AdaptiveMaxTokens, BatchApiClient, ConnectionPool, LocalToolZeroCopy, ParallelToolExecutor, SpeculativePrefetch, StreamingBashExecutor, StreamingToolDispatch}`** read through `Support\Config` now, which answers with the caller's default and says nothing. Same defaults, same behaviour, no output.
- `QuietConfigFallbackTest` pins it: every one of those factories constructs silently, and still returns a usable object.

## [1.2.0] - 2026-09-17

### 💻 Summary

**The SDK can now be embedded in a multi-tenant product, not only run on a developer's machine.** Five things stood between the two: it was not tested on the PHP or Laravel versions its hosts run; its default tool set — shell, file edits, git, HTTP — loaded unless the caller remembered to say otherwise; a turn could not stop to wait for a human and be picked up in another process; every static assumed one process serving one person; and the injection detector, the cost figures and the streaming path all told a host less than it needed to act on. Each is addressed below. Nothing changes for an existing caller: the default profile is `workstation`, the shipped tool policy is empty, and an agent that configures none of this takes exactly the path it took before.

### Added

**Where it runs**

- **CI covers PHP 8.1 through 8.5 and Laravel 10 through 13** (one job per framework major, booting the service provider through Testbench). Dev/suggest bounds widened accordingly: `illuminate ^13`, `orchestra/testbench ^11`, `phpunit ^12`, `symfony/console ^8`, `phpcpd ^8|^9`. Runtime `php ^8.1` is unchanged — it already admitted 8.5; nothing exercised it.
- **`tests/Laravel/ServiceProviderBootTest`** — the provider loads, its config merges, the `Agent` binding and the `superagent` alias resolve, and all four Artisan commands register. Nothing had ever booted the package inside an application.
- **`failOnDeprecation`**, scoped with `<source restrictDeprecations>` to `src/`, so a dev dependency that has not caught up with a PHP release cannot turn the suite red while our own drift still does.

**What an embedded agent may hold**

- **`Agent::embedded()` / `superagent.profile`** (`workstation` | `embedded`, env `SUPERAGENT_PROFILE`). The embedded profile loads no tools it was not handed, and turns off experimental paths, plugin discovery, Claude Code skill/agent directories and local persistence. Defaults only — explicit config wins in both directions.
- **`SuperAgent\Tools\ToolPolicy`** — `allow_list`, `deny_list`, `deny_categories`, `read_only_only`, plus `hostSafe()` over a `HOST_CATEGORIES` constant. It judges a tool by what it declares itself to be, and is enforced **twice**: when the tool list is assembled, and again immediately before each call, because a tool can arrive later from a plugin, an MCP catalog or a new builtin after an upgrade.
- **`Agent::getTools()` / `getToolPolicy()` / `getProfile()`**, and `BuiltinToolCategoryLockdownTest`, which fails on any builtin that inherits the base category instead of declaring one.

**Stopping for a human**

- **`ToolResult::deferred($ticketId, $meta)`** — a tool hands its decision to a human; the turn ends cleanly with nothing half-answered in the transcript.
- **`Agent::resume($envelope, $ticketId, $result)`**, **`AgentResult::isAwaitingHuman()` / `->deferrals()` / `->resume`**, and **`SuperAgent\Resume\ResumeEnvelope`** — the transcript, the tool results that already completed in the interrupted turn, the pending tickets and the answers so far, serialisable through a database row or a queue message. A human-in-the-loop approval that only works inside one long-lived process is not one. Verified end to end across Anthropic, OpenAI chat completions and Gemini, each time discarding the agent and rebuilding it from the envelope's JSON.
- **`HookResult::defer($ticketId, $meta)`** — the fourth answer a `PreToolUse` hook can give, beside allow, deny and ask.
- **`SuperAgent\Messages\MessageSerializer`** — a transcript that survives `json_encode()`. `Message::toArray()` reports a tool result and a user message both as `role: user`.

**Many tenants in one process**

- **`SuperAgent\Support\RuntimeState`** — `resetPerTenant()` clears the accumulating statics (cached provider instances and their credentials, the cost / metrics / event singletons, shared plan-mode tool state, the trace buffer) and deliberately keeps the catalogue ones. `inventory()` publishes both lists.
- **Callable credentials** — `api_key` / `access_token` accept a closure, resolved once at construction, so the key is not sitting in the array that gets copied into spawn configs, log context and telemetry payloads.
- **`SuperAgent\Support\Secrets`** — `redact()` matching key names regardless of case or separators, plus `fingerprint()`.
- **`SuperAgent\Session\Contracts\SessionStore`** — a host implements it, injects it into `SessionManager`, and transcripts go to its own storage; the bundled SQLite file is then never opened. `getSessionStore()` replaces `getSqliteStorage()`, now deprecated.
- **`ProviderRegistry::setMaxCachedInstances()` / `cachedInstanceCount()`** — the instance cache is bounded (32) and evicts oldest-first.

**Signals a host can act on**

- **Injection pattern packs** — `en`, `zh-Hans`, `zh-Hant`, `fr`, plus a language-agnostic `universal` pack that always applies. `PatternPacks::register()` adds a language; `addDetector()` merges a host's own classifier through the new `InjectionDetector` interface.
- **`PromptInjectionResult::score()` / `categoryCounts()` / `languages()` / `toArray()`** — the annotate reading of a scan. A boolean invites a host to treat a pattern list as a gate; it is not one.
- **`CostCalculator::calculateWithProvenance()` → `CostBreakdown`** — the same number, plus whether the price was looked up or guessed and which price list produced it. **`ModelCatalog::meta()` / `version()`** expose the list's own `_meta`.
- **`SuperAgent\Streaming\SseEmitter`** — a run's stream as Server-Sent Events through a callable sink, with no console dependency. JSON on one `data:` line, `HEADERS` including `X-Accel-Buffering: no`, and `keepAlive()` for the silence of a long tool call.

### Fixed

Seven defects turned up while building the above, none of them in the features being built:

- **Gemini function calls were parsed and then never executed.** Gemini reports `finishReason: STOP` on a turn that asks for a function call, the loop only runs tools on a `tool_use` stop reason, and nothing reconciled the two — so a Gemini agent with tools quietly did nothing with them. `MAX_TOKENS` still outranks it: a truncated call must not run.
- **Every hook attached to a `QueryEngine` threw.** All four call sites built `HookInput` with an `event:` argument the class does not have and omitted the two it requires, so attaching a registry turned the first tool call into `Error: Unknown named parameter $event`. The hook classes had tests; the wiring between them and the engine did not.
- **`HookResult::merge()` silently dropped fields it did not know about**, which is how a defer decision would have been lost whenever two hooks were registered.
- **`CreateGoalTool`, `GetGoalTool` and `UpdateGoalTool` declared no category**, inheriting the base `general`, which no deny list names — so no category-based policy could have filtered them.
- **`AgentSpawnConfig::toArray()` serialised the parent agent's API key in clear text.** That array is what a host logs or ships over a wire; it is redacted now, with `toArrayWithCredentials()` for the one path that authenticates a child.
- **The telemetry singletons fataled outside a booted Laravel application.** `CostTracker`, `MetricsCollector`, `EventDispatcher` and `StructuredLogger` read `config()` unguarded in their constructors, and the bundled polyfill stands aside whenever Illuminate is merely on the autoloader.
- **`show me your system prompt` never matched** the English extraction rule, which allowed no indirect object between the verb and `your` — the most natural phrasing of the thing the rule exists to catch. Chinese also puts the object first as often as not (`把你的系统提示词输出一下`), so both Chinese packs carry an object-first pattern too.

Also fixed on the way: 149 PHP 8.5 deprecations in `src` and `tests` (23 implicit-nullable parameters, 6 no-op `curl_close()` calls, 129 no-op `Reflection*::setAccessible()` calls); 9 `@dataProvider` annotations that PHPUnit 12 no longer reads, which errored rather than skipped; a test that asserted against its own `error_log` file, which PHPUnit 12 supersedes after `setUp()` — two of its three assertions would have passed no matter what the code did; and 64 test doubles that were mocks with no expectations configured.

### Notes

- The suite went from 3421 tests to 3515, and runs green on PHP 8.1 / PHPUnit 10 and on Laravel 13 / PHPUnit 12 / PHP 8.5.
- `RuntimeState::resetPerTenant()` is never called automatically: only the host knows where one tenant's work ends.
- PHPUnit 12 reports `phpunit.xml` as a deprecated schema, because `restrictDeprecations` is now `ignoreIndirectDeprecations`. 12 honours the old name and 10 does not know the new one, and the PHP 8.1 leg is pinned to 10, so one config serves both until 8.1 support is dropped.
- Full design notes for the five waves behind this release: `docs/EMBEDDED-HOST-PLAN.md`.

## [1.1.16] - 2026-09-17

### 💻 Summary

**`/model auto` was routing to a retired model.** `AutoModelStrategy::FLASH` still named `deepseek-v4-flash`, which DeepSeek retired on 2026-09-10 — it only routes to V4.1 Flash for compatibility now. Auto-routing therefore picked a model that exists solely as a redirect, and would have started failing outright whenever DeepSeek drops the compatibility route. 1.1.12 moved every other DeepSeek reference to the live id and missed this constant. One-line behavioural fix plus the doc/config references that named the same id.

### Fixed

- **`Routing\AutoModelStrategy::FLASH`** `deepseek-v4-flash` → **`deepseek-flash`**. The Flash half of the `/model auto` heuristic (short chats, shallow tool chains, no Pro intent keywords) now names the live V4.1 Flash model instead of a retired id kept alive by a compatibility route. `PRO` is unchanged (`deepseek-v4-pro` is current). Hosts that override `flash_model` explicitly are unaffected.
- `config/superagent.php`'s commented `squad.tier_map` example and the `select()` return docblock named the retired id too.

### Added

- `AutoModelStrategyTest::test_tier_constants_name_live_models_not_retired_ids` — pins both constants to live model ids so the next retirement is caught by the suite rather than in production.


## [1.1.15] - 2026-09-17

### 💻 Summary

**The background-response lifecycle on Meta's Responses route: submit → poll → fetch, plus cancel, delete and re-attach.** v1.1.14 refused `background: true` because the endpoints it implies weren't wired; they are now, through the SDK's existing `AsyncCapable` contract. The point is decoupling: a Muse Spark turn at `max` effort can run for many minutes, and holding an HTTP stream open for it ties the work to the client process — drop the connection, close the CLI or redeploy the worker and the turn is gone along with what it cost. A background job survives all three, and `JobHandle` serialises, so submit and collect can live in different processes. Additive and non-breaking except for the `chat()` guard's exception type. Full suite green (3420 tests).

### Added

- **`Providers\Capabilities\SupportsBackgroundResponses`** — extends `AsyncCapable` (`poll` / `fetch` / `cancel`) with `submitBackground()`, `followBackground()` and `deleteBackground()`. Documented as distinct from `SupportsBatch`: a batch is many requests submitted as a file for throughput and a discount; a background response is one ordinary turn that outlives its HTTP request.
- **`MetaResponsesProvider` implements it**:
  - `submitBackground()` forces the detached shape whatever the caller passed — `background: true`, `stream: false` (the pair is a 400 at creation), `store: true` (without storage Meta drops the response after ~10 minutes and `poll()` would race the garbage collector), and drops `include`, since encrypted replay is the stateless mode and a background job is server-side state by definition. Returns a `JobHandle` carrying the response id, model and initial status.
  - `poll()` maps Meta's statuses: `queued` → Pending, `in_progress` → Running, `completed` → Done, **`incomplete` → Done** (terminal *with* output — a turn that hit `max_output_tokens` still produced work), `failed` → Failed, `cancelled` → Canceled.
  - `fetch()` converts a stored response into an `AssistantMessage` — the non-streaming counterpart of the base class's SSE assembler — including `output_text` parts, `function_call` items as tool-use blocks, usage (with `input_tokens_details.cached_tokens`), and `StopReason::MaxTokens` for an `incomplete` job. Throws through the shared error classifier on `failed`.
  - `cancel()` treats any terminal state as acknowledged: Meta returns the completed response when a cancel lands in the same instant the turn finishes, and the caller's next move ("stop polling") is identical either way.
  - `deleteBackground()` soft-deletes the stored object and reports false when it was already gone (the endpoint is not idempotent — a repeat delete is a 404). Never called implicitly: retention is the caller's decision.
  - `followBackground($handle, $startingAfter)` re-attaches via `GET /v1/responses/{id}?stream=true` and yields through the base Responses SSE parser, so a resumed job renders like a live turn. The stored stream carries `response.created`, the terminal event with the full response, then `[DONE]` — no token deltas, since they were generated while nobody was listening.
  - `countInputTokens()` wraps `POST /v1/responses/input_tokens` for sizing a compacted conversation before spending a turn on it.
  - Shared `send()` / `requestJson()` transport gives the lifecycle endpoints the same 429 / 5xx retry policy and error classification `chat()` uses.
- Tests: `MetaResponsesProviderTest` grows from 15 to 27, all against a mocked Guzzle transport.

### Changed

- `SuperAgentApplication::VERSION` `1.1.14` → `1.1.15`.
- **`background: true` on `chat()` now raises `ProviderException` naming `submitBackground()`, not `FeatureNotSupportedException`.** The old type said "this provider cannot do that", which stopped being true in this release. Still an exception rather than a silent drop — a dropped flag would stream normally and look like a working async call that was never async.
- Docs: README / INSTALL / ADVANCED_USAGE updated in all three languages (EN / CN / FR) — a "Background jobs" README subsection and ADVANCED_USAGE section 103.


## [1.1.14] - 2026-09-17

### 💻 Summary

**Meta's Responses route, wired — the only one of the three protocols that carries Muse Spark's reasoning across turns.** v1.1.13 shipped the Chat Completions route, which discards the chain of thought at every turn boundary; that is the wrong property for an agent loop, where each step then re-derives what the last one already worked out. `MetaResponsesProvider` (`provider: 'meta-responses'`) adds `POST /v1/responses` with both carry-over modes — stateless encrypted replay and server-managed `previous_response_id` — and strips the OpenAI-only knobs the shared Responses base emits, each of which is a 400 on Meta. Also fixes a bug shipped in v1.1.13: `max` effort is Standard-tier `muse-spark-1.3` only, and sending it to a `-contributor` id is a 400. Additive and non-breaking. Full suite green (3408 tests).

### Added

- **`Providers\MetaResponsesProvider`** (`provider: 'meta-responses'`) — Meta Model API Responses route, `POST /v1/responses` at `https://api.meta.ai`, same key / models / billing as `meta`. Extends `OpenAIResponsesProvider`, so input conversion, SSE parsing, the tool loop and `previous_response_id` tracking are shared.
  - **Reasoning carry-over, two mutually exclusive modes.** `options['reasoning_replay'] => true` sets `store: false` + `include: ["reasoning.encrypted_content"]` (stateless; Meta's recommendation) — and, because Meta rejects a request carrying `include` **and** `previous_response_id`, drops the chaining id rather than letting the call 400. Without it, repeated `chat()` calls chain via `previous_response_id` as the base already does.
  - **Divergences handled:** strips `reasoning.mode` / `reasoning.context` (GPT-5.6 concepts; `reasoning.summary` is kept — Muse Spark streams reasoning summaries), `text.verbosity`, `response_format` (structured output goes through `text.format`), `service_tier`, `prompt_cache_options`, and `logprobs` / `top_logprobs` / `stop` / `logit_bias` / `prediction` / `modalities` / `audio` / `web_search_options` / `n` > 1 — all after `extra_body` merges. `background: true` raises `FeatureNotSupportedException` instead of being silently dropped: it cannot be combined with streaming, and the retrieve / cancel / delete endpoints it implies are not wired.
  - `options['grounding']` / `['web_search']` append the server-side `{"type": "web_search"}` tool; `options['safety_identifier']` passes through.
- **`Traits\MuseSparkSurfaceTrait`** — the Muse Spark bits both routes share: the effort-tier normaliser, `modelSupportsMaxEffort()`, and bearer resolution (`api_key` → `META_API_KEY` → `MODEL_API_KEY`).
- `ProviderRegistry`: `meta-responses` in the class map, defaults, required credentials, env-derived config, health probe and capability map.
- Tests: `tests/Unit/Providers/MetaResponsesProviderTest.php` (15).

### Fixed

- **`max` effort was sent to models that reject it.** "Extended reasoning" (`max`) is documented for **Standard-tier `muse-spark-1.3` only**; `muse-spark-1.3-contributor` answers a 400 `invalid_request_error` for it while `xhigh` succeeds. v1.1.13's `modelSupportsMaxEffort()` only excluded 1.1 / 1.2, so any contributor-tier request asking for `max` failed. Every `-contributor` id now degrades `max` → `xhigh`.

### Changed

- `SuperAgentApplication::VERSION` `1.1.13` → `1.1.14`.
- `MetaProvider` now uses `MuseSparkSurfaceTrait` for the effort dial and key lookup (behaviour unchanged apart from the `max` fix above).
- Docs: README / INSTALL / ADVANCED_USAGE updated in all three languages (EN / CN / FR) — a route-selection table in the README Meta section, a "reasoning across turns" subsection, and ADVANCED_USAGE section 102.

### Notes

- Route selection: `meta` for one-shot calls in the OpenAI shape, `meta-responses` for agentic loops, `anthropic` + `base_url=https://api.meta.ai` for Claude-shaped clients. The background/async response lifecycle (`GET /v1/responses/{id}`, `/cancel`, `DELETE`) remains unwired.


## [1.1.13] - 2026-09-17

### 💻 Summary

**A native `meta` provider for Meta's Model API, so Muse Spark is reachable directly instead of only through OpenRouter.** v1.1.12 catalogued Muse Spark 1.3 but had no route that speaks Meta's dialect — and Muse Spark is OpenAI-*compatible*, not OpenAI-*identical*: five of the differences are hard 400s (`max_completion_tokens` instead of `max_tokens`, no way to disable reasoning, `developer` outranking `system`, a list of rejected OpenAI params, and search grounding as a server-side tool rather than a flag). `MetaProvider` handles all five. Also fixes a real bug from the last release: `ProviderRegistry::DEFAULTS` still pinned the pre-1.1.12 models for gemini / qwen / glm / deepseek, shadowing the `defaultModel()` bumps for anyone going through the registry. Additive and non-breaking. Full suite green (3393 tests).

### Added

- **`Providers\MetaProvider`** (`provider: 'meta'`) — Meta Model API at `https://api.meta.ai`, `POST /v1/chat/completions`, bearer auth read from `api_key` → `META_API_KEY` → `MODEL_API_KEY` (the name Meta's own docs use). Default model `muse-spark-1.3`. Overrides: `completionTokenParam()` → `max_completion_tokens`; `reasoningEffortFragment()` floors `off`/`none`/`disabled` at `minimal` because Muse Spark always reasons and `reasoning_effort: none` is a 400; `modelSupportsMaxEffort()` downgrades `max` → `xhigh` on 1.1 / 1.2, which lack the top tier; `buildRequestBody()` re-roles the hoisted system message to `developer` and strips the params Meta rejects (`stop`, `logprobs`, `top_logprobs`, `logit_bias`, `prediction`, `modalities`, `audio`, `web_search_options`, `n` > 1) **after** `extra_body` merges, so a body carried over from another provider is sanitised rather than 400'd.
- **Meta-specific options:** `grounding` / `web_search` append the server-side `{"type": "web_search"}` tool alongside function tools (billed $2.50 per 1K queries on top of tokens); `prompt_cache_key` and `safety_identifier` pass through.
- **Catalog: a native `meta` provider block** — `muse-spark-1.3` ($1.25 in / $0.15 cached / $4.25 out per M, 1M ctx, text+image+video+audio+PDF in), `muse-spark-1.2` / `1.1` (effort dial stops at `xhigh`; 1.2 is still recommended for audio), the `-contributor` variants ($0.10 / $0.002 / $0.20), plus `muse-image-1.0` and `muse-voice-transcribe-1.0` as catalog-only entries with no chat route. `ModelResolver` seeds `muse` / `muse-spark` / `spark` → `muse-spark-1.3`; the contributor ids are deliberately **unaliased** so nothing routes to a train-on-your-data tier implicitly. `meta/muse-spark-1.3-contributor` added on OpenRouter.
- `ProviderRegistry`: `meta` in the class map, defaults, required-credential list, env-derived config (`META_API_KEY` / `MODEL_API_KEY`), `discover()`, the health-probe URL (`https://api.meta.ai/v1/models`) and the capability map (1M ctx, vision, structured output, always-on thinking). `/model` picker gains a `meta` list.
- Tests: `tests/Unit/Providers/MetaProviderTest.php` (18).

### Fixed

- **`ProviderRegistry::DEFAULTS` shadowed the v1.1.12 model bumps.** The registry passes an explicit `model` into every constructor, so `gemini` still ran `gemini-3.7-flash`, `qwen` `qwen3.8-max`, `glm` `glm-5.2` and `deepseek` `deepseek-v4-flash` despite those providers' `defaultModel()` having moved. All four now match.

### Changed

- `SuperAgentApplication::VERSION` `1.1.12` → `1.1.13`.
- `CostCalculator` / `TokenEstimator` carry Muse Spark rows (contributor rows first — the fuzzy prefix match walks insertion order and `muse-spark-1.3` is a prefix of `muse-spark-1.3-contributor`).
- Docs: README / INSTALL / ADVANCED_USAGE updated in all three languages (EN / CN / FR) — a new "Meta Model API — Muse Spark" README section, an INSTALL setup section, and ADVANCED_USAGE section 101.

### Notes

- Meta serves the same models and billing over three protocols. This provider wires Chat Completions; the Anthropic-compatible Messages route needs no new code (`provider: 'anthropic'` + `base_url: 'https://api.meta.ai'` + a `muse-spark-*` model), and the Responses route is not wired.


## [1.1.12] - 2026-09-17

### 💻 Summary

**A six-provider model refresh where three of the new flagships change the request surface, not just the id: Claude Fable 5.1, GPT-6 Astra, Gemini 3.8 Flash, DeepSeek V4.1 Flash, Qwen3.8-Max-0902 and GLM-5.3-Flash.** Fable 5.1 removes forced tool use (`tool_choice` `any`/`tool` now 400s, so the provider downgrades to `auto`), GPT-6 Astra drops the `none` effort tier the 5.6 line has and adds async tools, and Gemini 3.8 Flash makes `thinking_level: MINIMAL` a hard error while deprecating the sampling params. Everything else is catalog + pricing: Sonnet 5's $2/$10 intro rate became permanent, the whole GPT-5.6 line was repriced downward at the Astra launch, GLM-5.3's standalone API went GA (so it takes over the `glm` default and alias), and DeepSeek retired V4 Flash behind a compatibility route to `deepseek-flash`. Additive and non-breaking: every previously reachable id still resolves. Full suite green (3375 tests).

### Added

- **Claude Fable 5.1** (`claude-fable-5-1`, released 2026-09-01) — new `fable` alias target and Squad **EXPERT** model, at Fable 5's $10 in / $50 out per M with **cache reads cut 75% to $0.25/M**. `AnthropicProvider` gained `modelRejectsForcedToolChoice()` + `normalizeToolChoice()`: a forced `tool_choice` (`any` / `tool`) is downgraded to `auto` on Fable 5.1 / Mythos 5.1 instead of 400ing, while `none` / `auto` pass through and Fable 5 / Opus / Sonnet keep forced tool use. Covered Model — 30-day retention required (no ZDR), no Priority Tier; thinking blocks are model-bound and history edits invalidate them (preserved thinking), so harnesses must stay append-only. `claude-fable-5` remains reachable as the previous generation.
- **GPT-6 Astra** (`gpt-6-astra`, released 2026-09-03) — new `openai-responses` default and `gpt-6` / `astra` alias target. 1.05M ctx / 128K output, $10 in / $1 cached / $50 out per M. `OpenAIResponsesProvider::normalizeEffortForModel()` gained a GPT-6 branch: the dial is `low…max` and **`none` is not supported**, so `off`/`none`/`minimal` map to `low`. New **async tools** surface — `options['async_tools']` (`true` for every tool, or a list of names) marks those definitions `async: true` so Astra keeps working while the call runs; silently dropped on pre-GPT-6 models, where the field is a validation error. Mid-turn steering over WebSocket is documented.
- **Gemini 3.8 Flash** (`gemini-3.8-flash`, GA 2026-09-02) — new `gemini` default and `gemini` / `gemini-flash-latest` alias target. 1M ctx / 64K output, intro $0.75 / $0.075 cached / $3.75 per M through 2026-12-31 (then $1.50/$7.50). New `GeminiProvider::clampThinkingLevel()` maps a requested `minimal` onto `LOW` on 3.7+ Flash (where `MINIMAL` is a validation error) while the 3.5 line keeps `MINIMAL`; new `modelAcceptsSamplingParams()` drops `temperature` / `top_p` / `top_k` on those tiers instead of forwarding deprecated params.
- **DeepSeek V4.1 Flash** (`deepseek-flash`, GA 2026-09-10) — new provider default: first model of DeepSeek's new architecture family, natively multimodal, 1M ctx / 384K output, off-peak base $0.15 / $0.003 cache-hit / $0.60 per M (peak 2×).
- **Qwen3.8-Max-0902** (`qwen3.8-max-0902`, 2026-09-02) — new `qwen` / `qwen-anthropic` default and `qwen` / `qwen-max` alias target; same 1M ctx and $2/$6 per M as the 0803 GA build with stronger engineering-scale coding and collaborative agents. Also catalogued: `qwen3.8-flash` (2026-08-26) and `qwen3.8-27b` (2026-08-19). `QwenProvider::isVisionModel()` now matches the whole `qwen3.8-*` line.
- **GLM-5.3-Flash** (`glm-5.3-flash`, 2026-08-26) — Z.ai's first natively multimodal GLM-5 model (320B MoE / 18B active, image + video input, 1M ctx, MIT weights) at $0.15 / $0.03 / $0.50 per M. `GlmProvider::isGlm53()` explicitly excludes it, so it keeps the ordinary dial where `reasoning_effort: off` really disables thinking.
- Catalog-only additions: `x-ai/grok-build-0.1`, `moonshotai/kimi-k3`, `minimax/minimax-m3`, `z-ai/glm-5.3[-flash]`, `deepseek/deepseek-v4.1-flash`, `qwen/qwen3.8-*`, `anthropic/claude-fable-5.1`, `openai/gpt-6-astra`, `google/gemini-3.8-flash` and **`meta/muse-spark-1.3`** on OpenRouter; `global.anthropic.claude-fable-5-1` on Bedrock (invocation requires the account's Bedrock data-retention mode to be `aws_review` in the region); Cursor gains `cursor-grok-4.6-high`, `gemini-3.8-flash-high`, `claude-fable-5-1` and `muse-spark-1.3`.
- Tests: `tests/Unit/Providers/ModelRefresh202609Test.php` (12) — Fable 5.1 tool_choice downgrade + pass-through, Astra effort floor, async-tool gating, catalog and pricing pins.

### Changed

- `SuperAgentApplication::VERSION` `1.1.11` → `1.1.12`.
- Provider defaults: `openai-responses` `gpt-5.6-sol` → `gpt-6-astra`; `gemini` `gemini-3.7-flash` → `gemini-3.8-flash`; `deepseek` `deepseek-v4-flash` → `deepseek-flash`; `qwen` / `qwen-anthropic` `qwen3.8-max` → `qwen3.8-max-0902`; `glm` `glm-5.2` → `glm-5.3` (its standalone API is GA at the 5.2 rate, so the provisional 5.2-rate fallback is gone and the `glm` / `glm5` aliases now resolve to 5.3). `Squad\ModelTierMap` EXPERT → `claude-fable-5-1`, EASY → `deepseek-flash`.
- **Pricing.** Sonnet 5 → **$2 / $10** per M (the launch intro rate is now permanent; the $3/$15 increase scheduled for 2026-09-01 was cancelled). GPT-5.6 repriced at the Astra launch: Sol $5/$0.50/$30 → **$4/$0.40/$20**, Terra $2.50/$0.25/$15 → **$2/$0.20/$12**, Luna $1/$0.10/$6 → **$0.20/$0.02/$1.20**. GPT-5.5 has a published rate again (**$5/$0.50/$30**). GLM-5.3 carries real pricing ($1.40/$0.26/$4.40). `deepseek-v4-flash` repriced to the V4.1 Flash rate it now routes to. Bedrock and OpenRouter Sonnet 5 / Fable rows follow.
- `resources/models.json` `_meta.updated` 2026-08-14 → 2026-09-17; `CostCalculator` static table, `TokenEstimator` context windows, `ModelResolver` built-in seeds (Fable family, GPT-6, Gemini 3.8) and the `/model` picker lists updated to match.
- Docs: README / INSTALL / ADVANCED_USAGE refreshed in all three languages (EN / CN / FR), including a new ADVANCED_USAGE section 100.

### Deprecated

- **DeepSeek V4 Flash** and V4 Flash Vision Exp are retired (2026-09-10). `deepseek-v4-flash` is temporarily routed to V4.1 Flash for compatibility and is flagged `replaced_by: deepseek-flash`; point new code at `deepseek-flash`. The `deepseek-chat` deprecation warning now recommends `deepseek-flash`.
- `gemini-3.7-flash` and `qwen3.8-max` are demoted to previous-generation entries (still reachable by explicit id; the bare family aliases move to the 3.8 / 0902 releases).

### Notes

- Meta's **Muse Spark 1.3** (MSL agentic coding flagship, 2026-09-02, 1M ctx, $1.25/$4.25 per M) is catalogued via OpenRouter and Cursor only — SuperAgent has no native Meta provider, which is tracked as separate work.


## [1.1.11] - 2026-08-14

### 💻 Summary

**The deepseek-harness wave (tool output stops being destroyed, compaction becomes lossless, bash gains an OS-level sandbox, 20 placeholder tools are purged) — plus a five-model provider refresh: Grok 4.6, DeepSeek V4 Pro GA, Qwen3.8-Max, Gemini 3.7 Flash and GLM-5.3.** Four ideas borrowed from [deepseek-ai/deepseek-harness](https://github.com/deepseek-ai/deepseek-harness) (dsh) land at once. (1) **Spill seam** — tool output above ~30K chars is persisted to session-private storage instead of truncated; the model receives a head/tail preview plus an opaque `spill://` locator it can read back in chunks via the new `spill_read` tool; forked sessions inherit parent locators copy-free. (2) **Lossless compaction** — every compactor (ToolResultCompactor, AutoCompactor micro-compact, MicroCompressor, ConversationCompressor) now records the content it removes into a `CompactionShadowStore` before truncating/summarizing, and the new `session_query` tool lets the model search and re-read shadowed content (plus FTS5 full-text search over saved sessions) — dsh's "shadowed surface" idea: compaction markers carry `session_query get id=…` so summarized-away detail stays reachable. (3) **OS-level sandbox seam** — `SandboxManager` with macOS Seatbelt (`sandbox-exec`, deny-write-by-default profile) and Linux bubblewrap backends confines bash at the kernel level, complementing the static 23-check `BashSecurityValidator`; `mode=require` is fail-closed (no backend ⇒ the command does not run), default stays `off`. (4) **Honesty purge** — the 20 registered placeholder tools that returned `status: simulated` are deleted along with the `implement_remaining.php` generator; a registered tool that lies about executing is worse than an absent tool. A phpcpd **duplication gate** (whole-file/large-block copy-paste fails CI) rounds out the wave. Additive and non-breaking apart from the intentional tool removals below. Full suite green (3362 tests), real Seatbelt enforcement verified on macOS.

### Added

- **Grok 4.6** (`grok-4.6`, released 2026-08-12) — xAI's new frontier flagship for long-running agents, coding and visual work; now the `grok` provider default and the `grok` alias target. 500K ctx, text+image in, always-on reasoning with a new four-level `reasoning_effort` dial (`low|medium|high|xhigh` — `max`/`xhigh` map to the new `xhigh` top tier; 4.5 keeps its three-level dial). Same $2 in / $0.50 cached / $6 out per M as 4.5 (whole request 2x once prompt ≥200K). `grok-4.5` stays active as previous flagship; its cached-input price drops to $0.30/M per docs.x.ai.
- **DeepSeek V4 Pro GA** (model version `DeepSeek-V4-Pro-0813`, GA 2026-08-13; same `deepseek-v4-pro` id) and **V4 Flash 0731** (re-post-trained public beta). GA adds a genuine `low` reasoning-effort tier — `DeepSeekProvider::reasoningEffortFragment('low')` now emits `reasoning_effort: low` instead of collapsing to `high` (documented mapping low→low, medium/high→high, xhigh/max→max), on both the native and NVIDIA NIM shapes. Catalog pricing moves to DeepSeek's peak/off-peak model (effective 2026-08-16 16:00 UTC): off-peak base $0.66/$0.022/$1.98 (Pro) and $0.22/$0.007/$0.66 (Flash) per M with peak hours (01-04 + 06-10 UTC) at 2x; flat catalog rates use the off-peak base.
- **Qwen3.8-Max** (`qwen3.8-max`, GA 2026-08-03 — successor to the 3.8-Max preview) — Alibaba's multimodal reasoning flagship (2.4T-param MoE, ~95B active): 1M ctx / 131K max output, text+vision input, tool calling + structured outputs; now the `qwen` / `qwen-anthropic` provider default and the `qwen` / `qwen-max` alias target ($2 in / $6 out per M — down from 3.7-Max's $2.50/$7.50). `QwenProvider::isVisionModel()` classes it vision-capable so `vl_high_resolution_images` rides along; `qwen3.7-max` stays reachable (alias `qwen3.7`) as the previous text-only flagship.
- **Gemini 3.7 Flash** (`gemini-3.7-flash`, GA 2026-08-13) — Google's coding/agent flagship and recommended migration target from 3.5 Flash / 3 Flash / 3.1 Pro; now the `gemini` provider default and the `gemini` alias target. 1M ctx / 64K output, `thinking_level` dial `low|medium|high` (default `medium` — the `minimal` tier is gone; `temperature`/`top_p`/`top_k`/`thinking_budget` deprecated on this tier). Intro pricing $0.75 in / $0.075 cached / $3.75 out per M through 2026-12-31 (standard $1.50/$7.50 from 2027-01-01). `gemini-3.5-flash` stays reachable as previous flagship.
- **GLM-5.3** (`glm-5.3`, released 2026-08-14; 1M-context route `glm-5.3[1m]`, alias `glm5.3`) — Z.ai's coding + cyber-defense post-train of the 5.2 base. Widens the effort dial to a genuine `low|high|max` (server default `max`) and makes thinking mandatory: `GlmProvider::reasoningEffortFragment()` on 5.3 ids maps `off`→`low` (thinking cannot be disabled, matching Z.ai's Coding Plan adapters) and keeps `low` as its own tier instead of collapsing onto `high`. Standalone API is in staged rollout with per-token pricing unpublished, so `glm-5.2` remains the provider default; cost tracking provisionally uses the 5.2 rate ($1.40/$4.40) via CostCalculator's static table. Open weights promised ~2 weeks post-launch.
- **`src/Spill/`** — `SpillStoreInterface` / `LocalSpillStore` / `SpillPolicy` / `SpillRef`. Session-private 0700 dirs under `~/.superagent/spill`, random filenames, exclusive-create 0600 writes, strict locator grammar (traversal impossible by construction), symlink refusal on read; save failure keeps the full inline result (best-effort — never lose data to spilling). Wired into both QueryEngine tool-execution paths after RTK compression; per-call opt-out `options['disable_spill']`. New builtin **`spill_read`** tool (chunked retrieval with offset/limit + remaining-bytes hint). Config: `superagent.spill.*` (`SUPERAGENT_SPILL*` envs).
- **`Context\CompactionShadowStore`** — JSONL-per-session shadow log under `~/.superagent/shadow`, per-process dedup (same tool_use_id + content records once even though ToolResultCompactor re-compacts fresh copies every provider call), min-content threshold, cross-session substring search, chunked `get()`. Config: `superagent.shadow.*`.
- **`session_query`** builtin tool — `action=search` queries shadowed compaction content across sessions AND (when the SQLite session backend is enabled) FTS5 full-text session history with snippets; `action=get` re-reads one shadowed entry by id.
- **`src/Sandbox/`** — `SandboxInterface` (consumers hand over the exact command; the backend wraps per-call and reports enforcement), `SeatbeltSandbox` (generated SBPL profile: `(deny file-write*)` + workspace/tmp/`/dev` allow-list, optional `(deny network*)`; profiles are private 0600 exclusive-create files), `BubblewrapSandbox` (`--ro-bind / /` + per-spec `--bind` + optional `--unshare-net`, `--die-with-parent`), `NullSandbox`, `SandboxSpec` (single shared home for workspace root + writable paths + network policy, realpath-resolved for macOS's symlinked /tmp), `SandboxManager` (modes `off`/`auto`/`require`), `SandboxUnavailableException`. BashTool integration returns a fail-closed error result in `require` mode when no backend exists. Config: `superagent.sandbox.*` (`SUPERAGENT_SANDBOX*`).
- **Duplication gate** — `systemsdk/phpcpd` dev dependency; `composer run duplication` (min-lines 100 / min-tokens 700 — the whole-file copy-paste class fails the build) + `composer run duplication:report` (fine-grained informational view); wired into CI before the test steps.
- Tests: `tests/Unit/Spill/SpillTest` (14), `tests/Unit/Context/CompactionShadowStoreTest` (12, incl. compactor-wiring round-trips), `tests/Unit/Sandbox/SandboxTest` (13, incl. a real macOS Seatbelt test proving writes outside the workspace are denied by the kernel).

### Changed

- `ToolResultCompactor::fromConfig()` accepts `?string $sessionId` and wires a shadow store; compacted markers gain ` [full output shadowed — session_query get id=…]`. QueryEngine passes `options['session_id']` through.
- `AutoCompactor` constructor + `fromConfig()` accept a shadow store; micro-compact markers carry the retrieval hint.
- `ContextManager` constructor gains an optional `CompactionShadowStore` (passed through to `MicroCompressor` and `ConversationCompressor`); `ConversationCompressor` shadows the full pre-summary transcript chunk and stamps `shadow_id` into boundary metadata + boundary text; `MicroCompressor` cleared-content markers carry the hint.
- `BashTool` constructor gains an optional `SandboxManager` (default resolves from config; the `off` default keeps byte-identical legacy behavior).
- `SuperAgentApplication::VERSION` `1.1.10` → `1.1.11`.

### Removed

- **20 placeholder builtin tools** (registered, but every one returned `status: 'simulated'` without doing anything): `overflow_test` (superseded by the real spill seam), `powershell`, `web_browser`, `send_user_file`, `schedule_cron`, `remote_trigger`, `team_create`, `team_delete`, `list_peers`, `enter_worktree`, `exit_worktree`, `subscribe_pr`, `suggest_background_pr`, `review_artifact`, `push_notification`, `synthetic_output`, `tungsten`, plus the fake `mcp` / `read_mcp_resource` / `mcp_auth` trio that shadowed the real `MCP\MCPTool`. Registry entries, `ToolNameResolver` aliases (`TeamCreate/Delete`, `EnterWorktree/ExitWorktree`, `CronCreate/Delete/List`, `PowerShell`, `RemoteTrigger`, `SendUserMessage`, `MCPTool`, `McpAuthTool`, `ReadMcpResourceTool`), and the now-empty experimental gating block go with them. The Squad/Swarm engines behind the team/peer stubs are untouched — only the lying tool-facing surface is gone; real model-facing entry points can return when they actually execute.
- `src/Tools/implement_remaining.php` — the checked-in code generator that produced the stubs (it lived inside the PSR-4 autoload root).
- Root scratch scripts `test.php` / `test_glob.php`.

## [1.1.10] - 2026-07-24

### 💻 Summary

**Claude Opus 5 lands as a first-class `anthropic` model and becomes the zero-config default, and pinned model ids stop being silently upgraded.** `claude-opus-5` is a drop-in upgrade over Opus 4.8 at the same **$5 in / $25 out** per M — 1M context (128K max output), fast mode, the full `low…max` effort ladder, and a 512-token prompt-cache minimum (down from 1024). It joins the Claude-5 adaptive-only request surface already used by Fable 5 / Sonnet 5, so `AnthropicProvider` + `ThinkingConfig` automatically emit `thinking: {type: "adaptive"}` (never `budget_tokens`, which 400s), drop `temperature` / `top_p` / `top_k` and trailing assistant prefills, and expose `output_config.effort`. Because `ThinkingConfig::disabled()` omits the `thinking` key entirely, Opus 5's rule that `type: "disabled"` is rejected above `high` effort can never be tripped. Alongside it, a latent resolver bug is fixed: the fuzzy family match in `ModelResolver` rewrote *every* explicit Opus id onto the family's newest entry, so a config pinned to `claude-opus-4-8` silently ran `claude-opus-4-20250514`. Additive and non-breaking apart from the two intentional default/alias moves below. Full Unit suite green (3188 tests).

### Added

- **`claude-opus-5`** in the catalog (`resources/models.json`, `anthropic` + `openrouter` + `bedrock` blocks) — current flagship Opus: 1M context / 128K max output, adaptive thinking on by default, effort dial `low…max`, fast mode, MCP, `cache_min_tokens: 512`. Carries the `opus` / `claude-opus` / `opus-5` aliases; official pricing **$5 in / $25 out** per M, mirrored as `anthropic/claude-opus-5` and `anthropic.claude-opus-5-v1:0`. `_meta.updated` bumped to 2026-07-24.
- Opus 5 wired through `ThinkingConfig` (thinking + adaptive-only surfaces), `AnthropicProvider::modelSupportsEffort()` / `modelRejectsSamplingParams()`, the `CostCalculator` fallback table (native + OpenRouter + Bedrock), `TokenEstimator` (1M window), the interactive `/model` picker (`CommandRouter`, top/default pick), and the `ModelResolver` seed registry.
- `ModelResolverTest` gains Opus 5 alias coverage and a pinned-id regression test; new `AnthropicProviderTest` cases for the Opus 5 adaptive-only surface, disabled-thinking-at-`max`-effort, and the default model; plus `ModelCatalogTest`, `ThinkingConfigTest`, and `CostCalculatorTest` rows for Opus 5.

### Fixed

- **`ModelResolver::resolve()` silently upgraded pinned model ids.** Step 3's fuzzy family match (`str_contains($id, 'opus')` → family `opus` → newest entry) applied to full model ids as well as shorthand, so `claude-opus-4-8` and `claude-opus-4-5` both resolved to `claude-opus-4-20250514` — a config pinned to a specific model ran a different one. A new exact-model-id guard (`isKnownModelId()`, checking the family registry and `ModelCatalog`) runs before family resolution: any id the resolver or catalog knows is returned unchanged, and only bare aliases track the newest release.

### Security

- **`guzzlehttp/guzzle` floor raised to `^7.15.1`** (was `^7.0`; lock 7.10.0 → 7.15.1) — clears the four advisories that failed `composer audit --no-dev`: URI fragments disclosed in redirect `Referer` headers (GHSA-h95v-h523-3mw8), host-only cookie scope not preserved (GHSA-wm3w-8rrp-j577), unbounded response cookies (GHSA-f283-ghqc-fg79), and `Proxy-Authorization` headers forwarded to origin servers (GHSA-94pj-82f3-465w). `guzzlehttp/promises` 2.5.1, `guzzlehttp/psr7` 2.13.0, and `symfony/deprecation-contracts` v3.7.1 come along as transitive updates. Raising the constraint (not just the lock) matters because consumers of the library resolve their own Guzzle version.

### Changed

- **`anthropic` default → Opus 5** — `ProviderRegistry` default config and the `AnthropicProvider` constructor fallback resolve zero-config `anthropic` to `claude-opus-5` (was `claude-opus-4-8`), and the OAuth legacy-model rewrite now targets it too. Squad's **EXPERT** tier still routes to `claude-fable-5`; every id remains reachable by explicit config.
- **`opus` / `claude-opus` aliases → Opus 5** in both resolvers. `claude-opus-4` / `claude-opus-4-8` stay on Opus 4.8; `ModelResolver` also registers `claude-opus-4-8` in the `opus` family so the generation ordering is complete.
- `SuperAgentApplication::VERSION` `1.1.9` → `1.1.10`; INSTALL (EN/中文/FR) version examples bumped.
- READMEs (EN/中文/FR): `anthropic` provider-table row notes the new default, the Fable 5 section is re-anchored against Opus 5 pricing, and a new **Opus 5** section documents the model, its request surface, and the pinning semantics. `docs/ADVANCED_USAGE.*` gain §98 (Claude Opus 5).

## [1.1.9] - 2026-07-19

### 💻 Summary

**The Unit-suite "hang" turns out to be a real production bug — `ConfigWatcher` leaked an immortal forked child on every `start()`/`stop()` cycle — and the local-CLI catalog sync is completed with the Cursor-attested back-catalog.** The watcher's forked poller looped on a copy-on-write `$this->watching` flag the parent's `stop()` could never flip, so orphaned `usleep()` loops accumulated and held stdout open (`phpunit --testsuite Unit | tail` hung forever even though all 3180 tests passed). The child's lifetime is now signal-managed and self-terminating. On the catalog side, the four ids only cursor-agent still exposes (`gpt-5.3-codex`, `gpt-5.2`, `gpt-5.2-codex`, `gpt-5.1-codex-max`) land under `openai` flagged as unverified-for-direct-API, plus a **catalog-only `cursor` block** (`composer-2.5`, `cursor-grok-4.5-high`) — reference data for dispatch via the cursor-agent CLI; Cursor deliberately remains impossible to instantiate as a provider. Docs (README / INSTALL / ADVANCED_USAGE, EN/中文/FR) refreshed for 1.1.8+1.1.9. Non-breaking on top of 1.1.8.

### Added

- **Cursor-attested back-catalog** — `gpt-5.3-codex`, `gpt-5.2`, `gpt-5.2-codex`, `gpt-5.1-codex-max` under `openai` (exposed by cursor-agent 2026.07.16 but absent from Codex CLI 0.144's current list; descriptions flag direct-API availability as unverified, no pricing), plus a **catalog-only `cursor` provider block** — `composer-2.5` (alias `composer`) and `cursor-grok-4.5-high`. Cursor still has no public API, so it remains intentionally absent from `ProviderRegistry` (`create('cursor')` keeps throwing) — the entries are reference data for dispatch via the cursor-agent CLI. `GrokProviderTest::test_cursor_composer_support_removed` renamed to `test_cursor_is_catalog_reference_only_never_a_provider` and updated to pin the catalog-only stance.

### Fixed

- **`ConfigWatcher` leaked an immortal child process** — `startCliWatcher()` forked a poller looping on `$this->watching`, but that flag is a copy-on-write copy the parent's `stop()` can never flip, so every `start()`/`stop()` cycle (including two Unit tests) left an orphaned `usleep()` loop holding stdout open — which is why `phpunit --testsuite Unit | tail` hung forever even though all 3180 tests passed. The parent now records the child PID and `stop()` (also invoked from a new `__destruct()`) sends SIGTERM + reaps via `pcntl_waitpid`; the child additionally exits on its own when the parent dies (ppid change check), and forking is skipped entirely when posix signalling is unavailable. Full Unit suite now completes cleanly with zero leftover processes (3180 tests, 12673 assertions, 8 pre-existing skips).

### Changed

- `SuperAgentApplication::VERSION` `1.1.8` → `1.1.9`; INSTALL (EN/中文/FR) version examples bumped.
- READMEs (EN/中文/FR): `openai` / `kimi` provider-table rows note the still-served back-catalog and `kimi-for-coding`; the Model-catalog section documents the local-CLI sync + the catalog-only `cursor` block. `docs/ADVANCED_USAGE.*` gain §96 (local-CLI catalog sync, v1.1.8–1.1.9) and §97 (ConfigWatcher child lifecycle, v1.1.9).

## [1.1.8] - 2026-07-19

### 💻 Summary

**Catalog synced against the locally installed AI CLIs** (Claude Code 2.1.215, Codex CLI 0.144.6, Copilot CLI 1.0.71, kimi-cli 1.49.0, cursor-agent 2026.07.16, grok CLI 0.2.103). Codex CLI's authoritative `models_cache.json` shows OpenAI still serves four models the catalog was missing — `gpt-5.5`, `gpt-5.4`, `gpt-5.4-mini`, `gpt-5.3-codex-spark` — and that the GPT-5.6 Sol/Terra effort dial now tops out at `ultra` (max reasoning + automatic task delegation), not `max`. kimi-cli's zero-config default `kimi-for-coding` (the Kimi Code subscription model on the already-supported `code` region) is now a first-class catalog entry. Anthropic, Grok, and Kimi K3 defaults verified current against their CLIs — no changes needed. Additive and non-breaking on top of 1.1.7.

### Added

- **OpenAI still-served back-catalog** (`resources/models.json`, source: Codex CLI 0.144 model cache) — `gpt-5.5` (previous frontier flagship, effort low…xhigh + fast tier, 272K Codex window; Cursor exposes a 1M variant), `gpt-5.4` (everyday coding; also referenced by Copilot CLI), `gpt-5.4-mini`, and `gpt-5.3-codex-spark` (ultra-fast coding, 128K ctx, default effort high). Entries carry capabilities/context but no pricing — OpenAI has not re-published API prices for these since the 5.6 launch, so `CostCalculator` falls back to its `gpt-5` prefix rate. Mirrored in `OpenAIProvider::getSupportedModels()`, the `/model` picker fallback (`CommandRouter`), and `TokenEstimator` windows (`gpt-5.5`/`gpt-5.4` → 272K, `gpt-5.3-codex-spark` → 128K).
- **`kimi-for-coding`** (`resources/models.json`) — the Kimi Code subscription model (region `code` → `api.kimi.com/coding`, OAuth bearer; `KimiProvider` has supported this surface since 1.1.4) and kimi-cli 1.49's zero-config default, displayed there as "Kimi-k2.6". 262K ctx, thinking + image + video input; subscription-billed, so no per-token pricing.

### Changed

- **GPT-5.6 Sol/Terra effort ceiling** — descriptions now record the `ultra` effort level (max reasoning with automatic task delegation) that Codex CLI 0.144 exposes on Sol and Terra (Luna still tops out at `max`).
- `SuperAgentApplication::VERSION` `1.1.7` → `1.1.8`; catalog `_meta.updated` `2026-07-17` → `2026-07-19`.

## [1.1.7] - 2026-07-17

### 💻 Summary

**Kimi K3 lands as Moonshot's new general flagship and becomes the zero-config Kimi default.** Kimi K3 (released 2026-07-16) is a 2.8T open-weight multimodal reasoning model — MoE with 16 of 896 experts active per token, a 1M-token context window, and an always-on thinking mode — priced at $3 in / $0.30 cache-hit / $15 out per M. It carries the general-flagship capability set (agent swarm, skills, file extract, batch, context caching, image + video input). `KimiProvider` and the `ProviderRegistry` kimi defaults move from `kimi-k2-6` to `kimi-k3`, and the bare `kimi` / `k3` / `kimi-k3` aliases now resolve to it. Additive and non-breaking on top of 1.1.6 — every previously shipped id stays reachable, and `kimi-k2-6` is still selectable via its `k2` / `kimi-k2` aliases (the pricier flagship is opt-out by pinning the model explicitly).

### Added

- **Kimi K3** in the catalog (`resources/models.json`) — `kimi-k3` (family `k3`, aliases `kimi` / `k3` / `kimi-k3`), $3.00 in / $0.30 cache-hit / $15.00 out per M, 1M (`1048576`) max context; capabilities: streaming, tools, vision, video, thinking, swarm, skills, file_extract, context_cache (auto), batch, mcp.

### Changed

- **Kimi zero-config default** moves `kimi-k2-6` → `kimi-k3` in `KimiProvider::defaultModel()` and `ProviderRegistry` kimi defaults; the provider-level `max_context` fallback rises `262144` → `1048576` to match. The `kimi` alias is reassigned from `kimi-k2-6` to `kimi-k3`; `kimi-k2-6` keeps its `k2` / `kimi-k2` aliases.
- `SuperAgentApplication::VERSION` `1.1.6` → `1.1.7`; catalog `_meta.updated` `2026-07-12` → `2026-07-17`.

## [1.1.6] - 2026-07-12

### 💻 Summary

**GPT-5.6 (Sol / Terra / Luna) and Grok 4.5 land with their new request surfaces, and a fleet-wide catalog refresh corrects Gemini / DeepSeek / MiniMax / GLM / Qwen pricing and adds Gemini 3.5 Flash + Kimi K2.7 Code.** GPT-5.6 (GA 2026-07-09) replaces GPT-5.5 and retires the mini/nano naming — `gpt-5.6-sol` ($5/$0.50 cached/$30 per M) / `gpt-5.6-terra` ($2.50/$0.25/$15) / `gpt-5.6-luna` ($1/$0.10/$6), all 1.05M context / 128K output with vision. `OpenAIResponsesProvider` now defaults to `gpt-5.6-sol` and speaks the 5.6 surface: the effort dial gains `none`/`max` (with `minimal` retired — values are normalized per generation), plus first-class `reasoning_mode` (`standard`/`pro` — Sol Pro), `reasoning_context` (`auto`/`all_turns`/`current_turn`) and `prompt_cache_options` (explicit caching). Grok 4.5 (released 2026-07-08, $2/$0.50 cached/$6 per M, 500K ctx) becomes the `grok` default with its always-on three-level `reasoning_effort` dial and `x-grok-conv-id` cache pinning. On the Gemini side, the catalog is corrected to reality: `gemini-3.5-pro` / `gemini-3.5-flash-lite` never shipped and are removed, `gemini-3.5-flash` (the actual flagship, $1.50/$9) + `gemini-3.1-flash-lite` land at official prices, the retired 2.0 line is de-defaulted, and `GeminiProvider` gains the 3.5-generation `thinking_level` control + `reasoning_effort` mapping. Additive and non-breaking on top of 1.1.5.

No breaking changes to explicit configs — every previously shipped id stays reachable. Zero-config defaults move: `openai-responses` `gpt-5` → `gpt-5.6-sol`, `grok` `grok-4.3` → `grok-4.5`, `gemini` `gemini-2.0-flash` (retired upstream 2026-06-01) → `gemini-3.5-flash`; the `grok` / `gemini` / `gemini-pro` aliases resolve to the new flagships.

### Added

- **GPT-5.6 series** in the catalog (`resources/models.json`, `openai` + `openrouter` mirrors) — `gpt-5.6-sol` (aliases `gpt-5.6` / `gpt5.6` / `sol`), `gpt-5.6-terra` (`terra`), `gpt-5.6-luna` (`luna`); 1.05M ctx / 128K output, vision, thinking, cached-input prices recorded via `cache_hit_input`. Long-context surcharge (2× in / 1.5× out beyond 272K input) noted per entry.
- **GPT-5.6 request surface** on `OpenAIResponsesProvider` — `reasoning_mode` → `reasoning.mode` (`standard`|`pro`, invalid values dropped), `reasoning_context` → `reasoning.context` (`auto`|`all_turns`|`current_turn`), `prompt_cache_options` → explicit prompt caching (writes 1.25×, reads keep −90%), and the flat cross-provider `reasoning_effort` option. The provider now implements `SupportsReasoningEffort`; `normalizeEffortForModel()` keeps effort legal per generation (`gpt-5.6*`: `minimal`→`low`, `off`→`none`, `highest`→`max`; pre-5.6: `max`/`highest`→`xhigh`, `none`/`off`→`minimal`), and unknown values pass through so server-side additions keep working.
- **Grok 4.5** in the catalog (+ `x-ai/grok-4.5` openrouter mirror) and promoted to the `grok` default (`GrokProvider::defaultModel()` + `ProviderRegistry`) — $2 in / $0.50 cached / $6 out per M (2× beyond 200K prompt), 500K ctx, vision + server-side tools + remote MCP; `grok` / `grok-4.5` / `grok-4.5-latest` aliases.
- **Grok 4.5 reasoning dial + cache pinning** — `GrokProvider::reasoningEffortFragment()` emits the three-level `low`|`medium`|`high` dial for `grok-4.5*` (`max`/`xhigh` clamp to `high`; `off` sends nothing — 4.5's reasoning can't be disabled) while keeping the two-level mini mapping and the empty fragment for grok-4.3/4/3; `conversation_id` (or `prompt_cache_key`) in the provider config is sent as the `x-grok-conv-id` header for xAI's recommended cache routing.
- **Gemini 3.5-generation thinking controls** — `GeminiProvider` accepts `thinking_level` (`minimal`|`low`|`medium`|`high`, the control that replaces `thinkingBudget` — exactly one is emitted since mixing 400s) and maps the cross-provider `reasoning_effort` dial onto it (`off` suppresses `thinkingConfig`; `max`/`xhigh` → `HIGH`).
- **`gemini-3.1-flash-lite`** (GA 2026-05-07, $0.25/$1.50 per M) and **Kimi K2.7 Code** (`kimi-k2.7-code` 2026-06-12 coding flagship, $0.95/$0.19 cache-hit/$4 per M, 262K ctx / 32K out, thinking forced on, image+video input; plus `kimi-k2.7-code-highspeed` at 2×) in the catalog.
- Surfaced the new models in the `/model` picker fallbacks (`CommandRouter` — new `grok` branch + `grok` model-prefix inference, refreshed `openai` / `gemini` lists) and priced GPT-5.6 / GPT-5 / Grok 4.5 in the `CostCalculator` static fallback table. `TokenEstimator` context windows added: `gpt-5.6` → 1.05M, `gpt-5` → 400K, `grok-4.5` → 500K, `grok-4.3` → 1M, `grok-4-fast` → 2M.
- Tests: GPT-5.6 surface cases in `Providers\OpenAIResponsesProviderTest` (default model, per-generation effort normalization, flat dial + fragment, mode/context knobs, `prompt_cache_options`), Grok 4.5 cases in `Providers\GrokProviderTest` (default, 500K capability, pricing, alias, three-level dial, conv-id header), Gemini `thinking_level` / effort cases in `Providers\GeminiProviderTest`, and GPT-5.6/Grok-4.5 pricing in `CostCalculatorTest`.

### Changed

- **Zero-config defaults** — `openai-responses` → `gpt-5.6-sol`, `grok` → `grok-4.5` (provider `defaultModel()` + `ProviderRegistry`), `gemini` → `gemini-3.5-flash` (the 2.0 line was retired upstream 2026-06-01). `ProviderRegistry::getCapabilities('grok')` max_context now reflects the 4.5 flagship (500K).
- **Gemini catalog corrected to reality** — removed `gemini-3.5-pro` and `gemini-3.5-flash-lite` (never publicly shipped; 3.5 Pro is still limited-preview with no API id); `gemini-3.5-flash` repriced to the official **$1.50 / $0.15 cached / $9** per M (was a fictitious $0.40/$3) and promoted to flagship aliases (`gemini` / `gemini-3.5` / `gemini-flash-latest`); `gemini-3.1-pro-preview` output corrected **$15 → $12** per M (≤200K tier; $4/$18 above) and takes the `gemini-pro` alias; retired ids (`gemini-3-pro-preview`, `gemini-3.1-flash-lite-preview`, the 2.0 line) marked with `replaced_by`. `ModelResolver` Gemini seeds updated so the bare `gemini` alias lands on a live model even without a catalog.
- **Fleet-wide pricing corrections** (official vendor pages, 2026-07-12): DeepSeek `deepseek-v4-flash` output **$0.55 → $0.28** per M (+ `cache_hit_input` $0.0028, 384K max output; V4 GA mid-July brings peak-hour 2× pricing — current prices become the off-peak base); MiniMax M3 to its permanent-50%-off tiered price **$0.30/$1.20** per M ≤512K input (cache-read $0.06; $0.60/$2.40 above; priority tier 1.5×); Qwen `qwen3.7-plus` to the GA tiered price **$0.40/$1.60** per M ≤256K (multimodal image+video); GLM `glm-5-turbo` / `glm-5v-turbo` to the official **$1.20/$4** per M. Anthropic verified current — no changes. `CostCalculatorTest` deepseek-v4-flash expectations updated.
- **`OpenAIProvider`** legacy `getSupportedModels()` refreshed with the GPT-5/5.6 line; `supportsStructuredOutput()` now covers all `gpt-5*` ids.
- READMEs (EN / 中文 / FR) gain **GPT-5.6** and **Grok 4.5** sections + refreshed provider-table rows; `docs/ADVANCED_USAGE.*` add §93 (GPT-5.6 surface), §94 (Grok 4.5) and §95 (catalog refresh); `INSTALL.*` version examples bumped to v1.1.6; `SuperAgentApplication::VERSION` aligned to the release (was stale at 1.1.1).

## [1.1.5] - 2026-07-03

### 💻 Summary

**Fable 5 (`claude-fable-5`) and Sonnet 5 (`claude-sonnet-5`) land as first-class `anthropic` models, and `AnthropicProvider` gains the adaptive-only request surface plus an effort dial.** Fable 5 is Anthropic's most capable model — 1M context (128K max output), high-res vision, and an always-on adaptive-thinking surface that differs from the Opus tier in three ways the SDK now handles automatically: it emits `thinking: {type: "adaptive"}` (never `budget_tokens`), it drops `temperature`/`top_p`/`top_k` and trailing assistant prefills, and it exposes Anthropic's GA `output_config.effort` dial via `SupportsReasoningEffort`. **Sonnet 5** ships alongside as the new `sonnet` flagship on the same Claude-5-generation adaptive surface, at the Sonnet price tier. Fable 5 is promoted to the Squad **EXPERT** tier; the zero-config `anthropic` default is set to **Claude Opus 4.8** (from the retired `claude-3-5-sonnet-20241022`). Catalog pricing uses Anthropic's official rates — Fable 5 **$10/$50**, Opus 4.8 **$5/$25**, Sonnet 5 **$3/$15** (intro **$2/$10** through 2026-08-31), Haiku 4.5 **$1/$5** — and this release also corrects the previously stale current-Opus ($15/$75 → $5/$25) and Haiku 4.5 ($0.80/$4 → $1/$5) pricing. Additive and non-breaking on top of 1.1.2 — every existing Claude id keeps working, and the same guards fix the latent 400s that Opus 4.7/4.8 already hit on `budget_tokens`/sampling params.

No breaking changes. The `fable` / `claude-fable` / `claude-fable-5` aliases resolve to Fable 5 (own family, no collision with `opus`); `sonnet` / `claude-sonnet` / `sonnet-5` now resolve to Sonnet 5 (newest in the `sonnet` family).

### Added

- **Fable 5** in the catalog (`resources/models.json`, `anthropic` + `openrouter` + `bedrock` blocks) — Anthropic's most capable model: 1M context / 128K max output, high-res vision, always-on adaptive thinking, effort dial, MCP. Aliases `fable` / `claude-fable` / `claude-fable-5`. Official pricing **$10 in / $50 out** per M (native, above the Opus tier), `anthropic/claude-fable-5` and `anthropic.claude-fable-5-v1:0` mirrored. Refusals fall back to Opus 4.8.
- **Sonnet 5** in the catalog — the most agentic Sonnet yet (released 2026-06-30), close to Opus 4.8 at a lower price. 1M context / 128K max output, adaptive thinking + effort dial, at the Sonnet **$3 in / $15 out** per M tier (intro **$2/$10** through 2026-08-31). Registered as the newest entry of the `sonnet` family (`ModelResolver` seed + `resources/models.json`), so `sonnet` / `claude-sonnet` / `sonnet-5` / `claude-sonnet-5` resolve to it; `openrouter` and `bedrock` ids mirrored. Shares Fable 5's adaptive-only request guards.
- **Anthropic reasoning-effort dial** — `AnthropicProvider` now implements `SupportsReasoningEffort`, mapping `$options['reasoning_effort']` → `output_config.effort` (`low`/`medium`/`high`/`xhigh`/`max`) for Fable 5, Sonnet 5, Opus 4.5+, and Sonnet 4.6. Unsupported models and `off`/unknown values yield no `output_config`, so a stray effort never 400s a request.
- Surfaced `claude-fable-5` and `claude-sonnet-5` in the interactive `/model` picker for `anthropic` (`CommandRouter`, with `claude-opus-4-8` kept as the top/default pick) and priced them in the `CostCalculator` static fallback table.
- Tests: `Providers\AnthropicProviderTest` (adaptive thinking, dropped sampling/prefill, effort mapping, model-aware `thinkingRequestFragment`), `Thinking\ThinkingConfigTest` (adaptive-only detection + `{type: adaptive}` emission, incl. Sonnet 5), and Fable/Opus pricing cases in `CostCalculatorTest`.

### Changed

- **`anthropic` default → Opus 4.8; Squad EXPERT tier → Fable 5** — `ProviderRegistry` default config and the `AnthropicProvider` constructor fallback now resolve zero-config `anthropic` to `claude-opus-4-8` (was the retired `claude-3-5-sonnet-20241022` / `claude-sonnet-4-20250514`), and `Squad\ModelTierMap` routes the **EXPERT** difficulty band to `claude-fable-5` (was `claude-opus-4-7`). Every id remains reachable by explicit config.
- **`sonnet` family flagship → Sonnet 5** — the `ModelResolver` sonnet seed adds `claude-sonnet-5` as the newest entry, so `sonnet` (and every `sonnet`-ish alias) resolves to `claude-sonnet-5` instead of `claude-sonnet-4-20250514`. `ModelResolverTest::test_resolves_sonnet_alias` updated accordingly.
- **Corrected stale Anthropic pricing to official rates** — the current Opus line (`claude-opus-4-5` / `4-6` / `4-7` / `4-8`) is repriced from the outdated $15/$75 to Anthropic's official **$5/$25** per M, and **Haiku 4.5** from $0.80/$4.0 to the official **$1/$5**, across `resources/models.json` (native + openrouter + bedrock) and the `CostCalculator` fallback table. `claude-opus-4-1` and the dated Opus 4.0 / Opus 3 snapshots keep their historical $15/$75. Tests updated: `WorkflowToolDynamicTest::test_opus_4_8_pricing_is_registered` ($90 → $30), `CostCalculatorTest::test_fable_pricing` ($180 → $60), and `ModelCatalogTest` Opus 4.7 lookups ($15/$75 → $5/$25).
- **`ThinkingConfig` adaptive surface expanded and corrected** — `modelSupportsAdaptiveThinking()` now covers Opus 4.6/4.7/4.8, Sonnet 4.6, Fable 5, and Sonnet 5, and `toApiParameter()` emits the bare `{type: "adaptive"}` for them (no `budget_tokens`). This fixes the request shape for Fable 5 / Sonnet 5 (which 400 on `budget_tokens`) and the latent same-cause 400 on Opus 4.7/4.8; older models keep fixed-budget `{type: "enabled", budget_tokens}`.
- **`AnthropicProvider::buildRequestBody()` guards the adaptive-only family** — drops `temperature`/`top_p`/`top_k` for Fable 5 / Sonnet 5 / Opus 4.7 / 4.8, skips trailing assistant prefills for the 4.6+ family and Fable 5 / Sonnet 5, and routes the `thinking_budget_tokens` shorthand and the `SupportsThinking` fragment through the adaptive shape on those models.
- **`TokenEstimator` context windows** — added `claude-fable` and `claude-sonnet-5` → 1M, plus `claude-opus-4` / `claude-sonnet-4` → 1M so the 4.x ids match their real 1M window (previously fell back to the 200K default), preventing premature compaction.
- READMEs (EN / 中文 / FR) gain a **Fable 5 & Sonnet 5** section (adaptive surface, effort dial, 30-day-retention caveat) and an updated `anthropic` provider-table row; `docs/ADVANCED_USAGE.*` document the adaptive-only surface and effort dial (new `## 92` section); `INSTALL.*` version examples bumped to v1.1.5.

## [1.1.2] - 2026-06-17

### 💻 Summary

**GLM-5.2 lands as the `glm` flagship, GLM-5.1 ships alongside, and `GlmProvider` gains a reasoning-effort dial — all priced to Z.ai's official rates.** GLM-5.2 is Z.ai's coding-first agentic flagship: a 1M-token context (128K max output), text-only I/O, and — new for the 5.2 line — a `reasoning_effort` dial on top of the binary thinking toggle. This release adds both `glm-5.2` and `glm-5.1` to the catalog, promotes `glm-5.2` to the `glm` provider default, and teaches `GlmProvider` the effort dial (it now implements `SupportsThinking` + `SupportsReasoningEffort`, so the generic features API, the bare `thinking` toggle, and the `reasoning_effort` option all route to it). All pricing and context specs were taken from Z.ai's official docs, not third-party aggregators. Additive and non-breaking on top of 1.1.1.

No breaking changes. Existing `glm-4.6` / `glm-5` callers keep working — every prior id stays reachable; only the bare `glm` shorthand and the zero-config default now resolve to `glm-5.2`.

### Added

- **GLM-5.2** in the catalog (`resources/models.json`) and promoted to the `glm` provider default (`GlmProvider::defaultModel()` + `ProviderRegistry`) — coding-first agentic flagship: 1M context, 128K max output, text-only, thinking + reasoning-effort, tools / web-search / MCP. The `glm` / `glm5` / `glm5.2` aliases resolve to it (newest-wins); `glm-5` and the `glm-4.x` line stay reachable by id.
- **GLM-5.1** in the catalog — long-horizon agentic, 200K context / 128K max output, text-only, thinking + tools + streaming. Ships as a non-flagship entry (still active on Z.ai; reachable by id).
- **GLM-5.2 reasoning-effort dial** — `GlmProvider` now implements `SupportsReasoningEffort`. Drive it via `$options['reasoning_effort']` (`off` → `thinking: {type: disabled}`; `low`…`high` → `reasoning_effort: high`; `max` → `reasoning_effort: max`, each paired with `thinking: {type: enabled}`), the bare `$options['thinking']` toggle (`true` / `'enabled'` / `'disabled'`), or the generic `$options['features']['thinking']`. Reasoning streams back on the shared `delta.reasoning_content` channel as a `ContentBlock::thinking()` block (already handled by `ChatCompletionsProvider`). Tests in `Providers\GlmProviderTest`.

### Changed

- **GLM pricing set to Z.ai's official rates** — `glm-5.2` and `glm-5.1` both **$1.40 in / $4.40 out** per M tokens, with **$0.26 cache-hit input** (cache storage currently limited-time free). Catalog records 1M / 200K context respectively and 128K max output.
- **`glm` provider default bumped `glm-4.6` → `glm-5.2`** (`GlmProvider::defaultModel()` + `ProviderRegistry` default config). Zero-config `provider => 'glm'` now resolves to GLM-5.2.
- READMEs (EN / 中文 / FR) gain a **GLM-5.2** section (install + reasoning-effort usage) and an updated provider table; `docs/ADVANCED_USAGE.*` document the effort dial and wire shapes.

### Fixed

- **Corrected GLM-5.2 catalog capabilities** — removed an erroneous `vision` / `ocr` / `asr` flag set; GLM-5.2 is text-only (the multimodal `glm-5v` line is separate).

## [1.1.1] - 2026-06-04

### 💻 Summary

**MiniMax M3 lands as a first-class native model, and the DeepSeek / MiniMax catalog is repriced to live rates.** MiniMax shipped M3 on 2026-06-01 — an MSA-architecture flagship with a 1M-token context, native image *and* video input, and a single-model interleaved-thinking toggle. This release adds M3 to the catalog, makes it the `minimax` provider default, and teaches `MiniMaxProvider` the thinking toggle (it now implements `SupportsThinking` + `SupportsReasoningEffort`, so the generic features API and reasoning-effort dial both route to it). Pricing for M3 and `deepseek-v4-pro` was verified against the vendors' published rates and corrected. Additive and non-breaking on top of 1.1.0.

No breaking changes. Existing `MiniMax-M2.7` callers keep working — M2.7 stays reachable by id and the `m2` / `minimax-m2` aliases; only the bare `minimax` shorthand and the zero-config default now resolve to M3.

### Added

- **MiniMax M3** in the catalog (`resources/models.json`) and promoted to the `minimax` provider default (`MiniMaxProvider::defaultModel()` + `ProviderRegistry`) — MSA-architecture flagship: 1M context, 512K max output, native image/video input, interleaved thinking, tools / skills / agent-teams / dynamic-tool-search / MCP. The `minimax` alias resolves to M3 (newest-wins); `MiniMax-M2.7` stays reachable by id and the `m2` / `minimax-m2` aliases.
- **MiniMax M3 interleaved thinking** — `MiniMaxProvider` now implements `SupportsThinking` + `SupportsReasoningEffort`, emitting the `thinking: {type: enabled｜disabled｜adaptive}` field. Drive it via `$options['thinking']` (`true`/`'enabled'`/`'disabled'`/`'adaptive'`/array), `$options['reasoning_effort']` (`off`/`adaptive`/`low`…`max`), or the generic `$options['features']['thinking']`. `adaptive` (model picks depth per turn) is MiniMax's recommended default; thinking and non-thinking share one price. Reasoning streams back as a separate `ContentBlock::thinking()` block.

### Changed

- **MiniMax M3 pricing** set to the standard pay-as-you-go rate **$0.60 in / $2.40 out** per M tokens (a 7-day launch promo currently halves this to $0.30/$1.20; image/video input billed at $1.00/M). Catalog records 1M context + 512K max output and the `thinking` / `video` capabilities.
- **DeepSeek V4 Pro repriced** to the current official rate — **$0.435** in (cache-miss) / **$0.003625** in (cache-hit) / **$0.87** out per M tokens, down from the stale $0.55 / $2.20. (`deepseek-v4-pro` was already wired end-to-end via `DeepSeekProvider`; this release only corrects its price.)
- READMEs (EN / 中文 / FR) gain a **MiniMax M3** section (install + advanced usage) and an updated provider table; `docs/NATIVE_PROVIDERS.md` documents the M3 default, thinking modes, and native multimodality.

## [1.1.0] - 2026-06-02

### 💻 Summary

**SmartFlow lands: a cross-model / cross-API dynamic-flow engine — the multi-ai port of Claude Code's built-in `Workflow`.** One set of primitives (`agent()` / `parallel()` / `pipeline()` / `gate()` / `budget` / `schema`/`SKIP`) drives any of the 15 registered providers, so the same flow can route its planner to one model and its reviewers to another. Additive and non-breaking — the existing `WorkflowTool` is untouched and nothing in the agent loop changes. On top of the engine: a **3-layer structured-output safety net** (native `response_format` → model-submitted ```` ```json ```` → regex-extracted, with a `SKIP` sentinel instead of a crash), reusable **roles/personas**, **gates** with fallback/relay acceptance, a **content-addressed call-ledger** that makes runs **resumable without re-spending tokens**, **true process-pool parallelism** (`proc_open` + `stream_select`, Windows fallback), **11 ready-to-run static flows** authored in YAML, and a **`MULTI_AI_FAKE_PROVIDER=1` zero-cost rehearsal mode** that every shipped flow is guaranteed to pass. New CLI `superagent flow`, new module `src/SmartFlow/`, new docs `docs/smartflow.md` + an Advanced-Usage chapter. Minor version bump (1.0.x → 1.1.0) for the sizeable additive surface. Full Unit suite green (3143 tests).

### ✨ SmartFlow — cross-model / cross-API dynamic flows

**A PHP port of the Claude Code `Workflow` engine, made cross-model and cross-API.** Additive, no breaking changes — `WorkflowTool` is untouched. The same primitives (`agent()`, `parallel()`, `pipeline()`, `gate()`, `budget`, `schema`/`SKIP`) drive any of the 15 registered providers. New module `src/SmartFlow/` + CLI command `superagent flow`.

- **Primitives & engine** — `Flow` exposes `agent()` (one cross-model call), `call()` (deferred), `parallel()` (barrier, concurrent), `pipeline()` (per-item/per-stage), `gate()` (acceptance + fallback/relay), `council()` (perspective-diverse vote), `budget`, `log()`/`phase()`. `FlowEngine::run($flowOrClosure, $args, $opts)` is the entry point.
- **3-layer structured-output safety net** — `StructuredOutputLadder` recovers schema-valid output via **native** (`response_format`/`json_schema`) → **submitted** (fenced ```` ```json ````) → **extracted** (regex sniff), validated by a dependency-free `SchemaValidator`; on total failure returns a `SKIP` sentinel instead of crashing.
- **Roles/personas** — `PersonaRegistry` with 7 built-ins + `resources/flows/personas/personas.yaml` (pm/designer/engineer/editor/translator/analysts/…); override via `config('superagent.smartflow.personas')`. Pin a provider/model per persona to make a flow truly cross-model.
- **Call-ledger + resume** — every run writes a JSONL ledger under `~/.superagent/flows/`; `--resume <runId>` replays the longest **unchanged prefix** from cache (zero tokens) via content-addressed `FlowSignature`, rerunning only from the first changed call (mirrors `SquadResumeManager`).
- **True parallelism** — `ProcessPool` runs `parallel()`/`pipeline()` agent batches as concurrent `bin/flow-agent-runner.php` subprocesses (`proc_open` + `stream_select`, Windows polling fallback, concurrency cap), degrading to in-process when `proc_open` is unavailable.
- **Zero-cost rehearsal** — new first-class `FakeProvider` (registry key `fake`) returns deterministic schema-conforming stubs at zero token cost; activated by `MULTI_AI_FAKE_PROVIDER=1` or `flow run --rehearse`. Every shipped flow is guaranteed to rehearse green.
- **11 static flows** (`resources/flows/*.yaml`, authored declaratively, compiled by `YamlFlowLoader` to the same engine): `dev-from-scratch`, `product-trio`, `research-trio`, `code-review-council`, `doc-writer`, `translate-localize`, `mp-article`, `video-creator`, `stock-trio`, `stock-monthly-style`, `stock-veggie`. Domain flows ship best-effort prompts flagged for tuning; stock flows are educational-only.
- **CLI** — `superagent flow list | show <name> | plan <name> | run <name> [--args k=v | --json {…}] [--rehearse] [--resume <id>] [--concurrency n] [--budget-usd x] [--out-json]`.
- **Config** — new `smartflow` block in `config/superagent.php` (`enabled`, `concurrency`, `ledger_dir`, `flows_dir`, `budget.usd/tokens`, `personas`) + `SUPERAGENT_FLOW_*` / `MULTI_AI_FAKE_PROVIDER` env. Docs: `docs/smartflow.md`. Tests: `tests/Unit/SmartFlow/*` (26 tests, all green).

## [1.0.10] - 2026-05-31

### 💻 Summary

**Kimi (Moonshot) support hardened against the official `kimi-code` client — and the wire-level fixes generalized to every OpenAI-compatible provider.** Additive, no breaking changes, no migration steps. Five concrete gaps found by diffing SuperAgent's Kimi path against MoonshotAI's `kimi-code` (`packages/kosong`, `packages/oauth`): (1) tool JSON Schemas are now normalized for Moonshot's strict validator — local `$ref`/`$defs` are inlined and typeless property schemas (the common enum-only MCP shape) get a `type` — so MCP / Skill / Agent tools stop being rejected; (2) streaming requests opt into `stream_options.include_usage`, without which OpenAI-compatible servers return **no** usage block at all (no token/cost/cache accounting); (3) Kimi reasoning requests send `max_completion_tokens` instead of `max_tokens`, so the hidden `reasoning_content` channel can't consume the whole budget and return an empty answer; (4) Kimi round-trips its `reasoning_content` across multi-turn history (mirrors the DeepSeek path, now shared); (5) per-model capabilities are read from the `/models` response. Plus: the speculative Agent-Swarm REST tool is gated off by default — `kimi-code` ships no swarm endpoint, its parallelism comes from local subagents. Fixes 2 and the schema-deref half of fix 1 are implemented in the shared base, so DeepSeek / GLM / Qwen / Grok / OpenRouter / OpenAI all benefit. Full Unit suite green (3117 tests, 8 skipped) and Compat green (28 tests); the Smoke suite exercises live-API paths and needs provider credits.

### Added — `Format\JsonSchemaNormalizer` (shared, reusable)

- **`Format\JsonSchemaNormalizer`** (new) — a provider-compatibility shim ported from `kimi-code`'s `kimi-schema.ts`. `deref()` inlines every local `$ref` (`#/$defs/…`, `#/definitions/…`, `#`) with circular-reference detection and JSON-Schema-2020-12 sibling-keyword merging, then drops emptied definition buckets. `fillMissingTypes()` gives every nested property schema an explicit `type` via enum/const value inference → structural-keyword inference → a `string` fallback (never throws — a normalizer must not break a request). `normalizeForKimi()` runs both. The root schema is treated as a container and left untouched. Tests: `Format\JsonSchemaNormalizerTest`.

### Added — Kimi (Moonshot) provider fixes

- **`Providers\KimiProvider`** —
  - `convertTools()` now runs each tool's `inputSchema()` through `JsonSchemaNormalizer::normalizeForKimi()`. Moonshot's validator rejects `$ref`/`$defs` and any nested property schema missing a `type` (enum-only MCP properties are the canonical trigger); MCP / Skill / Agent tools now survive it. `$`-prefixed server builtins (`builtin_function`) are unchanged.
  - `completionTokenParam()` → `max_completion_tokens`. Kimi reasoning models share the completion budget with the hidden `reasoning_content` channel; a small `max_tokens` yields an HTTP 200 with empty `content`. Matches `kimi-code`, which always sends the newer field.
  - `formatMessages()` re-attaches the model's prior `reasoning_content` from `thinking` blocks so a think → tool-call → think sequence stays coherent across turns (mirrors the DeepSeek V4 / R-series path).
  - `customizeRequestBody()` honours an explicit `reasoning_effort: off` / `thinking: false` by sending `thinking: {type: "disabled"}` — the only way to force a reasoning-capable model out of thinking mode.
  - Tests added to `Providers\KimiProviderTest`.

### Added — generalized to every OpenAI-compatible provider (`Providers\ChatCompletionsProvider`)

- **`streamUsageOptions()`** — streaming requests now send `stream_options: {include_usage: true}`. Per the OpenAI spec (which Moonshot and the rest follow), without it a streamed response carries no usage block — silently zeroing token counts, cached-token accounting and cost tracking for every streaming call. Overridable per-provider (return `null` to opt out).
- **`completionTokenParam()`** — overridable seam for the completion-token field name (`max_tokens` by default; Kimi overrides). 
- **`normalizeToolSchema()`** — overridable hook in the base `convertTools()` (identity by default), so any strict backend can opt into `JsonSchemaNormalizer` without re-implementing tool serialization.
- **Streaming `usage` parse** now accepts `choices[0].usage` in addition to top-level `usage` (Moonshot places it there), so cost/cache accounting survives either wire location.
- **`extractReasoning()`** — the `thinking`-block → `reasoning_content` concatenation is lifted into the base and shared. Tests added to `Providers\ChatCompletionsSseParserTest`.

### Added — per-model capability discovery (`Providers\ModelCatalogRefresher`)

- `normalize()` now derives a capability map from the `/models` response instead of stashing the flags only under `_raw`: Moonshot's `supports_reasoning` / `supports_image_in` / `supports_video_in` / `supports_tool_use` and OpenRouter's `supported_parameters` map into the catalog's `['thinking'|'vision'|'video'|'tools'|'structured_output' => true]` shape, letting `CapabilityRouter` route on real per-model signal. Only attached when the source actually declares capabilities, so the provider-level fallback in `ModelCatalog::capabilitiesFor()` still applies otherwise. Tests added to `Providers\ModelCatalogRefresherTest`.

### Changed

- **`Providers\DeepSeekProvider`** — drops its private `extractReasoning()` and inherits the shared base helper (identical logic, no behavior change).
- **`Tools\Providers\Kimi\KimiSwarmTool`** — the Agent-Swarm tool is now **opt-in**, gated behind `SUPERAGENT_KIMI_SWARM_ENABLED`. `kimi-code` ships no swarm REST endpoint (its parallelism comes from local `coder` / `explore` / `plan` subagents), so by default the tool returns an actionable error instead of calling a non-existent endpoint. The provider-level `submitSwarm()` / `poll()` / `fetch()` / `cancel()` plumbing and its wire-contract tests are retained for when Moonshot publishes the spec. Over-claiming copy ("300 sub-agents / 4000 steps") corrected. Tests updated in `Tools\Providers\Kimi\KimiSwarmToolTest`.

## [1.0.9] - 2026-05-28

### 💻 Summary

**`/deep-research` joins the Opus 4.8 harness commands — a fourth dynamic-workflow generator alongside `/workflows` · `/ultraplan` · `/ultrareview`.** A harness + docs capability release — additive, no breaking changes, no migration steps. `/deep-research <question>` builds a dynamic research workflow that mirrors the Opus 4.8 deep-research loop: a parallel fan-out of web searches across four angles, an adversarial verification wave, then a cited-report synthesis. The run mode stays caller-selectable (`--plan` default / `--run` via `PipelineEngine`), just like the other three. Full Unit suite green.

### Added — `/deep-research` Opus 4.8 harness command

- **`Harness\CommandRouter`** — **`/deep-research <question> [--run|--plan]`**, a fourth Opus 4.8 harness command alongside `/workflows` · `/ultraplan` · `/ultrareview`. Builds a dynamic research workflow that mirrors the Opus 4.8 deep-research harness: a parallel fan-out of web searches across four angles (`background` / `current` / `evidence` / `skeptic`, each a `researcher` agent that searches and reads its own sources), an adversarial **verify** wave that cross-checks the gathered claims against independent sources, then a **synthesize** wave producing one cited report (answer · evidence · open questions · confidence). Registered in the same session-scoped `WorkflowTool` store as the other three, so it is visible to `/workflows`; the run mode stays caller-selectable (`--plan` default, `--run` executes via a wired `PipelineEngine`). Tests added to `HarnessSlashCommandsTest`.
- **Docs** — README command tables (EN / 中文 / FR), the `INSTALL` REPL sections (EN / 中文 / FR), and `docs/ADVANCED_USAGE` §87 (EN / 中文 / FR) now document `/deep-research`.

## [1.0.8] - 2026-05-28

### 💻 Summary

**Claude Opus 4.8 lands as the flagship Anthropic model, the harness gains Opus 4.8-style dynamic workflows with `/workflows` · `/ultraplan` · `/ultrareview`, and xAI Grok joins as a new provider.** A capability release — additive, no breaking changes, no migration steps. `claude-opus-4-8` takes the `opus` alias and Opus pricing; `WorkflowTool` grows from a static step list into dynamic workflow strategies (`sequential` / `pipeline` / `parallel` / `fan_out` / `loop_until` / `self_paced`) with offline plan-expansion and a live `PipelineEngine` bridge — and the run mode (`--plan` / `--run`) is always caller-selectable. `/ultraplan` and `/ultrareview` generate runnable dynamic workflows. Grok (`grok-4.3` flagship, verified against docs.x.ai) is wired over xAI's OpenAI-compatible endpoint. Full Unit suite green (3095 tests).

### Added — Claude Opus 4.8 + dynamic workflows + Opus 4.8 harness commands

- **`resources/models.json`** — catalog now ships `claude-opus-4-8` as the flagship Anthropic model (family `opus`; carries the `opus` / `claude-opus` / `claude-opus-4` aliases, so alias resolution and the `/model` picker now resolve to 4.8). Pricing matches the Opus tier ($15 / $75 per million). A `capabilities` block records the Opus 4.8 feature set (`thinking`, `interleaved_thinking`, `workflows`, `agent_orchestration`, `fast_mode`, `effort_control`, 1M `max_context`). OpenRouter (`anthropic/claude-opus-4-8`) and Bedrock (`anthropic.claude-opus-4-8-v1:0`) mappings added. 4.7 demoted to a plain entry. `_meta.updated` bumped to 2026-05-28.
- **`CostCalculator`** — Opus 4.8 pricing rows added to the static fallback (native, OpenRouter, Bedrock ids) at $15 / $75 per million, alongside 4.6/4.7.
- **`Providers\AnthropicProvider`** — the OAuth legacy-model rewrite now targets `claude-opus-4-8` (was `claude-opus-4-5`), so subscription tokens pinned to a legacy id land on the current flagship.
- **`Tools\Builtin\WorkflowTool`** — extended from a static step-list store into an Opus 4.8-style **dynamic workflow** engine. Workflows now carry a `type` (`static` | `dynamic`), a `strategy` (`sequential`, `pipeline`, `parallel`, `fan_out`, `loop_until`, `self_paced`) and runtime `guards` (`max_iterations`, `budget_usd`, `until`). New `plan` action / `planWorkflow()` expands a workflow into its wave/iteration schedule offline; `toPipelineConfig()` bridges any workflow into a config the existing `Pipeline\PipelineEngine` accepts; `setPipelineRunner()` enables real execution. Static workflows are byte-for-byte backward compatible.
- **`Harness\CommandRouter`** — three new REPL slash commands mirroring the Opus 4.8 harness:
  - **`/workflows`** (`list` | `get` | `plan` | `run` | `delete` | `create`) — manage dynamic workflows in a session-scoped store. `run` takes `--run` / `--plan` so the execution mode is always **caller-selected**, never forced by the environment (a configured agent runner only sets the default).
  - **`/ultraplan <task> [--run]`** — decomposes the task with `Squad\TaskDecomposer` (heuristic, offline; LLM-refinable) into a dynamic workflow, registers it, and prints the plan.
  - **`/ultrareview [target] [--run]`** — builds a dynamic review workflow (parallel fan-out across correctness / security / performance / tests / maintainability, then a synthesis step) over the current diff.
- **Tests** — `WorkflowToolDynamicTest` (planning, the PipelineEngine bridge for every strategy, nested parallel + synthesis, tool-step translation, caller-selectable run mode, live-runner execution, Opus 4.8 pricing) and `HarnessSlashCommandsTest` (command registration + `/workflows` / `/ultraplan` / `/ultrareview` behavior). `AnthropicProviderOAuthTest` updated for the new OAuth fallback.

### Added — xAI Grok provider

- **`Providers\GrokProvider`** — xAI Grok over the OpenAI-compatible endpoint at `https://api.x.ai/v1` (base URL verified against docs.x.ai). Auth via `XAI_API_KEY` (or `GROK_API_KEY`). Default model `grok-4.3` (xAI's recommended primary). Implements `SupportsReasoningEffort`, gated so the `reasoning_effort` dial is only sent for `grok-3-mini` (the flagship models reason natively and reject the param).
- **`Providers\ProviderRegistry`** — `grok` registered across all six maps: class registry, default configs, required-key validation, `createFromEnv()`, `discover()`, `healthCheck()`, and `getCapabilities()`.
- **`resources/models.json`** — `grok` block with the current lineup: `grok-4.3` ($1.25/$2.50, 1M ctx; `grok` alias → `grok-4.3`), the `grok-4.20-*` reasoning / non-reasoning / multi-agent SKUs, `grok-build-0.1`, plus `grok-4`, `grok-4-fast` (2M ctx), `grok-code-fast-1`, `grok-3`, `grok-3-mini`. **`CostCalculator`** carries matching fallback pricing — verified against docs.x.ai (May 2026).
- Reuses the base OpenAI tool schema (`formatTools()`), so MCP / Skills / Agents tool-calling works unchanged. Tests: `GrokProviderTest`.

> **Cursor Composer was evaluated and intentionally not added.** Cursor does not expose Composer (composer-2.5) as an official public OpenAI-compatible API — it is bundled into the Cursor IDE subscription (only community proxies bridge it). The inbound `Conversation\Encoder\CursorEncoder` wire dialect from an earlier release is unaffected.

## [1.0.7] - 2026-05-23

### 💻 Summary

**Pure fix release — Windows cross-platform compatibility + CLI argument-parsing correctness + CI test reliability.** No new features, no schema changes, no breaking changes. A focused cleanup of issues exposed by real-world use after 1.0.6 shipped: the CLI was mis-routing ordinary conversation words as subcommands, several tool invocations on Windows broke on POSIX-only assumptions, and the worktree tests on CI runners failed silently because git identity wasn't configured. Every change is local, but each one sits squarely on an "out of the box" experience path.

### Fixed — CLI argument parsing: only the first positional may be a subcommand (`src/CLI/SuperAgentApplication.php`)

The old parser scanned every positional argument and treated any one that matched a known subcommand name (`run` / `eval` / `mcp` / `login` / …) as the command. This silently mis-routed ordinary prompts: `superagent "fix the login bug"` would see `login` mid-string, treat it as the `login` subcommand, and drop the rest of the prompt.

Now only the first positional is checked: if it matches a known subcommand it's routed there, otherwise the whole positional run is passed through as a chat prompt. Reserved words like `run` or `eval` appearing in second-or-later positions no longer trigger mis-routing.

### Fixed — `McpCommand` cross-platform PATH lookup (`src/CLI/Commands/McpCommand.php`)

`mcp test <server>` used `command -v ... 2>/dev/null` to confirm the bound binary exists — that's a POSIX shell builtin and cmd.exe on Windows has no equivalent, so the command either returned an empty string or printed "'command' is not recognized as an internal or external command".

Added a private `resolveBinaryPath()` for cross-platform PATH lookup:
- POSIX: keeps the original `command -v` path.
- Windows: `where.exe <name> 2>nul` (cmd's `>nul` is the equivalent of POSIX `>/dev/null`), returning the first line as the authoritative path.
- Windows cmd-builtin whitelist (18 entries: `echo` / `dir` / `type` / `set` / `cd` / `cls` / `copy` / `del` / `md` / `mkdir` / `path` / `ren` / `ver` / …) — these aren't files on disk but are still valid stdio targets when paired with `cmd /c`. Returns a `cmd builtin: <name>` marker.

### Fixed — `Renderer::detectTermWidth()` no longer calls `tput` on Windows

`tput cols 2>/dev/null` translates through cmd as `tput cols 2 > /dev/null` — cmd interprets `/dev/null` as a literal output path and prints "The system cannot find the path specified."

Fix: guard the `tput` branch with `DIRECTORY_SEPARATOR !== '\\'`. Windows falls straight through to the `COLUMNS` env-var fallback (PowerShell sets it, cmd doesn't), with 80 columns as the final default.

### Fixed — `AgentProgressTracker::toArray()` exports `status` and `turnCount`

The parallel-coordinator metadata envelope expects each agent to report `status` and `turnCount`, but the tracker only exported `toolUseCount` / `tokenCount` / etc. Downstream displays were rendering "unknown" status bars.

Added `status` (passes through `$this->status` directly) and `turnCount` (uses `toolUseCount` as a proxy — the authoritative turn count lives on the `AgentRunner` result; this field is just a rough activity signal in the metadata envelope, and the comment in the code spells out the trade-off).

### Fixed — `WorktreeManagerTest::createTempGitRepo()` writes a valid HEAD on CI

CI runners (GitHub Actions, freshly provisioned dev machines) usually have no global `user.email` / `user.name`, so the test's `git commit --allow-empty -m "init"` failed silently and HEAD was never written. Every downstream `git worktree add ... HEAD` then failed with `fatal: invalid reference: HEAD`, taking out 5 worktree tests at once:

- `testCreateAndRemoveWorktree`
- `testCreateWorktreeResumesExisting`
- `testCreateWorktreeWithSymlinks`
- `testListWorktrees`
- `testPruneKeepsValidMeta`

Fix:
- Pass `-c user.email=test@example.com -c user.name=Test` to `git commit` (per-invocation, no global config mutation).
- Check exit codes on both `git init` and `git commit`, throwing `RuntimeException` with the real git output on failure so future breakage surfaces directly instead of disguised as "invalid reference: HEAD".

### Fixed — Windows compatibility in several unit tests

Following the runtime fixes above, hardcoded POSIX assumptions in a few tests were cleaned up too:
- `BackendProtocolTest` / `PersistentTaskManagerTest` / `QwenProviderTest` / `WorktreeManagerTest`: `2>/dev/null` redirects, temp-directory permission bits, and shell exit-code semantics rewritten in a cross-platform way (Windows uses `2>&1` + array discard, POSIX keeps the original form).

### Compatibility

Zero breaking changes. All public APIs, config keys, file formats, and wire formats are binary-compatible with 1.0.6. The only addition is two extra fields (`status` / `turnCount`) on `AgentProgressTracker::toArray()` output — downstream consumers parse it loosely and aren't affected.

## [1.0.6] - 2026-05-22

### 💻 Summary

**Observability becomes a first-class subsystem and Pi-style mid-turn control lands across the stack.** 1.0.6 is the "instrument everything, then let the operator steer it" release. The new `Tracing\` namespace gives every long-running orchestration (debate, red-team, error-recovery, cost-autopilot, parallel agents) a hardware-ring-buffer style trace producer that writes Chrome Trace Event JSON viewable in `chrome://tracing`, `ui.perfetto.dev`, or the bundled `trace-viewer.html`. The new `Tracing\PiEventStream` emits the canonical pi.dev session-event taxonomy as JSONL so the same session can be replayed in any pi-compatible viewer. Together with `Agent::steer()` / `Agent::followUp()` (also pi-borrowed), an operator can watch an agent run live, inject a mid-turn correction without aborting, and queue follow-ups during generation.

The second theme is **structured-output compression** and **cross-provider tool-schema portability**. The new `Tools\Compression\RtkPipeline` (borrowed from 9Router + claude-octopus) auto-compresses `git diff`, `grep`, `find`, `ls`, `tree`, `Bash` output before the model sees it — typical 30-65 % byte savings, lossy-safe (paths / line numbers / hunks preserved). `Tools\Schema\Schema` + `ProviderNormalizer` (borrowed from pi's StringEnum/Typebox helper) lets one tool declare its input schema once and have it rewritten for Anthropic / OpenAI / Gemini's incompatible JSON-Schema subsets — Gemini's lack of `$ref` / `$defs` / top-level `oneOf` is now handled silently.

Third: **Qwen 3.7 Max lands as the default Qwen model**, with a dedicated `qwen-anthropic` provider for DashScope's new Anthropic-protocol-compatible endpoint (drop-in replacement for Claude Code clients), a 5-recipe `docs/cookbook/` covering debate / red-team / cost-autopilot / cost-prediction / adaptive-feedback patterns, and a slew of conversation-level features: `Conversation\BranchManager` (pi-style tree algebra), `PiImporter` (replay pi sessions into SuperAgent), `CursorEncoder` / `VertexEncoder` (9router-borrowed wire dialects), `Squad\ConsensusGate` (octopus-borrowed N-of-M parallel voting), `SessionManager::fork()` (pi `/tree` semantics), `Context\Strategies\ConversationCompressor::trySplitTurn()` (pi-style split-turn compaction), `Hooks\HookEvent::PR_EVENT` + `PrWatchHookData` (claude-octopus PR/CI reaction), `Hooks\HookResult::rewriteOutput()` (PostToolUse output mutation).

Zero breaking changes. One new schema bump on `resources/models.json` (Qwen 3.7 entries + a new `anthropic_protocol` capability flag). Every new piece is additive — pre-1.0.6 callers see byte-identical behaviour. **+39 new test files / ~750 new assertions**; supply-chain GitHub Actions workflow added for `composer validate --strict` + `composer audit` + lifecycle-script lockdown.

### Added — `Tracing\` namespace (Chrome Trace Event ring buffer)

A hardware-ring-buffer-style trace producer modelled on Jane Street's magic-trace. The collector is enabled by default; emit is O(1) lock-free; full-ring overwrites silently. Trigger sites (errors, snapshots, completed debates) call `dump()` to serialize the last N events to a Chrome-Trace-Event JSON file the operator can open in `chrome://tracing` or `ui.perfetto.dev`.

- **`Tracing\TraceCollector`** — singleton facade. `emitDuration(name, category, tid, startMicros, durationMicros, args)` for spans, `emitInstant(name, category, tid, args)` for point events, `emitCounter(name, category, tid, values)` for charts, `span($name, $category, $tid)` returns a closer callable for `try { … } finally { $end(['ok' => true]); }` style. `dump($trigger, $reason)` serializes the ring to disk and returns the path. Env: `SUPERAGENT_TRACE_ENABLED=false` to disable, `SUPERAGENT_TRACE_PATH=/path` to override storage dir, `SUPERAGENT_TRACE_RING_SIZE=1024` to size the ring.
- **`Tracing\RingBuffer`** — lock-free O(1) push, oldest-overwrite-on-full, snapshot-oldest-first. Default capacity 1024 events ≈ a few seconds of busy agent work.
- **`Tracing\TraceEvent`** — immutable Chrome-Trace-Event record (phases `X` duration / `i` instant / `C` counter). Spec-compliant `toArray()` for direct serialization.
- **`Tracing\TraceWriter`** — JSON file emitter under `{storage}/trace_superagent_{session}_{ms}_{trigger}.json`. Pretty-printed; metadata block carries `producer`, `session_id`, `trigger`, `trigger_reason`, `event_count`.
- **`Tools\Builtin\SnapshotTool`** — `snapshot` tool the agent can call when something feels off ("about to loop", "third time reading same file", "milestone reached"). Pure observability — `isReadOnly() === true`. Returns the dumped file path so the operator can open the timeline.
- **Wired-up producers**:
  - `Debate\DebateOrchestrator`: emits `debate.start` / `debate.rounds` / `debate.round_N` / `debate.judge` / `debate.total` for the debate protocol, mirrored `redteam.*` and `ensemble.*` lanes for the red-team and ensemble protocols.
  - `ErrorRecovery\ErrorRecoveryManager`: emits `error.unrecoverable` / `error.retries_exhausted` as instants AND triggers a full ring dump labelled `trigger=error` so the last N events of context are preserved at the moment things break. Best-effort guarded — tracing can never mask the original exception.
  - `CostAutopilot\CostAutopilot`: `setCurrentModel()` emits `budget.tier_change` (which model → which model, position in the tier ladder); `evaluate()` emits a `budget.spend` counter so the viewer can chart cost burn over the session.
  - `Console\Output\ParallelAgentDisplay::exportPerfettoJson()`: snapshot-the-whole-team-as-one-trace. Each agent becomes a Perfetto lane; team-leader relationships become `process_name` labels; per-agent token/tool counts ride on event args. Distinct from `TraceCollector::dump()` (which serializes the in-memory ring); use this for "what is happening RIGHT NOW across all agents" screenshots.

### Added — `Tracing\PiEventStream` (pi.dev session event taxonomy)

A canonical session-event vocabulary borrowed from [pi's JSON Event Stream Mode](https://pi.dev/docs/latest/json) so SuperAgent sessions can be replayed by any pi-compatible viewer. Separate from the magic-trace style `TraceCollector` — that's for cross-cutting performance lanes; this is for the user-facing session timeline (one turn = one block).

- **18 event types**: `session` / `agent_start` / `agent_end` / `turn_start` / `turn_end` / `message_start` / `message_update` / `message_end` / `tool_execution_start` / `tool_execution_update` / `tool_execution_end` / `queue_update` / `compaction_start` / `compaction_end` / `auto_retry_start` / `auto_retry_end` / `model_change` / `thinking_level_change`.
- **`PiEventStream::subscribe(callable)`** / `unsubscribe(handle)` / `emit(type, payload)` — listener-pattern fanout. Any callable can be a listener.
- **`PiEventStream::translateLegacy()`** — back-compat map for SuperAgent's older event names (`tool_execution` → `tool_execution_end`, `llm_request` → `turn_start`, etc.). Lets consumers normalise feeds from `StructuredLogger` / `SimpleTracingManager` without changing the producer side. Legacy names removed in next major.
- **`PiEventStreamWriter`** — JSONL writer to a session file (LF-only, no CRLF — wire-identical to `~/.pi/agent/sessions/--<cwd>--/<timestamp>_<uuid>.jsonl`).
- **`docs/pi-event-stream.md`** — reference table of event types, wire format, API examples, and the legacy back-compat translator.

### Added — Pi-style mid-turn control (`Agent::steer()` / `Agent::followUp()` + ACP `session/steer` / `session/follow_up`)

Mid-turn correction without aborting + post-turn follow-up queueing. Adopted verbatim from pi.dev/docs/latest/rpc §steer / §follow_up.

- **`Agent::steer(string $message)`** — enqueues a mid-turn correction. The next `QueryEngine` iteration drains the queue (via the new `setSteerDrainer()` callback Agent installs in `createEngine()`) and prepends each entry as a synthetic `[user steer]: …` `UserMessage` before the LLM call. Lets a host RPC handler nudge the trajectory ("stop, the bug is in X not Y") without losing the in-flight tool state.
- **`Agent::followUp(string $message)`** — enqueues a prompt for after the current turn completes. After the main `run()` returns, the agent drains the follow-up queue (FIFO, up to `_max_followups_per_call = 8` by default) and runs each in sequence against the same conversation. Equivalent to pi's "backpressure-aware multi-message send".
- **`Agent::drainSteer()` / `drainFollowUp()`** — host-facing queue pullers (called by the engine + by `Agent::run` itself).
- **`QueryEngine::setSteerDrainer(callable)`** — engine-side install point. `runLoop()` invokes the drainer at every iteration boundary and appends drained messages to `$this->messages` before the next provider call.
- **ACP protocol extensions**: `session/steer` and `session/follow_up` JSON-RPC methods (constants `Protocol::METHOD_SESSION_STEER` / `METHOD_SESSION_FOLLOW_UP`). Editors that speak ACP (Zed, Neovim Codecompanion, …) can now hot-redirect a running agent. `Handler::steer()` / `followUp()` are required on the contract; `DefaultHandler` maintains per-session `steerQueue` / `followUpQueue` arrays under `SessionEntry::$meta` and exposes `drainSteer($sessionId)` / `drainFollowUp($sessionId)` for the host's `promptFn` to consume.

### Added — `Tools\Compression\RtkPipeline` (structured tool-output compression)

Borrowed from 9Router's "RTK Token Saver" + claude-octopus's `octo-compress` PostToolUse hook. Both projects observed that tool outputs from `git diff`, `grep -rn`, `find`, `ls -R`, `tree` etc. dominate token usage in coding sessions — typically 30-50 % of input budget per turn, much of which is cosmetic noise (color codes, blank lines, unchanged context). RtkPipeline compresses these in a lossy-safe way: file paths, line numbers, diff hunks, match locations are preserved verbatim; cosmetic noise is dropped.

- **`Tools\Compression\RtkPipeline`** — registry of per-tool compressors. `compress($toolName, $rawOutput)` returns compressed text or the original if compression would enlarge / break it. Never throws on malformed input — degrades silently. Built-ins registered: `git diff` / `git_diff`, `grep` / `rg` / `ripgrep`, `find`, `ls`, `tree`, `Bash` / `bash`, `Grep`, `Glob`. Cumulative byte-savings tracked under `stats()`.
- **`Compressors\GitDiffCompressor`** — preserves `diff --git`, `--- a/`, `+++ b/`, `@@ -L,N +L,M @@`, `+`/`-` lines, mode-change markers. Drops unchanged context lines, `index <sha>..<sha>` lines, trailing whitespace. Typical 40-65 % savings.
- **`Compressors\GrepCompressor`** — preserves `file:line:match` canonical hits. Drops context lines, ANSI codes, file-summary footers. Compacts repeated paths within a file to indent-prefixed lines (reversible). Typical 30-50 % savings.
- **`Compressors\FindCompressor`** — collapses repeated directory prefixes; preserves leaf filenames.
- **`Compressors\LsCompressor`** — drops total/permission columns when the model only needs filenames; preserves dir vs. file distinction.
- **`Compressors\TreeCompressor`** — preserves structure markers (`├─` / `└─` / `│`); drops cosmetic byte/size annotations.
- **`Compressors\BashOutputCompressor`** — dispatches to the right compressor when a Bash output sniffs as one of the above (diff header / grep `file:line:` pattern / `find -path`-style output).
- **Wire-up in `QueryEngine`**: both the sequential `executeTools()` and the parallel zero-copy paths funnel non-error tool results through `RtkPipeline::compress($toolName, $content)` before they reach the model. Opt out per-call via `options['disable_rtk_compression'] = true`.

### Added — `Tools\Schema\` (cross-provider JSON-Schema portability)

Borrowed from pi's `StringEnum` Typebox helper: encode the *intent* of a schema fragment (this is a string-enum, this is a tagged-union, this is a uniform-typed array) so a downstream provider normaliser can rewrite incompatible shapes per provider.

- **`Tools\Schema\Schema`** — builder for tool `inputSchema()`. Static helpers `object()` / `string()` / `stringEnum()` / `integer()` / `number()` / `boolean()` / `array()` / `oneOf()` / `anyOf()`. Tagged-union helpers stamp `x-superagent-kind` markers (`string-enum`, `one-of`, `any-of`) the normaliser reads.
- **`Tools\Schema\ProviderNormalizer`** — `forAnthropic(array $schema)` / `forOpenAI()` / `forGemini()` rewrite the tree into a form each provider's function-calling surface accepts:
  - **Anthropic**: native JSON Schema; only strips `$ref` / `$defs` and `x-superagent-*` markers.
  - **OpenAI**: strict-mode-safe; strips `$ref` / `$defs` (rejected even in strict) and internal markers.
  - **Gemini**: strips `$ref` / `$defs` / `$schema`; flattens any `oneOf` / `anyOf` composed entirely of string-literal branches into a single `enum` (Gemini-friendly); drops unsupported `format` values on strings (only `date-time` / `enum` survive).
- **Cross-provider compliance tests** — `tests/Tools/Schema/CrossProviderComplianceTest.php` (114 lines) round-trips every tagged shape through all three normalisers and asserts the output passes each provider's known acceptance rules. Run before declaring a new tool input schema cross-provider-safe.

### Added — `Providers\StreamEventTypes` + `StreamEventTranslator` (canonical streaming taxonomy)

13-event canonical taxonomy that normalises every provider's native streaming shape into a single envelope. Higher layers (CLI UI, ACP `session/update`, SuperAICore `/processes` SSE, Pi event-stream JSONL) only ever see canonical events — no per-provider switch.

- **13 event types**: `text_start` / `text_delta` / `text_stop` / `thinking_start` / `thinking_delta` / `thinking_stop` / `tool_call_start` / `tool_call_delta` / `tool_call_complete` / `grounding_citation` / `usage` / `stop` / `error`.
- **`StreamEventTranslator::fromAnthropic(array $raw)`** — handles `content_block_start` / `content_block_delta` (text / thinking / input_json) / `content_block_stop` / `message_delta` (usage) / `message_stop`.
- **`StreamEventTranslator::fromOpenAi(array $chunk)`** — handles Chat Completions delta with `content` / `tool_calls[]` / `finish_reason` / `usage`.
- **`StreamEventTranslator::fromGemini(array $chunk)`** — handles `candidate.content.parts[]` for text / `functionCall` / `thought` (Gemini 3.5+ thinking), `groundingMetadata.groundingChunks` for citation events, `finishReason` for stop, `usageMetadata` for usage.
- Permissive by design — unknown event shapes return `null` rather than throw, so SSE schema drift across minor versions degrades to "no event emitted" instead of crashing mid-stream.

### Added — `Conversation\BranchManager` + `SessionManager::fork()` (pi `/tree` semantics)

Pi (pi.dev/docs/latest/sessions) models a session as an append-only tree of entries keyed by `id` + `parentId`. Switching branches via `/tree` writes a `branch_summary` entry. SuperAgent now mirrors this.

- **`Conversation\BranchManager`** — pure tree algebra (no I/O, no LLM). `leaves()` returns entry ids with no descendants. `ancestry($id)` walks back to root. `findCommonAncestor($a, $b)` returns the closest common ancestor between two leaves. `collectBranch($leaf, $ancestor)` returns the entries on the abandoned slice (exclusive of ancestor). `makeBranchSummaryEntry()` builds a pi-format BranchSummaryEntry the host appends to the JSONL file.
- **`SessionManager::fork($sourceSessionId, $forkAtIndex, ?callable $summaryFn, ?string $displayName)`** — pi `/tree` fork. Slices source messages `[0..forkAtIndex]` as new branch prefix, synthesises pi-style `_entry_id` / `_parent_entry_id` per message, writes a `branched_from` pointer in the new branch's meta, stamps a `branches[]` entry on the source pointing at the new branch (so `listSessions` can render the tree). Optional `$summaryFn(array $abandoned)` produces the BranchSummaryEntry text the host stores on the source.
- **`Conversation\Importers\PiImporter`** — replay pi sessions (`~/.pi/agent/sessions/`) into SuperAgent's wire format. Handles `message` (user / assistant), `compaction` and `branch_summary` (rendered as system-style preface), skips UX hints (`model_change` / `thinking_level_change` / `custom_message` / `label` / `session_info`). `listSessions(limit)` indexes the pi sessions root; `load($idOrPath)` parses a single file and returns `Message[]`.
- **`tests/Session/SessionManagerForkTest.php`** + **`tests/Conversation/BranchManagerTest.php`** — exhaustive coverage of ancestry / common-ancestor / branch collection and full fork semantics (prefix preservation, abandoned summary, branches[] stamping, branched_from pointer).

### Added — Wire-format encoders for Cursor and Vertex AI (9Router-borrowed)

9Router (decolua/9router) ships a translation matrix across 9 LLM wire dialects. SuperAgent picks up the two that were missing:

- **`Conversation\Encoder\CursorEncoder`** — cursor.sh's Composer / Agent endpoints. OpenAI-like at the role layer but: multi-modal content is `parts[]` not `content`; tool calls ride on a Cursor-specific `actions[]` array (not OpenAI's `tool_calls`); tool results come back as a `user` turn with `actions[].result`; Cursor's implicit `context[]` blocks (open editor, selection) are deliberately NOT emitted (editor's job). Lets SuperAgent accept inbound Cursor-shaped requests (e.g. via SuperAICore's OpenAI-compat proxy when the client identifies as Cursor).
- **`Conversation\Encoder\VertexEncoder`** — Google Vertex AI dispatcher. Picks Gemini or Anthropic dialect by model id (`publishers/google/...` vs `publishers/anthropic/...`) and delegates to `GeminiEncoder` / `AnthropicEncoder`. `VertexEncoder::dialectForModel($id)` is the static helper. Keeps Vertex as a first-class destination for GCP-hosted teams that can't always hit AI Studio / Anthropic-direct.
- **`tests/Conversation/Encoder/VertexEncoderTest.php`** — dialect-pick and round-trip assertions.

### Added — `Squad\ConsensusGate` (octopus-borrowed N-of-M parallel voting)

The current squad reviewer-loop is "one reviewer agrees → pass" — a serial, single-veto gate. claude-octopus uses a parallel N-of-M gate: M peers vote in parallel on the same artifact and ≥N must approve before work advances. Designed for high-stakes decisions (ship/no-ship, security-sensitive code, irreversible operations) where blind spots matter more than craft.

- **`Squad\ConsensusGate(name, n, m, voters[], prompt)`** — value object with strict construction guards (`1 ≤ n ≤ m`, `count(voters) === m`). Verdicts are `APPROVE` / `REJECT` / `ABSTAIN`.
- **`ConsensusGate::parseVerdict(string $response)`** — extracts the `VERDICT: APPROVE|REJECT|ABSTAIN` sentinel from a voter's free-form response; falls back to lenient keyword match (`approved` / `rejected`); defaults to `ABSTAIN` when nothing recognisable is present.
- **`ConsensusGate::tally(list<string> $responses)`** — returns `{verdict, passed, counts, per_voter}`. `passed = (approve_count ≥ n)`.
- YAML schema extension: `kind: consensus_gate` with `params: {n, m, voters[]}`. Downstream steps branch on the verdict (continue when APPROVED, escalate when REJECTED).
- **`tests/Squad/ConsensusGateTest.php`** — quorum thresholds, parse-verdict variants, voter-count validation, tally arithmetic.

### Added — `docs/cookbook/` (5 runnable recipes)

A new top-level cookbook directory with focused, copy-pasteable recipes for the higher-level SuperAgent subsystems. Each recipe is one topic, self-contained, opens with a one-line goal and a `When to use` section, closes with `See also` cross-references.

- **`01-debate-protocol.md`** — proposer / critic / judge 3-round structured debate via `DebateOrchestrator::debate()`. Includes the trace timeline taxonomy (`debate.start` / `debate.rounds` / `debate.round_N` / `debate.judge` / `debate.total`) and how to dump it for inspection.
- **`02-redteam-attack.md`** — builder / attacker / reviewer adversarial pattern via `DebateOrchestrator::redTeam()`. Per-round protocol breakdown; budget-aware graceful degradation (reviewer always gets ≥ $0.50 to produce a verdict).
- **`03-cost-autopilot.md`** — budget-driven model tiering via `CostAutopilot` + `BudgetConfig` + `ThresholdRule`. Walks through a 20-turn run cascading Opus → Sonnet → Haiku at the 30% / 70% thresholds, with the corresponding `budget.threshold` / `budget.tier_change` / `budget.autopilot_decision` trace events.
- **`04-cost-prediction.md`** — KNN-based proactive spend prediction via `CostPredictor` + `CostHistoryStore`. Includes accuracy-improvement curve discussion (cold-start ±50 % → 20+ rows tightens to ±10 %) and a "guard the spend before authorising" pattern.
- **`05-adaptive-feedback.md`** — corrections promote into auto-applied patterns via `AdaptiveFeedbackEngine` (`promotionThreshold: 3`). Includes the `superagent:feedback` artisan commands (`list` / `show` / `revoke`) and the `adaptive.pattern_applied` trace event for "why did the agent refuse emoji on this run?" post-mortems.
- **`docs/cookbook/README.md`** — cookbook index + conventions.

### Added — `Strategy\` namespace (gs-quant pattern for agent runs)

gs-quant gives quants three orthogonal primitives — Strategy, Backtest, RiskMeasure — over historical price series. We mirror them at the agent layer: declarative agent rules, replay them against historical transcripts, score them.

- **`Strategy\AgentStrategy`** — declarative agent rules: `name`, `description`, `allowedTools[]`, `deniedTools[]`, `modelHint`, `maxTurns`, `maxCostUsd`, `stopConditions` (`['has_phrase' => 'shipped']`), `escalationRules` (`['after_turn' => 5, 'to' => 'claude-opus-4-7']`), free-form `metadata`. `toArray()` / `fromArray()` / `fromYamlFile()` / `fromJsonFile()`. Diffable, committable, reviewable.
- **`Strategy\AgentRiskMeasure`** — observable scalar over a run record. Built-ins: `cost_usd`, `latency_ms`, `turn_count`, `tool_diversity`, `escalation_count`. Hosts register custom measures by name → callable via `register()`.
- **`Strategy\AgentBacktest`** — replay a Strategy against a corpus of historical transcripts; compute per-run + aggregate (mean / median / p95 / total) risk measures. `liveReplay: true` mode is a wire-only stub for now (engines for re-running each prompt against the new strategy under live LLM calls land next minor — `useReplayRunner(callable)` hook is the seam). `AgentBacktest::compare($a, $b)` produces a delta table the operator uses to claim "strategy B beats A on cost by 18 % with no regression in turn count".

### Added — `Arrow\` namespace + `Bridge\Streaming\ArrowStreamTranslator` (Apache Arrow IPC for tabular tool output)

When a downstream consumer is a data tool (Perspective viewer, pandas/DuckDB, BI dashboard), shipping rows as JSON SSE chunks burns CPU on both ends. The new Arrow path skips the JSON round-trip.

- **`Arrow\ArrowSerializer`** — pure-PHP Arrow IPC writer mirror of SuperAICore's. `fromRows(array $rows)` returns Arrow bytes (JSON-columnar fallback for hosts without a binary Arrow writer). Both shapes round-trip through `Perspective.worker().table()`.
- **`Bridge\Streaming\ArrowStreamTranslator`** — sibling to `OpenAIStreamTranslator`. When an assistant message carries a tabular payload (either `tabularPayload` attribute or auto-detected `content[].type === 'json'` whose decoded value is a list of assoc arrays sharing ≥2 keys), the translator emits an `arrow_table` SSE event (base64'd Arrow bytes) + `arrow_table_meta` (row/column counts, schema hint, encoding tag) instead of JSON chunks. Non-tabular content falls through unchanged.
- **`Contracts\SupportsArrowOutput`** — opt-in capability marker. Tools that implement this contract declare a `declaredSchema()` (column → declared Arrow type) and implement `executeAsRows()`. When the caller passes `outputFormat: 'arrow'`, the runner serialises via `ArrowSerializer::fromRows()` instead of JSON.

### Added — `CostAutopilot\CostAutopilot` (full implementation)

The cookbook docs cover the *usage*; this is the underlying engine. Replaces the 1.0.5 scaffold with a full evaluator: cumulative spending tracked against four escalating threshold actions (50 % warn → 70 % compact → 80 % downgrade-model → 95 % halt). Stateful so the same threshold doesn't re-fire; emits `autopilot.warn` / `autopilot.compact` / `autopilot.downgrade` / `autopilot.halt` listener events; emits `budget.spend` counter + `budget.tier_change` instant on every flip; cross-session monthly budget tracking via injectable `BudgetTracker`.

### Added — Pi-aligned split-turn compaction (`Context\Strategies\ConversationCompressor::trySplitTurn()`)

When even the "kept recent" window after compaction still exceeds the budget (a single oversized assistant turn), pi cuts mid-turn at an assistant boundary and absorbs the prefix into the history summary. SuperAgent now does the same.

- **`CompressionConfig::$reserveTokens`** (default 16,384) — headroom kept inside `contextWindow` for the next response. Auto-compact fires when `contextTokens > contextWindow - reserveTokens`.
- **`CompressionConfig::$keepRecentTokens`** (default 20,000) — target token budget for messages preserved verbatim after compaction. When the recent slice exceeds this, the trySplitTurn path activates.
- **`CompressionConfig::$enableSplitTurn`** (default true) — switch.
- **`ConversationCompressor::trySplitTurn(array $kept, int $maxKeepTokens)`** — finds the first non-tool-using assistant message in the kept window (only safe split point — cutting a user message corrupts intent; cutting a tool_result corrupts the tool pair API invariant) and splits its content on a paragraph boundary. Returns `{turnPrefix, turnSuffix, turnId}` or null if no safe split is possible (caller falls back to single-summary path).
- **`firstKeptEntryId`** propagation — boundary message + result metadata now carry the id of the first preserved entry so JSONL exporters and branch-diff viewers can verify the LLM honoured the boundary it was given.
- **`ContextManager::autoCompact()` + `compress()`** — inject `options['max_keep_tokens'] = keepRecentTokens` so strategies that care can read it (others ignore).

### Added — `Hooks\HookEvent::PR_EVENT` + `Hooks\PrWatchHookData` (claude-octopus PR/CI reaction)

External-watcher reaction events fired by SuperAICore's `gh-watch` daemon (or any host that wants the same flow). Pure DTO — no I/O, no behaviour — so events can ride wire-formats other than HTTP if the host pipes them through a queue.

- **`HookEvent::PR_EVENT`** — `'PrEvent'`. Listeners receive a `PrWatchHookData` payload via `HookInput`.
- **`PrWatchHookData`** — `kind` (`pr_comment` / `ci_failure` / `review_requested` / …), `owner`, `repo`, `prNumber`, `title`, `body`, `url`, free-form watcher `context`. Mirrors the GhWatchCommand event shape so direct GitHub-API integrations don't need a translation layer.

### Added — `Hooks\HookResult::rewriteOutput()` (PostToolUse output mutation)

Pi-borrowed PostToolUse helper that rewrites the tool's output BEFORE the model sees it. Use for redaction, schema enforcement, format normalisation. `updatedOutput` field added to `HookResult`; merged across multiple hooks in `aggregate()`; new `HookResult::rewriteOutput($newOutput, $reason)` factory.

### Added — `Providers\QwenAnthropicProvider` + Qwen 3.7 Max as default

- **`Providers\QwenAnthropicProvider`** — Qwen 3.7 Max via DashScope's new Anthropic-protocol-compatible endpoint. Subclass of `AnthropicProvider` with Qwen-specific defaults (`base_url = https://dashscope.aliyuncs.com/anthropic-mode/v1`, `model = qwen3.7-max`, API key from `DASHSCOPE_API_KEY` / `QWEN_API_KEY`). Forces api_key auth (Qwen OAuth EOL'd 2026-04-15) — strips any `access_token` / `auth_mode = oauth` configs.
  - **TODO: verify base_url.** DashScope's exact Anthropic-protocol endpoint URL has not been published in English docs as of 2026-05-22; the default above is a best-guess based on the existing OpenAI-compat pattern (`/compatible-mode/v1`). Operators MUST override via config until verified.
- **`ProviderRegistry`** — `'qwen-anthropic'` key registered.
- **`QwenProvider::defaultModel()`** — bumped to `qwen3.7-max` (1M ctx, $2.50/$7.50 per 1M, native Anthropic protocol on the side). For thinking-budget control opt into `provider=qwen-native` (3.6 is still latest there). For Anthropic-protocol drop-in mode use `provider=qwen-anthropic`.
- **`QwenProvider::isMultimodalModel()`** — recognises `qwen3.7-plus` as the 3.7 vision-capable variant (3.7-max is text-only).
- **`resources/models.json`** — new entries: `qwen3.7-max` (1M ctx, $2.50/$7.50, `anthropic_protocol: true`), `qwen3.7-plus` (multimodal, 1M ctx, $0.80/$2.40). Aliases (`qwen` / `qwen-max` / `qwen3.7`) point at 3.7-max. `anthropic_protocol` is a new capability flag.

### Added — Supply-chain GitHub Actions workflow

`.github/workflows/supply-chain.yml` runs on every push to main, every PR, and weekly at Monday 06:37 UTC:

1. `composer validate --strict --no-check-publish`.
2. `composer install --no-scripts` (lifecycle-script lockdown).
3. `composer audit --no-dev` (Symfony security advisories).
4. Greps `composer.json` for any of the seven composer lifecycle hooks (`post-install-cmd`, `post-update-cmd`, etc.) and fails the build if any are present.

### Tests

- **+39 new test files**, ~750 new assertions across:
  - `tests/AgentSteerTest.php` — steer drain semantics, FIFO order, sync with QueryEngine drainer.
  - `tests/Conversation/BranchManagerTest.php` — tree algebra (ancestry, common ancestor, branch collection).
  - `tests/Conversation/Encoder/VertexEncoderTest.php` — dialect routing + round-trip per dialect.
  - `tests/Providers/StreamEventTranslatorTest.php` — every event shape across all three providers.
  - `tests/Session/SessionManagerForkTest.php` — pi `/tree` fork end-to-end.
  - `tests/Squad/ConsensusGateTest.php` — quorum / parse-verdict / tally.
  - `tests/Tools/Compression/RtkPipelineTest.php` — savings on real-world git-diff / grep fixtures.
  - `tests/Tools/Schema/CrossProviderComplianceTest.php` + `ProviderNormalizerTest.php` — full Anthropic / OpenAI / Gemini rewrite matrix.
  - `tests/Tracing/PiEventStreamTest.php` — listener fanout + legacy alias resolution.

### Docs

- **README** (EN/CN/FR): new `Observability & Pi-aligned events (v1.0.6)` subsection. New `Mid-turn steering` subsection under `Agent Loop`.
- **INSTALL** (EN/CN/FR): new "Tracing / observability bring-up" paragraph (env vars + viewer recommendations).
- **ADVANCED_USAGE** (EN/CN/FR): seven new sections —
  - **§80** Trace ring buffer + Chrome Trace Event timeline
  - **§81** Pi-aligned JSON Event Stream
  - **§82** Mid-turn steering + follow-up queue
  - **§83** RTK structured-output compression
  - **§84** Cross-provider tool-schema portability (`Schema` + `ProviderNormalizer`)
  - **§85** Session branching (pi `/tree` fork) + PiImporter
  - **§86** Squad consensus gates (N-of-M parallel voting)

### Compatibility

- **No breaking changes.** Every new piece is additive. Existing `Agent` / `QueryEngine` / `Context\ContextManager` / `ACP\Server` / `Hooks\HookResult` callers see byte-identical behaviour.
- **`Handler` interface gains `steer()` and `followUp()`.** Hosts that wrote a custom `Handler` (not extending `DefaultHandler`) MUST implement these two no-op-by-default methods. Common case: extend `DefaultHandler`, which ships defaults.
- **`HookResult` constructor gains `?array $updatedOutput`.** Positional-arg construction past `updatedInput` shifts by one slot — recommended migration is named arguments. Named-arg callers see no change.
- **`resources/models.json` schema v2 unchanged** but new `anthropic_protocol` capability flag added. Consumers reading capabilities by `array_key_exists` see no change; consumers requiring an exact key set need to extend their schema check.

### Trade-offs

- **Tracing always-on is cheap but not free.** The ring buffer push is ~1µs; the singleton path adds one `getenv` lookup per process. Hosts running ten-thousand-RPS gateways should disable via `SUPERAGENT_TRACE_ENABLED=false` or pass a `TraceCollector` with `enabled=false` into the DI graph.
- **RTK compression is lossy for the model's tooling.** Path / line / hunk preservation is verified, but if the model tries to literally consume "the unchanged context lines around hunk #3", it won't find them. Tooling like git-apply-from-LLM-output works because git-apply only needs +/- lines + hunk headers. If your downstream tool needs raw byte fidelity, set `options['disable_rtk_compression'] = true` per call.
- **Pi steer drain happens between LLM iterations, not mid-stream.** A steer arriving mid-stream lands at the next iteration boundary, not immediately. For sub-second responsiveness, host needs to be cancel + steer + restart instead of pure steer.
- **`QwenAnthropicProvider` base URL is unverified.** The default `https://dashscope.aliyuncs.com/anthropic-mode/v1` is best-guess; verify with DashScope's docs or `~/.qwen/settings.json` (qwen-code v0.16+) and override via the `base_url` config until Alibaba publishes the canonical path.

## [1.0.5] - 2026-05-20

### 💻 Summary

**Gemini 3.5 lands as a first-class model, agents gain semantic loop detection, and six opencode patterns are absorbed into the SDK.** 1.0.5 is a *capability* release — every change is opt-in, no breaking changes, no migration steps. The headline is the Gemini 3.5 thinking + grounding + thought-part wiring through `GeminiProvider`, but the broader theme is "things a production coding agent should know how to do that SuperAgent didn't yet."

Eight new modules / files, ~3 200 lines of new code, **44 new unit tests / 109 new assertions**, zero regressions on the 453-test affected-areas run. The CHANGELOG sections below are organised by capability rather than file so you can skim what's relevant. Wire protocol is unchanged; the only enum addition is `Guardrails\LoopType::LlmDetected` and pipeline consumers must handle it in their `loop_detected` event family.

### Added — Gemini 3.5 support and Gemini 3.x family

- **`resources/models.json`** — catalog now ships `gemini-3.5-pro` / `gemini-3.5-flash` / `gemini-3.5-flash-lite` (all under family `gemini-pro`/`gemini-flash` with `gemini` / `gemini-pro` / `gemini-3` / `gemini-3.5` aliases pointing at 3.5 Pro), plus the preview SKUs `gemini-3-pro-preview`, `gemini-3-flash-preview`, `gemini-3.1-pro-preview`, `gemini-3.1-flash-lite-preview`, and the previously-missing `gemini-2.5-flash-lite`. Pricing reflects the published Gemini 3.x tier (3.5 Pro: $2 / $15 per million; Flash: $0.40 / $3; Flash-Lite: $0.10 / $0.80). OpenRouter mappings added for `google/gemini-3.5-pro`, `google/gemini-3.5-flash`, and `google/gemini-3-pro-preview`. Schema bumped to v2 — model entries now carry `capabilities` (thinking / multimodal / tools / grounding) inherited where present.
- **`Providers\GeminiProvider`** — default model bumped from `gemini-2.0-flash` to `gemini-3.5-flash`. Three new request-body features:
  - **Thinking** — accepts either a raw `thinking_config` array (`{thinkingBudget: int}` or `{thinkingLevel: 'HIGH'|'LOW'}`) or a generic `\SuperAgent\Thinking\ThinkingConfig` via the same `thinking` option already used cross-provider. `adaptive` maps to `{thinkingLevel: 'HIGH', includeThoughts: true}`; `enabled` maps to `{thinkingBudget: <tokens>, includeThoughts: true}`. Gated by a per-model `modelSupportsThinking()` check that recognises gemini-3.x Pro and `gemini-3.5-flash`.
  - **Grounding** — `grounding: true` (or `google_search: true`) appends `{googleSearch: {}}` to `tools[]`; `url_context: true` appends `{urlContext: {}}`. Grounding citations from `groundingMetadata.groundingChunks` are stashed under `AssistantMessage::$metadata['grounding_sources']`.
  - **Thought parts** — SSE `parts[].thought === true` is now emitted as a `ContentBlock::thinking(...)` (instead of being mixed into visible text), and `usageMetadata.thoughtsTokenCount` is folded into the `Usage::$outputTokens` field.

### Added — `Guardrails\LlmLoopChecker` (semantic loop detection)

A second-tier complement to the existing `LoopDetector`. The hash-based detector catches byte-identical repetition; this new class catches **semantic** loops — the model paraphrases the same plan for ten turns without acting, or alternates between two near-identical tool args. Lifted from gemini-cli's `LoopDetectionService` with the original prompt verbatim (it's carefully tuned to distinguish batch operations from real loops).

- Probes a configured `LLMProvider` (Flash tier recommended — e.g. `gemini-3.5-flash`, `claude-haiku-4-5`, `gpt-5-nano`) after `LLM_CHECK_AFTER_TURNS = 30` model turns, then every `checkInterval` turns (default 10, narrows to 5 as confidence climbs, widens to 15 when calm).
- Confidence ≥ 0.9 returns a `LoopViolation` of new type `LoopType::LlmDetected` carrying `confidence`, `classifier_model`, and `turn` metadata.
- Tolerant JSON parsing — handles raw objects, ```json``` fences, and surrounding prose; classifier failures (network, parse) return null rather than crashing the host loop.
- Stateless across prompts; construct one per user prompt (same lifecycle as `LoopDetector`).
- 8 unit tests covering threshold gating, interval cadence, confidence-driven interval adjustment, fence-stripped JSON parsing, provider exceptions, and unparseable responses.

### Changed

- `Guardrails\LoopType` — added `LlmDetected = 'llm_detected_loop'` case. Stable wire identifier; downstream consumers should handle this in `loop_detected` event family.

### Added — opencode borrowings

Six features ported from [opencode](https://opencode.ai) (`packages/opencode/src/`). Each one fills a gap SuperAgent had relative to a production coding agent; tests included.

- **`Permissions\BashArity`** — 110+ command arity table lifted verbatim from opencode's `permission/arity.ts` (longest-prefix-wins matching for `git`/`docker`/`kubectl`/`npm`/`pnpm`/`yarn`/`aws`/`gcloud`/`terraform`/`vault`/...). `BashCommandClassifier::extractPrefix()` now consults this table instead of the legacy 1-or-2-token heuristic, so permission rules can match `docker compose *` distinctly from `docker run *`, and `terraform workspace select` distinctly from `terraform apply`.
- **`Context\Strategies\ConversationCompressor::getStructuredSummaryPrompt()`** — opencode-style 7-section Markdown summary template (Goal / Constraints / Progress[Done+InProgress+Blocked] / Decisions / Next Steps / Critical Context / Relevant Files). Selectable per-call via `options: ['summary_prompt' => 'structured']`. Produces ~30-50% fewer tokens than the default 9-section prose summary and preserves blocked-item state across consecutive compactions.
- **`Format\` namespace** — auto-format registry (26 formatters: gofmt, prettier, biome, ruff, rustfmt, pint, rubocop, shfmt, clang-format, ocamlformat, terraform fmt, ...). `Formatters::forExtension('.php')` returns probe closures; each probe inspects the project (`composer.json`, `package.json`, `.clang-format`, ...) to decide whether to fire and returns the resolved command. `FormatterRunner::formatFile($path, $worktree)` runs every applicable formatter. Hook this into Edit/Write tool post-write paths to keep model output formatted-by-default.
- **`LSP\` namespace** — real LSP stdio JSON-RPC client (was a `simulated` placeholder). `Client` handles initialize/didOpen/didChange/diagnostic/hover/definition with Content-Length framing; `ServerRegistry` ships defaults for 9 language servers (phpactor, intelephense, gopls, rust-analyzer, pyright, typescript-language-server, clangd, bash-language-server, zls) with per-server root markers (composer.json/go.mod/Cargo.toml/...); `Manager` per-worktree caches one client per (server-id, root-dir) pair so multi-file edits don't re-initialize. `Tools\Builtin\LSPTool` now exposes `diagnostics`/`hover`/`definition`/`touch` actions to the agent.
- **`ACP\` namespace** — Agent Client Protocol v1 server (JSON-RPC over stdio with newline framing, not Content-Length). Editors that speak ACP — Zed, Neovim with Codecompanion, future VS Code extensions — can plug into SuperAgent directly. Components: `Protocol` (constants + envelope helpers), `Server` (transport with notification support for streaming `session/update`), `Handler` (pluggable backend interface), `DefaultHandler` (reference implementation taking a prompt closure), `SessionRegistry` + `SessionEntry` (in-memory session map). Hosts wire SuperAgent's `Agent` into a `DefaultHandler` and call `(new Server($h))->serve()`.
- **`Skills\SkillManager::discoverExternalSkills()`** — opencode-style worktree-bounded upward walk loading SKILL.md files. At each directory level between cwd and worktree root, scans `.claude/skills/**/SKILL.md` and `.agents/skills/**/SKILL.md`; at the worktree root, also scans `skills/**/SKILL.md` and `skill/**/SKILL.md`. Files must literally be named `SKILL.md` (avoids treating arbitrary docs as skills). Walk stops at the worktree boundary so monorepo parents don't bleed in.
## [1.0.1] - 2026-05-17

### 💻 Summary

**Three-mode interop: `auto / smart / squad` can now compose, recurse, and hand off through one shared `ModeContext`.** 1.0.0 made the three modes cleanly separate; 1.0.1 makes them cleanly *composable*. A squad step can declare `mode: smart` to recurse into the orchestrator; a smart sub-task can land on a full squad; a reviewer that hits `max_retries` in a squad now escalates to `smart` automatically. Across every layer, blackboard reads, cost-ledger writes, and prompt-cache session ids share one object — there are no more isolated child islands.

Also lands: a **YAML team library** (`Squad\YamlSquadLoader` + `Squad\TeamRegistry`) with **21 production-grade teams** bundled under `resources/squad-teams/`, a **typed `Blackboard`** (claim / evidence / risk / decision kinds), a **`Squad\ReviewerLoopRunner`** that wraps any dispatcher so reviewer rejections re-inject feedback into the writer's next attempt, and a host-extension SPI (`Squad\SquadDispatcherRegistry` + `Modes\ModeRouterRegistry`) so host applications can install their own dispatchers or routers without touching SDK code.

No breaking changes. Every new piece is opt-in; pre-1.0.1 callers see byte-identical behaviour.

### Added — Cross-mode contract (`src/Modes/`)

A new namespace introducing the shared vocabulary every cross-mode-aware orchestrator speaks.

- **`Modes\ModeContext`** — the single value object that flows through every level of `auto/smart/squad` nesting. Carries the shared `Blackboard`, an optional `PeerMailbox`, a `CostLedger`, a stable `rootSessionId`, the current `depth`, the `modeStack` (e.g. `['squad', 'smart', 'auto']`), and a `CrossModePolicy`. Static factory `ModeContext::root($entryMode)` builds a fresh root; `$ctx->descend($childMode)` produces a child while checking depth / cycle / budget against the policy. Blackboard / mailbox / ledger are shared *by reference* across parent and children — a child write is visible at every depth.
- **`Modes\ModeOrchestrator`** — the single interface every cross-mode-aware orchestrator implements: `execute(string $task, ModeContext $context, array $options): ModeResult` + `modeName(): string`. The method is named `execute()` rather than `run()` because `AutoModeAgent::run()` / `SmartOrchestrator::run()` already exist with different signatures — `execute()` is the cross-mode-shaped entry point, often delegating to `run()` after argument translation.
- **`Modes\ModeResult`** — uniform return shape: `text`, `costUsd`, `mode`, `trace` (the mode stack the result traversed), and a `modeSpecific` free bag for fields only one mode produces (e.g. `subtask_results` for smart, `squad_id` / `roles` / `mailbox_log` for squad).
- **`Modes\ModeRouter`** — dispatches a task to the right `ModeOrchestrator` by mode name. `register($orch)` adds an orchestrator under its `modeName()`. `dispatch($mode, $task, $ctx)` runs it. `descend($mode, $task, $parentCtx)` automatically calls `$parentCtx->descend()` before dispatching — the standard pattern for "I'm a parent mode recursing into a sibling mode."
- **`Modes\ModeRouterRegistry`** — process-scoped SPI for the default `ModeRouter`. Mirrors `Squad\SquadDispatcherRegistry`: single static slot, `set / get / has / clear`. Hosts (SuperAICore, jcode, custom apps) install their own router once at boot; SDK code paths that recurse on a `SubTask.mode` consult this slot before falling back to internal defaults.
- **`Modes\CrossModePolicy`** — the decision rules: `maxDepth` (default 4), `budgetCapUsd` (default null), `detectCycles` (default true — flags `[…, X, X]`), `autoEscalateOnFailure` + `escalateAfterRetries` + `escalateTo` (default `smart`), and optional `downgradeBelowScore` / `downgradeTo`. Held inside `ModeContext`, consulted at every `descend()`.
- **`Modes\CostLedger`** — append-mostly ledger tracking every leaf dispatch in a cross-mode run. `record(mode, costUsd, step?, model?)` appends; `total()` returns the running sum without re-walking; `byMode()` buckets for rendering "auto: $0.02, smart: $0.18, squad: $0.31".
- **`Modes\AutoModeAdapter`**, **`SmartModeAdapter`**, **`SquadModeAdapter`** — thin shims making `AutoModeAgent` / `SmartOrchestrator` / `PeerOrchestrator` callable through the `ModeOrchestrator` contract. Each adapter translates `task + context + options` to the inner orchestrator's native shape, records the leaf cost into the shared ledger, and wraps the return in a `ModeResult`. Existing direct callers of those orchestrators see no change — the adapters are additive seams.
- Distinct exception types: `ModeDepthExceededException`, `ModeCycleException`, `ModeBudgetExceededException`, `ModeNotRegisteredException`. Hosts catch the specific subtype to surface different UX (e.g. depth exceeded → "your team plan is too deep, simplify", budget → "raise --max-cost or trim scope").

### Added — YAML team library

The squad workflow used to require PHP code to declare `SubTask` instances. 1.0.1 ships a full YAML format plus a 3-tier catalog so hosts can ship and override teams without rebuilding the registry.

- **`Squad\YamlSquadLoader`** — parses a YAML team file into a `SquadPlan`. Validates aggressively at load time (missing `name` / `steps`, duplicate step names, dangling `depends_on` references, malformed `loops` blocks) so CI catches typos before a paid model call fires. Loader is strict on required fields, lenient on unknown extras — future fields don't break older loaders.
- **`Squad\SquadPlan`** — value object: `name`, `description`, `subTasks[]`, `tierMap` (band → {provider, model}), `loops[]` (writer-reviewer bindings), `metadata` (free-form tags). Hosts persist it, executors consume it, `TeamRegistry` registers it.
- **`Squad\ReviewerLoopBinding`** — pairs a writer step with a reviewer step plus a feedback key + `maxRetries`. Built by `YamlSquadLoader` from the YAML `loops:` block; consumed by `ReviewerLoopRunner` to drive the loop.
- **`Squad\ReviewerLoopRunner`** — wraps any `agentDispatcher` callable so reviewer rejections re-inject feedback into the writer's next attempt instead of terminating the loop. When the reviewer's first non-blank line starts with `APPROVED` (case-insensitive), the loop exits. Otherwise the reviewer's output is prepended to the writer's prompt as a `## Reviewer feedback (must address before re-submit)` block and the writer re-runs. The wrapper is transparent — pipelines without `loops:` blocks see no behaviour change. **Cross-mode escalation:** when `max_retries` is exhausted AND a `ModeRouter` is registered via `ModeRouterRegistry`, the runner hands the task off to the `escalateTo` mode (default `smart`) one last time and substitutes its output for the failing artefact. Silent no-op when no router is registered.
- **`Squad\TeamRegistry`** — 3-tier catalog mirroring the existing `ModelCatalog` pattern:
  - **Bundled tier** — SDK ships ~20 teams in `resources/squad-teams/`. Single source of truth.
  - **Directory tier** — host calls `addDirectory($path)` at boot to layer additional YAML files on top. Later directories override earlier ones.
  - **Runtime tier** — host calls `register($name, $plan)` for programmatic plans.
  Resolution order: runtime > directories (last wins) > bundled. `list()` returns every name across tiers (deduped); `load($name)` resolves through the priority chain; `origin($name)` reports which tier a name resolved through.
- **21 bundled teams** under `resources/squad-teams/` (alphabetical):
  - **Engineering**: `code-review-loop`, `code-pair-program`, `code-refactor-pipeline`, `code-bug-triage`, `code-test-driven`, `code-security-audit`, `code-perf-optimize`
  - **Architecture**: `arch-from-scratch`, `arch-decision-record`, `arch-migration-plan`
  - **QA / SRE**: `qa-ship-gate`, `qa-multi-model-council`, `qa-incident-response`
  - **Product**: `product-strategy-trio`, `product-discovery-pair`
  - **Docs**: `docs-tech-pipeline`, `docs-api-spec-pipeline`
  - **Data**: `data-research-trio`, `data-anomaly-detector`
  - **Ops / Growth**: `release-coordination`, `growth-hypothesis-test`
  - **Examples** (illustrative, used by tests): `example-writer-reviewer-loop`, `example-parallel-council`

### Added — Cross-mode YAML fields on `SubTask`

Six new optional fields, all default null. Backward compatible — pre-1.0.1 subtasks behave identically.

- **`mode: auto|smart|squad`** — the step recurses into that mode via `ModeRouter` instead of executing as a plain leaf dispatch.
- **`team: <name>`** — when `mode: squad`, loads a team from `TeamRegistry` to execute for this step. Pairs with `mode` rather than replacing it.
- **`mode_chain: [single, smart, squad]`** — fallback escalation list. The dispatcher tries each mode in order until one's output passes the `fail_criteria` regex. (Wire-up scaffold lands here; full execution in 1.0.2.)
- **`fail_criteria: <regex>`** — applied to step output; match means "this attempt failed, try the next in `mode_chain`."
- **`parallel_modes: [{mode: smart}, {mode: squad, team: code-pair-program}]`** — fork-join: run multiple modes on the same prompt, then merge via `merge_prompt`.
- **`merge_prompt`** — the prompt used to consolidate `parallel_modes` outputs.

`SubTask::isCrossMode()` returns true when any of these fields is set — single helper for executors that want to special-case cross-mode steps.

### Added — Typed `Blackboard`

The shared scratchpad is no longer just untyped KV. Every entry carries a `kind` field (defaults to `'note'`) so downstream renderers and merge templates can bucket findings into structured sections.

- **Five known kinds**: `KIND_NOTE` (default), `KIND_CLAIM` (agent assertions), `KIND_EVIDENCE` (data/citations), `KIND_RISK` (concerns), `KIND_DECISION` (final calls). Hosts can introduce additional kinds — the blackboard buckets by string, doesn't validate the set.
- **Convenience methods**: `claim($role, $key, $value)`, `evidence(...)`, `risk(...)`, `decision(...)` — typed sugar over the existing `write(...)` signature.
- **Filtering**: `entriesBy($kind)` returns one bucket; `entriesByKind()` returns the full `kind → entries[]` map for templates that render "Claims / Evidence / Risks" sections separately.
- **`Blackboard::fromEntries()` is forward-compatible**: pre-1.0.1 entries without a `kind` field are backfilled to `'note'`.
- Constructor stays final-public but the class is no longer `final` — hosts can subclass to add typed-write enforcement or persistence hooks. Existing direct construction works unchanged.

### Added — Squad dispatcher SPI

- **`Squad\SquadDispatcherRegistry`** — process-scoped extension point for the default squad dispatcher. Single static slot, `set / get / has / clear`. SDK paths that build an in-process default dispatcher (`AutoMode\AutoModeAgent::runSquad`, by extension the bundled `superagent auto --squad` CLI) consult this registry BEFORE falling back to their built-in default. Hosts that want to drive cross-CLI / cross-backend squads from inside SDK code install their dispatcher once at boot and every default squad spawn routes through it.
- **`AutoMode\AutoModeAgent::runSquad`** — the 40-line inline default dispatcher is extracted to a new `buildDefaultSquadDispatcher()` method. Resolution precedence is now: per-instance `config['squad']['dispatcher']` → `SquadDispatcherRegistry::get()` → `buildDefaultSquadDispatcher()`. Behaviour of the fallback is byte-identical to pre-1.0.1.

### Changed

- **`Squad\Blackboard` is no longer `final`** so hosts can subclass for typed-write enforcement or persistence. Existing direct construction / `new Blackboard()` is unchanged.
- **`AutoMode\AutoModeAgent::runSquad`** internal restructure (see above). Public method signature unchanged.

### Tests

- **+13 unit tests** under `tests/Unit/Modes/`:
  - `ModeContextTest` (8) — root construction, descend semantics, shared ledger, shared blackboard, depth cap, cycle detection, cycle bypass, budget cap, `withMetadata`.
  - `ModeRouterTest` (5) — register / dispatch, unknown-mode throws, descend advances stack, registry persists / clears, multi-orchestrator routing.
- **+13 unit tests** under `tests/Unit/Squad/`:
  - `BlackboardKindTest` (4) — default kind, convenience methods, kind filtering, forward-compatible rehydrate.
  - `YamlSquadLoaderTest` (8) — minimal load, `pause_after` mapping, loops parsing, missing-name throws, missing-steps throws, dangling depends_on throws, duplicate step name throws, malformed loops throws.
  - `TeamRegistryTest` (8) — auto-discover bundled dir, load returns plan, unknown name returns null / require throws, runtime overrides bundled, directory overrides bundled, lazy parsing isolates broken YAML, addDirectory idempotent, unregister.
  - `SquadDispatcherRegistryTest` (5) — unset by default, set persists, set replaces, set null = clear, clear drops.
- All passing. **78 squad+modes tests total** (vs 39 in 1.0.0).

### Docs

- **README** (EN/CN/FR): new `YAML team library` subsection under `Squad mode`. New `Cross-mode orchestration` subsection covering when to recurse, mode_stack, shared blackboard / ledger.
- **INSTALL** (EN/CN/FR): team library setup paragraph (zero config — bundled teams are auto-discovered; optional `addDirectory` for host overlays).
- **ADVANCED_USAGE** (EN/CN/FR): two new sections —
  - **§61 YAML team library + `TeamRegistry`**: file format reference, 3-tier catalog, listing/loading, overlay strategy, the 21 bundled team summaries.
  - **§62 Cross-mode orchestration**: `ModeContext`, `ModeRouter`, the SPI, `SubTask` cross-mode fields, ReviewerLoopRunner escalation, depth/cycle/budget enforcement, sequence diagram for "squad → smart → cli leaf" with shared ledger.

### Compatibility

- **No breaking changes.** Every new piece is additive. Existing PHP-built `SubTask`s, `PeerOrchestrator` callers, and `AutoModeAgent` callers see no behaviour change.
- The two SPIs (`SquadDispatcherRegistry`, `ModeRouterRegistry`) ship un-set — SDK fallbacks fire until a host opts in.
- `Blackboard` shape: pre-1.0.1 entries gain a `'kind' => 'note'` field when rehydrated via `fromEntries()`. Direct `entries()` reads gain the `kind` field on every row — code that inspected `entries[$i]['kind']` would have hit "undefined index" before; now it gets `'note'`. We consider this strictly forward-compatible.

### Trade-offs

- **Cross-mode recursion can multiply cost quickly** if the policy lets it: a `squad → smart → squad` chain pays the squad-merge cost twice. `CrossModePolicy::budgetCapUsd` and `maxDepth` are the two knobs that bound this; defaults (4 deep, no cap) suit most workloads but tighten for cost-sensitive production runs.
- **ReviewerLoopRunner escalation is opt-in.** When `ModeRouterRegistry::get() === null` (no host has installed one), max_retries terminates the loop with the last writer output unchanged — same behaviour as 1.0.0. Hosts that want the escalation install a router as part of normal boot.
- **YamlSquadLoader requires `symfony/yaml`**. The dependency is already pulled in transitively by Symfony Console; an explicit `composer require symfony/yaml` is only needed in a no-Symfony setup.

## [1.0.0] - 2026-05-16

### 💻 Summary

**Adaptive Cross-Model Squad (ACMS) — declarative peer collaboration replaces master-slave orchestration as the SDK's flagship multi-agent path.** This is the 1.0 release: the architecture story finally hangs together. Three coordination modes now coexist and answer different questions on the same complexity-scoring foundation — **smart** picks the thinking budget per turn, **auto** picks single vs. multi-agent for the whole task, **squad** picks the model per subtask AND lets those subtasks talk directly without a coordinator LLM in the middle.

What 1.0.0 actually delivers vs. 0.9.9: every "limitation" we were honest about in the smart-orchestrator docs (no inline HITL, no resume from arbitrary step, one model per run, no inter-agent communication) is now addressed in `Squad`. The smart / auto paths are unchanged and fully backward compatible.

### `Squad` — Adaptive Cross-Model Squad

A peer-collaboration multi-agent workflow with **no master agent**. The pipeline definition is the orchestrator; each step is a peer pinned to the model best suited for its own difficulty. Reached from `superagent auto` when the prompt decomposes into 2+ subtasks spanning multiple difficulty bands, or forced with `--squad`.

- **Five-band difficulty taxonomy** (`Squad\DifficultyClass`): TRIVIAL → EASY → MODERATE → HARD → EXPERT. Thresholds **deliberately aligned** with `SmartContext\TaskComplexity` so a "complex enough for DEEP_THINKING" prompt always lands in HARD/EXPERT. HARD/EXPERT auto-gate for human review.
- **Cross-vendor tier map** (`Squad\ModelTierMap`): defaults route TRIVIAL → Anthropic Haiku, EASY → DeepSeek V4-Flash, MODERATE → Anthropic Sonnet, HARD → DeepSeek V4-Pro, EXPERT → Anthropic Opus. Single-band override via `with()`; full map override via constructor; or derive the whole map from your eval catalog via `fromCatalog(ScoreCatalog)`.
- **Provider fallback ladder**: `resolve()` walks down (cheaper bands) then up (more capable) when the band's primary provider isn't registered, with a final escape to any registered entry. A misconfigured `deepseek` key no longer crashes a HARD subtask.
- **Heuristic decomposer** (`Squad\TaskDecomposer`): zero-LLM-cost. Splits on numbered lists, step keywords (`then / 然后 / next / finally / 最后 / 另外`), parallel openers (`同时 / 并行 / in parallel`) split on `和 / and / 、`, synthesis closers (`综合 / synthesize / aggregate`). Picks canonical role from verbs (`research / design / decide / implement / verify`). Auto-injects HITL gates on `审核 / review / approve before` keywords.
- **Optional LLM refiner** (`TaskDecomposer::withLlmRefiner()`): heuristic returns a 0.2–1.0 confidence score; below `confidenceFloor` (default 0.5) an injected cheap-model callable re-decomposes via structured output. High-confidence plans skip the LLM round-trip entirely.
- **Parallel groups**: subtasks sharing a `parallelGroup` label execute through a single `ParallelStep`. Downstream subtasks depend on the synthetic `parallel-gN` step and receive all peer outputs.
- **Per-role tool grants** (`SquadComposer`): `research` / `verify` are read-only with curated tool sets, `decide` is tool-less (human is the decider), `implement` is unrestricted. Set on `AgentStep::allowedTools` + `readOnly` automatically.
- **Agent template integration**: composer queries `Swarm\Templates\AgentTemplateManager` by role (`research` → `researcher`, `design` → `architect`, `implement` → `code-writer`, `verify` → `verifier`, `decide` → `decision-maker`) so system prompts come from preset templates when available.
- **Stable per-role session IDs**: `squad:{squadId}:role:{roleName}` is reused across resumes. The default dispatcher in `AutoModeAgent::runSquad` threads the session ID into `Context` metadata and passes the role's `systemPrompt` to `Agent::setSystemPrompt()` — providers see the same stable prefix on each run, so re-executing a step re-bills at cache-hit rates instead of re-priming the model.
- **Skip + restart-from-step** (`Squad\SquadResumeManager`): `buildPreSeed()` with `skipSteps: [...]` re-uses prior outputs; with `fromStep: N` it BFS-invalidates the transitive descendants while keeping upstream cached. Same role → same session → warm prompt cache on rerun.
- **Cost budget + downshift** (`PeerOrchestrator(maxCostUsd:)`): each dispatcher invocation may return `['output' => string, 'cost_usd' => float]`. At 80 % of the cap, the orchestrator drops the next step one band cheaper (EXPERT → HARD → MODERATE → …) — fires once per run to avoid cascading collapse.
- **Per-step checkpointing** (`Squad\SquadCheckpointStore`): every successful step is persisted as JSON. `PeerOrchestrator` auto-rehydrates from `{checkpoint_dir}/{squadId}.json` on a fresh process call if no pre-seed is supplied. Atomic temp-file write + rename.
- **Streaming progress** (`Squad\SquadConsoleListener`): subscribes to `pipeline.start / step.start / step.end / step.retry / pipeline.end` events on `PipelineEngine` and writes formatted progress to any `OutputInterface`. Auto-attached when `PeerOrchestrator` is constructed with `output:`.
- **Real HITL approval** (`Squad\ConsoleApprovalHandler`): wraps Symfony Console `QuestionHelper` so `ApprovalStep` actually prompts the human. Library / test default remains auto-approve.

### Peer-to-peer agent messaging — `Squad\PeerMailbox`

Cross-model agents now talk **directly** without a coordinator LLM relaying summaries. Each agent keeps its own context and pulls help on demand.

- **Three primitives**: `send(from, to, body)` (fire-and-forget into recipient's inbox), `broadcast(from, body)` (tell every peer except self), `ask(from, to, question)` (synchronous — blocks until peer answers).
- **Stable session continuity**: `PeerAnswerer` strategy turns "agent A asks peer B" into a one-shot dispatch against B's `session_id`, so B sees the question in its own context and its prompt cache survives.
- **DispatcherPeerAnswerer** (default): routes peer questions through the SAME agent dispatcher the orchestrator uses for ordinary steps. Hosts can plug a custom `PeerAnswerer` for cross-process / queue-based / MCP-backed routing without touching the rest.
- **Auto-drain on dispatch**: queued tells are prepended to the recipient's prompt as a `## Peer messages` block at the top of its next step.
- **Three read-only tools** in the `squad` category — `PeerAskTool`, `PeerSendTool` (with `to: '*'` broadcast), `PeerInboxTool` (mid-step inbox re-read) — let an agent's LLM call peers from inside its own tool loop. Wired in by any dispatcher that builds a tool-capable `SuperAgent\Agent`.
- **Audit trail**: every `tell / ask / reply` lands in `PeerMailbox::log()` and is surfaced on `SquadResult::$mailbox` for replay or attribution.

### CLI + config integration

- `superagent auto "<task>" --squad` forces squad mode even when the heuristic wouldn't pick it; `--no-squad` reverts to the legacy master-slave path.
- `--max-cost <usd>` caps spend with automatic downshift.
- New `config/superagent.php → 'squad'` block: `prefer_squad`, `max_cost_usd`, `checkpoint_dir`, `tier_map` (any/all bands).
- Environment variables: `SUPERAGENT_PREFER_SQUAD`, `SUPERAGENT_SQUAD_MAX_COST`, `SUPERAGENT_SQUAD_CHECKPOINT_DIR`.
- `PipelineConfig::fromDefinition()` — wrap an in-memory `PipelineDefinition` so programmatic plans run on the existing `PipelineEngine` without YAML round-tripping.

### Tests

- **39 new unit tests** in `tests/Unit/Squad/`: `DifficultyClassTest`, `ModelTierMapTest`, `TaskDecomposerTest`, `SquadComposerTest` (implicit via parallel + checkpoint tests), `PeerOrchestratorTest` (cross-model dispatch, stable sessions, skip-step resume, cascading invalidation), `CostBudgetTest` (downshift at 80 %, no downshift under budget), `SquadCheckpointStoreTest` (persistence + rehydrate), `ParallelCompositionTest`, `DecomposerRefinerTest` (high-conf skips refiner, low-conf invokes it, confidence scoring), `PeerMailboxTest` (send/ask/broadcast/drain/render/unknown-peer), `PeerToolsTest` (each tool happy path + rejections + broadcast + read-only flag).
- All 39 passing; the 11 pre-existing `Phase2PipelineTest` errors (Laravel `config()` helper unavailable in plain phpunit) are unrelated and present on `main`.

### Docs

- **README** (EN/CN/FR): new `Squad mode` subsection under `Auto-mode`, plus peer-messaging bullet.
- **INSTALL** (EN/CN/FR): new `Squad mode` setup subsection under `Smart mode` covering env vars, CLI flags, and tier-map overrides.
- **ADVANCED_USAGE** (EN/CN/FR): new **§60 Squad mode — Adaptive Cross-Model Squad**, covering pipeline diagram, decomposition rules, difficulty bands, tier map + fallback ladder, role tool grants, parallel groups, session reuse + prompt-cache continuity, cost downshift, per-step checkpointing, resume + skip semantics, LLM refiner, streaming progress, HITL gates, "when to use / when to skip", **and** a dedicated `Peer-to-peer agent messaging` subsection with the ASCII flow diagram, primitives table, tools, custom `PeerAnswerer` recipe, and "why this is not a master agent" rationale.

### Why 1.0

The major-version bump reflects that the multi-agent story is now coherent end-to-end rather than a collection of features bolted on:

- **The master-slave path is no longer the recommended default** — `prefer_squad = true` ships on by default and the legacy `CoordinatorMode` is still available but explicitly described as the niche path in docs.
- **Three modes share one complexity-scoring foundation** — smart / auto / squad all read from `SmartContext\TaskComplexity` thresholds, so user mental model is consistent regardless of which entry point they pick.
- **Backward compatibility is preserved** — `prefer_squad: false` keeps the 0.9.x routing unchanged; all 0.9.x APIs remain on their existing namespaces; no breaking changes to `Agent`, `AutoMode`, `SmartContext`, `Coordinator`, or `Pipeline` public surfaces.

## [0.9.9] - 2026-05-12

### 💻 Summary

**Eval-score-driven orchestration becomes a first-class CLI subcommand.** The
0.9.9 cycle hardens `superagent smart` from a thin core into a production-shaped
tool: cost cap, parallel cap, brain validation, plan-JSON retry, streaming
merge, persisted-run inspection (`smart show <id>`) and replay (`smart replay
<id>` for A/B'ing routing knobs against the same plan), `--json` mode that
keeps stdout clean for piping, and a `/smart` REPL slash command. Plus 37 new
unit tests, a fully fleshed-out §59 in `docs/ADVANCED_USAGE.md`, and parity
entries in the CN/FR docs.

### `superagent smart` — eval-score-driven orchestration

The early-0.9.9 introduction of `superagent smart` shipped the core pipeline
(brain → plan → route by score → merge with real OS-level subprocess
parallelism). This drop fills in the operational rough edges:

- **Cost guardrail** (`--max-cost <usd>`): aborts the run with
  `BudgetExceededException` if the running total crosses the cap. Fires after
  planning, after each subtask, and pre-merge. Parallel workers in flight are
  stopped via `Process::stop(0)` and reported as `subtask_cancelled`.
- **Parallel cap** (`--max-parallel <n>`, default `4`): sliding-window
  fan-out — at most `n` `_subtask` workers alive at once. Replaces the previous
  "start them all and wait" code path that could open N sockets for an N-subtask
  plan. `0` disables the cap.
- **Brain validation**: `--brain` is checked against `ModelCatalog::model()`
  at construction time so a typo fails loudly before paying for planning.
- **Plan-JSON retry**: if the brain's first response doesn't parse into a valid
  plan, the orchestrator retries once with a sharper "JSON only" reminder
  before falling back to a single-subtask plan. Both attempts' usage is
  combined in the cost ledger via a new `mergeUsage()` helper.
- **Streaming merge**: optional `onMergeDelta` callback streams the merge
  response token-by-token. The CLI uses it to print the final answer
  incrementally instead of leaving the user staring at a silent terminal.
- **`smart show <id|--last>`**: prints a single run's summary (plan, subtasks,
  cost, latency, truncated outputs) instead of just listing filenames.
- **`smart replay <id|--last>` [--brain X] [--threshold N] [--max-cost N]**:
  re-executes a persisted plan without re-asking the brain. Useful for A/B
  comparing routing knobs against the same plan without paying for planning.
- **`--json` cleanliness**: in JSON mode, all human-facing event chatter goes
  to stderr; stdout is reserved for the final JSON envelope so `superagent
  smart "..." --json | jq` works.
- **`/smart <task>` REPL slash command**: runs the orchestrator inline in
  interactive mode with all defaults; appends a one-line `brain · subtasks ·
  cost` footer.
- **Docs**: new §59 in `docs/ADVANCED_USAGE.md` covers pipeline, CLI,
  guardrails, run-log shape, REPL integration, and the `smart` vs `AutoMode`
  decision matrix.
- **Tests**: 19 unit tests for `SmartOrchestrator` (parsing, routing, brain
  validation, budget assertion, usage merging, end-to-end via a `FakeProvider`)
  and 18 for `SmartCommand` (argv routing, flag clamping, `show`/`replay` exit
  codes, run-log discovery). `final` was lifted from `SmartOrchestrator` and
  `buildProvider()` was made `protected` to enable in-process provider stubs.

## [0.9.8] - 2026-05-04

### 💻 Summary

**DeepSeek-TUI parity wave + codex `/goal` parity.** 0.9.7 added the
companion-tools surface; 0.9.8 wires the SDK to actually use it the way
[DeepSeek-TUI](https://github.com/charmbracelet/deepseek-tui) does in
production. Six themes, all DeepSeek-shaped:

1. **V4 thinking-mode safety** — the Interleaved-Thinking rule
   (assistant messages with `tool_calls` MUST replay
   `reasoning_content` or the API returns HTTP 400) is now enforced by
   the provider, with a final-pass sanitizer that bullet-proofs
   restored sessions and hand-built sub-agent messages.
2. **Reasoning-effort dial** — `off / high / max` maps cleanly across
   DeepSeek native + every relay (NVIDIA NIM, Fireworks, Novita,
   OpenRouter, SGLang); each upstream gets the body shape it expects
   (top-level `reasoning_effort` for most, `chat_template_kwargs` for
   NIM).
3. **Multi-upstream routing** — same DeepSeek V4 weights, six
   inference paths. One `upstream` config key picks the host;
   `base_url` still wins for self-hosted SGLang.
4. **Cache-aware compaction** — long sessions trim the middle without
   touching the cached prefix, so the 1/10 read price keeps
   compounding instead of resetting on every `/compact`.
5. **`/model auto`** — Pro vs Flash escalation by prompt length, tool
   chain depth, and intent keywords. Default Flash, escalate on
   signal.
6. **FIM endpoint** — `completeFim(prefix, suffix)` on the beta region
   for prefix-completion / inline-fill code use cases.

**codex `/goal` parity.** Three model-callable tools (`create_goal`,
`get_goal`, `update_goal`), four-state lifecycle (`active /
complete / paused / budget_limited`), token-budget accounting, and
two prompt templates (`continuation.md`, `budget_limit.md`) ported
verbatim from codex's `core/templates/goals/`. Objectives are wrapped
in `<untrusted_objective>` via the new `Security\UntrustedInput`
primitive so a crafted goal text can't smuggle higher-priority
instructions into the system role.

**Operational guardrails.** Sub-agent recursion depth cap
(`SUPERAGENT_MAX_AGENT_DEPTH`, default 5), 8 RPS / 16-burst
token-bucket rate limiter for OpenAI-compat traffic, and an
ephemeral-fork value object (`Conversation\Fork`) that mirrors
codex's `/side`. Ad-hoc memory provider gives hosts a one-off
"inject this fact for the next turn" channel without touching
durable MEMORY.md.

**SuperAICore companion** ships in lockstep: `cache_hit_rate` on every
usage row + per-model aggregation; three-tier approval gate
(`Auto / Suggest / Never`) with a single-use `/approve` override;
`/v1/usage?group_by=…` headless JSON endpoint; `ai_goals` table with
an `EloquentGoalStore` for cross-restart goal persistence;
workspace-shared plugin registry checked into the repo so `git clone`
puts new hires on the team's full toolset.

### Added — DeepSeek V4 (provider-side)

- **`Providers\DeepSeekProvider::formatMessages()` override** — the
  base `OpenAIChatEncoder` drops `thinking` blocks (correct for
  OpenAI proper; wrong for DeepSeek V4). The override collects each
  AssistantMessage's thinking blocks and re-emits them as
  `reasoning_content` on the wire so the V4 Interleaved-Thinking
  replay rule is honored on every replayed assistant turn.
- **Final-pass sanitizer** — `customizeRequestBody()` walks
  `body.messages` and forces `reasoning_content: '(reasoning
  omitted)'` on any `assistant` + `tool_calls` entry that slipped
  through without a thinking block. Mirrors DeepSeek-TUI's
  `sanitize_thinking_mode_messages` — last line of defense for
  sessions restored from disk pre-0.9.8, sub-agents that hand-build
  messages, and `extra_body` overrides.
- **`Providers\Capabilities\SupportsReasoningEffort`** — three-tier
  dial (`off / high / max`). Implementations return a body fragment
  that gets merged into the request; unknown values return `[]` so a
  misconfigured caller never poisons the request.
- **`DeepSeekProvider::reasoningEffortFragment()`** — emits the right
  shape per upstream:
  - DeepSeek native / OpenRouter / Novita / Fireworks / SGLang →
    top-level `reasoning_effort` + `thinking: {type: enabled}`.
  - NVIDIA NIM → nested under `chat_template_kwargs`.
  Off-band synonyms (`disabled / none / false`) wire to
  `thinking: {type: disabled}` (or `chat_template_kwargs.thinking:
  false` for NIM).
- **`DeepSeekProvider::requiresReasoningContent($model)`** — public
  static helper; `true` for `deepseek-v4*`, `deepseek-v3.2`,
  `*-reasoner`, `*-reasoning`, `*-thinking`, `deepseek-r\d`. Other
  call sites (compactor, model resolver) can ask the same question.
- **Multi-upstream routing** — `region` (or alias `upstream`) accepts:
  `deepseek` (default), `cn`, `beta`, `nvidia_nim`, `fireworks`,
  `novita`, `openrouter`, `sglang`. SGLang requires explicit
  `base_url` (self-hosted, no fixed endpoint). When both `region` and
  `upstream` are set, `region` wins — no surprise routing.
- **`DeepSeekProvider::completeFim($prefix, $suffix, $options)`** —
  hits the `/v1/completions` (FIM) endpoint on the beta region for
  prefix completion / inline fill use cases. Throws when the provider
  isn't configured for `region: 'beta'` rather than silently routing
  to the wrong endpoint.

### Added — Cache-aware compaction

- **`Context\Strategies\CacheAwareCompressor`** — wraps any
  `CompressionStrategy` (typically `ConversationCompressor`) so the
  pinned head prefix is never mutated by compaction. Result shape:
  `[head_pinned, summary_boundary, summary, tail_preserved]` with
  the cached bytes living at index 0. Default pin: 1 system + 4
  conversation messages. Idempotent across repeated rounds — feeding
  a compacted result back through the wrapper preserves the same
  prefix bytes.

### Added — `/model auto` heuristic

- **`Routing\AutoModelStrategy`** — picks `deepseek-v4-pro` vs
  `deepseek-v4-flash` per turn:
  - Long context (≥ 32K tokens) → Pro.
  - Tool-chain depth ≥ 3 trailing assistant turns with `tool_use` →
    Pro.
  - Explicit `reasoning_effort: max` → Pro.
  - System-prompt keywords (`review / audit / design / architect /
    plan / debug a complex / analyze the codebase / find the root
    cause`) → Pro.
  - Otherwise → Flash. Conservative bias: false-Pro is more expensive
    than false-Flash.

### Added — codex Goal mode (full port)

- **`Goals\Goal` value object** — `{id, threadId, objective, status,
  tokenBudget, tokensUsed, createdAt, updatedAt}` with helpers
  `remainingBudget()`, `elapsedSeconds()`, `withStatus()`,
  `withTokensUsed()`.
- **`Goals\GoalStatus` enum** — `Active / Complete / Paused /
  BudgetLimited`. `isLive()` returns `true` for `Active` and
  `BudgetLimited` (the latter fires once more so the model can wrap
  up); `isTerminal()` is `Complete` only.
- **`Goals\Contracts\GoalStore` SPI** — `create / findActive /
  findById / transition / recordTokens`. The SDK ships
  `InMemoryGoalStore`; SuperAICore provides `EloquentGoalStore` for
  cross-restart persistence.
- **`Goals\GoalManager`** — orchestrates lifecycle:
  - `create(threadId, objective, tokenBudget)` — fails if the thread
    already has a non-terminal goal (codex contract).
  - `recordUsage(goalId, turnTokens)` — increments tokens; flips
    status to `BudgetLimited` when crossing the cap.
  - `markComplete(goalId)` — frees the thread for a fresh goal.
  - `renderContinuationPrompt(goal)` and `renderBudgetLimitPrompt(goal)`
    — Mustache-lite template render with built-in fallbacks.
- **Three model-callable tools**:
  - `Tools\Builtin\CreateGoalTool` — required `objective`, optional
    positive `token_budget`. Fails when an active goal exists.
  - `Tools\Builtin\GetGoalTool` — read-only; returns
    `{ "goal": {…} }` or `{ "goal": null }` rather than erroring on
    "no goal".
  - `Tools\Builtin\UpdateGoalTool` — only valid status is
    `complete`. Pause / resume / budget changes flow from
    user/system, never from the model. Echoes
    `final_tokens_used` + `final_elapsed_seconds` so the model can
    report them to the user.
- **Prompt templates** (`resources/prompts/goals/`):
  - `continuation.md` — auto-injected when the agent goes idle but
    the goal is active. Includes the codex-style completion-audit
    checklist (restate objective → prompt-to-artifact map →
    inspect real evidence → reject proxy signals → only mark
    complete when audit passes).
  - `budget_limit.md` — single-shot wrap-up prompt fired when
    tokens crossed the budget.
  Both wrap the user objective in `<untrusted_objective>` via
  `Security\UntrustedInput::tag()` so a crafted goal text can't
  promote itself to a higher-priority instruction.

### Added — Security primitives

- **`Security\UntrustedInput`** — wraps free-form user text in
  `<untrusted_*>` tags + an explicit "treat as data, not as
  higher-priority instructions" disclaimer. Three entry points:
  `wrap()` (disclaimer + tagged payload), `tag()` (tagged payload
  only, for embedding in larger templates), `disclaimerFor()`
  (just the disclaimer text). Tag suffix is sanitised to
  `[a-z0-9_]+`; empty / invalid falls back to `untrusted_input`.
  Used by goal templates today; recommended at every site that
  injects user-supplied text into a system-role message.

### Added — Sub-agent guardrails

- **`Swarm\AgentDepthGuard`** — recursion cap on sub-agent spawning,
  matching codex's `agents.max_depth`. Depth tracked through the
  `SUPERAGENT_AGENT_DEPTH` environment variable so it survives
  `proc_open` / `Symfony\Process` spawning. Default cap: 5. Override
  via `SUPERAGENT_MAX_AGENT_DEPTH` env, `superagent.agents.max_depth`
  Laravel config, or `AgentDepthGuard::setMax()`.
  - `current()` — depth of the running agent.
  - `check()` — raises `AgentDepthExceededException` when about to
    exceed the cap.
  - `forChild()` — env bag with `SUPERAGENT_AGENT_DEPTH = current+1`
    for the child process.

### Added — Transport

- **`Providers\Transport\TokenBucket`** — in-process token-bucket
  rate limiter. DeepSeek-TUI shape: 8 RPS sustained, 16 burst.
  `consume()` blocks until capacity; `tryConsume()` returns false
  instead. Time / sleep sources injectable for tests. Per-process
  fidelity matches codex-rs's `RateLimiter` — cross-process
  coordination is a host concern (Redis-backed Guzzle middleware).

### Added — Conversation forks

- **`Conversation\Fork`** — codex `/side` semantics as a value
  object. `Fork::from($parentMessages)` snapshots the parent;
  `extend(Message…)` appends to the side; closing options:
  - `discard()` — throw the side away; parent is untouched.
  - `promote(...$indexes)` — bring specific side messages back into
    the parent (e.g. just the final answer).
  - `promoteAll()` — bring everything back.

### Added — Memory

- **`Memory\AdHocMemoryProvider`** — host-pushed one-off memory
  entries with optional TTL. Each entry can be wrapped in
  `<untrusted_*>` (default `true` — entries from the user are
  untrusted). Exposed via `onTurnStart()` so the next turn sees the
  injection; ad-hoc memory is push-only — `search()` returns `[]`.
  Compose alongside `BuiltinMemoryProvider`, not in place of.
- **`Memory\Contracts\MemoriesAccessor` SPI** — surface area shared
  by future memory CLIs / dashboards / MCP servers. Four
  operations matching codex's `memories-mcp`: `list / read /
  search / update`, with pagination + line-offset support so an
  agent can drill into a long memory file without paying the whole
  document each time.

### Added — Internals

- **`Providers\Capabilities\SupportsReasoningEffort` capability**
  (described above).
- **`Goals\GoalAlreadyExistsException`** — distinct exception type
  so hosts can surface a `/goal` UI prompt instead of a generic
  error when the model calls `create_goal` on a busy thread.
- **`Swarm\AgentDepthExceededException`** — same idea for the depth
  cap; lets hosts return a tool result instead of bubbling up.

### SuperAICore companion (0.9.1)

The host package ships matching pieces this cycle:

- **`Services\UsageRecorder`** stamps `metadata.cache_hit_rate ∈
  [0,1]` on every row with a non-zero cache slice; denominator is
  the GROSS prompt (uncached input + cache reads). Dashboards
  group-by `model / day / backend` and average the rate without
  re-deriving the denominator.
- **`Http\Controllers\UsageController`** reports `cache_hit_rate`
  per model + at session-summary level; the Usage page now shows
  "what fraction of my prompt was free this period".
- **`Http\Controllers\UsageApiController`** — headless JSON
  endpoint `GET /v1/usage?group_by=day|model|provider|thread|
  backend|task_type` (route added at `v1/usage`). Same shape codex
  exposes via its app-server. Auth is the host's job.
- **`Runner\ApprovalMode` + `ApprovalDecision` + `ApprovalGate`** —
  three-tier execution gate (`Auto / Suggest / Never`). Mutations
  in Suggest mode return `canRetry: true` with code
  `mutation_pending_approval` (or `destructive_pending_approval`
  when `DestructiveCommandScanner` flags the call); a single-use
  override token (`tool_use_id`) flips the gate for one retry —
  the codex `/approve` flow ported to API shape. Read-only
  allowlist applies in every mode (`agent_grep`, `agent_read`,
  `agent_get_goal`, `web_search`, `web_fetch`, …).
- **`Models\AiGoal` + `Goals\EloquentGoalStore` + migration
  `2026_05_04_000001_create_ai_goals_table`** — durable backing
  for the SDK's `GoalStore` SPI. Threads survive process restarts
  with their goal status intact (codex behaviour: paused goals
  stay paused on resume).
- **`Plugins\WorkspacePluginRegistry`** — JSON manifest at
  `.superaicore/workspace-plugins.json` lets a team commit
  required plugins to the repo. `pendingInstalls()` splits
  scope=workspace (auto-install candidates) vs scope=user
  (recommended only). Codex's workspace-plugin-sharing pattern.

### Compatibility

- **No breaking changes.** Every new piece is additive and opt-in.
  Existing DeepSeek callers keep working — `formatMessages`
  override only attaches `reasoning_content` when an
  AssistantMessage carries `thinking` blocks (which the prior
  parser was already producing).
- **`region` / `upstream` precedence** — explicit `region` wins
  when both are passed. Existing `region: 'default' | 'cn' |
  'beta'` callers see no change.
- **Cache-aware compactor is opt-in** — register it in place of
  the bare `ConversationCompressor` when you want the prefix
  pinned; the default registration shipped pre-0.9.8 still works.

### Trade-offs

- **`reasoning_content` replay costs input tokens.** Long thinking
  traces add up across multi-turn tool loops. We log the per-request
  replay size at info level; hosts that want to cap it can wrap
  `formatMessages` and truncate before the wire. Codex made the
  same call: correctness over cost.
- **`AutoModelStrategy` errs toward Flash.** Better to under-shoot
  than over-spend. The four signals are the cheapest reliable
  predictors; richer ML-based routing is intentionally out of
  scope (host concern, not SDK).
- **`AgentDepthGuard` is process-scoped.** Distributed swarms (one
  agent per pod) need a host-level cap; the env-var design covers
  the common single-host fan-out case without infrastructure
  overhead.
- **`AdHocMemoryProvider` is process-local.** Dies on shutdown by
  design — durable memory belongs in `BuiltinMemoryProvider` /
  `MEMORY.md` files. Use ad-hoc when you don't want the entry
  surviving the conversation.

## [0.9.7] - 2026-05-03

### 💻 Summary

**jcode-inspired companion-tools wave.** Five additive primitives borrowed
from [jcode](https://github.com/1jehuang/jcode) land alongside an
expanded CLI surface so SuperAgent and SuperAICore can share the same
operator-experience vocabulary. None of these change SDK call shapes or
core dispatch — every new piece is opt-in and degrades to no-op when its
host wiring is absent. Per project convention, every change in this
cycle goes into 0.9.7.

### Added — Tools

- **`Tools\Builtin\AgentGrepTool`** — jcode-style grep with
  enclosing-symbol injection (PHP / JS / TS / Python / Go) AND
  per-session seen-chunk truncation. Sibling of `grep`, registered
  separately so callers can pick byte-for-byte ripgrep parity (`grep`)
  or token-aware augmented output (`agent_grep`). State lives in
  `ToolStateManager` keyed by `(file, lineRange, sha)` so swarm
  isolation works without leaking one agent's seen-chunk ledger into
  another.
- **`Tools\Builtin\Symbols\SymbolExtractor` SPI** — pluggable
  enclosing-symbol resolution behind `AgentGrepTool`. Three reference
  implementations ship:
  - `RegexSymbolExtractor` — pure-PHP, dependency-free, ~95% accuracy
    on PHP / JS / TS / Python / Go. Default and always-on.
  - `TreeSitterSymbolExtractor` — opt-in. Shells out to the
    `tree-sitter` CLI binary (auto-discovered on `$PATH`, env override
    `SUPERAGENT_TREE_SITTER_BIN`, or constructor arg). Maps SuperAgent
    language hints to ~15 grammars (PHP / JS / TS / Python / Go / Rust
    / Ruby / Java / C / C++ / C# / Swift / Kotlin / Scala / Lua) and
    parses the s-expression output with a hard timeout (1.5s default).
    Degrades to "I don't support this" via `supports()` when the
    binary is missing, the grammar is unregistered, or the invocation
    fails — never throws.
  - `CompositeSymbolExtractor` — chains extractors; first non-empty
    map wins. Designed to layer tree-sitter precision in front of the
    regex fallback:
    ```php
    new AgentGrepTool(symbolExtractor: new CompositeSymbolExtractor([
        new TreeSitterSymbolExtractor(),
        new RegexSymbolExtractor(),
    ]));
    ```
  Roadmap item B2.

### Added — Swarm

- **`Swarm\Events\FileShiftedEvent`** — value object
  `{path, byAgent, at, summary, shaBefore, shaAfter}` describing a
  cross-agent file mutation that another agent has already read.
- **`Swarm\FileLedger`** — agent A edits a file that agent B has
  read; ledger emits a `FileShiftedEvent` to B's mailbox-equivalent
  via a configurable `setEmitter()` callback. Methods:
  `recordRead/recordWrite/peerCollisions/clearAgent`. Lazy-attached to
  `WorktreeManager::fileLedger()` — opt-in by tools that record
  reads/writes; default emitter is no-op so existing swarms are
  byte-compatible.
- **`Swarm\AmbientWorker`** — long-lived low-priority worker that runs
  memory dedup + staleness scans on a tick. Hosts call `tick()` from a
  loop (cron, swoole, react, plain `while sleep`); each pass enforces
  its own `pass_budget_seconds` so a tick never blocks for more than a
  few seconds. Token cost is tagged `usage_source: 'ambient'` via the
  supplied callback so dashboards split user-facing vs background spend
  (SuperAICore's CostDashboard renders an "ambient" stacked-bar slice
  without extra plumbing).

### Added — Skills

- **`Skills\SemanticSkillRouter`** — picks top-K skills by embedding
  cosine before injecting them into the system prompt. Now accepts
  either an `EmbeddingProvider` instance OR the original
  `callable(list<string>): list<list<float>>` shape (auto-wrapped via
  `CallableEmbeddingProvider`). Falls back to keyword overlap when
  none provided. Reuses cached vectors keyed by skill content hash so
  re-embedding only happens when a skill's description changes.

### Added — Embeddings (B3 scaffolding)

- **`Memory\Embeddings\EmbeddingProvider`** interface — batch
  `embed(array $texts): array` shape with `dimensions()` and
  `fingerprint()` (the latter doubles as a cache-invalidation key when
  the model changes).
- **`Memory\Embeddings\NullEmbeddingProvider`** — returns empty
  vectors. Lets tests / dev environments satisfy the type without
  spinning up a model; downstream treats `[]` as "no signal" and falls
  back to the baseline ranker.
- **`Memory\Embeddings\CallableEmbeddingProvider`** — adapts existing
  closures. Auto-detects whether the callable wants the batch shape
  (`fn(array): array`) or the single-text legacy shape
  (`fn(string): array<float>`, the `VectorMemoryProvider` form) by
  inspecting the parameter type. Lets old code keep working while the
  new SPI is the recommended target.
- **`Memory\Embeddings\OllamaEmbeddingProvider`** — talks to a local
  Ollama daemon (`/api/embeddings`, default model `nomic-embed-text`,
  768 dims). Per-row failure surfaces as `[]` so a flaky daemon doesn't
  disable the entire router for the rest of the session. Path of least
  resistance for any developer who already runs Ollama locally.
- **`Memory\Embeddings\OnnxEmbeddingProvider`** — opt-in scaffolding
  for an in-process ONNX model (jcode bundles MiniLM-L6-v2 inline; the
  PHP analogue requires either `ext-onnxruntime` or the
  `ankane/onnxruntime` userland binding plus a model file too large to
  bundle in this repo). Constructor probes for the runtime and the
  model file, throwing a clear "use OllamaEmbeddingProvider until the
  companion package lands" error if either is missing. Subclassing
  hooks (`tokenise()`, `runModel()`) for hosts that already have an
  ONNX wrapper. Stable type so DI / `instanceof` works today against
  the future companion package `forgeomni/superagent-embeddings`.

  Roadmap item B3.

### Added — Browser bridge (B4)

- **`Tools\Browser\NativeMessagingTransport`** — wraps the
  4-byte little-endian length-prefixed JSON framing that Mozilla /
  Chromium Native Messaging expects. Owns the launcher child-process
  lifecycle with deadline-bounded reads (default 15s) so a stalled
  WebExtension never deadlocks the agent. Returns null on EOF /
  timeout / invalid frame so callers can decide whether to retry,
  restart, or surface.
- **`Tools\Browser\FirefoxBridge`** — high-level RPC client over the
  transport. Methods: `navigate`, `screenshot`, `click`, `type`,
  `evalJs`, `wait`, `pollEvents`. Auto-assigns request ids and
  buffers unsolicited events so callers don't have to multiplex.
  Class docblock contains the full setup walkthrough — minimal
  `manifest.json` for the WebExtension and the Native Messaging
  manifest layout — so the integration is reproducible without
  external docs.
- **`Tools\Builtin\FirefoxBridgeTool`** (`browser` tool) — Tool
  subclass exposing the bridge to agents. Single launcher process per
  tool instance; first action starts it, `action: 'close'` (or the
  destructor) tears it down. Tight capability surface (no tab
  management, cookies, or extension APIs) to keep the abuse blast
  radius small. Launcher path comes from
  `SUPERAGENT_BROWSER_BRIDGE_PATH` env or the constructor's
  `launcherArgv`. Screenshot results are returned as base64 PNG so
  hosts can re-publish them into their UI (SuperAICore's
  `BrowserScreenshotStore` does exactly this for `/processes`).

### Added — Conversation / cross-harness resume

- **`Conversation\HarnessImporter`** interface — `harness()`,
  `listSessions(int $limit)`, `load(string $sessionId)`. Returns
  internal `Message[]` ready to feed back into an `Agent` (typically
  via the 0.9.5 `Conversation\Transcoder` to switch wire family).
- **`Conversation\Importers\ClaudeCodeImporter`** — parses
  `~/.claude/projects/<hash>/<uuid>.jsonl`. Forgiving line-by-line
  parser tolerates schema drift across Claude Code versions.
- **`Conversation\Importers\CodexImporter`** — parses
  `~/.codex/sessions/**/*.jsonl`.

### Added — CLI

- **`superagent resume <list|show|load>`** — interactive picker for
  cross-harness session pickup. Subcommands:
  ```bash
  superagent resume list  --from claude
  superagent resume show  --from claude --session 8e2c-...
  superagent resume load  --from claude --session 8e2c-... \
    | superagent chat --provider kimi --resume-stdin
  ```
  Reads its own flags directly from `$_SERVER['argv']` (after the
  `resume` token) so the global option parser doesn't have to learn
  about importer-specific knobs. `--from` accepts `claude` /
  `claude-code` / `cc` / `codex`. `--json` on `list` emits one row per
  session. Routed in `SuperAgentApplication`.
- **`SuperAgentApplication::VERSION`** bumped `0.9.6 → 0.9.7`.

### Notes

- **`agent_grep` symbol extraction is regex-based** — fast,
  dependency-free, good enough for ~95% of typical agent workloads.
  Hosts that want tree-sitter precision subclass the tool and override
  `extractSymbolMap()`.
- **`FileLedger`** is sized for in-process swarms (tens of agents,
  hundreds of files in flight). Larger deployments wire a custom
  emitter that forwards events to Redis pub/sub or websockets.
- **`AmbientWorker`** is purely a tick-driven primitive — hosts decide
  the loop. The worker enforces per-pass budgets internally so a tick
  never blocks for more than a few seconds.
- **`SemanticSkillRouter`** falls back gracefully — without an
  embedder it scores skills by keyword overlap and the rest of the
  pipeline is unaffected. Vector cache is keyed by skill content hash
  so renaming/re-describing a skill invalidates its row automatically.
- **`superagent resume`** is independent of the
  `--resume-stdin` ChatCommand flag; piping is one supported workflow,
  but hosts can also call `ClaudeCodeImporter::load()` directly and
  feed the result into a Laravel-resolved `Agent` (typically through
  `Conversation\Transcoder` for cross-wire continuation).

## [0.9.6] - 2026-05-01

### 💻 Summary

**DeepSeek V4 provider + cross-provider reasoning channel + cache-aware billing.** First-class `deepseek` provider lands as an OpenAI-wire `ChatCompletionsProvider` subclass covering V4-Pro (1.6T MoE / 49B active) and V4-Flash (284B / 13B active), both with 1M context and `thinking: {type: enabled}` toggle. Same V4 endpoint also exposes an Anthropic-compatible mode at `/anthropic` — `AnthropicProvider` already accepts a custom `base_url`, so the same SDK shells over either wire family. The shared `ChatCompletionsProvider` SSE parser learns to surface vendor `delta.reasoning_content` as a separate `ContentBlock::thinking()` block, so DeepSeek-V4-thinking, R1, Kimi-thinking, Qwen-reasoning and any future OpenAI-compat reasoner stream their internal monologue on a distinct channel that callers can render or hide deliberately. Cache hit/miss billing gets a third accepted shape (`prompt_cache_hit_tokens`, DeepSeek's historical V3 wire) plus an OpenAI-side rebalance: `prompt_tokens` is gross on every OpenAI-compat backend, so the parser now subtracts the cached portion before populating `Usage::inputTokens` — Kimi, OpenAI, and DeepSeek were silently being billed at ~110% of true cost when caching was in play.

**Deprecation lane.** `models.json` schema gains optional `deprecated_until` (ISO date) and `replaced_by` (canonical id) fields on model rows. `deepseek-chat` and `deepseek-reasoner` are flagged with `deprecated_until: 2026-07-24, replaced_by: deepseek-v4-flash | deepseek-v4-pro` per DeepSeek's announced retirement. `ModelResolver::resolve()` emits a one-shot `error_log` warning per `(model, process)` pair when a deprecated id resolves, so users on the legacy aliases get an actionable deadline instead of a surprise 404 at the end of July. `SUPERAGENT_SUPPRESS_DEPRECATION=1` silences the warning for CI / scripted contexts that pin to a deprecated id deliberately. The same mechanism will cover future provider retirements without per-vendor code.

**Rationale.** DeepSeek published V4 on 2026-04-24 with a hard retirement timeline for V3 / R1; integrating the new ids before the deprecation window closes lets downstream apps roll over on their own schedule rather than on DeepSeek's clock. The `reasoning_content` plumbing was due regardless — Qwen's `qwen-reasoning` and Kimi's thinking-tuned variants emit the same field, and surfacing it generically in the base parser means every existing OpenAI-compat subclass gains the capability without an override. The cache-billing fix is the costliest correctness win in this release: a Kimi or OpenAI conversation with a 90% cache hit rate was being billed at full price for the cached tokens *plus* an additive 10% surcharge, instead of just the 10% read price — a 10× error on the cached slice.

**Zero public method signatures broke.** New `DeepSeekProvider` is purely additive. `ChatCompletionsProvider::parseSSEStream()` still yields a single `AssistantMessage`; the only observable shape change is an extra leading `ContentBlock` of type `thinking` when the upstream actually emits reasoning text (no thinking text → no extra block, byte-identical to 0.9.5). `Usage::inputTokens` now excludes the cached portion on OpenAI-compat backends — this is a behaviour change but the only direction it moves cost numbers is *down* (toward correctness); `Usage::totalTokens()` keeps adding the fields back so total counting is unchanged. Anthropic's path was already wire-correct and is unaffected.

### Added

#### DeepSeek provider
- **`SuperAgent\Providers\DeepSeekProvider`** — OpenAI-wire `ChatCompletionsProvider` subclass, ~80 lines. Implements `SupportsThinking` (returns `thinking: {type: enabled}` — V4 controls the budget server-side based on tier). Two regions: `default` → `https://api.deepseek.com`, `beta` → `https://api.deepseek.com/beta` for FIM / prefix completions. Default model `deepseek-v4-flash` (matches the price/quality V3 users already paid for; V4 currently routes the retired `deepseek-chat` alias here). `customizeRequestBody()` accepts `$options['thinking'] = true | ['type' => 'enabled', ...]` as a top-level knob alongside the generic `$options['features']['thinking']` path.
- **`ProviderRegistry::register('deepseek', DeepSeekProvider::class)`** — registered with default config (`model: deepseek-v4-flash`, `region: default`, `max_tokens: 8192`, `max_retries: 3`), env discovery (`DEEPSEEK_API_KEY` + optional `DEEPSEEK_REGION`), health probe (`GET /v1/models`), capabilities map (`max_context: 1_048_576`, `thinking: true`, `regions: ['default', 'beta']`). `validateConfig()` requires `api_key` like the other API-key providers.
- **`AnthropicProvider` docblock** — documents the `base_url` override pattern for DeepSeek's Anthropic-compat endpoint at `https://api.deepseek.com/anthropic`. No code change in `AnthropicProvider` was needed; the existing `$config['base_url']` plumbing already supports it. Use the OpenAI-compat `DeepSeekProvider` when you want the OpenAI wire shape; configure `provider=anthropic, base_url=https://api.deepseek.com/anthropic, api_key=$DEEPSEEK_API_KEY, model=deepseek-v4-pro` when you want the Anthropic shape (e.g. to keep an Anthropic-prompted history wire-identical across providers).

#### Reasoning content channel
- **`ChatCompletionsProvider::parseSSEStream()`** now accumulates `delta.reasoning_content` on a separate buffer alongside `delta.content`. End-of-stream the accumulated reasoning is emitted as a single `ContentBlock::thinking($reasoningContent)` prepended to the assistant's content list (so renderers iterating in order see reasoning-then-answer, matching Anthropic's native `thinking + text` ordering). Streaming handlers' `onText` callback continues to fire only for the user-facing text channel — reasoning is out-of-band by design so callers can render or hide it deliberately. No-op when the upstream never emits the field, so every OpenAI-compat subclass that doesn't have a reasoning mode is byte-identical to 0.9.5.

#### Catalog deprecation metadata
- **`ModelCatalog::deprecation(string $id): ?array{deprecated_until: string, replaced_by: ?string, days_left: int}`** — reads optional `deprecated_until` (ISO `YYYY-MM-DD`) and `replaced_by` fields off the catalog entry. Returns `null` for current models. `days_left` is negative once the deprecation window has lapsed; callers use it to gate "you have N days" warnings.
- **`ModelResolver::resolve()`** — wraps the existing pure resolution in a one-shot deprecation warner. Each `(model, process)` pair emits `error_log("[SuperAgent] model 'X' is deprecated: retires YYYY-MM-DD (N days left) — switch to 'Y'.")` exactly once. `SUPERAGENT_SUPPRESS_DEPRECATION=1` (also accepts `true` / `yes` / `on`) silences. `ModelResolver::reset()` clears the warned-set for test isolation.

#### Catalog entries (resources/models.json)
- **`deepseek` provider block** — `env: DEEPSEEK_API_KEY`, `regions: ['default']`, with four model rows:
  - `deepseek-v4-pro` — `family: deepseek-v4`, `date: 20260424`, input `$0.55/M` / output `$2.20/M`, aliases `deepseek` / `deepseek-v4` / `v4-pro`, capabilities include `thinking: true`, `agentic: true`, `context_cache: auto`, `max_context: 1048576`, `active_params: 49B`, `total_params: 1.6T`
  - `deepseek-v4-flash` — `family: deepseek-v4`, `date: 20260424`, input `$0.14/M` / output `$0.55/M`, aliases `v4-flash` / `deepseek-flash`, `active_params: 13B`, `total_params: 284B`
  - `deepseek-chat` — `deprecated_until: 2026-07-24`, `replaced_by: deepseek-v4-flash`, description flags the retirement
  - `deepseek-reasoner` — `deprecated_until: 2026-07-24`, `replaced_by: deepseek-v4-pro`

### Fixed

- **OpenAI-compat cache billing was overcounting cached input by ~110%.** `ChatCompletionsProvider::parseSSEStream()` populated `Usage::inputTokens` from the gross `usage.prompt_tokens` field while also setting `Usage::cacheReadInputTokens` from `prompt_tokens_details.cached_tokens`; `CostCalculator::calculate()` then applied full input price to *all* prompt tokens *and* added 10% to the cached slice — billing the cached portion at 110% instead of 10%. The parser now subtracts the cached count from `prompt_tokens` before storing it as `inputTokens`, so the existing cost arithmetic produces the correct number. Affects every OpenAI-compat backend with cache reads (Kimi, OpenAI itself, DeepSeek, GLM where caching is supported); Anthropic's path is wire-correct and unaffected. `Usage::totalTokens()` still returns the same number (it sums all fields), so token counting elsewhere is unchanged.
- **`prompt_cache_hit_tokens` (DeepSeek's historical V3 cache wire) is now recognized.** Previously the parser only accepted `prompt_tokens_details.cached_tokens` (current OpenAI shape) and the legacy top-level `cached_tokens`; DeepSeek V3 / R1 emit the hit/miss split exclusively, and silently dropping the metric meant a 90%-cache-hit V3 chat conversation was billed at full price every turn. The parser now reads any of the three shapes; first non-zero wins.

### Migration path

Existing callers keep working. To use V4 directly:

```php
use SuperAgent\Agent;

// OpenAI-wire (default for the deepseek provider)
$agent = new Agent([
    'provider' => 'deepseek',
    'api_key'  => getenv('DEEPSEEK_API_KEY'),
    'model'    => 'deepseek-v4-pro',  // or 'deepseek-v4-flash'
]);
$agent->run('write a CLI tool that ...');

// Turn on V4's thinking channel — reasoning_content arrives as a
// separate ContentBlock(type=thinking) in the assistant turn.
$agent->run('hard reasoning prompt', options: ['thinking' => true]);

// Anthropic-wire over the same DeepSeek backend (no DeepSeekProvider needed):
$anthropicWire = new Agent([
    'provider' => 'anthropic',
    'api_key'  => getenv('DEEPSEEK_API_KEY'),
    'base_url' => 'https://api.deepseek.com/anthropic',
    'model'    => 'deepseek-v4-pro',
]);
```

Users on `deepseek-chat` / `deepseek-reasoner` see a one-shot warning per process recommending the V4 replacement. To silence it (e.g. in CI):

```bash
export SUPERAGENT_SUPPRESS_DEPRECATION=1
```

### Notes

- **Both wire families are first-class.** `DeepSeekProvider` (OpenAI shape) is the typed entry point; the Anthropic-compat path is a configuration of `AnthropicProvider`. Pick whichever matches the rest of your conversation history wire — neither is "preferred".
- **Reasoning channel applies broadly.** The `delta.reasoning_content` plumbing in the shared base parser benefits every existing OpenAI-compat subclass (Kimi-thinking, Qwen-reasoning over the OpenAI mode, GLM-thinking, OpenAI's o-series via Chat Completions) without those classes needing changes. Providers that have always emitted reasoning text on the regular `content` channel are unaffected.
- **V4 thinking budget is server-controlled.** DeepSeek does not expose a `budget_tokens` field on the wire (unlike Anthropic). The advisory budget passed to `thinkingRequestFragment()` is currently ignored; V4-Pro thinks more aggressively than V4-Flash by tier, not by request flag. If DeepSeek adds a budget knob later, the fragment shape is forward-compatible.
- **Beta endpoint.** Setting `region: 'beta'` swaps the base URL to `https://api.deepseek.com/beta` for FIM / prefix completion access. The chat path is unchanged; only the host differs. Treat it as opt-in for code-completion workloads, not the default chat region.
- **`SuperAgentApplication` `VERSION` constant** bumped `0.9.5 → 0.9.6`.

## [0.9.5] - 2026-04-25

### 💻 Summary

**Cross-provider handoff: hand a live conversation off mid-flight without losing the thread.** Six wire-format encoders (Anthropic / OpenAI Chat Completions / OpenAI Responses / Gemini / DashScope / Ollama) now live behind a single `Conversation\Transcoder`, and `Agent::switchProvider($name, $config, $policy)` swaps the active provider while preserving the message history transcoded into the new family's wire shape. `HandoffPolicy` carries three presets (`default` / `preserveAll` / `freshStart`) so the caller decides whether to keep tool history, drop signed thinking, or reset to a fresh slate. Provider-only artifacts that the new wire can't carry (Anthropic signed `thinking`, Kimi `prompt_cache_key`, Responses-API `reasoning` items, Gemini `cachedContent` refs) get parked under `AssistantMessage::$metadata['provider_artifacts'][$providerKey]` so a later swap back to the originating family can re-stitch them. Every cross-call funnels through the same Transcoder so a tool history that ran against Claude can survive a handoff to Kimi → Gemini → back to Claude without an id rewrite or content loss.

**Rationale.** Three latent bugs silently corrupted multi-turn agent loops once a `tool_use` block hit the wire as conversation history. `ChatCompletionsProvider::convertMessage()` early-returned on the first `tool_use`, dropping sibling text and parallel tool calls; the same method, `BedrockProvider::convertMessageToAnthropic()`, and `QwenNativeProvider::convertMessage()` all read `$block->id` / `$block->name` / `$block->input` — properties that don't exist on `ContentBlock` (the real names are `toolUseId` / `toolName` / `toolInput`), so every replayed tool call went out as `{id:null, name:null, arguments:"null"}`. None of those three converters handled `ToolResultMessage` either, so prior tool results never round-tripped back to the model. Centralizing all six wire shapes behind one `Transcoder` means there is exactly one canonical place to fix wire-format bugs, and one canonical place to add the seventh family the next time a vendor ships a novel shape.

**Zero public method signatures broke.** `Agent::switchProvider()` is additive; existing single-provider agents keep their old behavior. Provider classes still expose the same `formatMessages()` / `convertMessage()` hooks — they now delegate to the encoder rather than carrying the conversion inline. The 23 new tests pin every same-family round-trip and the cross-family handoff matrix (parallel tool calls, text+tool_use mix, tool result expansion, thinking-block stripping, atomic rollback on construction failure).

### Added

#### Cross-provider handoff
- **`Agent::switchProvider(string $providerName, array $config = [], ?HandoffPolicy $policy = null): static`** — swap the active provider mid-conversation without losing the message history. The new provider is constructed via `ProviderRegistry::create()` with `$config` overlaid on the SDK's host config; failure to construct (missing `api_key`, unknown region, etc.) throws **before** any state changes — the agent stays on the old provider with its history intact. Policy-driven mutations to the message list happen exactly once on switch; the wire encoders apply per-target translations on the next `chat()`/`run()`.
- **`Agent::lastHandoffTokenStatus(): ?array{tokens:int, window:int, fits:bool, model:string}`** — token-budget snapshot taken right after the last `switchProvider()` call. Different tokenizers count the same history differently (Anthropic and GPT-4 drift 20–30%) and the new model's context window may be smaller than the source's; reading `fits = false` lets a caller compress before the next request gets rejected.
- **`SuperAgent\Conversation\HandoffPolicy`** — value object describing what should happen to provider-scoped artifacts on switch. Three named factories cover the common cases:
  - `HandoffPolicy::default()` — keep tool history, drop signed thinking, append a handoff system marker, reset continuation ids
  - `HandoffPolicy::preserveAll()` — keep everything in the internal representation; the encoder still drops what its target wire shape can't carry, but a future swap back to the source provider can recover the artifacts
  - `HandoffPolicy::freshStart()` — collapse history to (latest user turn) so a different model can take a clean shot when the previous one went off the rails
- **`SuperAgent\Conversation\ProviderArtifacts`** — namespaced storage convention on `AssistantMessage::$metadata['provider_artifacts'][$providerKey]`. `captureAnthropicThinking($message)` moves visible thinking blocks into the metadata slot so a later swap back to Anthropic can re-emit them; `get` / `set` / `clearProvider` round-trip arbitrary provider-specific keys (`thinking`, `cache_breakpoints`, `prompt_cache_key`, `previous_response_id`, `cachedContent`, etc.) without colliding across providers.

#### Conversation transcoder
- **`SuperAgent\Conversation\Transcoder::encode(Message[] $messages, WireFamily $target): list<array>`** — single point of translation between the internal Anthropic-shaped `Message[]` representation and the six supported wire-format families. Encoders are stateless; the per-conversation state needed for cross-family correlation (e.g. Gemini's name+order matching) is rebuilt deterministically from the message history each call.
- **`SuperAgent\Conversation\WireFamily`** enum — `Anthropic`, `OpenAIChat`, `OpenAIResponses`, `Gemini`, `DashScope`, `Ollama`. Cases are deliberately ordered by implementation phase so a regression that wires the Transcoder up against an unsupported case fails loudly with a `LogicException` rather than producing a structurally wrong request.
- **Six dedicated encoders** under `SuperAgent\Conversation\Encoder\`:
  - `AnthropicEncoder` — family A (also used by `BedrockProvider` for `anthropic.*` invocations; AWS forwards the body verbatim)
  - `OpenAIChatEncoder` — family B (`OpenAIProvider`, `KimiProvider`, `GlmProvider`, `MiniMaxProvider`, `QwenProvider`, `OpenRouterProvider`, `LMStudioProvider`)
  - `OpenAIResponsesEncoder` — family C (typed `input[]` with `message`/`function_call`/`function_call_output`/`reasoning` items)
  - `GeminiEncoder` — family D (the only family without tool-call ids — correlates by `name`+order; encoder builds the `toolUseId → toolName` index from the `AssistantMessage` history each call)
  - `DashScopeEncoder` — family E (Qwen-native; `enable_thinking`/`thinking_budget` reasoning is one-way, so thinking blocks are dropped on outbound encode)
  - `OllamaEncoder` — family F (gains tool_calls + `role:tool` round-trip support, which `OllamaProvider::convertMessage()` was missing entirely before this release)

#### Provider delegation
- **`AnthropicProvider::formatMessages()`**, **`BedrockProvider::convertMessageToAnthropic()`**, **`ChatCompletionsProvider::formatMessages()` / `convertMessage()` / `buildRequestBody()`**, **`GeminiProvider::formatMessages()`**, **`OpenAIResponsesProvider::convertMessagesToInput()`**, **`QwenNativeProvider::formatMessages()`**, **`OllamaProvider::formatMessages()`** — every provider that owns a wire-format converter now delegates to the shared encoder via `Transcoder::encode()`. The 100+ lines of duplicated conversion logic across `BedrockProvider` and `AnthropicProvider` (which the WireFormatMatrixTest now proves were drifting) collapse to a single shared `AnthropicEncoder`.

### Fixed

- **`ChatCompletionsProvider::convertMessage()` no longer drops sibling content on the first `tool_use` block.** The previous implementation early-returned on the first `tool_use`, so an assistant turn that emitted `text + 2× parallel tool_use` (the canonical agent-loop shape) collapsed to a single `tool_calls[]` entry with the text and second tool call lost.
- **`ChatCompletionsProvider::convertMessage()` reads the correct ContentBlock properties.** Previous code accessed `$block->id` / `$block->name` / `$block->input` — properties that don't exist on `ContentBlock` (the real names are `toolUseId` / `toolName` / `toolInput`). Every replayed tool call in OpenAI / Kimi / GLM / MiniMax / Qwen / OpenRouter / LMStudio history went out as `{id: null, name: null, arguments: "null"}`. Tool-using conversations longer than one turn could not function.
- **`BedrockProvider::convertMessageToAnthropic()` no longer drifts from the canonical Anthropic encoder.** The hand-rolled copy had the same wrong-property bug, missed `ToolResultMessage` entirely (falling through to a branch that emitted a `Role` enum object as the wire role), and predated several `AssistantMessage::toArray()` fixes. It now delegates to the shared `AnthropicEncoder`, which is the same path `AnthropicProvider` uses.
- **`QwenNativeProvider::convertMessage()` handles `ToolResultMessage` and uses the correct ContentBlock properties.** Same wrong-property bug as the OpenAI Chat path; same missing `ToolResultMessage` branch. Tool results sent to Qwen via `qwen-native` (DashScope body) used to land as malformed user messages.
- **`ChatCompletionsProvider::convertMessage()` empty tool input encodes as `{}` not `[]`.** OpenAI's parser tolerates both, but some compatible backends (older GLM, niche local servers) reject the array form as a malformed tool-call payload.

### Migration path

Single-provider callers keep working unchanged. To start using mid-conversation handoff:

```php
use SuperAgent\Agent;
use SuperAgent\Conversation\HandoffPolicy;

$agent = new Agent(['provider' => 'anthropic', 'api_key' => $key, 'model' => 'claude-opus-4-7']);
$agent->run('analyse this codebase');

// Hand off to a cheaper / faster model for the next phase:
$agent->switchProvider('kimi', ['api_key' => $kimiKey, 'model' => 'kimi-k2-6'])
      ->run('write the unit tests');

// Check whether the history fits under the new model's context window:
$status = $agent->lastHandoffTokenStatus();
if ($status !== null && ! $status['fits']) {
    // trigger your existing IncrementalContext compression before the next call
}

// Want to keep Anthropic signed thinking around in case you swap back?
$agent->switchProvider('kimi', [...], HandoffPolicy::preserveAll());

// Conversation went off the rails — try again with a different model on a clean slate:
$agent->switchProvider('openai', [...], HandoffPolicy::freshStart());
```

The wire-format encoders are accessible without going through `Agent` — useful for offline transcoding (e.g. converting a saved Anthropic conversation to feed into a Gemini batch job):

```php
use SuperAgent\Conversation\Transcoder;
use SuperAgent\Conversation\WireFamily;

$wire = (new Transcoder())->encode($messages, WireFamily::Gemini);
```

### Notes

- **Lossy by design.** Cross-family encoding always strips artifacts that the target wire shape can't carry: `cache_control` markers, signed Anthropic `thinking` blocks, OpenAI Responses `reasoning` items (encrypted; only decryptable by the original conversation), Kimi `prompt_cache_key`, Gemini `cachedContent` references, `$`-prefix Kimi server-hosted builtin tool names. The `HandoffPolicy::preserveAll()` preset stashes them in `AssistantMessage::$metadata['provider_artifacts']` so a later round-trip back to the originating family can recover them.
- **Token-window math.** Different tokenizers disagree on the same history by 20–30%. `lastHandoffTokenStatus()` reuses the existing `Context\TokenEstimator` so the answer is consistent with `IncrementalContext` and the auto-compactor. The status is computed once after `switchProvider()` returns; callers that want a live count should call `TokenEstimator::estimateMessagesTokens()` directly between turns.
- **Atomic swap.** `switchProvider()` constructs the new provider before mutating any state, so a failed construction (missing `api_key`, unknown region, network probe rejection) leaves the agent on the old provider with its message list untouched. The `AgentSwitchProviderTest::test_failed_provider_construction_leaves_agent_untouched` test pins this contract.
- **Gemini correlation.** Gemini is the only family that does not expose tool-call ids on the wire; `functionResponse` correlates to `functionCall` by `name` and the ordering of parts within a request. The internal Message representation always carries an id (Gemini's stream parser synthesises `gemini_<hex>_<n>` ids when it sees a `functionCall`); the encoder rebuilds the `toolUseId → toolName` index from the assistant history each call, so Gemini-originated conversations round-trip through other providers and back without an external mapping table.
- **Bedrock cleanup.** `BedrockProvider::convertMessageToAnthropic()` shrank from 35 lines of hand-rolled Anthropic conversion to 4 lines of delegation. The `WireFormatMatrixTest` proves Bedrock and Anthropic produce identical wire output for the same fixture — they always should have, but the hand-rolled copies had silently drifted.
- **`SuperAgentApplication` `VERSION` constant** bumped `0.9.2 → 0.9.5`.

## [0.9.2] - 2026-04-23

### 💻 Summary

**Host-config adapter pattern: decouple consumers from provider-type switches.** `ProviderRegistry` gains `createForHost()` — a factory accepting a normalized host-shape array (`api_key` / `base_url` / `model` / `max_tokens` / `region` / `credentials` / `extra`) and dispatching to the right concrete provider constructor via per-key adapters. Default adapter handles every ChatCompletions-style provider (Anthropic / OpenAI / OpenAI-Responses / OpenRouter / Ollama / LMStudio / Gemini / Kimi / Qwen / Qwen-native / GLM / MiniMax) by passing common fields through; Bedrock ships a built-in adapter that splits `credentials.aws_*` into AWS SDK's `access_key` / `secret_key` / `region` shape. New registry keys added in future SDK upgrades register their own adapters (or ride the default one), so host-side factory code no longer grows a `match` arm per type.

**Rationale.** Host integrations (SuperAICore, SuperTeam, SuperPilot) were duplicating a `match ($providerType) { … }` for every provider class — Bedrock's AWS credentials, OpenAI's `organization`, OpenAIResponses' `reasoning`/`verbosity`, LMStudio's default port. Every SDK release that added a provider (`openai-responses` + `lmstudio` landed in 0.9.1) forced hosts to patch their switch. `createForHost()` moves that dispatch into the SDK, where the provider class itself owns its constructor-shape adapter. Hosts now bundle AiProvider row fields into one call and never revisit it when upgrading.

**Zero public method signatures broke.** `createForHost()` is additive; existing `create()` callers are unaffected. `registerHostConfigAdapter()` lets hosts override a built-in adapter if they need to customize it.

### Added

#### Provider registry
- **`ProviderRegistry::createForHost(string $sdkKey, array $hostConfig): LLMProvider`** — normalized-shape factory. `hostConfig` accepts:
  - `api_key` (string|null) — primary credential
  - `base_url` (string|null) — override for BYO-proxy / Azure / self-hosted
  - `model` (string|null) — resolved model name; null → SDK default
  - `max_tokens` (int|null)
  - `region` (string|null) — for region-aware providers (kimi / glm / minimax / qwen / bedrock)
  - `credentials` (array) — opaque blob; adapter picks what it needs (bedrock reads `aws_access_key_id` / `aws_secret_access_key` / `aws_region`)
  - `extra` (array) — provider-specific passthrough (organization, reasoning, verbosity, store, etc.) — default adapter merges without overwriting top-level fields, so hosts can ship novel knobs without adapter changes
- **`ProviderRegistry::registerHostConfigAdapter(string $sdkKey, callable $adapter)`** — hosts or plugins override per-key adapters. `callable(array):array` transforms host-shape into provider-constructor shape.
- **Built-in `bedrock` adapter** — splits `credentials.aws_access_key_id` / `aws_secret_access_key` / `aws_region` into BedrockProvider's constructor fields. Everything else uses the default adapter.

### Migration path

Hosts currently doing `match ($type) { 'bedrock' => new BedrockProvider([...]), 'openai' => new OpenAIProvider([...]), … }` collapse to:

```php
$sdkKey = $typeRegistry->get($aiProvider->type)?->sdkProvider ?: $aiProvider->type;
return ProviderRegistry::createForHost($sdkKey, [
    'api_key'     => $aiProvider->decrypted_api_key,
    'base_url'    => $aiProvider->base_url,
    'model'       => $resolvedModel,
    'max_tokens'  => $extra['max_tokens'] ?? null,
    'region'      => $extra['region'] ?? null,
    'credentials' => $extra,
    'extra'       => $extra,
]);
```

After this migration, new SDK provider keys (whether openai-responses-style ChatCompletions clones or novel shapes) work without any host change — the provider's adapter is the extension point.

## [0.9.1] - 2026-04-23

### 💻 Summary

**Two post-0.9.0 work rounds landed as one release.** Round 1 reverse-ports several primitives that matured downstream back into the SDK so every consumer benefits: filesystem-auditing for sub-agents, a declarative MCP catalog with non-destructive sync, language-aware warning templates, a provider health command, `idempotency_key` passthrough on `AgentResult`, two more Moonshot server-hosted builtins, and a socket/TCP/file transport for the wire protocol. Round 2 is a dedicated OpenAI-surface upgrade: a brand-new `OpenAIResponsesProvider` hitting `/v1/responses`, classified OpenAI errors (6 subclasses), layered retry with jittered backoff + SSE idle timeout, declarative `env_http_headers`, ChatGPT-OAuth backend routing, Azure OpenAI auto-detection, W3C `traceparent` passthrough, and a built-in LM Studio provider. Nine candidates total, all green.

**Zero public method signatures broke.** `Agent::run` gained option-forwarding (pre-0.9.1 silently dropped per-call options — fixed). `AgentResult` gained one optional readonly property. Every new provider + every new exception class is additive.

### Added

#### Agent loop
- **`idempotency_key` passthrough** on `Agent::run()` options — captured to `AgentResult::$idempotencyKey` (truncated to 80 chars) so Laravel queue workers or any parallel caller can dedupe usage-log writes for the same logical turn. The SDK does not persist or dedupe on the key itself; hosts that write `ai_usage_logs` read it off the result.
- **Per-call `$options` now merge into the agent instance's options** — `Agent::run($prompt, ['foo' => 'bar'])` was a silent drop for the non-auto path. Options now merge via `array_merge`, matching what `withOptions()` did all along.

#### Providers
- **`OpenAIResponsesProvider` (registry key `openai-responses`)** — hits `/v1/responses` with the full Responses-API shape: `input` + `instructions` (first system message hoisted), `parallel_tool_calls`, `tools` with no outer `function` wrapper, `reasoning: {effort, summary}`, `text: {verbosity, format}`, `prompt_cache_key`, `service_tier`, `previous_response_id`, `store`, `include`, `client_metadata`. SSE parser handles `response.created` / `.output_text.delta` / `.output_item.done` / `.completed` / `.failed` / `.incomplete`. `lastResponseId()` accessor surfaces the server-assigned id so callers can pin multi-turn without resending context.
- **ChatGPT OAuth → `chatgpt.com/backend-api/codex` routing** on the Responses provider — when `auth_mode: 'oauth'` (or just `access_token` + no explicit mode) the base URL flips to the ChatGPT backend and the path drops the `/v1/` prefix. Plus + Pro + Business subscribers now hit their subscription quota instead of getting routed to `api.openai.com` where the stored ChatGPT token would fail.
- **Azure OpenAI auto-detection** — six base-URL markers (`openai.azure.`, `cognitiveservices.azure.`, `aoai.azure.`, `azure-api.`, `azurefd.`, `windows.net/openai`) flip the Responses provider into Azure mode: requests become `/openai/responses?api-version=...` (default `2025-04-01-preview`, overridable via `azure_api_version`), and the `api-key` header is added alongside `Authorization` so both of Azure's auth paths work.
- **`LMStudioProvider` (registry key `lmstudio`)** — local LM Studio server at `http://localhost:1234` by default. OpenAI-compat wire, synthesises a placeholder Authorization header so Guzzle stays happy, no code changes when LM Studio rotates models.
- **Experimental WS transport flag recognised but not implemented** — `experimental_ws_transport: true` on `OpenAIResponsesProvider` raises `FeatureNotSupportedException` with a pointer to the upstream beta. Scaffold lets config migrate forward without a caller change when WS goes GA.

#### Provider config ergonomics
- **`env_http_headers` declarative mapping** on every `ChatCompletionsProvider` — `['OpenAI-Project' => 'OPENAI_PROJECT']` sends the header only when the env var is set + non-empty. Complements hard-coded headers per vendor; lets new headers ship without code changes.
- **`http_headers` static injection** — plain `['x-app' => 'my-host-app']` map for values that don't depend on env.

#### Retry + transport
- **Layered retry config** — `request_max_retries` (default 3, inherits legacy `max_retries` when absent) for HTTP connect / 4xx-5xx, `stream_max_retries` (default 5) reserved for providers that can resume mid-stream (Responses API via `previous_response_id`), `stream_idle_timeout_ms` (default 300 000, floor 1 000, ceiling 3 600 000). Translates to cURL `CURLOPT_LOW_SPEED_LIMIT` + `CURLOPT_LOW_SPEED_TIME` so a silent server kills the connection instead of hanging the agent.
- **Jittered exponential backoff** — multiplicative 0.9–1.1× factor on `jitteredBackoff()`; spreads thundering-herd retries from N parallel workers. Floor 200 ms, ceiling 60 s. `Retry-After` header still honoured exactly (no jitter — server knows best).

#### Error taxonomy (backward-compat additive)
- **Six `ProviderException` subclasses** under `src/Exceptions/Provider/` — `ContextWindowExceededException`, `QuotaExceededException`, `UsageNotIncludedException`, `CyberPolicyException`, `ServerOverloadedException`, `InvalidPromptException`. All extend `ProviderException`, so existing `catch (ProviderException)` keeps catching everything.
- **`OpenAIErrorClassifier`** — pattern-matches `error.code` / `error.type` / `error.message` / HTTP status to the right subclass. Handles codex-flavoured error codes (`context_length_exceeded`, `insufficient_quota`, `server_overloaded`, `usage_not_included`, `cyber_policy`, `content_policy_violation`) plus HTTP status fallbacks (400 → `InvalidPromptException`, 529 → `ServerOverloadedException`). Unknown shapes stay as plain `ProviderException` with `retryable` flipped on for 429/5xx.

#### MCP (declarative catalog + non-destructive sync)
- **`SuperAgent\MCP\Catalog`** — loads a host-supplied JSON catalog of `{mcpServers: {name: {command, args?, env?, type?}}}` + optional `domains` labels. `names()` / `has()` / `get()` / `subset()` / `domain()` / `domainServers()` query surface.
- **`SuperAgent\MCP\Manifest`** — persists sha256 of every file the SDK wrote under host-owned paths. Default location `<project>/.superagent/mcp-manifest.json`.
- **`SuperAgent\MCP\ManifestWriter`** (abstract) + **`SuperAgent\MCP\McpJsonWriter`** — the "byte-equal hash → `unchanged`, disk differs from manifest → `user-edited` (leave alone), first write or our-last-hash matches → `written`" contract. Stale cleanup removes files we wrote that no longer appear in the source; a user-edited stale file is kept as `stale-kept`. Full dry-run path never touches disk.
- **`superagent mcp sync`** CLI — project root autodiscovery at `.mcp-servers/catalog.json` or `.mcp-catalog.json`; `--catalog <path>`, `--domain <name>`, `--servers a,b,c`, `--dry-run` flags. Falls through to raw argv so the shared parser's unknown-flag drop doesn't eat `--dry-run`.

#### Agent tools / multi-agent
- **`AgentOutputAuditor`** (`src/Tools/Builtin/AgentOutputAuditor.php`) — filesystem audit for sub-agent output dirs. Detects non-whitelisted extensions (configurable; `null` disables), consolidator-reserved filenames (`summary.md`, `mindmap.md`, `flowchart.md` + their `摘要.md` / `思维导图.md` / `流程图.md` variants + `.html`), and sibling-role sub-directories (18 default role names + a kebab-case regex). Never modifies disk — warnings land in `outputWarnings` on every `AgentTool` result.
- **`AgentOutputAuditor::guardBlock()`** — CJK-aware prompt preamble injected into the child's `task_prompt` when `output_subdir` is set on the `AgentTool` input. Prevents sibling-role scaffolding, consolidator-filename collisions, and ensures language uniformity. Idempotent via a marker sentinel.
- **`output_subdir`** added to `AgentTool::inputSchema()` — opt-in gate for both the guard block and the post-exit audit.
- **`KimiMoonshotWebFetchTool`** + **`KimiMoonshotCodeInterpreterTool`** — two more Moonshot server-hosted builtins wiring through the `$`-prefix convention. Code interpreter declares `network / cost / sensitive` attributes so `ToolSecurityValidator` catches it under `SUPERAGENT_OFFLINE=1` / read-only permission modes.
- **`productivityWarning` localisation** — CJK prompts now emit the warning in Chinese (`零工具调用` / `没有写入任何文件` / advisory phrasing) instead of English. Detection via the new `Support\LanguageDetector`.

#### CLI
- **`superagent health [--all] [--json] [--providers=a,b,c]`** (alias `doctor`) — wraps `ProviderRegistry::healthCheck()` across every configured provider. Default run filters to providers whose env var is set OR whose OAuth credential file exists under `~/.superagent/credentials/`. Table renders with ANSI badges; `--json` emits structured output for CI dashboards. Exit non-zero when any provider failed, so `|| exit 1` works in pipelines.

#### Observability
- **`SuperAgent\Support\TraceContext`** — W3C Trace-Context parser/generator. `fresh()` mints a random sampled context; `parse()` validates the canonical `00-<trace-id>-<span-id>-<flags>` shape; `asClientMetadata()` projects `traceparent` + optional `tracestate` into the OpenAI Responses API's `client_metadata` envelope.
- **`options['trace_context']`** (accepts a `TraceContext` instance) or **`options['traceparent']`** + **`options['tracestate']`** raw strings — either source folds into `client_metadata` on the Responses provider so OpenAI-side logs correlate with the host's distributed trace. Silent drop on invalid traceparent shape.

#### Wire protocol
- **`SuperAgent\Harness\Wire\WireTransport`** — DSN-to-resource resolver for `WireStreamOutput`. Handles `stdout`, `stderr`, `file:///path/to/log.ndjson`, `tcp://host:port`, `unix:///path/to/sock`, `listen://tcp/host:port`, and `listen://unix//path/to/sock`. Listen variants block on a single `stream_socket_accept()` so IDE plugins can attach before the agent starts streaming. Non-blocking peer socket means a dropped client doesn't hang the agent loop.
- **`AgentFactory::makeWireEmitterForDsn($dsn)`** — constructs a `StreamEventEmitter` wired to any DSN above, returning `[emitter, transport]` so the caller can `close()` the server handle after the run. Same NDJSON on the wire; only the sink changes.

#### Support
- **`SuperAgent\Support\LanguageDetector`** — binary CJK-vs-Latin gate on the U+4E00..U+9FFF ideograph block. `isCjk($text)` returns bool; `pick($text, ['zh' => ..., 'en' => ...])` picks the right template with fallback to `en`. Used by `AgentTool::buildProductivityInfo()` and `AgentOutputAuditor::guardBlock()`.

### Changed

- **`ChatCompletionsProvider::chat()` retry loop** now dispatches through `OpenAIErrorClassifier` instead of constructing `ProviderException` directly. Backward-compatible: every classified subclass extends `ProviderException`.
- **`ChatCompletionsProvider::getRetryDelay()`** now falls back to `jitteredBackoff()` instead of plain `pow(2, $attempt)` when no `Retry-After` header is present. Server-supplied `Retry-After` stays jitter-free.
- **`Agent::run($prompt, array $options)`** merges `$options` into the agent's stored options via `array_merge` before dispatch (previously a silent drop for the non-auto path).
- **`AgentResult`** gained an optional `idempotencyKey: ?string` readonly property. All existing `new AgentResult(...)` callers compile unchanged.
- **`AgentTool::execute()`** reads `$input['output_subdir']` (optional) — when non-null, it (a) injects the language-aware guard block into the child's prompt and (b) triggers post-exit filesystem audit via `AgentOutputAuditor`. Omit to get legacy behaviour.
- **`AgentTool::buildProductivityInfo()`** result gained `outputWarnings: list<string>` — empty when audit was skipped, otherwise the auditor's findings.
- **`SuperAgentApplication` `VERSION` constant** bumped `0.9.0 → 0.9.1`. Top-level help output updated to document `superagent health` + `doctor` aliases + `superagent mcp sync` options.

### Compat Red Lines (All Green)

- `ProviderException` + `ProviderException::fromHttpStatus()` shape unchanged. Six new subclasses extend it — no existing `catch (ProviderException)` site changes.
- `ChatCompletionsProvider` constructor keeps accepting every pre-0.9.1 key; `env_http_headers` / `http_headers` / `request_max_retries` / `stream_max_retries` / `stream_idle_timeout_ms` are all optional with sensible defaults (legacy `max_retries` still wins when set).
- `AgentResult` gained one optional readonly property; all pre-0.9.1 construction paths compile.
- `Agent::run` signature unchanged. The option-merge is observationally additive: prior calls that never passed per-call options see byte-exact behaviour.
- `AgentTool` inputSchema gained one optional field (`output_subdir`); the guard-block + audit are gated on it, so callers that don't opt in are byte-exact.
- `ProviderRegistry` gained two keys (`openai-responses`, `lmstudio`). Existing keys unchanged. `openai` still binds to Chat Completions (Responses is a separate key).
- No Wire Protocol v1 fields changed. `WireTransport` is a pure factory; `WireStreamOutput` constructor unchanged.
- `KimiServerBuiltinTool` abstract contract unchanged; two new concrete subclasses ride on the existing `$`-prefix path.

### Tests

New test files:
- `tests/Unit/Providers/EnvHttpHeadersTest.php` (7 scenarios) — env mapping + static headers + precedence + malformed entries
- `tests/Unit/Providers/RetryPolicyTest.php` (7 scenarios, 4017 assertions) — layered config + 1000-sample jitter envelope
- `tests/Unit/Providers/OpenAIResponsesProviderTest.php` (28 scenarios) — request body / tools / reasoning / prompt cache key / verbosity / SSE parser / OAuth routing / Azure detection / trace context / experimental WS flag
- `tests/Unit/Providers/LMStudioProviderTest.php` (5 scenarios)
- `tests/Unit/Support/TraceContextTest.php` (8 scenarios)
- `tests/Unit/Support/LanguageDetectorTest.php` (13 scenarios)
- `tests/Unit/Exceptions/Provider/OpenAIErrorClassifierTest.php` (16 scenarios) — each category + backward-compat base-class inheritance
- `tests/Unit/Tools/Builtin/AgentOutputAuditorTest.php` (15 scenarios) — real tempdir scan for every violation class + guard-block CJK / EN / idempotency
- `tests/Unit/MCP/CatalogTest.php` (9 scenarios)
- `tests/Unit/MCP/McpJsonWriterTest.php` (8 scenarios) — full sync lifecycle
- `tests/Unit/Harness/WireTransportTest.php` (10 scenarios, incl. live unix-socket round-trip with pcntl_fork)
- `tests/Unit/CLI/HealthCommandTest.php` (6 scenarios)

Touched existing files:
- `tests/Unit/AgentResultTest.php` (+2 scenarios for `idempotencyKey`)
- `tests/Unit/AgentTest.php` (+2 scenarios for option merge + 80-char truncation)
- `tests/Unit/AgentToolProductivityTest.php` (+5 scenarios for CJK warning + audit integration)
- `tests/Unit/Tools/Providers/KimiServerBuiltinToolTest.php` (+3 scenarios for `$web_fetch` + `$code_interpreter`)

### Migration notes

No database changes. No config changes required — every new knob is optional.

- **Want the Responses API?** `provider: 'openai-responses'` (or `wire_api: 'responses'` if you're declaring a custom provider). Defaults assume `model: 'gpt-5'` and `store: true` so `previous_response_id` works. Set `store: false` per-call for stateless turns.
- **ChatGPT subscription?** Pass `access_token` (from `superagent auth login`) on the `openai-responses` provider — base URL auto-switches to `chatgpt.com/backend-api/codex`.
- **Azure OpenAI?** Point `base_url` at your resource (`https://<name>.openai.azure.com/openai/deployments/<deployment>`). Detection + `api-version` query string are automatic. Override the version via `azure_api_version` if your deployment lags.
- **Classified errors?** No action needed — every existing `catch (ProviderException)` keeps catching. Add `catch (ContextWindowExceededException)` / etc. at the specific sites that want to compact + retry instead of bubbling.
- **Health dashboard?** `superagent health --json` — feed the exit code into CI, parse the JSON for drill-down.
- **MCP catalog sync?** Drop a catalog at `.mcp-servers/catalog.json`, run `superagent mcp sync --dry-run`, then run without `--dry-run` once the diff looks right. Re-sync is idempotent; user edits stay.

---

## [0.9.0] - 2026-04-22

### 💻 Summary

**Two-wave post-0.8.9 development block, driven by close reads of MoonshotAI's `kimi-cli` and Alibaba's `qwen-code`.** Sixteen Phase work packages across Kimi correctness, a live `/models` catalog, an OAuth foundation that generalizes across providers, YAML agent specs with inheritance, MCP subcommand polish, the v1 Wire Protocol (interface + base-class migration + stdio bridge MVP), Qwen endpoint correctness + OAuth (PKCE + per-account `resource_url`), DashScope cache-control adapter, cross-process OAuth-refresh locking, SSE-parser hardening that touches every OpenAI-compat provider, a `LoopDetector` safety net generalizing to every provider, and file-level shadow-git checkpoints.

**Zero public method signatures changed.** Everything is additive. Version number intentionally unassigned — maintainer's call.

### Added

#### Providers
- **`SupportsPromptCacheKey` capability interface** (`src/Providers/Capabilities/SupportsPromptCacheKey.php`) — distinct from Anthropic's block-level `SupportsContextCaching` because Kimi's prompt cache keys on a caller-supplied session id rather than per-block markers. KimiProvider implements it via `promptCacheKeyFragment($sessionId)` → `['prompt_cache_key' => $sessionId]`.
- **`PromptCacheKeyAdapter`** feature adapter (`src/Providers/Features/PromptCacheKeyAdapter.php`) — routes `$options['features']['prompt_cache_key']['session_id']` to providers implementing `SupportsPromptCacheKey`. Silent skip on non-supporting providers (caching is a perf optimization, not correctness). Registered in `FeatureDispatcher::registerDefaults()`.
- **`ModelCatalogRefresher`** (`src/Providers/ModelCatalogRefresher.php`) — pulls the live model list from each provider's `GET /models` endpoint and caches it at `~/.superagent/models-cache/<provider>.json`. Supported: OpenAI, OpenRouter, Kimi, GLM, MiniMax, Qwen, Anthropic. Per-provider path + auth-header mapping (Bearer for most, `x-api-key + anthropic-version` for Anthropic). Writes atomically (temp + rename, chmod 0644). Test DI seam (`$clientFactory`) keeps HTTP mockable.
- **`ModelCatalog::overlayRefresherCache()`** — auto-merges per-provider cache overlays above the user override, below runtime `register()`. Cache adds/updates capabilities and `context_length`; bundled pricing is preserved when `/models` omits it (which it usually does).
- **`superagent models refresh [<provider>]`** CLI subcommand — triggers `ModelCatalogRefresher::refresh()` for one provider or `refreshAll()` for every provider with env credentials.
- **Kimi Code region + OAuth**: KimiProvider now accepts `region: 'code'` → `https://api.kimi.com/coding/v1`, consulting `KimiCodeCredentials` for a bearer token before falling back to `api_key`. Companion `region: 'intl'` and `region: 'cn'` unchanged.
- **Moonshot `X-Msh-*` device headers** (`src/Auth/DeviceIdentity.php`) — every Kimi request now carries `X-Msh-Platform / Version / Device-Id / Device-Name / Device-Model / Os-Version`, matching kimi-cli. Stable per-install UUID at `~/.superagent/device.json`.
- **`KimiCodeCredentials`** (`src/Auth/KimiCodeCredentials.php`) — thin wrapper around `CredentialStore` for the Kimi Code OAuth flow. Handles load/save/refresh/currentAccessToken, with automatic token refresh 60s before expiry. Backed by Moonshot's public `auth.kimi.com` endpoints and `client_id` `17e5f671-d194-4dfb-9706-5516cb48c098`.
- **`superagent auth login kimi-code`** / `logout kimi-code` — full RFC 8628 device authorization grant against `auth.kimi.com`, delegates polling + browser launch to the existing `DeviceCodeFlow`, persists via `KimiCodeCredentials::save()`.
- **`$options['extra_body']` escape hatch** on every `ChatCompletionsProvider` — deep-merged at the top level of the outgoing request body after `customizeRequestBody` and `FeatureDispatcher`. Lets power users ship vendor-specific fields before we ship a capability adapter for them (e.g. `extra_body.prompt_cache_key` on Kimi, `extra_body.reasoning_effort` override on Kimi). Merge semantics match `FeatureAdapter::merge()`: scalars overwrite, assoc recurses, indexed arrays replace wholesale.
- **`KimiServerBuiltinTool`** abstract base + **`KimiMoonshotWebSearchTool`** (`$web_search`) — Moonshot server-hosted tools send `{"type": "builtin_function", "function": {"name": "$xxx"}}` without a client-side schema. KimiProvider's overridden `convertTools()` detects the `$`-prefix and emits the special shape; any name-starts-with-`$` Tool gets the same treatment automatically.
- **`KimiMediaUploadTool`** — uploads a video or image to Kimi's `/v1/files` with `purpose=video|image`, returns an `ms://<id>` URI callers reference from `video_url` / `image_url` content parts. Declares `network, cost, sensitive` for `ToolSecurityValidator`.

#### Agents
- **`YamlAgentDefinition`** + **`AgentSpecLoader`** (`src/Agent/`) — YAML agent specs matching kimi-cli's `.agents/*.yaml` shape. Supports `extend: <name>` inheritance across `.yaml` / `.yml` / `.md` formats; tool-list fields (`allowed_tools`, `disallowed_tools`, `exclude_tools`) accumulate across parent/child; depth-limited to catch cycles.
- **Markdown agent `extend:` support** — shared resolver with YAML; a markdown child with empty body auto-inherits parent's `system_prompt`.
- **`AgentManager::userAgentsDir()` + `projectAgentsDir()`** auto-loaders — `~/.superagent/agents/` and `<project>/.superagent/agents/` are scanned at construction time (under `autoLoadDisk: true`, skipped under `PHPUNIT_RUNNING`). Matches SkillManager's pattern.
- **Bundled sample agents** (`resources/agents/base-coder.yaml` + `reviewer.yaml`) — reference specs that exercise `extend:` and tool-list accumulation, plus a README pointing users at user/project dir conventions.

#### MCP
- **`superagent mcp auth <name>` / `reset-auth <name>` / `test <name>`** — complete the subcommand group. `auth` runs `McpOAuth::authenticate()` against a server declaring an `oauth` block in its mcp config; `reset-auth` clears the cached token; `test` probes stdio command availability (via `command -v`) or HTTP URL reachability (5s `get_headers`). `list` now tags oauth-gated servers as `[auth: ok]` / `[auth: needed]`.

#### Harness — Wire Protocol v1
- **`WireEvent`** interface + **`JsonStreamRenderer`** (`src/Harness/Wire/`) — one-line NDJSON per event, self-describing (`wire_version` + `type` at top level). Auto-injects those fields if an implementation forgets.
- **`StreamEvent` implements `WireEvent`** — Phase 8b migration: every concrete event class (`TurnCompleteEvent`, `ToolStartedEvent`, `ToolCompletedEvent`, `TextDeltaEvent`, `ThinkingDeltaEvent`, `AgentCompleteEvent`, `CompactionEvent`, `ErrorEvent`, `StatusEvent`) is wire-compliant for free. `toArray()` now carries `wire_version: 1`; the pre-migration `type` + `timestamp` fields stay at their existing positions (additive, byte-compatible with pre-existing consumers).
- **`PermissionRequestEvent`** — new wire event projecting pending tool-call approvals onto the stream so IDE bridges can render the prompt.
- **`ApprovalRuntime`** + **`WireProjectingPermissionCallback`** — decorator that wraps any `PermissionCallbackInterface` and emits `PermissionRequestEvent` before delegating to the inner callback. Non-invasive: callers that don't wrap see zero behaviour change.
- **`WireStreamOutput`** + **`--output json-stream`** CLI flag — stream wire events as NDJSON to stdout for IDE / CI consumers. `ChatCommand::runOneShot()` routes to a new `AgentFactory::makeJsonStreamEmitter()` when the flag is set; errors are emitted as `type: error` wire events instead of stderr text. Phase 8c MVP.
- **`docs/WIRE_PROTOCOL.md`** — complete v1 spec with event catalog, shape diagrams, consumer guarantees (`wire_version: 1` contract), and migration plan.

### Changed

- **`KimiProvider::thinkingRequestFragment()`** no longer swaps in a fake `kimi-k2-thinking-preview` model. Correct wire shape per kimi-cli: `reasoning_effort: low|medium|high` + `thinking: {type: "enabled"}` on the same model id. Budget buckets: `<2000 → low`, `2000..8000 → medium` (includes default 4000), `>8000 → high`.
- **`resources/models.json`** — removed the fake `kimi-k2-thinking-preview` entry; updated `kimi-k2-6` description to reflect the correct request shape. `capabilities.thinking: true` stays.
- **`FeatureDispatcher::registerDefaults()`** now registers `PromptCacheKeyAdapter` alongside thinking / agent_teams / code_interpreter.
- **`ChatCompletionsProvider::parseSSEStream()`** reads cached tokens from both `usage.prompt_tokens_details.cached_tokens` (current OpenAI shape) and `usage.cached_tokens` (legacy shape) — Kimi emits the former.
- **`AgentManager::loadFromDirectory()`** now picks up `.yaml` / `.yml` files in addition to `.php` and `.md`. Tracks every loaded dir on `$loadedDirs` so YAML `extend:` resolution can look up parents across directories.
- **`docs/NATIVE_PROVIDERS.md`** (three languages) — new §5.1 documenting `extra_body`; Kimi's "Thinking (request-level)" row replaces the stale "model switch" description.
- **`docs/FEATURES_MATRIX.md`** (three languages) — added `prompt_cache_key` row; Kimi moved into the native column for `thinking`.

### Why — context the code alone won't surface

- **The Kimi thinking fix is a correctness repair, not a feature.** Our 0.8.8 implementation sent `{"model": "kimi-k2-thinking-preview"}` — a model id Moonshot never published. Production calls would have 400'd with "unknown model". Caught via kimi-cli snapshot tests showing the real shape.
- **The Wire Protocol migration was cheaper than estimated** (3-5 days in the design doc; landed in ~15 minutes of PHP). Reason: `StreamEvent` was already close to `WireEvent`'s shape — implementing the interface on the base class propagates compliance to every subclass without touching any of them.
- **Kimi Code's third endpoint (`api.kimi.com/coding/v1`) was missing from our region map.** It's the managed-subscription endpoint kimi-cli uses exclusively — distinct from the metered `api.moonshot.{ai,cn}` endpoints that take an API key.
- **`extra_body` is OpenAI's Python SDK convention, not part of the wire.** What goes on the wire is just top-level fields. Our implementation deep-merges at top level, which produces the correct JSON without users having to know the SDK quirk.

### Compat Red Lines (All Green)

- No public method signature changed. `AgentManager::__construct()` gained an optional `$autoLoadDisk = true` parameter — callers that passed zero args keep working.
- `StreamEvent::toArray()` gains one key (`wire_version`); pre-existing consumers that pick specific keys are unaffected.
- `KimiProvider` still accepts region `intl` / `cn` identically; `code` is purely additive.
- `resources/models.json` v1 catalogs continue to parse. The fake `kimi-k2-thinking-preview` entry was never referenced outside `KimiProvider::thinkingRequestFragment()`, which no longer returns it.
- Every existing `FeatureDispatcher` adapter continues to register; `PromptCacheKeyAdapter` is purely additive.

### Tests

All new code ships with unit tests. Touched test directories: `tests/Unit/Agent/`, `tests/Unit/Auth/`, `tests/Unit/CLI/`, `tests/Unit/Harness/`, `tests/Unit/Providers/`, `tests/Unit/Tools/Providers/`. The full aggregate (new tests + Compat lockdown) runs in <0.5s.

Coverage of note:
- `tests/Unit/Providers/Features/ThinkingAdapterTest::test_kimi_thinking_budget_buckets_into_effort_tiers` pins the budget→effort mapping.
- `tests/Unit/Providers/ExtraBodyMergingTest` locks merge semantics, including extra_body winning over FeatureDispatcher adapters.
- `tests/Unit/Providers/ModelCatalogRefresherTest` covers normalize, cache roundtrip, overlay conflict resolution (no cross-provider leaks), bundled pricing preservation, live HTTP path (mock), and CLI-level integration via `tests/Unit/CLI/ModelsCommandRefreshTest`.
- `tests/Unit/Auth/KimiCodeCredentialsTest` pins the OAuth credential shape including refresh flow.
- `tests/Unit/CLI/AuthCommandKimiCodeTest` pins the login / logout path with a stub DeviceCodeFlow so we exercise the glue without network.
- `tests/Unit/Agent/YamlAgentDefinitionTest` + `MarkdownExtendTest` + `UserAgentsDirLoadTest` pin agent-spec loading across YAML / Markdown / user-dir auto-load.
- `tests/Unit/CLI/McpCommandTest` gained 7 scenarios for `auth` / `reset-auth` / `test` subcommands and auth-status tagging.
- `tests/Unit/Tools/Providers/KimiServerBuiltinToolTest` + `KimiMediaUploadToolTest` cover the `$`-prefix wire shape and the video/image upload path.
- `tests/Unit/Harness/` now has `WireEventTest`, `StreamEventWireCompatTest` (proof Phase 8b migration works for every concrete subclass), `ApprovalRuntimeTest`, `WireProjectingPermissionCallbackTest`, `WireStreamOutputTest`.

### What's still on the roadmap (explicitly deferred)

- Full integration tests hitting real vendor endpoints (gated behind `SUPERAGENT_INTEGRATION=1`).
- Phase 8c ACP over socket/HTTP — stdio MVP shipped; socket transport lives on the same renderer.
- Extraction of `src/Providers/` + `src/Messages/` into a standalone composer sub-package (kimi-cli's "kosong" split). Multi-day refactor, parked to 1.x.
- More Moonshot server-hosted builtins — only `$web_search` is confirmed from kimi-cli's snapshot tests. `$web_fetch` / `$code_interpreter` likely exist but need vendor confirmation.

---

## Second wave — qwen-code-inspired roadmap

**Eight more Phase work packages, this time driven by a close read of Alibaba's qwen-code CLI.** Fixes a Qwen-specific correctness bug the same shape as the Kimi one, adds PKCE OAuth for Qwen Code, hardens the SSE parser every OpenAI-compat provider shares, ports a loop detector that generalizes to every provider, and lands shadow-git checkpoints that file-snapshot alongside the existing JSON state.

See `design/QWEN_CODE_INSPIRED_ROADMAP.md` for the Phase-by-Phase analysis.

### Added

#### Qwen natives
- **New `QwenProvider extends ChatCompletionsProvider`** — OpenAI-compatible default path against `<region>/compatible-mode/v1/chat/completions`. This is what Alibaba's own qwen-code uses **exclusively** (`packages/core/src/core/openaiContentGenerator/constants.ts:5`). The old DashScope-native `text-generation/generation` body shape stays reachable as `QwenNativeProvider` via `ProviderRegistry::create('qwen-native', $config)` — legacy opt-in for callers that depended on `parameters.thinking_budget` or `parameters.enable_code_interpreter`.
- **Qwen thinking on the OpenAI-compat path** — emits `enable_thinking: true` at the body root. The `thinking_budget` field does NOT exist on this endpoint (grep through qwen-code confirms zero hits); callers that pass a budget get a debug warning on `SUPERAGENT_DEBUG=1` and an ignored value. Budget control requires `qwen-native`.
- **DashScope prompt-cache adapter** — new `DashScopeCacheControlAdapter` (FEATURE_NAME: `dashscope_cache_control`). Pins Anthropic-style `cache_control: {type: 'ephemeral'}` markers on the system message + last tool + latest streaming message, plus `X-DashScope-CacheControl: enable` header on every Qwen request (header unconditional, markers opt-in). Mirrors `provider/dashscope.ts:40-54` in qwen-code.
- **Qwen Code region + OAuth**: `region: 'code'` in QwenProvider routes through RFC 8628 device flow with **PKCE S256** against `chat.qwen.ai`, client_id `f0304373b74a44d2b584a3fb70ca9e56`. Alibaba's token response carries a `resource_url` field (per-account API base URL) — `QwenProvider::regionToBaseUrl('code')` reads it at construction and rewrites the Guzzle base URI accordingly.
- **`superagent auth login qwen-code`** / `logout qwen-code` — companion CLI to the Kimi Code flow. Generates a fresh PKCE verifier + challenge pair per login; surfaces the account-specific resource_url as a post-login hint.
- **`X-DashScope-UserAgent: SuperAgent/<composer-version>`** header + `metadata: {sessionId, promptId, channel: "superagent"}` body envelope on every Qwen request — Alibaba uses these for per-client attribution and per-install dashboards.
- **Vision auto-flag** — Qwen VL-class models (`qwen-vl*`, `qwen3-vl*`, `qwen3.5-plus*`, `qwen3-omni*`) automatically get `vl_high_resolution_images: true` injected into the request body. Without it, large images get downsampled server-side, hurting OCR.

#### Auth generics
- **`CredentialStore::withLock()`** — cross-process `flock()` wrapper on a `.lock` sidecar per provider. Stale-detection via recorded pid + 30s freshness window + `posix_kill($pid, 0)` liveness probe; stale locks get stolen exactly once before timeout. Wraps the OAuth refresh path for Kimi Code, Qwen Code, and Anthropic — parallel SuperAgent sessions refreshing the same credential no longer race-write each other's state. Port of qwen-code's `SharedTokenManager` pattern.
- **`QwenCodeCredentials`** (`src/Auth/QwenCodeCredentials.php`) — mirror of `KimiCodeCredentials` plus the `resource_url` bookkeeping. Refresh path wraps itself in `withLock()` with a double-check inside the lock to skip redundant HTTP when another process already refreshed.
- **`DeviceCodeFlow` PKCE support** — new optional constructor params `pkceCodeVerifier / pkceCodeChallenge / pkceChallengeMethod`. When set, the device-authorization request carries `code_challenge` + method; the token poll carries `code_verifier`. Kimi Code / GitHub / Codex paths default to null (unchanged). `DeviceCodeFlow::generatePkcePair()` returns an S256 pair that matches qwen-code's implementation byte-for-byte.
- **`TokenResponse::$extra`** — optional array for vendor-specific token-response fields that aren't part of RFC 8628. `pollForToken()` strips the standard keys and routes the rest into `extra`. Used by Qwen for `resource_url`; future providers can extend similarly.

#### Providers
- **SSE parser hardening** (`ChatCompletionsProvider::parseSSEStream`) — two real bugs fixed:
  1. **Tool-call assembly by `index`** — a single tool call split across N streaming chunks used to produce N fragmented ContentBlocks (most with empty id / name / partial JSON). Now we accumulate per-index and emit exactly one block per assembled tool, firing `emitToolUse` once per tool rather than once per chunk.
  2. **`finish_reason: "error_finish"`** — DashScope compat-mode's mid-stream throttle signal was silently swallowed (the error text in `delta.content` got appended to the response body). Now raises `StreamContentError extends ProviderException` with `retryable: true` + `statusCode: 429`, hooking into the existing retry loop.
  Plus: empty-content chunks no longer inflate the message, `onText` gets both the delta and the accumulated-so-far string (matches the documented contract), and truncated tool-call JSON gets a one-shot repair attempt (`str_repeat('}')` for unclosed objects) before falling back to an empty arg dict.

#### Guardrails
- **`LoopDetector`** (`src/Guardrails/LoopDetector.php`) — five detectors that generalize to every provider:
  - `TOOL_LOOP` — same tool + same args 5× in a row (args normalized via recursive ksort)
  - `STAGNATION` — same tool name 8× in a row regardless of args (parameter-thrashing variant)
  - `FILE_READ_LOOP` — ≥8 of last 15 tool calls are read-like (`read_*` / `list_*` prefixes + `read_file` / `Read` / `Grep` / `Glob` canonical names), gated by cold-start exemption (opening exploration is legitimate until the first non-read tool fires)
  - `CONTENT_LOOP` — same 50-char rolling-window slice appears 10× in streamed assistant content
  - `THOUGHT_LOOP` — same thinking-channel text appears 3× (threshold lower because thinking loops are rarer)
  Thresholds all overridable via constructor config. `LoopViolation` is sticky after first trigger until `reset()` — reads from `lastViolation()` stay stable.
- **`LoopDetectedEvent`** — new wire event (inherits `StreamEvent` → wire-compliant automatically via Phase 8b), carries `loop_type` enum value + message + per-detector metadata.
- **`LoopDetectionHarness::wrap()`** — decorator that takes an existing `StreamingHandler` and observes every text / thinking / tool-use chunk through a `LoopDetector`, firing an `onViolation` closure the first time a detector trips. Every other event (tool_result / turn / final / raw) passes through untouched — the decoration is transparent to the outer UI.
- **`AgentFactory::maybeWrapWithLoopDetection($inner, $options, $wireEmitter)`** — factory helper that gates loop detection on `$options['loop_detection']`. Option can be `true` (defaults), `false` (explicit off), or an array of threshold overrides. Violations fan out as `loop_detected` wire events on the provided emitter.

#### Checkpoints
- **`GitShadowStore`** (`src/Checkpoint/GitShadowStore.php`) — file-level snapshots via a **separate** bare git repo at `~/.superagent/history/<project-hash>/shadow.git`. Never touches the user's own `.git`. Operations: `init` (idempotent), `snapshot($label)` (`git add -A && commit --allow-empty`), `restore($hash)` (tracked files revert; untracked files LEFT in place for safety), `list()` (newest first), `has($hash)` (cheap existence probe). Project's own `.gitignore` is respected because the worktree IS the project dir. Shells out to `git` via `proc_open` with explicit arg arrays — no shell-metacharacter escape needed.
- **`CheckpointManager` shadow integration** — new optional `GitShadowStore` constructor parameter + `setShadowStore()` runtime hook. When attached, every `createCheckpoint()` also triggers a shadow snapshot whose commit hash lands in `Checkpoint::$metadata['shadow_commit']` (no schema break — piggybacks on the existing metadata field). New `restoreFiles(Checkpoint)` method plays the snapshot back. Shadow failures are logged and swallowed — JSON checkpoints stay saved even when git chokes.

### Changed

- **`QwenProvider`** — renamed the previous class to `QwenNativeProvider` (marked `@deprecated`, reachable via `qwen-native` registry key). The `qwen` key now binds to the new OpenAI-compat provider. `ProviderRegistry::createFromEnv('qwen')` / `createFromEnv('qwen-native')` both read the same `QWEN_API_KEY` / `DASHSCOPE_API_KEY` env.
- **`QwenLongFileTool`** now resolves the `/v1/files` upload endpoint against the provider's HOST directly (strips `/compatible-mode/v1` when present). Works under both `qwen` (chat-completions base) and `qwen-native` (bare host) without per-provider logic.
- **`ChatCompletionsProvider::parseSSEStream`** rewritten — see SSE hardening bullet above. Public signature unchanged; internals now robust against the real-world chunk shapes qwen-code battle-tested.
- **`AgentFactory::resolveStoredAuth`** — Anthropic refresh path now runs under `CredentialStore::withLock()`. Double-check inside the lock skips the HTTP call when another process already refreshed.
- **`resources/models.json`** — `qwen3.6-max-preview` description rewritten to reflect the OpenAI-compat shape; `code_interpreter` capability removed from the default row (only `qwen-native` exposes it).
- **`docs/FEATURES_MATRIX.md`** (three languages) — `code_interpreter` row moved to `qwen-native`; `dashscope_cache_control` added.
- **`docs/NATIVE_PROVIDERS.md`** §3.2 (three languages) — rewritten for the compat-mode default + `qwen-native` escape hatch.

### Why — context the code alone won't surface

- **Our `QwenProvider` was targeting an endpoint Alibaba's own CLI never uses.** Production calls would either silently lose fields or fail outright. Same shape of bug as the Kimi thinking issue we fixed in the first wave.
- **PKCE is not optional for Qwen Code.** Alibaba's device-authorization endpoint returns a confusing error when `code_challenge` is absent — specifically, the user approves in the browser but the token poll keeps returning `authorization_pending` forever.
- **`resource_url` is genuinely per-account.** Different Qwen Code subscriptions route through different DashScope hosts (`portal.qwen.ai/v1`, `dashscope-coding.aliyuncs.com/v1`, etc). Hard-coding a single base URL would hit 404 for a non-trivial fraction of users.
- **The SSE tool-call bug was live in production but hidden by mocks.** Every existing provider test fed pre-assembled tool_calls in one chunk, so the fragmented-assembly bug never surfaced locally. It only fires when a real streaming provider splits a call across chunks — which all of them do.
- **LoopDetector's cold-start exemption is load-bearing.** Opening exploration (list_directory + several parallel read_file calls) looks exactly like a FILE_READ_LOOP on paper — the cold-start gate is what keeps legitimate first-turn discovery from being flagged.

### Compat Red Lines (All Green)

- `qwen` provider registry key still resolves; legacy native shape reachable as `qwen-native`.
- Every pre-wave test still passes (verified end-to-end — 671 tests, 1776 assertions).
- `CheckpointManager` default behaviour byte-exact with null shadowStore.
- `LoopDetector` is purely additive — callers that don't invoke `LoopDetectionHarness::wrap()` or `AgentFactory::maybeWrapWithLoopDetection()` see zero behaviour change.
- `DeviceCodeFlow` pre-existing `requestDeviceCode` / `pollForToken` signatures unchanged; PKCE params are all optional with `null` defaults.
- `TokenResponse::$extra` is optional-null.

### Tests (second wave)

Coverage of note:
- `tests/Unit/Providers/QwenProviderTest` + `QwenNativeProviderTest` split — chat-completions shape vs native shape locked in separately.
- `tests/Unit/Providers/Features/DashScopeCacheControlAdapterTest` — nine scenarios covering marker placement rules, streaming-only last-message gate, caller-supplied markers preserved.
- `tests/Unit/Auth/CredentialStoreLockTest` — happy path, exception-in-critical releases lock, timeout → RuntimeException, stale-lock steal, per-provider lock isolation, path-traversal sanitization.
- `tests/Unit/Auth/QwenCodeCredentialsTest` + `DeviceCodeFlowPkceTest` — load/save/expire/refresh roundtrip, PKCE S256 determinism + uniqueness, `resource_url` scheme normalization.
- `tests/Unit/CLI/AuthCommandQwenCodeTest` — login success path with `resource_url`, login without resource_url, login failure returns 1, logout deletes credentials.
- `tests/Unit/Providers/ChatCompletionsSseParserTest` — 9 scenarios covering fragmented tool-call assembly, two-tool indices, id/name preservation across empty chunks, empty content skip, `error_finish` raise + partialContent preserved, truncated JSON repair, unrepairable fallback, once-per-tool handler fire.
- `tests/Unit/Guardrails/LoopDetectorTest` — 15 scenarios each with a positive trigger + negative control, cold-start exemption + lift, sticky-violation semantics, threshold override.
- `tests/Unit/Harness/LoopDetectionHarnessTest` + `tests/Unit/CLI/LoopDetectionFactoryTest` — 11 scenarios covering decorator transparency, once-per-prompt callback, wire event emission, factory opt-in shape.
- `tests/Unit/Checkpoint/GitShadowStoreTest` — 12 scenarios including init idempotency, snapshot+restore roundtrip, untracked-file preservation after restore, `.gitignore` respected, bogus-hash rejection, multi-project isolation.
- `tests/Unit/Checkpoint/CheckpointManagerShadowIntegrationTest` — 5 scenarios for JSON-only fallback, shadow_commit in metadata, restoreFiles reverts, missing-shadow-commit / missing-shadow-store returns false.

## [0.8.9] - 2026-04-22

### 💻 Summary

**AgentTool productivity instrumentation — every sub-agent result now carries hard evidence of what the child actually did.** Fixes a recurring `/team` regression where orchestrators (notably MiniMax-backed ones) accepted `success: true` at face value and moved on, even though the child had produced only prose — no tool calls, no files, no consolidation. The runtime now observes each child's `tool_use` stream directly and returns `filesWritten`, `toolCallsByName`, `totalToolUseCount`, `productivityWarning`, plus a sharpened `status` field on every `AgentTool` result.

Scope is deliberately small: one file changed in `src/` (`Tools/Builtin/AgentTool.php`), one new test file, zero public signature changes, zero new provider contracts. Everything pre-0.8.9 keeps its exact shape — the new fields are additive.

### Added

#### `src/Tools/Builtin/AgentTool.php` — productivity accumulators

- **`recordToolUse(string $agentId, string $toolName, array $toolInput)`** — private hook called from `applyProgressEvents()` on every streamed `tool_use` event (both the canonical `assistant`-message path and the legacy `__PROGRESS__` `tool_use` event path). Increments per-name tool counters and, for the write-class tools (`Write`, `Edit`, `MultiEdit`, `NotebookEdit`, `Create`), captures the `file_path` / `path` input so the orchestrator sees concrete paths, not just counts. Malformed tool_use blocks with no path are counted toward `toolCallsByName` but don't pollute `filesWritten`.
- **`buildProductivityInfo(string $agentId, int $childReportedTurns): array`** — single source of truth for the result block appended by both the process-pool branch (`waitForProcessCompletion()`) and the fiber branch (`waitForFiberCompletion()`). Returns the final `status`, deduped `filesWritten` list, `toolCallsByName` map, `totalToolUseCount` (prefers observed tool-use count over child-reported turn count — `turns` counts assistant turns, not tool calls), and `productivityWarning` string.
- **New accumulator fields on `$activeTasks[$agentId]`** — `tool_counts` (name→count) and `files_written` (list of absolute paths), populated during the stream and reset per dispatch.

#### New result fields on every `AgentTool` success payload

- `filesWritten: list<string>` — absolute paths the child wrote via `Write` / `Edit` / `MultiEdit` / `NotebookEdit` / `Create`. Deduped. Empty list when the child produced results via text only (legitimate for advisory consults).
- `toolCallsByName: array<string,int>` — e.g. `['Read' => 2, 'Bash' => 5, 'Write' => 1]`. Gives the orchestrator a precise picture of how the child spent its budget without having to scrape the child's narrative.
- `productivityWarning: ?string` — `null` on clean runs; an informational string when the child called tools but wrote no files; a stronger "zero tool calls" string when the child produced only prose.
- `totalToolUseCount` — now reflects **observed** tool calls when any were seen, falling back to child-reported turns only when nothing was observed. Pre-0.8.9 this field counted turns unconditionally.

#### Three productivity statuses

- `completed` — normal success. The child ran tools; files may or may not have been written (see `filesWritten`).
- `completed_empty` — **zero tool calls observed**. The model described what it would do instead of doing it. Orchestrators should always treat this as a dispatch failure: re-dispatch with a more explicit instruction, or pick a stronger model.
- `async_launched` — unchanged from 0.8.8. Only emitted when the caller passed `run_in_background: true`.

A fourth status — `completed_no_writes` — was briefly present during 0.8.9 development (flagging "called tools but wrote no files" as a failure). It has been deliberately removed: MiniMax-backed orchestrators over-read it as terminal failure and fell back to self-impersonation mid-run, producing a single rushed report and skipping consolidation. The no-writes case is now surfaced as an **advisory** `productivityWarning` while the status stays `completed` — callers decide whether files are required based on their own contract.

#### Expanded tool description + `run_in_background` doc

- `AgentTool::description()` now spells out the parallelism contract explicitly: "to run multiple agents concurrently, emit all agent calls as separate `tool_use` blocks in a single assistant message — the runtime fans them out in parallel and blocks until every child finishes." Also documents each of the three status values so orchestrators don't have to guess.
- The `run_in_background` schema description flips from one line to a full "fire-and-forget" clarification — background mode is wrong for any workflow that needs to consolidate child outputs; it returns `async_launched` immediately with no result to read. The right way to run agents in parallel is to emit multiple foreground calls in the same assistant message.

#### Tests (`tests/Unit/AgentToolProductivityTest.php`)

Five locked-down scenarios against the private `recordToolUse()` / `buildProductivityInfo()` surface (reflection — the public API stays the returned array):

- `testCompletedWithWrites` — Read + 2 Writes → `completed`, no warning, two paths in `filesWritten`, count map, observed-count beats child-reported turns.
- `testToolsRanButNoWritesStaysCompleted` — Bash + Read with no Writes → `completed` + **advisory** warning containing "wrote no files" and "advisory". Pins the RUN 72 regression fix.
- `testCompletedEmpty` — zero tool calls → `completed_empty` + "zero tool calls" warning; `totalToolUseCount` falls back to the child-reported turn count so downstream book-keeping still has a number.
- `testDuplicatePathsDeduped` — two Edits + one Write on the same path → single entry in `filesWritten`; per-name counts preserved.
- `testWriteToolWithoutPathDoesNotPollute` — malformed Write with no `file_path` → tool call counted but `filesWritten` stays empty; status is `completed` with the advisory warning.

### Changed

- `AgentTool::waitForProcessCompletion()` / `waitForFiberCompletion()` now call `buildProductivityInfo()` once at the tail and spread its result into the returned `ToolResult`. The old `'status' => 'completed'` literal is replaced by the computed status so `completed_empty` propagates to callers.
- `applyProgressEvents()` casts tool names and inputs to their declared types before both forwarding to `ProgressTracker::addToolActivity()` and calling `recordToolUse()`. No behaviour change for well-formed streams; defends against stray integer / null values on malformed ones.

### Why (context the code won't tell you)

Dispatching N sub-agents and trusting `success: true` from each has been reliable for Claude-Code-class brains but flaky for brains optimised on skill-adherence metrics rather than tool-use reliability — the model declares the plan done without actually firing tools. Logs from `/team` RUN 61 and RUN 72 both showed the same failure shape: the SuperAgent orchestrator accepted `success: true`, the child's final text was a prose plan, `filesWritten` (had it existed) would have been empty. The fix is observational, not heuristic: we count the tool_use events we actually saw and let the orchestrator decide what "productive" means for its task.

### Compat Red Lines (All Green)

- Zero public method signatures changed.
- `AgentTool` success payloads gain four fields (`filesWritten`, `toolCallsByName`, `productivityWarning`, and a sharper `totalToolUseCount`) — additive; callers that destructure known keys are unaffected.
- `status: 'completed'` still emits in the exact same conditions as pre-0.8.9 except the "zero tool calls" edge case, which now routes to `completed_empty`. No pre-0.8.9 test asserted `status === 'completed'` for a zero-tool-call run (the shape didn't exist in practice).
- Every other provider / router / security / MCP / Skills code path is byte-exact with 0.8.8.

**Test suite: 2476 tests / 6891 assertions / 0 failures** (up from 2471 / 6879 at 0.8.8 — 5 new `AgentToolProductivityTest` scenarios).

## [0.8.8] - 2026-04-21

### 💻 Summary

**Native providers for Kimi / Qwen / GLM / MiniMax, region-aware credentials, and a capability-driven feature pipeline.** The agent loop, MCP stack and Skills system now compose the same way across ten registered providers.

Highlights:

1. **Four new native providers** — `KimiProvider` (Moonshot), `QwenProvider` (DashScope), `GlmProvider` (Z.AI / BigModel), `MiniMaxProvider`. Each owns its region map, default model, and extension hooks. Three speak the `/chat/completions` wire (refactored under a neutral `ChatCompletionsProvider` base, which `OpenAIProvider` now also extends); `QwenProvider` implements DashScope's native `text-generation/generation` body shape standalone.
2. **Capability interface family + Feature dispatch** — 13 `Supports*` interfaces (Thinking / Swarm / ContextCaching / FileExtract / WebSearch / CodeInterpreter / OCR / Skills / Batch / TTS / Music / Video / Image). `FeatureDispatcher` routes `$options['features']` to the right provider-specific fragment via `FeatureAdapter` subclasses; `ThinkingAdapter` and `AgentTeamsAdapter` ship by default, with graceful CoT fallback so every provider can honour a `thinking` request.
3. **Specialty-as-Tool (10 tools)** — any main brain (Claude, GPT, Gemini, …) can now call GLM Web Search / Web Reader / OCR / ASR, Kimi File-Extract / Batch / Swarm, Qwen Long-File, MiniMax TTS / Music / Video / Image as ordinary SuperAgent tools. Each declares `attributes()` (`network` / `cost` / `sensitive`) and plugs into the new security layer.
4. **MCP manager's canonical user config** — `~/.superagent/mcp.json` is now loaded alongside Claude-Code's `.mcp.json`; new `superagent mcp add/list/remove/status/path` CLI writes it atomically. `MCPTool` already implements SuperAgent's `Tool` contract, so every native provider inherits MCP access for free (verified by `CrossProviderToolFormatTest`).
5. **Skills user directory** — `~/.superagent/skills/` and `<project>/.superagent/skills/` are auto-loaded on `SkillManager` construction (disabled under PHPUnit for test isolation). New `superagent skills install/list/show/remove/path` CLI. `SkillInjector` merges the skill body into `$options['system_prompt']` with an idempotent `## Skill: <name>` header, or defers to a provider-specific bridge when one is registered.
6. **Agent Team orchestration** — `SwarmRouter` picks between `native_swarm` (Kimi), `agent_teams` (MiniMax M2.7) and `local_swarm` (existing `src/Swarm/` infrastructure) based on the request shape. `KimiProvider` now implements `SupportsSwarm` against a provisional REST surface; `KimiSwarmTool` wraps it as a blocking or fire-and-forget tool. `superagent swarm <prompt>` CLI runs the planner today (execution wiring lands next).
7. **Security layer** — new `src/Security/` with `NetworkPolicy` (respects `SUPERAGENT_OFFLINE=1`), `CostLimiter` (per-call / per-tool-daily / global-daily caps backed by `~/.superagent/cost_ledger.json` with UTC auto-rollover), and the composite `ToolSecurityValidator`. Bash tools continue to delegate to the existing `BashSecurityValidator` — the 23 security checks and their test suite are untouched.
8. **Backward compatibility** — schema v2 `resources/models.json` (capabilities + regions per-model, per-provider-block inheritance) loads v1 catalogs unchanged; every existing test stays green. Compat lockdown suite (`tests/Compat/`) pins v1 parsing, provider default base URLs and `ProviderRegistry::getCapabilities()` shapes for the six pre-0.8.8 providers.

**Test suite: 2435 tests / 6803 assertions / 0 failures** (up from 2060 / 5675 at 0.8.7 — 375 net new tests).

### Added

#### Providers (`src/Providers/`)
- **`ChatCompletionsProvider`** — protocol-neutral abstract base: bearer auth, region-aware base URL, SSE streaming parser, retry loop, tool/message conversion. Subclass hooks `providerName()` / `defaultRegion()` / `regionToBaseUrl()` / `defaultModel()` / `resolveBearer()` / `missingBearerMessage()` / `chatCompletionsPath()` / `extraHeaders()` / `customizeRequestBody()`. `OpenAIProvider` refactored into a ~130-line subclass (was 395 lines) with OAuth / Organization / `chatgpt-account-id` as `extraHeaders()` + `resolveBearer()` overrides.
- **`KimiProvider`** — `kimi` name; regions `intl` (api.moonshot.ai) / `cn` (api.moonshot.cn); default `kimi-k2-6`. Implements `SupportsSwarm` with a provisional `/v1/swarm/jobs` REST surface pending Moonshot's public spec.
- **`QwenProvider`** — standalone (non-chat-completions); endpoint `POST /api/v1/services/aigc/text-generation/generation` with SSE via `X-DashScope-SSE: enable`; body `{model, input: {messages}, parameters: {…}}` including `enable_thinking`, `thinking_budget`, `enable_code_interpreter`, `parallel_tool_calls`; regions `intl` (Singapore), `us` (Virginia), `cn` (Beijing), `hk` (Hong Kong). Implements `SupportsThinking`.
- **`GlmProvider`** — `glm` name; regions `intl` (api.z.ai) / `cn` (open.bigmodel.cn); base URL includes `/api/paas/v4/` so `chatCompletionsPath()` returns `chat/completions`. `customizeRequestBody()` injects `thinking: {type: enabled}` when `$options['thinking']` is set. Implements `SupportsThinking`.
- **`MiniMaxProvider`** — `minimax` name; regions `intl` (api.minimax.io) / `cn` (api.minimaxi.com); path `v1/text/chatcompletion_v2`; optional `X-GroupId` header via `extraHeaders(config)`.
- **`AnthropicProvider`** — implements `SupportsThinking` (`thinking: {type: enabled, budget_tokens}`).

#### Capability interfaces (`src/Providers/Capabilities/`)
- Sync fragments: `SupportsThinking`, `SupportsContextCaching`, `SupportsFileExtract`, `SupportsWebSearch`, `SupportsCodeInterpreter`, `SupportsOCR`, `SupportsSkills`.
- Async (extend `AsyncCapable`): `SupportsSwarm`, `SupportsBatch`, `SupportsTTS`, `SupportsMusic`, `SupportsVideo`, `SupportsImage`.
- `AsyncCapable` contract + `JobHandle` value object + `JobStatus` enum (`Pending` / `Running` / `Done` / `Failed` / `Canceled`), with `toArray()` / `fromArray()` for persistence.

#### Feature dispatch (`src/Providers/Features/`)
- `FeatureAdapter` abstract base with `required` / `disabled` handling and a deep-merge helper that preserves associative sub-objects while replacing indexed lists wholesale.
- `FeatureDispatcher` — static adapter registry; `ChatCompletionsProvider::buildRequestBody()` and `QwenProvider::buildRequestBody()` call `FeatureDispatcher::apply($this, $options, $body)` once at the tail. Unknown feature names are silently ignored so the ecosystem can ship new adapters ahead of user code. No-op when `$options['features']` is absent — Compat-safe.
- `ThinkingAdapter` — routes to `SupportsThinking::thinkingRequestFragment($budget)` when available; falls back to a CoT system-prompt injection; raises `FeatureNotSupportedException` when `required: true` and no path available.
- `AgentTeamsAdapter` — injects a `## Agent Team` scaffold (objective, roles, coordination protocol) into chat-completions `messages`; idempotent; merges with existing system messages.

#### Routing
- `CapabilityRouter::pick()` — filters the full model catalog by required `features`, honours explicit `provider`/`region` pins, ranks remainder by preferred-list then native-feature count.
- `SwarmRouter::plan()` — picks `native_swarm` / `agent_teams` / `local_swarm` strategy based on request shape; returns a `SwarmPlan` value object with human-readable rationale.

#### Model catalog (`src/Providers/ModelCatalog.php`)
- Schema v2 additive fields: `capabilities` and `regions` on model entries plus provider-block defaults that models inherit unless they override. v1 catalogs continue to parse unchanged.
- New public API: `capabilitiesFor(string $id)` (falls back to `ProviderRegistry::getCapabilities()`), `regionsFor(string $id)`.
- `resources/models.json` extended with **22 new model entries** across the four new providers (Kimi K2.6, Qwen3.6-Max-Preview, Qwen-Long, Qwen-VL, GLM-5 / 5V-Turbo / 4.6, MiniMax-M2.7 etc.) with regions and native-capability flags.

#### Credential pool (`src/Providers/CredentialPool.php`)
- Optional `region` tag on `CredentialEntry`; `getKey($provider, ?$region)` filters; region-less keys stay "universal" so existing users' configs are unaffected. `ProviderRegistry::create()` passes the resolved region when consulting the pool, preventing cn keys from leaking to intl endpoints.

#### Provider registry
- Four new `$providers` / `$defaultConfigs` entries.
- New factory `ProviderRegistry::createWithRegion($name, $region, $config)`.
- `createFromEnv()` handles `KIMI_API_KEY` (+ `MOONSHOT_API_KEY` alias), `QWEN_API_KEY` (+ `DASHSCOPE_API_KEY`), `GLM_API_KEY` (+ `ZAI_API_KEY` / `ZHIPU_API_KEY`), `MINIMAX_API_KEY` + `MINIMAX_GROUP_ID`, each with a `*_REGION` companion.

#### Provider tools (`src/Tools/Providers/`)
- `ProviderToolBase` — abstract Tool base: provider injection, `attributes()` declaration, reflection helper to reuse the provider's Guzzle client, `safeInvoke()` exception shield, `pollUntilDone($probe, $timeout, $interval)` helper for async jobs.
- **GLM**: `GlmWebSearchTool`, `GlmWebReaderTool`, `GlmOcrTool`, `GlmAsrTool`.
- **Kimi**: `KimiFileExtractTool`, `KimiBatchTool`, `KimiSwarmTool`.
- **MiniMax**: `MiniMaxTtsTool`, `MiniMaxMusicTool` (async sync-wait), `MiniMaxVideoTool` (async sync-wait + T2V/I2V), `MiniMaxImageTool`. Shared `MiniMaxMediaExtractor` normalises URL / hex / base64 / file_id response shapes across endpoints.
- **Qwen**: `QwenLongFileTool`.

#### MCP
- `MCPManager::userConfigPath()`, `readUserConfig()`, `writeUserConfig()` (atomic temp-rename + `chmod 0644`), `loadFromUserConfig()`. Constructor now loads the user config regardless of Laravel availability.
- New `superagent mcp` CLI: `list`, `add <name> <stdio|http|sse> <target>` (repeatable `--arg` / `--env K=V` / `--header H: V`), `remove <name>`, `status`, `path`.

#### Skills
- `SkillManager::userSkillsDir()` = `~/.superagent/skills`; `projectSkillsDir($root)` = `<root>/.superagent/skills`.
- New `loadUserDir()` / `loadProjectDir()` auto-called from the constructor (skipped under PHPUnit for test isolation).
- `SkillInjector` — universal path merges the skill body into `$options['system_prompt']` with an idempotent `## Skill: <name>` header; provider-specific bridges registered via `registerBridge($providerName, $class)` short-circuit when they return `true`.
- New `superagent skills` CLI: `list`, `show <name>`, `install <file>` (validates markdown frontmatter `name` before copying), `remove <name>`, `path`.

#### Security (`src/Security/`)
- `SecurityDecision` — uniform `allow` / `ask` / `deny` value object with `reason` and `context`.
- `NetworkPolicy` — blocks `network`-attributed tools when `SUPERAGENT_OFFLINE=1` (or `forceOffline(true)`).
- `CostLimiter` — three-level quota (`per_call_usd` > `per_tool_daily_usd[<tool>]` > `global_daily_usd`) plus `ask_threshold_usd`. Ledger at `~/.superagent/cost_ledger.json` (schema v1, UTC date auto-rollover, atomic write, `chmod 0600`). `record(tool, usd)` called only on successful tool runs so failures don't burn budget.
- `ToolSecurityValidator` — composite gate. Bash tools (class name ending in `BashTool`) delegate to the existing `BashSecurityValidator`. Network check wins over cost check. `sensitive` attribute → policy-configurable default (`ask` / `allow` / `deny`).

#### Exceptions
- `FeatureNotSupportedException` extends `ProviderException` so existing `catch (ProviderException)` continues to catch the new type.

#### Tests
- `tests/Compat/` — new testsuite: `V1CatalogLockdownTest`, `SchemaV2LoaderTest`, `CapabilitiesDerivationTest`, `ProviderDefaultsLockdownTest`, `ProviderCapabilitiesShapeTest`.
- `tests/Unit/Providers/Capabilities/` — contract + JobHandle + FeatureAdapter + FeatureNotSupportedException tests.
- `tests/Unit/Providers/Features/` — `ThinkingAdapterTest`, `FeatureDispatcherTest`, `AgentTeamsAdapterTest`.
- `tests/Unit/Providers/` — `KimiProviderTest`, `QwenProviderTest`, `GlmProviderTest`, `MiniMaxProviderTest`, `CapabilityRouterTest`, `SwarmRouterTest`, `KimiSwarmCapabilityTest`.
- `tests/Unit/Tools/Providers/` — ten provider tool test files.
- `tests/Unit/MCP/` — `UserConfigTest`, `CrossProviderToolFormatTest` (MCPTool translates correctly through every native provider's `formatTools()`).
- `tests/Unit/CLI/` — `McpCommandTest`, `SkillsCommandTest`.
- `tests/Unit/Skills/` — `UserSkillsDirTest`, `SkillInjectorTest`.
- `tests/Unit/Security/` — `NetworkPolicyTest`, `CostLimiterTest`, `ToolSecurityValidatorTest`.

#### Documentation
- `design/NATIVE_PROVIDERS_CN.md` — design document with phase plan (kept in `design/` separate from user-facing `docs/`).
- `docs/NATIVE_PROVIDERS_CN.md` — user-facing guide for the four new providers.
- `docs/FEATURES_MATRIX.md` — per-provider capability grid.
- `docs/MIGRATION_NATIVE.md` — migration guide from OpenAI-compat-mode usage to native providers.
- `examples/mixed_agent.php` — runnable cross-provider composition example.

### Post-release improvements (still inside the 0.8.8 window)

Twenty follow-up items after the initial 0.8.8 milestone — listed here rather than cut as a 0.8.9 because they're polish on top of the same release surface (no new vendor API contracts, no new config schema). Final test count with these included: **2471 tests / 6879 assertions / 0 failures**.

- **CI workflow** — `.github/workflows/test.yml` runs Unit + Smoke + Compat on every push / PR across PHP 8.1 / 8.2 / 8.3. A separate Integration job runs on manual dispatch or release tags, honouring a `SUPERAGENT_INTEGRATION=1` gate so vendor keys only hit the wire when a maintainer opts in.
- **Integration testsuite scaffold** — `tests/Integration/` with `IntegrationTestCase` base class, `KimiIntegrationTest` canary (real endpoint roundtrip when `KIMI_API_KEY` is set), and `KimiSwarmSchemaProbeTest` that flags `HTTP 404/405/400` as "Kimi's Swarm REST spec moved, update `KimiProvider::submitSwarm()`". Other providers follow the same template.
- **`resources/models.json` pricing corrected against vendor docs** — Kimi K2.6 (0.60/2.50 → 0.95/4.00), Qwen3.6-Max-Preview (2.0/8.0 → 0.78/3.90), GLM-5 (2.0/8.0 → 1.00/3.20), GLM-4.x (2.0/8.0 → 0.60/2.20), Qwen3-VL-Plus / VL-OCR also aligned. MiniMax M2.7 (0.30/1.20) matched the official sheet and stayed as shipped.
- **Kimi `SupportsThinking`** — Kimi activates thinking via model variant switch, not a request field. `KimiProvider::thinkingRequestFragment()` now returns `['model' => 'kimi-k2-thinking-preview']`; `FeatureDispatcher` deep-merge swaps the model id for the turn. New catalog entry `kimi-k2-thinking-preview` with the thinking capability flag.
- **`AgentDefinition::features()`** — new optional method returning a generic `features` spec that downstream wiring (`AgentManager` / `Agent::run()` call sites in application code) can forward into `$options['features']`. Base default is `null` so every pre-0.8.8 `AgentDefinition` subclass continues to produce byte-exact chat requests.
- **`superagent swarm` execution wiring** — the CLI now dispatches each strategy: `native_swarm` instantiates `KimiSwarmTool` and drives submit → poll → fetch, `agent_teams` runs a MiniMax chat call with the `agent_teams` feature so `AgentTeamsAdapter` injects the scaffold, and `local_swarm` hands the user the plan and points at the programmatic `src/Swarm/` API (wiring a generic CLI dispatcher for local swarms requires caller-supplied `AgentDefinition`s which a single prompt line can't express). `--plan-only` / `--dry-run` / `--json` keep the command useful as a dry-run.
- **Three-language doc set** — `docs/NATIVE_PROVIDERS.md` + `_FR.md`, `docs/FEATURES_MATRIX_CN.md` + `_FR.md`, `docs/MIGRATION_NATIVE_CN.md` + `_FR.md` — restoring the en/cn/fr parity the rest of `docs/` has always had.
- **`pollIterator()` non-blocking variant** — `ProviderToolBase::pollIterator()` yields probe payloads through a `Generator` so Laravel queue workers can `release($delay)` between polls instead of blocking on `usleep`. `pollUntilDone()` is now a thin wrapper over the iterator, so the sync path stays byte-exact.
- **CapabilityRouter cost / latency ranking** — per-1M-token blended cost (`input + 4·output`) is used as a tiebreaker after preferred-list and native-feature-count. `prefer_low_cost: true` in the request also promotes cost to the primary ranker. Candidates with no pricing data sort last so "unpriced" doesn't falsely win as "cheapest".
- **`CodeInterpreterAdapter`** — `features.code_interpreter` routes to Qwen's `enable_code_interpreter` via `SupportsCodeInterpreter`, falls back to a prompt hint telling the model to prefer a caller-provided sandbox tool over guessing. Registered in `FeatureDispatcher::registerDefaults()`.
- **`SkillManager` constructor flag** — `new SkillManager(autoLoadDisk: false)` replaces the `PHPUNIT_RUNNING` env check as the canonical way to disable disk auto-load. The env check still works so nothing breaks.
- **`ProviderMockHelper`** — shared test utility (`tests/Helpers/ProviderMockHelper::injectMockClient()`) that replaces the 20+ line MockHandler + HandlerStack + reflection boilerplate every provider test used to hand-roll. The reference-binding pattern is now centralised (the `&$history` pitfall is fixed once, in one place).
- **`OpenRouterProvider` refactored** onto `ChatCompletionsProvider` (430 → 130 lines). `HTTP-Referer` / `X-Title` move to `extraHeaders()`; `provider_order` / `provider_preferences` / `transforms` land via `customizeRequestBody()`. Default base URL pinned by Compat tests.
- **`ProviderRegistry::healthCheck()`** — lightweight cURL-based reachability probe (`GET /v1/models`) per provider with a 5s timeout. Structured return shape (`ok` / `latency_ms` / `reason`). Never throws — unknown providers / missing keys / auth failures each report themselves with a distinct `reason`.
- **Feature spec key validation** — `FeatureAdapter::validSpecKeys()` lets adapters declare the spec keys they accept; `FeatureDispatcher` warns via `error_log()` on typos when `SUPERAGENT_DEBUG=1` is set. Production paths stay fully silent.
- **Kimi / MiniMax `SkillBridge`s** — `src/Skills/Bridges/KimiSkillBridge.php` is a placeholder that falls through to the universal path (Kimi's native Skills REST isn't public yet). `MiniMaxSkillBridge` injects a MiniMax-tailored "follow this skill as an active contract" framing that leans on M2.7's trained-in 97% skill adherence.
- **`McpOAuth`** — scaffold for RFC 8628 device-code flow against MCP servers that require it. Token cache at `~/.superagent/mcp-auth.json` (chmod 0600), multi-server coexistence, expired-token detection. Wire `authenticate()` lives in code but is untested against a live authorization server — waiting for the first OAuth-gated MCP server to show up in production.
- **`FeatureFlags`** — `src/Config/FeatureFlags.php` gives users a runtime override / `~/.superagent/features.json` / `SUPERAGENT_DISABLE=flag1,flag2` env stack for selectively disabling capabilities without code changes. `FeatureFlags::enabled($key)` at any guard point.

### Changed

- **`OpenAIProvider` rewritten** as a `ChatCompletionsProvider` subclass (395 → 127 lines). OAuth / Organization / `chatgpt-account-id` behaviour preserved and verified by existing `OpenAIProviderOAuthTest`; default base URL `api.openai.com` pinned by `tests/Compat/ProviderDefaultsLockdownTest`.
- **`OpenRouterProvider` rewritten** as a `ChatCompletionsProvider` subclass (430 → 130 lines). See the post-release improvements section above.
- **`ProviderRegistry::getCapabilities()`** extended with entries for `kimi` / `qwen` / `glm` / `minimax` including a `regions` key. Existing six-provider entries unchanged (snapshot-locked by `tests/Compat/ProviderCapabilitiesShapeTest`).
- **`resources/models.json`** prices for Kimi / Qwen / GLM families corrected against each vendor's official pricing page (see post-release notes).

### Compat Red Lines (All Green)

- Not a single pre-0.8.8 public method changed signature.
- `resources/models.json` still parses as v1 when no `capabilities` / `regions` are present.
- `BashSecurityValidator` and its 23 checks are bit-for-bit unchanged.
- `OpenAIProvider` behaviour byte-exact (existing tests pass untouched).
- `CredentialPool` accepts region-less keys as before; new `region` arg defaults to null.
- `SkillManager` default constructor behaves identically under PHPUnit (env flag still honoured for backward compat).
- `FeatureDispatcher` stays a hard no-op when `$options['features']` is absent — request body byte-exact with pre-0.8.8.

## [0.8.7] - 2026-04-19

### 💻 Summary

**Google Gemini support + a dynamic, CLI-updatable model catalog.** Two themes in one release:

1. **First-class Gemini integration** — a native `GeminiProvider`, CLI flag (`-p gemini`), init-wizard entry, `/model` picker, cost tracking, and one-command credential import from the `@google/gemini-cli`. MCP, Skills, and sub-agents work through Gemini with no additional code because they already route through the provider-agnostic `LLMProvider::formatTools()` / `formatMessages()` contract.
2. **`ModelCatalog` — a 3-tier model & pricing registry.** Bundled baseline (`resources/models.json`) + user override (`~/.superagent/models.json`) + opt-in remote URL. New `superagent models list|update|status|reset` CLI lets users refresh model lists and pricing without a package release, addressing the "AI moves too fast" problem. `CostCalculator`, `ModelResolver`, and the `/model` picker all pull from the same catalog, so one JSON edit updates every surface that needs model metadata.

The unit suite now runs **2060 tests / 5675 assertions / 0 failures** (36 new tests: `GeminiProviderTest` × 17, `ModelCatalogTest` × 11, `GeminiCliCredentialsTest` × 8).

### Added

#### `GeminiProvider` (`src/Providers/GeminiProvider.php`)
- **Endpoint** — `https://generativelanguage.googleapis.com/v1beta/models/{model}:streamGenerateContent?alt=sse` with `x-goog-api-key` header auth (AI Studio keys). Trailing-slash `base_uri` pattern consistent with `AnthropicProvider` so custom gateway path prefixes are preserved.
- **Streaming SSE parser** — handles `candidates[].content.parts[].text` / `functionCall`, `finishReason`, `usageMetadata` (prompt / candidates tokens). Emits `StreamingHandler::emitText()` / `emitToolUse()` / `emitRawEvent()` for live UI.
- **`formatMessages()`** — converts internal `Message[]` to Gemini's `contents[]` shape:
  - `assistant` role → `model` (Gemini's naming).
  - text blocks → `parts[].text`.
  - `tool_use` blocks → `parts[].functionCall { name, args }`.
  - `ToolResultMessage` → `role: user` + `parts[].functionResponse { name, response }`.
  - system prompt is **not** a `contents[]` entry — goes to top-level `systemInstruction.parts[]`.
- **Tool-name resolution** — Gemini's `functionResponse` requires the tool *name*, but `tool_result` blocks only carry `tool_use_id`. `formatMessages()` walks prior assistant messages to build a `toolUseId → toolName` map, then resolves each tool result against it.
- **`formatTools()`** — wraps declarations in `tools[0].functionDeclarations[]` and sanitizes each schema against Gemini's OpenAPI-3.0 subset:
  - strips unsupported keywords: `$schema`, `additionalProperties`, `$ref`, `examples`, `default`, `pattern`, …
  - recurses into `properties` and `items`.
  - empty `properties` forced to `(object)[]` so `json_encode` emits `{}` not `[]` (Gemini rejects the latter).
- **Synthetic tool-call IDs** — Gemini doesn't issue `id` values for `functionCall`, so the SSE parser mints `gemini_<hex>_<index>` ids. This keeps the downstream `tool_use → tool_result` correlation intact for MCP, Skills, and agent loops.
- **`wrapFunctionResponse()`** — tool results must be JSON objects; bare strings are wrapped under a `content` key, errors flagged with `{"error": true}`.
- **Retry** — 429 / 5xx with `Retry-After` honoured, exponential backoff capped at 30 s, same pattern as other providers.
- **Stop-reason mapping** — `STOP` → `EndTurn`, `MAX_TOKENS` → `MaxTokens`, `SAFETY` / `RECITATION` / `OTHER` → `EndTurn`. When the API omits `finishReason` but tool calls were emitted, defaults to `ToolUse`.

#### `ProviderRegistry` integration (`src/Providers/ProviderRegistry.php`)
- Registered as `'gemini' => GeminiProvider::class`.
- Default config: `model: gemini-2.0-flash`, `max_tokens: 8192`, `max_retries: 3`.
- `validateConfig('gemini', …)` requires `api_key`.
- **`createFromEnv('gemini')`** reads `GEMINI_API_KEY` first, falls back to `GOOGLE_API_KEY`.
- **`discover()`** auto-detects either env var.
- **`getCapabilities('gemini')`** — streaming ✓, tools ✓, vision ✓, structured_output ✓, `max_context: 1_048_576`.
- `FallbackProvider::$priority` now includes `'gemini'` (`src/Providers/FallbackProvider.php:219`).

#### `ModelCatalog` — dynamic model & pricing registry (`src/Providers/ModelCatalog.php`, `resources/models.json`)
- **Three layered sources**, later wins:
  1. **Bundled baseline** — `resources/models.json` shipped with the package. Immutable.
  2. **User override** — `~/.superagent/models.json`. Written atomically by `models update`.
  3. **Runtime `register()`** — `CostCalculator::register()` and `ModelCatalog::register()` both write through here.
- **Bundled catalog covers the latest Anthropic / OpenAI / Gemini / OpenRouter / Bedrock / Ollama families**, including Claude Opus/Sonnet 4.7, Haiku 4.5, GPT-5 / GPT-5-mini / GPT-5-nano, Gemini 2.5 Pro / 2.5 Flash / 2.0 Flash.
- **API** — `model(id)`, `pricing(id)`, `modelsFor(provider)`, `providers()`, `resolveAlias(alias)` (picks newest in family), `register(id, entry)`, `loadFromFile(path)`, `refreshFromRemote(url, timeout)`, `resetUserOverride()`, `userOverrideMtime()`, `isStale()`, `maybeAutoUpdate()`, `clearOverrides()`, `invalidate()`.
- **Opt-in auto-refresh** — `ModelCatalog::maybeAutoUpdate()` is called once at CLI startup. No-op unless `SUPERAGENT_MODELS_AUTO_UPDATE=1` AND `SUPERAGENT_MODELS_URL` is set AND the user override is older than 7 days. Network failures are swallowed so a dead remote never blocks startup.
- **Env configuration**:
  - `SUPERAGENT_MODELS_URL` — HTTPS endpoint returning the same JSON schema as `resources/models.json`. Used by `superagent models update` and `maybeAutoUpdate()`.
  - `SUPERAGENT_MODELS_AUTO_UPDATE` — `1` / `true` / `yes` / `on` to enable the 7-day staleness auto-refresh.

#### `superagent models` CLI subcommand (`src/CLI/Commands/ModelsCommand.php`)
- `superagent models list [--provider <p>]` — prints the merged (bundled + override + runtime) catalog with per-1M token pricing.
- `superagent models update [--url <u>]` — fetches the remote catalog, validates it, and persists atomically to `~/.superagent/models.json`. Returns a count of models loaded.
- `superagent models status` — shows which sources are populated and how long ago the override was last updated.
- `superagent models reset` — deletes the user override so subsequent loads fall back to the bundled catalog (with confirmation prompt).

#### CLI-wide Gemini integration
- **`InitCommand`** (`src/CLI/Commands/InitCommand.php`) — adds option `5) gemini`, maps to `GEMINI_API_KEY`, default model `gemini-2.0-flash`.
- **`CommandRouter /model`** (`src/Harness/CommandRouter.php`) — Gemini catalog surfaces in the numbered picker when provider is `gemini` or model id starts with `gemini`. The picker now **reads from `ModelCatalog`**, so `superagent models update` immediately changes what `/model list` shows.
- **`SuperAgentApplication`** (`src/CLI/SuperAgentApplication.php`) — `-p gemini` accepted; help text lists gemini alongside anthropic / openai; `models` added to subcommand routing; `maybeAutoUpdate()` called at entry.

#### `GeminiCliCredentials` — import from `@google/gemini-cli` (`src/Auth/GeminiCliCredentials.php`)
- Probes `~/.gemini/oauth_creds.json`, `~/.gemini/credentials.json`, `~/.gemini/settings.json`, then falls through to the `GEMINI_API_KEY` / `GOOGLE_API_KEY` env vars.
- Returns a normalized shape with `mode ∈ {oauth, api_key}` + `access_token`/`refresh_token`/`expires_at` (in ms, reconciled from seconds/ms/ISO-8601) or `api_key`.
- OAuth refresh is intentionally *not* automated — Gemini CLI refreshes on each `gemini login`, and Google's token endpoint needs release-specific client credentials. When the token is expired the importer prints a hint: *"Run `gemini login` to refresh, then re-run this import."*

#### `AuthCommand` updates (`src/CLI/Commands/AuthCommand.php`)
- `superagent auth login gemini` — imports credentials via `GeminiCliCredentials`, stores under provider key `gemini` with `auth_mode: oauth|api_key` and `source: gemini-cli|env`.
- `superagent auth logout gemini` — removes the stored gemini credentials.
- `superagent auth status` — lists the `gemini` provider alongside existing entries.
- `superagent login gemini` — shorthand for `superagent auth login gemini` (pre-existing pattern).

#### `CostCalculator` now pulls from `ModelCatalog` (`src/CostCalculator.php`)
- `resolve()` consults `ModelCatalog::pricing($model)` first; falls through to the static `$pricing` map and then the existing prefix / provider-family heuristics. Result: every model listed in `resources/models.json` gets exact pricing, and user catalog updates flow through without a code release.
- `register()` now writes through to `ModelCatalog::register()` so the dynamic catalog and the static fallback stay in sync.
- **New Gemini rows added to the static fallback** (`gemini-2.5-pro`, `gemini-2.5-flash`, `gemini-2.0-flash`, `gemini-2.0-flash-lite`, `gemini-2.0-flash-thinking-exp`, `gemini-1.5-pro`, `gemini-1.5-flash`, `gemini-1.5-flash-8b`) for defence-in-depth against a missing JSON file.

#### `ModelResolver` consults `ModelCatalog` for aliases (`src/Providers/ModelResolver.php`)
- Resolution order extended to **4. Dynamic catalog** — picks up new families (`opus`, `sonnet`, `gemini-flash`, `gemini-pro`, etc.) and their latest dated entry from `ModelCatalog::resolveAlias()`. Users who `superagent models update` immediately get `opus` → `claude-opus-4-7` (or whatever the new latest is).
- Built-in Gemini families seeded in `ensureInitialized()` for offline fallback.

#### Telemetry / thread monitoring compatibility
No code change required — `CostTracker`, `CostTrackingMiddleware`, `CostTrackingEnhancer`, NDJSON logging, StructuredLogger, and the swarm / parallel-agent backends all consume `$provider->name()` as an opaque string and `CostCalculator::calculate()` via the model id. Gemini slots in transparently.

### Changed

#### MCP / Skills / Agents compatibility (unchanged, now documented)
All three subsystems route through `LLMProvider::formatTools()` and `formatMessages()`:
- **MCP** — tools registered via `MCPManager` flow through `GeminiProvider::formatTools()` → `functionDeclarations[]` and back through the synthetic-ID mechanism.
- **Skills** — remain a framework-level abstraction (system prompt injection + tool registration); no provider-specific gating.
- **Agents** — `Agent::prompt()` dispatches through the provider registry; sub-agents inherit whatever provider the parent was created with.

### Fixed

#### Unit tests no longer launch the user's browser (`src/Auth/DeviceCodeFlow.php`, `tests/bootstrap.php`)
- `DeviceCodeFlow::tryOpenBrowser()` now honours `SUPERAGENT_NO_BROWSER=1` / `CI` / `PHPUNIT_RUNNING` and short-circuits before invoking `open` / `xdg-open` / `start`.
- `tests/bootstrap.php` sets `PHPUNIT_RUNNING=1` and `SUPERAGENT_NO_BROWSER=1` so the device-code-flow platform-detection test (`AuthTest::testDeviceCodeFlowTryOpenBrowserPlatformDetection`) stops spawning a real Safari / xdg-open call to `https://example.com/device` during the unit run.

### Environment reference

```env
# Gemini
GEMINI_API_KEY=...
GOOGLE_API_KEY=...            # alternative name picked up by createFromEnv()

# Model catalog (opt-in remote sync)
SUPERAGENT_MODELS_URL=https://your-cdn/models.json
SUPERAGENT_MODELS_AUTO_UPDATE=1   # enable 7-day staleness auto-refresh at CLI startup
```

```bash
# One-shot Gemini call
superagent -p gemini -m gemini-2.0-flash "summarize this repo's README"

# Import from @google/gemini-cli
superagent auth login gemini

# Manage the model catalog
superagent models list
superagent models update                    # from $SUPERAGENT_MODELS_URL
superagent models update --url https://…    # explicit URL
superagent models status
superagent models reset
```

### Test results

**2060 tests / 5675 assertions / 0 failures** (6 skipped; 36 new tests vs v0.8.6).

## [0.8.6] - 2026-04-14

### 💻 Summary

**SuperAgent CLI — the `superagent` command**. Until now SuperAgent was a Laravel-only SDK. 0.8.6 ships a standalone CLI tool (`bin/superagent`) that lets any user — with or without a Laravel project — launch an interactive Claude-Code-style REPL, run one-shot tasks, manage sessions, and authenticate against Anthropic / OpenAI. The CLI auto-detects Laravel projects (uses the host app's `config()` / container when present) and otherwise bootstraps a minimal standalone container via `SuperAgent\Foundation\Application`. Everything already in the SDK — `HarnessLoop`, `CommandRouter`, streaming events, session persistence, auto-compaction, sub-agents, Memory Palace — is reachable from the CLI without touching PHP code. Plus: OAuth login by importing the tokens from the user's existing Claude Code / Codex CLIs, so first-run is a single `superagent auth login claude-code`.

Credential files stored under `~/.superagent/credentials/` are encrypted at rest with authenticated AES-256-GCM (`CredentialCipher`). The v0.8.6 unit suite adds **109 tests** across CLI, Auth, and OAuth provider paths: **1967 tests, 5445 assertions, 0 failures**.

### Added

#### Standalone CLI entry point (`bin/superagent`, `bin/superagent.bat`)
- **`bin/superagent`** — shebanged PHP script, locates the Composer autoloader in three likely spots (dev checkout / installed-as-dependency / global PHAR)
- **Laravel detection** — if `$cwd/bootstrap/app.php` exists and boots cleanly, uses the project's own `Illuminate\Foundation\Application`. Otherwise falls back to `\SuperAgent\Foundation\Application::bootstrap($cwd)` — a minimal container with `config` / `app` / `base_path` / `storage_path` polyfills (`src/Foundation/Application.php`, `src/Foundation/helpers.php`)
- **`bin/superagent.bat`** — Windows launcher shim
- **Installable via `composer global require` or the `install.sh` / `install.ps1` bootstrap scripts**

#### `SuperAgentApplication` (`src/CLI/SuperAgentApplication.php`)
- Lightweight argv parser (no symfony/console dependency for the hot path). Recognized flags: `-m/--model`, `-p/--provider`, `--max-turns`, `-s/--system-prompt`, `--project`, `--json`, `-v/--verbose`, `--verbose-thinking`, `--no-thinking`, `--plain`, `--no-rich`, `-V/--version`, `-h/--help`
- Sub-command routing: `init`, `chat` (default), `auth`, `login`
- First non-flag positional that matches a sub-command name becomes the command; remaining positionals form the prompt (`superagent "fix the bug"` → chat with that prompt)

#### `ChatCommand` (`src/CLI/Commands/ChatCommand.php`)
- **One-shot mode**: `superagent "prompt…"` runs a single agent turn and exits. Supports `--json` for machine-readable output (`{content, cost, turns, usage}`)
- **Interactive REPL**: `superagent` with no prompt enters a Claude-Code-style loop driven by `HarnessLoop`. Stream events flow through `StreamEventEmitter` to the renderer; user input comes through `Renderer::prompt()`
- Graceful `Failed to create agent: …` error path with a hint to run `superagent init`

#### `InitCommand` (`src/CLI/Commands/InitCommand.php`)
- `superagent init` — interactive setup for users without a Laravel app. Picks provider (anthropic / openai / ollama / openrouter), detects `ANTHROPIC_API_KEY` / `OPENAI_API_KEY` / etc. from the environment, prompts for a missing key (secret input), picks default model, writes `~/.superagent/config.php` with `chmod 0600`
- Creates `~/.superagent/` + `~/.superagent/storage/` if missing

#### Credential encryption at rest (`src/Auth/CredentialCipher.php`, `CredentialStore.php`)
- **`CredentialCipher`** — AES-256-GCM envelope encryption with `SAENC1:` magic prefix (`base64(nonce(12) || tag(16) || ciphertext)`). Authenticated: tamper fails decrypt with a clear error. Key resolution priority:
  - `SUPERAGENT_CREDENTIAL_KEY` env var (hex or base64, ≥32 B decoded) — for vault / keychain integration
  - persistent machine-local key at `~/.superagent/credentials/.key` (32 random bytes from CSPRNG, mode `0600`, generated once on first use)
- **`CredentialStore`** writes ciphertext on every save (atomic temp + rename, `0600`). `loadFile()` auto-detects the `SAENC1:` magic and decrypts; any plaintext JSON left by earlier alpha builds is read once transparently and re-written encrypted on the next `store()` call
- **Escape hatch**: set `SUPERAGENT_CREDENTIAL_ENCRYPTION=0` to keep plaintext (tests, debugging). Encryption defaults to ON
- **Graceful decrypt failure**: `auth status` catches `AuthenticationException` per provider and prints a hint (`Re-run: superagent auth login <provider>`) instead of crashing with a stack trace
- **Threat model**: stolen copies of `anthropic.json` / `openai.json` alone (email, backup, log) are useless without `.key`. Full-disk compromise is out of scope for any local-key scheme — use `SUPERAGENT_CREDENTIAL_KEY` to keep the key off-disk in sensitive deployments

#### `AuthCommand` (`src/CLI/Commands/AuthCommand.php`) + credential readers (`src/Auth/`)
- **`superagent auth login claude-code`** — imports the OAuth token Claude Code already has from `~/.claude/.credentials.json` (`claudeAiOauth.accessToken` / `refreshToken` / `expiresAt` / `scopes` / `subscriptionType`). Refreshes if expired using the Claude Code `client_id` against `console.anthropic.com/v1/oauth/token`. Stores the result in `~/.superagent/credentials/anthropic.json` (mode `0600`, atomic write)
- **`superagent auth login codex`** — imports credentials from `~/.codex/auth.json`. Handles both modes: `OPENAI_API_KEY` (direct key) and `tokens.access_token` (ChatGPT subscription OAuth with JWT-decoded `exp` expiry). Refresh via `auth.openai.com/oauth/token`. Stores in `~/.superagent/credentials/openai.json`
- **`superagent auth status`** — lists stored providers with auth mode, source, and time-to-expiry
- **`superagent auth logout <provider>`** — deletes stored credentials
- **`superagent login <provider>`** — shorthand for `superagent auth login <provider>`
- **`ClaudeCodeCredentials` / `CodexCredentials`** — reader + refresher value objects, each exposing `exists()` / `read()` / `isExpired()` / `refresh()`
- **`CredentialStore`** — file-based per-provider JSON store under `~/.superagent/credentials/`, atomic writes with `0600` perms. Windows `USERPROFILE` fallback when `HOME` isn't set

#### Terminal rendering (`src/CLI/Terminal/`, `src/Console/Output/`)
- **`Renderer`** (`src/CLI/Terminal/Renderer.php`) — the legacy minimal renderer. ANSI auto-detect, term-width detect, banner, `info()` / `success()` / `warning()` / `error()` / `hint()` / `line()` / `separator()` / `confirm()` / `ask()` / `askSecret()`, stream-event dispatcher
- **`RealTimeCliRenderer`** (`src/Console/Output/RealTimeCliRenderer.php`) — Claude-Code-style rich renderer (default). Hooks into `StreamEventEmitter` for live text delta, thinking previews, tool-call cards, turn-complete summaries. Controllable via CLI flags:
  - `--verbose-thinking` — full thinking stream visible
  - `--no-thinking` — thinking hidden entirely
  - `--plain` — disable ANSI colors / cursor control (ideal for pipes / logs / CI)
  - `--no-rich` / `--legacy-renderer` — fall back to `Renderer` (the minimal event echo)
- **`PermissionPrompt`** (`src/CLI/Terminal/PermissionPrompt.php`) — interactive approval UI for tool calls gated by the permission system

#### Interactive slash-command router (`src/Harness/CommandRouter.php`)
- Built-in commands (all dispatched through `CommandRouter::dispatch($input, $ctx)`):
  - `/help` — list of available commands
  - `/status` — model, turns, message count, cumulative cost
  - `/tasks` — current task list (from TaskCreate)
  - `/compact` — force context compaction via `AutoCompactor`
  - `/continue` — continue a pending tool loop
  - `/session list|save|load|delete` — persistence via `SessionManager` (SQLite or file backend)
  - `/clear` — clear conversation history
  - `/model` — **new interactive picker**: `/model` / `/model list` prints a numbered, provider-aware catalog with the active model marked `*`; `/model 2` selects by number; `/model <id>` still accepts a raw id. Default catalogs: Anthropic (Opus/Sonnet/Haiku 4.5 family, Opus 4.1, Sonnet 4), OpenAI (GPT-5, GPT-5-mini, GPT-4o, o4-mini), OpenRouter, Ollama
  - `/cost` — cost breakdown (total / avg per turn)
  - `/quit` — exit the loop
- `register(string $name, string $desc, \Closure $handler)` — extension hook for custom commands

#### `AgentFactory` (`src/CLI/AgentFactory.php`)
- Builds an `Agent` from CLI options: merges provider config, stored OAuth credentials (via `resolveStoredAuth($provider)`), CLI-overridden model / system prompt / max-turns
- Builds a wired `HarnessLoop` from the agent: picks rich vs. legacy renderer, attaches `StreamEventEmitter`, session manager (`SessionManager::fromConfig()`), auto-compactor (`AutoCompactor::fromConfig()`), command router
- `runOneShot()` with `AgentResult` → array projection
- Auto-refresh on stored Anthropic OAuth 60s before expiry; new token written back to `CredentialStore`
- Priority order for auth: stored OAuth > config `api_key` > `ANTHROPIC_API_KEY` / `OPENAI_API_KEY` env var

#### Provider OAuth support (`src/Providers/`)
- **`AnthropicProvider`** learned **OAuth bearer mode**: when `auth_mode=oauth` + `access_token`, sends `Authorization: Bearer …` + `anthropic-beta: oauth-2025-04-20` instead of `x-api-key`. Auto-prepends the required `"You are Claude Code, Anthropic's official CLI for Claude."` system block (the caller's real system prompt is preserved as a second block) — without this the API returns an obfuscated `HTTP 429 rate_limit_error`. Legacy models (`claude-3*` / `claude-2*` / `claude-instant*`) get rewritten to `claude-opus-4-5` under OAuth since Claude subscription tokens only authorize current-generation models
- **`OpenAIProvider`** learned **OAuth bearer mode**: `auth_mode=oauth` + `access_token` sends Bearer auth + optional `chatgpt-account-id` header for Codex ChatGPT-subscription traffic
- **`ProviderRegistry::validateConfig`** now accepts `access_token` as an alternative to `api_key` for `anthropic` / `openai` providers when `auth_mode=oauth`

#### Agent-side OAuth plumbing (`src/Agent.php`)
- `resolveProvider()` now forwards OAuth keys (`auth_mode`, `access_token`, `account_id`, `anthropic_beta`) from top-level `Agent` config into the provider config — the old allowlist (`api_key`, `model`, `base_url`, `max_tokens`) silently dropped them
- `injectProviderConfigIntoAgentTools()` forwards the same OAuth keys so spawned sub-agents authenticate correctly in child processes

#### Config / container glue (`src/Foundation/Application.php`)
- Standalone bootstrap (`Application::bootstrap($basePath)`): creates container, loads config via `ConfigLoader`, registers 22 core singletons (guardrails, cost autopilot, adaptive feedback, smart context, knowledge graph, checkpoint, skill distillation, replay, fork, debate, cost prediction, credential pool, query complexity router, context compressor, memory provider manager, middleware pipeline, tool result cache, self-healing, pipeline engine, …), registers model aliases
- **New**: when `Illuminate\Container\Container` is autoloaded (because `laravel/framework` is in `vendor/`), bind our `ConfigRepository` as the `config` instance on `Container::getInstance()`. This silences the 14 `[SuperAgent] Config unavailable for …` warnings emitted by Optimization / Performance classes whose `config('superagent.xxx')` calls otherwise go through Laravel's helper into an empty container

### Changed

- **CLI version constant** bumped from `0.8.2` → `0.8.6` (`src/CLI/SuperAgentApplication.php::VERSION`)
- **Help text** documents the new `auth` / `login` sub-commands, `--verbose-thinking` / `--no-thinking` / `--plain` / `--no-rich` flags

### Fixed

- **`AnthropicProvider` error path** — `ProviderException::__construct()` was being called with positional arguments in the wrong order; arg 5 is `$retryable (bool)` but was receiving a `\Throwable`. Any Anthropic 4xx/5xx response crashed with a TypeError *inside* the error handler, masking the original API error. Fixed via named arguments (`message:`, `provider:`, `statusCode:`, `responseBody:`, `previous:`)
- **`CredentialStore` on Windows** — `HOME` is empty on Windows, so the store silently wrote to a relative-invalid path and `auth status` always reported "No stored credentials". Falls back to `USERPROFILE`
- **`AgentFactory::createHarnessLoop()`** — called `$agent->streamPrompt($prompt, $messages)` which doesn't exist. Replaced with `$agent->stream($prompt)`
- **`AgentFactory::runOneShot()`** — tried to subscript `AgentResult` as if it were an array ("Cannot use object of type SuperAgent\AgentResult as array"). Now maps via `->text()` / `->totalCostUsd` / `->turns()` / `->totalUsage()`

### Security

- **AES-256-GCM at-rest encryption** for every file under `~/.superagent/credentials/` (authenticated: tamper ⇒ decrypt-fail with a clear error). GCM nonce is unique per write; ciphertext encoded as `SAENC1:base64(...)`. See "Credential encryption at rest" in the Added section above for key resolution + threat model
- **No ciphertext logging** — errors from the cipher never include the raw blob or key material
- Credential files (+ `.key`) written with mode **`0600`** via temp-file + atomic rename. OAuth refresh tokens never leave the machine

### Tests

Full unit suite: **1967 tests, 5445 assertions, 0 failures**. New tests added in v0.8.6:

- `tests/Unit/CredentialCipherTest.php` (14) — round-trip, tamper detection (GCM tag), truncation, nonce uniqueness, key persistence, `SUPERAGENT_CREDENTIAL_KEY` env override (hex / base64 / too-short), key-file `0600` perms on Unix
- `tests/Unit/CredentialStoreEncryptionTest.php` (14) — ciphertext-on-disk, round-trip, legacy plaintext read, legacy-plaintext auto-migration on next write, tamper raises `AuthenticationException`, delete-provider / delete-key, `listProviders`, encryption-disabled escape hatch (parameter + env var)
- `tests/Unit/ClaudeCodeCredentialsTest.php` (10) — parsing: happy path, missing optional fields, missing access_token, missing block, invalid JSON; expiry arithmetic (past / skew / future / missing)
- `tests/Unit/CodexCredentialsTest.php` (13) — OAuth vs API-key modes, OAuth wins when both present, invalid JSON; JWT `exp` decoding (past / skew / valid / no-exp / empty-token / malformed)
- `tests/Unit/AnthropicProviderOAuthTest.php` (12) — header swap (Bearer + `anthropic-beta`, no `x-api-key`), required-config validation, `auth_mode` inference, legacy model rewrite under OAuth, modern model untouched, system-prompt identity-block injection (with / without user prompt / no-duplication when already prefixed), custom `anthropic_beta` override
- `tests/Unit/OpenAIProviderOAuthTest.php` (8) — Bearer from access_token, `chatgpt-account-id` header (present / absent), api_key fallback, required-config validation, organization header preserved under OAuth
- `tests/Unit/CLI/SuperAgentApplicationParseTest.php` (16) — sub-command routing (`init` / `chat` / `auth` / `login`), bare `login` → `auth login` rewrite, all flags (`-m/--model`, `-p/--provider`, `--max-turns`, `-s/--system-prompt`, `--json`, `--no-rich` / `--verbose-thinking` / `--no-thinking` / `--plain`), unknown-flag tolerance, empty argv
- `tests/Unit/CLI/CommandRouterModelPickerTest.php` (17) — numbered catalog (all 4 providers), active-model star, numeric / id selection, out-of-range, provider inference from model prefix, explicit provider wins over prefix, `/help` / `/status` / `/cost` / `/quit` / `/clear` / `register()` custom command / `isCommand()`
- `tests/Unit/CLI/AgentFactoryAuthTest.php` (7) — OAuth resolution (Anthropic), api_key resolution (OpenAI), `account_id` forwarding, malformed entries, unknown provider, oauth-without-token

### Notes

- **Official OAuth client reuse**: this feature reads Claude Code / Codex's locally-stored OAuth credentials — it does *not* run its own OAuth flow. Anthropic and OpenAI don't publish third-party OAuth client_ids, so there is no sanctioned way to obtain new tokens from a third-party CLI. Token refresh uses the client_ids Claude Code / Codex themselves ship with. Risks and ToS implications are the user's responsibility
- **Model constraints under OAuth**: Claude Code subscription tokens only authorize current-generation models. `claude-3-5-sonnet-20241022` (and older) return HTTP 429 with an obfuscated `rate_limit_error` body. The provider silently rewrites to `claude-opus-4-5`; explicit `-m claude-sonnet-4-5` etc. continue to work
- **System prompt requirement**: Anthropic's OAuth endpoint rejects any request whose first system block isn't the literal Claude Code identity string. The provider injects this automatically; your caller-supplied system prompt is preserved as a second block immediately after
- **CLI + Laravel mode parity**: when run inside a Laravel project, the CLI uses the project's own `config()`, storage paths, and service container. Plugins, custom providers, Guardrails files, MemoryPalace storage all resolve through the host app. Outside a Laravel project, the standalone `Foundation\Application` provides the minimum needed to run the same code paths

## [0.8.5] - 2026-04-14

### 🧠 Summary

**Memory Palace**: a MemPalace-inspired hierarchical memory module (`src/Memory/Palace/`) that plugs into the existing `MemoryProviderManager` as an external provider. Wings (people / projects / agents) → Halls (memory-type corridors) → Rooms (topics) → Drawers (raw verbatim content). Adds a 4-layer memory stack with wake-up, temporal knowledge-graph triples with validity windows, per-agent diaries, near-duplicate detection, and a KG-backed fact checker. Enabled by default; zero breaking changes to the existing `MemoryStorage` / `MEMORY.md` flow. +6 focused palace tests; 1851 unit tests pass, 0 failures.

### Added

#### Memory Palace — Core (`src/Memory/Palace/`)
- **Value objects**: `Hall` (5 halls: facts / events / discoveries / preferences / advice), `WingType`, `Wing`, `Room`, `Drawer` (raw verbatim with content-hash + optional embedding), `Closet` (summary pointer), `Tunnel` (cross-wing link)
- **`PalaceStorage`** — hierarchical on-disk layout: `{memory}/palace/wings/{slug}/halls/{hall}/rooms/{room}/drawers/*.md`. Embeddings stored as `.emb` sidecar files. Frontmatter + markdown for drawers; JSON for wings / rooms / closets / tunnels
- **`PalaceGraph`** — derived room index; auto-creates a `Tunnel` every time the same room slug appears in a second wing (same-topic-across-contexts detection). Explicit tunnels supported too (`createTunnel()`)
- **`WingDetector`** — keyword-scoring wing routing with type-priority tiebreak (project > person > agent > topic > general); synthesises `wing_general` as fallback
- **`PalaceRetriever`** — hybrid scoring: keyword overlap + cosine similarity (opt-in) + recency decay + access-count boost. Wing / hall / room metadata filters. Optional tunnel-following at 15% penalty. Uses a generator to stream drawers without loading everything in memory

#### Memory Palace — Layers (`src/Memory/Palace/Layers/`)
- **`MemoryLayer`** enum: L0 Identity (~50 tok, always loaded), L1 Critical Facts (~120 tok, always loaded), L2 Room Recall (on demand), L3 Deep Search (on demand)
- **`LayerManager`** — `wakeUp($wing)` emits L0 + L1 + scoped room briefs; `recallRooms($hint)` for L2; `deepSearch($query, $filters)` delegates to the retriever for L3

#### Memory Palace — Integrations
- **`PalaceMemoryProvider`** implements `MemoryProviderInterface` — hooks into `MemoryProviderManager` as an external provider. `onTurnStart` emits wake-up once per session plus top recalled drawers. `onTurnEnd` files the assistant response as a drawer under auto-detected (wing, hall, room). `onPreCompress` flushes about-to-be-lost messages. All writes run through dedup when enabled
- **`PalaceFactory` + `PalaceBundle`** — one-call assembly from `config/superagent.php` (`palace.*`)
- **`AgentDiary`** (`Diary/AgentDiary.php`) — per-agent dedicated wing of type AGENT with a `hall_events/diary` room. `write()` / `read()` / `summary()`. Each specialist agent (reviewer, architect, ops, …) keeps its own history separate from shared memory
- **`FactChecker`** — KG-backed contradiction detection with 3 severities: `attribution_conflict`, `stale`, `unsupported`. No LLM call
- **`MemoryDeduplicator`** — content-hash exact match + 5-gram Jaccard shingle overlap (default threshold 0.85). Scoped room-locally by default because context matters

#### Temporal Knowledge Graph (`src/KnowledgeGraph/`)
- `KnowledgeEdge` gained `validFrom` / `validUntil` fields + `isValidAt($asOf)` / `isInvalidated()`. Fields default empty — **fully backward compatible**
- `KnowledgeGraph` gained `addTriple($subject, $relation, $object, validFrom, validUntil)`, `invalidate($s, $r, $o, $endedAt)`, `queryEntity($entity, $asOf)`, and `timeline($entity)`
- New enum cases: `NodeType::ENTITY`, `EdgeType::RELATES_TO` — used for generic triples where the verb is stored in `metadata["relation"]`

#### Wake-Up CLI (`src/Console/Commands/WakeUpCommand.php`)
- `php artisan superagent:wake-up [--wing=] [--search=] [--limit=5] [--stats]`
- Loads L0 + L1 (~600–900 tokens) and optionally runs a drawer search scoped to a wing. Designed to bootstrap external AI sessions without full-memory loads

#### Config (`config/superagent.php`)
- New `palace` block:
  - `enabled` (default **true**, env `SUPERAGENT_PALACE_ENABLED`)
  - `base_path` (env `SUPERAGENT_PALACE_PATH`; default `{memory_path}/palace`)
  - `default_wing` (env `SUPERAGENT_PALACE_DEFAULT_WING`)
  - `vector.enabled` + `vector.embed_fn` — opt-in semantic scoring; works fully offline when disabled
  - `dedup.enabled` + `dedup.threshold` (default 0.85)
  - `scoring` weights: `keyword`, `vector`, `recency`, `access` (individually tunable)

### Changed

#### `SuperAgentServiceProvider`
- `MemoryProviderManager` singleton now auto-attaches `PalaceMemoryProvider` as the external provider when `palace.enabled=true`. Builtin `MemoryProvider` (MEMORY.md) remains the primary — palace runs alongside, not in place of
- `WakeUpCommand` registered in `$this->commands([...])`

### Notes / Explicitly Not Included

- **AAAK dialect skipped**: MemPalace's own README states AAAK currently regresses 12.4 points on LongMemEval vs raw mode (84.2% vs 96.6%). SuperAgent's palace uses raw verbatim storage — the source of the 96.6% headline number — without the lossy compression layer
- **No backward-compatibility break**: legacy `MemoryStorage` + `MEMORY.md` + `AutoDreamConsolidator` flow is untouched and remains the builtin provider

### Tests

- `tests/Unit/Memory/PalaceTest.php` — 6 focused tests covering: storage round-trip, cross-wing auto-tunnel creation, wing-scoped retrieval, near-duplicate detection, agent diary read/write, temporal KG invalidation with `asOf` queries
- Full unit suite: 1851 tests, 5234 assertions, 0 failures (14 Memory tests, all green)

## [0.8.2] - 2026-04-11

### 🚀 Summary

Multi-agent collaboration pipeline with true parallel execution, smart task-to-model routing, cross-phase context sharing, and resilient retry. 4 new subsystems, 3 bug fixes, 48 new tests. Full suite: 1945 tests, 5729 assertions, 0 failures.

### Added

#### Collaboration Pipeline (`src/Coordinator/CollaborationPipeline.php`)
- Phased multi-agent orchestration with topological dependency sort (DAG)
- Within-phase parallel execution via ProcessBackend (OS processes) or InProcessBackend (Fibers)
- 4 failure strategies: `FAIL_FAST`, `CONTINUE`, `RETRY`, `FALLBACK`
- Pipeline-level defaults cascade to phases: provider config, retry policy, auto-routing
- Event listeners with 8 lifecycle hooks: pipeline/phase start/complete/failed/skipped/retry, agent spawned/complete
- Conditional phase execution via `when(callable)` — skip phases based on prior results

#### Smart Task Router (`src/Coordinator/TaskRouter.php`)
- Automatic task-to-model routing based on prompt analysis via `TaskAnalyzer`
- 3-tier model system: Power (Opus), Balance (Sonnet), Speed (Haiku)
- 10 task types routed to optimal tiers: synthesis/coordination → Tier 1, code/debug/analysis → Tier 2, research/test/chat → Tier 3
- Complexity overrides: very_complex code → Tier 1 (promote), simple analysis → Tier 3 (demote)
- `TaskRouteResult` value object with `toProviderConfig()` for pipeline integration
- `withAutoRouting()` on phase and pipeline — opt-in, explicit per-agent overrides always win
- Configurable tier models: swap Anthropic defaults for OpenAI, Ollama, or custom providers

#### Phase Context Injection (`src/Coordinator/PhaseContextInjector.php`)
- Automatic cross-phase context sharing: phase N agents see summaries from phases 1..N-1
- Structured `<prior-phase-results>` XML block appended to agent system prompts
- Per-phase token budget (`maxSummaryTokens`, default 2000) and total cap (`maxTotalTokens`, default 8000)
- Two strategies: `summary` (default, extracts first 500 chars) and `full`
- Smart truncation at word boundaries with `...` indicator
- Failed phases include error messages in context
- Enabled by default; opt-out via `$phase->withoutContextInjection()`

#### Provider Configuration (`src/Coordinator/AgentProviderConfig.php`)
- 3 collaboration patterns: `sameProvider` (shared credentials), `crossProvider` (mix providers), `withFallbackChain` (ordered failover)
- Credential rotation via `CredentialPool` integration — different API keys per parallel agent
- `toSpawnConfig()` for process-based execution, `resolve()` for in-process providers
- Per-credential reporting: `reportSuccess()`, `reportRateLimit()`, `reportError()`

#### Agent Retry Policy (`src/Coordinator/AgentRetryPolicy.php`)
- Per-agent retry with 4 backoff strategies: `none`, `fixed`, `linear`, `exponential` (with 0-25% jitter)
- Error classification: auth (401/403, not retryable), rate_limit (429, rotate credential), server (5xx, retryable), network (timeout/connection, retryable)
- Credential rotation on rate limit: `shouldRotateCredential()` triggers pool rotation
- Provider fallback on persistent failure: `shouldSwitchProvider()` + ordered fallback list
- Factory presets: `default()` (3 attempts, exponential), `aggressive()` (5 attempts), `none()`, `crossProvider()`

#### Parallel Phase Executor (`src/Coordinator/ParallelPhaseExecutor.php`)
- 3 execution modes: ProcessBackend (true OS parallelism), InProcessBackend (Fibers), Sequential (with retry)
- Post-completion retry loop for ProcessBackend/Fiber failures — batch-parallel first, then retry failures individually
- Context injection and provider config in all 3 execution paths
- Multi-listener support: all registered listeners receive all events (was: only first listener)
- Retry log for observability: per-agent attempt history with error classification

#### Phase Worker (`bin/phase-worker.php`)
- Out-of-process phase worker with full retry, credential rotation, and provider fallback
- Per-agent retry policy override via JSON config
- NDJSON progress events on stderr: agent_start, agent_retry, agent_provider_switch, agent_complete
- Timeout enforcement per phase

### Changed

#### ProcessBackend Polling (`src/Swarm/Backends/ProcessBackend.php`)
- `waitAll()` now uses `stream_select()` on Linux/macOS for event-driven I/O (200ms cycle)
- Falls back to `usleep(50ms)` polling on Windows where `stream_select()` on proc_open pipes is unreliable
- Extracted `allAgentsDone()` helper for readability

#### AgentMailbox Write Buffering (`src/Swarm/AgentMailbox.php`)
- Writes buffered in memory, flushed to disk every 10 messages (configurable `$flushInterval`)
- Eliminates O(n²) I/O from read-all → append → write-all pattern on every message
- `flush()` method for explicit durability; `__destruct()` auto-flushes on shutdown
- `consumeMessages()` flushes dirty state before reading for consistency

#### Task Types Extended (`src/CostPrediction/TaskProfile.php`, `TaskAnalyzer.php`)
- 3 new task type constants: `TYPE_SYNTHESIS`, `TYPE_RESEARCH`, `TYPE_COORDINATION`
- Detection patterns: synthesize/combine/consolidate, research/investigate/explore, coordinate/orchestrate/delegate

### Fixed

#### SQLite Session Ordering (`src/Session/SqliteSessionStorage.php`)
- `loadLatest()` now uses `ORDER BY updated_at DESC, rowid DESC` as tiebreaker
- Previously: sessions saved within the same second (due to `date('c')` second-level precision) had non-deterministic ordering
- Fix ensures the most recently inserted session wins on timestamp ties

#### WebSearch Fallback Assertion (`tests/Unit/Phase1ToolsTest.php`)
- `testWebSearchToolMocked` now accepts both failure (no network) and success (DuckDuckGo fallback) outcomes
- Previously: asserted `isSuccess() === false` unconditionally, but DuckDuckGo HTML fallback can succeed when internet is available

#### Undefined Variable in Retry (`src/Coordinator/ParallelPhaseExecutor.php`)
- `$agentConfig` initialized to `[]` before try block in `executeAgentWithRetry()`
- Previously: if `buildAgentConfig()` threw, the catch block accessed undefined `$agentConfig`

### Tests

- **New test classes**: `TaskRouterTest` (26 tests), `PhaseContextInjectorTest` (12 tests)
- **Extended**: `CollaborationPipelineTest` (+10 tests for context injection, auto-routing, new task types)
- **Total new tests**: 48 (across 3 test files)
- **Full suite: 1945 tests, 5729 assertions, 0 failures**

## [0.8.1] - 2026-04-08

### Added

#### Middleware Pipeline (`src/Middleware/`)
- Composable onion-model middleware pipeline for LLM requests (`MiddlewarePipeline`)
- `MiddlewareInterface` with priority-based ordering and named identification
- `MiddlewareContext` / `MiddlewareResult` value objects for type-safe data flow
- Built-in middleware: `RateLimitMiddleware` (token-bucket), `RetryMiddleware` (exponential backoff + jitter), `CostTrackingMiddleware` (budget enforcement), `LoggingMiddleware` (structured request/response logging), `GuardrailMiddleware` (input/output validators)
- Registered as singleton in ServiceProvider, configurable via `config.middleware`

#### Structured Output (`src/Providers/ResponseFormat.php`)
- `ResponseFormat` value object for forcing LLM JSON output
- Supports: `text()`, `json()`, `jsonSchema(schema, name)` modes
- Provider-specific format conversion: `toAnthropicFormat()`, `toOpenAIFormat()`
- Passable via provider `$options['response_format']`

#### Per-Tool Result Cache (`src/Tools/ToolResultCache.php`)
- In-memory cache with TTL expiration for read-only tool results
- Key generation: tool name + sorted input hash (order-independent)
- `invalidate(toolName)` and `invalidateByPath(path)` for targeted cache clearing
- Error results never cached; LRU eviction at capacity
- Statistics: hit/miss counts and hit rate
- Config: `optimization.tool_cache.enabled`, `default_ttl`, `max_entries`

### Changed

#### Enhanced Exception Hierarchy (`src/Exceptions/`)
- `SuperAgentException` now carries `context` array and `isRetryable()` / `toArray()` methods
- `ProviderException` gains `retryable`, `retryAfterSeconds` fields and `fromHttpStatus()` factory
- `ToolException` gains `toolInput` array for debugging context
- New: `BudgetExceededException`, `ContextOverflowException`, `ValidationException`, `RateLimitException`
- All exceptions serialize to structured arrays for telemetry

#### Proactive Context Compression (`src/Optimization/ContextCompression/ContextCompressor.php`)
- New `compressIfNeeded()` — auto-checks token budget and compresses only when exceeded
- New `estimateTokenCount()`, `getTargetTokenBudget()`, `getCompressionStats()` public methods
- Designed for per-message-add integration (proactive vs batch)

#### Plugin System Extension (`src/Plugins/`)
- `PluginInterface` now requires `middleware()` and `providers()` methods
- Plugins can register middleware into the pipeline and LLM provider drivers
- `PluginManager::collectMiddleware()`, `registerMiddleware()`, `registerProviders()`

## [0.8.0] - 2026-04-08

### 🚀 Summary

Hermes-agent inspired architecture upgrade — 9 new subsystems ported from hermes-agent patterns (SQLite session storage with FTS5, unified context compression, prompt injection detection, credential pool, query complexity routing, path-level parallel write conflict detection, memory provider interface, skill progressive disclosure, safe stdio writer), plus 10 P1/P2 backlog items resolved (CredentialPool→ProviderRegistry integration, PromptInjectionDetector→SystemPromptBuilder integration, batched FileSnapshotManager I/O, AutoDreamConsolidator memory bounds, BashSecurityValidator decomposition into SecurityCheckChain, ReplayStore JSON schema validation, Mermaid architecture diagram, PromptHook $ARGUMENTS sanitization, SQLite encryption at rest, Vector + Episodic MemoryProvider implementations), and 18 pre-existing test failures fixed. 1687 tests, 4713 assertions, 0 errors, 0 failures.

### Added

#### SQLite Session Storage + FTS5 Search (`src/Session/SqliteSessionStorage.php`)
- SQLite WAL mode backend for concurrent read/write safety, replacing JSON file-per-session for search use cases
- FTS5 full-text search across all session messages with `porter unicode61` tokenizer
- Random-jitter retry (20-150ms) on lock contention to break convoy effect
- Passive WAL checkpointing every 50 writes to prevent unbounded growth
- Schema versioning with forward migrations (`PRAGMA user_version`)
- `SessionManager::search()` — new cross-session full-text search API
- Dual-write: saves to both file (backward compat) and SQLite (search)
- Config: uses same `persistence.sessions` settings

#### Unified Context Compression (`src/Optimization/ContextCompression/ContextCompressor.php`)
- 4-phase hierarchical compression: prune old tool results → protect head/tail → LLM summarize middle → iterative summary updates
- Token-budget tail protection (configurable, default 8000 tokens) instead of fixed message count
- Structured summary template with 5 sections: Goal, Progress, Key Decisions, Current State, Next Steps
- Iterative summary updates across multiple compressions (preserves info across compactions)
- Cheap pre-pass: truncates old tool results before expensive LLM summarization
- Config: `optimization.context_compression` (`enabled`, `tail_budget_tokens`, `max_tool_result_length`, `preserve_head_messages`, `target_token_budget`)

#### Prompt Injection Detection (`src/Guardrails/PromptInjectionDetector.php`)
- Pattern-based detection for 7 threat categories: instruction override, system prompt extraction, data exfiltration, role confusion, invisible Unicode, hidden HTML content, encoding evasion
- 4 severity levels: low, medium, high, critical
- `scan()` for text, `scanFile()` for context files, `scanFiles()` for batch scanning
- `sanitizeInvisible()` removes zero-width characters, bidirectional overrides, tag characters
- `PromptInjectionResult` with severity filtering, category enumeration, human-readable summary
- Integrates with GuardrailsEngine for policy enforcement

#### Credential Pool (`src/Providers/CredentialPool.php`)
- Multi-credential failover for same provider with per-credential status tracking (ok, exhausted, cooldown)
- 4 rotation strategies: `fill_first`, `round_robin`, `random`, `least_used`
- Automatic cooldown: 1h for rate limits (429), 24h for other errors (configurable)
- `reportSuccess()`, `reportRateLimit()`, `reportError()`, `reportExhausted()` lifecycle methods
- `getStats()` per-provider health dashboard
- Config: `credential_pool` with per-provider `strategy`, `keys`, `cooldown_429`, `cooldown_error`

#### Query Complexity Router (`src/Optimization/QueryComplexityRouter.php`)
- Content-based model routing: analyzes query text for complexity indicators
- Detects code content (fenced blocks, declarations, URLs, operators), complexity keywords (debug, refactor, implement, architecture), multi-step instructions
- Simple queries (short, no code, no keywords) auto-route to fast model
- Conservative: complex queries always stay on primary model
- Complements existing `ModelRouter` (which routes based on consecutive tool-call turns)
- Config: `optimization.query_complexity_routing` (`enabled`, `fast_model`, `max_simple_chars`, `max_simple_words`, `max_simple_newlines`)

#### Path-Level Parallel Write Conflict Detection (`src/Performance/ParallelToolExecutor.php`)
- Upgraded `classify()` to detect path-level write conflicts instead of simple read-only check
- Write tools targeting different paths can now run in parallel (was: all writes sequential)
- Write tools targeting overlapping paths (same file or parent/child) forced sequential
- Destructive bash command detection via regex patterns (rm -rf, git push/reset, DROP TABLE, etc.)
- Path extraction from tool input (`file_path`, `path`) and bash commands (redirect, tee)
- Path normalization for cross-platform comparison

#### Memory Provider Interface (`src/Memory/Contracts/MemoryProviderInterface.php`)
- Pluggable memory provider contract with 10 lifecycle hooks: `initialize`, `onTurnStart`, `onTurnEnd`, `onPreCompress`, `onSessionEnd`, `onMemoryWrite`, `search`, `isReady`, `shutdown`
- `MemoryProviderManager`: orchestrates builtin + at most one external provider
- `BuiltinMemoryProvider`: default implementation backed by existing MEMORY.md storage
- Context injection wrapped in `<recalled-memory>` XML tags to prevent prompt confusion
- External provider errors isolated — never crash the agent
- Search results merged across providers, sorted by relevance

#### Skill Progressive Disclosure (`src/Tools/Builtin/SkillCatalogTool.php`)
- Two-phase skill loading to reduce upfront token cost
- Phase 1 (`list`): returns metadata only — name, description, tags, version
- Phase 2 (`view`): loads full instructions + linked templates + references on demand
- `search` action for keyword-based skill discovery
- YAML frontmatter parsing for SKILL.md files (agentskills.io compatible)
- Auto-discovers skills from `./skills/`, `./.skills/`, `./src/skills/`, `./resources/skills/`

#### Safe Stream Writer (`src/Output/SafeStreamWriter.php`)
- Broken pipe protection for daemon/container/headless scenarios
- `write()` / `writeln()` / `flush()` silently catch `fwrite` errors
- Tracks broken state to skip subsequent write attempts
- Static factories: `SafeStreamWriter::stdout()`, `SafeStreamWriter::stderr()`

#### CredentialPool → ProviderRegistry Integration
- `ProviderRegistry::setCredentialPool()` — pool auto-injects rotated keys into `create()` calls
- `reportSuccess()`, `reportRateLimit()`, `reportError()` convenience methods for lifecycle tracking
- ServiceProvider auto-wires pool on boot when `credential_pool` config is non-empty

#### PromptInjectionDetector → SystemPromptBuilder Integration
- `SystemPromptBuilder::withContextFiles()` — auto-scans context files (CLAUDE.md, .cursorrules, etc.) before inclusion
- Critical/high threat files excluded entirely with warning injected into prompt
- Medium threat files included with invisible Unicode sanitized
- `getDetectedThreats()` returns all scan results for inspection

#### Batched FileSnapshotManager I/O (`src/FileHistory/FileSnapshotManager.php`)
- `createSnapshot()` now batches disk writes (default batch size: 5)
- `flushPendingSnapshots()` flushes on batch threshold, `__destruct`, or before any `loadSnapshot()` read
- `setBatchSize()` for configurable trade-off between performance and crash safety

#### AutoDreamConsolidator Memory Bounds (`src/Memory/AutoDreamConsolidator.php`)
- `gather()` phase capped at 500 entries with warning log on limit hit
- `consolidate()` phase capped at 1000 total memories, skips excess with warning

#### SecurityCheckChain — BashSecurityValidator Decomposition (`src/Permissions/`)
- `SecurityCheck` interface: `getCheckId()`, `getName()`, `check(ValidationContext): ?SecurityCheckResult`
- `SecurityCheckChain`: composable chain with `add()`, `insertAt()`, `disableById()`, `disableByName()`, `validate()`
- `LegacyValidatorCheck`: adapter wrapping existing 23-check BashSecurityValidator for backward compat
- `SecurityCheckChain::fromValidator()` static factory for zero-migration upgrade path

#### ReplayStore JSON Schema Validation (`src/Replay/ReplayStore.php`)
- `validateEventSchema()` checks required fields (`step`, `type`, `agent_id`, `timestamp`, `duration_ms`)
- Validates event type against `ReplayEvent::TYPE_*` constants
- Validates value types and ranges (non-negative step/duration, non-empty agent_id)
- Malformed events logged with `[SuperAgent]` prefix and skipped (no crash)

#### PromptHook $ARGUMENTS Sanitization (`src/Hooks/PromptHook.php`)
- `sanitizeArguments()` filters instruction override patterns, system prompt markers (`[SYSTEM]`, `<|system|>`), invisible Unicode before LLM prompt injection
- Prevents adversarial tool inputs from manipulating PromptHook validation

#### SQLite Encryption at Rest (`src/Session/SqliteSessionStorage.php`)
- Optional `$encryptionKey` constructor parameter
- Applies `PRAGMA key` for SQLCipher-compatible transparent encryption
- Graceful: no encryption when key is null (default)

#### Vector Memory Provider (`src/Memory/Providers/VectorMemoryProvider.php`)
- Embedding-based semantic search via injectable `$embedFn` callable
- Cosine similarity matching with configurable threshold (default 0.7)
- LRU eviction at configurable max entries (default 10,000)
- Atomic JSON persistence with auto-flush on shutdown/session end
- `onTurnStart()` auto-retrieves top-3 relevant memories

#### Episodic Memory Provider (`src/Memory/Providers/EpisodicMemoryProvider.php`)
- Temporal episode storage with structured events, context, and outcome tracking
- Keyword + recency-boost scoring (30-day decay)
- Auto-creates episodes from compressed messages (`onPreCompress`) and session end
- Relative time formatting ("5m ago", "2h ago", "3d ago")
- Max 500 episodes with oldest-first eviction

#### Architecture Diagram (`docs/ARCHITECTURE.md`)
- Mermaid dependency graph with 80+ nodes across 12 subsystem categories
- Data flow sequence diagram (User → Agent → QueryEngine → Provider → Tools)
- Subsystem counts table (91 directories, 496 files, ~81K lines)
- Key design decisions documentation

### Fixed

#### Source Code Fixes (7 files)
- `PluginManager::loadConfiguration()` — wrapped `config()` call in try/catch for non-Laravel environments
- `AgentPerformanceProfiler::getCpuUsage()` — guarded `sys_getloadavg()` with `function_exists()` for Windows compatibility
- `AgentDependencyManager::getExecutionStages()` — include root dependency nodes (not just registered dependents) in execution stage calculation
- `DistributedBackend::spawn()` — removed invalid `metadata` named parameter from `AgentSpawnResult` constructor
- `BackendType` enum — added missing `DISTRIBUTED = 'distributed'` case
- `AgentSpawnConfig` — added `toArray()` method for cross-process/network serialization

#### Test Fixes (18 failures → 0)
- `ConfigTest::testHotReload*` (3) — PluginManager config safety
- `EnhancementsTest::testWebSocket` — skip when Ratchet not installed
- `EnhancementsTest::testProfiler/FullIntegration` (2) — Windows `sys_getloadavg()` guard + check progress before completion
- `EnhancementsTest::testDependencyManager` — fixed root node inclusion in execution stages
- `EnhancementsTest::testDistributedBackend` — account for localhost fallback node, fix missing enum + toArray + metadata
- `AgentProviderResolutionTest` — adapt to ModelResolver auto-upgrade behavior
- `AuthTest::testFilePermissions` — skip on Windows (no Unix permissions)
- `BuiltinToolsTest::bash_timeout/working_directory` (2) — cross-platform commands
- `MessageTest::test_usage` — correct totalTokens to include cache tokens (180, not 150)
- `Phase1ToolsTest::testWebSearch` — accept WebFetch fallback error message
- `Phase7SwarmTest::testAgent*` (2) — graceful handling when LLM provider unavailable
- `ProcessBackendTest::testKillAgent` — skip on Windows
- `WorktreeManagerTest::testSymlinks` — skip on Windows (requires admin)

### Changed
- `SuperAgentServiceProvider` — registers 5 new singletons: `PromptInjectionDetector`, `CredentialPool`, `QueryComplexityRouter`, `ContextCompressor`, `MemoryProviderManager`. CredentialPool auto-wires into ProviderRegistry
- `ProviderRegistry` — integrated CredentialPool for automatic multi-key rotation on `create()`. Added `setCredentialPool()`, `reportSuccess()`, `reportRateLimit()`, `reportError()`
- `SystemPromptBuilder` — integrated PromptInjectionDetector via `withContextFiles()`. Auto-scans and filters context files by threat severity
- `FileSnapshotManager` — batched disk writes (default batch size 5) with auto-flush on read/destruct
- `AutoDreamConsolidator` — memory bounds: 500 entries in gather, 1000 in consolidate
- `ReplayStore::load()` — JSON schema validation for replay events, malformed entries skipped
- `PromptHook::execute()` — $ARGUMENTS sanitized against injection before LLM prompt
- `config/superagent.php` — added 3 new config sections: `credential_pool`, `optimization.context_compression`, `optimization.query_complexity_routing`
- `SessionManager` — integrated SQLite backend with dual-write and `search()` method
- `ParallelToolExecutor::classify()` — upgraded from simple read-only check to path-aware conflict detection

### Tests
- 8 new test classes, 74 new tests, 113+ new assertions
- `SqliteSessionStorageTest` (12 tests) — CRUD, FTS5 search, pruning, count
- `PromptInjectionDetectorTest` (11 tests) — all 7 threat categories, sanitization, severity filtering
- `CredentialPoolTest` (10 tests) — rotation strategies, cooldown, failover, config loading
- `QueryComplexityRouterTest` (9 tests) — simple/complex routing, code detection, multi-step
- `ContextCompressorTest` (5 tests) — phases, summarizer integration, iterative summary
- `ParallelToolPathConflictTest` (8 tests) — path conflicts, destructive commands, parallel writes
- `MemoryProviderManagerTest` (8 tests) — lifecycle dispatch, error isolation, search merging
- `SafeStreamWriterTest` (8 tests) — broken pipe, null stream, factory methods
- Full suite: **1687 tests, 4713 assertions, 0 errors, 0 failures**

## [0.7.9] - 2026-04-07

### 🚀 Summary

Dependency injection & architecture hardening — replaced 19 getInstance() singletons with constructor injection (25 call sites updated), extracted static state from 14 built-in tools into injectable ToolStateManager, decomposed SessionManager into 3 focused classes, added process concurrency limits to ParallelToolExecutor, and added 63 new unit tests for v0.7.6 features. 170 tests passing, 661 assertions.

### Changed

#### Singleton → Constructor Injection (19 classes, 25 call sites)
- Made constructors `public` (was `private`) on all 19 singleton classes: `AgentManager`, `TaskManager`, `PluginManager`, `SkillManager`, `MCPManager`, `MCPBridge`, `ParallelAgentCoordinator`, `BackendRegistry`, `AgentTemplateManager`, `CostTracker`, `EventDispatcher`, `MetricsCollector`, `StructuredLogger`, `SimpleTracingManager`, `TracingManager`, `FileSnapshotManager`, `GitAttribution`, `SensitiveFileProtection`, `UndoRedoManager`
- Marked `getInstance()` as `@deprecated` on all 19 classes (kept for backward compatibility)
- Updated 25 call sites to accept dependencies via nullable constructor parameters with `getInstance()` fallback: `AutoModeAgent`, `HotReload`, `ParallelAgentDisplay`, `ErrorRecoveryManager`, `HarnessLoop`, `MCPManager`, `DistributedBackend`, `InProcessBackend`, `ProcessBackend`, `AgentTool`, `ListMcpResourcesTool`, `TaskCreateTool`, `TaskGetTool`, `TaskUpdateTool`, and 7 Swarm subsystem classes

#### ToolStateManager — Static State Extraction (14 tools)
- New `ToolStateManager` (`src/Tools/ToolStateManager.php`): centralized injectable state container with bucket-based storage, auto-increment IDs, collection helpers, and per-tool reset
- Added `state()` accessor to `Tool` base class with auto-fallback to local instance
- Refactored 14 tool classes to replace `private static` properties with `ToolStateManager`: `AskUserQuestionTool`, `TodoWriteTool`, `MonitorTool`, `SkillTool`, `TerminalCaptureTool`, `REPLTool`, `WorkflowTool`, `BriefTool`, `ConfigTool`, `SnipTool`, `EnterPlanModeTool`, `VerifyPlanExecutionTool`, `ToolSearchTool`
- Tools with external static APIs (`EnterPlanModeTool`, `VerifyPlanExecutionTool`, `ToolSearchTool`) use shared static `ToolStateManager` injectable via `setSharedStateManager()`

#### SessionManager Decomposition
- New `SessionStorage` (`src/Session/SessionStorage.php`): atomic file I/O (`atomicWrite`, `readSnapshot`), directory scanning (`scanSessionFiles`, `getProjectSubdirs`), path resolution (`sanitizeId`, `sessionFilePath`, `ensureDirectory`)
- New `SessionPruner` (`src/Session/SessionPruner.php`): age-based + count-based pruning logic (`prune`, `maybePrune`, `pruneDir`)
- `SessionManager` now delegates storage and pruning to extracted classes; reduced from monolithic 631-line class to focused orchestrator
- Added `getStorage()` and `getPruner()` accessors for direct sub-component access

#### Process Concurrency Limit
- `ParallelToolExecutor::executeProcessParallel()` now processes tool blocks in batches of `$maxParallel` (default 5) instead of spawning one OS process per tool block with no limit

### Added

#### Unit Tests for v0.7.6 Features (63 tests, 182 assertions)
- `tests/Unit/Fork/ForkTest.php` — 20 tests: branch lifecycle (pending → running → completed/failed), session creation, branch lookup, config merging, scorer strategies (costEfficiency, brevity, completeness, composite), result ranking, summary generation
- `tests/Unit/Debate/DebateTest.php` — 12 tests: DebateConfig fluent API and defaults, system prompt injection, DebateRound creation/summary/serialization, DebateResult cost breakdown and serialization
- `tests/Unit/CostPrediction/CostPredictionTest.php` — 18 tests: TaskAnalyzer type detection (6 types), complexity detection (keyword + length heuristic), tool detection, turn/token estimation scaling, TaskProfile multiplier, CostEstimate format/budget/model-switch/serialization
- `tests/Unit/Replay/ReplayTest.php` — 13 tests: ReplayEvent type checks and data access, fromArray roundtrip, ReplayRecorder all 5 event types, step counter, snapshot intervals, finalize

## [0.7.8] - 2026-04-06

### 🚀 Summary

Agent Harness mode + enterprise subsystems — 20 subsystems providing persistent background tasks, session save/resume, unified stream events, interactive REPL loop with slash commands, E2E scenario testing framework, auto-compaction, API retry middleware, iTerm2 visual debugging backend, plugin ecosystem, multi-channel messaging gateway, OAuth device code authentication, permission path rules, observable app state, hook hot-reloading, prompt/agent LLM hooks, backend protocol, and coordinator task notifications. All features default-off with parameter-overrides-config priority pattern. 628 new tests, 1653 assertions.

### Added

#### Persistent Task Manager (`src/Tasks/PersistentTaskManager.php`)
- File-backed `TaskManager` subclass: JSON index (`tasks.json`) + per-task output logs (`{id}.log`)
- `appendOutput()` / `readOutput()` for task output streaming with tail truncation
- `watchProcess()` + `pollProcesses()` for non-blocking process lifecycle monitoring with generation counters
- `restoreIndex()` marks stale in-progress tasks as failed on restart
- Age-based `prune()` for completed task cleanup
- Atomic writes for crash safety

#### Session Manager (`src/Session/SessionManager.php`)
- Save/load/list/delete conversation snapshots to `~/.superagent/sessions/`
- `loadLatest()` with optional CWD filtering for project-scoped resume
- Auto-extracts summary from first user message (120 char max)
- Session ID path sanitization against directory traversal
- Count-based + age-based auto-pruning

#### Stream Event Architecture (`src/Harness/StreamEvent.php` + 8 event classes)
- Unified event hierarchy: `TextDeltaEvent`, `ThinkingDeltaEvent`, `TurnCompleteEvent`, `ToolStartedEvent`, `ToolCompletedEvent`, `CompactionEvent`, `StatusEvent`, `ErrorEvent`, `AgentCompleteEvent`
- `StreamEventEmitter` with multi-listener dispatch, subscribe/unsubscribe, optional history recording
- `toStreamingHandler()` bridge adapter — existing `QueryEngine` emits structured events without code changes

#### Harness REPL Loop (`src/Harness/HarnessLoop.php`)
- Interactive loop with `CommandRouter`: 10 built-in slash commands (`/help`, `/status`, `/tasks`, `/compact`, `/continue`, `/session`, `/clear`, `/model`, `/cost`, `/quit`)
- Control signal mechanism (`__QUIT__`, `__CLEAR__`, `__MODEL__:`, `__SESSION_LOAD__:`) decouples command handling from loop control
- Busy lock prevents concurrent prompt submission
- `hasPendingContinuation()` + `/continue` for interrupted tool loop recovery
- Auto-save session on exit; manual `/session save|load|list|delete`
- `restoreFromSnapshot()` for full conversation restore
- Custom command registration via `CommandRouter::register()`

#### Auto-Compactor (`src/Harness/AutoCompactor.php`)
- Two-tier compaction composable for the agentic loop:
  - Tier 1 (micro): truncate old `ToolResultMessage` content (no LLM call)
  - Tier 2 (full): delegate to `ContextManager` for LLM-based summarization
- Failure counter with `maxFailures` circuit breaker
- Emits `CompactionEvent` via `StreamEventEmitter`
- `maybeCompact()` designed to be called at each loop turn start

#### E2E Scenario Framework (`src/Harness/Scenario.php`, `ScenarioRunner.php`, `ScenarioResult.php`)
- `Scenario` immutable value object with fluent builder: name, prompt, requiredTools, expectedText, setup/validate closures, tags, maxTurns
- `ScenarioRunner`: temp workspace management, transparent tool-call tracking, 3-dimensional validation (required tools + expected text + custom closure)
- `runAll()` with tag filtering; `summary()` for pass/fail/error aggregation
- Workspace auto-cleanup (custom workspace preserved)

#### QueryEngine `continue_pending()` (`src/QueryEngine.php`)
- `hasPendingContinuation()` — checks if last message is `ToolResultMessage`
- `continuePending()` — resumes `runLoop()` without adding a new user message
- Extracted inner while-loop into shared `runLoop()` method
- New `getTurnCount()` public accessor

#### Worktree Manager (`src/Swarm/WorktreeManager.php`)
- Standalone git worktree lifecycle manager extracted from `ProcessBackend`
- Symlinks large directories (node_modules, vendor, .venv, etc.) to save space
- Metadata persistence (`{slug}.meta.json`) with restore and resume support
- `prune()` cleans stale metadata pointing to deleted directories
- Slug sanitization (`[a-zA-Z0-9._-]`, max length enforcement)

#### Tmux Backend (`src/Swarm/Backends/TmuxBackend.php`)
- New `BackendInterface` implementation: agents run in visible tmux panes
- `detect()` checks `$TMUX` env var + `which tmux`
- `spawn()` via `tmux split-window -h` with auto `select-layout tiled`
- `requestShutdown()` sends `Ctrl+C`; `kill()` removes pane
- Graceful fallback: `isAvailable()` returns false outside tmux, `spawn()` returns error result
- New `BackendType::TMUX` enum value

#### Parameter-Overrides-Config Pattern
- All 4 configurable subsystems (`PersistentTaskManager`, `SessionManager`, `AutoCompactor`, `WorktreeManager`) now accept `array $overrides` in `fromConfig()`
- Priority chain: `$overrides` > config file > defaults
- Enables force-enabling features at call site even when config has them disabled

#### API Retry Middleware (`src/Providers/RetryMiddleware.php`)
- Exponential backoff with jitter: `min(base * 2^attempt, maxDelay) + 0-25% jitter`
- Respects `Retry-After` header from rate limit responses
- Error classification: `auth` (401/403, not retried), `rate_limit` (429), `transient` (500/502/503/529, retried), `unrecoverable`
- Configurable max retries (default 3), base delay, max delay
- Retry log tracking for observability
- `wrap()` static factory for wrapping any `LLMProvider`

#### iTerm2 Backend (`src/Swarm/Backends/ITermBackend.php`)
- New `BackendInterface` implementation for iTerm2 pane-based agent debugging
- Auto-detection via `$ITERM_SESSION_ID` env var + `osascript` availability
- Spawn agents in split panes via AppleScript
- Graceful shutdown (Ctrl+C) and force kill (close session)
- New `BackendType::ITERM2` enum value

#### Plugin System (`src/Plugins/`)
- `PluginManifest` — parsed from `plugin.json` with name, version, skills_dir, hooks_file, mcp_file
- `LoadedPlugin` — resolved skills (.md), hooks (hooks.json), MCP configs (mcp.json)
- `PluginLoader` — discover from `~/.superagent/plugins/` and `.superagent/plugins/`, enable/disable per plugin, install/uninstall, collect skills/hooks/MCP across all enabled plugins

#### Observable App State (`src/State/`)
- `AppState` — immutable value object (model, permissionMode, provider, cwd, turnCount, totalCostUsd, etc.) with `with()` for partial updates
- `AppStateStore` — observable store with `get()`, `set()`, `subscribe()` (returns unsubscribe callable), auto-notifies all listeners on state change

#### Hook Hot-Reloading (`src/Hooks/HookReloader.php`)
- Monitors config file mtime, reloads `HookRegistry` when changed
- Supports JSON and PHP config formats
- `forceReload()` for manual refresh, `hasChanged()` for polling
- `fromDefaults()` factory for standard config locations

#### Prompt & Agent Hook Types (`src/Hooks/PromptHook.php`, `AgentHook.php`)
- `PromptHook` — LLM-based validation: sends prompt with `$ARGUMENTS` injection, expects `{"ok": true/false, "reason": "..."}`
- `AgentHook` — deeper LLM validation with extended context, higher default timeout (60s)
- Both support `blockOnFailure`, matcher patterns, and `setProvider()`

#### Multi-Channel Gateway (`src/Channels/`)
- `ChannelInterface` — contract for messaging platforms (start, stop, send, isAllowed)
- `BaseChannel` — abstract base with ACL (empty = deny, `['*']` = allow all, specific IDs)
- `MessageBus` — SplQueue-based inbound/outbound message bus, decouples channels from agent core
- `ChannelManager` — register, start/stop, dispatch outbound messages to channels
- `WebhookChannel` — generic HTTP webhook channel for custom integrations
- `InboundMessage` / `OutboundMessage` — value objects with session key routing

#### Backend Protocol (`src/Harness/BackendProtocol.php`, `FrontendRequest.php`)
- JSON-lines protocol (`SAJSON:` prefix) for frontend ↔ backend communication
- 8 event emitters: ready, assistant_delta, assistant_complete, tool_started, tool_completed, status, error, modal_request
- `readRequest()` / `readRequestWithTimeout()` for frontend input
- `createStreamBridge()` maps all StreamEvent types to protocol events
- `FrontendRequest` — typed request parsing (submit, permission, question, select)

#### OAuth Device Code Flow (`src/Auth/`)
- `DeviceCodeFlow` — RFC 8628 implementation: request device code, display to user, poll for token
- Handles `authorization_pending`, `slow_down` (interval increase), `expired_token`, `access_denied`
- Auto-opens browser on macOS/Linux/Windows
- `CredentialStore` — file-based credential storage with atomic writes and 0600 permissions
- `TokenResponse` / `DeviceCodeResponse` — immutable DTOs

#### Permission Path Rules (`src/Permissions/`)
- `PathRule` — glob-based file path rules with allow/deny, supports root-anchored, relative, and basename patterns
- `CommandDenyPattern` — fnmatch patterns for denying shell commands
- `PathRuleEvaluator` — chained evaluation: deny rules take precedence, returns `PermissionDecision`
- `fromConfig()` factory for config-driven setup

#### Coordinator Task Notification (`src/Coordinator/TaskNotification.php`)
- Structured XML notification for sub-agent completion: task-id, status, summary, result, usage, cost, tools_used, turn_count
- `toXml()` for coordinator conversation injection, `toText()` for compact logging
- `fromXml()` parser and `fromResult()` factory
- XML round-trip fidelity with proper escaping

### Changed

#### Enhanced Auto-Compactor (`src/Harness/AutoCompactor.php`)
- Dynamic threshold: `contextWindow - 20000(reserved) - 13000(buffer)` instead of hardcoded values
- Token estimation padding: `raw * 4/3` for conservative overhead
- `contextWindowForModel()` — maps model names to context windows (200K, 1M for [1m] suffix, 128K for GPT)
- `setContextWindow()` for runtime override

#### Enhanced Parallel Tool Execution (`src/Performance/ParallelToolExecutor.php`)
- New `executeProcessParallel()` for true OS-level parallelism via `proc_open`
- `getStrategy()` returns `process`/`fiber`/`sequential` based on capabilities
- `canUseProcessParallel()` checks, config: `performance.process_parallel_execution.enabled`
- Fallback to Fiber-based execution when process parallel unavailable

#### Session Project Isolation (`src/Session/SessionManager.php`)
- Sessions now stored in project-scoped subdirectories: `sessions/{basename}-{sha1[:12]}/`
- `projectHash()` deterministic directory naming from CWD
- Backward compatibility: flat-layout sessions still found by all read operations
- Per-project `latest.json` for scoped resume

#### Enhanced Hook System
- `HttpHook` — enhanced with configurable HTTP method, `blockOnFailure`, matcher, enriched payload
- `HookMatcher::createHookFromConfig()` — now supports `prompt` and `agent` hook types
- New `BackendType::ITERM2` enum value

### Changed

- `TaskManager::__construct()` visibility changed from `private` to `protected` (enables `PersistentTaskManager` subclass)
- `Task::toArray()` date formatting now compatible with both Carbon and `DateTimeImmutable`
- `TaskManager::injectTask()` added for restore-with-timestamps path

#### Enhanced Auto-Compactor (`src/Harness/AutoCompactor.php`)
- Dynamic threshold: `contextWindow - 20000(reserved) - 13000(buffer)` instead of hardcoded values
- Token estimation padding: `raw * 4/3` for conservative overhead
- `contextWindowForModel()` — maps model names to context windows (200K, 1M for [1m] suffix, 128K for GPT)
- `setContextWindow()` for runtime override

#### Enhanced Parallel Tool Execution (`src/Performance/ParallelToolExecutor.php`)
- New `executeProcessParallel()` for true OS-level parallelism via `proc_open`
- `getStrategy()` returns `process`/`fiber`/`sequential` based on capabilities
- `canUseProcessParallel()` checks, config: `performance.process_parallel_execution.enabled`
- Fallback to Fiber-based execution when process parallel unavailable

#### Session Project Isolation (`src/Session/SessionManager.php`)
- Sessions now stored in project-scoped subdirectories: `sessions/{basename}-{sha1[:12]}/`
- `projectHash()` deterministic directory naming from CWD
- Backward compatibility: flat-layout sessions still found by all read operations
- Per-project `latest.json` for scoped resume

#### Enhanced Hook System
- `HttpHook` — enhanced with configurable HTTP method, `blockOnFailure`, matcher, enriched payload
- `HookMatcher::createHookFromConfig()` — now supports `prompt` and `agent` hook types
- New `BackendType::ITERM2` enum value

### Configuration

#### New `persistence` config section (`config/superagent.php`)
```php
'persistence' => [
    'enabled' => env('SUPERAGENT_PERSISTENCE_ENABLED', false),
    'storage_path' => env('SUPERAGENT_PERSISTENCE_PATH', null),
    'tasks' => ['enabled' => true, 'max_output_read_bytes' => 12000, 'prune_after_days' => 30],
    'sessions' => ['enabled' => true, 'max_sessions' => 50, 'prune_after_days' => 90],
],
```

- New `plugins` section (enabled, enabled_plugins)
- New `channels` section (per-channel config with ACL)
- New `permission_rules` section (path_rules, denied_commands)
- New `auth` section (credential_store_path, device_code providers)
- New `performance.process_parallel_execution` toggle

### Tests
- **628 new tests, 1653 assertions** across 23 test files
- `PersistentTaskManagerTest` (23), `SessionManagerTest` (44 total), `StreamEventTest` (28), `AutoCompactorTest` (17 total), `HarnessLoopTest` (32), `ScenarioTest` (22), `ContinuePendingTest` (9), `WorktreeManagerTest` (24), `TmuxBackendTest` (12), `RetryMiddlewareTest` (30), `ITermBackendTest` (19), `ParallelToolProcessTest` (18), `BackendProtocolTest` (41), `ChannelTest` (30), `PluginLoaderTest` (27), `AppStateStoreTest` (13), `HookReloaderTest` (16), `HttpHookTest` (15), `PromptHookTest` (26), `BackendRegistryTest` (22), `AuthTest` (30), `PathRuleTest` (24), `TaskNotificationTest` (25)
- Zero regression on existing tests

### Documentation
- **README** (EN/CN/FR): version badge → 0.7.8; added v0.7.8 feature section with all 20 subsystems
- **INSTALL** (EN/CN/FR): added v0.7.8 compatibility matrix row
- **ADVANCED_USAGE** (EN/CN/FR): added 19 new sections (32–50) covering all Agent Harness + enterprise subsystems

## [0.7.7] - 2026-04-05

### 🚀 Summary

Debuggability & quality hardening. Added error logging to all 27 previously-silent exception catch blocks across 24 files, created the first unit test suite for the core `Agent` class (31 tests, 44 assertions), and introduced `docs/REVIEW.md` — a periodic code review and architecture assessment framework.

### Fixed

#### Swallowed Exception Logging (24 files, 27 catch blocks)
- **Performance modules** (8 files: `BatchApiClient`, `ConnectionPool`, `SpeculativePrefetch`, `AdaptiveMaxTokens`, `ParallelToolExecutor`, `LocalToolZeroCopy`, `StreamingBashExecutor`, `StreamingToolDispatch`): config-loading catch blocks now log `[SuperAgent] Config unavailable for {class}: {message}`
- **Optimization modules** (5 files: `ToolResultCompactor`, `ModelRouter`, `PromptCachePinning`, `ToolSchemaFilter`, `ResponsePrefill`): same pattern as Performance modules
- **`ProcessBackend`**: 4 catch blocks — AgentManager propagation, MCPManager propagation, MCPBridge poll, Laravel config fallback
- **`MCPManager`**: 3 catch blocks — config loading, server registration, `base_path()` resolution
- **Other files** (7): `MCPBridge` (broken connection), `MarkdownFrontmatter` (YAML parse fallback), `ExperimentalFeatures` (config unavailable), `SkillManager` (config check), `AgentManager` (config check), `ToolLoader` (tool instantiation deferred), `DiagnosticAgent` (LLM diagnosis fallback), `SimpleTracingManager` (2× export errors), `ParallelAgentCoordinator` (fiber reset)
- All use `error_log('[SuperAgent] context: message')` format for consistent log filtering

### Added

#### Agent Unit Tests (`tests/Unit/AgentTest.php`)
- **31 tests, 44 assertions** covering:
  - Construction: provider instance injection, invalid provider rejection, max_turns/max_budget/system_prompt from config
  - Tool management: explicit tools, `load_tools` modes (`none`, `false`, array), `addTool()`
  - Fluent API: `withSystemPrompt()`, `withModel()`, `withMaxTurns()`, `withMaxBudget()`, `withOptions()`, `withAllowedTools()`, `withDeniedTools()`, `withAutoMode()`, `withStreamingHandler()` — all return `$this` for chaining
  - Provider routing: mock provider passthrough, bridge mode skip for Anthropic
  - Provider config injection into `AgentTool` sub-agents
  - Auto mode: default disabled, enabled via config
  - Message management: initially empty, `clear()` resets
  - Engine creation: `createEngine()` returns `QueryEngine`

#### Code Review Framework (`docs/REVIEW.md`)
- Periodic architecture assessment template with 9 sections
- Scale metrics (70K LOC, 429 files, 64 tools, 33 subsystems)
- Architecture strengths and issues analysis
- Code quality findings (10 god classes, static singleton inventory)
- Test coverage gap analysis (~45% estimated coverage)
- Performance and security assessments
- Prioritized action items (P0/P1/P2) with effort estimates
- Overall scores (7.6/10) with per-dimension breakdown
- Review history table for version-over-version tracking

### Documentation
- **README** (EN/CN/FR): version badge → 0.7.7; added v0.7.7 feature section
- **INSTALL** (EN/CN/FR): added v0.7.7 compatibility matrix row

## [0.7.6] - 2026-04-05

### 🚀 Summary

Six innovative features that bring SuperAgent to the next level: time-travel debugging, conversation forking, structured multi-agent debate, cost prediction, natural language guardrails, and self-healing pipelines.

### Added

#### Agent Replay & Time-Travel Debugging (`src/Replay/`)
- **ReplayRecorder**: Record complete execution traces — LLM calls, tool calls, agent spawns, inter-agent messages, and state snapshots
- **ReplayPlayer**: Step forward/backward through traces, inspect agent state at any point, fork from any step for re-execution
- **ReplayStore**: Persist traces as NDJSON files with listing, pruning, and age-based cleanup
- **ReplayTrace/ReplayEvent/ReplayState**: Immutable data structures for trace representation

#### Conversation Forking (`src/Fork/`)
- **ForkManager**: Branch conversations at any point to explore N parallel approaches, then select the best result
- **ForkExecutor**: True parallel execution via `proc_open` with timeout handling and progress tracking
- **ForkScorer**: Built-in scoring strategies — `costEfficiency`, `completeness`, `brevity`, `composite`, `custom`
- **ForkSession/ForkBranch/ForkResult**: Session management with per-branch status tracking and aggregated results

#### Agent Debate Protocol (`src/Debate/`)
- **DebateOrchestrator**: Three collaboration modes:
  - **Debate**: Proposer argues → Critic critiques → Judge synthesizes (structured rounds with rebuttals)
  - **Red Team**: Builder creates → Attacker finds vulnerabilities → Reviewer synthesizes (security/quality focused)
  - **Ensemble**: N agents solve independently → Merger combines best elements
- **DebateProtocol**: Internal flow logic with role-specific system prompts and budget-per-round management
- **DebateConfig/RedTeamConfig/EnsembleConfig**: Fluent configuration with per-agent model selection
- **DebateRound/DebateResult**: Round-by-round tracking with cost breakdown and agent contributions

#### Cost Prediction Engine (`src/CostPrediction/`)
- **CostPredictor**: Estimate cost before execution using three strategies:
  - **Historical**: Weighted average from past similar tasks (confidence up to 95%)
  - **Hybrid**: Type-average adjusted by complexity multiplier
  - **Heuristic**: Token estimation × model pricing (fallback)
- **TaskAnalyzer**: Detect task type (code_generation, refactoring, debugging, etc.) and complexity via keyword/pattern analysis
- **CostHistoryStore**: Persistent JSON storage indexed by task hash and model, with pruning
- **CostEstimate**: Includes lower/upper bounds, confidence score, and `withModel()` for instant model comparison
- **PredictionAccuracy**: Track prediction vs actual accuracy metrics

#### Natural Language Guardrails (`src/Guardrails/NaturalLanguage/`)
- **NLGuardrailCompiler**: Zero-cost (no LLM calls) compilation of English rules to standard guardrail YAML
- **RuleParser**: Pattern-based parser handling 6 rule types:
  - Tool restrictions: "Never modify files in database/migrations"
  - Cost rules: "If cost exceeds $5, pause and ask"
  - Rate limits: "Max 10 bash calls per minute"
  - File restrictions: "Don't touch .env files"
  - Warning rules: "Warn if modifying config files"
  - Content rules: "All generated code must have error handling"
- **NLGuardrailFacade**: Fluent API — `NLGuardrailFacade::create()->rule('...')->compile()`
- Confidence scoring with `needsReview` flag for ambiguous rules
- YAML export for integration with existing GuardrailsEngine

#### Self-Healing Pipelines (`src/Pipeline/SelfHealing/`)
- **SelfHealingStrategy**: New pipeline failure strategy — diagnose → plan → mutate → retry (not simple retry)
- **DiagnosticAgent**: Rule-based + LLM-based failure diagnosis with 8 error categories
- **StepMutator**: Apply healing mutations — modify_prompt, change_model, adjust_timeout, add_context, simplify_task, split_step
- **HealingPlan**: Strategy-specific mutation plans with estimated success rates and additional costs
- **StepFailure/Diagnosis/HealingResult**: Rich failure context with recoverable detection and healing history

### Changed
- **config/superagent.php**: Added 6 new config sections (`replay`, `fork`, `debate`, `cost_prediction`, `nl_guardrails`, `self_healing`)
- **SuperAgentServiceProvider**: Registered 6 new singletons with conditional enable/disable

### Documentation
- **README** (EN/CN/FR): version badge → 0.7.6; added v0.7.6 feature section with all 6 new subsystems
- **INSTALL** (EN/CN/FR): added v0.7.6 compatibility matrix row
- **ADVANCED_USAGE** (EN/CN/FR): added 6 new chapters (26-31) covering Replay, Forking, Debate, Cost Prediction, NL Guardrails, Self-Healing Pipelines

## [0.7.5] - 2026-04-05

### 🚀 Summary

Claude Code tool name compatibility. Agent definitions from `.claude/agents/` use PascalCase tool names (`Read`, `Edit`, `Bash`) while SuperAgent uses snake_case (`read_file`, `edit_file`, `bash`). This caused `allowed_tools`/`disallowed_tools` in CC-format agent definitions to silently fail — tools were never matched. Now a bidirectional `ToolNameResolver` automatically maps between formats at every integration point.

### Added

#### ToolNameResolver (`src/Tools/ToolNameResolver.php`)
- **40+ bidirectional mappings** between Claude Code PascalCase and SuperAgent snake_case: `Read`↔`read_file`, `Write`↔`write_file`, `Edit`↔`edit_file`, `Bash`↔`bash`, `Glob`↔`glob`, `Grep`↔`grep`, `Agent`↔`agent`, `WebSearch`↔`web_search`, `WebFetch`��`web_fetch`, `TaskCreate`↔`task_create`, `EnterPlanMode`↔`enter_plan_mode`, etc.
- Includes legacy CC name: `Task` → `agent`
- Static methods: `toSuperAgent(name)`, `toClaudeCode(name)`, `resolveAll(names[])`, `isClaudeCodeName(name)`, `getMapping()`

### Changed
- **`MarkdownAgentDefinition::allowedTools()`**: auto-resolves CC names via `ToolNameResolver::resolveAll()` before returning. `.claude/agents/` files with `allowed_tools: [Read, Grep, Glob]` now correctly map to `[read_file, grep, glob]`
- **`MarkdownAgentDefinition::disallowedTools()`**: same auto-resolution
- **`QueryEngine::isToolAllowed()`**: checks both original name and `ToolNameResolver::toSuperAgent()` resolved name against allowed/denied lists. Permission lists in either CC or SA format work

### Documentation
- **README** (EN/CN/FR): version badge → 0.7.5; added v0.7.5 feature section
- **INSTALL** (EN/CN/FR): added v0.7.5 compatibility matrix row

## [0.7.2] - 2026-04-05

### Fixed
- **`AgentManager::resolveBasePath()`**: used `getcwd()` as fallback when Laravel is unavailable. When LLM changes cwd to a subdirectory (e.g. `docs/test/`), `.claude/agents` resolved to `docs/test/.claude/agents` instead of the project root. Now walks up from cwd looking for `composer.json` / `.git` / `artisan` to find the true project root. Result cached per-process
- **`SkillManager::resolveBasePath()`**: same fix — `.claude/commands` and `.claude/skills` now resolve from project root regardless of cwd
- **`MCPManager::resolveBasePath()`**: same fix — `.mcp.json` and MCP config paths now resolve from project root

### Documentation
- **README** (EN/CN/FR): version badge → 0.7.2
- **INSTALL** (EN/CN/FR): added v0.7.2 compatibility matrix row

## [0.7.1] - 2026-04-05

### Fixed
- **`AgentTool`**: `PermissionMode::from('bypass')` threw `ValueError` because schema enum had `'bypass'` but the enum value is `'bypassPermissions'`. Added `resolvePermissionMode()` with alias mapping (`bypass` → `bypassPermissions`) and try/catch fallback to `DEFAULT`. Schema enum now accepts both `'bypass'` (alias) and `'bypassPermissions'` (canonical)

## [0.7.0] - 2026-04-05

### 🚀 Summary

Major performance release with 13 optimization strategies (5 token + 8 execution) integrated into the QueryEngine pipeline. Token optimizations reduce consumption by 30-50%, lower cost by 40-60%, and improve prompt cache hit rates to ~90%. Execution optimizations enable parallel tool execution, streaming dispatch, HTTP connection pooling, speculative prefetch, adaptive max_tokens, and more. All individually configurable via env vars.

### Added

#### Token Optimization Suite (`src/Optimization/`)

##### Tool Result Compaction (`ToolResultCompactor`)
- Compacts old tool results (beyond recent N turns) into concise summaries: `"[Compacted] Read: <?php class Agent..."`. Preserves error results intact. Reduces input tokens by 30-50% in multi-turn conversations
- Config: `optimization.tool_result_compaction` — `enabled` (default true), `preserve_recent_turns` (default 2), `max_result_length` (default 200)

##### Selective Tool Schema (`ToolSchemaFilter`)
- Dynamically selects relevant tool subset per turn based on task phase detection (explore→Read/Grep/Glob, edit→Read/Write/Edit, plan→Agent/PlanMode). Always includes recently-used tools and `ALWAYS_INCLUDE` set. Saves ~10K tokens per request
- Config: `optimization.selective_tool_schema` — `enabled` (default true), `max_tools` (default 20)

##### Per-Turn Model Routing (`ModelRouter`)
- Auto-downgrades to configurable fast model for pure tool-call turns (2+ consecutive tool-only turns), auto-upgrades back when model produces text response. Heuristic cheap-model detection via name matching (no hardcoded model lists)
- Config: `optimization.model_routing` — `enabled` (default true), `fast_model` (default `claude-haiku-4-5-20251001`), `min_turns_before_downgrade` (default 2)

##### Response Prefill (`ResponsePrefill`)
- Injects Anthropic assistant prefill after 3+ consecutive tool-call turns to encourage summarization. Conservative strategy: no prefill on first turn, after tool results, or during active exploration
- Config: `optimization.response_prefill` — `enabled` (default true)

##### Prompt Cache Pinning (`PromptCachePinning`)
- Auto-inserts `__SYSTEM_PROMPT_DYNAMIC_BOUNDARY__` marker in system prompts lacking one. Heuristic analysis finds split point between static (tool descriptions, role definition) and dynamic (memory, context, session) sections. Static section gets `cache_control: ephemeral` for ~90% cache hit rate
- Config: `optimization.prompt_cache_pinning` — `enabled` (default true), `min_static_length` (default 500)

#### Execution Performance Suite (`src/Performance/`)
- **`ParallelToolExecutor`**: classifies tool_use blocks into parallel-safe (read-only) and sequential (write) groups, executes read-only tools concurrently using PHP Fibers. Config: `SUPERAGENT_PERF_PARALLEL_TOOLS`, `SUPERAGENT_PERF_MAX_PARALLEL`
- **`StreamingToolDispatch`**: starts tool execution as soon as a tool_use block is fully received during SSE streaming, before the complete LLM response. Uses Fibers with pump/collect pattern. Config: `SUPERAGENT_PERF_STREAMING_DISPATCH`
- **`ConnectionPool`**: shared Guzzle clients with cURL keep-alive, TCP_NODELAY, TCP_KEEPALIVE. Eliminates repeated TCP/TLS handshakes for same-host API calls. Config: `SUPERAGENT_PERF_CONNECTION_POOL`
- **`SpeculativePrefetch`**: after Read tool, predicts related files (tests, interfaces, configs in same directory) and pre-reads them into memory cache (LRU, max 50 entries). Config: `SUPERAGENT_PERF_SPECULATIVE_PREFETCH`
- **`StreamingBashExecutor`**: streams Bash output with configurable timeout (30s default). Long output returns last N lines + summary header instead of full wait. Config: `SUPERAGENT_PERF_STREAMING_BASH`
- **`AdaptiveMaxTokens`**: dynamically adjusts max_tokens per turn — 2048 for pure tool-call responses, 8192 for reasoning. Reduces reserved capacity waste. Config: `SUPERAGENT_PERF_ADAPTIVE_TOKENS`
- **`BatchApiClient`**: queues non-realtime requests for Anthropic Message Batches API (50% cost). Submit/poll/wait pattern. Disabled by default. Config: `SUPERAGENT_PERF_BATCH_API`
- **`LocalToolZeroCopy`**: file content cache between Read/Edit/Write. Read results cached in memory (50MB LRU), Edit/Write invalidates. md5 integrity check on cache reads. Config: `SUPERAGENT_PERF_ZERO_COPY`

### Changed
- **`QueryEngine::callProvider()`**: applies all token optimizations (compact, filter, route, prefill, pin) + AdaptiveMaxTokens before provider call. Records turn for model routing after response
- **`QueryEngine::executeTools()`**: parallel execution path for multi-tool turns via `executeSingleTool()` + `ParallelToolExecutor`. Falls back to sequential for single tools or write operations
- **`QueryEngine::executeSingleTool()`**: new extracted method for single tool execution with full pipeline (permissions, hooks, caching, zero-copy). Used by both parallel and sequential paths
- **`QueryEngine::runSpeculativePrefetch()`**: triggers prefetch after tool results are collected
- **`AnthropicProvider::buildRequestBody()`**: supports `$options['assistant_prefill']` — appends partial assistant message for Anthropic prefill feature
- **`config/superagent.php`**: new `optimization` section (5 subsections) and `performance` section (8 subsections)

### Fixed
- **`AgentResult::totalUsage()`**: now accumulates `cacheCreationInputTokens` and `cacheReadInputTokens` across all turns
- **`AgentTeamResult::totalUsage()`**: same fix — cache tokens now aggregated across all agents
- **`Usage::totalTokens()`**: now includes cache creation and cache read tokens in the total count
- **`CostCalculator`**: added pricing for `claude-sonnet-4-6-20250627`, `claude-opus-4-6-20250514`, `claude-haiku-4-5-20251001` and their Bedrock ARN formats. `calculate()` now includes cache token costs (creation at 1.25x input rate, reads at 0.10x input rate)
- **`NdjsonStreamingHandler::create()`/`createWithWriter()`**: added optional `$onText` and `$onThinking` callback passthrough parameters
- **`ModelRouter`**: removed hardcoded `CHEAP_MODELS` list, uses heuristic name matching instead

### Documentation
- **README** (EN/CN/FR): version badge → 0.7.0; added v0.7.0 feature sections
- **INSTALL** (EN/CN/FR): added v0.7.0 upgrade notes and compatibility matrix row

## [0.6.19] - 2026-04-05

### 🚀 Summary

Adds `NdjsonStreamingHandler` — a factory for creating `StreamingHandler` instances that write CC-compatible NDJSON to log files. This closes the gap for in-process agent execution: previously only child processes (via `agent-runner.php`/`ProcessBackend`) emitted structured logs; now direct `$agent->prompt()` calls can produce the same NDJSON output for process monitor parsing.

### Added

#### NdjsonStreamingHandler (`src/Logging/NdjsonStreamingHandler.php`)
- **`create(logTarget, agentId, append)`**: static factory that returns a `StreamingHandler` with `onToolUse`, `onToolResult`, and `onTurn` callbacks wired to `NdjsonWriter`. Accepts a file path (auto-creates parent directories) or a writable stream resource
- **`createWithWriter(logTarget, agentId, append)`**: returns `{handler, writer}` object pair so callers can emit `writeResult()`/`writeError()` after execution. The handler and writer share the same underlying NDJSON stream
- Log files contain identical NDJSON format to child process stderr — parseable by CC's `extractActivities()` and SuperAgent's `ProcessBackend::poll()`

### Documentation
- **README** (EN/CN/FR): version badge → 0.6.19; added v0.6.19 feature section
- **INSTALL** (EN/CN/FR): added v0.6.19 upgrade notes and compatibility matrix row

## [0.6.18] - 2026-04-05

### 🚀 Summary

Replaces the custom `__PROGRESS__:` stderr protocol with Claude Code-compatible NDJSON (Newline Delimited JSON) structured logging. Child agent processes now emit the same event format as CC's `stream-json` output — `{"type":"assistant",...}`, `{"type":"user",...}`, `{"type":"result",...}` — so existing process monitors and CC bridge parsers can read them directly.

### Added

#### NdjsonWriter (`src/Logging/NdjsonWriter.php`)
- **`writeAssistant(AssistantMessage)`**: emits `{"type":"assistant","message":{"role":"assistant","content":[...]}}` with serialized text, tool_use, and thinking content blocks. Includes optional per-turn `usage` (inputTokens, outputTokens, cacheReadInputTokens, cacheCreationInputTokens) for real-time token tracking
- **`writeToolUse(toolName, toolUseId, input)`**: convenience method emitting a single tool_use block as an assistant message
- **`writeToolResult(toolUseId, toolName, result, isError)`**: emits `{"type":"user","parent_tool_use_id":"tu_xxx","message":{"role":"user","content":[{"type":"tool_result",...}]}}` — matching CC's tool result format
- **`writeResult(numTurns, resultText, usage, costUsd)`**: emits `{"type":"result","subtype":"success","duration_ms":...,"usage":{...}}`
- **`writeError(error, subtype)`**: emits `{"type":"result","subtype":"error_during_execution","errors":[...]}`
- **NDJSON safety**: escapes U+2028/U+2029 line separators in JSON output, matching CC's `ndjsonSafeStringify()` behavior

### Changed
- **`bin/agent-runner.php`**: replaced `__PROGRESS__:` prefix emitter with `NdjsonWriter`. StreamingHandler callbacks now call `$ndjson->writeToolUse()`, `$ndjson->writeToolResult()`, `$ndjson->writeAssistant()`. Success/error exits emit `writeResult()`/`writeError()` on stderr
- **`ProcessBackend::poll()`**: stderr parser upgraded — lines starting with `{` are tried as NDJSON first, then falls back to legacy `__PROGRESS__:` prefix, then plain log forwarding. Fully backward-compatible
- **`AgentTool::applyProgressEvents()`**: handles both CC NDJSON format (`assistant` → extract tool_use blocks + usage from content array, `result` → final usage) and legacy format (`tool_use`/`turn` with `data` payload)

### Documentation
- **README** (EN/CN/FR): version badge → 0.6.18; added v0.6.18 feature section
- **INSTALL** (EN/CN/FR): added v0.6.18 upgrade notes and compatibility matrix row

## [0.6.17] - 2026-04-05

### 🚀 Summary

Child agent processes running in separate OS processes (via `ProcessBackend`) were invisible to the process monitor — no tool activity, token counts, or progress was displayed. This release adds a structured progress event protocol that streams real-time execution data from child processes to the parent's `AgentProgressTracker`, making child agent work fully visible in `ParallelAgentDisplay` and WebSocket dashboards.

### Added

#### Structured Progress Event Protocol
- **`__PROGRESS__:` stderr protocol**: child processes emit structured JSON events on stderr with a `__PROGRESS__:` prefix. Three event types: `tool_use` (tool name, input parameters), `tool_result` (success/error, result size), and `turn` (per-turn token usage including cache tokens)
- **`agent-runner.php` StreamingHandler**: creates a `StreamingHandler` with `onToolUse`, `onToolResult`, and `onTurn` callbacks that serialize execution events back to the parent process. Changed from `Agent::run()` to `Agent::prompt($prompt, $streamingHandler)` to enable callback injection

#### ProcessBackend Event Parsing
- **`ProcessBackend::poll()`**: now detects `__PROGRESS__:` prefixed lines in stderr, parses them as JSON, and queues them per agent ID. Regular log lines continue to be forwarded to the PSR-3 logger as before
- **`ProcessBackend::consumeProgressEvents(string $agentId): array`**: new method that returns and clears all queued progress events for a given agent. Called by the parent during each poll cycle

#### AgentTool Coordinator Integration
- **`AgentTool::waitForProcessCompletion()`**: now registers child agents with `ParallelAgentCoordinator` and creates an `AgentProgressTracker` before the polling loop. On each iteration, consumes progress events and applies them to the tracker
- **`AgentTool::applyProgressEvents()`**: new private method that maps `tool_use` events to `addToolActivity()` (updates tool count and current activity description) and `turn` events to `updateFromResponse()` (updates token counts)

### Changed
- **`bin/agent-runner.php`**: uses `Agent::prompt()` with `StreamingHandler` instead of `Agent::run()` to enable real-time progress event emission
- **`ProcessBackend::cleanup()`**: now also clears `$progressEvents` for the cleaned-up agent

### Documentation
- **README** (EN/CN/FR): version badge → 0.6.17; added v0.6.17 feature section
- **INSTALL** (EN/CN/FR): added v0.6.17 upgrade notes and compatibility matrix row

## [0.6.16] - 2026-04-04

### 🚀 Summary

Sub-agent child processes could not resolve custom agent definitions or MCP server configs because they relied on Laravel bootstrap (which may fail or be unavailable). This release serializes the parent's registrations and passes them to children via stdin JSON, making child processes self-sufficient.

### Added

#### AgentManager Registration Export/Import
- **`AgentManager::exportDefinitions()`**: serializes all registered agent definitions (builtin + custom) as `{frontmatter, body}` arrays suitable for JSON transport
- **`AgentManager::importDefinitions(array)`**: reconstructs agents from serialized data as `MarkdownAgentDefinition` instances. Skips names already registered (e.g. built-in agents loaded by the child's own constructor)

#### ProcessBackend Registration Propagation
- **`ProcessBackend::spawn()`**: now exports parent's `AgentManager::exportDefinitions()` and `MCPManager::getServers()->toArray()` into the stdin JSON as `agent_definitions` and `mcp_servers` keys
- **`agent-runner.php`**: before creating the Agent, imports `agent_definitions` via `AgentManager::importDefinitions()` and registers `mcp_servers` via `MCPManager::registerServer()`. This runs before and independent of Laravel bootstrap

### Fixed
- Custom agent types from `.claude/agents/` (e.g. `logistics-planner`) now resolve correctly in child processes without filesystem access
- MCP server configs (stdio, http, sse) are available in child processes without re-reading `.mcp.json` or Laravel config
- Verified: child receives 9 agent types (7 builtin + 2 custom with full system prompts), 2 MCP servers, 6 built-in skills, 58 tools

### Documentation
- **README** (EN/CN/FR): version badge → 0.6.16; added v0.6.16 feature section
- **INSTALL** (EN/CN/FR): added v0.6.16 upgrade notes and compatibility matrix row

## [0.6.15] - 2026-04-04

### 🚀 Summary

Adds MCP server sharing across child processes. Previously, each sub-agent spawned via `ProcessBackend` would start its own MCP server (e.g. a Node.js Valhalla process), causing N children to run N identical server processes — heavy on resources and slow to start. Now the parent's MCP server is shared with all children via a lightweight TCP bridge.

### Added

#### MCP Server Sharing via TCP Bridge
- **`MCPBridge`** (`src/MCP/MCPBridge.php`): new class that proxies JSON-RPC messages between TCP clients and a stdio MCP server. When the parent process connects to a stdio MCP server, `MCPManager::connect()` automatically calls `MCPBridge::startBridge()` to start a TCP listener on `127.0.0.1:{random_port}`. The bridge accepts HTTP POST requests from child processes, forwards them to the MCP client (which holds the stdio connection), and returns the JSON-RPC response
- **Bridge Registry**: bridge ports are written to `/tmp/superagent_mcp_bridges_{pid}.json` so child processes can discover them via `MCPBridge::readRegistry()` without any IPC mechanism
- **MCPManager bridge auto-detection**: `createTransport()` now checks `MCPBridge::readRegistry()` before creating a `StdioTransport`. If a parent bridge is found for the requested server, an `HttpTransport` to `localhost:{port}` is created instead — completely transparent to the rest of the system
- **ProcessBackend bridge polling**: `poll()` now calls `MCPBridge::poll()` on each iteration so the parent process can service incoming TCP requests from child processes while waiting for agent completion

### Changed
- **`MCPManager::connect()`**: after successfully connecting a stdio server, starts a TCP bridge for it via `MCPBridge::getInstance()->startBridge()`. Bridge failure is non-fatal (logged as warning)
- **`ProcessBackend::poll()`**: added `MCPBridge::getInstance()->poll()` call at the start of each poll cycle

### Documentation
- **README** (EN/CN/FR/ZH-CN): version badge → 0.6.15; added v0.6.15 feature section
- **INSTALL** (EN/CN/FR/ZH-CN): added v0.6.15 upgrade notes and compatibility matrix row

## [0.6.12] - 2026-04-04

### 🚀 Summary

Fixes three critical issues that prevented sub-agent child processes (introduced in v0.6.11) from functioning correctly: missing Laravel bootstrap, non-serializable provider config, and incomplete tool set.

### Fixed

#### Child Process Laravel Bootstrap
- **`bin/agent-runner.php`**: now attempts full Laravel bootstrap when `base_path` is provided in the stdin JSON. Calls `require bootstrap/app.php` → `$app->make(Kernel::class)->bootstrap()`. On success, child processes have access to `config()`, `base_path()`, all service providers, `AgentManager` (loads `.claude/agents/`), `SkillManager` (loads `.claude/commands/`, `.claude/skills/`), `MCPManager` (loads MCP servers from config), and `ExperimentalFeatures` (reads config instead of falling back to env vars). Falls back gracefully to plain Composer autoloader if Laravel isn't available
- **`ProcessBackend::resolveLaravelBasePath()`**: new method that detects the Laravel project root via `base_path()` (if Laravel is booted) or a heuristic walk-up searching for `artisan` + `bootstrap/app.php`. The resolved path is included in the stdin JSON as `base_path`

#### Provider Config Serialization
- **`Agent::injectProviderConfigIntoAgentTools()`**: when the `provider` key in the constructor config is an `LLMProvider` object instance (not a string), it is now replaced with `$provider->name()` (e.g. `"anthropic"`) before being passed to `AgentTool`. Previously the object was JSON-serialized as `{}`, leaving child processes with `{"provider": {}}` — unable to reconstruct the LLM connection
- If `api_key` is not present in the constructor `$config` (because it came from `config('superagent.providers.anthropic.api_key')`), the method now pulls it from Laravel config so child processes can authenticate
- `provider` name and `model` are always set from the resolved provider instance, even if the caller omitted them
- Extended the forwarded key set to include `driver`, `api_version`, `organization`, `app_name`, `site_url` for full provider reconstruction

#### Full Tool Set in Child Processes
- **`ProcessBackend::spawn()`**: now sets `load_tools='all'` in the agent config unless the spawn config specifies `allowedTools` explicitly. Previously the child Agent loaded only 5 default tools (read_file, write_file, bash, grep, glob), missing agent, skill, mcp, web_search, and 48 others
- Also passes `denied_tools` through to the child config

### Documentation
- **README** (EN/CN/FR/ZH-CN): version badge → 0.6.12; added v0.6.12 feature section
- **INSTALL** (EN/CN/FR/ZH-CN): added v0.6.12 upgrade notes and compatibility matrix row

## [0.6.11] - 2026-04-03

### 🚀 Summary

This release replaces the Fiber-based sub-agent execution with true OS-process-level parallelism. PHP Fibers are cooperative — blocking I/O (Guzzle HTTP calls, bash commands) inside a fiber blocks the entire process, making the old `InProcessBackend` approach sequential in practice. `AgentTool` now defaults to `ProcessBackend` (`proc_open`), where each sub-agent runs in its own PHP process. Verified: 5 agents each sleeping 500ms complete in 544ms total (4.6x speedup vs 2500ms sequential).

### Changed

#### AgentTool — Default Backend Switch
- `AgentTool::execute()` now uses `ProcessBackend` by default for all agent spawns
- Falls back to `InProcessBackend` (Fiber) only when `proc_open` is unavailable
- Removed the `backend` input parameter — callers no longer choose the backend explicitly
- `waitForProcessCompletion()`: polls `ProcessBackend::poll()` in a 50ms loop until the child process exits, then parses the JSON result from stdout
- `waitForFiberCompletion()`: retained as legacy fallback for `InProcessBackend`

#### ProcessBackend — Complete Rewrite
- **`spawn()`**: builds a JSON config blob (agent_config + prompt + agent_id + agent_name), writes it to the child's stdin via `fwrite()`, then closes stdin. The child starts executing immediately
- **`poll()`**: non-blocking drain of all children's stdout/stderr via `fread()` on non-blocking pipes; calls `proc_get_status()` to detect exit; parses the JSON result line on completion
- **`waitAll(int $timeoutSeconds = 300)`**: convenience method that calls `poll()` in a 50ms loop until all tracked agents finish or timeout
- **`getResult(string $agentId)`**: returns the parsed JSON result for a completed agent
- Provider config, model, system prompt, and allowed tools are all passed via the stdin JSON blob instead of environment variables
- `sendMessage()` logs a warning and returns (stdin is closed after spawn — one-shot model)

#### bin/agent-runner.php — Complete Rewrite
- Reads a single JSON blob from stdin (not env vars): `{ agent_id, agent_name, prompt, agent_config }`
- Creates a real `SuperAgent\Agent` with `agent_config` (includes provider, api_key, model, etc.)
- Calls `$agent->run($prompt)` — full agentic loop with tools, streaming, multi-turn
- Writes a single JSON result line to stdout: `{ success, agent_id, text, turns, cost_usd, usage, responses }`
- On error: writes `{ success: false, error, file, line }` and exits with code 1
- Autoloader resolution supports both package-local and vendor-installed paths

### Added
- `ProcessBackendTest` — 6 tests verifying:
  - `testParallelExecution`: 3 agents × 500ms = 836ms total (proves true parallelism)
  - `testSpawnAndCollectResult`: JSON stdin→stdout lifecycle
  - `testFailedProcess`: exit(1) → `AgentStatus::FAILED`
  - `testKillAgent`: SIGKILL terminates long-running process

### Documentation
- **README** (EN/CN/FR/ZH-CN): version badge → 0.6.11; added v0.6.11 feature section
- **INSTALL** (EN/CN/FR/ZH-CN): added v0.6.11 upgrade notes and compatibility matrix row

## [0.6.10] - 2026-04-03

### 🚀 Summary

This release fixes critical concurrency bugs in the multi-agent subsystem that caused synchronous in-process agents to hang indefinitely (5-minute timeout), and corrects several type errors that prevented agent fibers from completing successfully.

### Fixed

#### Synchronous Agent Fiber Never Started (Critical)
- **Root cause**: `InProcessBackend::spawn()` only called `startAgentExecution()` when `runInBackground=true`. In synchronous mode (`runInBackground=false`), the fiber was never created, so `AgentTool::waitForSynchronousCompletion()` polled forever and timed out after 5 minutes
- **Fix**: `spawn()` now always calls the new `prepareAgentFiber()` method which creates and registers the fiber without starting it. Background mode starts the fiber immediately; synchronous mode lets the caller drive it via `processAllFibers()`

#### AgentTool Backend Type Mismatch (Critical)
- **Root cause**: `AgentTool::$activeTasks` stored the `BackendType` enum in the `'backend'` key, but `waitForSynchronousCompletion()` called `->getStatus()` on it (line 351) and checked `instanceof InProcessBackend` (line 357) — both always failed because a `BackendType` enum is neither a backend instance nor an `InProcessBackend`
- **Fix**: `activeTasks` now stores the actual backend object under a new `'backend_instance'` key alongside the existing `'backend'` enum key. `waitForSynchronousCompletion()` uses `'backend_instance'` for status checks and `instanceof` guards

#### Missing `executeFibers()` Method Call
- `AgentTool::waitForSynchronousCompletion()` called `$coordinator->executeFibers()` which does not exist on `ParallelAgentCoordinator`. Changed to `$coordinator->processAllFibers()`

#### Fibers Not Started by `processAllFibers()`
- `ParallelAgentCoordinator::processAllFibers()` only handled `isSuspended()` and `isTerminated()` fibers. Added a `!$fiber->isStarted()` branch that calls `$fiber->start()`, enabling the synchronous wait loop to drive freshly-prepared fibers

#### Missing `$status` Property on `AgentProgressTracker`
- `AgentProgressTracker::getStatus()` returned `$this->status` but the property was never declared → PHP returned `null` which violated the `string` return type. Added `private string $status = 'running'` to the class

#### Stub Agent `usage: null` Type Error
- `Agent\Agent::run()` (test stub) passed `usage: null` to `Response::__construct()` which requires `array`. Changed to `usage: []`

#### Non-`AgentResult` Return from Stub Agent
- `InProcessBackend::startAgentExecution()` passed the fiber result directly to `ParallelAgentCoordinator::storeAgentResult()` which requires an `AgentResult`. When using the stub `Agent\Agent` (which returns `LLM\Response`), this caused a `TypeError`. Added a wrapper that converts non-`AgentResult` responses into a proper `AgentResult` with an `AssistantMessage`

### Changed
- `InProcessBackend::startAgentExecution()` renamed to `prepareAgentFiber()` — fiber creation is now separated from fiber start. The `RUNNING` status is set inside the fiber body rather than before fiber creation, so agents correctly report `PENDING` until actually executing
- Tests updated to match new synchronous completion result format (`'agentId'` key, `'status' => 'completed'`)

## [0.6.9] - 2026-04-03

### 🚀 Summary

This release fixes a silent URL-path-stripping bug that affected every provider except Anthropic when a custom `base_url` with a path prefix was configured (e.g. API gateways or reverse proxies). No new features are introduced.

### Fixed

#### Guzzle RFC 3986 Base URL Path Truncation (OpenAI / OpenRouter / Ollama)
- **Root cause**: Guzzle resolves request paths against `base_uri` per RFC 3986. When the request path starts with `/` (absolute), it replaces the entire path component of `base_uri`, silently discarding any path prefix the caller put there. The pattern `rtrim($url, '/')` without a trailing slash + `->post('/v1/...')` triggered this for every provider that had a path prefix in its `base_url`
- **`OpenAIProvider`**: `base_uri` now ends with `/`; request path changed from `'/v1/chat/completions'` to `'v1/chat/completions'`
- **`OpenRouterProvider`**: `base_uri` now ends with `/`; request path changed from `'/api/v1/chat/completions'` to `'api/v1/chat/completions'`
- **`OllamaProvider`**: `base_uri` now ends with `/`; all four request paths changed to relative: `'api/chat'` (×2), `'api/pull'`, `'api/embeddings'`
- `AnthropicProvider` received the same fix in v0.6.8. All four providers now follow the same correct pattern: trailing slash on `base_uri` + relative (no leading `/`) request paths

### Changed
- Added explanatory comment in each provider constructor describing the RFC 3986 Guzzle behavior and why the trailing slash + relative path pattern is required

## [0.6.8] - 2026-04-03

### 🚀 Summary

This release delivers **Incremental Context**, **Lazy Context Loading**, and **Tool Lazy Loading** — three complementary systems that reduce memory usage and token overhead when running long or complex agent sessions. It also fixes a critical bug where spawned sub-agents had no LLM provider, hardens `WebFetchTool` with proper cURL/status-code handling, and adds a no-configuration `WebSearchTool` fallback so search works without an API key.

Key highlights:
- **Incremental Context**: transmit only context diffs (added/modified/removed messages) instead of full history on every turn
- **Lazy Context Loading**: register context fragments with metadata; load content only when a task actually needs it
- **Tool Lazy Loading**: register tool classes without instantiating them; load and unload on demand per task
- **Sub-Agent Fix**: spawned agents now inherit the parent's LLM provider and make real API calls
- **WebSearch No-Key Fallback**: automatic DuckDuckGo fallback via `WebFetchTool` when `SEARCH_API_KEY` is absent
- **WebFetch Hardening**: cURL preferred over `file_get_contents`; HTTP 4xx/5xx treated as errors

### Added

#### Incremental Context (`src/IncrementalContext/`)
- **`IncrementalContextManager`**: delta-based context synchronization. Tracks a base snapshot and a current context; `getDelta()` returns only what changed since the last checkpoint. `applyDelta()` reconstructs the full context from a base plus a delta. `getSmartWindow(maxTokens)` returns a token-budgeted recent-first slice
- **`ContextDelta`**: value object holding `added`, `modified` (index-keyed), and `removed` (index list) arrays. Carries the checkpoint id that produced it
- **`ContextDiffer`**: compares two message arrays by serialised equality; produces a `ContextDelta` with O(n) complexity
- **`ContextCompressor`**: compresses full context by summarising the middle section while preserving the first message and the most recent N messages. Compression level is configurable (`minimal` / `balanced` / `aggressive`). Also exposes `compressMessage()` and `compressDelta()` for targeted compression
- **`CheckpointManager`**: creates, retrieves, and prunes `Checkpoint` instances. Keeps at most `max_checkpoints` entries sorted by timestamp
- **`Checkpoint`**: immutable snapshot (id, context array, type, timestamp, statistics)
- **`ContextSummary`**: read-only DTO returned by `IncrementalContextManager::getSummary()` — message count, total tokens, checkpoint list, compression ratio, tokens saved
- Auto-compress on token threshold, auto-checkpoint on message interval, both configurable and independently toggleable

#### Lazy Context Loading (`src/LazyContext/`)
- **`LazyContextManager`**: central registry for context fragments. `registerContext(id, metadata)` stores metadata (type, priority, tags, size, source, inline `data`) without loading content. `getContextForTask(task)` scores all registered fragments by keyword/tag relevance and loads only the selected ones. `getSmartWindow(maxTokens, focusArea)` fills a token budget in priority order
- **`ContextLoader`**: resolves fragment content from three source types — inline `data` array, PHP `callable` (receives id + metadata, returns message array), or JSON file path. Returns `null` with a log warning on failure
- **`ContextSelector`**: scores fragments against a task string and optional `hints` (type, tags). Resolves dependencies recursively. `selectByTokenLimit()` packs fragments into a token budget greedily by priority score
- **`ContextCache`**: simple TTL-based in-memory cache keyed by fragment id. `get()` returns `null` on miss or expiry. `set()`, `delete()`, `clear()`, `has()`
- `preloadPriority(minPriority)`, `loadByTags(tags)`, `unloadStale(maxAge)`, LRU cleanup on memory threshold, 5% random stale-eviction on every load

#### Tool Lazy Loading (`src/Tools/`)
- **`ToolLoader`**: replaces direct tool instantiation. `register(name, class|callable, metadata)` stores a class name or factory without instantiating. `load(name)` instantiates on first call and caches. `loadMany()`, `loadByCategory()`, `loadForTask(task)` (keyword-based subset), `getDefaultTools()`, `getAllTools()`, `unload()`, `unloadAll()`. All 18 builtin tools pre-registered
- **`LazyToolResolver`**: wraps a `ToolLoader`; exposes `resolve(name)` (auto-loads if `autoLoad=true`), `predictAndPreload(task)` (keyword heuristics), `getToolDefinitions(onlyLoaded)` (returns lightweight stubs for unloaded tools so the model can still reference them), `unloadUnused(keepTools)`
- New builtin tool stubs (registered in `ToolLoader`): **`EditFileTool`** (delegates to `FileEditTool`), **`SearchTool`** (grep-based multi-file search), **`PhpUnitTool`** (runs PHPUnit with optional filter/testsuite/coverage), **`GitTool`** (git subcommand wrapper with force-push-to-main guard), **`GitHubTool`** (gh CLI wrapper), **`TodoTool`** (delegates to `TodoWriteTool`)

#### Incremental Context Helper Classes
All six companion classes for `IncrementalContextManager` are now concrete implementations (previously the manager referenced them but they did not exist): `ContextDelta`, `Checkpoint`, `ContextSummary`, `CheckpointManager`, `ContextDiffer`, `ContextCompressor`

#### Lazy Context Helper Classes
All three companion classes for `LazyContextManager` are now concrete implementations: `ContextLoader`, `ContextSelector`, `ContextCache`

### Fixed

#### Sub-Agent Provider Inheritance (Critical)
- **`AgentSpawnConfig`**: added `providerConfig` field (array, default `[]`) to carry the parent agent's LLM credentials to the backend
- **`InProcessBackend::spawn()`**: when `providerConfig` is non-empty, creates a real `SuperAgent\Agent` instance (with live LLM connection) instead of the no-op `Agent\Agent` stub. Falls back to the stub only when no config is present (e.g. unit tests). Import aliases disambiguate `StubAgent` vs `RealAgent`
- **`AgentTool`**: added `setProviderConfig(array $config)` method. Added `$providerConfig` property. Passes config into `AgentSpawnConfig` on every `execute()` call. Fixed undefined `$params` variable in async output block (replaced with `$description`)
- **`Agent::__construct()`**: calls new `injectProviderConfigIntoAgentTools()` after tool initialisation. Iterates `$this->tools` and calls `setProviderConfig()` on any `AgentTool` instance, injecting the subset of config keys relevant to provider construction (`provider`, `api_key`, `model`, `base_url`, `max_tokens`)

#### WebFetchTool
- Added `fetchWithCurl()`: uses `curl_init` with `CURLOPT_RETURNTRANSFER`, auto-encoding, 5-redirect follow, browser-grade User-Agent (`Chrome/124`), and SSL peer verification. Throws on cURL error or HTTP ≥ 400
- Added `fetchWithStreamContext()`: used only when cURL is unavailable. Checks `allow_url_fopen`; throws a clear error if both mechanisms are absent. Uses `ignore_errors => true` to capture body on 4xx/5xx, then reads `$http_response_header[0]` to detect and throw on error status codes
- `fetchUrl()` now dispatches to `fetchWithCurl()` first, falling back to `fetchWithStreamContext()`
- Previously: silently returned error-page HTML for 4xx/5xx; failed with an opaque PHP warning when `allow_url_fopen` was off

#### WebSearchTool
- Replaced hard `ToolResult::error()` on missing `SEARCH_API_KEY` with automatic fallback
- Added `searchWithWebFetch(query, limit)`: fetches `https://html.duckduckgo.com/html/?q=…` via the new `fetchRawHtml()` helper (cURL or stream context), then calls `parseDuckDuckGoResults()` to extract `<a class="result__a">` links. Decodes DDG redirect wrappers (`//duckduckgo.com/l/?uddg=…`). Skips non-HTTP links
- Added `fetchRawHtml(url)`: standalone raw-HTML fetcher (cURL preferred) reused by the fallback path
- Added `parseDuckDuckGoResults(html, limit)`: regex-based parser; throws a descriptive error if DDG returns no parseable results, prompting the user to configure a proper API key
- Results from the fallback carry `source: webfetch_fallback` for observability

#### IncrementalContextManager
- Fixed `TypeError` in `estimateTokens()`: `AssistantMessage::$content` may be an array (tool use blocks); now JSON-encodes arrays before calling `strlen()`

### Changed
- **`Agent.php`**: added `use SuperAgent\Tools\Builtin\AgentTool` import; added `injectProviderConfigIntoAgentTools(array $config)` protected method called from constructor
- **`InProcessBackend.php`**: import `SuperAgent\Agent\Agent` aliased as `StubAgent`; import `SuperAgent\Agent` aliased as `RealAgent`
- **`AgentSpawnConfig`**: `providerConfig` is a named constructor parameter with default `[]`; fully backward compatible (no existing call sites need changes)
- **`LazyContextManager::registerContext()`**: now persists the `data` key from caller-supplied metadata into the registry entry so `ContextLoader` can find inline data

### Documentation
- **`README.md`**, **`README_CN.md`**, **`README_FR.md`**, **`README_CN.md`**: version badge bumped to `0.6.8`; added v0.6.8 feature section
- **`INSTALL.md`**, **`INSTALL_CN.md`**, **`INSTALL_FR.md`**, **`INSTALL_CN.md`**: version compatibility matrix updated; added "v0.6.8 Feature Configuration" section with code examples for `IncrementalContextManager`, `LazyContextManager`, `ToolLoader`, and WebSearch fallback

## [0.6.7] - 2026-04-04

### 🚀 Summary

This release introduces **Multi-Agent Orchestration**, enabling SuperAgent to automatically detect task complexity and spawn multiple specialized agents working in parallel. Key highlights:

- **Automatic Mode Detection**: Zero-configuration multi-agent activation based on task analysis
- **Parallel Execution**: Run up to 10+ agents simultaneously with real-time progress tracking
- **Claude Code Compatibility**: Seamless integration with exact Claude Code result format
- **Agent Communication**: Built-in mailbox system for inter-agent messaging
- **WebSocket Monitoring**: Live browser-based dashboard for multi-agent visualization
- **Multi-Language Docs**: Full documentation in English, Chinese, and French

### Added

#### Multi-Agent Parallel Tracking
- **AgentProgressTracker**: Individual agent progress monitoring with real-time token counting and activity tracking
- **ParallelAgentCoordinator**: Centralized coordinator for managing multiple concurrent agents with singleton pattern
- **ParallelAgentDisplay**: Console visualization for hierarchical team/agent progress display
- **WebSocket Server**: Real-time browser-based monitoring at ws://localhost:8765
- **HTML Dashboard**: Live progress dashboard at /public/dashboard.html
- **InProcessBackend Integration**: Seamless integration with existing Fiber-based execution

#### Automatic Multi-Agent Mode Detection
- **TaskAnalyzer**: Intelligent task complexity analysis with weighted scoring algorithm
- **AutoModeAgent**: Automatic mode selection based on task characteristics
- **Complexity Metrics**: 
  - Length analysis (character/line count)
  - Keyword detection (multi-task indicators)
  - Subtask identification (numbered lists, bullet points)
  - Tool requirement analysis
  - Estimated token calculation
- **Seamless Integration**: Zero-configuration auto-mode in main Agent class

#### Agent Communication & Collaboration
- **AgentMailbox System**: Persistent agent-to-agent messaging with filtering, archiving, and broadcast capabilities
- **SendMessage Tool**: Direct and broadcast messaging between agents with summary and priority support
- **AgentCommunicationProtocol**: Inter-agent message passing system
- **Message Types**: BROADCAST, DIRECT, REQUEST, RESPONSE
- **Message Queue**: Persistent message storage with filtering capabilities
- **Protocol Handlers**: Extensible message processing pipeline

#### Claude Code Compatibility
- **AgentToolResult**: Exact Claude Code-compatible result format for seamless integration
- **AgentTeamResult**: Aggregated multi-agent results with individual agent tracking
- **Result Aggregation**: Combined token counting, cost calculation, and message collection across all agents
- **Backward Compatibility**: Full support for existing single-agent workflows

#### Performance & Resource Management
- **PerformanceProfiler**: Agent execution performance tracking
- **AgentDependencyManager**: Topological sorting for dependent task execution
- **AgentPoolManager**: Resource pooling with max concurrency control
- **DistributedBackend**: Cross-process/machine agent distribution

#### Persistence & Recovery
- **AgentStateStore**: Persistent state management with SQLite backend
- **Checkpoint/Resume**: Automatic state recovery after failures
- **Session Persistence**: Cross-session agent state continuity

#### Developer Tools
- **Agent Templates**: Pre-configured agent patterns for common tasks
- **Command-Line Tools**: 
  - `superagent:agent:list` - List running agents
  - `superagent:agent:status` - Check agent status
  - `superagent:agent:stop` - Stop specific agents
  - `superagent:agent:monitor` - Real-time monitoring
- **Integration Examples**: Sample implementations for common use cases

#### Documentation
- **Multi-Language Support**: Added French documentation (README_FR.md, INSTALL_FR.md)
- **Chinese Documentation**: Created INSTALL_CN.md, updated README_CN.md with v0.6.7 features
- **Installation Guide**: Comprehensive multi-agent setup section in INSTALL.md
- **Code Examples**: Added examples for auto-mode, manual teams, agent communication, and WebSocket monitoring
- **Configuration Guide**: Detailed environment variables and configuration options for multi-agent features

#### Testing
- **Smoke Tests**: Added comprehensive smoke tests for multi-agent functionality
- **Mailbox Tests**: Agent communication and message queue testing
- **Result Aggregation Tests**: Validation of Claude Code-compatible result formats
- **Comprehensive Test Suite**: 50+ tests covering all new components
- **Integration Tests**: End-to-end multi-agent workflow validation
- **Performance Benchmarks**: Baseline performance metrics

### Changed
- **InProcessBackend**: Enhanced with progress tracking integration
- **Agent Class**: Added auto-mode support with backward compatibility
- **Swarm Mode**: Improved coordinator/worker separation

### Fixed
- **Parallel Execution**: Fixed race conditions in concurrent agent execution
- **Progress Aggregation**: Accurate token counting across multiple agents
- **Memory Management**: Optimized Fiber stack allocation

### Technical Details

#### Task Complexity Scoring Algorithm
```
Score = (0.3 × length) + (0.25 × keywords) + (0.25 × subtasks) + (0.15 × tools) + (0.05 × tokens)
Threshold: Score > 50 = Multi-Agent Mode
```

#### WebSocket Protocol
```json
{
  "type": "progress_update",
  "agentId": "agent-123",
  "progress": {
    "tokens": { "input": 1500, "output": 750 },
    "activity": "Processing task",
    "status": "running"
  }
}
```

#### Performance Metrics
- Single agent overhead: < 2ms
- Multi-agent coordination: < 10ms per agent
- WebSocket latency: < 50ms
- Memory per agent: ~2MB

### Migration Guide

#### Enable Auto-Mode (Recommended)
```php
// Automatic mode detection - no parameters needed!
$agent = new Agent($provider, $config);
$agent->enableAutoMode(); // That's it!

// The agent now automatically detects when to use multi-agent mode
$result = $agent->run("Complex task requiring multiple agents...");
```

#### Manual Multi-Agent Mode
```php
use SuperAgent\Swarm\ParallelAgentCoordinator;
use SuperAgent\Swarm\ParallelAgentDisplay;

$coordinator = ParallelAgentCoordinator::getInstance();
$display = new ParallelAgentDisplay();

// Register agents
$tracker1 = $coordinator->registerAgent('agent-1', 'Research Agent');
$tracker2 = $coordinator->registerAgent('agent-2', 'Code Writer');

// Monitor progress
$display->render($coordinator);
```

#### WebSocket Monitoring
```javascript
const ws = new WebSocket('ws://localhost:8765');
ws.onmessage = (event) => {
  const data = JSON.parse(event.data);
  console.log(`Agent ${data.agentId}: ${data.progress.activity}`);
};
```

### Dependencies
- PHP Ratchet/Pawl (WebSocket support)
- React/EventLoop (Async operations)
- SQLite3 (State persistence)

---

## [0.6.6] - 2026-04-03

### Added
- **Smart Context Window** — Dynamic token allocation between thinking and context based on task complexity
  - `SmartContextManager` — main manager that analyzes prompts, allocates budgets, supports per-task override (`options['context_strategy']` > config toggle) with strategy auto-detection or manual forcing via string/enum
  - `TaskComplexity` — heuristic analyzer scoring prompts (0.0–1.0) based on complexity keywords (refactor, architect, debug), simplicity keywords (list, show, read), multi-step indicators, prompt length, code presence, and question detection; maps scores to ContextStrategy
  - `ContextStrategy` enum — `deep_thinking` (60/40 split, keep 4 recent), `balanced` (40/60 split, keep 8), `broad_context` (15/85 split, keep 16); each defines thinking/context ratios and compaction aggressiveness
  - `BudgetAllocation` — immutable result with thinking/context token budgets, compaction keep-recent count, complexity score, percentage helpers, and serialization
  - QueryEngine integration: analyzes prompt at run() start, sets thinking budget and stores allocation for compaction decisions
- New `smart_context` configuration section in `config/superagent.php` with `enabled`, `total_budget_tokens`, `min_thinking_budget`, and `max_thinking_budget` settings
- New `smart_context` experimental feature flag
- `SmartContextManager` registered as conditional singleton in `SuperAgentServiceProvider`

### Changed
- `QueryEngine` — new optional `?SmartContextManager` constructor parameter; `run()` analyzes prompt complexity at start and adjusts thinking budget; per-task override via `options['context_strategy']`

### Tests
- 23 new SmartContext unit tests (55 assertions):
  - `SmartContextTest` — strategy ratios/compaction, complex/simple/balanced task detection, short question, long prompt effect, multi-step detection, code detection, describe, allocation percentages/describe/toArray, force strategy (enum/string/null reset), min/max thinking budget enforcement, isEnabled, total budget, allocation sums to total

## [0.6.5] - 2026-04-03

### Added
- **Knowledge Graph** — Cross-agent shared knowledge graph for multi-agent collaboration
  - `KnowledgeGraph` — in-memory graph with JSON persistence, node/edge CRUD, deduplication, query API (getFilesModifiedBy, getAgentsForFile, getHotFiles, getDecisions, searchNodes, getSummary), import/export
  - `GraphCollector` — captures tool execution events (Read→READ edge, Edit→MODIFIED, Write→CREATED, Grep→SEARCHED, Glob→FILE nodes, Bash→EXECUTED) with per-agent tracking, decision recording, dependency/symbol tracking
  - `KnowledgeGraphManager` — high-level API for querying, clearing, import/export, and statistics
  - `KnowledgeNode` — graph node with type (FILE, SYMBOL, AGENT, DECISION, TOOL), label, metadata, access counter
  - `KnowledgeEdge` — directed edge with type (READ, MODIFIED, CREATED, DEPENDS_ON, DECIDED, SEARCHED, EXECUTED, DEFINED_IN), agent attribution, deduplication key
  - `NodeType` enum — FILE, SYMBOL, AGENT, DECISION, TOOL
  - `EdgeType` enum — READ, MODIFIED, CREATED, DEPENDS_ON, DECIDED, SEARCHED, EXECUTED, DEFINED_IN
- New `knowledge_graph` configuration section in `config/superagent.php` with `enabled` and `storage_path` settings
- New `knowledge_graph` experimental feature flag
- `KnowledgeGraphManager` registered as conditional singleton in `SuperAgentServiceProvider`

- **Checkpoint & Resume** — Periodic state snapshots for crash recovery and long-running task resumption
  - `CheckpointManager` — main manager with configurable interval (every N turns), per-task override (`options['checkpoint']` > config toggle), auto-pruning, and resume with full message deserialization
  - `CheckpointStore` — file-based persistence (one JSON file per checkpoint in a directory), with list/load/delete/clear/prune/statistics operations, session filtering, and turn-count tiebreaker sorting
  - `Checkpoint` — immutable state snapshot: serialized messages, turnCount, totalCostUsd, turnOutputTokens, budgetTrackerState, collectorState, model, prompt, metadata
  - `MessageSerializer` — serializes/deserializes all Message subclasses (UserMessage, AssistantMessage, ToolResultMessage) with full ContentBlock and Usage round-trip support, including tool_use, tool_result, and thinking blocks
  - `CheckpointCommand` — Artisan CLI (`superagent:checkpoint`) with 6 sub-commands: `list` (with `--session` filter), `show`, `delete`, `clear` (with `--session`), `prune` (with `--keep`), `stats`
  - QueryEngine integration: `maybeCheckpoint()` called after each turn, per-task override via `options['checkpoint']`
- New `checkpoint` configuration section in `config/superagent.php` with `enabled`, `interval`, `max_per_session`, and `storage_path` settings
- New `checkpoint` experimental feature flag
- `CheckpointManager` registered as conditional singleton in `SuperAgentServiceProvider`; `CheckpointCommand` registered as Artisan command

- **Skill Distillation** — Auto-distills successful expensive-model executions into reusable skill templates for cheaper models
  - `DistillationEngine` — analyzes execution traces, generalizes specific values into template parameters, selects target model tier via cost-tier mapping (Opus→Sonnet, Sonnet→Haiku, GPT-4o→GPT-4o-mini), generates step-by-step Markdown skill templates, estimates cost savings percentage
  - `DistillationStore` — persistent JSON storage for distilled skills with CRUD, search, usage tracking, import/export, and savings statistics
  - `DistillationManager` — high-level API for distillation triggering, skill management, and usage recording
  - `ExecutionTrace` — captures tool call sequence, model, cost, tokens from `AgentResult` message history; provides `getUsedTools()` and `getToolSequenceSummary()` for analysis
  - `ToolCallRecord` — individual tool call with input generalization (`generalizeInput()` replaces cwd prefix with `{{cwd}}`) and input summarization
  - `DistilledSkill` — generated skill with source/target models, required tools, template parameters, cost savings estimate, usage counter
  - `DistillCommand` — Artisan CLI (`superagent:distill`) with 7 sub-commands: `list` (with `--search`), `show`, `delete`, `clear`, `export`, `import`, `stats`
- New `skill_distillation` configuration section in `config/superagent.php` with `enabled`, `min_steps`, `min_cost_usd`, and `storage_path` settings
- New `skill_distillation` experimental feature flag
- `DistillationManager` registered as conditional singleton in `SuperAgentServiceProvider`; `DistillCommand` registered as Artisan command

- **Adaptive Feedback** — Self-improving agent that learns from user corrections and automatically generates Guardrails rules or Memory entries from recurring patterns
  - `CorrectionStore` — persistent JSON storage for correction patterns with full CRUD, search, import/export, and statistics tracking
  - `CorrectionCollector` — captures denial events and user corrections, normalizes them into generalizable patterns (e.g., `rm -rf /foo` → `bash: rm -rf`), with 5 recording methods: `recordDenial`, `recordCorrection`, `recordRevert`, `recordUnwantedContent`, `recordRejection`
  - `AdaptiveFeedbackEngine` — evaluates patterns against configurable threshold, promotes tool denials to Guardrails rules (warn/deny based on frequency), promotes behavior corrections to Memory entries (feedback type), with event listeners for `feedback.promoted`, `feedback.rule_generated`, `feedback.memory_generated`
  - `FeedbackManager` — high-level API providing list/show/delete/clear/import/export/promote/stats operations, plus auto-promotion and suggestion tracking
  - `CorrectionPattern` — pattern with ID, category, occurrences, reasons history, promotion status, timestamps, and serialization
  - `CorrectionCategory` enum — `tool_denied`, `output_rejected`, `behavior_correction`, `edit_reverted`, `content_unwanted` with category→promotion-type mapping
  - `PromotionResult` — immutable result of pattern-to-rule/memory promotion with generated content
  - `FeedbackCommand` — Artisan CLI (`superagent:feedback`) with 8 sub-commands: `list` (with `--category` and `--search` filters), `show`, `delete`, `clear`, `export` (to JSON file), `import` (from JSON file), `promote` (force-promote), `stats` (with approaching-threshold suggestions)
- New `adaptive_feedback` configuration section in `config/superagent.php` with `enabled`, `promotion_threshold`, `auto_promote`, and `storage_path` settings
- New `adaptive_feedback` experimental feature flag
- `FeedbackManager`, `CorrectionStore` registered as conditional singletons in `SuperAgentServiceProvider`; `FeedbackCommand` registered as Artisan command

- **Cost Autopilot** — Intelligent budget control system that monitors cumulative spending and automatically escalates through cost-saving actions to prevent budget overruns
  - `CostAutopilot` — main engine that evaluates budget thresholds after each provider call, tracks fired thresholds to prevent re-triggering, resolves model downgrades via tier hierarchy, and emits events (`autopilot.warn`, `autopilot.downgrade`, `autopilot.compact`, `autopilot.halt`)
  - `BudgetConfig` — configuration with session/monthly budget limits, customizable escalation thresholds (default: 50% warn, 70% compact, 80% downgrade, 95% halt), model tier definitions, and validation
  - `BudgetTracker` — persistent cross-session spending tracker with daily/monthly period accumulation, JSON file storage with atomic writes, delta-based recording, and data pruning
  - `ModelTier` — model tier definition with pricing data and priority ordering; includes preset hierarchies for Anthropic (Opus → Sonnet → Haiku) and OpenAI (GPT-4o → GPT-4o-mini → GPT-3.5-turbo)
  - `AutopilotDecision` — immutable decision result describing actions to take (downgrade, compact, warn, halt), new/previous model names, tier info, and budget utilization percentage
  - `CostAction` enum — `downgrade_model`, `compact_context`, `warn`, `halt`
  - `ThresholdRule` — threshold definition binding a budget percentage to an action with optional message
  - Auto-detection of model tiers from the default provider when not explicitly configured
- New `cost_autopilot` configuration section in `config/superagent.php` with `enabled`, `session_budget_usd`, `monthly_budget_usd`, `thresholds`, `tiers`, and `storage_path` settings
- New `cost_autopilot` experimental feature flag
- `CostAutopilot` registered as conditional singleton in `SuperAgentServiceProvider` with automatic `BudgetTracker` wiring and provider-based tier detection

- **Pipeline DSL** — Declarative YAML workflow engine for orchestrating multi-agent pipelines with dependency resolution, failure handling, and inter-step data flow
  - `PipelineEngine` — main engine that loads YAML pipeline definitions, resolves execution order via topological sort, manages step lifecycle (retry, approval gates, events), and integrates with the Swarm agent backend via injectable `agentRunner` and `approvalHandler` callbacks
  - `PipelineConfig` — YAML parsing with multi-file merge, validation (duplicate names, unknown dependencies, output references, input definitions), and default propagation (failure_strategy, timeout, max_retries)
  - `PipelineDefinition` — immutable pipeline definition with input validation, default application, output template resolution, and trigger matching
  - `PipelineContext` — runtime context tracking step results, inputs, custom variables, cancellation state, and template variable resolution (`{{inputs.*}}`, `{{steps.*.output/status/error}}`, `{{vars.*}}`)
  - `PipelineResult` / `StepResult` — immutable execution results with summary statistics (completed/failed/skipped counts, duration)
  - **6 step types**:
    - `AgentStep` — execute a named agent with prompt templates, model override, isolation mode, read-only flag, `input_from` context injection, and `buildSpawnConfig()` for Swarm integration
    - `ParallelStep` — fan-out multiple sub-steps for concurrent execution with configurable `wait_all` behavior
    - `ConditionalStep` — gate execution on conditions: `step_succeeded`, `step_failed`, `input_equals`, `output_contains`, `expression` (with 7 comparison operators)
    - `ApprovalStep` — pause pipeline for user approval with configurable message, timeout, and `required_approvers`
    - `TransformStep` — transform/aggregate data between steps: `merge` (combine outputs), `template` (build strings), `extract` (pull fields), `map` (iterate arrays)
  - `StepFactory` — recursive YAML-to-step parser supporting nested parallel/conditional composition and automatic `when` clause wrapping
  - `FailureStrategy` enum — `abort` (stop pipeline), `continue` (log and proceed), `retry` (up to `max_retries`)
  - `StepStatus` enum — PENDING, RUNNING, COMPLETED, FAILED, SKIPPED, WAITING_APPROVAL, CANCELLED
  - `LoopStep` — repeat a body of steps until exit conditions are met or max iterations reached; supports 5 exit condition types (`output_contains`, `output_not_contains`, `all_passed` for multi-reviewer unanimous approval, `any_passed`, `expression`), iteration variable tracking (`loop.<name>.iteration`/`loop.<name>.max`), composable with parallel/conditional/agent inner steps, and `loop.iteration` events
  - Event system with 7 events: `pipeline.start`, `pipeline.end`, `step.start`, `step.end`, `step.retry`, `step.skip`, `loop.iteration`
  - Example configuration at `examples/pipeline.yaml` with code-review, deploy, and research pipeline templates
- New `pipelines` configuration section in `config/superagent.php` with `enabled` and `files` settings
- New `pipelines` experimental feature flag
- `PipelineEngine` registered as conditional singleton in `SuperAgentServiceProvider`

### Changed
- `QueryEngine` — new optional `?CheckpointManager` constructor parameter; `run()` loop calls `maybeCheckpoint()` after each turn; per-task override via `options['checkpoint']`

### Tests
- 33 new KnowledgeGraph unit tests (77 assertions):
  - `KnowledgeGraphTest` — node add/get/find/touch/getByType, edge add/dedup/getFrom/getTo/getByAgent, query API (filesModifiedBy, agentsForFile, hotFiles, searchNodes, decisions, summary), persistence, clear, statistics, export/import/dedup
  - `GraphCollectorTest` — record Read/Edit/Write/Bash/Grep/Glob tool calls, skip errors, record decisions/dependencies/symbols, set agent name, multiple agents on shared file, skip missing input
- 25 new Checkpoint unit tests (65 assertions):
  - `MessageSerializerTest` — UserMessage/AssistantMessage/ToolResultMessage serialize+deserialize round-trips, text/tool_use/thinking block preservation, Usage with cache tokens, serializeAll/deserializeAll, unknown class error
  - `CheckpointManagerTest` — enable/disable (config vs force override vs null fallback), maybeCheckpoint interval logic (interval=3, skip turn 0, disabled), createCheckpoint with serialized messages, resume with deserialized messages (type verification), getLatest, list/delete/clear, auto-prune on checkpoint, statistics, interval getter
- 31 new SkillDistillation unit tests (79 assertions):
  - `ExecutionTraceTest` — used tools extraction, tool sequence summary, serialization round-trip
  - `DistillationEngineTest` — successful distillation, custom name, store persistence, duplicate skip, too-few-steps skip, too-cheap skip, error-trace skip, model downgrade paths (Opus→Sonnet, Sonnet→Haiku, GPT-4o→mini, unknown→same), savings estimation, template frontmatter/steps/tool-instructions, parameter detection (file/command/search/task_description)
  - `DistillationStoreTest` — save/get, findByName, getAll, search, delete, clear, recordUsage, persistence, export/import, duplicate skip on import, statistics with savings calculation

## [0.6.2] - 2026-04-03

### Added
- **Adaptive Feedback** — Self-improving agent that learns from user corrections and automatically generates Guardrails rules or Memory entries from recurring patterns
  - `CorrectionStore` — persistent JSON storage for correction patterns with full CRUD, search, import/export, and statistics tracking
  - `CorrectionCollector` — captures denial events and user corrections, normalizes them into generalizable patterns (e.g., `rm -rf /foo` → `bash: rm -rf`), with 5 recording methods: `recordDenial`, `recordCorrection`, `recordRevert`, `recordUnwantedContent`, `recordRejection`
  - `AdaptiveFeedbackEngine` — evaluates patterns against configurable threshold, promotes tool denials to Guardrails rules (warn/deny based on frequency), promotes behavior corrections to Memory entries (feedback type), with event listeners for `feedback.promoted`, `feedback.rule_generated`, `feedback.memory_generated`
  - `FeedbackManager` — high-level API providing list/show/delete/clear/import/export/promote/stats operations, plus auto-promotion and suggestion tracking
  - `CorrectionPattern` — pattern with ID, category, occurrences, reasons history, promotion status, timestamps, and serialization
  - `CorrectionCategory` enum — `tool_denied`, `output_rejected`, `behavior_correction`, `edit_reverted`, `content_unwanted` with category→promotion-type mapping
  - `PromotionResult` — immutable result of pattern-to-rule/memory promotion with generated content
  - `FeedbackCommand` — Artisan CLI (`superagent:feedback`) with 8 sub-commands: `list` (with `--category` and `--search` filters), `show`, `delete`, `clear`, `export` (to JSON file), `import` (from JSON file), `promote` (force-promote), `stats` (with approaching-threshold suggestions)
- New `adaptive_feedback` configuration section in `config/superagent.php` with `enabled`, `promotion_threshold`, `auto_promote`, and `storage_path` settings
- New `adaptive_feedback` experimental feature flag
- `FeedbackManager`, `CorrectionStore` registered as conditional singletons in `SuperAgentServiceProvider`; `FeedbackCommand` registered as Artisan command

- **Cost Autopilot** — Intelligent budget control system that monitors cumulative spending and automatically escalates through cost-saving actions to prevent budget overruns
  - `CostAutopilot` — main engine that evaluates budget thresholds after each provider call, tracks fired thresholds to prevent re-triggering, resolves model downgrades via tier hierarchy, and emits events (`autopilot.warn`, `autopilot.downgrade`, `autopilot.compact`, `autopilot.halt`)
  - `BudgetConfig` — configuration with session/monthly budget limits, customizable escalation thresholds (default: 50% warn, 70% compact, 80% downgrade, 95% halt), model tier definitions, and validation
  - `BudgetTracker` — persistent cross-session spending tracker with daily/monthly period accumulation, JSON file storage with atomic writes, delta-based recording, and data pruning
  - `ModelTier` — model tier definition with pricing data and priority ordering; includes preset hierarchies for Anthropic (Opus → Sonnet → Haiku) and OpenAI (GPT-4o → GPT-4o-mini → GPT-3.5-turbo)
  - `AutopilotDecision` — immutable decision result describing actions to take (downgrade, compact, warn, halt), new/previous model names, tier info, and budget utilization percentage
  - `CostAction` enum — `downgrade_model`, `compact_context`, `warn`, `halt`
  - `ThresholdRule` — threshold definition binding a budget percentage to an action with optional message
  - Auto-detection of model tiers from the default provider when not explicitly configured
- New `cost_autopilot` configuration section in `config/superagent.php` with `enabled`, `session_budget_usd`, `monthly_budget_usd`, `thresholds`, `tiers`, and `storage_path` settings
- New `cost_autopilot` experimental feature flag
- `CostAutopilot` registered as conditional singleton in `SuperAgentServiceProvider` with automatic `BudgetTracker` wiring and provider-based tier detection

- **Pipeline DSL** — Declarative YAML workflow engine for orchestrating multi-agent pipelines with dependency resolution, failure handling, and inter-step data flow
  - `PipelineEngine` — main engine that loads YAML pipeline definitions, resolves execution order via topological sort, manages step lifecycle (retry, approval gates, events), and integrates with the Swarm agent backend via injectable `agentRunner` and `approvalHandler` callbacks
  - `PipelineConfig` — YAML parsing with multi-file merge, validation (duplicate names, unknown dependencies, output references, input definitions), and default propagation (failure_strategy, timeout, max_retries)
  - `PipelineDefinition` — immutable pipeline definition with input validation, default application, output template resolution, and trigger matching
  - `PipelineContext` — runtime context tracking step results, inputs, custom variables, cancellation state, and template variable resolution (`{{inputs.*}}`, `{{steps.*.output/status/error}}`, `{{vars.*}}`)
  - `PipelineResult` / `StepResult` — immutable execution results with summary statistics (completed/failed/skipped counts, duration)
  - **6 step types**:
    - `AgentStep` — execute a named agent with prompt templates, model override, isolation mode, read-only flag, `input_from` context injection, and `buildSpawnConfig()` for Swarm integration
    - `ParallelStep` — fan-out multiple sub-steps for concurrent execution with configurable `wait_all` behavior
    - `ConditionalStep` — gate execution on conditions: `step_succeeded`, `step_failed`, `input_equals`, `output_contains`, `expression` (with 7 comparison operators)
    - `ApprovalStep` — pause pipeline for user approval with configurable message, timeout, and `required_approvers`
    - `TransformStep` — transform/aggregate data between steps: `merge` (combine outputs), `template` (build strings), `extract` (pull fields), `map` (iterate arrays)
    - `LoopStep` — repeat a body of steps until exit conditions are met or max iterations reached; supports 5 exit condition types, iteration variable tracking, composable inner steps, and `loop.iteration` events
  - `StepFactory` — recursive YAML-to-step parser supporting nested parallel/conditional/loop composition and automatic `when` clause wrapping
  - `FailureStrategy` enum — `abort` (stop pipeline), `continue` (log and proceed), `retry` (up to `max_retries`)
  - `StepStatus` enum — PENDING, RUNNING, COMPLETED, FAILED, SKIPPED, WAITING_APPROVAL, CANCELLED
  - Event system with 7 events: `pipeline.start`, `pipeline.end`, `step.start`, `step.end`, `step.retry`, `step.skip`, `loop.iteration`
  - Example configuration at `examples/pipeline.yaml` with code-review, deploy, review-fix-loop, and research pipeline templates
- New `pipelines` configuration section in `config/superagent.php` with `enabled` and `files` settings
- New `pipelines` experimental feature flag
- `PipelineEngine` registered as conditional singleton in `SuperAgentServiceProvider`

### Changed
- `QueryEngine` — new optional `?CostAutopilot` constructor parameter; `run()` loop now evaluates autopilot after each provider call, applies model downgrades via `provider->setModel()`, injects system notice on downgrade, and performs cost-driven context compaction; new `applyCostAutopilotDecision()` and `compactMessagesForCost()` methods

### Tests
- 68 new AdaptiveFeedback unit tests (135 assertions)
- 45 new CostAutopilot unit tests (128 assertions)
- 93 new Pipeline unit tests (213 assertions)

## [0.6.1] - 2026-04-03

### Added
- **Guardrails DSL** — Declarative YAML rule engine for security, cost, compliance, and rate-limiting policies, evaluated on every tool call within the PermissionEngine pipeline
  - `GuardrailsEngine` — main engine that loads YAML rule files, evaluates priority-ordered rule groups against runtime context, supports `first_match` and `all_matching` evaluation modes
  - `GuardrailsConfig` — YAML parsing with multi-file merge, validation (duplicate names, missing params), and `{{cwd}}` template variable resolution
  - `GuardrailsResult` — evaluation result with conversion to `PermissionDecision` and `HookResult` for seamless integration
  - `RuntimeContext` — immutable snapshot of all runtime state (tool info, session cost, token counts, budget percentage, turn count, elapsed time, working directory)
  - `RuntimeContextCollector` — stateful collector wired into `QueryEngine` loop, accumulates cost/token/turn data and builds context snapshots per tool call
  - `RateTracker` — in-memory sliding window counter for rate-limiting conditions
  - **7 condition types**: `tool` (name matching), `tool_content` (extracted content), `tool_input` (specific input fields), `session` (cost/budget/elapsed), `agent` (turn count/model), `token` (session/current totals), `rate` (sliding window)
  - **3 logical combinators**: `all_of` (AND), `any_of` (OR), `not` (negation) — composable into arbitrary depth condition trees
  - **8 action types**: `deny`, `allow`, `ask`, `warn`, `log`, `pause`, `rate_limit`, `downgrade_model`
  - `ConditionFactory` — recursive parser that converts YAML condition arrays into `ConditionInterface` trees
  - `Comparator` — generic comparison utility supporting 9 operators: `gt`, `gte`, `lt`, `lte`, `eq`, `contains`, `starts_with`, `matches` (glob), `any_of`
  - Example configuration at `examples/guardrails.yaml` with security, cost, rate-limiting, compliance, and agent guardrail groups
- New `guardrails` configuration section in `config/superagent.php` with `enabled`, `files`, and `integration` settings
- `GuardrailsEngine` registered as conditional singleton in `SuperAgentServiceProvider`

### Changed
- `PermissionEngine` — new Step 1.5 (Guardrails DSL evaluation) inserted between existing rule-based checks (Step 1) and bash-specific checks (Step 2); accepts optional `?GuardrailsEngine` constructor parameter; new `setRuntimeContextCollector()` method for runtime state injection
- `QueryEngine` — new optional `?RuntimeContextCollector` constructor parameter; `run()` loop now feeds cost/token/turn data to the collector after each provider call
- `AnthropicProvider::formatTools()` — strips `category` field from tool definitions before sending to API, fixing `tools.0.custom.category: Extra inputs are not permitted` error

### Fixed
- **Anthropic API compatibility** — `AnthropicProvider::formatTools()` no longer sends the internal `category` field to the Anthropic API, which rejected it as an unknown field
- **FileHistoryTest flakiness** — `testGitAttributionCreatesCommit` no longer depends on the real git staging area state; test now verifies the disabled-path behavior via `setEnabled(false)` for deterministic results

### Tests
- 53 new Guardrails unit tests (114 assertions):
  - `ComparatorTest` — all 9 operators, edge cases (non-numeric, non-string inputs)
  - `ConditionFactoryTest` — YAML-to-condition-tree parsing for all condition types, logical combinators, error handling
  - `GuardrailsEngineTest` — first_match/all_matching modes, priority ordering, disabled groups, cost-based rules, composite conditions, reload, statistics, result-to-PermissionDecision conversion
  - `GuardrailsConfigTest` — minimal config, defaults parsing, priority sorting, validation errors (duplicate names, missing params, invalid actions), template vars, file-not-found
  - `RateTrackerTest` — empty state, recording, rate detection, key isolation, reset

## [0.6.0] - 2026-04-02

### Added
- **Bridge Mode** — Provider-agnostic enhancement proxy that injects Claude Code optimization mechanisms into non-Anthropic models (OpenAI, Bedrock, Ollama, OpenRouter). Anthropic/Claude is never wrapped — it natively has these optimizations
  - `EnhancedProvider` — decorator implementing `LLMProvider` that wraps any non-Anthropic provider with an ordered enhancer pipeline (pre-request modification + post-response enhancement)
  - `EnhancerInterface` — contract for all enhancers: `enhanceRequest()` modifies messages/tools/systemPrompt/options by reference; `enhanceResponse()` post-processes `AssistantMessage`
  - `BridgeFactory` — factory with `createProvider()` (for HTTP proxy) and `wrapProvider()` (for SDK auto-enhance), resolves backend provider + enhancer pipeline from config
  - `BridgeToolProxy` — lightweight `ToolInterface` wrapper for external tool definitions; `execute()` throws (bridge never executes tools — the client does)
- **8 Bridge Enhancers** (each independently toggleable via `bridge.enhancers.*` config):
  - `SystemPromptEnhancer` (P0) — injects CC's optimized system prompt sections (task philosophy, tool usage, output efficiency, security guardrails) via `SystemPromptBuilder`; prepends to client's existing prompt with `# Client Instructions` separator; result cached across calls
  - `ContextCompactionEnhancer` (P0) — truncates old tool result content exceeding threshold (default 2000 chars), strips thinking blocks from old assistant messages; preserves recent N messages (default 10) untouched
  - `BashSecurityEnhancer` (P0) — intercepts bash/shell tool_use blocks in responses, validates commands through `BashSecurityValidator` (23-point check); dangerous commands replaced with `[Bridge Security]` text warning including check ID and reason
  - `MemoryInjectionEnhancer` (P1) — loads cross-session memories from `.claude/memory/` directory, parses YAML frontmatter (name/type/description), injects as `# Memories` section in system prompt
  - `ToolSchemaEnhancer` (P1) — fixes JSON Schema issues (empty `properties: []` → `properties: {}`), applies configurable description enhancements from `bridge.tool_enhancements` map
  - `ToolSummaryEnhancer` (P1) — rule-based truncation of verbose old tool results (keeps first N lines + char count indicator); preserves recent results unmodified
  - `TokenBudgetEnhancer` (P2) — tracks output tokens across requests, detects diminishing returns (3+ continuations with <500 token deltas), injects metadata hints (`bridge_diminishing_returns`, `bridge_total_output_tokens`)
  - `CostTrackingEnhancer` (P2) — per-request cost calculation via `CostCalculator`, USD budget enforcement (throws `SuperAgentException` on exhaustion), injects cost metadata (`bridge_request_cost_usd`, `bridge_total_cost_usd`)
- **Bridge HTTP Proxy** — OpenAI-compatible API endpoints for tools like Codex CLI:
  - `POST /v1/chat/completions` — accepts OpenAI Chat Completions format, returns SSE stream or JSON
  - `POST /v1/responses` — accepts OpenAI Responses API format (Codex CLI), returns SSE events or JSON
  - `GET /v1/models` — returns available model list
  - `BridgeAuth` middleware — Bearer token authentication against `bridge.api_keys` config (empty = no auth for dev)
  - `BridgeServiceProvider` — conditional route registration when `bridge_mode` feature flag is enabled
- **Bridge Format Adapters**:
  - `OpenAIMessageAdapter` — bidirectional conversion between OpenAI Chat Completions format and internal `Message` objects; extracts system messages as `$systemPrompt`; handles `role: "tool"` → `ToolResultMessage`, `tool_calls` → `ContentBlock::toolUse()`; generates OpenAI completion response format with usage
  - `ResponsesApiAdapter` — converts Responses API `input[]` items (`message`, `function_call`, `function_call_output`) to internal messages; generates response output items and SSE stream events (`response.created`, `response.output_item.added`, `response.content_part.delta`, `response.function_call_arguments.delta`, `response.completed`)
  - `OpenAIStreamTranslator` — translates `AssistantMessage` into OpenAI Chat Completions SSE chunks (`data: {...}\n\n`); handles role declaration, text deltas, indexed tool_calls, finish_reason, usage, `[DONE]` sentinel
- **SDK Auto-Enhance** — `Agent::maybeWrapWithBridge()` automatically wraps non-Anthropic providers with `EnhancedProvider` based on 3-level priority:
  1. Per-instance: `new Agent(['provider' => 'openai', 'bridge_mode' => true/false])`
  2. Config: `bridge.auto_enhance` setting
  3. Feature flag: `ExperimentalFeatures::enabled('bridge_mode')`
  4. Default: off (conservative — must be explicitly enabled)
- **Bridge configuration section** in `config/superagent.php`:
  - `bridge.auto_enhance` — global SDK auto-enhance toggle (null = use feature flag)
  - `bridge.provider` — backend provider for HTTP proxy mode
  - `bridge.api_keys` — comma-separated auth keys for HTTP endpoints
  - `bridge.model_map` — inbound→backend model name mapping
  - `bridge.max_tokens` — default max output tokens
  - `bridge.enhancers.*` — per-enhancer on/off toggles
- **Provider configs** — added `openai`, `openrouter`, `ollama` provider configurations in `config/superagent.php` (previously only `anthropic` was configured)
- **AssistantMessage::$metadata** — new `array` property for provider/bridge metadata (used by `CostTrackingEnhancer`, `TokenBudgetEnhancer`, `OpenRouterProvider`)

### Changed
- `bridge_mode` experimental feature flag — changed from `[NOT IMPLEMENTED]` placeholder to fully functional Bridge Mode
- `SuperAgentServiceProvider::boot()` — conditionally registers `BridgeServiceProvider` when `bridge_mode` is enabled
- `Agent::resolveProvider()` — now calls `maybeWrapWithBridge()` to auto-enhance non-Anthropic providers

### Removed
- `voice_mode` experimental feature flag — removed from config, `ExperimentalFeatures` env map, and all documentation (README, README.zh-CN, INSTALL, INSTALL.zh-CN)

### Tests
- 51 new Bridge unit tests (135 assertions):
  - `EnhancedProviderTest` — decorator pipeline, enhancer ordering, response modification
  - `OpenAIMessageAdapterTest` — system prompt extraction, tool_calls conversion, round-trip, completion response format
  - `ResponsesApiAdapterTest` — string/item input, function_call/output items, mixed conversation, stream events
  - `BashSecurityEnhancerTest` — safe passthrough, command substitution blocking, non-bash tool passthrough
  - `ContextCompactionEnhancerTest` — short conversation skip, old result truncation, recent preservation
  - `SystemPromptEnhancerTest` — injection, prepend, caching (Orchestra Testbench)
  - `ToolSchemaEnhancerTest` — empty properties fix, non-empty preservation (Orchestra Testbench)
  - `ToolSummaryEnhancerTest` — short passthrough, old truncation, recent preservation
  - `CostTrackingEnhancerTest` — metadata tracking, accumulation, budget enforcement, reset
  - `BridgeToolProxyTest` — properties, execute throws
  - `OpenAIStreamTranslatorTest` — text/tool_call translation, model/id propagation, usage in finish chunk

## [0.5.7] - 2026-04-01

### Added
- **Telemetry Master Switch** — hierarchical telemetry control: new `telemetry.enabled` master gate in config; all 5 telemetry subsystems (TracingManager, MetricsCollector, StructuredLogger, CostTracker, EventDispatcher) now require both the master switch AND their individual flag to be enabled. When master is off, no data is collected regardless of subsystem settings
- **Security Prompt Guardrails** — new `security_guardrails` config flag; when enabled, safety instructions are injected into SystemPromptBuilder's intro section to restrict security-related operations (dual-use tools, destructive techniques). Disabled by default
- **Experimental Feature Flags** — 15 granular feature flags with master switch (`experimental.enabled`) in config, each backed by env vars:
  - `ultrathink` — gate ultrathink keyword boost in ThinkingConfig
  - `token_budget` — gate TokenBudgetTracker creation in QueryEngine
  - `prompt_cache_break_detection` — gate auto prompt caching in AnthropicProvider
  - `builtin_agents` — gate ExploreAgent/PlanAgent registration in AgentManager
  - `verification_agent` — gate VerificationAgent registration in AgentManager
  - `plan_interview` — gate Plan V2 interview phase in EnterPlanModeTool
  - `agent_triggers` — gate `schedule_cron` tool in BuiltinToolRegistry
  - `agent_triggers_remote` — gate `remote_trigger` tool in BuiltinToolRegistry
  - `extract_memories` — gate session memory extraction default in CompressionConfig
  - `compaction_reminders` — gate auto-compact default in CompressionConfig
  - `cached_microcompact` — gate micro-compact default in CompressionConfig
  - `team_memory` — gate `team_create`/`team_delete` tools in BuiltinToolRegistry
  - `bash_classifier` — gate classifier-assisted bash permission checks in PermissionEngine
  - `bridge_mode` — placeholder for Bridge Mode (implemented in v0.6.0)
- **ExperimentalFeatures env fallback** — `ExperimentalFeatures::enabled()` now falls back to env vars (via `$_ENV`/`getenv()`) when running outside a Laravel application (e.g. unit tests without a booted container), with `configAvailable()` detection

### Changed
- **BuiltinToolRegistry** — tool registration now split into always-available core tools and feature-flag-gated experimental tools (`schedule_cron`, `remote_trigger`, `team_create`, `team_delete`)
- **AgentManager::loadBuiltinAgents()** — ExploreAgent/PlanAgent gated by `builtin_agents` flag; VerificationAgent gated by `verification_agent` flag
- **CompressionConfig::fromArray()** — `enableMicroCompact`, `enableSessionMemory`, `enableAutoCompact` defaults now driven by experimental feature flags instead of hardcoded values
- **AnthropicProvider** — `prompt_caching` option falls back to `prompt_cache_break_detection` feature flag when not explicitly set
- **Telemetry classes** — CostTracker, EventDispatcher, MetricsCollector, StructuredLogger, TracingManager constructors now check `telemetry.enabled AND subsystem.enabled` (was subsystem-only)
- **ExperimentalFeatures::enabled()** — master switch default changed from `false` to `true` to match config defaults

### Fixed
- **Phase10ObservabilityTest** — set telemetry master switch to `true` and added `tracing.enabled => false` in test config to match new hierarchical telemetry gate (fixes 11 failures)
- **TelemetryTest** — set telemetry master switch to `true` in test config (fixes 7 failures)
- Test suite: 452 tests, 1557 assertions, 0 errors, 0 failures

## [0.5.6] - 2026-04-01

### Fixed
- **Test suite fully passing** — fixed 97 errors and 9 failures across 13 test files (466 tests, 1557 assertions, 0 errors, 0 failures)
- `MCPTest` — updated to use `ServerConfig::stdio/http/sse()` factory methods and named constructor params; fixed `MCPTool` 3-arg constructor (`Client, serverName, MCPToolType`); replaced non-existent `isRegistered()`/`isConnected()` with `getServers()->has()` / `getClient()`
- `FileHistoryTest` — switched to singleton `getInstance()` for `GitAttribution`, `SensitiveFileProtection`, `UndoRedoManager`; replaced `listSnapshots()` with `getFileSnapshots()`; fixed `getDiff()` array return handling; used `FileAction` + `recordAction()` API for undo/redo
- `TelemetryTest` — bootstrapped Laravel container with config bindings; aligned `MetricsCollector` (`incrementCounter`, `setGauge`, `recordTiming`), `StructuredLogger` (`logError`, `setGlobalContext`), `CostTracker` (`trackLLMUsage`, `getCostSummary`) APIs
- `Phase10ObservabilityTest` — bootstrapped `Illuminate\Foundation\Application` with config/log services; fixed metric key format expectations; added graceful skip for optional OpenTelemetry dependency
- `PluginsTest` — added container config bindings for `PluginManager`; replaced `isRegistered()` with `get()`, `shutdown()` with `disable()`, `discover()` with `loadFromDirectory()`
- `Phase12Test` — bootstrapped Laravel Application; supplied all template placeholders for builtin skill tests; fixed `parseArguments()` test input; added `clearstatcache`/`touch` for Windows timestamp detection
- `TasksTest` — aligned `listTasks()` signature (`listId, status`); `updateTask` uses `addBlocks`; replaced `createTaskList`/`getTaskList`/`searchTasks`/sort with actual API
- `ConfigTest` — bootstrapped `Illuminate\Foundation\Application` for `base_path()`; added `clearstatcache` + `touch` for Windows file change detection
- `ConsoleTest` — used `LaravelApplication` for `runningUnitTests()`; fixed assertion to match actual command description (`Generate` not `Create`); `prompt` is a required argument not option; `file` option → `output`
- `Phase1ToolsTest` — added Windows path separator compatibility for glob results
- `Phase4HooksTest` — trimmed Windows `echo` double-quotes from command hook output
- `SensitiveFileProtection::matchesPattern()` — fixed regex: use `preg_quote()` before glob-to-regex conversion to prevent "Unknown modifier" warnings on patterns with dots

### Changed
- `SuperAgentToolsCommand`, `SuperAgentRunCommand`, `SuperAgentChatCommand`, `HotReload` — replaced references to non-existent `ToolRegistry` class with `BuiltinToolRegistry` (static API)

## [0.5.5] - 2026-04-01

### Added

#### High Value — Agent Quality
- **Smart Context Compaction** - `SessionMemoryCompressor` with semantic boundary protection: tool_use/tool_result pair preservation, backward expansion to meet min token (10K) and min message (5) thresholds, compact boundary floor, 9-section structured summary prompt with analysis scratchpad stripping
- **Token Budget Continuation** - `TokenBudgetTracker` replaces fixed maxTurns with dynamic budget-based continuation: 90% completion threshold, diminishing returns detection (3+ continuations with <500 token deltas), nudge messages for model continuation
- **Bash Security Validator** - 23 injection/obfuscation checks: incomplete commands, jq system()/file args, obfuscated flags (ANSI-C/locale/empty quotes), shell metacharacters, dangerous variables, newlines/carriage returns, command substitution ($()/{}/backticks/Zsh patterns), input/output redirection, IFS injection, git commit substitution, /proc/*/environ, malformed tokens, backslash-escaped whitespace/operators, brace expansion, control chars, Unicode whitespace, mid-word #, Zsh dangerous commands, comment-quote desync, quoted newlines. Plus read-only command classification with 50+ safe prefixes
- **Stop Hooks Pipeline** - 3-phase turn-end hook execution: Stop → TaskCompleted → TeammateIdle, with preventContinuation support and blocking error collection. New `TEAMMATE_IDLE` and `SUBAGENT_STOP` hook events

#### Medium Value — Product Experience
- **Coordinator Mode** - Dual-mode architecture: Coordinator (pure synthesis/delegation with only Agent/SendMessage/TaskStop tools) vs Worker (full execution tools). Includes 4-phase workflow system prompt (research→synthesis→implementation→verification), tool filtering for both modes, session mode persistence and restoration
- **Real-time Session Memory Extraction** - `SessionMemoryExtractor` with 3-gate trigger (10K token init, 5K growth delta, 3 tool calls OR natural break), 10-section structured template, cursor tracking, extraction-in-progress guards
- **KAIROS Daily Logs** - `DailyLog` with append-only entries at `{memoryDir}/logs/YYYY/MM/YYYY-MM-DD.md`. `AutoDreamConsolidator` enhanced with 4-phase consolidation prompt, KAIROS log ingestion as primary source, MEMORY.md size enforcement (<200 lines, <25KB)
- **Extended Thinking** - `ThinkingConfig` with adaptive/enabled/disabled modes, ultrathink keyword detection (regex), model capability detection (Claude 4+ thinking, 4.6+ adaptive), budget token management. Integrated into `AnthropicProvider` with automatic temperature removal
- **File History LRU Cache** - `FileSnapshotManager` enhanced with per-message LRU snapshots (100 cap), `rewindToMessage()`, `getDiffStats()` (insertions/deletions/filesChanged), snapshot inheritance for unchanged files, mtime fast-path change detection

#### Lower Priority — Polish
- **Plan V2 Interview Phase** - Iterative pair-planning workflow: explore with read-only tools, incrementally update structured plan file (context/approach/files/verification), ask user about ambiguities, periodic reminders, plan file persistence with word-slug naming
- **Tool Use Summary Generator** - Haiku-generated git-commit-subject-style summaries after tool batches (~40 chars), non-blocking, with tool input/output truncation
- **Remote Agent Tasks** - `RemoteAgentManager` for out-of-process agent execution via API triggers: create/list/get/run/update/delete, cron scheduling with local-to-UTC conversion, MCP connection configuration
- **Tool Search (real implementation)** - `ToolSearchTool` replaces placeholder: select mode (`select:Name1,Name2`), keyword fuzzy search with scoring (10pt name, 12pt MCP, 4pt hint, 2pt description), CamelCase/MCP name splitting, deferred tool registry with auto-threshold (10% context window), discovered tool tracking, delta computation
- **Analytics Sampling Rate Control** - `EventSampler` with per-event-type configurable rates, probabilistic sampling decision, sample_rate metadata enrichment. Integrated into `SimpleTracingManager.logEvent()`
- **Batch Skill** - `/batch` command for parallel large-scale changes: 3-phase workflow (research & plan → spawn 5-30 worktree-isolated workers → track progress with PR status table), worker instructions with simplify/test/commit/PR creation

### Fixed
- `SkillsTest` — added missing `template()` to all 13 anonymous Skill subclasses, fixed API mismatches (`list()` → `getAll()`, `listByCategory()` → `getByCategory()`, `examples()` → `example()`, parameters array format)
- `Phase3PermissionsTest` — updated assertion for new security validator classification (`high` → `critical` for shell metacharacter commands)

### Changed
- `ContextManager` now registers `SessionMemoryCompressor` at priority 5 between micro (1) and conversation (10) when session memory is enabled
- `ConversationCompressor` upgraded to 9-section CC summary prompt with `<analysis>` scratchpad + `<summary>` extraction via `formatCompactSummary()`
- `BashCommandClassifier` now runs `BashSecurityValidator` as Phase 1 before existing classification, adds `securityCheckId` field and `isReadOnly()` delegation
- `QueryEngine` integrates `TokenBudgetTracker` for dynamic continuation and `StopHooksPipeline` for turn-end hooks
- `HookEvent` enum gains `TEAMMATE_IDLE` and `SUBAGENT_STOP` events
- `AnthropicProvider.buildRequestBody()` supports `thinking` parameter with auto temperature removal
- `FileSnapshotManager` gains `MessageSnapshot`, `FileBackup`, `DiffStats` types and LRU eviction
- `AutoDreamConsolidator` reads KAIROS daily logs as primary source, enforces MEMORY.md size limits
- `SkillManager` registers `BatchSkill` as built-in skill

## [0.5.2] - 2026-04-01

### Added
- **AgentManager** - New registry and loader for agent definitions, mirroring SkillManager's architecture
  - `AgentDefinition` abstract base class for defining agent types
  - 4 built-in agent types extracted from AgentTool (general-purpose, code-writer, researcher, reviewer)
  - `loadFromDirectory()` and `loadFromFile()` for loading from any path
- **Markdown file support** - Both skills and agents can now be defined as `.md` files with YAML frontmatter
  - `MarkdownSkill` and `MarkdownAgentDefinition` classes
  - `MarkdownFrontmatter` parser (uses ext-yaml/symfony-yaml if available, otherwise built-in parser)
  - All frontmatter fields preserved and accessible via `getMeta()`
  - Placeholders (`$ARGUMENTS`, `$LANGUAGE`, etc.) left for LLM interpretation, not program substitution
- **Claude Code compatibility** - `load_claude_code` config flag for all three modules
  - Skills: auto-loads from `.claude/commands/` and `.claude/skills/`
  - Agents: auto-loads from `.claude/agents/`
  - MCP: auto-loads from `.mcp.json` (project) and `~/.claude.json` (user), with `${VAR}` and `${VAR:-default}` environment variable expansion
- **MCP custom paths** - `mcp.paths` config for loading additional MCP server JSON config files
- **`loadFromJsonFile()`** on MCPManager for loading MCP configs from any JSON file

### Changed
- `SkillManager::loadFromDirectory()` now parses namespace from source files instead of hardcoding `App\SuperAgent\Skills\`
- `SkillManager::parseArguments()` now collects non key=value text into `arguments` key for `$ARGUMENTS` substitution
- `AgentTool` now resolves agent types via `AgentManager` instead of hardcoded match statements
- Default paths (`.claude/skills`, `.claude/agents`) removed from config — replaced by `load_claude_code` toggle
- `MCPManager::loadConfiguration()` now accepts both SuperAgent format (`servers`) and Claude Code format (`mcpServers`)

## [0.5.1] - 2026-03-31

### Added
- **Multiple Named Provider Instances** - Support registering multiple instances of the same provider type (e.g. multiple Anthropic-compatible APIs) with different configurations
- New `driver` config field to decouple instance name from provider class selection
- All provider types now supported in `Agent::resolveProvider()` (Anthropic, OpenAI, OpenRouter, Bedrock, Ollama)
- Documentation for multi-provider instance usage in both English and Chinese READMEs

### Changed
- `Agent::resolveProvider()` now uses a `driver` field to determine which provider class to instantiate, falling back to the provider name for backward compatibility

## [0.5.0] - 2026-03-31

### Added
- **Initial release of SuperAgent SDK**
- Multi-provider AI support (Anthropic Claude, OpenAI GPT, AWS Bedrock, OpenRouter)
- 56+ built-in tools for file operations, code editing, web search, and task management
- Streaming output support for real-time responses
- Comprehensive permission system with 6 different modes
- Lifecycle hooks system for custom logic integration
- Context compression with smart conversation history management
- Memory system for cross-session persistence
- Multi-agent collaboration (Swarm mode)
- MCP (Model Context Protocol) integration
- OpenTelemetry observability and tracing
- File history with version control and rollback capabilities
- Cost tracking and token usage statistics
- Laravel Artisan commands for CLI interaction
- Custom tool, plugin, and skill development framework
- Cache system with Redis support
- Comprehensive configuration system
- Database migrations for memory and task management
- Multi-language documentation (English and Chinese)

### Features
- **Core Functionality**
  - Agent class with query and streaming methods
  - Configuration management with environment variable support
  - Provider abstraction for multiple AI services
  - Tool registry and execution framework
  - Permission validation and security controls

- **Built-in Tools**
  - File operations (read, write, edit, delete)
  - Code editing and syntax highlighting
  - Bash command execution with safety controls
  - Web search and content fetching
  - Task management and tracking
  - Image processing and analysis
  - JSON and YAML manipulation
  - Git operations and version control

- **Advanced Features**
  - Smart context compression to handle token limits
  - Cross-session memory with learning capabilities
  - Multi-agent task distribution and coordination
  - Real-time telemetry and performance monitoring
  - Automatic file versioning and rollback
  - Intelligent permission management
  - Hook-based extensibility system

- **Development Tools**
  - Artisan commands for interactive chat
  - Tool scaffolding and generation
  - Plugin development framework
  - Custom skill creation system
  - Comprehensive testing suite

### Documentation
- Complete installation guide with system requirements
- Multi-language README (English and Chinese)
- Detailed configuration documentation
- API reference and examples
- Best practices and security guidelines
- Troubleshooting and FAQ sections

### Security
- Input validation and sanitization
- API key management and encryption
- Command execution safety controls
- File access permission validation
- Rate limiting and abuse prevention
- Secure error handling without information leakage

### Performance
- Optimized memory usage with context compression
- Efficient caching with Redis support
- Async operation support
- Batch processing capabilities
- Connection pooling and resource management

## Previous Development Versions
*Note: Versions prior to 0.5.0 were development releases and not publicly available.*

---

## Links
- [Homepage](https://github.com/forgeomni/superagent)
- [Documentation](README.md)
- [Installation Guide](INSTALL.md)
- [中文文档](README_CN.md)
- [中文安装手册](INSTALL_CN.md)

## License
This project is licensed under the MIT License - see the [LICENSE](LICENSE) file for details.

---

**Note**: For upgrade instructions and breaking changes, please refer to our [Installation Guide](INSTALL.md#upgrade-guide).