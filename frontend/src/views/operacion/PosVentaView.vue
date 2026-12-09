<script setup>
import { computed, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import {
  AlertTriangle,
  CheckCircle2,
  Minus,
  Plus,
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
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#E7E2D8] pb-4">
      <div>
        <h1 class="font-serif text-2xl font-semibold tracking-tight text-[#1C1917] sm:text-3xl">
          Punto de Venta (POS)
        </h1>
        <p class="mt-1 text-sm text-[#57534E]">
          Venta directa descontando exclusivamente <code class="rounded bg-[#F5F2EB] px-1.5 py-0.5 font-mono text-xs text-[#1C1917]">stock_venta</code> con
          protección transaccional.
        </p>
      </div>
    </div>

    <!-- Bloqueo claro si no hay caja abierta -->
    <div
      v-if="!cajaStore.tieneCajaAbierta"
      role="alert"
      class="rounded-lg border border-[#FDE68A] bg-[#FEF3C7] p-5"
    >
      <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
        <div class="flex items-start gap-3">
          <AlertTriangle class="mt-0.5 h-5 w-5 shrink-0 text-[#B45309]" :stroke-width="1.75" aria-hidden="true" />
          <div>
            <h2 class="font-serif text-lg font-semibold text-[#1C1917]">Caja cerrada — Ventas bloqueadas</h2>
            <p class="mt-0.5 text-sm text-[#57534E]">
              Debes abrir una caja antes de poder agregar ítems o cobrar ventas en el punto de venta.
            </p>
          </div>
        </div>
        <RouterLink
          to="/caja"
          class="shrink-0 rounded-md bg-[#B45309] px-4 py-2 text-center text-sm font-semibold text-white transition hover:bg-[#92400E]"
        >
          Abrir caja ahora
        </RouterLink>
      </div>
    </div>

    <!-- Comprobante tras vender -->
    <section
      v-if="comprobanteVenta"
      aria-live="polite"
      class="rounded-lg border border-[#BBDEC8] bg-[#EEF6F1] p-5"
    >
      <div class="flex flex-wrap items-start justify-between gap-3 border-b border-[#BBDEC8] pb-3">
        <div>
          <span class="inline-flex items-center gap-1 rounded-md bg-[#166534] px-2.5 py-0.5 text-xs font-semibold text-white">
            <CheckCircle2 class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
            <span>Venta registrada</span>
          </span>
          <h2 class="mt-2 font-serif text-xl font-semibold text-[#1C1917] tabular-nums">
            Comprobante Venta #{{ comprobanteVenta.id }}
          </h2>
          <p class="mt-0.5 text-xs text-[#57534E]">
            Fecha: {{ formatearFechaHora(comprobanteVenta.fecha) }} ·
            Método: {{ etiquetaMetodoPago(comprobanteVenta.metodo_pago) }} ·
            Cajero: {{ comprobanteVenta.cajero?.nombre || authStore.user?.nombre }}
          </p>
        </div>

        <button
          type="button"
          class="rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-1.5 text-xs font-semibold text-[#1C1917] hover:bg-[#F5F2EB]"
          @click="comprobanteVenta = null"
        >
          Cerrar comprobante
        </button>
      </div>

      <div class="mt-3 space-y-1.5 text-sm">
        <div
          v-for="det in comprobanteVenta.detalles"
          :key="det.id"
          class="flex items-center justify-between rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-2 text-xs sm:text-sm"
        >
          <span>
            <strong class="font-semibold text-[#1C1917] tabular-nums">{{ det.cantidad }}x</strong>
            {{ det.libro?.titulo || `Libro #${det.libro_id}` }}
            <span class="text-[#57534E] tabular-nums">({{ formatearBs(det.precio_unitario) }} c/u)</span>
          </span>
          <span class="font-bold text-[#1C1917] tabular-nums">{{ formatearBs(det.subtotal) }}</span>
        </div>
      </div>

      <div class="mt-3 flex items-center justify-between border-t border-[#BBDEC8] pt-3">
        <span class="text-sm font-semibold text-[#166534]">Total cobrado</span>
        <span class="font-serif text-2xl font-semibold text-[#166534] tabular-nums">{{ formatearBs(comprobanteVenta.total) }}</span>
      </div>
    </section>

    <div class="grid gap-6 lg:grid-cols-12">
      <!-- Buscador y lista de libros -->
      <section class="space-y-4 lg:col-span-7">
        <div role="search" aria-label="Buscar libro para venta" class="rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-4">
          <div class="grid gap-3 sm:grid-cols-3">
            <div class="sm:col-span-2">
              <label for="pos-buscar" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-[#57534E]">
                Buscar libro
              </label>
              <div class="relative">
                <Search
                  class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-[#57534E]"
                  :stroke-width="1.75"
                  aria-hidden="true"
                />
                <input
                  id="pos-buscar"
                  v-model="busqueda"
                  type="search"
                  placeholder="Título, autor o ISBN..."
                  class="w-full rounded-md border border-[#E7E2D8] bg-[#FFFFFF] py-2 pl-9 pr-3.5 text-sm text-[#1C1917] focus:border-[#1B4332] focus:outline-none"
                />
              </div>
            </div>

            <div>
              <label for="pos-cat" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-[#57534E]">
                Categoría
              </label>
              <select
                id="pos-cat"
                v-model="categoriaFiltro"
                class="w-full rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1C1917] focus:border-[#1B4332] focus:outline-none"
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
          <div v-if="cargandoLibros" class="col-span-full py-8 text-center text-sm text-[#57534E]">
            Cargando libros...
          </div>
          <div
            v-else-if="librosFiltrados.length === 0"
            class="col-span-full rounded-lg border border-dashed border-[#E7E2D8] bg-[#FFFFFF] p-8 text-center text-sm text-[#57534E]"
          >
            No hay libros que coincidan con tu búsqueda.
          </div>

          <article
            v-for="libro in librosFiltrados"
            :key="libro.id"
            class="flex flex-col justify-between rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-3.5 transition hover:border-[#1B4332]/40"
          >
            <div>
              <div class="flex items-start justify-between gap-2">
                <span class="rounded-md border border-[#E7E2D8] bg-[#FAF8F5] px-2 py-0.5 text-[11px] font-medium text-[#57534E]">
                  {{ libro.categoria }}
                </span>
                <span class="text-sm font-bold text-[#1B4332] tabular-nums">{{ formatearBs(libro.precio_venta) }}</span>
              </div>
              <h2 class="mt-2 font-sans text-sm font-bold leading-snug text-[#1C1917]">{{ libro.titulo }}</h2>
              <p class="mt-0.5 text-xs text-[#57534E]">
                {{ libro.autor }} · <span class="font-mono tabular-nums">{{ libro.isbn }}</span>
              </p>
            </div>

            <div class="mt-3 flex items-center justify-between gap-2 border-t border-[#E7E2D8] pt-2.5">
              <div class="flex gap-1.5 text-[11px]">
                <span
                  class="rounded-md border px-2 py-0.5 font-semibold tabular-nums"
                  :class="
                    libro.stock_venta > 0
                      ? 'border-[#BBDEC8] bg-[#EEF6F1] text-[#166534]'
                      : 'border-[#FECACA] bg-[#FEF2F2] text-[#991B1B]'
                  "
                >
                  Venta: {{ libro.stock_venta }}
                </span>
                <span class="rounded-md border border-[#E7E2D8] bg-[#FAF8F5] px-2 py-0.5 text-[#57534E] tabular-nums">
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
                class="rounded-md bg-[#1B4332] px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-[#143326] disabled:cursor-not-allowed disabled:bg-[#F5F2EB] disabled:text-[#57534E]"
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
          class="sticky top-20 rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-5"
          :class="{ 'opacity-75': !cajaStore.tieneCajaAbierta }"
        >
          <div class="flex items-center justify-between border-b border-[#E7E2D8] pb-3">
            <div class="flex items-center gap-2">
              <ShoppingBag class="h-4 w-4 text-[#1B4332]" :stroke-width="1.75" aria-hidden="true" />
              <h2 class="font-serif text-lg font-semibold text-[#1C1917]">Carrito de venta</h2>
            </div>
            <button
              v-if="carrito.length > 0"
              type="button"
              class="text-xs font-medium text-[#991B1B] hover:underline"
              @click="vaciarCarrito"
            >
              Vaciar
            </button>
          </div>

          <div v-if="errorVenta" role="alert" class="mt-3 rounded-md border border-[#FECACA] bg-[#FEF2F2] px-3 py-2 text-xs text-[#991B1B]">
            {{ errorVenta }}
          </div>

          <div v-if="carrito.length === 0" class="py-10 text-center text-sm text-[#57534E]">
            Agrega libros desde el listado para armar una venta.
          </div>

          <div v-else class="mt-4 space-y-3.5">
            <div class="max-h-72 space-y-2 overflow-y-auto pr-1">
              <div
                v-for="item in carrito"
                :key="item.libro.id"
                class="flex items-center justify-between gap-2 rounded-md border border-[#E7E2D8] bg-[#FAF8F5] p-2.5"
              >
                <div class="min-w-0 flex-1">
                  <p class="truncate text-xs font-bold text-[#1C1917]">{{ item.libro.titulo }}</p>
                  <p class="text-[11px] text-[#57534E] tabular-nums">
                    {{ formatearBs(item.libro.precio_venta) }} c/u · Disp: {{ item.libro.stock_venta }}
                  </p>
                </div>

                <div class="flex items-center gap-1">
                  <button
                    type="button"
                    aria-label="Disminuir cantidad"
                    class="inline-flex h-7 w-7 items-center justify-center rounded-md border border-[#E7E2D8] bg-[#FFFFFF] text-[#1C1917] hover:bg-[#F5F2EB]"
                    @click="cambiarCantidad(item.libro.id, -1)"
                  >
                    <Minus class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
                  </button>
                  <span class="w-6 text-center text-xs font-bold text-[#1C1917] tabular-nums">{{ item.cantidad }}</span>
                  <button
                    type="button"
                    aria-label="Aumentar cantidad"
                    :disabled="item.cantidad >= item.libro.stock_venta"
                    class="inline-flex h-7 w-7 items-center justify-center rounded-md border border-[#E7E2D8] bg-[#FFFFFF] text-[#1C1917] hover:bg-[#F5F2EB] disabled:opacity-40"
                    @click="cambiarCantidad(item.libro.id, 1)"
                  >
                    <Plus class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
                  </button>
                  <button
                    type="button"
                    aria-label="Quitar libro"
                    class="ml-1 inline-flex h-7 w-7 items-center justify-center rounded-md text-[#991B1B] hover:bg-[#FEF2F2]"
                    @click="quitarDelCarrito(item.libro.id)"
                  >
                    <Trash2 class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
                  </button>
                </div>
              </div>
            </div>

            <fieldset class="border-t border-[#E7E2D8] pt-3">
              <legend class="text-xs font-semibold uppercase tracking-wider text-[#57534E]">
                Método de pago
              </legend>
              <div class="mt-2 grid grid-cols-2 gap-2">
                <label
                  v-for="m in METODOS_PAGO"
                  :key="m.value"
                  class="flex cursor-pointer items-center gap-2 rounded-md border px-3 py-2 text-xs font-medium transition"
                  :class="
                    metodoPago === m.value
                      ? 'border-[#1B4332] bg-[#EEF6F1] font-semibold text-[#1B4332]'
                      : 'border-[#E7E2D8] bg-[#FFFFFF] text-[#1C1917] hover:bg-[#F5F2EB]'
                  "
                >
                  <input
                    v-model="metodoPago"
                    type="radio"
                    name="metodo_pago"
                    :value="m.value"
                    class="accent-[#1B4332]"
                  />
                  <span>{{ m.label }}</span>
                </label>
              </div>
            </fieldset>

            <div>
              <label for="pos-cliente-id" class="mb-1 block text-xs font-medium text-[#57534E]">
                ID Cliente registrado (opcional)
              </label>
              <input
                id="pos-cliente-id"
                v-model="clienteIdInput"
                type="number"
                min="1"
                placeholder="Dejar vacío para venta rápida"
                class="w-full rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-1.5 text-xs text-[#1C1917] tabular-nums focus:border-[#1B4332] focus:outline-none"
              />
            </div>

            <div class="border-t border-[#E7E2D8] pt-3">
              <div class="flex items-baseline justify-between">
                <span class="text-sm font-semibold text-[#1C1917]">Total a cobrar</span>
                <span class="font-serif text-2xl font-semibold text-[#1B4332] tabular-nums">{{ formatearBs(totalCarrito) }}</span>
              </div>

              <button
                type="button"
                :disabled="!cajaStore.tieneCajaAbierta || procesandoVenta"
                class="mt-3 w-full rounded-md bg-[#1B4332] px-4 py-3 text-sm font-semibold text-white transition hover:bg-[#143326] disabled:cursor-not-allowed disabled:bg-[#E7E2D8] disabled:text-[#57534E]"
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
    <section class="rounded-lg border border-[#E7E2D8] bg-[#FFFFFF]">
      <div class="flex flex-wrap items-center justify-between gap-2 border-b border-[#E7E2D8] px-5 py-3.5">
        <div>
          <h2 id="tabla-ventas-titulo" class="font-serif text-lg font-semibold text-[#1C1917]">Ventas recientes</h2>
          <p class="text-xs text-[#57534E]">
            {{ authStore.esCajero ? 'Mostrando únicamente tus ventas registradas.' : 'Historial global de ventas.' }}
          </p>
        </div>
        <button
          type="button"
          class="inline-flex items-center gap-1.5 rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-1.5 text-xs font-medium text-[#1C1917] hover:bg-[#F5F2EB]"
          @click="cargarVentasRecientes"
        >
          <RefreshCw class="h-3.5 w-3.5 text-[#57534E]" :stroke-width="1.75" aria-hidden="true" />
          <span>Refrescar</span>
        </button>
      </div>

      <div tabindex="0" role="region" aria-labelledby="tabla-ventas-titulo" class="overflow-x-auto">
        <table class="min-w-full divide-y divide-[#E7E2D8] text-sm">
          <thead class="border-b border-[#E7E2D8] bg-[#FAF8F5] text-left text-xs font-semibold uppercase tracking-wider text-[#57534E]">
            <tr>
              <th scope="col" class="px-4 py-2.5">Venta</th>
              <th scope="col" class="px-4 py-2.5">Fecha</th>
              <th scope="col" class="px-4 py-2.5">Cajero</th>
              <th scope="col" class="px-4 py-2.5">Método</th>
              <th scope="col" class="px-4 py-2.5">Ítems</th>
              <th scope="col" class="px-4 py-2.5 text-right">Total</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-[#E7E2D8] bg-[#FFFFFF]">
            <tr v-if="cargandoVentas">
              <td colspan="6" class="px-4 py-6 text-center text-[#57534E]">Cargando historial...</td>
            </tr>
            <tr v-else-if="ventasRecientes.length === 0">
              <td colspan="6" class="px-4 py-6 text-center text-[#57534E]">No hay ventas registradas aún.</td>
            </tr>
            <tr v-for="venta in ventasRecientes" :key="venta.id" class="transition-colors hover:bg-[#F5F2EB]">
              <td class="whitespace-nowrap px-4 py-2.5 font-mono text-xs font-bold text-[#1C1917] tabular-nums">#{{ venta.id }}</td>
              <td class="whitespace-nowrap px-4 py-2.5 text-xs text-[#57534E] tabular-nums">{{ formatearFechaHora(venta.fecha) }}</td>
              <td class="whitespace-nowrap px-4 py-2.5 text-xs text-[#1C1917]">{{ venta.cajero?.nombre || '—' }}</td>
              <td class="whitespace-nowrap px-4 py-2.5 text-xs text-[#57534E]">{{ etiquetaMetodoPago(venta.metodo_pago) }}</td>
              <td class="px-4 py-2.5 text-xs text-[#57534E]">
                <span v-for="(d, idx) in venta.detalles" :key="d.id">
                  <span class="font-semibold text-[#1C1917] tabular-nums">{{ d.cantidad }}x</span> {{ d.libro?.titulo || `#${d.libro_id}` }}<span v-if="idx < venta.detalles.length - 1">, </span>
                </span>
              </td>
              <td class="whitespace-nowrap px-4 py-2.5 text-right font-bold text-[#1C1917] tabular-nums">{{ formatearBs(venta.total) }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</template>
