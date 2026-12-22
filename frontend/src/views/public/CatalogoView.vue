<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'
import {
  AlertCircle,
  ArrowDown,
  ArrowRight,
  ArrowUpRight,
  BookOpen,
  ChevronLeft,
  ChevronRight,
  RotateCcw,
  Search,
  ShoppingBag,
  X,
} from 'lucide-vue-next'
import PortadaLibro from '../../components/PortadaLibro.vue'
import { useBarcodeScanner } from '../../composables/useBarcodeScanner'
import api from '../../services/api'
import { useAuthStore } from '../../stores/authStore'
import { useCatalogoStore } from '../../stores/catalogoStore'
import { useHorariosStore } from '../../stores/horariosStore'
import { coincideIsbn, emitirTonoLector } from '../../utils/codigosBarra'
import { abrirDialogo, cerrarDialogo, manejarCancelDialogo, manejarClickBackdrop } from '../../utils/dialog'
import { TARIFAS_SALA, estiloPortadaCategoria, formatearBs } from '../../utils/format'

const authStore = useAuthStore()
const catalogoStore = useCatalogoStore()
const horariosStore = useHorariosStore()

const librosDestacados = ref([])
const indiceDestacado = ref(0)
const direccionCarrusel = ref('siguiente')
const carruselPausado = ref(false)
const portadaDestacadaError = ref(false)
const libroDetalle = ref(null)
const drawerDetalleRef = ref(null)
let debounceTimer = null
let carruselInterval = null

const libroDestacado = computed(() => librosDestacados.value[indiceDestacado.value] ?? null)

const hayFiltrosActivos = computed(() => {
  return Boolean(
    catalogoStore.filtros.q.trim() ||
    catalogoStore.filtros.categoria ||
    catalogoStore.filtros.disponible_venta ||
    catalogoStore.filtros.disponible_sala,
  )
})

const estiloLibroDestacado = computed(() =>
  estiloPortadaCategoria(libroDestacado.value?.categoria || 'Programación'),
)

const listaPases = computed(() => [
  { clave: 'por_hora', numero: '01', ...TARIFAS_SALA.por_hora },
  { clave: 'por_dia', numero: '02', ...TARIFAS_SALA.por_dia },
  { clave: 'mensual', numero: '03', ...TARIFAS_SALA.mensual },
])

