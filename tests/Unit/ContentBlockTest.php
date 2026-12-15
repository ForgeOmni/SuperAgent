<?php

namespace SuperAgent\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SuperAgent\Messages\ContentBlock;

class ContentBlockTest extends TestCase
{
    public function test_text_block(): void
    {
        $block = ContentBlock::text('hello');

        $this->assertSame('text', $block->type);
        $this->assertSame('hello', $block->text);
        $this->assertSame(['type' => 'text', 'text' => 'hello'], $block->toArray());
    }

    public function test_tool_use_block(): void
    {
        $block = ContentBlock::toolUse('id_1', 'get_weather', ['city' => 'Tokyo']);

        $this->assertSame('tool_use', $block->type);
        $this->assertSame('id_1', $block->toolUseId);
        $this->assertSame('get_weather', $block->toolName);
        $this->assertSame(['city' => 'Tokyo'], $block->toolInput);
        $this->assertSame([
            'type' => 'tool_use',
            'id' => 'id_1',
            'name' => 'get_weather',
            'input' => ['city' => 'Tokyo'],
        ], $block->toArray());
    }

    public function test_tool_result_block(): void
    {
        $block = ContentBlock::toolResult('id_1', 'sunny', false);

        $this->assertSame('tool_result', $block->type);
        $this->assertSame('id_1', $block->toolUseId);
        $this->assertSame('sunny', $block->content);
        $arr = $block->toArray();
        $this->assertSame('tool_result', $arr['type']);
        $this->assertSame('id_1', $arr['tool_use_id']);
        $this->assertSame('sunny', $arr['content']);
    }

    public function test_tool_result_error_block(): void
    {
        $block = ContentBlock::toolResult('id_2', 'fail', true);

        $arr = $block->toArray();
        $this->assertTrue($arr['is_error']);
    }

    public function test_thinking_block(): void
    {
        $block = ContentBlock::thinking('let me think...');

        $this->assertSame('thinking', $block->type);
        $this->assertSame('let me think...', $block->thinking);
        $this->assertSame(['type' => 'thinking', 'thinking' => 'let me think...'], $block->toArray());
    }

    public function test_signed_thinking_block(): void
    {
        $block = ContentBlock::thinking('', 'sig');

        $this->assertSame(['type' => 'thinking', 'thinking' => '', 'signature' => 'sig'], $block->toArray());
        // withMeta keeps the signature.
        $this->assertSame('sig', $block->withMeta(['x' => 1])->signature);
    }

    public function test_redacted_thinking_block(): void
    {
        $block = ContentBlock::redactedThinking('enc');

        $this->assertSame('redacted_thinking', $block->type);
        $this->assertSame(['type' => 'redacted_thinking', 'data' => 'enc'], $block->toArray());
    }

    public function test_serializer_round_trips_signature_and_redacted_data(): void
    {
        $msg = new \SuperAgent\Messages\AssistantMessage();
        $msg->content = [ContentBlock::thinking('t', 'sig'), ContentBlock::redactedThinking('enc')];
        $msg->stopReason = \SuperAgent\Enums\StopReason::Refusal;

        $back = \SuperAgent\Messages\MessageSerializer::decode(
            json_decode(json_encode(\SuperAgent\Messages\MessageSerializer::encode($msg)), true)
        );

        $this->assertSame('sig', $back->content[0]->signature);
        $this->assertSame('enc', $back->content[1]->data);
        $this->assertSame(\SuperAgent\Enums\StopReason::Refusal, $back->stopReason);
    }

    public function test_serializer_reads_pre_signature_transcripts(): void
    {
        $back = \SuperAgent\Messages\MessageSerializer::decode([
            'kind' => 'assistant',
            'content' => [['type' => 'thinking', 'thinking' => 'old']],
        ]);

        $this->assertSame('old', $back->content[0]->thinking);
        $this->assertNull($back->content[0]->signature);
    }
}
