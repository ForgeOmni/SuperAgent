<?php

declare(strict_types=1);

namespace SuperAgent\Providers;

use SuperAgent\Thinking\ThinkingConfig;
use SuperAgent\Tools\Tool;

/**
 * What a Claude model accepts on the Messages wire, and the request shaping
 * that follows from it. Shared by AnthropicProvider (Claude API, and any
 * Anthropic-wire gateway) and BedrockProvider (`bedrock-runtime` InvokeModel,
 * same body).
 *
 * Every rule reads the model's `capabilities` in resources/models.json first
 * (`no_forced_tool_choice`, `no_sampling_params`, `no_prefill`,
 * `thinking_always_on`, `thinking_between_tools`,
 * `thinking_disable_up_to_effort`, `default_effort`, `fast_mode`,
 * `thinking_binding`, `thinking_display_updates`, `computer_tool`, ...) and
 * falls back to a version rule for the current families, so a snapshot the
 * catalog does not know yet still gets the right request. Restrictions are
 * OR-ed (catalog says so, or the family rule says so); features take the
 * catalog value when it is present.
 *
 * Model ids are canonicalised first, so a Bedrock inference-profile id
 * (`global.anthropic.claude-opus-5-5`, `anthropic.claude-opus-4-6-v1`), a
 * Vertex id (`claude-haiku-4-5@20251001`) or a `[1m]` suffix map onto the
 * first-party rules. Anything that is not a Claude model (DeepSeek, Qwen on
 * the Anthropic wire, ...) gets no restriction and no Claude-only feature.
 *
 * @since 1.3.0
 */
final class ClaudeModelRules
{
    public const PLATFORM_ANTHROPIC = 'anthropic';
    public const PLATFORM_BEDROCK = 'bedrock';
    public const PLATFORM_VERTEX = 'vertex';

    /** `thinking.display: "updates"` (between-tool progress notes). */
    public const BETA_THINKING_DISPLAY_UPDATES = 'thinking-display-updates-2026-08-18';

    /** `thinking.block_binding.prefix_mismatch_behavior`. */
    public const BETA_THINKING_BINDING = 'thinking-binding-controls-2026-08-01';

    /** Fast mode on Opus 5 is a research preview behind this beta; Opus 5.5 / Fable 5.2 need none. */
    public const BETA_FAST_MODE_PREVIEW = 'fast-mode-2026-02-01';

    public const BETA_COMPUTER_USE_20251124 = 'computer-use-2025-11-24';
    public const BETA_COMPUTER_USE_20250124 = 'computer-use-2025-01-24';

    public const COMPUTER_TOOLSET = 'computer_toolset_20260801';
    public const COMPUTER_TOOL_20251124 = 'computer_20251124';
    public const COMPUTER_TOOL_20250124 = 'computer_20250124';

    /** From this `anthropic-version` on, temperature / top_p / top_k are a 400 on every model. */
    public const API_VERSION_WITHOUT_SAMPLING = '2026-10-21';

    public const EFFORT_LEVELS = ['low', 'medium', 'high', 'xhigh', 'max'];

    public const THINKING_DISPLAYS = ['summarized', 'omitted', 'updates'];

    private const FAMILIES = ['opus', 'sonnet', 'haiku', 'fable', 'mythos'];

    // ── identity ───────────────────────────────────────────────────

    /**
     * The first-party id behind a platform id: strips Vertex resource paths
     * and `@date`, Bedrock region prefixes (`global.` / `us.` / `eu.` / `jp.`
     * / `au.` / `apac.`), the `anthropic.` vendor prefix, `-vN[:M]` suffixes
     * and a `[1m]` context marker.
     */
    public static function canonicalId(string $model): string
    {
        $m = strtolower(trim($model));
        $m = (string) preg_replace('~^.*/models/~', '', $m);
        $m = (string) preg_replace('~\[1m\]$~', '', $m);
        $m = (string) preg_replace('~^(?:global|us|eu|jp|au|apac|us-gov)\.~', '', $m);
        $m = (string) preg_replace('~^anthropic\.~', '', $m);
        $m = (string) preg_replace('~-v\d+(?::\d+)?$~', '', $m);
        $m = (string) preg_replace('~@\d{8}$~', '', $m);

        return $m;
    }

