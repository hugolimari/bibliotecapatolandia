<script setup>
import { RouterView } from 'vue-router'
import AppNavbar from './components/AppNavbar.vue'
import CajaStatusBanner from './components/CajaStatusBanner.vue'
import ChatbotWidget from './components/ChatbotWidget.vue'
</script>

<template>
  <div class="min-h-screen bg-[#FAF8F5] text-[#1C1917] font-sans">
    <a
      href="#contenido-principal"
      class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-md focus:border focus:border-[#E7E2D8] focus:bg-white focus:px-3 focus:py-2 focus:text-sm focus:font-semibold focus:text-[#1B4332]"
    >
      Saltar al contenido
    </a>
    <AppNavbar />
    <CajaStatusBanner />
    <main id="contenido-principal" tabindex="-1" class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8 focus:outline-none">
      <RouterView />
    </main>
    <ChatbotWidget />
  </div>
</template>
