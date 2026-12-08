<script setup>
import { onMounted } from 'vue'
import { RouterLink } from 'vue-router'
import { AlertCircle, ArrowRight, BookOpen, RotateCcw, Search } from 'lucide-vue-next'
import { useCatalogoStore } from '../../stores/catalogoStore'
import { estiloPortadaCategoria, formatearBs } from '../../utils/format'

const catalogoStore = useCatalogoStore()

onMounted(() => {
  catalogoStore.cargarLibros()
})

function buscar() {
  catalogoStore.cargarLibros()
}

function seleccionarCategoria(categoria) {
  catalogoStore.filtros.categoria = categoria
  catalogoStore.cargarLibros()
}

function restablecerFiltros() {
  catalogoStore.limpiarFiltros()
  catalogoStore.cargarLibros()
}
</script>

<template>
  <div class="space-y-6">
    <section class="rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-6 sm:p-8">
      <div class="flex flex-col justify-between gap-6 lg:flex-row lg:items-center">
        <div class="max-w-2xl space-y-2.5">
          <span class="inline-flex items-center gap-1.5 rounded-md border border-[#FDE68A] bg-[#FEF3C7] px-2.5 py-1 text-xs font-semibold text-[#B45309]">
            <BookOpen class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
            <span>Catálogo en tiempo real · Librería y Sala de Lectura</span>
          </span>
          <h1 class="font-serif text-3xl font-semibold tracking-tight text-[#1C1917] sm:text-4xl">
            Explora nuestro catálogo de libros
          </h1>
          <p class="text-sm leading-relaxed text-[#57534E] sm:text-base">
            Consulta precios vigentes, ejemplares disponibles para compra en librería y títulos reservados para lectura en sala.
          </p>
        </div>

        <div class="rounded-lg border border-[#E7E2D8] bg-[#FAF8F5] p-3.5 lg:min-w-[21rem]">
          <p class="mb-2 text-[11px] font-semibold uppercase tracking-wider text-[#B45309]">
            Tarifas de Sala de Lectura
          </p>
          <div class="grid grid-cols-3 gap-2 text-center">
            <div class="rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-2.5 py-2">
              <p class="text-[11px] font-medium text-[#57534E]">Por hora</p>
              <p class="mt-0.5 text-sm font-bold text-[#1C1917] tabular-nums sm:text-base">Bs 10.00</p>
            </div>
            <div class="rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-2.5 py-2">
              <p class="text-[11px] font-medium text-[#57534E]">Por día</p>
              <p class="mt-0.5 text-sm font-bold text-[#1C1917] tabular-nums sm:text-base">Bs 35.00</p>
            </div>
            <div class="rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-2.5 py-2">
              <p class="text-[11px] font-medium text-[#57534E]">Mensual</p>
              <p class="mt-0.5 text-sm font-bold text-[#1C1917] tabular-nums sm:text-base">Bs 200.00</p>
            </div>
          </div>
        </div>
      </div>
    </section>

    <section role="search" aria-label="Búsqueda y filtros del catálogo" class="rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-4 sm:p-5">
      <form class="space-y-4" @submit.prevent="buscar">
        <div class="grid gap-3 md:grid-cols-12">
          <div class="md:col-span-6">
            <label for="filtro-q" class="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-[#57534E]">
              Buscar libro
            </label>
            <div class="relative">
              <Search
                class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-[#57534E]"
                :stroke-width="1.75"
                aria-hidden="true"
              />
              <input
                id="filtro-q"
                v-model="catalogoStore.filtros.q"
                name="q"
                type="search"
                enterkeyhint="search"
                autocorrect="off"
                autocapitalize="none"
                spellcheck="false"
                placeholder="Título, autor, ISBN o tema..."
                class="w-full rounded-md border border-[#E7E2D8] bg-[#FFFFFF] py-2 pl-9 pr-3.5 text-sm text-[#1C1917] placeholder:text-[#57534E]/70 focus:border-[#1B4332] focus:outline-none"
              />
            </div>
          </div>

          <div class="md:col-span-3">
            <label for="filtro-categoria" class="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-[#57534E]">
              Categoría
            </label>
            <select
              id="filtro-categoria"
              v-model="catalogoStore.filtros.categoria"
              name="categoria"
              class="w-full rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1C1917] focus:border-[#1B4332] focus:outline-none"
            >
              <option value="">Todas las categorías</option>
              <option v-for="cat in catalogoStore.categorias" :key="cat" :value="cat">
                {{ cat }}
              </option>
            </select>
          </div>

          <div class="flex items-end gap-2 md:col-span-3">
            <button
              type="submit"
              class="flex-1 rounded-md bg-[#1B4332] px-4 py-2 text-sm font-semibold text-white transition hover:bg-[#143326]"
            >
              Filtrar
            </button>
            <button
              type="button"
              class="inline-flex items-center gap-1.5 rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-2 text-sm font-medium text-[#1C1917] transition hover:bg-[#F5F2EB]"
              @click="restablecerFiltros"
            >
              <RotateCcw class="h-4 w-4 text-[#57534E]" :stroke-width="1.75" aria-hidden="true" />
              <span>Limpiar</span>
            </button>
          </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-[#E7E2D8] pt-3.5">
          <div class="flex flex-wrap gap-1.5">
            <button
              type="button"
              class="rounded-md border px-3 py-1 text-xs font-medium transition"
              :class="
                catalogoStore.filtros.categoria === ''
                  ? 'border-[#1B4332] bg-[#1B4332] text-white'
                  : 'border-[#E7E2D8] bg-[#FAF8F5] text-[#1C1917] hover:bg-[#F5F2EB]'
              "
              @click="seleccionarCategoria('')"
            >
              Todas
            </button>
            <button
              v-for="cat in catalogoStore.categorias"
              :key="cat"
              type="button"
              class="rounded-md border px-3 py-1 text-xs font-medium transition"
              :class="
                catalogoStore.filtros.categoria === cat
                  ? 'border-[#1B4332] bg-[#1B4332] text-white'
                  : 'border-[#E7E2D8] bg-[#FAF8F5] text-[#1C1917] hover:bg-[#F5F2EB]'
              "
              @click="seleccionarCategoria(cat)"
            >
              {{ cat }}
            </button>
          </div>

          <div class="flex flex-wrap items-center gap-4 text-sm text-[#1C1917]">
            <label for="filtro-disponible-venta" class="inline-flex cursor-pointer items-center gap-2">
              <input
                id="filtro-disponible-venta"
                v-model="catalogoStore.filtros.disponible_venta"
                name="disponible_venta"
                type="checkbox"
                class="h-4 w-4 rounded border-[#E7E2D8] accent-[#1B4332]"
                @change="buscar"
              />
              <span>Solo disponibles para venta</span>
            </label>
            <label for="filtro-disponible-sala" class="inline-flex cursor-pointer items-center gap-2">
              <input
                id="filtro-disponible-sala"
                v-model="catalogoStore.filtros.disponible_sala"
                name="disponible_sala"
                type="checkbox"
                class="h-4 w-4 rounded border-[#E7E2D8] accent-[#1B4332]"
                @change="buscar"
              />
              <span>Solo disponibles en sala</span>
            </label>
          </div>
        </div>
      </form>
    </section>

    <div v-if="catalogoStore.cargando" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
      <div
        v-for="n in 6"
        :key="n"
        class="flex h-48 animate-pulse gap-4 rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-4"
      >
        <div class="w-24 shrink-0 rounded-md bg-[#F5F2EB]"></div>
        <div class="flex-1 space-y-2.5 py-1">
          <div class="h-3.5 w-20 rounded bg-[#F5F2EB]"></div>
          <div class="h-5 w-4/5 rounded bg-[#F5F2EB]"></div>
          <div class="h-3.5 w-1/2 rounded bg-[#FAF8F5]"></div>
          <div class="h-10 rounded bg-[#FAF8F5]"></div>
        </div>
      </div>
    </div>

    <div
      v-else-if="catalogoStore.error"
      role="alert"
      class="flex flex-col gap-3 rounded-lg border border-[#FECACA] bg-[#FEF2F2] p-5 text-sm text-[#991B1B] sm:flex-row sm:items-center sm:justify-between"
    >
      <div class="flex items-start gap-2.5">
        <AlertCircle class="mt-0.5 h-5 w-5 shrink-0 text-[#991B1B]" :stroke-width="1.75" aria-hidden="true" />
        <div>
          <p class="font-semibold">No se pudo cargar el catálogo</p>
          <p class="mt-0.5 text-xs text-[#991B1B]/90 sm:text-sm">{{ catalogoStore.error }}</p>
        </div>
      </div>
      <button
        type="button"
        class="inline-flex shrink-0 items-center justify-center gap-1.5 rounded-md border border-[#FECACA] bg-[#FFFFFF] px-3.5 py-2 text-xs font-semibold text-[#991B1B] transition hover:bg-[#FEF2F2]"
        @click="buscar"
      >
        <RotateCcw class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
        <span>Reintentar</span>
      </button>
    </div>

    <div
      v-else-if="catalogoStore.libros.length === 0"
      class="rounded-lg border border-dashed border-[#E7E2D8] bg-[#FFFFFF] p-10 text-center"
    >
      <BookOpen class="mx-auto h-6 w-6 text-[#57534E]" :stroke-width="1.75" aria-hidden="true" />
      <p class="mt-3 font-serif text-lg font-semibold text-[#1C1917]">No se encontraron libros con los filtros seleccionados</p>
      <p class="mt-1 text-sm text-[#57534E]">Prueba con otro término de búsqueda o limpia los filtros activos.</p>
      <button
        type="button"
        class="mt-4 rounded-md bg-[#1B4332] px-4 py-2 text-sm font-semibold text-white transition hover:bg-[#143326]"
        @click="restablecerFiltros"
      >
        Ver todo el catálogo
      </button>
    </div>

    <div v-else class="space-y-3">
      <p class="text-sm text-[#57534E]">
        Mostrando <strong class="font-semibold text-[#1C1917] tabular-nums">{{ catalogoStore.libros.length }}</strong> títulos
      </p>

      <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <article
          v-for="libro in catalogoStore.libros"
          :key="libro.id"
          class="group flex flex-col justify-between rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-4 transition hover:border-[#1B4332]/50 hover:bg-[#FAF8F5]"
        >
          <div class="flex gap-4">
            <RouterLink
              :to="`/libros/${libro.id}`"
              class="relative flex w-24 shrink-0 flex-col justify-between overflow-hidden rounded-md border border-[#E7E2D8] p-2.5 aspect-[2/3]"
              :class="estiloPortadaCategoria(libro.categoria).fondo"
              :aria-label="`Ver detalle de ${libro.titulo}`"
            >
              <span
                class="absolute inset-y-0 left-0 w-1.5"
                :class="estiloPortadaCategoria(libro.categoria).lomo"
                aria-hidden="true"
              ></span>
              <div class="min-w-0 pl-1.5">
                <span
                  class="block truncate text-[9px] font-bold uppercase tracking-wider"
                  :class="estiloPortadaCategoria(libro.categoria).etiqueta"
                >
                  {{ libro.categoria }}
                </span>
                <p class="mt-1.5 line-clamp-4 break-words hyphens-auto font-serif text-[11px] font-semibold leading-tight text-[#1C1917]">
                  {{ libro.titulo }}
                </p>
              </div>
              <p class="truncate pl-1.5 font-serif text-[10px] italic text-[#57534E]">
                {{ libro.autor }}
              </p>
            </RouterLink>

            <div class="flex min-w-0 flex-1 flex-col justify-between">
              <div>
                <div class="flex items-start justify-between gap-2">
                  <span class="truncate text-[11px] font-semibold uppercase tracking-wider text-[#57534E]">
                    {{ libro.categoria }}
                  </span>
                  <span class="shrink-0 text-sm font-bold text-[#1B4332] tabular-nums">
                    {{ formatearBs(libro.precio_venta) }}
                  </span>
                </div>

                <h2 class="mt-1 font-serif text-base font-semibold leading-snug text-[#1C1917]">
                  <RouterLink :to="`/libros/${libro.id}`" class="hover:text-[#1B4332]">
                    {{ libro.titulo }}
                  </RouterLink>
                </h2>
                <p class="mt-0.5 truncate text-xs font-medium text-[#57534E]">{{ libro.autor }}</p>
                <p class="mt-0.5 font-mono text-[11px] text-[#57534E]/80 tabular-nums">ISBN: {{ libro.isbn }}</p>

                <p v-if="libro.descripcion" class="mt-2 line-clamp-2 text-xs leading-relaxed text-[#57534E]">
                  {{ libro.descripcion }}
                </p>
              </div>
            </div>
          </div>

          <div class="mt-4 flex flex-wrap items-center justify-between gap-2 border-t border-[#E7E2D8] pt-3">
            <div class="flex flex-wrap gap-1.5 text-xs">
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
              <span
                class="rounded-md border px-2 py-0.5 font-semibold tabular-nums"
                :class="
                  libro.stock_sala > 0
                    ? 'border-[#FDE68A] bg-[#FEF3C7] text-[#B45309]'
                    : 'border-[#E7E2D8] bg-[#F5F2EB] text-[#57534E]'
                "
              >
                Sala: {{ libro.stock_sala }}
              </span>
            </div>

            <RouterLink
              :to="`/libros/${libro.id}`"
              class="inline-flex items-center gap-1 text-xs font-semibold text-[#1B4332] transition hover:text-[#143326]"
            >
              <span>Ver detalle</span>
              <ArrowRight class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
            </RouterLink>
          </div>
        </article>
      </div>
    </div>
  </div>
</template>
