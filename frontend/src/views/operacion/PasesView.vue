<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { RouterLink } from 'vue-router'
import {
  AlertCircle,
  Ban,
  CheckCircle2,
  PauseCircle,
  Printer,
  QrCode,
  RefreshCw,
  ShieldCheck,
  Ticket,
  XCircle,
} from 'lucide-vue-next'
import { useAuthStore } from '../../stores/authStore'
import { useCajaStore } from '../../stores/cajaStore'
import api, { extraerMensajeError } from '../../services/api'
import { abrirDialogo, cerrarDialogo, manejarCancelDialogo, manejarClickBackdrop } from '../../utils/dialog'
import {
  METODOS_PAGO,
  TARIFAS_SALA,
  aCentavos,
  claseEstadoPase,
  deCentavos,
  etiquetaTipoPase,
  formatearBs,
  formatearFechaHora,
} from '../../utils/format'

const authStore = useAuthStore()
const cajaStore = useCajaStore()

const pases = ref([])
const cargandoPases = ref(false)
const filtrosLista = reactive({
  estado: '',
  tipo: '',
})

const formEmision = reactive({
  tipo: 'por_hora',
  minutos_totales: 60,
  nombre_visitante: '',
  usuario_id: '',
  metodo_pago: 'efectivo',
})
const emitiendo = ref(false)

const codigoConsulta = ref('')
const paseActual = ref(null)
const resultadoValidacion = ref(null)
const procesandoAccion = ref(false)
const dialogCancelarRef = ref(null)

const errorGeneral = ref('')
const mensajeExito = ref('')

const tarifaEstimada = computed(() => {
  if (formEmision.tipo === 'por_hora') {
    const mins = Math.max(1, Number(formEmision.minutos_totales || 60))
    const horas = Math.ceil(mins / 60)
    return deCentavos(aCentavos(TARIFAS_SALA.por_hora.precio) * horas).toFixed(2)
  }
  return TARIFAS_SALA[formEmision.tipo]?.precio ?? '0.00'
})

async function cargarPases() {
  cargandoPases.value = true
  try {
    const params = {}
    if (filtrosLista.estado) params.estado = filtrosLista.estado
    if (filtrosLista.tipo) params.tipo = filtrosLista.tipo
    const { data } = await api.get('/pases', { params })
    pases.value = Array.isArray(data) ? data : []
  } catch (err) {
    errorGeneral.value = extraerMensajeError(err, 'No se pudo cargar el listado de pases.')
  } finally {
    cargandoPases.value = false
  }
}

async function emitirPase() {
  if (!cajaStore.tieneCajaAbierta) return
  errorGeneral.value = ''
  mensajeExito.value = ''
  emitiendo.value = true

  try {
    const payload = {
      tipo: formEmision.tipo,
      metodo_pago: formEmision.metodo_pago,
      nombre_visitante: formEmision.nombre_visitante.trim() || null,
      usuario_id: formEmision.usuario_id ? Number(formEmision.usuario_id) : null,
      minutos_totales: formEmision.tipo === 'por_hora' ? Number(formEmision.minutos_totales) : null,
    }

    const { data } = await api.post('/pases', payload)
    mensajeExito.value = `Pase ${data.codigo} emitido (${etiquetaTipoPase(data.tipo)}) por ${formatearBs(data.tarifa)}.`
    paseActual.value = data
    codigoConsulta.value = data.codigo
    resultadoValidacion.value = null
    formEmision.nombre_visitante = ''
    formEmision.usuario_id = ''
    await cargarPases()
  } catch (err) {
    errorGeneral.value = extraerMensajeError(err, 'No se pudo emitir el pase de lectura.')
  } finally {
    emitiendo.value = false
  }
}

async function consultarPase(codigoOverride = null) {
  const codigo = (codigoOverride ?? codigoConsulta.value).trim().toUpperCase()
  if (!codigo) return

  codigoConsulta.value = codigo
  errorGeneral.value = ''
  resultadoValidacion.value = null
  procesandoAccion.value = true

  try {
    const { data } = await api.get(`/pases/${encodeURIComponent(codigo)}`)
    paseActual.value = data
  } catch (err) {
    paseActual.value = null
    errorGeneral.value = extraerMensajeError(err, `No se encontró el pase ${codigo}.`)
  } finally {
    procesandoAccion.value = false
  }
}

