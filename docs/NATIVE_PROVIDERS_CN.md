# 原生接入 Kimi / Qwen / GLM / MiniMax — 用户指南

> SuperAgent v0.8.8 起，Moonshot Kimi、Alibaba Qwen、Z.AI GLM、MiniMax 四家以**原生 provider** 形式接入 —— 有自己的类、自己的 region 配置、自己的原生特性入口，不再是"给 OpenAIProvider 换 base_url"的变通路径。
>
> **语言:** [中文](NATIVE_PROVIDERS_CN.md) · 英文版待翻译

---

## 1. 快速开始

### 1.1 设置凭证

```bash
# 四家默认都走国际版 endpoint（intl region）
export KIMI_API_KEY=sk-moonshot-xxx
export QWEN_API_KEY=sk-dashscope-xxx
export GLM_API_KEY=your-zai-key
export MINIMAX_API_KEY=your-minimax-key
export MINIMAX_GROUP_ID=your-group-id   # 可选
```

支持的 env 别名（自动识别）：

| 主变量 | 别名 |
|---|---|
| `KIMI_API_KEY` | `MOONSHOT_API_KEY` |
| `QWEN_API_KEY` | `DASHSCOPE_API_KEY` |
| `GLM_API_KEY` | `ZAI_API_KEY` / `ZHIPU_API_KEY` |
| `MINIMAX_API_KEY` | — |

### 1.2 选 region（国内 key 必须用国内 endpoint）

```bash
export KIMI_REGION=cn          # intl | cn
export QWEN_REGION=cn          # intl | us | cn | hk
export GLM_REGION=cn           # intl | cn
export MINIMAX_REGION=cn       # intl | cn
```

**重要**：四家的 API key 都**绑 host**。国际版 key 无法调用国内 endpoint，反之亦然。`CredentialPool` 会按 `region` 过滤 key，避免错配。

### 1.3 直接用

```bash
# CLI
superagent chat -p kimi "用 Python 写一个斐波那契"

# PHP
use SuperAgent\Providers\ProviderRegistry;

$provider = ProviderRegistry::createFromEnv('kimi');
// 或指定 region:
$provider = ProviderRegistry::createWithRegion('qwen', 'us', ['api_key' => '...']);
```

---

## 2. 四家默认模型 + region map

| Provider | 默认模型 | 支持区域 → endpoint |
|---|---|---|
| **kimi** | `kimi-k3.1-pro` | `intl` → api.moonshot.ai<br>`cn` → api.moonshot.cn |
| **qwen** | `qwen4-max` | `intl` → dashscope-intl.aliyuncs.com (Singapore)<br>`us` → dashscope-us.aliyuncs.com (Virginia)<br>`cn` → dashscope.aliyuncs.com (Beijing)<br>`hk` → cn-hongkong.dashscope.aliyuncs.com |
| **glm** | `glm-5.4` | `intl` → api.z.ai/api/paas/v4<br>`cn` → open.bigmodel.cn/api/paas/v4 |
| **minimax** | `MiniMax-M4` | `intl` → api.minimax.io<br>`cn` → api.minimaxi.com |

> `MiniMax-M4`（2026-12-03）是当前旗舰兼 provider 默认模型：1M 上下文，
> 原生多模态，thinking 常开，$0.80 输入 / $0.05 缓存读取 / $3.10 输出 每 M。
> `minimax` 别名解析到它；`MiniMax-M3`（`m3` 别名）与 `MiniMax-M3.1-Flash`
> 仍可通过 id 使用。

> `kimi-k3.1-pro`（2026-10-23）是当前 Kimi 旗舰兼默认模型：1M token 上下文，
> thinking 常开，$2 输入 / $0.20 缓存命中 / $10 输出 每 M。`kimi` 别名解析到它；
> `kimi-k3`（上一代旗舰，$3 / $0.30 / $15）仍可通过 id 或 `k3` 别名使用。

> `qwen4-max`（2026-11-16 GA，$1.50 输入 / $0.075 缓存命中 / $4.50 输出 每 M）
> 与 `glm-5.4`（$1.40 输入 / $0.26 缓存 / $4.40 输出 每 M）分别是 Qwen 和 GLM
> 的默认模型，两者都支持 1M token 上下文。

全量模型清单：`superagent models list` 或查 `resources/models.json`。

---

## 3. 各家原生能力

### 3.1 Kimi K3.1 Pro / K3

