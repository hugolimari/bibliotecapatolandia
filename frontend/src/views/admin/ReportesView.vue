<script setup>
import { onMounted, reactive, ref } from 'vue'
import api, { extraerMensajeError } from '../../services/api'
import { etiquetaMetodoPago, formatearBs, formatearFechaHora } from '../../utils/format'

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

async function cargarReporteActual() {
  cargando.value = true
  errorGeneral.value = ''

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
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Reportes Gerenciales</h1>
        <p class="text-sm text-slate-600">
          Consolidado de ventas por rango de fechas, valorización de inventario y arqueo histórico de cajas.
        </p>
      </div>

      <div class="inline-flex rounded-xl border border-slate-200 bg-white p-1 shadow-sm">
        <button
          type="button"
          class="rounded-lg px-3.5 py-1.5 text-sm font-semibold transition"
          :class="tabActiva === 'ventas' ? 'bg-indigo-600 text-white' : 'text-slate-600 hover:bg-slate-100'"
          @click="seleccionarTab('ventas')"
        >
          Ventas
        </button>
        <button
          type="button"
          class="rounded-lg px-3.5 py-1.5 text-sm font-semibold transition"
          :class="tabActiva === 'inventario' ? 'bg-indigo-600 text-white' : 'text-slate-600 hover:bg-slate-100'"
          @click="seleccionarTab('inventario')"
        >
          Inventario
        </button>
        <button
          type="button"
          class="rounded-lg px-3.5 py-1.5 text-sm font-semibold transition"
          :class="tabActiva === 'caja' ? 'bg-indigo-600 text-white' : 'text-slate-600 hover:bg-slate-100'"
          @click="seleccionarTab('caja')"
        >
          Caja
        </button>
      </div>
    </div>

    <!-- Barra de filtros -->
    <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
      <form
        v-if="tabActiva !== 'inventario'"
        class="flex flex-wrap items-end gap-3"
        @submit.prevent="cargarReporteActual"
      >
        <div>
          <label for="rep-desde" class="mb-1 block text-xs font-semibold uppercase tracking-wide text-slate-500">
            Desde
          </label>
          <input
            id="rep-desde"
            v-model="filtrosFechas.desde"
            type="date"
            class="rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-900"
          />
        </div>
        <div>
          <label for="rep-hasta" class="mb-1 block text-xs font-semibold uppercase tracking-wide text-slate-500">
            Hasta
          </label>
          <input
            id="rep-hasta"
            v-model="filtrosFechas.hasta"
            type="date"
            class="rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-900"
          />
        </div>
        <button
          type="submit"
          :disabled="cargando"
          class="rounded-xl bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700"
        >
          Aplicar filtro
        </button>
        <button
          type="button"
          class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
          @click="limpiarFechas"
        >
          Todo el historial
        </button>
      </form>

      <form v-else class="flex flex-wrap items-end gap-3" @submit.prevent="cargarReporteActual">
        <div>
          <label for="rep-umbral" class="mb-1 block text-xs font-semibold uppercase tracking-wide text-slate-500">
            Umbral de alerta bajo stock (unidades)
          </label>
          <input
            id="rep-umbral"
            v-model="umbralBajoStock"
            type="number"
            min="0"
            max="1000"
            class="w-44 rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-900"
          />
        </div>
        <button
          type="submit"
          :disabled="cargando"
          class="rounded-xl bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700"
        >
          Actualizar inventario
        </button>
      </form>
    </section>

    <div v-if="errorGeneral" role="alert" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
      {{ errorGeneral }}
    </div>

    <div v-if="cargando" class="py-10 text-center text-sm text-slate-500">Generando reporte...</div>

    <!-- REPORTE VENTAS -->
    <template v-else-if="tabActiva === 'ventas' && reporteVentas">
      <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
          <p class="text-xs font-medium text-slate-500">Total de ventas</p>
          <p class="mt-1 text-2xl font-bold text-slate-900">{{ reporteVentas.resumen.total_ventas }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
          <p class="text-xs font-medium text-slate-500">Monto total vendido</p>
          <p class="mt-1 text-2xl font-bold text-emerald-700">{{ formatearBs(reporteVentas.resumen.monto_total) }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
          <p class="text-xs font-medium text-slate-500">Unidades vendidas</p>
          <p class="mt-1 text-2xl font-bold text-indigo-700">{{ reporteVentas.resumen.unidades_vendidas }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
          <p class="text-xs font-medium text-slate-500">Ticket promedio</p>
          <p class="mt-1 text-2xl font-bold text-slate-900">{{ formatearBs(reporteVentas.resumen.ticket_promedio) }}</p>
        </div>
      </div>

      <div class="grid gap-6 lg:grid-cols-2">
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
          <h2 class="text-base font-bold text-slate-900">Por método de pago</h2>
          <div class="mt-3 space-y-2">
            <div
              v-for="item in reporteVentas.por_metodo_pago"
              :key="item.metodo_pago"
              class="flex items-center justify-between rounded-xl bg-slate-50 px-3.5 py-2.5 text-sm"
            >
              <div>
                <span class="font-semibold text-slate-900">{{ etiquetaMetodoPago(item.metodo_pago) }}</span>
                <span class="ml-2 text-xs text-slate-500">({{ item.cantidad_ventas }} ventas)</span>
              </div>
              <span class="font-bold text-slate-900">{{ formatearBs(item.monto_total) }}</span>
            </div>
            <p v-if="reporteVentas.por_metodo_pago.length === 0" class="text-xs text-slate-500">Sin datos en el periodo.</p>
          </div>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
          <h2 class="text-base font-bold text-slate-900">Por categoría</h2>
          <div class="mt-3 space-y-2">
            <div
              v-for="cat in reporteVentas.por_categoria"
              :key="cat.categoria"
              class="flex items-center justify-between rounded-xl bg-slate-50 px-3.5 py-2.5 text-sm"
            >
              <div>
                <span class="font-semibold text-slate-900">{{ cat.categoria }}</span>
                <span class="ml-2 text-xs text-slate-500">({{ cat.unidades_vendidas }} unid.)</span>
              </div>
              <span class="font-bold text-slate-900">{{ formatearBs(cat.monto_total) }}</span>
            </div>
            <p v-if="reporteVentas.por_categoria.length === 0" class="text-xs text-slate-500">Sin datos en el periodo.</p>
          </div>
        </section>
      </div>

      <section class="rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-100 px-5 py-4">
          <h2 class="text-base font-bold text-slate-900">Top 10 libros más vendidos</h2>
        </div>
        <div class="overflow-x-auto">
          <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500">
              <tr>
                <th class="px-4 py-3">Libro</th>
                <th class="px-4 py-3">Categoría</th>
                <th class="px-4 py-3 text-center">Unidades</th>
                <th class="px-4 py-3 text-right">Ingresos</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-for="l in reporteVentas.top_libros" :key="l.libro_id">
                <td class="px-4 py-3">
                  <p class="font-semibold text-slate-900">{{ l.titulo }}</p>
                  <p class="text-xs text-slate-500">{{ l.autor }}</p>
                </td>
                <td class="px-4 py-3 text-xs text-slate-600">{{ l.categoria }}</td>
                <td class="px-4 py-3 text-center font-bold text-indigo-700">{{ l.unidades_vendidas }}</td>
                <td class="px-4 py-3 text-right font-bold text-slate-900">{{ formatearBs(l.monto_total) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </template>

    <!-- REPORTE INVENTARIO -->
    <template v-else-if="tabActiva === 'inventario' && reporteInventario">
      <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
          <p class="text-xs font-medium text-slate-500">Total de títulos</p>
          <p class="mt-1 text-2xl font-bold text-slate-900">{{ reporteInventario.resumen.total_titulos }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
          <p class="text-xs font-medium text-slate-500">Valor inventario venta</p>
          <p class="mt-1 text-2xl font-bold text-emerald-700">
            {{ formatearBs(reporteInventario.resumen.valor_inventario_venta) }}
          </p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
          <p class="text-xs font-medium text-slate-500">Unidades Venta / Sala</p>
          <p class="mt-1 text-2xl font-bold text-indigo-700">
            {{ reporteInventario.resumen.total_unidades_venta }} / {{ reporteInventario.resumen.total_unidades_sala }}
          </p>
        </div>
        <div class="rounded-2xl border border-amber-200 bg-amber-50 p-4 shadow-sm">
          <p class="text-xs font-semibold text-amber-800">
            Alertas bajo stock (&le; {{ reporteInventario.umbral_bajo_stock }})
          </p>
          <p class="mt-1 text-2xl font-bold text-amber-950">
            {{ reporteInventario.resumen.libros_bajo_stock_count }}
          </p>
          <p class="text-xs text-amber-800">
            Sin stock venta: {{ reporteInventario.resumen.libros_sin_stock_venta_count }}
          </p>
        </div>
      </div>

      <section class="rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-100 px-5 py-4">
          <h2 class="text-base font-bold text-slate-900">Inventario por categoría</h2>
        </div>
        <div class="overflow-x-auto">
          <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500">
              <tr>
                <th class="px-4 py-3">Categoría</th>
                <th class="px-4 py-3 text-center">Títulos</th>
                <th class="px-4 py-3 text-center">Stock Venta</th>
                <th class="px-4 py-3 text-center">Stock Sala</th>
                <th class="px-4 py-3 text-right">Valorizado</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-for="c in reporteInventario.por_categoria" :key="c.categoria">
                <td class="px-4 py-3 font-semibold text-slate-900">{{ c.categoria }}</td>
                <td class="px-4 py-3 text-center text-slate-700">{{ c.titulos }}</td>
                <td class="px-4 py-3 text-center font-semibold text-emerald-700">{{ c.unidades_venta }}</td>
                <td class="px-4 py-3 text-center font-semibold text-sky-700">{{ c.unidades_sala }}</td>
                <td class="px-4 py-3 text-right font-bold text-slate-900">
                  {{ formatearBs(c.valor_inventario_venta) }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <section class="rounded-2xl border border-amber-200 bg-white shadow-sm">
        <div class="border-b border-amber-100 bg-amber-50/70 px-5 py-4">
          <h2 class="text-base font-bold text-amber-950">Alertas de bajo stock para venta</h2>
        </div>
        <div class="overflow-x-auto">
          <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500">
              <tr>
                <th class="px-4 py-3">Libro</th>
                <th class="px-4 py-3">Categoría</th>
                <th class="px-4 py-3 text-center">Stock Venta</th>
                <th class="px-4 py-3 text-center">Stock Sala</th>
                <th class="px-4 py-3 text-right">Precio</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-if="reporteInventario.alertas_bajo_stock.length === 0">
                <td colspan="5" class="px-4 py-6 text-center text-slate-500">
                  Todos los libros superan el umbral configurado.
                </td>
              </tr>
              <tr v-for="a in reporteInventario.alertas_bajo_stock" :key="a.id">
                <td class="px-4 py-3">
                  <p class="font-semibold text-slate-900">{{ a.titulo }}</p>
                  <p class="text-xs text-slate-500">{{ a.autor }}</p>
                </td>
                <td class="px-4 py-3 text-xs text-slate-600">{{ a.categoria }}</td>
                <td class="px-4 py-3 text-center">
                  <span class="rounded-full bg-rose-100 px-2.5 py-0.5 text-xs font-bold text-rose-800">
                    {{ a.stock_venta }}
                  </span>
                </td>
                <td class="px-4 py-3 text-center text-xs text-slate-700">{{ a.stock_sala }}</td>
                <td class="px-4 py-3 text-right font-semibold text-slate-900">{{ formatearBs(a.precio_venta) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </template>

    <!-- REPORTE CAJA -->
    <template v-else-if="tabActiva === 'caja' && reporteCaja">
      <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
          <p class="text-xs font-medium text-slate-500">Cajas (Abiertas / Cerradas)</p>
          <p class="mt-1 text-2xl font-bold text-slate-900">
            {{ reporteCaja.resumen.total_cajas }}
            <span class="text-sm font-normal text-slate-500">
              ({{ reporteCaja.resumen.cajas_abiertas }} / {{ reporteCaja.resumen.cajas_cerradas }})
            </span>
          </p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
          <p class="text-xs font-medium text-slate-500">Esperado acumulado (efectivo)</p>
          <p class="mt-1 text-2xl font-bold text-indigo-700">
            {{ formatearBs(reporteCaja.resumen.total_monto_esperado) }}
          </p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
          <p class="text-xs font-medium text-slate-500">Declarado acumulado</p>
          <p class="mt-1 text-2xl font-bold text-slate-900">
            {{ formatearBs(reporteCaja.resumen.total_monto_final_declarado) }}
          </p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
          <p class="text-xs font-medium text-slate-500">Diferencia acumulada</p>
          <p
            class="mt-1 text-2xl font-bold"
            :class="
              Number(reporteCaja.resumen.diferencia_acumulada) === 0
                ? 'text-emerald-700'
                : 'text-rose-700'
            "
          >
            {{ formatearBs(reporteCaja.resumen.diferencia_acumulada) }}
          </p>
        </div>
      </div>

      <div class="grid gap-6 lg:grid-cols-2">
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
          <h2 class="text-base font-bold text-slate-900">Movimientos por método de pago</h2>
          <div class="mt-3 space-y-2">
            <div
              v-for="m in reporteCaja.por_metodo_pago"
              :key="m.metodo_pago"
              class="flex items-center justify-between rounded-xl bg-slate-50 px-3.5 py-2.5 text-sm"
            >
              <span class="font-semibold text-slate-900">{{ etiquetaMetodoPago(m.metodo_pago) }}</span>
              <div class="text-right text-xs">
                <span class="text-emerald-700">+{{ formatearBs(m.ingresos) }}</span>
                <span class="mx-1 text-slate-400">|</span>
                <span class="text-rose-700">-{{ formatearBs(m.egresos) }}</span>
                <span class="ml-2 font-bold text-slate-900">Neto: {{ formatearBs(m.neto) }}</span>
              </div>
            </div>
          </div>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
          <h2 class="text-base font-bold text-slate-900">Movimientos por origen</h2>
          <div class="mt-3 space-y-2">
            <div
              v-for="o in reporteCaja.por_origen"
              :key="o.origen_tipo"
              class="flex items-center justify-between rounded-xl bg-slate-50 px-3.5 py-2.5 text-sm"
            >
              <div>
                <span class="font-semibold text-slate-900">{{ o.origen_tipo }}</span>
                <span class="ml-2 text-xs text-slate-500">({{ o.cantidad_movimientos }} mov.)</span>
              </div>
              <div class="text-right text-xs">
                <span class="font-semibold text-emerald-700">+{{ formatearBs(o.ingresos) }}</span>
                <span class="ml-2 font-semibold text-rose-700">-{{ formatearBs(o.egresos) }}</span>
              </div>
            </div>
          </div>
        </section>
      </div>

      <section class="rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-100 px-5 py-4">
          <h2 class="text-base font-bold text-slate-900">Historial de cajas</h2>
        </div>
        <div class="overflow-x-auto">
          <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500">
              <tr>
                <th class="px-4 py-3">Caja</th>
                <th class="px-4 py-3">Empleado</th>
                <th class="px-4 py-3">Apertura / Cierre</th>
                <th class="px-4 py-3 text-right">Inicial</th>
                <th class="px-4 py-3 text-right">Esperado</th>
                <th class="px-4 py-3 text-right">Declarado</th>
                <th class="px-4 py-3 text-right">Diferencia</th>
                <th class="px-4 py-3">Estado</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-for="c in reporteCaja.cajas" :key="c.id">
                <td class="whitespace-nowrap px-4 py-3 font-semibold text-slate-900">#{{ c.id }}</td>
                <td class="px-4 py-3 text-xs text-slate-700">{{ c.empleado?.nombre || `#${c.empleado_id}` }}</td>
                <td class="px-4 py-3 text-xs text-slate-600">
                  <div>{{ formatearFechaHora(c.fecha_apertura) }}</div>
                  <div v-if="c.fecha_cierre" class="text-slate-400">{{ formatearFechaHora(c.fecha_cierre) }}</div>
                </td>
                <td class="whitespace-nowrap px-4 py-3 text-right text-xs">{{ formatearBs(c.monto_inicial) }}</td>
                <td class="whitespace-nowrap px-4 py-3 text-right text-xs">
                  {{ c.monto_esperado !== null ? formatearBs(c.monto_esperado) : '—' }}
                </td>
                <td class="whitespace-nowrap px-4 py-3 text-right text-xs">
                  {{ c.monto_final_declarado !== null ? formatearBs(c.monto_final_declarado) : '—' }}
                </td>
                <td
                  class="whitespace-nowrap px-4 py-3 text-right text-xs font-bold"
                  :class="
                    c.diferencia === null
                      ? 'text-slate-400'
                      : Number(c.diferencia) === 0
                        ? 'text-emerald-700'
                        : 'text-rose-700'
                  "
                >
                  {{ c.diferencia !== null ? formatearBs(c.diferencia) : '—' }}
                </td>
                <td class="whitespace-nowrap px-4 py-3">
                  <span
                    class="rounded-full px-2.5 py-0.5 text-xs font-semibold"
                    :class="c.abierta ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-700'"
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
