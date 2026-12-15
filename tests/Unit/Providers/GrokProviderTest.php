<?php

namespace SuperAgent\Tests\Unit\Providers;

use PHPUnit\Framework\TestCase;
use SuperAgent\CostCalculator;
use SuperAgent\Exceptions\ProviderException;
use SuperAgent\Messages\Usage;
use SuperAgent\Providers\ChatCompletionsProvider;
use SuperAgent\Providers\GrokProvider;
use SuperAgent\Providers\ModelCatalog;
use SuperAgent\Providers\ProviderRegistry;
use SuperAgent\Tools\Builtin\WorkflowTool;

/**
 * xAI Grok provider support: registry wiring, catalog pricing / alias
 * resolution (verified against docs.x.ai — grok-4.7 flagship at $2/$6,
 * 500K ctx, api.x.ai/v1), OpenAI tool-format reuse, env discovery,
 * reasoning_effort clamping (grok-4.7 / 4.6 four-level dial with xhigh,
 * grok-4.5 three-level, grok-4.3 none|low|medium, multi-agent agent
 * count, grok-4.20 none), safety_identifier / guidelines passthrough and
 * x-grok-conv-id cache pinning. Also pins that Cursor Composer support was removed (it
 * has no official public API).
 */
class GrokProviderTest extends TestCase
{
    public function test_registry_creates_grok(): void
    {
        $p = ProviderRegistry::create('grok', ['api_key' => 'k']);
        $this->assertInstanceOf(GrokProvider::class, $p);
        $this->assertInstanceOf(ChatCompletionsProvider::class, $p);
        $this->assertSame('grok', $p->name());
        $this->assertSame('grok-4.7', $p->getModel());
    }

    public function test_provider_registered_with_capabilities(): void
    {
        $this->assertContains('grok', ProviderRegistry::getProviders());
        // grok-4.7 flagship window (grok-4.3 / grok-4.20 go higher per-model).
        $this->assertSame(500_000, ProviderRegistry::getCapabilities('grok')['max_context']);
    }

    public function test_catalog_pricing_and_alias_resolution(): void
    {
        $grok47 = ModelCatalog::pricing('grok-4.7');
        $this->assertSame(2.00, $grok47['input']);
        $this->assertSame(6.00, $grok47['output']);
        $grok45 = ModelCatalog::pricing('grok-4.5');
        $this->assertSame(2.00, $grok45['input']);
        $this->assertSame(6.00, $grok45['output']);
        $this->assertSame(1.25, (float) ModelCatalog::pricing('grok-4.3')['input']);
        $this->assertSame(2.50, (float) ModelCatalog::pricing('grok-4.3')['output']);
        // Retired ids are gone from the catalog.
        foreach (['grok-4', 'grok-4-fast', 'grok-code-fast-1', 'grok-3', 'grok-3-mini', 'grok-build-0.1'] as $retired) {
            $this->assertNull(ModelCatalog::pricing($retired), $retired);
        }
        // `grok` alias resolves to the flagship; pinned `-latest` aliases
        // stay on their own version.
        $this->assertSame('grok-4.7', ModelCatalog::resolveAlias('grok'));
        $this->assertSame('grok-4.6', ModelCatalog::resolveAlias('grok-4.6-latest'));
        $this->assertSame('grok-4.5', ModelCatalog::resolveAlias('grok-4.5-latest'));
    }

    public function test_cost_calculator_pricing(): void
    {
        // 100K in / 100K out stays under the 200K long-context threshold.
        $usage = new Usage(100_000, 100_000);
        $this->assertEqualsWithDelta(0.8, CostCalculator::calculate('grok-4.7', $usage), 0.001);
        $this->assertEqualsWithDelta(0.8, CostCalculator::calculate('grok-4.5', $usage), 0.001);
        $this->assertEqualsWithDelta(0.375, CostCalculator::calculate('grok-4.3', $usage), 0.001);
        // At >= 200K prompt tokens the whole 4.7 request bills $4 / $12.
        $this->assertEqualsWithDelta(16.0, CostCalculator::calculate('grok-4.7', new Usage(1_000_000, 1_000_000)), 0.001);
    }

