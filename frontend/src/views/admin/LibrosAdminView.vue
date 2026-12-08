<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { AlertCircle, CheckCircle2, Pencil, Plus, Search, Trash2, X } from 'lucide-vue-next'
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
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#E7E2D8] pb-4">
      <div>
        <h1 class="font-serif text-2xl font-semibold tracking-tight text-[#1C1917] sm:text-3xl">
          Administración de Libros
        </h1>
        <p class="mt-1 text-sm text-[#57534E]">
          Gestión completa de catálogo, precios de venta, <code class="rounded bg-[#F5F2EB] px-1.5 py-0.5 font-mono text-xs text-[#1C1917]">stock_venta</code> y
          <code class="rounded bg-[#F5F2EB] px-1.5 py-0.5 font-mono text-xs text-[#1C1917]">stock_sala</code>.
        </p>
      </div>

      <button
        type="button"
        class="inline-flex items-center gap-1.5 rounded-md bg-[#1B4332] px-4 py-2 text-sm font-semibold text-white transition hover:bg-[#143326]"
        @click="abrirModalCrear"
      >
        <Plus class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
        <span>Nuevo libro</span>
      </button>
    </div>

    <div v-if="errorGeneral" role="alert" class="flex items-center gap-2 rounded-md border border-[#FECACA] bg-[#FEF2F2] px-4 py-3 text-sm text-[#991B1B]">
      <AlertCircle class="h-4 w-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
      <span>{{ errorGeneral }}</span>
    </div>

    <div v-if="mensajeExito" role="status" class="flex items-center gap-2 rounded-md border border-[#BBDEC8] bg-[#EEF6F1] px-4 py-3 text-sm text-[#166534]">
      <CheckCircle2 class="h-4 w-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
      <span>{{ mensajeExito }}</span>
    </div>

    <section role="search" aria-label="Buscar en inventario" class="rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-4">
      <div class="grid gap-3 sm:grid-cols-3">
        <div class="sm:col-span-2">
          <label for="admin-libros-q" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-[#57534E]">
            Buscar en inventario
          </label>
          <div class="relative">
            <Search
              class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-[#57534E]"
              :stroke-width="1.75"
              aria-hidden="true"
            />
            <input
              id="admin-libros-q"
              v-model="busqueda"
              type="search"
              placeholder="Título, autor o ISBN..."
              class="w-full rounded-md border border-[#E7E2D8] bg-[#FFFFFF] py-2 pl-9 pr-3.5 text-sm text-[#1C1917] focus:border-[#1B4332] focus:outline-none"
            />
          </div>
        </div>
        <div>
          <label for="admin-libros-cat" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-[#57534E]">
            Categoría
          </label>
          <select
            id="admin-libros-cat"
            v-model="categoriaFiltro"
            class="w-full rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1C1917] focus:border-[#1B4332] focus:outline-none"
          >
            <option value="">Todas</option>
            <option v-for="cat in categoriasDisponibles" :key="cat" :value="cat">
              {{ cat }}
            </option>
          </select>
        </div>
      </div>
    </section>

    <section class="rounded-lg border border-[#E7E2D8] bg-[#FFFFFF]">
      <div class="flex items-center justify-between border-b border-[#E7E2D8] px-5 py-3.5">
        <h2 id="tabla-admin-libros-titulo" class="font-serif text-lg font-semibold text-[#1C1917]">
          Inventario registrado
        </h2>
        <span class="text-xs font-medium text-[#57534E] tabular-nums">{{ librosFiltrados.length }} títulos</span>
      </div>

      <div tabindex="0" role="region" aria-labelledby="tabla-admin-libros-titulo" class="overflow-x-auto">
        <table class="min-w-full divide-y divide-[#E7E2D8] text-sm">
          <thead class="border-b border-[#E7E2D8] bg-[#FAF8F5] text-left text-xs font-semibold uppercase tracking-wider text-[#57534E]">
            <tr>
              <th scope="col" class="px-4 py-2.5">ISBN</th>
              <th scope="col" class="px-4 py-2.5">Título y Autor</th>
              <th scope="col" class="px-4 py-2.5">Categoría</th>
              <th scope="col" class="px-4 py-2.5 text-right">Precio</th>
              <th scope="col" class="px-4 py-2.5 text-center">Stock Venta</th>
              <th scope="col" class="px-4 py-2.5 text-center">Stock Sala</th>
              <th scope="col" class="px-4 py-2.5 text-right">Acciones</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-[#E7E2D8] bg-[#FFFFFF]">
            <tr v-if="cargando">
              <td colspan="7" class="px-4 py-8 text-center text-[#57534E]">Cargando libros...</td>
            </tr>
            <tr v-else-if="librosFiltrados.length === 0">
              <td colspan="7" class="px-4 py-8 text-center text-[#57534E]">No hay libros para mostrar.</td>
            </tr>
            <tr v-for="libro in librosFiltrados" :key="libro.id" class="transition-colors hover:bg-[#F5F2EB]">
              <td class="whitespace-nowrap px-4 py-2.5 font-mono text-xs text-[#57534E] tabular-nums">{{ libro.isbn }}</td>
              <td class="px-4 py-2.5">
                <p class="font-semibold text-[#1C1917]">{{ libro.titulo }}</p>
                <p class="text-xs text-[#57534E]">{{ libro.autor }}</p>
              </td>
              <td class="whitespace-nowrap px-4 py-2.5 text-xs text-[#57534E]">{{ libro.categoria }}</td>
              <td class="whitespace-nowrap px-4 py-2.5 text-right font-bold text-[#1C1917] tabular-nums">
                {{ formatearBs(libro.precio_venta) }}
              </td>
              <td class="whitespace-nowrap px-4 py-2.5 text-center">
                <span
                  class="rounded-md border px-2 py-0.5 text-xs font-semibold tabular-nums"
                  :class="
                    libro.stock_venta <= 5
                      ? 'border-[#FDE68A] bg-[#FEF3C7] text-[#B45309]'
                      : 'border-[#BBDEC8] bg-[#EEF6F1] text-[#166534]'
                  "
                >
                  {{ libro.stock_venta }}
                </span>
              </td>
              <td class="whitespace-nowrap px-4 py-2.5 text-center">
                <span class="rounded-md border border-[#E7E2D8] bg-[#FAF8F5] px-2 py-0.5 text-xs font-semibold text-[#1C1917] tabular-nums">
                  {{ libro.stock_sala }}
                </span>
              </td>
              <td class="whitespace-nowrap px-4 py-2.5 text-right">
                <div class="inline-flex gap-1.5">
                  <button
                    type="button"
                    class="inline-flex items-center gap-1 rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-2.5 py-1 text-xs font-medium text-[#1C1917] hover:bg-[#F5F2EB]"
                    @click="abrirModalEditar(libro)"
                  >
                    <Pencil class="h-3.5 w-3.5 text-[#57534E]" :stroke-width="1.75" aria-hidden="true" />
                    <span>Editar</span>
                  </button>
                  <button
                    type="button"
                    class="inline-flex items-center gap-1 rounded-md border border-[#FECACA] bg-[#FEF2F2] px-2.5 py-1 text-xs font-medium text-[#991B1B] hover:bg-[#FEE2E2]"
                    @click="abrirConfirmacionEliminar(libro)"
                  >
                    <Trash2 class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
                    <span>Eliminar</span>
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
      class="w-full max-w-xl rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-6 text-[#1C1917]"
    >
      <div class="flex items-center justify-between border-b border-[#E7E2D8] pb-3">
        <h1 id="dialog-libro-titulo" class="font-serif text-xl font-semibold text-[#1C1917]">
          {{ modoEdicion ? 'Editar libro' : 'Registrar nuevo libro' }}
        </h1>
        <button
          type="button"
          class="rounded-md p-1.5 text-[#57534E] hover:bg-[#F5F2EB] hover:text-[#1C1917]"
          aria-label="Cerrar"
          @click="cerrarModalForm"
        >
          <X class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
        </button>
      </div>

      <div v-if="errorModal" role="alert" class="mt-3 rounded-md border border-[#FECACA] bg-[#FEF2F2] px-3 py-2 text-xs text-[#991B1B]">
        {{ errorModal }}
      </div>

      <form class="mt-4 space-y-3.5" @submit.prevent="guardarLibro">
        <div class="grid gap-3 sm:grid-cols-2">
          <div>
            <label for="libro-isbn" class="mb-1 block text-xs font-semibold text-[#1C1917]">ISBN</label>
            <input
              id="libro-isbn"
              v-model="form.isbn"
              type="text"
              maxlength="30"
              required
              autofocus
              class="w-full rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-2 font-mono text-sm text-[#1C1917] focus:border-[#1B4332] focus:outline-none"
            />
          </div>
          <div>
            <label for="libro-categoria" class="mb-1 block text-xs font-semibold text-[#1C1917]">Categoría</label>
            <input
              id="libro-categoria"
              v-model="form.categoria"
              list="categorias-libro-list"
              type="text"
              maxlength="100"
              required
              class="w-full rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1C1917] focus:border-[#1B4332] focus:outline-none"
            />
            <datalist id="categorias-libro-list">
              <option v-for="cat in categoriasDisponibles" :key="cat" :value="cat" />
            </datalist>
          </div>
        </div>

        <div>
          <label for="libro-titulo" class="mb-1 block text-xs font-semibold text-[#1C1917]">Título</label>
          <input
            id="libro-titulo"
            v-model="form.titulo"
            type="text"
            maxlength="200"
            required
            class="w-full rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1C1917] focus:border-[#1B4332] focus:outline-none"
          />
        </div>

        <div>
          <label for="libro-autor" class="mb-1 block text-xs font-semibold text-[#1C1917]">Autor</label>
          <input
            id="libro-autor"
            v-model="form.autor"
            type="text"
            maxlength="150"
            required
            class="w-full rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1C1917] focus:border-[#1B4332] focus:outline-none"
          />
        </div>

        <div>
          <label for="libro-desc" class="mb-1 block text-xs font-semibold text-[#1C1917]">Descripción</label>
          <textarea
            id="libro-desc"
            v-model="form.descripcion"
            rows="3"
            class="w-full rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1C1917] focus:border-[#1B4332] focus:outline-none"
          ></textarea>
        </div>

        <div class="grid gap-3 sm:grid-cols-3">
          <div>
            <label for="libro-precio" class="mb-1 block text-xs font-semibold text-[#1C1917]">Precio venta (Bs)</label>
            <input
              id="libro-precio"
              v-model="form.precio_venta"
              type="number"
              step="0.01"
              min="0"
              required
              class="w-full rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1C1917] tabular-nums focus:border-[#1B4332] focus:outline-none"
            />
          </div>
          <div>
            <label for="libro-stock-venta" class="mb-1 block text-xs font-semibold text-[#1C1917]">Stock venta</label>
            <input
              id="libro-stock-venta"
              v-model="form.stock_venta"
              type="number"
              min="0"
              required
              class="w-full rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1C1917] tabular-nums focus:border-[#1B4332] focus:outline-none"
            />
          </div>
          <div>
            <label for="libro-stock-sala" class="mb-1 block text-xs font-semibold text-[#1C1917]">Stock sala</label>
            <input
              id="libro-stock-sala"
              v-model="form.stock_sala"
              type="number"
              min="0"
              required
              class="w-full rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1C1917] tabular-nums focus:border-[#1B4332] focus:outline-none"
            />
          </div>
        </div>

        <div class="flex justify-end gap-2 border-t border-[#E7E2D8] pt-4">
          <button
            type="button"
            class="rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-4 py-2 text-sm font-medium text-[#1C1917] hover:bg-[#F5F2EB]"
            @click="cerrarModalForm"
          >
            Cancelar
          </button>
          <button
            type="submit"
            :disabled="guardando"
            class="rounded-md bg-[#1B4332] px-4 py-2 text-sm font-semibold text-white hover:bg-[#143326] disabled:opacity-60"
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
      class="w-full max-w-md rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-6 text-[#1C1917]"
    >
      <h1 id="dialog-eliminar-libro-titulo" class="font-serif text-xl font-semibold text-[#1C1917]">
        ¿Eliminar libro?
      </h1>
      <p class="mt-2 text-sm text-[#57534E]">
        Se eliminará <strong class="font-semibold text-[#1C1917]">{{ libroAEliminar?.titulo }}</strong>.
        Si posee ventas o predicciones asociadas, el servidor bloqueará la eliminación.
      </p>
      <div class="mt-5 flex justify-end gap-2">
        <button
          type="button"
          autofocus
          class="rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-4 py-2 text-sm font-medium text-[#1C1917] hover:bg-[#F5F2EB]"
          @click="cerrarModalEliminar"
        >
          Cancelar
        </button>
        <button
          type="button"
          class="rounded-md bg-[#991B1B] px-4 py-2 text-sm font-semibold text-white hover:bg-[#7F1D1D]"
          @click="confirmarEliminar"
        >
          Eliminar
        </button>
      </div>
    </dialog>
  </div>
</template>
