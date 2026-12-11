<script setup>
import { onMounted, ref, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import { ArrowLeft, BookOpen, ShoppingBag } from 'lucide-vue-next'
import PortadaLibro from '../../components/PortadaLibro.vue'
import { useAuthStore } from '../../stores/authStore'
import { useCatalogoStore } from '../../stores/catalogoStore'
import { extraerMensajeError } from '../../services/api'
import { TARIFAS_SALA, formatearBs } from '../../utils/format'

const route = useRoute()
const authStore = useAuthStore()
const catalogoStore = useCatalogoStore()

const libro = ref(null)
const cargando = ref(true)
const error = ref('')

async function cargarDetalle(id) {
  cargando.value = true
  error.value = ''
  try {
    libro.value = await catalogoStore.obtenerLibro(id)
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
  <div class="mx-auto max-w-4xl space-y-6">
    <div>
      <RouterLink
        to="/catalogo"
        class="inline-flex items-center gap-1.5 text-sm font-medium text-biblioteca transition hover:text-biblioteca-hover"
      >
        <ArrowLeft class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
        <span>Volver al catálogo</span>
      </RouterLink>
    </div>

    <div v-if="cargando" class="card-editorial h-64 animate-pulse p-6"></div>

    <div v-else-if="error" role="alert" class="rounded-lg border border-alerta-borde bg-alerta-fondo p-6 text-alerta">
      <h1 class="font-serif text-xl font-semibold">Libro no disponible</h1>
      <p class="mt-1 text-sm">{{ error }}</p>
    </div>

    <article v-else-if="libro" class="card-editorial overflow-hidden">
      <div class="border-b border-borde bg-papel px-6 py-6 sm:px-8">
        <div class="flex flex-col gap-6 sm:flex-row sm:items-start">
          <PortadaLibro
            :titulo="libro.titulo"
            :autor="libro.autor"
            :categoria="libro.categoria"
            tamano="lg"
            aria-hidden="true"
          />

          <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center justify-between gap-3">
              <span class="rounded-md border border-borde bg-superficie px-2.5 py-1 text-xs font-semibold text-biblioteca">
                {{ libro.categoria }}
              </span>
              <span class="font-mono text-xs font-medium text-secundario tabular-nums">ISBN: {{ libro.isbn }}</span>
            </div>

            <h1 class="mt-3 font-serif text-2xl font-semibold tracking-tight text-tinta sm:text-3xl">
              {{ libro.titulo }}
            </h1>
            <p class="mt-1 text-base font-medium text-secundario">{{ libro.autor }}</p>
          </div>
        </div>
      </div>

      <div class="grid gap-6 p-6 sm:p-8 md:grid-cols-3">
        <div class="space-y-5 md:col-span-2">
          <div>
            <h2 class="font-sans text-xs font-semibold uppercase tracking-wider text-secundario">Descripción</h2>
            <p class="mt-2 max-w-prose whitespace-pre-line text-sm leading-relaxed text-tinta">
              {{ libro.descripcion || 'Sin descripción registrada para este título.' }}
            </p>
          </div>

          <div class="rounded-lg border border-borde bg-papel p-4 text-xs leading-relaxed text-secundario">
            <p class="flex items-center gap-1.5 font-semibold text-tinta">
              <BookOpen class="h-4 w-4 text-lectura" :stroke-width="1.75" aria-hidden="true" />
              <span>Modalidades de acceso</span>
            </p>
            <p class="mt-1.5 max-w-prose">
              Los ejemplares de <strong class="text-tinta">venta directa</strong> se adquieren presencialmente en caja. Los ejemplares de
              <strong class="text-tinta">sala de lectura</strong> permanecen reservados en biblioteca y pueden consultarse adquiriendo un pase
              por hora ({{ formatearBs(TARIFAS_SALA.por_hora.precio) }}), por día ({{ formatearBs(TARIFAS_SALA.por_dia.precio) }}) o mensual ({{ formatearBs(TARIFAS_SALA.mensual.precio) }}).
            </p>
          </div>
        </div>

        <aside class="space-y-4">
          <div class="rounded-lg border border-borde bg-papel p-5">
            <p class="text-xs font-semibold uppercase tracking-wider text-secundario">Precio de venta</p>
            <p class="mt-1 font-serif text-3xl font-semibold text-biblioteca tabular-nums">
              {{ formatearBs(libro.precio_venta) }}
            </p>
          </div>

          <div class="card-editorial space-y-2.5 p-4">
            <div class="flex items-center justify-between text-sm">
              <span class="font-medium text-secundario">Stock para venta</span>
              <span
                class="rounded-md border px-2.5 py-0.5 text-xs font-semibold tabular-nums"
                :class="
                  libro.stock_venta > 0
                    ? 'border-exito-borde bg-exito-fondo text-exito'
                    : 'border-alerta-borde bg-alerta-fondo text-alerta'
                "
              >
                {{ libro.stock_venta > 0 ? `${libro.stock_venta} unid.` : 'Agotado' }}
              </span>
            </div>

            <div class="flex items-center justify-between text-sm">
              <span class="font-medium text-secundario">Ejemplares en sala</span>
              <span
                class="rounded-md border px-2.5 py-0.5 text-xs font-semibold tabular-nums"
                :class="
                  libro.stock_sala > 0
                    ? 'border-lectura-borde bg-lectura-fondo text-lectura'
                    : 'border-borde bg-hover text-secundario'
                "
              >
                {{ libro.stock_sala > 0 ? `${libro.stock_sala} disp.` : 'No disp.' }}
              </span>
            </div>
          </div>

          <div v-if="authStore.esPersonalOperativo" class="space-y-2">
            <RouterLink to="/pos" class="btn-primario w-full py-2.5">
              <ShoppingBag class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
              <span>Vender en POS</span>
            </RouterLink>
            <RouterLink
              v-if="authStore.esGerente"
              to="/admin/libros"
              class="btn-secundario w-full font-semibold"
            >
              Gestionar inventario
            </RouterLink>
          </div>
        </aside>
      </div>
    </article>
  </div>
</template>
