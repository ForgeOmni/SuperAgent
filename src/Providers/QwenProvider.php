<?php

declare(strict_types=1);

namespace SuperAgent\Providers;

use SuperAgent\Auth\QwenCodeCredentials;
use SuperAgent\Exceptions\ProviderException;
use SuperAgent\Messages\Message;
use SuperAgent\Providers\Capabilities\SupportsReasoningEffort;
use SuperAgent\Providers\Capabilities\SupportsThinking;
use SuperAgent\Providers\Concerns\ResolvesModelCapabilities;

/**
 * Alibaba Qwen — DashScope OpenAI-compatible API.
 *
 * Default Qwen path. Speaks the standard `chat/completions` wire shape
 * against `<region-host>/compatible-mode/v1/chat/completions`. This is
 * what Alibaba's own qwen-code CLI uses **exclusively** — see
 * `packages/core/src/core/openaiContentGenerator/constants.ts:5` in the
 * upstream repo:
 *
 *   DEFAULT_DASHSCOPE_BASE_URL = 'https://dashscope.aliyuncs.com/compatible-mode/v1'
 *
 * For the legacy `text-generation/generation` body shape (which exposes
 * `parameters.thinking_budget` — a knob the OpenAI-compatible endpoint
 * does NOT surface), opt into `QwenNativeProvider` via
 * `ProviderRegistry::create('qwen-native', $config)`.
 *
 * Regions:
 *   - `intl` (default) → dashscope-intl.aliyuncs.com — Singapore
 *   - `us`             → dashscope-us.aliyuncs.com    — Virginia
 *   - `cn`             → dashscope.aliyuncs.com       — Beijing
 *   - `hk`             → cn-hongkong.dashscope.aliyuncs.com
 *
 * Thinking: `enable_thinking` and `preserve_thinking` are top-level
 * booleans (both default ON on Qwen4-Max). Qwen4-Max adds
 * `reasoning_effort` low | high | xhigh (minimal → low, medium → high,
 * max → xhigh) and documents `thinking_budget` (default 131072), which is
 * passed through when set explicitly. With preserved thinking the prior
 * turns' reasoning is replayed as `reasoning_content`; Alibaba requires
 * encrypted reasoning to go back verbatim, so it is never rewritten.
 * Effort levels / preserved thinking come from the catalog
 * (`effort_levels`, `preserved_thinking`).
 */
class QwenProvider extends ChatCompletionsProvider implements SupportsThinking, SupportsReasoningEffort
{
    use ResolvesModelCapabilities;

    public function thinkingRequestFragment(int $budgetTokens): array
    {
        // `enable_thinking` lands at the body root (OpenAI SDK's
        // `extra_body`). The generic thinking spec's budget (default 4000)
        // is NOT forwarded: it would cap Qwen4-Max far below its 131072
        // default. Pass `thinking_budget` as an option to set one.
        return ['enable_thinking' => true];
    }

    /**
     * `off` → `enable_thinking: false`. Otherwise thinking goes on and, on
     * models with an effort dial (catalog `effort_levels`; Qwen4-Max:
     * low | high | xhigh), the level snaps onto it. Models without a dial
     * just get thinking switched on. Unknown values return [].
     *
     * @return array<string, mixed>
     */
    public function reasoningEffortFragment(string $effort): array
    {
        if (self::isEffortOff($effort)) {
            return ['enable_thinking' => false];
        }
        $levels = $this->effortLevelsFor($this->model, []);
        if ($levels === []) {
            return self::snapEffort($effort, ['low', 'high']) === null ? [] : ['enable_thinking' => true];
        }
        $level = self::snapEffort($effort, $levels);
        return $level === null ? [] : ['enable_thinking' => true, 'reasoning_effort' => $level];
    }

    protected function providerName(): string
    {
        return 'qwen';
    }

    protected function defaultRegion(): string
    {
        return 'intl';
    }

