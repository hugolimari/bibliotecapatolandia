<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'
import {
  AlertCircle,
  AlertTriangle,
  Ban,
  BookOpen,
  CheckCircle2,
  Clock,
  PauseCircle,
  Printer,
  QrCode,
  RefreshCw,
  ShieldCheck,
  Ticket,
  X,
  XCircle,
} from 'lucide-vue-next'
import CodigoBarrasSvg from '../../components/CodigoBarrasSvg.vue'
import IndicadorLector from '../../components/IndicadorLector.vue'
import PrestamosSalaPanel from '../../components/PrestamosSalaPanel.vue'
import { useBarcodeScanner } from '../../composables/useBarcodeScanner'
import { useAuthStore } from '../../stores/authStore'
import { useCajaStore } from '../../stores/cajaStore'
import { useHorariosStore } from '../../stores/horariosStore'
import api, { extraerMensajeError } from '../../services/api'
import { emitirTonoLector, normalizarPrefijoLayout } from '../../utils/codigosBarra'
import { abrirDialogo, cerrarDialogo, manejarCancelDialogo, manejarClickBackdrop } from '../../utils/dialog'
import {
  MENSAJE_NOMBRE_PERSONA,
  PATRON_NOMBRE_PERSONA,
  aplicarSanitizacionInput,
  sanitizarNombrePersona,
} from '../../utils/validacion'
import {
  METODOS_PAGO,
  TARIFAS_SALA,
  UMBRAL_POCO_TIEMPO_MIN,
  aCentavos,
  calcularTiempoPase,
  claseEstadoPase,
  deCentavos,
  etiquetaTipoPase,
  formatearBs,
  formatearCuentaRegresiva,
  formatearFechaHora,
  formatearHora,
  formatearLimiteVigencia,
} from '../../utils/format'

const authStore = useAuthStore()
const cajaStore = useCajaStore()
const horariosStore = useHorariosStore()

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
const OPCIONES_MINUTOS_PASE = [60, 120, 180, 240]

const emitiendo = ref(false)
const errorEmision = ref('')
const inputVisitanteRef = ref(null)

function alEscribirVisitante(event) {
  errorEmision.value = ''
  aplicarSanitizacionInput(event, sanitizarNombrePersona, (v) => {
    formEmision.nombre_visitante = v
  })
}

const codigoConsulta = ref('')
const paseActual = ref(null)
const resultadoValidacion = ref(null)
const procesandoAccion = ref(false)
const dialogCancelarRef = ref(null)
const panelControlRef = ref(null)

const errorGeneral = ref('')
const mensajeExito = ref('')

const ahoraMs = ref(Date.now())
const firmaAlertaDescartada = ref('')
const codigosExpiradosSincronizados = new Set()
let relojTimer = null

function nombreTitular(pase) {
  return pase?.usuario?.nombre || pase?.nombre_visitante || 'Visitante'
}

const tiemposPorId = computed(() => {
  const mapa = new Map()
  for (const pase of pases.value) {
    if (pase?.tipo === 'por_hora') {
      mapa.set(pase.id, calcularTiempoPase(pase, ahoraMs.value))
    }
  }
  return mapa
})

const tiempoPaseActual = computed(() => calcularTiempoPase(paseActual.value, ahoraMs.value))

const hayPasesPorHoraActivos = computed(() => {
  if (paseActual.value?.tipo === 'por_hora' && paseActual.value?.estado === 'activo') {
    return true
  }
  return pases.value.some((p) => p?.tipo === 'por_hora' && p?.estado === 'activo')
})

const alertasTiempo = computed(() => {
  const lista = []
  for (const pase of pases.value) {
    if (pase?.tipo !== 'por_hora' || pase?.estado !== 'activo') continue
    const tiempo = tiemposPorId.value.get(pase.id)
    if (tiempo && (tiempo.pocoTiempo || tiempo.agotado)) {
      lista.push({ pase, tiempo })
    }
  }
  return lista.sort((a, b) => a.tiempo.restantesSeg - b.tiempo.restantesSeg)
})

