<script setup>
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { ArrowUpRight, ChevronDown, ChevronUp, Info, RotateCcw, Send, Sparkles, X } from 'lucide-vue-next'
import api, { extraerMensajeError } from '../services/api'
import { useAsistente } from '../utils/asistenteState'
import { abrirDialogo, cerrarDialogo, manejarCancelDialogo, manejarClickBackdrop } from '../utils/dialog'
import { formatearBs } from '../utils/format'

const router = useRouter()
const { asistenteAbierto, cerrarAsistente } = useAsistente()

const drawerRef = ref(null)
const inputRef = ref(null)
const mensajeInput = ref('')
const enviando = ref(false)
const mostrarMasOpciones = ref(false)
const estadoPensamiento = ref('Analizando tu consulta...')
const contenedorMensajes = ref(null)
const contextoConversacion = ref(null)

const MAX_CARACTERES_MENSAJE = 600
const MIN_PENSAMIENTO_MS = 2200
const MAX_PENSAMIENTO_MS = 3600

const consultasPrincipales = [
  'Libros más vendidos',
  '¿Qué categorías tienen?',
  'Tarifas de sala de lectura',
  'Libros disponibles en sala',
]

const consultasAdicionales = [
  'Libros de menos de 100 Bs',
  '¿Qué autores tienen?',
  'Horarios y ubicación',
  'Alcance y limitaciones',
]

const consultasVisibles = computed(() =>
  mostrarMasOpciones.value
    ? [...consultasPrincipales, ...consultasAdicionales]
    : consultasPrincipales,
)

function crearMensajeBienvenida() {
  return {
    id: 1,
    emisor: 'bot',
    texto:
      'Bienvenido al conserje editorial de Biblioteca Patolandia. Puedo ayudarte a buscar títulos, autores, precios, stock, recomendaciones similares, horarios y pases de sala.',
    libros_recomendados: [],
    sugerencias: [],
    error: false,
  }
}

const mensajes = ref([crearMensajeBienvenida()])

let siguienteId = 2
let solicitudChatId = 0
let timersPensamiento = []

function limpiarTimersPensamiento() {
  for (const t of timersPensamiento) {
    clearTimeout(t)
  }
  timersPensamiento = []
}

function esperarMs(ms) {
  return new Promise((resolve) => {
    const id = setTimeout(resolve, ms)
    timersPensamiento.push(id)
  })
}

function iniciarCicloPensamiento(duracionMs) {
  limpiarTimersPensamiento()
  estadoPensamiento.value = 'Analizando tu consulta...'

  timersPensamiento.push(
    setTimeout(() => {
      estadoPensamiento.value = 'Consultando catálogo y disponibilidad...'
    }, Math.round(duracionMs * 0.34)),
  )

  timersPensamiento.push(
    setTimeout(() => {
      estadoPensamiento.value = 'Preparando respuesta...'
    }, Math.round(duracionMs * 0.72)),
  )
}

function reiniciarConversacion() {
  solicitudChatId += 1
  limpiarTimersPensamiento()
  enviando.value = false
  contextoConversacion.value = null
  mensajes.value = [crearMensajeBienvenida()]
  siguienteId = 2
  mensajeInput.value = ''
  inputRef.value?.focus()
}

watch(asistenteAbierto, async (abierto) => {
  if (abierto) {
    abrirDialogo(drawerRef.value)
    await nextTick()
    inputRef.value?.focus()
    await desplazarAlFinal()
  } else {
    cerrarDialogo(drawerRef.value)
  }
})

function solicitarCierre() {
  cerrarDialogo(drawerRef.value, () => {
    cerrarAsistente()
  })
}

async function desplazarAlFinal() {
  await nextTick()
  if (contenedorMensajes.value) {
    contenedorMensajes.value.scrollTop = contenedorMensajes.value.scrollHeight
  }
}

