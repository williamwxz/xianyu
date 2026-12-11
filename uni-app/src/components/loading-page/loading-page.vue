<template>
	<rabbit-loading mode="page" :show="props.loading" :bg-color="props.bgColor" />
</template>

<script setup lang="ts">
import rabbitLoading from '@/components/rabbit-loading/rabbit-loading.vue'

const props = defineProps({
	loading: {
		type: Boolean,
		default: false
	},
	iconSize: {
		type: [String, Number],
		default: 30
	},
	bgColor: {
		type: String,
		default: "rgb(248,248,248)"
	}
});
</script>
