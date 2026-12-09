<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { AlertCircle, AlertTriangle, BarChart3, BookOpen, FileSpreadsheet, FileText, Wallet } from 'lucide-vue-next'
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

async function cargarReporteActual() {
  errorGeneral.value = ''

  if (tabActiva.value !== 'inventario' && filtrosFechas.desde && filtrosFechas.hasta && filtrosFechas.desde > filtrosFechas.hasta) {
    errorGeneral.value = 'La fecha "Desde" no puede ser posterior a la fecha "Hasta".'
    return
  }

  cargando.value = true

  try {
    if (tabActiva.value === 'ventas') {
      const params = {}
      if (filtrosFechas.desde) params.desde = filtrosFechas.desde
      if (filtrosFechas.hasta) params.hasta = filtrosFechas.hasta
      const { data } = await api.get('/reportes/ventas', { params })
      reporteVentas.value = data
    } else if (tabActiva.value === 'inventario') {
      const { data } = await api.get('/reportes/inventario', {
        params: { umbral_bajo_stock: Number(umbralBajoStock.value || 0) },
      })
      reporteInventario.value = data
    } else {
      const params = {}
      if (filtrosFechas.desde) params.desde = filtrosFechas.desde
      if (filtrosFechas.hasta) params.hasta = filtrosFechas.hasta
      const { data } = await api.get('/reportes/caja', { params })
      reporteCaja.value = data
    }
  } catch (err) {
    errorGeneral.value = extraerMensajeError(err, 'No se pudo cargar el reporte solicitado.')
  } finally {
    cargando.value = false
  }
}

function seleccionarTab(tab) {
  tabActiva.value = tab
  cargarReporteActual()
}

function limpiarFechas() {
  filtrosFechas.desde = ''
  filtrosFechas.hasta = ''
  cargarReporteActual()
}

