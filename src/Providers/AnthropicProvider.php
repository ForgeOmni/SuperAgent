<?php

namespace SuperAgent\Providers;

use Generator;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\GuzzleException;
use SuperAgent\Contracts\LLMProvider;
use SuperAgent\Exceptions\ProviderException;
use SuperAgent\StreamingHandler;
use SuperAgent\Prompt\SystemPromptBuilder;
use SuperAgent\Providers\Capabilities\SupportsReasoningEffort;
use SuperAgent\Providers\Capabilities\SupportsThinking;

/**
 * Anthropic Messages API client.
 *
 * Talks to `https://api.anthropic.com` by default, but `$config['base_url']`
 * lets the same provider front any Anthropic-wire-compatible endpoint:
 *
 *   - DeepSeek V4 — `https://api.deepseek.com/anthropic` (DEEPSEEK_API_KEY).
 *     V4 is wire-compatible end-to-end, so configuring
 *     `provider=anthropic, base_url=https://api.deepseek.com/anthropic,
 *      api_key=$DEEPSEEK_API_KEY, model=deepseek-v4-pro` works without a
 *     dedicated DeepSeekProvider on the Anthropic path. Use the OpenAI-compat
 *     `DeepSeekProvider` when you want the OpenAI wire shape instead.
 *   - Self-hosted Anthropic gateways / proxies.
 *   - Bedrock / Vertex Anthropic models go through their own providers
 *     (BedrockProvider) — this base_url override is for direct-HTTP gateways.
 *
 * Per-model request rules (forced tool_choice, sampling params, prefill,
 * thinking modes, effort, fast mode, computer-use version) live in
 * ClaudeModelRules. Request options beyond the basics:
 *
 *   - `thinking` (ThinkingConfig), `thinking_budget_tokens`,
 *     `thinking_display` (summarized | omitted | updates),
 *     `thinking_block_binding` (e.g. `drop_block`), `reasoning_effort`;
 *   - `speed` => 'fast' on models with fast mode (Opus 5.5, Fable 5.2;
 *     Opus 5 as a preview), dropped elsewhere;
 *   - `computer_use` => true | ['configs' => ..., 'display_width_px' => ...]
 *     adds the computer tool in the version the model accepts;
 *   - `betas` => extra `anthropic-beta` flags.
 *
 * Responses keep signed `thinking` / `redacted_thinking` blocks for replay;
 * a `refusal` stop carries `stop_details` in the message metadata.
 */
class AnthropicProvider implements LLMProvider, SupportsThinking, SupportsReasoningEffort
{
    public function thinkingRequestFragment(int $budgetTokens): array
    {
        // The adaptive generation (Opus / Sonnet 4.6+, Haiku 5.5+, Fable) takes
        // `{type: adaptive}` and 400s on `budget_tokens`; Haiku 4.5 takes a budget.
        if (ClaudeModelRules::supportsAdaptiveThinking($this->model)) {
            return ['thinking' => ['type' => 'adaptive']];
        }

        return ['thinking' => [
            'type' => 'enabled',
            'budget_tokens' => max(1, $budgetTokens),
        ]];
    }

    /**
     * Anthropic's GA effort dial → `output_config.effort` ∈
     * low | medium | high | xhigh | max, emitted only for models that have
     * it (ClaudeModelRules::supportsEffort) so a stray `reasoning_effort`
     * never 400s. "off"/unknown yield [] — there is no effort-off (thinking
     * is controlled separately, and is always on for Fable and Opus 5.5).
     *
     * @return array<string, mixed>
     */
    public function reasoningEffortFragment(string $effort): array
    {
        return ClaudeModelRules::effortFragment($this->model, $effort);
    }

    protected Client $client;

    protected string $model;

    protected string $apiVersion;

    protected int $maxTokens;

    protected int $maxRetries;

    protected bool $oauth = false;

