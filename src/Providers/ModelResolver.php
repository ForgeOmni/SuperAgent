<?php

declare(strict_types=1);

namespace SuperAgent\Providers;

// ModelCatalog lives in the same namespace, so no additional use statement is required.

/**
 * Resolves model aliases and shorthand names to canonical model identifiers.
 *
 * Instead of hard-coding a static alias map, the resolver maintains a registry
 * of known models grouped by family. When a shorthand like "OPUS" or "sonnet"
 * is passed, it resolves to the latest known model in that family.
 *
 * New model versions can be registered at runtime, and the resolver will
 * automatically prefer the newest one.
 */
class ModelResolver
{
    /**
     * Known models grouped by family.
     * Each entry: ['id' => full model ID, 'date' => YYYYMMDD or 0, 'family' => family key]
     *
     * @var array<string, array<int, array{id: string, date: int}>>
     */
    protected static array $families = [];

    /**
     * Alias → family mapping. Multiple aliases can point to the same family.
     * Keys are lowercase.
     *
     * @var array<string, string>
     */
    protected static array $aliasToFamily = [];

    /**
     * Direct alias overrides (custom aliases from config).
     * These bypass family resolution entirely.
     *
     * @var array<string, string>
     */
    protected static array $customAliases = [];

    /**
     * Version-specific aliases (e.g. "opus-5", "fable-5.1") → one model id.
     * Unlike family aliases they do not move when a newer model lands in the
     * family: "opus-5" keeps meaning Opus 5 after Opus 5.5 ships.
     *
     * @var array<string, string>
     */
    protected static array $pinnedAliases = [];

    protected static bool $initialized = false;

    /**
     * Set of model ids we have already warned about during this process.
     * Each entry is warned exactly once — repeated `resolve()` calls don't
     * spam the log, but a second model with its own deprecation gets its
     * own warning.
     *
     * @var array<string, true>
     */
    protected static array $warnedDeprecations = [];

    /**
     * Resolve a model name to its canonical identifier.
     *
     * Resolution order:
     *  1. Custom aliases (from config, case-insensitive) — exact override
     *  2. Family lookup — find the latest model in the matched family
     *  3. Return original string unchanged (assumed to be a full model ID)
     */
    public static function resolve(string $model): string
    {
        static::ensureInitialized();

        $resolved = static::resolveInner($model);
        static::warnIfDeprecated($resolved);
        return $resolved;
    }

    /**
     * Pure resolution — no side effects. Split out so the deprecation warner
     * can run on the resolved id without recursing.
     */
    protected static function resolveInner(string $model): string
    {
        $key = strtolower(trim($model));

        if ($key === '') {
            return $model;
        }

        // 1. Custom aliases take absolute precedence
        if (isset(static::$customAliases[$key])) {
            return static::$customAliases[$key];
        }

        // 1b. Version-specific alias — always the same model
        if (isset(static::$pinnedAliases[$key])) {
            return static::$pinnedAliases[$key];
        }

        // 2. Exact model id — never rewrite an id the registry or the catalog
        //    already knows. Without this the fuzzy family match below collapses
        //    every pinned id onto the newest model in the family (e.g. a config
        //    pinned to `claude-opus-4-8` would silently run `claude-opus-5`).
        if (static::isKnownModelId($key)) {
            return $model;
        }

        // 3. Family alias lookup — resolve to latest in family
        if (isset(static::$aliasToFamily[$key])) {
            $family = static::$aliasToFamily[$key];

            return static::latestInFamily($family) ?? $model;
        }

        // 4. Fuzzy match: check if input is a substring of any family key
        $matched = static::fuzzyMatchFamily($key);
        if ($matched !== null) {
            return static::latestInFamily($matched) ?? $model;
        }

        // 5. Dynamic catalog — picks up families shipped in resources/models.json
        //    and any user override fetched via `superagent models update`.
        $fromCatalog = ModelCatalog::resolveAlias($key);
        if ($fromCatalog !== null) {
            return $fromCatalog;
        }

        // No match — pass through as-is
        return $model;
    }

