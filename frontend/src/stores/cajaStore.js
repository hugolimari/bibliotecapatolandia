import { computed, ref } from 'vue'
import { defineStore } from 'pinia'
import api, { extraerMensajeError } from '../services/api'

export const useCajaStore = defineStore('caja', () => {
  const cajaActual = ref(null)
  const cargando = ref(false)
  const error = ref('')
  const inicializada = ref(false)
  let cargaEnCurso = null

  const tieneCajaAbierta = computed(() => Boolean(cajaActual.value && cajaActual.value.abierta))

  async function cargarCajaActual() {
    if (cargaEnCurso) {
      return cargaEnCurso
    }

    cargando.value = true
    error.value = ''

    cargaEnCurso = (async () => {
      try {
        const { data } = await api.get('/cajas/actual')
        cajaActual.value = data || null
        inicializada.value = true
        return cajaActual.value
      } catch (err) {
        error.value = extraerMensajeError(err, 'No se pudo consultar el estado de la caja.')
        return cajaActual.value
      } finally {
        cargando.value = false
        cargaEnCurso = null
      }
    })()

    return cargaEnCurso
  }

  async function abrirCaja(montoInicial, observacionApertura = null) {
    cargando.value = true
    error.value = ''
    try {
      const payload = {
        monto_inicial: Number(montoInicial),
      }
      const motivo = typeof observacionApertura === 'string' ? observacionApertura.trim() : ''
      if (motivo) {
        payload.observacion_apertura = motivo
      }
      const { data } = await api.post('/cajas/abrir', payload)
      cajaActual.value = data
      inicializada.value = true
      return data
    } catch (err) {
      error.value = extraerMensajeError(err, 'No se pudo abrir la caja.')
      throw err
    } finally {
      cargando.value = false
    }
  }

  async function cerrarCaja(cajaId, montoFinalDeclarado) {
    cargando.value = true
    error.value = ''
    try {
      const { data } = await api.post(`/cajas/${cajaId}/cerrar`, {
        monto_final_declarado: Number(montoFinalDeclarado),
      })
      cajaActual.value = null
      inicializada.value = true
      return data
    } catch (err) {
      error.value = extraerMensajeError(err, 'No se pudo cerrar la caja.')
      throw err
    } finally {
      cargando.value = false
    }
  }

  function limpiar() {
    cajaActual.value = null
    error.value = ''
    inicializada.value = false
    cargaEnCurso = null
  }

  return {
    cajaActual,
    cargando,
    error,
    inicializada,
    tieneCajaAbierta,
    cargarCajaActual,
    abrirCaja,
    cerrarCaja,
    limpiar,
  }
})
