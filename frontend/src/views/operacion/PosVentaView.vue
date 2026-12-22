<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'
import {
  AlertTriangle,
  CheckCircle2,
  Clock,
  LayoutGrid,
  List,
  Minus,
  Plus,
  Printer,
  RefreshCw,
  Search,
  ShoppingBag,
  Trash2,
  User,
  X,
} from 'lucide-vue-next'
import CodigoBarrasSvg from '../../components/CodigoBarrasSvg.vue'
import IndicadorLector from '../../components/IndicadorLector.vue'
import { esRamaScannerActiva, useBarcodeScanner } from '../../composables/useBarcodeScanner'
import { useAuthStore } from '../../stores/authStore'
import { useCajaStore } from '../../stores/cajaStore'
import api, { extraerMensajeError } from '../../services/api'
import { coincideIsbn, emitirTonoLector, normalizarIsbnCompacto } from '../../utils/codigosBarra'
import { abrirDialogo, cerrarDialogo, manejarCancelDialogo, manejarClickBackdrop } from '../../utils/dialog'
import {
  METODOS_PAGO,
  aCentavos,
  deCentavos,
  etiquetaMetodoPago,
  formatearBs,
  formatearFechaHora,
} from '../../utils/format'

const authStore = useAuthStore()
const cajaStore = useCajaStore()

const libros = ref([])
const cargandoLibros = ref(false)
const busqueda = ref('')
const categoriaFiltro = ref('')
const vistaCatalogo = ref('grid') // 'grid' | 'list'
const inputBusquedaRef = ref(null)

const carrito = ref([])
const sugerenciasPos = ref([])
const metodoPago = ref('efectivo')
let timerSugerenciasPos = null
let solicitudSugerenciasPos = 0
const montoRecibidoInput = ref('')
const clienteIdInput = ref('')
const mostrarClienteId = ref(false)
const procesandoVenta = ref(false)
const errorVenta = ref('')

const comprobanteVenta = ref(null)
const dialogComprobanteRef = ref(null)

const ventasRecientes = ref([])
const cargandoVentas = ref(false)
const errorVentas = ref('')
const ventasCargadas = ref(false)
const drawerHistorialRef = ref(null)

const ticketMovilAbierto = ref(false)

const toastVenta = ref(null)
let toastTimer = null

const avisoEscaneo = ref(null)
const libroRecienEscaneadoId = ref(null)
const ventaDestacadaId = ref(null)
let avisoEscaneoTimer = null
let resaltadoTimer = null

function mostrarAvisoEscaneo(mensaje, tipo = 'ok') {
  clearTimeout(avisoEscaneoTimer)
  avisoEscaneo.value = { mensaje, tipo }
  notificarEscaneo(mensaje, tipo)
  avisoEscaneoTimer = setTimeout(() => {
    avisoEscaneo.value = null
  }, 4200)
}

function resaltarLibroCarrito(libroId) {
  clearTimeout(resaltadoTimer)
  libroRecienEscaneadoId.value = libroId
  resaltadoTimer = setTimeout(() => {
    libroRecienEscaneadoId.value = null
  }, 1500)
}

function buscarLibroPorIsbn(isbn) {
  return libros.value.find((l) => coincideIsbn(l.isbn, isbn)) ?? null
}

function procesarCodigoEscaneado(scan, { desdeInput = false } = {}) {
  if (desdeInput) {
    busqueda.value = ''
  }

  if (scan.tipo === 'isbn') {
    if (!cajaStore.tieneCajaAbierta) {
      emitirTonoLector('aviso')
      mostrarAvisoEscaneo('Abre una caja antes de escanear libros para vender.', 'aviso')
      return
    }

    const libro = buscarLibroPorIsbn(scan.isbn)
    if (!libro) {
      emitirTonoLector('error')
      mostrarAvisoEscaneo(`ISBN ${scan.isbn} no encontrado en el catálogo.`, 'error')
      return
    }

    if (libro.stock_venta <= 0) {
      emitirTonoLector('error')
      mostrarAvisoEscaneo(`"${libro.titulo}" no tiene stock para venta.`, 'error')
      return
    }

    if (cantidadEnCarrito(libro.id) >= libro.stock_venta) {
      emitirTonoLector('aviso')
      mostrarAvisoEscaneo(`Stock máximo en carrito para "${libro.titulo}" (${libro.stock_venta} u.).`, 'aviso')
      return
    }

    agregarAlCarrito(libro)
    resaltarLibroCarrito(libro.id)
    emitirTonoLector('ok')
    mostrarAvisoEscaneo(`+1 "${libro.titulo}" agregado al ticket.`, 'ok')
    return
  }

  if (scan.tipo === 'usuario') {
    clienteIdInput.value = String(scan.usuarioId)
    mostrarClienteId.value = true
    emitirTonoLector('ok')
    mostrarAvisoEscaneo(`Cliente #${scan.usuarioId} asociado a la venta.`, 'ok')
    return
  }

  if (scan.tipo === 'venta') {
    ventaDestacadaId.value = scan.ventaId
    emitirTonoLector('ok')
    mostrarAvisoEscaneo(`Buscando comprobante ${scan.codigo} en el historial.`, 'ok')
    abrirHistorial()
    return
  }

  emitirTonoLector('error')
  mostrarAvisoEscaneo(`Código no reconocido en POS: ${scan.raw || scan.valor}`, 'error')
}

function procesarEnterBusqueda() {
  const q = busqueda.value.trim()
  if (!q) return

  const qCompacto = normalizarIsbnCompacto(q)
  if (/^[0-9Xx\-\s]+$/.test(q) && qCompacto.length >= 10) {
    procesarCodigoEscaneado({ tipo: 'isbn', isbn: qCompacto, raw: q }, { desdeInput: true })
    return
  }

  if (librosFiltrados.value.length === 1) {
    const unico = librosFiltrados.value[0]
    if (!cajaStore.tieneCajaAbierta) {
      emitirTonoLector('aviso')
      mostrarAvisoEscaneo('Abre una caja antes de agregar libros.', 'aviso')
      return
    }
    if (puedeAgregarLibro(unico)) {
      agregarAlCarrito(unico)
      resaltarLibroCarrito(unico.id)
      emitirTonoLector('ok')
      mostrarAvisoEscaneo(`+1 "${unico.titulo}" agregado al ticket.`, 'ok')
      busqueda.value = ''
    } else if (unico.stock_venta <= 0) {
      emitirTonoLector('error')
      mostrarAvisoEscaneo(`"${unico.titulo}" no tiene stock para venta.`, 'error')
    } else {
      emitirTonoLector('aviso')
      mostrarAvisoEscaneo(`Stock máximo en carrito para "${unico.titulo}".`, 'aviso')
    }
  }
}

const {
  sonidoActivo,
  alternarSonido,
  ultimoEscaneo,
  anuncioAccesible,
  notificarEscaneo,
} = useBarcodeScanner({
  onScan: procesarCodigoEscaneado,
  ignorarConDialogoAbierto: true,
})

const categoriasDisponibles = computed(() => {
  const set = new Set()
  for (const l of libros.value) {
    if (l.categoria) set.add(l.categoria)
  }
  return Array.from(set)
})

