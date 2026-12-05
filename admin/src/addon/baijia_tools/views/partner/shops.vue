<template>
  <div class="main-container">
    <el-card v-loading="loading">
      <template #header>合伙人店铺</template>
      <el-form :inline="true">
        <el-form-item label="会员 ID">
          <el-input-number v-model="form.member_id" :min="1" :controls="false" />
        </el-form-item>
        <el-form-item label="店铺名称">
          <el-input v-model="form.shop_name" maxlength="30" />
        </el-form-item>
        <el-form-item>
          <el-button type="primary" :loading="saving" :disabled="!form.member_id || !form.shop_name.trim()" @click="bind">绑定</el-button>
        </el-form-item>
      </el-form>
      <p>店铺只能在这里绑定给合伙人。顾客从店铺链接或二维码进入后下的订单归该店；从别的店铺入口进入后下的新单归新店。停用后不再产生新归属，已归属订单保留。</p>
      <el-table :data="list">
        <el-table-column prop="id" label="店铺 ID" width="90" />
        <el-table-column prop="shop_name" label="店铺名称" />
        <el-table-column label="合伙人">
          <template #default="{ row }">{{ row.nickname || '会员' }}（ID {{ row.member_id }}{{ row.member_no ? ' / ' + row.member_no : '' }}）</template>
        </el-table-column>
        <el-table-column prop="create_time" label="绑定时间" width="160" />
        <el-table-column label="状态" width="150">
          <template #default="{ row }">
            <el-switch :model-value="row.status === 1" active-text="营业" inactive-text="停用" @change="(on: boolean) => setStatus(row, on)" />
          </template>
        </el-table-column>
      </el-table>
      <el-pagination v-if="total > 20" class="mt-[16px]" layout="prev, pager, next" :total="total" :page-size="20" v-model:current-page="page" @current-change="load" />
    </el-card>
    <el-card v-loading="heldLoading" class="mt-[16px]">
      <template #header>店铺奖励待对账</template>
      <p>店主奖励 = （渠道实际可结算净收入 − 买家返利 − 一级 5% − 二级 1%）× 20%，结果不为正时为 0。聚推客和美团都不逐单返回扣费后的净收入，请按结算账单逐单填写净收入与凭据；已结算订单确认后立即入账，同一金额重复确认不会重复入账，更正金额按差额调整。</p>
      <el-form :inline="true">
        <el-form-item label="渠道">
          <el-select v-model="net.source" class="!w-[110px]"><el-option label="聚推客" value="jtk" /><el-option label="美团" value="meituan" /></el-select>
        </el-form-item>
        <el-form-item label="订单号"><el-input v-model="net.order_sn" maxlength="64" /></el-form-item>
        <el-form-item label="净收入（元）"><el-input v-model="net.net_income" class="!w-[120px]" /></el-form-item>
        <el-form-item label="结算凭据"><el-input v-model="net.evidence" maxlength="255" placeholder="账单号或对账文件" /></el-form-item>
        <el-form-item>
          <el-button type="primary" :loading="confirming" :disabled="!net.order_sn.trim() || net.net_income === '' || !net.evidence.trim()" @click="confirmNet">确认净收入</el-button>
        </el-form-item>
      </el-form>
      <el-table :data="held">
        <el-table-column label="订单">
          <template #default="{ row }">{{ row.source === 'meituan' ? '美团' : '聚推客' }} {{ row.order_sn }}<br />{{ row.title }}</template>
        </el-table-column>
        <el-table-column prop="shop_name" label="店铺" width="140" />
        <el-table-column prop="pay_time" label="下单时间" width="150" />
        <el-table-column prop="commission" label="平台佣金" width="100" />
        <el-table-column label="已占用（返利/一级/二级）" width="200">
          <template #default="{ row }">{{ row.member_commission }} / {{ row.promoter_commission }} / {{ row.promoter2_commission }}</template>
        </el-table-column>
        <el-table-column label="" width="90">
          <template #default="{ row }"><el-button link type="primary" @click="pick(row)">填写</el-button></template>
        </el-table-column>
      </el-table>
      <el-pagination v-if="heldTotal > 20" class="mt-[16px]" layout="prev, pager, next" :total="heldTotal" :page-size="20" v-model:current-page="heldPage" @current-change="loadHeld" />
    </el-card>
    <el-card v-loading="owedLoading" class="mt-[16px]">
      <template #header>待扣回（余额不足）</template>
      <p>订单失效、部分退款或下调净收入时，若会员已把奖励提现，余额不足的那一笔先记在这里，其他人照常扣回。同步任务每次运行都会重试，会员有余额后自动扣回，不会重复扣。</p>
      <el-table :data="owed">
        <el-table-column label="订单">
          <template #default="{ row }">{{ row.source === 'meituan' ? '美团' : '聚推客' }} {{ row.order_sn }}<br />{{ row.title }}</template>
        </el-table-column>
        <el-table-column prop="reversal_note" label="未扣回" />
        <el-table-column prop="update_time" label="更新时间" width="150" />
      </el-table>
      <el-pagination v-if="owedTotal > 20" class="mt-[16px]" layout="prev, pager, next" :total="owedTotal" :page-size="20" v-model:current-page="owedPage" @current-change="loadOwed" />
    </el-card>
  </div>
