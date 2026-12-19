<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import JsBarcode from 'jsbarcode'
import { esChecksumEan13Valido, normalizarIsbnCompacto } from '../utils/codigosBarra'

const props = defineProps({
  valor: {
    type: String,
    required: true,
  },
  formato: {
    type: String,
    default: 'CODE128', // 'CODE128' | 'EAN13' | 'auto'
  },
  alto: {
    type: Number,
    default: 44,
  },
  anchoBarra: {
    type: Number,
    default: 1.5,
  },
  mostrarTexto: {
    type: Boolean,
    default: true,
  },
  tamanoFuente: {
    type: Number,
    default: 12,
  },
  etiquetaAria: {
    type: String,
    default: '',
  },
})

const svgRef = ref(null)
const valorLimpio = computed(() => String(props.valor ?? '').trim())

function renderizar() {
  const el = svgRef.value
  if (!el) return
  if (!valorLimpio.value) {
    el.innerHTML = ''
    return
  }

  let formatoElegido = props.formato
  let valorRender = valorLimpio.value

  if (props.formato === 'auto') {
    const digitos = normalizarIsbnCompacto(valorLimpio.value)
    if (esChecksumEan13Valido(digitos)) {
      formatoElegido = 'EAN13'
      valorRender = digitos
    } else {
      formatoElegido = 'CODE128'
    }
  } else if (props.formato === 'EAN13') {
    const digitos = normalizarIsbnCompacto(valorLimpio.value)
    if (esChecksumEan13Valido(digitos)) {
      valorRender = digitos
    } else {
      formatoElegido = 'CODE128'
    }
  }

  const opcionesBase = {
    height: props.alto,
    width: props.anchoBarra,
    displayValue: props.mostrarTexto,
    fontSize: props.tamanoFuente,
    font: 'monospace',
    margin: 6,
    background: '#FFFFFF',
    lineColor: '#111B2F',
    textMargin: 3,
  }

  try {
    JsBarcode(el, valorRender, { ...opcionesBase, format: formatoElegido })
  } catch {
    try {
      JsBarcode(el, valorLimpio.value, { ...opcionesBase, format: 'CODE128' })
    } catch {
      el.innerHTML = ''
    }
  }
}

onMounted(renderizar)
watch(
  () => [props.valor, props.formato, props.alto, props.anchoBarra, props.mostrarTexto, props.tamanoFuente],
  renderizar,
)
</script>

<template>
  <svg
    v-if="valorLimpio"
    ref="svgRef"
    role="img"
    :aria-label="etiquetaAria || `Código de barras ${valorLimpio}`"
    class="codigo-barras-svg max-w-full"
  ></svg>
</template>
