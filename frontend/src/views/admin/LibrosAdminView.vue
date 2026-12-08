<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import api, { extraerMensajeError } from '../../services/api'
import { formatearBs } from '../../utils/format'

const libros = ref([])
const cargando = ref(false)
const busqueda = ref('')
const categoriaFiltro = ref('')

const errorGeneral = ref('')
const mensajeExito = ref('')

const dialogFormRef = ref(null)
const dialogEliminarRef = ref(null)
const modoEdicion = ref(false)
const libroEditandoId = ref(null)
const libroAEliminar = ref(null)
const guardando = ref(false)
const errorModal = ref('')

const categoriasBase = [
  'Programación',
  'Literatura',
  'Ciencia y Tecnología',
  'Historia y Filosofía',
  'Negocios y Economía',
]

const form = reactive({
  isbn: '',
  titulo: '',
  autor: '',
  categoria: 'Programación',
  descripcion: '',
  precio_venta: '0.00',
  stock_venta: 0,
  stock_sala: 0,
})

const categoriasDisponibles = computed(() => {
  const set = new Set(categoriasBase)
  for (const l of libros.value) {
    if (l.categoria) set.add(l.categoria)
  }
  return Array.from(set)
})

const librosFiltrados = computed(() => {
  const q = busqueda.value.trim().toLowerCase()
  return libros.value.filter((libro) => {
    if (categoriaFiltro.value && libro.categoria !== categoriaFiltro.value) return false
    if (!q) return true
    return (
      libro.titulo.toLowerCase().includes(q) ||
      libro.autor.toLowerCase().includes(q) ||
      libro.isbn.toLowerCase().includes(q)
    )
  })
})

async function cargarLibros() {
  cargando.value = true
  errorGeneral.value = ''
  try {
    const { data } = await api.get('/libros')
    libros.value = Array.isArray(data) ? data : []
  } catch (err) {
    errorGeneral.value = extraerMensajeError(err, 'No se pudo cargar el inventario de libros.')
  } finally {
    cargando.value = false
  }
}

function abrirModalCrear() {
  modoEdicion.value = false
  libroEditandoId.value = null
  errorModal.value = ''
  form.isbn = ''
  form.titulo = ''
  form.autor = ''
  form.categoria = 'Programación'
  form.descripcion = ''
  form.precio_venta = '0.00'
  form.stock_venta = 0
  form.stock_sala = 0
  dialogFormRef.value?.showModal()
}

function abrirModalEditar(libro) {
  modoEdicion.value = true
  libroEditandoId.value = libro.id
  errorModal.value = ''
  form.isbn = libro.isbn
  form.titulo = libro.titulo
  form.autor = libro.autor
  form.categoria = libro.categoria
  form.descripcion = libro.descripcion || ''
  form.precio_venta = String(libro.precio_venta)
  form.stock_venta = Number(libro.stock_venta)
  form.stock_sala = Number(libro.stock_sala)
  dialogFormRef.value?.showModal()
}

function cerrarModalForm() {
  dialogFormRef.value?.close()
}

async function guardarLibro() {
  errorModal.value = ''
  mensajeExito.value = ''
  guardando.value = true

  const payload = {
    isbn: form.isbn.trim(),
    titulo: form.titulo.trim(),
    autor: form.autor.trim(),
    categoria: form.categoria.trim(),
    descripcion: form.descripcion.trim() || null,
    precio_venta: Number(form.precio_venta),
    stock_venta: Number(form.stock_venta),
    stock_sala: Number(form.stock_sala),
  }

  try {
    if (modoEdicion.value && libroEditandoId.value) {
      await api.put(`/libros/${libroEditandoId.value}`, payload)
      mensajeExito.value = `Libro "${payload.titulo}" actualizado correctamente.`
    } else {
      await api.post('/libros', payload)
      mensajeExito.value = `Libro "${payload.titulo}" creado correctamente.`
    }
    cerrarModalForm()
    await cargarLibros()
  } catch (err) {
    errorModal.value = extraerMensajeError(err, 'No se pudo guardar el libro.')
  } finally {
    guardando.value = false
  }
}

function abrirConfirmacionEliminar(libro) {
  libroAEliminar.value = libro
  errorGeneral.value = ''
  dialogEliminarRef.value?.showModal()
}

function cerrarModalEliminar() {
  dialogEliminarRef.value?.close()
  libroAEliminar.value = null
}

async function confirmarEliminar() {
  if (!libroAEliminar.value) return
  const objetivo = libroAEliminar.value
  cerrarModalEliminar()
  errorGeneral.value = ''
  mensajeExito.value = ''

  try {
    await api.delete(`/libros/${objetivo.id}`)
    mensajeExito.value = `Libro "${objetivo.titulo}" eliminado.`
    await cargarLibros()
  } catch (err) {
    errorGeneral.value = extraerMensajeError(err, 'No se pudo eliminar el libro.')
  }
}

