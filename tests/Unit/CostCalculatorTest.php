<?php

namespace SuperAgent\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SuperAgent\CostCalculator;
use SuperAgent\Messages\Usage;

class CostCalculatorTest extends TestCase
{
    /** 100K in + 100K out: below every long-context threshold. */
    private function usage100k(): Usage
    {
        return new Usage(100_000, 100_000);
    }

    public function test_claude_55_generation_pricing(): void
    {
        // $/M in + $/M out, each scaled to 100K tokens.
        $this->assertEqualsWithDelta(0.1 * (4.0 + 20.0), CostCalculator::calculate('claude-opus-5-5', $this->usage100k()), 0.0001);
        $this->assertEqualsWithDelta(0.1 * (2.0 + 10.0), CostCalculator::calculate('claude-sonnet-5-5', $this->usage100k()), 0.0001);
        $this->assertEqualsWithDelta(0.1 * (8.0 + 40.0), CostCalculator::calculate('claude-fable-5-2', $this->usage100k()), 0.0001);
        $this->assertEqualsWithDelta(0.1 * (0.10 + 0.50), CostCalculator::calculate('claude-haiku-5-5', $this->usage100k()), 0.0001);
    }

    public function test_previous_claude_generation_pricing(): void
    {
        $this->assertEqualsWithDelta(0.1 * (5.0 + 25.0), CostCalculator::calculate('claude-opus-5', $this->usage100k()), 0.0001);
        $this->assertEqualsWithDelta(0.1 * (10.0 + 50.0), CostCalculator::calculate('claude-fable-5', $this->usage100k()), 0.0001);
        $this->assertEqualsWithDelta(0.1 * (3.0 + 15.0), CostCalculator::calculate('claude-sonnet-4-6', $this->usage100k()), 0.0001);
    }

    public function test_haiku_55_switches_tier_above_100k_prompt_tokens(): void
    {
        // 150K prompt tokens → the whole request bills at $0.50 / $2.50.
        $usage = new Usage(150_000, 10_000);
        $this->assertEqualsWithDelta(
            150_000 * 0.50 / 1e6 + 10_000 * 2.50 / 1e6,
            CostCalculator::calculate('claude-haiku-5-5', $usage),
            0.000001,
        );
    }

    public function test_tier_threshold_counts_cached_tokens(): void
    {
        // 60K uncached + 60K cache reads = 120K prompt → long-context tier,
        // whose cache-read rate is $0.05/M.
        $usage = new Usage(inputTokens: 60_000, outputTokens: 0, cacheReadInputTokens: 60_000);
        $this->assertEqualsWithDelta(
            60_000 * 0.50 / 1e6 + 60_000 * 0.05 / 1e6,
            CostCalculator::calculate('claude-haiku-5-5', $usage),
            0.000001,
        );
    }

    public function test_openai_long_context_above_272k(): void
    {
        $this->assertEqualsWithDelta(0.1 * (8.0 + 40.0), CostCalculator::calculate('gpt-6.3-astra', $this->usage100k()), 0.0001);

        // 1M input crosses 272K → $16 in / $60 out for the whole request.
        $this->assertEqualsWithDelta(16.0 + 60.0, CostCalculator::calculate('gpt-6.3-astra', new Usage(1_000_000, 1_000_000)), 0.001);
        $this->assertEqualsWithDelta(20.0 + 75.0, CostCalculator::calculate('gpt-6-astra', new Usage(1_000_000, 1_000_000)), 0.001);
    }

