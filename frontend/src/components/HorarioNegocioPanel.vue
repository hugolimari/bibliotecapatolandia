<script setup>
import { onMounted, ref } from 'vue'
import { AlertCircle, CheckCircle2, Clock } from 'lucide-vue-next'
import { useHorariosStore } from '../stores/horariosStore'
import { extraerMensajeError } from '../services/api'

const horariosStore = useHorariosStore()

const borrador = ref([])
const guardando = ref(false)
const error = ref('')
const exito = ref('')

function clonarDesdeStore() {
  borrador.value = horariosStore.dias.map((d) => ({
    dia_semana: Number(d.dia_semana),
    nombre_dia: d.nombre_dia,
    abierto: Boolean(d.abierto),
    abierto_todo_el_dia: Boolean(d.abierto_todo_el_dia),
    hora_apertura: String(d.hora_apertura || '08:30').slice(0, 5),
    hora_cierre: String(d.hora_cierre || '20:30').slice(0, 5),
  }))
}

async function cargar() {
  await horariosStore.cargarHorarios(true)
  clonarDesdeStore()
}

function aplicarTodoElDiaPruebas() {
  error.value = ''
  exito.value = ''
  borrador.value = borrador.value.map((d) => ({
    ...d,
    abierto: true,
    abierto_todo_el_dia: true,
    hora_apertura: '00:00',
    hora_cierre: '23:59',
  }))
}

function aplicarHorarioHabitual() {
  error.value = ''
  exito.value = ''
  borrador.value = borrador.value.map((d) => {
    if (d.dia_semana >= 1 && d.dia_semana <= 5) {
      return { ...d, abierto: true, abierto_todo_el_dia: false, hora_apertura: '08:30', hora_cierre: '20:30' }
    }
    if (d.dia_semana === 6) {
      return { ...d, abierto: true, abierto_todo_el_dia: false, hora_apertura: '09:30', hora_cierre: '19:00' }
    }
    return { ...d, abierto: false, abierto_todo_el_dia: false, hora_apertura: '09:30', hora_cierre: '19:00' }
  })
}

async function guardar() {
  error.value = ''
  exito.value = ''

  for (const d of borrador.value) {
    if (d.abierto && !d.abierto_todo_el_dia && d.hora_cierre <= d.hora_apertura) {
      error.value = `${d.nombre_dia}: la hora de cierre debe ser posterior a la hora de apertura.`
      return
    }
  }

  guardando.value = true
  try {
    await horariosStore.guardarHorarios(
      borrador.value.map((d) => ({
        dia_semana: d.dia_semana,
        abierto: d.abierto,
        abierto_todo_el_dia: d.abierto ? d.abierto_todo_el_dia : false,
        hora_apertura: d.abierto_todo_el_dia ? '00:00' : d.hora_apertura,
        hora_cierre: d.abierto_todo_el_dia ? '23:59' : d.hora_cierre,
      })),
    )
    clonarDesdeStore()
    exito.value = 'Horarios de atención actualizados. Ya aplican en pases, footer público y chatbot.'
  } catch (err) {
    error.value = extraerMensajeError(err, 'No se pudieron guardar los horarios de atención.')
  } finally {
    guardando.value = false
  }
}

onMounted(cargar)
</script>

<template>
  <section
    id="panel-personal-horarios"
    role="tabpanel"
    aria-labelledby="tab-personal-horarios"
    class="panel-editorial space-y-5 p-5"
  >
    <div class="flex flex-wrap items-start justify-between gap-3 border-b border-borde pb-4">
      <div>
        <div class="flex items-center gap-2">
          <Clock class="h-4 w-4 text-leather" :stroke-width="1.75" aria-hidden="true" />
          <h2 class="font-serif text-xl font-semibold text-espresso">Horario de apertura y cierre</h2>
        </div>
        <p class="mt-1 text-xs text-mist">
          Controla cuándo se permiten emitir pases por hora o hasta el cierre, el pie de página público y las respuestas del chatbot.
        </p>
      </div>

      <div class="flex flex-wrap gap-2">
        <button type="button" class="btn-secundario px-3 py-1.5 text-xs" @click="aplicarTodoElDiaPruebas">
          Abrir todo el día (pruebas)
        </button>
        <button type="button" class="btn-secundario px-3 py-1.5 text-xs" @click="aplicarHorarioHabitual">
          Horario habitual (L–V / Sáb)
        </button>
      </div>
    </div>

    <div v-if="error" role="alert" class="alerta-error text-xs">
      <AlertCircle class="h-4 w-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
      <span>{{ error }}</span>
    </div>

    <div v-if="exito" role="status" class="alerta-exito text-xs">
      <CheckCircle2 class="h-4 w-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
      <span>{{ exito }}</span>
    </div>

    <form class="space-y-4" @submit.prevent="guardar">
      <div class="overflow-x-auto border border-borde">
        <table class="tabla-operativa">
          <thead>
            <tr>
              <th scope="col">Día</th>
              <th scope="col">Abierto</th>
              <th scope="col">Todo el día (24 h)</th>
              <th scope="col">Apertura</th>
              <th scope="col">Cierre</th>
            </tr>
          </thead>
          <tbody class="bg-superficie">
            <tr v-for="dia in borrador" :key="dia.dia_semana">
              <td class="font-semibold text-espresso">{{ dia.nombre_dia }}</td>
              <td>
                <label class="inline-flex cursor-pointer items-center gap-2 text-xs text-espresso">
                  <input v-model="dia.abierto" type="checkbox" />
                  <span>{{ dia.abierto ? 'Sí' : 'Cerrado' }}</span>
                </label>
              </td>
              <td>
                <label class="inline-flex cursor-pointer items-center gap-2 text-xs text-espresso" :class="{ 'opacity-45': !dia.abierto }">
                  <input
                    v-model="dia.abierto_todo_el_dia"
                    type="checkbox"
                    :disabled="!dia.abierto"
                  />
                  <span>24 h</span>
                </label>
              </td>
              <td>
                <input
                  v-model="dia.hora_apertura"
                  type="time"
                  :disabled="!dia.abierto || dia.abierto_todo_el_dia"
                  :aria-label="`Hora de apertura ${dia.nombre_dia}`"
                  class="input-editorial w-32 py-1 font-mono text-xs disabled:opacity-45"
                />
              </td>
              <td>
                <input
                  v-model="dia.hora_cierre"
                  type="time"
                  :disabled="!dia.abierto || dia.abierto_todo_el_dia"
                  :aria-label="`Hora de cierre ${dia.nombre_dia}`"
                  class="input-editorial w-32 py-1 font-mono text-xs disabled:opacity-45"
                />
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="font-mono text-[0.6875rem] text-mist">
          Los cambios se aplican inmediatamente al guardar.
        </p>
        <button type="submit" :disabled="guardando" class="btn-primario px-4 py-2 text-xs">
          {{ guardando ? 'Guardando...' : 'Guardar horarios' }}
        </button>
      </div>
    </form>
  </section>
</template>
