<?php

declare(strict_types=1);

namespace SuperAgent\Tests\Unit\Providers;

use PHPUnit\Framework\TestCase;
use SuperAgent\Providers\QwenAnthropicProvider;

class QwenAnthropicProviderTest extends TestCase
{
    public function test_default_model_is_qwen4_max(): void
    {
        $p = new QwenAnthropicProvider(['api_key' => 'k']);
        $this->assertSame('qwen4-max', $p->getModel());
        $this->assertSame('qwen-anthropic', $p->name());
    }

    public function test_effort_goes_out_as_output_config_snapped_to_qwen_levels(): void
    {
        $p = new QwenAnthropicProvider(['api_key' => 'k']);
        $this->assertSame(['output_config' => ['effort' => 'low']], $p->reasoningEffortFragment('minimal'));
        $this->assertSame(['output_config' => ['effort' => 'high']], $p->reasoningEffortFragment('medium'));
        $this->assertSame(['output_config' => ['effort' => 'xhigh']], $p->reasoningEffortFragment('max'));
        $this->assertSame([], $p->reasoningEffortFragment('off'));
        $this->assertSame([], $p->reasoningEffortFragment('bogus'));
    }

    public function test_models_without_an_effort_dial_send_nothing(): void
    {
        $p = new QwenAnthropicProvider(['api_key' => 'k', 'model' => 'qwen3.8-max']);
        $this->assertSame([], $p->reasoningEffortFragment('high'));
    }
}