async function enviarMensaje(textoOpcional = null) {
  const texto = (textoOpcional ?? mensajeInput.value).trim()
  if (!texto || enviando.value) return

  if (texto.length > MAX_CARACTERES_MENSAJE) {
    mensajes.value.push({
      id: siguienteId++,
      emisor: 'bot',
      texto: `Tu consulta supera el límite de ${MAX_CARACTERES_MENSAJE} caracteres. Por favor resúmela en una pregunta más breve.`,
      libros_recomendados: [],
      sugerencias: [],
      error: true,
    })
    await desplazarAlFinal()
    return
  }

  if (textoOpcional === null) {
    mensajeInput.value = ''
  }

  mensajes.value.push({
    id: siguienteId++,
    emisor: 'usuario',
    texto,
    libros_recomendados: [],
    sugerencias: [],
    error: false,
  })
  await desplazarAlFinal()

  solicitudChatId += 1
  const miSolicitud = solicitudChatId
  const duracionObjetivo =
    MIN_PENSAMIENTO_MS + Math.floor(Math.random() * (MAX_PENSAMIENTO_MS - MIN_PENSAMIENTO_MS + 1))
  const inicioMs = Date.now()

  enviando.value = true
  iniciarCicloPensamiento(duracionObjetivo)
  await desplazarAlFinal()

  try {
    const historialPrevio = mensajes.value
      .slice(0, -1)
      .slice(-6)
      .filter((m) => !m.error && typeof m.texto === 'string' && m.texto.trim() !== '')
      .map((m) => ({
        emisor: m.emisor === 'usuario' ? 'usuario' : 'bot',
        texto: m.texto.trim().slice(0, 600),
      }))

    const payload = { mensaje: texto }
    if (contextoConversacion.value) {
      payload.contexto = contextoConversacion.value
    }
    if (historialPrevio.length > 0) {
      payload.historial = historialPrevio
    }

    const { data } = await api.post('/ia/chat', payload)
    const transcurrido = Date.now() - inicioMs
    if (transcurrido < duracionObjetivo) {
      await esperarMs(duracionObjetivo - transcurrido)
    }

    if (miSolicitud !== solicitudChatId) return

    contextoConversacion.value = data.contexto ?? null

    mensajes.value.push({
      id: siguienteId++,
      emisor: 'bot',
      texto: data.respuesta || 'No obtuve respuesta del asistente.',
      libros_recomendados: Array.isArray(data.libros_recomendados) ? data.libros_recomendados : [],
      sugerencias: Array.isArray(data.sugerencias) ? data.sugerencias : [],
      error: false,
    })
  } catch (err) {
    const transcurrido = Date.now() - inicioMs
    if (transcurrido < duracionObjetivo) {
      await esperarMs(duracionObjetivo - transcurrido)
    }

    if (miSolicitud !== solicitudChatId) return

    const mensajeError =
      err?.response?.status === 429
        ? 'Realizaste varias consultas seguidas. Espera unos segundos antes de volver a preguntar.'
        : extraerMensajeError(err, 'No se pudo contactar con el asistente en este momento.')

    mensajes.value.push({
      id: siguienteId++,
      emisor: 'bot',
      texto: mensajeError,
      libros_recomendados: [],
      sugerencias: [],
      error: true,
    })
  } finally {
    if (miSolicitud === solicitudChatId) {
      limpiarTimersPensamiento()
      enviando.value = false
      await desplazarAlFinal()
    }
  }
}

function manejarKeydown(event) {
  if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
    event.preventDefault()
    enviarMensaje()
  }
}

function irALibro(libroId) {
  solicitarCierre()
  router.push(`/libros/${libroId}`)
}

onBeforeUnmount(() => {
  solicitudChatId += 1
  limpiarTimersPensamiento()
})
</script>

