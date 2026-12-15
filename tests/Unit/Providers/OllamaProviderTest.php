<?php

declare(strict_types=1);

namespace SuperAgent\Tests\Unit\Providers;

use GuzzleHttp\Psr7\Utils;
use PHPUnit\Framework\TestCase;
use SuperAgent\Enums\StopReason;
use SuperAgent\Messages\AssistantMessage;
use SuperAgent\Messages\UserMessage;
use SuperAgent\Providers\OllamaProvider;

class OllamaProviderTest extends TestCase
{
    public function test_default_model_is_gemma4(): void
    {
        $this->assertSame('gemma4', (new OllamaProvider([]))->getModel());
    }

    public function test_catalog_models_use_native_tools(): void
    {
        $p = new OllamaProvider([]);
        $m = new \ReflectionMethod($p, 'supportsNativeTools');
        $this->assertTrue($m->invoke($p, 'gemma4'));
        $this->assertTrue($m->invoke($p, 'qwen3.8:27b'), 'pull tags resolve to the base catalog entry');
        $this->assertFalse($m->invoke($p, 'my-custom-finetune'), 'unlisted models fall back to emulation');
    }

    public function test_capabilities_are_read_from_the_ollama_block_only(): void
    {
        // `qwen3.8` is also an alias of a hosted Qwen model; the Ollama
        // entry (256K ctx) must win.
        $caps = OllamaProvider::catalogCapabilities('qwen3.8');
        $this->assertSame(262144, $caps['max_context']);
    }

    public function test_think_option_passes_through(): void
    {
        $p = new OllamaProvider([]);
        $m = new \ReflectionMethod($p, 'buildRequestBody');
        $body = $m->invoke($p, [new UserMessage('hi')], null, ['think' => 'high']);
        $this->assertSame('high', $body['think']);
        $this->assertArrayNotHasKey('think', $m->invoke($p, [new UserMessage('hi')], null, []));
    }

    public function test_stream_with_native_tool_calls_and_thinking(): void
    {
        $ndjson = implode("\n", [
            json_encode(['message' => ['role' => 'assistant', 'content' => '', 'thinking' => 'need weather']]),
            json_encode(['message' => ['role' => 'assistant', 'content' => '', 'tool_calls' => [
                ['function' => ['name' => 'get_weather', 'arguments' => ['city' => 'Paris']]],
            ]]]),
            json_encode(['message' => ['role' => 'assistant', 'content' => ''], 'done' => true,
                'done_reason' => 'stop', 'prompt_eval_count' => 12, 'eval_count' => 7]),
        ]) . "\n";

        $msg = $this->parse($ndjson);

        $this->assertSame(StopReason::ToolUse, $msg->stopReason);
        $this->assertSame('thinking', $msg->content[0]->type);
        $this->assertSame('need weather', $msg->content[0]->thinking);
        $this->assertSame('tool_use', $msg->content[1]->type);
        $this->assertSame('get_weather', $msg->content[1]->toolName);
        $this->assertSame(['city' => 'Paris'], $msg->content[1]->toolInput);
        $this->assertSame(12, $msg->usage->inputTokens);
        $this->assertSame(7, $msg->usage->outputTokens);
    }

    public function test_stream_text_only_and_length_stop(): void
    {
        $ndjson = json_encode(['message' => ['content' => 'Hel']]) . "\n"
            . json_encode(['message' => ['content' => 'lo']]) . "\n"
            . json_encode(['message' => ['content' => ''], 'done' => true, 'done_reason' => 'length']);

        $msg = $this->parse($ndjson);

        $this->assertSame(StopReason::MaxTokens, $msg->stopReason);
        $this->assertCount(1, $msg->content);
        $this->assertSame('Hello', $msg->content[0]->text);
    }

    private function parse(string $ndjson): AssistantMessage
    {
        $p = new OllamaProvider([]);
        $m = new \ReflectionMethod($p, 'parseJsonStream');
        return $m->invoke($p, Utils::streamFor($ndjson), null)->current();
    }
}
