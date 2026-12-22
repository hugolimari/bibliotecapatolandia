<script setup>
import { onMounted, ref, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import { ArrowLeft, BookOpen, ShoppingBag } from 'lucide-vue-next'
import PortadaLibro from '../../components/PortadaLibro.vue'
import { useAuthStore } from '../../stores/authStore'
import { useCatalogoStore } from '../../stores/catalogoStore'
import api, { extraerMensajeError } from '../../services/api'
import { TARIFAS_SALA, formatearBs } from '../../utils/format'

const route = useRoute()
const authStore = useAuthStore()
const catalogoStore = useCatalogoStore()

const libro = ref(null)
const relacionados = ref([])
const cargando = ref(true)
const error = ref('')

async function cargarRelacionados(libroId) {
  relacionados.value = []
  try {
    const { data } = await api.post('/ia/recomendaciones', {
      libro_ids: [Number(libroId)],
      limit: 3,
    })
    relacionados.value = Array.isArray(data) ? data : []
  } catch {
    relacionados.value = []
  }
}

async function cargarDetalle(id) {
  cargando.value = true
  error.value = ''
  try {
    libro.value = await catalogoStore.obtenerLibro(id)
    if (libro.value?.id) {
      cargarRelacionados(libro.value.id)
    }
  } catch (err) {
    error.value = extraerMensajeError(err, 'No se pudo encontrar el libro solicitado.')
    libro.value = null
  } finally {
    cargando.value = false
  }
}

onMounted(() => {
  cargarDetalle(route.params.id)
})

watch(
  () => route.params.id,
  (nuevoId) => {
    if (nuevoId) {
      cargarDetalle(nuevoId)
    }
  },
)
</script>

<template>
  <div class="mx-auto max-w-5xl px-4 py-10 sm:px-6 lg:px-8">
    <div class="mb-8">
      <RouterLink
        to="/catalogo"
        class="inline-flex items-center gap-1.5 font-mono text-xs uppercase tracking-[0.1em] text-espresso/75 transition-colors hover:text-midnight"
      >
        <ArrowLeft class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
        <span>Volver al catálogo</span>
      </RouterLink>
    </div>

    <div v-if="cargando" class="h-72 animate-pulse border border-borde bg-papel-alt"></div>

    <div v-else-if="error" role="alert" class="border border-alerta-borde bg-alerta-fondo p-6 text-alerta">
      <h1 class="font-serif text-2xl font-semibold">Libro no disponible</h1>
      <p class="mt-1 text-sm">{{ error }}</p>
    </div>

    <article v-else-if="libro" class="grid gap-10 lg:grid-cols-12">
      <!-- Portada -->
      <div class="flex justify-center lg:col-span-4 lg:justify-start">
        <PortadaLibro
          :titulo="libro.titulo"
          :autor="libro.autor"
          :categoria="libro.categoria"
          :portada-url="libro.portada_url"
          tamano="lg"
          aria-hidden="true"
        />
      </div>

      <!-- Detalle editorial -->
      <div class="space-y-8 lg:col-span-8">
        <header class="border-b border-borde pb-6">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <span class="font-mono text-[0.6875rem] uppercase tracking-[0.14em] text-leather">
              {{ libro.categoria }}
            </span>
            <span class="font-mono text-xs text-mist">
              ISBN · {{ libro.isbn }}
            </span>
          </div>

          <h1 class="mt-3 font-serif text-3xl font-semibold leading-tight tracking-tight text-espresso sm:text-4xl">
            {{ libro.titulo }}
          </h1>
          <p class="mt-2 font-serif text-lg italic text-mist">
            {{ libro.autor }}
          </p>
        </header>

        <!-- Banda de precio y existencias -->
        <div class="grid grid-cols-1 divide-y divide-borde border border-borde bg-superficie sm:grid-cols-3 sm:divide-x sm:divide-y-0">
          <div class="p-4">
            <p class="font-mono text-[0.625rem] uppercase tracking-[0.1em] text-mist">Precio de venta</p>
            <p class="mt-1 font-mono text-2xl font-semibold text-midnight">
              {{ formatearBs(libro.precio_venta) }}
            </p>
          </div>
          <div class="p-4">
            <p class="font-mono text-[0.625rem] uppercase tracking-[0.1em] text-mist">Compra en librería</p>
            <p
              class="mt-1.5 inline-flex items-center gap-2 font-mono text-sm font-semibold"
              :class="libro.stock_venta > 0 ? 'text-exito' : 'text-alerta'"
            >
              <span
                class="h-2 w-2 rounded-full"
                :class="libro.stock_venta > 0 ? 'bg-exito' : 'bg-alerta'"
                aria-hidden="true"
              ></span>
              <span>{{ libro.stock_venta > 0 ? `${libro.stock_venta} ejemplares` : 'Agotado' }}</span>
            </p>
          </div>
          <div class="p-4">
            <p class="font-mono text-[0.625rem] uppercase tracking-[0.1em] text-mist">Consulta en sala</p>
            <p
              class="mt-1.5 inline-flex items-center gap-2 font-mono text-sm font-semibold"
              :class="libro.stock_sala > 0 ? 'text-leather' : 'text-mist'"
            >
              <span
                class="h-2 w-2 rounded-full"
                :class="libro.stock_sala > 0 ? 'bg-leather' : 'bg-mist/50'"
                aria-hidden="true"
              ></span>
              <span>{{ libro.stock_sala > 0 ? `${libro.stock_sala} disponibles` : 'No disponible' }}</span>
            </p>
          </div>
        </div>

        <!-- Sinopsis -->
        <div>
          <h2 class="font-mono text-[0.6875rem] uppercase tracking-[0.14em] text-mist">
            Sinopsis
          </h2>
          <p class="mt-3 max-w-prose whitespace-pre-line text-sm leading-relaxed text-espresso/90 sm:text-base">
            {{ libro.descripcion || 'Sin descripción registrada para esta edición.' }}
          </p>
        </div>

        <!-- Modalidades -->
        <div class="border border-borde bg-papel-alt/60 p-5 text-xs leading-relaxed text-espresso/80">
          <p class="flex items-center gap-2 font-semibold text-espresso">
            <BookOpen class="h-4 w-4 text-leather" :stroke-width="1.75" aria-hidden="true" />
            <span>Modalidades de acceso</span>
          </p>
          <p class="mt-2 max-w-prose">
            Los ejemplares para compra directa se adquieren en recepción. Los ejemplares reservados para sala de lectura se consultan con un pase por hora ({{ formatearBs(TARIFAS_SALA.por_hora.precio) }}), hasta el cierre ({{ formatearBs(TARIFAS_SALA.por_dia.precio) }}) o mensual ({{ formatearBs(TARIFAS_SALA.mensual.precio) }}).
          </p>
        </div>

        <!-- Acciones internas para personal -->
        <div v-if="authStore.esPersonalOperativo" class="flex flex-wrap gap-3 pt-2">
          <RouterLink to="/pos" class="btn-primario">
            <ShoppingBag class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
            <span>Vender en POS</span>
          </RouterLink>
          <RouterLink
            v-if="authStore.esGerente"
            to="/admin/libros"
            class="btn-secundario"
          >
            Gestionar inventario
          </RouterLink>
        </div>
      </div>
    </article>

    <section
      v-if="libro && relacionados.length > 0"
      class="mt-12 border-t border-borde pt-8"
      aria-labelledby="titulo-relacionados"
    >
      <p class="font-mono text-[0.6875rem] uppercase tracking-[0.14em] text-leather">
        Recomendaciones del catálogo
      </p>
      <h2 id="titulo-relacionados" class="mt-1 font-serif text-2xl font-semibold text-espresso">
        Lectores que llevaron este título también llevaron
      </h2>

      <div class="mt-5 grid gap-4 sm:grid-cols-3">
        <RouterLink
          v-for="item in relacionados"
          :key="item.id"
          :to="`/libros/${item.id}`"
          class="group flex items-start gap-3 border border-borde bg-superficie p-3.5 transition-colors hover:border-midnight"
        >
          <PortadaLibro
            :titulo="item.titulo"
            :autor="item.autor"
            :categoria="item.categoria"
            :portada-url="item.portada_url"
            tamano="xs"
            aria-hidden="true"
          />
          <div class="min-w-0 flex-1">
            <h3 class="line-clamp-2 font-serif text-sm font-semibold text-espresso group-hover:text-midnight">
              {{ item.titulo }}
            </h3>
            <p class="mt-0.5 truncate text-xs text-mist">{{ item.autor }}</p>
            <p class="mt-2 font-mono text-xs font-semibold text-midnight">
              {{ formatearBs(item.precio_venta) }}
            </p>
            <p v-if="item.motivo" class="mt-0.5 font-mono text-[0.625rem] text-leather">
              {{ item.motivo }}
            </p>
          </div>
        </RouterLink>
      </div>
    </section>
  </div>
</template>