    /**
     * Family and version of a Claude model, or null for anything else
     * (including the retired `claude-3-*` naming).
     *
     * @return array{family: string, major: int, minor: int, version: int}|null
     */
    public static function parse(string $model): ?array
    {
        foreach (self::candidates($model) as $id) {
            if (preg_match('~^(?:claude-)?(opus|sonnet|haiku|fable|mythos)-(\d+)(?:[-.](\d{1,2})(?!\d))?(?!\d)~', $id, $m)) {
                $major = (int) $m[2];
                $minor = isset($m[3]) && $m[3] !== '' ? (int) $m[3] : 0;

                return [
                    'family' => $m[1] === 'mythos' ? 'fable' : $m[1],
                    'major' => $major,
                    'minor' => $minor,
                    'version' => $major * 100 + $minor,
                ];
            }
        }

        return null;
    }

    public static function isClaude(string $model): bool
    {
        return self::parse($model) !== null;
    }

    /**
     * The model's catalog `capabilities`, looked up under its first-party id
     * (Bedrock entries carry none of their own).
     *
     * @return array<string, mixed>
     */
    public static function capabilities(string $model): array
    {
        try {
            foreach (self::candidates($model) as $id) {
                $entry = ModelCatalog::model($id);
                if ($entry === null) {
                    $resolved = ModelCatalog::resolveAlias($id);
                    $entry = $resolved !== null ? ModelCatalog::model($resolved) : null;
                }
                // First-party entries only: Bedrock rows carry no capabilities
                // of their own, and other providers' models are not Claude.
                if ($entry !== null && ($entry['provider'] ?? null) === 'anthropic') {
                    return is_array($entry['capabilities'] ?? null) ? $entry['capabilities'] : [];
                }
            }
        } catch (\Throwable) {
            // A broken catalog must not break request building — fall back to the family rules.
        }

        return [];
    }

    // ── rules ──────────────────────────────────────────────────────

    public static function supportsThinking(string $model): bool
    {
        $p = self::parse($model);

        return (bool) (self::cap($model, 'thinking') ?? ($p !== null && $p['version'] >= 400));
    }

    /**
     * `thinking: {type: adaptive}` surface (no `budget_tokens`): Opus / Sonnet
     * 4.6+, Haiku 5.5+, every Fable / Mythos.
     */
    public static function supportsAdaptiveThinking(string $model): bool
    {
        $p = self::parse($model);
        $fallback = $p !== null && match ($p['family']) {
            'fable' => true,
            'haiku' => $p['version'] >= 505,
            default => $p['version'] >= 406,
        };

        return (bool) (self::cap($model, 'adaptive_thinking') ?? $fallback);
    }

    /** `output_config.effort`: Opus 4.5+, Sonnet 4.6+, Haiku 5.5+, Fable. */
    public static function supportsEffort(string $model): bool
    {
        $p = self::parse($model);
        $fallback = $p !== null && match ($p['family']) {
            'fable' => true,
            'opus' => $p['version'] >= 405,
            'sonnet' => $p['version'] >= 406,
            'haiku' => $p['version'] >= 505,
            default => false,
        };

        return (bool) (self::cap($model, 'effort_control') ?? $fallback);
    }

    /** temperature / top_p / top_k are a 400 (Opus 4.7+, Sonnet 5+, Haiku 5.5+, Fable). */
    public static function rejectsSamplingParams(string $model, ?string $apiVersion = null): bool
    {
        if (! self::isClaude($model)) {
            return false;
        }
        if ($apiVersion !== null && strcmp($apiVersion, self::API_VERSION_WITHOUT_SAMPLING) >= 0) {
            return true;
        }

        return self::flag($model, 'no_sampling_params', static fn (array $p): bool => match ($p['family']) {
            'fable' => true,
            'opus' => $p['version'] >= 407,
            'sonnet' => $p['version'] >= 500,
            'haiku' => $p['version'] >= 505,
            default => false,
        });
    }

