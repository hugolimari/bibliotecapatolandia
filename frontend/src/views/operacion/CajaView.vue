<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { useCajaStore } from '../../stores/cajaStore'
import api, { extraerMensajeError } from '../../services/api'
import {
  METODOS_PAGO,
  etiquetaMetodoPago,
  formatearBs,
  formatearFechaHora,
} from '../../utils/format'

const cajaStore = useCajaStore()

const movimientos = ref([])
const cargandoMovimientos = ref(false)
const errorGeneral = ref('')
const mensajeExito = ref('')
const resumenCierre = ref(null)

const montoInicialInput = ref('0.00')
const montoFinalDeclaradoInput = ref('0.00')
const dialogCerrarRef = ref(null)

const formMovimiento = reactive({
  tipo_movimiento: 'egreso',
  monto: '',
  metodo_pago: 'efectivo',
  descripcion: '',
})
const enviandoMovimiento = ref(false)

const resumenVivo = computed(() => {
  let ingresosEfectivo = 0
  let egresosEfectivo = 0
  let ingresosTotales = 0
  let egresosTotales = 0

  for (const m of movimientos.value) {
    const monto = Number(m.monto || 0)
    const esEfectivo = (m.metodo_pago || 'efectivo') === 'efectivo'
    if (m.tipo_movimiento === 'ingreso') {
      ingresosTotales += monto
      if (esEfectivo) ingresosEfectivo += monto
    } else {
      egresosTotales += monto
      if (esEfectivo) egresosEfectivo += monto
    }
  }

  const inicial = Number(cajaStore.cajaActual?.monto_inicial || 0)
  return {
    ingresosEfectivo,
    egresosEfectivo,
    efectivoEsperadoEstimado: inicial + ingresosEfectivo - egresosEfectivo,
    ingresosTotales,
    egresosTotales,
  }
})

async function cargarEstadoYMovimientos() {
  errorGeneral.value = ''
  const caja = await cajaStore.cargarCajaActual()
  if (caja?.id) {
    await cargarMovimientos(caja.id)
  } else {
    movimientos.value = []
  }
}

async function cargarMovimientos(cajaId) {
  cargandoMovimientos.value = true
  try {
    const { data } = await api.get(`/cajas/${cajaId}/movimientos`)
    movimientos.value = Array.isArray(data) ? data : []
  } catch (err) {
    errorGeneral.value = extraerMensajeError(err, 'No se pudieron cargar los movimientos de caja.')
  } finally {
    cargandoMovimientos.value = false
  }
}

async function abrirCaja() {
  errorGeneral.value = ''
  mensajeExito.value = ''
  resumenCierre.value = null
  try {
    const caja = await cajaStore.abrirCaja(montoInicialInput.value)
    mensajeExito.value = `Caja #${caja.id} abierta correctamente con ${formatearBs(caja.monto_inicial)}.`
    await cargarMovimientos(caja.id)
  } catch (err) {
    errorGeneral.value = extraerMensajeError(err, 'No se pudo abrir la caja.')
  }
}

async function registrarMovimiento() {
  if (!cajaStore.cajaActual?.id) return
  errorGeneral.value = ''
  mensajeExito.value = ''
  enviandoMovimiento.value = true

  try {
    await api.post(`/cajas/${cajaStore.cajaActual.id}/movimientos`, {
      tipo_movimiento: formMovimiento.tipo_movimiento,
      monto: Number(formMovimiento.monto),
      metodo_pago: formMovimiento.metodo_pago,
      descripcion: formMovimiento.descripcion.trim() || null,
    })

    mensajeExito.value = 'Movimiento registrado correctamente.'
    formMovimiento.monto = ''
    formMovimiento.descripcion = ''
    await cargarMovimientos(cajaStore.cajaActual.id)
  } catch (err) {
    errorGeneral.value = extraerMensajeError(err, 'No se pudo registrar el movimiento.')
  } finally {
    enviandoMovimiento.value = false
  }
}

function abrirConfirmacionCierre() {
  errorGeneral.value = ''
  if (montoFinalDeclaradoInput.value === '' || Number(montoFinalDeclaradoInput.value) < 0) {
    errorGeneral.value = 'Ingresa un monto final declarado válido (mayor o igual a 0).'
    return
  }
  dialogCerrarRef.value?.showModal()
}

