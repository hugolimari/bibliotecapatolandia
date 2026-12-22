<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
import {
  AlertCircle,
  BookOpen,
  CheckCircle2,
  Printer,
  RotateCcw,
  ScanBarcode,
  Ticket,
  X,
} from 'lucide-vue-next'
import CodigoBarrasSvg from './CodigoBarrasSvg.vue'
import api, { extraerMensajeError } from '../services/api'
import { normalizarIsbnCompacto, normalizarPrefijoLayout } from '../utils/codigosBarra'
import { abrirDialogo, cerrarDialogo, manejarCancelDialogo, manejarClickBackdrop } from '../utils/dialog'
import { etiquetaTipoPase, formatearFechaHora } from '../utils/format'

const props = defineProps({
  paseInicial: {
    type: String,
    default: '',
  },
  codigoPrestamoEscaneado: {
    type: String,
    default: '',
  },
})

const emit = defineEmits(['prestamo-actualizado', 'escaneo-consumido'])

const prestamos = ref([])
const pasesActivos = ref([])
const libros = ref([])
const cargando = ref(false)
const prestando = ref(false)
const devolviendoCodigo = ref('')
const error = ref('')
const exito = ref('')

const filtroEstado = ref('')
const busquedaLista = ref('')
const codigoDevolucion = ref('')
const busquedaLibro = ref('')

const form = reactive({
  pase_codigo: props.paseInicial || '',
  libro_id: '',
  observaciones: '',
})

const dialogTicketRef = ref(null)
const ticketActual = ref(null)

watch(
  () => props.paseInicial,
  (nuevo) => {
    if (nuevo) {
      form.pase_codigo = nuevo
    }
  },
)

watch(
  () => props.codigoPrestamoEscaneado,
  (nuevo) => {
    if (nuevo) {
      codigoDevolucion.value = nuevo
      emit('escaneo-consumido')
    }
  },
  { immediate: true },
)

const librosFiltrados = computed(() => {
  const q = busquedaLibro.value.trim().toLowerCase()
  const qIsbn = normalizarIsbnCompacto(q)
  return libros.value
    .filter((l) => {
      if (!q) return true
      return (
        String(l.titulo || '').toLowerCase().includes(q) ||
        String(l.autor || '').toLowerCase().includes(q) ||
        String(l.isbn || '').toLowerCase().includes(q) ||
        (qIsbn.length >= 6 && normalizarIsbnCompacto(l.isbn).includes(qIsbn))
      )
    })
    .slice(0, 40)
})

const libroSeleccionado = computed(() =>
  libros.value.find((l) => Number(l.id) === Number(form.libro_id)) ?? null,
)

const conteos = computed(() => {
  let prestados = 0
  let vencidos = 0
  let devueltos = 0
  for (const p of prestamos.value) {
    if (p.estado === 'devuelto') devueltos += 1
    else {
      prestados += 1
      if (p.vencido) vencidos += 1
    }
  }
  return { prestados, vencidos, devueltos }
})

function titularPase(pase) {
  return pase?.usuario?.nombre || pase?.nombre_visitante || 'Visitante'
}

async function cargarDatos() {
  cargando.value = true
  try {
    const params = {}
    if (filtroEstado.value === 'vencidos') params.solo_vencidos = 1
    else if (filtroEstado.value) params.estado = filtroEstado.value
    if (busquedaLista.value.trim()) params.q = busquedaLista.value.trim()

    const [resPrestamos, resPases, resLibros] = await Promise.all([
      api.get('/prestamos-sala', { params }),
      api.get('/pases', { params: { estado: 'activo' } }),
      api.get('/catalogo'),
    ])
    prestamos.value = Array.isArray(resPrestamos.data) ? resPrestamos.data : []
    pasesActivos.value = Array.isArray(resPases.data) ? resPases.data : []
    libros.value = Array.isArray(resLibros.data) ? resLibros.data : []
  } catch (err) {
    error.value = extraerMensajeError(err, 'No se pudieron cargar los préstamos de sala.')
  } finally {
    cargando.value = false
  }
}

