<script setup>
import { onMounted } from 'vue'
import { RouterLink } from 'vue-router'
import { useCatalogoStore } from '../../stores/catalogoStore'
import { formatearBs } from '../../utils/format'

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
    <section class="rounded-2xl border border-indigo-100 bg-gradient-to-br from-indigo-600 via-indigo-700 to-slate-900 p-6 text-white shadow-sm sm:p-8">
      <div class="flex flex-col justify-between gap-6 lg:flex-row lg:items-center">
        <div class="max-w-2xl space-y-2">
          <span class="inline-flex items-center rounded-full bg-white/15 px-3 py-1 text-xs font-semibold text-indigo-100">
            Catálogo en tiempo real · Librería y Sala de Lectura
          </span>
          <h1 class="text-2xl font-bold tracking-tight sm:text-3xl">
            Explora nuestro catálogo de libros
          </h1>
          <p class="text-sm text-indigo-100 sm:text-base">
            Consulta precios vigentes, ejemplares disponibles para compra en librería y libros reservados para lectura en sala.
          </p>
        </div>

        <div class="grid grid-cols-3 gap-2 rounded-xl bg-white/10 p-3 text-center backdrop-blur-sm sm:gap-3">
          <div class="rounded-lg bg-white/10 px-3 py-2">
            <p class="text-[11px] font-medium text-indigo-100">Pase por hora</p>
            <p class="text-sm font-bold sm:text-base">Bs 10.00</p>
          </div>
          <div class="rounded-lg bg-white/10 px-3 py-2">
            <p class="text-[11px] font-medium text-indigo-100">Pase por día</p>
            <p class="text-sm font-bold sm:text-base">Bs 35.00</p>
          </div>
          <div class="rounded-lg bg-white/10 px-3 py-2">
            <p class="text-[11px] font-medium text-indigo-100">Mensual</p>
            <p class="text-sm font-bold sm:text-base">Bs 200.00</p>
          </div>
        </div>
      </div>
    </section>

    <search class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
      <form class="space-y-4" @submit.prevent="buscar">
        <div class="grid gap-3 md:grid-cols-12">
          <div class="md:col-span-6">
            <label for="filtro-q" class="mb-1 block text-xs font-semibold uppercase tracking-wide text-slate-500">
              Buscar libro
            </label>
            <input
              id="filtro-q"
              v-model="catalogoStore.filtros.q"
              type="search"
              enterkeyhint="search"
              placeholder="Título, autor, ISBN o tema..."
              class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-200"
            />
          </div>

          <div class="md:col-span-3">
            <label for="filtro-categoria" class="mb-1 block text-xs font-semibold uppercase tracking-wide text-slate-500">
              Categoría
            </label>
            <select
              id="filtro-categoria"
              v-model="catalogoStore.filtros.categoria"
              class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-200"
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
              class="flex-1 rounded-xl bg-indigo-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-indigo-700"
            >
              Filtrar
            </button>
            <button
              type="button"
              class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50"
              @click="restablecerFiltros"
            >
              Limpiar
            </button>
          </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-3">
          <div class="flex flex-wrap gap-2">
            <button
              type="button"
              class="rounded-full px-3 py-1 text-xs font-medium transition"
              :class="
                catalogoStore.filtros.categoria === ''
                  ? 'bg-indigo-600 text-white'
                  : 'bg-slate-100 text-slate-700 hover:bg-slate-200'
              "
              @click="seleccionarCategoria('')"
            >
              Todas
            </button>
            <button
              v-for="cat in catalogoStore.categorias"
              :key="cat"
              type="button"
              class="rounded-full px-3 py-1 text-xs font-medium transition"
              :class="
                catalogoStore.filtros.categoria === cat
                  ? 'bg-indigo-600 text-white'
                  : 'bg-slate-100 text-slate-700 hover:bg-slate-200'
              "
              @click="seleccionarCategoria(cat)"
            >
              {{ cat }}
            </button>
          </div>

          <div class="flex flex-wrap items-center gap-4 text-sm text-slate-700">
            <label class="inline-flex cursor-pointer items-center gap-2">
              <input
                v-model="catalogoStore.filtros.disponible_venta"
                type="checkbox"
                class="h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                @change="buscar"
              />
              <span>Solo disponibles para venta</span>
            </label>
            <label class="inline-flex cursor-pointer items-center gap-2">
              <input
                v-model="catalogoStore.filtros.disponible_sala"
                type="checkbox"
                class="h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                @change="buscar"
              />
              <span>Solo disponibles en sala</span>
            </label>
          </div>
        </div>
      </form>
    </search>

    <div v-if="catalogoStore.error" role="alert" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
      {{ catalogoStore.error }}
    </div>

    <div v-if="catalogoStore.cargando" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
      <div
        v-for="n in 6"
        :key="n"
        class="h-52 animate-pulse rounded-2xl border border-slate-200 bg-white p-5"
      >
        <div class="h-4 w-24 rounded bg-slate-200"></div>
        <div class="mt-3 h-5 w-3/4 rounded bg-slate-200"></div>
        <div class="mt-2 h-4 w-1/2 rounded bg-slate-100"></div>
        <div class="mt-6 h-12 rounded bg-slate-100"></div>
      </div>
    </div>

    <div
      v-else-if="catalogoStore.libros.length === 0"
      class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center"
    >
      <p class="text-base font-semibold text-slate-800">No se encontraron libros con los filtros seleccionados</p>
      <p class="mt-1 text-sm text-slate-500">Prueba con otro término de búsqueda o limpia los filtros activos.</p>
      <button
        type="button"
        class="mt-4 rounded-xl bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700"
        @click="restablecerFiltros"
      >
        Ver todo el catálogo
      </button>
    </div>

    <div v-else class="space-y-3">
      <p class="text-sm text-slate-600">
        Mostrando <strong class="font-semibold text-slate-900">{{ catalogoStore.libros.length }}</strong> títulos
      </p>

      <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <article
          v-for="libro in catalogoStore.libros"
          :key="libro.id"
          class="flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition hover:border-indigo-200 hover:shadow-md"
        >
          <div>
            <div class="flex items-start justify-between gap-2">
              <span class="inline-flex rounded-full bg-indigo-50 px-2.5 py-0.5 text-xs font-semibold text-indigo-700">
                {{ libro.categoria }}
              </span>
              <span class="text-base font-bold text-slate-900">
                {{ formatearBs(libro.precio_venta) }}
              </span>
            </div>

            <h2 class="mt-3 text-base font-bold leading-snug text-slate-900">
              <RouterLink :to="`/libros/${libro.id}`" class="hover:text-indigo-700">
                {{ libro.titulo }}
              </RouterLink>
            </h2>
            <p class="mt-1 text-sm font-medium text-slate-600">{{ libro.autor }}</p>
            <p class="mt-0.5 text-xs text-slate-400">ISBN: {{ libro.isbn }}</p>

            <p v-if="libro.descripcion" class="mt-3 line-clamp-2 text-xs leading-relaxed text-slate-600">
              {{ libro.descripcion }}
            </p>
          </div>

          <div class="mt-4 border-t border-slate-100 pt-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <div class="flex flex-wrap gap-1.5 text-xs">
                <span
                  class="rounded-full px-2.5 py-0.5 font-semibold"
                  :class="libro.stock_venta > 0 ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700'"
                >
                  Venta: {{ libro.stock_venta }}
                </span>
                <span
                  class="rounded-full px-2.5 py-0.5 font-semibold"
                  :class="libro.stock_sala > 0 ? 'bg-sky-50 text-sky-700' : 'bg-slate-100 text-slate-500'"
                >
                  Sala: {{ libro.stock_sala }}
                </span>
              </div>

              <RouterLink
                :to="`/libros/${libro.id}`"
                class="text-xs font-semibold text-indigo-600 hover:text-indigo-800"
              >
                Ver detalle &rarr;
              </RouterLink>
            </div>
          </div>
        </article>
      </div>
    </div>
  </div>
</template>
