<?php

declare(strict_types=1);

namespace SuperAgent\Providers;

use Generator;
use SuperAgent\Exceptions\FeatureNotSupportedException;
use SuperAgent\Providers\Capabilities\SupportsReasoningEffort;

/**
 * OpenAI — `/v1/chat/completions` with the vendor's OAuth / Organization
 * extensions.
 *
 * Thin subclass of `ChatCompletionsProvider`. The wire protocol (body
 * assembly, SSE parsing, tool format, retry) lives in the base; this class
 * only owns the pieces that are truly OpenAI-specific:
 *
 *   - OAuth bearer mode: `auth_mode = 'oauth'` + `access_token` instead of
 *     `api_key`. Selected implicitly when `access_token` is present.
 *   - `OpenAI-Organization` header (optional).
 *   - `chatgpt-account-id` header (OAuth only, for Codex/ChatGPT subs).
 *   - The GPT-5.x / GPT-6.x reasoning surface on Chat Completions:
 *     `reasoning_effort` clamped to what the target model accepts,
 *     `max_completion_tokens` instead of `max_tokens`, sampling params
 *     only where the model still takes them, `service_tier`.
 *   - Tool routing: several GPT-6.x models reject function calling on Chat
 *     Completions (catalog `responses_only_tools`, or
 *     `chat_tools_require_none_effort` with an effort other than `none`).
 *     Those requests are sent through {@see OpenAIResponsesProvider} for that
 *     one call instead of failing with a 400; set config
 *     `responses_tool_fallback => false` to get a
 *     {@see FeatureNotSupportedException} instead.
 *   - Historical `getName()` accessor, kept for callers still using it.
 *
 * Model facts come from `resources/models.json` via
 * {@see ModelCatalog::capabilitiesFor()} (`effort_levels`, `no_none_effort`,
 * `responses_only_tools`, `chat_tools_require_none_effort`, `fast_mode`, …);
 * the id-pattern fallbacks below only cover catalog rows that don't spell
 * those keys out.
 */
class OpenAIProvider extends ChatCompletionsProvider implements SupportsReasoningEffort
{
    /** Canonical effort ladder, lowest first. Used to clamp onto a model's dial. */
    public const EFFORT_ORDER = ['none', 'minimal', 'low', 'medium', 'high', 'xhigh', 'max'];

    /** Constructor config, kept so a Responses delegate can be built from it. */
    protected array $config = [];

    /** Lazily-built Responses provider used for tool calls Chat Completions rejects. */
    protected ?OpenAIResponsesProvider $responsesDelegate = null;

    public function __construct(array $config)
    {
        $this->config = $config;
        parent::__construct($config);
    }

    protected function providerName(): string
    {
        return 'openai';
    }

    protected function defaultRegion(): string
    {
        // OpenAI is not region-split the way the Asian vendors are. Pin to a
        // single synthetic region so the Compat tests' "default base URL"
        // behaviour keeps working.
        return 'default';
    }

    protected function regionToBaseUrl(string $region): string
    {
        return 'https://api.openai.com';
    }

    protected function defaultModel(): string
    {
        return ModelCatalog::requireDefault('openai');
    }

    protected function resolveBearer(array $config): ?string
    {
        $authMode = $this->resolveAuthMode($config);
        return $authMode === 'oauth'
            ? ($config['access_token'] ?? null)
            : ($config['api_key'] ?? null);
    }

    protected function missingBearerMessage(array $config): string
    {
        return $this->resolveAuthMode($config) === 'oauth'
            ? 'OAuth access_token is required'
            : 'API key is required';
    }

    protected function extraHeaders(array $config): array
    {
        $headers = [];

        if (! empty($config['organization'])) {
            $headers['OpenAI-Organization'] = (string) $config['organization'];
        }

        if ($this->resolveAuthMode($config) === 'oauth' && ! empty($config['account_id'])) {
            $headers['chatgpt-account-id'] = (string) $config['account_id'];
        }

        return $headers;
    }

