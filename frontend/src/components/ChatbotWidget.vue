<script setup>
import { nextTick, ref } from 'vue'
import { useRouter } from 'vue-router'
import api, { extraerMensajeError } from '../services/api'
import { formatearBs } from '../utils/format'

const router = useRouter()

const abierto = ref(false)
const mensajeInput = ref('')
const enviando = ref(false)
const contenedorMensajes = ref(null)

const consultasRapidas = [
  'Libros de programación',
  'Tarifas de sala de lectura',
  'Libros disponibles en sala',
  'Novedades de literatura',
]

const mensajes = ref([
  {
    id: 1,
    emisor: 'bot',
    texto:
      '¡Hola! Soy el asistente de Biblioteca Patolandia. Pregúntame por libros disponibles, precios, existencias en sala o tarifas de lectura.',
    libros_recomendados: [],
    error: false,
  },
])

let siguienteId = 2

async function desplazarAlFinal() {
  await nextTick()
  if (contenedorMensajes.value) {
    contenedorMensajes.value.scrollTop = contenedorMensajes.value.scrollHeight
  }
}

async function enviarMensaje(textoOpcional = null) {
  const texto = (textoOpcional ?? mensajeInput.value).trim()
  if (!texto || enviando.value) return

  if (textoOpcional === null) {
    mensajeInput.value = ''
  }

  mensajes.value.push({
    id: siguienteId++,
    emisor: 'usuario',
    texto,
    libros_recomendados: [],
    error: false,
  })
  await desplazarAlFinal()

  enviando.value = true
  try {
    const { data } = await api.post('/ia/chat', { mensaje: texto })
    mensajes.value.push({
      id: siguienteId++,
      emisor: 'bot',
      texto: data.respuesta || 'No obtuve respuesta del asistente.',
      libros_recomendados: Array.isArray(data.libros_recomendados) ? data.libros_recomendados : [],
      error: false,
    })
  } catch (err) {
    mensajes.value.push({
      id: siguienteId++,
      emisor: 'bot',
      texto: extraerMensajeError(err, 'No se pudo contactar con el asistente en este momento.'),
      libros_recomendados: [],
      error: true,
    })
  } finally {
    enviando.value = false
    await desplazarAlFinal()
  }
}

function manejarKeydown(event) {
  if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
    event.preventDefault()
    enviarMensaje()
  }
}

function irALibro(libroId) {
  abierto.value = false
  router.push(`/libros/${libroId}`)
}
</script>

