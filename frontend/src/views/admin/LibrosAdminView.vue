<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import {
  AlertCircle,
  CheckCircle2,
  ChevronLeft,
  ChevronRight,
  ImagePlus,
  Pencil,
  Plus,
  Search,
  Sparkles,
  Trash2,
  X,
} from 'lucide-vue-next'
import PortadaLibro from '../../components/PortadaLibro.vue'
import api, { extraerMensajeError } from '../../services/api'
import { abrirDialogo, cerrarDialogo, manejarCancelDialogo, manejarClickBackdrop } from '../../utils/dialog'
import { formatearBs } from '../../utils/format'
import {
  LIMITE_SINOPSIS_LIBRO,
  LIMITE_TITULO_LIBRO,
  MENSAJE_AUTOR_LIBRO,
  MENSAJE_ISBN,
  MENSAJE_TITULO_LIBRO,
  PATRON_AUTOR_LIBRO,
  PATRON_TITULO_LIBRO,
  aplicarSanitizacionInput,
  esIsbnValido,
  sanitizarAutorLibro,
  sanitizarIsbn,
} from '../../utils/validacion'

const libros = ref([])
const cargando = ref(false)
const busqueda = ref('')
const categoriaFiltro = ref('')

const paginacion = reactive({
  current_page: 1,
  last_page: 1,
  per_page: 10,
  total: 0,
  from: 0,
  to: 0,
})

const errorGeneral = ref('')
const mensajeExito = ref('')

const dialogFormRef = ref(null)
const dialogEliminarRef = ref(null)
const dialogStockRef = ref(null)
const modoEdicion = ref(false)
const libroEditandoId = ref(null)
const libroAEliminar = ref(null)
const libroStock = ref(null)
const guardando = ref(false)
const guardandoStock = ref(false)
const errorModal = ref('')
const errorStock = ref('')
const formStock = reactive({
  cantidad_venta: 0,
  cantidad_sala: 0,
})
const inputPortadaRef = ref(null)
const archivoPortada = ref(null)
const previewArchivoUrl = ref('')
const eliminarPortada = ref(false)
const buscandoPortada = ref(false)
const mensajeBusquedaPortada = ref('')

const categoriasBase = [
  'Programación',
  'Literatura',
  'Ciencia y Tecnología',
  'Historia y Filosofía',
  'Negocios y Economía',
]
const categoriasRegistradas = ref(new Set(categoriasBase))

const form = reactive({
  isbn: '',
  titulo: '',
  autor: '',
  categoria: '',
  descripcion: '',
  portada_url: '',
  precio_venta: '0.00',
  stock_venta: 0,
  stock_sala: 0,
})

const previewPortadaActiva = computed(() => {
  if (previewArchivoUrl.value) return previewArchivoUrl.value
  if (eliminarPortada.value) return null
  return form.portada_url.trim() || null
})

const categoriasDisponibles = computed(() => Array.from(categoriasRegistradas.value))

const cantidadVentaNormalizada = computed(() => {
  const n = Number(formStock.cantidad_venta)
  return Number.isInteger(n) && n > 0 ? n : 0
})

const cantidadSalaNormalizada = computed(() => {
  const n = Number(formStock.cantidad_sala)
  return Number.isInteger(n) && n > 0 ? n : 0
})

const totalExistenciasAAgregar = computed(
  () => cantidadVentaNormalizada.value + cantidadSalaNormalizada.value,
)

const paginasVisibles = computed(() => {
  const total = paginacion.last_page
  const actual = paginacion.current_page
  if (total <= 7) {
    return Array.from({ length: total }, (_, idx) => idx + 1)
  }

  const paginas = [1]
  const inicio = Math.max(2, actual - 1)
  const fin = Math.min(total - 1, actual + 1)

  if (inicio > 2) paginas.push('...')
  for (let p = inicio; p <= fin; p += 1) {
    paginas.push(p)
  }
  if (fin < total - 1) paginas.push('...')
  paginas.push(total)

  return paginas
})

let debounceTimer = null
let solicitudActual = 0
let controladorActual = null

