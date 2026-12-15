<?php

declare(strict_types=1);

namespace SuperAgent\Providers;

use SuperAgent\Exceptions\ProviderException;
use SuperAgent\Messages\Message;
use SuperAgent\Providers\Capabilities\SupportsReasoningEffort;
use SuperAgent\Providers\Capabilities\SupportsThinking;
use SuperAgent\Providers\Concerns\ResolvesModelCapabilities;

/**
 * Z.AI / BigModel — GLM family (GLM-5.4 default, 5.3 / 5.3-Flash /
 * 5.3-FlashX, 5.2, 5.1, 5, 5-Turbo, 5V-Turbo, 4.x).
 *
 * Wire format is OpenAI-compatible at `/chat/completions`, but the base URL
 * includes the `/api/paas/v4/` path prefix so the completions path is
 * relative (`chat/completions`, not `v1/chat/completions`).
 *
 * Native reasoning controls (catalog: `thinking_always_on`,
 * `preserved_thinking`, `tool_stream`):
 *   - `thinking: {type: enabled|disabled}` — on thinking-always-on models
 *     (GLM-5.4, 5.3, 5.3-FlashX) only `enabled` is accepted, so a
 *     disable request is coerced back to `enabled`.
 *   - `reasoning_effort` — low | high | max on always-on models (`off`
 *     degrades to `low`); high | max on the rest (`off` disables thinking).
 *   - `clear_thinking` — GLM-5.4 keeps prior reasoning when it is `false`
 *     (preserved thinking); the guide recommends `false` plus effort `max`,
 *     which this provider sends by default for preserved-thinking models.
 *     Prior turns' reasoning is replayed as `reasoning_content`.
 *   - `tool_stream` — stream tool-call arguments as they are generated.
 * Streamed reasoning arrives as `delta.reasoning_content` and is captured
 * by the base class.
 *
 * Regions:
 *   - `intl` (default) → api.z.ai          — Z.AI international
 *   - `cn`             → open.bigmodel.cn  — BigModel China mainland
 */
class GlmProvider extends ChatCompletionsProvider implements SupportsThinking, SupportsReasoningEffort
{
    use ResolvesModelCapabilities;

    public function thinkingRequestFragment(int $budgetTokens): array
    {
        // GLM exposes no budget field; `$budgetTokens` is advisory.
        return ['thinking' => ['type' => 'enabled']];
    }

    /**
     * Unknown values return [] so a misconfigured caller never poisons the
     * request.
     *
     * @return array<string, mixed>
     */
    public function reasoningEffortFragment(string $effort): array
    {
        return $this->effortFragmentFor($this->model, $effort);
    }

    /**
     * @return array<string, mixed>
     */
    private function effortFragmentFor(string $model, string $effort): array
    {
        $alwaysOn = $this->thinkingAlwaysOn($model);
        if (self::isEffortOff($effort)) {
            if (! $alwaysOn) {
                return ['thinking' => ['type' => 'disabled']];
            }
            $effort = 'low';
        }
        if (trim($effort) === '') {
            $effort = 'high';
        }

        $fallback = $alwaysOn ? ['low', 'high', 'max'] : ['high', 'max'];
        $level = self::snapEffort($effort, $this->effortLevelsFor($model, $fallback));
        return $level === null ? [] : ['reasoning_effort' => $level, 'thinking' => ['type' => 'enabled']];
    }

    /**
     * Catalog `thinking_always_on`, falling back to the GLM-5.3 / 5.4 ids
     * (incl. the `glm-5.3[1m]` 1M-context route). `glm-5.3-flash` is
     * excluded from the fallback: it keeps an ordinary on/off dial.
     */
    public function thinkingAlwaysOn(string $model): bool
    {
        $id = strtolower($model);
        $fallback = str_starts_with($id, 'glm-5.4')
            || (str_starts_with($id, 'glm-5.3') && ! str_starts_with($id, 'glm-5.3-flash'));
        return $this->capabilityFlag($model, 'thinking_always_on', $fallback);
    }