    /**
     * Inferred auth mode: explicit `auth_mode` wins; otherwise presence of
     * `access_token` flips us into OAuth. Matches the original OpenAIProvider
     * behaviour that `OpenAIProviderOAuthTest::test_auth_mode_inferred_from_access_token`
     * pins.
     *
     * @param array<string, mixed> $config
     */
    protected function resolveAuthMode(array $config): string
    {
        return $config['auth_mode'] ?? (isset($config['access_token']) ? 'oauth' : 'api_key');
    }

    // ── Chat Completions request shaping ─────────────────────

    public function chat(
        array $messages,
        array $tools = [],
        ?string $systemPrompt = null,
        array $options = [],
    ): Generator {
        $model = (string) ($options['model'] ?? $this->model);

        if ($this->chatToolsNeedResponses($model, $tools, $options)) {
            if (($this->config['responses_tool_fallback'] ?? true) === false) {
                throw new FeatureNotSupportedException(
                    feature: 'chat_completions_tool_calling',
                    provider: $this->providerName(),
                    model: $model,
                );
            }

            // The Chat Completions path is stateless: never chain onto a
            // response id the delegate may remember from an earlier turn.
            $options['model'] = $model;
            $options['previous_response_id'] ??= '';

            yield from $this->responsesDelegate()->chat($messages, $tools, $systemPrompt, $options);
            return;
        }

        yield from parent::chat($messages, $tools, $systemPrompt, $options);
    }

    /**
     * True when this request carries function tools that the target model
     * refuses on Chat Completions:
     *
     *   - `responses_only_tools` — tool calling requires the Responses API
     *     (GPT-6.2 Astra/Sol, GPT-6.1 Sol, GPT-6.1 Terra).
     *   - `chat_tools_require_none_effort` — function calling on Chat
     *     Completions only works at effort `none` (GPT-6 Sol / Luna). An
     *     unspecified effort means the model default (`medium`), so it
     *     routes too.
     *
     * @param array<int, mixed>    $tools
     * @param array<string, mixed> $options
     */
    protected function chatToolsNeedResponses(string $model, array $tools, array $options): bool
    {
        if ($tools === []) {
            return false;
        }
        $caps = $this->modelCapabilities($model);
        if (! empty($caps['responses_only_tools'])) {
            return true;
        }
        if (! empty($caps['chat_tools_require_none_effort'])) {
            $effort = isset($options['reasoning_effort']) && is_string($options['reasoning_effort'])
                ? $this->clampEffortForModel($options['reasoning_effort'], $model)
                : null;
            return $effort !== 'none';
        }
        return false;
    }

    protected function responsesDelegate(): OpenAIResponsesProvider
    {
        return $this->responsesDelegate ??= new OpenAIResponsesProvider(
            array_merge($this->config, ['model' => $this->model]),
        );
    }

    /**
     * @param array<string, mixed> $body
     * @param array<string, mixed> $options
     */
    protected function customizeRequestBody(array &$body, array $options): void
    {
        $model = (string) ($body['model'] ?? $this->model);
        if (! $this->isReasoningModel($model)) {
            return;
        }

        $effort = null;
        if (isset($options['reasoning_effort']) && is_string($options['reasoning_effort'])) {
            $effort = $this->clampEffortForModel($options['reasoning_effort'], $model);
            $body['reasoning_effort'] = $effort;
        }

        // GPT-5.x / 6.x reject `max_tokens` on Chat Completions — the cap has
        // to be `max_completion_tokens` (it also covers hidden reasoning).
        if (array_key_exists('max_tokens', $body)) {
            $renamed = [];
            foreach ($body as $k => $v) {
                $renamed[$k === 'max_tokens' ? 'max_completion_tokens' : $k] = $v;
            }
            $body = $renamed;
        }

        // Sampling params are only accepted with reasoning off. The base
        // always fills in a 0.7 default, so keep `temperature` only when
        // the caller set it explicitly AND asked for effort `none`.
        if (! ($effort === 'none' && isset($options['temperature']))) {
            unset($body['temperature']);
        }

        $tier = $this->resolveServiceTier($options, $model);
        if ($tier !== null) {
            $body['service_tier'] = $tier;
        }
    }