| 能力 | 用法 |
|---|---|
| Thinking（请求级）| `$options['features']['thinking']` —— 同模型上发 `reasoning_effort`（low/medium/high，根据 `budget` 分桶）+ `thinking: {type: "enabled"}`，**不换模型** |
| 文件抽取（PDF/PPT/Word → 文本） | 内置工具 `kimi_file_extract` |
| Batch 处理（JSONL） | 内置工具 `kimi_batch`，`wait=false` 即返 batch_id |
| **Agent Swarm**（300 sub-agents / 4000 步） | 内置工具 `kimi_swarm` —— 任何主脑可调用；REST schema 为 Moonshot 未公开前的**临时实现**，官方发布后替换 |
| Context Caching | 服务器端自动（不需显式标记） |

### 3.2 Qwen4-Max

> **默认路径：** OpenAI 兼容端点 `<region>/compatible-mode/v1/chat/completions` —— Alibaba 自家 qwen-code CLI **只用这个端点**。历史的 DashScope `text-generation/generation` body shape 仍可通过 `provider: qwen-native` 获取（见下文）。

| 能力 | 用法 |
|---|---|
| **Thinking**（请求级） | `$options['features']['thinking']` —— body root 发 `enable_thinking: true`。OpenAI 兼容端**没有 `thinking_budget`**；budget 参数收下但不落 wire（`SUPERAGENT_DEBUG=1` 时打 warning）。需要 budget 控制请用 `provider: qwen-native` |
| 多模态（图像 / 视频） | `qwen4-max`（默认）、`qwen3.8-flash`、`qwen3.7-plus` 与 `qwen3.8-27b` 支持图像输入 |
| OCR | 用 `qwen-vl-ocr` 模型 |

**Legacy `qwen-native` provider。** 需要 DashScope 原生 body shape（`input.messages` + `parameters.*`，含 `thinking_budget` 和 `enable_code_interpreter`）时：

```php
$qwen = ProviderRegistry::create('qwen-native', ['api_key' => $key, 'region' => 'intl']);
// 等价于：new \SuperAgent\Providers\QwenNativeProvider([...])
```

两个 provider 的 `name()` 都返回 `'qwen'`，所以可观测性 / 成本归因保持一致。

### 3.3 GLM（Z.AI / BigModel）

GLM 的特色是**工具以独立 REST endpoint 暴露**，因此主 LLM 可以不是 GLM，也能调它的工具。

| 能力 | 用法 |
|---|---|
| **Thinking**（`thinking: {type: enabled}`） | `$options['thinking'] = true` |
| **Web Search** | 内置工具 `glm_web_search` |
| **Web Reader**（URL → 干净 markdown） | 内置工具 `glm_web_reader` |
| **OCR / Layout Parsing** | 内置工具 `glm_ocr` |
| **ASR**（语音转文本，GLM-ASR-2512） | 内置工具 `glm_asr` |
| Agentic 基准最强开源模型 | 用 `glm-5`（744B / 40B active）— MCP-Atlas / τ²-Bench / BrowseComp 开源第一 |

### 3.4 MiniMax M4 / M3

**M4**（默认，2026-12-03 发布）是旗舰：1M 上下文、原生多模态（图像**与视频**输入），thinking 常开并带 `low…max` effort 档位。**M3** 仍是**自进化 agent 模型**，多 agent 协作与 skills 能力训练在模型里（不靠 prompt 工程）。

| 能力 | 用法 |
|---|---|
| **交错式思考**（M3 单模型开关；M4 / M3.1-Flash 上常开） | `$options['thinking'] = true` / `'disabled'` / `'adaptive'`，或 `$options['reasoning_effort'] = 'off'｜'adaptive'｜'high'`，或通用的 `$options['features']['thinking']`。`adaptive`（模型自行决定深度）是 MiniMax 推荐的默认值；思考与非思考同价。推理链以 `thinking` content block 回传。 |
| **原生多模态**（M4 / M3） | 标准 OpenAI 风格 content part —— 消息内容里的 `image_url` 与 `video_url`，无需特殊标志位。 |
| **Agent Teams**（原生多 agent，角色边界 + 对抗推理 + 协议遵守） | `$options['features']['agent_teams']` + `roles` / `objective` |
| **Skills**（2000+ token skill，97% 遵循率） | `SkillManager` + `SkillInjector` 自动注入 system prompt |
| **Dynamic Tool Search**（模型自己找工具） | 把所有相关工具挂上即可 |
| TTS（同步短文本 ≤10K 字符） | 内置工具 `minimax_tts` |
| 音乐生成（music-2.6） | 内置工具 `minimax_music` |
| 视频（Hailuo-2.3, T2V + I2V） | 内置工具 `minimax_video`（异步，`wait=false` 可获取 task_id） |
| 图像（image-01） | 内置工具 `minimax_image` |
| Voice cloning / design | 需要时补工具（endpoint 已在 `api.minimax.io/v1`） |

