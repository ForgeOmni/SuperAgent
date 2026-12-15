<?php

namespace SuperAgent\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SuperAgent\Providers\ModelResolver;

class ModelResolverTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ModelResolver::reset();
    }

    public function test_resolves_opus_case_insensitive(): void
    {
        $this->assertStringContains('opus', ModelResolver::resolve('OPUS'));
        $this->assertStringContains('opus', ModelResolver::resolve('opus'));
        $this->assertStringContains('opus', ModelResolver::resolve('Opus'));
    }

    public function test_resolves_sonnet_alias(): void
    {
        $resolved = ModelResolver::resolve('sonnet');
        $this->assertStringContains('sonnet', $resolved);
        // Should be the latest sonnet — Sonnet 5.5 is the current flagship.
        $this->assertSame('claude-sonnet-5-5', $resolved);
    }

    public function test_resolves_haiku_alias(): void
    {
        $this->assertSame('claude-haiku-5-5', ModelResolver::resolve('haiku'));
    }

    public function test_resolves_fable_alias(): void
    {
        $this->assertSame('claude-fable-5-2', ModelResolver::resolve('fable'));
    }

    public function test_resolves_claude_opus_alias(): void
    {
        $resolved = ModelResolver::resolve('claude-opus');
        $this->assertStringContains('opus', $resolved);
        // Bare family aliases track the current flagship — Opus 5.5.
        $this->assertSame('claude-opus-5-5', $resolved);
    }

    public function test_resolves_opus_5_aliases(): void
    {
        $this->assertSame('claude-opus-5', ModelResolver::resolve('claude-opus-5'));
        $this->assertSame('claude-opus-5', ModelResolver::resolve('opus-5'));
        $this->assertSame('claude-opus-5', ModelResolver::resolve('OPUS5'));
        $this->assertSame('claude-opus-5-5', ModelResolver::resolve('opus-5.5'));
    }

    public function test_version_aliases_stay_on_their_version(): void
    {
        // A newer model in the family must not move a version-specific alias.
        $this->assertSame('claude-fable-5-1', ModelResolver::resolve('fable-5.1'));
        $this->assertSame('claude-sonnet-5', ModelResolver::resolve('sonnet-5'));
        $this->assertSame('claude-haiku-4-5-20251001', ModelResolver::resolve('claude-haiku-4-5'));

        ModelResolver::register('claude-opus-6', 'opus', [], 20270101);
        $this->assertSame('claude-opus-6', ModelResolver::resolve('opus'));
        $this->assertSame('claude-opus-5-5', ModelResolver::resolve('opus-5.5'));
    }

    public function test_pinned_model_id_is_not_upgraded_to_family_latest(): void
    {
        // A config pinned to an older id must keep running that id, even though
        // a newer model exists in the same family.
        $this->assertSame('claude-opus-4-8', ModelResolver::resolve('claude-opus-4-8'));
        $this->assertSame('claude-opus-5', ModelResolver::resolve('claude-opus-5'));
        $this->assertSame('claude-sonnet-4-6', ModelResolver::resolve('claude-sonnet-4-6'));
    }

    public function test_passes_through_full_model_id(): void
    {
        $fullId = 'claude-haiku-4-5-20251001';
        // Full model IDs may also match, but should resolve correctly
        $resolved = ModelResolver::resolve($fullId);
        $this->assertSame($fullId, $resolved);
    }

    public function test_passes_through_unknown_model(): void
    {
        $this->assertSame('some-unknown-model-xyz', ModelResolver::resolve('some-unknown-model-xyz'));
    }

    public function test_custom_alias_takes_precedence(): void
    {
        ModelResolver::registerAliases(['opus' => 'my-custom-opus']);
        $this->assertSame('my-custom-opus', ModelResolver::resolve('OPUS'));
    }

    public function test_latest_in_family_returns_newest(): void
    {
        $latest = ModelResolver::latestInFamily('opus');
        $this->assertSame('claude-opus-5-5', $latest);
    }

    public function test_register_new_model_updates_latest(): void
    {
        // Register a newer opus model
        ModelResolver::register('claude-opus-6-20270101', 'opus', [], 20270101);
        $latest = ModelResolver::latestInFamily('opus');
        $this->assertSame('claude-opus-6-20270101', $latest);

        // Resolve alias should now return the new one
        $this->assertSame('claude-opus-6-20270101', ModelResolver::resolve('opus'));
    }

    public function test_family_models_sorted_newest_first(): void
    {
        $models = ModelResolver::familyModels('opus');
        $this->assertNotEmpty($models);
        // First should be newest
        $this->assertSame('claude-opus-5-5', $models[0]);
        $this->assertSame('claude-opus-5', $models[1]);
    }

    public function test_is_alias_returns_true_for_known(): void
    {
        $this->assertTrue(ModelResolver::isAlias('opus'));
        $this->assertTrue(ModelResolver::isAlias('SONNET'));
        $this->assertTrue(ModelResolver::isAlias('claude-haiku'));
    }

    public function test_is_alias_returns_false_for_unknown(): void
    {
        $this->assertFalse(ModelResolver::isAlias('totally-random-model'));
    }

    public function test_empty_string_passthrough(): void
    {
        $this->assertSame('', ModelResolver::resolve(''));
    }

    public function test_openai_aliases(): void
    {
        $this->assertSame('gpt-6.3-astra', ModelResolver::resolve('gpt-6'));
        $this->assertSame('gpt-6.3-astra', ModelResolver::resolve('astra'));
        $this->assertSame('gpt-6.2-sol', ModelResolver::resolve('sol'));
        $this->assertSame('gpt-6.1-terra', ModelResolver::resolve('terra'));
        $this->assertSame('gpt-6-luna', ModelResolver::resolve('luna'));
        $this->assertSame('gpt-5.6-sol', ModelResolver::resolve('gpt-5.6'));
    }

    public function test_gemini_alias_targets_gemini_4_hydrogen(): void
    {
        $this->assertSame('gemini-4-hydrogen', ModelResolver::resolve('gemini'));
        $this->assertSame('gemini-4-carbon', ModelResolver::resolve('carbon'));
    }

    public function test_all_families_lists_latest(): void
    {
        $families = ModelResolver::allFamilies();
        $this->assertArrayHasKey('opus', $families);
        $this->assertArrayHasKey('sonnet', $families);
        $this->assertArrayHasKey('haiku', $families);
    }

    /**
     * Helper: assert that $haystack contains $needle.
     */
    private function assertStringContains(string $needle, string $haystack): void
    {
        $this->assertTrue(
            str_contains($haystack, $needle),
            "Failed asserting that '{$haystack}' contains '{$needle}'",
        );
    }
}