    public function test_tools_use_openai_function_shape(): void
    {
        $p = ProviderRegistry::create('grok', ['api_key' => 'k']);
        $formatted = $p->formatTools([new WorkflowTool()]);
        $this->assertCount(1, $formatted);
        $this->assertSame('function', $formatted[0]['type']);
        $this->assertSame('workflow', $formatted[0]['function']['name']);
        $this->assertArrayHasKey('parameters', $formatted[0]['function']);
    }

    public function test_discover_picks_up_env_key(): void
    {
        $prev = getenv('XAI_API_KEY');
        putenv('XAI_API_KEY=test');
        try {
            $this->assertContains('grok', ProviderRegistry::discover());
        } finally {
            $prev === false ? putenv('XAI_API_KEY') : putenv('XAI_API_KEY=' . $prev);
        }
    }

    public function test_reasoning_effort_four_level_dial_on_grok_47_and_46(): void
    {
        // low|medium|high|xhigh; reasoning is always on and `none` is a
        // 400, so `off` sends nothing and the server default (high) applies.
        foreach (['grok-4.7', 'grok-4.6'] as $id) {
            $p = new GrokProvider(['api_key' => 'k', 'model' => $id]);
            $this->assertSame(['reasoning_effort' => 'low'], $p->reasoningEffortFragment('low'));
            $this->assertSame(['reasoning_effort' => 'low'], $p->reasoningEffortFragment('minimal'));
            $this->assertSame(['reasoning_effort' => 'medium'], $p->reasoningEffortFragment('medium'));
            $this->assertSame(['reasoning_effort' => 'high'], $p->reasoningEffortFragment('high'));
            $this->assertSame(['reasoning_effort' => 'xhigh'], $p->reasoningEffortFragment('max'));
            $this->assertSame(['reasoning_effort' => 'xhigh'], $p->reasoningEffortFragment('xhigh'));
            $this->assertSame([], $p->reasoningEffortFragment('off'));
            $this->assertSame([], $p->reasoningEffortFragment('none'));
        }
    }

    public function test_reasoning_effort_three_level_dial_on_grok_45(): void
    {
        $p = new GrokProvider(['api_key' => 'k', 'model' => 'grok-4.5']);
        $this->assertSame(['reasoning_effort' => 'low'], $p->reasoningEffortFragment('low'));
        $this->assertSame(['reasoning_effort' => 'medium'], $p->reasoningEffortFragment('medium'));
        $this->assertSame(['reasoning_effort' => 'high'], $p->reasoningEffortFragment('high'));
        // xhigh is treated as high on 4.5 — clamp rather than send it.
        $this->assertSame(['reasoning_effort' => 'high'], $p->reasoningEffortFragment('xhigh'));
        $this->assertSame(['reasoning_effort' => 'high'], $p->reasoningEffortFragment('max'));
        $this->assertSame([], $p->reasoningEffortFragment('off'));
    }

    public function test_grok_43_takes_none_low_medium(): void
    {
        $p = new GrokProvider(['api_key' => 'k', 'model' => 'grok-4.3']);
        $this->assertSame(['reasoning_effort' => 'none'], $p->reasoningEffortFragment('off'));
        $this->assertSame(['reasoning_effort' => 'low'], $p->reasoningEffortFragment('low'));
        $this->assertSame(['reasoning_effort' => 'medium'], $p->reasoningEffortFragment('medium'));
        $this->assertSame(['reasoning_effort' => 'medium'], $p->reasoningEffortFragment('high'));
        $this->assertSame(['reasoning_effort' => 'medium'], $p->reasoningEffortFragment('max'));
        $this->assertSame(['reasoning_effort' => 'low'], $p->reasoningEffortFragment('minimal'));
    }