async function cargarLibros(pagina = paginacion.current_page) {
  solicitudActual += 1
  const miSolicitud = solicitudActual

  if (controladorActual) {
    controladorActual.abort()
  }
  controladorActual = new AbortController()

  cargando.value = true
  errorGeneral.value = ''

  const paginaSolicitada = Math.max(1, Number(pagina) || 1)
  const params = {
    per_page: paginacion.per_page,
    page: paginaSolicitada,
  }
  if (busqueda.value.trim()) {
    params.q = busqueda.value.trim()
  }
  if (categoriaFiltro.value) {
    params.categoria = categoriaFiltro.value
  }

  try {
    const { data } = await api.get('/libros', {
      params,
      signal: controladorActual.signal,
    })

    if (miSolicitud !== solicitudActual) return

    if (Array.isArray(data)) {
      libros.value = data
      paginacion.current_page = 1
      paginacion.last_page = 1
      paginacion.total = data.length
      paginacion.from = data.length > 0 ? 1 : 0
      paginacion.to = data.length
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
    }

    for (const l of libros.value) {
      if (l?.categoria) categoriasRegistradas.value.add(l.categoria)
    }
  } catch (err) {
    if (err?.code === 'ERR_CANCELED' || err?.name === 'CanceledError' || miSolicitud !== solicitudActual) {
      return
    }
    errorGeneral.value = extraerMensajeError(err, 'No se pudo cargar el inventario de libros.')
  } finally {
    if (miSolicitud === solicitudActual) {
      cargando.value = false
    }
  }
}

watch(busqueda, () => {
  clearTimeout(debounceTimer)
  debounceTimer = setTimeout(() => {
    cargarLibros(1)
  }, 240)
})

watch(categoriaFiltro, () => {
  cargarLibros(1)
})

function irAPagina(pagina) {
  if (typeof pagina !== 'number' || pagina < 1 || pagina > paginacion.last_page) return
  if (pagina === paginacion.current_page) return
  cargarLibros(pagina)
}

function cambiarPorPagina(event) {
  paginacion.per_page = Number(event.target.value) || 10
  cargarLibros(1)
}

function limpiarEstadoPortada() {
  if (previewArchivoUrl.value) {
    URL.revokeObjectURL(previewArchivoUrl.value)
  }
  previewArchivoUrl.value = ''
  archivoPortada.value = null
  eliminarPortada.value = false
  mensajeBusquedaPortada.value = ''
  if (inputPortadaRef.value) {
    inputPortadaRef.value.value = ''
  }
}

function abrirModalCrear() {
  modoEdicion.value = false
  libroEditandoId.value = null
  errorModal.value = ''
  limpiarEstadoPortada()
  form.isbn = ''
  form.titulo = ''
  form.autor = ''
  form.categoria = ''
  form.descripcion = ''
  form.portada_url = ''
  form.precio_venta = '0.00'
  form.stock_venta = 0
  form.stock_sala = 0
  abrirDialogo(dialogFormRef.value)
}

function abrirModalEditar(libro) {
  modoEdicion.value = true
  libroEditandoId.value = libro.id
  errorModal.value = ''
  limpiarEstadoPortada()
  form.isbn = libro.isbn
  form.titulo = libro.titulo
  form.autor = libro.autor
  if (libro.categoria) {
    categoriasRegistradas.value.add(libro.categoria)
  }
  form.categoria = libro.categoria || ''
  form.descripcion = libro.descripcion || ''
  form.portada_url = libro.portada_url || ''
  form.precio_venta = String(libro.precio_venta)
  form.stock_venta = Number(libro.stock_venta)
  form.stock_sala = Number(libro.stock_sala)
  abrirDialogo(dialogFormRef.value)
}

function cerrarModalForm() {
  cerrarDialogo(dialogFormRef.value, limpiarEstadoPortada)
}

function seleccionarArchivoPortada(event) {
  const archivo = event.target?.files?.[0]
  if (!archivo) return

  if (archivo.size > 2 * 1024 * 1024) {
    errorModal.value = 'La imagen de portada no debe superar 2 MB.'
    if (inputPortadaRef.value) inputPortadaRef.value.value = ''
    return
  }

  errorModal.value = ''
  mensajeBusquedaPortada.value = ''
  if (previewArchivoUrl.value) {
    URL.revokeObjectURL(previewArchivoUrl.value)
  }
  archivoPortada.value = archivo
  previewArchivoUrl.value = URL.createObjectURL(archivo)
  eliminarPortada.value = false
}

function quitarPortadaModal() {
  limpiarEstadoPortada()
  form.portada_url = ''
  eliminarPortada.value = true
}

