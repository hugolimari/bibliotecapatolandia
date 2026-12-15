<script setup>
import { computed, ref, watch } from 'vue'
import { estiloPortadaCategoria } from '../utils/format'

const props = defineProps({
  titulo: {
    type: String,
    required: true,
  },
  autor: {
    type: String,
    default: '',
  },
  categoria: {
    type: String,
    default: 'General',
  },
  portadaUrl: {
    type: String,
    default: null,
  },
  tamano: {
    type: String,
    default: 'full', // 'full' | 'lg' | 'md' | 'sm' | 'xs'
  },
})

const errorCarga = ref(false)

watch(
  () => props.portadaUrl,
  () => {
    errorCarga.value = false
  },
)

const mostrarImagen = computed(() => Boolean(props.portadaUrl && !errorCarga.value))
const estilo = computed(() => estiloPortadaCategoria(props.categoria))

const claseTamano = computed(() => {
  if (props.tamano === 'xs') return 'w-9'
  if (props.tamano === 'sm') return 'w-16'
  if (props.tamano === 'md') return 'w-28'
  if (props.tamano === 'lg') return 'w-44 sm:w-48'
  return 'w-full'
})

const claseTitulo = computed(() => {
  const len = (props.titulo || '').length
  if (props.tamano === 'sm') return 'text-[0.65rem] leading-tight'
  if (props.tamano === 'md') return 'text-sm leading-snug'
  if (len > 48) return 'text-lg leading-snug'
  if (len > 28) return 'text-xl leading-snug'
  return 'text-2xl leading-[1.15]'
})
</script>

<template>
  <div
    class="relative aspect-[2/3] shrink-0 select-none overflow-hidden rounded-[2px] border border-borde transition-transform duration-300 ease-out group-hover:-translate-y-1 motion-reduce:transform-none"
    :class="claseTamano"
    :style="
      mostrarImagen
        ? { backgroundColor: '#F5F2EB' }
        : { backgroundColor: estilo.fondoHex, color: '#FAF7F0' }
    "
  >
    <template v-if="mostrarImagen">
      <img
        :src="portadaUrl"
        :alt="`Portada de ${titulo}`"
        class="h-full w-full object-cover"
        loading="lazy"
        @error="errorCarga = true"
      />
      <span
        class="pointer-events-none absolute inset-y-0 left-0 w-[6px] bg-black/20"
        aria-hidden="true"
      ></span>
    </template>

    <template v-else>
      <!-- Lomo sutil de encuadernación -->
      <span
        class="pointer-events-none absolute inset-y-0 left-0"
        :class="tamano === 'xs' ? 'w-[4px]' : 'w-[10px]'"
        :style="{ backgroundColor: estilo.lomoHex }"
        aria-hidden="true"
      ></span>
      <span
        v-if="tamano !== 'xs'"
        class="pointer-events-none absolute inset-y-0 left-[11px] w-[1px] bg-parchment/20"
        aria-hidden="true"
      ></span>

      <!-- Marco fino interior en Antique Parchment (#CDB58E) -->
      <div
        v-if="tamano !== 'xs'"
        class="relative flex h-full flex-col justify-between border border-parchment/35"
        :class="tamano === 'sm' ? 'm-1.5 ml-3 p-1.5' : 'm-3 ml-5 p-4'"
      >
        <!-- Encabezado editorial discreto -->
        <div class="flex items-center justify-between gap-2">
          <span
            v-if="tamano !== 'sm'"
            class="font-mono text-[0.5625rem] uppercase tracking-[0.16em] text-parchment/80"
          >
            Ed. Patolandia
          </span>
          <span
            class="h-[1px] flex-1 bg-parchment/25"
            aria-hidden="true"
          ></span>
        </div>

        <!-- Título editorial centrado sin cortes bruscos -->
        <div class="my-auto py-2 text-center">
          <p
            class="font-serif font-medium tracking-[-0.01em] text-superficie"
            :class="claseTitulo"
            style="text-wrap: balance;"
          >
            {{ titulo }}
          </p>

          <!-- Ornamento arquitectónico minimalista -->
          <div
            v-if="tamano !== 'sm'"
            class="mx-auto mt-3 flex items-center justify-center gap-2"
            aria-hidden="true"
          >
            <span class="h-[1px] w-5 bg-parchment/45"></span>
            <span class="h-1 w-1 rotate-45 bg-parchment/75"></span>
            <span class="h-[1px] w-5 bg-parchment/45"></span>
          </div>
        </div>

        <!-- Autor al pie -->
        <div
          v-if="tamano !== 'sm'"
          class="border-t border-parchment/25 pt-2.5 text-center"
        >
          <p class="font-serif text-xs italic tracking-wide text-parchment/90">
            {{ autor }}
          </p>
        </div>
      </div>
    </template>
  </div>
</template>