---

## 4. 混合调用 —— 四家 + 其他 provider 一起用

这是 v0.8.8 的核心设计。**主脑是谁无所谓，每家特色都能被调。**

### 4.1 例：Claude 做主脑，用 GLM 搜网 + MiniMax 做 TTS

```php
use SuperAgent\Providers\ProviderRegistry;
use SuperAgent\Tools\Providers\Glm\GlmWebSearchTool;
use SuperAgent\Tools\Providers\MiniMax\MiniMaxTtsTool;

$claude   = ProviderRegistry::createFromEnv('anthropic');
$glmProv  = ProviderRegistry::createFromEnv('glm');
$mmProv   = ProviderRegistry::createFromEnv('minimax');

$tools = [
    new GlmWebSearchTool($glmProv),
    new MiniMaxTtsTool($mmProv),
];

// Claude 主脑 + GLM 工具 + MiniMax 工具
$response = $claude->chat($messages, $tools);
```

看完整示例：`examples/mixed_agent.php`。

### 4.2 原理

- SuperAgent 的 `Tool` 接口是 provider-agnostic 的 —— 主 LLM 只看到 `name` / `description` / `inputSchema` / `execute()`
- 每家的特色 Tool（`GlmWebSearchTool` 等）内部**复用**该家 provider 的 Guzzle client（已配好 bearer / base_url / region）
- 主脑调 Tool 时，实际 HTTP 请求打到对应 vendor，拿结果返回
- 加上 MCP tools（任何 MCP server）和 Skills（system prompt 注入）— 都走同一个 Tool 接口

---

## 5. 特性（`features` 字段）

`$options['features']` 是跨 provider 的统一入口，由 `FeatureDispatcher` 路由：

```php
$provider->chat($messages, $tools, $system, [
    'features' => [
        'thinking' => ['budget' => 4000, 'required' => false],
        'agent_teams' => [
            'objective' => '生成 10 页行业分析',
            'roles' => [
                ['name' => 'researcher', 'description' => '搜集资料'],
                ['name' => 'writer', 'description' => '撰写'],
                ['name' => 'critic', 'description' => '挑刺'],
            ],
        ],
    ],
]);
```

**降级策略：**
- `required: false`（默认）→ 无原生支持时走 fallback（CoT prompt / scaffold 注入）
- `required: true` → 无原生支持时抛 `FeatureNotSupportedException`（继承 `ProviderException`，不改现有 `catch`）
- `enabled: false` → 硬 no-op

查每家支持哪些 feature：`docs/FEATURES_MATRIX.md`。

### 5.1 `extra_body` 直通口（高级用户）

所有继承 `ChatCompletionsProvider` 的 provider（OpenAI / OpenRouter / Kimi / GLM / MiniMax）都支持 `$options['extra_body']` —— 一个在 `customizeRequestBody`、`FeatureDispatcher` **全部执行完之后**再深度合并到请求 body 顶层的数组。对标 OpenAI Python SDK 的 `extra_body=` 约定，专门留给"厂商上了新请求字段但我们还没来得及出能力 adapter"的场景：

```php
$provider->chat($messages, $tools, $system, [
    // Kimi：不用等能力 adapter，直接开 session 级 prompt cache
    'extra_body' => ['prompt_cache_key' => $sessionId],
]);

// 覆盖 adapter 的选择：FeatureDispatcher 算出 "medium"，我们要 "high"
$provider->chat($messages, $tools, $system, [
    'features'   => ['thinking' => ['budget' => 4000]],
    'extra_body' => ['reasoning_effort' => 'high'],
]);
```

合并语义：标量字段覆盖；associative 子对象深度合并（叶子胜出）；indexed 列表整体替换（不拼接）。

---

## 6. MCP（跨 provider 统一工具接入）

```bash
# 用户级配置
superagent mcp add filesystem stdio npx --arg -y --arg @modelcontextprotocol/server-filesystem --arg /tmp
superagent mcp add search http https://mcp.example.com/search --header "Authorization: Bearer x"
superagent mcp list
superagent mcp remove filesystem
superagent mcp path   # 输出 ~/.superagent/mcp.json
```

