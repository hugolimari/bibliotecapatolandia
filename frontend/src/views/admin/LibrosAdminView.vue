<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'
import {
  AlertCircle,
  CheckCircle2,
  ChevronLeft,
  ChevronRight,
  ClipboardCheck,
  ImagePlus,
  Minus,
  PackagePlus,
  Pencil,
  Plus,
  Printer,
  ScanBarcode,
  Search,
  Sparkles,
  Trash2,
  X,
} from 'lucide-vue-next'
import CodigoBarrasSvg from '../../components/CodigoBarrasSvg.vue'
import IndicadorLector from '../../components/IndicadorLector.vue'
import PortadaLibro from '../../components/PortadaLibro.vue'
import { useBarcodeScanner } from '../../composables/useBarcodeScanner'
import api, { extraerMensajeError } from '../../services/api'
import { coincideIsbn, emitirTonoLector, normalizarIsbnCompacto } from '../../utils/codigosBarra'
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
const buscandoFicha = ref(false)
const mensajeBusquedaFicha = ref('')

// Escaneo en vista principal
const libroEscaneadoBanner = ref(null)

// Modal Recepción de Mercadería por Escaneo
const dialogRecepcionRef = ref(null)
const recepcionAbierta = ref(false)
const destinoRecepcion = ref('venta') // 'venta' | 'sala'
const itemsRecepcion = ref([])
const catalogoRecepcion = ref([])
const isbnManualRecepcion = ref('')
const avisoRecepcion = ref(null)
const guardandoRecepcion = ref(false)
const resumenRecepcion = ref(null)

const totalUnidadesRecepcion = computed(() =>
  itemsRecepcion.value.reduce((acc, item) => acc + item.cantidad, 0),
)

// Modal Etiquetas de Código de Barras
const dialogEtiquetaRef = ref(null)
const libroEtiqueta = ref(null)
const copiasEtiqueta = ref(4)
const incluirPrecioEtiqueta = ref(true)

const indicesEtiquetas = computed(() => {
  const n = Math.min(24, Math.max(1, Number(copiasEtiqueta.value) || 1))
  return Array.from({ length: n }, (_, i) => i + 1)
})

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
  mensajeBusquedaFicha.value = ''
  sugerenciaLibro.value = null
  errorSugerenciaLibro.value = ''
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

