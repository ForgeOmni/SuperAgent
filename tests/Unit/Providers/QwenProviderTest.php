<?php

declare(strict_types=1);

namespace SuperAgent\Tests\Unit\Providers;

use PHPUnit\Framework\TestCase;
use ReflectionClass;
use SuperAgent\Exceptions\ProviderException;
use SuperAgent\Messages\UserMessage;
use SuperAgent\Providers\Features\ThinkingAdapter;
use SuperAgent\Providers\QwenProvider;

/**
 * Locks down the **default** Qwen path: OpenAI-compatible endpoint at
 * `<region-host>/compatible-mode/v1/chat/completions`. This is the
 * endpoint Alibaba's own qwen-code CLI uses exclusively (see
 * `packages/core/src/core/openaiContentGenerator/constants.ts:5`).
 *
 * The legacy DashScope native body shape — `input.messages` +
 * `parameters.thinking_budget` + `text-generation/generation` URL —
 * lives on `QwenNativeProvider` and is covered by
 * `QwenNativeProviderTest`.
 */
class QwenProviderTest extends TestCase
{
    public function test_constructor_requires_api_key(): void
    {
        $this->expectException(ProviderException::class);
        $this->expectExceptionMessageMatches('/QWEN_API_KEY|API key/i');
        new QwenProvider([]);
    }

    public function test_default_region_is_intl_singapore(): void
    {
        $p = new QwenProvider(['api_key' => 'k']);
        $this->assertSame('intl', $p->getRegion());
        $this->assertSame('dashscope-intl.aliyuncs.com', $this->host($p));
    }

    public function test_us_region_maps_to_virginia(): void
    {
        $p = new QwenProvider(['api_key' => 'k', 'region' => 'us']);
        $this->assertSame('dashscope-us.aliyuncs.com', $this->host($p));
    }

    public function test_cn_region_maps_to_beijing(): void
    {
        $p = new QwenProvider(['api_key' => 'k', 'region' => 'cn']);
        $this->assertSame('dashscope.aliyuncs.com', $this->host($p));
    }

    public function test_hk_region_maps_to_hong_kong(): void
    {
        $p = new QwenProvider(['api_key' => 'k', 'region' => 'hk']);
        $this->assertSame('cn-hongkong.dashscope.aliyuncs.com', $this->host($p));
    }

    public function test_unknown_region_throws(): void
    {
        $this->expectException(ProviderException::class);
        $this->expectExceptionMessageMatches('/region/');
        new QwenProvider(['api_key' => 'k', 'region' => 'eu']);
    }

    public function test_name_is_qwen(): void
    {
        $p = new QwenProvider(['api_key' => 'k']);
        $this->assertSame('qwen', $p->name());
    }

    public function test_default_model_is_qwen4_max(): void
    {
        $p = new QwenProvider(['api_key' => 'k']);
        $this->assertSame('qwen4-max', $p->getModel());
    }

    public function test_authorization_header_is_bearer_api_key(): void
    {
        $p = new QwenProvider(['api_key' => 'sk-dashscope-1']);
        $headers = $this->clientHeaders($p);
        $this->assertSame('Bearer sk-dashscope-1', $headers['authorization']);
    }

    public function test_base_url_includes_compatible_mode_v1(): void
    {
        // The compat-mode prefix is in the base URL so the chat path
        // can stay the inherited `chat/completions` (no per-region
        // path branching).
        $p = new QwenProvider(['api_key' => 'k']);
        $base = $this->baseUri($p);
        $this->assertStringContainsString('/compatible-mode/v1/', $base);
    }

    public function test_request_body_is_openai_chat_completions_shape(): void
    {
        // Top-level `messages` and `model`, NOT DashScope native's
        // `input.messages` + `parameters.*`. Body shape consistency
        // with every other ChatCompletionsProvider subclass.
        $p = new QwenProvider(['api_key' => 'k']);
        $body = $this->buildBody($p, [new UserMessage('hi')], [], 'you are helpful', []);

        $this->assertArrayHasKey('model', $body);
        $this->assertArrayHasKey('messages', $body);
        $this->assertArrayNotHasKey('input', $body, 'Native input.messages key must NOT appear on chat-completions path');
        $this->assertArrayNotHasKey('parameters', $body, 'Native parameters.* key must NOT appear on chat-completions path');
        $this->assertSame('qwen4-max', $body['model']);
        // Role normalization — system prompt is set as plain string,
        // UserMessage emits Role enum.
        // Role can be a string (literal system prompt) or a backed enum
        // (UserMessage emits SuperAgent\Enums\Role). Both have a `value`
        // property on a backed enum.
        $roleStr = static fn ($r) => is_string($r)
            ? $r
            : (($r instanceof \BackedEnum) ? (string) $r->value : (string) $r);
        $this->assertSame('system', $roleStr($body['messages'][0]['role']));
        $this->assertSame('user', $roleStr($body['messages'][1]['role']));
    }

