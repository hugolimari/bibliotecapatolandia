<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { RouterLink } from 'vue-router'
import {
  AlertCircle,
  Ban,
  CheckCircle2,
  PauseCircle,
  QrCode,
  RefreshCw,
  ShieldCheck,
  Ticket,
  XCircle,
} from 'lucide-vue-next'
import { useAuthStore } from '../../stores/authStore'
import { useCajaStore } from '../../stores/cajaStore'
import api, { extraerMensajeError } from '../../services/api'
import {
  METODOS_PAGO,
  TARIFAS_SALA,
  claseEstadoPase,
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

const errorGeneral = ref('')
const mensajeExito = ref('')

const tarifaEstimada = computed(() => {
  if (formEmision.tipo === 'por_hora') {
    const mins = Math.max(1, Number(formEmision.minutos_totales || 60))
    const horas = Math.ceil(mins / 60)
    return (10 * horas).toFixed(2)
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

async function cancelarPase() {
  if (!paseActual.value?.codigo || !authStore.esGerente) return
  errorGeneral.value = ''
  mensajeExito.value = ''
  resultadoValidacion.value = null
  procesandoAccion.value = true

  try {
    const { data } = await api.post(`/pases/${encodeURIComponent(paseActual.value.codigo)}/cancelar`)
    paseActual.value = data
    mensajeExito.value = `Pase ${data.codigo} cancelado administrativamente.`
    await cargarPases()
  } catch (err) {
    errorGeneral.value = extraerMensajeError(err, 'No se pudo cancelar el pase.')
  } finally {
    procesandoAccion.value = false
  }
}

onMounted(() => {
  cajaStore.cargarCajaActual()
  cargarPases()
})
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#E7E2D8] pb-4">
      <div>
        <h1 class="font-serif text-2xl font-semibold tracking-tight text-[#1C1917] sm:text-3xl">
          Pases de Sala de Lectura
        </h1>
        <p class="mt-1 text-sm text-[#57534E]">
          Emisión con tarifas fijas en servidor, control de ingreso, pausa temporal y cancelación.
        </p>
      </div>

      <div class="flex flex-wrap gap-2 text-xs">
        <span class="rounded-md border border-[#FDE68A] bg-[#FEF3C7] px-3 py-1.5 font-semibold text-[#B45309] tabular-nums">
          Por hora: Bs 10.00
        </span>
        <span class="rounded-md border border-[#FDE68A] bg-[#FEF3C7] px-3 py-1.5 font-semibold text-[#B45309] tabular-nums">
          Por día: Bs 35.00
        </span>
        <span class="rounded-md border border-[#FDE68A] bg-[#FEF3C7] px-3 py-1.5 font-semibold text-[#B45309] tabular-nums">
          Mensual: Bs 200.00
        </span>
      </div>
    </div>

    <div v-if="errorGeneral" role="alert" class="flex items-center gap-2 rounded-md border border-[#FECACA] bg-[#FEF2F2] px-4 py-3 text-sm text-[#991B1B]">
      <AlertCircle class="h-4 w-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
      <span>{{ errorGeneral }}</span>
    </div>

    <div v-if="mensajeExito" role="status" class="flex items-center gap-2 rounded-md border border-[#BBDEC8] bg-[#EEF6F1] px-4 py-3 text-sm text-[#166534]">
      <CheckCircle2 class="h-4 w-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
      <span>{{ mensajeExito }}</span>
    </div>

    <div class="grid gap-6 lg:grid-cols-12">
      <!-- Emitir pase -->
      <section class="rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-5 lg:col-span-5">
        <div class="flex items-center gap-2">
          <Ticket class="h-4 w-4 text-[#B45309]" :stroke-width="1.75" aria-hidden="true" />
          <h2 class="font-serif text-lg font-semibold text-[#1C1917]">Emitir nuevo pase</h2>
        </div>

        <div
          v-if="!cajaStore.tieneCajaAbierta"
          class="mt-3 rounded-md border border-[#FDE68A] bg-[#FEF3C7] p-3 text-xs text-[#1C1917]"
        >
          Requiere caja abierta para cobrar y emitir pases.
          <RouterLink to="/caja" class="ml-1 font-bold text-[#B45309] underline">Abrir caja</RouterLink>
        </div>

        <form class="mt-4 space-y-4" @submit.prevent="emitirPase">
          <fieldset>
            <legend class="mb-2 text-xs font-semibold uppercase tracking-wider text-[#57534E]">
              Tipo de pase y tarifa fija
            </legend>
            <div class="space-y-2">
              <label
                v-for="(info, clave) in TARIFAS_SALA"
                :key="clave"
                class="flex cursor-pointer items-center justify-between rounded-md border px-3.5 py-2.5 text-sm transition"
                :class="
                  formEmision.tipo === clave
                    ? 'border-[#1B4332] bg-[#EEF6F1] text-[#1C1917]'
                    : 'border-[#E7E2D8] bg-[#FFFFFF] hover:bg-[#F5F2EB]'
                "
              >
                <span class="flex items-center gap-2.5">
                  <input
                    v-model="formEmision.tipo"
                    type="radio"
                    name="tipo_pase"
                    :value="clave"
                    class="accent-[#1B4332]"
                  />
                  <span>
                    <span class="block font-semibold text-[#1C1917]">{{ info.label }}</span>
                    <span class="block text-[11px] text-[#57534E]">{{ info.descripcion }}</span>
                  </span>
                </span>
                <span class="font-bold text-[#1B4332] tabular-nums">{{ formatearBs(info.precio) }}</span>
              </label>
            </div>
          </fieldset>

          <div v-if="formEmision.tipo === 'por_hora'">
            <label for="pase-minutos" class="mb-1.5 block text-xs font-semibold text-[#1C1917]">
              Duración contratada (minutos)
            </label>
            <div class="flex flex-wrap gap-1.5 pb-2">
              <button
                v-for="m in [60, 120, 180, 240]"
                :key="m"
                type="button"
                class="rounded-md border px-2.5 py-1 text-xs font-medium tabular-nums transition"
                :class="
                  Number(formEmision.minutos_totales) === m
                    ? 'border-[#1B4332] bg-[#1B4332] text-white'
                    : 'border-[#E7E2D8] bg-[#FAF8F5] text-[#1C1917] hover:bg-[#F5F2EB]'
                "
                @click="formEmision.minutos_totales = m"
              >
                {{ m / 60 }} h ({{ m }} min)
              </button>
            </div>
            <input
              id="pase-minutos"
              v-model="formEmision.minutos_totales"
              type="number"
              min="1"
              required
              class="w-full rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1C1917] tabular-nums focus:border-[#1B4332] focus:outline-none"
            />
          </div>

          <div class="grid gap-3 sm:grid-cols-2">
            <div>
              <label for="pase-visitante" class="mb-1 block text-xs font-semibold text-[#1C1917]">
                Nombre del visitante
              </label>
              <input
                id="pase-visitante"
                v-model="formEmision.nombre_visitante"
                type="text"
                maxlength="120"
                placeholder="Ej. Valeria Rojas"
                class="w-full rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1C1917] focus:border-[#1B4332] focus:outline-none"
              />
            </div>

            <div>
              <label for="pase-usuario-id" class="mb-1 block text-xs font-semibold text-[#1C1917]">
                ID Usuario (opcional)
              </label>
              <input
                id="pase-usuario-id"
                v-model="formEmision.usuario_id"
                type="number"
                min="1"
                placeholder="Ej. 4"
                class="w-full rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1C1917] tabular-nums focus:border-[#1B4332] focus:outline-none"
              />
            </div>
          </div>

          <div>
            <label for="pase-metodo" class="mb-1 block text-xs font-semibold text-[#1C1917]">
              Método de pago
            </label>
            <select
              id="pase-metodo"
              v-model="formEmision.metodo_pago"
              class="w-full rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1C1917] focus:border-[#1B4332] focus:outline-none"
            >
              <option v-for="m in METODOS_PAGO" :key="m.value" :value="m.value">
                {{ m.label }}
              </option>
            </select>
          </div>

          <div class="flex items-center justify-between rounded-md border border-[#E7E2D8] bg-[#FAF8F5] px-3.5 py-2.5 text-sm">
            <span class="font-medium text-[#57534E]">Tarifa calculada en servidor:</span>
            <span class="font-serif text-lg font-semibold text-[#1B4332] tabular-nums">{{ formatearBs(tarifaEstimada) }}</span>
          </div>

          <button
            type="submit"
            :disabled="!cajaStore.tieneCajaAbierta || emitiendo"
            class="w-full rounded-md bg-[#1B4332] px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-[#143326] disabled:cursor-not-allowed disabled:bg-[#E7E2D8] disabled:text-[#57534E]"
          >
            {{ emitiendo ? 'Emitiendo pase...' : 'Emitir pase y registrar cobro' }}
          </button>
        </form>
      </section>

      <!-- Panel de validación por código -->
      <section class="rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-5 lg:col-span-7">
        <div class="flex items-center gap-2">
          <QrCode class="h-4 w-4 text-[#1B4332]" :stroke-width="1.75" aria-hidden="true" />
          <h2 class="font-serif text-lg font-semibold text-[#1C1917]">Validación y control de acceso por código</h2>
        </div>
        <p class="mt-0.5 text-xs text-[#57534E]">
          Escanea o ingresa un código de pase (<code class="rounded bg-[#F5F2EB] px-1 font-mono text-[#1C1917]">PL-...</code>) para validar ingreso, pausar salida temporal o cancelar.
        </p>

        <div role="search" aria-label="Consultar código de pase" class="mt-4">
          <form class="flex flex-wrap gap-2" @submit.prevent="consultarPase()">
            <label for="pase-codigo-consulta" class="sr-only">Código de pase</label>
            <input
              id="pase-codigo-consulta"
              v-model="codigoConsulta"
              type="text"
              placeholder="Ej. PL-A1B2C3D4"
              class="flex-1 rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3.5 py-2 font-mono text-sm uppercase text-[#1C1917] tabular-nums focus:border-[#1B4332] focus:outline-none"
            />
            <button
              type="submit"
              :disabled="!codigoConsulta.trim() || procesandoAccion"
              class="inline-flex items-center gap-1.5 rounded-md bg-[#1B4332] px-4 py-2 text-sm font-semibold text-white transition hover:bg-[#143326] disabled:opacity-50"
            >
              <QrCode class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
              <span>Consultar código</span>
            </button>
          </form>
        </div>

        <div
          v-if="resultadoValidacion"
          role="status"
          class="mt-4 flex items-start gap-2.5 rounded-md border px-4 py-3 text-sm"
          :class="
            resultadoValidacion.permitido
              ? 'border-[#BBDEC8] bg-[#EEF6F1] text-[#166534]'
              : 'border-[#FECACA] bg-[#FEF2F2] text-[#991B1B]'
          "
        >
          <CheckCircle2 v-if="resultadoValidacion.permitido" class="mt-0.5 h-5 w-5 shrink-0" :stroke-width="1.75" aria-hidden="true" />
          <XCircle v-else class="mt-0.5 h-5 w-5 shrink-0" :stroke-width="1.75" aria-hidden="true" />
          <div>
            <p class="font-bold tracking-wide">
              {{ resultadoValidacion.permitido ? 'ACCESO PERMITIDO' : 'ACCESO DENEGADO' }}
            </p>
            <p class="text-xs sm:text-sm">{{ resultadoValidacion.mensaje }}</p>
          </div>
        </div>

        <div v-if="paseActual" class="mt-4 space-y-4 rounded-lg border border-[#E7E2D8] bg-[#FAF8F5] p-4">
          <div class="flex flex-wrap items-start justify-between gap-3 border-b border-[#E7E2D8] pb-3">
            <div>
              <p class="font-mono text-lg font-bold text-[#1C1917] tabular-nums">{{ paseActual.codigo }}</p>
              <p class="text-xs text-[#57534E]">
                {{ paseActual.usuario?.nombre || paseActual.nombre_visitante || 'Visitante sin nombre' }}
              </p>
            </div>
            <span
              class="rounded-md border px-2.5 py-1 text-xs font-semibold uppercase"
              :class="claseEstadoPase(paseActual.estado)"
            >
              {{ paseActual.estado }}
            </span>
          </div>

          <dl class="grid gap-3 text-xs sm:grid-cols-2 lg:grid-cols-3">
            <div class="rounded-md border border-[#E7E2D8] bg-[#FFFFFF] p-3">
              <dt class="text-[#57534E]">Tipo / Tarifa</dt>
              <dd class="mt-0.5 font-bold text-[#1C1917] tabular-nums">
                {{ etiquetaTipoPase(paseActual.tipo) }} · {{ formatearBs(paseActual.tarifa) }}
              </dd>
            </div>
            <div class="rounded-md border border-[#E7E2D8] bg-[#FFFFFF] p-3">
              <dt class="text-[#57534E]">Inicio vigencia</dt>
              <dd class="mt-0.5 font-semibold text-[#1C1917] tabular-nums">
                {{ formatearFechaHora(paseActual.fecha_inicio_vigencia) }}
              </dd>
            </div>
            <div class="rounded-md border border-[#E7E2D8] bg-[#FFFFFF] p-3">
              <dt class="text-[#57534E]">Fin vigencia</dt>
              <dd class="mt-0.5 font-semibold text-[#1C1917] tabular-nums">
                {{ formatearFechaHora(paseActual.fecha_fin_vigencia) }}
              </dd>
            </div>
            <div v-if="paseActual.tipo === 'por_hora'" class="rounded-md border border-[#E7E2D8] bg-[#FFFFFF] p-3">
              <dt class="text-[#57534E]">Tiempo consumido</dt>
              <dd class="mt-0.5 font-bold text-[#B45309] tabular-nums">
                {{ paseActual.minutos_consumidos }} / {{ paseActual.minutos_totales }} min
              </dd>
            </div>
            <div class="rounded-md border border-[#E7E2D8] bg-[#FFFFFF] p-3">
              <dt class="text-[#57534E]">Última entrada</dt>
              <dd class="mt-0.5 font-semibold text-[#1C1917] tabular-nums">
                {{ formatearFechaHora(paseActual.ultima_entrada_at) }}
              </dd>
            </div>
          </dl>

          <div class="flex flex-wrap gap-2 pt-1">
            <button
              type="button"
              :disabled="procesandoAccion"
              class="inline-flex items-center gap-1.5 rounded-md bg-[#166534] px-4 py-2 text-sm font-semibold text-white transition hover:bg-[#14532D] disabled:opacity-50"
              @click="validarIngreso"
            >
              <ShieldCheck class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
              <span>Validar Ingreso</span>
            </button>

            <button
              v-if="paseActual.tipo === 'por_hora'"
              type="button"
              :disabled="procesandoAccion || paseActual.estado !== 'activo'"
              class="inline-flex items-center gap-1.5 rounded-md bg-[#B45309] px-4 py-2 text-sm font-semibold text-white transition hover:bg-[#92400E] disabled:cursor-not-allowed disabled:bg-[#E7E2D8] disabled:text-[#57534E]"
              @click="pausarPase"
            >
              <PauseCircle class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
              <span>Pausar salida</span>
            </button>

            <button
              v-if="authStore.esGerente"
              type="button"
              :disabled="procesandoAccion || ['cancelado', 'expirado'].includes(paseActual.estado)"
              class="inline-flex items-center gap-1.5 rounded-md bg-[#991B1B] px-4 py-2 text-sm font-semibold text-white transition hover:bg-[#7F1D1D] disabled:cursor-not-allowed disabled:bg-[#E7E2D8] disabled:text-[#57534E]"
              @click="cancelarPase"
            >
              <Ban class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
              <span>Cancelar pase</span>
            </button>
          </div>
        </div>

        <div
          v-else
          class="mt-4 rounded-lg border border-dashed border-[#E7E2D8] bg-[#FAF8F5] p-8 text-center text-sm text-[#57534E]"
        >
          Consulta un código o haz clic en un pase de la tabla inferior para operar sus transiciones.
        </div>
      </section>
    </div>

    <!-- Tabla de pases emitidos -->
    <section class="rounded-lg border border-[#E7E2D8] bg-[#FFFFFF]">
      <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#E7E2D8] px-5 py-3.5">
        <h2 id="tabla-pases-titulo" class="font-serif text-lg font-semibold text-[#1C1917]">Pases emitidos</h2>

        <div class="flex flex-wrap items-center gap-2">
          <select
            v-model="filtrosLista.tipo"
            aria-label="Filtrar por tipo de pase"
            class="rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-1.5 text-xs text-[#1C1917] focus:border-[#1B4332] focus:outline-none"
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
            class="rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-1.5 text-xs text-[#1C1917] focus:border-[#1B4332] focus:outline-none"
            @change="cargarPases"
          >
            <option value="">Todos los estados</option>
            <option value="emitido">Emitido</option>
            <option value="activo">Activo</option>
            <option value="pausado">Pausado</option>
            <option value="cancelado">Cancelado</option>
            <option value="expirado">Expirado</option>
          </select>

          <button
            type="button"
            class="inline-flex items-center gap-1.5 rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-1.5 text-xs font-medium text-[#1C1917] hover:bg-[#F5F2EB]"
            @click="cargarPases"
          >
            <RefreshCw class="h-3.5 w-3.5 text-[#57534E]" :stroke-width="1.75" aria-hidden="true" />
            <span>Refrescar</span>
          </button>
        </div>
      </div>

      <div tabindex="0" role="region" aria-labelledby="tabla-pases-titulo" class="overflow-x-auto">
        <table class="min-w-full divide-y divide-[#E7E2D8] text-sm">
          <thead class="border-b border-[#E7E2D8] bg-[#FAF8F5] text-left text-xs font-semibold uppercase tracking-wider text-[#57534E]">
            <tr>
              <th scope="col" class="px-4 py-2.5">Código</th>
              <th scope="col" class="px-4 py-2.5">Visitante / Usuario</th>
              <th scope="col" class="px-4 py-2.5">Tipo</th>
              <th scope="col" class="px-4 py-2.5 text-right">Tarifa</th>
              <th scope="col" class="px-4 py-2.5">Estado</th>
              <th scope="col" class="px-4 py-2.5">Consumo / Vigencia</th>
              <th scope="col" class="px-4 py-2.5 text-right">Acción</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-[#E7E2D8] bg-[#FFFFFF]">
            <tr v-if="cargandoPases">
              <td colspan="7" class="px-4 py-6 text-center text-[#57534E]">Cargando pases...</td>
            </tr>
            <tr v-else-if="pases.length === 0">
              <td colspan="7" class="px-4 py-6 text-center text-[#57534E]">No hay pases registrados.</td>
            </tr>
            <tr v-for="pase in pases" :key="pase.id" class="transition-colors hover:bg-[#F5F2EB]">
              <td class="whitespace-nowrap px-4 py-2.5 font-mono text-xs font-bold text-[#1C1917] tabular-nums">
                {{ pase.codigo }}
              </td>
              <td class="px-4 py-2.5 text-xs text-[#1C1917]">
                {{ pase.usuario?.nombre || pase.nombre_visitante || 'Visitante' }}
              </td>
              <td class="whitespace-nowrap px-4 py-2.5 text-xs text-[#57534E]">
                {{ etiquetaTipoPase(pase.tipo) }}
              </td>
              <td class="whitespace-nowrap px-4 py-2.5 text-right text-xs font-semibold text-[#1C1917] tabular-nums">
                {{ formatearBs(pase.tarifa) }}
              </td>
              <td class="whitespace-nowrap px-4 py-2.5">
                <span
                  class="rounded-md border px-2 py-0.5 text-[11px] font-semibold uppercase"
                  :class="claseEstadoPase(pase.estado)"
                >
                  {{ pase.estado }}
                </span>
              </td>
              <td class="whitespace-nowrap px-4 py-2.5 text-xs text-[#57534E] tabular-nums">
                <span v-if="pase.tipo === 'por_hora'">
                  {{ pase.minutos_consumidos }} / {{ pase.minutos_totales }} min ·
                </span>
                Vence {{ formatearFechaHora(pase.fecha_fin_vigencia) }}
              </td>
              <td class="whitespace-nowrap px-4 py-2.5 text-right">
                <button
                  type="button"
                  class="rounded-md border border-[#E7E2D8] bg-[#FAF8F5] px-2.5 py-1 text-xs font-semibold text-[#1B4332] hover:bg-[#F5F2EB]"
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
  </div>
</template>
