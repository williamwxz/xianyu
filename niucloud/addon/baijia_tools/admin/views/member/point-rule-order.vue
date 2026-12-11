<template>
    <el-form ref="formRef" :model="formData" :rules="formRules">
        <el-form-item label="" prop="point">
            <div>
                <div>
                    <span class="el-form-item__label">在线点餐/电影消费</span>
                    <el-switch v-model="formData.is_use" :active-value="1" :inactive-value="0"/>
                </div>
                <div class="flex mt-[10px]" v-show="formData.is_use">
                    <span class="el-form-item__label">每实付1元发放</span>
                    <div class="w-[70px]">
                        <el-input v-model.trim="formData.point" clearable />
                    </div>
                    <span class="ml-[10px] el-form-item__label">积分</span>
                </div>
                <div class="text-[12px] text-[#999] leading-[20px]">出取餐码/出票后发放，按实付金额向下取整；未保存过此规则时默认每1元发放1积分</div>
            </div>
        </el-form-item>
    </el-form>
</template>

<script lang="ts" setup>
import { computed, reactive, ref, watch } from 'vue'
import { FormRules } from 'element-plus'
import Test from '@/utils/test'

const props = defineProps({
    modelValue: {
        type: Object,
        default: () => {
            return {}
        }
    }
})
const emits = defineEmits(['update:modelValue'])

const formData = ref({
    is_use: 1,
    point: 1
})

const formRef = ref(null)

const formRules = reactive<FormRules>({
    point: [
        {
            validator: (rule: any, value: any, callback: Function) => {
                if (!formData.value.is_use) return callback()
                const v = String(formData.value.point ?? '')
                if (Test.empty(v)) return callback('请输入每元发放的积分数量')
                if (!/^\d+(\.\d{1,2})?$/.test(v) || Number(v) <= 0) return callback('积分数量须为大于0的数字，最多两位小数')
                callback()
            }
        }
    ]
})

const value = computed({
    get () {
        return props.modelValue
    },
    set (value) {
        emits('update:modelValue', value)
    }
})

watch(() => value.value, (nval, oval) => {
    if ((!oval || !Object.keys(oval).length) && nval && Object.keys(nval).length) {
        formData.value = value.value
    }
}, { immediate: true })

watch(() => formData.value, () => {
    value.value = formData.value
}, { deep: true })

const verify = async () => {
    let verify = true
    await formRef.value?.validate((valid) => {
        verify = valid
    })
    return verify
}

defineExpose({
    verify
})
</script>
