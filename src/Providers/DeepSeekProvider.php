<?php

declare(strict_types=1);

namespace SuperAgent\Providers;

use SuperAgent\Exceptions\ProviderException;
use SuperAgent\Messages\Message;
use SuperAgent\Providers\Capabilities\SupportsReasoningEffort;
use SuperAgent\Providers\Capabilities\SupportsThinking;
use SuperAgent\Providers\Concerns\ResolvesModelCapabilities;

/**
 * DeepSeek — `deepseek-flash` (V4.1 Flash) and `deepseek-v4-pro`.
 *
 * Those two ids are the whole public lineup: `deepseek-chat` /
 * `deepseek-reasoner` retired 2026-07-24 and `deepseek-v4-flash` is
 * retired (auto-routed to `deepseek-flash`). `deepseek-flash` serves
 * V4.1-Flash-1214 since 2026-12-14, which adds Computer Use and parallel
 * tool calls. Both models: 1M ctx, up to 384K output, thinking ON by
 * default with a non-thinking mode, `reasoning_effort` low | high | max,
 * tools, JSON output, chat prefix completion; only Flash takes images.
 * FIM works only in non-thinking mode. Peak hours (01-04 + 06-10 UTC,
 * Mon-Fri) bill 2x — see CostCalculator.
 *
 * Wire format is OpenAI-compatible at `/v1/chat/completions`. DeepSeek also
 * serves Responses and Anthropic-compatible routes — callers who need the
 * Anthropic route configure `provider=anthropic` with
 * `base_url=https://api.deepseek.com/anthropic`; this provider sticks to
 * the Chat Completions shape.
 *
 * Multi-upstream: the same weights are hosted on a handful of inference
 * vendors that relay an OpenAI-compat endpoint. Set `upstream` to one of:
 *
 *   deepseek (default) — api.deepseek.com
 *   beta               — api.deepseek.com/beta (FIM / prefix completions)
 *   nvidia_nim         — integrate.api.nvidia.com/v1
 *   fireworks          — api.fireworks.ai/inference/v1
 *   novita             — api.novita.ai/v3/openai
 *   openrouter         — openrouter.ai/api/v1
 *   sglang             — caller-supplied `base_url` (self-hosted)
 *
 * The `region` key is preserved as an alias for `upstream` for
 * backward compatibility (default / beta / cn → DeepSeek-native).
 *
 * Request knobs surfaced here:
 *   - `thinking` / `reasoning_effort` — `off` switches to non-thinking
 *     mode; other values snap onto the model's effort levels
 *     (catalog `effort_levels`, fallback low | high | max).
 *   - **Reasoning-content replay** — in thinking mode every assistant
 *     message that carries `tool_calls` MUST include `reasoning_content`
 *     when replayed, or the API rejects the payload with HTTP 400. We
 *     re-emit each turn's `thinking` block as `reasoning_content`, and a
 *     final-pass sanitizer forces a `(reasoning omitted)` placeholder on
 *     any assistant+tool_calls that slipped through without one.
 *   - `builtin_tools` — DeepSeek's server-side tools (since 2026-11-13):
 *     `deepseek_web_search`, `deepseek_read_url`, deep-thinking search,
 *     file input, safety checks, Computer Use on Flash. Each entry is a
 *     type string or a full tool object and is appended to `tools`.
 *     Safety checks must be enabled for public-facing apps.
 *   - `parallel_tool_calls` — passed through (V4.1 Flash).
 *   - Context cache: automatic; reads come back as
 *     `prompt_tokens_details.cached_tokens` / `prompt_cache_hit_tokens`.
 *   - FIM / prefix completion lives on the beta endpoint; see
 *     {@see DeepSeekProvider::completeFim()}.
 */
class DeepSeekProvider extends ChatCompletionsProvider implements SupportsThinking, SupportsReasoningEffort
{
    use ResolvesModelCapabilities;

    /** Effort dial when the catalog has no `effort_levels` for the id. */
    private const FALLBACK_EFFORT_LEVELS = ['low', 'high', 'max'];

