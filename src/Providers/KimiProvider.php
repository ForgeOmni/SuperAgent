<?php

declare(strict_types=1);

namespace SuperAgent\Providers;

use SuperAgent\Auth\DeviceIdentity;
use SuperAgent\Auth\KimiCodeCredentials;
use SuperAgent\Exceptions\ProviderException;
use SuperAgent\Format\JsonSchemaNormalizer;
use SuperAgent\Messages\Message;
use SuperAgent\Providers\Capabilities\SupportsPromptCacheKey;
use SuperAgent\Providers\Capabilities\SupportsReasoningEffort;
use SuperAgent\Providers\Capabilities\SupportsSwarm;
use SuperAgent\Providers\Capabilities\SupportsThinking;
use SuperAgent\Providers\Concerns\ResolvesModelCapabilities;

/**
 * Moonshot Kimi — Platform API.
 *
 * Native provider for the Kimi K3 family — `kimi-k3.1-pro` (2026-10-23,
 * the default), `kimi-k3.1-pro-highspeed`, `kimi-k3` — plus the Kimi Code
 * subscription alias `kimi-for-coding`. Speaks the OpenAI
 * `/chat/completions` wire shape; vendor-specific capabilities (Agent
 * Swarm, Files/extract, Batches, context caching) are separate Capability
 * implementations.
 *
 * K3.x request rules (catalog: `thinking_always_on`, `effort_levels`,
 * `preserved_thinking`, `no_sampling_params`):
 *   - Thinking is always on and there is no `thinking` parameter; the
 *     only dial is top-level `reasoning_effort` low | high | max (API
 *     default max).
 *   - The full assistant message, `reasoning_content` included, must be
 *     sent back on the next turn (preserved thinking).
 *   - temperature / top_p / n / presence_penalty / frequency_penalty are
 *     fixed — they are omitted from the request.
 *   - `tool_choice: "required"` and strict `json_schema` response formats
 *     pass straight through.
 *   - Image input must be base64 or an `ms://` file id (upload with
 *     KimiMediaUploadTool); public image URLs are rejected upstream.
 *
 * Regions:
 *   - `intl` (default) → api.moonshot.ai            — international, API key
 *   - `cn`             → api.moonshot.cn            — China mainland, API key
 *   - `code`           → api.kimi.com/coding/v1     — Kimi Code subscription,
 *                                                     OAuth bearer via
 *                                                     KimiCodeCredentials
 *
 * API keys on `intl`/`cn` are host-bound: an intl key cannot call the cn
 * endpoint and vice versa. SuperAgent's CredentialPool carries an optional
 * `region` tag so a single account can safely pool both key families.
 *
 * `code` region uses OAuth — see `src/Auth/KimiCodeCredentials.php`. When
 * the region is `code`, we consult the credential store for a valid
 * access token and fall back to `api_key` only as a secondary option.
 *
 * Device identification headers: Moonshot's backend inspects a family of
 * `X-Msh-*` headers (platform, device id, agent version, OS) for per-
 * install rate limiting. We send them on every Kimi request so the
 * backend can attribute our traffic consistently regardless of which
 * region we hit. See `DeviceIdentity::kimiHeaders()`.
 */
class KimiProvider extends ChatCompletionsProvider implements SupportsPromptCacheKey, SupportsSwarm, SupportsThinking, SupportsReasoningEffort
{
    use ResolvesModelCapabilities;

    /** Effort dial for K3.x ids the catalog does not list. */
    private const K3_EFFORT_LEVELS = ['low', 'high', 'max'];

    /**
     * Kimi's session-level prompt cache is opt-in via `prompt_cache_key`.
     * Passing a stable session id lets Moonshot transparently cache the
     * shared prefix of requests that share the key. Usage is returned
     * via `prompt_tokens_details.cached_tokens` (new OpenAI shape) and
     * legacy `cached_tokens` (old shape) — both parsed by Usage.
     */
    public function promptCacheKeyFragment(string $sessionId): array
    {
        if ($sessionId === '') {
            return [];
        }
        return ['prompt_cache_key' => $sessionId];
    }

    /**
     * K3.x thinks on every request and has no `thinking` parameter, so
     * there is nothing to add — the server default effort (max) applies;
     * use `reasoning_effort` to lower it.
     *
     * Models that still take the toggle (`kimi-for-coding`, whose backing
     * model is unpublished) get `thinking: {type: enabled}` plus an effort
     * bucketed from the budget: < 2000 → low, ≤ 8000 → medium, else high.
     */
    public function thinkingRequestFragment(int $budgetTokens): array
    {
        if ($this->thinkingAlwaysOn($this->model)) {
            return [];
        }

        $effort = match (true) {
            $budgetTokens < 2000   => 'low',
            $budgetTokens <= 8000  => 'medium',
            default                => 'high',
        };

        return [
            'reasoning_effort' => $effort,
            'thinking' => ['type' => 'enabled'],
        ];
    }

