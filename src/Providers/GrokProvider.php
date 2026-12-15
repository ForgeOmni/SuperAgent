<?php

declare(strict_types=1);

namespace SuperAgent\Providers;

use SuperAgent\Exceptions\ProviderException;
use SuperAgent\Providers\Capabilities\SupportsReasoningEffort;

/**
 * xAI — Grok family. Current lineup (2026-12-14): grok-4.7 (flagship and
 * provider default, 500K ctx, 2026-09-21), grok-4.6, grok-4.5, grok-4.3
 * (1M ctx) and the grok-4.20 reasoning / non-reasoning / multi-agent SKUs.
 *
 * Wire format is OpenAI-compatible at `https://api.x.ai/v1/chat/completions`,
 * so this is a thin {@see ChatCompletionsProvider} subclass — tool calling,
 * streaming and the OpenAI tool schema (`formatTools()`) come from the base.
 *
 * Auth: `XAI_API_KEY` (or `GROK_API_KEY`), passed as a Bearer token.
 *
 * Reasoning: the dial is per model and read from the catalog
 * (`effort_levels` / `default_effort` / `thinking_always_on`), with a
 * family fallback for ids the catalog doesn't know:
 *
 *   - grok-4.7 / grok-4.6 — `low | medium | high | xhigh` (default high).
 *     Reasoning is always on; `none` is a 400, so "off" sends nothing.
 *   - grok-4.5 — `low | medium | high`; `xhigh` / `max` clamp to `high`.
 *   - grok-4.3 — `none | low | medium` (default low); higher asks clamp
 *     to `medium`, and "off" really is `none` here.
 *   - grok-4.20-multi-agent — `reasoning_effort` picks the number of
 *     agents (low → 4, high → 16), not reasoning depth.
 *   - grok-4.20 reasoning / non-reasoning — no dial; nothing is sent.
 *
 * Other request fields:
 *
 *   - `logprobs` / `top_logprobs` are silently ignored from grok-4.20 on,
 *     so they are stripped rather than forwarded.
 *   - `safety_identifier` (stable pseudonymous end-user id; the legacy
 *     `user` field is still accepted by xAI) and `guidelines` (array of
 *     content-guideline categories: nsfw / violence / profanity) are
 *     first-class options.
 *
 * Prompt caching: xAI recommends pinning a conversation to a server for
 * reliable cache hits. On Chat Completions that is the `x-grok-conv-id`
 * header — pass `conversation_id` (or `prompt_cache_key`) in the provider
 * config and it is sent on every request.
 */
class GrokProvider extends ChatCompletionsProvider implements SupportsReasoningEffort
{
    /** Effort tiers from cheapest to most expensive, for clamping. */
    private const EFFORT_ORDER = ['none', 'minimal', 'low', 'medium', 'high', 'xhigh', 'max'];

    protected function providerName(): string
    {
        return 'grok';
    }

    protected function defaultRegion(): string
    {
        return 'default';
    }

    protected function regionToBaseUrl(string $region): string
    {
        return match ($region) {
            'default', 'us', 'intl' => 'https://api.x.ai',
            default => throw new ProviderException(
                "Unknown region '{$region}' for grok (expected: default). "
                . 'Pass an explicit base_url for a relay/proxy endpoint.',
                'grok',
            ),
        };
    }

    protected function defaultModel(): string
    {
        // grok-4.7 (2026-09-21) is xAI's flagship — 500K ctx, always-on
        // reasoning with the low..xhigh dial.
        return 'grok-4.7';
    }

    /**
     * xAI accepts the OpenAI bearer plus the standard `XAI_API_KEY`. We also
     * honor `GROK_API_KEY` as an alias for ergonomics.
     *
     * @param array<string, mixed> $config
     */
    protected function resolveBearer(array $config): ?string
    {
        return $config['api_key']
            ?? ($_ENV['XAI_API_KEY'] ?? getenv('XAI_API_KEY') ?: null)
            ?? ($_ENV['GROK_API_KEY'] ?? getenv('GROK_API_KEY') ?: null);
    }

    /**
     * Uniform effort dial ({@see SupportsReasoningEffort}) for the current
     * model. See the class docblock for the per-model dials.
     */
    public function reasoningEffortFragment(string $effort): array
    {
        return $this->reasoningEffortFragmentFor($effort, $this->model);
    }