    /** A trailing assistant prefill is a 400 (the 4.6+ adaptive generation). */
    public static function rejectsPrefill(string $model): bool
    {
        return self::flag($model, 'no_prefill', static fn (array $p): bool => match ($p['family']) {
            'fable' => true,
            'haiku' => $p['version'] >= 505,
            default => $p['version'] >= 406,
        });
    }

    /** `tool_choice` any / tool is a 400 (Fable 5.1+, Opus 5.5+, Sonnet 5.5+; Haiku 5.5 still accepts it). */
    public static function rejectsForcedToolChoice(string $model): bool
    {
        return self::flag($model, 'no_forced_tool_choice', static fn (array $p): bool => match ($p['family']) {
            'fable' => $p['version'] >= 501,
            'opus', 'sonnet' => $p['version'] >= 505,
            default => false,
        });
    }

    /** Thinking cannot be turned off at all (`disabled` is a 400): Fable, Opus 5.5+. */
    public static function thinkingAlwaysOn(string $model): bool
    {
        return self::flag($model, 'thinking_always_on', static fn (array $p): bool => match ($p['family']) {
            'fable' => true,
            'opus' => $p['version'] >= 505,
            default => false,
        });
    }

    /**
     * Omitting `thinking` runs adaptive thinking (Claude 5 generation). On
     * Opus 4.x / Sonnet 4.6 / Haiku 4.5, omitting it means no thinking.
     */
    public static function thinkingOnByDefault(string $model): bool
    {
        if (self::thinkingAlwaysOn($model)) {
            return true;
        }
        $p = self::parse($model);

        return $p !== null && match ($p['family']) {
            'haiku' => $p['version'] >= 505,
            default => $p['version'] >= 500,
        };
    }

    /** `thinking: {type: between_tools}` (Sonnet 5.5): the only way to turn up-front thinking off there. */
    public static function supportsBetweenTools(string $model): bool
    {
        return self::flag($model, 'thinking_between_tools', static fn (array $p): bool => $p['family'] === 'sonnet' && $p['version'] >= 505);
    }

    /**
     * Highest effort at which `{type: disabled}` is accepted (Opus 5 and
     * Haiku 5.5: `high`), or null when there is no effort limit.
     */
    public static function thinkingDisableMaxEffort(string $model): ?string
    {
        $cap = self::cap($model, 'thinking_disable_up_to_effort');
        if (is_string($cap) && in_array($cap, self::EFFORT_LEVELS, true)) {
            return $cap;
        }
        $p = self::parse($model);
        if ($p === null) {
            return null;
        }

        return match (true) {
            $p['family'] === 'opus' && $p['version'] >= 500 && $p['version'] < 505 => 'high',
            $p['family'] === 'haiku' && $p['version'] >= 505 => 'high',
            default => null,
        };
    }

    /** The effort the server uses when none is sent. */
    public static function defaultEffort(string $model): string
    {
        $cap = self::cap($model, 'default_effort');
        if (is_string($cap) && in_array($cap, self::EFFORT_LEVELS, true)) {
            return $cap;
        }
        $p = self::parse($model);

        return $p !== null && in_array($p['family'], ['opus', 'haiku'], true) && $p['version'] >= 505
            ? 'medium'
            : 'high';
    }

    /**
     * `speed: "fast"` on the Claude API: Opus 5.5, Fable / Mythos 5.2 (GA, no
     * beta) and Opus 5 (research preview, BETA_FAST_MODE_PREVIEW). Removed on
     * Opus 4.x — `speed` there is an error — and not offered on Bedrock.
     */
    public static function supportsFastMode(string $model, string $platform = self::PLATFORM_ANTHROPIC): bool
    {
        if ($platform === self::PLATFORM_BEDROCK) {
            return false;
        }
        $p = self::parse($model);
        if ($p === null || $p['major'] < 5) {
            return false;
        }

        return (bool) (self::cap($model, 'fast_mode') ?? match ($p['family']) {
            'opus' => true,
            'fable' => $p['version'] >= 502,
            default => false,
        });
    }