const librosFiltrados = computed(() => {
  const q = busqueda.value.trim().toLowerCase()
  const qCompacto = normalizarIsbnCompacto(q).toLowerCase()
  const pareceIsbn = qCompacto.length >= 6 && /^[0-9x\-\s]+$/i.test(q)
  return libros.value.filter((libro) => {
    const coincideCat = !categoriaFiltro.value || libro.categoria === categoriaFiltro.value
    if (!coincideCat) return false
    if (!q) return true
    if (
      libro.titulo.toLowerCase().includes(q) ||
      libro.autor.toLowerCase().includes(q) ||
      libro.isbn.toLowerCase().includes(q)
    ) {
      return true
    }
    if (pareceIsbn) {
      return (
        normalizarIsbnCompacto(libro.isbn).toLowerCase().includes(qCompacto) ||
        coincideIsbn(libro.isbn, qCompacto)
      )
    }
    return false
  })
})

const totalUnidadesCarrito = computed(() => {
  return carrito.value.reduce((acc, item) => acc + item.cantidad, 0)
})

const totalCarritoCentavos = computed(() => {
  return carrito.value.reduce((acc, item) => {
    return acc + aCentavos(item.libro.precio_venta) * item.cantidad
  }, 0)
})

const totalCarrito = computed(() => deCentavos(totalCarritoCentavos.value))

const montoRecibidoCentavos = computed(() => {
  if (montoRecibidoInput.value === '' || montoRecibidoInput.value === null) return null
  const val = Number(montoRecibidoInput.value)
  return Number.isFinite(val) ? Math.round(val * 100) : null
})

const cambioCalculado = computed(() => {
  if (metodoPago.value !== 'efectivo' || montoRecibidoCentavos.value === null) return null
  return deCentavos(montoRecibidoCentavos.value - totalCarritoCentavos.value)
})

const puedeConfirmarVenta = computed(() => {
  return cajaStore.tieneCajaAbierta && carrito.value.length > 0 && !procesandoVenta.value
})

watch(metodoPago, (nuevo) => {
  if (nuevo !== 'efectivo') {
    montoRecibidoInput.value = ''
  }
})

watch(
  () => carrito.value.map((i) => i.libro.id).join(','),
  (idsKey) => {
    clearTimeout(timerSugerenciasPos)
    if (!idsKey) {
      sugerenciasPos.value = []
      return
    }
    const ids = idsKey.split(',').map((v) => Number(v)).filter((v) => v > 0)
    timerSugerenciasPos = setTimeout(async () => {
      solicitudSugerenciasPos += 1
      const miSol = solicitudSugerenciasPos
      try {
        const { data } = await api.post('/ia/recomendaciones', {
          libro_ids: ids,
          limit: 2,
        })
        if (miSol !== solicitudSugerenciasPos) return
        const enCarrito = new Set(carrito.value.map((i) => i.libro.id))
        sugerenciasPos.value = (Array.isArray(data) ? data : []).filter(
          (item) => !enCarrito.has(item.id) && Number(item.stock_venta) > 0,
        )
      } catch {
        if (miSol === solicitudSugerenciasPos) {
          sugerenciasPos.value = []
        }
      }
    }, 280)
  },
)

function agregarSugerenciaPos(item) {
  const real = libros.value.find((l) => l.id === item.id) ?? item
  agregarAlCarrito(real)
}

const cantidadEnCarrito = (libroId) => {
  return carrito.value.find((i) => i.libro.id === libroId)?.cantidad ?? 0
}

function claseStockVenta(stock) {
  if (stock <= 0) return 'border-alerta-borde bg-alerta-fondo text-alerta'
  if (stock <= 5) return 'border-advertencia-borde bg-advertencia-fondo text-advertencia'
  return 'border-exito-borde bg-exito-fondo text-exito'
}

function puedeAgregarLibro(libro) {
  return (
    cajaStore.tieneCajaAbierta &&
    libro.stock_venta > 0 &&
    cantidadEnCarrito(libro.id) < libro.stock_venta
  )
}

function agregarAlCarrito(libro) {
  errorVenta.value = ''
  if (!cajaStore.tieneCajaAbierta) return
  if (libro.stock_venta <= 0) return

  const existente = carrito.value.find((i) => i.libro.id === libro.id)
  if (existente) {
    if (existente.cantidad < libro.stock_venta) {
      existente.cantidad += 1
    }
    return
  }

  carrito.value.push({ libro, cantidad: 1 })
}

function cambiarCantidad(libroId, delta) {
  const idx = carrito.value.findIndex((i) => i.libro.id === libroId)
  if (idx === -1) return

  const item = carrito.value[idx]
  const nueva = item.cantidad + delta
  if (nueva <= 0) {
    carrito.value.splice(idx, 1)
  } else if (nueva <= item.libro.stock_venta) {
    item.cantidad = nueva
  }
}

function quitarDelCarrito(libroId) {
  carrito.value = carrito.value.filter((i) => i.libro.id !== libroId)
}

function vaciarCarrito() {
  carrito.value = []
  montoRecibidoInput.value = ''
  errorVenta.value = ''
}

function fijarDenominacion(valor) {
  if (valor === 'exacto') {
    montoRecibidoInput.value = totalCarrito.value.toFixed(2)
    return
  }
  montoRecibidoInput.value = Number(valor).toFixed(2)
}

async function cargarLibros() {
  cargandoLibros.value = true
  try {
    const { data } = await api.get('/catalogo')
    libros.value = Array.isArray(data) ? data : []
  } catch (err) {
    errorVenta.value = extraerMensajeError(err, 'No se pudo cargar el catálogo de libros.')
  } finally {
    cargandoLibros.value = false
  }
}

async function cargarVentasRecientes() {
  cargandoVentas.value = true
  errorVentas.value = ''
  try {
    const { data } = await api.get('/ventas', { params: { limit: 20 } })
    ventasRecientes.value = Array.isArray(data) ? data : []
    ventasCargadas.value = true
  } catch (err) {
    errorVentas.value = extraerMensajeError(err, 'No se pudo cargar el historial de ventas recientes.')
  } finally {
    cargandoVentas.value = false
  }
}

function mostrarToast(venta, cambio) {
  clearTimeout(toastTimer)
  toastVenta.value = {
    id: venta.id,
    total: venta.total,
    metodo: venta.metodo_pago,
    cambio,
  }
  toastTimer = setTimeout(() => {
    toastVenta.value = null
  }, 6000)
}

function cerrarToast() {
  clearTimeout(toastTimer)
  toastVenta.value = null
}

function abrirComprobante() {
  if (!comprobanteVenta.value) return
  abrirDialogo(dialogComprobanteRef.value)
}

function cerrarComprobante() {
  cerrarDialogo(dialogComprobanteRef.value)
}

function abrirHistorial() {
  cargarVentasRecientes()
  abrirDialogo(drawerHistorialRef.value)
}

function cerrarHistorial() {
  cerrarDialogo(drawerHistorialRef.value, () => {
    ventaDestacadaId.value = null
  })
}

