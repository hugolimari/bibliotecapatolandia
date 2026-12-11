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
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-borde pb-4">
      <div>
        <h1 class="font-serif text-2xl font-semibold tracking-tight text-tinta sm:text-3xl">
          Reportes Gerenciales
        </h1>
        <p class="mt-1 text-sm text-secundario">
          Consolidado de ventas por rango de fechas, valorización de inventario y arqueo histórico de cajas.
        </p>
      </div>

      <div role="tablist" aria-label="Tipo de reporte" class="inline-flex rounded-lg border border-borde bg-superficie p-1">
        <button
          type="button"
          role="tab"
          :aria-selected="tabActiva === 'ventas'"
          class="inline-flex items-center gap-1.5 rounded-md px-3.5 py-1.5 text-sm font-semibold transition-colors"
          :class="tabActiva === 'ventas' ? 'bg-biblioteca text-white' : 'text-secundario hover:bg-hover hover:text-tinta'"
          @click="seleccionarTab('ventas')"
        >
          <BarChart3 class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
          <span>Ventas</span>
        </button>
        <button
          type="button"
          role="tab"
          :aria-selected="tabActiva === 'inventario'"
          class="inline-flex items-center gap-1.5 rounded-md px-3.5 py-1.5 text-sm font-semibold transition-colors"
          :class="tabActiva === 'inventario' ? 'bg-biblioteca text-white' : 'text-secundario hover:bg-hover hover:text-tinta'"
          @click="seleccionarTab('inventario')"
        >
          <BookOpen class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
          <span>Inventario</span>
        </button>
        <button
          type="button"
          role="tab"
          :aria-selected="tabActiva === 'caja'"
          class="inline-flex items-center gap-1.5 rounded-md px-3.5 py-1.5 text-sm font-semibold transition-colors"
          :class="tabActiva === 'caja' ? 'bg-biblioteca text-white' : 'text-secundario hover:bg-hover hover:text-tinta'"
          @click="seleccionarTab('caja')"
        >
          <Wallet class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
          <span>Caja</span>
        </button>
      </div>
    </div>

    <!-- Barra de filtros y exportación -->
    <section class="card-editorial flex flex-wrap items-end justify-between gap-4 p-4">
      <form
        v-if="tabActiva !== 'inventario'"
        class="flex flex-wrap items-end gap-3"
        @submit.prevent="cargarReporteActual"
      >
        <div>
          <label for="rep-desde" class="label-editorial">
            Desde
          </label>
          <input
            id="rep-desde"
            v-model="filtrosFechas.desde"
            type="date"
            class="input-editorial w-auto px-3 tabular-nums"
          />
        </div>
        <div>
          <label for="rep-hasta" class="label-editorial">
            Hasta
          </label>
          <input
            id="rep-hasta"
            v-model="filtrosFechas.hasta"
            type="date"
            class="input-editorial w-auto px-3 tabular-nums"
          />
        </div>
        <button
          type="submit"
          :disabled="cargando"
          class="btn-primario"
        >
          Aplicar filtro
        </button>
        <button
          type="button"
          class="btn-secundario px-3"
          @click="limpiarFechas"
        >
          Todo el historial
        </button>
      </form>

      <form v-else class="flex flex-wrap items-end gap-3" @submit.prevent="cargarReporteActual">
        <div>
          <label for="rep-umbral" class="label-editorial">
            Umbral de alerta bajo stock (unidades)
          </label>
          <input
            id="rep-umbral"
            v-model="umbralBajoStock"
            type="number"
            min="0"
            max="1000"
            class="input-editorial w-44 px-3 tabular-nums"
          />
        </div>
        <button
          type="submit"
          :disabled="cargando"
          class="btn-primario"
        >
          Actualizar inventario
        </button>
      </form>

      <div class="flex flex-wrap items-center gap-2">
        <button
          type="button"
          :disabled="cargando || !datosReporteActivo || exportandoPdf"
          class="inline-flex items-center gap-1.5 rounded-md border border-tinta bg-superficie px-3.5 py-2 text-sm font-semibold text-tinta transition hover:bg-hover disabled:cursor-not-allowed disabled:opacity-50"
          @click="descargarPdf"
        >
          <FileText class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
          <span>{{ exportandoPdf ? 'Generando PDF...' : 'Exportar PDF' }}</span>
        </button>
        <button
          type="button"
          :disabled="cargando || !datosReporteActivo || exportandoExcel"
          class="inline-flex items-center gap-1.5 rounded-md border border-biblioteca bg-biblioteca-suave px-3.5 py-2 text-sm font-semibold text-biblioteca transition hover:bg-biblioteca-suave-hover disabled:cursor-not-allowed disabled:opacity-50"
          @click="descargarExcel"
        >
          <FileSpreadsheet class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
          <span>{{ exportandoExcel ? 'Generando Excel...' : 'Exportar Excel' }}</span>
        </button>
      </div>
    </section>

    <div v-if="errorGeneral" role="alert" class="alerta-error">
      <AlertCircle class="h-4 w-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
      <span>{{ errorGeneral }}</span>
    </div>

    <div v-if="cargando" class="py-10 text-center text-sm text-secundario">Generando reporte...</div>

    <!-- REPORTE VENTAS -->
    <template v-else-if="tabActiva === 'ventas' && reporteVentas">
      <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="card-editorial p-4">
          <p class="text-xs font-semibold uppercase tracking-wider text-secundario">Total de ventas</p>
          <p class="mt-1 font-serif text-2xl font-semibold text-tinta tabular-nums">{{ reporteVentas.resumen.total_ventas }}</p>
        </div>
        <div class="rounded-lg border border-exito-borde bg-exito-fondo p-4">
          <p class="text-xs font-semibold uppercase tracking-wider text-exito">Monto total vendido</p>
          <p class="mt-1 font-serif text-2xl font-semibold text-exito tabular-nums">{{ formatearBs(reporteVentas.resumen.monto_total) }}</p>
        </div>
        <div class="card-editorial p-4">
          <p class="text-xs font-semibold uppercase tracking-wider text-secundario">Unidades vendidas</p>
          <p class="mt-1 font-serif text-2xl font-semibold text-biblioteca tabular-nums">{{ reporteVentas.resumen.unidades_vendidas }}</p>
        </div>
        <div class="card-editorial p-4">
          <p class="text-xs font-semibold uppercase tracking-wider text-secundario">Ticket promedio</p>
          <p class="mt-1 font-serif text-2xl font-semibold text-tinta tabular-nums">{{ formatearBs(reporteVentas.resumen.ticket_promedio) }}</p>
        </div>
      </div>

      <div class="grid gap-6 lg:grid-cols-2">
        <section class="card-editorial p-5">
          <h2 class="font-serif text-lg font-semibold text-tinta">Por método de pago</h2>
          <div class="mt-3 space-y-2">
            <div
              v-for="item in reporteVentas.por_metodo_pago"
              :key="item.metodo_pago"
              class="flex items-center justify-between rounded-md border border-borde bg-papel px-3.5 py-2.5 text-sm"
            >
              <div>
                <span class="font-semibold text-tinta">{{ etiquetaMetodoPago(item.metodo_pago) }}</span>
                <span class="ml-2 text-xs text-secundario tabular-nums">({{ item.cantidad_ventas }} ventas)</span>
              </div>
              <span class="font-bold text-tinta tabular-nums">{{ formatearBs(item.monto_total) }}</span>
            </div>
            <p v-if="reporteVentas.por_metodo_pago.length === 0" class="text-xs text-secundario">Sin datos en el periodo.</p>
          </div>
        </section>

        <section class="card-editorial p-5">
          <h2 class="font-serif text-lg font-semibold text-tinta">Por categoría</h2>
          <div class="mt-3 space-y-2">
            <div
              v-for="cat in reporteVentas.por_categoria"
              :key="cat.categoria"
              class="flex items-center justify-between rounded-md border border-borde bg-papel px-3.5 py-2.5 text-sm"
            >
              <div>
                <span class="font-semibold text-tinta">{{ cat.categoria }}</span>
                <span class="ml-2 text-xs text-secundario tabular-nums">({{ cat.unidades_vendidas }} unid.)</span>
              </div>
              <span class="font-bold text-tinta tabular-nums">{{ formatearBs(cat.monto_total) }}</span>
            </div>
            <p v-if="reporteVentas.por_categoria.length === 0" class="text-xs text-secundario">Sin datos en el periodo.</p>
          </div>
        </section>
      </div>

      <section class="card-editorial overflow-hidden">
        <div class="border-b border-borde px-5 py-3.5">
          <h2 id="tabla-top-libros-titulo" class="font-serif text-lg font-semibold text-tinta">Top 10 libros más vendidos</h2>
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
                <td colspan="4" class="py-6 text-center text-secundario">
                  No hay libros vendidos en el período seleccionado.
                </td>
              </tr>
              <tr v-for="l in reporteVentas.top_libros" :key="l.libro_id">
                <td>
                  <p class="font-semibold text-tinta">{{ l.titulo }}</p>
                  <p class="text-xs text-secundario">{{ l.autor }}</p>
                </td>
                <td class="text-xs text-secundario">{{ l.categoria }}</td>
                <td class="text-center font-bold text-biblioteca tabular-nums">{{ l.unidades_vendidas }}</td>
                <td class="text-right font-bold text-tinta tabular-nums">{{ formatearBs(l.monto_total) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </template>

    <!-- REPORTE INVENTARIO -->
    <template v-else-if="tabActiva === 'inventario' && reporteInventario">
      <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="card-editorial p-4">
          <p class="text-xs font-semibold uppercase tracking-wider text-secundario">Total de títulos</p>
          <p class="mt-1 font-serif text-2xl font-semibold text-tinta tabular-nums">{{ reporteInventario.resumen.total_titulos }}</p>
        </div>
        <div class="rounded-lg border border-exito-borde bg-exito-fondo p-4">
          <p class="text-xs font-semibold uppercase tracking-wider text-exito">Valor inventario venta</p>
          <p class="mt-1 font-serif text-2xl font-semibold text-exito tabular-nums">
            {{ formatearBs(reporteInventario.resumen.valor_inventario_venta) }}
          </p>
        </div>
        <div class="card-editorial p-4">
          <p class="text-xs font-semibold uppercase tracking-wider text-secundario">Unidades Venta / Sala</p>
          <p class="mt-1 font-serif text-2xl font-semibold text-biblioteca tabular-nums">
            {{ reporteInventario.resumen.total_unidades_venta }} / {{ reporteInventario.resumen.total_unidades_sala }}
          </p>
        </div>
        <div class="rounded-lg border border-lectura-borde bg-lectura-fondo p-4">
          <p class="text-xs font-semibold uppercase tracking-wider text-lectura tabular-nums">
            Alertas bajo stock (&le; {{ reporteInventario.umbral_bajo_stock }})
          </p>
          <p class="mt-1 font-serif text-2xl font-semibold text-tinta tabular-nums">
            {{ reporteInventario.resumen.libros_bajo_stock_count }}
          </p>
          <p class="text-xs text-lectura tabular-nums">
            Sin stock venta: {{ reporteInventario.resumen.libros_sin_stock_venta_count }}
          </p>
        </div>
      </div>

      <section class="card-editorial overflow-hidden">
        <div class="border-b border-borde px-5 py-3.5">
          <h2 id="tabla-inv-cat-titulo" class="font-serif text-lg font-semibold text-tinta">Inventario por categoría</h2>
        </div>
        <div tabindex="0" role="region" aria-labelledby="tabla-inv-cat-titulo" class="tabla-wrapper">
          <table class="tabla-operativa">
            <thead>
              <tr>
                <th scope="col">Categoría</th>
                <th scope="col" class="text-center">Títulos</th>
                <th scope="col" class="text-center">Stock Venta</th>
                <th scope="col" class="text-center">Stock Sala</th>
                <th scope="col" class="text-right">Valorizado</th>
              </tr>
            </thead>
            <tbody class="bg-superficie">
              <tr v-for="c in reporteInventario.por_categoria" :key="c.categoria">
                <td class="font-semibold text-tinta">{{ c.categoria }}</td>
                <td class="text-center text-secundario tabular-nums">{{ c.titulos }}</td>
                <td class="text-center font-semibold text-exito tabular-nums">{{ c.unidades_venta }}</td>
                <td class="text-center font-semibold text-lectura tabular-nums">{{ c.unidades_sala }}</td>
                <td class="text-right font-bold text-tinta tabular-nums">
                  {{ formatearBs(c.valor_inventario_venta) }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <section class="overflow-hidden rounded-lg border border-lectura-borde bg-superficie">
        <div class="flex items-center gap-2 border-b border-lectura-borde bg-lectura-fondo px-5 py-3.5">
          <AlertTriangle class="h-4 w-4 text-lectura" :stroke-width="1.75" aria-hidden="true" />
          <h2 id="tabla-bajo-stock-titulo" class="font-serif text-lg font-semibold text-tinta">Alertas de bajo stock para venta</h2>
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
                <td colspan="5" class="py-6 text-center text-secundario">
                  Todos los libros superan el umbral configurado.
                </td>
              </tr>
              <tr v-for="a in reporteInventario.alertas_bajo_stock" :key="a.id">
                <td>
                  <p class="font-semibold text-tinta">{{ a.titulo }}</p>
                  <p class="text-xs text-secundario">{{ a.autor }}</p>
                </td>
                <td class="text-xs text-secundario">{{ a.categoria }}</td>
                <td class="text-center">
                  <span class="rounded-md border border-alerta-borde bg-alerta-fondo px-2 py-0.5 text-xs font-bold text-alerta tabular-nums">
                    {{ a.stock_venta }}
                  </span>
                </td>
                <td class="text-center text-xs text-tinta tabular-nums">{{ a.stock_sala }}</td>
                <td class="text-right font-semibold text-tinta tabular-nums">{{ formatearBs(a.precio_venta) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </template>

    <!-- REPORTE CAJA -->
    <template v-else-if="tabActiva === 'caja' && reporteCaja">
      <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="card-editorial p-4">
          <p class="text-xs font-semibold uppercase tracking-wider text-secundario">Cajas (Abiertas / Cerradas)</p>
          <p class="mt-1 font-serif text-2xl font-semibold text-tinta tabular-nums">
            {{ reporteCaja.resumen.total_cajas }}
            <span class="font-sans text-sm font-normal text-secundario">
              ({{ reporteCaja.resumen.cajas_abiertas }} / {{ reporteCaja.resumen.cajas_cerradas }})
            </span>
          </p>
        </div>
        <div class="card-editorial p-4">
          <p class="text-xs font-semibold uppercase tracking-wider text-secundario">Esperado acumulado (efectivo)</p>
          <p class="mt-1 font-serif text-2xl font-semibold text-biblioteca tabular-nums">
            {{ formatearBs(reporteCaja.resumen.total_monto_esperado) }}
          </p>
        </div>
        <div class="card-editorial p-4">
          <p class="text-xs font-semibold uppercase tracking-wider text-secundario">Declarado acumulado</p>
          <p class="mt-1 font-serif text-2xl font-semibold text-tinta tabular-nums">
            {{ formatearBs(reporteCaja.resumen.total_monto_final_declarado) }}
          </p>
        </div>
        <div class="card-editorial p-4">
          <p class="text-xs font-semibold uppercase tracking-wider text-secundario">Diferencia acumulada</p>
          <p
            class="mt-1 font-serif text-2xl font-semibold tabular-nums"
            :class="
              Number(reporteCaja.resumen.diferencia_acumulada) === 0
                ? 'text-exito'
                : 'text-alerta'
            "
          >
            {{ formatearBs(reporteCaja.resumen.diferencia_acumulada) }}
          </p>
        </div>
      </div>

      <div class="grid gap-6 lg:grid-cols-2">
        <section class="card-editorial p-5">
          <h2 class="font-serif text-lg font-semibold text-tinta">Movimientos por método de pago</h2>
          <div class="mt-3 space-y-2">
            <div
              v-for="m in reporteCaja.por_metodo_pago"
              :key="m.metodo_pago"
              class="flex items-center justify-between rounded-md border border-borde bg-papel px-3.5 py-2.5 text-sm"
            >
              <span class="font-semibold text-tinta">{{ etiquetaMetodoPago(m.metodo_pago) }}</span>
              <div class="text-right text-xs tabular-nums">
                <span class="text-exito">+{{ formatearBs(m.ingresos) }}</span>
                <span class="mx-1 text-borde">|</span>
                <span class="text-alerta">-{{ formatearBs(m.egresos) }}</span>
                <span class="ml-2 font-bold text-tinta">Neto: {{ formatearBs(m.neto) }}</span>
              </div>
            </div>
            <p v-if="reporteCaja.por_metodo_pago.length === 0" class="text-xs text-secundario">
              Sin movimientos registrados en el período.
            </p>
          </div>
        </section>

        <section class="card-editorial p-5">
          <h2 class="font-serif text-lg font-semibold text-tinta">Movimientos por origen</h2>
          <div class="mt-3 space-y-2">
            <div
              v-for="o in reporteCaja.por_origen"
              :key="o.origen_tipo"
              class="flex items-center justify-between rounded-md border border-borde bg-papel px-3.5 py-2.5 text-sm"
            >
              <div>
                <span class="font-semibold text-tinta">{{ etiquetaOrigenMovimiento(o.origen_tipo) }}</span>
                <span class="ml-2 text-xs text-secundario tabular-nums">({{ o.cantidad_movimientos }} mov.)</span>
              </div>
              <div class="text-right text-xs tabular-nums">
                <span class="font-semibold text-exito">+{{ formatearBs(o.ingresos) }}</span>
                <span class="ml-2 font-semibold text-alerta">-{{ formatearBs(o.egresos) }}</span>
              </div>
            </div>
            <p v-if="reporteCaja.por_origen.length === 0" class="text-xs text-secundario">
              Sin movimientos registrados en el período.
            </p>
          </div>
        </section>
      </div>

      <section class="card-editorial overflow-hidden">
        <div class="border-b border-borde px-5 py-3.5">
          <h2 id="tabla-hist-cajas-titulo" class="font-serif text-lg font-semibold text-tinta">Historial de cajas</h2>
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
                <td colspan="8" class="py-6 text-center text-secundario">
                  No hay cajas registradas en el período seleccionado.
                </td>
              </tr>
              <tr v-for="c in reporteCaja.cajas" :key="c.id">
                <td class="whitespace-nowrap font-mono text-xs font-semibold text-tinta tabular-nums">#{{ c.id }}</td>
                <td class="text-xs text-tinta">{{ c.empleado?.nombre || `#${c.empleado_id}` }}</td>
                <td class="text-xs text-secundario tabular-nums">
                  <div>{{ formatearFechaHora(c.fecha_apertura) }}</div>
                  <div v-if="c.fecha_cierre" class="text-secundario/75">{{ formatearFechaHora(c.fecha_cierre) }}</div>
                </td>
                <td class="whitespace-nowrap text-right text-xs text-tinta tabular-nums">{{ formatearBs(c.monto_inicial) }}</td>
                <td class="whitespace-nowrap text-right text-xs text-tinta tabular-nums">
                  {{ c.monto_esperado !== null ? formatearBs(c.monto_esperado) : '—' }}
                </td>
                <td class="whitespace-nowrap text-right text-xs text-tinta tabular-nums">
                  {{ c.monto_final_declarado !== null ? formatearBs(c.monto_final_declarado) : '—' }}
                </td>
                <td
                  class="whitespace-nowrap text-right text-xs font-bold tabular-nums"
                  :class="
                    c.diferencia === null
                      ? 'text-secundario'
                      : Number(c.diferencia) === 0
                        ? 'text-exito'
                        : 'text-alerta'
                  "
                >
                  {{ c.diferencia !== null ? formatearBs(c.diferencia) : '—' }}
                </td>
                <td class="whitespace-nowrap">
                  <span
                    class="rounded-md border px-2 py-0.5 text-xs font-semibold"
                    :class="
                      c.abierta
                        ? 'border-exito-borde bg-exito-fondo text-exito'
                        : 'border-borde bg-papel text-secundario'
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
