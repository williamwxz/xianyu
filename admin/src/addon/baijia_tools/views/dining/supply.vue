<template>
  <div class="main-container">
    <el-card v-loading="loading">
      <template #header>肯德基点餐货源</template>
      <el-form label-width="100px">
        <el-form-item label="新单货源">
          <el-select v-model="selected" :disabled="loading || saving">
            <el-option v-for="item in options" :key="item.value" :label="item.label" :value="item.value" />
          </el-select>
        </el-form-item>
        <el-form-item label="让利比例">
          <el-input-number v-model="sharePercent" :min="0" :max="100" :step="5" :precision="0" :disabled="loading || saving" />
          <span class="ml-[10px]">%</span>
        </el-form-item>
        <el-form-item>
          <el-button type="primary" :disabled="loading || !selected || !dirty" :loading="saving" @click="save">保存</el-button>
          <el-button v-if="!saved" :disabled="loading" @click="load">重新加载</el-button>
        </el-form-item>
      </el-form>
      <p>保存后，新订单使用所选货源。已付款订单继续通过原货源出餐、查码和退款。</p>
      <p>让利比例：供应商返回门店原价和更低的渠道价时，会员实付 = 门店原价 − (门店原价 − 渠道价) × 让利比例，其余差价为平台收入。0% 按门店原价收款，100% 按渠道价收款。只作用于新报价；供应商核价总额低于门店原价时（如星巴克）不再额外让利。</p>
    </el-card>
  </div>
</template>
<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import request from '@/utils/request'

const endpoint = 'baijia_tools/kfc/supply'
const options = ref<{label:string, value:string}[]>([])
const selected = ref(''), saved = ref('')
const sharePercent = ref(50), savedPercent = ref(50)
const loading = ref(false), saving = ref(false)
const dirty = computed(() => selected.value !== saved.value || sharePercent.value !== savedPercent.value)
async function load() {
  loading.value = true
  try {
    const { data } = await request.get(endpoint)
    options.value = data.options
    selected.value = saved.value = data.source
    sharePercent.value = savedPercent.value = Math.round(Number(data.share_rate ?? 0.5) * 100)
  } finally { loading.value = false }
}
async function save() {
  saving.value = true
  try {
    await request.put(endpoint, { source:selected.value, share_rate:sharePercent.value / 100 }, { showSuccessMessage:true })
    saved.value = selected.value
    savedPercent.value = sharePercent.value
  } finally { saving.value = false }
}
onMounted(load)
</script>
