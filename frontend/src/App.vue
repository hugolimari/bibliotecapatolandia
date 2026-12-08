<script setup>
import { RouterView } from 'vue-router'
import AppNavbar from './components/AppNavbar.vue'
import CajaStatusBanner from './components/CajaStatusBanner.vue'
import ChatbotWidget from './components/ChatbotWidget.vue'
</script>

<template>
  <div class="min-h-screen bg-slate-50 text-slate-900">
    <AppNavbar />
    <CajaStatusBanner />
    <main class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
      <RouterView />
    </main>
    <ChatbotWidget />
  </div>
</template>