function abrirModalCrearConIsbn(isbn) {
  libroEscaneadoBanner.value = null
  abrirModalCrear()
  form.isbn = normalizarIsbnCompacto(isbn) || String(isbn ?? '').trim()
  if (esIsbnValido(form.isbn)) {
    autocompletarFichaPorIsbn()
  }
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

async function autocompletarFichaPorIsbn() {
  const isbnLimpio = normalizarIsbnCompacto(form.isbn) || form.isbn.trim()
  if (!isbnLimpio) {
    mensajeBusquedaFicha.value = 'Ingresa o escanea primero el ISBN del libro.'
    return
  }
  if (!esIsbnValido(isbnLimpio)) {
    mensajeBusquedaFicha.value = MENSAJE_ISBN
    return
  }

  buscandoFicha.value = true
  mensajeBusquedaFicha.value = ''
  errorModal.value = ''

  try {
    const { data } = await api.get('/libros/buscar-ficha', { params: { isbn: isbnLimpio } })
    if (!data?.encontrada) {
      mensajeBusquedaFicha.value = 'No se encontraron datos externos para este ISBN. Completa la ficha manualmente.'
      return
    }

    const campos = []
    if (data.titulo && !form.titulo.trim()) {
      form.titulo = String(data.titulo).slice(0, LIMITE_TITULO_LIBRO)
      campos.push('título')
    }
    if (data.autor && !form.autor.trim()) {
      form.autor = String(data.autor).slice(0, 150)
      campos.push('autor')
    }
    if (data.descripcion && !form.descripcion.trim()) {
      form.descripcion = String(data.descripcion).slice(0, LIMITE_SINOPSIS_LIBRO)
      campos.push('sinopsis')
    }
    if (data.portada_url && !form.portada_url.trim() && !archivoPortada.value) {
      eliminarPortada.value = false
      form.portada_url = data.portada_url
      campos.push('portada')
    }

    if (campos.length > 0) {
      mensajeBusquedaFicha.value = `Autocompletado (${data.fuente || 'catálogo externo'}): ${campos.join(', ')}. Revisa antes de guardar.`
    } else {
      mensajeBusquedaFicha.value = `Se encontró ficha en ${data.fuente || 'catálogo externo'}, pero los campos ya tenían información.`
    }
  } catch (err) {
    mensajeBusquedaFicha.value = extraerMensajeError(err, 'No se pudo consultar la ficha en línea.')
  } finally {
    buscandoFicha.value = false
  }
}

function manejarEnterIsbnModal() {
  if (!modoEdicion.value && esIsbnValido(form.isbn)) {
    autocompletarFichaPorIsbn()
  }
}

async function procesarEscaneoPrincipal(scan) {
  if (scan.tipo !== 'isbn') {
    emitirTonoLector('error')
    notificarEscaneoPrincipal(`Código no válido en inventario: ${scan.raw || scan.valor}`, 'error')
    return
  }

  try {
    const { data } = await api.get('/libros', {
      params: { q: scan.isbn, per_page: 10 },
    })
    const lista = Array.isArray(data) ? data : (Array.isArray(data?.data) ? data.data : [])
    const exacto = lista.find((l) => coincideIsbn(l.isbn, scan.isbn)) ?? null

    if (exacto) {
      libroEscaneadoBanner.value = { encontrado: true, isbn: scan.isbn, libro: exacto }
      busqueda.value = exacto.isbn
      emitirTonoLector('ok')
      notificarEscaneoPrincipal(`Encontrado: ${exacto.titulo}`, 'ok')
    } else {
      libroEscaneadoBanner.value = { encontrado: false, isbn: scan.isbn, libro: null }
      emitirTonoLector('aviso')
      notificarEscaneoPrincipal(`ISBN ${scan.isbn} no registrado`, 'aviso')
    }
  } catch (err) {
    errorGeneral.value = extraerMensajeError(err, 'No se pudo buscar el ISBN escaneado.')
    emitirTonoLector('error')
  }
}

const {
  sonidoActivo,
  alternarSonido,
  ultimoEscaneo: ultimoEscaneoPrincipal,
  anuncioAccesible: anuncioPrincipal,
  notificarEscaneo: notificarEscaneoPrincipal,
} = useBarcodeScanner({
  onScan: procesarEscaneoPrincipal,
  ignorarConDialogoAbierto: true,
})

// Modal Recepción por escaneo
async function abrirModalRecepcion() {
  recepcionAbierta.value = true
  avisoRecepcion.value = null
  resumenRecepcion.value = null
  isbnManualRecepcion.value = ''
  itemsRecepcion.value = []
  abrirDialogo(dialogRecepcionRef.value)

  try {
    const { data } = await api.get('/catalogo')
    catalogoRecepcion.value = Array.isArray(data) ? data : []
  } catch {
    catalogoRecepcion.value = [...libros.value]
  }
}

function limpiarModalRecepcion() {
  recepcionAbierta.value = false
  avisoRecepcion.value = null
  isbnManualRecepcion.value = ''
}

function cerrarModalRecepcion() {
  cerrarDialogo(dialogRecepcionRef.value, limpiarModalRecepcion)
}

async function agregarIsbnARecepcion(isbnRaw) {
  const isbn = normalizarIsbnCompacto(isbnRaw)
  if (!isbn) return

  let libro = catalogoRecepcion.value.find((l) => coincideIsbn(l.isbn, isbn)) ?? null
  if (!libro) {
    try {
      const { data } = await api.get('/libros', { params: { q: isbn, per_page: 5 } })
      const lista = Array.isArray(data) ? data : (Array.isArray(data?.data) ? data.data : [])
      libro = lista.find((l) => coincideIsbn(l.isbn, isbn)) ?? null
      if (libro) {
        catalogoRecepcion.value.push(libro)
      }
    } catch {
      libro = null
    }
  }

  if (!libro) {
    emitirTonoLector('error')
    avisoRecepcion.value = { tipo: 'error', mensaje: `ISBN ${isbn} no está registrado en el inventario.` }
    notificarEscaneoRecepcion(`No registrado: ${isbn}`, 'error')
    return
  }

  const idx = itemsRecepcion.value.findIndex((i) => i.libro.id === libro.id)
  if (idx >= 0) {
    itemsRecepcion.value[idx].cantidad += 1
    const [item] = itemsRecepcion.value.splice(idx, 1)
    itemsRecepcion.value.unshift(item)
  } else {
    itemsRecepcion.value.unshift({ libro, cantidad: 1 })
  }

  emitirTonoLector('ok')
  avisoRecepcion.value = { tipo: 'ok', mensaje: `+1 "${libro.titulo}" agregado a la recepción.` }
  notificarEscaneoRecepcion(`+1 ${libro.titulo}`, 'ok')
}

function agregarManualRecepcion() {
  const q = isbnManualRecepcion.value.trim()
  if (!q) return
  isbnManualRecepcion.value = ''
  agregarIsbnARecepcion(q)
}

function cambiarCantidadRecepcion(libroId, delta) {
  const idx = itemsRecepcion.value.findIndex((i) => i.libro.id === libroId)
  if (idx === -1) return
  const nueva = itemsRecepcion.value[idx].cantidad + delta
  if (nueva <= 0) {
    itemsRecepcion.value.splice(idx, 1)
  } else {
    itemsRecepcion.value[idx].cantidad = nueva
  }
}

function quitarItemRecepcion(libroId) {
  itemsRecepcion.value = itemsRecepcion.value.filter((i) => i.libro.id !== libroId)
}

async function confirmarRecepcion() {
  if (itemsRecepcion.value.length === 0 || guardandoRecepcion.value) return
  guardandoRecepcion.value = true
  avisoRecepcion.value = null
  resumenRecepcion.value = null

  const exitos = []
  const fallos = []
  const pendientes = []

  for (const item of itemsRecepcion.value) {
    const payload =
      destinoRecepcion.value === 'venta'
        ? { cantidad_venta: item.cantidad }
        : { cantidad_sala: item.cantidad }
    try {
      await api.post(`/libros/${item.libro.id}/existencias`, payload)
      exitos.push(`${item.libro.titulo} (+${item.cantidad})`)
    } catch (err) {
      fallos.push(`${item.libro.titulo}: ${extraerMensajeError(err, 'Error al actualizar stock')}`)
      pendientes.push(item)
    }
  }

  itemsRecepcion.value = pendientes
  guardandoRecepcion.value = false
  resumenRecepcion.value = { exitos, fallos }

  if (exitos.length > 0) {
    mensajeExito.value = `Recepción registrada en stock de ${destinoRecepcion.value}: ${exitos.length} ${exitos.length === 1 ? 'título' : 'títulos'} actualizado(s).`
    await cargarLibros(paginacion.current_page)
  }
}

const {
  ultimoEscaneo: ultimoEscaneoRecepcion,
  anuncioAccesible: anuncioRecepcion,
  notificarEscaneo: notificarEscaneoRecepcion,
} = useBarcodeScanner({
  habilitado: () => recepcionAbierta.value,
  ignorarConDialogoAbierto: false,
  onScan(scan) {
    if (scan.tipo === 'isbn') {
      agregarIsbnARecepcion(scan.isbn)
    } else {
      emitirTonoLector('error')
      avisoRecepcion.value = { tipo: 'error', mensaje: `Código no válido para recepción: ${scan.raw || scan.valor}` }
    }
  },
})

// Modal Etiquetas
function abrirModalEtiqueta(libro) {
  libroEtiqueta.value = libro
  copiasEtiqueta.value = 4
  incluirPrecioEtiqueta.value = true
  abrirDialogo(dialogEtiquetaRef.value)
}

function limpiarModalEtiqueta() {
  libroEtiqueta.value = null
}

function cerrarModalEtiqueta() {
  cerrarDialogo(dialogEtiquetaRef.value, limpiarModalEtiqueta)
}

function imprimirEtiquetas() {
  window.print()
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

const sugiriendoLibro = ref(false)
const sugerenciaLibro = ref(null)
const errorSugerenciaLibro = ref('')

async function sugerirMetadatosLibro() {
  if (!form.titulo.trim() || sugiriendoLibro.value) {
    errorSugerenciaLibro.value = 'Escribe al menos el título del libro para generar sugerencias.'
    return
  }
  sugiriendoLibro.value = true
  errorSugerenciaLibro.value = ''
  sugerenciaLibro.value = null
  try {
    const { data } = await api.post('/ia/sugerir-libro', {
      titulo: form.titulo.trim(),
      autor: form.autor.trim(),
      descripcion: form.descripcion.trim(),
    })
    sugerenciaLibro.value = data
    if (data?.categoria_sugerida && !form.categoria.trim()) {
      form.categoria = data.categoria_sugerida
    }
    if (data?.precio_sugerido && (!form.precio_venta || Number(form.precio_venta) <= 0)) {
      form.precio_venta = data.precio_sugerido
    }
  } catch (err) {
    errorSugerenciaLibro.value = extraerMensajeError(err, 'No se pudieron obtener sugerencias IA.')
  } finally {
    sugiriendoLibro.value = false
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
    <div class="space-y-6" :class="{ 'no-print': Boolean(libroEtiqueta) }">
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

      <div class="flex flex-wrap items-center gap-2">
        <IndicadorLector
          :sonido-activo="sonidoActivo"
          :ultimo-escaneo="ultimoEscaneoPrincipal"
          :anuncio-accesible="anuncioPrincipal"
          etiqueta="Lector listo"
          @alternar-sonido="alternarSonido"
        />

        <RouterLink to="/admin/auditoria" class="btn-secundario text-xs">
          <ClipboardCheck class="h-4 w-4 text-mist" :stroke-width="1.75" aria-hidden="true" />
          <span>Auditoría física</span>
        </RouterLink>

        <button type="button" class="btn-secundario text-xs" @click="abrirModalRecepcion">
          <PackagePlus class="h-4 w-4 text-exito" :stroke-width="1.75" aria-hidden="true" />
          <span>Recepción por escaneo</span>
        </button>

        <button type="button" class="btn-primario text-xs" @click="abrirModalCrear">
          <Plus class="h-4 w-4 text-parchment" :stroke-width="1.75" aria-hidden="true" />
          <span>Nuevo libro</span>
        </button>
      </div>
    </header>

    <div
      v-if="libroEscaneadoBanner"
      role="status"
      class="flex flex-wrap items-center justify-between gap-3 rounded-[2px] border px-4 py-3 text-xs"
      :class="
        libroEscaneadoBanner.encontrado
          ? 'border-exito-borde bg-exito-fondo text-espresso'
          : 'border-advertencia-borde bg-advertencia-fondo text-espresso'
      "
    >
      <div v-if="libroEscaneadoBanner.encontrado" class="min-w-0">
        <p class="font-mono text-[0.6875rem] font-semibold uppercase tracking-wider text-exito">
          Libro encontrado por escaneo
        </p>
        <p class="mt-0.5 text-sm font-semibold text-espresso">
          {{ libroEscaneadoBanner.libro.titulo }}
        </p>
        <p class="font-mono text-[0.6875rem] text-mist">
          {{ libroEscaneadoBanner.libro.isbn }} · Venta: {{ libroEscaneadoBanner.libro.stock_venta }} · Sala: {{ libroEscaneadoBanner.libro.stock_sala }}
        </p>
      </div>
      <div v-else class="min-w-0">
        <p class="font-mono text-[0.6875rem] font-semibold uppercase tracking-wider text-advertencia">
          ISBN no registrado
        </p>
        <p class="mt-0.5 text-sm text-espresso">
          El código <span class="font-mono font-semibold">{{ libroEscaneadoBanner.isbn }}</span> no existe en tu catálogo.
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <template v-if="libroEscaneadoBanner.encontrado">
          <button type="button" class="btn-secundario px-2.5 py-1 text-xs" @click="abrirModalStock(libroEscaneadoBanner.libro)">
            <Plus class="h-3.5 w-3.5 text-exito" :stroke-width="2" aria-hidden="true" />
            <span>Existencias</span>
          </button>
          <button type="button" class="btn-secundario px-2.5 py-1 text-xs" @click="abrirModalEditar(libroEscaneadoBanner.libro)">
            <Pencil class="h-3.5 w-3.5 text-mist" :stroke-width="1.75" aria-hidden="true" />
            <span>Editar</span>
          </button>
          <button type="button" class="btn-secundario px-2.5 py-1 text-xs" @click="abrirModalEtiqueta(libroEscaneadoBanner.libro)">
            <ScanBarcode class="h-3.5 w-3.5 text-mist" :stroke-width="1.75" aria-hidden="true" />
            <span>Etiqueta</span>
          </button>
        </template>
        <button
          v-else
          type="button"
          class="btn-primario px-3 py-1.5 text-xs"
          @click="abrirModalCrearConIsbn(libroEscaneadoBanner.isbn)"
        >
          <Plus class="h-3.5 w-3.5 text-parchment" :stroke-width="2" aria-hidden="true" />
          <span>Crear libro con este ISBN</span>
        </button>
        <button
          type="button"
          class="inline-flex h-7 w-7 items-center justify-center rounded-[4px] border border-borde-fuerte bg-superficie text-mist hover:text-espresso"
          aria-label="Cerrar aviso"
          @click="libroEscaneadoBanner = null"
        >
          <X class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
        </button>
      </div>
    </div>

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
              data-scanner-input="true"
              placeholder="Título, autor o escanea ISBN..."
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
                    :aria-label="`Imprimir etiqueta de ${libro.titulo}`"
                    @click="abrirModalEtiqueta(libro)"
                  >
                    <ScanBarcode class="h-3.5 w-3.5 text-mist" :stroke-width="1.75" aria-hidden="true" />
                    <span>Etiqueta</span>
                  </button>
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
            <div class="flex gap-2">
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
                class="input-editorial flex-1 font-mono"
                @input="aplicarSanitizacionInput($event, sanitizarIsbn, (v) => (form.isbn = v))"
                @keydown.enter.prevent="manejarEnterIsbnModal"
              />
              <button
                type="button"
                class="btn-secundario shrink-0 px-2.5 text-xs"
                :disabled="buscandoFicha"
                title="Consultar título, autor, sinopsis y portada por ISBN"
                @click="autocompletarFichaPorIsbn"
              >
                <Sparkles class="h-3.5 w-3.5 text-leather" :stroke-width="1.75" aria-hidden="true" />
                <span class="hidden sm:inline">{{ buscandoFicha ? 'Buscando...' : 'Autocompletar' }}</span>
              </button>
            </div>
            <p v-if="mensajeBusquedaFicha" class="mt-1 text-[0.6875rem] text-mist">
              {{ mensajeBusquedaFicha }}
            </p>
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
          <div class="flex flex-wrap items-center justify-between gap-2">
            <label for="libro-desc" class="label-editorial">Sinopsis</label>
            <div class="flex items-center gap-2">
              <button
                type="button"
                class="inline-flex items-center gap-1 rounded-[2px] border border-borde-fuerte bg-papel px-2 py-0.5 font-mono text-[0.625rem] font-semibold text-midnight hover:bg-midnight hover:text-superficie disabled:opacity-50"
                :disabled="sugiriendoLibro"
                @click="sugerirMetadatosLibro"
              >
                <Sparkles class="h-3 w-3" :stroke-width="1.75" aria-hidden="true" />
                <span>{{ sugiriendoLibro ? 'Sugiriendo...' : 'Sugerir categoría y precio (IA)' }}</span>
              </button>
              <span class="font-mono text-[0.6875rem] text-mist">
                {{ form.descripcion.length }}/{{ LIMITE_SINOPSIS_LIBRO }}
              </span>
            </div>
          </div>
          <textarea
            id="libro-desc"
            v-model="form.descripcion"
            rows="3"
            :maxlength="LIMITE_SINOPSIS_LIBRO"
            class="input-editorial"
          ></textarea>
          <p v-if="errorSugerenciaLibro" class="mt-1 text-xs text-alerta">
            {{ errorSugerenciaLibro }}
          </p>
          <div
            v-if="sugerenciaLibro?.categoria_sugerida"
            class="mt-2 flex flex-wrap items-center justify-between gap-2 rounded-[2px] border border-borde bg-papel-alt/70 px-3 py-2 text-[0.6875rem] text-espresso"
          >
            <span>
              Sugerencia IA:
              <strong>{{ sugerenciaLibro.categoria_sugerida }}</strong>
              ({{ sugerenciaLibro.confianza_categoria }}%) ·
              Precio competitivo:
              <strong class="font-mono">{{ formatearBs(sugerenciaLibro.precio_sugerido) }}</strong>
              <span v-if="sugerenciaLibro.precio_min && sugerenciaLibro.precio_max" class="text-mist">
                ({{ formatearBs(sugerenciaLibro.precio_min) }}–{{ formatearBs(sugerenciaLibro.precio_max) }})
              </span>
            </span>
            <div class="flex gap-1.5">
              <button
                type="button"
                class="rounded-[2px] border border-borde-fuerte bg-superficie px-2 py-0.5 font-mono font-semibold text-midnight hover:bg-midnight hover:text-superficie"
                @click="
                  form.categoria = sugerenciaLibro.categoria_sugerida;
                  if (sugerenciaLibro.precio_sugerido) form.precio_venta = sugerenciaLibro.precio_sugerido;
                "
              >
                Aplicar
              </button>
              <button
                v-if="sugerenciaLibro.sinopsis_limpia && sugerenciaLibro.sinopsis_limpia !== form.descripcion.trim()"
                type="button"
                class="rounded-[2px] border border-borde-fuerte bg-superficie px-2 py-0.5 font-mono font-semibold text-espresso hover:bg-papel"
                @click="form.descripcion = sugerenciaLibro.sinopsis_limpia"
              >
                Limpiar sinopsis
              </button>
            </div>
          </div>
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

    <!-- Modal Recepción de Mercadería por Escaneo -->
    <dialog
      ref="dialogRecepcionRef"
      closedby="any"
      aria-labelledby="dialog-recepcion-titulo"
      class="dialog-editorial"
      style="--dialog-max-w: 44rem"
      @cancel="manejarCancelDialogo($event, dialogRecepcionRef, limpiarModalRecepcion)"
      @click="manejarClickBackdrop($event, dialogRecepcionRef, limpiarModalRecepcion)"
    >
      <div class="flex items-start justify-between gap-3 border-b border-borde pb-3">
        <div>
          <h2 id="dialog-recepcion-titulo" class="font-serif text-2xl font-semibold text-espresso">
            Recepción de mercadería por escaneo
          </h2>
          <p class="mt-0.5 text-xs text-mist">
            Escanea los ejemplares uno a uno para acumular unidades y sumarlas al stock seleccionado.
          </p>
        </div>
        <button
          type="button"
          class="inline-flex h-8 w-8 items-center justify-center rounded-[4px] border border-borde-fuerte text-espresso hover:bg-papel-alt"
          aria-label="Cerrar recepción"
          @click="cerrarModalRecepcion"
        >
          <X class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
        </button>
      </div>

      <div class="mt-4 flex flex-wrap items-end justify-between gap-3">
        <fieldset>
          <legend class="label-editorial">Destino del ingreso</legend>
          <div class="inline-flex rounded-[4px] border border-borde-fuerte bg-papel p-0.5">
            <button
              type="button"
              class="rounded-[2px] px-3 py-1 text-xs font-semibold transition-colors"
              :class="destinoRecepcion === 'venta' ? 'bg-midnight text-superficie' : 'text-espresso hover:bg-papel-alt'"
              @click="destinoRecepcion = 'venta'"
            >
              Stock de venta
            </button>
            <button
              type="button"
              class="rounded-[2px] px-3 py-1 text-xs font-semibold transition-colors"
              :class="destinoRecepcion === 'sala' ? 'bg-midnight text-superficie' : 'text-espresso hover:bg-papel-alt'"
              @click="destinoRecepcion = 'sala'"
            >
              Stock de sala
            </button>
          </div>
        </fieldset>

        <IndicadorLector
          :sonido-activo="sonidoActivo"
          :ultimo-escaneo="ultimoEscaneoRecepcion"
          :anuncio-accesible="anuncioRecepcion"
          etiqueta="Listo para escanear"
          @alternar-sonido="alternarSonido"
        />
      </div>

      <form class="mt-3 flex gap-2" @submit.prevent="agregarManualRecepcion">
        <label for="recepcion-isbn-manual" class="sr-only">Ingresar o escanear ISBN</label>
        <input
          id="recepcion-isbn-manual"
          v-model="isbnManualRecepcion"
          type="text"
          data-scanner-input="true"
          data-scanner-clear="true"
          autofocus
          placeholder="Escanea con el lector o escribe un ISBN y presiona Enter..."
          class="input-editorial flex-1 font-mono text-xs"
        />
        <button type="submit" class="btn-secundario px-3 text-xs">
          Agregar
        </button>
      </form>

      <div
        v-if="avisoRecepcion"
        :role="avisoRecepcion.tipo === 'error' ? 'alert' : 'status'"
        class="mt-3"
        :class="avisoRecepcion.tipo === 'error' ? 'alerta-error py-2 text-xs' : 'alerta-exito py-2 text-xs'"
      >
        {{ avisoRecepcion.mensaje }}
      </div>

      <div v-if="resumenRecepcion" class="mt-3 space-y-2 rounded-[2px] border border-borde bg-papel p-3 text-xs">
        <p v-if="resumenRecepcion.exitos.length > 0" class="font-semibold text-exito">
          Actualizados: {{ resumenRecepcion.exitos.join(', ') }}
        </p>
        <p v-if="resumenRecepcion.fallos.length > 0" class="font-semibold text-alerta">
          Errores: {{ resumenRecepcion.fallos.join(' · ') }}
        </p>
      </div>

      <div class="scroller-papel mt-4 max-h-64 overflow-y-auto rounded-[2px] border border-borde bg-superficie">
        <div v-if="itemsRecepcion.length === 0" class="py-8 text-center text-xs text-mist">
          Aún no has escaneado ejemplares en esta sesión.
        </div>
        <div v-else class="divide-y divide-borde">
          <div
            v-for="item in itemsRecepcion"
            :key="item.libro.id"
            class="flex flex-wrap items-center justify-between gap-2 px-3.5 py-2.5 text-xs"
          >
            <div class="min-w-0 flex-1">
              <p class="truncate font-semibold text-espresso">{{ item.libro.titulo }}</p>
              <p class="font-mono text-[0.6875rem] text-mist">
                {{ item.libro.isbn }} ·
                Actual ({{ destinoRecepcion }}):
                {{ destinoRecepcion === 'venta' ? item.libro.stock_venta : item.libro.stock_sala }}
                →
                <strong class="text-exito">
                  {{ Number(destinoRecepcion === 'venta' ? item.libro.stock_venta : item.libro.stock_sala) + item.cantidad }}
                </strong>
              </p>
            </div>
            <div class="flex items-center gap-2">
              <div class="inline-flex items-center rounded-[4px] border border-borde-fuerte bg-papel">
                <button
                  type="button"
                  aria-label="Disminuir cantidad"
                  class="inline-flex h-6 w-6 items-center justify-center hover:bg-papel-alt"
                  @click="cambiarCantidadRecepcion(item.libro.id, -1)"
                >
                  <Minus class="h-3 w-3" :stroke-width="2" aria-hidden="true" />
                </button>
                <span class="w-8 text-center font-mono font-semibold text-espresso">{{ item.cantidad }}</span>
                <button
                  type="button"
                  aria-label="Aumentar cantidad"
                  class="inline-flex h-6 w-6 items-center justify-center hover:bg-papel-alt"
                  @click="cambiarCantidadRecepcion(item.libro.id, 1)"
                >
                  <Plus class="h-3 w-3" :stroke-width="2" aria-hidden="true" />
                </button>
              </div>
              <button
                type="button"
                aria-label="Quitar de recepción"
                class="inline-flex h-6 w-6 items-center justify-center rounded-[4px] text-mist hover:bg-alerta-fondo hover:text-alerta"
                @click="quitarItemRecepcion(item.libro.id)"
              >
                <Trash2 class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
              </button>
            </div>
          </div>
        </div>
      </div>

      <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-borde pt-4">
        <p class="font-mono text-xs text-mist">
          {{ itemsRecepcion.length }} títulos · {{ totalUnidadesRecepcion }} unidades a sumar en {{ destinoRecepcion }}
        </p>
        <div class="flex gap-2">
          <button type="button" class="btn-secundario text-xs" @click="cerrarModalRecepcion">
            Cerrar
          </button>
          <button
            type="button"
            :disabled="itemsRecepcion.length === 0 || guardandoRecepcion"
            class="btn-primario text-xs"
            @click="confirmarRecepcion"
          >
            {{ guardandoRecepcion ? 'Confirmando...' : 'Confirmar recepción' }}
          </button>
        </div>
      </div>
    </dialog>

    <!-- Modal Imprimir Etiquetas de Código de Barras -->
    <dialog
      ref="dialogEtiquetaRef"
      closedby="any"
      aria-labelledby="dialog-etiqueta-titulo"
      class="dialog-editorial print-area"
      style="--dialog-max-w: 44rem"
      @cancel="manejarCancelDialogo($event, dialogEtiquetaRef, limpiarModalEtiqueta)"
      @click="manejarClickBackdrop($event, dialogEtiquetaRef, limpiarModalEtiqueta)"
    >
      <template v-if="libroEtiqueta">
        <div class="no-print flex items-start justify-between gap-3 border-b border-borde pb-3">
          <div>
            <h2 id="dialog-etiqueta-titulo" class="font-serif text-2xl font-semibold text-espresso">
              Etiquetas de código de barras
            </h2>
            <p class="mt-0.5 text-xs text-mist">
              {{ libroEtiqueta.titulo }} · <span class="font-mono">{{ libroEtiqueta.isbn }}</span>
            </p>
          </div>
          <button
            type="button"
            class="inline-flex h-8 w-8 items-center justify-center rounded-[4px] border border-borde-fuerte text-espresso hover:bg-papel-alt"
            aria-label="Cerrar etiquetas"
            @click="cerrarModalEtiqueta"
          >
            <X class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
          </button>
        </div>

        <div class="no-print mt-4 flex flex-wrap items-center gap-4 rounded-[2px] border border-borde bg-papel px-3.5 py-2.5 text-xs">
          <label class="inline-flex items-center gap-2 font-medium text-espresso">
            <span>Copias:</span>
            <input
              v-model.number="copiasEtiqueta"
              type="number"
              min="1"
              max="24"
              class="input-editorial w-16 py-1 font-mono"
            />
          </label>
          <label class="inline-flex cursor-pointer items-center gap-2 font-medium text-espresso">
            <input v-model="incluirPrecioEtiqueta" type="checkbox" />
            <span>Incluir precio en Bs</span>
          </label>
        </div>

        <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3 print:grid-cols-3">
          <div
            v-for="idx in indicesEtiquetas"
            :key="`etiqueta-${idx}`"
            class="etiqueta-imprimible flex flex-col items-center justify-between rounded-[2px] border border-dashed border-borde-fuerte bg-white p-2.5 text-center"
          >
            <p class="font-mono text-[0.5625rem] uppercase tracking-[0.12em] text-mist">
              Biblioteca Patolandia
            </p>
            <p class="mt-0.5 line-clamp-2 text-[0.6875rem] font-semibold leading-tight text-espresso">
              {{ libroEtiqueta.titulo }}
            </p>
            <p v-if="incluirPrecioEtiqueta" class="mt-0.5 font-mono text-xs font-semibold text-midnight">
              {{ formatearBs(libroEtiqueta.precio_venta) }}
            </p>
            <div class="mt-1 flex w-full justify-center overflow-hidden">
              <CodigoBarrasSvg
                :valor="libroEtiqueta.isbn"
                formato="auto"
                :alto="36"
                :ancho-barra="1.3"
                :tamano-fuente="10"
              />
            </div>
          </div>
        </div>

        <div class="no-print mt-5 flex justify-end gap-2 border-t border-borde pt-4">
          <button type="button" class="btn-secundario text-xs" @click="cerrarModalEtiqueta">
            Cerrar
          </button>
          <button type="button" class="btn-primario text-xs" @click="imprimirEtiquetas">
            <Printer class="h-3.5 w-3.5 text-parchment" :stroke-width="1.75" aria-hidden="true" />
            <span>Imprimir etiquetas</span>
          </button>
        </div>
      </template>
    </dialog>
  </div>
</template>