    /**
     * @return array<string, string>
     */
    protected function reasoningEffortFragmentFor(string $effort, string $model): array
    {
        $tier = strtolower(trim($effort));
        $tier = match ($tier) {
            'off', 'disabled', 'false' => 'none',
            'mid' => 'medium',
            'highest' => 'max',
            default => $tier,
        };

        // grok-4.20-multi-agent: the field sets the agent count (4 or 16),
        // not depth. Anything below high asks for the small team.
        if ($this->isMultiAgent($model)) {
            return match ($tier) {
                'minimal', 'low', 'medium' => ['reasoning_effort' => 'low'],
                'high', 'xhigh', 'max' => ['reasoning_effort' => 'high'],
                default => [],
            };
        }

        $levels = $this->effortLevelsFor($model);
        if ($levels === []) {
            return [];
        }

        if ($tier === '') {
            $default = $this->defaultEffortFor($model);

            return $default !== null ? ['reasoning_effort' => $default] : [];
        }

        $rank = array_search($tier, self::EFFORT_ORDER, true);
        if ($rank === false) {
            return [];
        }

        if ($tier === 'none') {
            // Always-on reasoning: `none` is a 400 — leave the server default.
            return in_array('none', $levels, true) ? ['reasoning_effort' => 'none'] : [];
        }

        if (in_array($tier, $levels, true)) {
            return ['reasoning_effort' => $tier];
        }

        // Clamp: the highest supported tier at or below the ask, else the
        // cheapest real tier above it (never `none` — the caller asked to think).
        $candidates = array_values(array_filter($levels, fn ($l) => $l !== 'none'));
        $below = null;
        $above = null;
        foreach ($candidates as $level) {
            $r = array_search($level, self::EFFORT_ORDER, true);
            if ($r === false) {
                continue;
            }
            if ($r <= $rank && ($below === null || $r > $below[0])) {
                $below = [$r, $level];
            }
            if ($r > $rank && ($above === null || $r < $above[0])) {
                $above = [$r, $level];
            }
        }
        $pick = $below[1] ?? $above[1] ?? null;

        return $pick !== null ? ['reasoning_effort' => $pick] : [];
    }

    /**
     * The model's effort dial: the catalog's `effort_levels`, else a
     * family fallback for ids the catalog doesn't know. Empty means the
     * model takes no `reasoning_effort` at all.
     *
     * @return list<string>
     */
    protected function effortLevelsFor(string $model): array
    {
        $caps = ModelCatalog::capabilitiesFor($model);
        if (isset($caps['effort_levels']) && is_array($caps['effort_levels']) && $caps['effort_levels'] !== []) {
            return array_values(array_map('strval', $caps['effort_levels']));
        }

        $m = strtolower($model);

        return match (true) {
            // 4.6 onward (and any later major) share the four-level dial.
            (bool) preg_match('/^grok-(4\.([6-9]|1\d)\b|[5-9])/', $m) => ['low', 'medium', 'high', 'xhigh'],
            str_starts_with($m, 'grok-4.5') => ['low', 'medium', 'high'],
            str_starts_with($m, 'grok-4.3') => ['none', 'low', 'medium'],
            default => [],
        };
    }

    protected function defaultEffortFor(string $model): ?string
    {
        $caps = ModelCatalog::capabilitiesFor($model);
        if (isset($caps['default_effort']) && is_string($caps['default_effort'])) {
            return $caps['default_effort'];
        }

        $m = strtolower($model);

        return str_starts_with($m, 'grok-4.3') ? 'low' : ($this->effortLevelsFor($model) !== [] ? 'high' : null);
    }

    /**
     * Grok cache routing — xAI recommends pinning the conversation to a
     * server via the `x-grok-conv-id` header on Chat Completions so prompt
     * cache hits are reliable ($0.50/M cached vs $2/M fresh input on 4.6).
     *
     * @param array<string, mixed> $config
     */
    protected function extraHeaders(array $config): array
    {
        $headers = [];

        $convId = $config['conversation_id'] ?? $config['prompt_cache_key'] ?? null;
        if (is_string($convId) && $convId !== '') {
            $headers['x-grok-conv-id'] = $convId;
        }

        return $headers;
    }

    /**
     * Direct knobs:
     *
     *   $options['reasoning_effort']   — clamped to the model's dial
     *   $options['safety_identifier']  — stable pseudonymous end-user id
     *   $options['guidelines']         — content-guideline categories
     *                                    (nsfw / violence / profanity), as given
     *
     * @param array<string, mixed> $body
     * @param array<string, mixed> $options
     */
    protected function customizeRequestBody(array &$body, array $options): void
    {
        $model = (string) ($body['model'] ?? $this->model);

        if (isset($options['reasoning_effort']) && is_string($options['reasoning_effort'])) {
            foreach ($this->reasoningEffortFragmentFor($options['reasoning_effort'], $model) as $k => $v) {
                $body[$k] = $v;
            }
        }

        if (isset($options['safety_identifier']) && is_string($options['safety_identifier']) && $options['safety_identifier'] !== '') {
            $body['safety_identifier'] = $options['safety_identifier'];
        }

        if (isset($options['guidelines']) && is_array($options['guidelines']) && $options['guidelines'] !== []) {
            $body['guidelines'] = array_values($options['guidelines']);
        }
    }

    /**
     * Strip what the current lineup ignores: `logprobs` / `top_logprobs`
     * are silently dropped by xAI from grok-4.20 on (every current model),
     * so a caller would otherwise believe they got them. Runs after
     * `extra_body` merges.
     *
     * @param  array<int, mixed>    $messages
     * @param  array<int, mixed>    $tools
     * @param  array<string, mixed> $options
     * @return array<string, mixed>
     */
    protected function buildRequestBody(
        array $messages,
        array $tools,
        ?string $systemPrompt,
        array $options,
    ): array {
        $body = parent::buildRequestBody($messages, $tools, $systemPrompt, $options);

        unset($body['logprobs'], $body['top_logprobs']);

        return $body;
    }

    private function isMultiAgent(string $model): bool
    {
        return str_contains(strtolower($model), 'multi-agent');
    }
}