async function buscarPortadaPorIsbn() {
  const isbn = form.isbn.trim()
  if (!isbn) {
    mensajeBusquedaPortada.value = 'Ingresa primero el ISBN del libro.'
    return
  }
  if (!esIsbnValido(isbn)) {
    mensajeBusquedaPortada.value = MENSAJE_ISBN
    return
  }

  buscandoPortada.value = true
  mensajeBusquedaPortada.value = ''
  errorModal.value = ''

  try {
    const { data } = await api.get('/libros/buscar-portada', { params: { isbn } })
    if (data?.encontrada && data?.portada_url) {
      limpiarEstadoPortada()
      form.portada_url = data.portada_url
      mensajeBusquedaPortada.value = `Portada encontrada (${data.fuente || 'catálogo externo'}). Al guardar se descargará en tu equipo.`
    } else {
      mensajeBusquedaPortada.value = 'No se encontró portada automática para ese ISBN. Puedes subir una imagen desde tu PC.'
    }
  } catch (err) {
    mensajeBusquedaPortada.value = extraerMensajeError(err, 'No se pudo consultar la portada en línea.')
  } finally {
    buscandoPortada.value = false
  }
}


async function guardarLibro() {
  errorModal.value = ''
  mensajeExito.value = ''

  const isbnLimpio = form.isbn.trim()
  if (!esIsbnValido(isbnLimpio)) {
    errorModal.value = MENSAJE_ISBN
    return
  }

  guardando.value = true

  const tituloLimpio = form.titulo.trim()
  const categoriaLimpia = form.categoria.trim()
  const formData = new FormData()
  formData.append('isbn', isbnLimpio)
  formData.append('titulo', tituloLimpio)
  formData.append('autor', form.autor.trim())
  formData.append('categoria', categoriaLimpia)
  formData.append('descripcion', form.descripcion.trim())
  formData.append('precio_venta', String(Number(form.precio_venta)))
  formData.append('stock_venta', String(Number(form.stock_venta)))
  formData.append('stock_sala', String(Number(form.stock_sala)))

  if (archivoPortada.value) {
    formData.append('portada', archivoPortada.value)
  } else if (eliminarPortada.value) {
    formData.append('eliminar_portada', '1')
    formData.append('portada_url', '')
  } else {
    formData.append('portada_url', form.portada_url.trim())
  }

  try {
    if (modoEdicion.value && libroEditandoId.value) {
      formData.append('_method', 'PUT')
      await api.post(`/libros/${libroEditandoId.value}`, formData, {
        headers: { 'Content-Type': undefined },
      })
      mensajeExito.value = `Libro "${tituloLimpio}" actualizado correctamente.`
    } else {
      await api.post('/libros', formData, {
        headers: { 'Content-Type': undefined },
      })
      mensajeExito.value = `Libro "${tituloLimpio}" creado correctamente.`
    }
    if (categoriaLimpia) {
      categoriasRegistradas.value.add(categoriaLimpia)
    }
    await cerrarDialogo(dialogFormRef.value, limpiarEstadoPortada)
    await cargarLibros(modoEdicion.value ? paginacion.current_page : 1)
  } catch (err) {
    errorModal.value = extraerMensajeError(err, 'No se pudo guardar el libro.')
  } finally {
    guardando.value = false
  }
}

function abrirConfirmacionEliminar(libro) {
  libroAEliminar.value = libro
  errorGeneral.value = ''
  abrirDialogo(dialogEliminarRef.value)
}

function abrirModalStock(libro) {
  libroStock.value = libro
  formStock.cantidad_venta = 0
  formStock.cantidad_sala = 0
  errorStock.value = ''
  errorGeneral.value = ''
  abrirDialogo(dialogStockRef.value)
}

function limpiarEstadoStock() {
  libroStock.value = null
  formStock.cantidad_venta = 0
  formStock.cantidad_sala = 0
  errorStock.value = ''
}

function cerrarModalStock() {
  cerrarDialogo(dialogStockRef.value, limpiarEstadoStock)
}

async function guardarExistencias() {
  if (!libroStock.value) return
  const venta = Number(formStock.cantidad_venta)
  const sala = Number(formStock.cantidad_sala)

  if (!Number.isInteger(venta) || venta < 0 || !Number.isInteger(sala) || sala < 0) {
    errorStock.value = 'Ingresa solo números enteros mayores o iguales a 0.'
    return
  }
  if (venta + sala <= 0) {
    errorStock.value = 'Debes ingresar al menos una unidad para venta o sala.'
    return
  }

  const objetivo = libroStock.value
  errorStock.value = ''
  mensajeExito.value = ''
  guardandoStock.value = true

  try {
    await api.post(`/libros/${objetivo.id}/existencias`, {
      cantidad_venta: venta,
      cantidad_sala: sala,
    })

    const partes = []
    if (venta > 0) partes.push(`+${venta} venta`)
    if (sala > 0) partes.push(`+${sala} sala`)
    mensajeExito.value = `Existencias de "${objetivo.titulo}" actualizadas (${partes.join(', ')}).`

    await cerrarDialogo(dialogStockRef.value, limpiarEstadoStock)
    await cargarLibros(paginacion.current_page)
  } catch (err) {
    errorStock.value = extraerMensajeError(err, 'No se pudieron agregar las existencias.')
  } finally {
    guardandoStock.value = false
  }
}

