<script setup>
import { computed, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import {
  AlertTriangle,
  CheckCircle2,
  Minus,
  Plus,
  Printer,
  RefreshCw,
  Search,
  ShoppingBag,
  Trash2,
} from 'lucide-vue-next'
import { useAuthStore } from '../../stores/authStore'
import { useCajaStore } from '../../stores/cajaStore'
import api, { extraerMensajeError } from '../../services/api'
import {
  METODOS_PAGO,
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

const carrito = ref([])
const metodoPago = ref('efectivo')
const clienteIdInput = ref('')
const procesandoVenta = ref(false)
const errorVenta = ref('')
const comprobanteVenta = ref(null)

const ventasRecientes = ref([])
const cargandoVentas = ref(false)

const categoriasDisponibles = computed(() => {
  const set = new Set()
  for (const l of libros.value) {
    if (l.categoria) set.add(l.categoria)
  }
  return Array.from(set)
})

const librosFiltrados = computed(() => {
  const q = busqueda.value.trim().toLowerCase()
  return libros.value.filter((libro) => {
    const coincideCat = !categoriaFiltro.value || libro.categoria === categoriaFiltro.value
    if (!coincideCat) return false
    if (!q) return true
    return (
      libro.titulo.toLowerCase().includes(q) ||
      libro.autor.toLowerCase().includes(q) ||
      libro.isbn.toLowerCase().includes(q)
    )
  })
})

const totalCarrito = computed(() => {
  return carrito.value.reduce((acc, item) => {
    return acc + Number(item.libro.precio_venta) * item.cantidad
  }, 0)
})

const cantidadEnCarrito = (libroId) => {
  return carrito.value.find((i) => i.libro.id === libroId)?.cantidad ?? 0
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
  try {
    const { data } = await api.get('/ventas')
    ventasRecientes.value = Array.isArray(data) ? data.slice(0, 15) : []
  } catch {
    ventasRecientes.value = []
  } finally {
    cargandoVentas.value = false
  }
}

async function confirmarVenta() {
  if (!cajaStore.tieneCajaAbierta || carrito.value.length === 0) return

  errorVenta.value = ''
  procesandoVenta.value = true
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
    clienteIdInput.value = ''

    await Promise.all([cargarLibros(), cargarVentasRecientes(), cajaStore.cargarCajaActual()])
  } catch (err) {
    errorVenta.value = extraerMensajeError(err, 'No se pudo completar la venta.')
  } finally {
    procesandoVenta.value = false
  }
}

function imprimirComprobante() {
  window.print()
}

onMounted(() => {
  if (!cajaStore.inicializada) {
    cajaStore.cargarCajaActual()
  }
  cargarLibros()
  cargarVentasRecientes()
})
</script>

<template>
  <div class="space-y-6">
    <div class="no-print flex flex-wrap items-center justify-between gap-3 border-b border-borde pb-4">
      <div>
        <h1 class="font-serif text-2xl font-semibold tracking-tight text-tinta sm:text-3xl">
          Punto de Venta (POS)
        </h1>
        <p class="mt-1 text-sm text-secundario">
          Venta directa descontando exclusivamente <code class="rounded bg-hover px-1.5 py-0.5 font-mono text-xs text-tinta">stock_venta</code> con
          protección transaccional.
        </p>
      </div>
    </div>

    <!-- Bloqueo claro si no hay caja abierta -->
    <div
      v-if="!cajaStore.tieneCajaAbierta"
      role="alert"
      class="no-print rounded-lg border border-lectura-borde bg-lectura-fondo p-5"
    >
      <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
        <div class="flex items-start gap-3">
          <AlertTriangle class="mt-0.5 h-5 w-5 shrink-0 text-lectura" :stroke-width="1.75" aria-hidden="true" />
          <div>
            <h2 class="font-serif text-lg font-semibold text-tinta">Caja cerrada — Ventas bloqueadas</h2>
            <p class="mt-0.5 text-sm text-secundario">
              Debes abrir una caja antes de poder agregar ítems o cobrar ventas en el punto de venta.
            </p>
          </div>
        </div>
        <RouterLink to="/caja" class="btn-lectura shrink-0">
          Abrir caja ahora
        </RouterLink>
      </div>
    </div>

    <!-- Comprobante tras vender -->
    <section
      v-if="comprobanteVenta"
      aria-live="polite"
      class="print-area rounded-lg border border-exito-borde bg-exito-fondo p-5"
    >
      <div class="flex flex-wrap items-start justify-between gap-3 border-b border-exito-borde pb-3">
        <div>
          <span class="inline-flex items-center gap-1 rounded-md bg-exito px-2.5 py-0.5 text-xs font-semibold text-white">
            <CheckCircle2 class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
            <span>Venta registrada</span>
          </span>
          <h2 class="mt-2 font-serif text-xl font-semibold text-tinta tabular-nums">
            Comprobante Venta #{{ comprobanteVenta.id }}
          </h2>
          <p class="mt-0.5 text-xs text-secundario">
            Fecha: {{ formatearFechaHora(comprobanteVenta.fecha) }} ·
            Método: {{ etiquetaMetodoPago(comprobanteVenta.metodo_pago) }} ·
            Cajero: {{ comprobanteVenta.cajero?.nombre || authStore.user?.nombre }}
          </p>
        </div>

        <div class="no-print flex items-center gap-2">
          <button
            type="button"
            class="btn-secundario px-3 py-1.5 text-xs font-semibold"
            @click="imprimirComprobante"
          >
            <Printer class="h-3.5 w-3.5 text-secundario" :stroke-width="1.75" aria-hidden="true" />
            <span>Imprimir</span>
          </button>
          <button
            type="button"
            class="btn-secundario px-3 py-1.5 text-xs font-semibold"
            @click="comprobanteVenta = null"
          >
            Cerrar comprobante
          </button>
        </div>
      </div>

      <div class="mt-3 space-y-1.5 text-sm">
        <div
          v-for="det in comprobanteVenta.detalles"
          :key="det.id"
          class="flex items-center justify-between rounded-md border border-borde bg-superficie px-3 py-2 text-xs sm:text-sm"
        >
          <span>
            <strong class="font-semibold text-tinta tabular-nums">{{ det.cantidad }}x</strong>
            {{ det.libro?.titulo || `Libro #${det.libro_id}` }}
            <span class="text-secundario tabular-nums">({{ formatearBs(det.precio_unitario) }} c/u)</span>
          </span>
          <span class="font-bold text-tinta tabular-nums">{{ formatearBs(det.subtotal) }}</span>
        </div>
      </div>

      <div class="mt-3 flex items-center justify-between border-t border-exito-borde pt-3">
        <span class="text-sm font-semibold text-exito">Total cobrado</span>
        <span class="font-serif text-2xl font-semibold text-exito tabular-nums">{{ formatearBs(comprobanteVenta.total) }}</span>
      </div>
    </section>

    <div class="no-print grid gap-6 lg:grid-cols-12">
      <!-- Buscador y lista de libros -->
      <section class="space-y-4 lg:col-span-7">
        <div role="search" aria-label="Buscar libro para venta" class="card-editorial p-4">
          <div class="grid gap-3 sm:grid-cols-3">
            <div class="sm:col-span-2">
              <label for="pos-buscar" class="label-editorial">
                Buscar libro
              </label>
              <div class="relative">
                <Search
                  class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-secundario"
                  :stroke-width="1.75"
                  aria-hidden="true"
                />
                <input
                  id="pos-buscar"
                  v-model="busqueda"
                  type="search"
                  placeholder="Título, autor o ISBN..."
                  class="input-editorial pl-9"
                />
              </div>
            </div>

            <div>
              <label for="pos-cat" class="label-editorial">
                Categoría
              </label>
              <select
                id="pos-cat"
                v-model="categoriaFiltro"
                class="input-editorial px-3"
              >
                <option value="">Todas</option>
                <option v-for="cat in categoriasDisponibles" :key="cat" :value="cat">
                  {{ cat }}
                </option>
              </select>
            </div>
          </div>
        </div>

        <div class="grid gap-3 sm:grid-cols-2">
          <div v-if="cargandoLibros" class="col-span-full py-8 text-center text-sm text-secundario">
            Cargando libros...
          </div>
          <div
            v-else-if="librosFiltrados.length === 0"
            class="col-span-full rounded-lg border border-dashed border-borde bg-superficie p-8 text-center text-sm text-secundario"
          >
            No hay libros que coincidan con tu búsqueda.
          </div>

          <article
            v-for="libro in librosFiltrados"
            :key="libro.id"
            class="card-editorial-interactiva flex flex-col justify-between p-3.5"
          >
            <div>
              <div class="flex items-start justify-between gap-2">
                <span class="rounded-md border border-borde bg-papel px-2 py-0.5 text-[0.6875rem] font-medium text-secundario">
                  {{ libro.categoria }}
                </span>
                <span class="text-sm font-bold text-biblioteca tabular-nums">{{ formatearBs(libro.precio_venta) }}</span>
              </div>
              <h2 class="mt-2 font-sans text-sm font-bold leading-snug text-tinta">{{ libro.titulo }}</h2>
              <p class="mt-0.5 text-xs text-secundario">
                {{ libro.autor }} · <span class="font-mono tabular-nums">{{ libro.isbn }}</span>
              </p>
            </div>

            <div class="mt-3 flex items-center justify-between gap-2 border-t border-borde pt-2.5">
              <div class="flex gap-1.5 text-[0.6875rem]">
                <span
                  class="rounded-md border px-2 py-0.5 font-semibold tabular-nums"
                  :class="
                    libro.stock_venta > 0
                      ? 'border-exito-borde bg-exito-fondo text-exito'
                      : 'border-alerta-borde bg-alerta-fondo text-alerta'
                  "
                >
                  Venta: {{ libro.stock_venta }}
                </span>
                <span class="rounded-md border border-borde bg-papel px-2 py-0.5 text-secundario tabular-nums">
                  Sala: {{ libro.stock_sala }}
                </span>
              </div>

              <button
                type="button"
                :disabled="
                  !cajaStore.tieneCajaAbierta ||
                  libro.stock_venta <= 0 ||
                  cantidadEnCarrito(libro.id) >= libro.stock_venta
                "
                class="btn-primario px-3 py-1.5 text-xs disabled:bg-hover disabled:text-secundario disabled:opacity-100"
                @click="agregarAlCarrito(libro)"
              >
                {{ cantidadEnCarrito(libro.id) > 0 ? `Agregar (${cantidadEnCarrito(libro.id)})` : 'Agregar' }}
              </button>
            </div>
          </article>
        </div>
      </section>

      <!-- Carrito y cobro -->
      <aside class="lg:col-span-5">
        <div
          class="card-editorial p-5 lg:sticky lg:top-20"
          :class="{ 'opacity-75': !cajaStore.tieneCajaAbierta }"
        >
          <div class="flex items-center justify-between border-b border-borde pb-3">
            <div class="flex items-center gap-2">
              <ShoppingBag class="h-4 w-4 text-biblioteca" :stroke-width="1.75" aria-hidden="true" />
              <h2 class="font-serif text-lg font-semibold text-tinta">Carrito de venta</h2>
            </div>
            <button
              v-if="carrito.length > 0"
              type="button"
              class="text-xs font-medium text-alerta hover:underline"
              @click="vaciarCarrito"
            >
              Vaciar
            </button>
          </div>

          <div v-if="errorVenta" role="alert" class="alerta-error mt-3 px-3 py-2 text-xs">
            {{ errorVenta }}
          </div>

          <div v-if="carrito.length === 0" class="py-10 text-center text-sm text-secundario">
            Agrega libros desde el listado para armar una venta.
          </div>

          <div v-else class="mt-4 space-y-3.5">
            <div class="max-h-72 space-y-2 overflow-y-auto pr-1">
              <div
                v-for="item in carrito"
                :key="item.libro.id"
                class="flex items-center justify-between gap-2 rounded-md border border-borde bg-papel p-2.5"
              >
                <div class="min-w-0 flex-1">
                  <p class="truncate text-xs font-bold text-tinta">{{ item.libro.titulo }}</p>
                  <p class="text-[0.6875rem] text-secundario tabular-nums">
                    {{ formatearBs(item.libro.precio_venta) }} c/u · Disp: {{ item.libro.stock_venta }}
                  </p>
                </div>

                <div class="flex items-center gap-1">
                  <button
                    type="button"
                    aria-label="Disminuir cantidad"
                    class="inline-flex h-7 w-7 items-center justify-center rounded-md border border-borde bg-superficie text-tinta transition hover:bg-hover"
                    @click="cambiarCantidad(item.libro.id, -1)"
                  >
                    <Minus class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
                  </button>
                  <span class="w-6 text-center text-xs font-bold text-tinta tabular-nums">{{ item.cantidad }}</span>
                  <button
                    type="button"
                    aria-label="Aumentar cantidad"
                    :disabled="item.cantidad >= item.libro.stock_venta"
                    class="inline-flex h-7 w-7 items-center justify-center rounded-md border border-borde bg-superficie text-tinta transition hover:bg-hover disabled:opacity-40"
                    @click="cambiarCantidad(item.libro.id, 1)"
                  >
                    <Plus class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
                  </button>
                  <button
                    type="button"
                    aria-label="Quitar libro"
                    class="ml-1 inline-flex h-7 w-7 items-center justify-center rounded-md text-alerta transition hover:bg-alerta-fondo"
                    @click="quitarDelCarrito(item.libro.id)"
                  >
                    <Trash2 class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
                  </button>
                </div>
              </div>
            </div>

            <fieldset class="border-t border-borde pt-3">
              <legend class="text-xs font-semibold uppercase tracking-wider text-secundario">
                Método de pago
              </legend>
              <div class="mt-2 grid grid-cols-2 gap-2">
                <label
                  v-for="m in METODOS_PAGO"
                  :key="m.value"
                  class="flex cursor-pointer items-center gap-2 rounded-md border px-3 py-2 text-xs font-medium transition-colors"
                  :class="
                    metodoPago === m.value
                      ? 'border-biblioteca bg-biblioteca-suave font-semibold text-biblioteca'
                      : 'border-borde bg-superficie text-tinta hover:bg-hover'
                  "
                >
                  <input
                    v-model="metodoPago"
                    type="radio"
                    name="metodo_pago"
                    :value="m.value"
                  />
                  <span>{{ m.label }}</span>
                </label>
              </div>
            </fieldset>

            <div>
              <label for="pos-cliente-id" class="mb-1 block text-xs font-medium text-secundario">
                ID Cliente registrado (opcional)
              </label>
              <input
                id="pos-cliente-id"
                v-model="clienteIdInput"
                type="number"
                min="1"
                placeholder="Dejar vacío para venta rápida"
                class="input-editorial px-3 py-1.5 text-xs tabular-nums"
              />
            </div>

            <div class="border-t border-borde pt-3">
              <div class="flex items-baseline justify-between">
                <span class="text-sm font-semibold text-tinta">Total a cobrar</span>
                <span class="font-serif text-2xl font-semibold text-biblioteca tabular-nums">{{ formatearBs(totalCarrito) }}</span>
              </div>

              <button
                type="button"
                :disabled="!cajaStore.tieneCajaAbierta || procesandoVenta"
                class="btn-primario mt-3 w-full py-3 disabled:bg-borde disabled:text-secundario disabled:opacity-100"
                @click="confirmarVenta"
              >
                {{ procesandoVenta ? 'Procesando venta...' : `Confirmar venta (${formatearBs(totalCarrito)})` }}
              </button>
            </div>
          </div>
        </div>
      </aside>
    </div>

    <!-- Historial reciente -->
    <section class="card-editorial no-print overflow-hidden">
      <div class="flex flex-wrap items-center justify-between gap-2 border-b border-borde px-5 py-3.5">
        <div>
          <h2 id="tabla-ventas-titulo" class="font-serif text-lg font-semibold text-tinta">Ventas recientes</h2>
          <p class="text-xs text-secundario">
            {{ authStore.esCajero ? 'Mostrando únicamente tus ventas registradas.' : 'Historial global de ventas.' }}
          </p>
        </div>
        <button
          type="button"
          class="btn-secundario px-3 py-1.5 text-xs"
          @click="cargarVentasRecientes"
        >
          <RefreshCw class="h-3.5 w-3.5 text-secundario" :stroke-width="1.75" aria-hidden="true" />
          <span>Refrescar</span>
        </button>
      </div>

      <div tabindex="0" role="region" aria-labelledby="tabla-ventas-titulo" class="tabla-wrapper">
        <table class="tabla-operativa">
          <thead>
            <tr>
              <th scope="col">Venta</th>
              <th scope="col">Fecha</th>
              <th scope="col">Cajero</th>
              <th scope="col">Método</th>
              <th scope="col">Ítems</th>
              <th scope="col" class="text-right">Total</th>
            </tr>
          </thead>
          <tbody class="bg-superficie">
            <tr v-if="cargandoVentas">
              <td colspan="6" class="py-6 text-center text-secundario">Cargando historial...</td>
            </tr>
            <tr v-else-if="ventasRecientes.length === 0">
              <td colspan="6" class="py-6 text-center text-secundario">No hay ventas registradas aún.</td>
            </tr>
            <tr v-for="venta in ventasRecientes" :key="venta.id">
              <td class="whitespace-nowrap font-mono text-xs font-bold text-tinta tabular-nums">#{{ venta.id }}</td>
              <td class="whitespace-nowrap text-xs text-secundario tabular-nums">{{ formatearFechaHora(venta.fecha) }}</td>
              <td class="whitespace-nowrap text-xs text-tinta">{{ venta.cajero?.nombre || '—' }}</td>
              <td class="whitespace-nowrap text-xs text-secundario">{{ etiquetaMetodoPago(venta.metodo_pago) }}</td>
              <td class="text-xs text-secundario">
                <span v-for="(d, idx) in venta.detalles" :key="d.id">
                  <span class="font-semibold text-tinta tabular-nums">{{ d.cantidad }}x</span> {{ d.libro?.titulo || `#${d.libro_id}` }}<span v-if="idx < venta.detalles.length - 1">, </span>
                </span>
              </td>
              <td class="whitespace-nowrap text-right font-bold text-tinta tabular-nums">{{ formatearBs(venta.total) }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</template>