async function validarIngreso() {
  if (!paseActual.value?.codigo) return
  errorGeneral.value = ''
  mensajeExito.value = ''
  procesandoAccion.value = true

  try {
    const { data } = await api.post(`/pases/${encodeURIComponent(paseActual.value.codigo)}/validar-ingreso`)
    resultadoValidacion.value = data
    if (data.pase) {
      paseActual.value = data.pase
    }
    await cargarPases()
  } catch (err) {
    errorGeneral.value = extraerMensajeError(err, 'No se pudo validar el ingreso.')
  } finally {
    procesandoAccion.value = false
  }
}

async function pausarPase() {
  if (!paseActual.value?.codigo) return
  errorGeneral.value = ''
  mensajeExito.value = ''
  resultadoValidacion.value = null
  procesandoAccion.value = true

  try {
    const { data } = await api.post(`/pases/${encodeURIComponent(paseActual.value.codigo)}/pausar`)
    paseActual.value = data
    mensajeExito.value = `Pase ${data.codigo} actualizado a estado "${data.estado}".`
    await cargarPases()
  } catch (err) {
    errorGeneral.value = extraerMensajeError(err, 'No se pudo pausar el pase.')
  } finally {
    procesandoAccion.value = false
  }
}

function abrirConfirmacionCancelar() {
  if (!paseActual.value?.codigo || !authStore.esGerente) return
  abrirDialogo(dialogCancelarRef.value)
}

function cerrarConfirmacionCancelar() {
  cerrarDialogo(dialogCancelarRef.value)
}

async function cancelarPase() {
  if (!paseActual.value?.codigo || !authStore.esGerente) return
  await cerrarDialogo(dialogCancelarRef.value)
  errorGeneral.value = ''
  mensajeExito.value = ''
  resultadoValidacion.value = null
  procesandoAccion.value = true

  try {
    const { data } = await api.post(`/pases/${encodeURIComponent(paseActual.value.codigo)}/cancelar`)
    paseActual.value = data
    mensajeExito.value = `Pase ${data.codigo} cancelado.`
    await cargarPases()
  } catch (err) {
    errorGeneral.value = extraerMensajeError(err, 'No se pudo cancelar el pase.')
  } finally {
    procesandoAccion.value = false
  }
}

function imprimirPase() {
  window.print()
}

onMounted(() => {
  if (!cajaStore.inicializada) {
    cajaStore.cargarCajaActual()
  }
  cargarPases()
})
</script>

