<?php

declare(strict_types=1);

namespace SuperAgent\Providers;

use SuperAgent\Enums\StopReason;
use SuperAgent\Exceptions\ProviderException;
use SuperAgent\Messages\AssistantMessage;
use SuperAgent\Messages\ContentBlock;
use SuperAgent\Messages\Usage;
use SuperAgent\StreamingHandler;

/**
 * Folds Anthropic Messages stream events into one AssistantMessage. The
 * Claude API (SSE) and Bedrock InvokeModelWithResponseStream (JSON chunks)
 * emit the same events, so both providers feed this.
 *
 * Kept verbatim for the next request:
 *  - `thinking` blocks with their signature, including the empty-text ones
 *    `display: omitted` produces (the default on current models). Thinking
 *    blocks are bound to the conversation on the Claude 5.5 generation, so
 *    dropping one breaks the next tool-use turn;
 *  - `redacted_thinking` blocks;
 *  - `toolset_name` on tool calls from a toolset (computer use), in the
 *    block's meta under `anthropic_toolset_name`.
 *
 * A `refusal` stop reason's `stop_details` lands on
 * `$message->metadata['stop_details']`.
 *
 * @since 1.3.0
 */
final class ClaudeStreamAccumulator
{
    public const META_TOOLSET_NAME = 'anthropic_toolset_name';

    private AssistantMessage $message;

    private ?string $blockType = null;

    private string $text = '';

    private ?string $signature = null;

    private ?string $redactedData = null;

    private string $toolJson = '';

    private ?string $toolId = null;

    private ?string $toolName = null;

    private ?string $toolsetName = null;

    private int $inputTokens = 0;

    private int $outputTokens = 0;

    private ?int $cacheCreation = null;

    private ?int $cacheRead = null;

    public function __construct(
        private readonly string $provider = 'anthropic',
        private readonly ?StreamingHandler $handler = null,
    ) {
        $this->message = new AssistantMessage();
    }

    /** @param array<string, mixed> $event */
    public function consume(array $event): void
    {
        switch ($event['type'] ?? '') {
            case 'message_start':
                $usage = $event['message']['usage'] ?? [];
                $this->inputTokens = (int) ($usage['input_tokens'] ?? 0);
                $this->outputTokens = max($this->outputTokens, (int) ($usage['output_tokens'] ?? 0));
                if (isset($usage['cache_creation_input_tokens'])) {
                    $this->cacheCreation = (int) $usage['cache_creation_input_tokens'];
                }
                if (isset($usage['cache_read_input_tokens'])) {
                    $this->cacheRead = (int) $usage['cache_read_input_tokens'];
                }
                break;

            case 'content_block_start':
                $this->startBlock(is_array($event['content_block'] ?? null) ? $event['content_block'] : []);
                break;

            case 'content_block_delta':
                $this->delta(is_array($event['delta'] ?? null) ? $event['delta'] : []);
                break;

            case 'content_block_stop':
                $this->stopBlock();
                break;

            case 'message_delta':
                $delta = $event['delta'] ?? [];
                if (isset($delta['stop_reason']) && is_string($delta['stop_reason'])) {
                    $this->message->stopReason = StopReason::tryFrom($delta['stop_reason']);
                }
                if (isset($delta['stop_details']) && is_array($delta['stop_details'])) {
                    $this->message->metadata['stop_details'] = $delta['stop_details'];
                }
                // message_delta usage is cumulative.
                if (isset($event['usage']['output_tokens'])) {
                    $this->outputTokens = max($this->outputTokens, (int) $event['usage']['output_tokens']);
                }
                if (isset($event['usage']['input_tokens'])) {
                    $this->inputTokens = max($this->inputTokens, (int) $event['usage']['input_tokens']);
                }
                break;

            case 'error':
                throw new ProviderException(
                    (string) ($event['error']['message'] ?? 'Stream error'),
                    $this->provider,
                );
        }
    }

    public function finish(): AssistantMessage
    {
        $this->message->usage = new Usage(
            $this->inputTokens,
            $this->outputTokens,
            $this->cacheCreation,
            $this->cacheRead,
        );

        return $this->message;
    }

    /** @param array<string, mixed> $block */
    private function startBlock(array $block): void
    {
        $this->blockType = (string) ($block['type'] ?? 'text');
        $this->text = '';
        $this->signature = null;
        $this->redactedData = null;

        switch ($this->blockType) {
            case 'tool_use':
                $this->toolId = isset($block['id']) ? (string) $block['id'] : null;
                $this->toolName = isset($block['name']) ? (string) $block['name'] : null;
                $this->toolsetName = isset($block['toolset_name']) ? (string) $block['toolset_name'] : null;
                $this->toolJson = '';
                break;
            case 'thinking':
                $this->text = (string) ($block['thinking'] ?? '');
                $this->signature = isset($block['signature']) && $block['signature'] !== ''
                    ? (string) $block['signature']
                    : null;
                break;
            case 'redacted_thinking':
                $this->redactedData = (string) ($block['data'] ?? '');
                break;
            default:
                $this->text = (string) ($block['text'] ?? '');
        }
    }

    /** @param array<string, mixed> $delta */
    private function delta(array $delta): void
    {
        switch ($delta['type'] ?? '') {
            case 'text_delta':
                $chunk = (string) ($delta['text'] ?? '');
                $this->text .= $chunk;
                $this->handler?->emitText($chunk, $this->text);
                break;
            case 'input_json_delta':
                $this->toolJson .= (string) ($delta['partial_json'] ?? '');
                break;
            case 'thinking_delta':
                $chunk = (string) ($delta['thinking'] ?? '');
                $this->text .= $chunk;
                $this->handler?->emitThinking($chunk, $this->text);
                break;
            case 'signature_delta':
                $this->signature = ($this->signature ?? '') . (string) ($delta['signature'] ?? '');
                break;
        }
    }

    private function stopBlock(): void
    {
        switch ($this->blockType) {
            case 'tool_use':
                if ($this->toolId !== null) {
                    $input = $this->toolJson === '' ? [] : json_decode($this->toolJson, true);
                    $block = ContentBlock::toolUse(
                        $this->toolId,
                        $this->toolName ?? '',
                        is_array($input) ? $input : [],
                        $this->toolsetName !== null ? [self::META_TOOLSET_NAME => $this->toolsetName] : null,
                    );
                    $this->message->content[] = $block;
                    $this->handler?->emitToolUse($block);
                }
                $this->toolId = null;
                $this->toolName = null;
                $this->toolsetName = null;
                $this->toolJson = '';
                break;

            case 'thinking':
                // Empty text is normal (display: omitted); the signature is what must survive.
                if ($this->text !== '' || $this->signature !== null) {
                    $this->message->content[] = ContentBlock::thinking($this->text, $this->signature);
                }
                break;

            case 'redacted_thinking':
                if ($this->redactedData !== null && $this->redactedData !== '') {
                    $this->message->content[] = ContentBlock::redactedThinking($this->redactedData);
                }
                break;

            case 'text':
                if ($this->text !== '') {
                    $this->message->content[] = ContentBlock::text($this->text);
                }
                break;
        }

        $this->blockType = null;
        $this->text = '';
        $this->signature = null;
        $this->redactedData = null;
    }
}
