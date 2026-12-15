<?php

namespace SuperAgent\Providers;

use Aws\BedrockRuntime\BedrockRuntimeClient;
use Aws\Credentials\Credentials;
use Generator;
use SuperAgent\Contracts\LLMProvider;
use SuperAgent\Enums\StopReason;
use SuperAgent\Exceptions\ProviderException;
use SuperAgent\Messages\AssistantMessage;
use SuperAgent\Messages\Message;
use SuperAgent\StreamingHandler;

/**
 * Claude on Amazon Bedrock (`bedrock-runtime` InvokeModelWithResponseStream).
 *
 * Bedrock forwards the Anthropic Messages body (minus `model` / `stream`,
 * plus `anthropic_version` and beta flags in `anthropic_beta`), so request
 * shaping and stream parsing are the Anthropic provider's — ClaudeModelRules
 * and ClaudeStreamAccumulator — and model ids map onto the same rules:
 * `global.anthropic.claude-opus-5-5` follows Opus 5.5's.
 *
 * Claude 4.6 and later are dateless and invoked through cross-region
 * inference profiles: `global.` / `us.` / `eu.` / `jp.` / `au.` +
 * `anthropic.claude-<family>-<version>` (Opus 4.6 is
 * `anthropic.claude-opus-4-6-v1`; Fable 5.2 is `global.` / `us.` only).
 * Only Anthropic models are supported — the Titan / Llama / Mistral paths
 * were removed with those models.
 *
 * Differences from the Claude API: no fast mode, and computer use keeps the
 * `computer_20251124` tool (Opus 5.5 / Sonnet 5.5 / Fable 5.2 accept it here).
 */
class BedrockProvider implements LLMProvider
{
    public const DEFAULT_MODEL = 'global.anthropic.claude-sonnet-5-5';

    /** Used when the model catalog has no bedrock block. */
    private const FALLBACK_MODELS = [
        'global.anthropic.claude-fable-5-2',
        'global.anthropic.claude-opus-5-5',
        'global.anthropic.claude-sonnet-5-5',
        'global.anthropic.claude-haiku-5-5',
        'global.anthropic.claude-opus-5',
        'global.anthropic.claude-sonnet-5',
        'global.anthropic.claude-opus-4-8',
        'global.anthropic.claude-sonnet-4-6',
        'global.anthropic.claude-opus-4-6-v1',
        'anthropic.claude-haiku-4-5-20251001-v1:0',
    ];

    protected BedrockRuntimeClient $client;
    protected string $model;
    protected int $maxTokens;
    protected int $maxRetries;
    protected string $region;

    public function __construct(array $config)
    {
        $accessKey = $config['access_key'] ?? $config['aws_access_key_id'] ??
            throw new ProviderException('AWS access key is required', 'bedrock');
        $secretKey = $config['secret_key'] ?? $config['aws_secret_access_key'] ??
            throw new ProviderException('AWS secret key is required', 'bedrock');

        $this->region = $config['region'] ?? $config['aws_region'] ?? 'us-east-1';
        $this->model = $config['model'] ?? ModelCatalog::requireDefault('bedrock');
        $this->maxTokens = $config['max_tokens'] ?? 4096;
        $this->maxRetries = $config['max_retries'] ?? 3;

        $credentials = new Credentials($accessKey, $secretKey, $config['session_token'] ?? $config['aws_session_token'] ?? null);

        $this->client = new BedrockRuntimeClient([
            'version' => 'latest',
            'region' => $this->region,
            'credentials' => $credentials,
        ]);
    }

    /**
     * @inheritDoc
     */
    public function chat(
        array $messages,
        array $tools = [],
        ?string $systemPrompt = null,
        array $options = [],
    ): Generator {
        $modelId = $options['model'] ?? $this->model;

        if (! self::isAnthropicModel($modelId)) {
            throw new ProviderException(
                "Unsupported Bedrock model: {$modelId} (only Anthropic Claude models are supported)",
                'bedrock',
            );
        }

        yield from $this->chatAnthropic($messages, $tools, $systemPrompt, $options);
    }

    public static function isAnthropicModel(string $modelId): bool
    {
        $m = strtolower($modelId);

        return str_contains($m, 'anthropic.') || str_contains($m, 'claude');
    }

    protected function chatAnthropic(
        array $messages,
        array $tools,
        ?string $systemPrompt,
        array $options,
    ): Generator {
        $body = $this->buildAnthropicRequestBody($messages, $tools, $systemPrompt, $options);

        $attempt = 0;
        while (true) {
            try {
                $response = $this->client->invokeModelWithResponseStream([
                    'modelId' => $options['model'] ?? $this->model,
                    'contentType' => 'application/json',
                    'accept' => 'application/json',
                    'body' => json_encode($body),
                ]);
                break;
            } catch (\Exception $e) {
                if ($attempt < $this->maxRetries) {
                    $attempt++;
                    usleep((int) (pow(2, $attempt) * 1_000_000));
                    continue;
                }
                throw new ProviderException($e->getMessage(), 'bedrock', previous: $e);
            }
        }

        yield from $this->parseAnthropicStream($response['body'], $options['streaming_handler'] ?? null);
    }

