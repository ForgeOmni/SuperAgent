<?php

declare(strict_types=1);

namespace SuperAgent\Providers;

/**
 * Single source of truth for model catalog + pricing across all providers.
 *
 * Resolution order (later sources override earlier ones):
 *   1. Bundled baseline — `resources/models.json` shipped with the package.
 *   2. User override    — `~/.superagent/models.json` (writable; managed by `superagent models update`).
 *   3. Remote URL       — fetched on demand by `refreshFromRemote()` or the CLI.
 *   4. Runtime overrides — `register()` / `loadFromFile()` (highest precedence).
 *
 * Consumers:
 *   - `CostCalculator::resolve()` — looks up per-model pricing.
 *   - `ModelResolver` — derives family → latest mapping from `family` / `date` / `aliases`.
 *   - `CommandRouter /model` — builds the interactive picker from `providers[*].models`.
 *
 * The user's request drove this abstraction: model lists / pricing change quickly,
 * and shipping a JSON file that can be refreshed without a package release keeps
 * the CLI usable in the face of a fast-moving model landscape.
 *
 * Schema versioning:
 *   - v1 (baseline) — each model has `id`, optional pricing/family/date/aliases/description.
 *   - v2 (additive) — adds optional `capabilities` and `regions` on model entries, and
 *     provider-level defaults under `providers[p].capabilities` / `providers[p].regions`
 *     that model entries inherit when they don't set their own. The loader accepts both
 *     versions transparently; `_meta.schema_version` is informational only.
 *     See `design/NATIVE_PROVIDERS_CN.md` §4.7 for the full v2 spec.
 */
class ModelCatalog
{
    /** @var array<string, mixed>|null Flat model-id → entry map (lazy). */
    private static ?array $byId = null;

    /** @var array<string, array<int, array<string, mixed>>>|null provider → models[] */
    private static ?array $byProvider = null;

    /** @var array<string, array<string, mixed>> Runtime register() overrides keyed by id. */
    private static array $overrides = [];

    /** Whether the built-in + user-override sources have been loaded. */
    private static bool $sourcesLoaded = false;

    /**
     * `_meta` of the last source ingested, so a host that stores money can
     * record which price list produced a number.
     *
     * @var array<string,mixed>
     *
     * @since 1.2.0
     */
    private static array $meta = [];

    /**
     * provider key => default model id, from `providers[p].default` of the
     * sources ingested so far (a later source wins).
     *
     * @var array<string,string>
     *
     * @since 1.2.6
     */
    private static array $defaults = [];

    /** @var array<string,string>|null Defaults of the bundled file alone (lazy). */
    private static ?array $bundledDefaults = null;

    /**
     * Registry keys that speak another wire to the same vendor's models and
     * so share that vendor's catalog block and default.
     *
     * @since 1.2.6
     */
    private const DEFAULT_OF = [
        'openai-responses' => 'openai',
        'qwen-native' => 'qwen',
        'qwen-anthropic' => 'qwen',
        'meta-responses' => 'meta',
    ];

    /**
     * Pricing + catalog entry for a specific model id.
     * Returns null if the model isn't known.
     *
     * @return array{id:string, provider?:string, family?:string, date?:int, input?:float, output?:float, description?:string, aliases?:array<int,string>}|null
     */
    /**
     * Which price list is in force: `schema_version`, `updated`, and whatever
     * else the source declared.
     *
     * A cost is derived data. Storing it without recording the list it came
     * from means a corrected price cannot be told apart from a billing bug
     * later, so anything that writes money should write this beside it.
     *
     * @return array<string,mixed>
     *
     * @since 1.2.0
     */
    public static function meta(): array
    {
        self::ensureLoaded();

        return self::$meta;
    }

    /**
     * A short identifier for the price list — schema version and date, or
     * `unknown` when the source declared neither.
     *
     * @since 1.2.0
     */
    public static function version(): string
    {
        $meta = self::meta();
        $schema = $meta['schema_version'] ?? null;
        $updated = $meta['updated'] ?? null;

        if ($schema === null && $updated === null) {
            return 'unknown';
        }

        return 'v' . ($schema ?? '?') . '@' . ($updated ?? '?');
    }

