<?php

declare(strict_types=1);

namespace SuperAgent\Tests\Unit\Providers;

use PHPUnit\Framework\TestCase;
use SuperAgent\Exceptions\ProviderException;
use SuperAgent\Providers\KimiProvider;

class KimiProviderTest extends TestCase
{
    public function test_constructor_requires_api_key(): void
    {
        $this->expectException(ProviderException::class);
        $this->expectExceptionMessageMatches('/API key|KIMI_API_KEY/i');
        new KimiProvider([]);
    }

    public function test_default_region_is_intl(): void
    {
        $p = new KimiProvider(['api_key' => 'sk-x']);
        $this->assertSame('intl', $p->getRegion());
        $this->assertSame('api.moonshot.ai', $this->host($p));
    }

    public function test_cn_region_maps_to_cn_host(): void
    {
        $p = new KimiProvider(['api_key' => 'sk-x', 'region' => 'cn']);
        $this->assertSame('cn', $p->getRegion());
        $this->assertSame('api.moonshot.cn', $this->host($p));
    }

    public function test_unknown_region_throws(): void
    {
        $this->expectException(ProviderException::class);
        $this->expectExceptionMessageMatches('/region/');
        new KimiProvider(['api_key' => 'sk-x', 'region' => 'eu']);
    }

    public function test_code_region_maps_to_kimi_code_coding_v1(): void
    {
        // Code region is OAuth-only — pass an explicit access_token so
        // the provider's resolveBearer path succeeds without touching
        // the real credential store / user HOME.
        $p = new KimiProvider([
            'region' => 'code',
            'access_token' => 'oauth-tok',
        ]);
        $this->assertSame('code', $p->getRegion());
        $this->assertSame('api.kimi.com', $this->host($p));
    }

    public function test_code_region_with_no_oauth_and_no_api_key_throws(): void
    {
        // Simulate a fresh machine — no credentials, no KIMI_API_KEY.
        // The provider should surface the region-specific hint about
        // `superagent login kimi-code`, not the generic "API key is
        // required" message.
        $origHome = getenv('HOME');
        $tmp = sys_get_temp_dir() . '/superagent-kimi-bearer-' . bin2hex(random_bytes(4));
        mkdir($tmp, 0755, true);
        putenv('HOME=' . $tmp);
        try {
            $this->expectException(ProviderException::class);
            $this->expectExceptionMessageMatches('/OAuth login|kimi-code/');
            new KimiProvider(['region' => 'code']);
        } finally {
            @rmdir($tmp);
            putenv($origHome === false ? 'HOME' : 'HOME=' . $origHome);
        }
    }

    public function test_device_identification_headers_are_sent(): void
    {
        $p = new KimiProvider(['api_key' => 'sk-x']);
        $headers = $this->clientHeaders($p);
        foreach (['x-msh-platform', 'x-msh-device-id', 'x-msh-version', 'x-msh-os-version'] as $expected) {
            $this->assertArrayHasKey(
                $expected,
                $headers,
                "Kimi client must send the Moonshot identification header: {$expected}",
            );
        }
    }

    public function test_name_is_kimi(): void
    {
        $p = new KimiProvider(['api_key' => 'sk-x']);
        $this->assertSame('kimi', $p->name());
    }

    public function test_default_model_is_k3_1_pro(): void
    {
        $p = new KimiProvider(['api_key' => 'sk-x']);
        $this->assertSame('kimi-k3.1-pro', $p->getModel());
    }

    public function test_authorization_header_is_bearer_api_key(): void
    {
        $p = new KimiProvider(['api_key' => 'sk-moon-1']);
        $headers = $this->clientHeaders($p);
        $this->assertSame('Bearer sk-moon-1', $headers['authorization']);
    }

    public function test_explicit_base_url_overrides_region_map(): void
    {
        $p = new KimiProvider([
            'api_key' => 'sk-x',
            'region' => 'intl',
            'base_url' => 'https://proxy.example.com',
        ]);
        $this->assertSame('proxy.example.com', $this->host($p));
    }

    public function test_request_uses_max_completion_tokens_not_max_tokens(): void
    {
        $p = new KimiProvider(['api_key' => 'sk-x']);
        $body = $this->buildBody($p, ['max_tokens' => 1234]);

        $this->assertSame(1234, $body['max_completion_tokens']);
        $this->assertArrayNotHasKey(
            'max_tokens',
            $body,
            'Kimi reasoning models share the budget with reasoning_content — '
            . 'the cap must ride on max_completion_tokens.',
        );
    }

    public function test_streaming_request_opts_into_usage(): void
    {
        $p = new KimiProvider(['api_key' => 'sk-x']);
        $body = $this->buildBody($p, []);

        $this->assertTrue($body['stream']);
        $this->assertSame(['include_usage' => true], $body['stream_options']);
    }

    public function test_thinking_can_be_explicitly_disabled_on_toggle_models(): void
    {
        // kimi-for-coding still takes the thinking toggle.
        $p = new KimiProvider(['api_key' => 'sk-x', 'model' => 'kimi-for-coding']);
        $body = $this->buildBody($p, ['reasoning_effort' => 'off']);

        $this->assertSame(['type' => 'disabled'], $body['thinking']);
        $this->assertArrayNotHasKey('reasoning_effort', $body);

        $viaFlag = $this->buildBody($p, ['thinking' => false]);
        $this->assertSame(['type' => 'disabled'], $viaFlag['thinking']);
    }

