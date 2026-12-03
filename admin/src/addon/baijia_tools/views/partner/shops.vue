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
    const { data } = await request.get(endpoint, { page: page.value })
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
onMounted(load)
</script>
