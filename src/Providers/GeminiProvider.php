<?php

namespace SuperAgent\Providers;

use Generator;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\GuzzleException;
use SuperAgent\Contracts\LLMProvider;
use SuperAgent\Enums\StopReason;
use SuperAgent\Exceptions\ProviderException;
use SuperAgent\Messages\AssistantMessage;
use SuperAgent\Messages\ContentBlock;
use SuperAgent\Messages\Message;
use SuperAgent\Messages\Usage;
use SuperAgent\StreamingHandler;
use SuperAgent\Thinking\ThinkingConfig;
use SuperAgent\Tools\Tool;

/**
 * Google Gemini (Generative Language API) provider.
 *
 * Endpoint: https://generativelanguage.googleapis.com/v1beta/models/{model}:streamGenerateContent?alt=sse
 * Auth:     x-goog-api-key header (AI Studio key) OR Authorization: Bearer (Vertex OAuth)
 *
 * Wire format differs from OpenAI/Anthropic on three axes that the conversion must honour:
 *   1. messages → contents[] with role "user"/"model" (not "assistant") and parts[]
 *   2. system prompt → top-level systemInstruction, NOT a contents[] entry
 *   3. tool schemas → tools[0].functionDeclarations[] with OpenAPI-3.0 subset schema
 */
class GeminiProvider implements LLMProvider
{
    protected Client $client;

    protected string $apiKey;

    protected string $model;

    protected int $maxTokens;

    protected int $maxRetries;

    /** @var list<array<string, string>> */
    protected array $safetySettings;

    public function __construct(array $config)
    {
        $apiKey = $config['api_key'] ?? null;
        if (empty($apiKey)) {
            throw new ProviderException('API key is required', 'gemini');
        }
        $this->apiKey = $apiKey;

        $baseUrl = rtrim($config['base_url'] ?? 'https://generativelanguage.googleapis.com', '/') . '/';
        // Gemini 4 Hydrogen (GA 2026-11-12) is Google's default
        // general-purpose model and the recommended upgrade from 3.8 Flash.
        $this->model = $config['model'] ?? ModelCatalog::requireDefault('gemini');
        $this->maxTokens = $config['max_tokens'] ?? 8192;
        $this->maxRetries = $config['max_retries'] ?? 3;
        // Sent on every request when the host configured them; a per-call
        // `safety_settings` option still wins.
        $this->safetySettings = is_array($config['safety_settings'] ?? null)
            ? array_values($config['safety_settings'])
            : [];

        $this->client = new Client([
            'base_uri' => $baseUrl,
            'headers' => [
                'x-goog-api-key' => $this->apiKey,
                'content-type' => 'application/json',
            ],
            'timeout' => 300,
        ]);
    }

