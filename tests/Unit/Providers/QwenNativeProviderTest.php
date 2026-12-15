<?php

declare(strict_types=1);

namespace SuperAgent\Tests\Unit\Providers;

use PHPUnit\Framework\TestCase;
use SuperAgent\Exceptions\ProviderException;
use SuperAgent\Messages\UserMessage;
use SuperAgent\Providers\QwenNativeProvider;

class QwenNativeProviderTest extends TestCase
{
    public function test_constructor_requires_api_key(): void
    {
        $this->expectException(ProviderException::class);
        new QwenNativeProvider([]);
    }

    public function test_default_region_is_intl_singapore(): void
    {
        $p = new QwenNativeProvider(['api_key' => 'k']);
        $this->assertSame('intl', $p->getRegion());
        $this->assertSame('dashscope-intl.aliyuncs.com', $this->host($p));
    }

    public function test_us_region_maps_to_virginia(): void
    {
        $p = new QwenNativeProvider(['api_key' => 'k', 'region' => 'us']);
        $this->assertSame('dashscope-us.aliyuncs.com', $this->host($p));
    }

    public function test_cn_region_maps_to_beijing(): void
    {
        $p = new QwenNativeProvider(['api_key' => 'k', 'region' => 'cn']);
        $this->assertSame('dashscope.aliyuncs.com', $this->host($p));
    }

    public function test_hk_region_maps_to_hong_kong(): void
    {
        $p = new QwenNativeProvider(['api_key' => 'k', 'region' => 'hk']);
        $this->assertSame('cn-hongkong.dashscope.aliyuncs.com', $this->host($p));
    }

    public function test_unknown_region_throws(): void
    {
        $this->expectException(ProviderException::class);
        new QwenNativeProvider(['api_key' => 'k', 'region' => 'eu']);
    }

    public function test_name_is_qwen(): void
    {
        $p = new QwenNativeProvider(['api_key' => 'k']);
        $this->assertSame('qwen', $p->name());
    }

    public function test_default_model_is_qwen4_max(): void
    {
        $p = new QwenNativeProvider(['api_key' => 'k']);
        $this->assertSame('qwen4-max', $p->getModel());
    }

    public function test_request_body_shape_is_dashscope_native(): void
    {
        // DashScope native format has top-level `input.messages` and `parameters`,
        // not flat `messages` + OpenAI-style top-level fields.
        $p = new QwenNativeProvider(['api_key' => 'k']);
        $body = $this->buildBody($p, [new UserMessage('hi')], [], 'you are helpful', []);

        $this->assertArrayHasKey('model', $body);
        $this->assertArrayHasKey('input', $body);
        $this->assertArrayHasKey('parameters', $body);
        $this->assertSame('qwen4-max', $body['model']);
        $this->assertArrayHasKey('messages', $body['input']);
        $this->assertArrayNotHasKey('messages', $body);  // NOT at top level
        // Role can be the Role enum (from UserMessage) or string (from system
        // prompt literal) — normalise for the assertion.
        $roleToStr = fn ($r) => is_string($r) ? $r : $r->value;
        $this->assertSame('system', $roleToStr($body['input']['messages'][0]['role']));
        $this->assertSame('user', $roleToStr($body['input']['messages'][1]['role']));
    }

    public function test_parameters_has_result_format_message_and_incremental(): void
    {
        $p = new QwenNativeProvider(['api_key' => 'k']);
        $body = $this->buildBody($p, [new UserMessage('hi')], [], null, []);
        $this->assertSame('message', $body['parameters']['result_format']);
        $this->assertTrue($body['parameters']['incremental_output']);
    }

    public function test_enable_thinking_option_adds_parameter(): void
    {
        $p = new QwenNativeProvider(['api_key' => 'k']);
        $body = $this->buildBody($p, [new UserMessage('hi')], [], null, [
            'enable_thinking' => true,
            'thinking_budget' => 3000,
        ]);
        $this->assertTrue($body['parameters']['enable_thinking']);
        $this->assertSame(3000, $body['parameters']['thinking_budget']);
    }