    public function test_multi_agent_effort_picks_the_team_size_and_420_takes_none(): void
    {
        $multi = new GrokProvider(['api_key' => 'k', 'model' => 'grok-4.20-multi-agent-0309']);
        $this->assertSame(['reasoning_effort' => 'low'], $multi->reasoningEffortFragment('medium'));
        $this->assertSame(['reasoning_effort' => 'high'], $multi->reasoningEffortFragment('xhigh'));
        $this->assertSame([], $multi->reasoningEffortFragment('off'));

        $reasoning = new GrokProvider(['api_key' => 'k', 'model' => 'grok-4.20-0309-reasoning']);
        $this->assertSame([], $reasoning->reasoningEffortFragment('high'));
    }

    public function test_request_body_uses_per_call_model_and_new_passthroughs(): void
    {
        $p = new GrokProvider(['api_key' => 'k']);
        $body = $this->body($p, [
            'model' => 'grok-4.5',
            'reasoning_effort' => 'xhigh',
            'safety_identifier' => 'user-hash-1',
            'guidelines' => ['nsfw', 'profanity'],
            'extra_body' => ['logprobs' => true, 'top_logprobs' => 5],
        ]);

        $this->assertSame('high', $body['reasoning_effort']);
        $this->assertSame('user-hash-1', $body['safety_identifier']);
        $this->assertSame(['nsfw', 'profanity'], $body['guidelines']);
        $this->assertArrayNotHasKey('logprobs', $body);
        $this->assertArrayNotHasKey('top_logprobs', $body);

        $bare = $this->body($p, []);
        $this->assertArrayNotHasKey('safety_identifier', $bare);
        $this->assertArrayNotHasKey('guidelines', $bare);
        $this->assertArrayNotHasKey('reasoning_effort', $bare);
    }

    public function test_conversation_id_pins_cache_via_header(): void
    {
        // xAI cache routing: conversation_id (or prompt_cache_key) becomes
        // the x-grok-conv-id header on the Chat Completions surface.
        $p = new GrokProvider(['api_key' => 'k', 'conversation_id' => 'conv-123']);
        $ref = new \ReflectionObject($p);
        $prop = $ref->getProperty('client');
        $headers = $prop->getValue($p)->getConfig('headers');
        $this->assertSame('conv-123', $headers['x-grok-conv-id'] ?? null);

        $bare = new GrokProvider(['api_key' => 'k']);
        $bareHeaders = $prop->getValue($bare)->getConfig('headers');
        $this->assertArrayNotHasKey('x-grok-conv-id', $bareHeaders);
    }

    public function test_cursor_is_catalog_reference_only_never_a_provider(): void
    {
        // Cursor has no official public OpenAI-compatible API, so it is
        // intentionally NOT a callable provider. Since 1.1.9 its managed
        // models (composer-2.5, cursor-grok-4.5-high) exist as catalog-only
        // reference entries — subscription-billed, dispatched via the
        // cursor-agent CLI — but the registry must keep refusing 'cursor'.
        $this->assertNotContains('cursor', ProviderRegistry::getProviders());
        $this->assertNull(ModelCatalog::resolveAlias('cursor'));
        $this->assertSame('composer-2.5', ModelCatalog::resolveAlias('composer'));
        $this->assertNull(ModelCatalog::pricing('composer-2.5')); // no per-token price: subscription-only
        $this->assertNull(ModelCatalog::pricing('composer-1'));

        $this->expectException(ProviderException::class);
        ProviderRegistry::create('cursor', ['api_key' => 'k']);
    }

    /**
     * @param  array<string, mixed> $options
     * @return array<string, mixed>
     */
    private function body(GrokProvider $p, array $options): array
    {
        $m = new \ReflectionMethod($p, 'buildRequestBody');

        return $m->invoke($p, [new \SuperAgent\Messages\UserMessage('hi')], [], null, $options);
    }
}