    public function preservesThinking(string $model): bool
    {
        return $this->capabilityFlag($model, 'preserved_thinking', str_starts_with(strtolower($model), 'glm-5.4'));
    }

    protected function providerName(): string
    {
        return 'glm';
    }

    protected function defaultRegion(): string
    {
        return 'intl';
    }

    protected function regionToBaseUrl(string $region): string
    {
        return match ($region) {
            'intl' => 'https://api.z.ai/api/paas/v4',
            'cn' => 'https://open.bigmodel.cn/api/paas/v4',
            default => throw new ProviderException(
                "Unknown region '{$region}' for glm (expected: intl, cn)",
                'glm',
            ),
        };
    }

    protected function defaultModel(): string
    {
        return ModelCatalog::requireDefault('glm');
    }

    /**
     * Replay prior reasoning as `reasoning_content` on preserved-thinking
     * models (GLM-5.4 with `clear_thinking: false`).
     *
     * @param Message[] $messages
     * @return list<array<string, mixed>>
     */
    public function formatMessages(array $messages): array
    {
        if ($this->preservesThinking($this->model)) {
            return $this->encodeWithReasoningReplay($messages);
        }
        return parent::formatMessages($messages);
    }

    /**
     * Base URL already contains `/api/paas/v4/`, so completions live at
     * `chat/completions` relative to it.
     */
    protected function chatCompletionsPath(): string
    {
        return 'chat/completions';
    }

    /**
     * Direct knobs for callers who don't go through the features API:
     *
     *   $options['thinking']         — true | 'enabled' | 'disabled'
     *                                  | ['type' => 'enabled', ...]
     *   $options['reasoning_effort'] — 'off' | 'low'…'high' | 'max'
     *   $options['clear_thinking']   — bool (preserved-thinking models
     *                                  default to false)
     *   $options['tool_stream']      — bool, stream tool-call arguments
     *
     * `reasoning_effort` wins over a bare `thinking` toggle when both are set.
     * Preserved-thinking models (GLM-5.4) default to `clear_thinking: false`
     * and effort `max`, as Z.ai's guide recommends.
     *
     * @param array<string, mixed> $body
     * @param array<string, mixed> $options
     */
    protected function customizeRequestBody(array &$body, array $options): void
    {
        $model = (string) ($body['model'] ?? $this->model);
        $alwaysOn = $this->thinkingAlwaysOn($model);
        $preserved = $this->preservesThinking($model);

        if (isset($options['thinking']) && $options['thinking'] !== false) {
            $body['thinking'] = match (true) {
                is_array($options['thinking']) => $options['thinking'],
                is_string($options['thinking']) => ['type' => $options['thinking']],
                default => ['type' => 'enabled'],
            };
        }

        if (isset($options['reasoning_effort']) && is_string($options['reasoning_effort'])) {
            foreach ($this->effortFragmentFor($model, $options['reasoning_effort']) as $k => $v) {
                $body[$k] = $v;
            }
        } elseif ($preserved) {
            // Recommended default; thinking is already on, so only the dial.
            $body['reasoning_effort'] = $this->effortFragmentFor($model, 'max')['reasoning_effort'] ?? 'max';
        }

        // Thinking cannot be switched off on these models — `enabled` is the
        // only accepted type.
        if ($alwaysOn && isset($body['thinking']['type']) && $body['thinking']['type'] !== 'enabled') {
            $body['thinking']['type'] = 'enabled';
        }

        if (array_key_exists('clear_thinking', $options)) {
            $body['clear_thinking'] = (bool) $options['clear_thinking'];
        } elseif ($preserved) {
            $body['clear_thinking'] = false;
        }

        if (isset($options['tool_stream'])) {
            $body['tool_stream'] = (bool) $options['tool_stream'];
        }
    }
}