    public function test_thinking_emits_enable_thinking_top_level_no_budget(): void
    {
        // `enable_thinking: true` lands at the body root (OpenAI SDK's
        // extra_body, flat on the wire). The generic spec's budget is not
        // forwarded — it would undercut Qwen4-Max's 131072 default.
        $p = new QwenProvider(['api_key' => 'k']);
        $body = ['model' => 'qwen4-max', 'messages' => [['role' => 'user', 'content' => 'hi']]];
        ThinkingAdapter::apply($p, [], $body);

        $this->assertTrue($body['enable_thinking']);
        $this->assertArrayNotHasKey('thinking_budget', $body);
        $this->assertArrayNotHasKey('parameters', $body);
        // Same model — no swap to a thinking-only variant.
        $this->assertSame('qwen4-max', $body['model']);
    }

    public function test_thinking_spec_budget_is_not_forwarded(): void
    {
        $p = new QwenProvider(['api_key' => 'k']);
        $body = ['model' => 'qwen4-max', 'messages' => []];
        ThinkingAdapter::apply($p, ['budget' => 8000], $body);

        $this->assertTrue($body['enable_thinking']);
        $this->assertArrayNotHasKey('thinking_budget', $body);
    }

    // ── Phase 7: DashScope metadata + vision flag + UserAgent ─────

    public function test_x_dashscope_useragent_header_is_sent(): void
    {
        $p = new QwenProvider(['api_key' => 'k']);
        $h = $this->clientHeaders($p);
        $this->assertArrayHasKey('x-dashscope-useragent', $h);
        $this->assertStringStartsWith('SuperAgent/', $h['x-dashscope-useragent']);
    }

    public function test_metadata_envelope_carries_channel_and_optional_ids(): void
    {
        $p = new QwenProvider(['api_key' => 'k']);
        $body = $this->buildBody($p, [new UserMessage('hi')], [], null, [
            'session_id' => 'sess-42',
            'prompt_id'  => 'p-77',
        ]);
        $this->assertArrayHasKey('metadata', $body);
        $this->assertSame('sess-42', $body['metadata']['sessionId']);
        $this->assertSame('p-77', $body['metadata']['promptId']);
        $this->assertSame('superagent', $body['metadata']['channel']);
    }

    public function test_metadata_present_even_without_session_or_prompt_ids(): void
    {
        // `channel` is always set so DashScope-side dashboards always
        // see traffic from us as superagent.
        $p = new QwenProvider(['api_key' => 'k']);
        $body = $this->buildBody($p, [new UserMessage('hi')], [], null, []);
        $this->assertSame(['channel' => 'superagent'], $body['metadata']);
    }

    public function test_vision_models_get_high_res_image_flag(): void
    {
        // Catalog `vision` decides for listed ids; unlisted ids fall back
        // to qwen-code's prefixes. Text-only 3.7-max is NOT vision-capable.
        foreach (['qwen4-max', 'qwen4-35b-a3b', 'qwen-vl-plus', 'qwen-vl-ocr', 'qwen3-omni', 'qwen3.7-plus', 'qwen3.8-max-0902', 'qwen3.8-flash'] as $id) {
            $this->assertTrue(
                QwenProvider::isVisionModel($id),
                "{$id} should be classed as vision-capable",
            );
        }
        foreach (['qwen3.7-max', 'qwen-plus', 'qwen-turbo'] as $id) {
            $this->assertFalse(
                QwenProvider::isVisionModel($id),
                "{$id} must NOT be classed as vision-capable (would force unwanted HD downsampling)",
            );
        }
    }

    public function test_vision_flag_lands_in_request_body_for_vision_model(): void
    {
        $p = new QwenProvider(['api_key' => 'k']);
        $body = $this->buildBody(
            $p, [new UserMessage('describe')], [], null,
            ['model' => 'qwen3.7-plus'],
        );
        $this->assertTrue($body['vl_high_resolution_images']);
    }

