<?php

declare(strict_types=1);

namespace SuperAgent\Tests\Unit\Providers;

use PHPUnit\Framework\TestCase;
use SuperAgent\Exceptions\ProviderException;
use SuperAgent\Messages\AssistantMessage;
use SuperAgent\Messages\ContentBlock;
use SuperAgent\Messages\ToolResultMessage;
use SuperAgent\Messages\UserMessage;
use SuperAgent\Enums\StopReason;
use SuperAgent\Providers\GeminiProvider;
use SuperAgent\Providers\ProviderRegistry;
use SuperAgent\Tools\Tool;

class GeminiProviderTest extends TestCase
{
    public function test_constructor_requires_api_key(): void
    {
        $this->expectException(ProviderException::class);
        $this->expectExceptionMessageMatches('/API key/');
        new GeminiProvider([]);
    }

    public function test_sets_x_goog_api_key_header(): void
    {
        $p = new GeminiProvider(['api_key' => 'AIzaSyTEST']);
        $headers = $this->clientHeaders($p);
        $this->assertSame('AIzaSyTEST', $headers['x-goog-api-key']);
    }

    public function test_default_model_is_gemini_4_hydrogen(): void
    {
        // Gemini 4 Hydrogen (GA 2026-11-12) is Google's default
        // general-purpose model.
        $p = new GeminiProvider(['api_key' => 'k']);
        $this->assertSame('gemini-4-hydrogen', $p->getModel());
    }

    public function test_default_model_supports_thinking_level(): void
    {
        // Gemini 4 takes thinking_level only, with thought summaries via
        // thinkingSummaries rather than includeThoughts.
        $p = new GeminiProvider(['api_key' => 'k']);
        $body = $this->invokeBuild($p, [new UserMessage('hi')], [
            'thinking_level' => 'low',
        ]);
        $this->assertSame(
            ['thinkingLevel' => 'LOW', 'thinkingSummaries' => 'auto'],
            $body['generationConfig']['thinkingConfig'],
        );

        $body = $this->invokeBuild($p, [new UserMessage('hi')], [
            'thinking_level' => 'high',
            'thinking_summaries' => 'none',
        ]);
        $this->assertSame('none', $body['generationConfig']['thinkingConfig']['thinkingSummaries']);
    }

    public function test_set_model_roundtrip(): void
    {
        $p = new GeminiProvider(['api_key' => 'k']);
        $p->setModel('gemini-4-carbon');
        $this->assertSame('gemini-4-carbon', $p->getModel());
    }

    public function test_name_is_gemini(): void
    {
        $p = new GeminiProvider(['api_key' => 'k']);
        $this->assertSame('gemini', $p->name());
    }

    public function test_format_tools_wraps_in_function_declarations(): void
    {
        $p = new GeminiProvider(['api_key' => 'k']);
        $tool = new class extends Tool {
            public function name(): string { return 'search'; }
            public function description(): string { return 'Search the web'; }
            public function inputSchema(): array {
                return [
                    'type' => 'object',
                    'properties' => [
                        'q' => ['type' => 'string', 'description' => 'query'],
                    ],
                    'required' => ['q'],
                ];
            }
            public function execute(array $input): \SuperAgent\Tools\ToolResult
            {
                return new \SuperAgent\Tools\ToolResult('');
            }
        };

        $formatted = $p->formatTools([$tool]);
        $this->assertCount(1, $formatted);
        $this->assertArrayHasKey('functionDeclarations', $formatted[0]);
        $decls = $formatted[0]['functionDeclarations'];
        $this->assertSame('search', $decls[0]['name']);
        $this->assertSame('Search the web', $decls[0]['description']);
        $this->assertSame('object', $decls[0]['parameters']['type']);
        $this->assertSame('string', $decls[0]['parameters']['properties']['q']['type']);
        $this->assertSame(['q'], $decls[0]['parameters']['required']);
    }

