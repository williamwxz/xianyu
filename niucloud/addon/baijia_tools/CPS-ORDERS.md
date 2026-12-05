# 订单同步与会员返利（2026-11-14 上线）

## 流程

1. 转链时 sid = `s{site_id}m{member_id}`（游客 `s{site_id}g`），由服务端生成。
2. 计划任务 `baijia_cps_order_sync` 每 10 分钟按更新时间拉取聚推客 `/union/orders` 与美团 `query_order`（platform 1、2），每次回看 15 分钟。游标存 Cache（`baijia_cps_synced_{source}`）；首次回看 3 天，单次最多追 2 天。
3. 订单 upsert 到 `{prefix}baijia_cps_order`，唯一键 (source, order_sn)。
4. 状态变为已结算（聚推客 3 / 美团 6）且有会员时，给会员 `commission` 账户记 `cps_rebate`。已入账后失效则记 `cps_rebate_refund` 扣回；余额不足的处理见下文「扣回与余额不足」。

## 返利公式

会员返利 = 平台佣金 × 净得系数 × MEMBER_RATE，向下取整到分。
净得系数：聚推客 0.8（平台抽 10%，部分活动再抽 10%），美团 1.0。

```ini
[CPS]
MEMBER_RATE = 0.5   ; 不配置时默认 0.5
```

## 接口

- `GET /api/baijia_tools/cps/orders?tab=&page=`（需登录）：tab 取值 pending / settled / invalid。
- `GET /api/baijia_tools/cps/summary`（需登录）。
- 前端页面：`pages/orders/index`，入口在「我的 → 订单中心 → 返利订单」。

## 部署

`scripts/deploy-baijia.sh` 依次执行：备份、rsync、`baijia-post-deploy.php`（建表、登记计划任务）、重启 `niucloud-worker`。worker 只在启动时加载任务，所以新增或修改任务后必须重启。
手动同步一次：`sudo -u www php -r 'require "vendor/autoload.php"; (new think\App())->initialize(); var_dump((new addon\baijia_tools\app\service\core\CpsOrderService())->sync());'`

## 直接邀请推广

推广中心展示本人直接邀请的好友、推广订单和佣金明细。站点 100000 的推广规则为平台佣金的 5%，按分向下取整。会员归属与已结算/失效订单的处理见 `CpsOrderService`。已有安装部署此版本时，运行上述 post-deploy 步骤补齐推广字段。

## 奖励规则（2026-12-04 确认，随本版本生效）

都以该单平台结算佣金（`commission`）为基数，按分计算、向下取整，角色重合时叠加：

| 角色 | 规则 | 入账类型 |
|---|---|---|
| 一级（直接邀请人） | 佣金 × 5% | `cps_promotion` / `cps_promotion_refund` |
| 二级（直接邀请人的邀请人） | 另加佣金 × 1%，不从一级扣 | `cps_promotion_l2` / `cps_promotion_l2_refund` |
| 店主（下单入口所属店铺） | （渠道实际可结算净收入 − 买家返利 − 一级 − 二级）× 20%，不为正时为 0 | `cps_shop` / `cps_shop_refund` |

- 每笔订单第一次归属到买家时，固定一级（`promoter_id`）和二级（`promoter2_id`）邀请人，与店铺来源无关；之后修改 pid 不会改动已有订单。只限站点 100000，邀请人必须是同站点的正常会员。自邀、循环、没有上级时不设二级；三级及以上没有奖励。
- 订单在归属时记下当时的规则（`promoter2_rate`、`shop_owner_id`、`shop_rate`）。本版本上线前已归属的订单这些字段为 0，不补发二级和店铺奖励。
- 店主兼任一级或二级邀请人时两份都拿。店主在自己店里下单：买家返利照常，店铺奖励标为「自购待确认」（`shop_hold = 2`），不入账，等平台确认规则。
- 结算入账、失效冲回、重复通知只入账一次，与一级相同。佣金因部分退款变化时，一级、二级按差额调整。

### 扣回与余额不足

- 订单失效、部分退款或下调净收入时，订单自己的状态（失效、佣金、待对账）总会保存，买家返利、一级、二级、店主四份各自扣回，互不影响。失效订单不会再入账，也不能再确认净收入。
- 每份奖励的 `*_credited_amount` 记的是会员手里仍持有的金额。某人已提现、余额不够时，不扣他的钱（余额不会变成负数），这份金额保留在 `*_credited_amount`，订单标记 `reversal_pending = 1`，`reversal_note` 写明角色、会员和待扣金额，并写日志。
- 每次同步任务运行时都会重试待扣回订单：会员有余额后按仍持有的金额扣一次，扣完清除标记。已扣的部分不会再扣，重复同步和重复重试都不会多扣。
- 后台「合伙人店铺 → 待扣回（余额不足）」列出这些订单（`GET /adminapi/baijia_tools/partner/reversals`）。
- 升级时 post-deploy 在新增 `reversal_pending` 字段的同时把旧版已扣回返利的 `credited_amount` 清零，只做一次，避免重试时重复扣回。

