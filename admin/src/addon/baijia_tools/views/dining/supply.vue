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
        <el-form-item>
          <el-button type="primary" :disabled="loading || !selected || selected === saved" :loading="saving" @click="save">保存</el-button>
          <el-button v-if="!saved" :disabled="loading" @click="load">重新加载</el-button>
        </el-form-item>
      </el-form>
      <p>保存后，新订单使用所选货源。已付款订单继续通过原货源出餐、查码和退款。</p>
    </el-card>
  </div>
</template>
<script setup lang="ts">
import { onMounted, ref } from 'vue'
import request from '@/utils/request'

const endpoint = 'baijia_tools/kfc/supply'
const options = ref<{label:string, value:string}[]>([])
const selected = ref(''), saved = ref('')
const loading = ref(false), saving = ref(false)
async function load() {
  loading.value = true
  try {
    const { data } = await request.get(endpoint)
    options.value = data.options
    selected.value = saved.value = data.source
  } finally { loading.value = false }
}
async function save() {
  saving.value = true
  try {
    await request.put(endpoint, { source:selected.value }, { showSuccessMessage:true })
    saved.value = selected.value
  } finally { saving.value = false }
}
onMounted(load)
</script>