    /**
     * Emit a one-shot deprecation warning when the resolved model is flagged
     * in the catalog. Goes to error_log so it shows up in CLI stderr and
     * Laravel's php error log without needing a logger dependency. Each
     * `(model, process)` pair warns once.
     *
     * Skipped entirely when SUPERAGENT_SUPPRESS_DEPRECATION=1 is set —
     * useful in CI / scripted contexts that pin to a known-deprecated id
     * deliberately and don't want the noise.
     */
    protected static function warnIfDeprecated(string $resolvedId): void
    {
        if (isset(static::$warnedDeprecations[$resolvedId])) {
            return;
        }
        $suppress = getenv('SUPERAGENT_SUPPRESS_DEPRECATION');
        if (is_string($suppress) && in_array(strtolower(trim($suppress)), ['1', 'true', 'yes', 'on'], true)) {
            static::$warnedDeprecations[$resolvedId] = true;
            return;
        }

        $info = ModelCatalog::deprecation($resolvedId);
        if ($info === null) {
            return;
        }

        static::$warnedDeprecations[$resolvedId] = true;

        $replacement = $info['replaced_by'] ?? null;
        $hint = $replacement !== null
            ? " — switch to '{$replacement}'"
            : '';
        $when = $info['days_left'] >= 0
            ? "retires {$info['deprecated_until']} ({$info['days_left']} days left)"
            : "retired on {$info['deprecated_until']} ({$info['days_left']} days ago)";

        error_log("[SuperAgent] model '{$resolvedId}' is deprecated: {$when}{$hint}. "
            . 'Set SUPERAGENT_SUPPRESS_DEPRECATION=1 to silence.');
    }

    /**
     * Register a known model into the family registry.
     *
     * @param string      $modelId  Full model ID (e.g., "claude-opus-5-5")
     * @param string      $family   Family key (e.g., "opus")
     * @param string[]    $aliases  Additional aliases for this family
     * @param int         $date     Version date as YYYYMMDD (0 if undated)
     */
    public static function register(string $modelId, string $family, array $aliases = [], int $date = 0): void
    {
        $family = strtolower($family);

        if (! isset(static::$families[$family])) {
            static::$families[$family] = [];
        }

        static::$families[$family][] = ['id' => $modelId, 'date' => $date];

        // Sort family by date descending so latest is always first
        usort(static::$families[$family], fn ($a, $b) => $b['date'] <=> $a['date']);

        // Register family key itself as an alias
        static::$aliasToFamily[$family] = $family;

        // Register additional aliases
        foreach ($aliases as $alias) {
            static::$aliasToFamily[strtolower($alias)] = $family;
        }
    }

    /**
     * Register version-specific aliases for one model. They resolve to that
     * model even after a newer model joins its family.
     *
     * @param string[] $aliases
     */
    public static function pin(string $modelId, array $aliases): void
    {
        foreach ($aliases as $alias) {
            static::$pinnedAliases[strtolower($alias)] = $modelId;
        }
    }

    /**
     * Register custom aliases that bypass family resolution.
     *
     * @param array<string, string> $aliases  shorthand → canonical model ID
     */
    public static function registerAliases(array $aliases): void
    {
        foreach ($aliases as $alias => $canonicalModel) {
            static::$customAliases[strtolower($alias)] = $canonicalModel;
        }
    }

    /**
     * Is `$key` (lowercased) a full model id we already know — either registered
     * in the family registry or shipped in the catalog?
     */
    protected static function isKnownModelId(string $key): bool
    {
        foreach (static::$families as $models) {
            foreach ($models as $entry) {
                if (strtolower($entry['id']) === $key) {
                    return true;
                }
            }
        }

        return ModelCatalog::model($key) !== null;
    }

    /**
     * Get the latest (newest) model ID in a family.
     */
    public static function latestInFamily(string $family): ?string
    {
        static::ensureInitialized();
        $family = strtolower($family);

        if (empty(static::$families[$family])) {
            return null;
        }

        return static::$families[$family][0]['id'];
    }