    /**
     * K3.x: snap onto low | high | max (medium → high, xhigh → max).
     * Thinking cannot be switched off there, so `off` degrades to `low`.
     * Toggle models: `off` sends `thinking: {type: disabled}`; other values
     * enable thinking with low | medium | high.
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
        if ($this->thinkingAlwaysOn($model)) {
            $requested = self::isEffortOff($effort) ? 'low' : $effort;
            $level = self::snapEffort($requested, $this->effortLevelsFor($model, self::K3_EFFORT_LEVELS));
            return $level === null ? [] : ['reasoning_effort' => $level];
        }

        if (self::isEffortOff($effort)) {
            return ['thinking' => ['type' => 'disabled']];
        }
        $level = self::snapEffort($effort, ['low', 'medium', 'high']);
        return $level === null ? [] : ['reasoning_effort' => $level, 'thinking' => ['type' => 'enabled']];
    }

    /**
     * Catalog `thinking_always_on`; ids the catalog does not know fall back
     * to the K3 family prefix.
     */
    public function thinkingAlwaysOn(string $model): bool
    {
        return $this->capabilityFlag($model, 'thinking_always_on', str_starts_with(strtolower($model), 'kimi-k3'));
    }

    /**
     * Submit a Kimi Agent Swarm job.
     *
     * NOTE: Moonshot has announced Agent Swarm (300 sub-agents / 4000 step
     * coordination) but the public REST schema is not yet published as of
     * the Phase-7 implementation date. The endpoint / body shape used here
     * is a best-effort structural placeholder — when Moonshot publishes the
     * official spec, the path + body keys below need validation and likely
     * minor adjustment. The callers (KimiSwarmTool, SwarmRouter) are
     * architecturally correct and will not need to change.
     *
     * Provisional endpoints (mark UNVERIFIED):
     *   POST  /v1/swarm/jobs                 — submit job
     *   GET   /v1/swarm/jobs/{id}            — poll status
     *   POST  /v1/swarm/jobs/{id}/cancel     — cancel
     *
     * @param array<string, mixed> $opts
     */
    public function submitSwarm(string $prompt, array $opts = []): JobHandle
    {
        $body = array_filter([
            'prompt' => $prompt,
            'model' => $opts['model'] ?? $this->model,
            'max_sub_agents' => $opts['max_sub_agents'] ?? null,
            'max_steps' => $opts['max_steps'] ?? null,
            'deliverable' => $opts['deliverable'] ?? null,
            'skills' => $opts['skills'] ?? null,
        ], static fn ($v) => $v !== null);

        $response = $this->client->post('v1/swarm/jobs', ['json' => $body]);
        $decoded = json_decode((string) $response->getBody(), true);
        if (! is_array($decoded) || ! isset($decoded['id'])) {
            throw new ProviderException(
                'Kimi swarm submit returned no job id',
                $this->providerName(),
            );
        }

        return JobHandle::new(
            provider: $this->providerName(),
            jobId: (string) $decoded['id'],
            kind: 'swarm',
        );
    }

    public function poll(JobHandle $handle): JobStatus
    {
        $response = $this->client->get('v1/swarm/jobs/' . rawurlencode($handle->jobId));
        $decoded = json_decode((string) $response->getBody(), true);
        $status = (string) ($decoded['status'] ?? 'unknown');

        return match (strtolower($status)) {
            'completed', 'done', 'success'       => JobStatus::Done,
            'failed', 'error'                    => JobStatus::Failed,
            'cancelled', 'canceled'              => JobStatus::Canceled,
            'pending', 'queued', 'validating'    => JobStatus::Pending,
            default                              => JobStatus::Running,
        };
    }

    public function fetch(JobHandle $handle): mixed
    {
        $response = $this->client->get('v1/swarm/jobs/' . rawurlencode($handle->jobId));
        $decoded = json_decode((string) $response->getBody(), true);
        if (! is_array($decoded)) {
            return null;
        }
        // Deliverable shape depends on the job kind — callers inspect it.
        return $decoded['result'] ?? $decoded['output'] ?? $decoded;
    }

