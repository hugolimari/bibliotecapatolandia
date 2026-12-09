<script setup>
import { onMounted, ref } from 'vue'
import { AlertCircle, CalendarClock, RefreshCw } from 'lucide-vue-next'
import api, { extraerMensajeError } from '../../services/api'
import { formatearFecha, normalizarHoraHM } from '../../utils/format'

const turnos = ref([])
const cargando = ref(false)
const errorGeneral = ref('')

async function cargarMisTurnos() {
  cargando.value = true
  errorGeneral.value = ''
  try {
    const { data } = await api.get('/turnos/mis-turnos')
    turnos.value = Array.isArray(data) ? data : []
  } catch (err) {
    errorGeneral.value = extraerMensajeError(err, 'No se pudieron cargar tus turnos asignados.')
  } finally {
    cargando.value = false
  }
}

onMounted(() => {
  cargarMisTurnos()
})
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#E7E2D8] pb-4">
      <div>
        <h1 class="font-serif text-2xl font-semibold tracking-tight text-[#1C1917] sm:text-3xl">
          Mis Turnos
        </h1>
        <p class="mt-1 text-sm text-[#57534E]">
          Horarios laborales asignados a tu cuenta por gerencia.
        </p>
      </div>
      <button
        type="button"
        class="inline-flex items-center gap-1.5 rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3.5 py-2 text-sm font-medium text-[#1C1917] transition hover:bg-[#F5F2EB]"
        @click="cargarMisTurnos"
      >
        <RefreshCw class="h-4 w-4 text-[#57534E]" :stroke-width="1.75" aria-hidden="true" />
        <span>Refrescar</span>
      </button>
    </div>

    <div v-if="errorGeneral" role="alert" class="flex items-center gap-2 rounded-md border border-[#FECACA] bg-[#FEF2F2] px-4 py-3 text-sm text-[#991B1B]">
      <AlertCircle class="h-4 w-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
      <span>{{ errorGeneral }}</span>
    </div>

    <section class="rounded-lg border border-[#E7E2D8] bg-[#FFFFFF]">
      <div class="flex items-center justify-between border-b border-[#E7E2D8] px-5 py-3.5">
        <div class="flex items-center gap-2">
          <CalendarClock class="h-4 w-4 text-[#1B4332]" :stroke-width="1.75" aria-hidden="true" />
          <h2 id="tabla-mis-turnos-titulo" class="font-serif text-lg font-semibold text-[#1C1917]">
            Calendario de turnos
          </h2>
        </div>
        <span class="text-xs font-medium text-[#57534E] tabular-nums">{{ turnos.length }} turnos</span>
      </div>

      <div tabindex="0" role="region" aria-labelledby="tabla-mis-turnos-titulo" class="overflow-x-auto">
        <table class="min-w-full divide-y divide-[#E7E2D8] text-sm">
          <thead class="border-b border-[#E7E2D8] bg-[#FAF8F5] text-left text-xs font-semibold uppercase tracking-wider text-[#57534E]">
            <tr>
              <th scope="col" class="px-4 py-2.5">Fecha</th>
              <th scope="col" class="px-4 py-2.5">Horario</th>
              <th scope="col" class="px-4 py-2.5">Observaciones</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-[#E7E2D8] bg-[#FFFFFF]">
            <tr v-if="cargando">
              <td colspan="3" class="px-4 py-6 text-center text-[#57534E]">Cargando turnos...</td>
            </tr>
            <tr v-else-if="turnos.length === 0">
              <td colspan="3" class="px-4 py-6 text-center text-[#57534E]">No tienes turnos asignados aún.</td>
            </tr>
            <tr v-for="t in turnos" :key="t.id" class="transition-colors hover:bg-[#F5F2EB]">
              <td class="whitespace-nowrap px-4 py-2.5 font-semibold text-[#1C1917] tabular-nums">
                {{ formatearFecha(t.fecha) }}
              </td>
              <td class="whitespace-nowrap px-4 py-2.5 font-mono text-xs font-semibold text-[#1B4332] tabular-nums">
                {{ normalizarHoraHM(t.hora_inicio) }} – {{ normalizarHoraHM(t.hora_fin) }}
              </td>
              <td class="px-4 py-2.5 text-xs text-[#57534E]">{{ t.observaciones || '—' }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</template>