<template>
  <div class="fixed bottom-4 right-4 z-40 flex flex-col items-end gap-3 sm:bottom-6 sm:right-6">
    <section
      v-if="abierto"
      aria-label="Asistente virtual de Biblioteca Patolandia"
      class="flex h-[34rem] max-h-[82dvh] w-[min(24rem,calc(100vw-2rem))] flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl"
    >
      <header class="flex items-center justify-between bg-indigo-600 px-4 py-3 text-white">
        <div>
          <h2 class="text-sm font-bold">Asistente Patolandia</h2>
          <p class="text-[11px] text-indigo-100">Inventario real y tarifas de sala</p>
        </div>
        <button
          type="button"
          class="rounded-lg p-1.5 text-indigo-100 transition hover:bg-indigo-500 hover:text-white"
          aria-label="Cerrar asistente"
          @click="abierto = false"
        >
          <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
          </svg>
        </button>
      </header>

      <div class="border-b border-slate-100 bg-slate-50 px-3 py-2">
        <p class="mb-1.5 text-[11px] font-semibold uppercase tracking-wide text-slate-500">
          Consultas rápidas
        </p>
        <div class="flex flex-wrap gap-1.5">
          <button
            v-for="consulta in consultasRapidas"
            :key="consulta"
            type="button"
            :disabled="enviando"
            class="rounded-full border border-indigo-200 bg-white px-2.5 py-1 text-xs font-medium text-indigo-700 transition hover:bg-indigo-50 disabled:opacity-50"
            @click="enviarMensaje(consulta)"
          >
            {{ consulta }}
          </button>
        </div>
      </div>

      <div ref="contenedorMensajes" class="flex-1 space-y-3 overflow-y-auto bg-slate-50/50 p-3">
        <div
          v-for="msg in mensajes"
          :key="msg.id"
          class="flex flex-col"
          :class="msg.emisor === 'usuario' ? 'items-end' : 'items-start'"
        >
          <div
            class="max-w-[90%] whitespace-pre-line rounded-2xl px-3.5 py-2.5 text-xs leading-relaxed shadow-sm sm:text-sm"
            :class="[
              msg.emisor === 'usuario'
                ? 'rounded-br-sm bg-indigo-600 text-white'
                : msg.error
                  ? 'rounded-bl-sm border border-rose-200 bg-rose-50 text-rose-800'
                  : 'rounded-bl-sm border border-slate-200 bg-white text-slate-800',
            ]"
          >
            {{ msg.texto }}
          </div>

          <div
            v-if="msg.libros_recomendados && msg.libros_recomendados.length > 0"
            class="mt-2 w-full space-y-1.5"
          >
            <p class="text-[11px] font-semibold text-slate-500">Libros recomendados:</p>
            <button
              v-for="libro in msg.libros_recomendados"
              :key="libro.id"
              type="button"
              class="block w-full rounded-xl border border-slate-200 bg-white p-2.5 text-left shadow-sm transition hover:border-indigo-300 hover:bg-indigo-50/30"
              @click="irALibro(libro.id)"
            >
              <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                  <p class="truncate text-xs font-bold text-slate-900">{{ libro.titulo }}</p>
                  <p class="truncate text-[11px] text-slate-600">{{ libro.autor }}</p>
                </div>
                <span class="shrink-0 rounded-md bg-indigo-50 px-2 py-0.5 text-xs font-bold text-indigo-700">
                  {{ formatearBs(libro.precio_venta) }}
                </span>
              </div>
              <div class="mt-2 flex flex-wrap gap-1.5 text-[11px]">
                <span
                  class="rounded-full px-2 py-0.5 font-medium"
                  :class="libro.stock_venta > 0 ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500'"
                >
                  Venta: {{ libro.stock_venta }}
                </span>
                <span
                  class="rounded-full px-2 py-0.5 font-medium"
                  :class="libro.stock_sala > 0 ? 'bg-sky-50 text-sky-700' : 'bg-slate-100 text-slate-500'"
                >
                  Sala: {{ libro.stock_sala }}
                </span>
              </div>
            </button>
          </div>
        </div>

        <div v-if="enviando" class="flex items-center gap-2 text-xs text-slate-500">
          <span class="h-2 w-2 animate-bounce rounded-full bg-indigo-500"></span>
          <span>Consultando catálogo real...</span>
        </div>
      </div>

      <form class="flex items-center gap-2 border-t border-slate-200 bg-white p-2.5" @submit.prevent="enviarMensaje()">
        <label for="chatbot-input" class="sr-only">Escribe tu consulta</label>
        <input
          id="chatbot-input"
          v-model="mensajeInput"
          type="text"
          maxlength="1000"
          placeholder="Pregunta por un libro o tarifa..."
          class="flex-1 rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-200"
          @keydown="manejarKeydown"
        />
        <button
          type="submit"
          :disabled="enviando || !mensajeInput.trim()"
          class="rounded-xl bg-indigo-600 px-3.5 py-2 text-sm font-semibold text-white transition hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-50"
        >
          Enviar
        </button>
      </form>
    </section>

    <button
      type="button"
      class="flex items-center gap-2 rounded-full bg-indigo-600 px-4 py-3 text-sm font-semibold text-white shadow-lg transition hover:bg-indigo-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600"
      :aria-expanded="abierto"
      @click="abierto = !abierto"
    >
      <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z" />
      </svg>
      <span>{{ abierto ? 'Cerrar asistente' : 'Asistente IA' }}</span>
    </button>
  </div>
</template>
