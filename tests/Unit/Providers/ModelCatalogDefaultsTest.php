<?php

declare(strict_types=1);

namespace SuperAgent\Tests\Unit\Providers;

use PHPUnit\Framework\TestCase;
use SuperAgent\Providers\BedrockProvider;
use SuperAgent\Providers\ModelCatalog;
use SuperAgent\Providers\OllamaProvider;
use SuperAgent\Providers\ProviderRegistry;
use SuperAgent\Providers\QwenAnthropicProvider;

/**
 * The default model of each provider lives in one place: `providers[p].default`
 * of the catalog, read through ModelCatalog::defaultFor(). Provider classes and
 * hosts (a settings page showing "the default") ask there instead of keeping
 * their own copy of a model id.
 */
class ModelCatalogDefaultsTest extends TestCase
{
    /** Registry key => catalog block it shares, for every provider class with a catalog default. */
    private const PROVIDERS = [
        'anthropic' => 'anthropic', 'openai' => 'openai', 'openai-responses' => 'openai',
        'openrouter' => 'openrouter', 'bedrock' => 'bedrock', 'ollama' => 'ollama',
        'gemini' => 'gemini', 'kimi' => 'kimi', 'qwen' => 'qwen', 'qwen-native' => 'qwen',
        'qwen-anthropic' => 'qwen', 'glm' => 'glm', 'minimax' => 'minimax', 'meta' => 'meta',
        'meta-responses' => 'meta', 'deepseek' => 'deepseek', 'grok' => 'grok',
    ];

    protected function setUp(): void
    {
        ModelCatalog::clearOverrides();
    }

    protected function tearDown(): void
    {
        ModelCatalog::clearOverrides();
    }

    public function test_every_default_is_a_model_of_its_own_block(): void
    {
        foreach (self::PROVIDERS as $key => $block) {
            $default = ModelCatalog::defaultFor($key);
            $this->assertIsString($default, "{$key} has a default");
            $ids = array_column(ModelCatalog::modelsFor($block), 'id');
            $this->assertContains($default, $ids, "{$key}'s default is listed under {$block}");
        }
        $this->assertSame(ModelCatalog::defaultFor('openai'), ModelCatalog::defaultFor('openai-responses'));
        $this->assertNull(ModelCatalog::defaultFor('lmstudio'), 'a local server has no catalog default');
        $this->assertNull(ModelCatalog::defaultFor('openai-compatible'), 'a server of your own has no catalog default');
        $this->assertNull(ModelCatalog::defaultFor('no-such-provider'));
        $this->assertSame(ModelCatalog::defaultFor('gemini'), ModelCatalog::defaults()['gemini']);
    }

    public function test_every_provider_class_starts_on_the_catalog_default(): void
    {
        $config = [
            'api_key' => 'test-key',
            'access_key' => 'AKIATEST', 'secret_key' => 'secret', 'region' => 'us-east-1',
            'base_url' => 'http://127.0.0.1:1',
        ];
        foreach (array_keys(self::PROVIDERS) as $key) {
            if ($key === 'bedrock' && ! class_exists(\Aws\Credentials\Credentials::class)) {
                continue; // the AWS SDK is optional; the constant below still checks Bedrock
            }
            $provider = ProviderRegistry::create($key, $config);
            $this->assertSame(ModelCatalog::defaultFor($key), $provider->getModel(), "{$key} without a model");
        }
        // The public constants stay for callers that read them, and agree.
        $this->assertSame(ModelCatalog::defaultFor('bedrock'), BedrockProvider::DEFAULT_MODEL);
        $this->assertSame(ModelCatalog::defaultFor('ollama'), OllamaProvider::DEFAULT_MODEL);
        $this->assertSame(ModelCatalog::defaultFor('qwen-anthropic'), QwenAnthropicProvider::DEFAULT_MODEL);
    }

    public function test_a_named_model_still_wins(): void
    {
        $provider = ProviderRegistry::create('openai', ['api_key' => 'test-key', 'model' => 'gpt-6.2-astra']);
        $this->assertSame('gpt-6.2-astra', $provider->getModel());
    }

    public function test_a_loaded_catalog_may_move_a_default_and_keeps_the_bundled_ones_it_does_not_name(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'models');
        file_put_contents($file, json_encode(['providers' => [
            'openai' => ['default' => 'gpt-6.2-astra', 'models' => [['id' => 'gpt-6.2-astra']]],
            'gemini' => ['models' => [['id' => 'gemini-3.8-flash']]],
        ]]));
        $bundledGemini = ModelCatalog::defaultFor('gemini');
        try {
            ModelCatalog::loadFromFile($file);
            $this->assertSame('gpt-6.2-astra', ModelCatalog::defaultFor('openai'));
            $this->assertSame('gpt-6.2-astra', ModelCatalog::defaultFor('openai-responses'));
            $this->assertSame($bundledGemini, ModelCatalog::defaultFor('gemini'));
        } finally {
            @unlink($file);
            ModelCatalog::invalidate();
        }
    }
}
