<script setup>
import { nextTick, ref } from 'vue'
import { useRouter } from 'vue-router'
import { ArrowUpRight, BookOpen, MessageSquare, Send, X } from 'lucide-vue-next'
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
      class="flex h-[34rem] max-h-[82dvh] w-[min(24.5rem,calc(100vw-2rem))] flex-col overflow-hidden rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] shadow-sm"
    >
      <header class="flex items-center justify-between border-b border-[#143326] bg-[#1B4332] px-4 py-3 text-white">
        <div class="flex items-center gap-2.5">
          <BookOpen class="h-4 w-4 text-[#FEF3C7]" :stroke-width="1.75" aria-hidden="true" />
          <div>
            <h2 class="font-serif text-base font-medium leading-tight text-white">Asistente Patolandia</h2>
            <p class="text-[11px] text-[#E7E2D8]">Conserje editorial · Catálogo y sala</p>
          </div>
        </div>
        <button
          type="button"
          class="rounded-md p-1.5 text-[#E7E2D8] transition hover:bg-[#143326] hover:text-white"
          aria-label="Cerrar asistente"
          @click="abierto = false"
        >
          <X class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
        </button>
      </header>

      <div class="border-b border-[#E7E2D8] bg-[#FAF8F5] px-3 py-2.5">
        <p class="mb-1.5 text-[11px] font-semibold uppercase tracking-wider text-[#57534E]">
          Consultas rápidas
        </p>
        <div class="flex flex-wrap gap-1.5">
          <button
            v-for="consulta in consultasRapidas"
            :key="consulta"
            type="button"
            :disabled="enviando"
            class="rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-2.5 py-1 text-xs font-medium text-[#1C1917] transition hover:border-[#1B4332]/40 hover:bg-[#F5F2EB] disabled:opacity-50"
            @click="enviarMensaje(consulta)"
          >
            {{ consulta }}
          </button>
        </div>
      </div>

      <div ref="contenedorMensajes" class="flex-1 space-y-3 overflow-y-auto bg-[#FAF8F5] p-3.5">
        <div
          v-for="msg in mensajes"
          :key="msg.id"
          class="flex flex-col"
          :class="msg.emisor === 'usuario' ? 'items-end' : 'items-start'"
        >
          <div
            class="max-w-[90%] whitespace-pre-line rounded-lg px-3.5 py-2.5 text-xs leading-relaxed sm:text-sm"
            :class="[
              msg.emisor === 'usuario'
                ? 'bg-[#1B4332] text-white'
                : msg.error
                  ? 'border border-[#FECACA] bg-[#FEF2F2] text-[#991B1B]'
                  : 'border border-[#E7E2D8] bg-[#FFFFFF] text-[#1C1917]',
            ]"
          >
            {{ msg.texto }}
          </div>

          <div
            v-if="msg.libros_recomendados && msg.libros_recomendados.length > 0"
            class="mt-2.5 w-full space-y-1.5"
          >
            <p class="text-[11px] font-semibold uppercase tracking-wider text-[#57534E]">
              Libros recomendados
            </p>
            <button
              v-for="libro in msg.libros_recomendados"
              :key="libro.id"
              type="button"
              class="group block w-full rounded-md border border-[#E7E2D8] bg-[#FFFFFF] p-2.5 text-left transition hover:border-[#1B4332] hover:bg-[#F5F2EB]"
              @click="irALibro(libro.id)"
            >
              <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                  <p class="truncate font-serif text-sm font-semibold text-[#1C1917] group-hover:text-[#1B4332]">
                    {{ libro.titulo }}
                  </p>
                  <p class="truncate text-xs text-[#57534E]">{{ libro.autor }}</p>
                </div>
                <span class="inline-flex shrink-0 items-center gap-1 rounded-md border border-[#E7E2D8] bg-[#FAF8F5] px-2 py-0.5 text-xs font-semibold text-[#1B4332] tabular-nums">
                  {{ formatearBs(libro.precio_venta) }}
                  <ArrowUpRight class="h-3.5 w-3.5 text-[#57534E] group-hover:text-[#1B4332]" :stroke-width="1.75" aria-hidden="true" />
                </span>
              </div>
              <div class="mt-2 flex flex-wrap gap-1.5 text-[11px]">
                <span
                  class="rounded-md border px-2 py-0.5 font-medium tabular-nums"
                  :class="libro.stock_venta > 0 ? 'border-[#BBDEC8] bg-[#EEF6F1] text-[#166534]' : 'border-[#E7E2D8] bg-[#F5F2EB] text-[#57534E]'"
                >
                  Venta: {{ libro.stock_venta }}
                </span>
                <span
                  class="rounded-md border px-2 py-0.5 font-medium tabular-nums"
                  :class="libro.stock_sala > 0 ? 'border-[#FDE68A] bg-[#FEF3C7] text-[#B45309]' : 'border-[#E7E2D8] bg-[#F5F2EB] text-[#57534E]'"
                >
                  Sala: {{ libro.stock_sala }}
                </span>
              </div>
            </button>
          </div>
        </div>

        <div v-if="enviando" class="flex items-center gap-2 text-xs text-[#57534E]">
          <span class="h-1.5 w-1.5 rounded-full bg-[#1B4332]"></span>
          <span>Consultando catálogo real...</span>
        </div>
      </div>

      <form class="flex items-center gap-2 border-t border-[#E7E2D8] bg-[#FFFFFF] p-2.5" @submit.prevent="enviarMensaje()">
        <label for="chatbot-input" class="sr-only">Escribe tu consulta</label>
        <input
          id="chatbot-input"
          v-model="mensajeInput"
          type="text"
          maxlength="1000"
          placeholder="Pregunta por un libro o tarifa..."
          class="flex-1 rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1C1917] placeholder:text-[#57534E]/70 focus:border-[#1B4332] focus:outline-none"
          @keydown="manejarKeydown"
        />
        <button
          type="submit"
          :disabled="enviando || !mensajeInput.trim()"
          class="inline-flex items-center gap-1.5 rounded-md bg-[#1B4332] px-3 py-2 text-sm font-semibold text-white transition hover:bg-[#143326] disabled:cursor-not-allowed disabled:opacity-50"
        >
          <Send class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
          <span class="sr-only sm:not-sr-only">Enviar</span>
        </button>
      </form>
    </section>

    <button
      type="button"
      class="flex items-center gap-2 rounded-md border border-[#143326] bg-[#1B4332] px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#143326]"
      :aria-expanded="abierto"
      @click="abierto = !abierto"
    >
      <X v-if="abierto" class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
      <MessageSquare v-else class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
      <span>{{ abierto ? 'Cerrar asistente' : 'Asistente IA' }}</span>
    </button>
  </div>
</template>