    public static function fastModeNeedsPreviewBeta(string $model): bool
    {
        $p = self::parse($model);

        return $p !== null && $p['family'] === 'opus' && $p['version'] >= 500 && $p['version'] < 505;
    }

    /**
     * Thinking blocks bound to the model and conversation (preserved
     * thinking): `thinking.block_binding` is accepted.
     */
    public static function bindsThinkingBlocks(string $model): bool
    {
        if (! empty(self::cap($model, 'preserved_thinking'))) {
            return true;
        }

        return self::flag($model, 'thinking_binding', static fn (array $p): bool => match ($p['family']) {
            'fable' => $p['version'] >= 501,
            default => $p['version'] >= 505,
        });
    }

    /** `thinking.display: "updates"` (beta). */
    public static function supportsDisplayUpdates(string $model): bool
    {
        $p = self::parse($model);
        $fallback = $p !== null && match ($p['family']) {
            'fable' => true,
            'opus', 'sonnet' => $p['version'] >= 505,
            default => false,
        };

        return (bool) (self::cap($model, 'thinking_display_updates') ?? $fallback);
    }

    /**
     * The computer-use tool version a model accepts on a platform. On the
     * Claude API (and Vertex), the Claude 5.5 generation and Fable 5.2 accept
     * only the toolset; Bedrock still takes `computer_20251124` from them.
     */
    public static function computerToolType(string $model, string $platform = self::PLATFORM_ANTHROPIC): string
    {
        $p = self::parse($model);
        $legacy = $p !== null && $p['family'] === 'haiku' && $p['version'] < 505
            ? self::COMPUTER_TOOL_20250124
            : self::COMPUTER_TOOL_20251124;

        if ($platform === self::PLATFORM_BEDROCK) {
            // Haiku 5.5 rejects computer_20250124 everywhere and AWS has not
            // documented the Bedrock exception for it — use what the catalog says.
            if ($p !== null && $p['family'] === 'haiku' && $p['version'] >= 505) {
                $cap = self::cap($model, 'computer_tool');

                return is_string($cap) && $cap !== '' ? $cap : self::COMPUTER_TOOLSET;
            }

            return $legacy;
        }

        $cap = self::cap($model, 'computer_tool');
        if (is_string($cap) && $cap !== '') {
            return $cap;
        }
        if ($p !== null && ($p['family'] === 'fable' ? $p['version'] >= 502 : $p['version'] >= 505)) {
            return self::COMPUTER_TOOLSET;
        }

        return $legacy;
    }

    /** True when `$effort` is at or below `$limit` on the low…max dial. */
    public static function effortAtMost(string $effort, string $limit): bool
    {
        $e = array_search($effort, self::EFFORT_LEVELS, true);
        $l = array_search($limit, self::EFFORT_LEVELS, true);

        return $e !== false && $l !== false && $e <= $l;
    }

    /** Caller spelling → API effort level, or null. */
    public static function normalizeEffort(?string $effort): ?string
    {
        if ($effort === null) {
            return null;
        }

        return match (strtolower(trim($effort))) {
            'low', 'minimal' => 'low',
            'medium', 'mid' => 'medium',
            'high' => 'high',
            'xhigh' => 'xhigh',
            'max', 'highest' => 'max',
            default => null,
        };
    }

