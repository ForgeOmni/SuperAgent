<?php

declare(strict_types=1);

namespace SuperAgent\Traits;

/**
 * The parts of Meta's Muse surface (Wonder, Ember, Spark) that are
 * identical whichever protocol you speak it over — shared by
 * {@see \SuperAgent\Providers\MetaProvider} (Chat Completions) and
 * {@see \SuperAgent\Providers\MetaResponsesProvider} (Responses).
 *
 * Both protocols take the same bearer token, front the same models and
 * bill identically; what they share here is the effort dial's shape, the
 * computer-use tool and the key lookup.
 */
trait MuseSparkSurfaceTrait
{
    /**
     * Normalise a cross-provider effort tier onto what the Muse model
     * accepts.
     *
     * Every Muse chat model reasons unconditionally — there is no `none`
     * tier and sending one is a 400 — so anything meaning "don't think"
     * floors at `minimal`, the cheapest tier that exists. `max` exists on
     * Wonder, Ember and Spark 1.3; Spark 1.2 / 1.1 stop at `xhigh`, so a
     * `max` ask is clamped there ({@see museEffortLevels()}). An empty
     * tier means the model's own default (Wonder / Ember `max`, every
     * Spark version `high`).
     *
     * Returns null for a tier we don't recognise, so callers can decide
     * between omitting the field and failing.
     */
    protected function museSparkEffortTier(string $effort, string $model): ?string
    {
        $tier = match (strtolower(trim($effort))) {
            // No off switch on this family — floor at the cheapest tier.
            'off', 'disabled', 'none', 'false', 'minimal' => 'minimal',
            'low' => 'low',
            'medium', 'mid' => 'medium',
            'high' => 'high',
            'xhigh' => 'xhigh',
            'max', 'highest' => 'max',
            '' => $this->museDefaultEffort($model),
            default => null,
        };

        if ($tier === null) {
            return null;
        }

        $levels = $this->museEffortLevels($model);
        if (in_array($tier, $levels, true)) {
            return $tier;
        }

        // Only the top of the dial varies across versions — clamp to it.
        return $levels === [] ? $tier : $levels[array_key_last($levels)];
    }

    /**
     * The model's effort dial, cheapest first: the catalog's
     * `effort_levels` when it has them, else a family fallback.
     *
     * @return list<string>
     */
    protected function museEffortLevels(string $model): array
    {
        $caps = \SuperAgent\Providers\ModelCatalog::capabilitiesFor($model);
        if (isset($caps['effort_levels']) && is_array($caps['effort_levels']) && $caps['effort_levels'] !== []) {
            return array_values(array_map('strval', $caps['effort_levels']));
        }

        $full = ['minimal', 'low', 'medium', 'high', 'xhigh', 'max'];
        $id = strtolower($model);

        // `max` ("extended reasoning") is not available on Spark 1.2 / 1.1.
        if (str_starts_with($id, 'muse-spark-1.1') || str_starts_with($id, 'muse-spark-1.2')) {
            return array_slice($full, 0, 5);
        }

        // Wonder, Ember, Spark 1.3+, and ids we don't know yet: assume the
        // current full dial rather than silently downgrading.
        return $full;
    }

    /**
     * Server-side default tier: catalog `default_effort`, else `high` for
     * every Muse Spark version and `max` for Wonder / Ember.
     */
    protected function museDefaultEffort(string $model): string
    {
        $caps = \SuperAgent\Providers\ModelCatalog::capabilitiesFor($model);
        if (isset($caps['default_effort']) && is_string($caps['default_effort']) && $caps['default_effort'] !== '') {
            return $caps['default_effort'];
        }

        return str_starts_with(strtolower($model), 'muse-spark') ? 'high' : 'max';
    }

    /**
     * Wonder and Ember ship a native computer-use tool; Spark does not.
     */
    protected function museSupportsComputerUse(string $model): bool
    {
        $caps = \SuperAgent\Providers\ModelCatalog::capabilitiesFor($model);
        if (array_key_exists('computer_use', $caps)) {
            return (bool) $caps['computer_use'];
        }

        $id = strtolower($model);

        return str_starts_with($id, 'muse-wonder') || str_starts_with($id, 'muse-ember');
    }

    /**
     * The native computer-use tool definition for `options['computer_use']`:
     * `true` sends the bare `{"type": "computer_use"}` entry; an array is
     * merged over it, so display size / environment fields (or a different
     * `type`) go through as given. Null when the option is absent or the
     * model has no computer-use tool.
     *
     * @param  array<string, mixed> $options
     * @return array<string, mixed>|null
     */
    protected function museComputerUseTool(array $options, string $model): ?array
    {
        $opt = $options['computer_use'] ?? null;
        if ($opt === null || $opt === false || ! $this->museSupportsComputerUse($model)) {
            return null;
        }

        return array_merge(['type' => 'computer_use'], is_array($opt) ? $opt : []);
    }

    /**
     * Bearer resolution shared by both Meta routes: an explicit
     * `api_key` wins, then `META_API_KEY` (our naming), then
     * `MODEL_API_KEY` (the name Meta's own docs and quickstarts use).
     *
     * @param array<string, mixed> $config
     */
    protected function resolveMetaBearer(array $config): ?string
    {
        $explicit = $config['api_key'] ?? null;
        if (is_string($explicit) && $explicit !== '') {
            return $explicit;
        }

        foreach (['META_API_KEY', 'MODEL_API_KEY'] as $var) {
            $value = $_ENV[$var] ?? getenv($var) ?: null;
            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return null;
    }

    protected function missingMetaBearerMessage(): string
    {
        return 'Meta Model API key is required — pass api_key, or set META_API_KEY '
            . '(or MODEL_API_KEY, the name Meta\'s own docs use). Keys are issued in '
            . 'the Meta Developer Console.';
    }
}