    public function chat(
        array $messages,
        array $tools = [],
        ?string $systemPrompt = null,
        array $options = [],
    ): Generator {
        $body = $this->buildRequestBody($messages, $tools, $systemPrompt, $options);
        $model = $options['model'] ?? $this->model;
        $path = 'v1beta/models/' . rawurlencode($model) . ':streamGenerateContent?alt=sse';

        $attempt = 0;
        while (true) {
            try {
                $response = $this->client->post($path, [
                    'json' => $body,
                    'stream' => true,
                ]);
                break;
            } catch (ClientException $e) {
                $status = $e->getResponse()->getStatusCode();
                $responseBody = json_decode($e->getResponse()->getBody()->getContents(), true);

                if (($status === 429 || $status >= 500) && $attempt < $this->maxRetries) {
                    $attempt++;
                    $delay = $this->getRetryDelay($attempt, $e->getResponse());
                    usleep((int) ($delay * 1_000_000));
                    continue;
                }

                throw new ProviderException(
                    message: $responseBody['error']['message'] ?? $e->getMessage(),
                    provider: 'gemini',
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
                throw new ProviderException($e->getMessage(), 'gemini', previous: $e);
            }
        }

        yield from $this->parseSSEStream($response->getBody(), $options['streaming_handler'] ?? null);
    }

    public function formatMessages(array $messages): array
    {
        return (new \SuperAgent\Conversation\Transcoder())
            ->encode($messages, \SuperAgent\Conversation\WireFamily::Gemini);
    }

    public function formatTools(array $tools): array
    {
        if (empty($tools)) {
            return [];
        }

        $declarations = [];
        foreach ($tools as $tool) {
            if (! $tool instanceof Tool) {
                continue;
            }
            $def = $tool->toDefinition();
            $declarations[] = [
                'name' => $def['name'],
                'description' => $def['description'],
                'parameters' => $this->sanitizeSchema($def['input_schema'] ?? []),
            ];
        }

        return [['functionDeclarations' => $declarations]];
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
        return 'gemini';
    }

    protected function buildRequestBody(
        array $messages,
        array $tools,
        ?string $systemPrompt,
        array $options,
    ): array {
        $model = (string) ($options['model'] ?? $this->model);

        $body = [
            'contents' => $this->formatMessages($messages),
            'generationConfig' => [
                'maxOutputTokens' => $this->clampMaxOutputTokens(
                    (int) ($options['max_tokens'] ?? $this->maxTokens),
                    $model,
                ),
            ],
        ];

        // Sampling params: Gemini 4 ignores in-range temperature / topP /
        // topK and 400s out-of-range ones, and 3.7+ Flash deprecated them.
        // Neither line gets them — thinking_level is the supported control.
        if ($this->modelAcceptsSamplingParams($model)) {
            if (isset($options['temperature'])) {
                $body['generationConfig']['temperature'] = $options['temperature'];
            }
            if (isset($options['top_p'])) {
                $body['generationConfig']['topP'] = $options['top_p'];
            }
            if (isset($options['top_k'])) {
                $body['generationConfig']['topK'] = $options['top_k'];
            }
        }
        if (isset($options['stop_sequences'])) {
            $body['generationConfig']['stopSequences'] = $options['stop_sequences'];
        }

        // Thinking — every current thinking tier speaks `thinkingLevel`
        // only (`thinkingBudget` is gone with the 2.5 line). We accept an
        // explicit `thinking_config` array (escape hatch), a
        // `thinking_level` string, the cross-provider `reasoning_effort`
        // dial, and a generic ThinkingConfig via the `thinking` option.
        $thinkingCfg = $this->buildThinkingConfig(
            $options['thinking_config'] ?? null,
            $options['thinking'] ?? null,
            $model,
            $options,
        );
        if ($thinkingCfg !== null) {
            $body['generationConfig']['thinkingConfig'] = $thinkingCfg;
        }

        // Structured output. Gemini puts it inside generationConfig and speaks
        // the OpenAPI 3.0 subset, so the schema goes through the same
        // sanitiser as a tool's parameters. Accepts a ResponseFormat, or the
        // raw pair for a caller that already has Gemini's own shape.
        $structured = $this->buildStructuredOutput($options);
        if ($structured !== []) {
            $body['generationConfig'] = array_merge($body['generationConfig'], $structured);
        }

        // Safety thresholds, as given. Gemini applies its own defaults when
        // none are sent, which is rarely what an application that cares about
        // this has decided.
        $safety = $options['safety_settings'] ?? $this->safetySettings;
        if (is_array($safety) && $safety !== []) {
            $body['safetySettings'] = array_values($safety);
        }

        if ($systemPrompt !== null && $systemPrompt !== '') {
            $body['systemInstruction'] = [
                'parts' => [['text' => $systemPrompt]],
            ];
        }

        if (! empty($tools)) {
            $body['tools'] = $this->formatTools($tools);
        }

        // Grounding: enable Google Search and/or URL Context tools alongside
        // user-declared function tools. Gemini accepts multiple tool entries
        // in the `tools` array — one per capability.
        if (! empty($options['grounding']) || ! empty($options['google_search'])) {
            $body['tools'] = array_merge($body['tools'] ?? [], [['googleSearch' => (object) []]]);
        }
        if (! empty($options['url_context'])) {
            $body['tools'] = array_merge($body['tools'] ?? [], [['urlContext' => (object) []]]);
        }

        return $body;
    }

    /**
     * `generationConfig` keys for structured output, from a ResponseFormat
     * (`response_format`) or from the raw `response_schema` /
     * `response_mime_type` options.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    protected function buildStructuredOutput(array $options): array
    {
        $format = $options['response_format'] ?? null;
        $config = $format instanceof ResponseFormat ? $format->toGeminiFormat() : [];

        if (isset($options['response_mime_type']) && is_string($options['response_mime_type'])) {
            $config['responseMimeType'] = $options['response_mime_type'];
        }
        if (isset($options['response_schema']) && is_array($options['response_schema'])) {
            $config['responseSchema'] = $options['response_schema'];
            $config['responseMimeType'] ??= 'application/json';
        }

        if (isset($config['responseSchema'])) {
            $config['responseSchema'] = $this->sanitizeSchema($config['responseSchema']);
        }

        return $config;
    }

    /**
     * Translate cross-provider ThinkingConfig (or raw options) into Gemini's
     * `generationConfig.thinkingConfig` shape. Returns null when no thinking
     * control was asked for or the model has no thinking channel.
     *
     * Accepts (in priority order):
     *   1. `thinking_config` raw array → returned as-is (camelCase preserved)
     *   2. `thinking_level` string or the cross-provider `reasoning_effort`
     *      dial, clamped to the model's levels ({@see clampThinkingLevel()})
     *   3. `thinking` instance of \SuperAgent\Thinking\ThinkingConfig:
     *        adaptive → the model's default level
     *        enabled  → budget mapped onto a level (no thinkingBudget —
     *                   no current thinking tier takes one)
     *        disabled → the cheapest level (thinking can't be switched off
     *                   on Gemini 4 / 3.8 Flash; `minimal` ≈ off where it exists)
     *
     * Thought summaries ride along: `includeThoughts: true` on Gemini 3.x,
     * `thinkingSummaries` (`auto` | `none`, option `thinking_summaries`)
     * on Gemini 4.
     *
     * @param array<string, mixed> $options
     */
    protected function buildThinkingConfig(mixed $raw, mixed $generic, string $model, array $options = []): ?array
    {
        if (is_array($raw) && ! empty($raw)) {
            return $raw;
        }

        if (! $this->modelSupportsThinking($model)) {
            return null;
        }

        $level = $this->resolveThinkingLevel($options);

        if ($level === null && $generic instanceof ThinkingConfig) {
            $level = match (true) {
                $generic->getMode() === 'disabled' => 'off',
                $generic->isAdaptive() => $this->defaultThinkingLevel($model),
                default => $this->budgetToLevel((int) $generic->getBudgetTokens()),
            };
        }

        if ($level === null) {
            return null;
        }

        $config = ['thinkingLevel' => strtoupper($this->clampThinkingLevel($level, $model))];

        if ($this->isGemini4($model)) {
            $summaries = $options['thinking_summaries'] ?? 'auto';
            $config['thinkingSummaries'] = is_string($summaries) ? strtolower($summaries) : 'auto';
        } else {
            $config['includeThoughts'] = true;
        }

        return $config;
    }

    /**
     * Map `thinking_level` / `reasoning_effort` options onto a lowercase
     * tier (minimal|low|medium|high|xhigh|max, or 'off'). Null when neither
     * option is set or the value is unrecognised.
     *
     * @param array<string, mixed> $options
     */
    protected function resolveThinkingLevel(array $options): ?string
    {
        $value = $options['thinking_level'] ?? $options['reasoning_effort'] ?? null;
        if (! is_string($value)) {
            return null;
        }

        return match (strtolower(trim($value))) {
            'off', 'disabled', 'none', 'false' => 'off',
            'minimal' => 'minimal',
            'low' => 'low',
            'medium', 'mid' => 'medium',
            'high' => 'high',
            'xhigh' => 'xhigh',
            'max', 'highest' => 'max',
            default => null,
        };
    }

    /**
     * A token budget, translated to the closest level: the budget knob is
     * gone, but callers that still think in tokens get a comparable effort.
     */
    protected function budgetToLevel(int $budget): string
    {
        return match (true) {
            $budget <= 1024 => 'low',
            $budget <= 8192 => 'medium',
            default => 'high',
        };
    }

    /**
     * False where sampling params are rejected or ignored: catalog
     * `no_sampling_params` (Gemini 4), else the family fallback — Gemini 4+
     * and the 3.7+ Flash tiers that deprecated `temperature` / `topP` / `topK`.
     */
    protected function modelAcceptsSamplingParams(string $model): bool
    {
        $caps = $this->catalogCapabilities($model);
        if (! empty($caps['no_sampling_params'])) {
            return false;
        }

        return ! $this->isGemini4($model)
            && ! preg_match('/^gemini-3\.(7|8|9|\d{2,})-flash/', strtolower($model));
    }

    /**
     * Narrow a requested tier to what the target model accepts.
     *
     * Gemini 4 and 3.8 Flash have no `minimal` (a hard validation error),
     * Carbon stops at `high`, and only some tiers have `xhigh`. Asks below
     * the dial land on its cheapest tier, asks above on its top tier — and
     * 'off' lands on the cheapest tier, since Gemini 4 cannot switch
     * thinking off (`minimal` ≈ off where it exists).
     */
    protected function clampThinkingLevel(string $level, string $model): string
    {
        $levels = $this->thinkingLevels($model);
        $order = ['minimal', 'low', 'medium', 'high', 'xhigh', 'max'];

        $level = strtolower($level);
        if ($level === 'off') {
            return $levels[0];
        }
        if (in_array($level, $levels, true)) {
            return $level;
        }

        $rank = array_search($level, $order, true);
        if ($rank === false) {
            return $levels[0];
        }

        $pick = null;
        foreach ($levels as $candidate) {
            $r = array_search($candidate, $order, true);
            if ($r !== false && $r <= $rank) {
                $pick = $candidate;
            }
        }

        return $pick ?? $levels[0];
    }

    /**
     * The model's thinking dial, cheapest first: catalog `thinking_levels`,
     * else a family fallback.
     *
     * @return non-empty-list<string>
     */
    protected function thinkingLevels(string $model): array
    {
        $caps = $this->catalogCapabilities($model);
        if (isset($caps['thinking_levels']) && is_array($caps['thinking_levels']) && $caps['thinking_levels'] !== []) {
            return array_values(array_map(fn ($l) => strtolower((string) $l), $caps['thinking_levels']));
        }

        $m = strtolower($model);

        return match (true) {
            str_starts_with($m, 'gemini-4-carbon') => ['low', 'medium', 'high'],
            $this->isGemini4($m) => ['low', 'medium', 'high', 'xhigh'],
            // 3.7+ Flash dropped `minimal`; Pro never had it.
            (bool) preg_match('/^gemini-3\.(7|8|9|\d{2,})-flash(?!-lite)/', $m),
            (bool) preg_match('/^gemini-3(\.\d+)?-pro/', $m) => ['low', 'medium', 'high'],
            default => ['minimal', 'low', 'medium', 'high'],
        };
    }

    protected function defaultThinkingLevel(string $model): string
    {
        $caps = $this->catalogCapabilities($model);
        if (isset($caps['default_thinking_level']) && is_string($caps['default_thinking_level'])) {
            return strtolower($caps['default_thinking_level']);
        }

        $m = strtolower($model);
        if (str_starts_with($m, 'gemini-4-carbon')) {
            return 'medium';
        }

        return $this->isGemini4($m) || str_contains($m, '-pro') ? 'high' : 'medium';
    }

    /**
     * Synchronous output cap. Gemini 4 shares 1,048,576 tokens between
     * input, thinking and output and caps a synchronous response at
     * 65,536; asking for more is a 400, so the request is clamped to the
     * catalog's `max_output` instead.
     */
    protected function clampMaxOutputTokens(int $requested, string $model): int
    {
        $caps = $this->catalogCapabilities($model);
        $cap = isset($caps['max_output']) && is_numeric($caps['max_output']) ? (int) $caps['max_output'] : null;
        if ($cap === null && $this->isGemini4($model)) {
            $cap = 65_536;
        }

        return $cap !== null && $cap > 0 ? min($requested, $cap) : $requested;
    }

    /**
     * True for models with a thinking channel that takes `thinkingLevel`:
     * the catalog's `thinking` capability when the model has its own
     * entry, else Gemini 4 and the Gemini 3.x Pro / Flash / Flash-Lite
     * tiers. The 2.5 line (budget-only) is not driven from here.
     */
    protected function modelSupportsThinking(string $model): bool
    {
        $caps = $this->catalogCapabilities($model);
        if (array_key_exists('thinking', $caps)) {
            return (bool) $caps['thinking'];
        }

        $m = strtolower($model);

        return $this->isGemini4($m) || (bool) preg_match('/^gemini-3(\.\d+)?-(pro|flash)/', $m);
    }

    protected function isGemini4(string $model): bool
    {
        return (bool) preg_match('/^gemini-([4-9]|\d{2,})(\.\d+)?-/', strtolower($model));
    }

    /**
     * The model's own catalog capabilities — never the provider-wide
     * fallback, which would claim thinking for every Gemini id.
     *
     * @return array<string, mixed>
     */
    protected function catalogCapabilities(string $model): array
    {
        $entry = ModelCatalog::model($model);
        if ($entry === null) {
            $resolved = ModelCatalog::resolveAlias($model);
            $entry = is_string($resolved) ? ModelCatalog::model($resolved) : null;
        }

        $caps = $entry['capabilities'] ?? null;

        return is_array($caps) ? $caps : [];
    }

    /**
     * Strip fields Gemini's OpenAPI-3.0 subset rejects and recurse into nested schemas.
     * Accepted keywords: type, format, description, nullable, items, properties,
     * required, enum, minimum, maximum, minItems, maxItems, minLength, maxLength.
     */
    protected function sanitizeSchema(mixed $schema): array
    {
        if (! is_array($schema)) {
            return ['type' => 'object', 'properties' => (object) []];
        }

        $allowed = [
            'type', 'format', 'description', 'nullable', 'enum',
            'items', 'properties', 'required',
            'minimum', 'maximum', 'minItems', 'maxItems',
            'minLength', 'maxLength',
        ];

        $out = [];
        foreach ($allowed as $key) {
            if (! array_key_exists($key, $schema)) {
                continue;
            }
            $value = $schema[$key];

            if ($key === 'properties') {
                if (is_object($value)) {
                    $value = (array) $value;
                }
                if (! is_array($value) || empty($value)) {
                    $out['properties'] = (object) [];
                    continue;
                }
                $props = [];
                foreach ($value as $propName => $propSchema) {
                    $props[$propName] = $this->sanitizeSchema($propSchema);
                }
                $out['properties'] = $props;
            } elseif ($key === 'items') {
                $out['items'] = $this->sanitizeSchema($value);
            } else {
                $out[$key] = $value;
            }
        }

        if (! isset($out['type'])) {
            $out['type'] = 'object';
        }
        if ($out['type'] === 'object' && ! isset($out['properties'])) {
            $out['properties'] = (object) [];
        }

        return $out;
    }

    protected function parseSSEStream($stream, ?StreamingHandler $handler = null): Generator
    {
        $message = new AssistantMessage();
        $accumulatedText = '';
        $accumulatedThought = '';
        $thoughtSignature = null;
        $textSignature = null;
        $finishReason = null;
        $toolCalls = [];
        $groundingSources = [];
        $inputTokens = 0;
        $outputTokens = 0;
        $thinkingTokens = 0;
        $stopReason = null;

        $buffer = '';

        while (! $stream->eof()) {
            $buffer .= $stream->read(8192);
            $lines = explode("\n", $buffer);
            $buffer = array_pop($lines);

            foreach ($lines as $line) {
                $line = rtrim($line, "\r");
                if ($line === '' || str_starts_with($line, ':')) {
                    continue;
                }
                if (! str_starts_with($line, 'data: ')) {
                    continue;
                }

                $data = substr($line, 6);
                if ($data === '[DONE]') {
                    break 2;
                }

                $event = json_decode($data, true);
                if ($event === null) {
                    continue;
                }

                $handler?->emitRawEvent('chunk', $event);

                if (isset($event['error'])) {
                    throw new ProviderException(
                        $event['error']['message'] ?? 'Stream error',
                        'gemini',
                    );
                }

                foreach ($event['candidates'] ?? [] as $candidate) {
                    foreach ($candidate['content']['parts'] ?? [] as $part) {
                        // Gemini 3.x thinking parts carry `thought: true` and use
                        // `text` for the thought body. They must be surfaced as
                        // thinking content blocks (not visible text) so the
                        // downstream renderer/transcoder treats them correctly.
                        // Their signature is kept too: Gemini 4 expects
                        // thought blocks resent exactly in stateless mode.
                        if (! empty($part['thought'])) {
                            $accumulatedThought .= (string) ($part['text'] ?? '');
                            if (isset($part['thoughtSignature']) && is_string($part['thoughtSignature'])) {
                                $thoughtSignature ??= $part['thoughtSignature'];
                            }
                            continue;
                        }
                        // A thought signature signs the part it arrived on and
                        // has to be handed back on the next request: Gemini 3
                        // refuses a replayed function call whose signature is
                        // missing, which is every tool round after the first.
                        $signature = isset($part['thoughtSignature']) && is_string($part['thoughtSignature'])
                            ? $part['thoughtSignature']
                            : null;
                        if (isset($part['text'])) {
                            $accumulatedText .= $part['text'];
                            $textSignature ??= $signature;
                            $handler?->emitText($part['text'], $accumulatedText);
                        } elseif (isset($part['functionCall'])) {
                            $call = $part['functionCall'];
                            $toolCalls[] = [
                                'name' => $call['name'] ?? '',
                                'args' => $call['args'] ?? [],
                                'signature' => $signature,
                            ];
                        }
                    }

                    // Capture grounding citations (Google Search / URL Context).
                    $grounding = $candidate['groundingMetadata'] ?? null;
                    if (is_array($grounding) && ! empty($grounding['groundingChunks'])) {
                        foreach ($grounding['groundingChunks'] as $chunk) {
                            $web = $chunk['web'] ?? null;
                            if (is_array($web) && ! empty($web['uri'])) {
                                $groundingSources[] = [
                                    'uri' => (string) $web['uri'],
                                    'title' => (string) ($web['title'] ?? ''),
                                ];
                            }
                        }
                    }

                    if (isset($candidate['finishReason'])) {
                        $finishReason = (string) $candidate['finishReason'];
                        $stopReason = $this->mapStopReason($finishReason);
                    }
                }

                if (isset($event['usageMetadata'])) {
                    $inputTokens = $event['usageMetadata']['promptTokenCount'] ?? $inputTokens;
                    $outputTokens = $event['usageMetadata']['candidatesTokenCount'] ?? $outputTokens;
                    $thinkingTokens = $event['usageMetadata']['thoughtsTokenCount'] ?? $thinkingTokens;
                }
            }
        }

        // Emit thinking block first so renderers can show "reasoning" before
        // the visible answer, matching the Anthropic ordering convention.
        if ($accumulatedThought !== '' || $thoughtSignature !== null) {
            $meta = ['gemini_thought' => true];
            if ($thoughtSignature !== null) {
                $meta['gemini_thought_signature'] = $thoughtSignature;
            }
            $message->content[] = ContentBlock::thinking($accumulatedThought)->withMeta($meta);
        }

        if ($accumulatedText !== '') {
            $message->content[] = ContentBlock::text(
                $accumulatedText,
                $textSignature !== null ? ['gemini_thought_signature' => $textSignature] : null,
            );
        }

        // Gemini does not issue tool-call IDs; synthesize one so downstream
        // correlation (tool_result → tool_use) still works.
        foreach ($toolCalls as $i => $call) {
            $id = 'gemini_' . bin2hex(random_bytes(6)) . '_' . $i;
            $block = ContentBlock::toolUse(
                $id,
                $call['name'],
                is_array($call['args']) ? $call['args'] : [],
                isset($call['signature']) && is_string($call['signature'])
                    ? ['gemini_thought_signature' => $call['signature']]
                    : null,
            );
            $message->content[] = $block;
            $handler?->emitToolUse($block);
        }

        // Gemini reports `finishReason: STOP` on a turn that asks for a
        // function call — it has nothing else to say, so by its own reckoning
        // the turn stopped normally. The agent loop reads stop reasons the
        // Anthropic way and only runs tools on `tool_use`, so taking STOP at
        // face value here means a Gemini function call is parsed, attached to
        // the message, and then never executed. A turn that asks for a tool
        // is a tool-use turn; the only stop reason that outranks that is one
        // saying the turn was cut short (MAX_TOKENS), where the call may be
        // truncated and must not run.
        if (! empty($toolCalls) && ($stopReason === null || $stopReason === StopReason::EndTurn)) {
            $stopReason = StopReason::ToolUse;
        } elseif ($stopReason === null) {
            $stopReason = StopReason::EndTurn;
        }
        $message->stopReason = $stopReason;
        // Surface thinking tokens via output usage (closest existing slot;
        // Usage doesn't yet carry a separate "thinking" counter). Grounding
        // sources are stashed on the assistant message metadata so callers
        // that opted into search/url_context can render citations.
        $message->usage = new Usage($inputTokens, $outputTokens + $thinkingTokens);
        if (! empty($groundingSources)) {
            $message->metadata['grounding_sources'] = $groundingSources;
        }
        // Not STOP / MAX_TOKENS is worth surfacing — notably
        // MALFORMED_FUNCTION_CALL, which Gemini 4 returns when it writes a
        // raw-text JSON tool call with no tools declared.
        if ($finishReason !== null && ! in_array($finishReason, ['STOP', 'MAX_TOKENS'], true)) {
            $message->metadata['gemini_finish_reason'] = $finishReason;
        }

        yield $message;
    }

    protected function mapStopReason(string $reason): StopReason
    {
        return match ($reason) {
            'STOP' => StopReason::EndTurn,
            'MAX_TOKENS' => StopReason::MaxTokens,
            'SAFETY', 'RECITATION', 'OTHER' => StopReason::EndTurn,
            default => StopReason::EndTurn,
        };
    }

    protected function getRetryDelay(int $attempt, $response): float
    {
        $retryAfter = $response->getHeaderLine('retry-after');
        if ($retryAfter !== '') {
            return (float) $retryAfter;
        }

        return min(pow(2, $attempt - 1), 30);
    }
}
