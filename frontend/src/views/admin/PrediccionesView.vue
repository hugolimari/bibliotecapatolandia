<script setup>
import { computed, onMounted, ref } from 'vue'
import { AlertCircle, CheckCircle2, ChevronLeft, ChevronRight, Filter, Info, TrendingUp } from 'lucide-vue-next'
import api, { extraerMensajeError } from '../../services/api'
import { formatearBs, formatearFechaHora, formatearPeriodoMes, siguientePeriodoYYYYMM } from '../../utils/format'

const predicciones = ref([])
const periodosDisponibles = ref([])
const cargando = ref(false)
const generando = ref(false)
const errorGeneral = ref('')
const mensajeExito = ref('')

const periodoFiltro = ref('')
const periodoObjetivo = ref(siguientePeriodoYYYYMM())
const paginaActual = ref(1)
const porPagina = 14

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

const totalPaginas = computed(() => Math.max(1, Math.ceil(predicciones.value.length / porPagina)))

const prediccionesPaginadas = computed(() => {
  const inicio = (paginaActual.value - 1) * porPagina
  return predicciones.value.slice(inicio, inicio + porPagina)
})

const rangoMostrado = computed(() => {
  if (predicciones.value.length === 0) return { from: 0, to: 0 }
  const from = (paginaActual.value - 1) * porPagina + 1
  const to = Math.min(predicciones.value.length, paginaActual.value * porPagina)
  return { from, to }
})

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

function registrarPeriodosDesdeLista(lista) {
  const set = new Set(periodosDisponibles.value)
  for (const item of lista) {
    if (item?.periodo) {
      set.add(String(item.periodo))
    }
  }
  periodosDisponibles.value = Array.from(set).sort((a, b) => b.localeCompare(a))
}

async function cargarPredicciones() {
  cargando.value = true
  errorGeneral.value = ''
  paginaActual.value = 1
  try {
    const params = {}
    if (periodoFiltro.value.trim()) {
      params.periodo = periodoFiltro.value.trim()
    }
    const { data } = await api.get('/ia/predicciones', { params })
    predicciones.value = Array.isArray(data) ? data : []
    registrarPeriodosDesdeLista(predicciones.value)
  } catch (err) {
    errorGeneral.value = extraerMensajeError(err, 'No se pudieron cargar las predicciones de demanda.')
  } finally {
    cargando.value = false
  }
}

