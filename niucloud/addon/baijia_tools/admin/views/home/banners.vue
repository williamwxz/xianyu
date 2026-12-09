<template>
  <div class="main-container">
    <el-card v-loading="loading">
      <template #header>
        <div style="display:flex;justify-content:space-between;align-items:center;">
          <span>首页动态横幅</span>
          <div>
            <el-button @click="addItem" :disabled="items.length >= 10">新增横幅</el-button>
            <el-button type="primary" :loading="saving" @click="save">保存配置</el-button>
          </div>
        </div>
      </template>
      <p style="margin-bottom:16px;color:#666;">
        配置后小程序首页顶部将自动轮播展示（建议尺寸 750×700 PNG/JPG，顶部预留天气与搜索栏空间）；列表为空或全部停用时自动展示默认插画横幅。
      </p>
      <el-table :data="items" border>
        <el-table-column label="图片地址" min-width="260">
          <template #default="{ row }">
            <el-input v-model="row.image" placeholder="https://... 或 upload/..." />
          </template>
        </el-table-column>
        <el-table-column label="标题（可选）" width="160">
          <template #default="{ row }">
            <el-input v-model="row.title" placeholder="仅后台备注" />
          </template>
        </el-table-column>
        <el-table-column label="跳转类型" width="140">
          <template #default="{ row }">
            <el-select v-model="row.link_type">
              <el-option label="无跳转" value="none" />
              <el-option label="站内服务" value="service" />
              <el-option label="站内页面" value="page" />
              <el-option label="外部小程序" value="miniProgram" />
            </el-select>
          </template>
        </el-table-column>
        <el-table-column label="跳转目标" min-width="200">
          <template #default="{ row }">
            <el-input v-model="row.target" :placeholder="row.link_type === 'service' ? '如 kfc / movie / bawangcan' : (row.link_type === 'page' ? '/addon/baijia_tools/pages/...' : '页面路径')" />
          </template>
        </el-table-column>
        <el-table-column label="排序" width="96">
          <template #default="{ row }">
            <el-input-number v-model="row.sort" :min="0" :max="999" controls-position="right" style="width:76px" />
          </template>
        </el-table-column>
        <el-table-column label="启用" width="76" align="center">
          <template #default="{ row }">
            <el-switch v-model="row.enabled" />
          </template>
        </el-table-column>
        <el-table-column label="操作" width="84" align="center">
          <template #default="{ $index }">
            <el-button type="danger" link @click="items.splice($index, 1)">删除</el-button>
          </template>
        </el-table-column>
      </el-table>
    </el-card>
  </div>
</template>
<script setup lang="ts">
import { onMounted, ref } from 'vue'
import request from '@/utils/request'

interface BannerItem {
  id: string
  title: string
  subtitle: string
  image: string
  link_type: 'none' | 'service' | 'page' | 'miniProgram'
  target: string
  app_id: string
  enabled: boolean
  sort: number
}

const endpoint = 'baijia_tools/home/banners'
const items = ref<BannerItem[]>([])
const loading = ref(false)
const saving = ref(false)

function addItem() {
  items.value.push({
    id: `banner_${Date.now()}`,
    title: '',
    subtitle: '',
    image: '',
    link_type: 'none',
    target: '',
    app_id: '',
    enabled: true,
    sort: (items.value.length + 1) * 10
  })
}

async function load() {
  loading.value = true
  try {
    const { data } = await request.get(endpoint)
    items.value = Array.isArray(data?.items) ? data.items : []
  } finally {
    loading.value = false
  }
}

async function save() {
  saving.value = true
  try {
    const { data } = await request.put(endpoint, { items: items.value }, { showSuccessMessage: true })
    if (Array.isArray(data?.items)) items.value = data.items
  } finally {
    saving.value = false
  }
}

onMounted(load)
</script>
