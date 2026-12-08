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

  function actualizarCategoriasDesdeLibros(lista) {
    const conjunto = new Set(CATEGORIAS_BASE)
    for (const libro of lista) {
      if (libro?.categoria) {
        conjunto.add(libro.categoria)
      }
    }
    categorias.value = Array.from(conjunto)
  }

  async function cargarLibros(filtrosPersonalizados = null) {
    cargando.value = true
    error.value = ''

    const f = filtrosPersonalizados ?? filtros
    const params = {}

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
      const { data } = await api.get('/catalogo', { params })
      if (!Array.isArray(data)) {
        libros.value = []
        error.value = 'La respuesta del catálogo no tiene el formato esperado.'
        return []
      }
      libros.value = data
      if (!params.q && !params.categoria && !params.disponible_venta && !params.disponible_sala) {
        actualizarCategoriasDesdeLibros(libros.value)
      }
      return libros.value
    } catch (err) {
      libros.value = []
      error.value = extraerMensajeError(err, 'No se pudo cargar el catálogo.')
      return []
    } finally {
      cargando.value = false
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
    cargarLibros,
    obtenerLibro,
    limpiarFiltros,
  }
})
