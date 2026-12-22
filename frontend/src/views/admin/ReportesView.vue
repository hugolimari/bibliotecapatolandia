<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import { AlertCircle, AlertTriangle, BarChart3, BookOpen, FileSpreadsheet, FileText, Send, Sparkles, Wallet } from 'lucide-vue-next'
import api, { extraerMensajeError } from '../../services/api'
import { etiquetaMetodoPago, etiquetaOrigenMovimiento, formatearBs, formatearFechaHora } from '../../utils/format'

const tabActiva = ref('ventas')
const cargando = ref(false)
const errorGeneral = ref('')

const filtrosFechas = reactive({
  desde: '',
  hasta: '',
})
const umbralBajoStock = ref(5)

const reporteVentas = ref(null)
const reporteInventario = ref(null)
const reporteCaja = ref(null)

const exportandoPdf = ref(false)
const exportandoExcel = ref(false)

const anomaliasIa = ref(null)
const cargandoAnomalias = ref(false)
const preguntaCopiloto = ref('')
const respondiendoCopiloto = ref(false)
const respuestaCopiloto = ref(null)
const errorIa = ref('')

const preguntasRapidasCopiloto = [
  'Resumen de ventas vs mes anterior',
  'Ingresos por método de pago',
  '¿Qué categorías vendieron más?',
  'Stock muerto',
  'Anomalías de caja',
  'Afluencia de sala',
]

async function cargarAnomaliasIa() {
  cargandoAnomalias.value = true
  errorIa.value = ''
  try {
    const { data } = await api.get('/ia/anomalias')
    anomaliasIa.value = data
  } catch (err) {
    errorIa.value = extraerMensajeError(err, 'No se pudieron cargar las alertas inteligentes.')
  } finally {
    cargandoAnomalias.value = false
  }
}

async function consultarCopiloto(preguntaOpcional = null) {
  const texto = (preguntaOpcional ?? preguntaCopiloto.value).trim()
  if (!texto || respondiendoCopiloto.value) return
  if (preguntaOpcional !== null) preguntaCopiloto.value = texto
  respondiendoCopiloto.value = true
  errorIa.value = ''
  try {
    const { data } = await api.post('/ia/copiloto', { pregunta: texto })
    respuestaCopiloto.value = data
  } catch (err) {
    errorIa.value = extraerMensajeError(err, 'El copiloto gerencial no pudo responder en este momento.')
  } finally {
    respondiendoCopiloto.value = false
  }
}

const datosReporteActivo = computed(() => {
  if (tabActiva.value === 'ventas') return reporteVentas.value
  if (tabActiva.value === 'inventario') return reporteInventario.value
  return reporteCaja.value
})

async function descargarPdf() {
  if (!datosReporteActivo.value || exportandoPdf.value) return
  exportandoPdf.value = true
  errorGeneral.value = ''
  try {
    const { exportarReportePdf } = await import('../../utils/exportarPdf')
    exportarReportePdf(tabActiva.value, datosReporteActivo.value)
  } catch (err) {
    errorGeneral.value = extraerMensajeError(err, 'No se pudo generar el archivo PDF del reporte.')
  } finally {
    exportandoPdf.value = false
  }
}

async function descargarExcel() {
  if (!datosReporteActivo.value || exportandoExcel.value) return
  exportandoExcel.value = true
  errorGeneral.value = ''
  try {
    const { exportarReporteExcel } = await import('../../utils/exportarExcel')
    await exportarReporteExcel(tabActiva.value, datosReporteActivo.value)
  } catch (err) {
    errorGeneral.value = extraerMensajeError(err, 'No se pudo generar el archivo Excel del reporte.')
  } finally {
    exportandoExcel.value = false
  }
}

const TABS_REPORTES = ['ventas', 'inventario', 'caja']
let solicitudReporteActual = 0
let controladorReporte = null

