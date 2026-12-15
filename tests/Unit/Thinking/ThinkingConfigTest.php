<?php

declare(strict_types=1);

namespace SuperAgent\Tests\Unit\Thinking;

use PHPUnit\Framework\TestCase;
use SuperAgent\Thinking\ThinkingConfig;

class ThinkingConfigTest extends TestCase
{
    public function test_fable_is_a_thinking_model(): void
    {
        $this->assertTrue(ThinkingConfig::modelSupportsThinking('claude-fable-5'));
    }

    public function test_fable_uses_adaptive_surface(): void
    {
        $this->assertTrue(ThinkingConfig::modelSupportsAdaptiveThinking('claude-fable-5'));
    }

    public function test_opus_4_7_and_4_8_are_adaptive(): void
    {
        $this->assertTrue(ThinkingConfig::modelSupportsAdaptiveThinking('claude-opus-4-7'));
        $this->assertTrue(ThinkingConfig::modelSupportsAdaptiveThinking('claude-opus-4-8'));
    }

    public function test_opus_5_is_adaptive(): void
    {
        $this->assertTrue(ThinkingConfig::modelSupportsThinking('claude-opus-5'));
        $this->assertTrue(ThinkingConfig::modelSupportsAdaptiveThinking('claude-opus-5'));
    }

    public function test_sonnet_5_is_adaptive(): void
    {
        $this->assertTrue(ThinkingConfig::modelSupportsThinking('claude-sonnet-5'));
        $this->assertTrue(ThinkingConfig::modelSupportsAdaptiveThinking('claude-sonnet-5'));
    }

    public function test_haiku_4_5_is_the_last_budget_model(): void
    {
        $this->assertTrue(ThinkingConfig::modelSupportsThinking('claude-haiku-4-5-20251001'));
        $this->assertFalse(ThinkingConfig::modelSupportsAdaptiveThinking('claude-haiku-4-5-20251001'));
    }

    public function test_retired_claude_3_ids_are_not_thinking_models(): void
    {
        $this->assertFalse(ThinkingConfig::modelSupportsThinking('claude-3-5-sonnet-20241022'));
    }

    public function test_the_5_5_generation_is_adaptive_including_bedrock_ids(): void
    {
        foreach (['claude-opus-5-5', 'claude-sonnet-5-5', 'claude-haiku-5-5', 'claude-fable-5-2',
                  'global.anthropic.claude-opus-5-5', 'us.anthropic.claude-fable-5-2', 'claude-opus-4-6'] as $model) {
            $this->assertTrue(ThinkingConfig::modelSupportsAdaptiveThinking($model), $model);
        }
    }

    /**
     * Fable 5 / Opus 4.7 / 4.8 reject an explicit budget_tokens (400); the
     * thinking param must be the bare adaptive shape.
     */
    public function test_adaptive_models_emit_adaptive_without_budget(): void
    {
        $cfg = ThinkingConfig::adaptive();

        foreach (['claude-fable-5-2', 'claude-fable-5', 'claude-opus-5-5', 'claude-opus-5', 'claude-sonnet-5-5', 'claude-sonnet-5', 'claude-haiku-5-5', 'claude-opus-4-8', 'claude-opus-4-7', 'claude-sonnet-4-6'] as $model) {
            $param = $cfg->toApiParameter($model);
            $this->assertSame(['type' => 'adaptive'], $param, "unexpected shape for {$model}");
            $this->assertArrayNotHasKey('budget_tokens', $param, "budget_tokens leaked for {$model}");
        }
    }

    /**
     * Even when the caller asked for a fixed budget, an adaptive-only model must
     * not receive budget_tokens — switch to adaptive rather than 400.
     */
    public function test_enabled_mode_on_adaptive_model_falls_back_to_adaptive(): void
    {
        $cfg = ThinkingConfig::enabled(20000);
        $this->assertSame(['type' => 'adaptive'], $cfg->toApiParameter('claude-fable-5'));
    }

    public function test_legacy_model_keeps_budget_tokens(): void
    {
        $cfg = ThinkingConfig::enabled(8000);
        $this->assertSame(
            ['type' => 'enabled', 'budget_tokens' => 8000],
            $cfg->toApiParameter('claude-haiku-4-5-20251001'),
        );
    }