    /**
     * Get all models in a family, sorted newest first.
     *
     * @return string[]
     */
    public static function familyModels(string $family): array
    {
        static::ensureInitialized();
        $family = strtolower($family);

        return array_map(
            fn ($entry) => $entry['id'],
            static::$families[$family] ?? [],
        );
    }

    /**
     * Check if a model string is an alias (not a full model ID).
     */
    public static function isAlias(string $model): bool
    {
        static::ensureInitialized();
        $key = strtolower(trim($model));

        return isset(static::$customAliases[$key])
            || isset(static::$pinnedAliases[$key])
            || isset(static::$aliasToFamily[$key])
            || static::fuzzyMatchFamily($key) !== null;
    }

    /**
     * Get all known families and their latest models.
     *
     * @return array<string, string>  family → latest model ID
     */
    public static function allFamilies(): array
    {
        static::ensureInitialized();

        $result = [];
        foreach (static::$families as $family => $models) {
            if (! empty($models)) {
                $result[$family] = $models[0]['id'];
            }
        }

        return $result;
    }

    /**
     * Reset all state (useful for testing).
     */
    public static function reset(): void
    {
        static::$families = [];
        static::$aliasToFamily = [];
        static::$customAliases = [];
        static::$pinnedAliases = [];
        static::$initialized = false;
        static::$warnedDeprecations = [];
    }

    /**
     * Fuzzy match: check if the input matches a family key.
     * Tries exact substring match on family keys, then on alias keys.
     */
    protected static function fuzzyMatchFamily(string $input): ?string
    {
        // Try if input is contained in a family key, or a family key is contained in input
        foreach (static::$families as $family => $models) {
            if (str_contains($family, $input) || str_contains($input, $family)) {
                return $family;
            }
        }

        // Try alias keys
        foreach (static::$aliasToFamily as $alias => $family) {
            if (str_contains($alias, $input) || str_contains($input, $alias)) {
                return $family;
            }
        }

        return null;
    }

