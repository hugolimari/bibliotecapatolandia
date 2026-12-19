<script setup>
import { ScanBarcode, Volume2, VolumeX } from 'lucide-vue-next'

defineProps({
  sonidoActivo: {
    type: Boolean,
    default: true,
  },
  ultimoEscaneo: {
    type: Object,
    default: null,
  },
  anuncioAccesible: {
    type: String,
    default: '',
  },
  etiqueta: {
    type: String,
    default: 'Lector listo',
  },
})

defineEmits(['alternar-sonido'])
</script>

<template>
  <div
    class="no-print inline-flex items-center gap-2 rounded-[4px] border bg-superficie px-2.5 py-1 font-mono text-[0.6875rem] transition-colors"
    :class="
      ultimoEscaneo?.estado === 'error'
        ? 'border-alerta-borde bg-alerta-fondo text-alerta'
        : ultimoEscaneo?.estado === 'aviso'
          ? 'border-advertencia-borde bg-advertencia-fondo text-advertencia'
          : ultimoEscaneo?.estado === 'ok'
            ? 'border-exito-borde bg-exito-fondo text-exito'
            : 'border-borde text-mist'
    "
  >
    <span class="relative flex h-2 w-2 shrink-0" aria-hidden="true">
      <span
        class="inline-flex h-2 w-2 rounded-full"
        :class="
          ultimoEscaneo?.estado === 'error'
            ? 'bg-alerta'
            : ultimoEscaneo?.estado === 'aviso'
              ? 'bg-advertencia'
              : 'bg-exito'
        "
      ></span>
    </span>
    <ScanBarcode class="h-3.5 w-3.5 shrink-0" :stroke-width="1.75" aria-hidden="true" />
    <span class="max-w-[14rem] truncate">
      {{ ultimoEscaneo?.texto || etiqueta }}
    </span>
    <button
      type="button"
      class="ml-0.5 inline-flex h-5 w-5 items-center justify-center rounded-[2px] border border-transparent text-current hover:border-borde hover:bg-papel"
      :aria-pressed="sonidoActivo"
      :aria-label="sonidoActivo ? 'Silenciar sonido del lector' : 'Activar sonido del lector'"
      :title="sonidoActivo ? 'Sonido activo' : 'Sonido silenciado'"
      @click="$emit('alternar-sonido')"
    >
      <Volume2 v-if="sonidoActivo" class="h-3 w-3" :stroke-width="1.75" aria-hidden="true" />
      <VolumeX v-else class="h-3 w-3" :stroke-width="1.75" aria-hidden="true" />
    </button>
    <span class="sr-only" aria-live="polite">{{ anuncioAccesible }}</span>
  </div>
</template>