<template>
  <div class="space-y-6">
    <header class="no-print flex flex-wrap items-end justify-between gap-4 border-b border-borde pb-4">
      <div>
        <p class="font-mono text-[0.6875rem] uppercase tracking-[0.12em] text-mist">
          Sala de lectura
        </p>
        <h1 class="mt-1 font-serif text-3xl font-semibold tracking-tight text-espresso">
          Pases de Sala de Lectura
        </h1>
        <p class="mt-1 text-sm text-mist">
          Emisión de pases, control de ingreso, pausa temporal y gestión de vigencias.
        </p>
      </div>

      <div class="flex flex-wrap gap-2">
        <span
          v-for="(info, clave) in TARIFAS_SALA"
          :key="clave"
          class="rounded-[2px] border border-borde-fuerte bg-superficie px-3 py-1.5 font-mono text-xs text-espresso"
        >
          {{ info.label }}: <strong class="text-midnight">{{ formatearBs(info.precio) }}</strong>
        </span>
      </div>
    </header>

    <div v-if="errorGeneral" role="alert" class="alerta-error no-print">
      <AlertCircle class="h-4 w-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
      <span>{{ errorGeneral }}</span>
    </div>

    <div v-if="mensajeExito" role="status" class="alerta-exito no-print">
      <CheckCircle2 class="h-4 w-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
      <span>{{ mensajeExito }}</span>
    </div>

    <div class="grid gap-6 lg:grid-cols-12">
      <!-- Emitir pase -->
      <section class="panel-editorial no-print p-5 lg:col-span-5">
        <div class="flex items-center gap-2 border-b border-borde pb-3">
          <Ticket class="h-4 w-4 text-leather" :stroke-width="1.75" aria-hidden="true" />
          <h2 class="font-serif text-xl font-semibold text-espresso">Emitir nuevo pase</h2>
        </div>

        <div
          v-if="!cajaStore.tieneCajaAbierta"
          class="alerta-aviso mt-3 py-2 text-xs"
        >
          <span>Requiere caja abierta para cobrar y emitir pases.</span>
          <RouterLink to="/caja" class="font-semibold underline">Abrir caja</RouterLink>
        </div>

        <form class="mt-4 space-y-4" @submit.prevent="emitirPase">
          <fieldset>
            <legend class="label-editorial mb-2">Modalidad de pase</legend>
            <div class="space-y-2">
              <label
                v-for="(info, clave) in TARIFAS_SALA"
                :key="clave"
                class="flex cursor-pointer items-center justify-between rounded-[2px] border px-3.5 py-2.5 text-sm transition-colors"
                :class="
                  formEmision.tipo === clave
                    ? 'border-midnight bg-papel-alt/70 text-espresso'
                    : 'border-borde bg-superficie hover:bg-papel'
                "
              >
                <span class="flex items-center gap-2.5">
                  <input
                    v-model="formEmision.tipo"
                    type="radio"
                    name="tipo_pase"
                    :value="clave"
                  />
                  <span>
                    <span class="block text-sm font-semibold text-espresso">{{ info.label }}</span>
                    <span class="block text-[0.6875rem] text-mist">{{ info.detalleCorto }}</span>
                  </span>
                </span>
                <span class="font-mono text-sm font-semibold text-midnight">{{ formatearBs(info.precio) }}</span>
              </label>
            </div>
          </fieldset>

          <div v-if="formEmision.tipo === 'por_hora'">
            <label for="pase-minutos" class="label-editorial">Duración contratada (minutos)</label>
            <div class="mb-2 flex flex-wrap gap-1.5">
              <button
                v-for="m in [60, 120, 180, 240]"
                :key="m"
                type="button"
                class="rounded-[4px] border px-2.5 py-1 font-mono text-xs font-medium transition-colors"
                :class="
                  Number(formEmision.minutos_totales) === m
                    ? 'border-midnight bg-midnight text-superficie'
                    : 'border-borde-fuerte bg-papel text-espresso hover:bg-papel-alt'
                "
                @click="formEmision.minutos_totales = m"
              >
                {{ m / 60 }}h ({{ m }}m)
              </button>
            </div>
            <input
              id="pase-minutos"
              v-model="formEmision.minutos_totales"
              type="number"
              min="1"
              max="1440"
              required
              class="input-editorial font-mono"
            />
          </div>

          <div class="grid gap-3 sm:grid-cols-2">
            <div>
              <label for="pase-visitante" class="label-editorial">Nombre del visitante</label>
              <input
                id="pase-visitante"
                v-model="formEmision.nombre_visitante"
                type="text"
                maxlength="120"
                placeholder="Ej. Valeria Rojas"
                class="input-editorial"
              />
            </div>

            <div>
              <label for="pase-usuario-id" class="label-editorial">ID Usuario (opcional)</label>
              <input
                id="pase-usuario-id"
                v-model="formEmision.usuario_id"
                type="number"
                min="1"
                placeholder="Ej. 4"
                class="input-editorial font-mono"
              />
            </div>
          </div>

          <div>
            <label for="pase-metodo" class="label-editorial">Método de pago</label>
            <select id="pase-metodo" v-model="formEmision.metodo_pago" class="input-editorial">
              <option v-for="m in METODOS_PAGO" :key="m.value" :value="m.value">
                {{ m.label }}
              </option>
            </select>
          </div>

          <div class="flex items-center justify-between border border-borde bg-papel px-3.5 py-2.5 text-sm">
            <span class="text-xs font-medium text-mist">Tarifa a cobrar</span>
            <span class="font-mono text-lg font-semibold text-midnight">{{ formatearBs(tarifaEstimada) }}</span>
          </div>

          <button
            type="submit"
            :disabled="!cajaStore.tieneCajaAbierta || emitiendo"
            class="btn-primario w-full py-2.5"
          >
            {{ emitiendo ? 'Emitiendo pase...' : 'Emitir pase y registrar cobro' }}
          </button>
        </form>
      </section>

      <!-- Panel de validación por código -->
      <section class="panel-editorial p-5 lg:col-span-7">
        <div class="no-print flex items-center gap-2 border-b border-borde pb-3">
          <QrCode class="h-4 w-4 text-midnight" :stroke-width="1.75" aria-hidden="true" />
          <h2 class="font-serif text-xl font-semibold text-espresso">Control de acceso por código</h2>
        </div>
        <p class="no-print mt-2 text-xs text-mist">
          Escanea o ingresa un código de pase (<span class="font-mono text-espresso">PL-...</span>) para validar ingreso, pausar salida temporal o cancelar.
        </p>

        <div role="search" aria-label="Consultar código de pase" class="no-print mt-4">
          <form class="flex flex-wrap gap-2" @submit.prevent="consultarPase()">
            <label for="pase-codigo-consulta" class="sr-only">Código de pase</label>
            <input
              id="pase-codigo-consulta"
              v-model="codigoConsulta"
              type="text"
              placeholder="Ej. PL-A1B2C3D4"
              class="input-editorial flex-1 font-mono uppercase"
            />
            <button
              type="submit"
              :disabled="!codigoConsulta.trim() || procesandoAccion"
              class="btn-primario"
            >
              <QrCode class="h-4 w-4 text-parchment" :stroke-width="1.75" aria-hidden="true" />
              <span>Consultar</span>
            </button>
          </form>
        </div>

        <div
          v-if="resultadoValidacion"
          role="status"
          class="no-print mt-4 flex items-start gap-2.5 rounded-[2px] border px-4 py-3 text-sm"
          :class="
            resultadoValidacion.permitido
              ? 'border-exito-borde bg-exito-fondo text-exito'
              : 'border-alerta-borde bg-alerta-fondo text-alerta'
          "
        >
          <CheckCircle2 v-if="resultadoValidacion.permitido" class="mt-0.5 h-5 w-5 shrink-0" :stroke-width="1.75" aria-hidden="true" />
          <XCircle v-else class="mt-0.5 h-5 w-5 shrink-0" :stroke-width="1.75" aria-hidden="true" />
          <div>
            <p class="font-mono text-xs font-semibold tracking-wider">
              {{ resultadoValidacion.permitido ? 'ACCESO PERMITIDO' : 'ACCESO DENEGADO' }}
            </p>
            <p class="mt-0.5 text-xs sm:text-sm">{{ resultadoValidacion.mensaje }}</p>
          </div>
        </div>

        <div v-if="paseActual" class="print-area mt-4 space-y-4 rounded-[2px] border border-borde bg-papel p-4">
          <div class="flex flex-wrap items-start justify-between gap-3 border-b border-borde pb-3">
            <div>
              <p class="font-mono text-[0.625rem] uppercase tracking-[0.12em] text-mist">
                Biblioteca Patolandia · Pase de Sala
              </p>
              <p class="mt-1 font-mono text-xl font-semibold text-espresso">{{ paseActual.codigo }}</p>
              <p class="text-xs text-mist">
                {{ paseActual.usuario?.nombre || paseActual.nombre_visitante || 'Visitante sin nombre' }}
              </p>
            </div>
            <div class="flex items-center gap-2">
              <span
                class="rounded-[2px] border px-2.5 py-1 font-mono text-[0.6875rem] font-semibold uppercase"
                :class="claseEstadoPase(paseActual.estado)"
              >
                {{ paseActual.estado }}
              </span>
              <button type="button" class="btn-secundario no-print px-2.5 py-1 text-xs" @click="imprimirPase">
                <Printer class="h-3.5 w-3.5 text-mist" :stroke-width="1.75" aria-hidden="true" />
                <span>Imprimir</span>
              </button>
            </div>
          </div>

          <dl class="grid gap-2.5 text-xs sm:grid-cols-2 lg:grid-cols-3">
            <div class="border border-borde bg-superficie p-3">
              <dt class="font-mono text-[0.625rem] uppercase tracking-wider text-mist">Tipo / Tarifa</dt>
              <dd class="mt-1 font-mono font-semibold text-espresso">
                {{ etiquetaTipoPase(paseActual.tipo) }} · {{ formatearBs(paseActual.tarifa) }}
              </dd>
            </div>
            <div class="border border-borde bg-superficie p-3">
              <dt class="font-mono text-[0.625rem] uppercase tracking-wider text-mist">Inicio vigencia</dt>
              <dd class="mt-1 font-mono font-medium text-espresso">
                {{ formatearFechaHora(paseActual.fecha_inicio_vigencia) }}
              </dd>
            </div>
            <div class="border border-borde bg-superficie p-3">
              <dt class="font-mono text-[0.625rem] uppercase tracking-wider text-mist">Fin vigencia</dt>
              <dd class="mt-1 font-mono font-medium text-espresso">
                {{ formatearFechaHora(paseActual.fecha_fin_vigencia) }}
              </dd>
            </div>
            <div v-if="paseActual.tipo === 'por_hora'" class="border border-borde bg-superficie p-3">
              <dt class="font-mono text-[0.625rem] uppercase tracking-wider text-mist">Tiempo consumido</dt>
              <dd class="mt-1 font-mono font-semibold text-leather">
                {{ paseActual.minutos_consumidos }} / {{ paseActual.minutos_totales }} min
              </dd>
            </div>
            <div class="border border-borde bg-superficie p-3">
              <dt class="font-mono text-[0.625rem] uppercase tracking-wider text-mist">Última entrada</dt>
              <dd class="mt-1 font-mono font-medium text-espresso">
                {{ formatearFechaHora(paseActual.ultima_entrada_at) }}
              </dd>
            </div>
          </dl>

          <div class="no-print flex flex-wrap gap-2 pt-1">
            <button
              type="button"
              :disabled="procesandoAccion"
              class="inline-flex items-center gap-1.5 rounded-[4px] bg-exito px-4 py-2 text-xs font-semibold text-superficie transition-colors hover:bg-midnight disabled:cursor-not-allowed disabled:opacity-45"
              @click="validarIngreso"
            >
              <ShieldCheck class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
              <span>Validar Ingreso</span>
            </button>

            <button
              v-if="paseActual.tipo === 'por_hora'"
              type="button"
              :disabled="procesandoAccion || paseActual.estado !== 'activo'"
              class="btn-lectura text-xs"
              @click="pausarPase"
            >
              <PauseCircle class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
              <span>Pausar salida</span>
            </button>

            <button
              v-if="authStore.esGerente"
              type="button"
              :disabled="procesandoAccion || ['cancelado', 'expirado'].includes(paseActual.estado)"
              class="btn-peligro text-xs"
              @click="abrirConfirmacionCancelar"
            >
              <Ban class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
              <span>Cancelar pase</span>
            </button>
          </div>
        </div>

        <div
          v-else
          class="no-print mt-4 border border-dashed border-borde-fuerte bg-papel p-8 text-center text-sm text-mist"
        >
          Consulta un código o selecciona un pase en la tabla inferior para operar su estado.
        </div>
      </section>
    </div>

    <!-- Tabla de pases emitidos -->
    <section class="panel-editorial no-print overflow-hidden">
      <div class="flex flex-wrap items-center justify-between gap-3 border-b border-borde px-5 py-3.5">
        <h2 id="tabla-pases-titulo" class="font-serif text-xl font-semibold text-espresso">Pases emitidos</h2>

        <div class="flex flex-wrap items-center gap-2">
          <select
            v-model="filtrosLista.tipo"
            aria-label="Filtrar por tipo de pase"
            class="input-editorial w-auto py-1.5 text-xs"
            @change="cargarPases"
          >
            <option value="">Todos los tipos</option>
            <option value="por_hora">Por hora</option>
            <option value="por_dia">Por día</option>
            <option value="mensual">Mensual</option>
          </select>

          <select
            v-model="filtrosLista.estado"
            aria-label="Filtrar por estado de pase"
            class="input-editorial w-auto py-1.5 text-xs"
            @change="cargarPases"
          >
            <option value="">Todos los estados</option>
            <option value="emitido">Emitido</option>
            <option value="activo">Activo</option>
            <option value="pausado">Pausado</option>
            <option value="cancelado">Cancelado</option>
            <option value="expirado">Expirado</option>
          </select>

          <button type="button" class="btn-secundario px-3 py-1.5 text-xs" @click="cargarPases">
            <RefreshCw class="h-3.5 w-3.5 text-mist" :stroke-width="1.75" aria-hidden="true" />
            <span>Refrescar</span>
          </button>
        </div>
      </div>

      <div tabindex="0" role="region" aria-labelledby="tabla-pases-titulo" class="tabla-wrapper">
        <table class="tabla-operativa">
          <thead>
            <tr>
              <th scope="col">Código</th>
              <th scope="col">Visitante / Usuario</th>
              <th scope="col">Tipo</th>
              <th scope="col" class="text-right">Tarifa</th>
              <th scope="col">Estado</th>
              <th scope="col">Consumo / Vigencia</th>
              <th scope="col" class="text-right">Acción</th>
            </tr>
          </thead>
          <tbody class="bg-superficie">
            <tr v-if="cargandoPases">
              <td colspan="7" class="py-6 text-center font-mono text-xs text-mist">Cargando pases...</td>
            </tr>
            <tr v-else-if="pases.length === 0">
              <td colspan="7" class="py-6 text-center text-sm text-mist">No hay pases registrados.</td>
            </tr>
            <tr v-for="pase in pases" :key="pase.id">
              <td class="whitespace-nowrap font-mono text-xs font-semibold text-midnight">
                {{ pase.codigo }}
              </td>
              <td class="text-xs text-espresso">
                {{ pase.usuario?.nombre || pase.nombre_visitante || 'Visitante' }}
              </td>
              <td class="whitespace-nowrap text-xs text-mist">
                {{ etiquetaTipoPase(pase.tipo) }}
              </td>
              <td class="whitespace-nowrap text-right font-mono text-xs font-semibold text-espresso">
                {{ formatearBs(pase.tarifa) }}
              </td>
              <td class="whitespace-nowrap">
                <span
                  class="rounded-[2px] border px-2 py-0.5 font-mono text-[0.625rem] font-semibold uppercase"
                  :class="claseEstadoPase(pase.estado)"
                >
                  {{ pase.estado }}
                </span>
              </td>
              <td class="whitespace-nowrap font-mono text-xs text-mist">
                <span v-if="pase.tipo === 'por_hora'">
                  {{ pase.minutos_consumidos }}/{{ pase.minutos_totales }}m ·
                </span>
                {{ formatearFechaHora(pase.fecha_fin_vigencia) }}
              </td>
              <td class="whitespace-nowrap text-right">
                <button
                  type="button"
                  class="btn-secundario px-2.5 py-1 text-xs"
                  @click="consultarPase(pase.codigo)"
                >
                  Gestionar
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <dialog
      ref="dialogCancelarRef"
      closedby="any"
      aria-labelledby="dialog-cancelar-pase-titulo"
      class="dialog-editorial no-print"
      style="--dialog-max-w: 28rem"
      @cancel="manejarCancelDialogo($event, dialogCancelarRef)"
      @click="manejarClickBackdrop($event, dialogCancelarRef)"
    >
      <h2 id="dialog-cancelar-pase-titulo" class="font-serif text-2xl font-semibold text-espresso">
        ¿Cancelar este pase de lectura?
      </h2>
      <p class="mt-2 text-sm text-mist">
        Se anulará definitivamente el pase
        <strong class="font-mono font-semibold text-espresso">{{ paseActual?.codigo }}</strong>
        ({{ paseActual?.usuario?.nombre || paseActual?.nombre_visitante || 'Visitante' }}).
        Esta acción no se puede deshacer y bloqueará cualquier ingreso futuro.
      </p>
      <div class="mt-6 flex justify-end gap-2 border-t border-borde pt-4">
        <button type="button" autofocus class="btn-secundario" @click="cerrarConfirmacionCancelar">
          Volver
        </button>
        <button type="button" class="btn-peligro" @click="cancelarPase">
          Sí, cancelar pase
        </button>
      </div>
    </dialog>
  </div>
</template>