    public function test_format_tools_strips_unsupported_schema_keywords(): void
    {
        $p = new GeminiProvider(['api_key' => 'k']);
        $tool = new class extends Tool {
            public function name(): string { return 'x'; }
            public function description(): string { return 'd'; }
            public function inputSchema(): array {
                return [
                    '$schema' => 'http://json-schema.org/draft-07/schema#',
                    'type' => 'object',
                    'additionalProperties' => false,
                    'properties' => [
                        'a' => [
                            'type' => 'string',
                            'examples' => ['ignored'],
                            'default' => 'x',
                        ],
                    ],
                ];
            }
            public function execute(array $input): \SuperAgent\Tools\ToolResult
            {
                return new \SuperAgent\Tools\ToolResult('');
            }
        };

        $params = $p->formatTools([$tool])[0]['functionDeclarations'][0]['parameters'];
        $this->assertArrayNotHasKey('$schema', $params);
        $this->assertArrayNotHasKey('additionalProperties', $params);
        $this->assertArrayNotHasKey('examples', $params['properties']['a']);
        $this->assertArrayNotHasKey('default', $params['properties']['a']);
    }

    public function test_format_tools_empty_properties_becomes_object_literal(): void
    {
        $p = new GeminiProvider(['api_key' => 'k']);
        $tool = new class extends Tool {
            public function name(): string { return 'ping'; }
            public function description(): string { return 'p'; }
            public function inputSchema(): array {
                return ['type' => 'object', 'properties' => []];
            }
            public function execute(array $input): \SuperAgent\Tools\ToolResult
            {
                return new \SuperAgent\Tools\ToolResult('');
            }
        };

        $params = $p->formatTools([$tool])[0]['functionDeclarations'][0]['parameters'];
        // Empty properties must serialize as {} not [] so Gemini's parser accepts it
        $this->assertSame('{"type":"object","properties":{}}', json_encode($params));
    }