    /**
     * `output_config.effort` for a model, or [] when the model has no effort
     * dial or the level is unknown. `xhigh` arrived with Opus 4.7, so it
     * becomes `high` on Opus / Sonnet 4.6.
     *
     * @return array<string, mixed>
     */
    public static function effortFragment(string $model, string $effort): array
    {
        if (! self::supportsEffort($model)) {
            return [];
        }
        $level = self::normalizeEffort($effort);
        if ($level === null) {
            return [];
        }
        $p = self::parse($model);
        if ($level === 'xhigh' && $p !== null && in_array($p['family'], ['opus', 'sonnet'], true) && $p['version'] < 407) {
            $level = 'high';
        }

        return ['output_config' => ['effort' => $level]];
    }

    // ── request shaping ────────────────────────────────────────────

    /**
     * Apply caller options to a Messages body that already carries
     * `messages`, `max_tokens` and (optionally) `tools`, following the rules
     * of `$model`.
     *
     * Options read: tool_choice, temperature, top_p, top_k, stop_sequences,
     * metadata, assistant_prefill, thinking (ThinkingConfig),
     * thinking_budget_tokens, thinking_display, thinking_block_binding,
     * reasoning_effort, speed, computer_use.
     *
     * `$effortFragment` (effort string → body fragment) lets a provider for
     * a non-Claude model on this wire map its own effort dial.
     *
     * @param  array<string, mixed> $body
     * @param  array<string, mixed> $options
     * @return array<string, mixed>
     */
    public static function shapeRequest(
        array $body,
        string $model,
        array $options,
        string $platform = self::PLATFORM_ANTHROPIC,
        ?string $apiVersion = null,
        ?\Closure $effortFragment = null,
    ): array {
        $claude = self::isClaude($model);

        // Forced tool use is a 400 on Fable 5.1+, Opus 5.5 and Sonnet 5.5
        // (count_tokens and Batches too): downgrade any / tool to auto.
        if (! empty($body['tools']) && isset($options['tool_choice']) && is_array($options['tool_choice'])) {
            $choice = $options['tool_choice'];
            $type = strtolower((string) ($choice['type'] ?? ''));
            if (in_array($type, ['any', 'tool'], true) && self::rejectsForcedToolChoice($model)) {
                $choice = ['type' => 'auto'];
            }
            $body['tool_choice'] = $choice;
        }

        $passthrough = ['stop_sequences'];
        if ($platform !== self::PLATFORM_BEDROCK) {
            $passthrough[] = 'metadata';
        }
        if (! self::rejectsSamplingParams($model, $apiVersion)) {
            array_unshift($passthrough, 'temperature', 'top_p', 'top_k');
        }
        foreach ($passthrough as $key) {
            if (isset($options[$key])) {
                $body[$key] = $options[$key];
            }
        }

        if (isset($options['assistant_prefill'])
            && is_string($options['assistant_prefill'])
            && ! self::rejectsPrefill($model)) {
            $body['messages'][] = ['role' => 'assistant', 'content' => $options['assistant_prefill']];
        }

        $effort = isset($options['reasoning_effort']) && is_string($options['reasoning_effort'])
            ? self::normalizeEffort($options['reasoning_effort'])
            : null;

        $thinkingConfig = $options['thinking'] ?? null;
        if ($thinkingConfig instanceof ThinkingConfig) {
            $param = $thinkingConfig->toApiParameter($model, $effort);
            if ($param !== null) {
                $body['thinking'] = $param;
            }
        } elseif (isset($options['thinking_budget_tokens']) && (int) $options['thinking_budget_tokens'] > 0) {
            if (self::supportsAdaptiveThinking($model)) {
                // budget_tokens is a 400 on the adaptive generation.
                $body['thinking'] = ['type' => 'adaptive'];
            } elseif (self::supportsThinking($model)) {
                $body['thinking'] = ['type' => 'enabled', 'budget_tokens' => (int) $options['thinking_budget_tokens']];
            }
        }

        $body = self::applyThinkingOptions($body, $model, $options);

        if (isset($body['thinking']) && ($body['thinking']['type'] ?? '') !== 'disabled') {
            // Extended thinking is incompatible with temperature / top_k.
            unset($body['temperature'], $body['top_k']);
        }

        if (isset($options['reasoning_effort']) && is_string($options['reasoning_effort'])) {
            $fragment = $effortFragment !== null
                ? $effortFragment($options['reasoning_effort'])
                : self::effortFragment($model, $options['reasoning_effort']);
            foreach ($fragment as $k => $v) {
                $body[$k] = is_array($v) && is_array($body[$k] ?? null) ? array_merge($body[$k], $v) : $v;
            }
        }

        if (($options['speed'] ?? null) === 'fast' && $claude && self::supportsFastMode($model, $platform)) {
            $body['speed'] = 'fast';
        }

        if (! empty($options['computer_use']) && $claude) {
            $body['tools'] = array_merge(
                is_array($body['tools'] ?? null) ? $body['tools'] : [],
                [self::computerToolDefinition($model, $platform, is_array($options['computer_use']) ? $options['computer_use'] : [])],
            );
        }

        return $body;
    }