const hayAlgunoAgotado = computed(() => alertasTiempo.value.some((a) => a.tiempo.agotado))

const firmaAlertaActual = computed(() =>
  alertasTiempo.value
    .map((a) => `${a.pase.codigo}:${a.tiempo.agotado ? 'agotado' : 'poco'}`)
    .sort()
    .join('|'),
)

const mostrarAlertaTiempo = computed(
  () => alertasTiempo.value.length > 0 && firmaAlertaDescartada.value !== firmaAlertaActual.value,
)

function descartarAlertaTiempo() {
  firmaAlertaDescartada.value = firmaAlertaActual.value
}

watch(alertasTiempo, (items) => {
  const nuevosAgotados = items.filter(
    (item) => item.tiempo.agotado && !codigosExpiradosSincronizados.has(item.pase.codigo),
  )
  if (nuevosAgotados.length === 0) return
  for (const item of nuevosAgotados) {
    codigosExpiradosSincronizados.add(item.pase.codigo)
  }
  cargarPases()
  if (paseActual.value && nuevosAgotados.some((i) => i.pase.codigo === paseActual.value.codigo)) {
    consultarPase(paseActual.value.codigo)
  }
})

const tarifaEstimada = computed(() => {
  if (formEmision.tipo === 'por_hora') {
    const mins = OPCIONES_MINUTOS_PASE.includes(Number(formEmision.minutos_totales))
      ? Number(formEmision.minutos_totales)
      : 60
    const horas = mins / 60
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
  errorEmision.value = ''
  mensajeExito.value = ''

  const nombreLimpio = formEmision.nombre_visitante.trim()
  const usuarioId = formEmision.usuario_id ? Number(formEmision.usuario_id) : null

  if (!nombreLimpio && !usuarioId) {
    errorEmision.value = 'Ingresa el nombre del visitante o un ID de usuario.'
    inputVisitanteRef.value?.focus()
    return
  }

  const minutos = Number(formEmision.minutos_totales)
  if (formEmision.tipo === 'por_hora' && !OPCIONES_MINUTOS_PASE.includes(minutos)) {
    errorEmision.value = 'Selecciona una duración válida: 1, 2, 3 o 4 horas.'
    return
  }

  emitiendo.value = true

  try {
    const payload = {
      tipo: formEmision.tipo,
      metodo_pago: formEmision.metodo_pago,
      nombre_visitante: nombreLimpio || null,
      usuario_id: usuarioId,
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
    errorEmision.value = extraerMensajeError(err, 'No se pudo emitir el pase de lectura.')
  } finally {
    emitiendo.value = false
  }
}

const CLAVE_MODO_AUTO_PASE = 'patolandia_pase_escaneo_auto'
const modoEscaneoAutomatico = ref(
  typeof window === 'undefined'
    ? true
    : window.localStorage?.getItem(CLAVE_MODO_AUTO_PASE) !== '0',
)

watch(modoEscaneoAutomatico, (activo) => {
  try {
    window.localStorage?.setItem(CLAVE_MODO_AUTO_PASE, activo ? '1' : '0')
  } catch {
    // Ignorar errores de almacenamiento
  }
})

async function procesarCodigoEscaneado(scan) {
  if (scan.tipo === 'usuario') {
    formEmision.usuario_id = String(scan.usuarioId)
    errorEmision.value = ''
    mensajeExito.value = `Usuario #${scan.usuarioId} cargado para emitir pase.`
    emitirTonoLector('ok')
    notificarEscaneo(`Usuario #${scan.usuarioId} cargado`, 'ok')
    return
  }

  if (scan.tipo === 'prestamo') {
    prestamoEscaneado.value = scan.codigo
    tabSala.value = 'prestamos'
    emitirTonoLector('ok')
    notificarEscaneo(`Préstamo ${scan.codigo} listo para devolución`, 'ok')
    return
  }

  if (scan.tipo !== 'pase') {
    const rawNormalizado = normalizarPrefijoLayout(scan.raw || scan.valor)
    if (!/^PL-[A-Z0-9]{4,30}$/.test(rawNormalizado)) {
      emitirTonoLector('error')
      notificarEscaneo(`Código no válido en pases: ${scan.raw || scan.valor}`, 'error')
      return
    }
    scan = { tipo: 'pase', codigo: rawNormalizado, raw: scan.raw }
  }

  if (tabSala.value !== 'pases') {
    tabSala.value = 'pases'
  }
  codigoConsulta.value = scan.codigo
  const ok = await consultarPase(scan.codigo)
  if (!ok || !paseActual.value) {
    emitirTonoLector('error')
    notificarEscaneo(`Pase ${scan.codigo} no encontrado`, 'error')
    return
  }

  panelControlRef.value?.scrollIntoView({ behavior: 'smooth', block: 'nearest' })

  if (!modoEscaneoAutomatico.value) {
    emitirTonoLector('ok')
    notificarEscaneo(`Pase ${paseActual.value.codigo} consultado`, 'ok')
    return
  }

  const estado = paseActual.value.estado
  if (estado === 'emitido' || estado === 'pausado') {
    await validarIngreso()
    const permitido = Boolean(resultadoValidacion.value?.permitido)
    emitirTonoLector(permitido ? 'ok' : 'error')
    notificarEscaneo(
      permitido ? `Ingreso permitido: ${paseActual.value.codigo}` : `Acceso denegado: ${paseActual.value.codigo}`,
      permitido ? 'ok' : 'error',
    )
    return
  }

  if (estado === 'activo' && paseActual.value.tipo === 'por_hora') {
    await pausarPase()
    emitirTonoLector('ok')
    notificarEscaneo(`Salida pausada: ${paseActual.value.codigo}`, 'ok')
    return
  }

  if (estado === 'activo') {
    resultadoValidacion.value = {
      permitido: true,
      mensaje: 'Pase vigente con acceso libre activo.',
      pase: paseActual.value,
    }
    emitirTonoLector('ok')
    notificarEscaneo(`Pase vigente: ${paseActual.value.codigo}`, 'ok')
    return
  }

  await validarIngreso()
  emitirTonoLector('error')
  notificarEscaneo(`Acceso denegado (${estado}): ${paseActual.value.codigo}`, 'error')
}

const {
  sonidoActivo,
  alternarSonido,
  ultimoEscaneo,
  anuncioAccesible,
  notificarEscaneo,
} = useBarcodeScanner({
  onScan: procesarCodigoEscaneado,
  ignorarConDialogoAbierto: true,
})

async function consultarPase(codigoOverride = null) {
  const codigo = normalizarPrefijoLayout(codigoOverride ?? codigoConsulta.value)
  if (!codigo) return false

  codigoConsulta.value = codigo
  errorGeneral.value = ''
  resultadoValidacion.value = null
  procesandoAccion.value = true

  try {
    const { data } = await api.get(`/pases/${encodeURIComponent(codigo)}`)
    paseActual.value = data
    return true
  } catch (err) {
    paseActual.value = null
    errorGeneral.value = extraerMensajeError(err, `No se encontró el pase ${codigo}.`)
    return false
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

function seleccionarPase(codigo, event = null) {
  if (event && typeof window !== 'undefined' && window.getSelection?.()?.toString().trim()) {
    return
  }
  consultarPase(codigo)
  panelControlRef.value?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}

const tabSala = ref('pases')
const paseParaPrestamo = ref('')
const prestamoEscaneado = ref('')

function irAPrestarDesdePase(codigo) {
  paseParaPrestamo.value = codigo
  tabSala.value = 'prestamos'
}

onMounted(() => {
  if (!cajaStore.inicializada) {
    cajaStore.cargarCajaActual()
  }
  cargarPases()
  horariosStore.cargarHorarios()
  relojTimer = setInterval(() => {
    if (hayPasesPorHoraActivos.value) {
      ahoraMs.value = Date.now()
    }
  }, 1000)
})

onBeforeUnmount(() => {
  if (relojTimer) {
    clearInterval(relojTimer)
    relojTimer = null
  }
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

    <div class="no-print inline-flex rounded-[4px] border border-borde-fuerte bg-superficie p-0.5" role="tablist" aria-label="Sección de sala de lectura">
      <button
        type="button"
        role="tab"
        :aria-selected="tabSala === 'pases'"
        class="inline-flex items-center gap-1.5 rounded-[2px] px-3.5 py-1.5 text-xs font-semibold transition-colors"
        :class="tabSala === 'pases' ? 'bg-midnight text-superficie' : 'text-mist hover:bg-papel-alt hover:text-espresso'"
        @click="tabSala = 'pases'"
      >
        <Ticket class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
        <span>Pases de acceso</span>
      </button>
      <button
        type="button"
        role="tab"
        :aria-selected="tabSala === 'prestamos'"
        class="inline-flex items-center gap-1.5 rounded-[2px] px-3.5 py-1.5 text-xs font-semibold transition-colors"
        :class="tabSala === 'prestamos' ? 'bg-midnight text-superficie' : 'text-mist hover:bg-papel-alt hover:text-espresso'"
        @click="tabSala = 'prestamos'"
      >
        <BookOpen class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
        <span>Préstamos en sala</span>
      </button>
    </div>

    <PrestamosSalaPanel
      v-if="tabSala === 'prestamos'"
      :pase-inicial="paseParaPrestamo"
      :codigo-prestamo-escaneado="prestamoEscaneado"
      @prestamo-actualizado="cargarPases"
      @escaneo-consumido="prestamoEscaneado = ''"
    />

    <template v-if="tabSala === 'pases'">
    <div v-if="errorGeneral" role="alert" class="alerta-error no-print">
      <AlertCircle class="h-4 w-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
      <span>{{ errorGeneral }}</span>
    </div>

    <div v-if="mensajeExito" role="status" class="alerta-exito no-print">
      <CheckCircle2 class="h-4 w-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
      <span>{{ mensajeExito }}</span>
    </div>

    <aside
      v-if="mostrarAlertaTiempo"
      role="status"
      aria-live="polite"
      class="no-print sticky top-3 z-20 flex items-start justify-between gap-3 rounded-[2px] border border-l-4 px-4 py-2.5 text-xs shadow-sm"
      :class="
        hayAlgunoAgotado
          ? 'border-alerta-borde border-l-alerta bg-alerta-fondo text-alerta'
          : 'border-advertencia-borde border-l-advertencia bg-advertencia-fondo text-advertencia'
      "
    >
      <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5">
        <span class="inline-flex items-center gap-1.5 font-semibold">
          <AlertTriangle class="h-4 w-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
          {{
            hayAlgunoAgotado
              ? 'Tiempo cumplido en sala'
              : `Poco tiempo en sala (≤ ${UMBRAL_POCO_TIEMPO_MIN} min)`
          }}:
        </span>
        <button
          v-for="item in alertasTiempo"
          :key="item.pase.codigo"
          type="button"
          class="inline-flex items-center gap-1.5 rounded-[2px] border border-current/25 bg-superficie/80 px-2 py-0.5 font-medium hover:bg-superficie"
          @click="seleccionarPase(item.pase.codigo)"
        >
          <span>{{ nombreTitular(item.pase) }}</span>
          <span class="font-mono font-semibold">
            {{
              item.tiempo.agotado
                ? '00:00'
                : formatearCuentaRegresiva(item.tiempo.restantesSeg)
            }}
          </span>
        </button>
      </div>
      <button
        type="button"
        class="shrink-0 rounded-[2px] p-0.5 opacity-75 hover:opacity-100"
        aria-label="Ocultar aviso temporalmente"
        @click="descartarAlertaTiempo"
      >
        <X class="h-3.5 w-3.5" :stroke-width="2" aria-hidden="true" />
      </button>
    </aside>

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
            <span id="pase-minutos-label" class="label-editorial">Duración contratada</span>
            <div
              role="radiogroup"
              aria-labelledby="pase-minutos-label"
              class="grid grid-cols-2 gap-2 sm:grid-cols-4"
            >
              <button
                v-for="m in OPCIONES_MINUTOS_PASE"
                :key="m"
                type="button"
                role="radio"
                :aria-checked="Number(formEmision.minutos_totales) === m"
                class="rounded-[4px] border px-2.5 py-2 text-center font-mono text-xs font-medium transition-colors"
                :class="
                  Number(formEmision.minutos_totales) === m
                    ? 'border-midnight bg-midnight text-superficie'
                    : 'border-borde-fuerte bg-papel text-espresso hover:bg-papel-alt'
                "
                @click="formEmision.minutos_totales = m; errorEmision = ''"
              >
                <span class="block font-semibold">{{ m / 60 }} {{ m === 60 ? 'hora' : 'horas' }}</span>
                <span class="block text-[0.625rem] opacity-80">{{ m }} min</span>
              </button>
            </div>
          </div>

          <div class="grid gap-3 sm:grid-cols-2">
            <div>
              <label for="pase-visitante" class="label-editorial">Nombre del visitante</label>
              <input
                id="pase-visitante"
                ref="inputVisitanteRef"
                v-model="formEmision.nombre_visitante"
                type="text"
                minlength="2"
                maxlength="120"
                :pattern="PATRON_NOMBRE_PERSONA"
                :title="MENSAJE_NOMBRE_PERSONA"
                placeholder="Ej. Valeria Rojas"
                class="input-editorial"
                @input="alEscribirVisitante"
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
                @input="errorEmision = ''"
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

          <p
            v-if="formEmision.tipo !== 'mensual'"
            class="rounded-[2px] border border-borde bg-papel-alt/60 px-3 py-2 text-[0.6875rem] leading-relaxed text-espresso/85"
          >
            {{ horariosStore.mensajeVigenciaHoy }}
          </p>

          <div class="flex items-center justify-between border border-borde bg-papel px-3.5 py-2.5 text-sm">
            <span class="text-xs font-medium text-mist">Tarifa a cobrar</span>
            <span class="font-mono text-lg font-semibold text-midnight">{{ formatearBs(tarifaEstimada) }}</span>
          </div>

          <div
            v-if="errorEmision"
            role="alert"
            class="alerta-error px-3 py-2 text-xs"
          >
            <AlertCircle class="h-4 w-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
            <span>{{ errorEmision }}</span>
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
      <section ref="panelControlRef" class="panel-editorial scroll-mt-16 p-5 lg:col-span-7">
        <div class="no-print flex flex-wrap items-center justify-between gap-2 border-b border-borde pb-3">
          <div class="flex items-center gap-2">
            <QrCode class="h-4 w-4 text-midnight" :stroke-width="1.75" aria-hidden="true" />
            <h2 class="font-serif text-xl font-semibold text-espresso">Control de acceso por código</h2>
          </div>
          <IndicadorLector
            :sonido-activo="sonidoActivo"
            :ultimo-escaneo="ultimoEscaneo"
            :anuncio-accesible="anuncioAccesible"
            etiqueta="Lector listo"
            @alternar-sonido="alternarSonido"
          />
        </div>
        <div class="no-print mt-2 flex flex-wrap items-center justify-between gap-2">
          <p class="text-xs text-mist">
            Escanea o ingresa un código de pase (<span class="font-mono text-espresso">PL-...</span>) para validar ingreso, pausar salida temporal o cancelar.
          </p>
          <label class="inline-flex cursor-pointer items-center gap-1.5 text-xs font-medium text-espresso">
            <input v-model="modoEscaneoAutomatico" type="checkbox" />
            <span>Acción automática al escanear (ingresar / pausar)</span>
          </label>
        </div>

        <div role="search" aria-label="Consultar código de pase" class="no-print mt-4">
          <form class="flex flex-wrap gap-2" @submit.prevent="consultarPase()">
            <label for="pase-codigo-consulta" class="sr-only">Código de pase</label>
            <input
              id="pase-codigo-consulta"
              v-model="codigoConsulta"
              type="text"
              data-scanner-input="true"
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
              <dt class="font-mono text-[0.625rem] uppercase tracking-wider text-mist">
                {{ paseActual.tipo === 'mensual' ? 'Fin vigencia' : 'Vence al cierre' }}
              </dt>
              <dd class="mt-1 font-mono font-medium text-espresso">
                {{ formatearFechaHora(paseActual.fecha_fin_vigencia) }}
              </dd>
              <p v-if="paseActual.tipo === 'por_hora'" class="mt-0.5 text-[0.625rem] text-mist">
                Plazo máximo para usar los {{ paseActual.minutos_totales }} min
              </p>
            </div>
            <div v-if="paseActual.tipo === 'por_hora' && tiempoPaseActual" class="border border-borde bg-superficie p-3">
              <dt class="font-mono text-[0.625rem] uppercase tracking-wider text-mist">Tiempo consumido</dt>
              <dd
                class="mt-1 font-mono font-semibold"
                :class="
                  tiempoPaseActual.agotado
                    ? 'text-alerta'
                    : tiempoPaseActual.pocoTiempo
                      ? 'text-advertencia'
                      : 'text-leather'
                "
              >
                {{ tiempoPaseActual.consumidosMin }} / {{ tiempoPaseActual.totales }} min
              </dd>
              <div class="mt-1.5 h-1.5 w-full overflow-hidden rounded-full bg-papel-alt" aria-hidden="true">
                <div
                  class="h-full transition-all duration-500"
                  :class="
                    tiempoPaseActual.agotado
                      ? 'bg-alerta'
                      : tiempoPaseActual.pocoTiempo
                        ? 'bg-advertencia'
                        : 'bg-exito'
                  "
                  :style="{ width: `${tiempoPaseActual.porcentaje}%` }"
                ></div>
              </div>
              <p class="mt-1 font-mono text-[0.625rem] text-mist">
                <template v-if="paseActual.estado === 'emitido'">
                  Corre al validar ingreso
                </template>
                <template v-else-if="paseActual.estado === 'activo'">
                  <span v-if="tiempoPaseActual.agotado" class="font-semibold text-alerta">
                    Tiempo cumplido
                  </span>
                  <span v-else>
                    Restan {{ formatearCuentaRegresiva(tiempoPaseActual.restantesSeg) }} · fin {{ formatearHora(tiempoPaseActual.finEstimadoIso) }}
                  </span>
                </template>
                <template v-else-if="paseActual.estado === 'pausado'">
                  Pausado · restan {{ tiempoPaseActual.restantesMin }} min
                </template>
                <template v-else-if="paseActual.estado === 'expirado'">
                  Pase expirado
                </template>
                <template v-else>
                  Pase cancelado
                </template>
              </p>
            </div>
            <div class="border border-borde bg-superficie p-3">
              <dt class="font-mono text-[0.625rem] uppercase tracking-wider text-mist">Última entrada</dt>
              <dd class="mt-1 font-mono font-medium text-espresso">
                {{ formatearFechaHora(paseActual.ultima_entrada_at) }}
              </dd>
            </div>
          </dl>

          <div class="flex flex-col items-center justify-center rounded-[2px] border border-borde bg-white px-4 py-3">
            <CodigoBarrasSvg
              :valor="paseActual.codigo"
              formato="CODE128"
              :alto="48"
              :ancho-barra="1.6"
              :tamano-fuente="13"
              :etiqueta-aria="`Código de barras del pase ${paseActual.codigo}`"
            />
            <p class="mt-1 font-mono text-[0.625rem] uppercase tracking-wider text-mist">
              Presenta este código al ingresar o pausar en sala
            </p>
          </div>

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
              v-if="paseActual.estado === 'activo'"
              type="button"
              class="btn-primario text-xs"
              @click="irAPrestarDesdePase(paseActual.codigo)"
            >
              <BookOpen class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
              <span>Prestar libro</span>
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
            <option value="por_dia">Hasta el cierre</option>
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
            <tr
              v-for="pase in pases"
              :key="pase.id"
              class="cursor-pointer"
              :class="[
                tiemposPorId.get(pase.id)?.agotado && pase.estado === 'activo'
                  ? 'bg-alerta-fondo/55'
                  : tiemposPorId.get(pase.id)?.pocoTiempo && pase.estado === 'activo'
                    ? 'bg-advertencia-fondo/45'
                    : paseActual?.codigo === pase.codigo
                      ? 'bg-papel-alt/70'
                      : '',
                paseActual?.codigo === pase.codigo ? 'ring-1 ring-inset ring-midnight/25' : '',
              ]"
              title="Haz clic para abrir en Control de acceso por código"
              @click="seleccionarPase(pase.codigo, $event)"
            >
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
                <template v-if="pase.tipo === 'por_hora' && tiemposPorId.get(pase.id)">
                  <div class="space-y-1">
                    <div class="flex items-center gap-1.5">
                      <span
                        class="font-semibold"
                        :class="
                          pase.estado === 'activo' && tiemposPorId.get(pase.id).agotado
                            ? 'text-alerta'
                            : pase.estado === 'activo' && tiemposPorId.get(pase.id).pocoTiempo
                              ? 'text-advertencia'
                              : 'text-espresso'
                        "
                      >
                        {{ tiemposPorId.get(pase.id).consumidosMin }}/{{ tiemposPorId.get(pase.id).totales }}m
                      </span>
                      <span v-if="pase.estado === 'emitido'" title="Plazo máximo del día para validar ingreso y usar el pase">
                        · usar {{ formatearLimiteVigencia(pase.fecha_fin_vigencia, ahoraMs) }}
                      </span>
                      <span v-else-if="pase.estado === 'activo'">
                        <template v-if="tiemposPorId.get(pase.id).agotado">
                          · <span class="font-semibold text-alerta">tiempo cumplido</span>
                        </template>
                        <template v-else-if="tiemposPorId.get(pase.id).pocoTiempo">
                          ·
                          <span class="inline-flex items-center gap-0.5 font-semibold text-advertencia">
                            <Clock class="h-3 w-3" :stroke-width="2" aria-hidden="true" />
                            quedan {{ formatearCuentaRegresiva(tiemposPorId.get(pase.id).restantesSeg) }}
                          </span>
                        </template>
                        <template v-else>
                          · termina {{ formatearHora(tiemposPorId.get(pase.id).finEstimadoIso) }}
                        </template>
                      </span>
                      <span v-else-if="pase.estado === 'pausado'">
                        · pausado (quedan {{ tiemposPorId.get(pase.id).restantesMin }}m)
                      </span>
                      <span v-else>
                        · {{ formatearLimiteVigencia(pase.fecha_fin_vigencia, ahoraMs) }}
                      </span>
                    </div>
                    <div
                      v-if="pase.estado === 'activo' || pase.estado === 'pausado'"
                      class="h-1 w-36 overflow-hidden rounded-full bg-papel-alt"
                      aria-hidden="true"
                    >
                      <div
                        class="h-full transition-all duration-500"
                        :class="
                          pase.estado === 'pausado'
                            ? 'bg-advertencia/70'
                            : tiemposPorId.get(pase.id).agotado
                              ? 'bg-alerta'
                              : tiemposPorId.get(pase.id).pocoTiempo
                                ? 'bg-advertencia'
                                : 'bg-exito'
                        "
                        :style="{ width: `${tiemposPorId.get(pase.id).porcentaje}%` }"
                      ></div>
                    </div>
                  </div>
                </template>
                <template v-else>
                  {{ formatearLimiteVigencia(pase.fecha_fin_vigencia, ahoraMs) }}
                </template>
              </td>
              <td class="whitespace-nowrap text-right">
                <button
                  type="button"
                  class="btn-secundario px-2.5 py-1 text-xs"
                  @click.stop="seleccionarPase(pase.codigo)"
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
    </template>
  </div>
</template>