    /**
     * Uniform effort dial ({@see SupportsReasoningEffort}) for Chat
     * Completions: `reasoning_effort`, clamped to the model's dial.
     */
    public function reasoningEffortFragment(string $effort): array
    {
        $tier = $this->normalizeEffortAlias($effort);
        if (! in_array($tier, self::EFFORT_ORDER, true)) {
            return [];
        }
        return ['reasoning_effort' => $this->clampEffortForModel($tier, $this->model)];
    }

    // ── Model facts (catalog-driven) ─────────────────────────────

    /**
     * @return array<string, mixed>
     */
    protected function modelCapabilities(string $model): array
    {
        try {
            return ModelCatalog::capabilitiesFor($model);
        } catch (\Throwable) {
            return [];
        }
    }

    /** GPT-5.x / GPT-6.x — every OpenAI model still served is a reasoning model. */
    protected function isReasoningModel(string $model): bool
    {
        if (preg_match('/^gpt-[56](\.\d+)?(-|$)/', strtolower($model)) === 1) {
            return true;
        }
        // Catalog rows registered under another id (e.g. a dated snapshot).
        $entry = ModelCatalog::model($model);
        return is_array($entry)
            && ($entry['provider'] ?? null) === 'openai'
            && ! empty($entry['capabilities']['reasoning_effort']);
    }

    /**
     * The effort values the model accepts, lowest first, or null when
     * unknown (the requested value is then passed through untouched).
     *
     * @return list<string>|null
     */
    protected function effortLevelsFor(string $model): ?array
    {
        $caps = $this->modelCapabilities($model);
        if (isset($caps['effort_levels']) && is_array($caps['effort_levels']) && $caps['effort_levels'] !== []) {
            return array_values(array_map('strval', $caps['effort_levels']));
        }

        $id = strtolower($model);
        // Astra tiers and anything flagged `no_none_effort`: low…max.
        if (! empty($caps['no_none_effort']) || preg_match('/^gpt-6(\.\d+)?-astra/', $id) === 1) {
            return ['low', 'medium', 'high', 'xhigh', 'max'];
        }
        // Remaining GPT-6.x tiers and the 5.6 line: none…max.
        if (preg_match('/^gpt-6(\.\d+)?-/', $id) === 1 || str_starts_with($id, 'gpt-5.6')) {
            return ['none', 'low', 'medium', 'high', 'xhigh', 'max'];
        }
        // GPT-5.2 / 5.4 / 5.5: low…xhigh.
        if (preg_match('/^gpt-5\.\d/', $id) === 1) {
            return ['low', 'medium', 'high', 'xhigh'];
        }
        return null;
    }

    protected function normalizeEffortAlias(string $effort): string
    {
        $tier = strtolower(trim($effort));
        return match ($tier) {
            'off', 'disabled', 'false' => 'none',
            'mid' => 'medium',
            'highest', 'ultra' => 'max',
            default => $tier,
        };
    }

