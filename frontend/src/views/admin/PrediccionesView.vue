<script setup>
import { computed, onMounted, ref } from 'vue'
import { AlertCircle, CheckCircle2, Filter, TrendingUp } from 'lucide-vue-next'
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
  if (val >= 80) return 'bg-exito'
  if (val >= 65) return 'bg-midnight'
  return 'bg-advertencia'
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
    mensajeExito.value = `Predicciones generadas para el periodo ${periodo} (${predicciones.value.length} títulos).`
  } catch (err) {
    errorGeneral.value = extraerMensajeError(
      err,
      'No se pudo ejecutar la predicción de demanda en este momento.',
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
    <header class="border-b border-borde pb-4">
      <p class="font-mono text-[0.6875rem] uppercase tracking-[0.12em] text-mist">
        Inteligencia de inventario
      </p>
      <h1 class="mt-1 font-serif text-3xl font-semibold tracking-tight text-espresso">
        Predicción de Demanda
      </h1>
      <p class="mt-1 text-sm text-mist">
        Pronóstico mensual de ventas por título y alertas anticipadas de reposición de stock.
      </p>
    </header>

    <div class="grid gap-4 lg:grid-cols-12">
      <!-- Generar nuevo periodo -->
      <section class="panel-editorial p-5 lg:col-span-6">
        <div class="flex items-center gap-2 border-b border-borde pb-3">
          <TrendingUp class="h-4 w-4 text-midnight" :stroke-width="1.75" aria-hidden="true" />
          <h2 class="font-serif text-xl font-semibold text-espresso">Generar pronóstico mensual</h2>
        </div>
        <p class="mt-2 text-xs text-mist">
          Calcula la demanda estimada a partir del historial de ventas y actualiza los valores del mes seleccionado.
        </p>

        <form class="mt-4 flex flex-wrap items-end gap-3" @submit.prevent="generarPredicciones">
          <div>
            <label for="pred-periodo-objetivo" class="label-editorial">Periodo objetivo</label>
            <input
              id="pred-periodo-objetivo"
              v-model="periodoObjetivo"
              type="month"
              required
              class="input-editorial w-auto font-mono text-xs"
            />
          </div>
          <button type="submit" :disabled="generando" class="btn-primario text-xs">
            {{ generando ? 'Calculando pronóstico...' : 'Generar predicciones IA' }}
          </button>
        </form>
      </section>

      <!-- Filtrar periodo existente -->
      <section class="panel-editorial p-5 lg:col-span-6">
        <div class="flex items-center gap-2 border-b border-borde pb-3">
          <Filter class="h-4 w-4 text-mist" :stroke-width="1.75" aria-hidden="true" />
          <h2 class="font-serif text-xl font-semibold text-espresso">Consultar periodos guardados</h2>
        </div>
        <p class="mt-2 text-xs text-mist">
          Filtra por un mes específico o deja el campo vacío para revisar todo el histórico generado.
        </p>

        <form class="mt-4 flex flex-wrap items-end gap-3" @submit.prevent="cargarPredicciones">
          <div>
            <label for="pred-filtro-periodo" class="label-editorial">Filtrar periodo</label>
            <input
              id="pred-filtro-periodo"
              v-model="periodoFiltro"
              type="month"
              class="input-editorial w-auto font-mono text-xs"
            />
          </div>
          <button type="submit" :disabled="cargando" class="btn-primario text-xs">
            Filtrar
          </button>
          <button
            type="button"
            class="btn-secundario px-3 text-xs"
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

    <div v-if="errorGeneral" role="alert" class="alerta-error">
      <AlertCircle class="h-4 w-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
      <span>{{ errorGeneral }}</span>
    </div>

    <div v-if="mensajeExito" role="status" class="alerta-exito">
      <CheckCircle2 class="h-4 w-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
      <span>{{ mensajeExito }}</span>
    </div>

    <div class="grid divide-y divide-borde border border-borde bg-superficie sm:grid-cols-3 sm:divide-x sm:divide-y-0">
      <div class="p-4">
        <p class="font-mono text-[0.625rem] uppercase tracking-[0.1em] text-mist">Predicciones mostradas</p>
        <p class="mt-1 font-mono text-2xl font-semibold text-espresso">{{ predicciones.length }}</p>
      </div>
      <div class="p-4">
        <p class="font-mono text-[0.625rem] uppercase tracking-[0.1em] text-mist">Demanda total estimada</p>
        <p class="mt-1 font-mono text-2xl font-semibold text-midnight">{{ totalUnidadesEstimadas }} unid.</p>
      </div>
      <div class="bg-advertencia-fondo/60 p-4">
        <p class="font-mono text-[0.625rem] uppercase tracking-[0.1em] text-advertencia">Reposición sugerida</p>
        <p class="mt-1 font-mono text-2xl font-semibold text-espresso">{{ librosRequierenReposicion }}</p>
      </div>
    </div>

    <section class="panel-editorial overflow-hidden">
      <div class="border-b border-borde px-5 py-3.5">
        <h2 id="tabla-predicciones-titulo" class="font-serif text-xl font-semibold text-espresso">
          Resultados de demanda estimada y confianza
        </h2>
      </div>

      <div tabindex="0" role="region" aria-labelledby="tabla-predicciones-titulo" class="tabla-wrapper">
        <table class="tabla-operativa">
          <thead>
            <tr>
              <th scope="col">Periodo</th>
              <th scope="col">Libro</th>
              <th scope="col">Stock / Precio</th>
              <th scope="col">Demanda estimada</th>
              <th scope="col">Confianza</th>
              <th scope="col">Sugerencia</th>
              <th scope="col">Generado</th>
            </tr>
          </thead>
          <tbody class="bg-superficie">
            <tr v-if="cargando || generando">
              <td colspan="7" class="py-8 text-center font-mono text-xs text-mist">
                {{ generando ? 'Calculando pronóstico de demanda...' : 'Cargando predicciones...' }}
              </td>
            </tr>
            <tr v-else-if="predicciones.length === 0">
              <td colspan="7" class="py-8 text-center text-sm text-mist">
                No hay predicciones guardadas aún. Selecciona un periodo y presiona "Generar predicciones IA".
              </td>
            </tr>
            <tr v-for="pred in predicciones" :key="pred.id">
              <td class="whitespace-nowrap font-mono text-xs font-semibold text-midnight">
                {{ pred.periodo }}
              </td>
              <td>
                <p class="font-semibold text-espresso">{{ pred.libro?.titulo || `Libro #${pred.libro_id}` }}</p>
                <p class="text-xs text-mist">
                  {{ pred.libro?.autor }} · {{ pred.libro?.categoria }}
                </p>
              </td>
              <td class="whitespace-nowrap font-mono text-xs text-espresso">
                <span class="font-semibold">{{ pred.libro?.stock_venta ?? '—' }} unid.</span>
                <span class="block text-mist">{{ formatearBs(pred.libro?.precio_venta) }}</span>
              </td>
              <td class="min-w-[11rem]">
                <div class="flex items-center justify-between font-mono text-xs font-semibold text-espresso">
                  <span>{{ pred.demanda_estimada }} unid.</span>
                </div>
                <div class="mt-1.5 h-1.5 w-full overflow-hidden rounded-[2px] bg-papel-alt">
                  <div
                    class="h-full bg-midnight transition-all"
                    :style="{ width: anchoBarraDemanda(pred.demanda_estimada) }"
                  ></div>
                </div>
              </td>
              <td class="min-w-[9rem]">
                <div class="flex items-center justify-between font-mono text-xs font-semibold text-espresso">
                  <span>{{ Number(pred.confianza).toFixed(2) }}%</span>
                </div>
                <div class="mt-1.5 h-1.5 w-full overflow-hidden rounded-[2px] bg-papel-alt">
                  <div
                    class="h-full transition-all"
                    :class="claseConfianza(pred.confianza)"
                    :style="{ width: `${Math.min(100, Math.max(0, Number(pred.confianza || 0)))}%` }"
                  ></div>
                </div>
              </td>
              <td class="whitespace-nowrap font-mono text-xs">
                <span
                  v-if="pred.libro && pred.demanda_estimada > pred.libro.stock_venta"
                  class="rounded-[2px] border border-advertencia-borde bg-advertencia-fondo px-2 py-0.5 font-semibold text-advertencia"
                >
                  Reponer +{{ pred.demanda_estimada - pred.libro.stock_venta }}
                </span>
                <span
                  v-else
                  class="rounded-[2px] border border-exito-borde bg-exito-fondo px-2 py-0.5 font-semibold text-exito"
                >
                  Stock cubierto
                </span>
              </td>
              <td class="whitespace-nowrap font-mono text-xs text-mist">
                {{ formatearFechaHora(pred.generado_en) }}
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</template>