onMounted(() => {
  cargarReporteActual()
})
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#E7E2D8] pb-4">
      <div>
        <h1 class="font-serif text-2xl font-semibold tracking-tight text-[#1C1917] sm:text-3xl">
          Reportes Gerenciales
        </h1>
        <p class="mt-1 text-sm text-[#57534E]">
          Consolidado de ventas por rango de fechas, valorización de inventario y arqueo histórico de cajas.
        </p>
      </div>

      <div class="inline-flex rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-1">
        <button
          type="button"
          class="inline-flex items-center gap-1.5 rounded-md px-3.5 py-1.5 text-sm font-semibold transition"
          :class="tabActiva === 'ventas' ? 'bg-[#1B4332] text-white' : 'text-[#57534E] hover:bg-[#F5F2EB] hover:text-[#1C1917]'"
          @click="seleccionarTab('ventas')"
        >
          <BarChart3 class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
          <span>Ventas</span>
        </button>
        <button
          type="button"
          class="inline-flex items-center gap-1.5 rounded-md px-3.5 py-1.5 text-sm font-semibold transition"
          :class="tabActiva === 'inventario' ? 'bg-[#1B4332] text-white' : 'text-[#57534E] hover:bg-[#F5F2EB] hover:text-[#1C1917]'"
          @click="seleccionarTab('inventario')"
        >
          <BookOpen class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
          <span>Inventario</span>
        </button>
        <button
          type="button"
          class="inline-flex items-center gap-1.5 rounded-md px-3.5 py-1.5 text-sm font-semibold transition"
          :class="tabActiva === 'caja' ? 'bg-[#1B4332] text-white' : 'text-[#57534E] hover:bg-[#F5F2EB] hover:text-[#1C1917]'"
          @click="seleccionarTab('caja')"
        >
          <Wallet class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
          <span>Caja</span>
        </button>
      </div>
    </div>

    <!-- Barra de filtros y exportación -->
    <section class="flex flex-wrap items-end justify-between gap-4 rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-4">
      <form
        v-if="tabActiva !== 'inventario'"
        class="flex flex-wrap items-end gap-3"
        @submit.prevent="cargarReporteActual"
      >
        <div>
          <label for="rep-desde" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-[#57534E]">
            Desde
          </label>
          <input
            id="rep-desde"
            v-model="filtrosFechas.desde"
            type="date"
            class="rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1C1917] tabular-nums focus:border-[#1B4332] focus:outline-none"
          />
        </div>
        <div>
          <label for="rep-hasta" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-[#57534E]">
            Hasta
          </label>
          <input
            id="rep-hasta"
            v-model="filtrosFechas.hasta"
            type="date"
            class="rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1C1917] tabular-nums focus:border-[#1B4332] focus:outline-none"
          />
        </div>
        <button
          type="submit"
          :disabled="cargando"
          class="rounded-md bg-[#1B4332] px-4 py-2 text-sm font-semibold text-white transition hover:bg-[#143326]"
        >
          Aplicar filtro
        </button>
        <button
          type="button"
          class="rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-2 text-sm font-medium text-[#1C1917] hover:bg-[#F5F2EB]"
          @click="limpiarFechas"
        >
          Todo el historial
        </button>
      </form>

      <form v-else class="flex flex-wrap items-end gap-3" @submit.prevent="cargarReporteActual">
        <div>
          <label for="rep-umbral" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-[#57534E]">
            Umbral de alerta bajo stock (unidades)
          </label>
          <input
            id="rep-umbral"
            v-model="umbralBajoStock"
            type="number"
            min="0"
            max="1000"
            class="w-44 rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1C1917] tabular-nums focus:border-[#1B4332] focus:outline-none"
          />
        </div>
        <button
          type="submit"
          :disabled="cargando"
          class="rounded-md bg-[#1B4332] px-4 py-2 text-sm font-semibold text-white transition hover:bg-[#143326]"
        >
          Actualizar inventario
        </button>
      </form>

      <div class="flex flex-wrap items-center gap-2">
        <button
          type="button"
          :disabled="cargando || !datosReporteActivo || exportandoPdf"
          class="inline-flex items-center gap-1.5 rounded-md border border-[#1C1917] bg-[#FFFFFF] px-3.5 py-2 text-sm font-semibold text-[#1C1917] transition hover:bg-[#F5F2EB] disabled:cursor-not-allowed disabled:opacity-50"
          @click="descargarPdf"
        >
          <FileText class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
          <span>{{ exportandoPdf ? 'Generando PDF...' : 'Exportar PDF' }}</span>
        </button>
        <button
          type="button"
          :disabled="cargando || !datosReporteActivo || exportandoExcel"
          class="inline-flex items-center gap-1.5 rounded-md border border-[#1B4332] bg-[#EEF6F1] px-3.5 py-2 text-sm font-semibold text-[#1B4332] transition hover:bg-[#DCECE2] disabled:cursor-not-allowed disabled:opacity-50"
          @click="descargarExcel"
        >
          <FileSpreadsheet class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
          <span>{{ exportandoExcel ? 'Generando Excel...' : 'Exportar Excel' }}</span>
        </button>
      </div>
    </section>

    <div v-if="errorGeneral" role="alert" class="flex items-center gap-2 rounded-md border border-[#FECACA] bg-[#FEF2F2] px-4 py-3 text-sm text-[#991B1B]">
      <AlertCircle class="h-4 w-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
      <span>{{ errorGeneral }}</span>
    </div>

    <div v-if="cargando" class="py-10 text-center text-sm text-[#57534E]">Generando reporte...</div>

    <!-- REPORTE VENTAS -->
    <template v-else-if="tabActiva === 'ventas' && reporteVentas">
      <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-4">
          <p class="text-xs font-semibold uppercase tracking-wider text-[#57534E]">Total de ventas</p>
          <p class="mt-1 font-serif text-2xl font-semibold text-[#1C1917] tabular-nums">{{ reporteVentas.resumen.total_ventas }}</p>
        </div>
        <div class="rounded-lg border border-[#BBDEC8] bg-[#EEF6F1] p-4">
          <p class="text-xs font-semibold uppercase tracking-wider text-[#166534]">Monto total vendido</p>
          <p class="mt-1 font-serif text-2xl font-semibold text-[#166534] tabular-nums">{{ formatearBs(reporteVentas.resumen.monto_total) }}</p>
        </div>
        <div class="rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-4">
          <p class="text-xs font-semibold uppercase tracking-wider text-[#57534E]">Unidades vendidas</p>
          <p class="mt-1 font-serif text-2xl font-semibold text-[#1B4332] tabular-nums">{{ reporteVentas.resumen.unidades_vendidas }}</p>
        </div>
        <div class="rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-4">
          <p class="text-xs font-semibold uppercase tracking-wider text-[#57534E]">Ticket promedio</p>
          <p class="mt-1 font-serif text-2xl font-semibold text-[#1C1917] tabular-nums">{{ formatearBs(reporteVentas.resumen.ticket_promedio) }}</p>
        </div>
      </div>

      <div class="grid gap-6 lg:grid-cols-2">
        <section class="rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-5">
          <h2 class="font-serif text-lg font-semibold text-[#1C1917]">Por método de pago</h2>
          <div class="mt-3 space-y-2">
            <div
              v-for="item in reporteVentas.por_metodo_pago"
              :key="item.metodo_pago"
              class="flex items-center justify-between rounded-md border border-[#E7E2D8] bg-[#FAF8F5] px-3.5 py-2.5 text-sm"
            >
              <div>
                <span class="font-semibold text-[#1C1917]">{{ etiquetaMetodoPago(item.metodo_pago) }}</span>
                <span class="ml-2 text-xs text-[#57534E] tabular-nums">({{ item.cantidad_ventas }} ventas)</span>
              </div>
              <span class="font-bold text-[#1C1917] tabular-nums">{{ formatearBs(item.monto_total) }}</span>
            </div>
            <p v-if="reporteVentas.por_metodo_pago.length === 0" class="text-xs text-[#57534E]">Sin datos en el periodo.</p>
          </div>
        </section>

        <section class="rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-5">
          <h2 class="font-serif text-lg font-semibold text-[#1C1917]">Por categoría</h2>
          <div class="mt-3 space-y-2">
            <div
              v-for="cat in reporteVentas.por_categoria"
              :key="cat.categoria"
              class="flex items-center justify-between rounded-md border border-[#E7E2D8] bg-[#FAF8F5] px-3.5 py-2.5 text-sm"
            >
              <div>
                <span class="font-semibold text-[#1C1917]">{{ cat.categoria }}</span>
                <span class="ml-2 text-xs text-[#57534E] tabular-nums">({{ cat.unidades_vendidas }} unid.)</span>
              </div>
              <span class="font-bold text-[#1C1917] tabular-nums">{{ formatearBs(cat.monto_total) }}</span>
            </div>
            <p v-if="reporteVentas.por_categoria.length === 0" class="text-xs text-[#57534E]">Sin datos en el periodo.</p>
          </div>
        </section>
      </div>

      <section class="rounded-lg border border-[#E7E2D8] bg-[#FFFFFF]">
        <div class="border-b border-[#E7E2D8] px-5 py-3.5">
          <h2 id="tabla-top-libros-titulo" class="font-serif text-lg font-semibold text-[#1C1917]">Top 10 libros más vendidos</h2>
        </div>
        <div tabindex="0" role="region" aria-labelledby="tabla-top-libros-titulo" class="overflow-x-auto">
          <table class="min-w-full divide-y divide-[#E7E2D8] text-sm">
            <thead class="border-b border-[#E7E2D8] bg-[#FAF8F5] text-left text-xs font-semibold uppercase tracking-wider text-[#57534E]">
              <tr>
                <th scope="col" class="px-4 py-2.5">Libro</th>
                <th scope="col" class="px-4 py-2.5">Categoría</th>
                <th scope="col" class="px-4 py-2.5 text-center">Unidades</th>
                <th scope="col" class="px-4 py-2.5 text-right">Ingresos</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-[#E7E2D8] bg-[#FFFFFF]">
              <tr v-if="reporteVentas.top_libros.length === 0">
                <td colspan="4" class="px-4 py-6 text-center text-[#57534E]">
                  No hay libros vendidos en el período seleccionado.
                </td>
              </tr>
              <tr v-for="l in reporteVentas.top_libros" :key="l.libro_id" class="transition-colors hover:bg-[#F5F2EB]">
                <td class="px-4 py-2.5">
                  <p class="font-semibold text-[#1C1917]">{{ l.titulo }}</p>
                  <p class="text-xs text-[#57534E]">{{ l.autor }}</p>
                </td>
                <td class="px-4 py-2.5 text-xs text-[#57534E]">{{ l.categoria }}</td>
                <td class="px-4 py-2.5 text-center font-bold text-[#1B4332] tabular-nums">{{ l.unidades_vendidas }}</td>
                <td class="px-4 py-2.5 text-right font-bold text-[#1C1917] tabular-nums">{{ formatearBs(l.monto_total) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </template>

    <!-- REPORTE INVENTARIO -->
    <template v-else-if="tabActiva === 'inventario' && reporteInventario">
      <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-4">
          <p class="text-xs font-semibold uppercase tracking-wider text-[#57534E]">Total de títulos</p>
          <p class="mt-1 font-serif text-2xl font-semibold text-[#1C1917] tabular-nums">{{ reporteInventario.resumen.total_titulos }}</p>
        </div>
        <div class="rounded-lg border border-[#BBDEC8] bg-[#EEF6F1] p-4">
          <p class="text-xs font-semibold uppercase tracking-wider text-[#166534]">Valor inventario venta</p>
          <p class="mt-1 font-serif text-2xl font-semibold text-[#166534] tabular-nums">
            {{ formatearBs(reporteInventario.resumen.valor_inventario_venta) }}
          </p>
        </div>
        <div class="rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-4">
          <p class="text-xs font-semibold uppercase tracking-wider text-[#57534E]">Unidades Venta / Sala</p>
          <p class="mt-1 font-serif text-2xl font-semibold text-[#1B4332] tabular-nums">
            {{ reporteInventario.resumen.total_unidades_venta }} / {{ reporteInventario.resumen.total_unidades_sala }}
          </p>
        </div>
        <div class="rounded-lg border border-[#FDE68A] bg-[#FEF3C7] p-4">
          <p class="text-xs font-semibold uppercase tracking-wider text-[#B45309] tabular-nums">
            Alertas bajo stock (&le; {{ reporteInventario.umbral_bajo_stock }})
          </p>
          <p class="mt-1 font-serif text-2xl font-semibold text-[#1C1917] tabular-nums">
            {{ reporteInventario.resumen.libros_bajo_stock_count }}
          </p>
          <p class="text-xs text-[#B45309] tabular-nums">
            Sin stock venta: {{ reporteInventario.resumen.libros_sin_stock_venta_count }}
          </p>
        </div>
      </div>

      <section class="rounded-lg border border-[#E7E2D8] bg-[#FFFFFF]">
        <div class="border-b border-[#E7E2D8] px-5 py-3.5">
          <h2 id="tabla-inv-cat-titulo" class="font-serif text-lg font-semibold text-[#1C1917]">Inventario por categoría</h2>
        </div>
        <div tabindex="0" role="region" aria-labelledby="tabla-inv-cat-titulo" class="overflow-x-auto">
          <table class="min-w-full divide-y divide-[#E7E2D8] text-sm">
            <thead class="border-b border-[#E7E2D8] bg-[#FAF8F5] text-left text-xs font-semibold uppercase tracking-wider text-[#57534E]">
              <tr>
                <th scope="col" class="px-4 py-2.5">Categoría</th>
                <th scope="col" class="px-4 py-2.5 text-center">Títulos</th>
                <th scope="col" class="px-4 py-2.5 text-center">Stock Venta</th>
                <th scope="col" class="px-4 py-2.5 text-center">Stock Sala</th>
                <th scope="col" class="px-4 py-2.5 text-right">Valorizado</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-[#E7E2D8] bg-[#FFFFFF]">
              <tr v-for="c in reporteInventario.por_categoria" :key="c.categoria" class="transition-colors hover:bg-[#F5F2EB]">
                <td class="px-4 py-2.5 font-semibold text-[#1C1917]">{{ c.categoria }}</td>
                <td class="px-4 py-2.5 text-center text-[#57534E] tabular-nums">{{ c.titulos }}</td>
                <td class="px-4 py-2.5 text-center font-semibold text-[#166534] tabular-nums">{{ c.unidades_venta }}</td>
                <td class="px-4 py-2.5 text-center font-semibold text-[#B45309] tabular-nums">{{ c.unidades_sala }}</td>
                <td class="px-4 py-2.5 text-right font-bold text-[#1C1917] tabular-nums">
                  {{ formatearBs(c.valor_inventario_venta) }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <section class="rounded-lg border border-[#FDE68A] bg-[#FFFFFF]">
        <div class="flex items-center gap-2 border-b border-[#FDE68A] bg-[#FEF3C7] px-5 py-3.5">
          <AlertTriangle class="h-4 w-4 text-[#B45309]" :stroke-width="1.75" aria-hidden="true" />
          <h2 id="tabla-bajo-stock-titulo" class="font-serif text-lg font-semibold text-[#1C1917]">Alertas de bajo stock para venta</h2>
        </div>
        <div tabindex="0" role="region" aria-labelledby="tabla-bajo-stock-titulo" class="overflow-x-auto">
          <table class="min-w-full divide-y divide-[#E7E2D8] text-sm">
            <thead class="border-b border-[#E7E2D8] bg-[#FAF8F5] text-left text-xs font-semibold uppercase tracking-wider text-[#57534E]">
              <tr>
                <th scope="col" class="px-4 py-2.5">Libro</th>
                <th scope="col" class="px-4 py-2.5">Categoría</th>
                <th scope="col" class="px-4 py-2.5 text-center">Stock Venta</th>
                <th scope="col" class="px-4 py-2.5 text-center">Stock Sala</th>
                <th scope="col" class="px-4 py-2.5 text-right">Precio</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-[#E7E2D8] bg-[#FFFFFF]">
              <tr v-if="reporteInventario.alertas_bajo_stock.length === 0">
                <td colspan="5" class="px-4 py-6 text-center text-[#57534E]">
                  Todos los libros superan el umbral configurado.
                </td>
              </tr>
              <tr v-for="a in reporteInventario.alertas_bajo_stock" :key="a.id" class="transition-colors hover:bg-[#F5F2EB]">
                <td class="px-4 py-2.5">
                  <p class="font-semibold text-[#1C1917]">{{ a.titulo }}</p>
                  <p class="text-xs text-[#57534E]">{{ a.autor }}</p>
                </td>
                <td class="px-4 py-2.5 text-xs text-[#57534E]">{{ a.categoria }}</td>
                <td class="px-4 py-2.5 text-center">
                  <span class="rounded-md border border-[#FECACA] bg-[#FEF2F2] px-2 py-0.5 text-xs font-bold text-[#991B1B] tabular-nums">
                    {{ a.stock_venta }}
                  </span>
                </td>
                <td class="px-4 py-2.5 text-center text-xs text-[#1C1917] tabular-nums">{{ a.stock_sala }}</td>
                <td class="px-4 py-2.5 text-right font-semibold text-[#1C1917] tabular-nums">{{ formatearBs(a.precio_venta) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </template>

    <!-- REPORTE CAJA -->
    <template v-else-if="tabActiva === 'caja' && reporteCaja">
      <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-4">
          <p class="text-xs font-semibold uppercase tracking-wider text-[#57534E]">Cajas (Abiertas / Cerradas)</p>
          <p class="mt-1 font-serif text-2xl font-semibold text-[#1C1917] tabular-nums">
            {{ reporteCaja.resumen.total_cajas }}
            <span class="font-sans text-sm font-normal text-[#57534E]">
              ({{ reporteCaja.resumen.cajas_abiertas }} / {{ reporteCaja.resumen.cajas_cerradas }})
            </span>
          </p>
        </div>
        <div class="rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-4">
          <p class="text-xs font-semibold uppercase tracking-wider text-[#57534E]">Esperado acumulado (efectivo)</p>
          <p class="mt-1 font-serif text-2xl font-semibold text-[#1B4332] tabular-nums">
            {{ formatearBs(reporteCaja.resumen.total_monto_esperado) }}
          </p>
        </div>
        <div class="rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-4">
          <p class="text-xs font-semibold uppercase tracking-wider text-[#57534E]">Declarado acumulado</p>
          <p class="mt-1 font-serif text-2xl font-semibold text-[#1C1917] tabular-nums">
            {{ formatearBs(reporteCaja.resumen.total_monto_final_declarado) }}
          </p>
        </div>
        <div class="rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-4">
          <p class="text-xs font-semibold uppercase tracking-wider text-[#57534E]">Diferencia acumulada</p>
          <p
            class="mt-1 font-serif text-2xl font-semibold tabular-nums"
            :class="
              Number(reporteCaja.resumen.diferencia_acumulada) === 0
                ? 'text-[#166534]'
                : 'text-[#991B1B]'
            "
          >
            {{ formatearBs(reporteCaja.resumen.diferencia_acumulada) }}
          </p>
        </div>
      </div>

      <div class="grid gap-6 lg:grid-cols-2">
        <section class="rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-5">
          <h2 class="font-serif text-lg font-semibold text-[#1C1917]">Movimientos por método de pago</h2>
          <div class="mt-3 space-y-2">
            <div
              v-for="m in reporteCaja.por_metodo_pago"
              :key="m.metodo_pago"
              class="flex items-center justify-between rounded-md border border-[#E7E2D8] bg-[#FAF8F5] px-3.5 py-2.5 text-sm"
            >
              <span class="font-semibold text-[#1C1917]">{{ etiquetaMetodoPago(m.metodo_pago) }}</span>
              <div class="text-right text-xs tabular-nums">
                <span class="text-[#166534]">+{{ formatearBs(m.ingresos) }}</span>
                <span class="mx-1 text-[#E7E2D8]">|</span>
                <span class="text-[#991B1B]">-{{ formatearBs(m.egresos) }}</span>
                <span class="ml-2 font-bold text-[#1C1917]">Neto: {{ formatearBs(m.neto) }}</span>
              </div>
            </div>
            <p v-if="reporteCaja.por_metodo_pago.length === 0" class="text-xs text-[#57534E]">
              Sin movimientos registrados en el período.
            </p>
          </div>
        </section>

        <section class="rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-5">
          <h2 class="font-serif text-lg font-semibold text-[#1C1917]">Movimientos por origen</h2>
          <div class="mt-3 space-y-2">
            <div
              v-for="o in reporteCaja.por_origen"
              :key="o.origen_tipo"
              class="flex items-center justify-between rounded-md border border-[#E7E2D8] bg-[#FAF8F5] px-3.5 py-2.5 text-sm"
            >
              <div>
                <span class="font-semibold text-[#1C1917]">{{ etiquetaOrigenMovimiento(o.origen_tipo) }}</span>
                <span class="ml-2 text-xs text-[#57534E] tabular-nums">({{ o.cantidad_movimientos }} mov.)</span>
              </div>
              <div class="text-right text-xs tabular-nums">
                <span class="font-semibold text-[#166534]">+{{ formatearBs(o.ingresos) }}</span>
                <span class="ml-2 font-semibold text-[#991B1B]">-{{ formatearBs(o.egresos) }}</span>
              </div>
            </div>
            <p v-if="reporteCaja.por_origen.length === 0" class="text-xs text-[#57534E]">
              Sin movimientos registrados en el período.
            </p>
          </div>
        </section>
      </div>

      <section class="rounded-lg border border-[#E7E2D8] bg-[#FFFFFF]">
        <div class="border-b border-[#E7E2D8] px-5 py-3.5">
          <h2 id="tabla-hist-cajas-titulo" class="font-serif text-lg font-semibold text-[#1C1917]">Historial de cajas</h2>
        </div>
        <div tabindex="0" role="region" aria-labelledby="tabla-hist-cajas-titulo" class="overflow-x-auto">
          <table class="min-w-full divide-y divide-[#E7E2D8] text-sm">
            <thead class="border-b border-[#E7E2D8] bg-[#FAF8F5] text-left text-xs font-semibold uppercase tracking-wider text-[#57534E]">
              <tr>
                <th scope="col" class="px-4 py-2.5">Caja</th>
                <th scope="col" class="px-4 py-2.5">Empleado</th>
                <th scope="col" class="px-4 py-2.5">Apertura / Cierre</th>
                <th scope="col" class="px-4 py-2.5 text-right">Inicial</th>
                <th scope="col" class="px-4 py-2.5 text-right">Esperado</th>
                <th scope="col" class="px-4 py-2.5 text-right">Declarado</th>
                <th scope="col" class="px-4 py-2.5 text-right">Diferencia</th>
                <th scope="col" class="px-4 py-2.5">Estado</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-[#E7E2D8] bg-[#FFFFFF]">
              <tr v-if="reporteCaja.cajas.length === 0">
                <td colspan="8" class="px-4 py-6 text-center text-[#57534E]">
                  No hay cajas registradas en el período seleccionado.
                </td>
              </tr>
              <tr v-for="c in reporteCaja.cajas" :key="c.id" class="transition-colors hover:bg-[#F5F2EB]">
                <td class="whitespace-nowrap px-4 py-2.5 font-mono text-xs font-semibold text-[#1C1917] tabular-nums">#{{ c.id }}</td>
                <td class="px-4 py-2.5 text-xs text-[#1C1917]">{{ c.empleado?.nombre || `#${c.empleado_id}` }}</td>
                <td class="px-4 py-2.5 text-xs text-[#57534E] tabular-nums">
                  <div>{{ formatearFechaHora(c.fecha_apertura) }}</div>
                  <div v-if="c.fecha_cierre" class="text-[#57534E]/70">{{ formatearFechaHora(c.fecha_cierre) }}</div>
                </td>
                <td class="whitespace-nowrap px-4 py-2.5 text-right text-xs text-[#1C1917] tabular-nums">{{ formatearBs(c.monto_inicial) }}</td>
                <td class="whitespace-nowrap px-4 py-2.5 text-right text-xs text-[#1C1917] tabular-nums">
                  {{ c.monto_esperado !== null ? formatearBs(c.monto_esperado) : '—' }}
                </td>
                <td class="whitespace-nowrap px-4 py-2.5 text-right text-xs text-[#1C1917] tabular-nums">
                  {{ c.monto_final_declarado !== null ? formatearBs(c.monto_final_declarado) : '—' }}
                </td>
                <td
                  class="whitespace-nowrap px-4 py-2.5 text-right text-xs font-bold tabular-nums"
                  :class="
                    c.diferencia === null
                      ? 'text-[#57534E]'
                      : Number(c.diferencia) === 0
                        ? 'text-[#166534]'
                        : 'text-[#991B1B]'
                  "
                >
                  {{ c.diferencia !== null ? formatearBs(c.diferencia) : '—' }}
                </td>
                <td class="whitespace-nowrap px-4 py-2.5">
                  <span
                    class="rounded-md border px-2 py-0.5 text-xs font-semibold"
                    :class="
                      c.abierta
                        ? 'border-[#BBDEC8] bg-[#EEF6F1] text-[#166534]'
                        : 'border-[#E7E2D8] bg-[#FAF8F5] text-[#57534E]'
                    "
                  >
                    {{ c.abierta ? 'Abierta' : 'Cerrada' }}
                  </span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </template>
  </div>
</template>