    protected function regionToBaseUrl(string $region): string
    {
        // `code` region is the Qwen Code subscription (OAuth, per-account
        // API host). We resolve its base URL from the OAuth `resource_url`
        // Alibaba returns in the token response — a per-account endpoint
        // that overrides the shared DashScope host. Falls back to the
        // default compatible-mode host when no OAuth creds are stored
        // (which just means the provider will fail bearer resolution
        // with a login hint a moment later).
        if ($region === 'code') {
            $resourceUrl = (new QwenCodeCredentials())->resourceUrl();
            if ($resourceUrl !== null) {
                // resource_url may or may not already include /compatible-mode/v1.
                // Only append when absent so we don't end up doubling it.
                if (! str_contains($resourceUrl, '/compatible-mode/v1')) {
                    $resourceUrl .= '/compatible-mode/v1';
                }
                return $resourceUrl;
            }
            // No stored resource_url — fall back to the default compat
            // endpoint. The provider will still try to resolveBearer()
            // via OAuth, and if that fails it raises a login hint.
            return 'https://dashscope.aliyuncs.com/compatible-mode/v1';
        }

        // Public region map matches QwenNativeProvider so users switching
        // between the two providers don't have to re-pick a region. The
        // `/compatible-mode/v1` suffix lives in the base URL because
        // chatCompletionsPath() returns just `chat/completions`.
        $host = match ($region) {
            'intl' => 'https://dashscope-intl.aliyuncs.com',
            'us'   => 'https://dashscope-us.aliyuncs.com',
            'cn'   => 'https://dashscope.aliyuncs.com',
            'hk'   => 'https://cn-hongkong.dashscope.aliyuncs.com',
            default => throw new ProviderException(
                "Unknown region '{$region}' for qwen (expected: intl, us, cn, hk, code)",
                'qwen',
            ),
        };
        return $host . '/compatible-mode/v1';
    }

    /**
     * On `code` region, OAuth access token wins. Fall back to api_key
     * for any region so existing QWEN_API_KEY users keep working.
     *
     * @param array<string, mixed> $config
     */
    protected function resolveBearer(array $config): ?string
    {
        $region = (string) ($config['region'] ?? $this->defaultRegion());
        if ($region === 'code') {
            $oauth = new QwenCodeCredentials();
            $token = $oauth->currentAccessToken();
            if ($token !== null && $token !== '') {
                return $token;
            }
            if (! empty($config['access_token'])) {
                return (string) $config['access_token'];
            }
        }
        return parent::resolveBearer($config);
    }

    protected function defaultModel(): string
    {
        // Qwen4-Max (GA 2026-11-16). For the Anthropic-protocol drop-in
        // use provider=qwen-anthropic; for DashScope-native body shape use
        // provider=qwen-native.
        return 'qwen4-max';
    }

    /**
     * Replay reasoning as `reasoning_content` on preserved-thinking models
     * (Qwen4-Max); older models get the plain OpenAI-Chat encoding.
     *
     * @param Message[] $messages
     * @return list<array<string, mixed>>
     */
    public function formatMessages(array $messages): array
    {
        if ($this->preservesThinking($this->model)) {
            return $this->encodeWithReasoningReplay($messages);
        }
        return parent::formatMessages($messages);
    }

    public function preservesThinking(string $model): bool
    {
        return $this->capabilityFlag($model, 'preserved_thinking', str_starts_with(strtolower($model), 'qwen4-max'));
    }

    /**
     * Base path is `/compatible-mode/v1` already; only `chat/completions`
     * needs to be appended.
     */
    protected function chatCompletionsPath(): string
    {
        return 'chat/completions';
    }

    protected function missingBearerMessage(array $config): string
    {
        $region = (string) ($config['region'] ?? $this->defaultRegion());
        if ($region === 'code') {
            return 'Qwen Code requires OAuth login (region=code). No credentials found at '
                . '~/.superagent/credentials/qwen-code.json — run `superagent auth login qwen-code` '
                . 'or pass an api_key/access_token explicitly.';
        }
        return 'QWEN_API_KEY (or DASHSCOPE_API_KEY) is required';
    }

