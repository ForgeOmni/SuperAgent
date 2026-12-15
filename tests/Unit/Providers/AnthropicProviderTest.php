<?php

declare(strict_types=1);

namespace SuperAgent\Tests\Unit\Providers;

use PHPUnit\Framework\TestCase;
use SuperAgent\Enums\StopReason;
use SuperAgent\Messages\UserMessage;
use SuperAgent\Providers\AnthropicProvider;
use SuperAgent\Thinking\ThinkingConfig;

/**
 * Request-shaping guarantees for the Anthropic path: the adaptive-only
 * surface (no budget_tokens, no sampling params, no assistant prefill), the
 * output_config.effort dial, and the Claude 5.5 generation's rules (thinking
 * modes, forced tool_choice, fast mode, display / block binding betas,
 * computer toolset).
 */
class AnthropicProviderTest extends TestCase
{
    public function test_name_is_anthropic(): void
    {
        $this->assertSame('anthropic', $this->provider()->name());
    }

    public function test_fable_thinking_is_adaptive_without_budget(): void
    {
        $body = $this->buildBody(
            $this->provider('claude-fable-5'),
            ['thinking' => ThinkingConfig::adaptive()],
        );
        $this->assertSame(['type' => 'adaptive'], $body['thinking']);
    }

    public function test_fable_drops_sampling_params(): void
    {
        $body = $this->buildBody(
            $this->provider('claude-fable-5'),
            ['temperature' => 0.7, 'top_p' => 0.9, 'top_k' => 40],
        );
        $this->assertArrayNotHasKey('temperature', $body);
        $this->assertArrayNotHasKey('top_p', $body);
        $this->assertArrayNotHasKey('top_k', $body);
    }

    public function test_fable_drops_assistant_prefill(): void
    {
        $body = $this->buildBody(
            $this->provider('claude-fable-5'),
            ['assistant_prefill' => 'Sure, here'],
        );
        $this->assertSame('user', end($body['messages'])['role']);
    }

    public function test_fable_effort_maps_to_output_config(): void
    {
        $body = $this->buildBody($this->provider('claude-fable-5'), ['reasoning_effort' => 'xhigh']);
        $this->assertSame(['effort' => 'xhigh'], $body['output_config']);

        $max = $this->buildBody($this->provider('claude-fable-5'), ['reasoning_effort' => 'max']);
        $this->assertSame(['effort' => 'max'], $max['output_config']);

        // "off"/unknown never poison the request.
        foreach (['off', 'bogus', ''] as $e) {
            $b = $this->buildBody($this->provider('claude-fable-5'), ['reasoning_effort' => $e]);
            $this->assertArrayNotHasKey('output_config', $b, "effort '{$e}' should be a no-op");
        }
    }

    public function test_opus_5_uses_the_adaptive_only_surface(): void
    {
        $body = $this->buildBody($this->provider('claude-opus-5'), [
            'thinking' => ThinkingConfig::enabled(20_000),
            'temperature' => 0.7,
            'top_p' => 0.9,
            'top_k' => 40,
            'assistant_prefill' => 'Sure, here',
            'reasoning_effort' => 'xhigh',
        ]);

        // budget_tokens 400s on Opus 5 — the fixed budget becomes adaptive.
        $this->assertSame(['type' => 'adaptive'], $body['thinking']);
        // Sampling params and the trailing prefill are removed (both 400).
        $this->assertArrayNotHasKey('temperature', $body);
        $this->assertArrayNotHasKey('top_p', $body);
        $this->assertArrayNotHasKey('top_k', $body);
        $this->assertSame('user', end($body['messages'])['role']);
        // Full effort ladder is available.
        $this->assertSame(['effort' => 'xhigh'], $body['output_config']);
    }

    public function test_opus_5_disabled_thinking_is_omitted_above_high_effort(): void
    {
        // `thinking: {type: disabled}` is rejected above `high` effort on Opus 5,
        // so disabled omits the key there rather than send `disabled`.
        $body = $this->buildBody($this->provider('claude-opus-5'), [
            'thinking' => ThinkingConfig::disabled(),
            'reasoning_effort' => 'max',
        ]);
        $this->assertArrayNotHasKey('thinking', $body);
        $this->assertSame(['effort' => 'max'], $body['output_config']);
    }

    public function test_opus_5_disabled_thinking_is_sent_at_high_or_below(): void
    {
        $body = $this->buildBody($this->provider('claude-opus-5'), [
            'thinking' => ThinkingConfig::disabled(),
            'reasoning_effort' => 'high',
        ]);
        $this->assertSame(['type' => 'disabled'], $body['thinking']);
    }