function seleccionarPeriodoChip(periodo) {
  periodoFiltro.value = periodo
  cargarPredicciones()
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
  paginaActual.value = 1

  try {
    const { data } = await api.post('/ia/predicciones/generar', {
      periodo_objetivo: periodo,
    })
    predicciones.value = Array.isArray(data) ? data : []
    registrarPeriodosDesdeLista(predicciones.value)
    periodoFiltro.value = periodo
    mensajeExito.value = `Pronóstico generado para el mes ${formatearPeriodoMes(periodo)} (${periodo}) con ${predicciones.value.length} títulos.`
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

    <!-- Guía clara de conceptos: Periodo vs Generado -->
    <aside
      aria-label="Aclaración de columnas Periodo y Generado"
      class="flex items-start gap-3 rounded-[2px] border border-borde-fuerte bg-superficie px-4 py-3.5 text-xs leading-relaxed text-espresso/85"
    >
      <Info class="mt-0.5 h-4 w-4 shrink-0 text-midnight" :stroke-width="1.75" aria-hidden="true" />
      <div class="space-y-1">
        <p class="font-semibold text-espresso">¿Qué significan "Periodo" y "Generado" en esta vista?</p>
        <p>
          <strong class="text-midnight">Periodo (Mes pronosticado):</strong>
          Indica el mes calendario (formato <code class="font-mono">AAAA-MM</code>, por ej. <code class="font-mono">2026-12</code> = Dic 2026 o <code class="font-mono">2027-01</code> = Ene 2027) para el cual la IA estima cuántas unidades se venderán.
        </p>
        <p>
          <strong class="text-midnight">Generado (Solo informativo):</strong>
          Es únicamente una marca de fecha y hora de auditoría ("solo para saber" cuándo se ejecutó o recalculó el modelo de IA para ese registro). No corresponde a fechas de ventas ni al mes pronosticado.
        </p>
      </div>
    </aside>

    <div class="grid gap-4 lg:grid-cols-12">
      <!-- Generar nuevo periodo -->
      <section class="panel-editorial p-5 lg:col-span-6">
        <div class="flex items-center gap-2 border-b border-borde pb-3">
          <TrendingUp class="h-4 w-4 text-midnight" :stroke-width="1.75" aria-hidden="true" />
          <h2 class="font-serif text-xl font-semibold text-espresso">Generar pronóstico mensual</h2>
        </div>
        <p class="mt-2 text-xs text-mist">
          Elige el mes calendario que deseas pronosticar a partir del historial real de ventas (desde meses anteriores hasta la fecha actual).
        </p>

        <form class="mt-4 flex flex-wrap items-end gap-3" @submit.prevent="generarPredicciones">
          <div>
            <label for="pred-periodo-objetivo" class="label-editorial">Mes a pronosticar (Periodo)</label>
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
          Filtra por un mes pronosticado específico o revisa el histórico completo de predicciones generadas hasta hoy.
        </p>

        <form class="mt-4 flex flex-wrap items-end gap-3" @submit.prevent="cargarPredicciones">
          <div>
            <label for="pred-filtro-periodo" class="label-editorial">Filtrar mes (Periodo)</label>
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
            @click="seleccionarPeriodoChip('')"
          >
            Ver todos
          </button>
        </form>

        <div v-if="periodosDisponibles.length > 0" class="mt-3 flex flex-wrap items-center gap-1.5 border-t border-borde pt-3">
          <span class="mr-1 font-mono text-[0.625rem] uppercase tracking-[0.08em] text-mist">
            Periodos:
          </span>
          <button
            type="button"
            class="rounded-full border px-2.5 py-0.5 font-mono text-[0.6875rem] transition-colors"
            :class="
              periodoFiltro === ''
                ? 'border-midnight bg-midnight text-superficie'
                : 'border-borde-fuerte bg-papel text-espresso hover:border-espresso'
            "
            @click="seleccionarPeriodoChip('')"
          >
            Todos
          </button>
          <button
            v-for="p in periodosDisponibles"
            :key="p"
            type="button"
            class="rounded-full border px-2.5 py-0.5 font-mono text-[0.6875rem] transition-colors"
            :class="
              periodoFiltro === p
                ? 'border-midnight bg-midnight text-superficie'
                : 'border-borde-fuerte bg-papel text-espresso hover:border-espresso'
            "
            @click="seleccionarPeriodoChip(p)"
          >
            {{ formatearPeriodoMes(p) }}
          </button>
        </div>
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
        <p class="font-mono text-[0.625rem] uppercase tracking-[0.1em] text-mist">
          Registros mostrados {{ periodoFiltro ? `(${formatearPeriodoMes(periodoFiltro)})` : '(histórico completo)' }}
        </p>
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
      <div class="flex flex-wrap items-center justify-between gap-2 border-b border-borde px-5 py-3.5">
        <h2 id="tabla-predicciones-titulo" class="font-serif text-xl font-semibold text-espresso">
          Resultados de demanda estimada y confianza
        </h2>
        <span v-if="predicciones.length > 0" class="font-mono text-xs text-mist">
          {{ predicciones.length }} pronósticos
        </span>
      </div>

      <div tabindex="0" role="region" aria-labelledby="tabla-predicciones-titulo" class="tabla-wrapper-paginada">
        <table class="tabla-operativa">
          <thead>
            <tr>
              <th scope="col">
                Periodo
                <span class="block font-sans text-[0.625rem] font-normal normal-case tracking-normal text-mist">
                  Mes pronosticado
                </span>
              </th>
              <th scope="col">Libro</th>
              <th scope="col">Stock / Precio</th>
              <th scope="col">Demanda estimada</th>
              <th scope="col">Confianza</th>
              <th scope="col">Sugerencia</th>
              <th scope="col">
                Generado
                <span class="block font-sans text-[0.625rem] font-normal normal-case tracking-normal text-mist">
                  Solo informativo (cálculo IA)
                </span>
              </th>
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
                No hay predicciones guardadas para este criterio. Selecciona un periodo y presiona "Generar predicciones IA".
              </td>
            </tr>
            <tr v-for="pred in prediccionesPaginadas" :key="pred.id">
              <td class="whitespace-nowrap">
                <span class="block font-mono text-xs font-semibold text-midnight">
                  {{ formatearPeriodoMes(pred.periodo) }}
                </span>
                <span class="block font-mono text-[0.6875rem] text-mist">
                  {{ pred.periodo }}
                </span>
              </td>
              <td>
                <p class="font-semibold text-espresso">{{ pred.libro?.titulo || `Libro #${pred.libro_id}` }}</p>
                <p class="text-xs text-mist">
                  {{ pred.libro?.autor }} · {{ pred.libro?.categoria }}
                </p>
                <p v-if="pred.explicacion" class="mt-0.5 text-[0.6875rem] leading-snug text-leather">
                  {{ pred.explicacion }}
                </p>
              </td>
              <td class="whitespace-nowrap font-mono text-xs text-espresso">
                <span class="font-semibold">{{ pred.libro?.stock_venta ?? '—' }} unid.</span>
                <span class="block text-mist">{{ formatearBs(pred.libro?.precio_venta) }}</span>
                <span v-if="pred.dias_cobertura !== null && pred.dias_cobertura !== undefined" class="block text-[0.625rem] text-mist">
                  Cobertura: ~{{ pred.dias_cobertura }} d
                </span>
              </td>
              <td class="min-w-[11rem]">
                <div class="flex items-center justify-between font-mono text-xs font-semibold text-espresso">
                  <span>{{ pred.demanda_estimada }} unid.</span>
                  <span
                    v-if="pred.rango_bajo !== undefined && pred.rango_alto !== undefined"
                    class="text-[0.625rem] font-normal text-mist"
                  >
                    {{ pred.rango_bajo }}–{{ pred.rango_alto }}
                  </span>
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
                  v-if="pred.riesgo_quiebre === 'sin_rotacion'"
                  class="rounded-[2px] border border-borde-fuerte bg-papel-alt px-2 py-0.5 font-semibold text-mist"
                >
                  Sin rotación
                </span>
                <span
                  v-else-if="pred.riesgo_quiebre === 'critico'"
                  class="rounded-[2px] border border-alerta-borde bg-alerta-fondo px-2 py-0.5 font-semibold text-alerta"
                >
                  Crítico +{{ pred.cantidad_sugerida_compra || (pred.demanda_estimada - (pred.libro?.stock_venta ?? 0)) }}
                </span>
                <span
                  v-else-if="pred.libro && pred.demanda_estimada > pred.libro.stock_venta"
                  class="rounded-[2px] border border-advertencia-borde bg-advertencia-fondo px-2 py-0.5 font-semibold text-advertencia"
                >
                  Reponer +{{ pred.cantidad_sugerida_compra || (pred.demanda_estimada - pred.libro.stock_venta) }}
                </span>
                <span
                  v-else
                  class="rounded-[2px] border border-exito-borde bg-exito-fondo px-2 py-0.5 font-semibold text-exito"
                >
                  Stock cubierto
                </span>
              </td>
              <td class="whitespace-nowrap font-mono text-xs text-mist" title="Fecha y hora en que el modelo de IA calculó este pronóstico (solo informativo)">
                {{ formatearFechaHora(pred.generado_en) }}
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <nav
        v-if="predicciones.length > porPagina"
        aria-label="Paginación de predicciones"
        class="flex flex-col items-center justify-between gap-3 border-t border-borde bg-papel px-5 py-3 sm:flex-row"
      >
        <span class="font-mono text-xs text-mist">
          Mostrando {{ rangoMostrado.from }}–{{ rangoMostrado.to }} de {{ predicciones.length }} registros
        </span>
        <div class="flex items-center gap-1.5">
          <button
            type="button"
            :disabled="paginaActual <= 1"
            class="btn-secundario px-2.5 py-1 text-xs"
            @click="paginaActual -= 1"
          >
            <ChevronLeft class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
            <span>Anterior</span>
          </button>
          <span class="px-2 font-mono text-xs text-espresso">
            Página {{ paginaActual }} de {{ totalPaginas }}
          </span>
          <button
            type="button"
            :disabled="paginaActual >= totalPaginas"
            class="btn-secundario px-2.5 py-1 text-xs"
            @click="paginaActual += 1"
          >
            <span>Siguiente</span>
            <ChevronRight class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
          </button>
        </div>
      </nav>
    </section>
  </div>
</template>
