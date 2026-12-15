<?php

declare(strict_types=1);

namespace SuperAgent\Tests\Unit\Providers;

use PHPUnit\Framework\TestCase;
use SuperAgent\Enums\StopReason;
use SuperAgent\Exceptions\ProviderException;
use SuperAgent\Messages\UserMessage;
use SuperAgent\Providers\BedrockProvider;
use SuperAgent\Thinking\ThinkingConfig;

/**
 * Bedrock request shaping and stream parsing, without the AWS SDK: the
 * provider is built without its constructor and driven through reflection.
 */
class BedrockProviderTest extends TestCase
{
    public function test_body_follows_the_first_party_rules_for_inference_profile_ids(): void
    {
        $tool = ['name' => 't', 'description' => 'd', 'input_schema' => ['type' => 'object']];
        $body = $this->buildBody('global.anthropic.claude-opus-5-5', [
            'temperature' => 0.7,
            'tool_choice' => ['type' => 'any'],
            'thinking' => ThinkingConfig::disabled(),
            'reasoning_effort' => 'low',
            'speed' => 'fast',
        ], [$tool]);

        $this->assertSame('bedrock-2023-05-31', $body['anthropic_version']);
        $this->assertArrayNotHasKey('model', $body);
        $this->assertArrayNotHasKey('stream', $body);
        // No default temperature any more, and the caller's is dropped (400 on Opus 5.5).
        $this->assertArrayNotHasKey('temperature', $body);
        $this->assertSame(['type' => 'auto'], $body['tool_choice']);
        $this->assertArrayNotHasKey('thinking', $body);
        $this->assertSame(['effort' => 'low'], $body['output_config']);
        // No fast mode on Bedrock.
        $this->assertArrayNotHasKey('speed', $body);
    }

    public function test_betas_go_in_the_body_and_computer_use_keeps_the_legacy_tool(): void
    {
        $body = $this->buildBody('us.anthropic.claude-fable-5-2', [
            'thinking_block_binding' => 'drop_block',
            'computer_use' => true,
        ]);

        $this->assertSame('computer_20251124', $body['tools'][0]['type']);
        $this->assertSame(
            ['thinking-binding-controls-2026-08-01', 'computer-use-2025-11-24'],
            $body['anthropic_beta'],
        );
    }

    public function test_haiku_4_5_keeps_sampling(): void
    {
        $body = $this->buildBody('anthropic.claude-haiku-4-5-20251001-v1:0', ['temperature' => 0.3]);
        $this->assertSame(0.3, $body['temperature']);
    }

    public function test_stream_parses_tools_thinking_and_refusal(): void
    {
        $p = $this->provider('global.anthropic.claude-sonnet-5-5');
        $chunks = [
            ['type' => 'message_start', 'message' => ['usage' => ['input_tokens' => 5]]],
            ['type' => 'content_block_start', 'index' => 0, 'content_block' => ['type' => 'thinking', 'thinking' => '']],
            ['type' => 'content_block_delta', 'index' => 0, 'delta' => ['type' => 'signature_delta', 'signature' => 'sig']],
            ['type' => 'content_block_stop', 'index' => 0],
            ['type' => 'content_block_start', 'index' => 1, 'content_block' => ['type' => 'tool_use', 'id' => 'tu', 'name' => 'get', 'input' => []]],
            ['type' => 'content_block_delta', 'index' => 1, 'delta' => ['type' => 'input_json_delta', 'partial_json' => '{"a":1}']],
            ['type' => 'content_block_stop', 'index' => 1],
            ['type' => 'message_delta', 'delta' => ['stop_reason' => 'tool_use'], 'usage' => ['output_tokens' => 9]],
        ];
        $events = array_map(fn ($c) => ['chunk' => ['bytes' => json_encode($c)]], $chunks);

        $msg = iterator_to_array((new \ReflectionMethod($p, 'parseAnthropicStream'))->invoke($p, $events, null), false)[0];

        $this->assertSame(['thinking', 'tool_use'], array_map(fn ($b) => $b->type, $msg->content));
        $this->assertSame('sig', $msg->content[0]->signature);
        $this->assertSame(['a' => 1], $msg->content[1]->toolInput);
        $this->assertSame(StopReason::ToolUse, $msg->stopReason);
        $this->assertSame(9, $msg->usage->outputTokens);

        $refusal = iterator_to_array((new \ReflectionMethod($p, 'parseAnthropicStream'))->invoke($p, [
            ['chunk' => ['bytes' => json_encode(['type' => 'message_delta', 'delta' => ['stop_reason' => 'refusal', 'stop_details' => ['category' => 'bio']]])]],
        ], null), false)[0];
        $this->assertSame(StopReason::Refusal, $refusal->stopReason);
        $this->assertSame('bio', $refusal->metadata['stop_details']['category']);
    }

    public function test_stream_exception_events_raise(): void
    {
        $p = $this->provider('global.anthropic.claude-sonnet-5-5');
        $this->expectException(ProviderException::class);
        iterator_to_array((new \ReflectionMethod($p, 'parseAnthropicStream'))->invoke($p, [
            ['throttlingException' => ['message' => 'slow down']],
        ], null));
    }

    public function test_non_anthropic_models_are_rejected(): void
    {
        $p = $this->provider('amazon.titan-text-express-v1');
        $this->expectException(ProviderException::class);
        iterator_to_array($p->chat([new UserMessage('hi')]));
    }

    public function test_supported_models_are_current_claude_ids(): void
    {
        $models = $this->provider('global.anthropic.claude-sonnet-5-5')->getSupportedModels();
        $this->assertContains('global.anthropic.claude-opus-5-5', $models);
        foreach ($models as $id) {
            $this->assertStringContainsString('anthropic.claude', $id);
            $this->assertStringNotContainsString('claude-3', $id);
        }
    }

    private function provider(string $model): BedrockProvider
    {
        $p = (new \ReflectionClass(BedrockProvider::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(BedrockProvider::class, 'model'))->setValue($p, $model);
        (new \ReflectionProperty(BedrockProvider::class, 'maxTokens'))->setValue($p, 4096);
        (new \ReflectionProperty(BedrockProvider::class, 'maxRetries'))->setValue($p, 0);

        return $p;
    }

    private function buildBody(string $model, array $options, array $tools = []): array
    {
        $p = $this->provider($model);

        return (new \ReflectionMethod($p, 'buildAnthropicRequestBody'))->invoke($p, [new UserMessage('hi')], $tools, 'sys', $options);
    }
}
