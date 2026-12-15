<script setup>
import { computed } from 'vue'
import { RouterView, useRoute } from 'vue-router'
import AppLayout from './layouts/AppLayout.vue'
import PublicLayout from './layouts/PublicLayout.vue'
import ChatbotWidget from './components/ChatbotWidget.vue'

const route = useRoute()

const usarAppLayout = computed(() => Boolean(route.meta?.requiresAuth))
</script>

<template>
  <AppLayout v-if="usarAppLayout">
    <RouterView />
  </AppLayout>
  <PublicLayout v-else>
    <RouterView />
  </PublicLayout>

  <ChatbotWidget />
</template>
