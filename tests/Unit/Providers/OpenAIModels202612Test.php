<?php

declare(strict_types=1);

namespace SuperAgent\Tests\Unit\Providers;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use SuperAgent\Exceptions\FeatureNotSupportedException;
use SuperAgent\Messages\AssistantMessage;
use SuperAgent\Messages\UserMessage;
use SuperAgent\Providers\OpenAIProvider;
use SuperAgent\Providers\OpenAIResponsesProvider;
use SuperAgent\Tools\Tool;
use SuperAgent\Tools\ToolResult;

/**
 * The 2026-12 OpenAI lineup (GPT-6.3 Astra default, 6.2 Astra/Sol, 6.1
 * Terra/Sol, 6 Sol/Luna): effort clamping, Chat Completions tool routing,
 * service tiers, prompt-cache retention, persistent reasoning, video_read.
 */
class OpenAIModels202612Test extends TestCase
{
    // ---------------- Defaults ----------------

    public function test_both_openai_providers_default_to_gpt_6_3_astra(): void
    {
        $this->assertSame('gpt-6.3-astra', (new OpenAIProvider(['api_key' => 'k']))->getModel());
        $this->assertSame('gpt-6.3-astra', (new OpenAIResponsesProvider(['api_key' => 'k']))->getModel());
    }

    public function test_supported_models_come_from_the_catalog(): void
    {
        $models = (new OpenAIProvider(['api_key' => 'k']))->getSupportedModels();
        $this->assertContains('gpt-6.3-astra', $models);
        $this->assertContains('gpt-6-luna', $models);
        foreach (['gpt-4o', 'gpt-5', 'gpt-5-mini', 'o1-mini', 'gpt-5.3-codex-spark'] as $gone) {
            $this->assertNotContains($gone, $models);
        }
    }

    // ---------------- Effort clamping ----------------

    /** @return iterable<string, array{string, string, string}> */
    public static function effortCases(): iterable
    {
        yield '6.2-sol rejects none'       => ['gpt-6.2-sol',   'none',    'low'];
        yield '6.2-astra rejects off'      => ['gpt-6.2-astra', 'off',     'low'];
        yield '6.1-sol rejects none'       => ['gpt-6.1-sol',   'none',    'low'];
        yield '6.3-astra minimal → low'    => ['gpt-6.3-astra', 'minimal', 'low'];
        yield '6.3-astra keeps max'        => ['gpt-6.3-astra', 'max',     'max'];
        yield '6-astra rejects none'       => ['gpt-6-astra',   'none',    'low'];
        yield '6.1-terra keeps none'       => ['gpt-6.1-terra', 'none',    'none'];
        yield '6-luna keeps max'           => ['gpt-6-luna',    'max',     'max'];
        yield '6-sol ultra → max'          => ['gpt-6-sol',     'ultra',   'max'];
        yield '5.6-sol keeps none'         => ['gpt-5.6-sol',   'disabled', 'none'];
        yield '5.5 clamps max to xhigh'    => ['gpt-5.5',       'max',     'xhigh'];
        yield 'unknown model passes'       => ['my-azure-deployment', 'none', 'none'];
    }

    /** @dataProvider effortCases */
    public function test_effort_is_clamped_to_the_model_dial(string $model, string $asked, string $sent): void
    {
        $responses = new OpenAIResponsesProvider(['api_key' => 'k', 'model' => $model]);
        $this->assertSame(['reasoning' => ['effort' => $sent]], $responses->reasoningEffortFragment($asked));

        $chat = new OpenAIProvider(['api_key' => 'k', 'model' => $model]);
        $this->assertSame(['reasoning_effort' => $sent], $chat->reasoningEffortFragment($asked));
    }

    // ---------------- Chat Completions body ----------------

    public function test_chat_body_uses_the_reasoning_model_surface(): void
    {
        $p = new OpenAIProvider(['api_key' => 'k', 'model' => 'gpt-6.2-sol']);
        $body = $this->chatBody($p, ['reasoning_effort' => 'none', 'temperature' => 0.2]);

        $this->assertSame('low', $body['reasoning_effort']);
        $this->assertArrayHasKey('max_completion_tokens', $body);
        $this->assertArrayNotHasKey('max_tokens', $body);
        // Sampling params are only accepted at effort `none`.
        $this->assertArrayNotHasKey('temperature', $body);
    }

    public function test_chat_body_keeps_explicit_temperature_at_effort_none(): void
    {
        $p = new OpenAIProvider(['api_key' => 'k', 'model' => 'gpt-6-luna']);
        $body = $this->chatBody($p, ['reasoning_effort' => 'none', 'temperature' => 0.2]);
        $this->assertSame('none', $body['reasoning_effort']);
        $this->assertSame(0.2, $body['temperature']);

        // No explicit temperature → the base's 0.7 default is not sent.
        $body = $this->chatBody($p, ['reasoning_effort' => 'none']);
        $this->assertArrayNotHasKey('temperature', $body);
    }