</template>
<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import request from '@/utils/request'

const endpoint = 'baijia_tools/partner/shops'
const list = ref<any[]>([])
const total = ref(0), page = ref(1)
const loading = ref(false), saving = ref(false)
const form = reactive({ member_id: undefined as number | undefined, shop_name: '' })
async function load() {
  loading.value = true
  try {
    const { data } = await request.get(endpoint, { params: { page: page.value } })
    list.value = data.list
    total.value = data.total
  } finally { loading.value = false }
}
async function bind() {
  saving.value = true
  try {
    await request.post(endpoint, { member_id: form.member_id, shop_name: form.shop_name.trim() }, { showSuccessMessage: true })
    form.member_id = undefined
    form.shop_name = ''
    page.value = 1
    await load()
  } finally { saving.value = false }
}
async function setStatus(row: any, on: boolean) {
  await request.put(`${endpoint}/${row.id}/status`, { status: on ? 1 : 0 }, { showSuccessMessage: true })
  row.status = on ? 1 : 0
}
const held = ref<any[]>([])
const heldTotal = ref(0), heldPage = ref(1)
const heldLoading = ref(false), confirming = ref(false)
const net = reactive({ source: 'jtk', order_sn: '', net_income: '', evidence: '' })
async function loadHeld() {
  heldLoading.value = true
  try {
    const { data } = await request.get('baijia_tools/partner/net', { params: { page: heldPage.value } })
    held.value = data.list
    heldTotal.value = data.total
  } finally { heldLoading.value = false }
}
const owed = ref<any[]>([])
const owedTotal = ref(0), owedPage = ref(1), owedLoading = ref(false)
async function loadOwed() {
  owedLoading.value = true
  try {
    const { data } = await request.get('baijia_tools/partner/reversals', { params: { page: owedPage.value } })
    owed.value = data.list
    owedTotal.value = data.total
  } finally { owedLoading.value = false }
}
function pick(row: any) {
  net.source = row.source
  net.order_sn = row.order_sn
}
async function confirmNet() {
  confirming.value = true
  try {
    await request.post('baijia_tools/partner/net', { ...net, order_sn: net.order_sn.trim(), evidence: net.evidence.trim() }, { showSuccessMessage: true })
    net.order_sn = ''
    net.net_income = ''
    net.evidence = ''
    await Promise.all([loadHeld(), loadOwed()])
  } finally { confirming.value = false }
}
onMounted(() => { load(); loadHeld(); loadOwed() })
</script>