    public function cancel(JobHandle $handle): bool
    {
        try {
            $this->client->post('v1/swarm/jobs/' . rawurlencode($handle->jobId) . '/cancel');
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    protected function providerName(): string
    {
        return 'kimi';
    }

    protected function defaultRegion(): string
    {
        return 'intl';
    }

    protected function regionToBaseUrl(string $region): string
    {
        return match ($region) {
            'intl' => 'https://api.moonshot.ai',
            'cn'   => 'https://api.moonshot.cn',
            'code' => 'https://api.kimi.com/coding',  // `/v1` added by chatCompletionsPath/modelsPath
            default => throw new ProviderException(
                "Unknown region '{$region}' for kimi (expected: intl, cn, code)",
                'kimi',
            ),
        };
    }

    protected function defaultModel(): string
    {
        return ModelCatalog::requireDefault('kimi');
    }

    /**
     * On `code` region, OAuth access token wins. Fall back to api_key
     * for any region so existing KIMI_API_KEY users keep working even
     * after this PR lands.
     */
    protected function resolveBearer(array $config): ?string
    {
        $region = (string) ($config['region'] ?? $this->defaultRegion());
        if ($region === 'code') {
            $oauth = new KimiCodeCredentials();
            $token = $oauth->currentAccessToken();
            if ($token !== null && $token !== '') {
                return $token;
            }
            // Permit explicit override via $config['access_token'] for
            // callers that manage OAuth themselves; otherwise fall through
            // to api_key and let the base class report "missing bearer".
            if (!empty($config['access_token'])) {
                return (string) $config['access_token'];
            }
        }
        return parent::resolveBearer($config);
    }

    protected function missingBearerMessage(array $config): string
    {
        $region = (string) ($config['region'] ?? $this->defaultRegion());
        if ($region === 'code') {
            return 'Kimi Code requires OAuth login (region=code). No credentials found at '
                . '~/.superagent/credentials/kimi-code.json — run `superagent login kimi-code` '
                . 'or pass an api_key/access_token explicitly.';
        }
        return 'KIMI_API_KEY is required';
    }

    /**
     * Serialize tools for the Moonshot wire. Two shapes are emitted:
     *
     *   - Normal tools →  {"type": "function", "function": {name, description, parameters}}
     *   - Server-hosted builtins (name starts with `$`) →
     *                     {"type": "builtin_function", "function": {"name": "$xxx"}}
     *
     * The `$`-prefix convention mirrors Moonshot's own kimi-cli (see
     * `packages/kosong/src/kosong/chat_provider/kimi.py`). Subclasses
     * of `KimiServerBuiltinTool` already hard-code a `$` name; this
     * override accepts ANY `Tool` whose name starts with `$` so users
     * can opt in without extending our base class.
     */
    protected function convertTools(array $tools): array
    {
        $out = [];
        foreach ($tools as $tool) {
            if (! $tool instanceof \SuperAgent\Contracts\ToolInterface) {
                continue;
            }
            $name = $tool->name();
            if ($name !== '' && $name[0] === '$') {
                $out[] = [
                    'type' => 'builtin_function',
                    'function' => ['name' => $name],
                ];
                continue;
            }
            $out[] = [
                'type' => 'function',
                'function' => [
                    'name' => $name,
                    'description' => $tool->description(),
                    // Moonshot's tool validator rejects `$ref`/`$defs` and
                    // any nested property schema missing a `type` (a very
                    // common MCP shape — enum-only properties). Inline refs
                    // and fill types so MCP/Skill/Agent tools survive the
                    // validator. See JsonSchemaNormalizer.
                    'parameters' => JsonSchemaNormalizer::normalizeForKimi($tool->inputSchema()),
                ],
            ];
        }
        return $out;
    }

    /**
     * Kimi reasoning models share the completion budget with the hidden
     * `reasoning_content` channel; a small `max_tokens` can yield a 200 with
     * empty `content`. Moonshot's own client always sends the newer field,
     * so we do too (it wins over `max_tokens` server-side regardless).
     */
    protected function completionTokenParam(): string
    {
        return 'max_completion_tokens';
    }

    /**
     * Round-trip the model's reasoning back to Moonshot as
     * `reasoning_content`. K3.x requires the full assistant message on the
     * next turn (preserved thinking); for the other models it keeps the
     * chain of thought coherent across think → tool-call → think.
     *
     * @param Message[] $messages
     * @return list<array<string, mixed>>
     */
    public function formatMessages(array $messages): array
    {
        return $this->encodeWithReasoningReplay($messages);
    }

    /**
     * Direct knobs:
     *
     *   $options['reasoning_effort'] — see reasoningEffortFragment()
     *   $options['thinking'] = false — disable thinking (toggle models only;
     *                                  ignored on K3.x, where it is always on)
     *
     * K3.x also drops the fixed sampling knobs (temperature, top_p, n,
     * presence/frequency penalty) the base body adds. Runs before the
     * feature dispatcher, which on K3.x adds no thinking field either.
     *
     * @param array<string, mixed> $body
     * @param array<string, mixed> $options
     */
    protected function customizeRequestBody(array &$body, array $options): void
    {
        $model = (string) ($body['model'] ?? $this->model);
        $alwaysOn = $this->thinkingAlwaysOn($model);

        if ($this->capabilityFlag($model, 'no_sampling_params', $alwaysOn)) {
            self::stripSamplingParams($body);
        }

        if (isset($options['reasoning_effort']) && is_string($options['reasoning_effort'])) {
            foreach ($this->effortFragmentFor($model, $options['reasoning_effort']) as $k => $v) {
                $body[$k] = $v;
            }
            return;
        }

        if (! $alwaysOn && array_key_exists('thinking', $options) && $options['thinking'] === false) {
            $body['thinking'] = ['type' => 'disabled'];
            unset($body['reasoning_effort']);
        }
    }

    /**
     * All Kimi regions get the Moonshot device identification headers.
     * See `DeviceIdentity::kimiHeaders()` for the exact fields.
     *
     * @param array<string, mixed> $config
     * @return array<string, string>
     */
    protected function extraHeaders(array $config): array
    {
        return DeviceIdentity::kimiHeaders();
    }
}
