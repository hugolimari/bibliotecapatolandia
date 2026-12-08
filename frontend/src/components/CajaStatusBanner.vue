<script setup>
import { onMounted } from 'vue'
import { RouterLink } from 'vue-router'
import { useAuthStore } from '../stores/authStore'
import { useCajaStore } from '../stores/cajaStore'
import { formatearBs, formatearFechaHora } from '../utils/format'

const authStore = useAuthStore()
const cajaStore = useCajaStore()

onMounted(() => {
  if (authStore.esPersonalOperativo && cajaStore.cajaActual === null && !cajaStore.cargando) {
    cajaStore.cargarCajaActual()
  }
})
</script>

<template>
  <div v-if="authStore.esPersonalOperativo" class="border-b border-slate-200/80 bg-white">
    <div class="mx-auto max-w-7xl px-4 py-2 sm:px-6 lg:px-8">
      <div
        v-if="cajaStore.tieneCajaAbierta"
        class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-emerald-200 bg-emerald-50/80 px-3.5 py-2 text-xs sm:text-sm"
      >
        <div class="flex flex-wrap items-center gap-2 text-emerald-900">
          <span class="inline-flex h-2.5 w-2.5 rounded-full bg-emerald-500" aria-hidden="true"></span>
          <span class="font-semibold">Caja #{{ cajaStore.cajaActual.id }} abierta</span>
          <span class="text-emerald-700">
            · Apertura: {{ formatearFechaHora(cajaStore.cajaActual.fecha_apertura) }}
          </span>
          <span class="rounded-md bg-white/80 px-2 py-0.5 font-medium text-emerald-800 ring-1 ring-emerald-200">
            Inicial: {{ formatearBs(cajaStore.cajaActual.monto_inicial) }}
          </span>
        </div>

        <div class="flex items-center gap-2">
          <RouterLink
            to="/pos"
            class="rounded-lg bg-emerald-600 px-2.5 py-1 text-xs font-semibold text-white transition hover:bg-emerald-700"
          >
            Ir al POS
          </RouterLink>
          <RouterLink
            to="/caja"
            class="rounded-lg border border-emerald-300 bg-white px-2.5 py-1 text-xs font-semibold text-emerald-800 transition hover:bg-emerald-100"
          >
            Ver / Cerrar caja
          </RouterLink>
        </div>
      </div>

      <div
        v-else
        role="status"
        class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2 text-xs sm:text-sm"
      >
        <div class="flex items-center gap-2 text-amber-900">
          <span class="inline-flex h-2.5 w-2.5 rounded-full bg-amber-500" aria-hidden="true"></span>
          <span>
            <strong class="font-semibold">Sin caja abierta:</strong>
            Abre una caja para registrar ventas POS y emitir pases de lectura.
          </span>
        </div>

        <RouterLink
          to="/caja"
          class="rounded-lg bg-amber-600 px-3 py-1 text-xs font-semibold text-white transition hover:bg-amber-700"
        >
          Abrir caja
        </RouterLink>
      </div>
    </div>
  </div>
</template>