    public function test_format_tools_recurses_into_nested_schemas(): void
    {
        $p = new GeminiProvider(['api_key' => 'k']);
        $tool = new class extends Tool {
            public function name(): string { return 'x'; }
            public function description(): string { return 'd'; }
            public function inputSchema(): array {
                return [
                    'type' => 'object',
                    'properties' => [
                        'items' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                '$schema' => 'drop-me',
                                'properties' => [
                                    'n' => ['type' => 'integer', 'minimum' => 0],
                                ],
                            ],
                        ],
                    ],
                ];
            }
            public function execute(array $input): \SuperAgent\Tools\ToolResult
            {
                return new \SuperAgent\Tools\ToolResult('');
            }
        };

        $params = $p->formatTools([$tool])[0]['functionDeclarations'][0]['parameters'];
        $itemsSchema = $params['properties']['items']['items'];
        $this->assertArrayNotHasKey('$schema', $itemsSchema);
        $this->assertSame(0, $itemsSchema['properties']['n']['minimum']);
    }

    public function test_format_messages_maps_roles_user_and_model(): void
    {
        $p = new GeminiProvider(['api_key' => 'k']);
        $assistant = new AssistantMessage();
        $assistant->content[] = ContentBlock::text('Hi there');

        $contents = $p->formatMessages([
            new UserMessage('hello'),
            $assistant,
        ]);

        $this->assertSame('user', $contents[0]['role']);
        $this->assertSame('hello', $contents[0]['parts'][0]['text']);
        $this->assertSame('model', $contents[1]['role']);
        $this->assertSame('Hi there', $contents[1]['parts'][0]['text']);
    }

    public function test_format_messages_converts_tool_use_to_function_call(): void
    {
        $p = new GeminiProvider(['api_key' => 'k']);
        $assistant = new AssistantMessage();
        $assistant->content[] = ContentBlock::toolUse('call_1', 'search', ['q' => 'cats']);

        $contents = $p->formatMessages([$assistant]);
        $this->assertSame('model', $contents[0]['role']);
        $call = $contents[0]['parts'][0]['functionCall'];
        $this->assertSame('search', $call['name']);
        $this->assertSame(['q' => 'cats'], $call['args']);
    }

    public function test_format_messages_resolves_tool_name_in_function_response(): void
    {
        $p = new GeminiProvider(['api_key' => 'k']);
        $assistant = new AssistantMessage();
        $assistant->content[] = ContentBlock::toolUse('call_42', 'weather', ['city' => 'Tokyo']);
        $toolResult = ToolResultMessage::fromResult('call_42', '{"temp": 15}');

        $contents = $p->formatMessages([$assistant, $toolResult]);
        $response = $contents[1]['parts'][0]['functionResponse'];
        $this->assertSame('weather', $response['name'], 'name should be resolved from prior tool_use by id');
        $this->assertSame(15, $response['response']['temp']);
    }

    public function test_format_messages_wraps_non_json_tool_result_under_content_key(): void
    {
        $p = new GeminiProvider(['api_key' => 'k']);
        $assistant = new AssistantMessage();
        $assistant->content[] = ContentBlock::toolUse('c1', 'echo', []);
        $toolResult = ToolResultMessage::fromResult('c1', 'plain text output');

        $response = $p->formatMessages([$assistant, $toolResult])[1]['parts'][0]['functionResponse']['response'];
        $this->assertSame('plain text output', $response['content']);
    }

    public function test_format_messages_marks_error_tool_results(): void
    {
        $p = new GeminiProvider(['api_key' => 'k']);
        $assistant = new AssistantMessage();
        $assistant->content[] = ContentBlock::toolUse('c1', 'fail', []);
        $toolResult = ToolResultMessage::fromResult('c1', 'boom', isError: true);

        $response = $p->formatMessages([$assistant, $toolResult])[1]['parts'][0]['functionResponse']['response'];
        $this->assertTrue($response['error']);
    }

    public function test_thinking_level_option_maps_to_thinking_config(): void
    {
        // Gemini 3.x keeps includeThoughts.
        $p = new GeminiProvider(['api_key' => 'k', 'model' => 'gemini-3.8-flash']);
        $body = $this->invokeBuild($p, [new UserMessage('hi')], [
            'thinking_level' => 'medium',
        ]);
        $this->assertSame(
            ['thinkingLevel' => 'MEDIUM', 'includeThoughts' => true],
            $body['generationConfig']['thinkingConfig'],
        );
    }

    public function test_reasoning_effort_dial_is_clamped_per_model(): void
    {
        $level = function (string $model, string $effort): ?string {
            $p = new GeminiProvider(['api_key' => 'k', 'model' => $model]);
            $body = $this->invokeBuild($p, [new UserMessage('hi')], ['reasoning_effort' => $effort]);

            return $body['generationConfig']['thinkingConfig']['thinkingLevel'] ?? null;
        };

        // Hydrogen / Neon: low..xhigh.
        $this->assertSame('XHIGH', $level('gemini-4-hydrogen', 'max'));
        $this->assertSame('XHIGH', $level('gemini-4-neon', 'xhigh'));
        // Carbon stops at high.
        $this->assertSame('HIGH', $level('gemini-4-carbon', 'xhigh'));
        // No `minimal` on Gemini 4 or 3.8 Flash — the cheapest real tier.
        $this->assertSame('LOW', $level('gemini-4-hydrogen', 'minimal'));
        $this->assertSame('LOW', $level('gemini-3.8-flash', 'minimal'));
        $this->assertSame('HIGH', $level('gemini-3.8-flash', 'max'));
        // The 3.6 Flash / 3.5 Flash-Lite dial still has minimal.
        $this->assertSame('MINIMAL', $level('gemini-3.6-flash', 'minimal'));
        $this->assertSame('MINIMAL', $level('gemini-3.5-flash-lite', 'off'));
        // Thinking can't be switched off on Gemini 4: `off` is the cheapest tier.
        $this->assertSame('LOW', $level('gemini-4-hydrogen', 'off'));
        // Models without a thinking channel get no thinkingConfig.
        $this->assertNull($level('gemini-2.5-flash-lite', 'high'));
    }

    public function test_generic_thinking_config_never_sends_a_budget(): void
    {
        $p = new GeminiProvider(['api_key' => 'k', 'model' => 'gemini-4-carbon']);

        $budget = $this->invokeBuild($p, [new UserMessage('hi')], [
            'thinking' => \SuperAgent\Thinking\ThinkingConfig::enabled(16000),
        ]);
        $this->assertSame(
            ['thinkingLevel' => 'HIGH', 'thinkingSummaries' => 'auto'],
            $budget['generationConfig']['thinkingConfig'],
        );

        $adaptive = $this->invokeBuild($p, [new UserMessage('hi')], [
            'thinking' => \SuperAgent\Thinking\ThinkingConfig::adaptive(),
        ]);
        // Carbon's default level.
        $this->assertSame('MEDIUM', $adaptive['generationConfig']['thinkingConfig']['thinkingLevel']);
    }

    public function test_sampling_params_are_not_sent_to_gemini_4(): void
    {
        $p = new GeminiProvider(['api_key' => 'k']);
        $body = $this->invokeBuild($p, [new UserMessage('hi')], [
            'temperature' => 0.2, 'top_p' => 0.9, 'top_k' => 40,
        ]);
        foreach (['temperature', 'topP', 'topK'] as $key) {
            $this->assertArrayNotHasKey($key, $body['generationConfig']);
        }

        $older = new GeminiProvider(['api_key' => 'k', 'model' => 'gemini-3.6-flash']);
        $body = $this->invokeBuild($older, [new UserMessage('hi')], ['temperature' => 0.2]);
        $this->assertSame(0.2, $body['generationConfig']['temperature']);
    }

    public function test_sync_output_is_capped_at_65536_on_gemini_4(): void
    {
        $p = new GeminiProvider(['api_key' => 'k']);
        $body = $this->invokeBuild($p, [new UserMessage('hi')], ['max_tokens' => 200_000]);
        $this->assertSame(65_536, $body['generationConfig']['maxOutputTokens']);

        $body = $this->invokeBuild($p, [new UserMessage('hi')], ['max_tokens' => 4096]);
        $this->assertSame(4096, $body['generationConfig']['maxOutputTokens']);
    }

    public function test_malformed_function_call_finish_reason_is_surfaced(): void
    {
        $message = $this->parseStream([
            'candidates' => [[
                'content' => ['role' => 'model', 'parts' => [['text' => '{"tool": "x"}']]],
                'finishReason' => 'MALFORMED_FUNCTION_CALL',
            ]],
        ]);

        $this->assertSame('MALFORMED_FUNCTION_CALL', $message->metadata['gemini_finish_reason'] ?? null);
    }

    public function test_raw_thinking_config_wins_over_thinking_level(): void
    {
        $p = new GeminiProvider(['api_key' => 'k']);
        $body = $this->invokeBuild($p, [new UserMessage('hi')], [
            'thinking_config' => ['thinkingLevel' => 'LOW'],
            'thinking_level'  => 'high',
        ]);
        $this->assertSame(['thinkingLevel' => 'LOW'], $body['generationConfig']['thinkingConfig']);
    }

    public function test_registry_has_gemini(): void
    {
        $this->assertTrue(ProviderRegistry::hasProvider('gemini'));
        $this->assertContains('gemini', ProviderRegistry::getProviders());

        $config = ProviderRegistry::getDefaultConfig('gemini');
        $this->assertArrayHasKey('model', $config);
        $this->assertArrayHasKey('max_tokens', $config);

        $caps = ProviderRegistry::getCapabilities('gemini');
        $this->assertTrue($caps['streaming']);
        $this->assertTrue($caps['tools']);
        $this->assertTrue($caps['vision']);
    }

    public function test_registry_create_requires_api_key(): void
    {
        $this->expectException(ProviderException::class);
        ProviderRegistry::create('gemini', []);
    }

    public function test_registry_create_returns_gemini_provider(): void
    {
        $p = ProviderRegistry::create('gemini', ['api_key' => 'k']);
        $this->assertInstanceOf(GeminiProvider::class, $p);
        $this->assertSame('gemini', $p->name());
    }

    /**
     * @param array<int, \SuperAgent\Messages\Message> $messages
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    /**
     * Gemini answers a function-call turn with `finishReason: STOP` — nothing
     * left to say, by its own reckoning. The agent loop only runs tools when
     * the stop reason is `tool_use`, so taking STOP at face value left the
     * call parsed, attached to the message, and never executed: Gemini plus
     * tools quietly did nothing. Found while building deferred tool results
     * in 1.2.0, when the Gemini leg of the resume round-trip never reached
     * the tool.
     */
    public function test_a_function_call_with_finish_reason_stop_is_still_a_tool_use_turn(): void
    {
        $message = $this->parseStream([
            'candidates' => [[
                'content' => ['role' => 'model', 'parts' => [[
                    'functionCall' => ['name' => 'cancel_order', 'args' => ['order_id' => 42]],
                ]]],
                'finishReason' => 'STOP',
            ]],
        ]);

        $this->assertTrue($message->hasToolUse());
        $this->assertSame(StopReason::ToolUse, $message->stopReason);
    }

    public function test_a_truncated_function_call_keeps_max_tokens_and_is_not_executed(): void
    {
        // MAX_TOKENS outranks it: the arguments may be cut off mid-JSON, and
        // running a half-parsed tool call is worse than not running it.
        $message = $this->parseStream([
            'candidates' => [[
                'content' => ['role' => 'model', 'parts' => [[
                    'functionCall' => ['name' => 'cancel_order', 'args' => ['order_id' => 42]],
                ]]],
                'finishReason' => 'MAX_TOKENS',
            ]],
        ]);

        $this->assertSame(StopReason::MaxTokens, $message->stopReason);
    }

    public function test_plain_text_still_ends_the_turn(): void
    {
        $message = $this->parseStream([
            'candidates' => [[
                'content' => ['role' => 'model', 'parts' => [['text' => 'all done']]],
                'finishReason' => 'STOP',
            ]],
        ]);

        $this->assertSame(StopReason::EndTurn, $message->stopReason);
    }

    private function parseStream(array $event): \SuperAgent\Messages\AssistantMessage
    {
        $provider = new GeminiProvider(['api_key' => 'AIzaSyTEST']);
        $stream = \GuzzleHttp\Psr7\Utils::streamFor('data: ' . json_encode($event) . "\n\n");

        $method = new \ReflectionMethod($provider, 'parseSSEStream');

        $last = null;
        foreach ($method->invoke($provider, $stream, null) as $message) {
            $last = $message;
        }

        return $last;
    }

    private function invokeBuild(GeminiProvider $p, array $messages, array $options): array
    {
        $m = new \ReflectionMethod($p, 'buildRequestBody');
        return $m->invoke($p, $messages, [], null, $options);
    }

    private function clientHeaders(GeminiProvider $p): array
    {
        $r = new \ReflectionObject($p);
        while ($r && ! $r->hasProperty('client')) {
            $r = $r->getParentClass();
        }
        $prop = $r->getProperty('client');
        $client = $prop->getValue($p);

        $opts = method_exists($client, 'getConfig')
            ? $client->getConfig()
            : (function () use ($client) {
                $ro = new \ReflectionObject($client);
                $pp = $ro->getProperty('config');
                return $pp->getValue($client);
            })();
        $headers = $opts['headers'] ?? [];
        return array_change_key_case($headers, CASE_LOWER);
    }
}