    /** @var array<string, string> upstream id → base URL */
    private const UPSTREAM_MAP = [
        'deepseek'   => 'https://api.deepseek.com',
        'default'    => 'https://api.deepseek.com',
        'cn'         => 'https://api.deepseek.com',
        'beta'       => 'https://api.deepseek.com/beta',
        'nvidia_nim' => 'https://integrate.api.nvidia.com/v1',
        'fireworks'  => 'https://api.fireworks.ai/inference/v1',
        'novita'     => 'https://api.novita.ai/v3/openai',
        'openrouter' => 'https://openrouter.ai/api/v1',
    ];

    /**
     * Track the resolved upstream so reasoning-effort shape and
     * sanitizer behavior can pivot on it. Set in regionToBaseUrl()
     * (which the parent constructor calls before our own ctor body
     * runs, so we resolve it lazily on first use).
     */
    private string $upstream = 'deepseek';

    /**
     * Accepts `upstream` as a peer of `region`. When both are set,
     * `region` wins (mirrors the parent's precedence: an explicit
     * `region` is treated as the most specific config). When only
     * `upstream` is provided, copy it into `region` so the parent
     * constructor can resolve the base URL without further changes.
     *
     * @param array<string, mixed> $config
     */
    public function __construct(array $config)
    {
        if (! isset($config['region']) && isset($config['upstream']) && is_string($config['upstream'])) {
            $config['region'] = $config['upstream'];
        }
        parent::__construct($config);
    }

    /**
     * Thinking is on by default on both models; sending
     * `thinking: {type: enabled}` keeps it explicit. DeepSeek exposes no
     * token budget, so `$budgetTokens` is advisory.
     */
    public function thinkingRequestFragment(int $budgetTokens): array
    {
        return ['thinking' => ['type' => 'enabled']];
    }

    /**
     * `off` switches to non-thinking mode; every other value snaps onto the
     * model's effort levels (catalog `effort_levels`, fallback
     * low | high | max — so `medium` → high, `xhigh` → max).
     *
     * NVIDIA NIM nests its switches under `chat_template_kwargs`;
     * everyone else accepts the top-level `reasoning_effort` +
     * `thinking` pair. Unknown values return [] so a misconfigured
     * caller doesn't poison the request.
     */
    public function reasoningEffortFragment(string $effort): array
    {
        $isNim = $this->resolvedUpstream() === 'nvidia_nim';

        if (self::isEffortOff($effort)) {
            return $isNim
                ? ['chat_template_kwargs' => ['thinking' => false]]
                : ['thinking' => ['type' => 'disabled']];
        }

        $requested = trim($effort) === '' ? 'high' : $effort;
        $level = self::snapEffort($requested, $this->effortLevelsFor($this->model, self::FALLBACK_EFFORT_LEVELS));
        if ($level === null) {
            return [];
        }

        return $isNim
            ? ['chat_template_kwargs' => ['thinking' => true, 'reasoning_effort' => $level]]
            : ['reasoning_effort' => $level, 'thinking' => ['type' => 'enabled']];
    }

    protected function providerName(): string
    {
        return 'deepseek';
    }

    protected function defaultRegion(): string
    {
        return 'default';
    }

    /**
     * Region key doubles as upstream selector. `default`/`cn`/`beta`
     * stay DeepSeek-native; the rest pick a relay vendor that hosts
     * the same V4 weights behind an OpenAI-compat endpoint. SGLang
     * (self-hosted) requires the caller to pass `base_url` directly —
     * we don't have a fixed URL for it.
     */
    protected function regionToBaseUrl(string $region): string
    {
        $key = strtolower(trim($region));
        $this->upstream = $key;

        if (isset(self::UPSTREAM_MAP[$key])) {
            return self::UPSTREAM_MAP[$key];
        }

        if ($key === 'sglang') {
            throw new ProviderException(
                "upstream 'sglang' requires an explicit base_url config "
                . "(self-hosted SGLang has no fixed endpoint)",
                'deepseek',
            );
        }

        throw new ProviderException(
            "Unknown upstream/region '{$region}' for deepseek (expected one of: "
            . implode(', ', array_keys(self::UPSTREAM_MAP)) . ', sglang)',
            'deepseek',
        );
    }