async function confirmarVenta() {
  if (!puedeConfirmarVenta.value) return

  errorVenta.value = ''
  procesandoVenta.value = true
  const cambioAlCobrar =
    cambioCalculado.value !== null && cambioCalculado.value >= 0 ? cambioCalculado.value : null

  try {
    const payload = {
      metodo_pago: metodoPago.value,
      cliente_id: clienteIdInput.value ? Number(clienteIdInput.value) : null,
      items: carrito.value.map((item) => ({
        libro_id: item.libro.id,
        cantidad: item.cantidad,
      })),
    }

    const { data } = await api.post('/ventas', payload)
    comprobanteVenta.value = data
    carrito.value = []
    montoRecibidoInput.value = ''
    clienteIdInput.value = ''
    ticketMovilAbierto.value = false

    mostrarToast(data, cambioAlCobrar)

    const refrescos = [cargarLibros(), cajaStore.cargarCajaActual()]
    if (ventasCargadas.value) {
      refrescos.push(cargarVentasRecientes())
    }
    await Promise.all(refrescos)
  } catch (err) {
    errorVenta.value = extraerMensajeError(err, 'No se pudo completar la venta.')
  } finally {
    procesandoVenta.value = false
  }
}

function imprimirComprobante() {
  window.print()
}

function manejarAtajosTeclado(event) {
  const tag = event.target?.tagName?.toLowerCase()
  const estaEnInput = tag === 'input' || tag === 'textarea' || tag === 'select'

  if (event.key === '/' && !estaEnInput && !event.ctrlKey && !event.metaKey && !event.altKey && !esRamaScannerActiva()) {
    event.preventDefault()
    inputBusquedaRef.value?.focus()
    inputBusquedaRef.value?.select()
    return
  }

  if (event.key === 'F9') {
    event.preventDefault()
    if (puedeConfirmarVenta.value) {
      confirmarVenta()
    }
  }
}

onMounted(() => {
  if (!cajaStore.inicializada) {
    cajaStore.cargarCajaActual()
  }
  cargarLibros()
  window.addEventListener('keydown', manejarAtajosTeclado)
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', manejarAtajosTeclado)
  clearTimeout(toastTimer)
  clearTimeout(timerSugerenciasPos)
  clearTimeout(avisoEscaneoTimer)
  clearTimeout(resaltadoTimer)
})
</script>