    public static function model(string $id): ?array
    {
        self::ensureLoaded();
        return self::$byId[$id] ?? null;
    }

    /**
     * Pricing row `['input' => ..., 'output' => ...]` per million tokens, or null.
     *
     * @return array{input: float, output: float}|null
     */
    public static function pricing(string $id): ?array
    {
        $entry = self::model($id);
        if ($entry === null || ! isset($entry['input'], $entry['output'])) {
            return null;
        }

        return ['input' => (float) $entry['input'], 'output' => (float) $entry['output']];
    }

    /**
     * Per-million prices that apply to one request, given its prompt size.
     *
     * Several models bill the whole request at a higher rate once the prompt
     * crosses a threshold (Haiku 5.5 above 100K, GPT-6.x above 272K, Grok 4.x
     * and Muse Ember 1.0 at 200K, MiniMax M3 above 512K). The catalog carries
     * that tier as `long_context: {above, input, output, cache_hit_input}`;
     * `$promptTokens` counts every input token, cache reads and writes included,
     * which is how the providers measure the threshold.
     *
     * @return array{input: float, output: float, cache_hit_input: ?float}|null
     *
     * @since 1.3.0
     */
    public static function pricingForPrompt(string $id, int $promptTokens): ?array
    {
        $entry = self::model($id);
        if ($entry === null || ! isset($entry['input'], $entry['output'])) {
            return null;
        }

        $prices = [
            'input' => (float) $entry['input'],
            'output' => (float) $entry['output'],
            'cache_hit_input' => isset($entry['cache_hit_input']) ? (float) $entry['cache_hit_input'] : null,
        ];

        $tier = $entry['long_context'] ?? null;
        if (is_array($tier) && isset($tier['above'], $tier['input'], $tier['output'])
            && $promptTokens > (int) $tier['above']) {
            $prices = [
                'input' => (float) $tier['input'],
                'output' => (float) $tier['output'],
                'cache_hit_input' => isset($tier['cache_hit_input']) ? (float) $tier['cache_hit_input'] : $prices['cache_hit_input'],
            ];
        }

        return $prices;
    }

    /**
     * All models for a given provider.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function modelsFor(string $provider): array
    {
        self::ensureLoaded();
        return self::$byProvider[$provider] ?? [];
    }

    /**
     * The model a provider uses when none is named: `providers[p].default` of
     * the catalog. Every provider class reads its default here, so a host that
     * shows or stores "the default" asks the same place the SDK does instead
     * of copying a model id that goes stale on the next release.
     *
     * Accepts registry keys (`openai-responses`, `qwen-native`, …); null for a
     * provider the catalog has no default for (a local server such as
     * LM Studio, or an unknown key). A catalog loaded with `loadFromFile()`
     * that names no default for a provider keeps the bundled one.
     *
     * @since 1.2.6
     */
    public static function defaultFor(string $provider): ?string
    {
        self::ensureLoaded();
        $key = self::DEFAULT_OF[$provider] ?? $provider;

        return self::$defaults[$key] ?? self::bundledDefaults()[$key] ?? null;
    }

    /**
     * defaultFor() for a provider class that must have one: the bundled
     * catalog names a default for every provider it ships a class for, and a
     * test keeps it that way.
     *
     * @internal
     */
    public static function requireDefault(string $provider): string
    {
        return self::defaultFor($provider)
            ?? throw new \LogicException("The model catalog names no default model for provider '{$provider}'.");
    }

    /**
     * Every catalog provider's default model, keyed by catalog provider.
     *
     * @return array<string,string>
     *
     * @since 1.2.6
     */
    public static function defaults(): array
    {
        self::ensureLoaded();

        return self::$defaults + self::bundledDefaults();
    }

