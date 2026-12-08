<script setup>
import { computed, onMounted, ref } from 'vue'
import api, { extraerMensajeError } from '../../services/api'
import { formatearBs, formatearFechaHora, siguientePeriodoYYYYMM } from '../../utils/format'

const predicciones = ref([])
const cargando = ref(false)
const generando = ref(false)
const errorGeneral = ref('')
const mensajeExito = ref('')

const periodoFiltro = ref('')
const periodoObjetivo = ref(siguientePeriodoYYYYMM())

const maxDemanda = computed(() => {
  if (predicciones.value.length === 0) return 1
  return Math.max(1, ...predicciones.value.map((p) => Number(p.demanda_estimada || 0)))
})

const totalUnidadesEstimadas = computed(() =>
  predicciones.value.reduce((acc, p) => acc + Number(p.demanda_estimada || 0), 0),
)

const librosRequierenReposicion = computed(() =>
  predicciones.value.filter(
    (p) => p.libro && Number(p.demanda_estimada) > Number(p.libro.stock_venta),
  ).length,
)

function anchoBarraDemanda(demanda) {
  const porcentaje = Math.round((Number(demanda || 0) / maxDemanda.value) * 100)
  return `${Math.max(4, Math.min(100, porcentaje))}%`
}

function claseConfianza(confianza) {
  const val = Number(confianza || 0)
  if (val >= 80) return 'bg-emerald-500'
  if (val >= 65) return 'bg-indigo-500'
  return 'bg-amber-500'
}

async function cargarPredicciones() {
  cargando.value = true
  errorGeneral.value = ''
  try {
    const params = {}
    if (periodoFiltro.value.trim()) {
      params.periodo = periodoFiltro.value.trim()
    }
    const { data } = await api.get('/ia/predicciones', { params })
    predicciones.value = Array.isArray(data) ? data : []
  } catch (err) {
    errorGeneral.value = extraerMensajeError(err, 'No se pudieron cargar las predicciones de demanda.')
  } finally {
    cargando.value = false
  }
}

async function generarPredicciones() {
  const periodo = periodoObjetivo.value.trim()
  if (!/^\d{4}-(0[1-9]|1[0-2])$/.test(periodo)) {
    errorGeneral.value = 'El periodo objetivo debe tener el formato YYYY-MM (ej. 2027-01).'
    return
  }

  generando.value = true
  errorGeneral.value = ''
  mensajeExito.value = ''

  try {
    const { data } = await api.post('/ia/predicciones/generar', {
      periodo_objetivo: periodo,
    })
    predicciones.value = Array.isArray(data) ? data : []
    periodoFiltro.value = periodo
    mensajeExito.value = `Predicciones generadas y actualizadas para el periodo ${periodo} (${predicciones.value.length} libros).`
  } catch (err) {
    errorGeneral.value = extraerMensajeError(
      err,
      'No se pudo ejecutar la predicción con el microservicio de IA.',
    )
  } finally {
    generando.value = false
  }
}