onMounted(() => {
  cargarLibros()
})
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Administración de Libros</h1>
        <p class="text-sm text-slate-600">
          Gestión completa de catálogo, precios de venta, <code class="rounded bg-slate-100 px-1 text-xs">stock_venta</code> y
          <code class="rounded bg-slate-100 px-1 text-xs">stock_sala</code>.
        </p>
      </div>

      <button
        type="button"
        class="rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-700"
        @click="abrirModalCrear"
      >
        + Nuevo libro
      </button>
    </div>

    <div v-if="errorGeneral" role="alert" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
      {{ errorGeneral }}
    </div>

    <div v-if="mensajeExito" role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
      {{ mensajeExito }}
    </div>

    <search class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
      <div class="grid gap-3 sm:grid-cols-3">
        <div class="sm:col-span-2">
          <label for="admin-libros-q" class="mb-1 block text-xs font-semibold uppercase tracking-wide text-slate-500">
            Buscar en inventario
          </label>
          <input
            id="admin-libros-q"
            v-model="busqueda"
            type="search"
            placeholder="Título, autor o ISBN..."
            class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none"
          />
        </div>
        <div>
          <label for="admin-libros-cat" class="mb-1 block text-xs font-semibold uppercase tracking-wide text-slate-500">
            Categoría
          </label>
          <select
            id="admin-libros-cat"
            v-model="categoriaFiltro"
            class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none"
          >
            <option value="">Todas</option>
            <option v-for="cat in categoriasDisponibles" :key="cat" :value="cat">
              {{ cat }}
            </option>
          </select>
        </div>
      </div>
    </search>

    <section class="rounded-2xl border border-slate-200 bg-white shadow-sm">
      <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
        <h2 id="tabla-admin-libros-titulo" class="text-base font-bold text-slate-900">
          Inventario registrado
        </h2>
        <span class="text-xs text-slate-500">{{ librosFiltrados.length }} títulos</span>
      </div>

      <div tabindex="0" role="region" aria-labelledby="tabla-admin-libros-titulo" class="overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
          <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
            <tr>
              <th class="px-4 py-3">ISBN</th>
              <th class="px-4 py-3">Título y Autor</th>
              <th class="px-4 py-3">Categoría</th>
              <th class="px-4 py-3 text-right">Precio</th>
              <th class="px-4 py-3 text-center">Stock Venta</th>
              <th class="px-4 py-3 text-center">Stock Sala</th>
              <th class="px-4 py-3 text-right">Acciones</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 bg-white">
            <tr v-if="cargando">
              <td colspan="7" class="px-4 py-8 text-center text-slate-500">Cargando libros...</td>
            </tr>
            <tr v-else-if="librosFiltrados.length === 0">
              <td colspan="7" class="px-4 py-8 text-center text-slate-500">No hay libros para mostrar.</td>
            </tr>
            <tr v-for="libro in librosFiltrados" :key="libro.id" class="hover:bg-slate-50/70">
              <td class="whitespace-nowrap px-4 py-3 font-mono text-xs text-slate-600">{{ libro.isbn }}</td>
              <td class="px-4 py-3">
                <p class="font-semibold text-slate-900">{{ libro.titulo }}</p>
                <p class="text-xs text-slate-500">{{ libro.autor }}</p>
              </td>
              <td class="whitespace-nowrap px-4 py-3 text-xs text-slate-700">{{ libro.categoria }}</td>
              <td class="whitespace-nowrap px-4 py-3 text-right font-bold text-slate-900">
                {{ formatearBs(libro.precio_venta) }}
              </td>
              <td class="whitespace-nowrap px-4 py-3 text-center">
                <span
                  class="rounded-full px-2.5 py-0.5 text-xs font-bold"
                  :class="
                    libro.stock_venta <= 5
                      ? 'bg-amber-100 text-amber-800'
                      : 'bg-emerald-100 text-emerald-800'
                  "
                >
                  {{ libro.stock_venta }}
                </span>
              </td>
              <td class="whitespace-nowrap px-4 py-3 text-center">
                <span class="rounded-full bg-sky-100 px-2.5 py-0.5 text-xs font-bold text-sky-800">
                  {{ libro.stock_sala }}
                </span>
              </td>
              <td class="whitespace-nowrap px-4 py-3 text-right">
                <div class="inline-flex gap-1.5">
                  <button
                    type="button"
                    class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    @click="abrirModalEditar(libro)"
                  >
                    Editar
                  </button>
                  <button
                    type="button"
                    class="rounded-lg border border-rose-200 bg-rose-50 px-2.5 py-1 text-xs font-medium text-rose-700 hover:bg-rose-100"
                    @click="abrirConfirmacionEliminar(libro)"
                  >
                    Eliminar
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <!-- Modal Crear / Editar Libro -->
    <dialog
      ref="dialogFormRef"
      aria-labelledby="dialog-libro-titulo"
      class="w-full max-w-xl rounded-2xl border border-slate-200 p-6 shadow-2xl"
    >
      <div class="flex items-center justify-between border-b border-slate-100 pb-3">
        <h1 id="dialog-libro-titulo" class="text-lg font-bold text-slate-900">
          {{ modoEdicion ? 'Editar libro' : 'Registrar nuevo libro' }}
        </h1>
        <button
          type="button"
          class="rounded-lg p-1 text-slate-500 hover:bg-slate-100"
          aria-label="Cerrar"
          @click="cerrarModalForm"
        >
          &times;
        </button>
      </div>

      <div v-if="errorModal" role="alert" class="mt-3 rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-800">
        {{ errorModal }}
      </div>

      <form class="mt-4 space-y-3.5" @submit.prevent="guardarLibro">
        <div class="grid gap-3 sm:grid-cols-2">
          <div>
            <label for="libro-isbn" class="mb-1 block text-xs font-semibold text-slate-700">ISBN</label>
            <input
              id="libro-isbn"
              v-model="form.isbn"
              type="text"
              maxlength="30"
              required
              autofocus
              class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none"
            />
          </div>
          <div>
            <label for="libro-categoria" class="mb-1 block text-xs font-semibold text-slate-700">Categoría</label>
            <input
              id="libro-categoria"
              v-model="form.categoria"
              list="categorias-libro-list"
              type="text"
              maxlength="100"
              required
              class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none"
            />
            <datalist id="categorias-libro-list">
              <option v-for="cat in categoriasDisponibles" :key="cat" :value="cat" />
            </datalist>
          </div>
        </div>

        <div>
          <label for="libro-titulo" class="mb-1 block text-xs font-semibold text-slate-700">Título</label>
          <input
            id="libro-titulo"
            v-model="form.titulo"
            type="text"
            maxlength="200"
            required
            class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none"
          />
        </div>

        <div>
          <label for="libro-autor" class="mb-1 block text-xs font-semibold text-slate-700">Autor</label>
          <input
            id="libro-autor"
            v-model="form.autor"
            type="text"
            maxlength="150"
            required
            class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none"
          />
        </div>

        <div>
          <label for="libro-desc" class="mb-1 block text-xs font-semibold text-slate-700">Descripción</label>
          <textarea
            id="libro-desc"
            v-model="form.descripcion"
            rows="3"
            class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none"
          ></textarea>
        </div>

        <div class="grid gap-3 sm:grid-cols-3">
          <div>
            <label for="libro-precio" class="mb-1 block text-xs font-semibold text-slate-700">Precio venta (Bs)</label>
            <input
              id="libro-precio"
              v-model="form.precio_venta"
              type="number"
              step="0.01"
              min="0"
              required
              class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none"
            />
          </div>
          <div>
            <label for="libro-stock-venta" class="mb-1 block text-xs font-semibold text-slate-700">Stock venta</label>
            <input
              id="libro-stock-venta"
              v-model="form.stock_venta"
              type="number"
              min="0"
              required
              class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none"
            />
          </div>
          <div>
            <label for="libro-stock-sala" class="mb-1 block text-xs font-semibold text-slate-700">Stock sala</label>
            <input
              id="libro-stock-sala"
              v-model="form.stock_sala"
              type="number"
              min="0"
              required
              class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none"
            />
          </div>
        </div>

        <div class="flex justify-end gap-2 border-t border-slate-100 pt-4">
          <button
            type="button"
            class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
            @click="cerrarModalForm"
          >
            Cancelar
          </button>
          <button
            type="submit"
            :disabled="guardando"
            class="rounded-xl bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700 disabled:opacity-60"
          >
            {{ guardando ? 'Guardando...' : modoEdicion ? 'Guardar cambios' : 'Crear libro' }}
          </button>
        </div>
      </form>
    </dialog>

    <!-- Modal Confirmar Eliminación -->
    <dialog
      ref="dialogEliminarRef"
      aria-labelledby="dialog-eliminar-libro-titulo"
      class="w-full max-w-md rounded-2xl border border-slate-200 p-6 shadow-2xl"
    >
      <h1 id="dialog-eliminar-libro-titulo" class="text-lg font-bold text-slate-900">
        ¿Eliminar libro?
      </h1>
      <p class="mt-2 text-sm text-slate-600">
        Se eliminará <strong class="font-semibold text-slate-900">{{ libroAEliminar?.titulo }}</strong>.
        Si posee ventas o predicciones asociadas, el servidor bloqueará la eliminación.
      </p>
      <div class="mt-5 flex justify-end gap-2">
        <button
          type="button"
          autofocus
          class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
          @click="cerrarModalEliminar"
        >
          Cancelar
        </button>
        <button
          type="button"
          class="rounded-xl bg-rose-600 px-4 py-2 text-sm font-semibold text-white hover:bg-rose-700"
          @click="confirmarEliminar"
        >
          Eliminar
        </button>
      </div>
    </dialog>
  </div>
</template>
