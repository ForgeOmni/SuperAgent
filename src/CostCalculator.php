<?php

namespace SuperAgent;

use SuperAgent\Messages\Usage;
use SuperAgent\Providers\ModelCatalog;

class CostCalculator
{
    /**
     * Pricing per million tokens [input, output] in USD.
     */
    protected static array $pricing = [
        // Mirrors resources/models.json (verified 2026-12-14). The catalog is
        // consulted first; this table is the fallback when it is unavailable.
        // The prefix fuzzy-match walks insertion order, so within each group
        // longer ids come before any id that is a prefix of them.

        // Anthropic
        'claude-haiku-4-5-20251001' => ['input' => 1.0, 'output' => 5.0],
        'claude-sonnet-5-5'         => ['input' => 2.0, 'output' => 10.0],
        'claude-sonnet-4-6'         => ['input' => 3.0, 'output' => 15.0],
        'claude-fable-5-2'          => ['input' => 8.0, 'output' => 40.0],
        'claude-haiku-5-5'          => ['input' => 0.1, 'output' => 0.5],
        'claude-fable-5-1'          => ['input' => 10.0, 'output' => 50.0],
        'claude-opus-5-5'           => ['input' => 4.0, 'output' => 20.0],
        'claude-opus-4-8'           => ['input' => 5.0, 'output' => 25.0],
        'claude-opus-4-7'           => ['input' => 5.0, 'output' => 25.0],
        'claude-opus-4-6'           => ['input' => 5.0, 'output' => 25.0],
        'claude-sonnet-5'           => ['input' => 2.0, 'output' => 10.0],
        'claude-fable-5'            => ['input' => 10.0, 'output' => 50.0],
        'claude-opus-5'             => ['input' => 5.0, 'output' => 25.0],

        // AWS Bedrock (cross-region inference profiles)
        'anthropic.claude-haiku-4-5-20251001-v1:0' => ['input' => 1.0, 'output' => 5.0],
        'global.anthropic.claude-opus-4-6-v1'      => ['input' => 5.0, 'output' => 25.0],
        'global.anthropic.claude-sonnet-5-5'       => ['input' => 2.0, 'output' => 10.0],
        'global.anthropic.claude-sonnet-4-6'       => ['input' => 3.0, 'output' => 15.0],
        'global.anthropic.claude-fable-5-2'        => ['input' => 8.0, 'output' => 40.0],
        'global.anthropic.claude-haiku-5-5'        => ['input' => 0.1, 'output' => 0.5],
        'global.anthropic.claude-fable-5-1'        => ['input' => 10.0, 'output' => 50.0],
        'global.anthropic.claude-opus-5-5'         => ['input' => 4.0, 'output' => 20.0],
        'global.anthropic.claude-sonnet-5'         => ['input' => 2.0, 'output' => 10.0],
        'global.anthropic.claude-opus-4-8'         => ['input' => 5.0, 'output' => 25.0],
        'global.anthropic.claude-opus-4-7'         => ['input' => 5.0, 'output' => 25.0],
        'global.anthropic.claude-fable-5'          => ['input' => 10.0, 'output' => 50.0],
        'global.anthropic.claude-opus-5'           => ['input' => 5.0, 'output' => 25.0],

        // OpenAI
        'gpt-6.3-astra' => ['input' => 8.0, 'output' => 40.0],
        'gpt-6.2-astra' => ['input' => 8.0, 'output' => 40.0],
        'gpt-6.1-terra' => ['input' => 1.0, 'output' => 5.0],
        'gpt-5.6-terra' => ['input' => 2.0, 'output' => 12.0],
        'gpt-5.6-luna'  => ['input' => 0.2, 'output' => 1.2],
        'gpt-6.2-sol'   => ['input' => 2.0, 'output' => 10.0],
        'gpt-6.1-sol'   => ['input' => 2.0, 'output' => 10.0],
        'gpt-6-astra'   => ['input' => 10.0, 'output' => 50.0],
        'gpt-5.6-sol'   => ['input' => 5.0, 'output' => 30.0],
        'gpt-6-luna'    => ['input' => 0.1, 'output' => 0.5],
        'gpt-6-sol'     => ['input' => 2.0, 'output' => 10.0],
        'gpt-5.5'       => ['input' => 5.0, 'output' => 30.0],

        // Google Gemini
        'gemini-3.1-pro-preview' => ['input' => 2.0, 'output' => 12.0],
        'gemini-3-flash-preview' => ['input' => 0.4, 'output' => 3.0],
        'gemini-3.5-flash-lite'  => ['input' => 0.3, 'output' => 2.5],
        'gemini-3.1-flash-lite'  => ['input' => 0.25, 'output' => 1.5],
        'gemini-2.5-flash-lite'  => ['input' => 0.075, 'output' => 0.3],
        'gemini-4-hydrogen'      => ['input' => 1.5, 'output' => 7.5],
        'gemini-3.6-flash'       => ['input' => 0.75, 'output' => 3.75],
        'gemini-3.8-flash'       => ['input' => 0.75, 'output' => 3.75],
        'gemini-4-carbon'        => ['input' => 4.0, 'output' => 20.0],
        'gemini-4-neon'          => ['input' => 3.0, 'output' => 15.0],

        // xAI Grok
        'grok-4.20-0309-non-reasoning' => ['input' => 1.25, 'output' => 2.5],
        'grok-4.20-multi-agent-0309'   => ['input' => 1.25, 'output' => 2.5],
        'grok-4.20-0309-reasoning'     => ['input' => 1.25, 'output' => 2.5],
        'grok-4.7'                     => ['input' => 2.0, 'output' => 6.0],
        'grok-4.6'                     => ['input' => 2.0, 'output' => 6.0],
        'grok-4.5'                     => ['input' => 2.0, 'output' => 6.0],
        'grok-4.3'                     => ['input' => 1.25, 'output' => 2.5],

        // Meta Model API (Muse)
        'muse-wonder-1.0' => ['input' => 4.0, 'output' => 20.0],
        'muse-ember-1.1'  => ['input' => 0.07, 'output' => 0.35],
        'muse-ember-1.0'  => ['input' => 0.1, 'output' => 0.5],
        'muse-spark-1.3'  => ['input' => 1.25, 'output' => 4.25],
        'muse-spark-1.2'  => ['input' => 1.25, 'output' => 4.25],
        'muse-spark-1.1'  => ['input' => 1.25, 'output' => 4.25],

        // Alibaba Qwen (DashScope, Singapore rates)
        'qwen3.8-max-0902' => ['input' => 2.0, 'output' => 6.0],
        'qwen4-35b-a3b'    => ['input' => 0.06, 'output' => 0.36],
        'qwen3.8-flash'    => ['input' => 0.15, 'output' => 0.47],
        'qwen3.7-plus'     => ['input' => 0.4, 'output' => 1.6],
        'qwen3.8-max'      => ['input' => 2.0, 'output' => 6.0],
        'qwen3.7-max'      => ['input' => 2.5, 'output' => 7.5],
        'qwen3.8-27b'      => ['input' => 0.5, 'output' => 3.0],
        'qwen-vl-ocr'      => ['input' => 0.07, 'output' => 0.16],
        'qwen4-max'        => ['input' => 1.5, 'output' => 4.5],

        // Z.AI GLM
        'glm-5.3-flashx' => ['input' => 0.37, 'output' => 1.25],
        'glm-5.3-flash'  => ['input' => 0.15, 'output' => 0.5],
        'glm-5v-turbo'   => ['input' => 1.2, 'output' => 4.0],
        'glm-5-turbo'    => ['input' => 1.2, 'output' => 4.0],
        'glm-5.4'        => ['input' => 1.4, 'output' => 4.4],
        'glm-5.3'        => ['input' => 1.4, 'output' => 4.4],
        'glm-5.2'        => ['input' => 1.4, 'output' => 4.4],
        'glm-5.1'        => ['input' => 1.4, 'output' => 4.4],
        'glm-4.7'        => ['input' => 0.6, 'output' => 2.2],
        'glm-4.6'        => ['input' => 0.6, 'output' => 2.2],
        'glm-4.5'        => ['input' => 0.6, 'output' => 2.2],
        'glm-5'          => ['input' => 1.0, 'output' => 3.2],

        // Moonshot Kimi
        'kimi-k3.1-pro-highspeed' => ['input' => 4.0, 'output' => 20.0],
        'kimi-k3.1-pro'           => ['input' => 2.0, 'output' => 10.0],
        'kimi-k3'                 => ['input' => 3.0, 'output' => 15.0],

        // MiniMax
        'MiniMax-M4-Highspeed' => ['input' => 1.6, 'output' => 6.2],
        'MiniMax-M3.1-Flash'   => ['input' => 0.15, 'output' => 0.6],
        'MiniMax-M4'           => ['input' => 0.8, 'output' => 3.1],
        'MiniMax-M3'           => ['input' => 0.3, 'output' => 1.2],

        // DeepSeek (off-peak base rates; peak hours bill 2x)
        'deepseek-v4-pro' => ['input' => 0.66, 'output' => 1.98],
        'deepseek-flash'  => ['input' => 0.15, 'output' => 0.6],

        // OpenRouter
        'google/gemini-3.1-pro-preview' => ['input' => 2.0, 'output' => 12.0],
        'deepseek/deepseek-v4-pro-0813' => ['input' => 0.66, 'output' => 1.98],
        'google/gemini-3.5-flash-lite'  => ['input' => 0.3, 'output' => 2.5],
        'deepseek/deepseek-v4.1-flash'  => ['input' => 0.15, 'output' => 0.6],
        'anthropic/claude-sonnet-5.5'   => ['input' => 2.0, 'output' => 10.0],
        'anthropic/claude-fable-5.2'    => ['input' => 8.0, 'output' => 40.0],
        'anthropic/claude-haiku-5.5'    => ['input' => 0.1, 'output' => 0.5],
        'anthropic/claude-fable-5.1'    => ['input' => 10.0, 'output' => 50.0],
        'anthropic/claude-haiku-4.5'    => ['input' => 1.0, 'output' => 5.0],
        'minimax/minimax-m3.1-flash'    => ['input' => 0.15, 'output' => 0.6],
        'anthropic/claude-opus-5.5'     => ['input' => 4.0, 'output' => 20.0],
        'anthropic/claude-sonnet-5'     => ['input' => 2.0, 'output' => 10.0],
        'anthropic/claude-opus-4.8'     => ['input' => 5.0, 'output' => 25.0],
        'anthropic/claude-opus-4.7'     => ['input' => 5.0, 'output' => 25.0],
        'anthropic/claude-fable-5'      => ['input' => 10.0, 'output' => 50.0],
        'google/gemini-4-hydrogen'      => ['input' => 1.5, 'output' => 7.5],
        'moonshotai/kimi-k3.1-pro'      => ['input' => 2.0, 'output' => 10.0],
        'anthropic/claude-opus-5'       => ['input' => 5.0, 'output' => 25.0],
        'google/gemini-3.8-flash'       => ['input' => 0.825, 'output' => 4.125],
        'google/gemini-3.6-flash'       => ['input' => 0.75, 'output' => 3.75],
        'google/gemini-4-carbon'        => ['input' => 4.0, 'output' => 20.0],
        'qwen/qwen3.8-max-0902'         => ['input' => 2.0, 'output' => 6.0],
        'openai/gpt-6.3-astra'          => ['input' => 8.0, 'output' => 40.0],
        'openai/gpt-6.2-astra'          => ['input' => 8.0, 'output' => 40.0],
        'openai/gpt-6.1-terra'          => ['input' => 1.0, 'output' => 5.0],
        'openai/gpt-5.6-terra'          => ['input' => 2.0, 'output' => 12.0],
        'google/gemini-4-neon'          => ['input' => 3.0, 'output' => 15.0],
        'openai/gpt-5.6-luna'           => ['input' => 0.2, 'output' => 1.2],
        'z-ai/glm-5.3-flashx'           => ['input' => 0.37, 'output' => 1.25],
        'meta/muse-spark-1.3'           => ['input' => 1.25, 'output' => 4.25],
        'openai/gpt-6.2-sol'            => ['input' => 2.0, 'output' => 10.0],
        'openai/gpt-6.1-sol'            => ['input' => 2.0, 'output' => 10.0],
        'openai/gpt-6-astra'            => ['input' => 10.0, 'output' => 50.0],
        'openai/gpt-5.6-sol'            => ['input' => 5.0, 'output' => 30.0],
        'qwen/qwen4-35b-a3b'            => ['input' => 0.06, 'output' => 0.36],
        'qwen/qwen3.8-flash'            => ['input' => 0.15, 'output' => 0.47],
        'moonshotai/kimi-k3'            => ['input' => 3.0, 'output' => 15.0],
        'z-ai/glm-5.3-flash'            => ['input' => 0.15, 'output' => 0.5],
        'minimax/minimax-m4'            => ['input' => 0.8, 'output' => 3.1],
        'minimax/minimax-m3'            => ['input' => 0.3, 'output' => 1.2],
        'openai/gpt-6-luna'             => ['input' => 0.1, 'output' => 0.5],
        'openai/gpt-6-sol'              => ['input' => 2.0, 'output' => 10.0],
        'meta/muse-wonder'              => ['input' => 4.0, 'output' => 20.0],
        'meta/muse-ember'               => ['input' => 0.1, 'output' => 0.5],
        'qwen/qwen4-max'                => ['input' => 1.5, 'output' => 4.5],
        'x-ai/grok-4.7'                 => ['input' => 2.0, 'output' => 6.0],
        'x-ai/grok-4.6'                 => ['input' => 2.0, 'output' => 6.0],
        'x-ai/grok-4.5'                 => ['input' => 2.0, 'output' => 6.0],
        'z-ai/glm-5.4'                  => ['input' => 1.4, 'output' => 4.4],
        'z-ai/glm-5.3'                  => ['input' => 1.4, 'output' => 4.4],

        // Ollama (local, free) — kept last so the hosted rows above win the prefix match
        'qwen3.8'                => ['input' => 0.0, 'output' => 0.0],
        'qwen4'                  => ['input' => 0.0, 'output' => 0.0],
        'qwen3.6'                => ['input' => 0.0, 'output' => 0.0],
        'qwen3.5'                => ['input' => 0.0, 'output' => 0.0],
        'gemma4'                 => ['input' => 0.0, 'output' => 0.0],
        'gpt-oss'                => ['input' => 0.0, 'output' => 0.0],
        'qwen3'                  => ['input' => 0.0, 'output' => 0.0],
        'deepseek-r1'            => ['input' => 0.0, 'output' => 0.0],
        'qwen3-vl'               => ['input' => 0.0, 'output' => 0.0],
        'qwen3-coder'            => ['input' => 0.0, 'output' => 0.0],
        'glm-4.7-flash'          => ['input' => 0.0, 'output' => 0.0],
        'nemotron-3-nano'        => ['input' => 0.0, 'output' => 0.0],
        'nemotron-3.5-lightning' => ['input' => 0.0, 'output' => 0.0],
        'muse-glimmer'           => ['input' => 0.0, 'output' => 0.0],
    ];