    /**
     * `thinking_display` (summarized | omitted | updates) and
     * `thinking_block_binding` (e.g. `drop_block`) options, folded into the
     * body's thinking param. A model that thinks by default gets an explicit
     * `{type: adaptive}` to carry them; `between_tools` takes no other field.
     *
     * @param  array<string, mixed> $body
     * @param  array<string, mixed> $options
     * @return array<string, mixed>
     */
    private static function applyThinkingOptions(array $body, string $model, array $options): array
    {
        $display = isset($options['thinking_display']) && is_string($options['thinking_display'])
            ? strtolower($options['thinking_display'])
            : null;
        $binding = isset($options['thinking_block_binding']) && is_string($options['thinking_block_binding'])
            ? $options['thinking_block_binding']
            : null;
        if ($display === null && $binding === null) {
            return $body;
        }
        if (! isset($body['thinking'])) {
            if (! self::thinkingOnByDefault($model)) {
                return $body;
            }
            $body['thinking'] = ['type' => 'adaptive'];
        }
        if (($body['thinking']['type'] ?? '') !== 'adaptive') {
            return $body;
        }

        if ($display !== null) {
            $body['thinking'] = self::withDisplay($body['thinking'], $model, $display);
        }
        if ($binding !== null) {
            $body['thinking'] = self::withBlockBinding($body['thinking'], $model, $binding);
        }

        return $body;
    }

    /**
     * @param  array<string, mixed> $thinking
     * @return array<string, mixed>
     */
    public static function withDisplay(array $thinking, string $model, string $display): array
    {
        if (! in_array($display, self::THINKING_DISPLAYS, true) || ! self::supportsAdaptiveThinking($model)) {
            return $thinking;
        }
        if ($display === 'updates' && ! self::supportsDisplayUpdates($model)) {
            // Same visibility as `omitted`, minus the progress notes.
            $display = 'omitted';
        }
        $thinking['display'] = $display;

        return $thinking;
    }

    /**
     * @param  array<string, mixed> $thinking
     * @return array<string, mixed>
     */
    public static function withBlockBinding(array $thinking, string $model, string $prefixMismatchBehavior): array
    {
        if ($prefixMismatchBehavior === '' || ! self::bindsThinkingBlocks($model)) {
            return $thinking;
        }
        $thinking['block_binding'] = ['prefix_mismatch_behavior' => $prefixMismatchBehavior];

        return $thinking;
    }

    /**
     * The computer-use tool entry for a model/platform. `$config` may carry
     * `display_width_px` / `display_height_px` / `display_number` (legacy
     * tool) and `configs` (toolset member switches, e.g.
     * `['zoom' => ['enabled' => false]]`).
     *
     * @param  array<string, mixed> $config
     * @return array<string, mixed>
     */
    public static function computerToolDefinition(string $model, string $platform = self::PLATFORM_ANTHROPIC, array $config = []): array
    {
        $type = self::computerToolType($model, $platform);
        if ($type === self::COMPUTER_TOOLSET) {
            // No name, no display size: the toolset's members carry
            // `toolset_name: "computer"` on every call.
            $tool = ['type' => $type];
            if (isset($config['configs']) && is_array($config['configs']) && $config['configs'] !== []) {
                $tool['configs'] = $config['configs'];
            }

            return $tool;
        }

        $tool = [
            'type' => $type,
            'name' => 'computer',
            'display_width_px' => (int) ($config['display_width_px'] ?? 1920),
            'display_height_px' => (int) ($config['display_height_px'] ?? 1080),
        ];
        if (isset($config['display_number'])) {
            $tool['display_number'] = (int) $config['display_number'];
        }

        return $tool;
    }

