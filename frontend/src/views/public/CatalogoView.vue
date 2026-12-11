<script setup>
import { onMounted } from 'vue'
import { RouterLink } from 'vue-router'
import { AlertCircle, ArrowRight, BookOpen, RotateCcw, Search } from 'lucide-vue-next'
import PortadaLibro from '../../components/PortadaLibro.vue'
import { useCatalogoStore } from '../../stores/catalogoStore'
import { TARIFAS_SALA, formatearBs } from '../../utils/format'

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
    <section class="card-editorial p-6 sm:p-8">
      <div class="flex flex-col justify-between gap-6 lg:flex-row lg:items-center">
        <div class="max-w-2xl space-y-2.5">
          <span class="inline-flex items-center gap-1.5 rounded-md border border-lectura-borde bg-lectura-fondo px-2.5 py-1 text-xs font-semibold text-lectura">
            <BookOpen class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
            <span>Catálogo en tiempo real · Librería y Sala de Lectura</span>
          </span>
          <h1 class="font-serif text-3xl font-semibold tracking-tight text-tinta sm:text-4xl">
            Explora nuestro catálogo de libros
          </h1>
          <p class="max-w-prose text-sm leading-relaxed text-secundario sm:text-base">
            Consulta precios vigentes, ejemplares disponibles para compra en librería y títulos reservados para lectura en sala.
          </p>
        </div>

        <div class="rounded-lg border border-borde bg-papel p-3.5 lg:min-w-[21rem]">
          <p class="mb-2 text-[0.6875rem] font-semibold uppercase tracking-wider text-lectura">
            Tarifas de Sala de Lectura
          </p>
          <div class="grid grid-cols-3 gap-2 text-center">
            <div
              v-for="(info, clave) in TARIFAS_SALA"
              :key="clave"
              class="rounded-md border border-borde bg-superficie px-2.5 py-2"
            >
              <p class="text-[0.6875rem] font-medium text-secundario">{{ info.label }}</p>
              <p class="mt-0.5 text-sm font-bold text-tinta tabular-nums sm:text-base">{{ formatearBs(info.precio) }}</p>
            </div>
          </div>
        </div>
      </div>
    </section>

    <section role="search" aria-label="Búsqueda y filtros del catálogo" class="card-editorial p-4 sm:p-5">
      <form class="space-y-4" @submit.prevent="buscar">
        <div class="grid gap-3 md:grid-cols-12">
          <div class="md:col-span-6">
            <label for="filtro-q" class="label-editorial mb-1.5">
              Buscar libro
            </label>
            <div class="relative">
              <Search
                class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-secundario"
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
                class="input-editorial pl-9"
              />
            </div>
          </div>

          <div class="md:col-span-3">
            <label for="filtro-categoria" class="label-editorial mb-1.5">
              Categoría
            </label>
            <select
              id="filtro-categoria"
              v-model="catalogoStore.filtros.categoria"
              name="categoria"
              class="input-editorial px-3"
            >
              <option value="">Todas las categorías</option>
              <option v-for="cat in catalogoStore.categorias" :key="cat" :value="cat">
                {{ cat }}
              </option>
            </select>
          </div>

          <div class="flex items-end gap-2 md:col-span-3">
            <button type="submit" class="btn-primario flex-1">
              Filtrar
            </button>
            <button
              type="button"
              class="btn-secundario px-3"
              @click="restablecerFiltros"
            >
              <RotateCcw class="h-4 w-4 text-secundario" :stroke-width="1.75" aria-hidden="true" />
              <span>Limpiar</span>
            </button>
          </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-borde pt-3.5">
          <div class="flex flex-wrap gap-1.5">
            <button
              type="button"
              class="rounded-md border px-3 py-1 text-xs font-medium transition-colors"
              :class="
                catalogoStore.filtros.categoria === ''
                  ? 'border-biblioteca bg-biblioteca text-white'
                  : 'border-borde bg-papel text-tinta hover:bg-hover'
              "
              @click="seleccionarCategoria('')"
            >
              Todas
            </button>
            <button
              v-for="cat in catalogoStore.categorias"
              :key="cat"
              type="button"
              class="rounded-md border px-3 py-1 text-xs font-medium transition-colors"
              :class="
                catalogoStore.filtros.categoria === cat
                  ? 'border-biblioteca bg-biblioteca text-white'
                  : 'border-borde bg-papel text-tinta hover:bg-hover'
              "
              @click="seleccionarCategoria(cat)"
            >
              {{ cat }}
            </button>
          </div>

          <div class="flex flex-wrap items-center gap-4 text-sm text-tinta">
            <label for="filtro-disponible-venta" class="inline-flex cursor-pointer items-center gap-2">
              <input
                id="filtro-disponible-venta"
                v-model="catalogoStore.filtros.disponible_venta"
                name="disponible_venta"
                type="checkbox"
                class="h-4 w-4 rounded border-borde"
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
                class="h-4 w-4 rounded border-borde"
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
        class="card-editorial flex h-48 animate-pulse gap-4 p-4"
      >
        <div class="w-24 shrink-0 rounded-md bg-hover"></div>
        <div class="flex-1 space-y-2.5 py-1">
          <div class="h-3.5 w-20 rounded bg-hover"></div>
          <div class="h-5 w-4/5 rounded bg-hover"></div>
          <div class="h-3.5 w-1/2 rounded bg-papel"></div>
          <div class="h-10 rounded bg-papel"></div>
        </div>
      </div>
    </div>

    <div
      v-else-if="catalogoStore.error"
      role="alert"
      class="flex flex-col gap-3 rounded-lg border border-alerta-borde bg-alerta-fondo p-5 text-sm text-alerta sm:flex-row sm:items-center sm:justify-between"
    >
      <div class="flex items-start gap-2.5">
        <AlertCircle class="mt-0.5 h-5 w-5 shrink-0 text-alerta" :stroke-width="1.75" aria-hidden="true" />
        <div>
          <p class="font-semibold">No se pudo cargar el catálogo</p>
          <p class="mt-0.5 text-xs text-alerta/90 sm:text-sm">{{ catalogoStore.error }}</p>
        </div>
      </div>
      <button
        type="button"
        class="inline-flex shrink-0 items-center justify-center gap-1.5 rounded-md border border-alerta-borde bg-superficie px-3.5 py-2 text-xs font-semibold text-alerta transition hover:bg-alerta-fondo"
        @click="buscar"
      >
        <RotateCcw class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
        <span>Reintentar</span>
      </button>
    </div>

    <div
      v-else-if="catalogoStore.libros.length === 0"
      class="rounded-lg border border-dashed border-borde bg-superficie p-10 text-center"
    >
      <BookOpen class="mx-auto h-6 w-6 text-secundario" :stroke-width="1.75" aria-hidden="true" />
      <p class="mt-3 font-serif text-lg font-semibold text-tinta">No se encontraron libros con los filtros seleccionados</p>
      <p class="mt-1 text-sm text-secundario">Prueba con otro término de búsqueda o limpia los filtros activos.</p>
      <button
        type="button"
        class="btn-primario mt-4"
        @click="restablecerFiltros"
      >
        Ver todo el catálogo
      </button>
    </div>

    <div v-else class="space-y-3">
      <p class="text-sm text-secundario">
        Mostrando <strong class="font-semibold text-tinta tabular-nums">{{ catalogoStore.libros.length }}</strong> títulos
      </p>

      <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <article
          v-for="libro in catalogoStore.libros"
          :key="libro.id"
          class="card-editorial-interactiva group flex flex-col justify-between p-4 hover:bg-papel/50"
        >
          <div class="flex gap-4">
            <RouterLink
              :to="`/libros/${libro.id}`"
              class="shrink-0 rounded-md"
              :aria-label="`Ver detalle de ${libro.titulo}`"
            >
              <PortadaLibro
                :titulo="libro.titulo"
                :autor="libro.autor"
                :categoria="libro.categoria"
              />
            </RouterLink>

            <div class="flex min-w-0 flex-1 flex-col justify-between">
              <div>
                <div class="flex items-start justify-between gap-2">
                  <span class="truncate text-[0.6875rem] font-semibold uppercase tracking-wider text-secundario">
                    {{ libro.categoria }}
                  </span>
                  <span class="shrink-0 text-sm font-bold text-biblioteca tabular-nums">
                    {{ formatearBs(libro.precio_venta) }}
                  </span>
                </div>

                <h2 class="mt-1 font-serif text-base font-semibold leading-snug text-tinta">
                  <RouterLink :to="`/libros/${libro.id}`" class="transition-colors hover:text-biblioteca">
                    {{ libro.titulo }}
                  </RouterLink>
                </h2>
                <p class="mt-0.5 truncate text-xs font-medium text-secundario">{{ libro.autor }}</p>
                <p class="mt-0.5 font-mono text-[0.6875rem] text-secundario/85 tabular-nums">ISBN: {{ libro.isbn }}</p>

                <p v-if="libro.descripcion" class="mt-2 line-clamp-2 text-xs leading-relaxed text-secundario">
                  {{ libro.descripcion }}
                </p>
              </div>
            </div>
          </div>

          <div class="mt-4 flex flex-wrap items-center justify-between gap-2 border-t border-borde pt-3">
            <div class="flex flex-wrap gap-1.5 text-xs">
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
              <span
                class="rounded-md border px-2 py-0.5 font-semibold tabular-nums"
                :class="
                  libro.stock_sala > 0
                    ? 'border-lectura-borde bg-lectura-fondo text-lectura'
                    : 'border-borde bg-hover text-secundario'
                "
              >
                Sala: {{ libro.stock_sala }}
              </span>
            </div>

            <RouterLink
              :to="`/libros/${libro.id}`"
              class="inline-flex items-center gap-1 text-xs font-semibold text-biblioteca transition hover:text-biblioteca-hover"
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