    /**
     * Calculate cost in USD for a single API call.
     */
    public static function calculate(string $model, Usage $usage): float
    {
        $prices = static::resolve($model);
        $cacheRead = $prices['input'] * 0.10;

        // Catalog rows can carry a long-context tier and an explicit cache-read
        // rate; both depend on the size of this request's prompt.
        $promptTokens = $usage->inputTokens
            + ($usage->cacheCreationInputTokens ?? 0)
            + ($usage->cacheReadInputTokens ?? 0);
        $tiered = ModelCatalog::pricingForPrompt($model, $promptTokens);
        if ($tiered !== null) {
            $prices = ['input' => $tiered['input'], 'output' => $tiered['output']];
            $cacheRead = $tiered['cache_hit_input'] ?? $tiered['input'] * 0.10;
        }

        $cost = ($usage->inputTokens * $prices['input'] / 1_000_000)
              + ($usage->outputTokens * $prices['output'] / 1_000_000);

        // Cache writes cost 1.25x input; reads use the model's published
        // cache-hit rate, or 10% of input when none is published.
        if ($usage->cacheCreationInputTokens) {
            $cost += $usage->cacheCreationInputTokens * ($prices['input'] * 1.25) / 1_000_000;
        }
        if ($usage->cacheReadInputTokens) {
            $cost += $usage->cacheReadInputTokens * $cacheRead / 1_000_000;
        }

        return $cost;
    }