    /**
     * V4.1 Flash: the cheaper tier, and the only one that takes images,
     * runs Computer Use and parallel tool calls. Pick `deepseek-v4-pro`
     * explicitly for the heavier model.
     */
    protected function defaultModel(): string
    {
        return ModelCatalog::requireDefault('deepseek');
    }

    /**
     * Replay each assistant turn's reasoning as `reasoning_content` —
     * required on tool-call turns in thinking mode.
     *
     * @param Message[] $messages
     * @return list<array<string, mixed>>
     */
    public function formatMessages(array $messages): array
    {
        return $this->encodeWithReasoningReplay($messages);
    }

    /**
     * @param array<string, mixed> $body
     * @param array<string, mixed> $options
     */
    protected function customizeRequestBody(array &$body, array $options): void
    {
        // Direct `thinking` knob — same shape FeatureDispatcher would
        // produce, but exposed as a top-level option for callers who
        // don't go through the features API.
        // Thinking is on by default, so `false` is the meaningful value:
        // it selects non-thinking mode.
        if (array_key_exists('thinking', $options) && $options['thinking'] === false) {
            $body['thinking'] = ['type' => 'disabled'];
        } elseif (isset($options['thinking'])) {
            $body['thinking'] = is_array($options['thinking'])
                ? $options['thinking']
                : ['type' => 'enabled'];
        }

        // Reasoning effort — three-tier dial that overlays both
        // `thinking` and `reasoning_effort` (and shapes them per
        // upstream). When provided as an option, it wins over a
        // bare `thinking` toggle above.
        if (isset($options['reasoning_effort']) && is_string($options['reasoning_effort'])) {
            $fragment = $this->reasoningEffortFragment($options['reasoning_effort']);
            foreach ($fragment as $k => $v) {
                $body[$k] = $v;
            }
        }

        // Server-side built-in tools (web search, read URL, file input,
        // safety checks, Computer Use on Flash) ride the `tools` array
        // next to the caller's function tools.
        if (isset($options['builtin_tools']) && is_array($options['builtin_tools'])) {
            foreach ($options['builtin_tools'] as $tool) {
                if (is_string($tool) && $tool !== '') {
                    $body['tools'][] = ['type' => $tool];
                } elseif (is_array($tool) && isset($tool['type'])) {
                    $body['tools'][] = $tool;
                }
            }
        }

        if (isset($options['parallel_tool_calls']) && ! empty($body['tools'])) {
            $body['parallel_tool_calls'] = (bool) $options['parallel_tool_calls'];
        }

        // Final-pass sanitizer: thinking mode rejects any assistant
        // message with `tool_calls` that lacks `reasoning_content`.
        // After all other body assembly is done — formatMessages,
        // FeatureDispatcher, extra_body — we walk the messages array
        // and force a placeholder onto any assistant+tool_calls that
        // slipped through without one. Bullet-proofs sessions restored
        // from disk pre-fix, sub-agents that hand-build messages, and
        // future code paths we haven't thought of.
        $modelId = (string) ($body['model'] ?? $this->model);
        if ($this->shouldReplayReasoningContent($modelId, $options)) {
            $this->sanitizeThinkingModeMessages($body);
        }
    }

    /**
     * Force a non-empty `reasoning_content` onto every assistant
     * message in the request that carries `tool_calls`. Mirrors
     * DeepSeek-TUI's `sanitize_thinking_mode_messages` pass — last
     * line of defense before the request hits the wire.
     *
     * @param array<string, mixed> $body
     */
    private function sanitizeThinkingModeMessages(array &$body): void
    {
        if (! isset($body['messages']) || ! is_array($body['messages'])) {
            return;
        }
        foreach ($body['messages'] as &$msg) {
            if (! is_array($msg)) {
                continue;
            }
            if (($msg['role'] ?? null) !== 'assistant') {
                continue;
            }
            // Only enforce when the message has tool_calls — DeepSeek
            // accepts plain assistant text without reasoning_content.
            if (empty($msg['tool_calls'])) {
                continue;
            }
            $existing = $msg['reasoning_content'] ?? null;
            $hasReasoning = is_string($existing) && trim($existing) !== '';
            if (! $hasReasoning) {
                $msg['reasoning_content'] = '(reasoning omitted)';
            }
        }
        unset($msg);
    }

