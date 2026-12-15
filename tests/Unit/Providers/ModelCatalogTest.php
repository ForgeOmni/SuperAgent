<?php

declare(strict_types=1);

namespace SuperAgent\Tests\Unit\Providers;

use PHPUnit\Framework\TestCase;
use SuperAgent\Providers\ModelCatalog;

class ModelCatalogTest extends TestCase
{
    protected function setUp(): void
    {
        ModelCatalog::clearOverrides();
    }

    protected function tearDown(): void
    {
        ModelCatalog::clearOverrides();
    }

    public function test_bundled_json_loads_and_has_core_providers(): void
    {
        $providers = ModelCatalog::providers();
        $this->assertContains('anthropic', $providers);
        $this->assertContains('openai', $providers);
        $this->assertContains('gemini', $providers);
        $this->assertContains('ollama', $providers);
    }

    public function test_pricing_lookup_for_claude_opus_47(): void
    {
        $p = ModelCatalog::pricing('claude-opus-4-7');
        $this->assertNotNull($p);
        // Official Opus 4.7 pricing is $5/$25 per M.
        $this->assertSame(5.0, $p['input']);
        $this->assertSame(25.0, $p['output']);
    }

    public function test_opus_5_is_in_the_catalog_with_official_pricing(): void
    {
        $p = ModelCatalog::pricing('claude-opus-5');
        $this->assertNotNull($p);
        $this->assertSame(5.0, $p['input']);
        $this->assertSame(25.0, $p['output']);

        $caps = ModelCatalog::capabilitiesFor('claude-opus-5');
        $this->assertTrue($caps['adaptive_thinking'] ?? false);
        $this->assertTrue($caps['effort_control'] ?? false);
        $this->assertTrue($caps['fast_mode'] ?? false);
        $this->assertSame(1_000_000, $caps['max_context'] ?? null);
    }

    public function test_pricing_lookup_for_gemini_4_hydrogen(): void
    {
        $p = ModelCatalog::pricing('gemini-4-hydrogen');
        $this->assertNotNull($p);
        $this->assertGreaterThan(0.0, $p['input']);
        $this->assertGreaterThan($p['input'], $p['output']);
    }

    public function test_models_for_provider_returns_rows(): void
    {
        $openai = ModelCatalog::modelsFor('openai');
        $this->assertNotEmpty($openai);
        $ids = array_column($openai, 'id');
        $this->assertContains('gpt-6.3-astra', $ids);
        $this->assertContains('gpt-6.2-sol', $ids);
        // Shut down upstream — no longer listed.
        $this->assertNotContains('gpt-5', $ids);
        $this->assertNotContains('gpt-4o', $ids);
    }

    public function test_resolve_alias_picks_newest_in_family(): void
    {
        // "opus" alias should resolve to the newest Opus model (Opus 5.5 per bundled catalog)
        $this->assertSame('claude-opus-5-5', ModelCatalog::resolveAlias('opus'));
        $this->assertSame('claude-opus-5-5', ModelCatalog::resolveAlias('CLAUDE-OPUS'));
        // Pinned-generation aliases keep pointing at their own generation.
        $this->assertSame('claude-opus-4-8', ModelCatalog::resolveAlias('claude-opus-4-8'));
    }

    public function test_resolve_alias_returns_null_on_unknown(): void
    {
        $this->assertNull(ModelCatalog::resolveAlias('not-a-real-family'));
    }

    public function test_register_overrides_pricing(): void
    {
        ModelCatalog::register('gpt-4o', ['input' => 99.0, 'output' => 199.0, 'provider' => 'openai']);
        $p = ModelCatalog::pricing('gpt-4o');
        $this->assertSame(99.0, $p['input']);
        $this->assertSame(199.0, $p['output']);
    }

    public function test_load_from_file_replaces_catalog(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'models_') . '.json';
        file_put_contents($tmp, json_encode([
            'providers' => [
                'custom' => [
                    'models' => [
                        ['id' => 'my-custom-model', 'input' => 0.50, 'output' => 1.50, 'description' => 'Custom'],
                    ],
                ],
            ],
        ]));

        ModelCatalog::loadFromFile($tmp);
        $p = ModelCatalog::pricing('my-custom-model');
        $this->assertNotNull($p);
        $this->assertSame(0.5, $p['input']);
        $this->assertContains('custom', ModelCatalog::providers());

        @unlink($tmp);
    }

    public function test_load_from_file_rejects_invalid_json(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'models_') . '.json';
        file_put_contents($tmp, '{"not": "a catalog"}');

        $this->expectException(\RuntimeException::class);
        try {
            ModelCatalog::loadFromFile($tmp);
        } finally {
            @unlink($tmp);
        }
    }

    public function test_maybe_auto_update_is_noop_without_env(): void
    {
        putenv('SUPERAGENT_MODELS_AUTO_UPDATE');
        putenv('SUPERAGENT_MODELS_URL');
        $this->assertFalse(ModelCatalog::maybeAutoUpdate());
    }

    public function test_cost_calculator_picks_up_catalog_pricing(): void
    {
        // Opus 4.7 was added via resources/models.json — CostCalculator should find it
        $usage = new \SuperAgent\Messages\Usage(1_000_000, 1_000_000);
        $cost = \SuperAgent\CostCalculator::calculate('claude-opus-4-7', $usage);
        // input 5 + output 25 = 30 USD for 1M in/out (official Opus 4.7 pricing)
        $this->assertEqualsWithDelta(30.0, $cost, 0.01);
    }

    public function test_long_context_tier_applies_above_its_threshold(): void
    {
        $below = ModelCatalog::pricingForPrompt('claude-haiku-5-5', 100_000);
        $this->assertSame(['input' => 0.1, 'output' => 0.5, 'cache_hit_input' => 0.01], $below);

        $above = ModelCatalog::pricingForPrompt('claude-haiku-5-5', 100_001);
        $this->assertSame(['input' => 0.5, 'output' => 2.5, 'cache_hit_input' => 0.05], $above);

        // Models without a tier keep their base price at any size.
        $flat = ModelCatalog::pricingForPrompt('claude-opus-5-5', 900_000);
        $this->assertSame(4.0, $flat['input']);
    }

    public function test_retired_models_are_gone_from_the_catalog(): void
    {
        foreach ([
            'claude-3-haiku-20240307', 'claude-sonnet-4-5', 'claude-sonnet-4-7', 'claude-opus-4-1',
            'gpt-5', 'gpt-4o', 'o4-mini', 'gpt-3.5-turbo',
            'gemini-2.5-pro', 'gemini-3.7-flash', 'gemini-1.5-flash',
            'grok-build-0.1', 'grok-3', 'deepseek-chat', 'deepseek-reasoner', 'deepseek-v4-flash',
            'kimi-k2-6', 'qwen3-max', 'MiniMax-M2.7', 'muse-spark-1.3-contributor', 'llama2',
        ] as $id) {
            $this->assertNull(ModelCatalog::model($id), "{$id} should no longer be listed");
        }
    }

    public function test_no_two_providers_share_a_model_id(): void
    {
        // insert() merges rows with the same id, so a duplicate would let one
        // provider's row overwrite another's capabilities.
        $data = json_decode((string) file_get_contents(ModelCatalog::bundledPath()), true);
        $seen = [];
        foreach ($data['providers'] as $provider => $block) {
            foreach ($block['models'] as $m) {
                $this->assertArrayNotHasKey($m['id'], $seen, "{$m['id']} is listed by both {$provider} and " . ($seen[$m['id']] ?? ''));
                $seen[$m['id']] = $provider;
            }
        }
    }
}
