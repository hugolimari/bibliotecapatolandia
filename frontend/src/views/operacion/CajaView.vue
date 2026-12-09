<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { AlertCircle, CheckCircle2, Lock, PlusCircle, RefreshCw, Wallet } from 'lucide-vue-next'
import { useCajaStore } from '../../stores/cajaStore'
import api, { extraerMensajeError } from '../../services/api'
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
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#E7E2D8] pb-4">
      <div>
        <h1 class="font-serif text-2xl font-semibold tracking-tight text-[#1C1917] sm:text-3xl">
          Control y Arqueo de Caja
        </h1>
        <p class="mt-1 text-sm text-[#57534E]">
          Apertura de turno, registro de egresos/ajustes manuales y cierre con desglose por método de pago.
        </p>
      </div>
      <button
        type="button"
        class="inline-flex items-center gap-1.5 rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3.5 py-2 text-sm font-medium text-[#1C1917] transition hover:bg-[#F5F2EB]"
        @click="cargarEstadoYMovimientos"
      >
        <RefreshCw class="h-4 w-4 text-[#57534E]" :stroke-width="1.75" aria-hidden="true" />
        <span>Actualizar estado</span>
      </button>
    </div>

    <div v-if="errorGeneral" role="alert" class="flex items-center gap-2 rounded-md border border-[#FECACA] bg-[#FEF2F2] px-4 py-3 text-sm text-[#991B1B]">
      <AlertCircle class="h-4 w-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
      <span>{{ errorGeneral }}</span>
    </div>

    <div v-if="mensajeExito" role="status" class="flex items-center gap-2 rounded-md border border-[#BBDEC8] bg-[#EEF6F1] px-4 py-3 text-sm text-[#166534]">
      <CheckCircle2 class="h-4 w-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
      <span>{{ mensajeExito }}</span>
    </div>

    <!-- Resumen de arqueo tras cierre -->
    <section
      v-if="resumenCierre"
      class="rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-5 sm:p-6"
    >
      <div class="flex flex-wrap items-start justify-between gap-4 border-b border-[#E7E2D8] pb-4">
        <div>
          <span class="inline-flex items-center rounded-md border border-[#BBDEC8] bg-[#EEF6F1] px-2.5 py-0.5 text-xs font-semibold text-[#166534] tabular-nums">
            Arqueo finalizado · Caja #{{ resumenCierre.caja?.id }}
          </span>
          <h2 class="mt-2 font-serif text-xl font-semibold text-[#1C1917]">Resumen de cierre de caja</h2>
          <p class="mt-0.5 text-xs text-[#57534E]">
            Apertura: {{ formatearFechaHora(resumenCierre.caja?.fecha_apertura) }} ·
            Cierre: {{ formatearFechaHora(resumenCierre.caja?.fecha_cierre) }}
          </p>
        </div>

        <button
          type="button"
          class="rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-1.5 text-xs font-medium text-[#57534E] transition hover:bg-[#F5F2EB] hover:text-[#1C1917]"
          @click="resumenCierre = null"
        >
          Ocultar resumen
        </button>
      </div>

      <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
        <div class="rounded-md border border-[#E7E2D8] bg-[#FAF8F5] p-3.5">
          <p class="text-xs font-medium text-[#57534E]">Monto inicial</p>
          <p class="mt-1 text-base font-bold text-[#1C1917] tabular-nums">{{ formatearBs(resumenCierre.monto_inicial) }}</p>
        </div>
        <div class="rounded-md border border-[#BBDEC8] bg-[#EEF6F1] p-3.5">
          <p class="text-xs font-medium text-[#166534]">Ingresos efectivo</p>
          <p class="mt-1 text-base font-bold text-[#166534] tabular-nums">{{ formatearBs(resumenCierre.ingresos_efectivo) }}</p>
        </div>
        <div class="rounded-md border border-[#FECACA] bg-[#FEF2F2] p-3.5">
          <p class="text-xs font-medium text-[#991B1B]">Egresos efectivo</p>
          <p class="mt-1 text-base font-bold text-[#991B1B] tabular-nums">{{ formatearBs(resumenCierre.egresos_efectivo) }}</p>
        </div>
        <div class="rounded-md border border-[#E7E2D8] bg-[#FAF8F5] p-3.5">
          <p class="text-xs font-semibold text-[#1B4332]">Esperado (efectivo)</p>
          <p class="mt-1 text-base font-bold text-[#1B4332] tabular-nums">{{ formatearBs(resumenCierre.monto_esperado) }}</p>
        </div>
        <div
          class="rounded-md border p-3.5"
          :class="
            Number(resumenCierre.diferencia) === 0
              ? 'border-[#BBDEC8] bg-[#EEF6F1] text-[#166534]'
              : Number(resumenCierre.diferencia) > 0
                ? 'border-[#FDE68A] bg-[#FEF3C7] text-[#B45309]'
                : 'border-[#FECACA] bg-[#FEF2F2] text-[#991B1B]'
          "
        >
          <p class="text-xs font-semibold tabular-nums">
            Diferencia (Declarado: {{ formatearBs(resumenCierre.monto_final_declarado) }})
          </p>
          <p class="mt-1 text-base font-bold tabular-nums">{{ formatearBs(resumenCierre.diferencia) }}</p>
        </div>
      </div>

      <div class="mt-5">
        <h3 class="text-xs font-semibold uppercase tracking-wider text-[#57534E]">Desglose por método de pago</h3>
        <div
          v-if="resumenCierre.desglose_por_metodo && Object.keys(resumenCierre.desglose_por_metodo).length > 0"
          class="mt-2.5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4"
        >
          <div
            v-for="(totales, metodo) in resumenCierre.desglose_por_metodo"
            :key="metodo"
            class="rounded-md border border-[#E7E2D8] bg-[#FAF8F5] p-3.5"
          >
            <p class="text-xs font-bold uppercase tracking-wider text-[#1C1917]">
              {{ etiquetaMetodoPago(metodo) }}
            </p>
            <dl class="mt-2 space-y-1 text-xs">
              <div class="flex justify-between">
                <dt class="text-[#57534E]">Ingresos:</dt>
                <dd class="font-semibold text-[#166534] tabular-nums">{{ formatearBs(totales.ingresos) }}</dd>
              </div>
              <div class="flex justify-between">
                <dt class="text-[#57534E]">Egresos:</dt>
                <dd class="font-semibold text-[#991B1B] tabular-nums">{{ formatearBs(totales.egresos) }}</dd>
              </div>
              <div class="flex justify-between border-t border-[#E7E2D8] pt-1">
                <dt class="font-semibold text-[#1C1917]">Neto:</dt>
                <dd class="font-bold text-[#1C1917] tabular-nums">{{ formatearBs(totales.neto) }}</dd>
              </div>
            </dl>
          </div>
        </div>
        <p v-else class="mt-2 text-xs text-[#57534E]">No se registraron movimientos en esta caja.</p>
      </div>
    </section>

    <!-- Apertura de caja -->
    <section
      v-if="!cajaStore.tieneCajaAbierta"
      class="mx-auto max-w-lg rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-6"
    >
      <div class="flex items-center gap-2.5">
        <Wallet class="h-5 w-5 text-[#1B4332]" :stroke-width="1.75" aria-hidden="true" />
        <h2 class="font-serif text-xl font-semibold text-[#1C1917]">Abrir nueva caja</h2>
      </div>
      <p class="mt-1 text-sm text-[#57534E]">
        Ingresa el efectivo inicial disponible en el cajón para comenzar tu turno operativo.
      </p>

      <form class="mt-5 space-y-4" @submit.prevent="abrirCaja">
        <div>
          <label for="monto-inicial" class="mb-1.5 block text-sm font-medium text-[#1C1917]">
            Monto inicial en efectivo (Bs)
          </label>
          <input
            id="monto-inicial"
            v-model="montoInicialInput"
            type="number"
            step="0.01"
            min="0"
            required
            class="w-full rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3.5 py-2.5 text-sm font-semibold text-[#1C1917] tabular-nums focus:border-[#1B4332] focus:outline-none"
          />
        </div>

        <button
          type="submit"
          :disabled="cajaStore.cargando"
          class="w-full rounded-md bg-[#1B4332] px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-[#143326] disabled:opacity-60"
        >
          {{ cajaStore.cargando ? 'Abriendo caja...' : 'Abrir caja ahora' }}
        </button>
      </form>
    </section>

    <!-- Panel de caja abierta -->
    <template v-else>
      <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-4">
          <p class="text-xs font-semibold uppercase tracking-wider text-[#57534E]">Caja activa</p>
          <p class="mt-1 font-serif text-2xl font-semibold text-[#1C1917] tabular-nums">#{{ cajaStore.cajaActual.id }}</p>
          <p class="mt-0.5 text-xs text-[#57534E]">
            Desde {{ formatearFechaHora(cajaStore.cajaActual.fecha_apertura) }}
          </p>
        </div>

        <div class="rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-4">
          <p class="text-xs font-semibold uppercase tracking-wider text-[#57534E]">Monto inicial</p>
          <p class="mt-1 font-serif text-2xl font-semibold text-[#1C1917] tabular-nums">
            {{ formatearBs(cajaStore.cajaActual.monto_inicial) }}
          </p>
          <p class="mt-0.5 text-xs text-[#57534E]">Base de apertura</p>
        </div>

        <div class="rounded-lg border border-[#BBDEC8] bg-[#EEF6F1] p-4">
          <p class="text-xs font-semibold uppercase tracking-wider text-[#166534]">Efectivo estimado en cajón</p>
          <p class="mt-1 font-serif text-2xl font-semibold text-[#166534] tabular-nums">
            {{ formatearBs(resumenVivo.efectivoEsperadoEstimado) }}
          </p>
          <p class="mt-0.5 text-xs text-[#166534] tabular-nums">
            +{{ formatearBs(resumenVivo.ingresosEfectivo) }} / -{{ formatearBs(resumenVivo.egresosEfectivo) }}
          </p>
        </div>

        <div class="rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-4">
          <p class="text-xs font-semibold uppercase tracking-wider text-[#57534E]">Movimientos registrados</p>
          <p class="mt-1 font-serif text-2xl font-semibold text-[#1B4332] tabular-nums">{{ movimientos.length }}</p>
          <p class="mt-0.5 text-xs text-[#57534E] tabular-nums">
            Ingresos totales: {{ formatearBs(resumenVivo.ingresosTotales) }}
          </p>
        </div>
      </div>

      <div class="grid gap-6 lg:grid-cols-2">
        <!-- Registrar movimiento manual -->
        <section class="rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-5">
          <div class="flex items-center gap-2">
            <PlusCircle class="h-4 w-4 text-[#1B4332]" :stroke-width="1.75" aria-hidden="true" />
            <h2 class="font-serif text-lg font-semibold text-[#1C1917]">Registrar egreso o ajuste manual</h2>
          </div>
          <p class="mt-0.5 text-xs text-[#57534E]">
            Registra salidas de efectivo (egresos) o ajustes positivos sobre la caja abierta.
          </p>

          <form class="mt-4 space-y-3.5" @submit.prevent="registrarMovimiento">
            <div class="grid gap-3 sm:grid-cols-2">
              <div>
                <label for="mov-tipo" class="mb-1 block text-xs font-semibold text-[#1C1917]">
                  Tipo de movimiento
                </label>
                <select
                  id="mov-tipo"
                  v-model="formMovimiento.tipo_movimiento"
                  class="w-full rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1C1917] focus:border-[#1B4332] focus:outline-none"
                >
                  <option value="egreso">Egreso (salida)</option>
                  <option value="ajuste">Ajuste (ingreso manual)</option>
                </select>
              </div>

              <div>
                <label for="mov-metodo" class="mb-1 block text-xs font-semibold text-[#1C1917]">
                  Método de pago
                </label>
                <select
                  id="mov-metodo"
                  v-model="formMovimiento.metodo_pago"
                  class="w-full rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1C1917] focus:border-[#1B4332] focus:outline-none"
                >
                  <option v-for="m in METODOS_PAGO" :key="m.value" :value="m.value">
                    {{ m.label }}
                  </option>
                </select>
              </div>
            </div>

            <div>
              <label for="mov-monto" class="mb-1 block text-xs font-semibold text-[#1C1917]">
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
                class="w-full rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1C1917] tabular-nums focus:border-[#1B4332] focus:outline-none"
              />
            </div>

            <div>
              <label for="mov-desc" class="mb-1 block text-xs font-semibold text-[#1C1917]">
                Descripción
              </label>
              <input
                id="mov-desc"
                v-model="formMovimiento.descripcion"
                type="text"
                maxlength="255"
                placeholder="Ej. Compra de material de limpieza o ajuste de cambio"
                class="w-full rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1C1917] focus:border-[#1B4332] focus:outline-none"
              />
            </div>

            <button
              type="submit"
              :disabled="enviandoMovimiento"
              class="w-full rounded-md bg-[#1B4332] px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-[#143326] disabled:opacity-60"
            >
              {{ enviandoMovimiento ? 'Registrando...' : 'Registrar movimiento' }}
            </button>
          </form>
        </section>

        <!-- Cerrar caja -->
        <section class="flex flex-col justify-between rounded-lg border border-[#FECACA] bg-[#FFFFFF] p-5">
          <div>
            <div class="flex items-center gap-2">
              <Lock class="h-4 w-4 text-[#991B1B]" :stroke-width="1.75" aria-hidden="true" />
              <h2 class="font-serif text-lg font-semibold text-[#1C1917]">Cerrar caja (Arqueo)</h2>
            </div>
            <p class="mt-0.5 text-xs text-[#57534E]">
              Cuenta el efectivo físico en tu cajón e ingrésalo abajo. El servidor calculará el monto esperado en efectivo
              y el desglose completo por método de pago.
            </p>

            <div class="mt-4 flex items-center justify-between rounded-md border border-[#E7E2D8] bg-[#FAF8F5] px-3.5 py-2.5 text-xs text-[#57534E]">
              <span>Efectivo esperado estimado:</span>
              <strong class="text-sm font-bold text-[#1C1917] tabular-nums">{{ formatearBs(resumenVivo.efectivoEsperadoEstimado) }}</strong>
            </div>
          </div>

          <form class="mt-4 space-y-3.5" @submit.prevent="abrirConfirmacionCierre">
            <div>
              <label for="monto-final-declarado" class="mb-1 block text-xs font-semibold text-[#1C1917]">
                Monto final declarado en efectivo (Bs)
              </label>
              <input
                id="monto-final-declarado"
                v-model="montoFinalDeclaradoInput"
                type="number"
                step="0.01"
                min="0"
                required
                class="w-full rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-2.5 text-sm font-semibold text-[#1C1917] tabular-nums focus:border-[#991B1B] focus:outline-none"
              />
            </div>

            <button
              type="submit"
              :disabled="cajaStore.cargando"
              class="w-full rounded-md bg-[#991B1B] px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-[#7F1D1D] disabled:opacity-60"
            >
              {{ cajaStore.cargando ? 'Cerrando caja...' : 'Cerrar caja y generar arqueo' }}
            </button>
          </form>
        </section>
      </div>

      <!-- Tabla de movimientos -->
      <section class="rounded-lg border border-[#E7E2D8] bg-[#FFFFFF]">
        <div class="flex items-center justify-between border-b border-[#E7E2D8] px-5 py-3.5">
          <h2 id="tabla-movimientos-titulo" class="font-serif text-lg font-semibold text-[#1C1917] tabular-nums">
            Movimientos de la caja #{{ cajaStore.cajaActual.id }}
          </h2>
          <span class="text-xs font-medium text-[#57534E] tabular-nums">{{ movimientos.length }} registros</span>
        </div>

        <div
          tabindex="0"
          role="region"
          aria-labelledby="tabla-movimientos-titulo"
          class="overflow-x-auto"
        >
          <table class="min-w-full divide-y divide-[#E7E2D8] text-sm">
            <thead class="border-b border-[#E7E2D8] bg-[#FAF8F5] text-left text-xs font-semibold uppercase tracking-wider text-[#57534E]">
              <tr>
                <th scope="col" class="px-4 py-2.5">Fecha y hora</th>
                <th scope="col" class="px-4 py-2.5">Tipo</th>
                <th scope="col" class="px-4 py-2.5">Origen</th>
                <th scope="col" class="px-4 py-2.5">Método</th>
                <th scope="col" class="px-4 py-2.5">Descripción</th>
                <th scope="col" class="px-4 py-2.5 text-right">Monto</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-[#E7E2D8] bg-[#FFFFFF]">
              <tr v-if="cargandoMovimientos">
                <td colspan="6" class="px-4 py-6 text-center text-[#57534E]">Cargando movimientos...</td>
              </tr>
              <tr v-else-if="movimientos.length === 0">
                <td colspan="6" class="px-4 py-6 text-center text-[#57534E]">
                  Aún no hay movimientos registrados en esta caja.
                </td>
              </tr>
              <tr v-for="mov in movimientos" :key="mov.id" class="transition-colors hover:bg-[#F5F2EB]">
                <td class="whitespace-nowrap px-4 py-2.5 text-xs text-[#57534E] tabular-nums">
                  {{ formatearFechaHora(mov.created_at) }}
                </td>
                <td class="whitespace-nowrap px-4 py-2.5">
                  <span
                    class="rounded-md border px-2 py-0.5 text-[11px] font-semibold uppercase"
                    :class="
                      mov.tipo_movimiento === 'ingreso'
                        ? 'border-[#BBDEC8] bg-[#EEF6F1] text-[#166534]'
                        : 'border-[#FECACA] bg-[#FEF2F2] text-[#991B1B]'
                    "
                  >
                    {{ mov.tipo_movimiento }}
                  </span>
                </td>
                <td class="whitespace-nowrap px-4 py-2.5 text-xs font-medium text-[#1C1917]">
                  {{ etiquetaOrigenMovimiento(mov.origen_tipo) }}
                  <span v-if="mov.origen_id" class="font-mono text-[#57534E] tabular-nums">#{{ mov.origen_id }}</span>
                </td>
                <td class="whitespace-nowrap px-4 py-2.5 text-xs text-[#57534E]">
                  {{ etiquetaMetodoPago(mov.metodo_pago) }}
                </td>
                <td class="px-4 py-2.5 text-xs text-[#57534E]">{{ mov.descripcion || '—' }}</td>
                <td
                  class="whitespace-nowrap px-4 py-2.5 text-right font-semibold tabular-nums"
                  :class="mov.tipo_movimiento === 'ingreso' ? 'text-[#166534]' : 'text-[#991B1B]'"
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
      class="w-full max-w-md rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-6 text-[#1C1917]"
    >
      <h1 id="dialog-cerrar-titulo" class="font-serif text-xl font-semibold text-[#1C1917]">
        ¿Confirmar cierre de caja?
      </h1>
      <p class="mt-2 text-sm text-[#57534E]">
        Se cerrará la caja #{{ cajaStore.cajaActual?.id }} con un efectivo declarado de
        <strong class="font-bold text-[#1C1917] tabular-nums">{{ formatearBs(montoFinalDeclaradoInput) }}</strong>.
        Una vez cerrada no podrás registrar más ventas ni movimientos en ella.
      </p>
      <div class="mt-5 flex justify-end gap-2">
        <button
          type="button"
          autofocus
          class="rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-4 py-2 text-sm font-medium text-[#1C1917] hover:bg-[#F5F2EB]"
          @click="cancelarCierre"
        >
          Cancelar
        </button>
        <button
          type="button"
          class="rounded-md bg-[#991B1B] px-4 py-2 text-sm font-semibold text-white hover:bg-[#7F1D1D]"
          @click="confirmarCerrarCaja"
        >
          Sí, cerrar caja
        </button>
      </div>
    </dialog>
  </div>
</template>