async function registrarPrestamo() {
  error.value = ''
  exito.value = ''
  const paseCodigo = normalizarPrefijoLayout(form.pase_codigo)
  if (!paseCodigo || !form.libro_id) {
    error.value = 'Selecciona un pase activo y un libro disponible en sala.'
    return
  }

  prestando.value = true
  try {
    const { data } = await api.post('/prestamos-sala', {
      pase_codigo: paseCodigo,
      libro_id: Number(form.libro_id),
      observaciones: form.observaciones.trim() || null,
    })
    form.libro_id = ''
    form.observaciones = ''
    busquedaLibro.value = ''
    exito.value = `Préstamo #${data.id} (${data.codigo}) registrado. Se descontó 1 ejemplar de stock de sala.`
    ticketActual.value = data
    abrirDialogo(dialogTicketRef.value)
    await cargarDatos()
    emit('prestamo-actualizado')
  } catch (err) {
    error.value = extraerMensajeError(err, 'No se pudo registrar el préstamo en sala.')
  } finally {
    prestando.value = false
  }
}

async function devolverPorCodigo(codigoRaw) {
  const codigo = normalizarPrefijoLayout(codigoRaw)
  if (!codigo) return
  error.value = ''
  exito.value = ''
  devolviendoCodigo.value = codigo
  try {
    const { data } = await api.post(`/prestamos-sala/${encodeURIComponent(codigo)}/devolver`)
    codigoDevolucion.value = ''
    exito.value = `Devolución registrada para ${data.codigo} ("${data.libro?.titulo}"). Se restituyó +1 en stock de sala.`
    await cargarDatos()
    emit('prestamo-actualizado')
  } catch (err) {
    error.value = extraerMensajeError(err, `No se pudo devolver el préstamo ${codigo}.`)
  } finally {
    devolviendoCodigo.value = ''
  }
}

function abrirTicket(prestamo) {
  ticketActual.value = prestamo
  abrirDialogo(dialogTicketRef.value)
}

function cerrarTicket() {
  cerrarDialogo(dialogTicketRef.value, () => {
    ticketActual.value = null
  })
}

function imprimirTicket() {
  window.print()
}

onMounted(cargarDatos)
</script>