    public function test_default_model_is_opus_5_5(): void
    {
        $p = new AnthropicProvider(['api_key' => 'k']);
        $this->assertSame('claude-opus-5-5', $p->getModel());
    }

    public function test_effort_ignored_on_unsupported_model(): void
    {
        $body = $this->buildBody(
            $this->provider('claude-haiku-4-5-20251001'),
            ['reasoning_effort' => 'max'],
        );
        $this->assertArrayNotHasKey('output_config', $body);
    }

    public function test_haiku_4_5_keeps_sampling_and_prefill(): void
    {
        $body = $this->buildBody(
            $this->provider('claude-haiku-4-5-20251001'),
            [
                'temperature' => 0.5,
                'top_p' => 0.8,
                'assistant_prefill' => 'Sure',
                'thinking' => ThinkingConfig::disabled(),
            ],
        );
        $this->assertSame(0.5, $body['temperature']);
        $this->assertSame(0.8, $body['top_p']);
        $this->assertSame('assistant', end($body['messages'])['role']);
    }

    public function test_thinking_request_fragment_is_model_aware(): void
    {
        $this->assertSame(
            ['thinking' => ['type' => 'adaptive']],
            $this->provider('claude-fable-5')->thinkingRequestFragment(8000),
        );
        $this->assertSame(
            ['thinking' => ['type' => 'enabled', 'budget_tokens' => 8000]],
            $this->provider('claude-haiku-4-5-20251001')->thinkingRequestFragment(8000),
        );
    }

    public function test_reasoning_effort_fragment_tiers(): void
    {
        $p = $this->provider('claude-fable-5');
        $this->assertSame(['output_config' => ['effort' => 'low']], $p->reasoningEffortFragment('low'));
        $this->assertSame(['output_config' => ['effort' => 'high']], $p->reasoningEffortFragment('high'));
        $this->assertSame(['output_config' => ['effort' => 'max']], $p->reasoningEffortFragment('max'));
        $this->assertSame([], $p->reasoningEffortFragment('off'));
        $this->assertSame([], $p->reasoningEffortFragment('bogus'));
        // Unsupported model → always empty.
        $this->assertSame([], $this->provider('claude-haiku-4-5-20251001')->reasoningEffortFragment('max'));
    }

    public function test_opus_5_5_request_surface(): void
    {
        $tool = ['name' => 't', 'description' => 'd', 'input_schema' => ['type' => 'object']];
        $body = $this->buildBody($this->provider('claude-opus-5-5'), [
            'thinking' => ThinkingConfig::disabled(),
            'temperature' => 0.2,
            'assistant_prefill' => 'Sure',
            'tool_choice' => ['type' => 'tool', 'name' => 't'],
            'speed' => 'fast',
        ], [$tool]);

        // Thinking cannot be turned off on Opus 5.5 — the key is omitted.
        $this->assertArrayNotHasKey('thinking', $body);
        $this->assertArrayNotHasKey('temperature', $body);
        $this->assertSame('user', end($body['messages'])['role']);
        // Forced tool use is a 400 → auto.
        $this->assertSame(['type' => 'auto'], $body['tool_choice']);
        // Fast mode is GA on Opus 5.5 (no beta).
        $this->assertSame('fast', $body['speed']);
        $this->assertSame([], $this->betas($this->provider('claude-opus-5-5'), $body));
    }

    public function test_haiku_5_5_keeps_forced_tool_choice_and_can_disable_thinking(): void
    {
        $tool = ['name' => 't', 'description' => 'd', 'input_schema' => ['type' => 'object']];
        $body = $this->buildBody($this->provider('claude-haiku-5-5'), [
            'tool_choice' => ['type' => 'tool', 'name' => 't'],
            'thinking' => ThinkingConfig::disabled(),
            'speed' => 'fast',
        ], [$tool]);

        $this->assertSame(['type' => 'tool', 'name' => 't'], $body['tool_choice']);
        $this->assertSame(['type' => 'disabled'], $body['thinking']);
        // No fast mode on Haiku: dropped, not sent.
        $this->assertArrayNotHasKey('speed', $body);

        $xhigh = $this->buildBody($this->provider('claude-haiku-5-5'), [
            'thinking' => ThinkingConfig::disabled(),
            'reasoning_effort' => 'xhigh',
        ]);
        $this->assertArrayNotHasKey('thinking', $xhigh);
    }

    public function test_sonnet_5_5_between_tools(): void
    {
        $body = $this->buildBody($this->provider('claude-sonnet-5-5'), [
            'thinking' => ThinkingConfig::betweenTools(),
            'reasoning_effort' => 'medium',
            'thinking_display' => 'summarized',
        ]);
        // between_tools takes no other field.
        $this->assertSame(['type' => 'between_tools'], $body['thinking']);
        $this->assertSame(['effort' => 'medium'], $body['output_config']);
    }

