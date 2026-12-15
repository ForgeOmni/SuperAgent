<?php

declare(strict_types=1);

namespace SuperAgent\Tests\Unit\Providers;

use PHPUnit\Framework\TestCase;
use SuperAgent\Exceptions\ProviderException;
use SuperAgent\Messages\UserMessage;
use SuperAgent\Providers\GlmProvider;

class GlmProviderTest extends TestCase
{
    public function test_constructor_requires_api_key(): void
    {
        $this->expectException(ProviderException::class);
        new GlmProvider([]);
    }

    public function test_default_region_is_intl_z_ai(): void
    {
        $p = new GlmProvider(['api_key' => 'k']);
        $this->assertSame('intl', $p->getRegion());
        $this->assertSame('api.z.ai', $this->host($p));
    }

    public function test_cn_region_is_bigmodel(): void
    {
        $p = new GlmProvider(['api_key' => 'k', 'region' => 'cn']);
        $this->assertSame('open.bigmodel.cn', $this->host($p));
    }

    public function test_unknown_region_throws(): void
    {
        $this->expectException(ProviderException::class);
        new GlmProvider(['api_key' => 'k', 'region' => 'us']);
    }

    public function test_name_is_glm(): void
    {
        $p = new GlmProvider(['api_key' => 'k']);
        $this->assertSame('glm', $p->name());
    }

    public function test_default_model_is_glm_5_4(): void
    {
        $p = new GlmProvider(['api_key' => 'k']);
        $this->assertSame('glm-5.4', $p->getModel());
    }

    public function test_thinking_option_injects_body_field(): void
    {
        $p = new GlmProvider(['api_key' => 'k']);
        $body = $this->buildBody($p, [new UserMessage('hi')], [], null, ['thinking' => true]);
        $this->assertArrayHasKey('thinking', $body);
        $this->assertSame(['type' => 'enabled'], $body['thinking']);
    }

    public function test_thinking_accepts_explicit_shape(): void
    {
        $p = new GlmProvider(['api_key' => 'k', 'model' => 'glm-5.2']);
        $body = $this->buildBody($p, [new UserMessage('hi')], [], null, [
            'thinking' => ['type' => 'enabled', 'budget_tokens' => 4000],
        ]);
        $this->assertSame(
            ['type' => 'enabled', 'budget_tokens' => 4000],
            $body['thinking'],
        );
    }

    public function test_thinking_absent_by_default(): void
    {
        $p = new GlmProvider(['api_key' => 'k']);
        $body = $this->buildBody($p, [new UserMessage('hi')], [], null, []);
        $this->assertArrayNotHasKey('thinking', $body);
    }

    public function test_reasoning_effort_option_merges_into_body(): void
    {
        // Pinned to 5.2: the default (5.4) makes thinking mandatory, which
        // is covered by test_glm_5_3_reasoning_effort_dial().
        $p = new GlmProvider(['api_key' => 'k', 'model' => 'glm-5.2']);
        $body = $this->buildBody($p, [new UserMessage('hi')], [], null, ['reasoning_effort' => 'max']);
        $this->assertSame('max', $body['reasoning_effort']);
        $this->assertSame(['type' => 'enabled'], $body['thinking']);

        $off = $this->buildBody($p, [new UserMessage('hi')], [], null, ['reasoning_effort' => 'off']);
        $this->assertSame(['type' => 'disabled'], $off['thinking']);
        $this->assertArrayNotHasKey('reasoning_effort', $off);
    }

    public function test_reasoning_effort_fragment_tiers(): void
    {
        // Pre-5.3 dial (5.3 is covered separately below).
        $p = new GlmProvider(['api_key' => 'k', 'model' => 'glm-5.2']);
        $this->assertSame(['thinking' => ['type' => 'disabled']], $p->reasoningEffortFragment('off'));
        $this->assertSame(
            ['reasoning_effort' => 'high', 'thinking' => ['type' => 'enabled']],
            $p->reasoningEffortFragment('high'),
        );
        $this->assertSame(
            ['reasoning_effort' => 'max', 'thinking' => ['type' => 'enabled']],
            $p->reasoningEffortFragment('max'),
        );
        // Unknown values yield an empty fragment so a misconfigured caller
        // never poisons the request body.
        $this->assertSame([], $p->reasoningEffortFragment('bogus'));

        // Pre-5.3 dial has no genuine low tier — low collapses onto high.
        $this->assertSame(
            ['reasoning_effort' => 'high', 'thinking' => ['type' => 'enabled']],
            $p->reasoningEffortFragment('low'),
        );
    }

    public function test_glm_5_3_flash_keeps_the_ordinary_dial(): void
    {
        // glm-5.3-flash is a separate natively-multimodal model, not the
        // coding post-train — Z.ai never documented mandatory thinking for
        // it, so `off` must still disable thinking.
        $p = new GlmProvider(['api_key' => 'k', 'model' => 'glm-5.3-flash']);
        $this->assertSame(
            ['thinking' => ['type' => 'disabled']],
            $p->reasoningEffortFragment('off'),
        );
    }

