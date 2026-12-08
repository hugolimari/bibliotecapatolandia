<script setup>
import { computed, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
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

onMounted(() => {
  cajaStore.cargarCajaActual()
  cargarLibros()
  cargarVentasRecientes()
})
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Punto de Venta (POS)</h1>
        <p class="text-sm text-slate-600">
          Venta directa descontando exclusivamente <code class="rounded bg-slate-100 px-1 text-xs">stock_venta</code> con
          protección transaccional.
        </p>
      </div>
    </div>

    <!-- Bloqueo claro si no hay caja abierta -->
    <div
      v-if="!cajaStore.tieneCajaAbierta"
      role="alert"
      class="rounded-2xl border-2 border-amber-300 bg-amber-50 p-5 shadow-sm"
    >
      <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
        <div>
          <h2 class="text-base font-bold text-amber-950">Caja cerrada — Ventas bloqueadas</h2>
          <p class="mt-1 text-sm text-amber-800">
            Debes abrir una caja antes de poder agregar ítems o cobrar ventas en el punto de venta.
          </p>
        </div>
        <RouterLink
          to="/caja"
          class="shrink-0 rounded-xl bg-amber-600 px-4 py-2.5 text-center text-sm font-semibold text-white shadow-sm transition hover:bg-amber-700"
        >
          Abrir caja ahora
        </RouterLink>
      </div>
    </div>

    <!-- Comprobante tras vender -->
    <section
      v-if="comprobanteVenta"
      aria-live="polite"
      class="rounded-2xl border border-emerald-200 bg-emerald-50/70 p-5 shadow-sm"
    >
      <div class="flex flex-wrap items-start justify-between gap-3 border-b border-emerald-200 pb-3">
        <div>
          <span class="rounded-full bg-emerald-600 px-2.5 py-0.5 text-xs font-semibold text-white">
            Venta registrada
          </span>
          <h2 class="mt-1.5 text-lg font-bold text-emerald-950">
            Comprobante Venta #{{ comprobanteVenta.id }}
          </h2>
          <p class="text-xs text-emerald-800">
            Fecha: {{ formatearFechaHora(comprobanteVenta.fecha) }} ·
            Método: {{ etiquetaMetodoPago(comprobanteVenta.metodo_pago) }} ·
            Cajero: {{ comprobanteVenta.cajero?.nombre || authStore.user?.nombre }}
          </p>
        </div>

        <button
          type="button"
          class="rounded-lg border border-emerald-300 bg-white px-3 py-1.5 text-xs font-semibold text-emerald-800 hover:bg-emerald-100"
          @click="comprobanteVenta = null"
        >
          Cerrar comprobante
        </button>
      </div>

      <div class="mt-3 space-y-1.5 text-sm">
        <div
          v-for="det in comprobanteVenta.detalles"
          :key="det.id"
          class="flex items-center justify-between rounded-lg bg-white/80 px-3 py-2 text-xs sm:text-sm"
        >
          <span>
            <strong class="font-semibold text-slate-900">{{ det.cantidad }}x</strong>
            {{ det.libro?.titulo || `Libro #${det.libro_id}` }}
            <span class="text-slate-500">({{ formatearBs(det.precio_unitario) }} c/u)</span>
          </span>
          <span class="font-bold text-slate-900">{{ formatearBs(det.subtotal) }}</span>
        </div>
      </div>

      <div class="mt-3 flex items-center justify-between border-t border-emerald-200 pt-3">
        <span class="text-sm font-semibold text-emerald-900">Total cobrado</span>
        <span class="text-xl font-bold text-emerald-950">{{ formatearBs(comprobanteVenta.total) }}</span>
      </div>
    </section>

    <div class="grid gap-6 lg:grid-cols-12">
      <!-- Buscador y lista de libros -->
      <section class="space-y-4 lg:col-span-7">
        <search class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
          <div class="grid gap-3 sm:grid-cols-3">
            <div class="sm:col-span-2">
              <label for="pos-buscar" class="mb-1 block text-xs font-semibold uppercase tracking-wide text-slate-500">
                Buscar libro
              </label>
              <input
                id="pos-buscar"
                v-model="busqueda"
                type="search"
                placeholder="Título, autor o ISBN..."
                class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none"
              />
            </div>

            <div>
              <label for="pos-cat" class="mb-1 block text-xs font-semibold uppercase tracking-wide text-slate-500">
                Categoría
              </label>
              <select
                id="pos-cat"
                v-model="categoriaFiltro"
                class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none"
              >
                <option value="">Todas</option>
                <option v-for="cat in categoriasDisponibles" :key="cat" :value="cat">
                  {{ cat }}
                </option>
              </select>
            </div>
          </div>
        </search>

        <div class="grid gap-3 sm:grid-cols-2">
          <div v-if="cargandoLibros" class="col-span-full py-8 text-center text-sm text-slate-500">
            Cargando libros...
          </div>
          <div
            v-else-if="librosFiltrados.length === 0"
            class="col-span-full rounded-2xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-500"
          >
            No hay libros que coincidan con tu búsqueda.
          </div>

          <article
            v-for="libro in librosFiltrados"
            :key="libro.id"
            class="flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"
          >
            <div>
              <div class="flex items-start justify-between gap-2">
                <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-700">
                  {{ libro.categoria }}
                </span>
                <span class="text-sm font-bold text-indigo-700">{{ formatearBs(libro.precio_venta) }}</span>
              </div>
              <h2 class="mt-2 text-sm font-bold text-slate-900">{{ libro.titulo }}</h2>
              <p class="text-xs text-slate-500">{{ libro.autor }} · {{ libro.isbn }}</p>
            </div>

            <div class="mt-3 flex items-center justify-between gap-2 border-t border-slate-100 pt-3">
              <div class="flex gap-1.5 text-[11px]">
                <span
                  class="rounded-full px-2 py-0.5 font-semibold"
                  :class="libro.stock_venta > 0 ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700'"
                >
                  Venta: {{ libro.stock_venta }}
                </span>
                <span class="rounded-full bg-slate-100 px-2 py-0.5 text-slate-500">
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
                class="rounded-xl bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-indigo-700 disabled:cursor-not-allowed disabled:bg-slate-200 disabled:text-slate-500"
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
          class="sticky top-20 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"
          :class="{ 'opacity-70': !cajaStore.tieneCajaAbierta }"
        >
          <div class="flex items-center justify-between border-b border-slate-100 pb-3">
            <h2 class="text-base font-bold text-slate-900">Carrito de venta</h2>
            <button
              v-if="carrito.length > 0"
              type="button"
              class="text-xs font-medium text-rose-600 hover:text-rose-800"
              @click="vaciarCarrito"
            >
              Vaciar
            </button>
          </div>

          <div v-if="errorVenta" role="alert" class="mt-3 rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-800">
            {{ errorVenta }}
          </div>

          <div v-if="carrito.length === 0" class="py-10 text-center text-sm text-slate-500">
            Agrega libros desde el listado para armar una venta.
          </div>

          <div v-else class="mt-4 space-y-3">
            <div class="max-h-72 space-y-2.5 overflow-y-auto pr-1">
              <div
                v-for="item in carrito"
                :key="item.libro.id"
                class="flex items-center justify-between gap-2 rounded-xl border border-slate-100 bg-slate-50/70 p-2.5"
              >
                <div class="min-w-0 flex-1">
                  <p class="truncate text-xs font-bold text-slate-900">{{ item.libro.titulo }}</p>
                  <p class="text-[11px] text-slate-500">
                    {{ formatearBs(item.libro.precio_venta) }} c/u · Disp: {{ item.libro.stock_venta }}
                  </p>
                </div>

                <div class="flex items-center gap-1.5">
                  <button
                    type="button"
                    aria-label="Disminuir cantidad"
                    class="h-7 w-7 rounded-lg border border-slate-300 bg-white text-sm font-bold text-slate-700 hover:bg-slate-100"
                    @click="cambiarCantidad(item.libro.id, -1)"
                  >
                    -
                  </button>
                  <span class="w-6 text-center text-xs font-bold text-slate-900">{{ item.cantidad }}</span>
                  <button
                    type="button"
                    aria-label="Aumentar cantidad"
                    :disabled="item.cantidad >= item.libro.stock_venta"
                    class="h-7 w-7 rounded-lg border border-slate-300 bg-white text-sm font-bold text-slate-700 hover:bg-slate-100 disabled:opacity-40"
                    @click="cambiarCantidad(item.libro.id, 1)"
                  >
                    +
                  </button>
                  <button
                    type="button"
                    aria-label="Quitar libro"
                    class="ml-1 text-xs text-rose-600 hover:text-rose-800"
                    @click="quitarDelCarrito(item.libro.id)"
                  >
                    &times;
                  </button>
                </div>
              </div>
            </div>

            <fieldset class="border-t border-slate-100 pt-3">
              <legend class="text-xs font-semibold uppercase tracking-wide text-slate-500">
                Método de pago
              </legend>
              <div class="mt-2 grid grid-cols-2 gap-2">
                <label
                  v-for="m in METODOS_PAGO"
                  :key="m.value"
                  class="flex cursor-pointer items-center gap-2 rounded-xl border px-3 py-2 text-xs font-medium transition"
                  :class="
                    metodoPago === m.value
                      ? 'border-indigo-500 bg-indigo-50 text-indigo-800'
                      : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50'
                  "
                >
                  <input
                    v-model="metodoPago"
                    type="radio"
                    name="metodo_pago"
                    :value="m.value"
                    class="text-indigo-600"
                  />
                  <span>{{ m.label }}</span>
                </label>
              </div>
            </fieldset>

            <div>
              <label for="pos-cliente-id" class="mb-1 block text-xs font-medium text-slate-600">
                ID Cliente registrado (opcional)
              </label>
              <input
                id="pos-cliente-id"
                v-model="clienteIdInput"
                type="number"
                min="1"
                placeholder="Dejar vacío para venta rápida"
                class="w-full rounded-xl border border-slate-300 px-3 py-1.5 text-xs text-slate-900 focus:border-indigo-500 focus:outline-none"
              />
            </div>

            <div class="border-t border-slate-200 pt-3">
              <div class="flex items-center justify-between text-base font-bold text-slate-900">
                <span>Total a cobrar</span>
                <span class="text-xl text-indigo-700">{{ formatearBs(totalCarrito) }}</span>
              </div>

              <button
                type="button"
                :disabled="!cajaStore.tieneCajaAbierta || procesandoVenta"
                class="mt-3 w-full rounded-xl bg-emerald-600 px-4 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-700 disabled:cursor-not-allowed disabled:bg-slate-300"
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
    <section class="rounded-2xl border border-slate-200 bg-white shadow-sm">
      <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-5 py-4">
        <div>
          <h2 id="tabla-ventas-titulo" class="text-base font-bold text-slate-900">Ventas recientes</h2>
          <p class="text-xs text-slate-500">
            {{ authStore.esCajero ? 'Mostrando únicamente tus ventas registradas.' : 'Historial global de ventas.' }}
          </p>
        </div>
        <button
          type="button"
          class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50"
          @click="cargarVentasRecientes"
        >
          Refrescar
        </button>
      </div>

      <div tabindex="0" role="region" aria-labelledby="tabla-ventas-titulo" class="overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
          <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
            <tr>
              <th class="px-4 py-3">Venta</th>
              <th class="px-4 py-3">Fecha</th>
              <th class="px-4 py-3">Cajero</th>
              <th class="px-4 py-3">Método</th>
              <th class="px-4 py-3">Ítems</th>
              <th class="px-4 py-3 text-right">Total</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 bg-white">
            <tr v-if="cargandoVentas">
              <td colspan="6" class="px-4 py-6 text-center text-slate-500">Cargando historial...</td>
            </tr>
            <tr v-else-if="ventasRecientes.length === 0">
              <td colspan="6" class="px-4 py-6 text-center text-slate-500">No hay ventas registradas aún.</td>
            </tr>
            <tr v-for="venta in ventasRecientes" :key="venta.id" class="hover:bg-slate-50/70">
              <td class="whitespace-nowrap px-4 py-3 font-semibold text-slate-900">#{{ venta.id }}</td>
              <td class="whitespace-nowrap px-4 py-3 text-xs text-slate-600">{{ formatearFechaHora(venta.fecha) }}</td>
              <td class="whitespace-nowrap px-4 py-3 text-xs text-slate-700">{{ venta.cajero?.nombre || '—' }}</td>
              <td class="whitespace-nowrap px-4 py-3 text-xs text-slate-700">{{ etiquetaMetodoPago(venta.metodo_pago) }}</td>
              <td class="px-4 py-3 text-xs text-slate-600">
                <span v-for="(d, idx) in venta.detalles" :key="d.id">
                  {{ d.cantidad }}x {{ d.libro?.titulo || `#${d.libro_id}` }}<span v-if="idx < venta.detalles.length - 1">, </span>
                </span>
              </td>
              <td class="whitespace-nowrap px-4 py-3 text-right font-bold text-slate-900">{{ formatearBs(venta.total) }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</template>