    /**
     * Beta flags a shaped body needs: display updates, block binding, the
     * Opus 5 fast-mode preview and the legacy computer-use tools.
     *
     * @param  array<string, mixed> $body
     * @return list<string>
     */
    public static function betasForBody(array $body, string $model): array
    {
        $betas = [];
        $thinking = is_array($body['thinking'] ?? null) ? $body['thinking'] : [];
        if (($thinking['display'] ?? null) === 'updates') {
            $betas[] = self::BETA_THINKING_DISPLAY_UPDATES;
        }
        if (isset($thinking['block_binding'])) {
            $betas[] = self::BETA_THINKING_BINDING;
        }
        if (($body['speed'] ?? null) === 'fast' && self::fastModeNeedsPreviewBeta($model)) {
            $betas[] = self::BETA_FAST_MODE_PREVIEW;
        }
        foreach (is_array($body['tools'] ?? null) ? $body['tools'] : [] as $tool) {
            $type = is_array($tool) ? ($tool['type'] ?? null) : null;
            if ($type === self::COMPUTER_TOOL_20251124) {
                $betas[] = self::BETA_COMPUTER_USE_20251124;
            } elseif ($type === self::COMPUTER_TOOL_20250124) {
                $betas[] = self::BETA_COMPUTER_USE_20250124;
            }
        }

        return array_values(array_unique($betas));
    }

    /**
     * Tool definitions in Anthropic's shape (no SDK-only keys).
     *
     * @param  array<int, mixed> $tools
     * @return list<array<string, mixed>>
     */
    public static function formatTools(array $tools): array
    {
        $out = [];
        foreach ($tools as $tool) {
            if ($tool instanceof Tool) {
                $def = $tool->toDefinition();
                unset($def['category']);
                $out[] = $def;
            } elseif (is_array($tool)) {
                // Already wire-shaped (server tools, toolsets).
                $out[] = $tool;
            }
        }

        return $out;
    }

    // ── internals ──────────────────────────────────────────────────

    /** @return list<string> */
    private static function candidates(string $model): array
    {
        $canonical = self::canonicalId($model);
        $out = [$canonical];
        // Dated snapshots (`claude-haiku-4-5-20251001`) also answer to the dateless id.
        $dateless = (string) preg_replace('~-\d{8}$~', '', $canonical);
        if ($dateless !== $canonical) {
            $out[] = $dateless;
        }
        if (self::parseRaw($canonical) === null) {
            try {
                $resolved = ModelCatalog::resolveAlias($canonical);
                if ($resolved !== null) {
                    $out[] = strtolower($resolved);
                }
            } catch (\Throwable) {
            }
        }

        return array_values(array_unique($out));
    }

    private static function parseRaw(string $id): ?string
    {
        return preg_match('~^(?:claude-)?(?:' . implode('|', self::FAMILIES) . ')-\d~', $id) ? $id : null;
    }

    private static function cap(string $model, string $key): mixed
    {
        $caps = self::capabilities($model);

        return $caps[$key] ?? null;
    }

    /**
     * A restriction: on when the catalog says so, or when the family rule does.
     *
     * @param \Closure(array{family: string, major: int, minor: int, version: int}): bool $rule
     */
    private static function flag(string $model, string $key, \Closure $rule): bool
    {
        if (! empty(self::cap($model, $key))) {
            return true;
        }
        $p = self::parse($model);

        return $p !== null && $rule($p);
    }
}