onMounted(() => {
  cargarPredicciones()
})
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Predicción de Demanda (IA)</h1>
        <p class="text-sm text-slate-600">
          Pronóstico mensual generado con <code class="rounded bg-slate-100 px-1 text-xs">scikit-learn</code> en FastAPI
          y persistido idempotente por libro y periodo.
        </p>
      </div>
    </div>

    <div class="grid gap-4 lg:grid-cols-12">
      <!-- Generar nuevo periodo -->
      <section class="rounded-2xl border border-indigo-200 bg-white p-5 shadow-sm lg:col-span-6">
        <h2 class="text-base font-bold text-slate-900">Generar predicciones para un periodo</h2>
        <p class="mt-0.5 text-xs text-slate-500">
          Ejecuta el modelo sobre el historial real de ventas y actualiza los registros del mes seleccionado.
        </p>

        <form class="mt-4 flex flex-wrap items-end gap-3" @submit.prevent="generarPredicciones">
          <div>
            <label for="pred-periodo-objetivo" class="mb-1 block text-xs font-semibold text-slate-700">
              Periodo objetivo (YYYY-MM)
            </label>
            <input
              id="pred-periodo-objetivo"
              v-model="periodoObjetivo"
              type="month"
              required
              class="rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none"
            />
          </div>
          <button
            type="submit"
            :disabled="generando"
            class="rounded-xl bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-700 disabled:opacity-60"
          >
            {{ generando ? 'Calculando con IA...' : 'Generar predicciones IA' }}
          </button>
        </form>
      </section>

      <!-- Filtrar periodo existente -->
      <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm lg:col-span-6">
        <h2 class="text-base font-bold text-slate-900">Consultar predicciones guardadas</h2>
        <p class="mt-0.5 text-xs text-slate-500">
          Filtra por un mes específico o deja el campo vacío para ver todo el histórico generado.
        </p>

        <form class="mt-4 flex flex-wrap items-end gap-3" @submit.prevent="cargarPredicciones">
          <div>
            <label for="pred-filtro-periodo" class="mb-1 block text-xs font-semibold text-slate-700">
              Filtrar periodo
            </label>
            <input
              id="pred-filtro-periodo"
              v-model="periodoFiltro"
              type="month"
              class="rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none"
            />
          </div>
          <button
            type="submit"
            :disabled="cargando"
            class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800"
          >
            Filtrar
          </button>
          <button
            type="button"
            class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
            @click="
              periodoFiltro = '';
              cargarPredicciones();
            "
          >
            Ver todos
          </button>
        </form>
      </section>
    </div>

    <div v-if="errorGeneral" role="alert" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
      {{ errorGeneral }}
    </div>

    <div v-if="mensajeExito" role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
      {{ mensajeExito }}
    </div>

    <div class="grid gap-4 sm:grid-cols-3">
      <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
        <p class="text-xs font-medium text-slate-500">Predicciones mostradas</p>
        <p class="mt-1 text-2xl font-bold text-slate-900">{{ predicciones.length }}</p>
      </div>
      <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
        <p class="text-xs font-medium text-slate-500">Demanda total estimada</p>
        <p class="mt-1 text-2xl font-bold text-indigo-700">{{ totalUnidadesEstimadas }} unid.</p>
      </div>
      <div class="rounded-2xl border border-amber-200 bg-amber-50 p-4 shadow-sm">
        <p class="text-xs font-semibold text-amber-800">Títulos con reposición sugerida</p>
        <p class="mt-1 text-2xl font-bold text-amber-950">{{ librosRequierenReposicion }}</p>
      </div>
    </div>

    <section class="rounded-2xl border border-slate-200 bg-white shadow-sm">
      <div class="border-b border-slate-100 px-5 py-4">
        <h2 id="tabla-predicciones-titulo" class="text-base font-bold text-slate-900">
          Resultados de demanda estimada y confianza
        </h2>
      </div>

      <div tabindex="0" role="region" aria-labelledby="tabla-predicciones-titulo" class="overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
          <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
            <tr>
              <th class="px-4 py-3">Periodo</th>
              <th class="px-4 py-3">Libro</th>
              <th class="px-4 py-3">Stock Venta / Precio</th>
              <th class="px-4 py-3">Demanda estimada</th>
              <th class="px-4 py-3">Confianza</th>
              <th class="px-4 py-3">Sugerencia</th>
              <th class="px-4 py-3">Generado</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 bg-white">
            <tr v-if="cargando || generando">
              <td colspan="7" class="px-4 py-8 text-center text-slate-500">
                {{ generando ? 'Entrenando y calculando predicciones...' : 'Cargando predicciones...' }}
              </td>
            </tr>
            <tr v-else-if="predicciones.length === 0">
              <td colspan="7" class="px-4 py-8 text-center text-slate-500">
                No hay predicciones guardadas aún. Selecciona un periodo y presiona "Generar predicciones IA".
              </td>
            </tr>
            <tr v-for="pred in predicciones" :key="pred.id" class="hover:bg-slate-50/70">
              <td class="whitespace-nowrap px-4 py-3 font-mono text-xs font-bold text-slate-800">
                {{ pred.periodo }}
              </td>
              <td class="px-4 py-3">
                <p class="font-semibold text-slate-900">{{ pred.libro?.titulo || `Libro #${pred.libro_id}` }}</p>
                <p class="text-xs text-slate-500">
                  {{ pred.libro?.autor }} · {{ pred.libro?.categoria }}
                </p>
              </td>
              <td class="whitespace-nowrap px-4 py-3 text-xs text-slate-700">
                <span class="font-semibold">{{ pred.libro?.stock_venta ?? '—' }} unid.</span>
                <span class="block text-slate-400">{{ formatearBs(pred.libro?.precio_venta) }}</span>
              </td>
              <td class="min-w-[11rem] px-4 py-3">
                <div class="flex items-center justify-between text-xs font-bold text-slate-900">
                  <span>{{ pred.demanda_estimada }} unid.</span>
                </div>
                <div class="mt-1 h-2 w-full overflow-hidden rounded-full bg-slate-100">
                  <div
                    class="h-full rounded-full bg-indigo-600 transition-all"
                    :style="{ width: anchoBarraDemanda(pred.demanda_estimada) }"
                  ></div>
                </div>
              </td>
              <td class="min-w-[9rem] px-4 py-3">
                <div class="flex items-center justify-between text-xs font-semibold text-slate-700">
                  <span>{{ Number(pred.confianza).toFixed(2) }}%</span>
                </div>
                <div class="mt-1 h-2 w-full overflow-hidden rounded-full bg-slate-100">
                  <div
                    class="h-full rounded-full transition-all"
                    :class="claseConfianza(pred.confianza)"
                    :style="{ width: `${Math.min(100, Math.max(0, Number(pred.confianza || 0)))}%` }"
                  ></div>
                </div>
              </td>
              <td class="whitespace-nowrap px-4 py-3 text-xs">
                <span
                  v-if="pred.libro && pred.demanda_estimada > pred.libro.stock_venta"
                  class="rounded-full bg-amber-100 px-2.5 py-0.5 font-semibold text-amber-800"
                >
                  Reponer +{{ pred.demanda_estimada - pred.libro.stock_venta }}
                </span>
                <span
                  v-else
                  class="rounded-full bg-emerald-50 px-2.5 py-0.5 font-semibold text-emerald-700"
                >
                  Stock cubierto
                </span>
              </td>
              <td class="whitespace-nowrap px-4 py-3 text-xs text-slate-500">
                {{ formatearFechaHora(pred.generado_en) }}
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</template>
