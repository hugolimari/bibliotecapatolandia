<script setup>
import { onMounted } from 'vue'
import { RouterLink } from 'vue-router'
import { AlertCircle, CheckCircle2 } from 'lucide-vue-next'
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
  <div v-if="authStore.esPersonalOperativo" class="border-b border-[#E7E2D8] bg-[#FFFFFF]">
    <div class="mx-auto max-w-7xl px-4 py-2 sm:px-6 lg:px-8">
      <div
        v-if="cajaStore.tieneCajaAbierta"
        class="flex flex-wrap items-center justify-between gap-2 rounded-md border border-[#BBDEC8] bg-[#EEF6F1] px-3.5 py-2 text-xs sm:text-sm"
      >
        <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1 text-[#1C1917]">
          <CheckCircle2 class="h-4 w-4 shrink-0 text-[#166534]" :stroke-width="1.75" aria-hidden="true" />
          <span class="font-semibold text-[#166534] tabular-nums">Caja #{{ cajaStore.cajaActual.id }} abierta</span>
          <span class="text-[#57534E]">
            · Apertura: {{ formatearFechaHora(cajaStore.cajaActual.fecha_apertura) }}
          </span>
          <span class="rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-2 py-0.5 text-xs font-semibold text-[#1C1917] tabular-nums">
            Inicial: {{ formatearBs(cajaStore.cajaActual.monto_inicial) }}
          </span>
        </div>

        <div class="flex items-center gap-2">
          <RouterLink
            to="/pos"
            class="rounded-md bg-[#1B4332] px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-[#143326]"
          >
            Ir al POS
          </RouterLink>
          <RouterLink
            to="/caja"
            class="rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-1.5 text-xs font-semibold text-[#1C1917] transition hover:bg-[#F5F2EB]"
          >
            Ver / Cerrar caja
          </RouterLink>
        </div>
      </div>

      <div
        v-else
        role="status"
        class="flex flex-wrap items-center justify-between gap-2 rounded-md border border-[#FDE68A] bg-[#FEF3C7] px-3.5 py-2 text-xs sm:text-sm"
      >
        <div class="flex items-center gap-2 text-[#1C1917]">
          <AlertCircle class="h-4 w-4 shrink-0 text-[#B45309]" :stroke-width="1.75" aria-hidden="true" />
          <span>
            <strong class="font-semibold text-[#B45309]">Sin caja abierta:</strong>
            Abre una caja para registrar ventas POS y emitir pases de lectura.
          </span>
        </div>

        <RouterLink
          to="/caja"
          class="rounded-md bg-[#B45309] px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-[#92400E]"
        >
          Abrir caja
        </RouterLink>
      </div>
    </div>
  </div>
</template>