    public function test_disabled_is_omitted_where_thinking_cannot_be_turned_off(): void
    {
        foreach (['claude-fable-5', 'claude-fable-5-2', 'claude-opus-5-5', 'global.anthropic.claude-opus-5-5'] as $model) {
            $this->assertNull(ThinkingConfig::disabled()->toApiParameter($model), $model);
            $this->assertNull(ThinkingConfig::disabled()->toApiParameter($model, 'low'), $model);
        }
    }

    public function test_disabled_is_omitted_where_omitting_means_off(): void
    {
        foreach (['claude-opus-4-8', 'claude-sonnet-4-6', 'claude-haiku-4-5-20251001'] as $model) {
            $this->assertNull(ThinkingConfig::disabled()->toApiParameter($model), $model);
        }
    }

    public function test_haiku_5_5_disables_only_up_to_high_effort(): void
    {
        $cfg = ThinkingConfig::disabled();
        // Default effort is medium.
        $this->assertSame(['type' => 'disabled'], $cfg->toApiParameter('claude-haiku-5-5'));
        $this->assertSame(['type' => 'disabled'], $cfg->toApiParameter('claude-haiku-5-5', 'high'));
        $this->assertNull($cfg->toApiParameter('claude-haiku-5-5', 'xhigh'));
        $this->assertNull($cfg->toApiParameter('claude-haiku-5-5', 'max'));
    }

    public function test_opus_5_disables_only_up_to_high_effort(): void
    {
        $cfg = ThinkingConfig::disabled();
        $this->assertSame(['type' => 'disabled'], $cfg->toApiParameter('claude-opus-5'));
        $this->assertNull($cfg->toApiParameter('claude-opus-5', 'max'));
    }

    public function test_sonnet_5_5_turns_disabled_into_between_tools(): void
    {
        $cfg = ThinkingConfig::disabled();
        $this->assertSame(['type' => 'between_tools'], $cfg->toApiParameter('claude-sonnet-5-5'));
        $this->assertSame(['type' => 'between_tools'], $cfg->toApiParameter('claude-sonnet-5-5', 'low'));
        // between_tools is a 400 above high: leave thinking at its default.
        $this->assertNull($cfg->toApiParameter('claude-sonnet-5-5', 'xhigh'));
        // Sonnet 5 still accepts plain disabled.
        $this->assertSame(['type' => 'disabled'], $cfg->toApiParameter('claude-sonnet-5'));
    }

    public function test_between_tools_mode(): void
    {
        $cfg = ThinkingConfig::betweenTools()->withDisplay('summarized')->withBlockBinding();
        // between_tools takes no other field.
        $this->assertSame(['type' => 'between_tools'], $cfg->toApiParameter('claude-sonnet-5-5'));
        // Not available (or not at this effort): adaptive with the extras.
        $this->assertSame(
            ['type' => 'adaptive', 'display' => 'summarized', 'block_binding' => ['prefix_mismatch_behavior' => 'drop_block']],
            $cfg->toApiParameter('claude-sonnet-5-5', 'max'),
        );
        $this->assertSame(['type' => 'adaptive', 'display' => 'summarized'], $cfg->toApiParameter('claude-opus-4-8'));
    }

    public function test_display_and_block_binding(): void
    {
        $cfg = ThinkingConfig::adaptive()->withDisplay('updates')->withBlockBinding('drop_block');
        $this->assertSame(
            ['type' => 'adaptive', 'display' => 'updates', 'block_binding' => ['prefix_mismatch_behavior' => 'drop_block']],
            $cfg->toApiParameter('claude-fable-5-2'),
        );
        // Opus 4.8 has neither display updates nor thinking binding.
        $this->assertSame(['type' => 'adaptive', 'display' => 'omitted'], $cfg->toApiParameter('claude-opus-4-8'));
        // Immutable.
        $this->assertNull(ThinkingConfig::adaptive()->getDisplay());
    }

    public function test_unknown_model_returns_null(): void
    {
        $this->assertNull(ThinkingConfig::adaptive()->toApiParameter('gpt-4o'));
    }
}