    public function test_k3_never_sends_a_thinking_field(): void
    {
        // Thinking is always on and K3.x has no `thinking` parameter.
        $p = new KimiProvider(['api_key' => 'sk-x']);
        $this->assertSame([], $p->thinkingRequestFragment(4000));

        foreach ([['reasoning_effort' => 'off'], ['thinking' => false], []] as $options) {
            $body = $this->buildBody($p, $options);
            $this->assertArrayNotHasKey('thinking', $body);
        }
        // `off` degrades to the lowest tier rather than disabling.
        $this->assertSame('low', $this->buildBody($p, ['reasoning_effort' => 'off'])['reasoning_effort']);
    }

    public function test_k3_effort_snaps_onto_low_high_max(): void
    {
        $p = new KimiProvider(['api_key' => 'sk-x']);
        $this->assertSame(['reasoning_effort' => 'low'], $p->reasoningEffortFragment('minimal'));
        $this->assertSame(['reasoning_effort' => 'high'], $p->reasoningEffortFragment('medium'));
        $this->assertSame(['reasoning_effort' => 'max'], $p->reasoningEffortFragment('xhigh'));
        $this->assertSame(['reasoning_effort' => 'max'], $p->reasoningEffortFragment('max'));
        $this->assertSame([], $p->reasoningEffortFragment('bogus'));
    }

    public function test_k3_omits_fixed_sampling_params(): void
    {
        $p = new KimiProvider(['api_key' => 'sk-x']);
        $body = $this->buildBody($p, ['temperature' => 0.2]);
        $this->assertArrayNotHasKey('temperature', $body);

        $highspeed = new KimiProvider(['api_key' => 'sk-x', 'model' => 'kimi-k3.1-pro-highspeed']);
        $this->assertArrayNotHasKey('temperature', $this->buildBody($highspeed, []));

        $coding = new KimiProvider(['api_key' => 'sk-x', 'model' => 'kimi-for-coding']);
        $this->assertSame(0.2, $this->buildBody($coding, ['temperature' => 0.2])['temperature']);
    }

    public function test_per_request_model_override_drives_k3_rules(): void
    {
        $p = new KimiProvider(['api_key' => 'sk-x', 'model' => 'kimi-for-coding']);
        $body = $this->buildBody($p, ['model' => 'kimi-k3.1-pro', 'reasoning_effort' => 'off']);
        $this->assertArrayNotHasKey('thinking', $body);
        $this->assertArrayNotHasKey('temperature', $body);
        $this->assertSame('low', $body['reasoning_effort']);
    }

    public function test_tool_schema_is_normalized_for_moonshot(): void
    {
        $p = new KimiProvider(['api_key' => 'sk-x']);
        $tool = new class extends \SuperAgent\Tools\Tool {
            public function name(): string { return 'demo'; }
            public function description(): string { return 'demo tool'; }
            public function inputSchema(): array
            {
                return [
                    'type' => 'object',
                    'properties' => [
                        // enum-only property (no type) — Moonshot rejects this
                        'mode' => ['enum' => ['fast', 'slow']],
                        // $ref into $defs — Moonshot's validator won't follow it
                        'pet' => ['$ref' => '#/$defs/Pet'],
                    ],
                    '$defs' => [
                        'Pet' => ['type' => 'object', 'properties' => ['name' => ['type' => 'string']]],
                    ],
                ];
            }
            public function execute(array $input): \SuperAgent\Tools\ToolResult
            {
                return \SuperAgent\Tools\ToolResult::success('ok');
            }
            public function isReadOnly(): bool { return true; }
        };

        $params = $p->formatTools([$tool])[0]['function']['parameters'];

        $this->assertSame('string', $params['properties']['mode']['type'], 'enum-only property got a type');
        $this->assertArrayNotHasKey('$defs', $params, '$defs inlined and removed');
        $this->assertSame('object', $params['properties']['pet']['type'], '$ref inlined');
        $this->assertSame('string', $params['properties']['pet']['properties']['name']['type']);
    }

    public function test_reasoning_content_round_trips_in_formatMessages(): void
    {
        $p = new KimiProvider(['api_key' => 'sk-x']);
        $msg = new \SuperAgent\Messages\AssistantMessage();
        $msg->content = [
            \SuperAgent\Messages\ContentBlock::thinking('let me think'),
            \SuperAgent\Messages\ContentBlock::text('the answer'),
        ];

        $wire = $p->formatMessages([$msg]);

        $this->assertCount(1, $wire);
        $this->assertSame('assistant', $wire[0]['role']);
        $this->assertSame('the answer', $wire[0]['content']);
        $this->assertSame('let me think', $wire[0]['reasoning_content']);
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    private function buildBody(KimiProvider $provider, array $options): array
    {
        $m = new \ReflectionMethod($provider, 'buildRequestBody');
        return $m->invoke($provider, [], [], 'system', $options);
    }

    private function host(object $provider): string
    {
        $client = $this->extractClient($provider);
        return parse_url((string) $client->getConfig('base_uri'), PHP_URL_HOST);
    }

    private function clientHeaders(object $provider): array
    {
        $client = $this->extractClient($provider);
        $headers = $client->getConfig()['headers'] ?? [];
        return array_change_key_case($headers, CASE_LOWER);
    }

    private function extractClient(object $provider): \GuzzleHttp\Client
    {
        $r = new \ReflectionObject($provider);
        while ($r && ! $r->hasProperty('client')) {
            $r = $r->getParentClass();
        }
        $prop = $r->getProperty('client');
        return $prop->getValue($provider);
    }
}