function cancelarCierre() {
  dialogCerrarRef.value?.close()
}

async function confirmarCerrarCaja() {
  if (!cajaStore.cajaActual?.id) return
  const cajaId = cajaStore.cajaActual.id
  dialogCerrarRef.value?.close()
  errorGeneral.value = ''
  mensajeExito.value = ''

  try {
    const resultado = await cajaStore.cerrarCaja(cajaId, montoFinalDeclaradoInput.value)
    resumenCierre.value = resultado
    movimientos.value = []
    mensajeExito.value = `Caja #${cajaId} cerrada y arqueada correctamente.`
  } catch (err) {
    errorGeneral.value = extraerMensajeError(err, 'No se pudo cerrar la caja.')
  }
}

onMounted(() => {
  cargarEstadoYMovimientos()
})
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Control y Arqueo de Caja</h1>
        <p class="text-sm text-slate-600">
          Apertura de turno, registro de egresos/ajustes manuales y cierre con desglose por método de pago.
        </p>
      </div>
      <button
        type="button"
        class="rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50"
        @click="cargarEstadoYMovimientos"
      >
        Actualizar estado
      </button>
    </div>

    <div v-if="errorGeneral" role="alert" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
      {{ errorGeneral }}
    </div>

    <div v-if="mensajeExito" role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
      {{ mensajeExito }}
    </div>

    <!-- Resumen de arqueo tras cierre -->
    <section
      v-if="resumenCierre"
      class="rounded-2xl border border-indigo-200 bg-white p-6 shadow-sm"
    >
      <div class="flex flex-wrap items-start justify-between gap-4 border-b border-slate-100 pb-4">
        <div>
          <span class="inline-flex rounded-full bg-indigo-100 px-2.5 py-0.5 text-xs font-semibold text-indigo-800">
            Arqueo finalizado · Caja #{{ resumenCierre.caja?.id }}
          </span>
          <h2 class="mt-2 text-lg font-bold text-slate-900">Resumen de cierre de caja</h2>
          <p class="text-xs text-slate-500">
            Apertura: {{ formatearFechaHora(resumenCierre.caja?.fecha_apertura) }} ·
            Cierre: {{ formatearFechaHora(resumenCierre.caja?.fecha_cierre) }}
          </p>
        </div>

        <button
          type="button"
          class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-medium text-slate-600 hover:bg-slate-50"
          @click="resumenCierre = null"
        >
          Ocultar resumen
        </button>
      </div>

      <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
        <div class="rounded-xl bg-slate-50 p-3.5">
          <p class="text-xs text-slate-500">Monto inicial</p>
          <p class="mt-1 text-base font-bold text-slate-900">{{ formatearBs(resumenCierre.monto_inicial) }}</p>
        </div>
        <div class="rounded-xl bg-emerald-50/70 p-3.5">
          <p class="text-xs text-emerald-700">Ingresos efectivo</p>
          <p class="mt-1 text-base font-bold text-emerald-900">{{ formatearBs(resumenCierre.ingresos_efectivo) }}</p>
        </div>
        <div class="rounded-xl bg-rose-50/70 p-3.5">
          <p class="text-xs text-rose-700">Egresos efectivo</p>
          <p class="mt-1 text-base font-bold text-rose-900">{{ formatearBs(resumenCierre.egresos_efectivo) }}</p>
        </div>
        <div class="rounded-xl bg-indigo-50 p-3.5">
          <p class="text-xs font-semibold text-indigo-700">Esperado (efectivo)</p>
          <p class="mt-1 text-base font-bold text-indigo-950">{{ formatearBs(resumenCierre.monto_esperado) }}</p>
        </div>
        <div
          class="rounded-xl p-3.5"
          :class="
            Number(resumenCierre.diferencia) === 0
              ? 'bg-emerald-100/80 text-emerald-950'
              : Number(resumenCierre.diferencia) > 0
                ? 'bg-sky-100/80 text-sky-950'
                : 'bg-rose-100/80 text-rose-950'
          "
        >
          <p class="text-xs font-semibold">
            Diferencia (Declarado: {{ formatearBs(resumenCierre.monto_final_declarado) }})
          </p>
          <p class="mt-1 text-base font-bold">{{ formatearBs(resumenCierre.diferencia) }}</p>
        </div>
      </div>

      <div class="mt-5">
        <h3 class="text-sm font-bold text-slate-800">Desglose por método de pago</h3>
        <div
          v-if="resumenCierre.desglose_por_metodo && Object.keys(resumenCierre.desglose_por_metodo).length > 0"
          class="mt-2 grid gap-3 sm:grid-cols-2 lg:grid-cols-4"
        >
          <div
            v-for="(totales, metodo) in resumenCierre.desglose_por_metodo"
            :key="metodo"
            class="rounded-xl border border-slate-200 p-3.5"
          >
            <p class="text-xs font-bold uppercase tracking-wide text-slate-600">
              {{ etiquetaMetodoPago(metodo) }}
            </p>
            <dl class="mt-2 space-y-1 text-xs">
              <div class="flex justify-between">
                <dt class="text-slate-500">Ingresos:</dt>
                <dd class="font-semibold text-emerald-700">{{ formatearBs(totales.ingresos) }}</dd>
              </div>
              <div class="flex justify-between">
                <dt class="text-slate-500">Egresos:</dt>
                <dd class="font-semibold text-rose-700">{{ formatearBs(totales.egresos) }}</dd>
              </div>
              <div class="flex justify-between border-t border-slate-100 pt-1">
                <dt class="font-semibold text-slate-700">Neto:</dt>
                <dd class="font-bold text-slate-900">{{ formatearBs(totales.neto) }}</dd>
              </div>
            </dl>
          </div>
        </div>
        <p v-else class="mt-2 text-xs text-slate-500">No se registraron movimientos en esta caja.</p>
      </div>
    </section>

    <!-- Apertura de caja -->
    <section
      v-if="!cajaStore.tieneCajaAbierta"
      class="mx-auto max-w-lg rounded-2xl border border-slate-200 bg-white p-6 shadow-sm"
    >
      <h2 class="text-lg font-bold text-slate-900">Abrir nueva caja</h2>
      <p class="mt-1 text-sm text-slate-600">
        Ingresa el efectivo inicial disponible en el cajón para comenzar tu turno operativo.
      </p>

      <form class="mt-5 space-y-4" @submit.prevent="abrirCaja">
        <div>
          <label for="monto-inicial" class="mb-1 block text-sm font-medium text-slate-700">
            Monto inicial en efectivo (Bs)
          </label>
          <input
            id="monto-inicial"
            v-model="montoInicialInput"
            type="number"
            step="0.01"
            min="0"
            required
            class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-200"
          />
        </div>

        <button
          type="submit"
          :disabled="cajaStore.cargando"
          class="w-full rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-700 disabled:opacity-60"
        >
          {{ cajaStore.cargando ? 'Abriendo caja...' : 'Abrir caja ahora' }}
        </button>
      </form>
    </section>

    <!-- Panel de caja abierta -->
    <template v-else>
      <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
          <p class="text-xs font-medium text-slate-500">Caja activa</p>
          <p class="mt-1 text-xl font-bold text-slate-900">#{{ cajaStore.cajaActual.id }}</p>
          <p class="mt-0.5 text-xs text-slate-500">
            Desde {{ formatearFechaHora(cajaStore.cajaActual.fecha_apertura) }}
          </p>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
          <p class="text-xs font-medium text-slate-500">Monto inicial</p>
          <p class="mt-1 text-xl font-bold text-slate-900">
            {{ formatearBs(cajaStore.cajaActual.monto_inicial) }}
          </p>
          <p class="mt-0.5 text-xs text-slate-500">Base de apertura</p>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
          <p class="text-xs font-medium text-slate-500">Efectivo estimado en cajón</p>
          <p class="mt-1 text-xl font-bold text-emerald-700">
            {{ formatearBs(resumenVivo.efectivoEsperadoEstimado) }}
          </p>
          <p class="mt-0.5 text-xs text-slate-500">
            +{{ formatearBs(resumenVivo.ingresosEfectivo) }} / -{{ formatearBs(resumenVivo.egresosEfectivo) }}
          </p>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
          <p class="text-xs font-medium text-slate-500">Movimientos registrados</p>
          <p class="mt-1 text-xl font-bold text-indigo-700">{{ movimientos.length }}</p>
          <p class="mt-0.5 text-xs text-slate-500">
            Ingresos totales: {{ formatearBs(resumenVivo.ingresosTotales) }}
          </p>
        </div>
      </div>

      <div class="grid gap-6 lg:grid-cols-2">
        <!-- Registrar movimiento manual -->
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
          <h2 class="text-base font-bold text-slate-900">Registrar egreso o ajuste manual</h2>
          <p class="mt-0.5 text-xs text-slate-500">
            Registra salidas de efectivo (egresos) o ajustes positivos sobre la caja abierta.
          </p>

          <form class="mt-4 space-y-3.5" @submit.prevent="registrarMovimiento">
            <div class="grid gap-3 sm:grid-cols-2">
              <div>
                <label for="mov-tipo" class="mb-1 block text-xs font-semibold text-slate-700">
                  Tipo de movimiento
                </label>
                <select
                  id="mov-tipo"
                  v-model="formMovimiento.tipo_movimiento"
                  class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none"
                >
                  <option value="egreso">Egreso (salida)</option>
                  <option value="ajuste">Ajuste (ingreso manual)</option>
                </select>
              </div>

              <div>
                <label for="mov-metodo" class="mb-1 block text-xs font-semibold text-slate-700">
                  Método de pago
                </label>
                <select
                  id="mov-metodo"
                  v-model="formMovimiento.metodo_pago"
                  class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none"
                >
                  <option v-for="m in METODOS_PAGO" :key="m.value" :value="m.value">
                    {{ m.label }}
                  </option>
                </select>
              </div>
            </div>

            <div>
              <label for="mov-monto" class="mb-1 block text-xs font-semibold text-slate-700">
                Monto (Bs)
              </label>
              <input
                id="mov-monto"
                v-model="formMovimiento.monto"
                type="number"
                step="0.01"
                min="0.01"
                required
                placeholder="0.00"
                class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none"
              />
            </div>

            <div>
              <label for="mov-desc" class="mb-1 block text-xs font-semibold text-slate-700">
                Descripción
              </label>
              <input
                id="mov-desc"
                v-model="formMovimiento.descripcion"
                type="text"
                maxlength="255"
                placeholder="Ej. Compra de material de limpieza o ajuste de cambio"
                class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none"
              />
            </div>

            <button
              type="submit"
              :disabled="enviandoMovimiento"
              class="w-full rounded-xl bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-slate-800 disabled:opacity-60"
            >
              {{ enviandoMovimiento ? 'Registrando...' : 'Registrar movimiento' }}
            </button>
          </form>
        </section>

        <!-- Cerrar caja -->
        <section class="flex flex-col justify-between rounded-2xl border border-rose-200 bg-white p-5 shadow-sm">
          <div>
            <h2 class="text-base font-bold text-slate-900">Cerrar caja (Arqueo)</h2>
            <p class="mt-0.5 text-xs text-slate-600">
              Cuenta el efectivo físico en tu cajón e ingrésalo abajo. El servidor calculará el monto esperado en efectivo
              y el desglose completo por método de pago.
            </p>

            <div class="mt-4 rounded-xl bg-slate-50 p-3.5 text-xs text-slate-600">
              Efectivo esperado estimado:
              <strong class="font-bold text-slate-900">{{ formatearBs(resumenVivo.efectivoEsperadoEstimado) }}</strong>
            </div>
          </div>

          <form class="mt-4 space-y-3.5" @submit.prevent="abrirConfirmacionCierre">
            <div>
              <label for="monto-final-declarado" class="mb-1 block text-xs font-semibold text-slate-700">
                Monto final declarado en efectivo (Bs)
              </label>
              <input
                id="monto-final-declarado"
                v-model="montoFinalDeclaradoInput"
                type="number"
                step="0.01"
                min="0"
                required
                class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm font-semibold text-slate-900 focus:border-rose-500 focus:outline-none focus:ring-2 focus:ring-rose-200"
              />
            </div>

            <button
              type="submit"
              :disabled="cajaStore.cargando"
              class="w-full rounded-xl bg-rose-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-rose-700 disabled:opacity-60"
            >
              {{ cajaStore.cargando ? 'Cerrando caja...' : 'Cerrar caja y generar arqueo' }}
            </button>
          </form>
        </section>
      </div>

      <!-- Tabla de movimientos -->
      <section class="rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
          <h2 id="tabla-movimientos-titulo" class="text-base font-bold text-slate-900">
            Movimientos de la caja #{{ cajaStore.cajaActual.id }}
          </h2>
          <span class="text-xs text-slate-500">{{ movimientos.length }} registros</span>
        </div>

        <div
          tabindex="0"
          role="region"
          aria-labelledby="tabla-movimientos-titulo"
          class="overflow-x-auto"
        >
          <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
              <tr>
                <th class="px-4 py-3">Fecha y hora</th>
                <th class="px-4 py-3">Tipo</th>
                <th class="px-4 py-3">Origen</th>
                <th class="px-4 py-3">Método</th>
                <th class="px-4 py-3">Descripción</th>
                <th class="px-4 py-3 text-right">Monto</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 bg-white">
              <tr v-if="cargandoMovimientos">
                <td colspan="6" class="px-4 py-6 text-center text-slate-500">Cargando movimientos...</td>
              </tr>
              <tr v-else-if="movimientos.length === 0">
                <td colspan="6" class="px-4 py-6 text-center text-slate-500">
                  Aún no hay movimientos registrados en esta caja.
                </td>
              </tr>
              <tr v-for="mov in movimientos" :key="mov.id" class="hover:bg-slate-50/70">
                <td class="whitespace-nowrap px-4 py-3 text-xs text-slate-600">
                  {{ formatearFechaHora(mov.created_at) }}
                </td>
                <td class="whitespace-nowrap px-4 py-3">
                  <span
                    class="rounded-full px-2.5 py-0.5 text-xs font-semibold"
                    :class="
                      mov.tipo_movimiento === 'ingreso'
                        ? 'bg-emerald-100 text-emerald-800'
                        : 'bg-rose-100 text-rose-800'
                    "
                  >
                    {{ mov.tipo_movimiento }}
                  </span>
                </td>
                <td class="whitespace-nowrap px-4 py-3 text-xs font-medium text-slate-700">
                  {{ mov.origen_tipo }}
                  <span v-if="mov.origen_id" class="text-slate-400">#{{ mov.origen_id }}</span>
                </td>
                <td class="whitespace-nowrap px-4 py-3 text-xs text-slate-700">
                  {{ etiquetaMetodoPago(mov.metodo_pago) }}
                </td>
                <td class="px-4 py-3 text-xs text-slate-600">{{ mov.descripcion || '—' }}</td>
                <td
                  class="whitespace-nowrap px-4 py-3 text-right font-semibold"
                  :class="mov.tipo_movimiento === 'ingreso' ? 'text-emerald-700' : 'text-rose-700'"
                >
                  {{ mov.tipo_movimiento === 'egreso' ? '-' : '+' }}{{ formatearBs(mov.monto) }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </template>

    <dialog
      ref="dialogCerrarRef"
      aria-labelledby="dialog-cerrar-titulo"
      class="w-full max-w-md rounded-2xl border border-slate-200 p-6 shadow-2xl"
    >
      <h1 id="dialog-cerrar-titulo" class="text-lg font-bold text-slate-900">
        ¿Confirmar cierre de caja?
      </h1>
      <p class="mt-2 text-sm text-slate-600">
        Se cerrará la caja #{{ cajaStore.cajaActual?.id }} con un efectivo declarado de
        <strong class="font-bold text-slate-900">{{ formatearBs(montoFinalDeclaradoInput) }}</strong>.
        Una vez cerrada no podrás registrar más ventas ni movimientos en ella.
      </p>
      <div class="mt-5 flex justify-end gap-2">
        <button
          type="button"
          autofocus
          class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
          @click="cancelarCierre"
        >
          Cancelar
        </button>
        <button
          type="button"
          class="rounded-xl bg-rose-600 px-4 py-2 text-sm font-semibold text-white hover:bg-rose-700"
          @click="confirmarCerrarCaja"
        >
          Sí, cerrar caja
        </button>
      </div>
    </dialog>
  </div>
</template>