function limpiarLibroAEliminar() {
  libroAEliminar.value = null
}

function cerrarModalEliminar() {
  cerrarDialogo(dialogEliminarRef.value, limpiarLibroAEliminar)
}

async function confirmarEliminar() {
  if (!libroAEliminar.value) return
  const objetivo = libroAEliminar.value
  await cerrarDialogo(dialogEliminarRef.value, limpiarLibroAEliminar)
  errorGeneral.value = ''
  mensajeExito.value = ''

  try {
    await api.delete(`/libros/${objetivo.id}`)
    mensajeExito.value = `Libro "${objetivo.titulo}" eliminado.`
    const paginaObjetivo =
      libros.value.length <= 1 && paginacion.current_page > 1
        ? paginacion.current_page - 1
        : paginacion.current_page
    await cargarLibros(paginaObjetivo)
  } catch (err) {
    errorGeneral.value = extraerMensajeError(err, 'No se pudo eliminar el libro.')
  }
}

onMounted(() => {
  cargarLibros(1)
})

onBeforeUnmount(() => {
  clearTimeout(debounceTimer)
  if (controladorActual) {
    controladorActual.abort()
  }
  limpiarEstadoPortada()
})
</script>

<template>
  <div class="space-y-6">
    <header class="flex flex-wrap items-end justify-between gap-3 border-b border-borde pb-4">
      <div>
        <p class="font-mono text-[0.6875rem] uppercase tracking-[0.12em] text-mist">
          Catálogo e inventario
        </p>
        <h1 class="mt-1 font-serif text-3xl font-semibold tracking-tight text-espresso">
          Administración de Libros
        </h1>
        <p class="mt-1 text-sm text-mist">
          Gestión completa de títulos, precios de venta y existencias para librería y sala de lectura.
        </p>
      </div>

      <button type="button" class="btn-primario" @click="abrirModalCrear">
        <Plus class="h-4 w-4 text-parchment" :stroke-width="1.75" aria-hidden="true" />
        <span>Nuevo libro</span>
      </button>
    </header>

    <div v-if="errorGeneral" role="alert" class="alerta-error">
      <AlertCircle class="h-4 w-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
      <span>{{ errorGeneral }}</span>
    </div>

    <div v-if="mensajeExito" role="status" class="alerta-exito">
      <CheckCircle2 class="h-4 w-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
      <span>{{ mensajeExito }}</span>
    </div>

    <section role="search" aria-label="Buscar en inventario" class="panel-editorial p-4">
      <div class="grid gap-3 sm:grid-cols-3">
        <div class="sm:col-span-2">
          <label for="admin-libros-q" class="label-editorial">Buscar en inventario</label>
          <div class="relative">
            <Search
              class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-mist"
              :stroke-width="1.75"
              aria-hidden="true"
            />
            <input
              id="admin-libros-q"
              v-model="busqueda"
              type="search"
              placeholder="Título, autor o ISBN..."
              class="input-editorial pl-9"
            />
          </div>
        </div>
        <div>
          <label for="admin-libros-cat" class="label-editorial">Categoría</label>
          <select id="admin-libros-cat" v-model="categoriaFiltro" class="input-editorial">
            <option value="">Todas</option>
            <option v-for="cat in categoriasDisponibles" :key="cat" :value="cat">
              {{ cat }}
            </option>
          </select>
        </div>
      </div>
    </section>

    <section class="panel-editorial overflow-hidden">
      <div class="flex flex-wrap items-center justify-between gap-2 border-b border-borde px-5 py-3.5">
        <h2 id="tabla-admin-libros-titulo" class="font-serif text-xl font-semibold text-espresso">
          Inventario registrado
        </h2>
        <span class="font-mono text-xs text-mist">{{ paginacion.total }} títulos</span>
      </div>

      <div tabindex="0" role="region" aria-labelledby="tabla-admin-libros-titulo" class="tabla-wrapper-paginada">
        <table class="tabla-operativa">
          <thead>
            <tr>
              <th scope="col">ISBN</th>
              <th scope="col">Título y Autor</th>
              <th scope="col">Categoría</th>
              <th scope="col" class="text-right">Precio</th>
              <th scope="col" class="text-center">Venta</th>
              <th scope="col" class="text-center">Sala</th>
              <th scope="col" class="text-right">Acciones</th>
            </tr>
          </thead>
          <tbody class="bg-superficie">
            <tr v-if="cargando">
              <td colspan="7" class="py-8 text-center font-mono text-xs text-mist">Cargando libros...</td>
            </tr>
            <tr v-else-if="libros.length === 0">
              <td colspan="7" class="py-8 text-center text-sm text-mist">No hay libros para mostrar.</td>
            </tr>
            <tr v-for="libro in libros" :key="libro.id">
              <td class="whitespace-nowrap font-mono text-xs text-mist">{{ libro.isbn }}</td>
              <td>
                <div class="flex items-center gap-3">
                  <PortadaLibro
                    :titulo="libro.titulo"
                    :autor="libro.autor"
                    :categoria="libro.categoria"
                    :portada-url="libro.portada_url"
                    tamano="xs"
                    aria-hidden="true"
                  />
                  <div class="min-w-0">
                    <p class="font-semibold text-espresso">{{ libro.titulo }}</p>
                    <p class="text-xs text-mist">{{ libro.autor }}</p>
                  </div>
                </div>
              </td>
              <td class="whitespace-nowrap text-xs text-mist">{{ libro.categoria }}</td>
              <td class="whitespace-nowrap text-right font-mono text-xs font-semibold text-espresso">
                {{ formatearBs(libro.precio_venta) }}
              </td>
              <td class="whitespace-nowrap text-center">
                <span
                  class="rounded-[2px] border px-2 py-0.5 font-mono text-xs font-semibold"
                  :class="
                    libro.stock_venta <= 0
                      ? 'border-alerta-borde bg-alerta-fondo text-alerta'
                      : libro.stock_venta <= 5
                        ? 'border-advertencia-borde bg-advertencia-fondo text-advertencia'
                        : 'border-exito-borde bg-exito-fondo text-exito'
                  "
                >
                  {{ libro.stock_venta }}
                </span>
              </td>
              <td class="whitespace-nowrap text-center">
                <span class="rounded-[2px] border border-borde bg-papel px-2 py-0.5 font-mono text-xs font-semibold text-espresso">
                  {{ libro.stock_sala }}
                </span>
              </td>
              <td class="whitespace-nowrap text-right">
                <div class="inline-flex gap-1.5">
                  <button
                    type="button"
                    class="btn-secundario gap-1 px-2 py-1 text-xs"
                    :aria-label="`Agregar existencias a ${libro.titulo}`"
                    @click="abrirModalStock(libro)"
                  >
                    <Plus class="h-3.5 w-3.5 text-exito" :stroke-width="2.25" aria-hidden="true" />
                    <span>Stock</span>
                  </button>
                  <button
                    type="button"
                    class="btn-secundario px-2.5 py-1 text-xs"
                    @click="abrirModalEditar(libro)"
                  >
                    <Pencil class="h-3.5 w-3.5 text-mist" :stroke-width="1.75" aria-hidden="true" />
                    <span>Editar</span>
                  </button>
                  <button
                    type="button"
                    class="btn-peligro-suave"
                    @click="abrirConfirmacionEliminar(libro)"
                  >
                    <Trash2 class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
                    <span>Eliminar</span>
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Paginación de la tabla de administración -->
      <nav
        v-if="paginacion.total > 0"
        aria-label="Paginación de libros"
        class="flex flex-col items-center justify-between gap-3 border-t border-borde bg-papel px-5 py-3.5 sm:flex-row"
      >
        <div class="flex flex-wrap items-center gap-3 font-mono text-xs text-mist">
          <span>
            Mostrando {{ paginacion.from }}–{{ paginacion.to }} de {{ paginacion.total }} libros
          </span>
          <label class="inline-flex items-center gap-1.5">
            <span>Filas:</span>
            <select
              :value="paginacion.per_page"
              aria-label="Libros por página"
              class="rounded-[4px] border border-borde-fuerte bg-superficie px-2 py-1 font-mono text-xs text-espresso"
              @change="cambiarPorPagina"
            >
              <option :value="10">10</option>
              <option :value="15">15</option>
              <option :value="25">25</option>
            </select>
          </label>
        </div>

        <div v-if="paginacion.last_page > 1" class="flex flex-wrap items-center gap-1.5">
          <button
            type="button"
            :disabled="paginacion.current_page <= 1 || cargando"
            class="btn-secundario px-2.5 py-1 text-xs"
            aria-label="Página anterior"
            @click="irAPagina(paginacion.current_page - 1)"
          >
            <ChevronLeft class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
            <span>Anterior</span>
          </button>

          <template v-for="(item, idx) in paginasVisibles" :key="`admin-pag-${idx}-${item}`">
            <span
              v-if="item === '...'"
              class="px-2 font-mono text-xs text-mist"
              aria-hidden="true"
            >
              …
            </span>
            <button
              v-else
              type="button"
              :disabled="cargando"
              class="min-w-[1.9rem] rounded-[4px] border px-2 py-1 font-mono text-xs font-medium transition-colors"
              :class="
                item === paginacion.current_page
                  ? 'border-midnight bg-midnight text-superficie'
                  : 'border-borde-fuerte bg-superficie text-espresso hover:border-espresso hover:bg-papel-alt'
              "
              :aria-current="item === paginacion.current_page ? 'page' : undefined"
              @click="irAPagina(item)"
            >
              {{ item }}
            </button>
          </template>

          <button
            type="button"
            :disabled="paginacion.current_page >= paginacion.last_page || cargando"
            class="btn-secundario px-2.5 py-1 text-xs"
            aria-label="Página siguiente"
            @click="irAPagina(paginacion.current_page + 1)"
          >
            <span>Siguiente</span>
            <ChevronRight class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
          </button>
        </div>
      </nav>
    </section>

    <!-- Modal Crear / Editar Libro -->
    <dialog
      ref="dialogFormRef"
      closedby="any"
      aria-labelledby="dialog-libro-titulo"
      class="dialog-editorial"
      style="--dialog-max-w: 42rem"
      @cancel="manejarCancelDialogo($event, dialogFormRef, limpiarEstadoPortada)"
      @click="manejarClickBackdrop($event, dialogFormRef, limpiarEstadoPortada)"
    >
      <div class="flex items-center justify-between border-b border-borde pb-3">
        <h2 id="dialog-libro-titulo" class="font-serif text-2xl font-semibold text-espresso">
          {{ modoEdicion ? 'Editar libro' : 'Registrar nuevo libro' }}
        </h2>
        <button
          type="button"
          class="inline-flex h-8 w-8 items-center justify-center rounded-[4px] border border-borde-fuerte text-espresso hover:bg-papel-alt"
          aria-label="Cerrar"
          @click="cerrarModalForm"
        >
          <X class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
        </button>
      </div>

      <div v-if="errorModal" role="alert" class="alerta-error mt-3 px-3 py-2 text-xs">
        {{ errorModal }}
      </div>

      <form class="mt-4 space-y-3.5" @submit.prevent="guardarLibro">
        <div class="grid gap-3 sm:grid-cols-2">
          <div>
            <label for="libro-isbn" class="label-editorial">ISBN</label>
            <input
              id="libro-isbn"
              v-model="form.isbn"
              type="text"
              minlength="10"
              maxlength="30"
              placeholder="Ej. 978-99954-18-21-2"
              :title="MENSAJE_ISBN"
              required
              autofocus
              class="input-editorial font-mono"
              @input="aplicarSanitizacionInput($event, sanitizarIsbn, (v) => (form.isbn = v))"
            />
          </div>
          <div>
            <label for="libro-categoria" class="label-editorial">Categoría</label>
            <select
              id="libro-categoria"
              v-model="form.categoria"
              required
              class="input-editorial"
              :class="!form.categoria ? 'text-mist' : ''"
            >
              <option value="" disabled hidden>Selecciona una categoría</option>
              <option
                v-for="cat in categoriasDisponibles"
                :key="cat"
                :value="cat"
                class="text-espresso"
              >
                {{ cat }}
              </option>
            </select>
          </div>
        </div>

        <div>
          <div class="flex items-center justify-between gap-2">
            <label for="libro-titulo" class="label-editorial">Título</label>
            <span class="font-mono text-[0.6875rem] text-mist">
              {{ form.titulo.length }}/{{ LIMITE_TITULO_LIBRO }}
            </span>
          </div>
          <input
            id="libro-titulo"
            v-model="form.titulo"
            type="text"
            minlength="1"
            :maxlength="LIMITE_TITULO_LIBRO"
            :pattern="PATRON_TITULO_LIBRO"
            :title="MENSAJE_TITULO_LIBRO"
            required
            class="input-editorial"
          />
        </div>

        <div>
          <label for="libro-autor" class="label-editorial">Autor</label>
          <input
            id="libro-autor"
            v-model="form.autor"
            type="text"
            minlength="2"
            maxlength="150"
            :pattern="PATRON_AUTOR_LIBRO"
            :title="MENSAJE_AUTOR_LIBRO"
            required
            class="input-editorial"
            @input="aplicarSanitizacionInput($event, sanitizarAutorLibro, (v) => (form.autor = v))"
          />
        </div>

        <div>
          <div class="flex items-center justify-between gap-2">
            <label for="libro-desc" class="label-editorial">Sinopsis</label>
            <span class="font-mono text-[0.6875rem] text-mist">
              {{ form.descripcion.length }}/{{ LIMITE_SINOPSIS_LIBRO }}
            </span>
          </div>
          <textarea
            id="libro-desc"
            v-model="form.descripcion"
            rows="3"
            :maxlength="LIMITE_SINOPSIS_LIBRO"
            class="input-editorial"
          ></textarea>
        </div>

        <div class="rounded-[4px] border border-borde bg-papel p-3.5">
          <div class="flex flex-col gap-4 sm:flex-row sm:items-start">
            <PortadaLibro
              :titulo="form.titulo || 'Vista previa'"
              :autor="form.autor || 'Autor'"
              :categoria="form.categoria"
              :portada-url="previewPortadaActiva"
              tamano="md"
              aria-hidden="true"
            />
            <div class="min-w-0 flex-1 space-y-2.5">
              <div>
                <p class="label-editorial">Portada del libro (opcional)</p>
                <p class="text-xs text-mist">
                  Sube una imagen desde tu PC (JPG, PNG o WebP, máx. 2 MB) o búscala por ISBN. Si se deja vacía, se usará la portada editorial automática.
                </p>
              </div>

              <div class="flex flex-wrap gap-2">
                <label class="btn-secundario cursor-pointer px-3 py-1.5 text-xs">
                  <ImagePlus class="h-3.5 w-3.5 text-mist" :stroke-width="1.75" aria-hidden="true" />
                  <span>{{ archivoPortada ? 'Cambiar imagen' : 'Subir desde PC' }}</span>
                  <input
                    ref="inputPortadaRef"
                    type="file"
                    accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                    class="sr-only"
                    @change="seleccionarArchivoPortada"
                  />
                </label>

                <button
                  type="button"
                  class="btn-secundario px-3 py-1.5 text-xs"
                  :disabled="buscandoPortada"
                  @click="buscarPortadaPorIsbn"
                >
                  <Sparkles class="h-3.5 w-3.5 text-leather" :stroke-width="1.75" aria-hidden="true" />
                  <span>{{ buscandoPortada ? 'Buscando...' : 'Buscar por ISBN' }}</span>
                </button>

                <button
                  v-if="previewPortadaActiva"
                  type="button"
                  class="btn-peligro-suave px-3 py-1.5 text-xs"
                  @click="quitarPortadaModal"
                >
                  <Trash2 class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
                  <span>Quitar portada</span>
                </button>
              </div>

              <p v-if="archivoPortada" class="font-mono text-[0.6875rem] text-exito">
                Archivo seleccionado: {{ archivoPortada.name }}
              </p>

              <p v-if="mensajeBusquedaPortada" class="text-xs text-mist">
                {{ mensajeBusquedaPortada }}
              </p>

              <div>
                <label for="libro-portada-url" class="label-editorial">Ruta o URL de imagen</label>
                <input
                  id="libro-portada-url"
                  v-model="form.portada_url"
                  type="text"
                  maxlength="500"
                  placeholder="/portadas/... o https://..."
                  class="input-editorial font-mono text-xs"
                  @input="eliminarPortada = false"
                />
              </div>
            </div>
          </div>
        </div>

        <div class="grid gap-3 sm:grid-cols-3">
          <div>
            <label for="libro-precio" class="label-editorial">Precio venta (Bs)</label>
            <input
              id="libro-precio"
              v-model="form.precio_venta"
              type="number"
              step="0.01"
              min="0"
              required
              class="input-editorial font-mono"
            />
          </div>
          <div>
            <label for="libro-stock-venta" class="label-editorial">Existencia venta</label>
            <input
              id="libro-stock-venta"
              v-model="form.stock_venta"
              type="number"
              min="0"
              required
              class="input-editorial font-mono"
            />
          </div>
          <div>
            <label for="libro-stock-sala" class="label-editorial">Existencia sala</label>
            <input
              id="libro-stock-sala"
              v-model="form.stock_sala"
              type="number"
              min="0"
              required
              class="input-editorial font-mono"
            />
          </div>
        </div>

        <div class="flex justify-end gap-2 border-t border-borde pt-4">
          <button type="button" class="btn-secundario" @click="cerrarModalForm">
            Cancelar
          </button>
          <button type="submit" :disabled="guardando" class="btn-primario">
            {{ guardando ? 'Guardando...' : modoEdicion ? 'Guardar cambios' : 'Crear libro' }}
          </button>
        </div>
      </form>
    </dialog>

    <!-- Modal Agregar Existencias -->
    <dialog
      ref="dialogStockRef"
      closedby="any"
      aria-labelledby="dialog-stock-libro-titulo"
      class="dialog-editorial"
      style="--dialog-max-w: 28rem"
      @cancel="manejarCancelDialogo($event, dialogStockRef, limpiarEstadoStock)"
      @click="manejarClickBackdrop($event, dialogStockRef, limpiarEstadoStock)"
    >
      <div class="flex items-center justify-between border-b border-borde pb-3">
        <h2 id="dialog-stock-libro-titulo" class="font-serif text-2xl font-semibold text-espresso">
          Agregar existencias
        </h2>
        <button
          type="button"
          class="inline-flex h-8 w-8 items-center justify-center rounded-[4px] border border-borde-fuerte text-espresso hover:bg-papel-alt"
          aria-label="Cerrar"
          @click="cerrarModalStock"
        >
          <X class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
        </button>
      </div>

      <div v-if="libroStock" class="mt-3 rounded-[2px] border border-borde bg-papel px-3 py-2.5">
        <p class="font-semibold text-espresso">{{ libroStock.titulo }}</p>
        <p class="mt-0.5 text-xs text-mist">
          {{ libroStock.autor }} · <span class="font-mono">{{ libroStock.isbn }}</span>
        </p>
      </div>

      <div v-if="errorStock" role="alert" class="alerta-error mt-3 px-3 py-2 text-xs">
        {{ errorStock }}
      </div>

      <form class="mt-4 space-y-4" @submit.prevent="guardarExistencias">
        <div class="grid gap-3 sm:grid-cols-2">
          <div>
            <label for="stock-agregar-venta" class="label-editorial">Agregar a venta</label>
            <input
              id="stock-agregar-venta"
              v-model.number="formStock.cantidad_venta"
              type="number"
              min="0"
              max="1000000"
              step="1"
              autofocus
              class="input-editorial font-mono"
              @focus="$event.target.select()"
            />
            <p v-if="libroStock" class="mt-1 font-mono text-[0.6875rem] text-mist">
              Actual: {{ libroStock.stock_venta }}
              <span v-if="cantidadVentaNormalizada > 0" class="font-semibold text-exito">
                → {{ Number(libroStock.stock_venta) + cantidadVentaNormalizada }}
              </span>
            </p>
          </div>
          <div>
            <label for="stock-agregar-sala" class="label-editorial">Agregar a sala</label>
            <input
              id="stock-agregar-sala"
              v-model.number="formStock.cantidad_sala"
              type="number"
              min="0"
              max="1000000"
              step="1"
              class="input-editorial font-mono"
              @focus="$event.target.select()"
            />
            <p v-if="libroStock" class="mt-1 font-mono text-[0.6875rem] text-mist">
              Actual: {{ libroStock.stock_sala }}
              <span v-if="cantidadSalaNormalizada > 0" class="font-semibold text-exito">
                → {{ Number(libroStock.stock_sala) + cantidadSalaNormalizada }}
              </span>
            </p>
          </div>
        </div>

        <div class="flex justify-end gap-2 border-t border-borde pt-4">
          <button type="button" class="btn-secundario" @click="cerrarModalStock">
            Cancelar
          </button>
          <button
            type="submit"
            :disabled="guardandoStock || totalExistenciasAAgregar <= 0"
            class="btn-primario"
          >
            {{ guardandoStock ? 'Guardando...' : 'Sumar existencias' }}
          </button>
        </div>
      </form>
    </dialog>

    <!-- Modal Confirmar Eliminación -->
    <dialog
      ref="dialogEliminarRef"
      closedby="any"
      aria-labelledby="dialog-eliminar-libro-titulo"
      class="dialog-editorial"
      style="--dialog-max-w: 28rem"
      @cancel="manejarCancelDialogo($event, dialogEliminarRef, limpiarLibroAEliminar)"
      @click="manejarClickBackdrop($event, dialogEliminarRef, limpiarLibroAEliminar)"
    >
      <h2 id="dialog-eliminar-libro-titulo" class="font-serif text-2xl font-semibold text-espresso">
        ¿Eliminar libro?
      </h2>
      <p class="mt-2 text-sm text-mist">
        Se eliminará <strong class="font-semibold text-espresso">{{ libroAEliminar?.titulo }}</strong>.
        Si posee ventas o registros asociados, el sistema impedirá su eliminación.
      </p>
      <div class="mt-6 flex justify-end gap-2 border-t border-borde pt-4">
        <button type="button" autofocus class="btn-secundario" @click="cerrarModalEliminar">
          Cancelar
        </button>
        <button type="button" class="btn-peligro" @click="confirmarEliminar">
          Eliminar
        </button>
      </div>
    </dialog>
  </div>
</template>
