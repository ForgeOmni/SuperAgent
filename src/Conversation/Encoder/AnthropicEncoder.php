<?php

declare(strict_types=1);

namespace SuperAgent\Conversation\Encoder;

use SuperAgent\Conversation\ProviderArtifacts;
use SuperAgent\Messages\AssistantMessage;
use SuperAgent\Messages\Message;
use SuperAgent\Providers\ClaudeStreamAccumulator;

/**
 * Family A — Anthropic Messages.
 *
 * The internal `Message` / `ContentBlock` shape was built to be a 1:1
 * mirror of Anthropic's wire format (the same `text` / `tool_use` /
 * `tool_result` / `thinking` block types, the same `role:user`
 * carrying parallel tool_results, the same `system` separation handled
 * one layer up). Encoding is therefore a literal `toArray()` per
 * message — no mapping, no plurality changes, no id rewrites.
 *
 * Bedrock's `anthropic.*` model invocations are the same wire — AWS
 * forwards the body verbatim — so BedrockProvider routes through this
 * encoder too. Before this class existed, Bedrock had a hand-rolled
 * copy of the Anthropic encoder that drifted from the canonical one
 * (read `id`/`name`/`input` properties that don't exist on
 * ContentBlock, dropped `ToolResultMessage`, leaked the Role enum into
 * the wire). Centralizing here means there is exactly one place to fix
 * Anthropic-shaped encoding bugs.
 */
class AnthropicEncoder
{
    /**
     * Three Anthropic-only adjustments on top of the 1:1 mapping:
     *
     *  - signed thinking: a `thinking` block goes out only with its
     *    signature (the API rejects an unsigned one, and those come from
     *    other providers' reasoning or pre-1.3 transcripts); signed blocks
     *    and `redacted_thinking` go out verbatim — the Claude 5.5
     *    generation binds them to the conversation, so a multi-turn tool
     *    loop must replay them unchanged;
     *  - handoff round trip: signed thinking a HandoffPolicy stashed in
     *    `provider_artifacts.anthropic.thinking` is put back where it was
     *    when the message reaches the Anthropic wire again;
     *  - toolsets: a tool call from a toolset (computer use) carries
     *    `toolset_name`, and its tool_result has to echo it.
     *
     * @param Message[] $messages
     * @return list<array<string, mixed>>
     */
    public function encode(array $messages): array
    {
        $toolsets = [];
        $out = [];
        foreach ($messages as $message) {
            if ($message instanceof AssistantMessage) {
                $wire = $this->encodeAssistant($message, $toolsets);
                // A turn that held nothing but unreplayable thinking is left
                // out; the API joins the neighbouring user turns.
                if ($wire['content'] !== [] || $message->content === []) {
                    $out[] = $wire;
                }
                continue;
            }

            $wire = $message->toArray();
            if ($toolsets !== [] && is_array($wire['content'] ?? null)) {
                foreach ($wire['content'] as $i => $block) {
                    if (is_array($block)
                        && ($block['type'] ?? null) === 'tool_result'
                        && isset($toolsets[$block['tool_use_id'] ?? ''])) {
                        $wire['content'][$i]['toolset_name'] = $toolsets[$block['tool_use_id']];
                    }
                }
            }
            $out[] = $wire;
        }

        return $out;
    }

    /**
     * @param array<string, string> $toolsets tool_use id → toolset name (filled in)
     * @return array<string, mixed>
     */
    private function encodeAssistant(AssistantMessage $message, array &$toolsets): array
    {
        $message = ProviderArtifacts::restoreAnthropicThinking($message);

        $content = [];
        foreach ($message->content as $block) {
            if ($block->type === 'thinking' && ($block->signature === null || $block->signature === '')) {
                continue;
            }
            if ($block->type === 'redacted_thinking' && ($block->data === null || $block->data === '')) {
                continue;
            }

            $wire = $block->toArray();
            if ($block->type === 'tool_use') {
                $toolset = $block->meta(ClaudeStreamAccumulator::META_TOOLSET_NAME);
                if (is_string($toolset) && $toolset !== '') {
                    $wire['toolset_name'] = $toolset;
                    $toolsets[(string) $block->toolUseId] = $toolset;
                }
            }
            $content[] = $wire;
        }

        return ['role' => 'assistant', 'content' => $content];
    }
}