    /**
     * Map a requested effort onto the model's dial: synonyms are normalized,
     * a supported value passes through, an unsupported one lands on the
     * nearest supported level at or above it (or the model's highest level).
     * So `none` on a no-`none` model becomes its lowest tier, `max` on a
     * 5.x model becomes `xhigh`. Unknown values and unknown models pass
     * through so server-side additions keep working without a release.
     */
    protected function clampEffortForModel(string $effort, string $model): string
    {
        $tier = $this->normalizeEffortAlias($effort);
        $levels = $this->effortLevelsFor($model);
        if ($levels === null || in_array($tier, $levels, true)) {
            return $tier;
        }
        $rank = array_search($tier, self::EFFORT_ORDER, true);
        if ($rank === false) {
            return $tier;
        }
        $ranked = [];
        foreach ($levels as $level) {
            $r = array_search($level, self::EFFORT_ORDER, true);
            if ($r !== false) {
                $ranked[$r] = $level;
            }
        }
        if ($ranked === []) {
            return $tier;
        }
        ksort($ranked);
        foreach ($ranked as $r => $level) {
            if ($r >= $rank) {
                return $level;
            }
        }
        return end($ranked);
    }

    /**
     * `service_tier` for this request, or null to send none (default tier).
     *
     *   - `fast`       — 2x price (the tier formerly called `priority`;
     *                    `priority` is accepted and sent as `fast`).
     *   - `ultrafast`  — 6x price, GPT-6 Astra / 6.1 Sol / 6.2 Astra / 6.2 Sol
     *                    only; elsewhere it falls back to `fast`.
     *   - `default` / `auto` — passed through.
     *   - `flex`       — not offered on the GPT-6.x line; dropped there.
     *
     * @param array<string, mixed> $options
     */
    protected function resolveServiceTier(array $options, string $model): ?string
    {
        $tier = $options['service_tier'] ?? null;
        if (! is_string($tier) || trim($tier) === '') {
            return null;
        }
        // Sent as given: OpenAI renamed the Priority tier to Fast, and which
        // spelling the wire accepts for older ids is not documented.
        $tier = strtolower(trim($tier));
        if ($tier === 'flex' && $this->isGpt6Line($model)) {
            return null;
        }
        if ($tier === 'ultrafast' && ! $this->supportsUltrafast($model)) {
            return 'fast';
        }
        return $tier;
    }

    protected function supportsUltrafast(string $model): bool
    {
        $caps = $this->modelCapabilities($model);
        if (array_key_exists('ultrafast', $caps)) {
            return (bool) $caps['ultrafast'];
        }
        return preg_match('/^gpt-(6-astra|6\.1-sol|6\.2-astra|6\.2-sol)(-|$)/', strtolower($model)) === 1;
    }

    protected function isGpt6Line(string $model): bool
    {
        return preg_match('/^gpt-6(\.\d+)?-/', strtolower($model)) === 1;
    }

    // ── Historical accessors kept for backward compatibility ─────

    public function getName(): string
    {
        return 'openai';
    }

    /**
     * Model ids served by OpenAI, read from `resources/models.json` (the
     * authoritative catalog). The fallback list only matters when the
     * catalog can't be loaded.
     *
     * @return array<int, string>
     */
    public function getSupportedModels(): array
    {
        try {
            $ids = array_values(array_filter(array_map(
                static fn ($m) => is_array($m) ? ($m['id'] ?? null) : null,
                ModelCatalog::modelsFor('openai'),
            ), 'is_string'));
            if ($ids !== []) {
                return $ids;
            }
        } catch (\Throwable) {
            // fall through
        }
        return [
            'gpt-6.3-astra',
            'gpt-6.2-astra',
            'gpt-6.2-sol',
            'gpt-6.1-terra',
            'gpt-6.1-sol',
            'gpt-6-sol',
            'gpt-6-luna',
            'gpt-6-astra',
            'gpt-5.6-sol',
            'gpt-5.6-terra',
            'gpt-5.6-luna',
            'gpt-5.5',
            'gpt-5.4',
            'gpt-5.4-mini',
            'gpt-5.2',
        ];
    }

    public function supportsStructuredOutput(): bool
    {
        // Every model OpenAI still serves (GPT-5.x and GPT-6.x) ships
        // structured outputs.
        return preg_match('/^gpt-[56](\.|-|$)/', strtolower($this->model)) === 1;
    }
}