<template>
  <div class="relative flex min-h-0 flex-1 flex-col overflow-hidden bg-papel print:block print:h-auto print:overflow-visible">
    <!-- Toast discreto de confirmación (arriba a la derecha, nunca bloquea el botón Cobrar) -->
    <div
      v-if="toastVenta"
      role="status"
      aria-live="polite"
      class="no-print fixed right-4 top-14 z-40 flex max-w-sm items-start gap-3 rounded-[2px] border border-exito-borde bg-superficie px-4 py-3 text-xs text-espresso shadow-sm"
    >
      <CheckCircle2 class="mt-0.5 h-4 w-4 shrink-0 text-exito" :stroke-width="1.75" aria-hidden="true" />
      <div class="min-w-0 flex-1">
        <p class="font-semibold text-exito">
          Venta <span class="font-mono">#{{ toastVenta.id }}</span> completada
        </p>
        <p class="mt-0.5 font-mono text-espresso">
          {{ formatearBs(toastVenta.total) }} · {{ etiquetaMetodoPago(toastVenta.metodo) }}
          <span v-if="toastVenta.cambio !== null" class="text-exito">
            · Cambio {{ formatearBs(toastVenta.cambio) }}
          </span>
        </p>
        <button
          type="button"
          class="mt-1.5 inline-flex items-center gap-1 font-medium text-midnight underline underline-offset-2 hover:text-leather"
          @click="abrirComprobante"
        >
          <Printer class="h-3 w-3" :stroke-width="1.75" aria-hidden="true" />
          <span>Ver / imprimir comprobante</span>
        </button>
      </div>
      <button
        type="button"
        class="rounded-[2px] p-0.5 text-mist hover:text-espresso"
        aria-label="Cerrar notificación"
        @click="cerrarToast"
      >
        <X class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
      </button>
    </div>

    <!-- Workspace Dividido en 2 Columnas (Catálogo POS + Ticket fijo 380px) -->
    <div class="no-print flex min-h-0 flex-1 overflow-hidden">
      <!-- ===================================================================
           COLUMNA IZQUIERDA: CATÁLOGO RÁPIDO CON SCROLL PROPIO
           =================================================================== -->
      <section class="flex min-w-0 flex-1 flex-col overflow-hidden">
        <!-- Encabezado compacto -->
        <div class="flex shrink-0 flex-wrap items-center justify-between gap-3 border-b border-borde bg-papel px-4 py-3 lg:px-6">
          <div class="flex items-center gap-3">
            <h1 class="font-serif text-2xl font-semibold leading-none tracking-tight text-espresso">
              Punto de Venta
            </h1>
            <span class="font-mono text-xs text-mist">
              {{ librosFiltrados.length }} títulos
            </span>
          </div>

          <div class="flex flex-wrap items-center gap-2">
            <IndicadorLector
              :sonido-activo="sonidoActivo"
              :ultimo-escaneo="ultimoEscaneo"
              :anuncio-accesible="anuncioAccesible"
              etiqueta="Lector listo"
              @alternar-sonido="alternarSonido"
            />

            <button
              type="button"
              class="inline-flex items-center gap-1.5 rounded-[4px] border border-borde-fuerte bg-superficie px-2.5 py-1.5 text-xs font-medium text-espresso transition-colors hover:border-espresso hover:bg-papel-alt"
              @click="abrirHistorial"
            >
              <Clock class="h-3.5 w-3.5 text-mist" :stroke-width="1.75" aria-hidden="true" />
              <span class="hidden sm:inline">Ventas recientes</span>
              <span v-if="ventasCargadas" class="font-mono text-[0.6875rem] text-mist">({{ ventasRecientes.length }})</span>
            </button>

            <button
              v-if="comprobanteVenta"
              type="button"
              class="inline-flex items-center gap-1.5 rounded-[4px] border border-exito-borde bg-exito-fondo px-2.5 py-1.5 text-xs font-medium text-exito transition-colors hover:bg-exito hover:text-superficie"
              @click="abrirComprobante"
            >
              <Printer class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
              <span class="hidden sm:inline">Último ticket</span>
            </button>

            <!-- Toggle Cuadrícula / Lista -->
            <div
              role="group"
              aria-label="Cambiar vista del catálogo"
              class="inline-flex rounded-[4px] border border-borde-fuerte bg-superficie p-0.5"
            >
              <button
                type="button"
                class="inline-flex h-7 w-7 items-center justify-center rounded-[2px] transition-colors"
                :class="vistaCatalogo === 'grid' ? 'bg-midnight text-superficie' : 'text-mist hover:text-espresso'"
                aria-label="Vista cuadrícula"
                :aria-pressed="vistaCatalogo === 'grid'"
                @click="vistaCatalogo = 'grid'"
              >
                <LayoutGrid class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
              </button>
              <button
                type="button"
                class="inline-flex h-7 w-7 items-center justify-center rounded-[2px] transition-colors"
                :class="vistaCatalogo === 'list' ? 'bg-midnight text-superficie' : 'text-mist hover:text-espresso'"
                aria-label="Vista lista"
                :aria-pressed="vistaCatalogo === 'list'"
                @click="vistaCatalogo = 'list'"
              >
                <List class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
              </button>
            </div>
          </div>
        </div>

        <!-- Bloqueo si no hay caja abierta -->
        <div
          v-if="!cajaStore.tieneCajaAbierta"
          role="alert"
          class="flex shrink-0 flex-wrap items-center justify-between gap-3 border-b border-advertencia-borde bg-advertencia-fondo px-4 py-2.5 text-xs lg:px-6"
        >
          <div class="flex items-center gap-2 text-espresso">
            <AlertTriangle class="h-4 w-4 shrink-0 text-advertencia" :stroke-width="1.75" aria-hidden="true" />
            <span>
              <strong class="font-semibold text-advertencia">Caja cerrada:</strong>
              Abre una caja para habilitar el cobro de ejemplares.
            </span>
          </div>
          <RouterLink
            to="/caja"
            class="inline-flex items-center rounded-[4px] bg-leather px-3 py-1 text-xs font-medium text-superficie hover:bg-leather-hover"
          >
            Abrir caja ahora
          </RouterLink>
        </div>

        <!-- Barra de búsqueda instantánea (atajo /) + pills horizontales de categoría -->
        <div role="search" aria-label="Buscar libro en POS" class="shrink-0 space-y-2.5 border-b border-borde bg-papel px-4 py-3 lg:px-6">
          <div class="relative">
            <Search
              class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-mist"
              :stroke-width="1.75"
              aria-hidden="true"
            />
            <label for="pos-buscar" class="sr-only">Buscar libro por título, autor o ISBN</label>
            <input
              id="pos-buscar"
              ref="inputBusquedaRef"
              v-model="busqueda"
              type="search"
              data-scanner-input="true"
              data-scanner-clear="true"
              placeholder="Buscar o escanear ISBN, título o autor..."
              class="input-editorial py-2 pl-9 pr-12"
              @keydown.enter.prevent="procesarEnterBusqueda"
            />
            <kbd
              class="pointer-events-none absolute right-2.5 top-1/2 -translate-y-1/2 rounded-[2px] border border-borde-fuerte bg-papel px-1.5 py-0.5 font-mono text-[0.625rem] font-medium text-mist"
              aria-hidden="true"
            >
              /
            </kbd>
          </div>

          <div
            v-if="avisoEscaneo"
            :role="avisoEscaneo.tipo === 'error' ? 'alert' : 'status'"
            class="no-print flex items-center justify-between gap-2 rounded-[2px] border px-3 py-1.5 text-xs"
            :class="
              avisoEscaneo.tipo === 'error'
                ? 'border-alerta-borde bg-alerta-fondo text-alerta'
                : avisoEscaneo.tipo === 'aviso'
                  ? 'border-advertencia-borde bg-advertencia-fondo text-advertencia'
                  : 'border-exito-borde bg-exito-fondo text-exito'
            "
          >
            <span class="truncate font-medium">{{ avisoEscaneo.mensaje }}</span>
            <button
              type="button"
              class="shrink-0 rounded-[2px] p-0.5 opacity-75 hover:opacity-100"
              aria-label="Ocultar aviso de escaneo"
              @click="avisoEscaneo = null"
            >
              <X class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
            </button>
          </div>

          <div class="flex items-center gap-1.5 overflow-x-auto pb-0.5" role="group" aria-label="Categorías POS">
            <button
              type="button"
              class="shrink-0 rounded-full border px-2.5 py-0.5 text-xs font-medium transition-colors"
              :class="
                categoriaFiltro === ''
                  ? 'border-midnight bg-midnight text-superficie'
                  : 'border-borde-fuerte bg-superficie text-espresso/80 hover:border-espresso hover:bg-papel-alt'
              "
              @click="categoriaFiltro = ''"
            >
              Todas
            </button>
            <button
              v-for="cat in categoriasDisponibles"
              :key="cat"
              type="button"
              class="shrink-0 rounded-full border px-2.5 py-0.5 text-xs font-medium transition-colors"
              :class="
                categoriaFiltro === cat
                  ? 'border-midnight bg-midnight text-superficie'
                  : 'border-borde-fuerte bg-superficie text-espresso/80 hover:border-espresso hover:bg-papel-alt'
              "
              @click="categoriaFiltro = cat"
            >
              {{ cat }}
            </button>
          </div>
        </div>

        <!-- Listado scrolleable de libros optimizado para cajero (solo stock de venta) -->
        <div class="scroller-papel min-h-0 flex-1 overflow-y-auto p-4 pb-20 lg:px-6 lg:pb-6">
          <div v-if="cargandoLibros" class="py-12 text-center font-mono text-xs text-mist">
            Cargando catálogo...
          </div>

          <div
            v-else-if="librosFiltrados.length === 0"
            class="border border-dashed border-borde-fuerte bg-superficie p-10 text-center text-sm text-mist"
          >
            No hay títulos que coincidan con la búsqueda actual.
          </div>

          <!-- VISTA CUADRÍCULA (Alta densidad operativa) -->
          <div
            v-else-if="vistaCatalogo === 'grid'"
            class="grid gap-2.5 sm:grid-cols-2 xl:grid-cols-3"
          >
            <button
              v-for="libro in librosFiltrados"
              :key="libro.id"
              type="button"
              :disabled="!puedeAgregarLibro(libro)"
              class="group flex flex-col justify-between rounded-[2px] border bg-superficie p-3 text-left transition-colors disabled:cursor-not-allowed disabled:opacity-55"
              :class="
                cantidadEnCarrito(libro.id) > 0
                  ? 'border-midnight bg-superficie'
                  : 'border-borde hover:border-espresso/45 hover:bg-papel-alt/40'
              "
              @click="agregarAlCarrito(libro)"
            >
              <div class="w-full">
                <div class="flex items-center justify-between gap-2">
                  <span class="truncate font-mono text-[0.625rem] uppercase tracking-[0.08em] text-mist">
                    {{ libro.categoria }}
                  </span>
                  <span
                    class="shrink-0 rounded-[2px] border px-1.5 py-0.5 font-mono text-[0.625rem] font-semibold"
                    :class="claseStockVenta(libro.stock_venta)"
                  >
                    Disp: {{ libro.stock_venta }}
                  </span>
                </div>

                <h2 class="mt-1.5 line-clamp-2 font-sans text-[0.8125rem] font-semibold leading-snug text-espresso">
                  {{ libro.titulo }}
                </h2>
                <p class="mt-0.5 truncate text-xs text-mist">
                  {{ libro.autor }}
                </p>
              </div>

              <div class="mt-3 flex w-full items-center justify-between border-t border-borde pt-2.5">
                <span class="font-mono text-sm font-semibold text-midnight">
                  {{ formatearBs(libro.precio_venta) }}
                </span>

                <span
                  class="inline-flex h-7 items-center justify-center gap-1 rounded-[4px] px-2 font-mono text-xs font-semibold transition-colors"
                  :class="
                    cantidadEnCarrito(libro.id) > 0
                      ? 'bg-midnight text-parchment'
                      : 'border border-borde-fuerte bg-papel text-espresso group-hover:border-midnight group-hover:bg-midnight group-hover:text-superficie'
                  "
                >
                  <Plus class="h-3.5 w-3.5" :stroke-width="2" aria-hidden="true" />
                  <span v-if="cantidadEnCarrito(libro.id) > 0">{{ cantidadEnCarrito(libro.id) }}</span>
                </span>
              </div>
            </button>
          </div>

          <!-- VISTA LISTA (Ultra-densa para velocidad máxima de cobro) -->
          <div v-else class="divide-y divide-borde border border-borde bg-superficie">
            <button
              v-for="libro in librosFiltrados"
              :key="libro.id"
              type="button"
              :disabled="!puedeAgregarLibro(libro)"
              class="group flex w-full items-center justify-between gap-3 px-3.5 py-2.5 text-left transition-colors hover:bg-papel-alt/60 disabled:cursor-not-allowed disabled:opacity-55"
              :class="cantidadEnCarrito(libro.id) > 0 ? 'bg-papel-alt/40' : ''"
              @click="agregarAlCarrito(libro)"
            >
              <div class="min-w-0 flex-1">
                <div class="flex items-center gap-2">
                  <span class="truncate text-sm font-semibold text-espresso">{{ libro.titulo }}</span>
                  <span class="hidden shrink-0 font-mono text-[0.625rem] uppercase tracking-wider text-mist sm:inline">
                    {{ libro.categoria }}
                  </span>
                </div>
                <p class="truncate text-xs text-mist">
                  {{ libro.autor }} · <span class="font-mono">{{ libro.isbn }}</span>
                </p>
              </div>

              <div class="flex shrink-0 items-center gap-3">
                <span
                  class="rounded-[2px] border px-1.5 py-0.5 font-mono text-[0.6875rem] font-semibold"
                  :class="claseStockVenta(libro.stock_venta)"
                >
                  Disp: {{ libro.stock_venta }}
                </span>

                <span class="w-20 text-right font-mono text-sm font-semibold text-midnight">
                  {{ formatearBs(libro.precio_venta) }}
                </span>

                <span
                  class="inline-flex h-7 min-w-[2rem] items-center justify-center gap-1 rounded-[4px] px-2 font-mono text-xs font-semibold transition-colors"
                  :class="
                    cantidadEnCarrito(libro.id) > 0
                      ? 'bg-midnight text-parchment'
                      : 'border border-borde-fuerte bg-papel text-espresso group-hover:border-midnight group-hover:bg-midnight group-hover:text-superficie'
                  "
                >
                  <Plus class="h-3.5 w-3.5" :stroke-width="2" aria-hidden="true" />
                  <span v-if="cantidadEnCarrito(libro.id) > 0">{{ cantidadEnCarrito(libro.id) }}</span>
                </span>
              </div>
            </button>
          </div>
        </div>
      </section>

      <!-- ===================================================================
           COLUMNA DERECHA: TICKET / CARRITO DE VENTA (380px fijo en desktop)
           =================================================================== -->
      <aside
        aria-label="Ticket de venta"
        class="hidden h-full w-[380px] shrink-0 flex-col border-l border-borde bg-superficie lg:flex"
      >
        <!-- Cabecera Ticket -->
        <div class="flex shrink-0 items-center justify-between border-b border-borde px-5 py-3.5">
          <div class="flex items-center gap-2">
            <ShoppingBag class="h-4 w-4 text-midnight" :stroke-width="1.75" aria-hidden="true" />
            <h2 class="font-serif text-xl font-semibold text-espresso">Ticket de Venta</h2>
            <span class="rounded-[2px] border border-borde bg-papel px-1.5 py-0.5 font-mono text-[0.6875rem] font-semibold text-espresso">
              {{ totalUnidadesCarrito }}
            </span>
          </div>

          <button
            v-if="carrito.length > 0"
            type="button"
            class="text-xs font-medium text-alerta transition-colors hover:underline"
            @click="vaciarCarrito"
          >
            Vaciar
          </button>
        </div>

        <!-- Error de venta -->
        <div v-if="errorVenta" role="alert" class="alerta-error mx-4 mt-3 px-3 py-2 text-xs">
          {{ errorVenta }}
        </div>

        <!-- Lista scrolleable de ítems -->
        <div class="scroller-papel min-h-0 flex-1 overflow-y-auto px-4 py-3">
          <div
            v-if="carrito.length === 0"
            class="flex h-full flex-col items-center justify-center py-10 text-center"
          >
            <ShoppingBag class="h-6 w-6 text-mist/60" :stroke-width="1.5" aria-hidden="true" />
            <p class="mt-2.5 text-sm font-medium text-espresso/80">Ticket vacío</p>
            <p class="mt-1 max-w-[14rem] text-xs text-mist">
              Haz clic en cualquier ejemplar del catálogo para agregarlo al cobro.
            </p>
          </div>

          <div v-else class="divide-y divide-borde">
            <div
              v-for="item in carrito"
              :key="item.libro.id"
              class="rounded-[2px] px-1.5 py-3 transition-colors first:pt-1"
              :class="libroRecienEscaneadoId === item.libro.id ? 'bg-exito-fondo/80' : ''"
            >
              <div class="flex items-start justify-between gap-2">
                <div class="min-w-0 flex-1">
                  <p class="truncate text-xs font-semibold text-espresso">{{ item.libro.titulo }}</p>
                  <p class="mt-0.5 font-mono text-[0.6875rem] text-mist">
                    {{ formatearBs(item.libro.precio_venta) }} c/u
                  </p>
                </div>
                <span class="shrink-0 font-mono text-xs font-semibold text-espresso">
                  {{ formatearBs(deCentavos(aCentavos(item.libro.precio_venta) * item.cantidad)) }}
                </span>
              </div>

              <div class="mt-2 flex items-center justify-between">
                <div class="inline-flex items-center rounded-[4px] border border-borde-fuerte bg-papel">
                  <button
                    type="button"
                    aria-label="Disminuir cantidad"
                    class="inline-flex h-6 w-6 items-center justify-center text-espresso transition-colors hover:bg-papel-alt"
                    @click="cambiarCantidad(item.libro.id, -1)"
                  >
                    <Minus class="h-3 w-3" :stroke-width="2" aria-hidden="true" />
                  </button>
                  <span class="w-7 text-center font-mono text-xs font-semibold text-espresso">
                    {{ item.cantidad }}
                  </span>
                  <button
                    type="button"
                    aria-label="Aumentar cantidad"
                    :disabled="item.cantidad >= item.libro.stock_venta"
                    class="inline-flex h-6 w-6 items-center justify-center text-espresso transition-colors hover:bg-papel-alt disabled:opacity-35"
                    @click="cambiarCantidad(item.libro.id, 1)"
                  >
                    <Plus class="h-3 w-3" :stroke-width="2" aria-hidden="true" />
                  </button>
                </div>

                <button
                  type="button"
                  aria-label="Quitar ítem"
                  class="inline-flex h-6 w-6 items-center justify-center rounded-[4px] text-mist transition-colors hover:bg-alerta-fondo hover:text-alerta"
                  @click="quitarDelCarrito(item.libro.id)"
                >
                  <Trash2 class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
                </button>
              </div>
            </div>
          </div>
        </div>

        <!-- Pie fijo de cobro rápido (siempre visible) -->
        <div class="shrink-0 space-y-3 border-t border-borde bg-papel/75 p-4">
          <div
            v-if="sugerenciasPos.length > 0 && cajaStore.tieneCajaAbierta"
            class="rounded-[2px] border border-borde bg-superficie p-2.5"
          >
            <p class="font-mono text-[0.625rem] uppercase tracking-[0.08em] text-leather">
              Sugeridos para sumar (IA)
            </p>
            <div class="mt-1.5 space-y-1.5">
              <div
                v-for="sug in sugerenciasPos"
                :key="sug.id"
                class="flex items-center justify-between gap-2 text-xs"
              >
                <div class="min-w-0 flex-1">
                  <p class="truncate font-medium text-espresso">{{ sug.titulo }}</p>
                  <p class="truncate font-mono text-[0.625rem] text-mist">
                    {{ formatearBs(sug.precio_venta) }} · {{ sug.motivo }}
                  </p>
                </div>
                <button
                  type="button"
                  class="shrink-0 rounded-[2px] border border-borde-fuerte bg-papel px-2 py-1 font-mono text-[0.625rem] font-semibold text-midnight hover:bg-midnight hover:text-superficie"
                  @click="agregarSugerenciaPos(sug)"
                >
                  + Agregar
                </button>
              </div>
            </div>
          </div>

          <!-- Cliente opcional compacto -->
          <div>
            <button
              type="button"
              class="inline-flex items-center gap-1.5 font-mono text-[0.6875rem] text-mist transition-colors hover:text-espresso"
              @click="mostrarClienteId = !mostrarClienteId"
            >
              <User class="h-3 w-3" :stroke-width="1.75" aria-hidden="true" />
              <span>{{ mostrarClienteId || clienteIdInput ? 'Ocultar cliente registrado' : '+ Asociar ID de cliente (opcional)' }}</span>
            </button>
            <input
              v-if="mostrarClienteId || clienteIdInput"
              v-model="clienteIdInput"
              type="number"
              min="1"
              placeholder="ID de cliente registrado"
              aria-label="ID de cliente registrado (opcional)"
              class="input-editorial mt-1.5 py-1.5 font-mono text-xs"
            />
          </div>

          <!-- Método de pago -->
          <fieldset>
            <legend class="mb-1.5 font-mono text-[0.625rem] font-medium uppercase tracking-[0.1em] text-mist">
              Método de pago
            </legend>
            <div class="grid grid-cols-4 gap-1">
              <button
                v-for="m in METODOS_PAGO"
                :key="m.value"
                type="button"
                class="rounded-[4px] border px-1.5 py-1.5 text-[0.6875rem] font-medium transition-colors"
                :class="
                  metodoPago === m.value
                    ? 'border-midnight bg-midnight text-superficie'
                    : 'border-borde-fuerte bg-superficie text-espresso hover:bg-papel-alt'
                "
                @click="metodoPago = m.value"
              >
                {{ m.label }}
              </button>
            </div>
          </fieldset>

          <!-- Pago rápido en efectivo y cálculo automático de cambio -->
          <div v-if="metodoPago === 'efectivo'" class="space-y-2 border-t border-borde pt-2.5">
            <div class="flex items-center justify-between gap-2">
              <label for="pos-monto-recibido" class="font-mono text-[0.6875rem] uppercase tracking-wider text-mist">
                Recibido (Bs)
              </label>
              <input
                id="pos-monto-recibido"
                v-model="montoRecibidoInput"
                type="number"
                step="0.50"
                min="0"
                placeholder="0.00"
                class="input-editorial w-32 py-1 text-right font-mono text-xs font-semibold"
              />
            </div>

            <div class="grid grid-cols-4 gap-1">
              <button
                type="button"
                :disabled="totalCarrito <= 0"
                class="rounded-[4px] border border-borde-fuerte bg-superficie py-1 font-mono text-[0.6875rem] font-medium text-espresso transition-colors hover:border-midnight hover:bg-papel-alt disabled:opacity-40"
                @click="fijarDenominacion('exacto')"
              >
                Exacto
              </button>
              <button
                type="button"
                class="rounded-[4px] border border-borde-fuerte bg-superficie py-1 font-mono text-[0.6875rem] font-medium text-espresso transition-colors hover:border-midnight hover:bg-papel-alt"
                @click="fijarDenominacion(50)"
              >
                Bs 50
              </button>
              <button
                type="button"
                class="rounded-[4px] border border-borde-fuerte bg-superficie py-1 font-mono text-[0.6875rem] font-medium text-espresso transition-colors hover:border-midnight hover:bg-papel-alt"
                @click="fijarDenominacion(100)"
              >
                Bs 100
              </button>
              <button
                type="button"
                class="rounded-[4px] border border-borde-fuerte bg-superficie py-1 font-mono text-[0.6875rem] font-medium text-espresso transition-colors hover:border-midnight hover:bg-papel-alt"
                @click="fijarDenominacion(200)"
              >
                Bs 200
              </button>
            </div>

            <div
              v-if="cambioCalculado !== null && totalCarrito > 0"
              class="flex items-center justify-between rounded-[2px] border px-2.5 py-1.5 font-mono text-xs"
              :class="
                cambioCalculado >= 0
                  ? 'border-exito-borde bg-exito-fondo text-exito'
                  : 'border-advertencia-borde bg-advertencia-fondo text-advertencia'
              "
            >
              <span>{{ cambioCalculado >= 0 ? 'Cambio a entregar' : 'Monto faltante' }}</span>
              <strong class="font-semibold">{{ formatearBs(Math.abs(cambioCalculado)) }}</strong>
            </div>
          </div>

          <!-- Subtotal y Total -->
          <div class="space-y-1 border-t border-borde pt-2.5">
            <div class="flex items-center justify-between text-xs text-mist">
              <span>Subtotal ({{ totalUnidadesCarrito }} ítems)</span>
              <span class="font-mono">{{ formatearBs(totalCarrito) }}</span>
            </div>
            <div class="flex items-baseline justify-between">
              <span class="text-sm font-semibold text-espresso">Total a cobrar</span>
              <span class="font-mono text-2xl font-semibold text-midnight">
                {{ formatearBs(totalCarrito) }}
              </span>
            </div>
          </div>

          <!-- CTA Principal Cobrar + Badge F9 -->
          <button
            type="button"
            :disabled="!puedeConfirmarVenta"
            class="flex w-full items-center justify-between rounded-[4px] bg-midnight px-4 py-3 text-sm font-semibold text-superficie transition-colors hover:bg-midnight-elevated disabled:cursor-not-allowed disabled:opacity-45"
            @click="confirmarVenta"
          >
            <span>
              {{ procesandoVenta ? 'Procesando cobro...' : `Cobrar ${formatearBs(totalCarrito)}` }}
            </span>
            <kbd class="rounded-[2px] border border-parchment/35 bg-midnight-elevated px-1.5 py-0.5 font-mono text-[0.625rem] font-medium text-parchment">
              F9
            </kbd>
          </button>
        </div>
      </aside>
    </div>

    <!-- =====================================================================
         BARRA INFERIOR Y PANEL COLAPSABLE DE TICKET PARA MÓVIL / TABLET (< lg)
         ===================================================================== -->
    <div class="no-print fixed inset-x-0 bottom-0 z-30 border-t border-borde-fuerte bg-superficie lg:hidden">
      <!-- Panel expandible -->
      <div
        v-if="ticketMovilAbierto"
        class="max-h-[75dvh] overflow-y-auto border-b border-borde bg-superficie p-4"
      >
        <div class="mb-3 flex items-center justify-between border-b border-borde pb-2.5">
          <h2 class="font-serif text-lg font-semibold text-espresso">
            Ticket de Venta ({{ totalUnidadesCarrito }})
          </h2>
          <div class="flex items-center gap-3">
            <button
              v-if="carrito.length > 0"
              type="button"
              class="text-xs font-medium text-alerta"
              @click="vaciarCarrito"
            >
              Vaciar
            </button>
            <button
              type="button"
              class="rounded-[4px] border border-borde-fuerte p-1 text-espresso"
              aria-label="Ocultar ticket"
              @click="ticketMovilAbierto = false"
            >
              <X class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
            </button>
          </div>
        </div>

        <div v-if="errorVenta" role="alert" class="alerta-error mb-3 px-3 py-2 text-xs">
          {{ errorVenta }}
        </div>

        <div v-if="carrito.length === 0" class="py-6 text-center text-xs text-mist">
          Agrega ejemplares desde el catálogo para cobrar.
        </div>

        <div v-else class="space-y-3">
          <div class="max-h-44 divide-y divide-borde overflow-y-auto">
            <div v-for="item in carrito" :key="item.libro.id" class="flex items-center justify-between gap-2 py-2">
              <div class="min-w-0 flex-1">
                <p class="truncate text-xs font-semibold text-espresso">{{ item.libro.titulo }}</p>
                <p class="font-mono text-[0.6875rem] text-mist">{{ formatearBs(item.libro.precio_venta) }} c/u</p>
              </div>
              <div class="flex items-center gap-1">
                <button
                  type="button"
                  aria-label="Disminuir cantidad"
                  class="inline-flex h-6 w-6 items-center justify-center rounded-[4px] border border-borde-fuerte bg-papel"
                  @click="cambiarCantidad(item.libro.id, -1)"
                >
                  <Minus class="h-3 w-3" aria-hidden="true" />
                </button>
                <span class="w-6 text-center font-mono text-xs font-semibold">{{ item.cantidad }}</span>
                <button
                  type="button"
                  aria-label="Aumentar cantidad"
                  :disabled="item.cantidad >= item.libro.stock_venta"
                  class="inline-flex h-6 w-6 items-center justify-center rounded-[4px] border border-borde-fuerte bg-papel disabled:opacity-40"
                  @click="cambiarCantidad(item.libro.id, 1)"
                >
                  <Plus class="h-3 w-3" aria-hidden="true" />
                </button>
              </div>
            </div>
          </div>

          <!-- Cliente opcional compacto (móvil) -->
          <div class="border-t border-borde pt-2.5">
            <button
              type="button"
              class="inline-flex items-center gap-1.5 font-mono text-[0.6875rem] text-mist transition-colors hover:text-espresso"
              @click="mostrarClienteId = !mostrarClienteId"
            >
              <User class="h-3 w-3" :stroke-width="1.75" aria-hidden="true" />
              <span>{{ mostrarClienteId || clienteIdInput ? 'Ocultar cliente registrado' : '+ Asociar ID de cliente (opcional)' }}</span>
            </button>
            <input
              v-if="mostrarClienteId || clienteIdInput"
              v-model="clienteIdInput"
              type="number"
              min="1"
              placeholder="ID de cliente registrado"
              aria-label="ID de cliente registrado (opcional)"
              class="input-editorial mt-1.5 py-1.5 font-mono text-xs"
            />
          </div>

          <div class="grid grid-cols-4 gap-1 border-t border-borde pt-2.5">
            <button
              v-for="m in METODOS_PAGO"
              :key="m.value"
              type="button"
              class="rounded-[4px] border px-1.5 py-1.5 text-[0.6875rem] font-medium"
              :class="
                metodoPago === m.value
                  ? 'border-midnight bg-midnight text-superficie'
                  : 'border-borde-fuerte bg-papel text-espresso'
              "
              @click="metodoPago = m.value"
            >
              {{ m.label }}
            </button>
          </div>

          <div v-if="metodoPago === 'efectivo'" class="space-y-2 border-t border-borde pt-2.5">
            <div class="flex items-center justify-between gap-2">
              <label for="pos-monto-recibido-movil" class="font-mono text-xs uppercase tracking-wider text-mist">
                Recibido (Bs)
              </label>
              <input
                id="pos-monto-recibido-movil"
                v-model="montoRecibidoInput"
                type="number"
                step="0.50"
                min="0"
                placeholder="0.00"
                class="input-editorial w-28 py-1 text-right font-mono text-xs font-semibold"
              />
            </div>

            <div class="grid grid-cols-4 gap-1">
              <button
                type="button"
                :disabled="totalCarrito <= 0"
                class="rounded-[4px] border border-borde-fuerte bg-papel py-1 font-mono text-[0.6875rem] font-medium text-espresso disabled:opacity-40"
                @click="fijarDenominacion('exacto')"
              >
                Exacto
              </button>
              <button
                type="button"
                class="rounded-[4px] border border-borde-fuerte bg-papel py-1 font-mono text-[0.6875rem] font-medium text-espresso"
                @click="fijarDenominacion(50)"
              >
                Bs 50
              </button>
              <button
                type="button"
                class="rounded-[4px] border border-borde-fuerte bg-papel py-1 font-mono text-[0.6875rem] font-medium text-espresso"
                @click="fijarDenominacion(100)"
              >
                Bs 100
              </button>
              <button
                type="button"
                class="rounded-[4px] border border-borde-fuerte bg-papel py-1 font-mono text-[0.6875rem] font-medium text-espresso"
                @click="fijarDenominacion(200)"
              >
                Bs 200
              </button>
            </div>

            <div
              v-if="cambioCalculado !== null && totalCarrito > 0"
              class="flex items-center justify-between rounded-[2px] border px-2.5 py-1.5 font-mono text-xs"
              :class="
                cambioCalculado >= 0
                  ? 'border-exito-borde bg-exito-fondo text-exito'
                  : 'border-advertencia-borde bg-advertencia-fondo text-advertencia'
              "
            >
              <span>{{ cambioCalculado >= 0 ? 'Cambio a entregar' : 'Monto faltante' }}</span>
              <strong class="font-semibold">{{ formatearBs(Math.abs(cambioCalculado)) }}</strong>
            </div>
          </div>

          <button
            type="button"
            :disabled="!puedeConfirmarVenta"
            class="btn-primario w-full py-2.5"
            @click="confirmarVenta"
          >
            {{ procesandoVenta ? 'Procesando...' : `Cobrar ${formatearBs(totalCarrito)}` }}
          </button>
        </div>
      </div>

      <!-- Barra compacta siempre visible en móvil -->
      <div class="flex items-center justify-between gap-3 px-4 py-2.5">
        <div>
          <p class="font-mono text-[0.625rem] uppercase tracking-wider text-mist">
            {{ totalUnidadesCarrito }} {{ totalUnidadesCarrito === 1 ? 'ítem' : 'ítems' }}
          </p>
          <p class="font-mono text-base font-semibold text-midnight">
            {{ formatearBs(totalCarrito) }}
          </p>
        </div>
        <button
          type="button"
          class="btn-primario px-4 py-2 text-xs"
          @click="ticketMovilAbierto = !ticketMovilAbierto"
        >
          <ShoppingBag class="h-3.5 w-3.5 text-parchment" :stroke-width="1.75" aria-hidden="true" />
          <span>{{ ticketMovilAbierto ? 'Ocultar Ticket' : 'Ver Ticket y Cobrar' }}</span>
        </button>
      </div>
    </div>

    <!-- =====================================================================
         MODAL DE COMPROBANTE IMPRIMIBLE
         ===================================================================== -->
    <dialog
      ref="dialogComprobanteRef"
      closedby="any"
      aria-labelledby="dialog-comprobante-titulo"
      class="dialog-editorial print-area"
      style="--dialog-max-w: 32rem"
      @cancel="manejarCancelDialogo($event, dialogComprobanteRef)"
      @click="manejarClickBackdrop($event, dialogComprobanteRef)"
    >
      <template v-if="comprobanteVenta">
        <div class="flex items-start justify-between gap-3 border-b border-borde pb-4">
          <div>
            <span class="inline-flex items-center gap-1 rounded-[2px] border border-exito-borde bg-exito-fondo px-2 py-0.5 font-mono text-[0.6875rem] font-semibold text-exito">
              <CheckCircle2 class="h-3 w-3" :stroke-width="1.75" aria-hidden="true" />
              <span>Venta registrada</span>
            </span>
            <h2 id="dialog-comprobante-titulo" class="mt-2 font-serif text-2xl font-semibold text-espresso">
              Comprobante <span class="font-mono text-lg">#{{ comprobanteVenta.id }}</span>
            </h2>
            <p class="mt-0.5 font-mono text-[0.6875rem] text-mist">
              {{ formatearFechaHora(comprobanteVenta.fecha) }} ·
              {{ etiquetaMetodoPago(comprobanteVenta.metodo_pago) }} ·
              {{ comprobanteVenta.cajero?.nombre || authStore.user?.nombre }}
            </p>
          </div>
          <button
            type="button"
            class="no-print inline-flex h-8 w-8 items-center justify-center rounded-[4px] border border-borde-fuerte text-espresso hover:bg-papel-alt"
            aria-label="Cerrar comprobante"
            @click="cerrarComprobante"
          >
            <X class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
          </button>
        </div>

        <div class="mt-4 divide-y divide-borde border-y border-borde">
          <div
            v-for="det in comprobanteVenta.detalles"
            :key="det.id"
            class="flex items-center justify-between gap-3 py-2.5 text-xs"
          >
            <span class="min-w-0">
              <strong class="font-mono font-semibold text-espresso">{{ det.cantidad }}x</strong>
              <span class="ml-1.5 text-espresso">{{ det.libro?.titulo || `Libro #${det.libro_id}` }}</span>
              <span class="ml-1 font-mono text-mist">({{ formatearBs(det.precio_unitario) }})</span>
            </span>
            <span class="shrink-0 font-mono font-semibold text-espresso">{{ formatearBs(det.subtotal) }}</span>
          </div>
        </div>

        <div class="mt-4 flex items-baseline justify-between">
          <span class="text-sm font-semibold text-espresso">Total cobrado</span>
          <span class="font-mono text-2xl font-semibold text-exito">
            {{ formatearBs(comprobanteVenta.total) }}
          </span>
        </div>

        <div class="mt-4 flex flex-col items-center justify-center rounded-[2px] border border-borde bg-white px-3 py-2.5">
          <CodigoBarrasSvg
            :valor="`VNT-${comprobanteVenta.id}`"
            formato="CODE128"
            :alto="38"
            :ancho-barra="1.4"
            :tamano-fuente="11"
            :etiqueta-aria="`Código de comprobante VNT-${comprobanteVenta.id}`"
          />
          <p class="mt-1 font-mono text-[0.625rem] uppercase tracking-wider text-mist">
            Comprobante interno no fiscal
          </p>
        </div>

        <div class="no-print mt-5 flex justify-end gap-2 border-t border-borde pt-4">
          <button type="button" class="btn-secundario text-xs" @click="cerrarComprobante">
            Cerrar
          </button>
          <button type="button" class="btn-primario text-xs" @click="imprimirComprobante">
            <Printer class="h-3.5 w-3.5 text-parchment" :stroke-width="1.75" aria-hidden="true" />
            <span>Imprimir</span>
          </button>
        </div>
      </template>
    </dialog>

    <!-- =====================================================================
         DRAWER DE VENTAS RECIENTES
         ===================================================================== -->
    <dialog
      ref="drawerHistorialRef"
      closedby="any"
      aria-labelledby="drawer-historial-titulo"
      class="drawer-editorial no-print"
      style="--drawer-max-w: 36rem"
      @cancel="manejarCancelDialogo($event, drawerHistorialRef)"
      @click="manejarClickBackdrop($event, drawerHistorialRef)"
    >
      <header class="flex shrink-0 items-center justify-between border-b border-borde bg-papel px-5 py-4">
        <div>
          <h2 id="drawer-historial-titulo" class="font-serif text-xl font-semibold text-espresso">
            Ventas recientes
          </h2>
          <p class="text-xs text-mist">
            {{ authStore.esCajero ? 'Tus operaciones registradas' : 'Historial global reciente' }}
          </p>
        </div>

        <div class="flex items-center gap-2">
          <button
            type="button"
            class="btn-secundario px-2.5 py-1.5 text-xs"
            @click="cargarVentasRecientes"
          >
            <RefreshCw class="h-3.5 w-3.5 text-mist" :stroke-width="1.75" aria-hidden="true" />
            <span>Refrescar</span>
          </button>
          <button
            type="button"
            class="inline-flex h-8 w-8 items-center justify-center rounded-[4px] border border-borde-fuerte bg-superficie text-espresso hover:bg-papel-alt"
            aria-label="Cerrar historial"
            @click="cerrarHistorial"
          >
            <X class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
          </button>
        </div>
      </header>

      <div class="scroller-papel flex-1 overflow-y-auto p-5">
        <div v-if="errorVentas" role="alert" class="alerta-error mb-4 text-xs">
          {{ errorVentas }}
        </div>
        <div v-if="cargandoVentas" class="py-10 text-center font-mono text-xs text-mist">
          Cargando historial...
        </div>
        <div v-else-if="ventasRecientes.length === 0" class="py-10 text-center text-sm text-mist">
          No hay ventas registradas aún.
        </div>
        <div v-else class="divide-y divide-borde border border-borde bg-superficie">
          <article
            v-for="venta in ventasRecientes"
            :key="venta.id"
            class="p-3.5 transition-colors hover:bg-papel-alt/40"
            :class="ventaDestacadaId === venta.id ? 'bg-advertencia-fondo/70 ring-1 ring-inset ring-advertencia-borde' : ''"
          >
            <div class="flex items-center justify-between gap-2">
              <div class="flex items-center gap-2">
                <span class="font-mono text-xs font-semibold text-midnight">#{{ venta.id }}</span>
                <span class="rounded-[2px] border border-borde bg-papel px-1.5 py-0.5 font-mono text-[0.625rem] text-espresso">
                  {{ etiquetaMetodoPago(venta.metodo_pago) }}
                </span>
              </div>
              <span class="font-mono text-sm font-semibold text-espresso">
                {{ formatearBs(venta.total) }}
              </span>
            </div>

            <p class="mt-1 font-mono text-[0.6875rem] text-mist">
              {{ formatearFechaHora(venta.fecha) }} · {{ venta.cajero?.nombre || '—' }}
            </p>

            <p class="mt-2 text-xs text-espresso/85">
              <span v-for="(d, idx) in venta.detalles" :key="d.id">
                <span class="font-mono font-semibold">{{ d.cantidad }}x</span> {{ d.libro?.titulo || `#${d.libro_id}` }}<span v-if="idx < venta.detalles.length - 1">, </span>
              </span>
            </p>
          </article>
        </div>
      </div>
    </dialog>
  </div>
</template>
