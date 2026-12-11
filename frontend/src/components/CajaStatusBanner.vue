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
  if (authStore.esPersonalOperativo && !cajaStore.inicializada && !cajaStore.cargando) {
    cajaStore.cargarCajaActual()
  }
})
</script>

<template>
  <div v-if="authStore.esPersonalOperativo" class="no-print border-b border-borde bg-superficie">
    <div class="mx-auto max-w-7xl px-4 py-2 sm:px-6 lg:px-8">
      <div
        v-if="cajaStore.tieneCajaAbierta"
        class="flex flex-wrap items-center justify-between gap-2 rounded-md border border-exito-borde bg-exito-fondo px-3.5 py-2 text-xs sm:text-sm"
      >
        <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1 text-tinta">
          <CheckCircle2 class="h-4 w-4 shrink-0 text-exito" :stroke-width="1.75" aria-hidden="true" />
          <span class="font-semibold text-exito tabular-nums">Caja #{{ cajaStore.cajaActual.id }} abierta</span>
          <span class="text-secundario">
            · Apertura: {{ formatearFechaHora(cajaStore.cajaActual.fecha_apertura) }}
          </span>
          <span class="rounded-md border border-borde bg-superficie px-2 py-0.5 text-xs font-semibold text-tinta tabular-nums">
            Inicial: {{ formatearBs(cajaStore.cajaActual.monto_inicial) }}
          </span>
        </div>

        <div class="flex items-center gap-2">
          <RouterLink
            to="/pos"
            class="btn-primario px-3 py-1.5 text-xs"
          >
            Ir al POS
          </RouterLink>
          <RouterLink
            to="/caja"
            class="btn-secundario px-3 py-1.5 text-xs font-semibold"
          >
            Ver / Cerrar caja
          </RouterLink>
        </div>
      </div>

      <div
        v-else
        role="status"
        class="flex flex-wrap items-center justify-between gap-2 rounded-md border border-lectura-borde bg-lectura-fondo px-3.5 py-2 text-xs sm:text-sm"
      >
        <div class="flex items-center gap-2 text-tinta">
          <AlertCircle class="h-4 w-4 shrink-0 text-lectura" :stroke-width="1.75" aria-hidden="true" />
          <span>
            <strong class="font-semibold text-lectura">Sin caja abierta:</strong>
            Abre una caja para registrar ventas POS y emitir pases de lectura.
          </span>
        </div>

        <RouterLink
          to="/caja"
          class="btn-lectura px-3 py-1.5 text-xs"
        >
          Abrir caja
        </RouterLink>
      </div>
    </div>
  </div>
</template>