    public function test_glm_5_3_reasoning_effort_dial(): void
    {
        // GLM-5.3 widens the dial to low|high|max and makes thinking
        // mandatory: "off" degrades to the low tier instead of disabling,
        // matching Z.AI's Coding Plan adapters. Applies to the [1m] route too.
        foreach (['glm-5.3', 'glm-5.3[1m]'] as $id) {
            $p = new GlmProvider(['api_key' => 'k', 'model' => $id]);

            $this->assertSame(
                ['reasoning_effort' => 'low', 'thinking' => ['type' => 'enabled']],
                $p->reasoningEffortFragment('low'),
                "{$id}: low must stay low (genuine tier on 5.3)",
            );
            $this->assertSame(
                ['reasoning_effort' => 'low', 'thinking' => ['type' => 'enabled']],
                $p->reasoningEffortFragment('off'),
                "{$id}: off degrades to low — thinking cannot be disabled",
            );
            $this->assertSame(
                ['reasoning_effort' => 'high', 'thinking' => ['type' => 'enabled']],
                $p->reasoningEffortFragment('high'),
            );
            $this->assertSame(
                ['reasoning_effort' => 'max', 'thinking' => ['type' => 'enabled']],
                $p->reasoningEffortFragment('max'),
            );
            $this->assertSame([], $p->reasoningEffortFragment('bogus'));
        }
    }

    public function test_glm_5_4_defaults_follow_the_guide(): void
    {
        // Thinking is always on (no `thinking` field needed); the guide
        // recommends clear_thinking=false + reasoning_effort=max.
        $p = new GlmProvider(['api_key' => 'k']);
        $body = $this->buildBody($p, [new UserMessage('hi')], [], null, []);
        $this->assertSame(false, $body['clear_thinking']);
        $this->assertSame('max', $body['reasoning_effort']);
        $this->assertArrayNotHasKey('thinking', $body);

        $overridden = $this->buildBody($p, [new UserMessage('hi')], [], null, [
            'clear_thinking' => true,
            'reasoning_effort' => 'low',
        ]);
        $this->assertTrue($overridden['clear_thinking']);
        $this->assertSame('low', $overridden['reasoning_effort']);
    }

    public function test_glm_5_4_never_sends_thinking_disabled(): void
    {
        $p = new GlmProvider(['api_key' => 'k']);
        $this->assertSame(
            ['reasoning_effort' => 'low', 'thinking' => ['type' => 'enabled']],
            $p->reasoningEffortFragment('off'),
        );
        $body = $this->buildBody($p, [new UserMessage('hi')], [], null, ['thinking' => 'disabled']);
        $this->assertSame(['type' => 'enabled'], $body['thinking']);
    }

    public function test_glm_5_3_flashx_is_always_on_per_catalog(): void
    {
        $p = new GlmProvider(['api_key' => 'k', 'model' => 'glm-5.3-flashx']);
        $this->assertTrue($p->thinkingAlwaysOn('glm-5.3-flashx'));
        $this->assertSame('low', $p->reasoningEffortFragment('off')['reasoning_effort']);
    }

    public function test_older_models_get_no_preserved_thinking_defaults(): void
    {
        $p = new GlmProvider(['api_key' => 'k', 'model' => 'glm-5.2']);
        $body = $this->buildBody($p, [new UserMessage('hi')], [], null, []);
        $this->assertArrayNotHasKey('clear_thinking', $body);
        $this->assertArrayNotHasKey('reasoning_effort', $body);
    }

    public function test_tool_stream_passes_through(): void
    {
        $p = new GlmProvider(['api_key' => 'k']);
        $body = $this->buildBody($p, [new UserMessage('hi')], [], null, ['tool_stream' => true]);
        $this->assertTrue($body['tool_stream']);
        $plain = $this->buildBody($p, [new UserMessage('hi')], [], null, []);
        $this->assertArrayNotHasKey('tool_stream', $plain);
    }

    public function test_glm_5_4_replays_reasoning_content(): void
    {
        $p = new GlmProvider(['api_key' => 'k']);
        $assistant = new \SuperAgent\Messages\AssistantMessage();
        $assistant->content = [
            \SuperAgent\Messages\ContentBlock::thinking('plan first'),
            \SuperAgent\Messages\ContentBlock::text('done'),
        ];
        $wire = $p->formatMessages([new UserMessage('hi'), $assistant]);
        $this->assertSame('plan first', $wire[1]['reasoning_content']);

        $old = new GlmProvider(['api_key' => 'k', 'model' => 'glm-5.2']);
        $this->assertArrayNotHasKey('reasoning_content', $old->formatMessages([new UserMessage('hi'), $assistant])[1]);
    }

    public function test_base_path_is_api_paas_v4(): void
    {
        // GLM's base URL already contains /api/paas/v4/, so chat endpoint is
        // relative to it — reflected through the client's base_uri.
        $p = new GlmProvider(['api_key' => 'k']);
        $client = $this->extractClient($p);
        $uri = (string) $client->getConfig('base_uri');
        $this->assertStringContainsString('/api/paas/v4/', $uri);
    }

    private function buildBody(
        GlmProvider $p,
        array $messages,
        array $tools,
        ?string $system,
        array $options,
    ): array {
        $ref = new \ReflectionObject($p);
        while ($ref && ! $ref->hasMethod('buildRequestBody')) {
            $ref = $ref->getParentClass();
        }
        $m = $ref->getMethod('buildRequestBody');
        return $m->invoke($p, $messages, $tools, $system, $options);
    }

    private function host(object $p): string
    {
        $client = $this->extractClient($p);
        return parse_url((string) $client->getConfig('base_uri'), PHP_URL_HOST);
    }

    private function extractClient(object $p): \GuzzleHttp\Client
    {
        $r = new \ReflectionObject($p);
        while ($r && ! $r->hasProperty('client')) {
            $r = $r->getParentClass();
        }
        $prop = $r->getProperty('client');
        return $prop->getValue($p);
    }
}
