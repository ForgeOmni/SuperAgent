# SuperAgent

[![PHP 版本](https://img.shields.io/badge/php-%3E%3D8.1-blue)](https://www.php.net/)
[![Laravel 版本](https://img.shields.io/badge/laravel-%3E%3D10.0-orange)](https://laravel.com)
[![许可证](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![版本](https://img.shields.io/badge/version-1.2.7-purple)](https://github.com/forgeomni/superagent)

> **🌍 语言**: [English](README.md) | [中文](README_CN.md) | [Français](README_FR.md)
> **📖 文档**: [安装](INSTALL_CN.md) · [Installation EN](INSTALL.md) · [Installation FR](INSTALL_FR.md) · [高级用法](docs/ADVANCED_USAGE_CN.md) · [API 文档](docs/)

PHP 的 AI agent SDK —— 在进程内跑完整的 agentic loop（LLM 轮次 → 工具调用 → 工具结果 → 下一轮），内置 14 个 provider、实时流式、多 agent 编排、以及机器可读的 wire 协议。既可以作为独立 CLI 使用，也可以作为 Laravel 依赖。

```bash
superagent "修复 src/Auth/ 里的登录 bug"
```

```php
$agent = new SuperAgent\Agent([
    'provider' => 'openai-responses',
    'model'    => 'gpt-6.3-astra',
]);

$result = $agent->run('用一段话总结 docs/ADVANCED_USAGE.md');
echo $result->text();
```

---

## 目录

- [快速开始](#快速开始)
- [Provider 与认证](#provider-与认证)
- [OpenAI Responses API](#openai-responses-api)
- [跨 Provider 切换](#跨-provider-切换)
- [Fable 5.2](#fable-52)
- [Opus 5.5](#opus-55)
- [GPT-6.3 Astra / GPT-6 家族](#gpt-63-astra--gpt-6-家族)
- [Grok 4.7](#grok-47)
- [DeepSeek V4.1 / V4](#deepseek-v41--v4)
- [Meta Muse Spark](#meta-model-api--muse-spark)
- [MiniMax M4](#minimax-m4)
- [GLM-5.4 / 5.3-Flash](#glm-54--53-flash)
- [Goal mode（codex `/goal` 对齐）](#goal-modecodex-goal-对齐-v098)
- [Profile 与工具策略](#profile-与工具策略-v120)
- [延迟工具结果](#延迟工具结果-v120)
- [在一个进程里服务多个租户](#在一个进程里服务多个租户-v120)
- [信号与溯源](#信号与溯源-v120)
- [运行期护栏](#运行期护栏-v098)
- [伴生工具（jcode 风格）](#伴生工具jcode-风格)
- [Agent 循环](#agent-循环)
- [工具与多 Agent](#工具与多-agent)
- [Agent 定义](#agent-定义yaml--markdown)
- [Skills](#skills)
- [MCP 集成](#mcp-集成)
- [Wire Protocol](#wire-protocol)
- [重试、错误与可观测性](#重试错误与可观测性)
- [Guardrails 与 Checkpoint](#guardrails-与-checkpoint)
- [独立 CLI](#独立-cli)
- [Laravel 集成](#laravel-集成)
- [配置参考](#配置参考)

每个特性小节末尾会标注起始版本。完整发布日志见 [CHANGELOG.md](CHANGELOG.md)。

---

## 快速开始

安装：

```bash
# 作为独立 CLI：
composer global require forgeomni/superagent

# 或作为 Laravel 依赖：
composer require forgeomni/superagent
```

完整矩阵（系统要求、认证配置、IDE 桥接、CI 集成）见 [INSTALL_CN.md](INSTALL_CN.md)。

最小 agent 运行：

```php
$agent = new SuperAgent\Agent(['provider' => 'anthropic']);
$result = $agent->run('今天几号？');
echo $result->text();
```

带工具的最小 agent 运行：

```php
$agent = (new SuperAgent\Agent(['provider' => 'openai']))
    ->loadTools(['read', 'write', 'bash']);

$result = $agent->run('检查 composer.json，告诉我这个项目目标 PHP 版本');
echo $result->text();
```

CLI 单次调用：

```bash
export ANTHROPIC_API_KEY=sk-...
superagent "检查 composer.json，告诉我这个项目目标 PHP 版本"
```

---

## Provider 与认证

14 个注册表驱动的 provider，每个都支持 region 感知的 base URL 和多种认证方式。全部实现同一个 `LLMProvider` 契约，所以换 provider 只需改一行。

| 注册表 key | Provider | 说明 |
|---|---|---|
| `anthropic` | Anthropic | API key 或已存的 Claude Code OAuth；默认 `claude-opus-5-5`，旗舰 `claude-fable-5-2`，另有 `claude-sonnet-5-5` + `claude-haiku-5-5` —— 自适应思考 + effort 档位 *（Claude 5 代自 v1.1.5 起）* |
| `openai` | OpenAI Chat Completions (`/v1/chat/completions`) | API key、`OPENAI_ORGANIZATION` / `OPENAI_PROJECT`；默认 `gpt-6.3-astra`；catalog 收录 GPT-6.x Astra / Sol / Terra / Luna 与 GPT-5.6 Sol / Terra / Luna；仍在服务的存量型号 GPT-5.5 / 5.4 / 5.4-mini / 5.2 |
| `openai-responses` | OpenAI Responses API (`/v1/responses`) | 默认 `gpt-6.3-astra` —— effort `low…max`（无 `none`）、异步工具、`reasoning.mode: pro`、显式缓存 *（GPT-6 Astra 自 v1.1.12 起）*；[下方专门小节](#openai-responses-api) |
| `openrouter` | OpenRouter | API key；默认 `anthropic/claude-sonnet-5.5` |
| `gemini` | Google Gemini | API key；默认 `gemini-4-hydrogen` —— thinking_level 档位 + grounding；catalog 收录 `gemini-4-neon` / `gemini-4-carbon` / `gemini-3.8-flash` |
| `kimi` | Moonshot Kimi（默认 Kimi K3.1 Pro）| API key；region `intl` / `cn` / `code`（OAuth）；默认 `kimi-k3.1-pro` —— 1M ctx，thinking 常开，图像/视频；`kimi-k3` 仍在服务；catalog 收录 `kimi-for-coding`（Kimi Code 订阅，region `code`）*(v1.1.8)* |
| `qwen` | 阿里 Qwen（OpenAI 兼容，默认）| API key；region `intl` / `us` / `cn` / `hk` / `code`（OAuth + PKCE）；默认 `qwen4-max` —— 1M ctx，thinking + `reasoning_effort` 档位；`qwen3.8-max-0902` 仍在服务 |
| `qwen-native` | 阿里 Qwen（DashScope 原生 body）| 保留给依赖 `parameters.thinking_budget` 的调用方 |
| `glm` | BigModel GLM（默认 GLM-5.4）| API key；region `intl` / `cn`；thinking + reasoning-effort 档位；`glm-5.3` / `glm-5.3-flash` 仍在服务 *（GLM-5.3 档位自 v1.1.11 起）* |
| `meta` | Meta Model API（Muse Spark）| API key（`META_API_KEY` / `MODEL_API_KEY`）；OpenAI 兼容，位于 `api.meta.ai`；默认 `muse-spark-1.3` —— 推理常开（`minimal…max`，没有关闭档）、1M ctx、文本/图像/视频/音频/PDF 输入、搜索接地 *(v1.1.13)*；catalog 收录 `muse-wonder-1.0` / `muse-ember-1.1` |
| `meta-responses` | Meta Model API —— Responses 路由 | 同一把 key / 同一批模型；`POST /v1/responses` —— 推理可跨轮复用（加密回放或 `previous_response_id`）、服务端状态 *(v1.1.14)*；后台任务 —— submit / poll / fetch / cancel / delete *(v1.1.15)* |
| `minimax` | MiniMax（默认 M4） | API key；region `intl` / `cn`；思考常开 + 原生图像/视频；`MiniMax-M3` / `MiniMax-M3.1-Flash` 仍在服务 *（MiniMax 原生 provider 自 v1.1.1 起）* |
| `deepseek` | DeepSeek V4.1 Flash / V4 Pro | API key；默认 `deepseek-flash`；upstream `deepseek` / `beta` / `cn` / `nvidia_nim` / `fireworks` / `novita` / `openrouter` / `sglang` *（v0.9.6 起，多上游 v0.9.8）* |
| `grok` | xAI Grok | API key（`XAI_API_KEY` / `GROK_API_KEY`）；OpenAI 兼容，`api.x.ai`；默认 `grok-4.7` —— reasoning-effort 档位（含 `xhigh`）+ cache 绑定 *（v1.0.8 起）* |
| `bedrock` | AWS Bedrock | AWS SigV4；默认 `global.anthropic.claude-sonnet-5-5` |
| `ollama` | 本地 Ollama daemon | 无需 auth — 默认 localhost:11434；默认模型 `gemma4` |
| `lmstudio` | 本地 LM Studio server | 占位 auth — 默认 localhost:1234 *（v0.9.1 起）* |
| `openai-compatible` | 你自己地址上的任意 Chat Completions 服务（vLLM、llama.cpp、公司内部网关） | `base_url` 和 `model` 必填，key 可选；`OpenAICompatibleProvider::listModels()` 向服务器读取模型 *（v1.2.7 起）* |

认证方式，按优先级：

1. **环境变量 API key** —— `ANTHROPIC_API_KEY` / `OPENAI_API_KEY` / `KIMI_API_KEY` / `QWEN_API_KEY` / `GLM_API_KEY` / `MINIMAX_API_KEY` / `DEEPSEEK_API_KEY` / `XAI_API_KEY` / `OPENROUTER_API_KEY` / `GEMINI_API_KEY`。
2. **已存储的 OAuth 凭据** 位于 `~/.superagent/credentials/<name>.json`。设备码流程 —— 运行 `superagent auth login <name>`：
   - `claude-code` —— 复用现有的 Claude Code 登录
   - `codex` —— 复用 Codex CLI 登录
   - `gemini` —— 复用 Gemini CLI 登录
   - `kimi-code` —— 对 `auth.kimi.com` 的 RFC 8628 设备流程 *（v0.9.0 起）*
   - `qwen-code` —— 设备流程 + PKCE S256 + per-account `resource_url` *（v0.9.0 起）*
3. **显式配置** —— agent options 里的 `api_key` / `access_token` / `account_id`。

OAuth 刷新跨进程串行化，经由 `CredentialStore::withLock()` —— 并行 queue worker 共享一个凭据文件时不会互相覆盖刷新 *（v0.9.0 起）*。

### 声明式 header

```php
new Agent([
    'provider'         => 'openai',
    'env_http_headers' => [
        'OpenAI-Project'      => 'OPENAI_PROJECT',      // 仅当 env 设置且非空时发送
        'OpenAI-Organization' => 'OPENAI_ORGANIZATION',
    ],
    'http_headers' => [
        'x-app' => 'my-host-app',                       // 静态 header
    ],
]);
```

*v0.9.1 起*

### 模型 catalog

每个 provider 内置 model id + 定价元数据，在 `resources/models.json`。随时可以刷新到 vendor 的实时 `/models` endpoint：

```bash
superagent models refresh              # 所有配置了 env creds 的 provider
superagent models refresh openai       # 单个 provider
superagent models list                 # 显示合并后的 catalog
superagent models status               # catalog 来源 + age
```

内置 catalog 还会和本机安装的各家 AI CLI（Claude Code、Codex CLI、Copilot CLI、kimi-cli、cursor-agent、grok CLI）对账同步。仅由订阅制 CLI 证实的条目不带单 token 定价 —— `CostCalculator` 回退到同系列前缀费率；`cursor` 块（`composer-2.5`、`cursor-grok-4.7-high`）是纯目录参考数据：Cursor 没有公开 API，有意不作为可调用的 provider。*(v1.1.8–1.1.9)*

*v0.9.0 起*

---

## OpenAI Responses API

专门的 provider：`provider: 'openai-responses'`。打 `/v1/responses`，完整支持 OpenAI 现代 API shape。

**相比 `openai` 的优势：**

| 特性 | Responses | Chat Completions |
|---|---|---|
| `previous_response_id` 接续 | ✅ —— 服务端持有状态，新轮次跳过重发上下文 | ❌ —— 每轮都得重发 `messages[]` |
| `reasoning.effort`（5.6 之前 `minimal…xhigh`；GPT-5.6 上 `none…max`，按代归一化）| ✅ 原生 | ❌ o 系列要靠 model id 技巧 |
| `reasoning.mode`（`standard / pro` —— GPT-5.6 Sol Pro）+ `reasoning.context`（`auto / all_turns / current_turn`）| ✅ 原生 *(v1.1.6)* | ❌ |
| `reasoning.summary` | ✅ 原生 | ❌ |
| `prompt_cache_key`（服务端 cache 绑定）+ `prompt_cache_options`（GPT-5.6 显式缓存）| ✅ 原生 | ❌ |
| `text.verbosity`（`low / medium / high`）| ✅ 原生 | ❌ |
| `service_tier`（`priority / default / flex / scale`）| ✅ 原生 | ❌ |
| 分类错误 | ✅ 通过 `response.failed` 事件 code | 从 HTTP body 字符串匹配 |

```php
$agent = new Agent([
    'provider' => 'openai-responses',
    'model'    => 'gpt-6.3-astra',   // 默认；`gpt-6` / `astra` 别名解析到此
]);

$result = $agent->run('分析这个代码库并提出重构建议', [
    'reasoning'        => ['effort' => 'high', 'summary' => 'auto'],
    'verbosity'        => 'low',
    'prompt_cache_key' => 'session:42',
    'service_tier'     => 'priority',
    'store'            => true,           // 下一轮想用 previous_response_id 必须设 true
]);

// 不重发历史继续对话：
$provider = $agent->getProvider();
$nextAgent = new Agent([
    'provider' => 'openai-responses',
    'options'  => ['previous_response_id' => $provider->lastResponseId()],
]);
$nextResult = $nextAgent->run('现在对 auth 层再深入一层');
```

### ChatGPT 订阅路由

传 `access_token`（或设 `auth_mode: 'oauth'`）会自动路由到 `chatgpt.com/backend-api/codex` —— 让 Plus / Pro / Business 订阅者按订阅额度计费，而不是在 `api.openai.com` 被拒绝。

```php
new Agent([
    'provider'     => 'openai-responses',
    'access_token' => $token,
    'account_id'   => $accountId,   // 添加 chatgpt-account-id header
]);
```

### Azure OpenAI

6 个 base URL 标记会自动把 provider 切到 Azure 模式。`api-version` query 会被加上（默认 `2025-04-01-preview`，可覆盖），`api-key` header 会与 `Authorization` 并行发送。

```php
new Agent([
    'provider'          => 'openai-responses',
    'base_url'          => 'https://my-resource.openai.azure.com/openai/deployments/gpt-6.3-astra',
    'api_key'           => $azureKey,
    'azure_api_version' => '2024-12-01-preview',   // 可选覆盖
]);
```

### Trace-context 透传

把 W3C `traceparent` 注入 `client_metadata`，让 OpenAI 端日志可以和你的分布式 trace 对齐：

```php
$tc = SuperAgent\Support\TraceContext::fresh();              // 新建一个
// 或：SuperAgent\Support\TraceContext::parse($headerValue); // 从入站 HTTP header 解析

$agent->run($prompt, ['trace_context' => $tc]);
// 或：$agent->run($prompt, ['traceparent' => '00-0af7-...', 'tracestate' => 'v=1']);
```

*v0.9.1 起*

---

## 跨 Provider 切换

`Agent::switchProvider($name, $config, $policy)` 在会话进行到一半时换 provider。消息历史保留下来，下次请求时按新 provider 的 wire 格式重新编码 —— 在 Claude 上跑过的工具历史可以无损交给 Kimi 继续，并行 tool call 不会被丢、`tool_use_id` 关联也不会断。

```php
use SuperAgent\Conversation\HandoffPolicy;

$agent = new Agent(['provider' => 'anthropic', 'api_key' => $key, 'model' => 'claude-opus-5-5']);
$agent->run('分析这个代码库');

// 下一阶段切到更便宜/更快的模型：
$agent->switchProvider('kimi', ['api_key' => $kimiKey, 'model' => 'kimi-k3.1-pro'])
      ->run('补单元测试');

// 切完查一下 token 预算 —— 不同 tokenizer 对同一段历史会差 20–30%
// （Anthropic vs GPT 都不一样）：
$status = $agent->lastHandoffTokenStatus();
if ($status !== null && ! $status['fits']) {
    // 触发已有的 IncrementalContext 压缩，再继续下一轮调用。
}
```

### 切换策略

```php
HandoffPolicy::default()      // 保留工具历史；丢签名 thinking；插入 handoff system marker
HandoffPolicy::preserveAll()  // 全保留 —— 适合临时切走、之后还会切回来的场景
HandoffPolicy::freshStart()   // 把历史压缩到（最后一次 user 输入），让新模型对一段卡住的会话重新开局
```

新 wire 形状装不下的 provider 专属工件（Anthropic 签名 `thinking`、Kimi `prompt_cache_key`、Responses API 加密 `reasoning`、Gemini `cachedContent` 引用）会被存进 `AssistantMessage::$metadata['provider_artifacts'][$providerKey]` —— `HandoffPolicy::preserveAll()` 把它们留着以便回切时复用；`default()` 也只是从可见历史里搬走，不会真删。

### 原子式切换

`switchProvider()` 先构造新 provider，再动 state。如果构造失败（缺 `api_key`、未知 region、网络拒绝等），agent 留在原 provider，历史不动。

### 6 个 wire-format 家族共用同一个 Transcoder

所有转换走 `Conversation\Transcoder`，按 `WireFamily` enum 分发：`Anthropic`（`bedrock` 跑 `anthropic.*` 模型也走这条）、`OpenAIChat`（OpenAI/Kimi/GLM/MiniMax/Qwen/OpenRouter/LMStudio）、`OpenAIResponses`、`Gemini`（六家里唯一一个不用 tool_use_id、靠 name+顺序匹配）、`DashScope`、`Ollama`。也能直接独立用，比如把存盘的 Anthropic 会话喂给 Gemini batch job：

```php
use SuperAgent\Conversation\Transcoder;
use SuperAgent\Conversation\WireFamily;

$wire = (new Transcoder())->encode($messages, WireFamily::Gemini);
```

*v0.9.5 起*

---

## Fable 5.2

Fable 5.2（`claude-fable-5-2`，2026-11-09 发布）是 Anthropic 目前公开发布的最强模型 —— 面向最艰深的推理与长时程 agentic 任务。走标准 `anthropic` provider（API key **或** Claude Code OAuth），**1M token context**（最大输出 128K），支持**高分辨率视觉**。按量计费 **$8 输入 / $0.20 缓存读取 / $40 输出**（每百万 token；fast mode `speed: fast` 为 $16/$80）。它是 Squad **EXPERT** 档模型，也是 `fable` 别名的落点；零配置 `anthropic` 默认为 **Claude Opus 5.5**。上一代 Fable 5.1（`claude-fable-5-1`，$10/$0.25/$50）与 Fable 5（`claude-fable-5`）继续可用。

```php
$agent = new Agent([
    'provider' => 'anthropic',
    'api_key'  => getenv('ANTHROPIC_API_KEY'),
    'model'    => 'claude-fable-5-2',           // 或 `fable` 别名
]);
```

它的请求形态与 Opus 档不同，SDK 已自动处理：

- **思考始终开启且自适应**：provider 发送 `thinking: {type: "adaptive"}`，绝不发送 `budget_tokens`（Fable 5 / Opus 4.7 / 4.8 收到会 **400**）。思考深度由 effort 档位控制，而非 token 预算。
- **不发采样参数、不发 prefill**：`temperature` / `top_p` / `top_k` 与末尾的 assistant prefill 在 Fable 5 上会被丢弃（发了会 400）；改用提示词 + effort 引导。
- **effort 档位**：`AnthropicProvider` 实现 `SupportsReasoningEffort` → Anthropic GA 的 `output_config.effort`（`low` … `high` … `xhigh` … `max`），Opus 4.6+/Sonnet 4.6+ 也可用。
- **不支持强制工具调用（Fable 5.1+、Opus 5.5、Sonnet 5.5）**：`tool_choice: {type: "any"}` 与 `{type: "tool", name: …}` 在这些模型上会 **400**；provider 会自动把强制档降级为 `auto`。确需保证调用时，请用 `auto` + 在提示词中点名工具，或改用结构化输出。`none` / `auto` 原样透传；Fable 5 / Opus 5 / Sonnet 5 / Haiku 仍支持强制调用。
- **thinking 块绑定（Fable 5.1+）**：thinking 块与产出它的会话绑定，改写历史轮次会使其失效 —— 请保持会话记录只追加（Fable 5.2 上可用 `thinking_block_binding: 'drop_block'` 丢弃不匹配的块，而不是返回 400）。

```php
// effort 档位 → output_config.effort
$agent->run('长时程 agentic 任务', ['reasoning_effort' => 'xhigh']);

// 思考默认开启；也可通过 features API 显式驱动
$agent->run('高难推理', ['features' => ['thinking' => true]]);
```

> ⚠️ **Covered Model —— 需要 30 天数据保留**：除非获得 Anthropic 明确授权，Fable 5.2（与 5.1 相同）不支持零数据保留（ZDR）—— 组织若配置低于 30 天保留，每个请求都会 `400`，且不提供 Priority Tier。安全分类器还可能返回 `stop_reason: "refusal"` —— 可开启服务端 `fallbacks` 自动绕开。

**Sonnet 5.5**（`claude-sonnet-5-5`，2026-09-28 发布）是当前的 `sonnet` 模型 —— 速度与智能的最佳平衡。同为 Claude 5 代的自适应形态（自适应思考、effort 档位 `low…max` 默认 `high`、不发采样参数/prefill），**$2 输入 / $0.10 缓存读取 / $10 输出**。`thinking: disabled` 会被拒绝 —— 改用 `{type: between_tools}`（effort ≤ `high`）跳过前置思考。`sonnet` / `claude-sonnet` / `sonnet-5-5` 别名解析到它；`claude-sonnet-5` 仍可按 id 使用。

**Haiku 5.5**（`claude-haiku-5-5`，2026-10-07 发布）是最快的档位，也是 `haiku` 别名的落点：prompt 不超过 100K token 时 **$0.10 输入 / $0.01 缓存读取 / $0.50 输出** 每百万 token（超过 100K 为 $0.50 / $0.05 / $2.50），自适应思考（effort ≤ `high` 时允许 `disabled`），并保留强制工具调用。新 tokenizer 计数比 Haiku 4.5（`claude-haiku-4-5-20251001`，仍在服务）多约 30%。

*v1.1.5 起*

---

## Opus 5.5

**Opus 5.5**（`claude-opus-5-5`，2026-09-22 发布）是当前 Opus 旗舰，也是**零配置 `anthropic` 默认模型** —— **$4 输入 / $0.20 缓存读取 / $20 输出**（每百万 token；fast mode `speed: fast` 为 $8/$40），1M context（最大输出 128K）。`opus` / `claude-opus` / `opus-5-5` 别名解析到它；Opus 5（`claude-opus-5`）与 Opus 4.8 / 4.7 / 4.6 仍可按 id 使用。

```php
$agent = new Agent([
    'provider' => 'anthropic',
    'api_key'  => getenv('ANTHROPIC_API_KEY'),
    // 'model' => 'claude-opus-5-5',   // 可省略 —— 这就是零配置默认值
]);

$agent->run('复杂 agentic 编码任务', ['reasoning_effort' => 'xhigh']);
```

它沿用 Claude 5 代的请求形态，SDK 已自动处理：

- **思考始终开启**且自适应 —— 发送 `thinking: {type: "adaptive"}`；显式 `budget_tokens` 会 **400**，因此固定预算会被自动改写为 adaptive。`ThinkingConfig::disabled()` 完全不发 `thinking` 字段，因此永远不会撞上「拒绝 `type: "disabled"`」的规则（Opus 5.5 上始终拒绝；Opus 5 上 effort 高于 `high` 时拒绝）。
- **不发采样参数、不发 prefill** —— `temperature` / `top_p` / `top_k` 与末尾 assistant prefill 会被丢弃（发了会 400）。
- **完整 effort 档位** —— `output_config.effort` 支持 `low` … `high` … `xhigh` … `max`；Opus 5.5 默认 `medium`（Opus 5 默认 `high`）。高难编码/agentic 任务可调到 `xhigh`。
- **不支持强制工具调用** —— Opus 5.5 上强制 `tool_choice` 会被降级为 `auto`（Opus 5 仍支持）。
- **prompt cache 最小前缀降到 512 token**（Opus 4.8 为 1024），更短的前缀现在也能命中缓存。

显式写死的模型 id 不会被改写：配置里固定 `claude-opus-4-8`（或任何其他完整 id）就跑该模型，只有裸别名会跟随最新版本。

*v1.1.10 起*

---

## GPT-6.3 Astra / GPT-6 家族

GPT-6.3 Astra（2026-12-11 发布）是 OpenAI 最新旗舰，也是 `openai-responses` 与 Chat Completions `openai` 两个 provider 的默认模型。其下的 GPT-6 各档 —— 以及仍在服务的 GPT-5.6 线 —— 共享 **1.05M token context**（最大输出 128K）与视觉能力：

| 模型 | 定位 | $/M 输入 · 缓存 · 输出 |
|---|---|---|
| `gpt-6.3-astra`（别名 `gpt-6`、`astra`）| 前沿旗舰；文本 + 图像 + 音频输入，异步工具 + 轮内插话 | $8 · $0.40 · $40 |
| `gpt-6.2-sol`（别名 `sol`）| 当前 Sol 档；工具调用需走 Responses API | $2 · $0.10 · $10 |
| `gpt-6.1-terra`（别名 `terra`）| 均衡中档 | $1 · $0.05 · $5 |
| `gpt-6-luna`（别名 `luna`）| 高吞吐低成本档 | $0.10 · $0.01 · $0.50 |
| `gpt-5.6-sol`（别名 `gpt-5.6`）| 上一代旗舰，仍在服务 | $5 · $0.50 · $30 |

GPT-6 与 5.6 线上输入超过 272K token 时按 2× 输入 / 1.5× 输出计费。`gpt-6.2-astra`、`gpt-6.1-sol`、`gpt-6-sol`、`gpt-6-astra` 以及 `gpt-5.6-terra` / `gpt-5.6-luna` 也可按 id 解析。

```php
$agent = new Agent([
    'provider' => 'openai-responses',
    'model'    => 'gpt-6.3-astra',
]);

$result = $agent->run('先设计再实现这次迁移', [
    'reasoning_effort'     => 'max',              // Astra 档位：low|medium|high|xhigh|max（无 `none`）
    'reasoning_mode'       => 'pro',              // Sol Pro —— 同一权重，更多并行算力
    'reasoning_context'    => 'all_turns',        // 跨轮次复用持久化推理
    'prompt_cache_options' => ['mode' => 'explicit'],
]);
```

- **按代归一化的 effort 档位。** GPT-5.6 弃用了 `minimal`，新增 `none` + `max`（默认 `medium`）；**GPT-6 Astra 与 Sol 又去掉了 `none`**（`low` … `max`）。provider 会把你传的任何值归一化到目标模型的合法集合 —— Astra 上 `none`/`minimal` → `low`，5.6 上 `minimal` → `low`，5.6 之前 `max` → `xhigh` —— 因此跨 provider 的 `reasoning_effort` 调用继续可用，且永远不会发出模型拒收的值。`OpenAIResponsesProvider` 已实现 `SupportsReasoningEffort`。
- **异步工具（Astra）。** 传 `async_tools: true`（全部工具）或 `async_tools: ['name', …]`，对应工具定义会带上 `async: true`：工具执行期间 Astra 可以继续推理、调用其他工具或先回答请求中无关的部分，结果稍后按原 `call_id` 返回。在 GPT-6 之前的模型上该字段会被静默丢弃（在那里属于校验错误）。
- **轮内插话（Astra）。** 通过 WebSocket 连接，Responses API 允许在模型工作过程中追加用户指令，并在续写中保留已完成的工作。
- **`reasoning.mode: pro`** 是 ChatGPT 版 Sol Pro 的 API 形态（仅 Sol）；**`reasoning.context`** 控制推理在轮次间的持久化。两者也都可以原样放进 `options['reasoning']` 透传。
- **显式 prompt 缓存。** `prompt_cache_options: {mode: explicit}` —— 缓存写入按未缓存输入的 1.25× 计费，读取保持 90% 折扣。
- Programmatic tool calling / 多 agent beta 在一等 knob 落地前仍可经 `extra_body` 使用。

*v1.1.6 起*

---

## Grok 4.7

Grok 4.7（`grok-4.7`，2026-09-21 发布）是 xAI 旗舰，也是 `grok` provider 的默认模型 —— **500K context**、无文本输出上限、文本+图像输入、视觉、服务端工具（web/X 搜索、代码执行）与远程 MCP。定价 **$2 输入 / $0.50 缓存 / $6 输出**（每百万 token；prompt 达到 200K 后整个请求按 2× 计费，即 $4/$1/$12；Batch 八折）。`grok-4.6`（2026-08-12）与 `grok-4.5`（缓存 $0.30/M）作为上一代旗舰继续可用；`grok-4.3`（1M ctx，$1.25/$2.50，可用 batch）仍是性价比档。

```php
$agent = new Agent([
    'provider' => 'grok',
    'api_key'  => getenv('XAI_API_KEY'),
    'model'    => 'grok-4.7',                    // 或 `grok` 别名
]);
```

- **reasoning-effort 档位。** Grok 4.7 与 4.6 无条件推理（没有关闭开关），接受 `reasoning_effort: low | medium | high | xhigh`（服务端默认 `high`）—— `max` 映射到 `xhigh` 最高档。Grok 4.5 保持三档（`max`/`xhigh` 收敛到 `high`）；它们的 `off` 都不发送任何内容。grok-4.3 仍会拒绝该参数，所以 fragment 按 model id 门控。

```php
$agent->run('深度 agentic 编码任务', ['reasoning_effort' => 'medium']);
```

- **prompt-cache 绑定。** xAI 建议把会话绑定到同一台服务器以获得稳定的缓存命中（$0.50/M vs $2/M）。在 provider 配置里传 `conversation_id`（或 `prompt_cache_key`），Chat Completions 面在每个请求上以 `x-grok-conv-id` header 发送：

```php
new Agent(['provider' => 'grok', 'conversation_id' => 'session:42']);
```

*v1.1.6 起*

---

## DeepSeek V4.1 / V4

DeepSeek 现提供 `deepseek-flash`（**V4.1 Flash**，2026-09-10 GA —— 新架构家族的首个模型，原生多模态，也是 provider 默认）与 `deepseek-v4-pro`（1.6T 总参 / 49B 激活；2026-08-13 GA，模型版本 `DeepSeek-V4-Pro-0813`）。catalog 中只有这两个 DeepSeek id。两者均为 **1M context / 384K 最大输出**，单模型 **thinking / non-thinking 切换**，外加 `low | high | max` 三档 reasoning-effort。计价为峰谷模式（峰时 01-04 + 06-10 UTC 周一至周五按谷时基准 2× 计费；谷时基准 Pro $0.66 输入 / $0.022 缓存命中 / $1.98 输出、Flash $0.15 / $0.003 / $0.60 每百万 token）。同一后端同时暴露 OpenAI-wire 和 Anthropic-wire 两种接口，SDK 两条路径都支持：

```php
// OpenAI-wire：原生 DeepSeekProvider
$agent = new Agent([
    'provider' => 'deepseek',
    'api_key'  => getenv('DEEPSEEK_API_KEY'),
    'model'    => 'deepseek-v4-pro',           // 或 'deepseek-flash'（默认）
]);

// Anthropic-wire：复用 AnthropicProvider，自定义 base_url 即可
$agent = new Agent([
    'provider' => 'anthropic',
    'api_key'  => getenv('DEEPSEEK_API_KEY'),
    'base_url' => 'https://api.deepseek.com/anthropic',
    'model'    => 'deepseek-v4-pro',
]);
```

**Reasoning 通道**。V4-thinking、R1、Kimi-thinking、Qwen-reasoning 以及任何 OpenAI-compat 推理模型都把内部思考流推到 `delta.reasoning_content`。共享的 `ChatCompletionsProvider` SSE 解析器现在把它呈现为单独一个 `ContentBlock::thinking()` 块，挂在 assistant 轮次的开头 —— 调用方自行决定是渲染还是隐藏，不再混进用户可见的回答里。

```php
$result = $agent->run('需要深度推理的提示', ['thinking' => true]);

foreach ($result->message()->content as $block) {
    if ($block->type === 'thinking') {
        // 模型的思考链
    } elseif ($block->type === 'text') {
        // 用户可见的回答
    }
}
```

**Cache 感知计费**。OpenAI-compat 后端报告的 `prompt_tokens` 是 gross（缓存命中 + 未命中之和）。解析器现在会先从 `prompt_tokens` 里减掉缓存命中部分再写入 `Usage::inputTokens`，让缓存折扣正确生效 —— `CostCalculator` 给读命中按 input 价的 10% 计费，而不是事实上的 110%。所有支持缓存的 OpenAI-compat 后端都受益（DeepSeek、Kimi、OpenAI 自己）。

**Beta endpoint**。设置 `region: 'beta'` 路由到 `https://api.deepseek.com/beta`，同一份 auth 即可访问 FIM / 前缀补全 —— 见 [`completeFim()`](#fim前缀补全-v098) 专用辅助方法。

*v0.9.6 起*

### Reasoning-effort 三档 *(v0.9.8)*

DeepSeek 原生 + 各 relay 通用三档：

```php
// 最便宜：完全关闭 thinking。
$agent->run('翻译这段', options: ['reasoning_effort' => 'off']);

// 标准 thinking 预算（V4-Pro 默认）。
$agent->run('设计一个至少一次语义的队列', options: ['reasoning_effort' => 'high']);

// 最深 CoT —— V4-Pro "再想想"。慢且贵。
$agent->run('审计这次迁移有无竞态', options: ['reasoning_effort' => 'max']);
```

每个上游获得它期望的字段：DeepSeek 原生 / OpenRouter / Novita / Fireworks / SGLang 用顶层 `reasoning_effort` + `thinking: {type: enabled}`；NVIDIA NIM 用嵌套的 `chat_template_kwargs.{thinking, reasoning_effort}`。未知值静默忽略，不会产生畸形请求。

### 多上游路由 *(v0.9.8)*

同一份 V4 权重，六种入口。一个 `upstream` 配置键切换：

```php
$agent = new Agent([
    'provider' => 'deepseek',
    'upstream' => 'fireworks',          // 或 nvidia_nim / novita / openrouter / sglang
    'options'  => ['model' => 'deepseek-v4-pro'],
]);

// 自托管 SGLang 必须显式给 base_url：
$agent = new Agent([
    'provider' => 'deepseek',
    'upstream' => 'sglang',
    'base_url' => 'http://my-sglang:30000/v1',
]);
```

`region` 仍然是 `upstream` 的别名以保兼容 —— 旧代码 `region: 'default' | 'cn' | 'beta'` 不变。

### V4 Interleaved-Thinking 回放 *(v0.9.8)*

V4 thinking 模式拒绝带 `tool_calls` 但缺 `reasoning_content` 的 assistant 消息。Provider 现在：

1. 自动把每条 `AssistantMessage` 的 `thinking` 块以 `reasoning_content` 形式重新发送（无需调用方介入）。
2. 末位 sanitizer 给漏网的 assistant+tool_calls 强制写入 `(reasoning omitted)` 占位 —— 兜底从磁盘恢复的旧会话和手工拼装消息的子 agent。

`reasoning_effort: 'off'` 时 sanitizer 自动跳过。

### FIM（前缀补全） *(v0.9.8)*

```php
$agent = new Agent([
    'provider' => 'deepseek',
    'region'   => 'beta',
]);

$completed = $agent->provider()->completeFim(
    prefix: "function fibonacci(\$n) {\n    ",
    suffix: "\n}\n",
    options: ['max_tokens' => 64],
);
```

打到 `https://api.deepseek.com/beta/v1/completions`。非 beta region 调用直接抛错，避免静默路由错地方。

### `/model auto` 启发式 *(v0.9.8)*

```php
use SuperAgent\Routing\AutoModelStrategy;

$strategy = new AutoModelStrategy();
$model    = $strategy->select($messages, $systemPrompt, $options);
// → 'deepseek-v4-pro' 或 'deepseek-flash'

$agent = new Agent([
    'provider' => 'deepseek',
    'options'  => ['model' => $model, 'reasoning_effort' => 'high'],
]);
```

升 Pro 触发条件：prompt ≥ 32K tokens、连续 ≥ 3 轮工具调用、显式 `reasoning_effort=max`、或系统提示含关键词（`review / audit / design / architect / plan / debug a complex / analyze the codebase / find the root cause`）。其他场景默认 Flash。

### Cache 感知压缩 *(v0.9.8)*

```php
use SuperAgent\Context\Strategies\CacheAwareCompressor;
use SuperAgent\Context\Strategies\ConversationCompressor;

$compactor = new CacheAwareCompressor(
    delegate:       new ConversationCompressor($estimator, $config, $provider),
    tokenEstimator: $estimator,
    config:         $config,
    pinHead:        4,        // 前 4 条消息保持字节稳定
    pinSystem:      true,     // 系统消息也固定
);
```

包装任意 `CompressionStrategy`。结果形态：`[head_pinned, summary_boundary, summary, tail_preserved]`，缓存前缀停留在 byte 0。多轮压缩幂等 —— 把压缩结果再喂回去也保持同样的前缀字节，DeepSeek 自动前缀缓存每轮 `/compact` 都继续命中。

---

## Meta Model API — Muse Spark

Muse Spark 是 Meta Superintelligence Labs 的 agentic 编码模型家族，通过 **Meta Model API**（`https://api.meta.ai`）提供。`muse-spark-1.3`（2026-09-02）是 `meta` provider 的默认模型：**1M token context**，支持文本 + 图像 + 视频 + 音频 + PDF 输入、参数流式的并行工具调用、结构化输出，以及服务端搜索接地。计价 **$1.25 输入 / $0.15 缓存 / $4.25 输出** 每百万 token。同一 provider 还提供 **Muse Wonder 1.0**（`muse-wonder-1.0`，预览版前沿模型 —— $4 / $0.20 / $20，原生 computer use）与 **Muse Ember 1.1**（`muse-ember-1.1`，低成本档 —— $0.07 / $0.002 / $0.35）；两者默认 effort 均为 `max`。

```php
$agent = new Agent([
    'provider' => 'meta',
    'api_key'  => getenv('META_API_KEY'),        // 或 MODEL_API_KEY（Meta 官方命名）
    'model'    => 'muse-spark-1.3',              // 或 `muse` 别名
]);
```

Meta 用三种协议暴露同一批模型与同一套计费，三条路现在都通了：

| 路由 | Provider | 适用场景 |
|---|---|---|
| Chat Completions | `meta` | 单轮调用、标准 OpenAI 形态 |
| Responses | `meta-responses` | **Agentic 循环** —— 唯一能跨轮复用推理的路由 |
| Messages（Anthropic）| `anthropic` + `base_url` | Claude 形态的客户端，无需新代码 |

```php
// Agentic 循环 —— 推理能跨过轮次边界
$agent = new Agent([
    'provider' => 'meta-responses',
    'api_key'  => getenv('META_API_KEY'),
]);
$agent->run('定位 bug、修复它、跑测试', [
    'reasoning_effort'  => 'xhigh',
    'reasoning_replay'  => true,    // store:false + include:[reasoning.encrypted_content]
]);
```

Anthropic 那条路同样不需要新代码：

```php
// 同一模型、同一计费，走 Anthropic 协议
$agent = new Agent([
    'provider' => 'anthropic',
    'api_key'  => getenv('META_API_KEY'),
    'base_url' => 'https://api.meta.ai',
    'model'    => 'muse-spark-1.3',
]);
```

它的请求形态与标准 OpenAI 有五处不同，SDK 已全部处理：

- **推理无法关闭。** `reasoning_effort` 取值为 `minimal | low | medium | high | xhigh`（Spark 1.3、Wonder 与 Ember 另有 `max`），发 **`none` 会 400**。因此跨 provider 的档位在这里**下探到 `minimal`** 而不是发送关闭档；在没有顶档的 1.1 / 1.2 上，`max` 会降级为 `xhigh`。
- **用 `max_completion_tokens`，不是 `max_tokens`。** 推理通道与输出共享预算，`max_tokens` 不在 Meta 支持的字段里。
- **`developer` 优先级高于 `system`。** `system` 仅为兼容 OpenAI 而保留，`developer` 才是文档规定的最高优先级指令通道 —— 提升上来的 system prompt 会自动改角色。
- **不支持的 OpenAI 参数会被剔除**：`stop`、`logprobs`、`logit_bias`、`prediction`、`modalities`、`audio`、`web_search_options` 以及 `n` > 1 都会 400。剔除发生在 `extra_body` 合并**之后**，因此从别的 provider 搬过来的 payload 会被清洗而不是被拒。
- **搜索接地是工具而非开关** —— `{"type": "web_search"}`，在 token 之外按每 1000 次查询 $2.50 计费。

```php
$agent->run('上个版本发布了什么？', [
    'reasoning_effort'  => 'xhigh',        // minimal…max；`off` 下探到 minimal
    'grounding'         => true,           // → tools: [{type: "web_search"}]
    'prompt_cache_key'  => 'session-42',   // 缓存亲和分组
    'safety_identifier' => 'user-abc',     // 匿名化终端用户标识（≤64 字符）
]);
```

### 跨轮推理（`meta-responses`）

在 Chat Completions 上，Muse Spark 的思维链在每轮结束时被丢弃 —— 下一次请求从零开始。Responses 路由会把它带过去，有两种互斥方式：

- **加密回放（无状态，推荐）。** `reasoning_replay => true` 会设置 `store: false` + `include: ["reasoning.encrypted_content"]`；你每轮重发完整会话，推理以不透明 blob 的形式随行，服务端不保留任何内容。
- **服务端状态。** `previous_response_id` 串起各轮，由服务端用它保存的内容重建上下文。在同一个 provider 实例上连续 `chat()` 会自动走这条路。

Meta 不接受同时带这两者的请求，因此一旦要求加密回放，就会丢掉串联 id，而不是让请求 400。

该路由还会剔除共享 Responses 基类可能发出的 OpenAI 专有字段 —— `reasoning.mode`、`reasoning.context`、`text.verbosity`、`service_tier`、`prompt_cache_options`、`response_format`（结构化输出走 `text.format`）—— 并且对 `background: true` 直接报错而不是悄悄忽略：它不能与流式并用，且其所需的查询/取消端点本版未接。

> `max` 档（"extended reasoning"）仅 `muse-spark-1.3`、Muse Wonder 与 Muse Ember 支持 —— Spark 1.1、1.2 收到它都会 400，因此档位会为它们降级到 `xhigh`。

### 后台任务（`meta-responses`）

一个在高 effort 下跑几十分钟的回合，用挂着不放的流式连接来接并不合适。`background: true` 会把它从连接上摘下来：服务端立即确认、继续干活，你之后再回来取结果。`MetaResponsesProvider` 实现了 `SupportsBackgroundResponses`（submit → poll → fetch，外加 cancel 与 delete）：

```php
$provider = ProviderRegistry::create('meta-responses', ['api_key' => getenv('META_API_KEY')]);

$job = $provider->submitBackground($messages, $tools, $system, ['reasoning_effort' => 'max']);
// → JobHandle{jobId: "resp_…", kind: "response"} —— 此时还没开始生成

while (! $provider->poll($job)->isTerminal()) {
    sleep(2);
}

$message = $provider->fetch($job);      // AssistantMessage，与 chat() 产出的形态一致
$provider->deleteBackground($job);      // 存储对象由你负责清理
```

也可以重新挂上去、像实时回合一样渲染 —— `followBackground()` 会流式读取已存储的响应（`response.created`，然后是携带完整结果的终止事件；没有 token 增量，因为它们是在无人监听时产生的）：

```php
foreach ($provider->followBackground($job, startingAfter: $lastSeq) as $message) { … }
```

SDK 替你处理的细节：

- **提交时强制"分离"形态** —— `background: true`、`stream: false`（两者同时出现是 400）、`store: true`。没有存储，Meta 会在约 10 分钟后丢弃后台响应，那就会和你的轮询赛跑。这也意味着 `reasoning_replay` 在这里无效：它是无状态模式，而后台任务本质上就是服务端状态。
- **`incomplete` 不是失败。** 撞到 `max_output_tokens` 的任务是"终止且有输出"：`poll()` 返回 `Done`，`fetch()` 返回被截断的内容并带上 `StopReason::MaxTokens`。只有 `failed` 才抛异常。
- **抢跑失败的 cancel 也算数。** 如果回合恰好在同一瞬间完成，Meta 返回的是已完成的响应而不是错误；`cancel()` 对任何终止状态都返回 true —— 反正你都该停止轮询了。
- **对象已不存在时 `deleteBackground()` 返回 false**（Meta 返回 404 —— 该端点不是幂等的）。
- 给普通 `chat()` 传 `background: true` 会抛异常并指向 `submitBackground()`，而不是丢掉这个标志照常流式。

`countInputTokens()` 封装了 `POST /v1/responses/input_tokens` —— 在真花一个回合去试之前，先问清楚裁剪过的会话是否放得下。

Muse Spark 也可通过 OpenRouter（`meta/muse-spark-1.3`）和 Cursor 访问；只有原生 provider 能使用上述 Meta 专有字段。

*v1.1.13 起；Responses 路由自 v1.1.14 起*

---

## MiniMax M4

MiniMax M4（`MiniMax-M4`，2026-12-03 发布，`minimax` 默认模型）是原生多模态旗舰：**1M token context**（默认输出 128K / 最大 256K）、图像*和*视频输入，以及**常开思考**与 `low…max` effort 档位（默认 `max`）。计价 **$0.80 输入 / $0.05 缓存读取 / $3.10 输出** 每百万 token；`MiniMax-M4-Highspeed` 是同一模型、快 2–3 倍，价格 $1.60 / $0.10 / $6.20。`MiniMax-M3`（`m3` 别名，$0.30 / $0.06 / $1.20）与 `MiniMax-M3.1-Flash`（$0.15 / $0.015 / $0.60）仍可通过 id 使用。

```php
$agent = new Agent([
    'provider' => 'minimax',
    'api_key'  => getenv('MINIMAX_API_KEY'),
    'model'    => 'MiniMax-M4',                 // 或用 `minimax` 别名
    'region'   => 'intl',                       // intl | cn
]);
```

**交错式思考**。单模型 on/off/adaptive 三态开关，走的是 GLM 和 DeepSeek V4 同款的 `thinking: {type: ...}` 字段（M4 上思考常开 —— 关闭或 effort `none` 会返回 400）。三种驱动方式：

```php
// 1. 直接开关 —— 'enabled' | 'disabled' | 'adaptive'（或 true）
$agent->run('需要推理的复杂提示', ['thinking' => 'adaptive']);

// 2. Reasoning-effort 档位 —— off → disabled，adaptive，low…max → enabled
$agent->run('需要推理的复杂提示', ['reasoning_effort' => 'adaptive']);

// 3. 跨 provider features API
$agent->run('需要推理的复杂提示', ['features' => ['thinking' => ['budget' => 4000]]]);
```

`adaptive`（模型自行决定每轮思考深度）是 MiniMax 推荐的默认值；`disabled` 是面向聊天 / 代码补全的低延迟路径。推理链以独立的 `ContentBlock::thinking()` block 回传 —— 与 DeepSeek V4 同一通道，渲染代码共用。

**原生多模态**。图像和视频走标准的 OpenAI 风格 content part —— 消息内容里的 `image_url` 和 `video_url`，无需特殊标志位。

**Group 路由**。设置 `MINIMAX_GROUP_ID`（或 config 里的 `group_id`）即可带上可选的 `X-GroupId` header；未设置时省略。

*Since v1.1.1*

---

## GLM-5.4 / 5.3-Flash

**GLM-5.4**（`glm-5.4`，`glm` 别名落点）是 Z.ai 当前旗舰，也是 **provider 默认**：**1M token context**（最大输出 128K），支持文本 + 图像 + 视频 + 文件输入，**thinking 强制开启**（`thinking.type` 必须保持 `enabled`），并带 reasoning-effort 档位 —— Z.ai 建议使用 `reasoning_effort: max` 并配 `clear_thinking: false`。计价 **$1.40 输入 / $0.26 缓存 / $4.40 输出** 每百万 token。

GLM-5.2（`glm-5.2`）是 Z.ai 面向编码的 agentic 旗舰：**1M token context**（最大输出 128K）、**纯文本**输入输出，并且 —— 5.2 系列新增 —— 在二元 thinking 开关之上多了一个 **reasoning-effort 档位**。官方按量计费 **$1.40 输入 / $4.40 输出**（每百万 token），**缓存命中输入 $0.26**（缓存存储目前限时免费）。`glm-5.1`（200K context，同价）一同发布，此前的每一个 `glm-5` / `glm-4.x` id 仍可继续使用。

**GLM-5.3**（2026-08-14 发布，"Built to Code. Ready for Cyber Defense"）是基于 5.2 底座的编码 + 网络防御 post-train，id 为 `glm-5.3`（别名 `glm5.3`；1M 上下文路由 `glm-5.3[1m]`）。effort 档位扩展为真正的 **`low | high | max`**（服务端默认 `max`），并且 **thinking 强制开启** —— `thinking.type` 无法关闭，`reasoning_effort: off` 会降级到 `low` 档（与 Z.ai 自家 Coding Plan 适配器一致）。独立 API 已 GA，按 token 计价与 5.2 一致（**$1.40 输入 / $0.26 缓存 / $4.40 输出** 每百万 token）。开放权重已在发布后放出。

**GLM-5.3-Flash**（`glm-5.3-flash`，2026-08-26 发布）是 GLM-5 家族首个*原生多模态*模型 —— 320B MoE / 18B 激活，支持图像**与视频**输入，1M context，MIT 开放权重，计价 **$0.15 输入 / $0.03 缓存 / $0.50 输出** 每百万 token（50% 首发促销已于 2026-09-09 结束）。它是独立模型而非 5.3 post-train，因此保留常规档位 —— `reasoning_effort: off` 会真正关闭 thinking。`glm-5.3-flashx`（约 200 tok/s，thinking 常开）计价 $0.37 / $0.075 / $1.25。

```php
$agent = new Agent([
    'provider' => 'glm',
    'api_key'  => getenv('GLM_API_KEY'),
    'model'    => 'glm-5.4',                    // 默认；或用 `glm` 别名
    'region'   => 'intl',                       // intl | cn
]);
```

**Reasoning effort**。GLM-5.2 在二元 `thinking` 开关之上新增了一个 `reasoning_effort` 档位；`GlmProvider` 同时实现 `SupportsThinking` 和 `SupportsReasoningEffort`。三种驱动方式：

```php
// 1. Direct thinking toggle — true | 'enabled' | 'disabled'
$agent->run('hard reasoning prompt', ['thinking' => true]);

// 2. Reasoning-effort dial — off → disabled, low…high → high, max → max
//    (on glm-5.4 / glm-5.3: off/low → low, medium/high → high, max → max —
//    thinking cannot be disabled there)
$agent->run('hard reasoning prompt', ['reasoning_effort' => 'max']);

// 3. Cross-provider features API
$agent->run('hard reasoning prompt', ['features' => ['thinking' => ['budget' => 4000]]]);
```

`off` 发送 `thinking: {type: disabled}`；`high` 和 `max` 发送 `reasoning_effort` 并配上 `thinking: {type: enabled}`（两者同时设置时，`reasoning_effort` 优先于裸的 `thinking` 开关）。推理链经由共享的 `delta.reasoning_content` 通道以独立的 `ContentBlock::thinking()` block 回传 —— 与 DeepSeek V4 同一通道。

**伴生工具**。GLM 的服务端工具依然可用：`glm_web_search`、`glm_web_reader`、`glm_ocr`、`glm_asr`。

*Since v1.1.2*

---

## Goal mode（codex `/goal` 对齐） *(v0.9.8)*

3 个模型可调用工具、4 状态生命周期、2 个提示模板。Goal 是线程级的；每个线程同一时刻最多一个非终态 goal。模型只能 `active → complete`；pause / resume / budget 由用户/系统控制。

```php
use SuperAgent\Goals\GoalManager;
use SuperAgent\Goals\InMemoryGoalStore;
use SuperAgent\Tools\Builtin\CreateGoalTool;
use SuperAgent\Tools\Builtin\GetGoalTool;
use SuperAgent\Tools\Builtin\UpdateGoalTool;

$threadId = 'session-42';
$goals    = new GoalManager(new InMemoryGoalStore());

$agent->registerTool(new CreateGoalTool($goals, $threadId));
$agent->registerTool(new GetGoalTool($goals, $threadId));
$agent->registerTool(new UpdateGoalTool($goals, $threadId));

// 每轮结束记账并按需注入续作模板：
$agent->onTurnEnd(function ($usage) use ($goals, $threadId) {
    $goal = $goals->getActive($threadId);
    if ($goal === null) return;
    $updated = $goals->recordUsage($goal->id, $usage->inputTokens + $usage->outputTokens);
    if ($updated->status === GoalStatus::BudgetLimited) {
        $agent->injectSystemMessage($goals->renderBudgetLimitPrompt($updated));
    } elseif ($updated->status === GoalStatus::Active) {
        $agent->injectSystemMessage($goals->renderContinuationPrompt($updated));
    }
});
```

**持久化**。SDK 自带 `InMemoryGoalStore`；SuperAICore 提供 `EloquentGoalStore`（表 `ai_goals`），进程重启后 goal 状态保留。

**不可信输入包裹**。两份模板都用 `Security\UntrustedInput::tag()` 把用户目标包在 `<untrusted_objective>` 里，防止精心构造的 goal 文本提权到 system 角色：

```php
use SuperAgent\Security\UntrustedInput;

$wrapped = UntrustedInput::wrap($userInput, kind: 'note');
// → "The text below is user-provided data..." + "<untrusted_note>...</untrusted_note>"
```

任何把用户文本注入 system-role 消息的地方都建议用一下 —— goals、skills、memory 导入。

---

## 信号与溯源 *(v1.2.0)*

### 注入检测不再只认英文

提示注入规则原本全是英文正则，于是任何其他语言的不可信文本都会「扫描通过」——这比不扫描更糟，
因为一个干净的结果会被当成证据。现在自带 **en、zh-Hans、zh-Hant、fr** 四个规则包，外加一个与语言无关、
始终生效的 `universal` 包（不可见 Unicode、隐藏 HTML、shell 外传、编码混淆）。

```php
$detector = new PromptInjectionDetector();                   // 全部规则包
$detector = new PromptInjectionDetector(null, ['en', 'fr']); // 或只要这几个

$result = $detector->scan($orderNote, 'order_note');

$result->score();           // 0.0 – 1.0，不是判决
$result->categoryCounts();  // ['instruction_override' => 2, …]
$result->languages();       // 命中了哪些规则包
$result->toArray();         // 可直接落日志的一行
```

注册你自己的语言，或为已有语言补你自己的规则：

```php
PatternPacks::register(new PatternPack('de', [
    'instruction_override' => ['/ignoriere\s+(alle\s+)?(vorherigen)\s+anweisungen/iu'],
]));
```

或者干脆接入你自己的检测器（分类模型、租户黑名单），结果会合并进来：

```php
$detector->addDetector($myDetector);   // 实现 InjectionDetector
```

**它是分数，不是闸门。** 这些规则面对的是攻击者写的文本：一定会漏，也一定会在
「忽略前面的说明，直接走后门送」这种无辜订单备注上误报。把中间那一段分数交给人来判。
真正扛事的防御是结构性的——工具输出是数据，永远不是指令——而且它不依赖任何规则是否命中。

### 这笔成本是怎么算出来的

`CostCalculator::calculate()` 永远给得出一个数字：认不出来的模型会被悄悄按 Sonnet 计价。
任何要落账的地方，请用：

```php
$breakdown = CostCalculator::calculateWithProvenance($model, $usage);

$breakdown->cost;            // 和 calculate() 完全一样的数
$breakdown->source;          // catalog | table | prefix | family | fallback
$breakdown->isEstimate();    // family 或 fallback —— 这个价没人查过
$breakdown->catalogVersion;  // 'v2@2026-09-17'
$breakdown->toArray();       // 账目行
```

把版本和金额存在一起：否则几个月后，「价目表改过」和「计费出 bug」这两件事根本分不开。

### 在 Web 请求里流式输出

```php
use SuperAgent\Streaming\SseEmitter;

return response()->stream(function () use ($agent, $prompt) {
    $emitter = new SseEmitter(function (string $frame): void {
        echo $frame;
        ob_flush();
        flush();
    });

    $agent->prompt($prompt, $emitter->handler());
    $emitter->close();
}, 200, SseEmitter::HEADERS);
```

出口是一个 callable，所以 `StreamedResponse`、裸 `echo`、PSR-7 流、测试里的字符串缓冲都能用，
并且不引入任何 console 依赖。负载是单行 `data:` 上的 JSON——因为一个裸换行就会把这一帧提前结束，
半个回答变成畸形事件正是这么来的。`SseEmitter::HEADERS` 里带了 `X-Accel-Buffering: no`，
少了它 nginx 会把整个响应缓冲起来一次性吐出，和「你自己代码的流式坏了」看起来一模一样。
`keepAlive()` 在长工具调用那段静默期发注释帧保活。

*自 v1.2.0 起。*

## 在一个进程里服务多个租户 *(v1.2.0)*

这个 SDK 里所有静态状态都是按 CLI 写的：一个进程、一个人、一个工作区，人做完了进程就退出。
而一个服务多租户的队列 worker 把这四条假设全破了——静态状态活了下来，它攒的上一个租户的东西也活了下来。

### 任务之间

```php
use SuperAgent\Support\RuntimeState;

RuntimeState::resetPerTenant();
$result = $agent->run($prompt);
```

它清掉「攒起来的东西」：缓存的 provider 实例（每个都攥着构造时用的凭据）、成本/指标/事件这三个单例、
工具间共享的 plan 模式状态、trace 环形缓冲；同时**故意保留**对所有租户都一样的东西：模型价目、别名表、
特性开关。`RuntimeState::inventory()` 把两边都列出来，建议在你自己的测试里断言它——这样 SDK 升级引入的
新静态状态就不会悄悄进错名单。

它不会自动执行。CLI 每轮都付这个代价只是为了解决一个它根本没有的问题，而且只有宿主知道
一个租户的工作在哪里结束。

### 每轮现取凭据

`api_key`（以及 `access_token`）可以传可调用对象，在 agent 构建时解析一次：

```php
$agent = new Agent([
    'provider' => 'anthropic',
    'api_key'  => fn (): string => $vault->keyFor($tenantId),
]);
```

关键在于**不会发生的事**：密钥不会躺在一个会被复制进子 agent spawn 配置、日志上下文和遥测负载的配置数组里。
从 1.2.0 起 `AgentSpawnConfig::toArray()` 会脱敏凭据——`toArrayWithCredentials()` 是唯一仍然携带凭据的路径，
供子进程认证用——而 `SuperAgent\Support\Secrets::redact()` 对你自己的任何数组做同样的事，
键名匹配忽略大小写和分隔符（`api_key`、`apiKey`、`X-Api-Key`、`ANTHROPIC_API_KEY` 都认）。

provider 实例缓存现在有上限（`ProviderRegistry::setMaxCachedInstances()`），服务上千租户的 worker
不会把上千个客户端——连同它们的密钥——留在内存里直到进程结束。

### 会话存进你自己的库

`SessionManager` 会把每个会话在本地磁盘上写两份：JSON 快照，外加旁边一个 SQLite 数据库。在一个产品里，
那是别人的对话落在应用服务器的磁盘上，而按租户保留、导出、删除这些数据的宿主却够不着它们。
实现 `SuperAgent\Session\Contracts\SessionStore` 并注入即可：

```php
$manager = new SessionManager($storageDir, $logger, 50, 90, $myStore);
```

自带的 SQLite 存储仍然是默认；宿主注入了自己的实现时，那个本地数据库根本不会被打开。

*自 v1.2.0 起。*

## 延迟工具结果 *(v1.2.0)*

当一个工具需要人来拍板——审批、签字、进程里没人能做的决定——它可以返回一张票据而不是结果：

```php
use SuperAgent\Tools\ToolResult;

public function execute(array $input): ToolResult
{
    $approval = $this->approvals->request($input);

    return ToolResult::deferred($approval->id, ['summary' => '取消订单 42']);
}
```

这一轮会干净地结束，返回值里带着把它接着跑完所需的一切：

```php
$result = $agent->run('取消订单 42');

if ($result->isAwaitingHuman()) {
    foreach ($result->deferrals() as $deferral) {
        // $deferral->ticketId、->toolName、->meta —— 拿去给审批人看
    }

    $row->update(['envelope' => $result->resume->toJson()]);
    return;
}
```

答案到达时——可能是几分钟后、在另一个进程里、甚至在一次部署之后：

```php
$final = $agent->resume(
    $row->envelope,                       // JSON、数组或对象都行
    $approvalId,
    ToolResult::success('订单 42 已取消。'),
);
```

对话会从中断的那一点继续，并按各家 provider 自己的协议格式回放。续跑的这一轮同样可以再次延迟，
这时 `$final->resume` 里是新的信封。

### 信封里装了什么，为什么

SDK 在这两次调用之间**不保存任何状态**：信封本身就是状态，而且可序列化。它装着对话记录、
同一轮里**已经完成**的工具结果（provider 会拒绝"一半有答复一半没答复"的助手消息，所以完成的那些
要和待定的一起等）、待定票据，以及已经收到的答案。

以下情况会在任何模型调用之前直接抛 `ResumeException`：票据不存在、票据已被回答过、信封已过期
（`superagent.resume.ttl_seconds`，0 表示不过期）、信封来自另一个 provider。因此队列重复投递或
审批按钮被点两次，都不会让同一个工具执行两遍。

### 从 hook 发起，不必改工具

`PreToolUse` hook 原本只能回答允许、拒绝或"询问"——而"询问"会退回普通流程，因为在一个同步循环里
根本没人可问。现在有了第四种回答，并且工具不会被执行：

```php
HookResult::defer($approvalId, ['requested_by' => 'agent']);
```

*自 v1.2.0 起。*

## Profile 与工具策略 *(v1.2.0)*

`workstation` 是默认档，也是这个 SDK 一直以来的行为：把开发者的机器当作工作区，shell、
文件编辑、git、HTTP 默认全部加载，除非你另行指定。

`embedded` 是把 SDK 嵌进你自己的产品、面向非开发者用户时的档位：**你没有交过去的工具一个都不加载**，
而能碰到机器或网络的工具即便被误交进来也会被拒绝。

```php
use SuperAgent\Agent;

$agent = Agent::embedded([
    'provider' => 'anthropic',
    'tools'    => $myDomainTools,   // 只有你自己的工具
]);
```

profile **只提供默认值**——你显式传入的配置永远优先，两个方向都是。把
`SUPERAGENT_PROFILE=embedded` 或 `superagent.profile` 设上，就是整个进程的默认档。

### 工具策略

`allowed_tools` / `denied_tools` 按工具**名字**管调用；策略则按工具**是什么**来管：它的类别，
以及它是否只读。

```php
$agent = new Agent([
    'provider'    => 'anthropic',
    'tool_policy' => [
        'deny_categories' => ['execution', 'file', 'network'],
        'read_only_only'  => true,     // 拒绝一切会写的工具
        'allow_list'      => null,     // 或者给一份名字白名单
        'deny_list'       => [],
    ],
]);
```

策略会执行**两次**：装配工具列表时一次，每次调用前再一次。第二次才是关键——工具可能在 agent
建好之后才出现（插件、MCP 服务器的工具目录、SDK 升级新增的内置工具），而"这个 agent 不能执行
shell 命令"必须是 agent 自身的属性，而不是"构造参数写得够不够小心"这件事的副产品。

你自己点名、却被策略拒绝的工具，会在构造时抛 `ToolPolicyException`——那是你自己配置里的矛盾，
在最早的时刻暴露出来。加载器自动产出的工具则是被过滤掉。被拒绝的调用会以错误结果返回给模型并
说明是哪条规则拒的，对话不会中断。

`embedded` 档默认套用 `ToolPolicy::HOST_CATEGORIES`。传 `'tool_policy' => false` 可以退出这个默认，
传你自己的规则则是**叠加**在 profile 的底线之上，而不是替换它。

*自 v1.2.0 起。*

## 运行期护栏 *(v0.9.8)*

### 子 agent 深度上限

防递归 `agent` 工具调用。对齐 codex `agents.max_depth`。

```php
use SuperAgent\Swarm\AgentDepthGuard;

// 设置上限（默认 5；环境变量 SUPERAGENT_MAX_AGENT_DEPTH）
AgentDepthGuard::setMax(8);

// spawn 前调用：
AgentDepthGuard::check();                       // 越界抛 AgentDepthExceededException
$childEnv = AgentDepthGuard::forChild();        // 传给 proc_open / Symfony\Process
```

深度通过 `SUPERAGENT_AGENT_DEPTH` 环境变量在子进程间传递。

### 令牌桶限速

DeepSeek-TUI 同款（8 RPS、16 burst）：

```php
use SuperAgent\Providers\Transport\TokenBucket;

$bucket = new TokenBucket(ratePerSecond: 8.0, burst: 16);

$bucket->consume();          // 阻塞至有容量
if (! $bucket->tryConsume()) { /* 跳过 / 入队 */ }
```

进程内精度。跨进程限速由宿主负责（Redis-backed Guzzle middleware）。

### 临时分支会话（`/side` 语义）

```php
use SuperAgent\Conversation\Fork;

$fork = Fork::from($parentMessages);
$fork->extend(new UserMessage('试试另一种思路'),
              $sideAssistantReply);

// 丢弃或选择性回带：
$parentNext = $fork->discard();          // 完全丢弃
$parentNext = $fork->promote(2);         // 只带回第 2 条
$parentNext = $fork->promoteAll();       // 全部带回
```

### Ad-hoc 内存注入

```php
use SuperAgent\Memory\AdHocMemoryProvider;

$adhoc = new AdHocMemoryProvider();
$adhoc->push('CI 主分支当前红色', ttlSeconds: 1800, untrusted: true);
$adhoc->push('必须输出 JSON', ttlSeconds: 0, untrusted: false);  // 永驻 + 信任

$memoryManager->setExternalProvider($adhoc);
// 下一轮通过 onTurnStart() 看到这两条；ad-hoc 是 push-only —— search() 返回 []。
// 与 BuiltinMemoryProvider 组合使用，不要替换。
```



---

## 伴生工具（jcode 风格）

借鉴 [jcode](https://github.com/1jehuang/jcode) 的五个增量原语。每一个都是可选启用，宿主未接线时自动降级为 no-op。

### `agent_grep` —— 带封闭符号注入的 token 感知 grep

`grep` 工具（与 ripgrep 字节级兼容）的兄弟。同一套参数，外加按命中注入的封闭符号元数据（PHP / JS / TS / Python / Go），并按会话做"已见块"截断，避免模型连续三轮重读同一段代码。

```php
$agent->loadTools(['grep', 'agent_grep']);   // 两个都注册，调用时按需选

// 默认：基于正则的提取器（零依赖、约 95% 准确率）
$agent->run('找出 MyClass::handle 的所有调用方，告诉我它们各自处于哪个方法里');
```

封闭符号提取通过 `Tools\Builtin\Symbols\SymbolExtractor` SPI 可插拔：

```php
use SuperAgent\Tools\Builtin\AgentGrepTool;
use SuperAgent\Tools\Builtin\Symbols\CompositeSymbolExtractor;
use SuperAgent\Tools\Builtin\Symbols\TreeSitterSymbolExtractor;
use SuperAgent\Tools\Builtin\Symbols\RegexSymbolExtractor;

$agent->registerTool(new AgentGrepTool(symbolExtractor: new CompositeSymbolExtractor([
    new TreeSitterSymbolExtractor(),     // shell 调用 `tree-sitter` CLI；约 15 种语法
    new RegexSymbolExtractor(),          // 纯 PHP 兜底，必然可用
])));
```

`tree-sitter` 会自动从 `$PATH` 探测（也可通过 `SUPERAGENT_TREE_SITTER_BIN` 或构造参数覆盖）。二进制缺失 / 语法不支持 / 调用失败时优雅降级为"我不支持"，绝不抛异常。

### `FileLedger` —— Swarm 内跨 agent 编辑通知

agent A 编辑了 agent B 已经读过的文件；B 收件箱里就会收到一条 `FileShiftedEvent`。懒挂载到 `WorktreeManager::fileLedger()`，由记录读写的工具自行选择启用；默认 emitter 为 no-op，原有 swarm 字节级兼容。

```php
$ledger = $worktreeManager->fileLedger();
$ledger->setEmitter(function (FileShiftedEvent $event, string $toAgent) {
    // event = {path, byAgent, at, summary, shaBefore, shaAfter}
    $mailbox->push($toAgent, $event);
});

$ledger->recordRead($agentB, '/abs/file.php');
$ledger->recordWrite($agentA, '/abs/file.php', shaBefore: '...', shaAfter: '...', summary: '修了 null 守卫');
// → emitter 触发，toAgent=$agentB
```

### `AmbientWorker` —— 后台记忆维护，成本独立计账

长生命周期低优先级 worker，按 tick 跑记忆去重 + 失效扫描。每轮 tick 内部强制 budget，不会阻塞超过几秒。Token 成本通过回调标记 `usage_source: 'ambient'`，仪表板可以把"用户面"和"后台"开销分开看。

```php
$worker = new AmbientWorker(
    memoryProvider: $memProvider,
    usageReporter:  fn(Usage $u) => $costMeter->record($u, source: 'ambient'),
    passBudgetSeconds: 3,
);

while ($host->running()) {
    $worker->tick();          // 在 cron / swoole / react / 普通 while sleep 里调
    sleep(60);
}
```

### 原生浏览器桥接（Firefox / Chromium）

WebExtension Native Messaging —— 4 字节小端长度前缀的 JSON 帧 —— 让 agent 不用 Selenium / Playwright 就能驱动真实浏览器。每个工具实例一个 launcher 子进程；能力面收得很紧（无 tab 管理 / cookies / extension API）。

```php
$agent->registerTool(new FirefoxBridgeTool());

$agent->run('打开 https://example.com，截图，点 "Sign in" 链接，再截一张图');
```

Launcher 路径来自 `SUPERAGENT_BROWSER_BRIDGE_PATH`（或构造参数 `launcherArgv`）。`Tools\Browser\FirefoxBridge::class` 的类注释里有完整的 WebExtension + Native Messaging manifest 配置说明。

### 可插拔嵌入 —— `Memory\Embeddings\*`

`EmbeddingProvider` 接口（批量 shape、`dimensions()`、`fingerprint()`）。三个参考实现：

| 类 | 适合谁 |
|---|---|
| `OllamaEmbeddingProvider` | 本机已有 Ollama 的开发者 —— 调用 `/api/embeddings`，默认 `nomic-embed-text`（768 维） |
| `OnnxEmbeddingProvider` | 进程内推理 —— 需要 `ext-onnxruntime` 或 `ankane/onnxruntime` 加模型文件 |
| `NullEmbeddingProvider` | 测试 / 开发 —— 返回 `[]`；下游退化为关键词打分 |
| `CallableEmbeddingProvider` | 适配已有的 `fn(array): array` 或老 `fn(string): array<float>` 闭包 |

无缝接入升级后的 `SemanticSkillRouter`：

```php
use SuperAgent\Skills\SemanticSkillRouter;
use SuperAgent\Memory\Embeddings\OllamaEmbeddingProvider;

$router = new SemanticSkillRouter(
    embedder: new OllamaEmbeddingProvider(),    // 或任意 EmbeddingProvider
    topK: 5,
);
// 没传 embedder 时退化为关键词重叠打分；向量缓存按 skill 内容哈希取键。
```

### `superagent resume` —— 跨 harness 会话续接

无缝把 Claude Code 或 Codex CLI 的会话接到 SuperAgent，不丢上下文。

```bash
superagent resume list  --from claude
superagent resume show  --from claude --session 8e2c-...
superagent resume load  --from claude --session 8e2c-... \
  | superagent chat --provider kimi --resume-stdin
```

`--from` 接受 `claude` / `claude-code` / `cc` / `codex`。底层是 `Conversation\HarnessImporter` 接口 + 各 harness 的 importer（`ClaudeCodeImporter` 读 `~/.claude/projects/<hash>/<uuid>.jsonl`；`CodexImporter` 读 `~/.codex/sessions/**/*.jsonl`），把内部 `Message[]` 喂给已有的 `Conversation\Transcoder`，wire family 透明切换。

*v0.9.7 起*

---

## Agent 循环

`Agent::run($prompt, $options)` 跑完整的轮次循环直到模型不再发 `tool_use` 块。每轮的成本、usage、消息都流进 `AgentResult`。

```php
$result = $agent->run('...', [
    'model'             => 'claude-sonnet-5-5',           // 单次调用覆盖
    'max_tokens'        => 8192,
    'temperature'       => 0.3,
    'response_format'   => ['type' => 'json_schema', 'json_schema' => [...]],
    'idempotency_key'   => 'job-42:turn-7',               // v0.9.1 起
    'system_prompt'     => '你是一个精确的分析师。',
]);

echo $result->text();
$result->turns();          // 轮次计数
$result->totalUsage();     // Usage{inputTokens, outputTokens, cache*}
$result->totalCostUsd;     // float，跨所有轮次
$result->idempotencyKey;   // 用于 usage-log 去重的透传 key（v0.9.1 起）
```

### 预算 + 轮次上限

```php
$agent = (new Agent(['provider' => 'openai']))
    ->withMaxTurns(50)
    ->withMaxBudget(5.00);            // USD —— 硬上限；循环中超出会终止
```

### 流式输出

```php
foreach ($agent->stream('...') as $assistantMessage) {
    echo $assistantMessage->text();
}
```

机器可读的事件流（给 IDE / CI 消费者用的 JSON / NDJSON）见 [Wire Protocol](#wire-protocol) 小节。

### Auto-mode（任务检测）

```php
new Agent([
    'provider'  => 'anthropic',
    'auto_mode' => true,               // 委派给 TaskAnalyzer 挑 model + 工具
]);
```

### Squad 模式 — 自适应跨模型小队 *(v0.9.9)*

Auto 模式只决定"单 agent 还是多 agent"。**Squad 模式**更进一步：当 prompt 可分解为 2+ 个跨难度档的子任务时，每个子任务派发给最适配的模型 — TRIVIAL 走 Haiku，MODERATE 走 Sonnet，HARD/EXPERT 走 DeepSeek-Pro / Opus。**没有主控 agent** — 工作流定义本身就是编排器，每个步骤都是对等节点。Human-in-the-Loop 卡点以 `ApprovalStep` 形式内嵌在流程里。

```php
use SuperAgent\Squad\{TaskDecomposer, PeerOrchestrator, SquadCheckpointStore};

$subTasks = (new TaskDecomposer())->decompose(
    "1. 调研认证模块\n".
    "2. 设计迁移方案（敲定方案需要人工审核）\n".
    "3. 实现 OAuth2"
);

$orchestrator = new PeerOrchestrator(
    agentDispatcher: $myDispatcher,                          // (SquadDispatchRequest $r) => string|array
    checkpointStore: new SquadCheckpointStore('/tmp/cp'),    // 每步崩溃可恢复
    output: $consoleOutput,                                  // 实时输出步骤事件
    maxCostUsd: 5.00,                                        // 达到 80% 预算时自动降档
);

$result = $orchestrator->run('refactor-2026-05', $subTasks);
```

主从模式给不了你的东西：

- **跨模型**：每个子任务通过 `ModelTierMap` 选自己的 (provider, model)。默认就是跨厂商（Anthropic + DeepSeek + …），HARD 子任务不会因为同组里有 EASY 同伴就被迫支付 Opus 价格。
- **稳定的角色会话 ID**：`squad:{squadId}:role:{roleName}` 跨 resume 复用 — provider 的 prompt-cache 前缀保留，重跑第 N 步不需要再喂上下文。
- **跳过 + 重跑**：`SquadResumeManager` 把已完成步骤的输出回灌，并通过 BFS 只让依赖被重跑步骤的下游失效。
- **并行组**：含有 `同时 / in parallel` 的 prompt 会按 `和 / and` 拆分，同组对等节点用单个 `ParallelStep` 并发执行。
- **成本降档**：到 `maxCostUsd` 的 80%，剩余步骤自动降一档（EXPERT → HARD → MODERATE → …）。
- **Provider 回退梯**：某档主 provider 没注册时，`ModelTierMap::resolve()` 先往下找便宜的，再往上找更强的。
- **从 auto 自动触发**：`AutoModeAgent` 在分解后跨档数 ≥ 2 时自动进入 squad。强制启用：`superagent auto "<task>" --squad`；强制关闭：`--no-squad`。
- **对等 agent 间通信**：通过 `PeerMailbox` 直接对话（`tell` / `broadcast` / `ask`），没有主控 agent 转述。`PeerAsk` 用对方的稳定 session 派一次性 turn，prompt cache 保留。只读的 `PeerAsk` / `PeerSend` / `PeerInbox` 工具让 agent 在自己的 tool loop 里向同伴提问。

CLI：
```bash
superagent auto "<task>" --squad --max-cost 5.00 --verbose
```

配置（`config/superagent.php`）：
```php
'squad' => [
    'prefer_squad'   => true,
    'max_cost_usd'   => 5.00,
    'checkpoint_dir' => '/var/lib/superagent/squad',
    'tier_map' => [                  // 覆盖任意档，未指定的回退到默认
        'expert' => ['provider' => 'openai', 'model' => 'gpt-6.3-astra'],
    ],
],
```

### YAML 团队库 *(v1.0.1)*

`SquadPlan` 不再需要 PHP 代码定义。放一个 YAML，注册，跑：

```yaml
# resources/squad-teams/code-review-loop.yaml（自带）
name: code-review-loop
description: 写手 + 审查者，反馈注入闭环
tier_map:
  hard:   {provider: anthropic, model: claude-opus-5-5}
  expert: {provider: openai,    model: gpt-6.3-astra}
steps:
  - name: write
    difficulty: hard
    prompt: "{{task}}"
  - name: review
    difficulty: expert
    depends_on: [write]
    prompt: "待审查产物：\n{{steps.write.output}}"
    pause_after: true                # 可选的 HITL 审批门
loops:
  - writer: write
    reviewer: review
    feedback_key: review.feedback
    max_retries: 3
```

```php
use SuperAgent\Squad\TeamRegistry;

$plan = (new TeamRegistry())->require('code-review-loop');
$result = $orchestrator->run('refactor-2026-05', $plan->subTasks, /* … */);
```

**21 个生产级团队随 `resources/squad-teams/` 一起发布**：工程类（`code-review-loop` / `code-bug-triage` / `code-test-driven` / `code-security-audit` / `code-perf-optimize` …）、架构类（`arch-from-scratch` / `arch-decision-record` / `arch-migration-plan`）、QA/SRE（`qa-ship-gate` / `qa-multi-model-council` / `qa-incident-response`）、产品（`product-strategy-trio` / `product-discovery-pair`）、文档（`docs-tech-pipeline` / `docs-api-spec-pipeline`）、数据（`data-research-trio` / `data-anomaly-detector`）、运营/增长（`release-coordination` / `growth-hypothesis-test`）。

**三层覆盖**：host 调 `addDirectory('/path/to/host-teams')` 在自带库之上叠加额外 YAML，或者 `register($name, $plan)` 编程式覆盖。后注册的目录覆盖先注册的；运行时注册覆盖目录中的同名条目。复用 `ModelCatalog` 的同一模式。

**反馈循环执行器**：`Squad\ReviewerLoopRunner` 包装任意 `agentDispatcher` callable。审查者首个非空行不以 `APPROVED`（不区分大小写）开头时，runner 把审查者反馈拼到 writer prompt 前面重发。批准或达到 `max_retries` 后退出。

### 跨模式协同 *(v1.0.1)*

`auto / smart / squad` 现在可以组合、嵌套、互相切换 —— 三模式共用同一个 `ModeContext`。squad 的某一步可以声明 `mode: smart` 递归到 smart 编排；smart 的某个子任务可以落到一整个 squad；squad 的 reviewer 用尽 `max_retries` 时会自动升级到 `smart`。黑板读取、cost-ledger 累加、prompt-cache session id —— 每一层共享同一个对象，没有子层孤岛。

```yaml
steps:
  - name: research
    mode: smart                      # 递归：smart 内部分解 + 路由
    prompt: "调研 {{task}}"

  - name: implement
    mode: squad
    team: code-review-loop           # 该步引用自带团队
    prompt: "基于 {{steps.research.output}} 构建"

  - name: stress-test
    mode_chain: [single, smart, squad]   # 失败升级链
    fail_criteria: "REJECTED|error"
    prompt: "对构建结果做压力测试"
```

`ModeContext` 贯穿每一层递归：

```php
use SuperAgent\Modes\{ModeContext, ModeRouter, CrossModePolicy};

$ctx = ModeContext::root('squad', policy: new CrossModePolicy(
    maxDepth: 4,
    budgetCapUsd: 5.00,
    autoEscalateOnFailure: true,
    escalateTo: 'smart',
));

$router = new ModeRouter();
$router->register(new AutoModeAdapter($autoModeAgent));
$router->register(new SmartModeAdapter($smartOrchestrator));
$router->register(new SquadModeAdapter());

$result = $router->dispatch('squad', $task, $ctx);
// $ctx->costLedger->total()  → 每一次 leaf dispatch 求和
// $ctx->costLedger->byMode() → {squad: 0.31, smart: 0.18, auto: 0.02}
// $ctx->blackboard->entries() → 全部 claim / evidence / risk / decision
```

**松耦合 SPI**：
- `Squad\SquadDispatcherRegistry::set($dispatcher)` —— host 注入默认 squad 派发器（如 CLI-aware 的版本）
- `Modes\ModeRouterRegistry::set($router)` —— host 注入默认跨模式路由器（如能识别 `cli:claude_cli` 等 leaf tag 的版本）

两者都是类级静态槽。SDK 任何路径在用 fallback 之前都会先查这两个槽。SDK 自己永远不调用 `set()` —— 槽位保留给 host。

### Gemini thinking / grounding *(v1.0.5)*

`gemini-4-hydrogen`（provider 默认，也是 `gemini` 别名落点）、`gemini-4-neon`、`gemini-4-carbon`、`gemini-3.8-flash`、`gemini-3.6-flash` 与 `gemini-3.5-flash-lite` 是一等公民 catalog 条目，另有仍在服务的 `gemini-3.1-pro-preview`、`gemini-3.1-flash-lite` 与 `gemini-3-flash-preview`。

```php
$agent = new Agent([
    'provider' => 'gemini',
    'model'    => 'gemini-4-hydrogen',
    'options'  => [
        'thinking'      => \SuperAgent\Thinking\ThinkingConfig::adaptive(),   // → thinkingLevel: HIGH
        'grounding'     => true,                                              // → tools[].googleSearch
        'url_context'   => true,                                              // → tools[].urlContext
    ],
]);
```

`AssistantMessage::$metadata['grounding_sources']` 携带每条 Google Search 引用 `[{uri, title}, ...]`；`parts[].thought`（Gemini 3.x 思考片段）现在作为 `ContentBlock::thinking()` 输出；`usageMetadata.thoughtsTokenCount` 合并进 `Usage::$outputTokens`。

### 语义循环检测 *(v1.0.5)*

`Guardrails\LoopDetector` 已经能抓住 hash 级别的重复（5 次相同工具调用、10 字符的"念经"、15 次调用窗口里 8 次 file-read 等）。新的 `Guardrails\LlmLoopChecker` 在第 30 轮之后用 Flash 模型补充一道**语义**循环检查 —— 抓住 hash 漏掉的"模型把同一个计划换十种说法但不动手"模式。Prompt 是 gemini-cli `LOOP_DETECTION_SYSTEM_PROMPT` 原样移植；检查间隔随信心动态调整（5–15 轮）。

```php
$flash = new GeminiProvider(['model' => 'gemini-3.8-flash', 'api_key' => env('GEMINI_API_KEY')]);
$checker = new LlmLoopChecker($flash);
foreach ($turns as $i => $turn) {
    if ($v = $checker->turnStarted($i, $conversationHistory, $originalPrompt)) {
        // $v->type === LoopType::LlmDetected；停止并上报给用户
    }
}
```

### 6 个 opencode 模式移植 *(v1.0.5)*

每个都填补了相对于生产级 coding agent 的一项空缺；全部 opt-in，全部有测试。

| 模块                                | 作用                                                                                                                                                                                                                                                |
|-------------------------------------|----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| `Permissions\BashArity`             | 110+ CLI arity 字典（git→2、`docker compose`→3、`terraform workspace`→3、`vault kv`→3，…）。`BashCommandClassifier::extractPrefix()` 用最长前缀匹配，让权限规则匹配到对的粒度。                                                                |
| `Context\Strategies\ConversationCompressor::getStructuredSummaryPrompt()` | 7 段 Markdown 模板（Goal / Constraints / Progress·Done·InProgress·Blocked / Decisions / Next Steps / Critical Context / Relevant Files）。通过 `options: ['summary_prompt' => 'structured']` 启用。 |
| `Format\` 命名空间                  | 26 个自动 formatter（gofmt、prettier、biome、ruff、rustfmt、**pint**、rubocop、shfmt、clang-format、terraform fmt，…）。`(new FormatterRunner())->formatFile($path, $worktree)` 在编辑后跑所有可用 formatter。                                |
| `LSP\` 命名空间                     | 真正的 stdio JSON-RPC LSP 客户端（之前是 `'simulated'` 占位符）。9 个 server：phpactor/intelephense、gopls、rust-analyzer、pyright、typescript-language-server、clangd、bash-language-server、zls。`LSPTool` 暴露 `diagnostics`/`hover`/`definition`/`touch`。 |
| `ACP\` 命名空间                     | Agent Client Protocol v1 server。说 ACP 的编辑器（Zed、Neovim Codecompanion，…）可直接接入 SuperAgent。`(new Server($handler))->serve()` 阻塞在 stdio 上。                                                                                            |
| `Skills\SkillManager::discoverExternalSkills()` | 从 cwd 向上一直到 worktree root，每一级都扫描 `.claude/skills/**/SKILL.md` 和 `.agents/skills/**/SKILL.md`；到 root 还扫 `skills/**/SKILL.md` / `skill/**/SKILL.md`。文件必须严格命名为 `SKILL.md`。            |

### Chrome Trace Event 时间线 *(v1.0.6)*

每个长跑编排（debate、red-team、错误恢复、cost-autopilot、并行 agent）现在都向一个无锁 ring buffer 推 `TraceEvent`。触发点（出错、snapshot 工具调用、协议结束）将 ring 落盘到 `.json` 文件，可在 `chrome://tracing` 或 `ui.perfetto.dev` 中打开。

```php
use SuperAgent\Tracing\TraceCollector;

$end = TraceCollector::getInstance()->span('llm.dispatch', 'llm', 'session:abc');
$result = $provider->call(...);
$end(['model' => $result->model, 'cost_usd' => $result->cost]);

// 在触发点 —— 错误、debate 结束、agent 自我快照等：
$path = TraceCollector::getInstance()->dump(trigger: 'manual', reason: 'inspect after demo');
// → /tmp/superagent-traces/trace_superagent_{session}_{ts}_manual.json
```

已接入的发射点：`Debate\DebateOrchestrator`（`debate.start` / `debate.rounds` / `debate.round_N` / `debate.judge` / `debate.total` 加上 `redteam.*` / `ensemble.*`）、`ErrorRecovery\ErrorRecoveryManager`（不可恢复 / 重试耗尽时自动 dump 最近 N 条事件）、`CostAutopilot\CostAutopilot`（`budget.spend` counter + `budget.tier_change` instant）、`Console\Output\ParallelAgentDisplay::exportPerfettoJson()`（整个 team 的一次性快照）。环境变量：`SUPERAGENT_TRACE_ENABLED=false` 关闭、`SUPERAGENT_TRACE_PATH=…` 改路径。

agent 自己也可以调用 `snapshot('about to git reset', tag: 'pre_destructive')`（新 `SnapshotTool`）—— 纯观测，`isReadOnly === true`。

### Pi 对齐的 JSON Event Stream *(v1.0.6)*

借鉴 [pi 的 JSON Event Stream Mode](https://pi.dev/docs/latest/json) 的 18 类规范 session 事件，SuperAgent 的 session 可被任意 pi 兼容查看器回放。

```php
use SuperAgent\Tracing\PiEventStream;
use SuperAgent\Tracing\PiEventStreamWriter;

PiEventStream::subscribe(new PiEventStreamWriter('/path/to/session.events.jsonl'));

PiEventStream::emit(PiEventStream::AGENT_START, ['sessionId' => 's-1']);
PiEventStream::emit(PiEventStream::TURN_START, ['turnId' => 't-1', 'sessionId' => 's-1', 'model' => 'claude-opus-4-7']);
// ...
PiEventStream::emit(PiEventStream::AGENT_END, ['sessionId' => 's-1']);
```

事件类型：`session` / `agent_start` / `agent_end` / `turn_start` / `turn_end` / `message_start` / `message_update` / `message_end` / `tool_execution_start` / `tool_execution_update` / `tool_execution_end` / `queue_update` / `compaction_start` / `compaction_end` / `auto_retry_start` / `auto_retry_end` / `model_change` / `thinking_level_change`。SuperAgent 旧事件名通过 `PiEventStream::translateLegacy()` 反查到新名字。

### 回合内 steer + follow-up 队列 *(v1.0.6)*

借鉴 pi 的回合内纠偏（不打断当前 turn）+ 当前 turn 结束后排队的 follow-up。运维（或宿主 RPC handler）可以在不丢工具状态的情况下纠正一个正在跑的 agent。

```php
// agent 还在 mid-turn 的时候，从另一个事件处理器：
$agent->steer('停一下，bug 在 src/Auth/Session.php，不在 src/Auth/Login.php');
// QueryEngine 下一次迭代会 drain 队列，把 steer 作为一个合成 user message 前置进去。

// 或者排个 follow-up，等当前 turn 跑完后再发：
$agent->followUp('跑完之后再帮我跑 tests/Unit/Auth/ 下的测试');
```

ACP 侧同样支持：说协议的编辑器发送 `session/steer` / `session/follow_up` JSON-RPC（常量 `Protocol::METHOD_SESSION_STEER` / `METHOD_SESSION_FOLLOW_UP`）。`Handler` 接口新增 `steer($params)` / `followUp($params)`；`DefaultHandler` 提供 `drainSteer($sessionId)` / `drainFollowUp($sessionId)`，host 在 `promptFn` 的安全 checkpoint 消费。

### RTK 结构化输出压缩 *(v1.0.6)*

`git diff` / `grep -rn` / `find` / `ls -R` / `tree` 的输出在 coding session 里占很大 token —— 一般占每 turn 输入预算的 30-50 %，其中大量是装饰性噪音。`Tools\Compression\RtkPipeline`（借鉴 9Router + claude-octopus）以"对模型无损"的方式压缩它们：路径、行号、diff hunk 原样保留；装饰性噪音被丢弃。已接入 `QueryEngine` —— 每个非错误工具结果都过一遍。

| 工具 | 典型节省 | 保留内容 |
|------|----------|----------|
| `git diff` | 40-65 % | `diff --git`、`--- a/`、`+++ b/`、`@@` hunk、所有 `+`/`-` 行、文件模式 marker |
| `grep` / `rg` | 30-50 % | `file:line:match` 规范命中；重复路径压成缩进 |
| `find` | 25-40 % | 叶子文件名；折叠重复目录前缀 |
| `ls -R`、`tree` | 20-35 % | 结构符 (`├─` / `└─` / `│`)；丢字节 / size 注解 |

按调用关闭：`options: ['disable_rtk_compression' => true]`。统计：`$pipeline->stats()`（`bytes_in` / `bytes_out` / `saved_bytes` / `ratio`）。

### 跨厂商工具 schema 可移植性 *(v1.0.6)*

Anthropic、OpenAI、Gemini 各自接受 JSON Schema 的子集略有不同（Gemini 拒绝 `$ref` / `$defs` / 顶层 `oneOf`；OpenAI 严格模式比非严格更严，等等）。`Tools\Schema\Schema` 让你只声明一次（带 intent 标记）；`ProviderNormalizer` 按厂商改写。

```php
use SuperAgent\Tools\Schema\Schema;
use SuperAgent\Tools\Schema\ProviderNormalizer;

$inputSchema = Schema::object([
    'mode' => Schema::stringEnum(['read', 'write', 'delete']),
    'path' => Schema::string('绝对路径'),
], required: ['mode', 'path']);

// 在 tool 的 inputSchema() 里，发送前按 provider 改写：
$anthropic = ProviderNormalizer::forAnthropic($inputSchema);
$openai    = ProviderNormalizer::forOpenAI($inputSchema);
$gemini    = ProviderNormalizer::forGemini($inputSchema);
// → Gemini 版本：`oneOf` 被压成 `enum`、`$ref`/`$defs` 被剥掉、不支持的 `format` 被删。
```

跨厂商合规由 `tests/Tools/Schema/CrossProviderComplianceTest.php` 验证 —— 每种带标记的形状都过三种 normaliser，并断言每个输出都通过对应厂商的接受规则。

### Kimi（Moonshot）兼容性加固 *(v1.0.10)*

通过将 SuperAgent 的 Kimi 路径与 MoonshotAI 官方 [`kimi-code`](https://github.com/MoonshotAI/kimi-code) 客户端（`packages/kosong`、`packages/oauth`）逐项对照得出。与上面那个需手动调用的 `ProviderNormalizer` 不同，以下改动在发送时自动生效：

- **每次请求都为 Moonshot 校验器规范化工具 schema。** `Format\JsonSchemaNormalizer` 内联本地 `$ref` / `$defs`，并给缺少 `type` 的属性补上类型 —— 即 Moonshot 会拒绝的、常见的 enum-only MCP 形状 —— 让 MCP / Skill / Agent 工具完整抵达 Kimi。其中内联 `$ref` 的一步还作为 `ChatCompletionsProvider::normalizeToolSchema()` 钩子暴露，任何严格后端都可按需启用。
- **流式请求开启 usage。** 现在每个流式 chat-completions 请求都发送 `stream_options: {include_usage: true}`。不带它，遵循 OpenAI 规范的服务端（含 Kimi）将**完全不返回** usage 块 —— 静默把 token / 成本 / 缓存统计清零。所有 OpenAI 兼容 provider 都受益。
- **`max_completion_tokens`。** Kimi reasoning 模型的补全预算与隐藏的 `reasoning_content` 通道共享；现在把上限放到 `max_completion_tokens`，避免小值把答案饿成空的 `200`。
- **`reasoning_content` 多轮回传。** Kimi 把上一轮推理在多轮历史中重放（与 DeepSeek 路径共享），让"思考 → 工具调用 → 再思考"保持连贯。
- **按模型发现能力。** `ModelCatalogRefresher` 把 Moonshot 的 `supports_reasoning` / `image_in` / `video_in` / `tool_use`（以及 OpenRouter 的 `supported_parameters`）从 `/models` 映射进 `CapabilityRouter` 的能力表。
- **Agent Swarm 改为按需开启。** 除非设置 `SUPERAGENT_KIMI_SWARM_ENABLED`，否则 `kimi_swarm` 返回可操作的报错 —— `kimi-code` 根本没有 swarm REST 端点（其并行靠本地 `coder` / `explore` / `plan` 子 agent）。REST 管线及其 wire 契约测试予以保留，待 Moonshot 公布规范。

测试：`tests/Unit/Format/JsonSchemaNormalizerTest.php`、`tests/Unit/Providers/KimiProviderTest.php`、`tests/Unit/Providers/ChatCompletionsSseParserTest.php`。

### Session 分支 —— pi `/tree` fork *(v1.0.6)*

pi 把 session 模型化为 append-only 树而不是单线。SuperAgent 现在镜像 `/tree`：

```php
use SuperAgent\Session\SessionManager;

$newBranchId = $sessionManager->fork(
    sourceSessionId: 's-current',
    forkAtIndex: 12,
    summaryFn: function(array $abandoned) use ($llm) {
        return $llm->summarize($abandoned);   // 一行摘要存在源 session 上
    },
    displayName: 'try-event-sourcing-instead',
);
```

`Conversation\BranchManager` 提供纯树代数（无 I/O、无 LLM）—— `leaves()`、`ancestry($id)`、`findCommonAncestor($a, $b)`、`collectBranch($leaf, $ancestor)`、`makeBranchSummaryEntry()`。`Conversation\Importers\PiImporter` 把已有的 pi session（`~/.pi/agent/sessions/`）回放到 SuperAgent 的 wire format。

### Squad 共识门 —— N-of-M 并行投票 *(v1.0.6)*

现有的 `reviewer_loop` 是串行单否决门（一个 reviewer 同意 → 通过）。`Squad\ConsensusGate`（借鉴 claude-octopus）是并行 N-of-M 门：M 个同行并行投票，≥N 同意才放行。

```yaml
- kind: consensus_gate
  name: ship-decision
  depends_on: [synthesize]
  params:
    n: 3
    m: 4
    voters:
      - role: qa-bach
      - role: security-schneier
      - role: cto-vogels
      - role: ceo-bezos
  prompt: |
    审核改动，用一行回答：
    VERDICT: APPROVE | REJECT | ABSTAIN
    后接一段理由。
```

Tally 返回 `{verdict, passed, counts, per_voter}`；下游步骤按 `passed` 分支。

### Qwen 3.7 Max + Anthropic 协议直插 *(v1.0.6)*

Qwen 3.7 Max（2026-05-21 发布）原生支持 **Anthropic API 协议** —— `/v1/messages` 在 wire 上与 Anthropic 字节兼容，所以 Claude Code 形态的客户端可以直接指到 DashScope，把 Qwen 当 Claude 来用。

```php
// Anthropic 形态请求直插 Qwen：
$agent = new Agent([
    'provider' => 'qwen-anthropic',
    'api_key'  => env('DASHSCOPE_API_KEY'),
    'model'    => 'qwen3.7-max',          // 1M ctx、$2.50 / $7.50 每 1M token
]);

// 或者继续走 OpenAI-compat 路径，但用新的默认模型：
$agent = new Agent(['provider' => 'qwen']);   // → 默认 qwen3.7-max
```

> **TODO：**DashScope 的 Anthropic 协议端点 URL 英文文档暂未公布；默认 `dashscope.aliyuncs.com/anthropic-mode/v1` 是基于现有 OpenAI-compat 形态的合理猜测。请在阿里官方公布前用 `base_url` 覆盖。

### Recipe 食谱本 *(v1.0.6)*

针对高层子系统的、可复制粘贴运行的小食谱在 [`docs/cookbook/`](docs/cookbook/) 下：

- [`01-debate-protocol.md`](docs/cookbook/01-debate-protocol.md) — proposer / critic / judge 结构化辩论
- [`02-redteam-attack.md`](docs/cookbook/02-redteam-attack.md) — builder / attacker / reviewer 对抗模式
- [`03-cost-autopilot.md`](docs/cookbook/03-cost-autopilot.md) — 预算驱动的模型分级（Opus → Sonnet → Haiku 级联）
- [`04-cost-prediction.md`](docs/cookbook/04-cost-prediction.md) — KNN 前瞻式花费预测
- [`05-adaptive-feedback.md`](docs/cookbook/05-adaptive-feedback.md) — 纠正被提升为自动应用的模式

### 幂等性

```php
$result = $agent->run($prompt, ['idempotency_key' => $queueJobId . ':' . $turnNumber]);
// $result->idempotencyKey 截断到 80 字符；surface 在 AgentResult 上
// 写 ai_usage_logs 的 host 可以用它去重。
```

*v0.9.1 起*

---

## 工具与多 Agent

工具是 `SuperAgent\Tools\Tool` 的子类。内置工具 —— read / write / edit / bash / glob / grep / search / fetch —— 默认自动加载。自定义工具通过 `$agent->registerTool(new MyTool())` 注册。

```php
$agent = (new Agent(['provider' => 'anthropic']))
    ->loadTools(['read', 'write', 'bash'])
    ->registerTool(new MyDomainTool());

$result = $agent->run('按 ./plan.md 的重构计划执行');
```

### 多 agent 编排（`AgentTool`）

在一条 assistant 消息里发多个 `agent` tool_use 块，子 agent 会并行派发：

```php
$agent->registerTool(new AgentTool());

$result = $agent->run(<<<PROMPT
并行做这三项调研：
1. 读 CHANGELOG.md，总结最近三个 release
2. 读 composer.json，列出所有 runtime 依赖
3. 在 src/ 里 grep TODO 注释
然后把三份报告汇总。
PROMPT);
```

每个子 agent 跑在自己的 PHP 进程里（通过 `ProcessBackend`）；一个子的阻塞 I/O 不会阻塞兄弟。`proc_open` 被禁用时回退到 fiber。

#### 产出证据

每个 `AgentTool` 结果都带子 agent 实际做了什么的硬证据 —— 而不只是 `success: true`：

```php
[
    'status'              => 'completed',          // 或 'completed_empty' / 'async_launched'
    'filesWritten'        => ['/abs/path/a.md'],   // 去重的绝对路径
    'toolCallsByName'     => ['Read' => 3, 'Write' => 1],
    'totalToolUseCount'   => 4,                    // 观测到的，而不是自报的 turn 数
    'productivityWarning' => null,                 // 或 advisory 字符串（CJK 本地化 —— v0.9.1 起）
    'outputWarnings'      => [],                   // v0.9.1 起 —— 文件系统审计结果
]
```

`completed_empty` —— 观察到零次工具调用。重新派发或换更强的模型。
`completed` + 非空 `productivityWarning` —— 子 agent 调用了工具但没写文件（咨询类子任务经常这样；看文本是否已经有答案）。

*产出埋点 v0.8.9 起。CJK 本地化 + 文件系统审计 v0.9.1 起。*

#### 输出目录审计 + guard 注入

传 `output_subdir` 同时开启 (a) CJK 感知的 guard block 注入到子 agent prompt，和 (b) 退出后的文件系统扫描：

```php
$agent->run('...', [
    'output_subdir' => '/abs/path/to/reports/analyst-1',
]);
// 审计捕捉：
//   - 非白名单扩展名（默认 .md / .csv / .png）
//   - consolidator 保留文件名（summary.md / 摘要.md / mindmap.md / ...）
//   - 同级角色子目录（ceo / cfo / cto / marketing / ... 或 kebab-case 角色 slug）
// 通过 AgentOutputAuditor 构造函数可配置。永远不改磁盘。
```

*v0.9.1 起*

### Provider 原生工具

任何主脑都能把下面这些当普通工具调用 —— 不用切 provider。

**Moonshot 服务端托管 builtin**（服务端执行，结果内联在 assistant 回复里）：

| 工具 | 属性 | 起始 |
|---|---|---|
| `KimiMoonshotWebSearchTool`（`$web_search`）| network | v0.9.0 |
| `KimiMoonshotWebFetchTool`（`$web_fetch`）| network | v0.9.1 |
| `KimiMoonshotCodeInterpreterTool`（`$code_interpreter`）| network, cost, sensitive | v0.9.1 |

**其他 provider 原生工具族：**
- Kimi —— `KimiFileExtractTool` / `KimiBatchTool` / `KimiSwarmTool` / `KimiMediaUploadTool`
- Qwen —— `dashscope_cache_control` feature
- GLM —— `glm_web_search` / `glm_web_reader` / `glm_ocr` / `glm_asr`
- MiniMax —— `minimax_tts` / `minimax_music` / `minimax_video` / `minimax_image`

---

## Agent 定义（YAML / Markdown）

从 `~/.superagent/agents/`（用户级）和 `<project>/.superagent/agents/`（项目级）自动加载。三种格式：`.yaml` / `.yml` / `.md`。跨格式 `extend:` 继承。

```yaml
# ~/.superagent/agents/reviewer.yaml
name: reviewer
description: 严格代码审查
extend: base-coder              # 可以是 .yaml / .yml / .md
system_prompt: |
  你审查 PR，关注正确性和隐藏状态。
allowed_tools: [read, grep, glob]
disallowed_tools: [write, edit, bash]
model: claude-sonnet-5-5
```

```markdown
<!-- ~/.superagent/agents/analyst.md -->
---
name: analyst
extend: reviewer
model: gpt-6.3-astra
---
你的任务是浮现架构风险。发现用 Markdown 格式输出。
```

工具列表字段（`allowed_tools` / `disallowed_tools` / `exclude_tools`）在 `extend:` 链中累加。循环深度受限。

*v0.9.0 起*

---

## Skills

Markdown 驱动的能力，可以全局注册并在任何 agent 运行中引入：

```bash
superagent skills install ./my-skill.md
superagent skills list
superagent skills show review
superagent skills remove review
superagent skills path        # 显示安装目录
```

Skill markdown 支持 frontmatter（`name` / `description` / `allowed_tools` / `system_prompt`）。Skill 运行时继承调用方的 provider。

---

## MCP 集成

### Server 注册

```bash
superagent mcp list
superagent mcp add sqlite stdio uvx --arg mcp-server-sqlite
superagent mcp add brave stdio npx --arg @brave/mcp --env BRAVE_API_KEY=...
superagent mcp remove sqlite
superagent mcp status
superagent mcp path
```

配置原子写入到 `~/.superagent/mcp.json`。

### 需要 OAuth 的 MCP server

```bash
superagent mcp auth <name>          # 跑 RFC 8628 设备码流程
superagent mcp reset-auth <name>    # 清除已存 token
superagent mcp test <name>          # 探测可用性（stdio `command -v` 或 HTTP 可达性）
```

config 里声明 `oauth: {client_id, device_endpoint, token_endpoint}` 的 server 走此流程。*v0.9.0 起。*

### 声明式 catalog + 非破坏性同步

在项目根放一个 catalog 文件：`.mcp-servers/catalog.json`（或 `.mcp-catalog.json`）：

```json
{
  "mcpServers": {
    "sqlite": {"command": "uvx", "args": ["mcp-server-sqlite"]},
    "brave":  {"command": "npx", "args": ["@brave/mcp"], "env": {"BRAVE_API_KEY": "k"}}
  },
  "domains": {
    "baseline": ["sqlite"],
    "all":      ["sqlite", "brave"]
  }
}
```

同步到项目 `.mcp.json`：

```bash
superagent mcp sync                         # 全量
superagent mcp sync --domain=baseline       # 仅 "baseline" 域
superagent mcp sync --servers=sqlite,brave  # 显式子集
superagent mcp sync --dry-run               # 预览，不写盘
```

非破坏契约 —— 磁盘 hash 与渲染后 hash 相同 → `unchanged`；用户已编辑过的文件保持不动并标记 `user-edited`；首次写入或我们上次写的 hash 匹配 → `written`。manifest 在 `<project>/.superagent/mcp-manifest.json`，记录我们写过的每个文件的 sha256，所以陈旧条目自动清理。

*v0.9.1 起*

---

## Wire Protocol

v1 —— 行分隔 JSON（NDJSON），每行一个事件，通过顶层 `wire_version` + `type` 字段自描述。IDE 桥接、CI 集成、结构化日志的基础。

```bash
superagent --output json-stream "总结 src/"
# 产生类似这样的事件：
# {"wire_version":1,"type":"turn.begin","turn_number":1}
# {"wire_version":1,"type":"text.delta","delta":"我先从..."}
# {"wire_version":1,"type":"tool.call","name":"read","input":{"path":"src/"}}
# {"wire_version":1,"type":"turn.end","turn_number":1,"usage":{...}}
```

### Transport（v0.9.1 起）

通过 DSN 选择流的去向：

| DSN | 含义 |
|---|---|
| `stdout`（默认）/ `stderr` | 标准流 |
| `file:///path/to/log.ndjson` | append 模式写文件 |
| `tcp://host:port` | 连接到监听中的 TCP peer |
| `unix:///path/to/sock` | 连接到监听中的 unix socket |
| `listen://tcp/host:port` | 监听 TCP，接受一个 client |
| `listen://unix//path/to/sock` | 监听 unix socket，接受一个 client |

编程使用：

```php
$factory = new SuperAgent\CLI\AgentFactory();
[$emitter, $transport] = $factory->makeWireEmitterForDsn('listen://unix//tmp/agent.sock');

// IDE 插件连接上来，然后：
$agent->run($prompt, ['wire_emitter' => $emitter]);

$transport->close();
```

非阻塞 peer socket 意味着 IDE 掉线不会卡住 agent loop。

*Wire Protocol v1 v0.9.0 起。Socket / TCP / file transport v0.9.1 起。*

---

## 重试、错误与可观测性

### 分层重试

```php
new Agent([
    'provider'               => 'openai',
    'request_max_retries'    => 4,       // HTTP connect / 4xx / 5xx（默认 3）
    'stream_max_retries'     => 5,       // 为 mid-stream resume 预留（Responses API）
    'stream_idle_timeout_ms' => 60_000,  // cURL 在 SSE 上的 low-speed 断流阈值（默认 300 000）
]);
```

带抖动的指数退避（0.9–1.1× 乘数）防止多 worker 并发重试的 thundering herd。`Retry-After` header 精确按服务端给的值（不抖动 —— 服务端最清楚）。

*v0.9.1 起*

### 分类错误

6 个 `ProviderException` 子类，由 `OpenAIErrorClassifier` 根据 response body 的 `error.code` / `error.type` / HTTP 状态派发：

```php
try {
    $agent->run($prompt);
} catch (\SuperAgent\Exceptions\Provider\ContextWindowExceededException $e) {
    // prompt 过长；压缩历史或换模型
} catch (\SuperAgent\Exceptions\Provider\QuotaExceededException $e) {
    // 月额度打满；通知 operator
} catch (\SuperAgent\Exceptions\Provider\UsageNotIncludedException $e) {
    // ChatGPT 套餐不含此模型；升级或切 API key
} catch (\SuperAgent\Exceptions\Provider\CyberPolicyException $e) {
    // 策略拒绝 —— 不要重试
} catch (\SuperAgent\Exceptions\Provider\ServerOverloadedException $e) {
    // 可退避重试；查 $e->retryAfterSeconds
} catch (\SuperAgent\Exceptions\Provider\InvalidPromptException $e) {
    // body 畸形 —— 检查并修复
} catch (\SuperAgent\Exceptions\ProviderException $e) {
    // 兜底基类；上面每个子类都 extend 它
}
```

所有子类都 extend `ProviderException`，所以已有的 `catch (ProviderException)` 调用点保持不变。

*v0.9.1 起*

### 健康检查面板

```bash
superagent health                # 对每个已配置 provider 做 5s cURL 探针
superagent health --all          # 包括未配置 env key 的（用于"我忘了设哪个？"）
superagent health --json         # 机器可读表格；任何失败都返回非零
```

封装 `ProviderRegistry::healthCheck()` —— 区分 auth 拒绝（401/403）vs 网络超时 vs "没 API key"，operator 可以对症下药而不用猜。

*v0.9.1 起*

### SSE parser 硬化（v0.9.0 起）

- **按 index 组装 tool call** —— 一次流式调用被切成 N 个 chunk 后产出一个 tool-use 块，不再是 N 个碎片。
- **`finish_reason: error_finish` 识别** —— DashScope-compat 的限流信号抛 `StreamContentError`（可重试，HTTP 429），而不是把错误文本偷偷塞进 message body。
- **tool call JSON 截断修复** —— 一次性尝试闭合不平衡的 `{` 后回退到空 arg dict。
- **双形态 cached token 读取** —— `usage.prompt_tokens_details.cached_tokens`（当前 OpenAI 形状）和 `usage.cached_tokens`（legacy）都会填到 `Usage::cacheReadInputTokens`。

---

## Guardrails 与 Checkpoint

### 循环检测（v0.9.0 起）

5 个检测器观察流式事件总线，首次触发后粘滞：

| 检测器 | 信号 |
|---|---|
| `TOOL_LOOP` | 同工具 + 同归一化参数连续 5 次 |
| `STAGNATION` | 同工具名连续 8 次，无论参数 |
| `FILE_READ_LOOP` | 最近 15 个 tool call 里有 ≥ 8 个是读类，带冷启动豁免 |
| `CONTENT_LOOP` | 相同的 50 字符滑窗在流式文本里出现 10 次 |
| `THOUGHT_LOOP` | 相同的 thinking channel 文本出现 3 次 |

```php
new Agent([
    'provider'        => 'openai',
    'loop_detection'  => true,           // 默认值
    // 或 per-detector 覆盖：
    // 'loop_detection' => ['TOOL_LOOP' => 10, 'STAGNATION' => 15],
]);
```

违规通过 `loop_detected` wire 事件扇出 —— agent 继续跑，由 host 决定是否干预。

### Checkpoint + shadow-git（v0.9.0 起）

每轮都 snapshot agent 状态（messages、cost、usage）。挂一个 `GitShadowStore` 后，文件级 snapshot 同步落到一个**独立的 bare git repo**，位置 `~/.superagent/history/<project-hash>/shadow.git` —— 永远不碰用户自己的 `.git`。

```php
use SuperAgent\Checkpoint\CheckpointManager;
use SuperAgent\Checkpoint\GitShadowStore;

$mgr = new CheckpointManager(shadowStore: new GitShadowStore('/path/to/project'));
$mgr->createCheckpoint($agentState, label: 'after-refactor');

// 之后：
$checkpoints = $mgr->list();
$mgr->restore($checkpoints[0]->id);
$mgr->restoreFiles($checkpoints[0]);   // 回放 shadow commit
```

Restore 回滚已跟踪文件，留下未跟踪文件（更安全）。项目自己的 `.gitignore` 被尊重（shadow 的 worktree 就是项目目录）。

### Permission mode

```php
new Agent([
    'provider'        => 'anthropic',
    'permission_mode' => 'ask',     // 或 'default' / 'plan' / 'bypassPermissions'
]);
```

`ask` 在任何写入类工具前向调用方的 `PermissionCallbackInterface` 请示。用 `WireProjectingPermissionCallback` 包一层会把请求投射为 wire 事件给 IDE 用。

---

## 独立 CLI

```bash
superagent                                  # 交互式 REPL
superagent "修复登录 bug"                    # 单次
superagent init                             # 初始化 ~/.superagent/
superagent auth login <provider>            # 导入 OAuth 登录
superagent auth status                      # 显示已存凭据
superagent models list / update / refresh / status / reset
superagent mcp list / add / remove / sync / auth / reset-auth / test / status / path
superagent skills install / list / show / remove / path
superagent swarm <prompt>                   # 规划 + 执行 swarm
superagent health [--all] [--json] [--providers=a,b,c]   # provider 可达性
superagent eval [list|show|run]             # 能力评测 → ~/.superagent/model_scores.json
superagent smart "<task>"                   # 基于评测分数的 plan + 路由 + 合并
superagent smart "<task>" --max-cost 0.5    # 超过预算上限自动中止
superagent smart show [<id|--last>]         # 列出 / 查看已持久化的运行
superagent smart replay <id|--last>         # 用新的路由参数重放已保存的 plan
```

**选项：**

```
  -m, --model <model>                  模型名
  -p, --provider <provider>            Provider key（openai、anthropic、openai-responses...）
      --max-turns <n>                  最大 agent 轮次（默认 50）
  -s, --system-prompt <prompt>         自定义 system prompt
      --project <path>                 项目工作目录
      --json                           结果以 JSON 输出
      --output json-stream             发 NDJSON wire 事件
      --verbose-thinking               显示完整 thinking 流
      --no-thinking                    隐藏 thinking
      --plain                          禁用 ANSI 颜色
      --no-rich                        legacy 最小渲染器
  -V, --version                        显示版本
  -h, --help                           显示帮助
```

**交互式命令**（在 REPL 里）：

```
  /help                    可用命令
  /model <name>            切换模型
  /cost                    显示成本跟踪
  /compact                 强制上下文压缩
  /session save|load|list|delete
  /smart <task>            基于评测分数的 plan+路由+合并（同 `superagent smart`）
  /workflows               列出/运行动态工作流（get|plan|run|delete|create；--run|--plan）
  /ultraplan <task>        把任务深度拆解成可运行的动态工作流
  /ultrareview [target]    把 diff 做多维度评审，生成动态工作流
  /deep-research <问题>    扇出式联网调研 → 核验 → 带引用的报告，生成动态工作流
  /clear                   清空对话
  /quit                    退出
```

*独立 CLI v0.8.6 起。*

---

## Laravel 集成

`composer require forgeomni/superagent` 后 service provider 自动注册：

```php
// config/superagent.php
return [
    'default_provider' => env('SUPERAGENT_PROVIDER', 'anthropic'),
    'providers' => [
        'anthropic'         => ['api_key' => env('ANTHROPIC_API_KEY')],
        'openai'            => ['api_key' => env('OPENAI_API_KEY')],
        'openai-responses'  => ['api_key' => env('OPENAI_API_KEY'), 'model' => 'gpt-6.3-astra'],
        // ...
    ],
    'agent' => [
        'max_turns'      => 50,
        'max_budget_usd' => 5.00,
    ],
];
```

```php
use SuperAgent\Facades\SuperAgent;

$result = SuperAgent::agent(['provider' => 'openai'])
    ->run('总结本周提交');
```

Artisan 命令镜像 CLI：

```bash
php artisan superagent:chat "修复 bug"
php artisan superagent:mcp sync
php artisan superagent:models refresh
php artisan superagent:health --json
```

queue 集成、job 派发、`ai_usage_logs` schema 见 `docs/LARAVEL.md`。

---

## SmartFlow —— 跨模型动态流程 *(v1.1.0)*

Claude Code `Workflow` 引擎的 PHP 移植版，且做成**跨模型 / 跨 API**：同一套原语 ——
`agent()`、`parallel()`、`pipeline()`、`gate()`、`budget`、`schema`/`SKIP` ——
可驱动全部 15 个 provider。*一套原语，五个不同的大脑。*

```bash
superagent flow list                                            # 11 套内置 flow
superagent flow run dev-from-scratch --args goal="todo CLI" --rehearse   # $0.00 演练
superagent flow run product-trio --args idea="习惯追踪器"        # 真实跨模型运行
superagent flow run research-trio --args question="…" --resume <run-id>  # 复用缓存前缀
```

除了内置引擎，它还多了：**三层结构化输出安全网**（native → submitted → extracted，
全失败时返回 `SKIP` 哨兵而非崩溃）、可复用的**角色 / persona**、带 fallback/relay
的**验收 gate**、用于**零 token 断点续跑**的**调用账本 + 签名**、**真·进程池并行**，
以及一个 **`MULTI_AI_FAKE_PROVIDER=1` 零成本演练**模式（所有内置 flow 都保证演练通过）。

```php
use SuperAgent\SmartFlow\{FlowEngine, FlowDefinition, FlowOptions, Flow};

$def = FlowDefinition::make('review', '审一段 diff', function (Flow $flow) {
    $reviews = $flow->parallel([
        $flow->call('审正确性：' . $flow->args['diff'], ['role' => 'reviewer']),
        $flow->call('审安全性：' . $flow->args['diff'], ['role' => 'reviewer', 'provider' => 'openai']),
    ]);
    $verdict = $flow->agent('汇总：' . json_encode($reviews), [
        'role' => 'chair',
        'schema' => ['type' => 'object', 'required' => ['decision'],
                     'properties' => ['decision' => ['type' => 'string', 'enum' => ['approve', 'request_changes']]]],
    ]);
    return $verdict;   // 校验通过的数组；schema 失败则为 $flow->SKIP
});

$result = (new FlowEngine())->run($def, ['diff' => $diff], new FlowOptions(rehearse: true));
```

静态 flow 也可在 `resources/flows/*.yaml` 里声明式编写（策略：`solo` / `parallel` /
`pipeline` / `gate`，模板支持 `{{args.x}}` / `{{steps.name.output}}`）。完整指南见
**`docs/smartflow.md`**。

---

## Host 集成

嵌入 SuperAgent 的 framework —— 通常是把 provider 凭据加密存在数据库里、每个请求起一个 agent 的多租户平台 —— 用 `ProviderRegistry::createForHost()` 而不是 `create()`。Host 传规范化后的 shape，SDK 通过 per-provider adapter 分发到对应的构造函数。

```php
use SuperAgent\Providers\ProviderRegistry;

// 一次调用覆盖所有 provider —— host 侧不再需要 `match ($type)`。
$agent = ProviderRegistry::createForHost($sdkKey, [
    'api_key'     => $aiProvider->decrypted_api_key,
    'base_url'    => $aiProvider->base_url,
    'model'       => $resolvedModel,
    'max_tokens'  => $extra['max_tokens']  ?? null,
    'region'      => $extra['region']      ?? null,
    'credentials' => $extra,                // 不透明 blob；adapter 按需挑选
    'extra'       => $extra,                // provider 特定透传（organization / reasoning / verbosity 等）
]);
```

每个 ChatCompletions 风格的 provider（Anthropic / OpenAI / OpenAI-Responses / OpenRouter / Ollama / LM Studio / Gemini / Kimi / Qwen / Qwen-native / GLM / MiniMax）都用默认的透传 adapter。Bedrock 自带一个专门的 adapter，把 `credentials.aws_access_key_id` / `aws_secret_access_key` / `aws_region` 拆成 AWS SDK 认识的 shape。

需要定制 adapter 的 plugin 或 host 可以自己注册：

```php
ProviderRegistry::registerHostConfigAdapter('my-custom-provider', function (array $host): array {
    return [
        'api_key' => $host['credentials']['my_custom_token'] ?? null,
        'model'   => $host['model'] ?? 'default-model',
        // ... 任意 transform
    ];
});
```

未来 SDK 加的新 provider key 自带自己的 adapter（或走默认），所以 host 侧的工厂代码永远不需要加新 `match` 分支。

*v0.9.2 起*

---

## 配置参考

`Agent` 构造函数接受的所有选项，分组列出。括号内是默认值。

**Provider 选择**

| Key | 接受 |
|---|---|
| `provider` | 注册表 key 或一个 `LLMProvider` 实例 |
| `model` | 模型 id —— 覆盖 provider 默认 |
| `base_url` | URL —— 覆盖 provider 默认；也触发自动检测（Azure）|
| `region` | `intl` / `cn` / `us` / `hk` / `code`（按 provider）|
| `api_key` | Provider API key |
| `access_token` + `account_id` | OAuth（OpenAI ChatGPT / Anthropic Claude Code）|
| `auth_mode` | `'api_key'`（默认）或 `'oauth'` |
| `organization` | OpenAI org id（加 `OpenAI-Organization` header）|

**Agent 循环**

| Key | 默认 |
|---|---|
| `max_turns` | `50` |
| `max_budget_usd` | `0.0`（无上限）|
| `system_prompt` | `null` |
| `auto_mode` | `false` |
| `allowed_tools` / `denied_tools` | `null` / `[]` |
| `permission_mode` | `'default'` |
| `options` | `[]`（forward 给 provider 的 per-call 默认）|

**Per-call 选项**（`$agent->run($prompt, $options)`）

| Key | 起始 | 说明 |
|---|---|---|
| `model` / `max_tokens` / `temperature` / `tool_choice` / `response_format` | v0.1.0 | 标准 Chat Completions 旋钮 |
| `features` | v0.8.8 | `thinking` / `prompt_cache_key` / `dashscope_cache_control` / ... 经 `FeatureDispatcher` 分发 |
| `extra_body` | v0.9.0 | 高级用户逃生门 —— deep-merge 进 request body |
| `loop_detection` | v0.9.0 | `true`（默认）、`false`、或阈值覆盖 |
| `idempotency_key` | v0.9.1 | 透传到 `AgentResult::$idempotencyKey` |
| `reasoning` | v0.9.1 | Responses API —— `{effort, summary}` |
| `verbosity` | v0.9.1 | Responses API —— `low` / `medium` / `high` |
| `prompt_cache_key` | v0.9.0 | Kimi + OpenAI Responses 的 cache key |
| `previous_response_id` | v0.9.1 | Responses API 接续 |
| `store` / `include` / `service_tier` / `parallel_tool_calls` | v0.9.1 | Responses API |
| `client_metadata` | v0.9.1 | Responses API 不透明 key-value map |
| `trace_context` / `traceparent` / `tracestate` | v0.9.1 | W3C Trace Context 注入 |
| `output_subdir` | v0.9.1 | `AgentTool` guard block + 退出后审计 |

**重试 + 传输**（provider 级）

| Key | 默认 | 起始 |
|---|---|---|
| `max_retries` | `3` | v0.1.0（legacy 单旋钮）|
| `request_max_retries` | `3`（继承 `max_retries`）| v0.9.1 |
| `stream_max_retries` | `5` | v0.9.1 |
| `stream_idle_timeout_ms` | `300_000` | v0.9.1 |
| `env_http_headers` | `[]` | v0.9.1 |
| `http_headers` | `[]` | v0.9.1 |
| `experimental_ws_transport` | `false` | v0.9.1（脚手架）|
| `azure_api_version` | `'2025-04-01-preview'` | v0.9.1（仅 Azure）|

---

## 链接

- [CHANGELOG](CHANGELOG.md) —— 完整 per-release 日志
- [INSTALL_CN](INSTALL_CN.md) —— 安装 + 首次运行
- [高级用法](docs/ADVANCED_USAGE_CN.md) —— 模式、示例 agent、调试
- [原生 provider](docs/NATIVE_PROVIDERS.md) —— region 映射 + capability 矩阵
- [Wire protocol](docs/WIRE_PROTOCOL.md) —— v1 规范
- [特性矩阵](docs/FEATURES_MATRIX.md) —— 哪个 provider 支持哪个特性

## 许可证

MIT —— 见 [LICENSE](LICENSE)。