    /**
     * Register or override pricing for a model.
     *
     * Writes through to the dynamic ModelCatalog so CLI tools and the catalog stay
     * consistent with the static fallback used by this class.
     */
    public static function register(string $model, float $inputPerMillion, float $outputPerMillion): void
    {
        static::$pricing[$model] = ['input' => $inputPerMillion, 'output' => $outputPerMillion];
        // An explicit price replaces the catalog's tiers and cache rate too —
        // otherwise a long-context tier would keep overriding it.
        ModelCatalog::register($model, [
            'input' => $inputPerMillion,
            'output' => $outputPerMillion,
            'long_context' => null,
            'cache_hit_input' => null,
        ]);
    }

    /**
     * The same cost, plus which price list produced it and whether the price
     * was looked up or guessed.
     *
     * @since 1.2.0
     */
    public static function calculateWithProvenance(string $model, Usage $usage): CostBreakdown
    {
        [$prices, $source] = static::resolveWithSource($model);

        return new CostBreakdown(
            cost: static::calculate($model, $usage),
            model: $model,
            inputPerMillion: (float) $prices['input'],
            outputPerMillion: (float) $prices['output'],
            source: $source,
            catalogVersion: ModelCatalog::version(),
        );
    }

    protected static function resolve(string $model): array
    {
        return static::resolveWithSource($model)[0];
    }

