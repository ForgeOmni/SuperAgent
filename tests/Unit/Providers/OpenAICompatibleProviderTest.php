<?php

declare(strict_types=1);

namespace SuperAgent\Tests\Unit\Providers;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use SuperAgent\Exceptions\ProviderException;
use SuperAgent\Messages\UserMessage;
use SuperAgent\Providers\ChatCompletionsProvider;
use SuperAgent\Providers\ModelCatalog;
use SuperAgent\Providers\ModelCatalogRefresher;
use SuperAgent\Providers\OpenAICompatibleProvider;
use SuperAgent\Providers\ProviderRegistry;

class OpenAICompatibleProviderTest extends TestCase
{
    protected function tearDown(): void
    {
        ModelCatalogRefresher::$clientFactory = null;
    }

    public function test_registry_resolves_the_key_and_host_config_reaches_the_provider(): void
    {
        $p = ProviderRegistry::createForHost('openai-compatible', [
            'api_key' => 'gateway-key',
            'base_url' => 'http://127.0.0.1:7411',
            'model' => 'served-model',
            'extra' => ['http_headers' => ['X-Tenant' => 'acme']],
        ]);

        $this->assertInstanceOf(OpenAICompatibleProvider::class, $p);
        $this->assertSame('openai-compatible', $p->name());
        $this->assertSame('served-model', $p->getModel());
        $this->assertSame('http://127.0.0.1:7411/', $this->clientConfig($p)['base_uri']->__toString());
        $headers = $this->clientConfig($p)['headers'];
        $this->assertSame('Bearer gateway-key', $headers['Authorization']);
        $this->assertSame('acme', $headers['X-Tenant']);
    }

    public function test_base_url_and_model_are_required(): void
    {
        foreach ([[], ['base_url' => 'http://127.0.0.1:8000'], ['model' => 'm'], ['base_url' => ' ', 'model' => 'm']] as $config) {
            try {
                new OpenAICompatibleProvider($config);
                $this->fail('accepted ' . json_encode($config));
            } catch (ProviderException $e) {
                $this->assertStringContainsString('openai-compatible', $e->getMessage());
            }
        }
    }

    public function test_a_placeholder_bearer_is_sent_when_no_key_is_given(): void
    {
        $p = new OpenAICompatibleProvider(['base_url' => 'http://127.0.0.1:8000', 'model' => 'm']);

        $this->assertSame('Bearer ' . OpenAICompatibleProvider::PLACEHOLDER_KEY, $this->clientConfig($p)['headers']['Authorization']);
    }

    public function test_the_catalog_has_no_default_and_no_models_for_it(): void
    {
        $this->assertNull(ModelCatalog::defaultFor('openai-compatible'));
        $this->assertSame([], ModelCatalog::modelsFor('openai-compatible'));
    }

    public function test_a_chat_goes_to_v1_chat_completions_with_the_given_model(): void
    {
        $history = [];
        $sse = "data: {\"choices\":[{\"index\":0,\"delta\":{\"role\":\"assistant\",\"content\":\"Hello\"}}]}\n\n"
            . "data: {\"choices\":[{\"index\":0,\"delta\":{},\"finish_reason\":\"stop\"}],\"usage\":{\"prompt_tokens\":3,\"completion_tokens\":1}}\n\n"
            . "data: [DONE]\n\n";
        $p = new OpenAICompatibleProvider(['base_url' => 'http://127.0.0.1:8000', 'model' => 'served-model']);
        $this->swapClient($p, [new Response(200, ['Content-Type' => 'text/event-stream'], $sse)], $history);

        $text = '';
        foreach ($p->chat([new UserMessage('hi')]) as $message) {
            $text .= $message->text();
        }

        $this->assertSame('Hello', $text);
        $this->assertCount(1, $history);
        $this->assertSame('v1/chat/completions', ltrim($history[0]['request']->getUri()->getPath(), '/'));
        $this->assertSame('served-model', json_decode((string) $history[0]['request']->getBody(), true)['model']);
    }

    public function test_list_models_asks_the_server_and_writes_no_cache(): void
    {
        $seen = [];
        ModelCatalogRefresher::$clientFactory = function (string $base, string $key, array $headers) use (&$seen) {
            $seen = ['base' => $base, 'key' => $key, 'headers' => $headers];

            return new Client(['handler' => HandlerStack::create(new MockHandler([
                new Response(200, [], json_encode(['object' => 'list', 'data' => [
                    ['id' => 'qwen-local', 'object' => 'model'],
                    ['id' => 'gemma-local', 'object' => 'model'],
                    ['object' => 'model'],
                ]])),
            ]))]);
        };
        $cache = ModelCatalogRefresher::cachePath('openai-compatible');
        $before = is_file($cache);

        $ids = OpenAICompatibleProvider::listModels([
            'base_url' => 'http://127.0.0.1:7411/',
            'http_headers' => ['X-Tenant' => 'acme'],
        ]);

        $this->assertSame(['qwen-local', 'gemma-local'], $ids);
        $this->assertSame('http://127.0.0.1:7411/', $seen['base']);
        $this->assertSame(OpenAICompatibleProvider::PLACEHOLDER_KEY, $seen['key']);
        $this->assertSame('acme', $seen['headers']['X-Tenant']);
        $this->assertSame($before, is_file($cache), 'the list is the server\'s: nothing is cached');
    }

    public function test_list_models_needs_a_base_url_and_reports_an_unreachable_server(): void
    {
        try {
            OpenAICompatibleProvider::listModels([]);
            $this->fail('listed without base_url');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('base_url', $e->getMessage());
        }

        ModelCatalogRefresher::$clientFactory = static fn () => new Client(['handler' => HandlerStack::create(new MockHandler([
            new Response(200, [], 'not json'),
        ]))]);
        $this->expectException(\RuntimeException::class);
        OpenAICompatibleProvider::listModels(['base_url' => 'http://127.0.0.1:7411']);
    }

    /** @return array<string,mixed> */
    private function clientConfig(OpenAICompatibleProvider $p): array
    {
        $client = (new \ReflectionClass(ChatCompletionsProvider::class))->getProperty('client')->getValue($p);

        return (array) (new \ReflectionClass($client))->getProperty('config')->getValue($client);
    }

    /**
     * @param list<Response> $responses
     * @param array<int,array<string,mixed>> $history
     */
    private function swapClient(OpenAICompatibleProvider $p, array $responses, array &$history): void
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($history));
        (new \ReflectionClass(ChatCompletionsProvider::class))->getProperty('client')->setValue($p, new Client([
            'handler' => $stack,
            'base_uri' => 'http://127.0.0.1:8000/',
        ]));
    }
}
