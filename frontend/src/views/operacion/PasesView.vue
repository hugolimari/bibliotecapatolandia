<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { RouterLink } from 'vue-router'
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
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Pases de Sala de Lectura</h1>
        <p class="text-sm text-slate-600">
          Emisión con tarifas fijas en servidor, control de ingreso, pausa temporal y cancelación.
        </p>
      </div>

      <div class="flex flex-wrap gap-2 text-xs">
        <span class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 font-semibold text-slate-700">
          Por hora: Bs 10.00
        </span>
        <span class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 font-semibold text-slate-700">
          Por día: Bs 35.00
        </span>
        <span class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 font-semibold text-slate-700">
          Mensual: Bs 200.00
        </span>
      </div>
    </div>

    <div v-if="errorGeneral" role="alert" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
      {{ errorGeneral }}
    </div>

    <div v-if="mensajeExito" role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
      {{ mensajeExito }}
    </div>

    <div class="grid gap-6 lg:grid-cols-12">
      <!-- Emitir pase -->
      <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm lg:col-span-5">
        <h2 class="text-base font-bold text-slate-900">Emitir nuevo pase</h2>

        <div
          v-if="!cajaStore.tieneCajaAbierta"
          class="mt-3 rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900"
        >
          Requiere caja abierta para cobrar y emitir pases.
          <RouterLink to="/caja" class="ml-1 font-bold underline">Abrir caja</RouterLink>
        </div>

        <form class="mt-4 space-y-4" @submit.prevent="emitirPase">
          <fieldset>
            <legend class="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">
              Tipo de pase y tarifa fija
            </legend>
            <div class="space-y-2">
              <label
                v-for="(info, clave) in TARIFAS_SALA"
                :key="clave"
                class="flex cursor-pointer items-center justify-between rounded-xl border px-3.5 py-2.5 text-sm transition"
                :class="
                  formEmision.tipo === clave
                    ? 'border-indigo-500 bg-indigo-50 text-indigo-950'
                    : 'border-slate-200 hover:bg-slate-50'
                "
              >
                <span class="flex items-center gap-2.5">
                  <input
                    v-model="formEmision.tipo"
                    type="radio"
                    name="tipo_pase"
                    :value="clave"
                    class="text-indigo-600"
                  />
                  <span>
                    <span class="block font-semibold">{{ info.label }}</span>
                    <span class="block text-[11px] text-slate-500">{{ info.descripcion }}</span>
                  </span>
                </span>
                <span class="font-bold text-indigo-700">{{ formatearBs(info.precio) }}</span>
              </label>
            </div>
          </fieldset>

          <div v-if="formEmision.tipo === 'por_hora'">
            <label for="pase-minutos" class="mb-1 block text-xs font-semibold text-slate-700">
              Duración contratada (minutos)
            </label>
            <div class="flex flex-wrap gap-1.5 pb-2">
              <button
                v-for="m in [60, 120, 180, 240]"
                :key="m"
                type="button"
                class="rounded-lg border px-2.5 py-1 text-xs font-medium"
                :class="
                  Number(formEmision.minutos_totales) === m
                    ? 'border-indigo-500 bg-indigo-50 text-indigo-700'
                    : 'border-slate-200 bg-white text-slate-700'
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
              class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none"
            />
          </div>

          <div class="grid gap-3 sm:grid-cols-2">
            <div>
              <label for="pase-visitante" class="mb-1 block text-xs font-semibold text-slate-700">
                Nombre del visitante
              </label>
              <input
                id="pase-visitante"
                v-model="formEmision.nombre_visitante"
                type="text"
                maxlength="120"
                placeholder="Ej. Valeria Rojas"
                class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none"
              />
            </div>

            <div>
              <label for="pase-usuario-id" class="mb-1 block text-xs font-semibold text-slate-700">
                ID Usuario (opcional)
              </label>
              <input
                id="pase-usuario-id"
                v-model="formEmision.usuario_id"
                type="number"
                min="1"
                placeholder="Ej. 4"
                class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none"
              />
            </div>
          </div>

          <div>
            <label for="pase-metodo" class="mb-1 block text-xs font-semibold text-slate-700">
              Método de pago
            </label>
            <select
              id="pase-metodo"
              v-model="formEmision.metodo_pago"
              class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none"
            >
              <option v-for="m in METODOS_PAGO" :key="m.value" :value="m.value">
                {{ m.label }}
              </option>
            </select>
          </div>

          <div class="flex items-center justify-between rounded-xl bg-slate-50 px-3.5 py-2.5 text-sm">
            <span class="font-medium text-slate-700">Tarifa calculada en servidor:</span>
            <span class="text-base font-bold text-indigo-700">{{ formatearBs(tarifaEstimada) }}</span>
          </div>

          <button
            type="submit"
            :disabled="!cajaStore.tieneCajaAbierta || emitiendo"
            class="w-full rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-700 disabled:cursor-not-allowed disabled:bg-slate-300"
          >
            {{ emitiendo ? 'Emitiendo pase...' : 'Emitir pase y registrar cobro' }}
          </button>
        </form>
      </section>

      <!-- Panel de validación por código -->
      <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm lg:col-span-7">
        <h2 class="text-base font-bold text-slate-900">Validación y control de acceso por código</h2>
        <p class="mt-0.5 text-xs text-slate-500">
          Ingresa o selecciona un código de pase (<code class="rounded bg-slate-100 px-1">PL-...</code>) para validar su ingreso, pausar salida temporal o cancelar.
        </p>

        <search class="mt-4">
          <form class="flex flex-wrap gap-2" @submit.prevent="consultarPase()">
            <label for="pase-codigo-consulta" class="sr-only">Código de pase</label>
            <input
              id="pase-codigo-consulta"
              v-model="codigoConsulta"
              type="text"
              placeholder="Ej. PL-A1B2C3D4"
              class="flex-1 rounded-xl border border-slate-300 px-3.5 py-2 font-mono text-sm uppercase text-slate-900 focus:border-indigo-500 focus:outline-none"
            />
            <button
              type="submit"
              :disabled="!codigoConsulta.trim() || procesandoAccion"
              class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white transition hover:bg-slate-800 disabled:opacity-50"
            >
              Consultar
            </button>
          </form>
        </search>

        <div
          v-if="resultadoValidacion"
          role="status"
          class="mt-4 rounded-xl border px-4 py-3 text-sm"
          :class="
            resultadoValidacion.permitido
              ? 'border-emerald-200 bg-emerald-50 text-emerald-900'
              : 'border-rose-200 bg-rose-50 text-rose-900'
          "
        >
          <p class="font-bold">
            {{ resultadoValidacion.permitido ? 'ACCESO PERMITIDO' : 'ACCESO DENEGADO' }}
          </p>
          <p class="text-xs sm:text-sm">{{ resultadoValidacion.mensaje }}</p>
        </div>

        <div v-if="paseActual" class="mt-4 space-y-4 rounded-2xl border border-slate-200 bg-slate-50/70 p-4">
          <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
              <p class="font-mono text-lg font-bold text-slate-900">{{ paseActual.codigo }}</p>
              <p class="text-xs text-slate-600">
                {{ paseActual.usuario?.nombre || paseActual.nombre_visitante || 'Visitante sin nombre' }}
              </p>
            </div>
            <span
              class="rounded-full border px-3 py-1 text-xs font-bold uppercase"
              :class="claseEstadoPase(paseActual.estado)"
            >
              {{ paseActual.estado }}
            </span>
          </div>

          <dl class="grid gap-3 text-xs sm:grid-cols-2 lg:grid-cols-3">
            <div class="rounded-xl bg-white p-3">
              <dt class="text-slate-500">Tipo / Tarifa</dt>
              <dd class="mt-0.5 font-bold text-slate-900">
                {{ etiquetaTipoPase(paseActual.tipo) }} · {{ formatearBs(paseActual.tarifa) }}
              </dd>
            </div>
            <div class="rounded-xl bg-white p-3">
              <dt class="text-slate-500">Inicio vigencia</dt>
              <dd class="mt-0.5 font-semibold text-slate-800">
                {{ formatearFechaHora(paseActual.fecha_inicio_vigencia) }}
              </dd>
            </div>
            <div class="rounded-xl bg-white p-3">
              <dt class="text-slate-500">Fin vigencia</dt>
              <dd class="mt-0.5 font-semibold text-slate-800">
                {{ formatearFechaHora(paseActual.fecha_fin_vigencia) }}
              </dd>
            </div>
            <div v-if="paseActual.tipo === 'por_hora'" class="rounded-xl bg-white p-3">
              <dt class="text-slate-500">Tiempo consumido</dt>
              <dd class="mt-0.5 font-bold text-indigo-700">
                {{ paseActual.minutos_consumidos }} / {{ paseActual.minutos_totales }} min
              </dd>
            </div>
            <div class="rounded-xl bg-white p-3">
              <dt class="text-slate-500">Última entrada</dt>
              <dd class="mt-0.5 font-semibold text-slate-800">
                {{ formatearFechaHora(paseActual.ultima_entrada_at) }}
              </dd>
            </div>
          </dl>

          <div class="flex flex-wrap gap-2 pt-1">
            <button
              type="button"
              :disabled="procesandoAccion"
              class="rounded-xl bg-emerald-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-emerald-700 disabled:opacity-50"
              @click="validarIngreso"
            >
              Validar Ingreso
            </button>

            <button
              v-if="paseActual.tipo === 'por_hora'"
              type="button"
              :disabled="procesandoAccion || paseActual.estado !== 'activo'"
              class="rounded-xl bg-amber-500 px-4 py-2 text-sm font-semibold text-white transition hover:bg-amber-600 disabled:cursor-not-allowed disabled:bg-slate-200 disabled:text-slate-500"
              @click="pausarPase"
            >
              Pausar salida
            </button>

            <button
              v-if="authStore.esGerente"
              type="button"
              :disabled="procesandoAccion || ['cancelado', 'expirado'].includes(paseActual.estado)"
              class="rounded-xl bg-rose-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-rose-700 disabled:cursor-not-allowed disabled:bg-slate-200 disabled:text-slate-500"
              @click="cancelarPase"
            >
              Cancelar pase
            </button>
          </div>
        </div>

        <div
          v-else
          class="mt-4 rounded-2xl border border-dashed border-slate-200 p-8 text-center text-sm text-slate-500"
        >
          Consulta un código o haz clic en un pase de la tabla inferior para operar sus transiciones.
        </div>
      </section>
    </div>

    <!-- Tabla de pases emitidos -->
    <section class="rounded-2xl border border-slate-200 bg-white shadow-sm">
      <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
        <h2 id="tabla-pases-titulo" class="text-base font-bold text-slate-900">Pases emitidos</h2>

        <div class="flex flex-wrap items-center gap-2">
          <select
            v-model="filtrosLista.tipo"
            aria-label="Filtrar por tipo de pase"
            class="rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-700"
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
            class="rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-700"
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
            class="rounded-xl border border-slate-200 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50"
            @click="cargarPases"
          >
            Refrescar
          </button>
        </div>
      </div>

      <div tabindex="0" role="region" aria-labelledby="tabla-pases-titulo" class="overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
          <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
            <tr>
              <th class="px-4 py-3">Código</th>
              <th class="px-4 py-3">Visitante / Usuario</th>
              <th class="px-4 py-3">Tipo</th>
              <th class="px-4 py-3">Tarifa</th>
              <th class="px-4 py-3">Estado</th>
              <th class="px-4 py-3">Consumo / Vigencia</th>
              <th class="px-4 py-3 text-right">Acción</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 bg-white">
            <tr v-if="cargandoPases">
              <td colspan="7" class="px-4 py-6 text-center text-slate-500">Cargando pases...</td>
            </tr>
            <tr v-else-if="pases.length === 0">
              <td colspan="7" class="px-4 py-6 text-center text-slate-500">No hay pases registrados.</td>
            </tr>
            <tr v-for="pase in pases" :key="pase.id" class="hover:bg-slate-50/70">
              <td class="whitespace-nowrap px-4 py-3 font-mono text-xs font-bold text-slate-900">
                {{ pase.codigo }}
              </td>
              <td class="px-4 py-3 text-xs text-slate-700">
                {{ pase.usuario?.nombre || pase.nombre_visitante || 'Visitante' }}
              </td>
              <td class="whitespace-nowrap px-4 py-3 text-xs text-slate-700">
                {{ etiquetaTipoPase(pase.tipo) }}
              </td>
              <td class="whitespace-nowrap px-4 py-3 text-xs font-semibold text-slate-900">
                {{ formatearBs(pase.tarifa) }}
              </td>
              <td class="whitespace-nowrap px-4 py-3">
                <span
                  class="rounded-full border px-2.5 py-0.5 text-[11px] font-semibold uppercase"
                  :class="claseEstadoPase(pase.estado)"
                >
                  {{ pase.estado }}
                </span>
              </td>
              <td class="whitespace-nowrap px-4 py-3 text-xs text-slate-600">
                <span v-if="pase.tipo === 'por_hora'">
                  {{ pase.minutos_consumidos }} / {{ pase.minutos_totales }} min ·
                </span>
                Vence {{ formatearFechaHora(pase.fecha_fin_vigencia) }}
              </td>
              <td class="whitespace-nowrap px-4 py-3 text-right">
                <button
                  type="button"
                  class="rounded-lg border border-indigo-200 bg-indigo-50 px-2.5 py-1 text-xs font-semibold text-indigo-700 hover:bg-indigo-100"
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