    public function test_thinking_display_option_and_updates_beta(): void
    {
        $p = $this->provider('claude-sonnet-5-5');
        $body = $this->buildBody($p, ['thinking_display' => 'updates']);
        $this->assertSame(['type' => 'adaptive', 'display' => 'updates'], $body['thinking']);
        $this->assertSame(['thinking-display-updates-2026-08-18'], $this->betas($p, $body));

        // Without thinking on by default (Opus 4.8) the option alone sends nothing.
        $old = $this->buildBody($this->provider('claude-opus-4-8'), ['thinking_display' => 'summarized']);
        $this->assertArrayNotHasKey('thinking', $old);
    }

    public function test_block_binding_drop_block_on_fable_5_2(): void
    {
        $p = $this->provider('claude-fable-5-2');
        $body = $this->buildBody($p, ['thinking_block_binding' => 'drop_block', 'speed' => 'fast']);
        $this->assertSame(
            ['type' => 'adaptive', 'block_binding' => ['prefix_mismatch_behavior' => 'drop_block']],
            $body['thinking'],
        );
        $this->assertSame('fast', $body['speed']);
        $this->assertSame(['thinking-binding-controls-2026-08-01'], $this->betas($p, $body));
    }

    public function test_fast_mode_preview_on_opus_5_and_removed_on_opus_4_8(): void
    {
        $p = $this->provider('claude-opus-5');
        $body = $this->buildBody($p, ['speed' => 'fast']);
        $this->assertSame('fast', $body['speed']);
        $this->assertSame(['fast-mode-2026-02-01'], $this->betas($p, $body));

        $old = $this->buildBody($this->provider('claude-opus-4-8'), ['speed' => 'fast']);
        $this->assertArrayNotHasKey('speed', $old);
    }

    public function test_betas_merge_with_the_oauth_flag(): void
    {
        $p = new AnthropicProvider(['access_token' => 'tok', 'model' => 'claude-fable-5-2']);
        $body = $this->buildBody($p, ['thinking_block_binding' => 'drop_block']);
        $this->assertSame(
            ['oauth-2025-04-20', 'thinking-binding-controls-2026-08-01'],
            $this->betas($p, $body),
        );
    }

    public function test_computer_use_picks_the_toolset_on_the_5_5_generation(): void
    {
        $body = $this->buildBody($this->provider('claude-opus-5-5'), [
            'computer_use' => ['configs' => ['zoom' => ['enabled' => false]]],
        ]);
        $this->assertSame(
            [['type' => 'computer_toolset_20260801', 'configs' => ['zoom' => ['enabled' => false]]]],
            $body['tools'],
        );

        $p = $this->provider('claude-sonnet-4-6');
        $legacy = $this->buildBody($p, ['computer_use' => ['display_width_px' => 1280, 'display_height_px' => 800]]);
        $this->assertSame('computer_20251124', $legacy['tools'][0]['type']);
        $this->assertSame('computer', $legacy['tools'][0]['name']);
        $this->assertSame(['computer-use-2025-11-24'], $this->betas($p, $legacy));
    }

    public function test_api_version_2026_10_21_drops_sampling_on_every_claude_model(): void
    {
        $p = new AnthropicProvider(['api_key' => 'k', 'model' => 'claude-haiku-4-5-20251001', 'api_version' => '2026-10-21']);
        $body = $this->buildBody($p, ['temperature' => 0.3]);
        $this->assertArrayNotHasKey('temperature', $body);
    }

    public function test_non_claude_gateway_models_are_left_alone(): void
    {
        $body = $this->buildBody($this->provider('deepseek-v4-pro'), [
            'temperature' => 0.3,
            'speed' => 'fast',
            'thinking' => ThinkingConfig::adaptive(),
        ]);
        $this->assertSame(0.3, $body['temperature']);
        $this->assertArrayNotHasKey('speed', $body);
        $this->assertArrayNotHasKey('thinking', $body);
    }