    public function test_chat_body_for_unknown_models_is_unchanged(): void
    {
        $p = new OpenAIProvider(['api_key' => 'k', 'model' => 'my-local-model']);
        $body = $this->chatBody($p, ['service_tier' => 'fast']);
        $this->assertArrayHasKey('max_tokens', $body);
        $this->assertArrayHasKey('temperature', $body);
        $this->assertArrayNotHasKey('service_tier', $body);
    }

    // ---------------- Service tier ----------------

    /** @return iterable<string, array{string, string, ?string}> */
    public static function tierCases(): iterable
    {
        yield 'fast passes'                  => ['gpt-6.3-astra', 'fast', 'fast'];
        yield 'priority passes through'      => ['gpt-6.3-astra', 'priority', 'priority'];
        yield 'no ultrafast on 6.3-astra'    => ['gpt-6.3-astra', 'ultrafast', 'fast'];
        yield 'ultrafast on 6.2-sol'         => ['gpt-6.2-sol', 'ultrafast', 'ultrafast'];
        yield 'ultrafast on 6-astra'         => ['gpt-6-astra', 'ultrafast', 'ultrafast'];
        yield 'ultrafast on 6.1-sol'         => ['gpt-6.1-sol', 'ultrafast', 'ultrafast'];
        yield 'no flex on the 6.x line'      => ['gpt-6-luna', 'flex', null];
        yield 'flex still on 5.5'            => ['gpt-5.5', 'flex', 'flex'];
        yield 'default passes'               => ['gpt-6.2-astra', 'default', 'default'];
    }

    /** @dataProvider tierCases */
    public function test_service_tier(string $model, string $asked, ?string $sent): void
    {
        $responses = new OpenAIResponsesProvider(['api_key' => 'k', 'model' => $model]);
        $body = $this->responsesBody($responses, ['service_tier' => $asked]);
        $this->assertSame($sent, $body['service_tier'] ?? null);

        $chat = new OpenAIProvider(['api_key' => 'k', 'model' => $model]);
        $body = $this->chatBody($chat, ['service_tier' => $asked]);
        $this->assertSame($sent, $body['service_tier'] ?? null);
    }

    // ---------------- Responses-only knobs ----------------

    public function test_prompt_cache_retention_forwarded_on_responses(): void
    {
        $p = new OpenAIResponsesProvider(['api_key' => 'k']);
        $this->assertSame('12h', $this->responsesBody($p, ['prompt_cache_retention' => '12h'])['prompt_cache_retention']);
        $this->assertArrayNotHasKey('prompt_cache_retention', $this->responsesBody($p, []));
    }

    public function test_persistent_reasoning_omits_effort(): void
    {
        $p = new OpenAIResponsesProvider(['api_key' => 'k', 'model' => 'gpt-6.3-astra']);

        $body = $this->responsesBody($p, ['reasoning_effort' => 'high', 'persistent_reasoning' => true]);
        $this->assertArrayNotHasKey('reasoning', $body);

        $body = $this->responsesBody($p, [
            'reasoning' => ['effort' => 'high', 'summary' => 'auto'],
            'persistent_reasoning' => true,
        ]);
        $this->assertSame(['summary' => 'auto'], $body['reasoning']);

        // Without the option the effort is sent as usual.
        $this->assertSame('high', $this->responsesBody($p, ['reasoning_effort' => 'high'])['reasoning']['effort']);
    }

    public function test_persistent_reasoning_rejected_where_unsupported(): void
    {
        $p = new OpenAIResponsesProvider(['api_key' => 'k', 'model' => 'gpt-6.2-sol']);
        $this->expectException(FeatureNotSupportedException::class);
        $this->responsesBody($p, ['persistent_reasoning' => true]);
    }

    public function test_video_read_tool_added_on_6_3_astra(): void
    {
        $p = new OpenAIResponsesProvider(['api_key' => 'k', 'model' => 'gpt-6.3-astra']);
        $body = $this->responsesBody($p, ['video_read' => true], [$this->demoTool()]);

        $this->assertSame('function', $body['tools'][0]['type']);
        $this->assertSame(['type' => 'video_read'], $body['tools'][1]);
        $this->assertSame('auto', $body['tool_choice']);

        $body = $this->responsesBody($p, ['video_read' => true]);
        $this->assertSame([['type' => 'video_read']], $body['tools']);
    }

    public function test_video_read_rejected_where_unsupported(): void
    {
        $p = new OpenAIResponsesProvider(['api_key' => 'k', 'model' => 'gpt-6.2-astra']);
        $this->expectException(FeatureNotSupportedException::class);
        $this->responsesBody($p, ['video_read' => true]);
    }

