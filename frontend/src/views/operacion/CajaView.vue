<script setup>
import { computed, nextTick, onMounted, reactive, ref } from 'vue'
import { AlertCircle, AlertTriangle, CheckCircle2, Lock, PlusCircle, Printer, RefreshCw, Wallet } from 'lucide-vue-next'
import { useAuthStore } from '../../stores/authStore'
import { useCajaStore } from '../../stores/cajaStore'
import api, { extraerMensajeError } from '../../services/api'
import { abrirDialogo, cerrarDialogo, manejarCancelDialogo, manejarClickBackdrop } from '../../utils/dialog'
import {
  METODOS_PAGO,
  aCentavos,
  deCentavos,
  etiquetaMetodoPago,
  etiquetaOrigenMovimiento,
  fechaHoyLocal,
  formatearBs,
  formatearFechaHora,
  normalizarHoraHM,
} from '../../utils/format'

const authStore = useAuthStore()
const cajaStore = useCajaStore()

const TOLERANCIA_TURNO_MIN = 15
const MOTIVOS_RAPIDOS_TURNO = [
  'Reemplazo de compañero',
  'Cambio de turno',
  'Ingreso anticipado',
  'Horas extra',
]

const movimientos = ref([])
const cargandoMovimientos = ref(false)
const errorGeneral = ref('')
const mensajeExito = ref('')
const resumenCierre = ref(null)

const montoInicialInput = ref('0.00')
const observacionAperturaInput = ref('')
const inputMotivoRef = ref(null)
const misTurnos = ref([])
const turnosConsultados = ref(false)
const forzarMotivoServidor = ref(false)
const montoFinalDeclaradoInput = ref('0.00')
const dialogCerrarRef = ref(null)

function parsearInstanteTurno(fechaStr, horaStr) {
  const fecha = String(fechaStr || '').slice(0, 10)
  const hora = String(horaStr || '').slice(0, 8)
  if (!fecha || !hora) return Number.NaN
  const [anio, mes, dia] = fecha.split('-').map(Number)
  const [h, m = 0, s = 0] = hora.split(':').map(Number)
  return new Date(anio, mes - 1, dia, h, m, s).getTime()
}

const turnosDeHoy = computed(() => {
  const hoy = fechaHoyLocal()
  return misTurnos.value.filter((t) => String(t?.fecha || '').slice(0, 10) === hoy)
})

const tieneTurnoActivo = computed(() => {
  if (!authStore.esCajero) return true
  const ahora = Date.now()
  const toleranciaMs = TOLERANCIA_TURNO_MIN * 60_000
  return misTurnos.value.some((t) => {
    const inicio = parsearInstanteTurno(t?.fecha, t?.hora_inicio)
    const fin = parsearInstanteTurno(t?.fecha, t?.hora_fin)
    if (Number.isNaN(inicio) || Number.isNaN(fin)) return false
    return ahora >= inicio - toleranciaMs && ahora <= fin + toleranciaMs
  })
})

const requiereMotivoApertura = computed(() => {
  if (!authStore.esCajero) return false
  return forzarMotivoServidor.value || (turnosConsultados.value && !tieneTurnoActivo.value)
})

const formMovimiento = reactive({
  tipo_movimiento: 'egreso',
  monto: '',
  metodo_pago: 'efectivo',
  descripcion: '',
})
const enviandoMovimiento = ref(false)

const resumenVivo = computed(() => {
  let ingresosEfectivoCents = 0
  let egresosEfectivoCents = 0
  let ingresosTotalesCents = 0
  let egresosTotalesCents = 0

  for (const m of movimientos.value) {
    const montoCents = aCentavos(m.monto)
    const esEfectivo = (m.metodo_pago || 'efectivo') === 'efectivo'
    if (m.tipo_movimiento === 'ingreso') {
      ingresosTotalesCents += montoCents
      if (esEfectivo) ingresosEfectivoCents += montoCents
    } else {
      egresosTotalesCents += montoCents
      if (esEfectivo) egresosEfectivoCents += montoCents
    }
  }

  const inicialCents = aCentavos(cajaStore.cajaActual?.monto_inicial)
  return {
    ingresosEfectivo: deCentavos(ingresosEfectivoCents),
    egresosEfectivo: deCentavos(egresosEfectivoCents),
    efectivoEsperadoEstimado: deCentavos(inicialCents + ingresosEfectivoCents - egresosEfectivoCents),
    ingresosTotales: deCentavos(ingresosTotalesCents),
    egresosTotales: deCentavos(egresosTotalesCents),
  }
})