<template>
  <div class="space-y-6">
    <div v-if="error" role="alert" class="alerta-error no-print text-xs">
      <AlertCircle class="h-4 w-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
      <span>{{ error }}</span>
    </div>

    <div v-if="exito" role="status" class="alerta-exito no-print text-xs">
      <CheckCircle2 class="h-4 w-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
      <span>{{ exito }}</span>
    </div>

    <div class="no-print grid gap-6 lg:grid-cols-12">
      <!-- Prestar libro en sala -->
      <section class="panel-editorial space-y-4 p-5 lg:col-span-6">
        <div class="flex items-center gap-2 border-b border-borde pb-3">
          <BookOpen class="h-4 w-4 text-leather" :stroke-width="1.75" aria-hidden="true" />
          <h2 class="font-serif text-xl font-semibold text-espresso">Prestar libro en sala</h2>
        </div>

        <form class="space-y-3.5" @submit.prevent="registrarPrestamo">
          <div>
            <label for="prestamo-pase" class="label-editorial">Código de pase activo (PL-...)</label>
            <input
              id="prestamo-pase"
              v-model="form.pase_codigo"
              type="text"
              placeholder="Escanea o escribe PL-XXXXXXXX"
              list="pases-activos-list"
              required
              class="input-editorial font-mono text-xs uppercase"
            />
            <datalist id="pases-activos-list">
              <option v-for="p in pasesActivos" :key="p.id" :value="p.codigo">
                {{ titularPase(p) }} · {{ etiquetaTipoPase(p.tipo) }}
              </option>
            </datalist>
            <p v-if="pasesActivos.length === 0" class="mt-1 text-[0.6875rem] text-mist">
              No hay pases activos en este momento. Valida el ingreso de un pase primero.
            </p>
          </div>

          <div>
            <label for="prestamo-buscar-libro" class="label-editorial">Buscar libro (ISBN o título)</label>
            <input
              id="prestamo-buscar-libro"
              v-model="busquedaLibro"
              type="search"
              placeholder="Escanea EAN-13/ISBN o escribe título..."
              class="input-editorial mb-2 text-xs"
            />
            <select
              id="prestamo-libro"
              v-model="form.libro_id"
              required
              aria-label="Seleccionar libro para préstamo en sala"
              class="input-editorial text-xs"
            >
              <option value="">Selecciona un título...</option>
              <option
                v-for="l in librosFiltrados"
                :key="l.id"
                :value="l.id"
                :disabled="Number(l.stock_sala) <= 0"
              >
                {{ l.titulo }} — Sala: {{ l.stock_sala }} disp. ({{ l.isbn }})
              </option>
            </select>
            <p v-if="libroSeleccionado" class="mt-1 font-mono text-[0.6875rem] text-leather">
              Stock en sala actual: {{ libroSeleccionado.stock_sala }} unid. (stock de venta no se modifica)
            </p>
          </div>

          <div>
            <label for="prestamo-obs" class="label-editorial">Observaciones (opcional)</label>
            <input
              id="prestamo-obs"
              v-model="form.observaciones"
              type="text"
              maxlength="255"
              placeholder="Ej. Ejemplar en buen estado, mesa 4"
              class="input-editorial text-xs"
            />
          </div>

          <button type="submit" :disabled="prestando" class="btn-primario w-full py-2.5 text-xs">
            <Ticket class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
            <span>{{ prestando ? 'Registrando préstamo...' : 'Prestar libro y generar ticket con código' }}</span>
          </button>
        </form>
      </section>

      <!-- Devolución rápida por escáner -->
      <section class="panel-editorial space-y-4 p-5 lg:col-span-6">
        <div class="flex items-center gap-2 border-b border-borde pb-3">
          <ScanBarcode class="h-4 w-4 text-midnight" :stroke-width="1.75" aria-hidden="true" />
          <h2 class="font-serif text-xl font-semibold text-espresso">Devolución rápida por escáner</h2>
        </div>

        <p class="text-xs leading-relaxed text-mist">
          Escanea el código de barras del ticket (<span class="font-mono font-medium text-espresso">PR-XXXXXXXX</span>) para marcar el libro como devuelto y restituir +1 ejemplar en sala automáticamente.
        </p>

        <form class="flex gap-2" @submit.prevent="devolverPorCodigo(codigoDevolucion)">
          <label for="devolucion-codigo" class="sr-only">Código de préstamo a devolver</label>
          <input
            id="devolucion-codigo"
            v-model="codigoDevolucion"
            type="text"
            placeholder="PR-XXXXXXXX"
            class="input-editorial flex-1 font-mono text-xs uppercase"
          />
          <button
            type="submit"
            :disabled="!codigoDevolucion.trim() || Boolean(devolviendoCodigo)"
            class="btn-primario px-4 text-xs"
          >
            {{ devolviendoCodigo ? 'Procesando...' : 'Devolver' }}
          </button>
        </form>

        <div class="grid grid-cols-3 divide-x divide-borde border border-borde bg-papel text-center">
          <div class="p-3">
            <p class="font-mono text-[0.625rem] uppercase text-mist">Prestados</p>
            <p class="mt-0.5 font-mono text-xl font-semibold text-midnight">{{ conteos.prestados }}</p>
          </div>
          <div class="p-3">
            <p class="font-mono text-[0.625rem] uppercase text-alerta">Vencidos</p>
            <p class="mt-0.5 font-mono text-xl font-semibold text-alerta">{{ conteos.vencidos }}</p>
          </div>
          <div class="p-3">
            <p class="font-mono text-[0.625rem] uppercase text-exito">Devueltos</p>
            <p class="mt-0.5 font-mono text-xl font-semibold text-exito">{{ conteos.devueltos }}</p>
          </div>
        </div>
      </section>
    </div>

    <!-- Listado de préstamos -->
    <section class="panel-editorial no-print overflow-hidden">
      <div class="flex flex-wrap items-center justify-between gap-3 border-b border-borde px-5 py-3.5">
        <h2 class="font-serif text-xl font-semibold text-espresso">Control de préstamos en sala</h2>

        <div class="flex flex-wrap items-center gap-2">
          <input
            v-model="busquedaLista"
            type="search"
            placeholder="Buscar PR-, PL-, título o lector..."
            aria-label="Buscar préstamos"
            class="input-editorial w-56 py-1.5 text-xs"
            @keyup.enter="cargarDatos"
          />
          <select
            v-model="filtroEstado"
            aria-label="Filtrar estado de préstamo"
            class="input-editorial w-auto py-1.5 text-xs"
            @change="cargarDatos"
          >
            <option value="">Todos</option>
            <option value="prestado">Prestados</option>
            <option value="vencidos">Vencidos</option>
            <option value="devuelto">Devueltos</option>
          </select>
          <button type="button" class="btn-secundario px-3 py-1.5 text-xs" @click="cargarDatos">
            <RotateCcw class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
          </button>
        </div>
      </div>

      <div class="overflow-x-auto">
        <table class="tabla-operativa">
          <thead>
            <tr>
              <th scope="col">Ticket</th>
              <th scope="col">Libro</th>
              <th scope="col">Lector / Pase</th>
              <th scope="col">Límite devolución</th>
              <th scope="col">Estado</th>
              <th scope="col" class="text-right">Acciones</th>
            </tr>
          </thead>
          <tbody class="bg-superficie">
            <tr v-if="cargando">
              <td colspan="6" class="py-8 text-center font-mono text-xs text-mist">Cargando préstamos...</td>
            </tr>
            <tr v-else-if="prestamos.length === 0">
              <td colspan="6" class="py-8 text-center text-sm text-mist">
                No hay préstamos registrados para este filtro.
              </td>
            </tr>
            <tr v-for="item in prestamos" :key="item.id">
              <td class="whitespace-nowrap font-mono text-xs">
                <span class="block font-semibold text-midnight">{{ item.codigo }}</span>
                <span class="block text-[0.6875rem] text-mist">ID #{{ item.id }}</span>
              </td>
              <td>
                <p class="font-semibold text-espresso">{{ item.libro?.titulo }}</p>
                <p class="font-mono text-[0.6875rem] text-mist">{{ item.libro?.isbn }}</p>
              </td>
              <td class="whitespace-nowrap text-xs">
                <span class="block font-medium text-espresso">{{ titularPase(item.pase_lectura) }}</span>
                <span class="block font-mono text-[0.6875rem] text-mist">{{ item.pase_lectura?.codigo }}</span>
              </td>
              <td class="whitespace-nowrap font-mono text-xs text-espresso">
                {{ formatearFechaHora(item.fecha_limite_devolucion) }}
              </td>
              <td class="whitespace-nowrap">
                <span
                  v-if="item.estado === 'devuelto'"
                  class="rounded-[2px] border border-exito-borde bg-exito-fondo px-2 py-0.5 font-mono text-[0.6875rem] font-semibold text-exito"
                >
                  Devuelto
                </span>
                <span
                  v-else-if="item.vencido"
                  class="rounded-[2px] border border-alerta-borde bg-alerta-fondo px-2 py-0.5 font-mono text-[0.6875rem] font-semibold text-alerta"
                >
                  Vencido
                </span>
                <span
                  v-else
                  class="rounded-[2px] border border-advertencia-borde bg-advertencia-fondo px-2 py-0.5 font-mono text-[0.6875rem] font-semibold text-advertencia"
                >
                  Prestado
                </span>
              </td>
              <td class="whitespace-nowrap text-right">
                <div class="inline-flex gap-1.5">
                  <button
                    type="button"
                    class="btn-secundario px-2.5 py-1 text-xs"
                    @click="abrirTicket(item)"
                  >
                    <Printer class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
                    <span>Ticket</span>
                  </button>
                  <button
                    v-if="item.estado === 'prestado'"
                    type="button"
                    :disabled="devolviendoCodigo === item.codigo"
                    class="btn-primario px-2.5 py-1 text-xs"
                    @click="devolverPorCodigo(item.codigo)"
                  >
                    Devolver
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <!-- Ticket imprimible de préstamo con ID y código de barras CODE128 -->
    <dialog
      ref="dialogTicketRef"
      class="dialog-editorial print-area max-w-md p-6 print:m-0 print:max-w-none print:border-0 print:p-2 print:shadow-none"
      @cancel.prevent="manejarCancelDialogo($event, dialogTicketRef, cerrarTicket)"
      @click="manejarClickBackdrop($event, dialogTicketRef, cerrarTicket)"
    >
      <div v-if="ticketActual" class="space-y-4 text-espresso">
        <div class="flex items-start justify-between gap-2 border-b border-borde pb-3">
          <div>
            <p class="font-mono text-[0.625rem] uppercase tracking-[0.14em] text-leather">
              Biblioteca Patolandia · Ticket de préstamo
            </p>
            <h3 class="mt-0.5 font-serif text-xl font-semibold">
              Préstamo #{{ ticketActual.id }}
            </h3>
          </div>
          <button type="button" class="no-print text-mist hover:text-espresso" aria-label="Cerrar ticket" @click="cerrarTicket">
            <X class="h-4 w-4" :stroke-width="2" />
          </button>
        </div>

        <dl class="space-y-1.5 text-xs">
          <div class="flex justify-between gap-3">
            <dt class="text-mist">Libro:</dt>
            <dd class="text-right font-semibold">{{ ticketActual.libro?.titulo }}</dd>
          </div>
          <div class="flex justify-between gap-3">
            <dt class="text-mist">ISBN:</dt>
            <dd class="font-mono">{{ ticketActual.libro?.isbn }}</dd>
          </div>
          <div class="flex justify-between gap-3">
            <dt class="text-mist">Lector:</dt>
            <dd class="font-medium">{{ titularPase(ticketActual.pase_lectura) }}</dd>
          </div>
          <div class="flex justify-between gap-3">
            <dt class="text-mist">Pase:</dt>
            <dd class="font-mono">{{ ticketActual.pase_lectura?.codigo }} ({{ etiquetaTipoPase(ticketActual.pase_lectura?.tipo) }})</dd>
          </div>
          <div class="flex justify-between gap-3">
            <dt class="text-mist">Entregado:</dt>
            <dd class="font-mono">{{ formatearFechaHora(ticketActual.fecha_prestamo) }}</dd>
          </div>
          <div class="flex justify-between gap-3 border-t border-borde pt-1.5">
            <dt class="font-semibold text-midnight">Devolver antes de:</dt>
            <dd class="font-mono font-semibold text-midnight">{{ formatearFechaHora(ticketActual.fecha_limite_devolucion) }}</dd>
          </div>
        </dl>

        <div class="flex flex-col items-center border border-dashed border-borde-fuerte bg-white px-4 py-3 text-center">
          <CodigoBarrasSvg
            :valor="ticketActual.codigo"
            formato="CODE128"
            :alto="56"
            :etiqueta-aria="`Código de barras del préstamo ${ticketActual.codigo}`"
          />
          <p class="mt-1 font-mono text-[0.625rem] uppercase tracking-wider text-mist">
            ID #{{ ticketActual.id }} · Escanea al devolver en mostrador
          </p>
        </div>

        <div class="no-print flex justify-end gap-2 pt-1">
          <button type="button" class="btn-secundario text-xs" @click="cerrarTicket">Cerrar</button>
          <button type="button" class="btn-primario text-xs" @click="imprimirTicket">
            <Printer class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
            <span>Imprimir ticket</span>
          </button>
        </div>
      </div>
    </dialog>
  </div>
</template>
