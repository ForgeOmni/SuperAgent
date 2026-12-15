<?php

declare(strict_types=1);

namespace SuperAgent\Providers;

use SuperAgent\Exceptions\ProviderException;
use SuperAgent\Providers\Capabilities\SupportsReasoningEffort;
use SuperAgent\Providers\Capabilities\SupportsThinking;
use SuperAgent\Providers\Concerns\ResolvesModelCapabilities;

/**
 * MiniMax — text chat via `/text/chatcompletion_v2`.
 *
 * Wire format is OpenAI + Anthropic dual-compatible. Non-text capabilities
 * (T2A, music, video, image, voice-cloning) live on distinct endpoints and
 * are wrapped by separate Capability implementations in later phases — only
 * the text endpoint is wired here.
 *
 * `X-GroupId` is an optional-but-recommended header that lets MiniMax route
 * the request to the group a key is attached to. SuperAgent carries it as
 * `$config['group_id']`; when absent, the header is simply omitted (for
 * accounts that don't use groups).
 *
 * Models: MiniMax-M4 (2026-12-03, the default), MiniMax-M4-Highspeed,
 * MiniMax-M3.1-Flash (2026-10-19) and the legacy MiniMax-M3.
 *
 * M4 / M3.1 rules (catalog: `thinking_always_on`, `effort_levels`,
 * `default_effort`, `max_completion_tokens`):
 *   - Thinking is always on. Sending `thinking: {type: disabled}` or effort
 *     `none` returns 400, so neither is ever sent: `off` degrades to the
 *     lowest effort and `adaptive` leaves the server default (max).
 *   - Effort is `reasoning_effort` low | medium | high | xhigh | max.
 *   - `max_tokens` is deprecated; the cap goes out as
 *     `max_completion_tokens`.
 * MiniMax-M3 keeps the `thinking: {type: enabled|disabled|adaptive}`
 * toggle and `max_tokens`.
 *
 * `service_tier: "priority"` selects the priority tier (billed 1.5x).
 * Reasoning arrives as `delta.reasoning_content` and is surfaced as a
 * `thinking` ContentBlock by the shared `parseSSEStream()` logic. Image +
 * video input ride the standard OpenAI-style content parts.
 *
 * Regions:
 *   - `intl` (default) → api.minimax.io    — global
 *   - `cn`             → api.minimaxi.com  — China mainland
 */
class MiniMaxProvider extends ChatCompletionsProvider implements SupportsThinking, SupportsReasoningEffort
{
    use ResolvesModelCapabilities;

    /** Effort dial for always-on ids the catalog does not list. */
    private const FALLBACK_EFFORT_LEVELS = ['low', 'medium', 'high', 'xhigh', 'max'];

    /**
     * Always-on models (M4, M3.1) need nothing — thinking is on at the
     * server default effort. MiniMax-M3 gets `thinking: {type: enabled}`.
     * No budget field exists; `$budgetTokens` is advisory.
     */
    public function thinkingRequestFragment(int $budgetTokens): array
    {
        if ($this->thinkingAlwaysOn($this->model)) {
            return [];
        }
        return ['thinking' => ['type' => 'enabled']];
    }

    /**
     * Unknown values return [] so a misconfigured caller can't poison the
     * request.
     *
     * @return array<string, mixed>
     */
    public function reasoningEffortFragment(string $effort): array
    {
        return $this->effortFragmentFor($this->model, $effort);
    }

    /**
     * Always-on models: snap onto the effort levels; `off` → lowest level
     * (disabling would 400); `adaptive` / '' → server default (no field).
     * MiniMax-M3: off → disabled, adaptive → adaptive, any level → enabled.
     *
     * @return array<string, mixed>
     */
    private function effortFragmentFor(string $model, string $effort): array
    {
        $tier = strtolower(trim($effort));

        if ($this->thinkingAlwaysOn($model)) {
            if (in_array($tier, ['adaptive', 'auto', ''], true)) {
                return [];
            }
            $levels = $this->effortLevelsFor($model, self::FALLBACK_EFFORT_LEVELS);
            $level = self::isEffortOff($tier) ? ($levels[0] ?? null) : self::snapEffort($tier, $levels);
            return $level === null ? [] : ['reasoning_effort' => $level];
        }

        return match ($tier) {
            'off', 'disabled', 'none', 'false' => ['thinking' => ['type' => 'disabled']],
            'adaptive', 'auto' => ['thinking' => ['type' => 'adaptive']],
            'low', 'minimal', 'medium', 'mid', 'high', 'max', 'xhigh', 'highest', '' => ['thinking' => ['type' => 'enabled']],
            default => [],
        };
    }

    /**
     * Catalog `thinking_always_on`; unknown ids fall back to the M4 / M3.1+
     * id prefix.
     */
    public function thinkingAlwaysOn(string $model): bool
    {
        $fallback = preg_match('/^minimax-m(4|3\.[1-9])/i', $model) === 1;
        return $this->capabilityFlag($model, 'thinking_always_on', $fallback);
    }

    protected function providerName(): string
    {
        return 'minimax';
    }

    protected function defaultRegion(): string
    {
        return 'intl';
    }

    protected function regionToBaseUrl(string $region): string
    {
        return match ($region) {
            'intl' => 'https://api.minimax.io',
            'cn' => 'https://api.minimaxi.com',
            default => throw new ProviderException(
                "Unknown region '{$region}' for minimax (expected: intl, cn)",
                'minimax',
            ),
        };
    }

    protected function defaultModel(): string
    {
        return ModelCatalog::requireDefault('minimax');
    }

    protected function chatCompletionsPath(): string
    {
        return 'v1/text/chatcompletion_v2';
    }

    protected function extraHeaders(array $config): array
    {
        return empty($config['group_id']) ? [] : ['X-GroupId' => (string) $config['group_id']];
    }

    /**
     * Direct knobs for callers who don't go through the features API:
     *
     *   $options['thinking']         — true | 'enabled' | 'disabled' | 'adaptive'
     *                                  | ['type' => 'enabled', ...]
     *                                  (MiniMax-M3 only; ignored on always-on models)
     *   $options['reasoning_effort'] — 'off' | 'adaptive' | 'low'…'max'
     *   $options['service_tier']     — e.g. 'priority' (1.5x)
     *
     * `reasoning_effort` wins over a bare `thinking` toggle when both are set.
     *
     * @param array<string, mixed> $body
     * @param array<string, mixed> $options
     */
    protected function customizeRequestBody(array &$body, array $options): void
    {
        $model = (string) ($body['model'] ?? $this->model);
        $alwaysOn = $this->thinkingAlwaysOn($model);

        if (! $alwaysOn && isset($options['thinking']) && $options['thinking'] !== false) {
            $body['thinking'] = match (true) {
                is_array($options['thinking']) => $options['thinking'],
                is_string($options['thinking']) => ['type' => $options['thinking']],
                default => ['type' => 'enabled'],
            };
        }

        if (isset($options['reasoning_effort']) && is_string($options['reasoning_effort'])) {
            foreach ($this->effortFragmentFor($model, $options['reasoning_effort']) as $k => $v) {
                $body[$k] = $v;
            }
        }

        if ($this->capabilityFlag($model, 'max_completion_tokens', $alwaysOn)) {
            self::useMaxCompletionTokens($body);
        }

        if (isset($options['service_tier']) && is_string($options['service_tier']) && $options['service_tier'] !== '') {
            $body['service_tier'] = $options['service_tier'];
        }
    }
}