    public function test_vision_flag_absent_for_non_vision_model(): void
    {
        // Default qwen4-max is multimodal, so pin a text-only id here.
        $p = new QwenProvider(['api_key' => 'k']);
        $body = $this->buildBody(
            $p, [new UserMessage('hi')], [], null,
            ['model' => 'qwen3.7-max'],
        );
        $this->assertArrayNotHasKey('vl_high_resolution_images', $body);
    }

    public function test_vision_flag_lands_for_default_qwen4_max(): void
    {
        // qwen4-max is multimodal — the HD-image flag must ride along on
        // the default model too.
        $p = new QwenProvider(['api_key' => 'k']);
        $body = $this->buildBody($p, [new UserMessage('describe')], [], null, []);
        $this->assertTrue($body['vl_high_resolution_images']);
    }

    // ── Qwen4-Max: effort dial + preserved thinking ─────────────

    public function test_qwen4_effort_snaps_onto_low_high_xhigh(): void
    {
        $p = new QwenProvider(['api_key' => 'k']);
        $this->assertSame(['enable_thinking' => true, 'reasoning_effort' => 'low'], $p->reasoningEffortFragment('minimal'));
        $this->assertSame(['enable_thinking' => true, 'reasoning_effort' => 'high'], $p->reasoningEffortFragment('medium'));
        $this->assertSame(['enable_thinking' => true, 'reasoning_effort' => 'xhigh'], $p->reasoningEffortFragment('max'));
        $this->assertSame(['enable_thinking' => true, 'reasoning_effort' => 'xhigh'], $p->reasoningEffortFragment('xhigh'));
        $this->assertSame(['enable_thinking' => false], $p->reasoningEffortFragment('off'));
        $this->assertSame([], $p->reasoningEffortFragment('bogus'));
    }

    public function test_models_without_an_effort_dial_only_toggle_thinking(): void
    {
        $p = new QwenProvider(['api_key' => 'k', 'model' => 'qwen3.8-max']);
        $this->assertSame(['enable_thinking' => true], $p->reasoningEffortFragment('high'));
        $this->assertSame(['enable_thinking' => false], $p->reasoningEffortFragment('off'));
    }

    public function test_thinking_options_pass_through(): void
    {
        $p = new QwenProvider(['api_key' => 'k']);
        $body = $this->buildBody($p, [new UserMessage('hi')], [], null, [
            'preserve_thinking' => false,
            'thinking_budget' => 65536,
            'reasoning_effort' => 'high',
        ]);
        $this->assertFalse($body['preserve_thinking']);
        $this->assertSame(65536, $body['thinking_budget']);
        $this->assertSame('high', $body['reasoning_effort']);
        $this->assertTrue($body['enable_thinking']);

        $plain = $this->buildBody($p, [new UserMessage('hi')], [], null, []);
        $this->assertArrayNotHasKey('thinking_budget', $plain);
        $this->assertArrayNotHasKey('reasoning_effort', $plain);
    }

    public function test_qwen4_replays_reasoning_content_verbatim(): void
    {
        $assistant = new \SuperAgent\Messages\AssistantMessage();
        $assistant->content = [
            \SuperAgent\Messages\ContentBlock::thinking('enc:abc=='),
            \SuperAgent\Messages\ContentBlock::text('answer'),
        ];

        $p = new QwenProvider(['api_key' => 'k']);
        $wire = $p->formatMessages([new UserMessage('hi'), $assistant]);
        $this->assertSame('enc:abc==', $wire[1]['reasoning_content']);

        $old = new QwenProvider(['api_key' => 'k', 'model' => 'qwen3.7-max']);
        $this->assertArrayNotHasKey('reasoning_content', $old->formatMessages([new UserMessage('hi'), $assistant])[1]);
    }

    // ── Phase 4: code region (OAuth) + resource_url dynamic base URL ─

    public function test_code_region_with_explicit_access_token_constructs(): void
    {
        // region=code is OAuth-only — pass access_token so the
        // resolveBearer path succeeds without touching the real
        // credential store.
        $p = new QwenProvider([
            'region' => 'code',
            'access_token' => 'oauth-tok',
        ]);
        $this->assertSame('code', $p->getRegion());
        // With no stored resource_url, falls back to the default
        // DashScope compat endpoint.
        $this->assertSame('dashscope.aliyuncs.com', $this->host($p));
        $this->assertStringContainsString('/compatible-mode/v1/', $this->baseUri($p));
    }