    /**
     * @return array{0: array{input: float, output: float}, 1: string} prices and their source
     *
     * @since 1.2.0
     */
    protected static function resolveWithSource(string $model): array
    {
        // Dynamic source first: the JSON-backed catalog (bundled + user override +
        // runtime register()). Keeps pricing updatable without a code release.
        $catalog = ModelCatalog::pricing($model);
        if ($catalog !== null) {
            return [$catalog, 'catalog'];
        }

        if (isset(static::$pricing[$model])) {
            return [static::$pricing[$model], 'table'];
        }

        // Fuzzy match: if model starts with a known prefix
        foreach (static::$pricing as $key => $prices) {
            if (str_starts_with($model, $key)) {
                return [$prices, 'prefix'];
            }
        }

        // Provider-based defaults — the current mid tier of each family.
        if (str_contains($model, 'gpt')) {
            return [['input' => 2.0, 'output' => 10.0], 'family']; // GPT-6.2 Sol pricing
        }

        if (str_contains($model, 'claude')) {
            return [['input' => 2.0, 'output' => 10.0], 'family']; // Sonnet 5.5 pricing
        }

        if (str_contains($model, 'gemini')) {
            return [['input' => 1.50, 'output' => 7.50], 'family']; // Gemini 4 Hydrogen pricing
        }

        // Default fallback: sonnet pricing. Nothing about this model was
        // recognised, so the number that comes out is an assumption — which
        // is what the 'fallback' source says.
        return [['input' => 3.0, 'output' => 15.0], 'fallback'];
    }
    
