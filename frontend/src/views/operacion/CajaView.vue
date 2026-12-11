<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { AlertCircle, CheckCircle2, Lock, PlusCircle, Printer, RefreshCw, Wallet } from 'lucide-vue-next'
import { useCajaStore } from '../../stores/cajaStore'
import api, { extraerMensajeError } from '../../services/api'
import { abrirDialogo, cerrarDialogo, manejarCancelDialogo, manejarClickBackdrop } from '../../utils/dialog'
import {
  METODOS_PAGO,
  etiquetaMetodoPago,
  etiquetaOrigenMovimiento,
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
  abrirDialogo(dialogCerrarRef.value)
}

function cancelarCierre() {
  cerrarDialogo(dialogCerrarRef.value)
}

async function confirmarCerrarCaja() {
  if (!cajaStore.cajaActual?.id) return
  const cajaId = cajaStore.cajaActual.id
  await cerrarDialogo(dialogCerrarRef.value)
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

function imprimirArqueo() {
  window.print()
}

onMounted(() => {
  cargarEstadoYMovimientos()
})
</script>

<template>
  <div class="space-y-6">
    <div class="no-print flex flex-wrap items-center justify-between gap-3 border-b border-borde pb-4">
      <div>
        <h1 class="font-serif text-2xl font-semibold tracking-tight text-tinta sm:text-3xl">
          Control y Arqueo de Caja
        </h1>
        <p class="mt-1 text-sm text-secundario">
          Apertura de turno, registro de egresos/ajustes manuales y cierre con desglose por método de pago.
        </p>
      </div>
      <button
        type="button"
        class="btn-secundario"
        @click="cargarEstadoYMovimientos"
      >
        <RefreshCw class="h-4 w-4 text-secundario" :stroke-width="1.75" aria-hidden="true" />
        <span>Actualizar estado</span>
      </button>
    </div>

    <div v-if="errorGeneral" role="alert" class="alerta-error no-print">
      <AlertCircle class="h-4 w-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
      <span>{{ errorGeneral }}</span>
    </div>

    <div v-if="mensajeExito" role="status" class="alerta-exito no-print">
      <CheckCircle2 class="h-4 w-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
      <span>{{ mensajeExito }}</span>
    </div>

    <!-- Resumen de arqueo tras cierre -->
    <section
      v-if="resumenCierre"
      class="card-editorial print-area p-5 sm:p-6"
    >
      <div class="flex flex-wrap items-start justify-between gap-4 border-b border-borde pb-4">
        <div>
          <span class="inline-flex items-center rounded-md border border-exito-borde bg-exito-fondo px-2.5 py-0.5 text-xs font-semibold text-exito tabular-nums">
            Arqueo finalizado · Caja #{{ resumenCierre.caja?.id }}
          </span>
          <h2 class="mt-2 font-serif text-xl font-semibold text-tinta">Resumen de cierre de caja</h2>
          <p class="mt-0.5 text-xs text-secundario">
            Apertura: {{ formatearFechaHora(resumenCierre.caja?.fecha_apertura) }} ·
            Cierre: {{ formatearFechaHora(resumenCierre.caja?.fecha_cierre) }}
          </p>
        </div>

        <div class="no-print flex items-center gap-2">
          <button
            type="button"
            class="btn-secundario px-3 py-1.5 text-xs"
            @click="imprimirArqueo"
          >
            <Printer class="h-3.5 w-3.5 text-secundario" :stroke-width="1.75" aria-hidden="true" />
            <span>Imprimir</span>
          </button>
          <button
            type="button"
            class="btn-secundario px-3 py-1.5 text-xs text-secundario hover:text-tinta"
            @click="resumenCierre = null"
          >
            Ocultar resumen
          </button>
        </div>
      </div>

      <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
        <div class="rounded-md border border-borde bg-papel p-3.5">
          <p class="text-xs font-medium text-secundario">Monto inicial</p>
          <p class="mt-1 text-base font-bold text-tinta tabular-nums">{{ formatearBs(resumenCierre.monto_inicial) }}</p>
        </div>
        <div class="rounded-md border border-exito-borde bg-exito-fondo p-3.5">
          <p class="text-xs font-medium text-exito">Ingresos efectivo</p>
          <p class="mt-1 text-base font-bold text-exito tabular-nums">{{ formatearBs(resumenCierre.ingresos_efectivo) }}</p>
        </div>
        <div class="rounded-md border border-alerta-borde bg-alerta-fondo p-3.5">
          <p class="text-xs font-medium text-alerta">Egresos efectivo</p>
          <p class="mt-1 text-base font-bold text-alerta tabular-nums">{{ formatearBs(resumenCierre.egresos_efectivo) }}</p>
        </div>
        <div class="rounded-md border border-borde bg-papel p-3.5">
          <p class="text-xs font-semibold text-biblioteca">Esperado (efectivo)</p>
          <p class="mt-1 text-base font-bold text-biblioteca tabular-nums">{{ formatearBs(resumenCierre.monto_esperado) }}</p>
        </div>
        <div
          class="rounded-md border p-3.5"
          :class="
            Number(resumenCierre.diferencia) === 0
              ? 'border-exito-borde bg-exito-fondo text-exito'
              : Number(resumenCierre.diferencia) > 0
                ? 'border-lectura-borde bg-lectura-fondo text-lectura'
                : 'border-alerta-borde bg-alerta-fondo text-alerta'
          "
        >
          <p class="text-xs font-semibold tabular-nums">
            Diferencia (Declarado: {{ formatearBs(resumenCierre.monto_final_declarado) }})
          </p>
          <p class="mt-1 text-base font-bold tabular-nums">{{ formatearBs(resumenCierre.diferencia) }}</p>
        </div>
      </div>

      <div class="mt-5">
        <h3 class="text-xs font-semibold uppercase tracking-wider text-secundario">Desglose por método de pago</h3>
        <div
          v-if="resumenCierre.desglose_por_metodo && Object.keys(resumenCierre.desglose_por_metodo).length > 0"
          class="mt-2.5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4"
        >
          <div
            v-for="(totales, metodo) in resumenCierre.desglose_por_metodo"
            :key="metodo"
            class="rounded-md border border-borde bg-papel p-3.5"
          >
            <p class="text-xs font-bold uppercase tracking-wider text-tinta">
              {{ etiquetaMetodoPago(metodo) }}
            </p>
            <dl class="mt-2 space-y-1 text-xs">
              <div class="flex justify-between">
                <dt class="text-secundario">Ingresos:</dt>
                <dd class="font-semibold text-exito tabular-nums">{{ formatearBs(totales.ingresos) }}</dd>
              </div>
              <div class="flex justify-between">
                <dt class="text-secundario">Egresos:</dt>
                <dd class="font-semibold text-alerta tabular-nums">{{ formatearBs(totales.egresos) }}</dd>
              </div>
              <div class="flex justify-between border-t border-borde pt-1">
                <dt class="font-semibold text-tinta">Neto:</dt>
                <dd class="font-bold text-tinta tabular-nums">{{ formatearBs(totales.neto) }}</dd>
              </div>
            </dl>
          </div>
        </div>
        <p v-else class="mt-2 text-xs text-secundario">No se registraron movimientos en esta caja.</p>
      </div>
    </section>

    <!-- Apertura de caja -->
    <section
      v-if="!cajaStore.tieneCajaAbierta"
      class="card-editorial no-print mx-auto max-w-lg p-6"
    >
      <div class="flex items-center gap-2.5">
        <Wallet class="h-5 w-5 text-biblioteca" :stroke-width="1.75" aria-hidden="true" />
        <h2 class="font-serif text-xl font-semibold text-tinta">Abrir nueva caja</h2>
      </div>
      <p class="mt-1 text-sm text-secundario">
        Ingresa el efectivo inicial disponible en el cajón para comenzar tu turno operativo.
      </p>

      <form class="mt-5 space-y-4" @submit.prevent="abrirCaja">
        <div>
          <label for="monto-inicial" class="mb-1.5 block text-sm font-medium text-tinta">
            Monto inicial en efectivo (Bs)
          </label>
          <input
            id="monto-inicial"
            v-model="montoInicialInput"
            type="number"
            step="0.01"
            min="0"
            required
            class="input-editorial py-2.5 font-semibold tabular-nums"
          />
        </div>

        <button
          type="submit"
          :disabled="cajaStore.cargando"
          class="btn-primario w-full py-2.5"
        >
          {{ cajaStore.cargando ? 'Abriendo caja...' : 'Abrir caja ahora' }}
        </button>
      </form>
    </section>

    <!-- Panel de caja abierta -->
    <template v-else>
      <div class="no-print grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="card-editorial p-4">
          <p class="text-xs font-semibold uppercase tracking-wider text-secundario">Caja activa</p>
          <p class="mt-1 font-serif text-2xl font-semibold text-tinta tabular-nums">#{{ cajaStore.cajaActual.id }}</p>
          <p class="mt-0.5 text-xs text-secundario">
            Desde {{ formatearFechaHora(cajaStore.cajaActual.fecha_apertura) }}
          </p>
        </div>

        <div class="card-editorial p-4">
          <p class="text-xs font-semibold uppercase tracking-wider text-secundario">Monto inicial</p>
          <p class="mt-1 font-serif text-2xl font-semibold text-tinta tabular-nums">
            {{ formatearBs(cajaStore.cajaActual.monto_inicial) }}
          </p>
          <p class="mt-0.5 text-xs text-secundario">Base de apertura</p>
        </div>

        <div class="rounded-lg border border-exito-borde bg-exito-fondo p-4">
          <p class="text-xs font-semibold uppercase tracking-wider text-exito">Efectivo estimado en cajón</p>
          <p class="mt-1 font-serif text-2xl font-semibold text-exito tabular-nums">
            {{ formatearBs(resumenVivo.efectivoEsperadoEstimado) }}
          </p>
          <p class="mt-0.5 text-xs text-exito tabular-nums">
            +{{ formatearBs(resumenVivo.ingresosEfectivo) }} / -{{ formatearBs(resumenVivo.egresosEfectivo) }}
          </p>
        </div>

        <div class="card-editorial p-4">
          <p class="text-xs font-semibold uppercase tracking-wider text-secundario">Movimientos registrados</p>
          <p class="mt-1 font-serif text-2xl font-semibold text-biblioteca tabular-nums">{{ movimientos.length }}</p>
          <p class="mt-0.5 text-xs text-secundario tabular-nums">
            Ingresos totales: {{ formatearBs(resumenVivo.ingresosTotales) }}
          </p>
        </div>
      </div>

      <div class="no-print grid gap-6 lg:grid-cols-2">
        <!-- Registrar movimiento manual -->
        <section class="card-editorial p-5">
          <div class="flex items-center gap-2">
            <PlusCircle class="h-4 w-4 text-biblioteca" :stroke-width="1.75" aria-hidden="true" />
            <h2 class="font-serif text-lg font-semibold text-tinta">Registrar egreso o ajuste manual</h2>
          </div>
          <p class="mt-0.5 text-xs text-secundario">
            Registra salidas de efectivo (egresos) o ajustes positivos sobre la caja abierta.
          </p>

          <form class="mt-4 space-y-3.5" @submit.prevent="registrarMovimiento">
            <div class="grid gap-3 sm:grid-cols-2">
              <div>
                <label for="mov-tipo" class="mb-1 block text-xs font-semibold text-tinta">
                  Tipo de movimiento
                </label>
                <select
                  id="mov-tipo"
                  v-model="formMovimiento.tipo_movimiento"
                  class="input-editorial px-3"
                >
                  <option value="egreso">Egreso (salida)</option>
                  <option value="ajuste">Ajuste (ingreso manual)</option>
                </select>
              </div>

              <div>
                <label for="mov-metodo" class="mb-1 block text-xs font-semibold text-tinta">
                  Método de pago
                </label>
                <select
                  id="mov-metodo"
                  v-model="formMovimiento.metodo_pago"
                  class="input-editorial px-3"
                >
                  <option v-for="m in METODOS_PAGO" :key="m.value" :value="m.value">
                    {{ m.label }}
                  </option>
                </select>
              </div>
            </div>

            <div>
              <label for="mov-monto" class="mb-1 block text-xs font-semibold text-tinta">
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
                class="input-editorial px-3 tabular-nums"
              />
            </div>

            <div>
              <label for="mov-desc" class="mb-1 block text-xs font-semibold text-tinta">
                Descripción
              </label>
              <input
                id="mov-desc"
                v-model="formMovimiento.descripcion"
                type="text"
                maxlength="255"
                placeholder="Ej. Compra de material de limpieza o ajuste de cambio"
                class="input-editorial px-3"
              />
            </div>

            <button
              type="submit"
              :disabled="enviandoMovimiento"
              class="btn-primario w-full py-2.5"
            >
              {{ enviandoMovimiento ? 'Registrando...' : 'Registrar movimiento' }}
            </button>
          </form>
        </section>

        <!-- Cerrar caja -->
        <section class="flex flex-col justify-between rounded-lg border border-alerta-borde bg-superficie p-5">
          <div>
            <div class="flex items-center gap-2">
              <Lock class="h-4 w-4 text-alerta" :stroke-width="1.75" aria-hidden="true" />
              <h2 class="font-serif text-lg font-semibold text-tinta">Cerrar caja (Arqueo)</h2>
            </div>
            <p class="mt-0.5 text-xs text-secundario">
              Cuenta el efectivo físico en tu cajón e ingrésalo abajo. El servidor calculará el monto esperado en efectivo
              y el desglose completo por método de pago.
            </p>

            <div class="mt-4 flex items-center justify-between rounded-md border border-borde bg-papel px-3.5 py-2.5 text-xs text-secundario">
              <span>Efectivo esperado estimado:</span>
              <strong class="text-sm font-bold text-tinta tabular-nums">{{ formatearBs(resumenVivo.efectivoEsperadoEstimado) }}</strong>
            </div>
          </div>

          <form class="mt-4 space-y-3.5" @submit.prevent="abrirConfirmacionCierre">
            <div>
              <label for="monto-final-declarado" class="mb-1 block text-xs font-semibold text-tinta">
                Monto final declarado en efectivo (Bs)
              </label>
              <input
                id="monto-final-declarado"
                v-model="montoFinalDeclaradoInput"
                type="number"
                step="0.01"
                min="0"
                required
                class="input-editorial px-3 py-2.5 font-semibold tabular-nums focus:border-alerta"
              />
            </div>

            <button
              type="submit"
              :disabled="cajaStore.cargando"
              class="btn-peligro w-full py-2.5"
            >
              {{ cajaStore.cargando ? 'Cerrando caja...' : 'Cerrar caja y generar arqueo' }}
            </button>
          </form>
        </section>
      </div>

      <!-- Tabla de movimientos -->
      <section class="card-editorial no-print overflow-hidden">
        <div class="flex items-center justify-between border-b border-borde px-5 py-3.5">
          <h2 id="tabla-movimientos-titulo" class="font-serif text-lg font-semibold text-tinta tabular-nums">
            Movimientos de la caja #{{ cajaStore.cajaActual.id }}
          </h2>
          <span class="text-xs font-medium text-secundario tabular-nums">{{ movimientos.length }} registros</span>
        </div>

        <div
          tabindex="0"
          role="region"
          aria-labelledby="tabla-movimientos-titulo"
          class="tabla-wrapper"
        >
          <table class="tabla-operativa">
            <thead>
              <tr>
                <th scope="col">Fecha y hora</th>
                <th scope="col">Tipo</th>
                <th scope="col">Origen</th>
                <th scope="col">Método</th>
                <th scope="col">Descripción</th>
                <th scope="col" class="text-right">Monto</th>
              </tr>
            </thead>
            <tbody class="bg-superficie">
              <tr v-if="cargandoMovimientos">
                <td colspan="6" class="py-6 text-center text-secundario">Cargando movimientos...</td>
              </tr>
              <tr v-else-if="movimientos.length === 0">
                <td colspan="6" class="py-6 text-center text-secundario">
                  Aún no hay movimientos registrados en esta caja.
                </td>
              </tr>
              <tr v-for="mov in movimientos" :key="mov.id">
                <td class="whitespace-nowrap text-xs text-secundario tabular-nums">
                  {{ formatearFechaHora(mov.created_at) }}
                </td>
                <td class="whitespace-nowrap">
                  <span
                    class="rounded-md border px-2 py-0.5 text-[0.6875rem] font-semibold uppercase"
                    :class="
                      mov.tipo_movimiento === 'ingreso'
                        ? 'border-exito-borde bg-exito-fondo text-exito'
                        : 'border-alerta-borde bg-alerta-fondo text-alerta'
                    "
                  >
                    {{ mov.tipo_movimiento }}
                  </span>
                </td>
                <td class="whitespace-nowrap text-xs font-medium text-tinta">
                  {{ etiquetaOrigenMovimiento(mov.origen_tipo) }}
                  <span v-if="mov.origen_id" class="font-mono text-secundario tabular-nums">#{{ mov.origen_id }}</span>
                </td>
                <td class="whitespace-nowrap text-xs text-secundario">
                  {{ etiquetaMetodoPago(mov.metodo_pago) }}
                </td>
                <td class="text-xs text-secundario">{{ mov.descripcion || '—' }}</td>
                <td
                  class="whitespace-nowrap text-right font-semibold tabular-nums"
                  :class="mov.tipo_movimiento === 'ingreso' ? 'text-exito' : 'text-alerta'"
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
      closedby="any"
      aria-labelledby="dialog-cerrar-titulo"
      class="dialog-editorial"
      style="--dialog-max-w: 28rem"
      @cancel="manejarCancelDialogo($event, dialogCerrarRef)"
      @click="manejarClickBackdrop($event, dialogCerrarRef)"
    >
      <h2 id="dialog-cerrar-titulo" class="font-serif text-xl font-semibold text-tinta">
        ¿Confirmar cierre de caja?
      </h2>
      <p class="mt-2 text-sm text-secundario">
        Se cerrará la caja #{{ cajaStore.cajaActual?.id }} con un efectivo declarado de
        <strong class="font-bold text-tinta tabular-nums">{{ formatearBs(montoFinalDeclaradoInput) }}</strong>.
        Una vez cerrada no podrás registrar más ventas ni movimientos en ella.
      </p>
      <div class="mt-5 flex justify-end gap-2">
        <button
          type="button"
          autofocus
          class="btn-secundario"
          @click="cancelarCierre"
        >
          Cancelar
        </button>
        <button
          type="button"
          class="btn-peligro"
          @click="confirmarCerrarCaja"
        >
          Sí, cerrar caja
        </button>
      </div>
    </dialog>
  </div>
</template>
