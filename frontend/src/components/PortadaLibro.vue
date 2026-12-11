<script setup>
import { computed } from 'vue'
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
  tamano: {
    type: String,
    default: 'md', // 'md' | 'lg'
  },
})

const estilo = computed(() => estiloPortadaCategoria(props.categoria))
const esGrande = computed(() => props.tamano === 'lg')
</script>

<template>
  <div
    class="relative flex shrink-0 flex-col justify-between overflow-hidden rounded-md border border-borde aspect-[2/3] transition-transform duration-150 group-hover:-translate-y-0.5 motion-reduce:transform-none"
    :class="[
      estilo.fondo,
      esGrande ? 'w-32 p-3.5 sm:w-36' : 'w-24 p-2.5',
    ]"
  >
    <!-- Lomo de encuadernación -->
    <span
      class="absolute inset-y-0 left-0"
      :class="[estilo.lomo, esGrande ? 'w-2' : 'w-1.5']"
      aria-hidden="true"
    ></span>

    <!-- Pliegue interior sutil junto al lomo -->
    <span
      class="pointer-events-none absolute inset-y-0 border-l border-tinta/10"
      :class="esGrande ? 'left-3' : 'left-2.5'"
      aria-hidden="true"
    ></span>

    <div class="min-w-0" :class="esGrande ? 'pl-2.5' : 'pl-2'">
      <span
        class="block truncate text-[0.625rem] font-bold uppercase tracking-wider"
        :class="estilo.etiqueta"
      >
        {{ categoria }}
      </span>
      <p
        class="mt-1.5 break-words hyphens-auto font-serif font-semibold leading-snug text-tinta"
        :class="esGrande ? 'line-clamp-5 text-sm' : 'line-clamp-4 text-xs'"
      >
        {{ titulo }}
      </p>
    </div>

    <div
      class="border-t border-tinta/10 pt-1.5"
      :class="esGrande ? 'ml-2.5' : 'ml-2'"
    >
      <p
        class="truncate font-serif italic text-secundario"
        :class="esGrande ? 'text-xs' : 'text-[0.6875rem]'"
      >
        {{ autor }}
      </p>
    </div>
  </div>
</template>
