# 首页天气文案（AI）

`GET /api/baijia_tools/weather?city=` 返回天气和 `copy`（首页「小雨 ｜ copy」）。
文案依据城市、北京时间时段（早餐/午餐/下午茶/晚餐/夜宵/深夜）、周末、节日或节气（当天或 3 天内）、天气和气温生成，最多 16 字，不含价格或「免费/最低」。

## 服务端配置（可选）

仅写在服务器 niucloud 根目录 `.env`，不要提交真实值：

```ini
[AI]
BASE_URL = https://api.deepseek.com/v1
; 通义千问：https://dashscope.aliyuncs.com/compatible-mode/v1
API_KEY = <secret>
MODEL = deepseek-chat
; 通义千问可填 qwen-turbo；要用快速的非推理模型
TIMEOUT = 3
```

- 接口要兼容 OpenAI `/chat/completions`，超时 1-5 秒，默认 3 秒。
- 按「城市 + 日期 + 时段 + 天气码 + 模型」缓存 1.5 小时。调用失败时，改用规则文案并缓存 10 分钟。
- 未配置或调用失败时，用规则文案：按时段、天气、节日、城市组合，按日期和城市固定选择，所以同一时段内不会变。
- 小程序先显示本地 `dailyCopy()`，收到服务端文案后再替换。
- 农历节日表在 `app/service/core/HomeCopy.php` 的 `LUNAR`，目前只到 2027 年，需要每年补充。节气按公式计算。

测试：`php addon/baijia_tools/tests/home-copy.test.php`
