<template>
    <slot />
    <rabbit-loading mode="overlay" :show="rabbitLoadingState.visible" :text="rabbitLoadingState.title" :mask="rabbitLoadingState.mask" :size="180" />
    <!-- #ifdef APP-PLUS -->
    <update-version ref="updateVersionRef"/>
    <!-- #endif -->
</template>

<script setup lang="ts">
import { ref, watch } from 'vue'
import useSystemStore from '@/stores/system'
import updateVersion from '@/components/update-version/update-version.vue'
import rabbitLoading from '@/components/rabbit-loading/rabbit-loading.vue'
import { rabbitLoadingState } from '@/utils/rabbitLoading'
</script>

<style lang="scss">
</style>