    public function test_enable_code_interpreter_adds_parameter(): void
    {
        $p = new QwenNativeProvider(['api_key' => 'k']);
        $body = $this->buildBody($p, [new UserMessage('hi')], [], null, [
            'enable_code_interpreter' => true,
        ]);
        $this->assertTrue($body['parameters']['enable_code_interpreter']);
    }

    public function test_thinking_and_code_interpreter_absent_by_default(): void
    {
        $p = new QwenNativeProvider(['api_key' => 'k']);
        $body = $this->buildBody($p, [new UserMessage('hi')], [], null, []);
        $this->assertArrayNotHasKey('enable_thinking', $body['parameters']);
        $this->assertArrayNotHasKey('enable_code_interpreter', $body['parameters']);
    }

    public function test_effort_and_preserve_thinking_parameters(): void
    {
        $p = new QwenNativeProvider(['api_key' => 'k']);
        $body = $this->buildBody($p, [new UserMessage('hi')], [], null, [
            'reasoning_effort' => 'max',
            'preserve_thinking' => true,
        ]);
        $this->assertTrue($body['parameters']['enable_thinking']);
        $this->assertSame('xhigh', $body['parameters']['reasoning_effort']);
        $this->assertTrue($body['parameters']['preserve_thinking']);

        $off = $this->buildBody($p, [new UserMessage('hi')], [], null, ['reasoning_effort' => 'off']);
        $this->assertFalse($off['parameters']['enable_thinking']);
        $this->assertArrayNotHasKey('reasoning_effort', $off['parameters']);
    }

    public function test_qwen4_replays_reasoning_content(): void
    {
        $assistant = new \SuperAgent\Messages\AssistantMessage();
        $assistant->content = [
            \SuperAgent\Messages\ContentBlock::thinking('step 1'),
            \SuperAgent\Messages\ContentBlock::toolUse('c1', 'search', ['q' => 'x']),
        ];
        $p = new QwenNativeProvider(['api_key' => 'k']);
        $wire = $p->formatMessages([new UserMessage('hi'), $assistant]);
        $this->assertSame('step 1', $wire[1]['reasoning_content']);

        $old = new QwenNativeProvider(['api_key' => 'k', 'model' => 'qwen3.7-max']);
        $this->assertArrayNotHasKey('reasoning_content', $old->formatMessages([new UserMessage('hi'), $assistant])[1]);
    }

    public function test_stream_parser_builds_assistant_message(): void
    {
        $sse = 'data:' . json_encode(['output' => ['choices' => [['message' => ['content' => 'hi there'], 'finish_reason' => 'stop']]],
            'usage' => ['input_tokens' => 5, 'output_tokens' => 2]]) . "\n";
        $p = new QwenNativeProvider(['api_key' => 'k']);
        $m = new \ReflectionMethod($p, 'parseSSEStream');
        $msg = $m->invoke($p, \GuzzleHttp\Psr7\Utils::streamFor($sse), null)->current();

        $this->assertSame('hi there', $msg->text());
        $this->assertSame(5, $msg->usage->inputTokens);
        $this->assertSame(\SuperAgent\Enums\StopReason::EndTurn, $msg->stopReason);
    }

    private function buildBody(
        QwenNativeProvider $p,
        array $messages,
        array $tools,
        ?string $system,
        array $options,
    ): array {
        $m = (new \ReflectionObject($p))->getMethod('buildRequestBody');
        return $m->invoke($p, $messages, $tools, $system, $options);
    }

    private function host(QwenNativeProvider $p): string
    {
        $r = new \ReflectionObject($p);
        $prop = $r->getProperty('client');
        $client = $prop->getValue($p);
        return parse_url((string) $client->getConfig('base_uri'), PHP_URL_HOST);
    }
}