    /**
     * Initialize the built-in model registry.
     */
    protected static function ensureInitialized(): void
    {
        if (static::$initialized) {
            return;
        }

        static::$initialized = true;

        // ── Anthropic Claude ──────────────────────────────────────
        //
        // Only models Anthropic still serves (checked 2026-12-14). Retired
        // and deprecated ids are not registered; the catalog no longer
        // lists them either.

        // Family aliases ("opus", "claude-opus", …) track the newest model in
        // the family; version aliases ("opus-5", "fable-5.1", …) are pinned.

        // Fable family (above the Opus tier) — 5.2 is the bare `fable` target.
        static::register('claude-fable-5-2', 'fable', ['fable', 'claude-fable'], 20261109);
        static::pin('claude-fable-5-2', ['fable-5-2', 'fable-5.2']);
        static::register('claude-fable-5-1', 'fable', [], 20260901);
        static::pin('claude-fable-5-1', ['fable-5-1', 'fable-5.1']);
        static::register('claude-fable-5', 'fable', [], 20260601);
        static::pin('claude-fable-5', ['fable-5']);

        // Opus family — 5.5 (2026-09-22) is the bare `opus` target.
        static::register('claude-opus-5-5', 'opus', ['claude-opus'], 20260922);
        static::pin('claude-opus-5-5', ['opus-5-5', 'opus-5.5', 'opus5.5']);
        static::register('claude-opus-5', 'opus', [], 20260724);
        static::pin('claude-opus-5', ['opus-5', 'opus5']);
        static::register('claude-opus-4-8', 'opus', [], 20260528);
        static::pin('claude-opus-4-8', ['claude-opus-4']);
        static::register('claude-opus-4-7', 'opus', [], 20260416);
        static::register('claude-opus-4-6', 'opus', [], 20260205);

        // Sonnet family — 5.5 (2026-09-28) is the bare `sonnet` target.
        static::register('claude-sonnet-5-5', 'sonnet', ['claude-sonnet'], 20260928);
        static::pin('claude-sonnet-5-5', ['sonnet-5-5', 'sonnet-5.5', 'sonnet5.5']);
        static::register('claude-sonnet-5', 'sonnet', [], 20260615);
        static::pin('claude-sonnet-5', ['sonnet-5', 'sonnet5']);
        static::register('claude-sonnet-4-6', 'sonnet', [], 20260217);
        static::pin('claude-sonnet-4-6', ['claude-sonnet-4']);

        // Haiku family — 5.5 (2026-10-07) is the bare `haiku` target.
        static::register('claude-haiku-5-5', 'haiku', ['claude-haiku'], 20261007);
        static::pin('claude-haiku-5-5', ['haiku-5-5', 'haiku-5.5']);
        static::register('claude-haiku-4-5-20251001', 'haiku', [], 20251001);
        static::pin('claude-haiku-4-5-20251001', ['claude-haiku-4', 'claude-haiku-4.5', 'claude-haiku-4-5']);

        // ── OpenAI ───────────────────────────────────────────────

        // GPT-6.3 Astra (2026-12-11) is the frontier flagship and the bare
        // `gpt-6` / `astra` target. Sol / Terra / Luna are separate tiers.
        static::register('gpt-6.3-astra', 'gpt-6', ['gpt6', 'astra'], 20261211);
        static::pin('gpt-6.3-astra', ['gpt-6.3']);
        static::register('gpt-6.2-astra', 'gpt-6', [], 20261117);
        static::register('gpt-6-astra', 'gpt-6', [], 20260903);
        static::register('gpt-6.2-sol', 'gpt-sol', ['sol'], 20261117);
        static::pin('gpt-6.2-sol', ['gpt-6.2']);
        static::register('gpt-6.1-sol', 'gpt-sol', [], 20260929);
        static::pin('gpt-6.1-sol', ['gpt-6.1']);
        static::register('gpt-6-sol', 'gpt-sol', [], 20260922);
        static::register('gpt-6.1-terra', 'gpt-terra', ['terra'], 20261026);
        static::register('gpt-6-luna', 'gpt-luna', ['luna'], 20260922);
        static::register('gpt-5.6-sol', 'gpt-5.6', ['gpt5.6'], 20260709);

        // ── Meta (Muse) ───────────────────────────────────────────

        // Spark 1.3 stays the bare `muse` target (the agentic coding line);
        // Wonder (frontier, preview) and Ember (low cost) are asked for by name.
        static::register('muse-spark-1.3', 'muse-spark', [
            'muse', 'muse-spark', 'spark',
        ], 20260902);
        static::register('muse-spark-1.2', 'muse-spark', [], 20260701);
        static::register('muse-spark-1.1', 'muse-spark', [], 20260501);
        static::register('muse-wonder-1.0', 'muse-wonder', ['wonder'], 20261012);
        static::register('muse-ember-1.1', 'muse-ember', ['ember'], 20261208);
        static::register('muse-ember-1.0', 'muse-ember', [], 20261109);

        // ── Google Gemini ─────────────────────────────────────────

        // Gemini 4 Hydrogen (GA 2026-11-12) is Google's default
        // general-purpose model and the bare `gemini` alias target.
        static::register('gemini-4-hydrogen', 'gemini-4', ['gemini', 'hydrogen'], 20261112);
        static::register('gemini-4-neon', 'gemini-4-neon', ['neon'], 20261118);
        static::register('gemini-4-carbon', 'gemini-4-carbon', ['carbon'], 20261110);

        static::register('gemini-3.8-flash', 'gemini-flash', ['gemini-flash-latest'], 20260902);
        static::pin('gemini-3.8-flash', ['gemini-3.8']);
        static::register('gemini-3.6-flash', 'gemini-flash', [], 20260721);
        static::pin('gemini-3.6-flash', ['gemini-3.6']);
        static::register('gemini-3.5-flash-lite', 'gemini-flash-lite', [], 20260721);
        static::register('gemini-3.1-flash-lite', 'gemini-flash-lite', [], 20260507);

        static::register('gemini-3.1-pro-preview', 'gemini-pro', [], 20260219);
        static::pin('gemini-3.1-pro-preview', ['gemini-3.1-pro']);
    }
}