    /**
     * Get all registered model pricings.
     */
    public static function getAllPricing(): array
    {
        return static::$pricing;
    }
    
    /**
     * Get pricing for a specific model.
     */
    public static function getPricing(string $model): array
    {
        return static::resolve($model);
    }
    
    /**
     * Format cost as a human-readable string.
     */
    public static function format(float $cost): string
    {
        if ($cost < 0.01) {
            return sprintf('$%.4f', $cost);
        } elseif ($cost < 1.0) {
            return sprintf('$%.3f', $cost);
        } else {
            return sprintf('$%.2f', $cost);
        }
    }
    
    /**
     * Calculate cost for multiple API calls.
     */
    public static function calculateBatch(string $model, array $usages): float
    {
        $total = 0.0;
        
        foreach ($usages as $usage) {
            $total += static::calculate($model, $usage);
        }
        
        return $total;
    }
    
    /**
     * Estimate cost based on character count.
     */
    public static function estimate(string $model, int $inputChars, int $outputChars): float
    {
        // Rough estimate: 1 token ≈ 4 characters
        $inputTokens = (int) ($inputChars / 4);
        $outputTokens = (int) ($outputChars / 4);
        
        $usage = new Usage($inputTokens, $outputTokens);
        
        return static::calculate($model, $usage);
    }
}
