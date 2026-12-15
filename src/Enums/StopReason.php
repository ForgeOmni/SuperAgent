<?php

namespace SuperAgent\Enums;

enum StopReason: string
{
    case EndTurn = 'end_turn';
    case ToolUse = 'tool_use';
    case MaxTokens = 'max_tokens';
    case StopSequence = 'stop_sequence';
    /**
     * Anthropic safety classifiers declined the request (HTTP 200). The
     * response's `stop_details` (category, explanation) is kept on
     * `AssistantMessage::$metadata['stop_details']`.
     */
    case Refusal = 'refusal';
}
