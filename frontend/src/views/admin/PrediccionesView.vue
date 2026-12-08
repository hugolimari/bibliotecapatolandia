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
  if (val >= 80) return 'bg-[#166534]'
  if (val >= 65) return 'bg-[#1B4332]'
  return 'bg-[#B45309]'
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
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#E7E2D8] pb-4">
      <div>
        <h1 class="font-serif text-2xl font-semibold tracking-tight text-[#1C1917] sm:text-3xl">
          Predicción de Demanda (IA)
        </h1>
        <p class="mt-1 text-sm text-[#57534E]">
          Pronóstico mensual generado con <code class="rounded bg-[#F5F2EB] px-1.5 py-0.5 font-mono text-xs text-[#1C1917]">scikit-learn</code> en FastAPI
          y persistido idempotente por libro y periodo.
        </p>
      </div>
    </div>

    <div class="grid gap-4 lg:grid-cols-12">
      <!-- Generar nuevo periodo -->
      <section class="rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-5 lg:col-span-6">
        <div class="flex items-center gap-2">
          <TrendingUp class="h-4 w-4 text-[#1B4332]" :stroke-width="1.75" aria-hidden="true" />
          <h2 class="font-serif text-lg font-semibold text-[#1C1917]">Generar predicciones para un periodo</h2>
        </div>
        <p class="mt-0.5 text-xs text-[#57534E]">
          Ejecuta el modelo sobre el historial real de ventas y actualiza los registros del mes seleccionado.
        </p>

        <form class="mt-4 flex flex-wrap items-end gap-3" @submit.prevent="generarPredicciones">
          <div>
            <label for="pred-periodo-objetivo" class="mb-1 block text-xs font-semibold text-[#1C1917]">
              Periodo objetivo (YYYY-MM)
            </label>
            <input
              id="pred-periodo-objetivo"
              v-model="periodoObjetivo"
              type="month"
              required
              class="rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1C1917] tabular-nums focus:border-[#1B4332] focus:outline-none"
            />
          </div>
          <button
            type="submit"
            :disabled="generando"
            class="rounded-md bg-[#1B4332] px-4 py-2 text-sm font-semibold text-white transition hover:bg-[#143326] disabled:opacity-60"
          >
            {{ generando ? 'Calculando con IA...' : 'Generar predicciones IA' }}
          </button>
        </form>
      </section>

      <!-- Filtrar periodo existente -->
      <section class="rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-5 lg:col-span-6">
        <div class="flex items-center gap-2">
          <Filter class="h-4 w-4 text-[#57534E]" :stroke-width="1.75" aria-hidden="true" />
          <h2 class="font-serif text-lg font-semibold text-[#1C1917]">Consultar predicciones guardadas</h2>
        </div>
        <p class="mt-0.5 text-xs text-[#57534E]">
          Filtra por un mes específico o deja el campo vacío para ver todo el histórico generado.
        </p>

        <form class="mt-4 flex flex-wrap items-end gap-3" @submit.prevent="cargarPredicciones">
          <div>
            <label for="pred-filtro-periodo" class="mb-1 block text-xs font-semibold text-[#1C1917]">
              Filtrar periodo
            </label>
            <input
              id="pred-filtro-periodo"
              v-model="periodoFiltro"
              type="month"
              class="rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1C1917] tabular-nums focus:border-[#1B4332] focus:outline-none"
            />
          </div>
          <button
            type="submit"
            :disabled="cargando"
            class="rounded-md bg-[#1C1917] px-4 py-2 text-sm font-semibold text-white transition hover:bg-[#1C1917]/90"
          >
            Filtrar
          </button>
          <button
            type="button"
            class="rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-2 text-sm font-medium text-[#1C1917] hover:bg-[#F5F2EB]"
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

    <div v-if="errorGeneral" role="alert" class="flex items-center gap-2 rounded-md border border-[#FECACA] bg-[#FEF2F2] px-4 py-3 text-sm text-[#991B1B]">
      <AlertCircle class="h-4 w-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
      <span>{{ errorGeneral }}</span>
    </div>

    <div v-if="mensajeExito" role="status" class="flex items-center gap-2 rounded-md border border-[#BBDEC8] bg-[#EEF6F1] px-4 py-3 text-sm text-[#166534]">
      <CheckCircle2 class="h-4 w-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
      <span>{{ mensajeExito }}</span>
    </div>

    <div class="grid gap-4 sm:grid-cols-3">
      <div class="rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-4">
        <p class="text-xs font-semibold uppercase tracking-wider text-[#57534E]">Predicciones mostradas</p>
        <p class="mt-1 font-serif text-2xl font-semibold text-[#1C1917] tabular-nums">{{ predicciones.length }}</p>
      </div>
      <div class="rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-4">
        <p class="text-xs font-semibold uppercase tracking-wider text-[#57534E]">Demanda total estimada</p>
        <p class="mt-1 font-serif text-2xl font-semibold text-[#1B4332] tabular-nums">{{ totalUnidadesEstimadas }} unid.</p>
      </div>
      <div class="rounded-lg border border-[#FDE68A] bg-[#FEF3C7] p-4">
        <p class="text-xs font-semibold uppercase tracking-wider text-[#B45309]">Títulos con reposición sugerida</p>
        <p class="mt-1 font-serif text-2xl font-semibold text-[#1C1917] tabular-nums">{{ librosRequierenReposicion }}</p>
      </div>
    </div>

    <section class="rounded-lg border border-[#E7E2D8] bg-[#FFFFFF]">
      <div class="border-b border-[#E7E2D8] px-5 py-3.5">
        <h2 id="tabla-predicciones-titulo" class="font-serif text-lg font-semibold text-[#1C1917]">
          Resultados de demanda estimada y confianza
        </h2>
      </div>

      <div tabindex="0" role="region" aria-labelledby="tabla-predicciones-titulo" class="overflow-x-auto">
        <table class="min-w-full divide-y divide-[#E7E2D8] text-sm">
          <thead class="border-b border-[#E7E2D8] bg-[#FAF8F5] text-left text-xs font-semibold uppercase tracking-wider text-[#57534E]">
            <tr>
              <th scope="col" class="px-4 py-2.5">Periodo</th>
              <th scope="col" class="px-4 py-2.5">Libro</th>
              <th scope="col" class="px-4 py-2.5">Stock Venta / Precio</th>
              <th scope="col" class="px-4 py-2.5">Demanda estimada</th>
              <th scope="col" class="px-4 py-2.5">Confianza</th>
              <th scope="col" class="px-4 py-2.5">Sugerencia</th>
              <th scope="col" class="px-4 py-2.5">Generado</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-[#E7E2D8] bg-[#FFFFFF]">
            <tr v-if="cargando || generando">
              <td colspan="7" class="px-4 py-8 text-center text-[#57534E]">
                {{ generando ? 'Entrenando y calculando predicciones...' : 'Cargando predicciones...' }}
              </td>
            </tr>
            <tr v-else-if="predicciones.length === 0">
              <td colspan="7" class="px-4 py-8 text-center text-[#57534E]">
                No hay predicciones guardadas aún. Selecciona un periodo y presiona "Generar predicciones IA".
              </td>
            </tr>
            <tr v-for="pred in predicciones" :key="pred.id" class="transition-colors hover:bg-[#F5F2EB]">
              <td class="whitespace-nowrap px-4 py-2.5 font-mono text-xs font-bold text-[#1C1917] tabular-nums">
                {{ pred.periodo }}
              </td>
              <td class="px-4 py-2.5">
                <p class="font-semibold text-[#1C1917]">{{ pred.libro?.titulo || `Libro #${pred.libro_id}` }}</p>
                <p class="text-xs text-[#57534E]">
                  {{ pred.libro?.autor }} · {{ pred.libro?.categoria }}
                </p>
              </td>
              <td class="whitespace-nowrap px-4 py-2.5 text-xs text-[#1C1917] tabular-nums">
                <span class="font-semibold">{{ pred.libro?.stock_venta ?? '—' }} unid.</span>
                <span class="block text-[#57534E]">{{ formatearBs(pred.libro?.precio_venta) }}</span>
              </td>
              <td class="min-w-[11rem] px-4 py-2.5">
                <div class="flex items-center justify-between text-xs font-bold text-[#1C1917] tabular-nums">
                  <span>{{ pred.demanda_estimada }} unid.</span>
                </div>
                <div class="mt-1.5 h-2 w-full overflow-hidden rounded-sm bg-[#F5F2EB]">
                  <div
                    class="h-full rounded-sm bg-[#1B4332] transition-all"
                    :style="{ width: anchoBarraDemanda(pred.demanda_estimada) }"
                  ></div>
                </div>
              </td>
              <td class="min-w-[9rem] px-4 py-2.5">
                <div class="flex items-center justify-between text-xs font-semibold text-[#1C1917] tabular-nums">
                  <span>{{ Number(pred.confianza).toFixed(2) }}%</span>
                </div>
                <div class="mt-1.5 h-2 w-full overflow-hidden rounded-sm bg-[#F5F2EB]">
                  <div
                    class="h-full rounded-sm transition-all"
                    :class="claseConfianza(pred.confianza)"
                    :style="{ width: `${Math.min(100, Math.max(0, Number(pred.confianza || 0)))}%` }"
                  ></div>
                </div>
              </td>
              <td class="whitespace-nowrap px-4 py-2.5 text-xs tabular-nums">
                <span
                  v-if="pred.libro && pred.demanda_estimada > pred.libro.stock_venta"
                  class="rounded-md border border-[#FDE68A] bg-[#FEF3C7] px-2 py-0.5 font-semibold text-[#B45309]"
                >
                  Reponer +{{ pred.demanda_estimada - pred.libro.stock_venta }}
                </span>
                <span
                  v-else
                  class="rounded-md border border-[#BBDEC8] bg-[#EEF6F1] px-2 py-0.5 font-semibold text-[#166534]"
                >
                  Stock cubierto
                </span>
              </td>
              <td class="whitespace-nowrap px-4 py-2.5 text-xs text-[#57534E] tabular-nums">
                {{ formatearFechaHora(pred.generado_en) }}
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</template>