    // ---------------- Chat Completions tool routing ----------------

    /** @return iterable<string, array{string, array<string, mixed>, bool, bool}> */
    public static function routingCases(): iterable
    {
        yield '6.2-sol tools → responses'          => ['gpt-6.2-sol', [], true, true];
        yield '6.1-sol tools → responses'          => ['gpt-6.1-sol', [], true, true];
        yield '6-sol default effort → responses'   => ['gpt-6-sol', [], true, true];
        yield '6-luna effort high → responses'     => ['gpt-6-luna', ['reasoning_effort' => 'high'], true, true];
        yield '6-luna effort none stays on chat'   => ['gpt-6-luna', ['reasoning_effort' => 'off'], true, false];
        yield '6.3-astra stays on chat'            => ['gpt-6.3-astra', [], true, false];
        yield '5.6-sol stays on chat'              => ['gpt-5.6-sol', [], true, false];
        yield 'no tools stays on chat'             => ['gpt-6.2-sol', [], false, false];
    }

    /**
     * @dataProvider routingCases
     * @param array<string, mixed> $options
     */
    public function test_chat_tool_routing(string $model, array $options, bool $withTools, bool $routes): void
    {
        $p = new OpenAIProvider(['api_key' => 'k', 'model' => $model]);
        $m = new \ReflectionMethod($p, 'chatToolsNeedResponses');
        $tools = $withTools ? [$this->demoTool()] : [];
        $this->assertSame($routes, $m->invoke($p, $model, $tools, $options));
    }

    public function test_chat_with_responses_only_tools_goes_through_the_responses_api(): void
    {
        $history = [];
        $sse = "event: response.created\ndata: {\"response\":{\"id\":\"resp_1\"}}\n\n"
            . "event: response.output_text.delta\ndata: {\"delta\":\"ok\"}\n\n"
            . "event: response.completed\ndata: {\"response\":{\"id\":\"resp_1\",\"usage\":{\"input_tokens\":3,\"output_tokens\":1}}}\n\n";

        $delegate = new OpenAIResponsesProvider(['api_key' => 'k', 'model' => 'gpt-6.2-sol']);
        $stack = HandlerStack::create(new MockHandler([new Response(200, [], $sse)]));
        $stack->push(Middleware::history($history));
        (new \ReflectionProperty($delegate, 'client'))->setValue(
            $delegate,
            new Client(['base_uri' => 'https://api.openai.com/', 'handler' => $stack]),
        );

        $p = new OpenAIProvider(['api_key' => 'k', 'model' => 'gpt-6.2-sol']);
        (new \ReflectionProperty($p, 'responsesDelegate'))->setValue($p, $delegate);

        $out = iterator_to_array($p->chat([new UserMessage('hi')], [$this->demoTool()], null, [
            'reasoning_effort' => 'none',
        ]), false);

        $this->assertCount(1, $history);
        $request = $history[0]['request'];
        $this->assertSame('/v1/responses', $request->getUri()->getPath());
        $sent = json_decode((string) $request->getBody(), true);
        $this->assertSame('gpt-6.2-sol', $sent['model']);
        $this->assertSame('low', $sent['reasoning']['effort']);
        $this->assertSame('demo', $sent['tools'][0]['name']);
        $this->assertArrayNotHasKey('previous_response_id', $sent);

        $this->assertInstanceOf(AssistantMessage::class, $out[0]);
        $this->assertSame('ok', $out[0]->content[0]->text);
    }

    public function test_responses_fallback_can_be_disabled(): void
    {
        $p = new OpenAIProvider(['api_key' => 'k', 'model' => 'gpt-6.2-sol', 'responses_tool_fallback' => false]);
        $this->expectException(FeatureNotSupportedException::class);
        iterator_to_array($p->chat([new UserMessage('hi')], [$this->demoTool()]));
    }

    // ---------------- Helpers ----------------

    /** @param array<string, mixed> $options */
    private function chatBody(OpenAIProvider $p, array $options): array
    {
        $m = new \ReflectionMethod($p, 'buildRequestBody');
        return $m->invoke($p, [new UserMessage('hi')], [], null, $options);
    }

    /**
     * @param array<string, mixed> $options
     * @param array<int, Tool>     $tools
     */
    private function responsesBody(OpenAIResponsesProvider $p, array $options, array $tools = []): array
    {
        $m = new \ReflectionMethod($p, 'buildRequestBody');
        return $m->invoke($p, [new UserMessage('hi')], $tools, null, $options);
    }

    private function demoTool(): Tool
    {
        return new class extends Tool {
            public function name(): string { return 'demo'; }
            public function description(): string { return 'demo tool'; }
            public function inputSchema(): array { return ['type' => 'object', 'properties' => (object) []]; }
            public function execute(array $input): ToolResult { return ToolResult::success([]); }
        };
    }
}
