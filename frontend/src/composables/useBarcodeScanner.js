import { onBeforeUnmount, onMounted, ref } from 'vue'
import {
  clasificarCodigoBarra,
  guardarPreferenciaSonidoLector,
  sonidoLectorHabilitado,
} from '../utils/codigosBarra'

const sonidoActivoGlobal = ref(sonidoLectorHabilitado())

export function esRamaScannerActiva() {
  return typeof document !== 'undefined' && document.documentElement.dataset.scannerBurst === '1'
}

function esElementoEditable(el) {
  if (!el || typeof el.tagName !== 'string') return false
  const tag = el.tagName.toLowerCase()
  if (tag === 'input' || tag === 'textarea' || tag === 'select') return true
  return Boolean(el.isContentEditable)
}

/**
 * Escucha ráfagas de lector de códigos de barras físico (USB/Bluetooth HID)
 * sin interferir con la escritura manual en formularios.
 *
 * @param {object} opciones
 * @param {(scan: object, contexto: { desdeInput: boolean, raw: string }) => void} opciones.onScan
 * @param {boolean | (() => boolean) | { value: boolean }} [opciones.habilitado]
 * @param {boolean} [opciones.ignorarConDialogoAbierto]
 * @param {number} [opciones.maxIntervaloMs]
 * @param {number} [opciones.minLongitud]
 * @param {boolean} [opciones.aceptarTab]
 */
export function useBarcodeScanner({
  onScan,
  habilitado = () => true,
  ignorarConDialogoAbierto = true,
  maxIntervaloMs = 65,
  minLongitud = 4,
  aceptarTab = true,
} = {}) {
  const ultimoEscaneo = ref(null)
  const anuncioAccesible = ref('')

  let buffer = ''
  let primerTs = 0
  let ultimoTs = 0
  let resetTimer = null
  let estadoTimer = null

  function marcarRafaga(activa) {
    if (typeof document === 'undefined') return
    if (activa) {
      document.documentElement.dataset.scannerBurst = '1'
    } else {
      delete document.documentElement.dataset.scannerBurst
    }
  }

  function limpiarBuffer() {
    buffer = ''
    primerTs = 0
    ultimoTs = 0
    clearTimeout(resetTimer)
    resetTimer = null
    marcarRafaga(false)
  }

  function estaHabilitado() {
    if (typeof habilitado === 'function') return Boolean(habilitado())
    if (habilitado && typeof habilitado === 'object' && 'value' in habilitado) {
      return Boolean(habilitado.value)
    }
    return Boolean(habilitado)
  }

  function alternarSonido() {
    sonidoActivoGlobal.value = !sonidoActivoGlobal.value
    guardarPreferenciaSonidoLector(sonidoActivoGlobal.value)
  }

  function notificarEscaneo(texto, estado = 'ok') {
    ultimoEscaneo.value = { texto, estado, ts: Date.now() }
    anuncioAccesible.value = ''
    setTimeout(() => {
      anuncioAccesible.value = texto
    }, 10)
    clearTimeout(estadoTimer)
    estadoTimer = setTimeout(() => {
      ultimoEscaneo.value = null
    }, 4500)
  }

  function manejarKeydown(event) {
    if (!estaHabilitado()) return
    if (event.ctrlKey || event.altKey || event.metaKey || event.isComposing) return
    if (ignorarConDialogoAbierto && typeof document !== 'undefined' && document.querySelector('dialog[open]')) {
      return
    }

    const target = event.target
    const enEditable = esElementoEditable(target)
    const esInputScanner = enEditable && target?.dataset?.scannerInput === 'true'

    if (enEditable && !esInputScanner) {
      return
    }

    const ahora = performance.now()
    const esTerminador = event.key === 'Enter' || (aceptarTab && event.key === 'Tab')

    if (esTerminador) {
      if (buffer.length >= minLongitud) {
        const duracion = Math.max(0, ultimoTs - primerTs)
        const promedio = buffer.length > 1 ? duracion / (buffer.length - 1) : 0
        if (promedio <= maxIntervaloMs) {
          const raw = buffer
          limpiarBuffer()
          event.preventDefault()
          event.stopPropagation()

          if (esInputScanner && target?.dataset?.scannerClear === 'true') {
            target.value = ''
            target.dispatchEvent(new Event('input', { bubbles: true }))
          }

          if (typeof onScan === 'function') {
            onScan(clasificarCodigoBarra(raw), { desdeInput: esInputScanner, raw })
          }
          return
        }
      }
      limpiarBuffer()
      return
    }

    if (event.key.length !== 1) return

    const delta = ultimoTs ? ahora - ultimoTs : 0
    if (buffer.length === 0 || delta > maxIntervaloMs * 1.6) {
      buffer = event.key
      primerTs = ahora
      ultimoTs = ahora
      marcarRafaga(false)
    } else {
      buffer += event.key
      ultimoTs = ahora
      if (buffer.length >= 2) {
        marcarRafaga(true)
      }
    }

    clearTimeout(resetTimer)
    resetTimer = setTimeout(limpiarBuffer, Math.max(180, maxIntervaloMs * 3))
  }

  onMounted(() => {
    if (typeof window !== 'undefined') {
      window.addEventListener('keydown', manejarKeydown, true)
    }
  })

  onBeforeUnmount(() => {
    if (typeof window !== 'undefined') {
      window.removeEventListener('keydown', manejarKeydown, true)
    }
    limpiarBuffer()
    clearTimeout(estadoTimer)
  })

  return {
    sonidoActivo: sonidoActivoGlobal,
    alternarSonido,
    ultimoEscaneo,
    anuncioAccesible,
    notificarEscaneo,
  }
}
