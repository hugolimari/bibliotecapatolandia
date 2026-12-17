import { reactive, ref } from 'vue'
import { defineStore } from 'pinia'
import api, { extraerMensajeError } from '../services/api'

const CATEGORIAS_BASE = [
  'Programación',
  'Literatura',
  'Ciencia y Tecnología',
  'Historia y Filosofía',
  'Negocios y Economía',
]

export const useCatalogoStore = defineStore('catalogo', () => {
  const libros = ref([])
  const categorias = ref([...CATEGORIAS_BASE])
  const cargando = ref(false)
  const error = ref('')

  const filtros = reactive({
    q: '',
    categoria: '',
    disponible_venta: false,
    disponible_sala: false,
  })

  const paginacion = reactive({
    current_page: 1,
    last_page: 1,
    per_page: 12,
    total: 0,
    from: 0,
    to: 0,
  })

  function actualizarCategoriasDesdeLibros(lista) {
    const conjunto = new Set(categorias.value.length > 0 ? categorias.value : CATEGORIAS_BASE)
    for (const libro of lista) {
      if (libro?.categoria) {
        conjunto.add(libro.categoria)
      }
    }
    categorias.value = Array.from(conjunto)
  }

  function asignarPaginacionDesdeLista(lista) {
    paginacion.current_page = 1
    paginacion.last_page = 1
    paginacion.total = lista.length
    paginacion.from = lista.length > 0 ? 1 : 0
    paginacion.to = lista.length
  }

  let solicitudActual = 0
  let controladorActual = null

  async function cargarLibros(filtrosPersonalizados = null, pagina = 1) {
    solicitudActual += 1
    const miSolicitud = solicitudActual

    if (controladorActual) {
      controladorActual.abort()
    }
    controladorActual = new AbortController()

    cargando.value = true
    error.value = ''

    const f = filtrosPersonalizados ?? filtros
    const paginaSolicitada = Math.max(1, Number(pagina) || 1)
    const params = {
      per_page: paginacion.per_page,
      page: paginaSolicitada,
    }

    if (f.q && f.q.trim() !== '') {
      params.q = f.q.trim()
    }
    if (f.categoria && f.categoria.trim() !== '') {
      params.categoria = f.categoria.trim()
    }
    if (f.disponible_venta) {
      params.disponible_venta = 1
    }
    if (f.disponible_sala) {
      params.disponible_sala = 1
    }

    try {
      const { data } = await api.get('/catalogo', {
        params,
        signal: controladorActual.signal,
      })
      if (miSolicitud !== solicitudActual) {
        return libros.value
      }

      if (Array.isArray(data)) {
        libros.value = data
        asignarPaginacionDesdeLista(data)
      } else if (data && Array.isArray(data.data)) {
        libros.value = data.data
        paginacion.current_page = Number(data.current_page) || paginaSolicitada
        paginacion.last_page = Math.max(1, Number(data.last_page) || 1)
        paginacion.per_page = Number(data.per_page) || paginacion.per_page
        paginacion.total = Number(data.total) || data.data.length
        paginacion.from = Number(data.from) || (data.data.length > 0 ? 1 : 0)
        paginacion.to = Number(data.to) || data.data.length
      } else {
        libros.value = []
        asignarPaginacionDesdeLista([])
        error.value = 'La respuesta del catálogo no tiene el formato esperado.'
        return []
      }

      actualizarCategoriasDesdeLibros(libros.value)
      return libros.value
    } catch (err) {
      if (err?.code === 'ERR_CANCELED' || err?.name === 'CanceledError' || miSolicitud !== solicitudActual) {
        return libros.value
      }
      libros.value = []
      asignarPaginacionDesdeLista([])
      error.value = extraerMensajeError(err, 'No se pudo cargar el catálogo.')
      return []
    } finally {
      if (miSolicitud === solicitudActual) {
        cargando.value = false
      }
    }
  }

  async function obtenerLibro(id) {
    const { data } = await api.get(`/catalogo/${id}`)
    return data
  }

  function limpiarFiltros() {
    filtros.q = ''
    filtros.categoria = ''
    filtros.disponible_venta = false
    filtros.disponible_sala = false
  }

  return {
    libros,
    categorias,
    cargando,
    error,
    filtros,
    paginacion,
    cargarLibros,
    obtenerLibro,
    limpiarFiltros,
  }
})