    /** @return array<string,string> */
    private static function bundledDefaults(): array
    {
        if (self::$bundledDefaults === null) {
            self::$bundledDefaults = [];
            $raw = is_readable(self::bundledPath()) ? file_get_contents(self::bundledPath()) : false;
            $data = $raw === false ? null : json_decode($raw, true);
            foreach ((is_array($data) ? ($data['providers'] ?? []) : []) as $key => $block) {
                if (is_array($block) && is_string($block['default'] ?? null) && $block['default'] !== '') {
                    self::$bundledDefaults[(string) $key] = $block['default'];
                }
            }
        }

        return self::$bundledDefaults;
    }

    /**
     * All registered provider keys.
     *
     * @return array<int, string>
     */
    public static function providers(): array
    {
        self::ensureLoaded();
        return array_keys(self::$byProvider ?? []);
    }

    /**
     * Full flat catalog (id → entry).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        self::ensureLoaded();
        return self::$byId ?? [];
    }

    /**
     * Deprecation info for a model id, or null if the model is current.
     *
     * Catalog entries can carry two optional fields:
     *
     *   - `deprecated_until` — ISO date (YYYY-MM-DD) the upstream provider
     *     will stop serving this id. After that date the model is unusable
     *     and the catalog entry should be removed in a release.
     *   - `replaced_by` — canonical id callers should switch to.
     *
     * Returns `['deprecated_until' => ..., 'replaced_by' => ..., 'days_left' => ...]`
     * or null when the model is current. `days_left` is negative when the
     * deprecation window has already lapsed (the API may still respond, may
     * not — depends on the provider's grace policy). Callers use this to
     * emit one-time warnings at provider load.
     *
     * @return array{deprecated_until: string, replaced_by: ?string, days_left: int}|null
     */
    public static function deprecation(string $id): ?array
    {
        $entry = self::model($id);
        if ($entry === null || empty($entry['deprecated_until'])) {
            return null;
        }
        $until = (string) $entry['deprecated_until'];
        $untilTs = strtotime($until . ' UTC');
        if ($untilTs === false) {
            return null;
        }
        return [
            'deprecated_until' => $until,
            'replaced_by'      => isset($entry['replaced_by']) ? (string) $entry['replaced_by'] : null,
            'days_left'        => (int) floor(($untilTs - time()) / 86400),
        ];
    }

    /**
     * Capabilities for a given model id.
     *
     * Resolution order:
     *   1. Explicit `capabilities` on the model entry (schema v2).
     *   2. Provider-level `capabilities` default (schema v2, merged in at ingest time).
     *   3. `ProviderRegistry::getCapabilities(<provider>)` — hard-coded per-provider map
     *      kept for backward compatibility with v1 catalogs that pre-date schema v2.
     *
     * Returns an empty array when nothing is known. The shape is intentionally
     * loose — callers should treat missing keys as "unknown/unsupported".
     *
     * @return array<string, mixed>
     */
    public static function capabilitiesFor(string $id): array
    {
        $entry = self::model($id);
        if ($entry === null) {
            return [];
        }

        if (isset($entry['capabilities']) && is_array($entry['capabilities'])) {
            return $entry['capabilities'];
        }

        $provider = $entry['provider'] ?? null;
        if (! is_string($provider) || $provider === '') {
            return [];
        }

        return ProviderRegistry::getCapabilities($provider);
    }

    /**
     * Regions a given model is available in (schema v2). Empty array means the
     * model makes no claim about regions — callers should treat it as "default /
     * single region" and not filter.
     *
     * @return array<int, string>
     */
    public static function regionsFor(string $id): array
    {
        $entry = self::model($id);
        if ($entry === null) {
            return [];
        }
        $regions = $entry['regions'] ?? [];
        if (! is_array($regions)) {
            return [];
        }
        return array_values(array_filter(array_map('strval', $regions), static fn ($r) => $r !== ''));
    }