<template>
  <dialog
    ref="drawerRef"
    closedby="any"
    aria-labelledby="asistente-drawer-titulo"
    class="drawer-editorial no-print"
    style="--drawer-max-w: 29rem"
    @cancel="manejarCancelDialogo($event, drawerRef, cerrarAsistente)"
    @click="manejarClickBackdrop($event, drawerRef, cerrarAsistente)"
  >
    <header class="flex shrink-0 items-center justify-between border-b border-borde-oscuro bg-midnight px-5 py-4 text-superficie">
      <div class="flex items-center gap-3">
        <span class="flex h-8 w-8 items-center justify-center rounded-[2px] border border-parchment/35 bg-midnight-elevated text-parchment">
          <Sparkles class="h-4 w-4" :stroke-width="1.6" aria-hidden="true" />
        </span>
        <div>
          <h2 id="asistente-drawer-titulo" class="font-serif text-lg font-semibold leading-tight text-superficie">
            Asistente Editorial
          </h2>
          <p class="font-mono text-[0.6875rem] uppercase tracking-[0.08em] text-parchment/80">
            Catálogo &amp; Sala de Lectura
          </p>
        </div>
      </div>

      <div class="flex items-center gap-1.5">
        <button
          v-if="mensajes.length > 1"
          type="button"
          class="inline-flex h-8 w-8 items-center justify-center rounded-[4px] border border-parchment/25 text-parchment transition-colors hover:bg-midnight-elevated hover:text-superficie"
          aria-label="Reiniciar conversación"
          title="Reiniciar conversación"
          @click="reiniciarConversacion"
        >
          <RotateCcw class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
        </button>

        <button
          type="button"
          class="inline-flex h-8 w-8 items-center justify-center rounded-[4px] border border-parchment/25 text-parchment transition-colors hover:bg-midnight-elevated hover:text-superficie"
          aria-label="Cerrar asistente"
          @click="solicitarCierre"
        >
          <X class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
        </button>
      </div>
    </header>

    <!-- Opciones rápidas + aviso de limitaciones -->
    <div class="shrink-0 border-b border-borde bg-papel px-5 py-3">
      <div class="mb-2 flex items-center justify-between gap-2">
        <p class="font-mono text-[0.625rem] font-medium uppercase tracking-[0.1em] text-mist">
          Opciones de consulta
        </p>
        <button
          type="button"
          class="inline-flex items-center gap-1 font-mono text-[0.625rem] font-medium text-midnight hover:underline"
          :aria-expanded="mostrarMasOpciones"
          @click="mostrarMasOpciones = !mostrarMasOpciones"
        >
          <span>{{ mostrarMasOpciones ? 'Menos opciones' : 'Más opciones' }}</span>
          <ChevronUp v-if="mostrarMasOpciones" class="h-3 w-3" :stroke-width="1.75" aria-hidden="true" />
          <ChevronDown v-else class="h-3 w-3" :stroke-width="1.75" aria-hidden="true" />
        </button>
      </div>

      <div class="flex flex-wrap gap-1.5">
        <button
          v-for="consulta in consultasVisibles"
          :key="consulta"
          type="button"
          :disabled="enviando"
          class="rounded-[2px] border border-borde-fuerte bg-superficie px-2.5 py-1 text-xs font-medium text-espresso transition-colors hover:border-midnight hover:bg-papel-alt disabled:opacity-45"
          @click="enviarMensaje(consulta)"
        >
          {{ consulta }}
        </button>
      </div>

      <p class="mt-2.5 flex items-start gap-1.5 text-[0.6875rem] leading-snug text-mist">
        <Info class="mt-0.5 h-3 w-3 shrink-0 text-leather" :stroke-width="1.75" aria-hidden="true" />
        <span>
          Alcance limitado al catálogo real, horarios y tarifas de sala (máx. 5 libros por respuesta; no procesa pagos ni reservas).
        </span>
      </p>
    </div>

    <div
      ref="contenedorMensajes"
      role="log"
      aria-live="polite"
      aria-relevant="additions text"
      aria-label="Historial de conversación con el asistente"
      class="scroller-papel flex-1 space-y-3.5 overflow-y-auto bg-papel p-5"
    >
      <div
        v-for="(msg, index) in mensajes"
        :key="msg.id"
        class="flex flex-col"
        :class="msg.emisor === 'usuario' ? 'items-end' : 'items-start'"
      >
        <div
          class="max-w-[90%] whitespace-pre-line rounded-[2px] px-3.5 py-2.5 text-sm leading-relaxed"
          :class="[
            msg.emisor === 'usuario'
              ? 'bg-midnight text-superficie'
              : msg.error
                ? 'border border-alerta-borde bg-alerta-fondo text-alerta'
                : 'border border-borde bg-superficie text-espresso',
          ]"
        >
          {{ msg.texto }}
        </div>

        <div
          v-if="msg.libros_recomendados && msg.libros_recomendados.length > 0"
          class="mt-2.5 w-full space-y-1.5"
        >
          <p class="font-mono text-[0.625rem] font-medium uppercase tracking-[0.1em] text-mist">
            Títulos recomendados
          </p>
          <button
            v-for="libro in msg.libros_recomendados"
            :key="libro.id"
            type="button"
            class="group block w-full rounded-[2px] border border-borde bg-superficie p-3 text-left transition-colors hover:border-midnight"
            @click="irALibro(libro.id)"
          >
            <div class="flex items-start justify-between gap-2">
              <div class="min-w-0">
                <p class="truncate font-serif text-base font-semibold leading-snug text-espresso group-hover:text-midnight">
                  {{ libro.titulo }}
                </p>
                <p class="truncate text-xs text-mist">{{ libro.autor }}</p>
              </div>
              <span class="inline-flex shrink-0 items-center gap-1 font-mono text-xs font-semibold text-midnight">
                {{ formatearBs(libro.precio_venta) }}
                <ArrowUpRight class="h-3.5 w-3.5 text-mist group-hover:text-midnight" :stroke-width="1.75" aria-hidden="true" />
              </span>
            </div>
            <div class="mt-2 flex flex-wrap gap-3 font-mono text-[0.6875rem]">
              <span :class="libro.stock_venta > 0 ? 'text-exito' : 'text-alerta'">
                Compra: {{ libro.stock_venta }}
              </span>
              <span :class="libro.stock_sala > 0 ? 'text-leather' : 'text-mist'">
                Sala: {{ libro.stock_sala }}
              </span>
            </div>
          </button>
        </div>

        <div
          v-if="
            msg.emisor === 'bot' &&
            index === mensajes.length - 1 &&
            !enviando &&
            msg.sugerencias &&
            msg.sugerencias.length > 0
          "
          class="mt-2.5 flex flex-wrap gap-1.5"
        >
          <button
            v-for="sugerencia in msg.sugerencias"
            :key="sugerencia"
            type="button"
            :disabled="enviando"
            class="rounded-[2px] border border-borde-fuerte bg-papel-alt px-2.5 py-1 text-xs font-medium text-midnight transition-colors hover:border-midnight hover:bg-superficie disabled:opacity-45"
            @click="enviarMensaje(sugerencia)"
          >
            {{ sugerencia }}
          </button>
        </div>
      </div>

      <!-- Burbuja animada de pensamiento (2 a 4 segundos) -->
      <div
        v-if="enviando"
        role="status"
        aria-live="polite"
        class="flex flex-col items-start"
      >
        <div class="inline-flex items-center gap-3 rounded-[2px] border border-borde bg-superficie px-3.5 py-2.5 text-xs text-espresso">
          <span class="inline-flex items-center gap-1" aria-hidden="true">
            <span class="chatbot-dot h-1.5 w-1.5 rounded-full bg-midnight"></span>
            <span class="chatbot-dot chatbot-dot-2 h-1.5 w-1.5 rounded-full bg-leather"></span>
            <span class="chatbot-dot chatbot-dot-3 h-1.5 w-1.5 rounded-full bg-midnight"></span>
          </span>
          <span class="font-mono text-[0.75rem] text-mist">{{ estadoPensamiento }}</span>
        </div>
      </div>
    </div>

    <form
      class="shrink-0 border-t border-borde bg-superficie p-3.5"
      @submit.prevent="enviarMensaje()"
    >
      <div class="flex items-center gap-2">
        <label for="chatbot-input" class="sr-only">Escribe tu consulta</label>
        <input
          id="chatbot-input"
          ref="inputRef"
          v-model="mensajeInput"
          type="text"
          :maxlength="MAX_CARACTERES_MENSAJE"
          placeholder="Pregunta por un título, autor, tarifa u horario..."
          class="input-editorial flex-1 py-2"
          @keydown="manejarKeydown"
        />
        <button
          type="submit"
          :disabled="enviando || !mensajeInput.trim()"
          class="btn-primario px-3.5 py-2"
        >
          <Send class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
          <span class="sr-only sm:not-sr-only">Enviar</span>
        </button>
      </div>
      <div class="mt-1.5 flex items-center justify-between font-mono text-[0.625rem] text-mist">
        <span>Consultas breves y específicas</span>
        <span>{{ mensajeInput.length }} / {{ MAX_CARACTERES_MENSAJE }}</span>
      </div>
    </form>
  </dialog>
</template>