async function cargarMisTurnosSiAplica() {
  if (!authStore.esCajero) {
    misTurnos.value = []
    turnosConsultados.value = false
    forzarMotivoServidor.value = false
    return
  }
  try {
    const { data } = await api.get('/turnos/mis-turnos')
    misTurnos.value = Array.isArray(data) ? data : []
    turnosConsultados.value = true
  } catch {
    turnosConsultados.value = false
  }
}

async function cargarEstadoYMovimientos() {
  errorGeneral.value = ''
  const caja = await cajaStore.cargarCajaActual()
  if (caja?.id) {
    await cargarMovimientos(caja.id)
  } else {
    movimientos.value = []
    await cargarMisTurnosSiAplica()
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

  const motivo = observacionAperturaInput.value.trim()
  if (requiereMotivoApertura.value && motivo.length < 5) {
    errorGeneral.value = 'Estás fuera de turno. Indica brevemente el motivo de apertura (mínimo 5 caracteres).'
    await nextTick()
    inputMotivoRef.value?.focus()
    return
  }

  try {
    const caja = await cajaStore.abrirCaja(montoInicialInput.value, requiereMotivoApertura.value ? motivo : null)
    observacionAperturaInput.value = ''
    forzarMotivoServidor.value = false
    mensajeExito.value = `Caja #${caja.id} abierta correctamente con ${formatearBs(caja.monto_inicial)}.`
    await cargarMovimientos(caja.id)
  } catch (err) {
    if (err?.response?.status === 422 && err?.response?.data?.errors?.observacion_apertura) {
      forzarMotivoServidor.value = true
      await nextTick()
      inputMotivoRef.value?.focus()
    }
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
  const valor = Number(montoFinalDeclaradoInput.value)
  if (montoFinalDeclaradoInput.value === '' || !Number.isFinite(valor) || valor < 0) {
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
    observacionAperturaInput.value = ''
    forzarMotivoServidor.value = false
    mensajeExito.value = `Caja #${cajaId} cerrada y arqueada correctamente.`
    await cargarMisTurnosSiAplica()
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
    <header class="no-print flex flex-wrap items-end justify-between gap-3 border-b border-borde pb-4">
      <div>
        <p class="font-mono text-[0.6875rem] uppercase tracking-[0.12em] text-mist">
          Operación diaria
        </p>
        <h1 class="mt-1 font-serif text-3xl font-semibold tracking-tight text-espresso">
          Control y Arqueo de Caja
        </h1>
        <p class="mt-1 text-sm text-mist">
          Apertura de turno, registro de egresos o ajustes manuales y cierre con desglose por método de pago.
        </p>
      </div>
      <button
        type="button"
        class="btn-secundario text-xs"
        @click="cargarEstadoYMovimientos"
      >
        <RefreshCw class="h-3.5 w-3.5 text-mist" :stroke-width="1.75" aria-hidden="true" />
        <span>Actualizar estado</span>
      </button>
    </header>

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
      class="panel-editorial print-area p-6"
    >
      <div class="flex flex-wrap items-start justify-between gap-4 border-b border-borde pb-4">
        <div>
          <span class="inline-flex items-center rounded-[2px] border border-exito-borde bg-exito-fondo px-2 py-0.5 font-mono text-[0.6875rem] font-semibold text-exito">
            Arqueo finalizado · Caja #{{ resumenCierre.caja?.id }}
          </span>
          <h2 class="mt-2 font-serif text-2xl font-semibold text-espresso">Resumen de cierre de caja</h2>
          <p class="mt-0.5 font-mono text-xs text-mist">
            Apertura: {{ formatearFechaHora(resumenCierre.caja?.fecha_apertura) }} ·
            Cierre: {{ formatearFechaHora(resumenCierre.caja?.fecha_cierre) }}
          </p>
        </div>

        <div class="no-print flex items-center gap-2">
          <button type="button" class="btn-secundario px-3 py-1.5 text-xs" @click="imprimirArqueo">
            <Printer class="h-3.5 w-3.5 text-mist" :stroke-width="1.75" aria-hidden="true" />
            <span>Imprimir</span>
          </button>
          <button
            type="button"
            class="btn-secundario px-3 py-1.5 text-xs text-mist hover:text-espresso"
            @click="resumenCierre = null"
          >
            Ocultar
          </button>
        </div>
      </div>

      <div class="mt-4 grid divide-y divide-borde border border-borde bg-papel sm:grid-cols-2 sm:divide-x sm:divide-y-0 lg:grid-cols-5">
        <div class="p-4">
          <p class="font-mono text-[0.625rem] uppercase tracking-wider text-mist">Monto inicial</p>
          <p class="mt-1 font-mono text-base font-semibold text-espresso">{{ formatearBs(resumenCierre.monto_inicial) }}</p>
        </div>
        <div class="bg-exito-fondo/60 p-4">
          <p class="font-mono text-[0.625rem] uppercase tracking-wider text-exito">Ingresos efectivo</p>
          <p class="mt-1 font-mono text-base font-semibold text-exito">{{ formatearBs(resumenCierre.ingresos_efectivo) }}</p>
        </div>
        <div class="bg-alerta-fondo/60 p-4">
          <p class="font-mono text-[0.625rem] uppercase tracking-wider text-alerta">Egresos efectivo</p>
          <p class="mt-1 font-mono text-base font-semibold text-alerta">{{ formatearBs(resumenCierre.egresos_efectivo) }}</p>
        </div>
        <div class="p-4">
          <p class="font-mono text-[0.625rem] uppercase tracking-wider text-midnight">Esperado (efectivo)</p>
          <p class="mt-1 font-mono text-base font-semibold text-midnight">{{ formatearBs(resumenCierre.monto_esperado) }}</p>
        </div>
        <div
          class="p-4"
          :class="
            Number(resumenCierre.diferencia) === 0
              ? 'bg-exito-fondo text-exito'
              : Number(resumenCierre.diferencia) > 0
                ? 'bg-advertencia-fondo text-advertencia'
                : 'bg-alerta-fondo text-alerta'
          "
        >
          <p class="font-mono text-[0.625rem] uppercase tracking-wider">
            Diferencia (Decl: {{ formatearBs(resumenCierre.monto_final_declarado) }})
          </p>
          <p class="mt-1 font-mono text-base font-semibold">{{ formatearBs(resumenCierre.diferencia) }}</p>
        </div>
      </div>

      <div class="mt-5">
        <h3 class="font-mono text-[0.6875rem] uppercase tracking-[0.1em] text-mist">
          Desglose por método de pago
        </h3>
        <div
          v-if="resumenCierre.desglose_por_metodo && Object.keys(resumenCierre.desglose_por_metodo).length > 0"
          class="mt-2.5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4"
        >
          <div
            v-for="(totales, metodo) in resumenCierre.desglose_por_metodo"
            :key="metodo"
            class="rounded-[2px] border border-borde bg-papel p-3.5"
          >
            <p class="font-mono text-xs font-semibold uppercase tracking-wider text-espresso">
              {{ etiquetaMetodoPago(metodo) }}
            </p>
            <dl class="mt-2 space-y-1 text-xs">
              <div class="flex justify-between">
                <dt class="text-mist">Ingresos</dt>
                <dd class="font-mono font-semibold text-exito">{{ formatearBs(totales.ingresos) }}</dd>
              </div>
              <div class="flex justify-between">
                <dt class="text-mist">Egresos</dt>
                <dd class="font-mono font-semibold text-alerta">{{ formatearBs(totales.egresos) }}</dd>
              </div>
              <div class="flex justify-between border-t border-borde pt-1">
                <dt class="font-semibold text-espresso">Neto</dt>
                <dd class="font-mono font-semibold text-espresso">{{ formatearBs(totales.neto) }}</dd>
              </div>
            </dl>
          </div>
        </div>
        <p v-else class="mt-2 text-xs text-mist">No se registraron movimientos en esta caja.</p>
      </div>
    </section>

    <!-- Apertura de caja -->
    <section
      v-if="!cajaStore.tieneCajaAbierta"
      class="panel-editorial no-print mx-auto max-w-lg p-6"
    >
      <div class="flex items-center gap-2.5 border-b border-borde pb-4">
        <Wallet class="h-5 w-5 text-midnight" :stroke-width="1.75" aria-hidden="true" />
        <div>
          <h2 class="font-serif text-2xl font-semibold text-espresso">Abrir nueva caja</h2>
          <p class="text-xs text-mist">
            Ingresa el efectivo inicial disponible en el cajón para comenzar tu turno.
          </p>
        </div>
      </div>

      <form class="mt-5 space-y-4" @submit.prevent="abrirCaja">
        <div>
          <label for="monto-inicial" class="label-editorial">
            Monto inicial en efectivo (Bs)
          </label>
          <input
            id="monto-inicial"
            v-model="montoInicialInput"
            type="number"
            step="0.01"
            min="0"
            required
            class="input-editorial py-2.5 font-mono text-base font-semibold"
          />
        </div>

        <div
          v-if="requiereMotivoApertura"
          class="space-y-2.5 rounded-[2px] border border-advertencia-borde bg-advertencia-fondo/70 p-3.5"
        >
          <div class="flex items-start gap-2 text-xs text-advertencia">
            <AlertTriangle class="mt-0.5 h-4 w-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
            <div>
              <p class="font-semibold">Apertura fuera de turno (±{{ TOLERANCIA_TURNO_MIN }} min)</p>
              <p class="mt-0.5 text-espresso/85">
                No tienes un turno activo en este horario. Puedes abrir la caja, pero debes indicar el motivo para gerencia.
              </p>
              <p v-if="turnosDeHoy.length > 0" class="mt-1 font-mono text-[0.6875rem] text-mist">
                Turnos de hoy:
                {{
                  turnosDeHoy
                    .map((t) => `${normalizarHoraHM(t.hora_inicio)}–${normalizarHoraHM(t.hora_fin)}`)
                    .join(', ')
                }}
              </p>
            </div>
          </div>

          <div class="flex flex-wrap gap-1.5">
            <button
              v-for="opcion in MOTIVOS_RAPIDOS_TURNO"
              :key="opcion"
              type="button"
              class="rounded-[2px] border border-advertencia-borde bg-superficie px-2 py-0.5 text-[0.6875rem] font-medium text-espresso transition-colors hover:bg-papel-alt"
              @click="observacionAperturaInput = opcion"
            >
              {{ opcion }}
            </button>
          </div>

          <div>
            <div class="flex items-center justify-between gap-2">
              <label for="motivo-apertura" class="label-editorial text-espresso">
                Motivo de apertura
              </label>
              <span class="font-mono text-[0.6875rem] text-mist">
                {{ observacionAperturaInput.length }}/255
              </span>
            </div>
            <textarea
              id="motivo-apertura"
              ref="inputMotivoRef"
              v-model="observacionAperturaInput"
              rows="2"
              minlength="5"
              maxlength="255"
              required
              placeholder="Ej. Reemplazo por ausencia de compañero..."
              class="input-editorial text-xs"
            ></textarea>
          </div>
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
      <div
        v-if="cajaStore.cajaActual.fuera_de_turno"
        class="alerta-aviso no-print text-xs"
      >
        <AlertTriangle class="h-4 w-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
        <span>
          <strong class="font-semibold">Apertura fuera de turno.</strong>
          Motivo registrado: {{ cajaStore.cajaActual.observacion_apertura || 'Sin detalle' }}
        </span>
      </div>

      <div class="no-print grid divide-y divide-borde border border-borde bg-superficie sm:grid-cols-2 sm:divide-x sm:divide-y-0 lg:grid-cols-4">
        <div class="p-4">
          <p class="font-mono text-[0.625rem] uppercase tracking-[0.1em] text-mist">Caja activa</p>
          <p class="mt-1 font-mono text-2xl font-semibold text-espresso">#{{ cajaStore.cajaActual.id }}</p>
          <p class="mt-1 font-mono text-[0.6875rem] text-mist">
            {{ formatearFechaHora(cajaStore.cajaActual.fecha_apertura) }}
          </p>
        </div>

        <div class="p-4">
          <p class="font-mono text-[0.625rem] uppercase tracking-[0.1em] text-mist">Monto inicial</p>
          <p class="mt-1 font-mono text-2xl font-semibold text-espresso">
            {{ formatearBs(cajaStore.cajaActual.monto_inicial) }}
          </p>
          <p class="mt-1 text-xs text-mist">Base de apertura</p>
        </div>

        <div class="bg-exito-fondo/55 p-4">
          <p class="font-mono text-[0.625rem] uppercase tracking-[0.1em] text-exito">Efectivo estimado</p>
          <p class="mt-1 font-mono text-2xl font-semibold text-exito">
            {{ formatearBs(resumenVivo.efectivoEsperadoEstimado) }}
          </p>
          <p class="mt-1 font-mono text-[0.6875rem] text-exito">
            +{{ formatearBs(resumenVivo.ingresosEfectivo) }} / -{{ formatearBs(resumenVivo.egresosEfectivo) }}
          </p>
        </div>

        <div class="p-4">
          <p class="font-mono text-[0.625rem] uppercase tracking-[0.1em] text-mist">Movimientos</p>
          <p class="mt-1 font-mono text-2xl font-semibold text-midnight">{{ movimientos.length }}</p>
          <p class="mt-1 font-mono text-[0.6875rem] text-mist">
            Ingresos: {{ formatearBs(resumenVivo.ingresosTotales) }}
          </p>
        </div>
      </div>

      <div class="no-print grid gap-6 lg:grid-cols-2">
        <!-- Registrar movimiento manual -->
        <section class="panel-editorial p-5">
          <div class="flex items-center gap-2 border-b border-borde pb-3">
            <PlusCircle class="h-4 w-4 text-midnight" :stroke-width="1.75" aria-hidden="true" />
            <h2 class="font-serif text-xl font-semibold text-espresso">Registrar egreso o ajuste manual</h2>
          </div>
          <p class="mt-2 text-xs text-mist">
            Registra salidas de efectivo (egresos) o ajustes positivos sobre la caja abierta.
          </p>

          <form class="mt-4 space-y-3.5" @submit.prevent="registrarMovimiento">
            <div class="grid gap-3 sm:grid-cols-2">
              <div>
                <label for="mov-tipo" class="label-editorial">Tipo de movimiento</label>
                <select id="mov-tipo" v-model="formMovimiento.tipo_movimiento" class="input-editorial">
                  <option value="egreso">Egreso (salida)</option>
                  <option value="ajuste">Ajuste (ingreso manual)</option>
                </select>
              </div>

              <div>
                <label for="mov-metodo" class="label-editorial">Método de pago</label>
                <select id="mov-metodo" v-model="formMovimiento.metodo_pago" class="input-editorial">
                  <option v-for="m in METODOS_PAGO" :key="m.value" :value="m.value">
                    {{ m.label }}
                  </option>
                </select>
              </div>
            </div>

            <div>
              <label for="mov-monto" class="label-editorial">Monto (Bs)</label>
              <input
                id="mov-monto"
                v-model="formMovimiento.monto"
                type="number"
                step="0.01"
                min="0.01"
                required
                placeholder="0.00"
                class="input-editorial font-mono"
              />
            </div>

            <div>
              <label for="mov-desc" class="label-editorial">Descripción</label>
              <input
                id="mov-desc"
                v-model="formMovimiento.descripcion"
                type="text"
                maxlength="255"
                placeholder="Ej. Compra de material o ajuste de cambio"
                class="input-editorial"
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
        <section class="flex flex-col justify-between rounded-[2px] border border-alerta-borde bg-superficie p-5">
          <div>
            <div class="flex items-center gap-2 border-b border-alerta-borde/60 pb-3">
              <Lock class="h-4 w-4 text-alerta" :stroke-width="1.75" aria-hidden="true" />
              <h2 class="font-serif text-xl font-semibold text-espresso">Cerrar caja (Arqueo)</h2>
            </div>
            <p class="mt-2 text-xs text-mist">
              Cuenta el efectivo físico en el cajón e ingrésalo abajo para calcular la diferencia y el desglose completo por método de pago.
            </p>

            <div class="mt-4 flex items-center justify-between border border-borde bg-papel px-3.5 py-2.5 text-xs">
              <span class="text-mist">Efectivo esperado estimado</span>
              <strong class="font-mono text-sm font-semibold text-espresso">
                {{ formatearBs(resumenVivo.efectivoEsperadoEstimado) }}
              </strong>
            </div>
          </div>

          <form class="mt-4 space-y-3.5" @submit.prevent="abrirConfirmacionCierre">
            <div>
              <label for="monto-final-declarado" class="label-editorial">
                Monto final declarado en efectivo (Bs)
              </label>
              <input
                id="monto-final-declarado"
                v-model="montoFinalDeclaradoInput"
                type="number"
                step="0.01"
                min="0"
                required
                class="input-editorial py-2.5 font-mono text-base font-semibold focus:border-alerta"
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
      <section class="panel-editorial no-print overflow-hidden">
        <div class="flex items-center justify-between border-b border-borde px-5 py-3.5">
          <h2 id="tabla-movimientos-titulo" class="font-serif text-xl font-semibold text-espresso">
            Movimientos de la caja <span class="font-mono text-base">#{{ cajaStore.cajaActual.id }}</span>
          </h2>
          <span class="font-mono text-xs text-mist">{{ movimientos.length }} registros</span>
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
                <td colspan="6" class="py-6 text-center font-mono text-xs text-mist">Cargando movimientos...</td>
              </tr>
              <tr v-else-if="movimientos.length === 0">
                <td colspan="6" class="py-6 text-center text-sm text-mist">
                  Aún no hay movimientos registrados en esta caja.
                </td>
              </tr>
              <tr v-for="mov in movimientos" :key="mov.id">
                <td class="whitespace-nowrap font-mono text-xs text-mist">
                  {{ formatearFechaHora(mov.created_at) }}
                </td>
                <td class="whitespace-nowrap">
                  <span
                    class="rounded-[2px] border px-2 py-0.5 font-mono text-[0.625rem] font-semibold uppercase"
                    :class="
                      mov.tipo_movimiento === 'ingreso'
                        ? 'border-exito-borde bg-exito-fondo text-exito'
                        : 'border-alerta-borde bg-alerta-fondo text-alerta'
                    "
                  >
                    {{ mov.tipo_movimiento }}
                  </span>
                </td>
                <td class="whitespace-nowrap text-xs font-medium text-espresso">
                  {{ etiquetaOrigenMovimiento(mov.origen_tipo) }}
                  <span v-if="mov.origen_id" class="font-mono text-mist">#{{ mov.origen_id }}</span>
                </td>
                <td class="whitespace-nowrap text-xs text-mist">
                  {{ etiquetaMetodoPago(mov.metodo_pago) }}
                </td>
                <td class="text-xs text-espresso/80">{{ mov.descripcion || '—' }}</td>
                <td
                  class="whitespace-nowrap text-right font-mono text-xs font-semibold"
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
      <h2 id="dialog-cerrar-titulo" class="font-serif text-2xl font-semibold text-espresso">
        ¿Confirmar cierre de caja?
      </h2>
      <p class="mt-2 text-sm text-mist">
        Se cerrará la caja <span class="font-mono text-espresso">#{{ cajaStore.cajaActual?.id }}</span> con un efectivo declarado de
        <strong class="font-mono font-semibold text-espresso">{{ formatearBs(montoFinalDeclaradoInput) }}</strong>.
        Una vez cerrada no podrás registrar más ventas ni movimientos en ella.
      </p>
      <div class="mt-6 flex justify-end gap-2 border-t border-borde pt-4">
        <button type="button" autofocus class="btn-secundario" @click="cancelarCierre">
          Cancelar
        </button>
        <button type="button" class="btn-peligro" @click="confirmarCerrarCaja">
          Sí, cerrar caja
        </button>
      </div>
    </dialog>
  </div>
</template>