    /**
     * Resolve an alias or family shorthand to a canonical model id.
     * Finds the newest entry whose `family` or `aliases` matches (case-insensitive).
     */
    public static function resolveAlias(string $alias): ?string
    {
        self::ensureLoaded();
        $key = strtolower(trim($alias));
        if ($key === '') {
            return null;
        }

        $best = null;
        $bestDate = -1;
        foreach (self::$byId ?? [] as $id => $entry) {
            $family = strtolower((string) ($entry['family'] ?? ''));
            $aliases = array_map('strtolower', $entry['aliases'] ?? []);
            if ($family === $key || in_array($key, $aliases, true)) {
                $date = (int) ($entry['date'] ?? 0);
                if ($date >= $bestDate) {
                    $best = $id;
                    $bestDate = $date;
                }
            }
        }

        return $best;
    }

    /**
     * Register or override a single model row at runtime (highest precedence).
     *
     * @param array{input?:float, output?:float, family?:string, date?:int|string, aliases?:array<int,string>, description?:string, provider?:string} $entry
     */
    public static function register(string $id, array $entry): void
    {
        $entry['id'] = $id;
        if (isset($entry['date']) && is_string($entry['date'])) {
            $entry['date'] = (int) $entry['date'];
        }
        self::$overrides[$id] = $entry;
        self::invalidate();
    }

    /**
     * Replace the entire catalog from a JSON file — same schema as `resources/models.json`.
     * Clears bundled/user sources for the remainder of the process; subsequent `register()`
     * calls still apply on top.
     *
     * @throws \RuntimeException when the file is missing or not valid JSON.
     */
    public static function loadFromFile(string $path): void
    {
        if (! is_readable($path)) {
            throw new \RuntimeException("Model catalog file not readable: {$path}");
        }

        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new \RuntimeException("Failed to read model catalog: {$path}");
        }

        $data = json_decode($raw, true);
        if (! is_array($data) || ! isset($data['providers']) || ! is_array($data['providers'])) {
            throw new \RuntimeException("Invalid model catalog format: {$path}");
        }