    /** @var list<string> beta flags sent on every request (OAuth, `anthropic_beta` config) */
    protected array $configuredBetas = [];

    /**
     * Anthropic's OAuth endpoint rejects requests whose system prompt does not
     * begin with this exact string — it's how they gate Claude Code OAuth
     * tokens to official-CLI traffic only.
     */
    private const OAUTH_SYSTEM_PREFIX = "You are Claude Code, Anthropic's official CLI for Claude.";

    public function __construct(array $config)
    {
        $authMode = $config['auth_mode'] ?? (isset($config['access_token']) ? 'oauth' : 'api_key');
        $accessToken = $config['access_token'] ?? null;
        $apiKey = $config['api_key'] ?? null;

        if ($authMode === 'oauth') {
            if (empty($accessToken)) {
                throw new ProviderException('OAuth access_token is required', 'anthropic');
            }
        } else {
            if (empty($apiKey)) {
                throw new ProviderException('API key is required', 'anthropic');
            }
        }

        // Guzzle follows RFC 3986 when resolving request paths against base_uri.
        // Without a trailing slash, an absolute path like '/v1/messages' replaces
        // the entire path component: 'https://host/prefix' + '/v1/messages' =>
        // 'https://host/v1/messages' (the '/prefix' is lost).
        // With a trailing slash, 'v1/messages' is treated as relative and appended:
        // 'https://host/prefix/' + 'v1/messages' => 'https://host/prefix/v1/messages'.
        $baseUrl = rtrim($config['base_url'] ?? 'https://api.anthropic.com', '/') . '/';
        $this->apiVersion = $config['api_version'] ?? '2023-06-01';
        $this->model = $config['model'] ?? ModelCatalog::requireDefault('anthropic');
        $this->maxTokens = $config['max_tokens'] ?? 8192;
        $this->maxRetries = $config['max_retries'] ?? 3;

        // Claude Code OAuth tokens only authorize current models. Rewrite
        // retired ids (claude-3-*, claude-2*, claude-instant*) that the API
        // rejects with a confusing 429 "rate_limit_error".
        if ($authMode === 'oauth' && $this->isLegacyModel($this->model)) {
            $this->model = 'claude-opus-5-5';
        }

        $headers = [
            'anthropic-version' => $this->apiVersion,
            'content-type' => 'application/json',
        ];
        if ($authMode === 'oauth') {
            $this->oauth = true;
            $headers['authorization'] = 'Bearer ' . $accessToken;
            // Required when calling the Messages API with a Claude Code OAuth token.
            $headers['anthropic-beta'] = $config['anthropic_beta'] ?? 'oauth-2025-04-20';
        } else {
            $headers['x-api-key'] = $apiKey;
            if (! empty($config['anthropic_beta'])) {
                $headers['anthropic-beta'] = $config['anthropic_beta'];
            }
        }
        if (isset($headers['anthropic-beta'])) {
            $this->configuredBetas = self::splitBetas($headers['anthropic-beta']);
        }

        $this->client = new Client([
            'base_uri' => $baseUrl,
            'headers' => $headers,
            'timeout' => 300,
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
        $body = $this->buildRequestBody($messages, $tools, $systemPrompt, $options);

        $request = ['json' => $body, 'stream' => true];
        $betas = $this->betasFor($body, $options);
        if ($betas !== []) {
            $request['headers'] = ['anthropic-beta' => implode(',', $betas)];
        }

        $attempt = 0;
        while (true) {
            try {
                $response = $this->client->post('v1/messages', $request);
                break;
            } catch (ClientException $e) {
                $status = $e->getResponse()->getStatusCode();
                $responseBody = json_decode($e->getResponse()->getBody()->getContents(), true);

                // Retry on rate limit (429) or server errors (5xx)
                if (($status === 429 || $status >= 500) && $attempt < $this->maxRetries) {
                    $attempt++;
                    $delay = $this->getRetryDelay($attempt, $e->getResponse());
                    usleep((int) ($delay * 1_000_000));
                    continue;
                }

                throw new ProviderException(
                    message: $responseBody['error']['message'] ?? $e->getMessage(),
                    provider: 'anthropic',
                    statusCode: $status,
                    responseBody: $responseBody,
                    previous: $e,
                );
            } catch (GuzzleException $e) {
                if ($attempt < $this->maxRetries) {
                    $attempt++;
                    usleep((int) (pow(2, $attempt) * 1_000_000));
                    continue;
                }
                throw new ProviderException($e->getMessage(), 'anthropic', previous: $e);
            }
        }

        yield from $this->parseSSEStream($response->getBody(), $options['streaming_handler'] ?? null);
    }

    public function formatMessages(array $messages): array
    {
        return (new \SuperAgent\Conversation\Transcoder())
            ->encode($messages, \SuperAgent\Conversation\WireFamily::Anthropic);
    }

    public function formatTools(array $tools): array
    {
        // Anthropic API does not accept extra fields like 'category'.
        return ClaudeModelRules::formatTools($tools);
    }

    public function getModel(): string
    {
        return $this->model;
    }

    public function setModel(string $model): void
    {
        $this->model = $model;
    }

    public function name(): string
    {
        return 'anthropic';
    }

    /**
     * Format the system prompt for the Anthropic API.
     *
     * If the prompt contains the cache boundary marker, splits it into
     * static (cacheable) and dynamic blocks with appropriate cache_control.
     * This enables prompt caching: the static prefix stays cached across
     * turns while the dynamic suffix can change without busting the cache.
     *
     * @return string|array The formatted system prompt (string or block array)
     */
    protected function formatSystemPrompt(string $systemPrompt, bool $enableCaching): string|array
    {
        $boundary = SystemPromptBuilder::CACHE_BOUNDARY;

        if (! $enableCaching || ! str_contains($systemPrompt, $boundary)) {
            // No caching or no boundary marker — return as plain string
            return $systemPrompt;
        }

        // Split at boundary marker
        $parts = explode($boundary, $systemPrompt, 2);
        $staticContent = trim($parts[0]);
        $dynamicContent = trim($parts[1] ?? '');

        $blocks = [];

        if ($staticContent !== '') {
            $blocks[] = [
                'type' => 'text',
                'text' => $staticContent,
                'cache_control' => ['type' => 'ephemeral'],
            ];
        }

        if ($dynamicContent !== '') {
            $blocks[] = [
                'type' => 'text',
                'text' => $dynamicContent,
            ];
        }

        return ! empty($blocks) ? $blocks : $systemPrompt;
    }

    protected function isLegacyModel(string $model): bool
    {
        return str_starts_with($model, 'claude-3')
            || str_starts_with($model, 'claude-2')
            || str_starts_with($model, 'claude-instant');
    }

    /**
     * When using Claude Code OAuth tokens the API rejects requests whose first
     * system block doesn't begin with the required identity string. Prepend a
     * dedicated block so the caller's real system prompt is preserved after it.
     */
    protected function ensureOAuthSystemPrefix(string|array $system): string|array
    {
        if (is_string($system)) {
            if (str_starts_with($system, self::OAUTH_SYSTEM_PREFIX)) {
                return $system;
            }
            return [
                ['type' => 'text', 'text' => self::OAUTH_SYSTEM_PREFIX],
                ['type' => 'text', 'text' => $system],
            ];
        }

        $first = $system[0] ?? null;
        $firstText = is_array($first) ? ($first['text'] ?? '') : '';
        if (is_string($firstText) && str_starts_with($firstText, self::OAUTH_SYSTEM_PREFIX)) {
            return $system;
        }
        return array_merge(
            [['type' => 'text', 'text' => self::OAUTH_SYSTEM_PREFIX]],
            $system,
        );
    }

    protected function buildRequestBody(
        array $messages,
        array $tools,
        ?string $systemPrompt,
        array $options,
    ): array {
        $body = [
            'model' => $options['model'] ?? $this->model,
            'max_tokens' => $options['max_tokens'] ?? $this->maxTokens,
            'messages' => $this->formatMessages($messages),
            'stream' => true,
        ];

        if ($systemPrompt !== null) {
            $body['system'] = $this->formatSystemPrompt(
                $systemPrompt,
                $options['prompt_caching']
                    ?? \SuperAgent\Config\ExperimentalFeatures::enabled('prompt_cache_break_detection'),
            );
        } elseif ($this->oauth) {
            // OAuth requires a system prompt; supply the required prefix alone.
            $body['system'] = self::OAUTH_SYSTEM_PREFIX;
        }

        if ($this->oauth) {
            $body['system'] = $this->ensureOAuthSystemPrefix($body['system']);
        }

        if (! empty($tools)) {
            // `tool_choice` (only when the caller asked for one) is applied by
            // shapeRequest, which downgrades a forced choice to `auto` on the
            // models that reject it.
            $body['tools'] = $this->formatTools($tools);
        }

        return ClaudeModelRules::shapeRequest(
            $body,
            (string) $body['model'],
            $options,
            ClaudeModelRules::PLATFORM_ANTHROPIC,
            $this->apiVersion,
            // Subclasses (QwenAnthropicProvider) map their own effort dial.
            fn (string $effort): array => $this->reasoningEffortFragment($effort),
        );
    }

    /**
     * Beta flags for one request: the configured ones (OAuth), the ones the
     * shaped body needs (thinking display updates, block binding, Opus 5
     * fast-mode preview, legacy computer-use tools) and `$options['betas']`.
     *
     * @param  array<string, mixed> $body
     * @param  array<string, mixed> $options
     * @return list<string>
     */
    protected function betasFor(array $body, array $options): array
    {
        $extra = $options['betas'] ?? [];
        if (is_string($extra)) {
            $extra = self::splitBetas($extra);
        }
        $required = ClaudeModelRules::betasForBody($body, (string) ($body['model'] ?? $this->model));
        if ($required === [] && $extra === []) {
            // Nothing beyond the client default headers.
            return [];
        }

        return array_values(array_unique(array_merge(
            $this->configuredBetas,
            $required,
            is_array($extra) ? array_map('strval', $extra) : [],
        )));
    }

    /** @return list<string> */
    private static function splitBetas(string $header): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $header)), static fn ($b) => $b !== ''));
    }

    /**
     * Parse the SSE stream and yield AssistantMessage(s).
     */
    protected function parseSSEStream($stream, ?StreamingHandler $handler = null): Generator
    {
        $accumulator = new ClaudeStreamAccumulator($this->name(), $handler);
        $buffer = '';

        while (! $stream->eof()) {
            $buffer .= $stream->read(8192);
            $lines = explode("\n", $buffer);
            $buffer = array_pop($lines);

            foreach ($lines as $line) {
                $line = trim($line);

                if ($line === '' || str_starts_with($line, ':') || ! str_starts_with($line, 'data: ')) {
                    continue;
                }

                $data = substr($line, 6);
                if ($data === '[DONE]') {
                    break 2;
                }

                $event = json_decode($data, true);
                if (! is_array($event)) {
                    continue;
                }

                $handler?->emitRawEvent($event['type'] ?? '', $event);
                $accumulator->consume($event);
            }
        }

        yield $accumulator->finish();
    }

    protected function getRetryDelay(int $attempt, $response): float
    {
        // Check for Retry-After header
        $retryAfter = $response->getHeaderLine('retry-after');
        if ($retryAfter !== '') {
            return (float) $retryAfter;
        }

        // Exponential backoff: 1s, 2s, 4s, ...
        return min(pow(2, $attempt - 1), 30);
    }
}
