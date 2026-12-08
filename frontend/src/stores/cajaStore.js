import { computed, ref } from 'vue'
import { defineStore } from 'pinia'
import api, { extraerMensajeError } from '../services/api'

export const useCajaStore = defineStore('caja', () => {
  const cajaActual = ref(null)
  const cargando = ref(false)
  const error = ref('')

  const tieneCajaAbierta = computed(() => Boolean(cajaActual.value && cajaActual.value.abierta))

  async function cargarCajaActual() {
    cargando.value = true
    error.value = ''
    try {
      const { data } = await api.get('/cajas/actual')
      cajaActual.value = data || null
      return cajaActual.value
    } catch (err) {
      error.value = extraerMensajeError(err, 'No se pudo consultar el estado de la caja.')
      cajaActual.value = null
      return null
    } finally {
      cargando.value = false
    }
  }

  async function abrirCaja(montoInicial) {
    cargando.value = true
    error.value = ''
    try {
      const { data } = await api.post('/cajas/abrir', {
        monto_inicial: Number(montoInicial),
      })
      cajaActual.value = data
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
  }

  return {
    cajaActual,
    cargando,
    error,
    tieneCajaAbierta,
    cargarCajaActual,
    abrirCaja,
    cerrarCaja,
    limpiar,
  }
})