        self::invalidate();
        self::$sourcesLoaded = true;
        self::ingest($data);
    }

    /**
     * Fetch remote JSON (schema matches `resources/models.json`), validate, write to
     * `~/.superagent/models.json`, and reload. Returns the number of models loaded.
     *
     * @throws \RuntimeException on network / validation / filesystem failure.
     */
    public static function refreshFromRemote(?string $url = null, int $timeoutSeconds = 20): int
    {
        $url ??= self::remoteUrl();
        if ($url === null || $url === '') {
            throw new \RuntimeException(
                'No remote URL configured. Set SUPERAGENT_MODELS_URL or pass a url explicitly.'
            );
        }

        $ctx = stream_context_create([
            'http' => ['timeout' => $timeoutSeconds, 'user_agent' => 'SuperAgent-ModelCatalog/1'],
            'https' => ['timeout' => $timeoutSeconds, 'user_agent' => 'SuperAgent-ModelCatalog/1'],
        ]);

        $raw = @file_get_contents($url, false, $ctx);
        if ($raw === false) {
            throw new \RuntimeException("Failed to fetch models from: {$url}");
        }

        $data = json_decode($raw, true);
        if (! is_array($data) || ! isset($data['providers']) || ! is_array($data['providers'])) {
            throw new \RuntimeException("Remote response is not a valid model catalog: {$url}");
        }

        // Persist to the user override path atomically (temp + rename).
        $path = self::userOverridePath();
        $dir = dirname($path);
        if (! is_dir($dir)) {
            if (! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
                throw new \RuntimeException("Failed to create directory: {$dir}");
            }
        }
        $tmp = $path . '.tmp';
        if (file_put_contents($tmp, $raw) === false) {
            throw new \RuntimeException("Failed to write temp catalog: {$tmp}");
        }
        if (! rename($tmp, $path)) {
            @unlink($tmp);
            throw new \RuntimeException("Failed to promote temp catalog: {$path}");
        }
        @chmod($path, 0644);

        self::invalidate();
        self::ensureLoaded();

        $count = 0;
        foreach ($data['providers'] as $entries) {
            $count += count($entries['models'] ?? []);
        }
        return $count;
    }

    /**
     * True when the user override file is older than `$maxAgeSeconds` (default 7 days)
     * — or missing entirely. Used by the CLI to hint at running `models update`.
     */
    public static function isStale(int $maxAgeSeconds = 604800): bool
    {
        $mtime = self::userOverrideMtime();
        if ($mtime === null) {
            return true;
        }
        return (time() - $mtime) > $maxAgeSeconds;
    }

    /**
     * Opt-in auto-refresh. Runs a single network call when:
     *   - SUPERAGENT_MODELS_AUTO_UPDATE env var is truthy ("1" / "true"), AND
     *   - SUPERAGENT_MODELS_URL is set, AND
     *   - the local catalog is stale per `isStale()`.
     *
     * Failures are swallowed so a dead remote never blocks CLI startup. Callers
     * should invoke this at most once per process.
     */
    public static function maybeAutoUpdate(int $timeoutSeconds = 5): bool
    {
        $flag = strtolower((string) getenv('SUPERAGENT_MODELS_AUTO_UPDATE'));
        if (! in_array($flag, ['1', 'true', 'yes', 'on'], true)) {
            return false;
        }
        if (self::remoteUrl() === null) {
            return false;
        }
        if (! self::isStale()) {
            return false;
        }
        try {
            self::refreshFromRemote(null, $timeoutSeconds);
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Delete the user override file so subsequent loads use only the bundled catalog.
     */
    public static function resetUserOverride(): bool
    {
        $path = self::userOverridePath();
        if (! file_exists($path)) {
            return false;
        }
        self::invalidate();
        return @unlink($path);
    }

    /**
     * Mtime of the user override file (for `models status`), or null if absent.
     */
    public static function userOverrideMtime(): ?int
    {
        $path = self::userOverridePath();
        if (! file_exists($path)) {
            return null;
        }
        $t = @filemtime($path);
        return $t === false ? null : $t;
    }

    public static function userOverridePath(): string
    {
        $home = getenv('HOME') ?: getenv('USERPROFILE') ?: sys_get_temp_dir();
        return rtrim($home, '/\\') . '/.superagent/models.json';
    }

    public static function bundledPath(): string
    {
        return dirname(__DIR__, 2) . '/resources/models.json';
    }

    public static function remoteUrl(): ?string
    {
        $url = getenv('SUPERAGENT_MODELS_URL');
        return $url === false || $url === '' ? null : $url;
    }

    /**
     * Drop cached state so the next consumer call re-reads sources.
     * Primarily for tests, but also triggered after any write.
     */
    public static function invalidate(): void
    {
        self::$byId = null;
        self::$byProvider = null;
        self::$defaults = [];
        self::$sourcesLoaded = false;
    }

    /**
     * Drop runtime `register()` overrides. Primarily for test isolation — production
     * callers rarely need this because overrides are meant to live for the process.
     */
    public static function clearOverrides(): void
    {
        self::$overrides = [];
        self::invalidate();
    }

    // ── Internal loading ──────────────────────────────────────────

    private static function ensureLoaded(): void
    {
        if (self::$byId !== null) {
            return;
        }
        self::$byId = [];
        self::$byProvider = [];

        if (! self::$sourcesLoaded) {
            $bundled = self::bundledPath();
            if (is_readable($bundled)) {
                $raw = file_get_contents($bundled);
                $data = $raw === false ? null : json_decode($raw, true);
                if (is_array($data)) {
                    self::ingest($data);
                }
            }

            $override = self::userOverridePath();
            if (is_readable($override)) {
                $raw = file_get_contents($override);
                $data = $raw === false ? null : json_decode($raw, true);
                if (is_array($data)) {
                    self::ingest($data);
                }
            }

            // Per-provider live cache overlay — populated by
            // ModelCatalogRefresher on `superagent models refresh`. Runs
            // AFTER the user override so a fresh live pull wins over an
            // aging manual file, but BEFORE runtime overrides so test
            // fixtures and `register()` calls still take precedence.
            self::overlayRefresherCache();

            self::$sourcesLoaded = true;
        }

        // Apply runtime overrides last so they take precedence over file sources.
        foreach (self::$overrides as $id => $entry) {
            self::insert($id, $entry);
        }
    }

    /**
     * Merge per-provider live cache files (`~/.superagent/models-cache/<p>.json`)
     * into the in-memory catalog. Each cached entry adds or replaces the
     * matching id for its provider; existing capability / pricing rows
     * from the bundled catalog are kept unless the refresher carries a
     * new value for the same key (kimi-cli's add/update semantics).
     */
    private static function overlayRefresherCache(): void
    {
        foreach (ModelCatalogRefresher::supportedProviders() as $provider) {
            $models = ModelCatalogRefresher::readCache($provider);
            if ($models === []) {
                continue;
            }
            foreach ($models as $model) {
                if (! isset($model['id'])) {
                    continue;
                }
                $id = (string) $model['id'];
                $existing = self::$byId[$id] ?? [];
                // Stable fields from the cache win (context_length,
                // display_name); pricing/description/aliases fall back
                // to the bundled entry when the cache doesn't carry
                // them (which is normal — `/models` rarely lists price).
                $merged = array_merge(
                    ['provider' => $provider],
                    $existing,
                    array_filter(
                        $model,
                        static fn ($v, $k) => $k !== '_raw' && $v !== null,
                        ARRAY_FILTER_USE_BOTH,
                    ),
                );
                self::insert($id, $merged);
            }
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function ingest(array $data): void
    {
        if (isset($data['_meta']) && is_array($data['_meta'])) {
            // A user override is ingested after the bundled file, so its
            // metadata is what describes the prices actually in force.
            self::$meta = $data['_meta'] + self::$meta;
        }

        $providers = $data['providers'] ?? [];
        if (! is_array($providers)) {
            return;
        }
        foreach ($providers as $providerKey => $providerBlock) {
            if (is_array($providerBlock) && is_string($providerBlock['default'] ?? null) && $providerBlock['default'] !== '') {
                self::$defaults[(string) $providerKey] = $providerBlock['default'];
            }
            $models = $providerBlock['models'] ?? [];
            if (! is_array($models)) {
                continue;
            }

            // Schema v2: provider-level defaults for `capabilities` and `regions`
            // apply to every model in this block unless the model overrides them.
            $providerDefaults = [];
            if (isset($providerBlock['capabilities']) && is_array($providerBlock['capabilities'])) {
                $providerDefaults['capabilities'] = $providerBlock['capabilities'];
            }
            if (isset($providerBlock['regions']) && is_array($providerBlock['regions'])) {
                $providerDefaults['regions'] = $providerBlock['regions'];
            }

            foreach ($models as $model) {
                if (! is_array($model) || ! isset($model['id'])) {
                    continue;
                }
                $model['provider'] = (string) $providerKey;
                if (isset($model['date']) && is_string($model['date'])) {
                    $model['date'] = (int) $model['date'];
                }

                // Model-level capabilities/regions win; otherwise inherit from provider block.
                if (isset($providerDefaults['capabilities']) && ! isset($model['capabilities'])) {
                    $model['capabilities'] = $providerDefaults['capabilities'];
                }
                if (isset($providerDefaults['regions']) && ! isset($model['regions'])) {
                    $model['regions'] = $providerDefaults['regions'];
                }

                self::insert((string) $model['id'], $model);
            }
        }
    }

    /**
     * @param array<string, mixed> $entry
     */
    private static function insert(string $id, array $entry): void
    {
        $entry['id'] = $id;
        self::$byId[$id] = array_merge(self::$byId[$id] ?? [], $entry);

        $provider = (string) ($entry['provider'] ?? 'unknown');
        self::$byProvider[$provider] ??= [];

        // Replace existing entry with the same id (from an earlier source).
        $replaced = false;
        foreach (self::$byProvider[$provider] as $i => $existing) {
            if (($existing['id'] ?? null) === $id) {
                self::$byProvider[$provider][$i] = self::$byId[$id];
                $replaced = true;
                break;
            }
        }
        if (! $replaced) {
            self::$byProvider[$provider][] = self::$byId[$id];
        }
    }
}
