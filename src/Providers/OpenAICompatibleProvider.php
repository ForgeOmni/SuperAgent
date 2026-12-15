<?php

declare(strict_types=1);

namespace SuperAgent\Providers;

use SuperAgent\Exceptions\ProviderException;

/**
 * Any server that speaks the OpenAI Chat Completions wire at an address of
 * your own: vLLM, llama.cpp's server, text-generation-inference, LocalAI, a
 * company gateway in front of models you host.
 *
 *   $agent = new Agent([
 *       'provider' => 'openai-compatible',
 *       'base_url' => 'http://127.0.0.1:8000',
 *       'model'    => 'my-served-model',
 *       'api_key'  => getenv('MY_GATEWAY_KEY'),   // optional
 *   ]);
 *
 * Unlike `openai` with a `base_url` override, nothing here assumes OpenAI's
 * own models: no default model, no per-model request rules, no catalog
 * pricing. That is why `base_url` and `model` are both required — there is no
 * public endpoint to fall back to and no model that every such server has.
 *
 * What the server offers is asked of the server itself:
 *
 *   $ids = OpenAICompatibleProvider::listModels(['base_url' => 'http://127.0.0.1:8000']);
 *
 * `http_headers` (and `env_http_headers`) pass through as on every Chat
 * Completions provider, for gateways that want a tenant or project header.
 *
 * @since 1.2.7
 */
class OpenAICompatibleProvider extends ChatCompletionsProvider
{
    /** Sent when no key is given: many such servers reject a request without the header. */
    public const PLACEHOLDER_KEY = 'none';

    public function __construct(array $config)
    {
        if (trim((string) ($config['base_url'] ?? '')) === '') {
            throw new ProviderException(
                "The 'openai-compatible' provider needs 'base_url': the address of the server to call.",
                'openai-compatible',
            );
        }
        if (trim((string) ($config['model'] ?? '')) === '') {
            throw new ProviderException(
                "The 'openai-compatible' provider needs 'model': a name the server at 'base_url' serves "
                . '(OpenAICompatibleProvider::listModels() asks the server for them).',
                'openai-compatible',
            );
        }

        parent::__construct($config);
    }

    /**
     * The model ids the server at `base_url` lists on `GET v1/models`, in the
     * server's order. Nothing is cached and nothing is written to the model
     * catalog: the list is the server's and can change between two calls.
     *
     * @param array{base_url?:string, api_key?:string, timeout?:int, http_headers?:array<string,string>} $config
     * @return list<string>
     * @throws \RuntimeException when the server cannot be reached or does not answer with a model list
     */
    public static function listModels(array $config): array
    {
        return array_values(array_map(
            static fn (array $row): string => (string) $row['id'],
            ModelCatalogRefresher::fetch('openai-compatible', $config),
        ));
    }

    protected function providerName(): string
    {
        return 'openai-compatible';
    }

    protected function defaultRegion(): string
    {
        return 'custom';
    }

    protected function regionToBaseUrl(string $region): string
    {
        // Never reached: the constructor refuses a config without base_url.
        return '';
    }

    protected function defaultModel(): string
    {
        // Never reached: the constructor refuses a config without model.
        return '';
    }

    protected function resolveBearer(array $config): ?string
    {
        $key = trim((string) ($config['api_key'] ?? ''));

        return $key !== '' ? $key : self::PLACEHOLDER_KEY;
    }
}
