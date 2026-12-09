<script setup>
import { onMounted, ref, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import { ArrowLeft, BookOpen, ShoppingBag } from 'lucide-vue-next'
import { useAuthStore } from '../../stores/authStore'
import { useCatalogoStore } from '../../stores/catalogoStore'
import { extraerMensajeError } from '../../services/api'
import { TARIFAS_SALA, estiloPortadaCategoria, formatearBs } from '../../utils/format'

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
        class="inline-flex items-center gap-1.5 text-sm font-medium text-[#1B4332] hover:text-[#143326]"
      >
        <ArrowLeft class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
        <span>Volver al catálogo</span>
      </RouterLink>
    </div>

    <div v-if="cargando" class="h-64 animate-pulse rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-6"></div>

    <div v-else-if="error" role="alert" class="rounded-lg border border-[#FECACA] bg-[#FEF2F2] p-6 text-[#991B1B]">
      <h1 class="font-serif text-xl font-semibold">Libro no disponible</h1>
      <p class="mt-1 text-sm">{{ error }}</p>
    </div>

    <article v-else-if="libro" class="overflow-hidden rounded-lg border border-[#E7E2D8] bg-[#FFFFFF]">
      <div class="border-b border-[#E7E2D8] bg-[#FAF8F5] px-6 py-6 sm:px-8">
        <div class="flex flex-col gap-6 sm:flex-row sm:items-start">
          <div
            class="relative flex w-32 shrink-0 flex-col justify-between overflow-hidden rounded-md border border-[#E7E2D8] p-3 aspect-[2/3]"
            :class="estiloPortadaCategoria(libro.categoria).fondo"
            aria-hidden="true"
          >
            <span
              class="absolute inset-y-0 left-0 w-2"
              :class="estiloPortadaCategoria(libro.categoria).lomo"
            ></span>
            <div class="pl-2">
              <span
                class="block truncate text-[10px] font-bold uppercase tracking-wider"
                :class="estiloPortadaCategoria(libro.categoria).etiqueta"
              >
                {{ libro.categoria }}
              </span>
              <p class="mt-2 line-clamp-5 font-serif text-sm font-semibold leading-snug text-[#1C1917]">
                {{ libro.titulo }}
              </p>
            </div>
            <p class="truncate pl-2 font-serif text-xs italic text-[#57534E]">
              {{ libro.autor }}
            </p>
          </div>

          <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center justify-between gap-3">
              <span class="rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-2.5 py-1 text-xs font-semibold text-[#1B4332]">
                {{ libro.categoria }}
              </span>
              <span class="font-mono text-xs font-medium text-[#57534E] tabular-nums">ISBN: {{ libro.isbn }}</span>
            </div>

            <h1 class="mt-3 font-serif text-2xl font-semibold tracking-tight text-[#1C1917] sm:text-3xl">
              {{ libro.titulo }}
            </h1>
            <p class="mt-1 text-base font-medium text-[#57534E]">{{ libro.autor }}</p>
          </div>
        </div>
      </div>

      <div class="grid gap-6 p-6 sm:p-8 md:grid-cols-3">
        <div class="space-y-5 md:col-span-2">
          <div>
            <h2 class="font-sans text-xs font-semibold uppercase tracking-wider text-[#57534E]">Descripción</h2>
            <p class="mt-2 whitespace-pre-line text-sm leading-relaxed text-[#1C1917]">
              {{ libro.descripcion || 'Sin descripción registrada para este título.' }}
            </p>
          </div>

          <div class="rounded-lg border border-[#E7E2D8] bg-[#FAF8F5] p-4 text-xs leading-relaxed text-[#57534E]">
            <p class="flex items-center gap-1.5 font-semibold text-[#1C1917]">
              <BookOpen class="h-4 w-4 text-[#B45309]" :stroke-width="1.75" aria-hidden="true" />
              <span>Modalidades de acceso</span>
            </p>
            <p class="mt-1.5">
              Los ejemplares de <strong class="text-[#1C1917]">venta directa</strong> se adquieren presencialmente en caja. Los ejemplares de
              <strong class="text-[#1C1917]">sala de lectura</strong> permanecen reservados en biblioteca y pueden consultarse adquiriendo un pase
              por hora ({{ formatearBs(TARIFAS_SALA.por_hora.precio) }}), por día ({{ formatearBs(TARIFAS_SALA.por_dia.precio) }}) o mensual ({{ formatearBs(TARIFAS_SALA.mensual.precio) }}).
            </p>
          </div>
        </div>

        <aside class="space-y-4">
          <div class="rounded-lg border border-[#E7E2D8] bg-[#FAF8F5] p-5">
            <p class="text-xs font-semibold uppercase tracking-wider text-[#57534E]">Precio de venta</p>
            <p class="mt-1 font-serif text-3xl font-semibold text-[#1B4332] tabular-nums">
              {{ formatearBs(libro.precio_venta) }}
            </p>
          </div>

          <div class="space-y-2.5 rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-4">
            <div class="flex items-center justify-between text-sm">
              <span class="font-medium text-[#57534E]">Stock para venta</span>
              <span
                class="rounded-md border px-2.5 py-0.5 text-xs font-semibold tabular-nums"
                :class="
                  libro.stock_venta > 0
                    ? 'border-[#BBDEC8] bg-[#EEF6F1] text-[#166534]'
                    : 'border-[#FECACA] bg-[#FEF2F2] text-[#991B1B]'
                "
              >
                {{ libro.stock_venta > 0 ? `${libro.stock_venta} unid.` : 'Agotado' }}
              </span>
            </div>

            <div class="flex items-center justify-between text-sm">
              <span class="font-medium text-[#57534E]">Ejemplares en sala</span>
              <span
                class="rounded-md border px-2.5 py-0.5 text-xs font-semibold tabular-nums"
                :class="
                  libro.stock_sala > 0
                    ? 'border-[#FDE68A] bg-[#FEF3C7] text-[#B45309]'
                    : 'border-[#E7E2D8] bg-[#F5F2EB] text-[#57534E]'
                "
              >
                {{ libro.stock_sala > 0 ? `${libro.stock_sala} disp.` : 'No disp.' }}
              </span>
            </div>
          </div>

          <div v-if="authStore.esPersonalOperativo" class="space-y-2">
            <RouterLink
              to="/pos"
              class="inline-flex w-full items-center justify-center gap-2 rounded-md bg-[#1B4332] px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-[#143326]"
            >
              <ShoppingBag class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
              <span>Vender en POS</span>
            </RouterLink>
            <RouterLink
              v-if="authStore.esGerente"
              to="/admin/libros"
              class="block w-full rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-4 py-2 text-center text-sm font-semibold text-[#1C1917] transition hover:bg-[#F5F2EB]"
            >
              Gestionar inventario
            </RouterLink>
          </div>
        </aside>
      </div>
    </article>
  </div>
</template>
