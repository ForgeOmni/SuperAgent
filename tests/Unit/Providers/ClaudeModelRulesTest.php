<?php

declare(strict_types=1);

namespace SuperAgent\Tests\Unit\Providers;

use PHPUnit\Framework\TestCase;
use SuperAgent\Providers\ClaudeModelRules as R;

class ClaudeModelRulesTest extends TestCase
{
    public function test_platform_ids_canonicalise_to_first_party_ids(): void
    {
        $this->assertSame('claude-opus-5-5', R::canonicalId('global.anthropic.claude-opus-5-5'));
        $this->assertSame('claude-fable-5-2', R::canonicalId('us.anthropic.claude-fable-5-2'));
        $this->assertSame('claude-opus-4-6', R::canonicalId('anthropic.claude-opus-4-6-v1'));
        $this->assertSame('claude-haiku-4-5-20251001', R::canonicalId('anthropic.claude-haiku-4-5-20251001-v1:0'));
        $this->assertSame('claude-haiku-4-5', R::canonicalId('claude-haiku-4-5@20251001'));
        $this->assertSame('claude-opus-5-5', R::canonicalId('publishers/anthropic/models/claude-opus-5-5'));
        $this->assertSame('claude-sonnet-5-5', R::canonicalId('claude-sonnet-5-5[1m]'));
    }

    public function test_parse(): void
    {
        $this->assertSame(['family' => 'opus', 'major' => 5, 'minor' => 5, 'version' => 505], R::parse('claude-opus-5-5'));
        $this->assertSame(505, R::parse('opus-5.5')['version']);
        $this->assertSame(500, R::parse('claude-opus-5')['version']);
        $this->assertSame(405, R::parse('claude-haiku-4-5-20251001')['version']);
        $this->assertSame('fable', R::parse('claude-mythos-5-2')['family']);
        $this->assertNull(R::parse('claude-3-5-sonnet-20241022'));
        $this->assertNull(R::parse('deepseek-v4-pro'));
    }

    public function test_bedrock_ids_follow_the_first_party_rules(): void
    {
        foreach (['global.anthropic.claude-opus-5-5', 'eu.anthropic.claude-opus-5-5', 'claude-opus-5-5'] as $id) {
            $this->assertTrue(R::rejectsForcedToolChoice($id), $id);
            $this->assertTrue(R::thinkingAlwaysOn($id), $id);
            $this->assertTrue(R::rejectsSamplingParams($id), $id);
            $this->assertSame('medium', R::defaultEffort($id), $id);
        }
        $this->assertTrue(R::supportsBetweenTools('global.anthropic.claude-sonnet-5-5'));
        $this->assertSame('high', R::thinkingDisableMaxEffort('global.anthropic.claude-haiku-5-5'));
        $this->assertFalse(R::rejectsForcedToolChoice('global.anthropic.claude-haiku-5-5'));
    }

    public function test_unknown_future_snapshots_get_family_rules(): void
    {
        // Not in the catalog: falls back to the version rules.
        $this->assertTrue(R::rejectsForcedToolChoice('claude-opus-5-7'));
        $this->assertTrue(R::thinkingAlwaysOn('claude-fable-5-9'));
        $this->assertTrue(R::supportsBetweenTools('claude-sonnet-5-6'));
        $this->assertTrue(R::rejectsPrefill('claude-haiku-5-6'));
    }

    public function test_effort_defaults(): void
    {
        $this->assertSame('high', R::defaultEffort('claude-fable-5-2'));
        $this->assertSame('medium', R::defaultEffort('claude-opus-5-5'));
        $this->assertSame('high', R::defaultEffort('claude-sonnet-5-5'));
        $this->assertSame('medium', R::defaultEffort('claude-haiku-5-5'));
        $this->assertSame('high', R::defaultEffort('claude-opus-5'));
    }

    public function test_effort_fragment(): void
    {
        $this->assertSame(['output_config' => ['effort' => 'xhigh']], R::effortFragment('claude-haiku-5-5', 'xhigh'));
        // xhigh arrived with Opus 4.7.
        $this->assertSame(['output_config' => ['effort' => 'high']], R::effortFragment('claude-opus-4-6', 'xhigh'));
        $this->assertSame([], R::effortFragment('claude-haiku-4-5-20251001', 'high'));
        $this->assertSame([], R::effortFragment('deepseek-v4-pro', 'high'));
    }

    public function test_computer_tool_versions(): void
    {
        foreach (['claude-opus-5-5', 'claude-sonnet-5-5', 'claude-haiku-5-5', 'claude-fable-5-2'] as $m) {
            $this->assertSame(R::COMPUTER_TOOLSET, R::computerToolType($m), $m);
        }
        $this->assertSame(R::COMPUTER_TOOL_20251124, R::computerToolType('global.anthropic.claude-opus-5-5', R::PLATFORM_BEDROCK));
        $this->assertSame(R::COMPUTER_TOOL_20251124, R::computerToolType('claude-opus-5'));
        $this->assertSame(R::COMPUTER_TOOL_20250124, R::computerToolType('claude-haiku-4-5-20251001'));
        $this->assertSame(['type' => R::COMPUTER_TOOLSET], R::computerToolDefinition('claude-opus-5-5'));
    }

    public function test_fast_mode(): void
    {
        $this->assertTrue(R::supportsFastMode('claude-opus-5-5'));
        $this->assertTrue(R::supportsFastMode('claude-fable-5-2'));
        $this->assertTrue(R::supportsFastMode('claude-opus-5'));
        $this->assertTrue(R::fastModeNeedsPreviewBeta('claude-opus-5'));
        $this->assertFalse(R::supportsFastMode('claude-opus-4-8'));
        $this->assertFalse(R::supportsFastMode('claude-sonnet-5-5'));
        $this->assertFalse(R::supportsFastMode('global.anthropic.claude-opus-5-5', R::PLATFORM_BEDROCK));
    }
}