    public function test_openai_and_grok_base_pricing(): void
    {
        $this->assertEqualsWithDelta(0.1 * (2.0 + 10.0), CostCalculator::calculate('gpt-6.2-sol', $this->usage100k()), 0.0001);
        $this->assertEqualsWithDelta(0.1 * (5.0 + 30.0), CostCalculator::calculate('gpt-5.6-sol', $this->usage100k()), 0.0001);
        $this->assertEqualsWithDelta(0.1 * (0.10 + 0.50), CostCalculator::calculate('gpt-6-luna', $this->usage100k()), 0.0001);
        $this->assertEqualsWithDelta(0.1 * (2.0 + 6.0), CostCalculator::calculate('grok-4.7', $this->usage100k()), 0.0001);
        // Grok bills the whole request at 2x once the prompt reaches 200K.
        $this->assertEqualsWithDelta(0.25 * 4.0 + 0.1 * 12.0, CostCalculator::calculate('grok-4.7', new Usage(250_000, 100_000)), 0.0001);
    }

    public function test_small_usage(): void
    {
        $usage = new Usage(100, 50);
        // 100 * $2/M + 50 * $10/M
        $this->assertEqualsWithDelta(0.0007, CostCalculator::calculate('claude-sonnet-5-5', $usage), 0.00001);
    }

    public function test_unknown_model_uses_default(): void
    {
        $usage = new Usage(1_000_000, 1_000_000);
        $cost = CostCalculator::calculate('some-unknown-model', $usage);

        // Default: $3/M input + $15/M output = $18
        $this->assertEqualsWithDelta(18.0, $cost, 0.001);
    }

    public function test_zero_usage(): void
    {
        $this->assertSame(0.0, CostCalculator::calculate('claude-sonnet-5-5', new Usage(0, 0)));
    }

    public function test_register_custom_model(): void
    {
        CostCalculator::register('my-custom-model', 1.0, 2.0);

        $usage = new Usage(1_000_000, 1_000_000);
        $cost = CostCalculator::calculate('my-custom-model', $usage);

        $this->assertEqualsWithDelta(3.0, $cost, 0.001);
    }

    public function test_register_replaces_the_long_context_tier(): void
    {
        CostCalculator::register('claude-haiku-5-5', 1.0, 2.0);
        try {
            // An explicit price wins even above the catalog's 100K threshold.
            $this->assertEqualsWithDelta(1.0 + 2.0, CostCalculator::calculate('claude-haiku-5-5', new Usage(1_000_000, 1_000_000)), 0.001);
        } finally {
            \SuperAgent\Providers\ModelCatalog::clearOverrides();
        }
    }

    public function test_deepseek_pricing(): void
    {
        // Off-peak base rates (peak hours bill 2x).
        $usage = new Usage(1_000_000, 1_000_000);
        $this->assertEqualsWithDelta(0.15 + 0.60, CostCalculator::calculate('deepseek-flash', $usage), 0.001);
        $this->assertEqualsWithDelta(0.66 + 1.98, CostCalculator::calculate('deepseek-v4-pro', $usage), 0.001);
    }

    public function test_cache_read_uses_the_published_cache_hit_rate(): void
    {
        // 800 cache hits + 200 uncached input + 50 output, V4.1 Flash:
        //   uncached input: 200 * 0.15/1M  = 0.00003
        //   cached read   : 800 * 0.003/1M = 0.0000024
        //   output        : 50  * 0.60/1M  = 0.00003
        $usage = new Usage(
            inputTokens: 200,
            outputTokens: 50,
            cacheReadInputTokens: 800,
        );
        $this->assertEqualsWithDelta(0.0000624, CostCalculator::calculate('deepseek-flash', $usage), 0.0000001);
    }

    public function test_cache_read_falls_back_to_one_tenth_input_price(): void
    {
        // A model with no published cache-hit rate: reads bill at 10% of input.
        CostCalculator::register('no-cache-rate-model', 1.0, 2.0);
        try {
            $usage = new Usage(inputTokens: 0, outputTokens: 0, cacheReadInputTokens: 1_000_000);
            $this->assertEqualsWithDelta(0.10, CostCalculator::calculate('no-cache-rate-model', $usage), 0.0001);
        } finally {
            \SuperAgent\Providers\ModelCatalog::clearOverrides();
        }
    }
}
