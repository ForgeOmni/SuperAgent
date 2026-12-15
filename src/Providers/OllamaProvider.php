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
use SuperAgent\Tools\Tool;

/**
 * Ollama — local `/api/chat` (newline-delimited JSON streaming).
 *
 * Default model `gemma4` (`gemma4:e4b`); the catalog's `ollama` block lists
 * the current library models (qwen3.8, qwen4, gemma4, gpt-oss, …) and their
 * capabilities. Tool-capable catalog models use Ollama's native `tools`
 * field and stream back `message.tool_calls`; models the catalog does not
 * list fall back to a JSON-prompt tool emulation unless `native_tools` is
 * set. `think` (bool, or low|medium|high for gpt-oss) is passed through and
 * the reply's `message.thinking` becomes a thinking block.
 */
class OllamaProvider implements LLMProvider
{
    public const DEFAULT_MODEL = 'gemma4';

    protected Client $client;
    protected string $model;
    protected int $maxTokens;
    protected int $maxRetries;
    protected float $temperature;
    protected int $contextLength;
    protected bool $keepAlive;

    public function __construct(array $config)
    {
        // Trailing slash required so Guzzle treats the request path as relative (RFC 3986).
        // Without it, absolute paths like 'api/chat' would replace the entire path component
        // of base_uri, silently dropping any custom path prefix.
        $baseUrl = rtrim($config['base_url'] ?? 'http://localhost:11434', '/') . '/';
        $this->model = $config['model'] ?? ModelCatalog::requireDefault('ollama');
        $this->maxTokens = $config['max_tokens'] ?? 2048;
        $this->maxRetries = $config['max_retries'] ?? 3;
        $this->temperature = $config['temperature'] ?? 0.7;
        $this->contextLength = $config['context_length'] ?? 4096;
        $this->keepAlive = $config['keep_alive'] ?? true;

        $this->client = new Client([
            'base_uri' => $baseUrl,
            'headers' => [
                'Content-Type' => 'application/json',
            ],
            'timeout' => $config['timeout'] ?? 300,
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
        $model = (string) ($options['model'] ?? $this->model);

        // Check if model is available
        if (!$this->isModelAvailable($model)) {
            throw new ProviderException(
                "Model '{$model}' is not available. Please pull it first with: ollama pull {$model}",
                'ollama'
            );
        }

        // Models the catalog does not mark tool-capable get the JSON-prompt
        // emulation; `native_tools` forces the native path.
        if (!empty($tools) && !($options['native_tools'] ?? $this->supportsNativeTools($model))) {
            yield from $this->chatWithToolEmulation($messages, $tools, $systemPrompt, $options);
            return;
        }

        $body = $this->buildRequestBody($messages, $systemPrompt, $options);
        if (!empty($tools)) {
            $body['tools'] = $this->convertTools($tools);
        }

        $attempt = 0;
        while (true) {
            try {
                $response = $this->client->post('api/chat', [
                    'json' => $body,
                    'stream' => true,
                ]);
                break;
            } catch (ClientException $e) {
                if ($attempt < $this->maxRetries) {
                    $attempt++;
                    usleep((int) (pow(2, $attempt) * 1_000_000));
                    continue;
                }
                
                $responseBody = json_decode($e->getResponse()->getBody()->getContents(), true);
                throw new ProviderException(
                    $responseBody['error'] ?? $e->getMessage(),
                    'ollama',
                    $e->getResponse()->getStatusCode(),
                    $responseBody,
                    $e,
                );
            } catch (GuzzleException $e) {
                if ($attempt < $this->maxRetries) {
                    $attempt++;
                    usleep((int) (pow(2, $attempt) * 1_000_000));
                    continue;
                }
                throw new ProviderException($e->getMessage(), 'ollama', previous: $e);
            }
        }

        yield from $this->parseJsonStream($response->getBody(), $options['streaming_handler'] ?? null);
    }

    protected function buildRequestBody(
        array $messages,
        ?string $systemPrompt,
        array $options,
    ): array {
        // Convert messages to Ollama format
        $ollamaMessages = [];
        
        // Add system prompt if provided
        if ($systemPrompt) {
            $ollamaMessages[] = [
                'role' => 'system',
                'content' => $systemPrompt,
            ];
        }

        // Body assembly funnels through the Transcoder so the wire
        // shape stays in lockstep with formatMessages().
        foreach ($this->formatMessages($messages) as $wire) {
            $ollamaMessages[] = $wire;
        }

        $body = [
            'model' => $options['model'] ?? $this->model,
            'messages' => $ollamaMessages,
            'stream' => true,
            'options' => [
                'temperature' => $options['temperature'] ?? $this->temperature,
                'num_predict' => $options['max_tokens'] ?? $this->maxTokens,
                'num_ctx' => $options['context_length'] ?? $this->contextLength,
            ],
        ];

        if (isset($options['format'])) {
            $body['format'] = $options['format'];
        }

        // Thinking models: `think` is a bool, or low|medium|high on gpt-oss.
        if (isset($options['think'])) {
            $body['think'] = $options['think'];
        }

        if ($this->keepAlive) {
            $body['keep_alive'] = '5m';
        }

        return $body;
    }

    protected function convertMessage(Message $message): array
    {
        if ($message instanceof AssistantMessage) {
            $text = '';
            foreach ($message->content as $block) {
                if ($block->type === 'text') {
                    $text .= $block->text;
                }
            }

            return [
                'role' => 'assistant',
                'content' => $text,
            ];
        }

        // For user messages
        $content = is_array($message->content) 
            ? json_encode($message->content) 
            : $message->content;
        
        return [
            'role' => $message->role,
            'content' => $content,
        ];
    }

    protected function parseJsonStream($stream, ?StreamingHandler $handler = null): Generator
    {
        $messageContent = '';
        $thinking = '';
        $toolCalls = [];
        $totalPromptTokens = 0;
        $totalCompletionTokens = 0;
        $doneReason = null;
        $done = false;
        $buffer = '';

        while (!$stream->eof()) {
            $buffer .= $stream->read(8192);

            // Ollama sends newline-delimited JSON; keep a partial line for
            // the next read.
            while (($pos = strpos($buffer, "\n")) !== false) {
                $chunk = substr($buffer, 0, $pos);
                $buffer = substr($buffer, $pos + 1);
                if (trim($chunk) === '') continue;

                $json = json_decode($chunk, true);
                if (!$json) continue;

                if ($this->consumeChunk($json, $messageContent, $thinking, $toolCalls, $totalPromptTokens, $totalCompletionTokens, $doneReason, $handler)) {
                    $done = true;
                    break;
                }
            }

            if ($done) break;
        }

        if (!$done && trim($buffer) !== '') {
            $json = json_decode($buffer, true);
            if (is_array($json)) {
                $this->consumeChunk($json, $messageContent, $thinking, $toolCalls, $totalPromptTokens, $totalCompletionTokens, $doneReason, $handler);
            }
        }

        $content = [];
        if ($thinking !== '') {
            $content[] = ContentBlock::thinking($thinking);
        }
        if ($messageContent !== '' || $toolCalls === []) {
            $content[] = new ContentBlock('text', $messageContent);
        }
        foreach ($toolCalls as $call) {
            $content[] = $call;
        }

        $stopReason = match (true) {
            $toolCalls !== [] => StopReason::ToolUse,
            $doneReason === 'length' => StopReason::MaxTokens,
            default => StopReason::EndTurn,
        };

        yield self::assistantMessage($content, new Usage($totalPromptTokens, $totalCompletionTokens), $stopReason);
    }

    /**
     * Fold one NDJSON chunk into the running message. Returns true on the
     * final (`done`) chunk.
     *
     * @param array<string, mixed> $json
     * @param list<ContentBlock>   $toolCalls
     */
    private function consumeChunk(
        array $json,
        string &$messageContent,
        string &$thinking,
        array &$toolCalls,
        int &$promptTokens,
        int &$completionTokens,
        ?string &$doneReason,
        ?StreamingHandler $handler,
    ): bool {
        $message = $json['message'] ?? [];

        if (isset($message['thinking']) && $message['thinking'] !== '') {
            $thinking .= $message['thinking'];
        }

        if (isset($message['content']) && $message['content'] !== '') {
            $messageContent .= $message['content'];
            $handler?->onText($message['content']);
        }

        foreach ($message['tool_calls'] ?? [] as $call) {
            $fn = $call['function'] ?? [];
            $args = $fn['arguments'] ?? [];
            if (is_string($args)) {
                $args = json_decode($args, true) ?? [];
            }
            $id = (string) ($call['id'] ?? uniqid('tool_'));
            $name = (string) ($fn['name'] ?? '');
            $toolCalls[] = ContentBlock::toolUse($id, $name, is_array($args) ? $args : []);
            $handler?->onToolUse($id, $name, is_array($args) ? $args : []);
        }

        if (isset($json['prompt_eval_count'])) {
            $promptTokens = (int) $json['prompt_eval_count'];
        }
        if (isset($json['eval_count'])) {
            $completionTokens = (int) $json['eval_count'];
        }

        if (!empty($json['done'])) {
            $doneReason = isset($json['done_reason']) ? (string) $json['done_reason'] : null;
            return true;
        }
        return false;
    }

    /**
     * Emulate tool calling for models the catalog does not mark
     * tool-capable (custom / unlisted tags).
     */
    protected function chatWithToolEmulation(
        array $messages,
        array $tools,
        ?string $systemPrompt,
        array $options,
    ): Generator {
        // Build a prompt that includes tool definitions
        $toolPrompt = $this->buildToolPrompt($tools);
        $enhancedSystemPrompt = $systemPrompt 
            ? "{$systemPrompt}\n\n{$toolPrompt}"
            : $toolPrompt;

        // First, get the model's response with tool instructions
        $body = $this->buildRequestBody($messages, $enhancedSystemPrompt, $options);
        $body['format'] = 'json';

        $attempt = 0;
        while (true) {
            try {
                $response = $this->client->post('api/chat', [
                    'json' => $body,
                    'stream' => true,
                ]);
                break;
            } catch (GuzzleException $e) {
                if ($attempt < $this->maxRetries) {
                    $attempt++;
                    usleep((int) (pow(2, $attempt) * 1_000_000));
                    continue;
                }
                throw new ProviderException($e->getMessage(), 'ollama', previous: $e);
            }
        }

        // Parse response and look for tool calls
        yield from $this->parseToolResponse($response->getBody(), $tools, $options['streaming_handler'] ?? null);
    }

    protected function buildToolPrompt(array $tools): string
    {
        $prompt = "You have access to the following tools:\n\n";
        
        foreach ($tools as $tool) {
            if ($tool instanceof Tool) {
                $prompt .= "- {$tool->name()}: {$tool->description()}\n";
                $prompt .= "  Parameters: " . json_encode($tool->inputSchema()) . "\n\n";
            }
        }

        $prompt .= "When you need to use a tool, respond with JSON in this format:\n";
        $prompt .= '{"tool": "tool_name", "parameters": {...}}' . "\n\n";
        $prompt .= "If you don't need to use a tool, respond with JSON:\n";
        $prompt .= '{"response": "your text response"}' . "\n";

        return $prompt;
    }

    protected function parseToolResponse($stream, array $tools, ?StreamingHandler $handler = null): Generator
    {
        $fullResponse = '';
        
        while (!$stream->eof()) {
            $line = $stream->read(8192);
            if (empty($line)) continue;

            $chunks = explode("\n", $line);
            foreach ($chunks as $chunk) {
                if (empty(trim($chunk))) continue;
                
                $json = json_decode($chunk, true);
                if (!$json) continue;
                
                if (isset($json['message']['content'])) {
                    $fullResponse .= $json['message']['content'];
                }
                
                if (isset($json['done']) && $json['done']) {
                    break 2;
                }
            }
        }

        // Try to parse the response as JSON
        $parsed = json_decode($fullResponse, true);
        
        if ($parsed && isset($parsed['tool'])) {
            // Model wants to use a tool
            $content = [
                new ContentBlock(
                    'tool_use',
                    null,
                    uniqid('tool_'),
                    $parsed['tool'],
                    $parsed['parameters'] ?? []
                )
            ];
            
            yield self::assistantMessage($content, null, StopReason::ToolUse);
        } else {
            // Regular text response
            $text = $parsed['response'] ?? $fullResponse;
            $handler?->onText($text);
            
            yield self::assistantMessage([new ContentBlock('text', $text)], null, StopReason::EndTurn);
        }
    }

    /**
     * Check if a model is available locally.
     */
    protected function isModelAvailable(string $model): bool
    {
        try {
            $response = $this->client->get('/api/tags');
            $data = json_decode($response->getBody()->getContents(), true);
            
            foreach ($data['models'] ?? [] as $availableModel) {
                if ($availableModel['name'] === $model) {
                    return true;
                }
            }
            
            return false;
        } catch (\Exception $e) {
            // If we can't check, assume it's available
            return true;
        }
    }

    /**
     * Pull a model from the Ollama registry.
     */
    public function pullModel(string $model): void
    {
        try {
            $this->client->post('api/pull', [
                'json' => ['name' => $model],
            ]);
        } catch (\Exception $e) {
            throw new ProviderException(
                "Failed to pull model '{$model}': " . $e->getMessage(),
                'ollama',
                previous: $e
            );
        }
    }

    /**
     * List available local models.
     */
    public function listModels(): array
    {
        try {
            $response = $this->client->get('/api/tags');
            $data = json_decode($response->getBody()->getContents(), true);
            
            return array_map(fn($model) => [
                'name' => $model['name'],
                'size' => $model['size'] ?? null,
                'modified' => $model['modified_at'] ?? null,
            ], $data['models'] ?? []);
        } catch (\Exception $e) {
            return [];
        }
    }

    /**
     * Generate embeddings using Ollama.
     */
    public function embed(string $text, ?string $model = null): array
    {
        try {
            $response = $this->client->post('api/embeddings', [
                'json' => [
                    'model' => $model ?? $this->model,
                    'prompt' => $text,
                ],
            ]);
            
            $data = json_decode($response->getBody()->getContents(), true);
            return $data['embedding'] ?? [];
        } catch (\Exception $e) {
            throw new ProviderException(
                "Failed to generate embeddings: " . $e->getMessage(),
                'ollama',
                previous: $e
            );
        }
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
        return 'ollama';
    }

    /**
     * Library models the catalog lists for Ollama (pull tags like `:27b`
     * are accepted on top of these base names).
     *
     * @return list<string>
     */
    public function getSupportedModels(): array
    {
        return array_values(array_map(
            static fn (array $entry) => (string) $entry['id'],
            ModelCatalog::modelsFor('ollama'),
        ));
    }

    /**
     * Catalog capabilities for an Ollama tag (`qwen3.8:27b` → `qwen3.8`).
     * Looked up in the `ollama` block only — the base names collide with
     * hosted-model aliases (`qwen3.8`, `deepseek-r1`).
     *
     * @return array<string, mixed>
     */
    public static function catalogCapabilities(string $model): array
    {
        $base = strtolower(explode(':', $model, 2)[0]);
        foreach (ModelCatalog::modelsFor('ollama') as $entry) {
            if (strtolower((string) ($entry['id'] ?? '')) === $base) {
                return is_array($entry['capabilities'] ?? null) ? $entry['capabilities'] : [];
            }
        }
        return [];
    }

    protected function supportsNativeTools(string $model): bool
    {
        return (bool) (self::catalogCapabilities($model)['tools'] ?? false);
    }

    /**
     * Native `tools` entries (OpenAI function shape).
     *
     * @return list<array<string, mixed>>
     */
    protected function convertTools(array $tools): array
    {
        $out = [];
        foreach ($tools as $tool) {
            if ($tool instanceof \SuperAgent\Contracts\ToolInterface) {
                $out[] = [
                    'type' => 'function',
                    'function' => [
                        'name' => $tool->name(),
                        'description' => $tool->description(),
                        'parameters' => $tool->inputSchema(),
                    ],
                ];
            }
        }
        return $out;
    }

    public function name(): string
    {
        return 'ollama';
    }

    public function formatMessages(array $messages): array
    {
        return (new \SuperAgent\Conversation\Transcoder())
            ->encode($messages, \SuperAgent\Conversation\WireFamily::Ollama);
    }

    public function formatTools(array $tools): array
    {
        return $this->convertTools($tools);
    }

    /**
     * @param list<ContentBlock> $content
     */
    private static function assistantMessage(array $content, ?Usage $usage, StopReason $stopReason): AssistantMessage
    {
        $message = new AssistantMessage();
        $message->content = $content;
        $message->usage = $usage;
        $message->stopReason = $stopReason;
        return $message;
    }
}