    /**
     * `X-DashScope-UserAgent` lets Alibaba's backend attribute traffic
     * to a specific client family (qwen-code emits its own version
     * string here — see qwen-code's `provider/dashscope.ts:40-54`).
     * We send our package version so DashScope-side telemetry can
     * distinguish SuperAgent traffic for support / quota analysis.
     *
     * @param array<string, mixed> $config
     * @return array<string, string>
     */
    protected function extraHeaders(array $config): array
    {
        // `X-DashScope-CacheControl: enable` is the server-side toggle
        // for block-level prompt caching. Harmless when the request
        // body carries no `cache_control` markers (server just treats
        // the request as non-cached); required when the
        // DashScopeCacheControlAdapter has pinned markers on the
        // system msg / last tool / last streaming message.
        // See qwen-code `provider/dashscope.ts:40-54` for the same
        // "header always, markers opt-in via features" split.
        return [
            'X-DashScope-UserAgent'   => 'SuperAgent/' . self::agentVersion(),
            'X-DashScope-CacheControl' => 'enable',
        ];
    }

    /**
     * Two DashScope-specific niceties:
     *
     * 1. **Vision model auto-flag** (`vl_high_resolution_images: true`).
     *    qwen-code (`dashscope.ts:116-128`) detects vision-capable
     *    models by id prefix and turns this on automatically. Without
     *    it, large images get downsampled server-side, hurting OCR.
     *
     * 2. **Request metadata envelope** (`metadata: {sessionId, promptId,
     *    channel}`). Lets DashScope-side dashboards group requests by
     *    session and attribute them to a known client family.
     *    `channel` is hard-coded to `superagent` so the backend can
     *    distinguish us from qwen-code etc.
     *
     * @param array<string, mixed> $body
     * @param array<string, mixed> $options
     */
    protected function customizeRequestBody(array &$body, array $options): void
    {
        $model = (string) ($body['model'] ?? $this->model);
        if (self::isVisionModel($model)) {
            $body['vl_high_resolution_images'] = true;
        }

        // Thinking knobs. `thinking` (bool) is shorthand for enable_thinking;
        // `reasoning_effort` wins over it.
        if (isset($options['thinking']) && is_bool($options['thinking'])) {
            $body['enable_thinking'] = $options['thinking'];
        }
        foreach (['enable_thinking', 'preserve_thinking'] as $flag) {
            if (isset($options[$flag])) {
                $body[$flag] = (bool) $options[$flag];
            }
        }
        if (isset($options['thinking_budget'])) {
            $body['thinking_budget'] = (int) $options['thinking_budget'];
        }
        if (isset($options['reasoning_effort']) && is_string($options['reasoning_effort'])) {
            foreach ($this->reasoningEffortFragment($options['reasoning_effort']) as $k => $v) {
                $body[$k] = $v;
            }
        }

        $metadata = array_filter([
            'sessionId' => $options['session_id'] ?? null,
            'promptId'  => $options['prompt_id'] ?? null,
            'channel'   => 'superagent',
        ], static fn ($v) => $v !== null && $v !== '');
        if ($metadata !== []) {
            $body['metadata'] = $metadata;
        }
    }

    /**
     * Vision-capable Qwen model ids. The catalog's `vision` capability
     * decides for known ids; unknown ids (dated snapshots, user overrides)
     * fall back to the id prefix, matching qwen-code's detection in
     * `dashscope.ts`. Static so unit tests can hit it without a provider.
     */
    public static function isVisionModel(string $modelId): bool
    {
        $caps = ModelCatalog::model($modelId) !== null ? ModelCatalog::capabilitiesFor($modelId) : [];
        if (array_key_exists('vision', $caps)) {
            return (bool) $caps['vision'];
        }
        $id = strtolower($modelId);
        return str_starts_with($id, 'qwen-vl')
            || str_starts_with($id, 'qwen3-omni')
            || str_starts_with($id, 'qwen3.7-plus')
            || str_starts_with($id, 'qwen3.8-')
            || str_starts_with($id, 'qwen4');
    }

    /**
     * Read SuperAgent version from composer.json so the
     * `X-DashScope-UserAgent` header tracks releases without us
     * hand-maintaining a constant. Cached per process — composer.json
     * doesn't change inside a request.
     */
    private static function agentVersion(): string
    {
        static $cached = null;
        if ($cached !== null) {
            return $cached;
        }
        $composer = dirname(__DIR__, 2) . '/composer.json';
        if (is_readable($composer)) {
            $json = @json_decode((string) file_get_contents($composer), true);
            if (is_array($json) && !empty($json['version']) && is_string($json['version'])) {
                return $cached = (string) $json['version'];
            }
        }
        return $cached = 'dev';
    }
}