    public function test_stream_keeps_signed_thinking_redacted_thinking_and_toolset_calls(): void
    {
        $events = [
            ['type' => 'message_start', 'message' => ['usage' => ['input_tokens' => 10, 'cache_read_input_tokens' => 4]]],
            // display: omitted — empty text, signature only.
            ['type' => 'content_block_start', 'index' => 0, 'content_block' => ['type' => 'thinking', 'thinking' => '']],
            ['type' => 'content_block_delta', 'index' => 0, 'delta' => ['type' => 'signature_delta', 'signature' => 'sig-A']],
            ['type' => 'content_block_stop', 'index' => 0],
            ['type' => 'content_block_start', 'index' => 1, 'content_block' => ['type' => 'redacted_thinking', 'data' => 'enc']],
            ['type' => 'content_block_stop', 'index' => 1],
            ['type' => 'content_block_start', 'index' => 2, 'content_block' => ['type' => 'text', 'text' => '']],
            ['type' => 'content_block_delta', 'index' => 2, 'delta' => ['type' => 'text_delta', 'text' => 'Clicking.']],
            ['type' => 'content_block_stop', 'index' => 2],
            ['type' => 'content_block_start', 'index' => 3, 'content_block' => ['type' => 'tool_use', 'id' => 'tu_1', 'name' => 'left_click', 'toolset_name' => 'computer', 'input' => []]],
            ['type' => 'content_block_delta', 'index' => 3, 'delta' => ['type' => 'input_json_delta', 'partial_json' => '{"coordinate":[1,2]}']],
            ['type' => 'content_block_stop', 'index' => 3],
            ['type' => 'message_delta', 'delta' => ['stop_reason' => 'tool_use'], 'usage' => ['output_tokens' => 7]],
            ['type' => 'message_stop'],
        ];
        $msg = $this->parse($events);

        $this->assertSame(['thinking', 'redacted_thinking', 'text', 'tool_use'], array_map(fn ($b) => $b->type, $msg->content));
        $this->assertSame('', $msg->content[0]->thinking);
        $this->assertSame('sig-A', $msg->content[0]->signature);
        $this->assertSame('enc', $msg->content[1]->data);
        $this->assertSame(['coordinate' => [1, 2]], $msg->content[3]->toolInput);
        $this->assertSame('computer', $msg->content[3]->meta('anthropic_toolset_name'));
        $this->assertSame(10, $msg->usage->inputTokens);
        $this->assertSame(7, $msg->usage->outputTokens);
        $this->assertSame(4, $msg->usage->cacheReadInputTokens);

        // Replayed verbatim on the next request; the tool_result echoes toolset_name.
        $wire = $this->provider('claude-opus-5-5')->formatMessages([
            $msg,
            new \SuperAgent\Messages\ToolResultMessage([\SuperAgent\Messages\ContentBlock::toolResult('tu_1', 'OK')]),
        ]);
        $this->assertSame(['type' => 'thinking', 'thinking' => '', 'signature' => 'sig-A'], $wire[0]['content'][0]);
        $this->assertSame(['type' => 'redacted_thinking', 'data' => 'enc'], $wire[0]['content'][1]);
        $this->assertSame('computer', $wire[0]['content'][3]['toolset_name']);
        $this->assertSame('computer', $wire[1]['content'][0]['toolset_name']);
    }

    public function test_refusal_stop_reason_keeps_stop_details(): void
    {
        $msg = $this->parse([
            ['type' => 'message_start', 'message' => ['usage' => ['input_tokens' => 3]]],
            ['type' => 'message_delta', 'delta' => [
                'stop_reason' => 'refusal',
                'stop_details' => ['type' => 'refusal', 'category' => 'cyber', 'explanation' => 'x'],
            ], 'usage' => ['output_tokens' => 1]],
        ]);
        $this->assertSame(StopReason::Refusal, $msg->stopReason);
        $this->assertSame('cyber', $msg->metadata['stop_details']['category']);
    }

    private function provider(string $model = 'claude-fable-5'): AnthropicProvider
    {
        return new AnthropicProvider(['api_key' => 'k', 'model' => $model]);
    }

    private function buildBody(AnthropicProvider $p, array $options, array $tools = []): array
    {
        $m = new \ReflectionMethod($p, 'buildRequestBody');

        return $m->invoke($p, [new UserMessage('hi')], $tools, 'sys', $options);
    }

    /** @return list<string> */
    private function betas(AnthropicProvider $p, array $body, array $options = []): array
    {
        return (new \ReflectionMethod($p, 'betasFor'))->invoke($p, $body, $options);
    }

    private function parse(array $events): \SuperAgent\Messages\AssistantMessage
    {
        $sse = '';
        foreach ($events as $e) {
            $sse .= 'event: ' . $e['type'] . "\n" . 'data: ' . json_encode($e) . "\n\n";
        }
        $p = $this->provider();
        $gen = (new \ReflectionMethod($p, 'parseSSEStream'))->invoke($p, \GuzzleHttp\Psr7\Utils::streamFor($sse), null);

        return iterator_to_array($gen, false)[0];
    }
}