async function cargarReporteActual() {
  errorGeneral.value = ''

  if (tabActiva.value !== 'inventario' && filtrosFechas.desde && filtrosFechas.hasta && filtrosFechas.desde > filtrosFechas.hasta) {
    errorGeneral.value = 'La fecha "Desde" no puede ser posterior a la fecha "Hasta".'
    return
  }

  solicitudReporteActual += 1
  const miSolicitud = solicitudReporteActual
  if (controladorReporte) {
    controladorReporte.abort()
  }
  controladorReporte = new AbortController()
  const tabSolicitada = tabActiva.value

  cargando.value = true

  try {
    if (tabSolicitada === 'ventas') {
      const params = {}
      if (filtrosFechas.desde) params.desde = filtrosFechas.desde
      if (filtrosFechas.hasta) params.hasta = filtrosFechas.hasta
      const { data } = await api.get('/reportes/ventas', {
        params,
        signal: controladorReporte.signal,
      })
      if (miSolicitud === solicitudReporteActual) {
        reporteVentas.value = data
      }
    } else if (tabSolicitada === 'inventario') {
      const { data } = await api.get('/reportes/inventario', {
        params: { umbral_bajo_stock: Number(umbralBajoStock.value || 0) },
        signal: controladorReporte.signal,
      })
      if (miSolicitud === solicitudReporteActual) {
        reporteInventario.value = data
      }
    } else {
      const params = {}
      if (filtrosFechas.desde) params.desde = filtrosFechas.desde
      if (filtrosFechas.hasta) params.hasta = filtrosFechas.hasta
      const { data } = await api.get('/reportes/caja', {
        params,
        signal: controladorReporte.signal,
      })
      if (miSolicitud === solicitudReporteActual) {
        reporteCaja.value = data
      }
    }
  } catch (err) {
    if (err?.code === 'ERR_CANCELED' || err?.name === 'CanceledError' || miSolicitud !== solicitudReporteActual) {
      return
    }
    errorGeneral.value = extraerMensajeError(err, 'No se pudo cargar el reporte solicitado.')
  } finally {
    if (miSolicitud === solicitudReporteActual) {
      cargando.value = false
    }
  }
}

function seleccionarTab(tab) {
  tabActiva.value = tab
  cargarReporteActual()
}

function manejarTecladoTabs(event) {
  const idxActual = TABS_REPORTES.indexOf(tabActiva.value)
  let nuevoIdx = -1
  if (event.key === 'ArrowRight') nuevoIdx = (idxActual + 1) % TABS_REPORTES.length
  else if (event.key === 'ArrowLeft') nuevoIdx = (idxActual - 1 + TABS_REPORTES.length) % TABS_REPORTES.length
  else if (event.key === 'Home') nuevoIdx = 0
  else if (event.key === 'End') nuevoIdx = TABS_REPORTES.length - 1
  if (nuevoIdx === -1) return

  event.preventDefault()
  const siguiente = TABS_REPORTES[nuevoIdx]
  seleccionarTab(siguiente)
  document.getElementById(`tab-reporte-${siguiente}`)?.focus()
}

function limpiarFechas() {
  filtrosFechas.desde = ''
  filtrosFechas.hasta = ''
  cargarReporteActual()
}

onMounted(() => {
  cargarReporteActual()
  cargarAnomaliasIa()
})

onBeforeUnmount(() => {
  if (controladorReporte) {
    controladorReporte.abort()
  }
})
</script>

