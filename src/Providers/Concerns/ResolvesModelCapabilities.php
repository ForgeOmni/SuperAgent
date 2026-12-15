<?php

declare(strict_types=1);

namespace SuperAgent\Providers\Concerns;

use SuperAgent\Providers\ModelCatalog;

/**
 * Catalog-driven per-model behaviour for the OpenAI-compat vendors
 * (DeepSeek, Qwen, Kimi, GLM, MiniMax).
 *
 * Request shaping reads the model's `capabilities` from
 * {@see ModelCatalog::capabilitiesFor()} — the keys below — and falls back
 * to a provider-supplied family default when the catalog has no entry for
 * the id (a relay-prefixed id, a dated snapshot, a user override):
 *
 *   thinking_always_on     bool   thinking cannot be switched off
 *   effort_levels          list   accepted `reasoning_effort` values
 *   default_effort         string the server-side default level
 *   preserved_thinking     bool   prior reasoning must be replayed
 *   no_sampling_params     bool   temperature / top_p / n / penalties are fixed
 *   max_completion_tokens  bool   `max_tokens` is deprecated for the model
 */
trait ResolvesModelCapabilities
{
    /**
     * Canonical effort ladder, lowest to highest. Used to snap a requested
     * level onto the nearest level a model accepts.
     */
    private static array $effortLadder = ['minimal', 'low', 'medium', 'high', 'xhigh', 'max'];

    /**
     * Sampling knobs a `no_sampling_params` model rejects or ignores.
     */
    private static array $samplingParams = ['temperature', 'top_p', 'n', 'presence_penalty', 'frequency_penalty'];

    /**
     * @return array<string, mixed>
     */
    protected function modelCapabilities(string $model): array
    {
        return ModelCatalog::capabilitiesFor($model);
    }

    /**
     * Boolean capability with a fallback when the catalog does not say.
     */
    protected function capabilityFlag(string $model, string $key, bool $fallback): bool
    {
        $caps = $this->modelCapabilities($model);
        if (array_key_exists($key, $caps)) {
            return (bool) $caps[$key];
        }
        return $fallback;
    }

    /**
     * @param list<string> $fallback
     * @return list<string>
     */
    protected function effortLevelsFor(string $model, array $fallback): array
    {
        $levels = $this->modelCapabilities($model)['effort_levels'] ?? null;
        if (is_array($levels) && $levels !== []) {
            return array_values(array_map(static fn ($l) => strtolower((string) $l), $levels));
        }
        return $fallback;
    }

    protected function defaultEffortFor(string $model, ?string $fallback): ?string
    {
        $default = $this->modelCapabilities($model)['default_effort'] ?? null;
        return is_string($default) && $default !== '' ? $default : $fallback;
    }

    /**
     * Snap a requested effort onto the nearest level in `$levels`.
     *
     * Exact matches pass through; otherwise the closest rung on the
     * canonical ladder wins, and a tie goes UP (so `medium` → `high` on a
     * low|high|max dial and `xhigh` → `max`, while `max` → `xhigh` on a
     * low|high|xhigh dial). Synonyms: `mid` → medium, `highest` → max.
     * Returns null for an unknown value or an empty level list.
     *
     * @param list<string> $levels
     */
    protected static function snapEffort(string $requested, array $levels): ?string
    {
        $requested = strtolower(trim($requested));
        $requested = match ($requested) {
            'mid' => 'medium',
            'highest' => 'max',
            default => $requested,
        };

        if ($levels === []) {
            return null;
        }
        if (in_array($requested, $levels, true)) {
            return $requested;
        }

        $want = array_search($requested, self::$effortLadder, true);
        if ($want === false) {
            return null;
        }

        $best = null;
        $bestDistance = PHP_INT_MAX;
        $bestRank = -1;
        foreach ($levels as $level) {
            $rank = array_search($level, self::$effortLadder, true);
            if ($rank === false) {
                continue;
            }
            $distance = abs($rank - $want);
            if ($distance < $bestDistance || ($distance === $bestDistance && $rank > $bestRank)) {
                $best = $level;
                $bestDistance = $distance;
                $bestRank = $rank;
            }
        }
        return $best;
    }

    protected static function isEffortOff(string $effort): bool
    {
        return in_array(strtolower(trim($effort)), ['off', 'disabled', 'none', 'false'], true);
    }

    /**
     * Drop fixed sampling knobs from the body (Kimi K3.x and friends).
     *
     * @param array<string, mixed> $body
     */
    protected static function stripSamplingParams(array &$body): void
    {
        foreach (self::$samplingParams as $key) {
            unset($body[$key]);
        }
    }

    /**
     * OpenAI-Chat encoding that re-attaches each assistant turn's
     * reasoning as `reasoning_content` (the preserved-thinking replay
     * DeepSeek V4, Kimi K3.x, GLM-5.4 and Qwen4 expect). The base
     * encoder drops `thinking` blocks, which is right for OpenAI proper.
     *
     * Only for classes that also extend ChatCompletionsProvider (uses its
     * `extractReasoning()`).
     *
     * @param \SuperAgent\Messages\Message[] $messages
     * @return list<array<string, mixed>>
     */
    protected function encodeWithReasoningReplay(array $messages): array
    {
        $encoder = new \SuperAgent\Conversation\Encoder\OpenAIChatEncoder();
        $out = [];
        foreach ($messages as $m) {
            $entries = $encoder->encode([$m]);
            if ($m instanceof \SuperAgent\Messages\AssistantMessage && $entries !== []) {
                $reasoning = $this->extractReasoning($m);
                if ($reasoning !== '') {
                    // The encoder emits exactly one entry per AssistantMessage.
                    $entries[0]['reasoning_content'] = $reasoning;
                }
            }
            foreach ($entries as $e) {
                $out[] = $e;
            }
        }
        return $out;
    }

    /**
     * Move the completion cap from the deprecated `max_tokens` onto
     * `max_completion_tokens` (an explicit `max_completion_tokens` wins).
     *
     * @param array<string, mixed> $body
     */
    protected static function useMaxCompletionTokens(array &$body): void
    {
        if (! array_key_exists('max_tokens', $body)) {
            return;
        }
        $body['max_completion_tokens'] ??= $body['max_tokens'];
        unset($body['max_tokens']);
    }
}