const paginasVisibles = computed(() => {
  const total = catalogoStore.paginacion.last_page
  const actual = catalogoStore.paginacion.current_page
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

function seleccionarLibrosImportantes(lista) {
  if (!Array.isArray(lista) || lista.length === 0) return []

  const elegibles = lista.filter((l) => Number(l.stock_venta) > 0)
  const fuente = elegibles.length > 0 ? elegibles : lista

  const seleccionados = []
  const usadosIds = new Set()
  const categoriasVistas = new Set()

  // Priorizar variedad editorial: un título representativo por categoría con mejor stock/portada
  const ordenados = [...fuente].sort((a, b) => {
    const scoreA = (a.portada_url ? 20 : 0) + Number(a.stock_venta || 0)
    const scoreB = (b.portada_url ? 20 : 0) + Number(b.stock_venta || 0)
    return scoreB - scoreA
  })

  for (const libro of ordenados) {
    if (seleccionados.length >= 6) break
    if (!categoriasVistas.has(libro.categoria)) {
      categoriasVistas.add(libro.categoria)
      usadosIds.add(libro.id)
      seleccionados.push(libro)
    }
  }

  for (const libro of ordenados) {
    if (seleccionados.length >= 6) break
    if (!usadosIds.has(libro.id)) {
      usadosIds.add(libro.id)
      seleccionados.push(libro)
    }
  }

  return seleccionados
}

async function cargarVitrinaDestacados() {
  try {
    const { data } = await api.get('/catalogo', {
      params: { disponible_venta: 1, limit: 20 },
    })
    const lista = Array.isArray(data) ? data : (Array.isArray(data?.data) ? data.data : [])
    const elegidos = seleccionarLibrosImportantes(lista)
    if (elegidos.length > 0) {
      librosDestacados.value = elegidos
      indiceDestacado.value = 0
      return
    }
  } catch {
    // Si falla la consulta dedicada, se usa la primera página del catálogo
  }

  if (catalogoStore.libros.length > 0) {
    librosDestacados.value = seleccionarLibrosImportantes(catalogoStore.libros)
    indiceDestacado.value = 0
  }
}

function siguienteDestacado(manual = false) {
  if (librosDestacados.value.length <= 1) return
  direccionCarrusel.value = 'siguiente'
  indiceDestacado.value = (indiceDestacado.value + 1) % librosDestacados.value.length
  if (manual) reiniciarAutoplayCarrusel()
}

function anteriorDestacado() {
  if (librosDestacados.value.length <= 1) return
  direccionCarrusel.value = 'anterior'
  indiceDestacado.value =
    (indiceDestacado.value - 1 + librosDestacados.value.length) % librosDestacados.value.length
  reiniciarAutoplayCarrusel()
}

function irADestacado(idx) {
  if (idx === indiceDestacado.value || idx < 0 || idx >= librosDestacados.value.length) return
  direccionCarrusel.value = idx > indiceDestacado.value ? 'siguiente' : 'anterior'
  indiceDestacado.value = idx
  reiniciarAutoplayCarrusel()
}

function iniciarAutoplayCarrusel() {
  if (carruselInterval) {
    clearInterval(carruselInterval)
  }
  if (typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) {
    return
  }
  carruselInterval = setInterval(() => {
    if (!carruselPausado.value && !libroDetalle.value && librosDestacados.value.length > 1) {
      siguienteDestacado(false)
    }
  }, 4800)
}

function reiniciarAutoplayCarrusel() {
  iniciarAutoplayCarrusel()
}

onMounted(async () => {
  const [lista] = await Promise.all([
    catalogoStore.cargarLibros(null, 1),
    cargarVitrinaDestacados(),
  ])
  if (librosDestacados.value.length === 0 && Array.isArray(lista) && lista.length > 0) {
    librosDestacados.value = seleccionarLibrosImportantes(lista)
  }
  iniciarAutoplayCarrusel()
})

watch(
  () => libroDestacado.value?.id,
  () => {
    portadaDestacadaError.value = false
  },
)

watch(
  () => catalogoStore.filtros.q,
  () => {
    clearTimeout(debounceTimer)
    debounceTimer = setTimeout(() => {
      catalogoStore.cargarLibros(null, 1)
    }, 240)
  },
)

onBeforeUnmount(() => {
  clearTimeout(debounceTimer)
  if (carruselInterval) {
    clearInterval(carruselInterval)
  }
})

function seleccionarCategoria(categoria) {
  catalogoStore.filtros.categoria = categoria
  catalogoStore.cargarLibros(null, 1)
}

function aplicarFiltroInmediato() {
  catalogoStore.cargarLibros(null, 1)
}

function restablecerFiltros() {
  clearTimeout(debounceTimer)
  catalogoStore.limpiarFiltros()
  catalogoStore.cargarLibros(null, 1)
}

async function irAPagina(pagina) {
  const totalPaginas = catalogoStore.paginacion.last_page
  if (typeof pagina !== 'number' || pagina < 1 || pagina > totalPaginas) return
  if (pagina === catalogoStore.paginacion.current_page) return
  await catalogoStore.cargarLibros(null, pagina)
  irASeccion('#catalogo')
}

function cambiarPorPagina(event) {
  const nuevo = Number(event.target.value) || 12
  catalogoStore.paginacion.per_page = nuevo
  catalogoStore.cargarLibros(null, 1)
}

function abrirDetalleLibro(libro) {
  libroDetalle.value = libro
  abrirDialogo(drawerDetalleRef.value)
}

function limpiarDetalleLibro() {
  libroDetalle.value = null
}

function cerrarDetalleLibro() {
  cerrarDialogo(drawerDetalleRef.value, limpiarDetalleLibro)
}

async function manejarEscaneoCatalogo(scan) {
  if (scan.tipo !== 'isbn') return
  try {
    const { data } = await api.get('/catalogo', {
      params: { q: scan.isbn, limit: 5 },
    })
    const lista = Array.isArray(data) ? data : (Array.isArray(data?.data) ? data.data : [])
    const exacto = lista.find((l) => coincideIsbn(l.isbn, scan.isbn)) ?? (lista.length === 1 ? lista[0] : null)
    if (exacto) {
      emitirTonoLector('ok')
      abrirDetalleLibro(exacto)
      return
    }
  } catch {
    // Si falla la consulta directa, filtramos en el catálogo principal
  }
  emitirTonoLector('error')
  catalogoStore.filtros.q = scan.isbn
  catalogoStore.cargarLibros(null, 1)
  irASeccion('#catalogo')
}

useBarcodeScanner({
  onScan: manejarEscaneoCatalogo,
  ignorarConDialogoAbierto: true,
})

function irASeccion(selector) {
  const el = document.querySelector(selector)
  if (el) {
    el.scrollIntoView({ behavior: 'smooth', block: 'start' })
  }
}
</script>

<template>
  <div>
    <!-- =====================================================================
         HERO EDITORIAL ASIMÉTRICO (Grid 12 columnas, filete inferior 1px)
         ===================================================================== -->
    <section class="border-b border-borde bg-papel">
      <div class="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8 lg:py-16">
        <div class="grid items-center gap-12 lg:grid-cols-12 lg:gap-10">
          <!-- Izquierda (7 cols) -->
          <div class="space-y-6 lg:col-span-7">
            <p class="font-mono text-[0.6875rem] font-medium uppercase tracking-[0.16em] text-leather">
              LIBRERÍA &amp; SALA DE LECTURA · LA PAZ
            </p>

            <h1 class="font-serif text-4xl font-semibold leading-[1.05] tracking-[-0.02em] text-espresso sm:text-5xl lg:text-[3.75rem]">
              Un archivo vivo para
              <em class="font-medium italic text-leather">leer</em>,
              investigar y coleccionar.
            </h1>

            <p class="max-w-xl text-base leading-relaxed text-espresso/75 sm:text-[1.0625rem]">
              Ejemplares seleccionados de programación, literatura, ciencia e historia disponibles para compra directa en librería, junto a una sala de lectura silenciosa abierta con pases por hora, día o mes.
            </p>

            <div class="flex flex-wrap items-center gap-3 pt-2">
              <button
                type="button"
                class="inline-flex items-center gap-2 rounded-[4px] bg-midnight px-5 py-3 text-sm font-medium text-superficie transition-colors hover:bg-midnight-elevated"
                @click="irASeccion('#catalogo')"
              >
                <span>Explorar catálogo</span>
                <ArrowDown class="h-4 w-4 text-parchment" :stroke-width="1.75" aria-hidden="true" />
              </button>

              <button
                type="button"
                class="inline-flex items-center gap-2 rounded-[4px] border border-espresso bg-transparent px-5 py-3 text-sm font-medium text-espresso transition-colors hover:bg-papel-alt"
                @click="irASeccion('#sala-de-lectura')"
              >
                <span>Ver pases de sala</span>
                <ArrowRight class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
              </button>
            </div>
          </div>

          <!-- Derecha (5 cols): Carrusel en Vitrina Editorial con Libro 3D en CSS -->
          <div class="flex flex-col items-center lg:col-span-5 lg:items-end">
            <div
              class="w-full max-w-md border-t border-borde pt-8 lg:border-l lg:border-t-0 lg:pl-10 lg:pt-0"
              role="region"
              aria-roledescription="carrusel"
              aria-label="Libros más importantes en vitrina 3D"
              @mouseenter="carruselPausado = true"
              @mouseleave="carruselPausado = false"
              @focusin="carruselPausado = true"
              @focusout="carruselPausado = false"
            >
              <div class="flex flex-col items-center">
                <div class="mb-6 flex w-full items-center justify-between gap-3">
                  <p class="font-mono text-[0.6875rem] uppercase tracking-[0.14em] text-mist">
                    Ediciones destacadas en vitrina
                  </p>

                  <div v-if="librosDestacados.length > 1" class="flex items-center gap-1.5">
                    <span class="mr-1 font-mono text-[0.6875rem] text-mist">
                      {{ String(indiceDestacado + 1).padStart(2, '0') }} / {{ String(librosDestacados.length).padStart(2, '0') }}
                    </span>
                    <button
                      type="button"
                      class="inline-flex h-7 w-7 items-center justify-center rounded-[4px] border border-borde-fuerte bg-superficie text-espresso transition-colors hover:border-midnight hover:bg-papel-alt"
                      aria-label="Libro destacado anterior"
                      @click="anteriorDestacado"
                    >
                      <ChevronLeft class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
                    </button>
                    <button
                      type="button"
                      class="inline-flex h-7 w-7 items-center justify-center rounded-[4px] border border-borde-fuerte bg-superficie text-espresso transition-colors hover:border-midnight hover:bg-papel-alt"
                      aria-label="Siguiente libro destacado"
                      @click="siguienteDestacado(true)"
                    >
                      <ChevronRight class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
                    </button>
                  </div>
                </div>

                <!-- Escenario 3D CSS con transición de carrusel -->
                <div class="flex min-h-[338px] items-center justify-center overflow-visible">
                  <Transition
                    :name="direccionCarrusel === 'siguiente' ? 'vitrina-3d-next' : 'vitrina-3d-prev'"
                    mode="out-in"
                  >
                    <button
                      v-if="libroDestacado"
                      :key="libroDestacado.id"
                      type="button"
                      class="book-stage group cursor-pointer bg-transparent p-2 text-left focus-visible:outline-midnight"
                      :aria-label="`Ver ficha de ${libroDestacado.titulo}`"
                      @click="abrirDetalleLibro(libroDestacado)"
                    >
                      <div class="book-3d">
                        <div class="book-back"></div>
                        <div class="book-pages"></div>
                        <div class="book-spine flex items-center justify-center">
                          <span class="rotate-180 font-mono text-[0.55rem] uppercase tracking-[0.22em] text-parchment/75 [writing-mode:vertical-rl]">
                            PATOLANDIA
                          </span>
                        </div>
                        <div
                          v-if="libroDestacado.portada_url && !portadaDestacadaError"
                          class="book-front overflow-hidden bg-papel-alt"
                        >
                          <img
                            :src="libroDestacado.portada_url"
                            :alt="`Portada de ${libroDestacado.titulo}`"
                            class="h-full w-full object-cover"
                            @error="portadaDestacadaError = true"
                          />
                          <span
                            class="pointer-events-none absolute inset-y-0 left-0 w-2.5 bg-black/20"
                            aria-hidden="true"
                          ></span>
                        </div>
                        <div
                          v-else
                          class="book-front flex flex-col justify-between p-5"
                          :style="{ backgroundColor: estiloLibroDestacado.fondoHex }"
                        >
                          <div class="flex h-full flex-col justify-between border border-parchment/40 p-4">
                            <div class="flex items-center justify-between gap-2">
                              <span class="font-mono text-[0.5625rem] uppercase tracking-[0.14em] text-parchment/85">
                                {{ libroDestacado.categoria }}
                              </span>
                              <span class="h-[1px] flex-1 bg-parchment/30"></span>
                            </div>

                            <div class="my-auto text-center">
                              <p class="font-serif text-2xl font-medium leading-[1.15] text-superficie" style="text-wrap: balance;">
                                {{ libroDestacado.titulo }}
                              </p>
                              <div class="mx-auto mt-3 flex items-center justify-center gap-2" aria-hidden="true">
                                <span class="h-[1px] w-6 bg-parchment/50"></span>
                                <span class="h-1 w-1 rotate-45 bg-parchment"></span>
                                <span class="h-[1px] w-6 bg-parchment/50"></span>
                              </div>
                            </div>

                            <div class="border-t border-parchment/30 pt-2.5 text-center">
                              <p class="font-serif text-xs italic text-parchment">
                                {{ libroDestacado.autor }}
                              </p>
                            </div>
                          </div>
                        </div>
                      </div>
                    </button>

                    <!-- Placeholder elegante mientras carga el catálogo -->
                    <div
                      v-else
                      key="placeholder"
                      class="flex h-[318px] w-[216px] items-center justify-center border border-borde bg-papel-alt"
                    >
                      <BookOpen class="h-8 w-8 text-mist" :stroke-width="1.5" aria-hidden="true" />
                    </div>
                  </Transition>
                </div>

                <!-- Indicadores del carrusel -->
                <div
                  v-if="librosDestacados.length > 1"
                  class="mt-5 flex items-center justify-center gap-1.5"
                  role="tablist"
                  aria-label="Seleccionar libro destacado"
                >
                  <button
                    v-for="(item, idx) in librosDestacados"
                    :key="item.id"
                    type="button"
                    role="tab"
                    :aria-selected="idx === indiceDestacado"
                    :aria-label="`Mostrar ${item.titulo}`"
                    class="h-1.5 rounded-full transition-all duration-300"
                    :class="
                      idx === indiceDestacado
                        ? 'w-6 bg-midnight'
                        : 'w-2 bg-borde-fuerte hover:bg-mist'
                    "
                    @click="irADestacado(idx)"
                  />
                </div>

                <!-- Ficha rápida del libro destacado -->
                <div
                  v-if="libroDestacado"
                  class="mt-5 flex w-full items-center justify-between gap-4 border-t border-borde pt-4"
                >
                  <div class="min-w-0">
                    <p class="truncate font-serif text-lg font-semibold text-espresso">
                      {{ libroDestacado.titulo }}
                    </p>
                    <p class="truncate text-xs text-mist">
                      {{ libroDestacado.autor }} · {{ libroDestacado.categoria }}
                    </p>
                  </div>
                  <div class="flex shrink-0 items-center gap-3">
                    <span class="font-mono text-sm font-semibold text-midnight">
                      {{ formatearBs(libroDestacado.precio_venta) }}
                    </span>
                    <button
                      type="button"
                      class="inline-flex items-center gap-1 rounded-[4px] border border-borde-fuerte bg-superficie px-2.5 py-1.5 text-xs font-medium text-espresso transition-colors hover:border-midnight hover:bg-papel-alt"
                      @click="abrirDetalleLibro(libroDestacado)"
                    >
                      <span>Ficha</span>
                      <ArrowUpRight class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
                    </button>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- =====================================================================
         BANDA OSCURA DE SALA DE LECTURA — ESTILO "LEDGER" (#111B2F)
         ===================================================================== -->
    <section id="sala-de-lectura" class="border-b border-borde-oscuro bg-midnight text-superficie">
      <div class="mx-auto max-w-7xl px-4 py-14 sm:px-6 lg:px-8">
        <div class="flex flex-col justify-between gap-6 border-b border-borde-oscuro pb-8 lg:flex-row lg:items-end">
          <div class="max-w-2xl">
            <p class="font-mono text-[0.6875rem] uppercase tracking-[0.16em] text-parchment">
              SALA DE LECTURA SILENCIOSA · TARIFARIO VIGENTE
            </p>
            <h2 class="mt-2 font-serif text-3xl font-semibold tracking-tight text-superficie sm:text-4xl">
              Espacio de estudio y consulta sin interrupciones
            </h2>
          </div>

          <div class="flex flex-wrap items-center gap-3">
            <RouterLink
              v-if="authStore.esPersonalOperativo"
              to="/pases"
              class="inline-flex items-center gap-2 rounded-[4px] bg-parchment px-4 py-2.5 text-sm font-semibold text-midnight transition-colors hover:bg-superficie"
            >
              <span>Emitir o validar pases</span>
              <ArrowUpRight class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
            </RouterLink>
            <RouterLink
              v-else-if="!authStore.estaAutenticado"
              to="/registro"
              class="inline-flex items-center gap-2 rounded-[4px] bg-parchment px-4 py-2.5 text-sm font-semibold text-midnight transition-colors hover:bg-superficie"
            >
              <span>Registrarse y solicitar pase</span>
              <ArrowUpRight class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
            </RouterLink>
            <p
              v-else
              class="font-mono text-xs text-parchment/85"
            >
              Solicita tu pase en recepción presentando tu cuenta registrada.
            </p>
          </div>
        </div>

        <!-- Grilla arquitectónica Ledger con divisiones 1px rgba(205, 181, 142, 0.22) -->
        <div class="grid divide-y divide-borde-oscuro border-b border-borde-oscuro md:grid-cols-3 md:divide-x md:divide-y-0">
          <article
            v-for="pase in listaPases"
            :key="pase.clave"
            class="flex flex-col justify-between py-7 md:px-7 md:first:pl-0 md:last:pr-0"
          >
            <div>
              <div class="flex items-center justify-between gap-2">
                <span class="font-mono text-xs text-parchment/60">{{ pase.numero }}</span>
                <span class="font-mono text-[0.6875rem] uppercase tracking-[0.12em] text-parchment/80">
                  {{ pase.detalleCorto }}
                </span>
              </div>

              <h3 class="mt-4 font-serif text-2xl font-semibold text-superficie">
                {{ pase.label }}
              </h3>

              <p class="mt-2 text-sm leading-relaxed text-superficie/70">
                {{ pase.descripcion }}
              </p>
            </div>

            <div class="mt-6 flex items-baseline justify-between border-t border-borde-oscuro pt-4">
              <span class="font-mono text-[0.6875rem] uppercase tracking-[0.1em] text-superficie/55">
                Tarifa
              </span>
              <span class="font-mono text-2xl font-semibold text-parchment">
                {{ formatearBs(pase.precio) }}
              </span>
            </div>
          </article>
        </div>
        <div class="mt-5 flex flex-wrap items-center justify-between gap-2 font-mono text-[0.6875rem] text-superficie/65">
          <span>Los pases por hora y hasta el cierre terminan al cierre del mismo día y no se acumulan para el día siguiente.</span>
          <span class="text-parchment/85">{{ horariosStore.textoResumenCorto }}</span>
        </div>
      </div>
    </section>

    <!-- =====================================================================
         BARRA UNIFICADA DE BÚSQUEDA Y FILTROS (Sticky bajo el header)
         ===================================================================== -->
    <section
      id="catalogo"
      role="search"
      aria-label="Búsqueda y filtros del catálogo"
      class="sticky top-16 z-20 border-b border-borde bg-papel/95 backdrop-blur-sm"
    >
      <div class="mx-auto max-w-7xl px-4 py-4 sm:px-6 lg:px-8">
        <!-- Fila superior: Búsqueda instantánea + contador + Limpiar condicional -->
        <div class="flex flex-wrap items-center justify-between gap-3">
          <div class="relative min-w-[16rem] flex-1 max-w-xl">
            <Search
              class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-mist"
              :stroke-width="1.75"
              aria-hidden="true"
            />
            <label for="filtro-q" class="sr-only">Buscar por título, autor o tema</label>
            <input
              id="filtro-q"
              v-model="catalogoStore.filtros.q"
              name="q"
              type="search"
              enterkeyhint="search"
              autocorrect="off"
              autocapitalize="none"
              spellcheck="false"
              placeholder="Buscar por título, autor o tema..."
              class="input-editorial pl-9 py-2"
            />
          </div>

          <div class="flex items-center gap-4">
            <span class="font-mono text-xs text-mist">
              {{ catalogoStore.paginacion.total }} {{ catalogoStore.paginacion.total === 1 ? 'título' : 'títulos' }}
            </span>

            <button
              v-if="hayFiltrosActivos"
              type="button"
              class="inline-flex items-center gap-1.5 rounded-[4px] border border-borde-fuerte bg-superficie px-2.5 py-1.5 text-xs font-medium text-espresso transition-colors hover:border-espresso hover:bg-papel-alt"
              @click="restablecerFiltros"
            >
              <RotateCcw class="h-3.5 w-3.5 text-mist" :stroke-width="1.75" aria-hidden="true" />
              <span>Limpiar</span>
            </button>
          </div>
        </div>

        <!-- Fila inferior: Pills reactivos de categorías + 2 checkboxes compactos -->
        <div class="mt-3 flex flex-wrap items-center justify-between gap-3 border-t border-borde pt-3">
          <div class="flex flex-wrap items-center gap-1.5" role="group" aria-label="Filtrar por categoría">
            <button
              type="button"
              class="rounded-full border px-3 py-1 text-xs font-medium transition-colors"
              :class="
                catalogoStore.filtros.categoria === ''
                  ? 'border-midnight bg-midnight text-superficie'
                  : 'border-borde-fuerte bg-superficie text-espresso/85 hover:border-espresso hover:bg-papel-alt'
              "
              @click="seleccionarCategoria('')"
            >
              Todas
            </button>
            <button
              v-for="cat in catalogoStore.categorias"
              :key="cat"
              type="button"
              class="rounded-full border px-3 py-1 text-xs font-medium transition-colors"
              :class="
                catalogoStore.filtros.categoria === cat
                  ? 'border-midnight bg-midnight text-superficie'
                  : 'border-borde-fuerte bg-superficie text-espresso/85 hover:border-espresso hover:bg-papel-alt'
              "
              @click="seleccionarCategoria(cat)"
            >
              {{ cat }}
            </button>
          </div>

          <div class="flex flex-wrap items-center gap-4 text-xs font-medium text-espresso">
            <label for="filtro-disponible-venta" class="inline-flex cursor-pointer items-center gap-1.5">
              <input
                id="filtro-disponible-venta"
                v-model="catalogoStore.filtros.disponible_venta"
                name="disponible_venta"
                type="checkbox"
                class="h-3.5 w-3.5 rounded-[2px] border-borde-fuerte"
                @change="aplicarFiltroInmediato"
              />
              <span>Disponible para compra</span>
            </label>
            <label for="filtro-disponible-sala" class="inline-flex cursor-pointer items-center gap-1.5">
              <input
                id="filtro-disponible-sala"
                v-model="catalogoStore.filtros.disponible_sala"
                name="disponible_sala"
                type="checkbox"
                class="h-3.5 w-3.5 rounded-[2px] border-borde-fuerte"
                @change="aplicarFiltroInmediato"
              />
              <span>Disponible en sala</span>
            </label>
          </div>
        </div>
      </div>
    </section>

    <!-- =====================================================================
         GRILLA DE CATÁLOGO CON PAGINACIÓN (Directamente sobre #F5EFE4)
         ===================================================================== -->
    <section class="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
      <!-- Skeleton de carga -->
      <div
        v-if="catalogoStore.cargando"
        class="grid grid-cols-1 gap-x-8 gap-y-12 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4"
      >
        <div v-for="n in 8" :key="n" class="animate-pulse space-y-4">
          <div class="aspect-[2/3] w-full rounded-[2px] bg-papel-alt"></div>
          <div class="space-y-2">
            <div class="h-3 w-20 bg-papel-alt"></div>
            <div class="h-5 w-4/5 bg-papel-alt"></div>
            <div class="h-3.5 w-1/2 bg-papel-alt"></div>
          </div>
        </div>
      </div>

      <!-- Error -->
      <div
        v-else-if="catalogoStore.error"
        role="alert"
        class="flex flex-col justify-between gap-4 border border-alerta-borde bg-alerta-fondo p-6 text-sm text-alerta sm:flex-row sm:items-center"
      >
        <div class="flex items-start gap-3">
          <AlertCircle class="mt-0.5 h-5 w-5 shrink-0" :stroke-width="1.75" aria-hidden="true" />
          <div>
            <p class="font-semibold">No se pudo cargar el catálogo</p>
            <p class="mt-0.5 text-xs sm:text-sm">{{ catalogoStore.error }}</p>
          </div>
        </div>
        <button
          type="button"
          class="btn-secundario shrink-0 border-alerta-borde text-xs text-alerta"
          @click="aplicarFiltroInmediato"
        >
          <RotateCcw class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
          <span>Reintentar</span>
        </button>
      </div>

      <!-- Estado vacío -->
      <div
        v-else-if="catalogoStore.libros.length === 0"
        class="border-y border-borde py-16 text-center"
      >
        <BookOpen class="mx-auto h-7 w-7 text-mist" :stroke-width="1.5" aria-hidden="true" />
        <p class="mt-4 font-serif text-2xl font-semibold text-espresso">
          No encontramos títulos con esos criterios
        </p>
        <p class="mt-1 text-sm text-mist">
          Prueba con otra palabra clave o explora todo el catálogo disponible.
        </p>
        <button
          type="button"
          class="btn-primario mt-6"
          @click="restablecerFiltros"
        >
          Ver catálogo completo
        </button>
      </div>

      <!-- Grilla editorial limpia directamente sobre el papel -->
      <template v-else>
        <div class="grid grid-cols-1 gap-x-8 gap-y-12 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
          <article
            v-for="libro in catalogoStore.libros"
            :key="libro.id"
            class="group flex flex-col"
          >
            <button
              type="button"
              class="block w-full text-left focus-visible:outline-midnight"
              :aria-label="`Abrir ficha editorial de ${libro.titulo}`"
              @click="abrirDetalleLibro(libro)"
            >
              <PortadaLibro
                :titulo="libro.titulo"
                :autor="libro.autor"
                :categoria="libro.categoria"
                :portada-url="libro.portada_url"
                tamano="full"
              />
            </button>

            <div class="mt-4 flex flex-1 flex-col justify-between border-t border-borde pt-3.5">
              <div>
                <p class="font-mono text-[0.625rem] uppercase tracking-[0.12em] text-mist">
                  {{ libro.categoria }}
                </p>

                <h3 class="mt-1.5 font-serif text-xl font-semibold leading-snug text-espresso">
                  <button
                    type="button"
                    class="text-left transition-colors group-hover:text-leather"
                    @click="abrirDetalleLibro(libro)"
                  >
                    {{ libro.titulo }}
                  </button>
                </h3>

                <p class="mt-1 text-xs font-medium text-mist">
                  {{ libro.autor }}
                </p>
              </div>

              <div class="mt-4 flex items-center justify-between gap-2 pt-1">
                <span class="font-mono text-sm font-semibold text-espresso">
                  {{ formatearBs(libro.precio_venta) }}
                </span>

                <div class="flex items-center gap-3 font-mono text-[0.6875rem]">
                  <span
                    class="inline-flex items-center gap-1"
                    :class="libro.stock_venta > 0 ? 'text-exito' : 'text-alerta'"
                  >
                    <span
                      class="h-1.5 w-1.5 rounded-full"
                      :class="libro.stock_venta > 0 ? 'bg-exito' : 'bg-alerta'"
                      aria-hidden="true"
                    ></span>
                    <span>Venta</span>
                  </span>

                  <span
                    class="inline-flex items-center gap-1"
                    :class="libro.stock_sala > 0 ? 'text-leather' : 'text-mist'"
                  >
                    <span
                      class="h-1.5 w-1.5 rounded-full"
                      :class="libro.stock_sala > 0 ? 'bg-leather' : 'bg-mist/50'"
                      aria-hidden="true"
                    ></span>
                    <span>Sala</span>
                  </span>
                </div>
              </div>
            </div>
          </article>
        </div>

        <!-- Barra de paginación editorial -->
        <nav
          aria-label="Paginación del catálogo"
          class="mt-12 flex flex-col items-center justify-between gap-4 border-t border-borde pt-6 sm:flex-row"
        >
          <div class="flex flex-wrap items-center gap-3 font-mono text-xs text-mist">
            <span>
              Mostrando {{ catalogoStore.paginacion.from }}–{{ catalogoStore.paginacion.to }} de {{ catalogoStore.paginacion.total }} títulos
            </span>
            <label class="inline-flex items-center gap-1.5">
              <span>Por página:</span>
              <select
                :value="catalogoStore.paginacion.per_page"
                aria-label="Títulos por página"
                class="rounded-[4px] border border-borde-fuerte bg-superficie px-2 py-1 font-mono text-xs text-espresso"
                @change="cambiarPorPagina"
              >
                <option :value="8">8</option>
                <option :value="12">12</option>
                <option :value="16">16</option>
                <option :value="24">24</option>
              </select>
            </label>
          </div>

          <div v-if="catalogoStore.paginacion.last_page > 1" class="flex flex-wrap items-center gap-1.5">
            <button
              type="button"
              :disabled="catalogoStore.paginacion.current_page <= 1"
              class="btn-secundario px-2.5 py-1.5 text-xs"
              aria-label="Página anterior"
              @click="irAPagina(catalogoStore.paginacion.current_page - 1)"
            >
              <ChevronLeft class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
              <span>Anterior</span>
            </button>

            <template v-for="(item, idx) in paginasVisibles" :key="`cat-pag-${idx}-${item}`">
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
                class="min-w-[2rem] rounded-[4px] border px-2.5 py-1.5 font-mono text-xs font-medium transition-colors"
                :class="
                  item === catalogoStore.paginacion.current_page
                    ? 'border-midnight bg-midnight text-superficie'
                    : 'border-borde-fuerte bg-superficie text-espresso hover:border-espresso hover:bg-papel-alt'
                "
                :aria-current="item === catalogoStore.paginacion.current_page ? 'page' : undefined"
                @click="irAPagina(item)"
              >
                {{ item }}
              </button>
            </template>

            <button
              type="button"
              :disabled="catalogoStore.paginacion.current_page >= catalogoStore.paginacion.last_page"
              class="btn-secundario px-2.5 py-1.5 text-xs"
              aria-label="Página siguiente"
              @click="irAPagina(catalogoStore.paginacion.current_page + 1)"
            >
              <span>Siguiente</span>
              <ChevronRight class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
            </button>
          </div>
        </nav>
      </template>
    </section>

    <!-- =====================================================================
         DRAWER LATERAL EDITORIAL DE DETALLE DE LIBRO (ISBN + Sinopsis + Stock)
         ===================================================================== -->
    <dialog
      ref="drawerDetalleRef"
      closedby="any"
      aria-labelledby="drawer-libro-titulo"
      class="drawer-editorial no-print"
      style="--drawer-max-w: 32rem"
      @cancel="manejarCancelDialogo($event, drawerDetalleRef, limpiarDetalleLibro)"
      @click="manejarClickBackdrop($event, drawerDetalleRef, limpiarDetalleLibro)"
    >
      <template v-if="libroDetalle">
        <header class="flex shrink-0 items-center justify-between border-b border-borde bg-papel px-6 py-4">
          <span class="font-mono text-[0.6875rem] uppercase tracking-[0.12em] text-mist">
            Ficha del catálogo
          </span>
          <button
            type="button"
            class="inline-flex h-8 w-8 items-center justify-center rounded-[4px] border border-borde-fuerte bg-superficie text-espresso transition-colors hover:bg-papel-alt"
            aria-label="Cerrar ficha del libro"
            @click="cerrarDetalleLibro"
          >
            <X class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
          </button>
        </header>

        <div class="scroller-papel flex-1 space-y-6 overflow-y-auto p-6">
          <div class="flex flex-col gap-5 sm:flex-row sm:items-start">
            <PortadaLibro
              :titulo="libroDetalle.titulo"
              :autor="libroDetalle.autor"
              :categoria="libroDetalle.categoria"
              :portada-url="libroDetalle.portada_url"
              tamano="md"
              aria-hidden="true"
            />
            <div class="min-w-0 flex-1">
              <p class="font-mono text-[0.6875rem] uppercase tracking-[0.12em] text-leather">
                {{ libroDetalle.categoria }}
              </p>
              <h2
                id="drawer-libro-titulo"
                class="mt-1 font-serif text-2xl font-semibold leading-tight text-espresso"
              >
                {{ libroDetalle.titulo }}
              </h2>
              <p class="mt-1 text-sm font-medium text-mist">
                {{ libroDetalle.autor }}
              </p>
              <p class="mt-3 font-mono text-xs text-espresso/75">
                ISBN · {{ libroDetalle.isbn }}
              </p>
            </div>
          </div>

          <!-- Precio y disponibilidad -->
          <div class="grid grid-cols-3 divide-x divide-borde border-y border-borde bg-papel py-4">
            <div class="px-3 text-center">
              <p class="font-mono text-[0.625rem] uppercase tracking-[0.1em] text-mist">Precio</p>
              <p class="mt-1 font-mono text-base font-semibold text-midnight">
                {{ formatearBs(libroDetalle.precio_venta) }}
              </p>
            </div>
            <div class="px-3 text-center">
              <p class="font-mono text-[0.625rem] uppercase tracking-[0.1em] text-mist">Compra</p>
              <p
                class="mt-1 font-mono text-sm font-semibold"
                :class="libroDetalle.stock_venta > 0 ? 'text-exito' : 'text-alerta'"
              >
                {{ libroDetalle.stock_venta > 0 ? `${libroDetalle.stock_venta} disp.` : 'Agotado' }}
              </p>
            </div>
            <div class="px-3 text-center">
              <p class="font-mono text-[0.625rem] uppercase tracking-[0.1em] text-mist">En sala</p>
              <p
                class="mt-1 font-mono text-sm font-semibold"
                :class="libroDetalle.stock_sala > 0 ? 'text-leather' : 'text-mist'"
              >
                {{ libroDetalle.stock_sala > 0 ? `${libroDetalle.stock_sala} ejemp.` : 'No disp.' }}
              </p>
            </div>
          </div>

          <!-- Sinopsis -->
          <div>
            <h2 class="font-mono text-[0.6875rem] uppercase tracking-[0.12em] text-mist">
              Sinopsis
            </h2>
            <p class="mt-2 whitespace-pre-line text-sm leading-relaxed text-espresso/90">
              {{ libroDetalle.descripcion || 'Sin sinopsis registrada para esta edición.' }}
            </p>
          </div>

          <!-- Nota de modalidades -->
          <div class="border border-borde bg-papel p-4 text-xs leading-relaxed text-espresso/80">
            <p class="font-semibold text-espresso">Cómo adquirir o consultar este título</p>
            <p class="mt-1">
              Los ejemplares para compra directa están disponibles en el mostrador de librería. Los ejemplares de sala pueden consultarse con un pase por hora ({{ formatearBs(TARIFAS_SALA.por_hora.precio) }}), hasta el cierre ({{ formatearBs(TARIFAS_SALA.por_dia.precio) }}) o mensual ({{ formatearBs(TARIFAS_SALA.mensual.precio) }}).
            </p>
          </div>
        </div>

        <footer class="flex shrink-0 flex-wrap items-center justify-between gap-2 border-t border-borde bg-papel px-6 py-4">
          <RouterLink
            :to="`/libros/${libroDetalle.id}`"
            class="btn-secundario text-xs"
            @click="cerrarDetalleLibro"
          >
            <span>Abrir página completa</span>
            <ArrowUpRight class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
          </RouterLink>

          <RouterLink
            v-if="authStore.esPersonalOperativo"
            to="/pos"
            class="btn-primario text-xs"
            @click="cerrarDetalleLibro"
          >
            <ShoppingBag class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
            <span>Vender en POS</span>
          </RouterLink>
        </footer>
      </template>
    </dialog>
  </div>
</template>