<template>
  <div class="space-y-6">
    <header class="flex flex-wrap items-end justify-between gap-3 border-b border-borde pb-4">
      <div>
        <p class="font-mono text-[0.6875rem] uppercase tracking-[0.12em] text-mist">
          Inteligencia de negocio
        </p>
        <h1 class="mt-1 font-serif text-3xl font-semibold tracking-tight text-espresso">
          Reportes Gerenciales
        </h1>
        <p class="mt-1 text-sm text-mist">
          Consolidado de ventas por rango de fechas, valorización de inventario y arqueo histórico de cajas.
        </p>
      </div>

      <div
        role="tablist"
        aria-label="Tipo de reporte"
        class="inline-flex rounded-[4px] border border-borde-fuerte bg-superficie p-0.5"
        @keydown="manejarTecladoTabs"
      >
        <button
          id="tab-reporte-ventas"
          type="button"
          role="tab"
          :tabindex="tabActiva === 'ventas' ? 0 : -1"
          :aria-selected="tabActiva === 'ventas'"
          aria-controls="panel-reporte-ventas"
          class="inline-flex items-center gap-1.5 rounded-[2px] px-3.5 py-1.5 text-xs font-semibold transition-colors"
          :class="tabActiva === 'ventas' ? 'bg-midnight text-superficie' : 'text-mist hover:bg-papel-alt hover:text-espresso'"
          @click="seleccionarTab('ventas')"
        >
          <BarChart3 class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
          <span>Ventas</span>
        </button>
        <button
          id="tab-reporte-inventario"
          type="button"
          role="tab"
          :tabindex="tabActiva === 'inventario' ? 0 : -1"
          :aria-selected="tabActiva === 'inventario'"
          aria-controls="panel-reporte-inventario"
          class="inline-flex items-center gap-1.5 rounded-[2px] px-3.5 py-1.5 text-xs font-semibold transition-colors"
          :class="tabActiva === 'inventario' ? 'bg-midnight text-superficie' : 'text-mist hover:bg-papel-alt hover:text-espresso'"
          @click="seleccionarTab('inventario')"
        >
          <BookOpen class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
          <span>Inventario</span>
        </button>
        <button
          id="tab-reporte-caja"
          type="button"
          role="tab"
          :tabindex="tabActiva === 'caja' ? 0 : -1"
          :aria-selected="tabActiva === 'caja'"
          aria-controls="panel-reporte-caja"
          class="inline-flex items-center gap-1.5 rounded-[2px] px-3.5 py-1.5 text-xs font-semibold transition-colors"
          :class="tabActiva === 'caja' ? 'bg-midnight text-superficie' : 'text-mist hover:bg-papel-alt hover:text-espresso'"
          @click="seleccionarTab('caja')"
        >
          <Wallet class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
          <span>Caja</span>
        </button>
      </div>
    </header>

    <!-- Barra de filtros y exportación -->
    <section class="panel-editorial flex flex-wrap items-end justify-between gap-4 p-4">
      <form
        v-if="tabActiva !== 'inventario'"
        class="flex flex-wrap items-end gap-3"
        @submit.prevent="cargarReporteActual"
      >
        <div>
          <label for="rep-desde" class="label-editorial">Desde</label>
          <input id="rep-desde" v-model="filtrosFechas.desde" type="date" class="input-editorial w-auto font-mono text-xs" />
        </div>
        <div>
          <label for="rep-hasta" class="label-editorial">Hasta</label>
          <input id="rep-hasta" v-model="filtrosFechas.hasta" type="date" class="input-editorial w-auto font-mono text-xs" />
        </div>
        <button type="submit" :disabled="cargando" class="btn-primario text-xs">
          Aplicar filtro
        </button>
        <button type="button" class="btn-secundario px-3 text-xs" @click="limpiarFechas">
          Todo el historial
        </button>
      </form>

      <form v-else class="flex flex-wrap items-end gap-3" @submit.prevent="cargarReporteActual">
        <div>
          <label for="rep-umbral" class="label-editorial">Umbral bajo stock (unidades)</label>
          <input
            id="rep-umbral"
            v-model="umbralBajoStock"
            type="number"
            min="0"
            max="1000"
            class="input-editorial w-44 font-mono text-xs"
          />
        </div>
        <button type="submit" :disabled="cargando" class="btn-primario text-xs">
          Actualizar inventario
        </button>
      </form>

      <div class="flex flex-wrap items-center gap-2">
        <button
          type="button"
          :disabled="cargando || !datosReporteActivo || exportandoPdf"
          class="btn-secundario text-xs"
          @click="descargarPdf"
        >
          <FileText class="h-3.5 w-3.5 text-espresso" :stroke-width="1.75" aria-hidden="true" />
          <span>{{ exportandoPdf ? 'Generando PDF...' : 'Exportar PDF' }}</span>
        </button>
        <button
          type="button"
          :disabled="cargando || !datosReporteActivo || exportandoExcel"
          class="inline-flex items-center gap-1.5 rounded-[4px] border border-exito-borde bg-exito-fondo px-3.5 py-2 text-xs font-semibold text-exito transition-colors hover:bg-exito hover:text-superficie disabled:cursor-not-allowed disabled:opacity-45"
          @click="descargarExcel"
        >
          <FileSpreadsheet class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
          <span>{{ exportandoExcel ? 'Generando Excel...' : 'Exportar Excel' }}</span>
        </button>
      </div>
    </section>

    <div v-if="errorGeneral" role="alert" class="alerta-error">
      <AlertCircle class="h-4 w-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
      <span>{{ errorGeneral }}</span>
    </div>

    <div v-if="cargando" class="py-12 text-center font-mono text-xs text-mist">Generando reporte...</div>

    <!-- REPORTE VENTAS -->
    <div
      v-else-if="tabActiva === 'ventas' && reporteVentas"
      id="panel-reporte-ventas"
      role="tabpanel"
      aria-labelledby="tab-reporte-ventas"
      class="space-y-6"
    >
      <div class="grid divide-y divide-borde border border-borde bg-superficie sm:grid-cols-2 sm:divide-x sm:divide-y-0 lg:grid-cols-4">
        <div class="p-4">
          <p class="font-mono text-[0.625rem] uppercase tracking-[0.1em] text-mist">Total de ventas</p>
          <p class="mt-1 font-mono text-2xl font-semibold text-espresso">{{ reporteVentas.resumen.total_ventas }}</p>
        </div>
        <div class="bg-exito-fondo/55 p-4">
          <p class="font-mono text-[0.625rem] uppercase tracking-[0.1em] text-exito">Monto total vendido</p>
          <p class="mt-1 font-mono text-2xl font-semibold text-exito">{{ formatearBs(reporteVentas.resumen.monto_total) }}</p>
        </div>
        <div class="p-4">
          <p class="font-mono text-[0.625rem] uppercase tracking-[0.1em] text-mist">Unidades vendidas</p>
          <p class="mt-1 font-mono text-2xl font-semibold text-midnight">{{ reporteVentas.resumen.unidades_vendidas }}</p>
        </div>
        <div class="p-4">
          <p class="font-mono text-[0.625rem] uppercase tracking-[0.1em] text-mist">Ticket promedio</p>
          <p class="mt-1 font-mono text-2xl font-semibold text-espresso">{{ formatearBs(reporteVentas.resumen.ticket_promedio) }}</p>
        </div>
      </div>

      <div class="grid gap-6 lg:grid-cols-2">
        <section class="panel-editorial p-5">
          <h2 class="border-b border-borde pb-3 font-serif text-xl font-semibold text-espresso">Por método de pago</h2>
          <div class="mt-3 divide-y divide-borde">
            <div
              v-for="item in reporteVentas.por_metodo_pago"
              :key="item.metodo_pago"
              class="flex items-center justify-between py-2.5 text-sm"
            >
              <div>
                <span class="font-semibold text-espresso">{{ etiquetaMetodoPago(item.metodo_pago) }}</span>
                <span class="ml-2 font-mono text-xs text-mist">({{ item.cantidad_ventas }} ventas)</span>
              </div>
              <span class="font-mono text-sm font-semibold text-espresso">{{ formatearBs(item.monto_total) }}</span>
            </div>
            <p v-if="reporteVentas.por_metodo_pago.length === 0" class="py-4 text-xs text-mist">Sin datos en el periodo.</p>
          </div>
        </section>

        <section class="panel-editorial p-5">
          <h2 class="border-b border-borde pb-3 font-serif text-xl font-semibold text-espresso">Por categoría</h2>
          <div class="mt-3 divide-y divide-borde">
            <div
              v-for="cat in reporteVentas.por_categoria"
              :key="cat.categoria"
              class="flex items-center justify-between py-2.5 text-sm"
            >
              <div>
                <span class="font-semibold text-espresso">{{ cat.categoria }}</span>
                <span class="ml-2 font-mono text-xs text-mist">({{ cat.unidades_vendidas }} unid.)</span>
              </div>
              <span class="font-mono text-sm font-semibold text-espresso">{{ formatearBs(cat.monto_total) }}</span>
            </div>
            <p v-if="reporteVentas.por_categoria.length === 0" class="py-4 text-xs text-mist">Sin datos en el periodo.</p>
          </div>
        </section>
      </div>

      <section class="panel-editorial overflow-hidden">
        <div class="border-b border-borde px-5 py-3.5">
          <h2 id="tabla-top-libros-titulo" class="font-serif text-xl font-semibold text-espresso">
            Top 10 libros más vendidos
          </h2>
        </div>
        <div tabindex="0" role="region" aria-labelledby="tabla-top-libros-titulo" class="tabla-wrapper">
          <table class="tabla-operativa">
            <thead>
              <tr>
                <th scope="col">Libro</th>
                <th scope="col">Categoría</th>
                <th scope="col" class="text-center">Unidades</th>
                <th scope="col" class="text-right">Ingresos</th>
              </tr>
            </thead>
            <tbody class="bg-superficie">
              <tr v-if="reporteVentas.top_libros.length === 0">
                <td colspan="4" class="py-6 text-center text-sm text-mist">
                  No hay libros vendidos en el período seleccionado.
                </td>
              </tr>
              <tr v-for="l in reporteVentas.top_libros" :key="l.libro_id">
                <td>
                  <p class="font-semibold text-espresso">{{ l.titulo }}</p>
                  <p class="text-xs text-mist">{{ l.autor }}</p>
                </td>
                <td class="text-xs text-mist">{{ l.categoria }}</td>
                <td class="text-center font-mono text-xs font-semibold text-midnight">{{ l.unidades_vendidas }}</td>
                <td class="text-right font-mono text-xs font-semibold text-espresso">{{ formatearBs(l.monto_total) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </div>

    <!-- REPORTE INVENTARIO -->
    <div
      v-else-if="tabActiva === 'inventario' && reporteInventario"
      id="panel-reporte-inventario"
      role="tabpanel"
      aria-labelledby="tab-reporte-inventario"
      class="space-y-6"
    >
      <div class="grid divide-y divide-borde border border-borde bg-superficie sm:grid-cols-2 sm:divide-x sm:divide-y-0 lg:grid-cols-4">
        <div class="p-4">
          <p class="font-mono text-[0.625rem] uppercase tracking-[0.1em] text-mist">Total de títulos</p>
          <p class="mt-1 font-mono text-2xl font-semibold text-espresso">{{ reporteInventario.resumen.total_titulos }}</p>
        </div>
        <div class="bg-exito-fondo/55 p-4">
          <p class="font-mono text-[0.625rem] uppercase tracking-[0.1em] text-exito">Valor inventario venta</p>
          <p class="mt-1 font-mono text-2xl font-semibold text-exito">
            {{ formatearBs(reporteInventario.resumen.valor_inventario_venta) }}
          </p>
        </div>
        <div class="p-4">
          <p class="font-mono text-[0.625rem] uppercase tracking-[0.1em] text-mist">Unidades Venta / Sala</p>
          <p class="mt-1 font-mono text-2xl font-semibold text-midnight">
            {{ reporteInventario.resumen.total_unidades_venta }} / {{ reporteInventario.resumen.total_unidades_sala }}
          </p>
        </div>
        <div class="bg-advertencia-fondo/60 p-4">
          <p class="font-mono text-[0.625rem] uppercase tracking-[0.1em] text-advertencia">
            Bajo stock (&le; {{ reporteInventario.umbral_bajo_stock }})
          </p>
          <p class="mt-1 font-mono text-2xl font-semibold text-espresso">
            {{ reporteInventario.resumen.libros_bajo_stock_count }}
          </p>
          <p class="mt-0.5 font-mono text-[0.6875rem] text-advertencia">
            Agotados: {{ reporteInventario.resumen.libros_sin_stock_venta_count }}
          </p>
        </div>
      </div>

      <section class="panel-editorial overflow-hidden">
        <div class="border-b border-borde px-5 py-3.5">
          <h2 id="tabla-inv-cat-titulo" class="font-serif text-xl font-semibold text-espresso">
            Inventario por categoría
          </h2>
        </div>
        <div tabindex="0" role="region" aria-labelledby="tabla-inv-cat-titulo" class="tabla-wrapper">
          <table class="tabla-operativa">
            <thead>
              <tr>
                <th scope="col">Categoría</th>
                <th scope="col" class="text-center">Títulos</th>
                <th scope="col" class="text-center">Venta</th>
                <th scope="col" class="text-center">Sala</th>
                <th scope="col" class="text-right">Valorizado</th>
              </tr>
            </thead>
            <tbody class="bg-superficie">
              <tr v-for="c in reporteInventario.por_categoria" :key="c.categoria">
                <td class="font-semibold text-espresso">{{ c.categoria }}</td>
                <td class="text-center font-mono text-xs text-mist">{{ c.titulos }}</td>
                <td class="text-center font-mono text-xs font-semibold text-exito">{{ c.unidades_venta }}</td>
                <td class="text-center font-mono text-xs font-semibold text-leather">{{ c.unidades_sala }}</td>
                <td class="text-right font-mono text-xs font-semibold text-espresso">
                  {{ formatearBs(c.valor_inventario_venta) }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <section class="overflow-hidden rounded-[2px] border border-advertencia-borde bg-superficie">
        <div class="flex items-center gap-2 border-b border-advertencia-borde bg-advertencia-fondo px-5 py-3.5">
          <AlertTriangle class="h-4 w-4 text-advertencia" :stroke-width="1.75" aria-hidden="true" />
          <h2 id="tabla-bajo-stock-titulo" class="font-serif text-xl font-semibold text-espresso">
            Alertas de bajo stock para venta
          </h2>
        </div>
        <div tabindex="0" role="region" aria-labelledby="tabla-bajo-stock-titulo" class="tabla-wrapper">
          <table class="tabla-operativa">
            <thead>
              <tr>
                <th scope="col">Libro</th>
                <th scope="col">Categoría</th>
                <th scope="col" class="text-center">Stock Venta</th>
                <th scope="col" class="text-center">Stock Sala</th>
                <th scope="col" class="text-right">Precio</th>
              </tr>
            </thead>
            <tbody class="bg-superficie">
              <tr v-if="reporteInventario.alertas_bajo_stock.length === 0">
                <td colspan="5" class="py-6 text-center text-sm text-mist">
                  Todos los libros superan el umbral configurado.
                </td>
              </tr>
              <tr v-for="a in reporteInventario.alertas_bajo_stock" :key="a.id">
                <td>
                  <p class="font-semibold text-espresso">{{ a.titulo }}</p>
                  <p class="text-xs text-mist">{{ a.autor }}</p>
                </td>
                <td class="text-xs text-mist">{{ a.categoria }}</td>
                <td class="text-center">
                  <span class="rounded-[2px] border border-alerta-borde bg-alerta-fondo px-2 py-0.5 font-mono text-xs font-semibold text-alerta">
                    {{ a.stock_venta }}
                  </span>
                </td>
                <td class="text-center font-mono text-xs text-espresso">{{ a.stock_sala }}</td>
                <td class="text-right font-mono text-xs font-semibold text-espresso">{{ formatearBs(a.precio_venta) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </div>

    <!-- REPORTE CAJA -->
    <div
      v-else-if="tabActiva === 'caja' && reporteCaja"
      id="panel-reporte-caja"
      role="tabpanel"
      aria-labelledby="tab-reporte-caja"
      class="space-y-6"
    >
      <div class="grid divide-y divide-borde border border-borde bg-superficie sm:grid-cols-2 sm:divide-x sm:divide-y-0 lg:grid-cols-4">
        <div class="p-4">
          <p class="font-mono text-[0.625rem] uppercase tracking-[0.1em] text-mist">Cajas (Abiertas / Cerradas)</p>
          <p class="mt-1 font-mono text-2xl font-semibold text-espresso">
            {{ reporteCaja.resumen.total_cajas }}
            <span class="text-sm font-normal text-mist">
              ({{ reporteCaja.resumen.cajas_abiertas }} / {{ reporteCaja.resumen.cajas_cerradas }})
            </span>
          </p>
        </div>
        <div class="p-4">
          <p class="font-mono text-[0.625rem] uppercase tracking-[0.1em] text-mist">Esperado acumulado</p>
          <p class="mt-1 font-mono text-2xl font-semibold text-midnight">
            {{ formatearBs(reporteCaja.resumen.total_monto_esperado) }}
          </p>
        </div>
        <div class="p-4">
          <p class="font-mono text-[0.625rem] uppercase tracking-[0.1em] text-mist">Declarado acumulado</p>
          <p class="mt-1 font-mono text-2xl font-semibold text-espresso">
            {{ formatearBs(reporteCaja.resumen.total_monto_final_declarado) }}
          </p>
        </div>
        <div class="p-4">
          <p class="font-mono text-[0.625rem] uppercase tracking-[0.1em] text-mist">Diferencia acumulada</p>
          <p
            class="mt-1 font-mono text-2xl font-semibold"
            :class="Number(reporteCaja.resumen.diferencia_acumulada) === 0 ? 'text-exito' : 'text-alerta'"
          >
            {{ formatearBs(reporteCaja.resumen.diferencia_acumulada) }}
          </p>
        </div>
      </div>

      <div class="grid gap-6 lg:grid-cols-2">
        <section class="panel-editorial p-5">
          <h2 class="border-b border-borde pb-3 font-serif text-xl font-semibold text-espresso">
            Movimientos por método de pago
          </h2>
          <div class="mt-3 divide-y divide-borde">
            <div
              v-for="m in reporteCaja.por_metodo_pago"
              :key="m.metodo_pago"
              class="flex items-center justify-between py-2.5 text-sm"
            >
              <span class="font-semibold text-espresso">{{ etiquetaMetodoPago(m.metodo_pago) }}</span>
              <div class="text-right font-mono text-xs">
                <span class="text-exito">+{{ formatearBs(m.ingresos) }}</span>
                <span class="mx-1.5 text-borde-fuerte">|</span>
                <span class="text-alerta">-{{ formatearBs(m.egresos) }}</span>
                <span class="ml-2 font-semibold text-espresso">Neto: {{ formatearBs(m.neto) }}</span>
              </div>
            </div>
            <p v-if="reporteCaja.por_metodo_pago.length === 0" class="py-4 text-xs text-mist">
              Sin movimientos registrados en el período.
            </p>
          </div>
        </section>

        <section class="panel-editorial p-5">
          <h2 class="border-b border-borde pb-3 font-serif text-xl font-semibold text-espresso">
            Movimientos por origen
          </h2>
          <div class="mt-3 divide-y divide-borde">
            <div
              v-for="o in reporteCaja.por_origen"
              :key="o.origen_tipo"
              class="flex items-center justify-between py-2.5 text-sm"
            >
              <div>
                <span class="font-semibold text-espresso">{{ etiquetaOrigenMovimiento(o.origen_tipo) }}</span>
                <span class="ml-2 font-mono text-xs text-mist">({{ o.cantidad_movimientos }} mov.)</span>
              </div>
              <div class="text-right font-mono text-xs">
                <span class="font-semibold text-exito">+{{ formatearBs(o.ingresos) }}</span>
                <span class="ml-2 font-semibold text-alerta">-{{ formatearBs(o.egresos) }}</span>
              </div>
            </div>
            <p v-if="reporteCaja.por_origen.length === 0" class="py-4 text-xs text-mist">
              Sin movimientos registrados en el período.
            </p>
          </div>
        </section>
      </div>

      <section class="panel-editorial overflow-hidden">
        <div class="border-b border-borde px-5 py-3.5">
          <h2 id="tabla-hist-cajas-titulo" class="font-serif text-xl font-semibold text-espresso">Historial de cajas</h2>
        </div>
        <div tabindex="0" role="region" aria-labelledby="tabla-hist-cajas-titulo" class="tabla-wrapper">
          <table class="tabla-operativa">
            <thead>
              <tr>
                <th scope="col">Caja</th>
                <th scope="col">Empleado</th>
                <th scope="col">Apertura / Cierre</th>
                <th scope="col" class="text-right">Inicial</th>
                <th scope="col" class="text-right">Esperado</th>
                <th scope="col" class="text-right">Declarado</th>
                <th scope="col" class="text-right">Diferencia</th>
                <th scope="col">Estado</th>
              </tr>
            </thead>
            <tbody class="bg-superficie">
              <tr v-if="reporteCaja.cajas.length === 0">
                <td colspan="8" class="py-6 text-center text-sm text-mist">
                  No hay cajas registradas en el período seleccionado.
                </td>
              </tr>
              <tr v-for="c in reporteCaja.cajas" :key="c.id">
                <td class="whitespace-nowrap font-mono text-xs font-semibold text-midnight">#{{ c.id }}</td>
                <td class="text-xs text-espresso">{{ c.empleado?.nombre || `#${c.empleado_id}` }}</td>
                <td class="font-mono text-xs text-mist">
                  <div>{{ formatearFechaHora(c.fecha_apertura) }}</div>
                  <div v-if="c.fecha_cierre" class="text-mist/75">{{ formatearFechaHora(c.fecha_cierre) }}</div>
                </td>
                <td class="whitespace-nowrap text-right font-mono text-xs text-espresso">{{ formatearBs(c.monto_inicial) }}</td>
                <td class="whitespace-nowrap text-right font-mono text-xs text-espresso">
                  {{ c.monto_esperado !== null ? formatearBs(c.monto_esperado) : '—' }}
                </td>
                <td class="whitespace-nowrap text-right font-mono text-xs text-espresso">
                  {{ c.monto_final_declarado !== null ? formatearBs(c.monto_final_declarado) : '—' }}
                </td>
                <td
                  class="whitespace-nowrap text-right font-mono text-xs font-semibold"
                  :class="
                    c.diferencia === null
                      ? 'text-mist'
                      : Number(c.diferencia) === 0
                        ? 'text-exito'
                        : 'text-alerta'
                  "
                >
                  {{ c.diferencia !== null ? formatearBs(c.diferencia) : '—' }}
                </td>
                <td class="whitespace-nowrap">
                  <div class="flex flex-col items-start gap-1">
                    <span
                      class="rounded-[2px] border px-2 py-0.5 font-mono text-[0.6875rem] font-semibold"
                      :class="
                        c.abierta
                          ? 'border-exito-borde bg-exito-fondo text-exito'
                          : 'border-borde bg-papel text-mist'
                      "
                    >
                      {{ c.abierta ? 'Abierta' : 'Cerrada' }}
                    </span>
                    <span
                      v-if="c.fuera_de_turno"
                      class="rounded-[2px] border border-advertencia-borde bg-advertencia-fondo px-2 py-0.5 font-mono text-[0.625rem] font-semibold text-advertencia"
                      :title="c.observacion_apertura || 'Apertura fuera de turno'"
                    >
                      Fuera de turno
                    </span>
                    <p
                      v-if="c.fuera_de_turno && c.observacion_apertura"
                      class="max-w-[14rem] whitespace-normal text-[0.6875rem] leading-snug text-mist"
                    >
                      {{ c.observacion_apertura }}
                    </p>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </div>

    <!-- Inteligencia Operativa (IA): Alertas, Stock muerto, Afluencia y Copiloto Gerencial -->
    <section class="grid gap-6 border-t border-borde pt-6 lg:grid-cols-12" aria-labelledby="titulo-ia-reportes">
      <div class="panel-editorial space-y-4 p-5 lg:col-span-6">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-borde pb-3">
          <div class="flex items-center gap-2">
            <Sparkles class="h-4 w-4 text-leather" :stroke-width="1.75" aria-hidden="true" />
            <h2 id="titulo-ia-reportes" class="font-serif text-xl font-semibold text-espresso">
              Alertas Inteligentes (IA)
            </h2>
          </div>
          <button
            type="button"
            class="btn-secundario px-2.5 py-1 text-xs"
            :disabled="cargandoAnomalias"
            @click="cargarAnomaliasIa"
          >
            {{ cargandoAnomalias ? 'Analizando...' : 'Actualizar' }}
          </button>
        </div>

        <p v-if="errorIa" role="alert" class="alerta-error text-xs">
          <AlertCircle class="h-4 w-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
          <span>{{ errorIa }}</span>
        </p>

        <div v-if="cargandoAnomalias && !anomaliasIa" class="py-6 text-center font-mono text-xs text-mist">
          Analizando cajas, rotación y sala de lectura...
        </div>

        <template v-else-if="anomaliasIa">
          <div class="grid grid-cols-3 divide-x divide-borde border border-borde bg-papel text-center">
            <div class="p-2.5">
              <p class="font-mono text-[0.625rem] uppercase text-mist">Alertas</p>
              <p class="font-mono text-lg font-semibold text-espresso">{{ anomaliasIa.resumen?.total_alertas ?? 0 }}</p>
            </div>
            <div class="p-2.5">
              <p class="font-mono text-[0.625rem] uppercase text-mist">Stock muerto</p>
              <p class="font-mono text-lg font-semibold text-espresso">{{ anomaliasIa.resumen?.total_stock_muerto ?? 0 }}</p>
            </div>
            <div class="p-2.5">
              <p class="font-mono text-[0.625rem] uppercase text-mist">Pases sala</p>
              <p class="font-mono text-lg font-semibold text-espresso">{{ anomaliasIa.afluencia_sala?.total_pases ?? 0 }}</p>
            </div>
          </div>

          <div v-if="anomaliasIa.alertas?.length" class="space-y-2">
            <p class="font-mono text-[0.625rem] uppercase tracking-[0.08em] text-mist">Anomalías detectadas</p>
            <article
              v-for="(alerta, idx) in anomaliasIa.alertas"
              :key="idx"
              class="rounded-[2px] border px-3 py-2 text-xs"
              :class="
                alerta.severidad === 'alta'
                  ? 'border-alerta-borde bg-alerta-fondo text-alerta'
                  : 'border-advertencia-borde bg-advertencia-fondo text-advertencia'
              "
            >
              <p class="font-semibold">{{ alerta.titulo }}</p>
              <p class="mt-0.5 text-[0.6875rem] opacity-90">{{ alerta.detalle }}</p>
            </article>
          </div>
          <p v-else class="text-xs text-exito">
            Sin anomalías estadísticas en cajas ni cancelaciones recientes.
          </p>

          <div v-if="anomaliasIa.stock_muerto?.length" class="space-y-1.5 border-t border-borde pt-3">
            <p class="font-mono text-[0.625rem] uppercase tracking-[0.08em] text-mist">
              Stock sin rotación (90 días)
            </p>
            <div
              v-for="item in anomaliasIa.stock_muerto.slice(0, 4)"
              :key="item.id"
              class="flex items-start justify-between gap-2 text-xs"
            >
              <div class="min-w-0">
                <p class="truncate font-medium text-espresso">{{ item.titulo }}</p>
                <p class="text-[0.6875rem] text-mist">{{ item.recomendacion }}</p>
              </div>
              <span class="shrink-0 font-mono text-[0.6875rem] text-leather">
                {{ item.stock_venta }} unid.
              </span>
            </div>
          </div>

          <p
            v-if="anomaliasIa.afluencia_sala?.recomendacion_turno"
            class="border-t border-borde pt-3 text-xs leading-relaxed text-espresso/85"
          >
            <strong class="font-semibold text-midnight">Afluencia en sala:</strong>
            {{ anomaliasIa.afluencia_sala.recomendacion_turno }}
          </p>
        </template>
      </div>

      <div class="panel-editorial space-y-4 p-5 lg:col-span-6">
        <div class="flex items-center gap-2 border-b border-borde pb-3">
          <BarChart3 class="h-4 w-4 text-midnight" :stroke-width="1.75" aria-hidden="true" />
          <h2 class="font-serif text-xl font-semibold text-espresso">Copiloto Gerencial</h2>
        </div>

        <p class="text-xs text-mist">
          Consultas rápidas en lenguaje natural con datos reales en solo lectura (plantillas SQL seguras).
        </p>

        <div class="flex flex-wrap gap-1.5">
          <button
            v-for="chip in preguntasRapidasCopiloto"
            :key="chip"
            type="button"
            class="rounded-full border border-borde-fuerte bg-papel px-2.5 py-1 text-[0.6875rem] text-espresso transition-colors hover:border-midnight hover:bg-papel-alt"
            @click="consultarCopiloto(chip)"
          >
            {{ chip }}
          </button>
        </div>

        <form class="flex gap-2" @submit.prevent="consultarCopiloto()">
          <label for="copiloto-input" class="sr-only">Pregunta para el copiloto gerencial</label>
          <input
            id="copiloto-input"
            v-model="preguntaCopiloto"
            type="text"
            maxlength="400"
            placeholder="Ej: ¿Cuánto entró por QR vs efectivo?"
            class="input-editorial flex-1 text-xs"
          />
          <button
            type="submit"
            :disabled="respondiendoCopiloto || !preguntaCopiloto.trim()"
            class="btn-primario px-3 text-xs"
          >
            <Send class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
            <span>Consultar</span>
          </button>
        </form>

        <div v-if="respondiendoCopiloto" class="py-4 font-mono text-xs text-mist">
          Consultando indicadores reales...
        </div>

        <div v-else-if="respuestaCopiloto" class="space-y-3 rounded-[2px] border border-borde bg-papel p-3.5">
          <div v-if="respuestaCopiloto.metricas?.length" class="grid grid-cols-2 gap-2 sm:grid-cols-4">
            <div
              v-for="m in respuestaCopiloto.metricas"
              :key="m.etiqueta"
              class="border border-borde bg-superficie px-2.5 py-1.5"
            >
              <p class="truncate font-mono text-[0.625rem] uppercase text-mist">{{ m.etiqueta }}</p>
              <p class="truncate font-mono text-xs font-semibold text-midnight">{{ m.valor }}</p>
            </div>
          </div>
          <p class="whitespace-pre-line text-xs leading-relaxed text-espresso">
            {{ respuestaCopiloto.respuesta }}
          </p>
        </div>
      </div>
    </section>
  </div>
</template>