### 店铺奖励的净收入与待对账

两个渠道都不逐单返回扣费后的实际可结算净收入，所以店铺奖励不按估算入账：

- 聚推客：`jtk_share_fee` 文档只写「佣金」，未说明是否已扣费；按月（20 日）结算时另扣 10% 技术服务费；淘宝、饿了么活动再扣 10%，订单上没有标记；个人账户另扣 5% 代申报。
- 美团：没有证据表明该账户没有额外扣费。买家返利用的系数（聚推客 0.8、美团 1.0）不能作为净收入。

因此店铺订单默认「待对账」（`shop_hold = 1`），一级、二级和买家返利照常结算，不受影响。拿到结算账单后，在后台「合伙人店铺 → 店铺奖励待对账」逐单填写净收入（`net_income`，不高于平台佣金）和凭据（账单号或对账文件，`net_evidence`），也可以调 `POST /adminapi/baijia_tools/partner/net`（`source, order_sn, net_income, evidence`）。

- 已结算订单确认后立即入账；未结算的订单在结算时入账。同一金额重复确认不会重复入账；更正金额时按差额补发或扣回。
- 确认后佣金又变了（部分退款），订单回到待对账，已入账的店铺奖励先保留，重新确认后按差额调整。订单失效时冲回已入账的店铺奖励。
- 待对账列表：`GET /adminapi/baijia_tools/partner/net?page=`，按下单时间从早到晚，只含已付款、待结算、已结算的订单；未付款订单不进待对账，也不计入店铺收益页的笔数。

例（美团，佣金 20.00，已结算，账单确认净收入 18.00）：买家返利 10.00，一级 1.00，二级 0.20，剩余 6.80，店主 1.36。账本：买家 `cps_rebate` +10.00，一级 `cps_promotion` +1.00，二级 `cps_promotion_l2` +0.20，店主 `cps_shop` +1.36。

## 合伙人店铺（我的 → 合伙人管理）

- 店铺只能由后台「合伙人店铺」绑定给同一站点的会员，每位合伙人一家。会员不能自行申请或认领。停用后不再产生新归属，已归属订单保留。
- 顾客从店铺链接（`?shop=店铺ID`）或店铺码（scene `shop-店铺ID`）进入后，本次打开小程序期间转链的 sid 带上店铺：`s{site}m{member}d{shop}`，游客为 `s{site}gd{shop}`。从别的店铺入口进入后，新单归新店；冷启动后清空。
- 每笔订单的店铺在首次写入时固定，之后不再变化。只接受本站点的店铺。
- 店铺订单只看 sid 里的店铺，与邀请关系（pid）无关。合伙人自己邀请的好友的订单在推广中心，不算店铺订单。
- 店铺收益页按订单结算状态统计笔数和实付（待结算、已结算、已失效），并显示店铺奖励已入账、待结算、待对账笔数和自购待确认笔数。已入账金额等于本人 `cps_shop` 与 `cps_shop_refund` 账本之和，可以和其他佣金一起提现。店铺订单列表逐单显示店铺奖励状态。
- 接口（需登录）：`GET /api/baijia_tools/partner/shop`、`partner/orders?tab=&page=`、`partner/income`、`partner/qrcode`。后台：`GET/POST /adminapi/baijia_tools/partner/shops`、`PUT partner/shops/:id/status`、`GET/POST partner/net`。
- 发圈素材暂无素材来源和需求，入口仍显示开发中。

## 微信提现对账

会员在「佣金 → 提现」申请转到微信零钱，确认收款走 niucloud 自带流程（商家转账，用户在小程序内确认）。
核心自带的定时核对只处理 `dealing`，且查询调用的是旧的批量转账接口，查不到新商家转账单。
计划任务 `baijia_transfer_reconcile` 每 5 分钟按商家单号（transfer_no）查询新接口：成功时经核心 transferNotify 完成提现（只完成一次）；失败或已撤销时把提现退回「待转账」并清空单号，会员可以重新收款，或取消提现退回佣金。

## 端到端验证

`tests/partner-distribution.e2e.php` 通过真实 HTTP 入口验证会员的一级和二级邀请、注册绑定、订单归属、5% 和 1% 入账与冲回、店铺奖励与待对账、余额不足时的分别扣回与重试、重复通知、店铺订单分页、状态筛选与隔离、提现与对账。它只在名称以 `_e2e` 结尾的数据库运行，每次运行前重置自己的数据。上游订单和微信转账状态是模拟输入，不会真实付款或转账。

```bash
BAIJIA_E2E_BASE=http://<本地 niucloud> php addon/baijia_tools/tests/partner-distribution.e2e.php
```

## 未做

店主在自己店里下单是否另得店铺奖励（目前标为「自购待确认」，不入账）、结算账单自动导入（目前逐单人工确认净收入）、美团订单推送回调、后台订单管理页。
