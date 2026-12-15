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
    <header class="flex flex-wrap items-end justify-between gap-3 border-b border-borde pb-4">
      <div>
        <p class="font-mono text-[0.6875rem] uppercase tracking-[0.12em] text-mist">
          Programación personal
        </p>
        <h1 class="mt-1 font-serif text-3xl font-semibold tracking-tight text-espresso">
          Mis Turnos
        </h1>
        <p class="mt-1 text-sm text-mist">
          Horarios laborales asignados a tu cuenta por gerencia.
        </p>
      </div>
      <button type="button" class="btn-secundario text-xs" @click="cargarMisTurnos">
        <RefreshCw class="h-3.5 w-3.5 text-mist" :stroke-width="1.75" aria-hidden="true" />
        <span>Refrescar</span>
      </button>
    </header>

    <div v-if="errorGeneral" role="alert" class="alerta-error">
      <AlertCircle class="h-4 w-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
      <span>{{ errorGeneral }}</span>
    </div>

    <section class="panel-editorial overflow-hidden">
      <div class="flex items-center justify-between border-b border-borde px-5 py-3.5">
        <div class="flex items-center gap-2">
          <CalendarClock class="h-4 w-4 text-midnight" :stroke-width="1.75" aria-hidden="true" />
          <h2 id="tabla-mis-turnos-titulo" class="font-serif text-xl font-semibold text-espresso">
            Calendario de turnos
          </h2>
        </div>
        <span class="font-mono text-xs text-mist">{{ turnos.length }} turnos</span>
      </div>

      <div tabindex="0" role="region" aria-labelledby="tabla-mis-turnos-titulo" class="tabla-wrapper">
        <table class="tabla-operativa">
          <thead>
            <tr>
              <th scope="col">Fecha</th>
              <th scope="col">Horario</th>
              <th scope="col">Observaciones</th>
            </tr>
          </thead>
          <tbody class="bg-superficie">
            <tr v-if="cargando">
              <td colspan="3" class="py-6 text-center font-mono text-xs text-mist">Cargando turnos...</td>
            </tr>
            <tr v-else-if="turnos.length === 0">
              <td colspan="3" class="py-6 text-center text-sm text-mist">No tienes turnos asignados aún.</td>
            </tr>
            <tr v-for="t in turnos" :key="t.id">
              <td class="whitespace-nowrap font-mono text-xs font-semibold text-espresso">
                {{ formatearFecha(t.fecha) }}
              </td>
              <td class="whitespace-nowrap font-mono text-xs font-semibold text-midnight">
                {{ normalizarHoraHM(t.hora_inicio) }} – {{ normalizarHoraHM(t.hora_fin) }}
              </td>
              <td class="text-xs text-mist">{{ t.observaciones || '—' }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</template>
