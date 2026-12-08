<script setup>
import { onMounted, ref, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import { useAuthStore } from '../../stores/authStore'
import { useCatalogoStore } from '../../stores/catalogoStore'
import { extraerMensajeError } from '../../services/api'
import { formatearBs } from '../../utils/format'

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
        class="inline-flex items-center gap-1.5 text-sm font-medium text-indigo-600 hover:text-indigo-800"
      >
        &larr; Volver al catálogo
      </RouterLink>
    </div>

    <div v-if="cargando" class="h-64 animate-pulse rounded-2xl border border-slate-200 bg-white p-6"></div>

    <div v-else-if="error" role="alert" class="rounded-2xl border border-rose-200 bg-rose-50 p-6 text-rose-800">
      <h1 class="text-lg font-bold">Libro no disponible</h1>
      <p class="mt-1 text-sm">{{ error }}</p>
    </div>

    <article v-else-if="libro" class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
      <div class="border-b border-slate-100 bg-slate-50/70 px-6 py-5 sm:px-8">
        <div class="flex flex-wrap items-center justify-between gap-3">
          <span class="rounded-full bg-indigo-100 px-3 py-1 text-xs font-semibold text-indigo-800">
            {{ libro.categoria }}
          </span>
          <span class="text-xs font-medium text-slate-500">ISBN: {{ libro.isbn }}</span>
        </div>

        <h1 class="mt-3 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">
          {{ libro.titulo }}
        </h1>
        <p class="mt-1 text-base font-medium text-slate-600">{{ libro.autor }}</p>
      </div>

      <div class="grid gap-6 p-6 sm:p-8 md:grid-cols-3">
        <div class="space-y-4 md:col-span-2">
          <div>
            <h2 class="text-xs font-semibold uppercase tracking-wide text-slate-500">Descripción</h2>
            <p class="mt-2 whitespace-pre-line text-sm leading-relaxed text-slate-700">
              {{ libro.descripcion || 'Sin descripción registrada para este título.' }}
            </p>
          </div>

          <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 text-xs leading-relaxed text-slate-600">
            <p class="font-semibold text-slate-800">Modalidades de acceso</p>
            <p class="mt-1">
              Los ejemplares de <strong>venta directa</strong> se adquieren presencialmente en caja. Los ejemplares de
              <strong>sala de lectura</strong> permanecen reservados en biblioteca y pueden consultarse adquiriendo un pase
              por hora (Bs 10.00), por día (Bs 35.00) o mensual (Bs 200.00).
            </p>
          </div>
        </div>

        <aside class="space-y-4">
          <div class="rounded-2xl border border-indigo-100 bg-indigo-50/60 p-5">
            <p class="text-xs font-semibold uppercase tracking-wide text-indigo-700">Precio de venta</p>
            <p class="mt-1 text-3xl font-bold text-slate-900">{{ formatearBs(libro.precio_venta) }}</p>
          </div>

          <div class="space-y-2.5 rounded-2xl border border-slate-200 p-4">
            <div class="flex items-center justify-between text-sm">
              <span class="font-medium text-slate-700">Stock para venta</span>
              <span
                class="rounded-full px-2.5 py-0.5 text-xs font-bold"
                :class="libro.stock_venta > 0 ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800'"
              >
                {{ libro.stock_venta > 0 ? `${libro.stock_venta} unid.` : 'Agotado' }}
              </span>
            </div>

            <div class="flex items-center justify-between text-sm">
              <span class="font-medium text-slate-700">Ejemplares en sala</span>
              <span
                class="rounded-full px-2.5 py-0.5 text-xs font-bold"
                :class="libro.stock_sala > 0 ? 'bg-sky-100 text-sky-800' : 'bg-slate-100 text-slate-500'"
              >
                {{ libro.stock_sala > 0 ? `${libro.stock_sala} disp.` : 'No disp.' }}
              </span>
            </div>
          </div>

          <div v-if="authStore.esPersonalOperativo" class="space-y-2">
            <RouterLink
              to="/pos"
              class="block w-full rounded-xl bg-indigo-600 px-4 py-2.5 text-center text-sm font-semibold text-white transition hover:bg-indigo-700"
            >
              Vender en POS
            </RouterLink>
            <RouterLink
              v-if="authStore.esGerente"
              to="/admin/libros"
              class="block w-full rounded-xl border border-slate-300 bg-white px-4 py-2 text-center text-sm font-semibold text-slate-700 transition hover:bg-slate-50"
            >
              Gestionar inventario
            </RouterLink>
          </div>
        </aside>
      </div>
    </article>
  </div>
</template>
