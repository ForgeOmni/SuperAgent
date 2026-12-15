<?php

declare(strict_types=1);

namespace SuperAgent\Thinking;

use SuperAgent\Providers\ClaudeModelRules;

/**
 * Extended thinking configuration and capability detection ported from Claude Code.
 *
 * Thinking modes:
 *  - adaptive:      Model decides when/how much to think (4.6+ models)
 *  - enabled:       Fixed budget (Haiku 4.5); adaptive on newer models
 *  - between_tools: Skip up-front thinking, think between tool calls
 *                   (Sonnet 5.5, effort ≤ high); adaptive elsewhere
 *  - disabled:      No thinking where the model allows it
 *
 * Model rules live in ClaudeModelRules.
 *
 * Ultrathink trigger: the keyword "ultrathink" in user messages sets
 * the thinking budget to maximum (available tokens).
 */
class ThinkingConfig
{
    /** Ultrathink keyword regex (word boundary, case-insensitive) */
    private const ULTRATHINK_PATTERN = '/\bultrathink\b/i';

    /** Default thinking budget tokens */
    private const DEFAULT_BUDGET_TOKENS = 10000;

    /** Maximum thinking budget tokens */
    private const MAX_BUDGET_TOKENS = 128000;

    private string $mode; // 'adaptive', 'enabled', 'between_tools', 'disabled'
    private int $budgetTokens;
    private ?string $display = null;
    private ?string $prefixMismatchBehavior = null;

    public function __construct(
        string $mode = 'disabled',
        int $budgetTokens = self::DEFAULT_BUDGET_TOKENS,
    ) {
        $this->mode = $mode;
        $this->budgetTokens = $budgetTokens;
    }

    /**
     * Create adaptive thinking config (model decides when to think).
     */
    public static function adaptive(): self
    {
        return new self('adaptive');
    }

    /**
     * Create enabled thinking config with budget.
     */
    public static function enabled(int $budgetTokens = self::DEFAULT_BUDGET_TOKENS): self
    {
        return new self('enabled', $budgetTokens);
    }

    /**
     * Skip up-front thinking and think only between tool calls (Sonnet 5.5's
     * replacement for `disabled`, effort ≤ high).
     */
    public static function betweenTools(): self
    {
        return new self('between_tools');
    }

    /**
     * Create disabled thinking config.
     */
    public static function disabled(): self
    {
        return new self('disabled');
    }

    /**
     * Create thinking config from environment and settings.
     */
    public static function fromEnvironment(array $settings = []): self
    {
        // Check MAX_THINKING_TOKENS env var
        $envBudget = $_ENV['MAX_THINKING_TOKENS'] ?? getenv('MAX_THINKING_TOKENS');
        if ($envBudget !== false && $envBudget !== '' && (int) $envBudget > 0) {
            return self::enabled((int) $envBudget);
        }

        // Check settings
        if (isset($settings['alwaysThinkingEnabled']) && $settings['alwaysThinkingEnabled'] === false) {
            return self::disabled();
        }

        // Default: adaptive for capable models
        return self::adaptive();
    }

    /**
     * Check if the "ultrathink" keyword is present in text.
     */
    public static function hasUltrathinkKeyword(string $text): bool
    {
        return (bool) preg_match(self::ULTRATHINK_PATTERN, $text);
    }

    /**
     * Find positions of ultrathink keyword in text.
     *
     * @return array<array{word: string, start: int, end: int}>
     */
    public static function findThinkingTriggerPositions(string $text): array
    {
        $positions = [];
        if (preg_match_all(self::ULTRATHINK_PATTERN, $text, $matches, PREG_OFFSET_CAPTURE)) {
            foreach ($matches[0] as $match) {
                $positions[] = [
                    'word' => $match[0],
                    'start' => $match[1],
                    'end' => $match[1] + strlen($match[0]),
                ];
            }
        }
        return $positions;
    }

    /**
     * Apply ultrathink if keyword detected and feature enabled: boost budget to max.
     */
    public function maybeApplyUltrathink(string $userMessage): self
    {
        if (self::hasUltrathinkKeyword($userMessage)
            && \SuperAgent\Config\ExperimentalFeatures::enabled('ultrathink')) {
            $copy = clone $this;
            $copy->mode = 'enabled';
            $copy->budgetTokens = self::MAX_BUDGET_TOKENS;

            return $copy;
        }
        return $this;
    }

    /**
     * Check if a model supports extended thinking (Claude 4+ and Fable /
     * Mythos; Bedrock and Vertex ids included).
     */
    public static function modelSupportsThinking(string $model): bool
    {
        return ClaudeModelRules::supportsThinking($model);
    }