    /**
     * Sanitizer gate: fire only on models that require interleaved
     * thinking AND when the caller hasn't explicitly disabled it.
     * Mirrors the TUI's `should_replay_reasoning_content`.
     *
     * @param array<string, mixed> $options
     */
    private function shouldReplayReasoningContent(string $model, array $options): bool
    {
        if (array_key_exists('thinking', $options) && $options['thinking'] === false) {
            return false;
        }
        $effort = $options['reasoning_effort'] ?? null;
        if (is_string($effort)) {
            $normalised = strtolower(trim($effort));
            if (in_array($normalised, ['off', 'disabled', 'none', 'false'], true)) {
                return false;
            }
        }
        return self::requiresReasoningContent($model);
    }

    /**
     * Both current models think by default, so a replayed tool-call turn
     * needs `reasoning_content`. Catalog `thinking` decides for known ids;
     * relay-prefixed ids (`deepseek/deepseek-v4-pro`, …) fall back to the
     * id. Public so other call sites (compactor, model resolver) can ask
     * the same question.
     */
    public static function requiresReasoningContent(string $model): bool
    {
        $caps = ModelCatalog::capabilitiesFor($model);
        if (array_key_exists('thinking', $caps)) {
            return (bool) $caps['thinking'];
        }
        $lower = strtolower($model);
        return str_contains($lower, 'deepseek-v4') || str_contains($lower, 'deepseek-flash');
    }

    /**
     * Resolve the upstream key. The parent constructor calls
     * regionToBaseUrl() which sets `$this->upstream`; if our ctor
     * hasn't run yet, fall back to 'deepseek'.
     */
    private function resolvedUpstream(): string
    {
        return $this->upstream ?: 'deepseek';
    }

    // ── FIM (Fill-In-the-Middle) — beta endpoint ─────────────────

    /**
     * Hit DeepSeek's FIM / prefix-completion endpoint at
     * `/beta/v1/completions`. The wire shape mirrors OpenAI's legacy
     * Completions API plus a `suffix` field — server fills in code
     * between `prompt` and `suffix`.
     *
     * Returns the assembled completion text. Streaming is not
     * exposed here; FIM is normally fast enough that callers want
     * the synchronous shape, and the SSE parser in the parent class
     * is built around chat-completions deltas anyway.
     *
     * Requires `region: 'beta'` (or `upstream: 'beta'`); raises
     * otherwise rather than silently routing to a wrong endpoint. FIM
     * only works in non-thinking mode, and both models think by default,
     * so the request switches thinking off.
     *
     * @param array<string, mixed> $options
     */
    public function completeFim(string $prefix, string $suffix = '', array $options = []): string
    {
        if ($this->resolvedUpstream() !== 'beta') {
            throw new ProviderException(
                "completeFim() requires region/upstream='beta'; got '"
                . $this->resolvedUpstream() . "'. Construct a separate "
                . "DeepSeekProvider with ['region' => 'beta'] for FIM use.",
                'deepseek',
            );
        }

        $body = [
            'model'       => $options['model'] ?? $this->model,
            'prompt'      => $prefix,
            'suffix'      => $suffix,
            'max_tokens'  => (int) ($options['max_tokens'] ?? 256),
            'temperature' => (float) ($options['temperature'] ?? 0.0),
            'stream'      => false,
            'thinking'    => ['type' => 'disabled'],
        ];
        if (isset($options['top_p'])) {
            $body['top_p'] = (float) $options['top_p'];
        }
        if (isset($options['stop'])) {
            $body['stop'] = $options['stop'];
        }

        $response = $this->client->post('v1/completions', ['json' => $body]);
        $payload = json_decode((string) $response->getBody(), true);
        if (! is_array($payload) || ! isset($payload['choices'][0])) {
            throw new ProviderException(
                'FIM response missing choices[0]',
                'deepseek',
            );
        }
        // Legacy completions shape ships text on `text`; some relays
        // proxy it through `message.content`. Accept both.
        $choice = $payload['choices'][0];
        return (string) ($choice['text']
            ?? $choice['message']['content']
            ?? '');
    }
}
