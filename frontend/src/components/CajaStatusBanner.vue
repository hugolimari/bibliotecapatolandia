<script setup>
import { computed, onMounted } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import { ArrowUpRight } from 'lucide-vue-next'
import { useAuthStore } from '../stores/authStore'
import { useCajaStore } from '../stores/cajaStore'
import { formatearBs, formatearFechaHora } from '../utils/format'

const authStore = useAuthStore()
const cajaStore = useCajaStore()
const route = useRoute()

const estaEnPos = computed(() => route.path === '/pos')
const estaEnCaja = computed(() => route.path === '/caja')

onMounted(() => {
  if (authStore.esPersonalOperativo && !cajaStore.inicializada && !cajaStore.cargando) {
    cajaStore.cargarCajaActual()
  }
})
</script>

<template>
  <div
    v-if="authStore.esPersonalOperativo"
    class="no-print flex h-12 shrink-0 items-center justify-between gap-3 border-b border-borde bg-superficie px-4 lg:px-6"
  >
    <template v-if="cajaStore.tieneCajaAbierta">
      <div class="flex min-w-0 items-center gap-3 text-xs sm:text-sm">
        <span class="inline-flex shrink-0 items-center gap-2 font-medium text-espresso">
          <span class="h-2 w-2 rounded-full bg-exito" aria-hidden="true"></span>
          <span class="font-mono font-semibold text-exito">Caja #{{ cajaStore.cajaActual.id }} abierta</span>
        </span>

        <span class="hidden text-borde-fuerte sm:inline" aria-hidden="true">|</span>

        <span class="hidden truncate font-mono text-xs text-mist md:inline">
          Apertura {{ formatearFechaHora(cajaStore.cajaActual.fecha_apertura) }}
        </span>

        <span class="hidden text-borde-fuerte md:inline" aria-hidden="true">|</span>

        <span class="hidden shrink-0 font-mono text-xs text-espresso sm:inline">
          Inicial: <strong class="font-semibold">{{ formatearBs(cajaStore.cajaActual.monto_inicial) }}</strong>
        </span>
      </div>

      <div class="flex shrink-0 items-center gap-2">
        <RouterLink
          v-if="!estaEnPos"
          to="/pos"
          class="inline-flex items-center gap-1 rounded-[4px] bg-midnight px-3 py-1.5 text-xs font-medium text-superficie transition-colors hover:bg-midnight-elevated"
        >
          <span>Ir al POS</span>
          <ArrowUpRight class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
        </RouterLink>
        <RouterLink
          v-if="!estaEnCaja"
          to="/caja"
          class="inline-flex items-center rounded-[4px] border border-borde-fuerte bg-superficie px-3 py-1.5 text-xs font-medium text-espresso transition-colors hover:border-espresso hover:bg-papel-alt"
        >
          Ver / Cerrar caja
        </RouterLink>
      </div>
    </template>

    <template v-else>
      <div role="status" class="flex min-w-0 items-center gap-2.5 text-xs sm:text-sm">
        <span class="h-2 w-2 shrink-0 rounded-full bg-advertencia" aria-hidden="true"></span>
        <span class="truncate text-espresso">
          <strong class="font-semibold text-advertencia">Caja cerrada</strong>
          <span class="hidden text-mist sm:inline"> — Abre una caja para registrar ventas y pases de sala.</span>
        </span>
      </div>

      <RouterLink
        v-if="!estaEnCaja"
        to="/caja"
        class="inline-flex shrink-0 items-center rounded-[4px] bg-leather px-3 py-1.5 text-xs font-medium text-superficie transition-colors hover:bg-leather-hover"
      >
        Abrir caja
      </RouterLink>
    </template>
  </div>
</template>