    /**
     * Check if a model uses the adaptive-thinking surface: `thinking: {type:
     * adaptive}`, where an explicit `budget_tokens` is a 400 (Opus / Sonnet
     * 4.6+, Haiku 5.5+, every Fable). The remaining budget model is Haiku 4.5.
     */
    public static function modelSupportsAdaptiveThinking(string $model): bool
    {
        return ClaudeModelRules::supportsAdaptiveThinking($model);
    }

    /**
     * Show thinking as `summarized`, `omitted` (the server default on current
     * models: thinking blocks arrive with empty text, signature only) or
     * `updates` (between-tool progress notes; beta
     * `thinking-display-updates-2026-08-18`, added by the provider).
     */
    public function withDisplay(string $display): self
    {
        $copy = clone $this;
        $copy->display = strtolower($display);

        return $copy;
    }

    /**
     * What the API does with a replayed thinking block whose conversation
     * prefix no longer matches (models that bind thinking blocks — Fable 5.2
     * returns a 400 otherwise). `drop_block` drops the stale block instead;
     * the provider adds beta `thinking-binding-controls-2026-08-01`.
     */
    public function withBlockBinding(string $prefixMismatchBehavior = 'drop_block'): self
    {
        $copy = clone $this;
        $copy->prefixMismatchBehavior = $prefixMismatchBehavior;

        return $copy;
    }

    /**
     * Build the thinking parameter for the API request body, or null when
     * the key should be omitted.
     *
     * `$effort` is the request's `output_config.effort` (null: the model's
     * default), which decides whether thinking may be turned off:
     *
     *  - disabled: omitted where omitting already means "off" (Opus 4.x,
     *    Sonnet 4.6, Haiku 4.5) and where thinking cannot be turned off
     *    (Fable, Opus 5.5 — lower the effort instead); `{type: disabled}` on
     *    Sonnet 5 and, at effort ≤ high, Opus 5 / Haiku 5.5;
     *    `{type: between_tools}` on Sonnet 5.5 at effort ≤ high.
     *  - between_tools: Sonnet 5.5 at effort ≤ high; adaptive elsewhere.
     *  - adaptive / enabled: `{type: adaptive}` (+ display / block_binding)
     *    on the adaptive generation — a fixed budget is a 400 there — and
     *    `{type: enabled, budget_tokens}` on Haiku 4.5.
     */
    public function toApiParameter(string $model, ?string $effort = null): ?array
    {
        if (! ClaudeModelRules::supportsThinking($model)) {
            return null;
        }

        $effort = ClaudeModelRules::normalizeEffort($effort) ?? ClaudeModelRules::defaultEffort($model);

        if ($this->mode === 'disabled') {
            if (! ClaudeModelRules::thinkingOnByDefault($model) || ClaudeModelRules::thinkingAlwaysOn($model)) {
                return null;
            }
            if (ClaudeModelRules::supportsBetweenTools($model)) {
                return ClaudeModelRules::effortAtMost($effort, 'high') ? ['type' => 'between_tools'] : null;
            }
            $limit = ClaudeModelRules::thinkingDisableMaxEffort($model);

            return $limit === null || ClaudeModelRules::effortAtMost($effort, $limit)
                ? ['type' => 'disabled']
                : null;
        }

        if ($this->mode === 'between_tools'
            && ClaudeModelRules::supportsBetweenTools($model)
            && ClaudeModelRules::effortAtMost($effort, 'high')) {
            // between_tools takes no other field (display / block_binding → 400).
            return ['type' => 'between_tools'];
        }

        if (ClaudeModelRules::supportsAdaptiveThinking($model)) {
            $param = ['type' => 'adaptive'];
            if ($this->display !== null) {
                $param = ClaudeModelRules::withDisplay($param, $model, $this->display);
            }
            if ($this->prefixMismatchBehavior !== null) {
                $param = ClaudeModelRules::withBlockBinding($param, $model, $this->prefixMismatchBehavior);
            }

            return $param;
        }

        // Haiku 4.5: fixed-budget extended thinking.
        return [
            'type' => 'enabled',
            'budget_tokens' => $this->budgetTokens,
        ];
    }

    // Getters

    public function getMode(): string
    {
        return $this->mode;
    }

    public function getBudgetTokens(): int
    {
        return $this->budgetTokens;
    }

    public function isEnabled(): bool
    {
        return $this->mode !== 'disabled';
    }

    public function isAdaptive(): bool
    {
        return $this->mode === 'adaptive';
    }

    public function getDisplay(): ?string
    {
        return $this->display;
    }

    public function getPrefixMismatchBehavior(): ?string
    {
        return $this->prefixMismatchBehavior;
    }
}