配置一次，**四家主脑 + 6 家既有主脑全部可调**。MCP tool 自动包装为 SuperAgent `Tool`，走标准的 `formatTools()` 路径。

---

## 7. Skills

SuperAgent 的 Skill 系统把指令 / 风格 / 规则打包成 markdown 文件，放在：
- `~/.superagent/skills/`（用户级）
- `<project>/.superagent/skills/`（项目级）

```bash
superagent skills install my-skill.md
superagent skills list
superagent skills show my-skill
superagent skills remove my-skill
```

**Skill 文件格式**（frontmatter + body）:
```markdown
---
name: code-review
description: Review PR against project conventions
category: engineering
---
Review the diff. Focus on: ...
```

`SkillInjector` 默认把 skill body 合并进 `$options['system_prompt']`（带幂等标题 `## Skill: <name>`）。Kimi / MiniMax 原生 Skills API 公开后，注册 bridge 即可切换到原生上传路径。

---

## 8. 安全（Security Layer）

每个工具都声明 `attributes()`，`ToolSecurityValidator` 据此决策：

| attribute | 含义 | 默认行为 |
|---|---|---|
| `network` | 访问公网 | `SUPERAGENT_OFFLINE=1` 时 deny |
| `cost` | 按量计费 | 走 `CostLimiter`（per-call / per-tool-daily / global-daily） |
| `sensitive` | 上传用户数据 | 默认 `ask`（可配置 `allow` / `deny`） |
| （Bash tools） | — | 委托给现有 `BashSecurityValidator`（23 checks，行为不变） |

**示例配置：**
```php
use SuperAgent\Security\ToolSecurityValidator;

$validator = new ToolSecurityValidator([
    'sensitive_default' => 'ask',
    'cost' => [
        'global_daily_usd' => 10.00,
        'per_tool_daily_usd' => ['minimax_video' => 5.00],
        'ask_threshold_usd' => 0.50,
    ],
]);

$decision = $validator->validate($tool, $input, /*estimated_cost=*/0.20);
// $decision->verdict ∈ {'allow', 'ask', 'deny'}
```

Ledger 路径：`~/.superagent/cost_ledger.json`（UTC 自动滚动）。

---

## 9. Agent Team / Swarm 编排

三条路径，`SwarmRouter` 自动选或手动指定：

```bash
# 规划（暂不执行）
superagent swarm "分析这个 repo 并生成 PPT" --max-sub-agents 100
# → native_swarm (Kimi)

superagent swarm "写市场分析" --role researcher:搜资料 --role writer:撰写
# → agent_teams (MiniMax)

superagent swarm "简单并行任务"
# → local_swarm（走 src/Swarm/ 现有基础设施）

superagent swarm ... --json   # 输出 plan 的 JSON
```

实际执行 wiring 在下一个小版本补齐；目前 CLI 只**规划**，可以拿 plan 的 `strategy` + `provider` 手写调度。

---

## 10. 常见问题

**Q: 我原来用 OpenAIProvider 加 base_url 调 Kimi，需要迁移吗？**
A: 建议迁移到 `KimiProvider` —— 能用上 region 自动切换、native 特色能力（Swarm 等）、统一错误 tag。迁移指南：`docs/MIGRATION_NATIVE.md`。

**Q: 四家我没账号，只想用 Claude，会受影响吗？**
A: 不会。这些都是 opt-in。没设 env 变量就不会被 `discover()` 挑到，也不会出现在 `superagent models list` 的非零价位模型里。

**Q: Kimi Agent Swarm 真的能用吗？**
A: **SuperAgent 侧架构完整**（`SupportsSwarm` 接口 + `KimiSwarmTool` + `SwarmRouter`）；但 Moonshot 的 Swarm REST 端点**目前官方未公开规范**。我们按最合理结构实现并标注 `provisional`，正式发布后 30 行改动即可对齐。

**Q: 为什么 Qwen 有 4 个 region，其他只有 2 个？**
A: Qwen（DashScope）实际支持 Singapore / Virginia / Beijing / Hong Kong 四个地域；其他三家目前只对外宣传国际版 + 国内版。

**Q: MCP / Skills 改变了吗？**
A: 已有的 MCP（`MCPManager` 1200+ 行）和 Skills（`SkillManager` + builtins）**不动**。本版本只是把 `~/.superagent/mcp.json` 和 `~/.superagent/skills/` 做成一等目录 + 加 CLI，让用户管理更方便。

---

**版本:** v0.8.8 · **更新日期:** 2026-04-21 · **设计文档:** `design/NATIVE_PROVIDERS_CN.md`