    protected function buildAnthropicRequestBody(
        array $messages,
        array $tools,
        ?string $systemPrompt,
        array $options,
    ): array {
        $model = (string) ($options['model'] ?? $this->model);

        $body = [
            'anthropic_version' => 'bedrock-2023-05-31',
            'messages' => $this->formatMessages($messages),
            'max_tokens' => $options['max_tokens'] ?? $this->maxTokens,
        ];

        if ($systemPrompt) {
            $body['system'] = $systemPrompt;
        }

        if (! empty($tools)) {
            $body['tools'] = $this->convertToolsToAnthropic($tools);
        }

        // No default temperature: sampling params are a 400 on the current
        // generation, and ClaudeModelRules only forwards them where accepted.
        $body = ClaudeModelRules::shapeRequest($body, $model, $options, ClaudeModelRules::PLATFORM_BEDROCK);

        $extra = $options['betas'] ?? [];
        $betas = array_values(array_unique(array_merge(
            ClaudeModelRules::betasForBody($body, $model),
            is_array($extra) ? array_map('strval', $extra) : [],
        )));
        if ($betas !== []) {
            // Bedrock takes beta flags in the body, not a header.
            $body['anthropic_beta'] = $betas;
        }

        return $body;
    }

    /**
     * One message on the Anthropic wire (Bedrock forwards it verbatim).
     * Kept as a protected hook for subclasses; whole conversations go
     * through formatMessages(), which also pairs toolset tool_results
     * with their calls.
     *
     * @return array<string, mixed>
     */
    protected function convertMessageToAnthropic(Message $message): array
    {
        return (new \SuperAgent\Conversation\Transcoder())
            ->encode([$message], \SuperAgent\Conversation\WireFamily::Anthropic)[0]
            ?? ['role' => $message instanceof AssistantMessage ? 'assistant' : 'user', 'content' => []];
    }

    protected function convertToolsToAnthropic(array $tools): array
    {
        return ClaudeModelRules::formatTools($tools);
    }

    protected function parseAnthropicStream($stream, ?StreamingHandler $handler = null): Generator
    {
        $accumulator = new ClaudeStreamAccumulator('bedrock', $handler);

        foreach ($stream as $event) {
            if (! isset($event['chunk']['bytes'])) {
                // Stream-level exceptions arrive as their own event members.
                foreach (['internalServerException', 'modelStreamErrorException', 'validationException', 'throttlingException', 'modelTimeoutException', 'serviceUnavailableException'] as $kind) {
                    if (isset($event[$kind])) {
                        throw new ProviderException(
                            (string) ($event[$kind]['message'] ?? $kind),
                            'bedrock',
                        );
                    }
                }
                continue;
            }

            $chunk = json_decode((string) $event['chunk']['bytes'], true);
            if (! is_array($chunk)) {
                continue;
            }

            $handler?->emitRawEvent($chunk['type'] ?? '', $chunk);
            $accumulator->consume($chunk);
        }

        $message = $accumulator->finish();
        $message->stopReason ??= StopReason::EndTurn;

        yield $message;
    }

    protected function mapAnthropicStopReason(string $reason): StopReason
    {
        return StopReason::tryFrom($reason) ?? StopReason::EndTurn;
    }

    public function setModel(string $model): void
    {
        $this->model = $model;
    }

    public function getModel(): string
    {
        return $this->model;
    }

    public function getName(): string
    {
        return 'bedrock';
    }

    /**
     * Claude models on Bedrock, from the model catalog.
     *
     * @return list<string>
     */
    public function getSupportedModels(): array
    {
        try {
            $ids = array_values(array_filter(array_map(
                static fn (array $m): string => (string) ($m['id'] ?? ''),
                ModelCatalog::modelsFor('bedrock'),
            ), static fn (string $id): bool => $id !== '' && self::isAnthropicModel($id)));
        } catch (\Throwable) {
            $ids = [];
        }

        return $ids !== [] ? $ids : self::FALLBACK_MODELS;
    }

    public function name(): string
    {
        return 'bedrock';
    }

    public function formatMessages(array $messages): array
    {
        return (new \SuperAgent\Conversation\Transcoder())
            ->encode($messages, \SuperAgent\Conversation\WireFamily::Anthropic);
    }

    public function formatTools(array $tools): array
    {
        return $this->convertToolsToAnthropic($tools);
    }
}