    public function test_code_region_without_oauth_or_api_key_throws_with_qwen_hint(): void
    {
        $origHome = getenv('HOME');
        $tmp = sys_get_temp_dir() . '/superagent-qwen-bearer-' . bin2hex(random_bytes(4));
        mkdir($tmp, 0755, true);
        putenv('HOME=' . $tmp);
        try {
            $this->expectException(ProviderException::class);
            $this->expectExceptionMessageMatches('/OAuth login|qwen-code/');
            new QwenProvider(['region' => 'code']);
        } finally {
            @rmdir($tmp);
            putenv($origHome === false ? 'HOME' : 'HOME=' . $origHome);
        }
    }

    public function test_code_region_reads_resource_url_from_oauth_creds(): void
    {
        $origHome = getenv('HOME');
        $tmp = sys_get_temp_dir() . '/superagent-qwen-resource-' . bin2hex(random_bytes(4));
        mkdir($tmp . '/.superagent/credentials', 0755, true);
        putenv('HOME=' . $tmp);

        $store = new \SuperAgent\Auth\CredentialStore(
            baseDir: $tmp . '/.superagent/credentials',
            encryptionEnabled: false,
        );
        $creds = new \SuperAgent\Auth\QwenCodeCredentials($store);
        $creds->save([
            'access_token' => 'oauth-tok',
            'resource_url' => 'https://portal.qwen.ai/v1',
            'expires_at' => time() + 3600,
        ]);

        try {
            $p = new QwenProvider(['region' => 'code']);
            $this->assertSame('portal.qwen.ai', $this->host($p));
            $this->assertStringContainsString('/v1/compatible-mode/v1', $this->baseUri($p));
        } finally {
            @unlink($tmp . '/.superagent/credentials/qwen-code.json');
            @rmdir($tmp . '/.superagent/credentials');
            @rmdir($tmp . '/.superagent');
            @rmdir($tmp);
            putenv($origHome === false ? 'HOME' : 'HOME=' . $origHome);
        }
    }

    public function test_code_region_does_not_double_compatible_mode_suffix(): void
    {
        // Some accounts return resource_url that already ends in
        // /compatible-mode/v1 — we must not append a second copy.
        $origHome = getenv('HOME');
        $tmp = sys_get_temp_dir() . '/superagent-qwen-resource-' . bin2hex(random_bytes(4));
        mkdir($tmp . '/.superagent/credentials', 0755, true);
        putenv('HOME=' . $tmp);

        $store = new \SuperAgent\Auth\CredentialStore(
            baseDir: $tmp . '/.superagent/credentials',
            encryptionEnabled: false,
        );
        $creds = new \SuperAgent\Auth\QwenCodeCredentials($store);
        $creds->save([
            'access_token' => 'oauth-tok',
            'resource_url' => 'https://account.example/compatible-mode/v1',
            'expires_at' => time() + 3600,
        ]);

        try {
            $p = new QwenProvider(['region' => 'code']);
            $this->assertStringNotContainsString(
                '/compatible-mode/v1/compatible-mode/v1',
                $this->baseUri($p),
            );
        } finally {
            @unlink($tmp . '/.superagent/credentials/qwen-code.json');
            @rmdir($tmp . '/.superagent/credentials');
            @rmdir($tmp . '/.superagent');
            @rmdir($tmp);
            putenv($origHome === false ? 'HOME' : 'HOME=' . $origHome);
        }
    }

    // ── helpers ───────────────────────────────────────────────────

    private function buildBody(
        QwenProvider $p,
        array $messages,
        array $tools,
        ?string $system,
        array $options,
    ): array {
        $rc = new ReflectionClass($p);
        while ($rc && ! $rc->hasMethod('buildRequestBody')) {
            $rc = $rc->getParentClass();
        }
        $m = $rc->getMethod('buildRequestBody');
        return $m->invoke($p, $messages, $tools, $system, $options);
    }

    private function host(QwenProvider $p): string
    {
        return parse_url($this->baseUri($p), PHP_URL_HOST);
    }

    private function baseUri(QwenProvider $p): string
    {
        $rc = new ReflectionClass($p);
        while ($rc && ! $rc->hasProperty('client')) {
            $rc = $rc->getParentClass();
        }
        $prop = $rc->getProperty('client');
        return (string) $prop->getValue($p)->getConfig('base_uri');
    }

    private function clientHeaders(QwenProvider $p): array
    {
        $rc = new ReflectionClass($p);
        while ($rc && ! $rc->hasProperty('client')) {
            $rc = $rc->getParentClass();
        }
        $prop = $rc->getProperty('client');
        $headers = $prop->getValue($p)->getConfig()['headers'] ?? [];
        return array_change_key_case($headers, CASE_LOWER);
    }
}
