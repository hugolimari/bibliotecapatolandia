<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import {
  AlertCircle,
  CalendarClock,
  CheckCircle2,
  Pencil,
  Plus,
  Trash2,
  Users,
  X,
} from 'lucide-vue-next'
import api, { extraerMensajeError } from '../../services/api'
import { etiquetaRol, fechaHoyLocal, formatearFecha, normalizarHoraHM } from '../../utils/format'

const route = useRoute()
const router = useRouter()

const tabActiva = ref(route.meta.tabInicial === 'turnos' ? 'turnos' : 'usuarios')

watch(
  () => route.path,
  (nuevoPath) => {
    if (nuevoPath === '/admin/turnos') {
      tabActiva.value = 'turnos'
    } else if (nuevoPath === '/admin/usuarios') {
      tabActiva.value = 'usuarios'
    }
  },
)

function cambiarTab(tab) {
  tabActiva.value = tab
  router.replace(tab === 'turnos' ? '/admin/turnos' : '/admin/usuarios')
}

const errorGeneral = ref('')
const mensajeExito = ref('')

// Usuarios
const usuarios = ref([])
const todosUsuarios = ref([])
const cargandoUsuarios = ref(false)
const filtroRol = ref('')
const dialogUsuarioRef = ref(null)
const modoEditarUsuario = ref(false)
const usuarioEditandoId = ref(null)
const guardandoUsuario = ref(false)
const errorModalUsuario = ref('')

const dialogConfirmarEliminarRef = ref(null)
const objetivoEliminar = ref(null)

const formUsuario = reactive({
  nombre: '',
  email: '',
  password: '',
  rol: 'cajero',
  cargo: '',
  activo: true,
})

const empleadosOperativos = computed(() =>
  todosUsuarios.value.filter((u) => u.rol === 'gerente' || u.rol === 'cajero'),
)

async function cargarUsuarios() {
  cargandoUsuarios.value = true
  try {
    const params = {}
    if (filtroRol.value) params.rol = filtroRol.value
    const { data } = await api.get('/usuarios', { params })
    const lista = Array.isArray(data) ? data : []
    usuarios.value = lista
    if (!filtroRol.value) {
      todosUsuarios.value = lista
    }
  } catch (err) {
    errorGeneral.value = extraerMensajeError(err, 'No se pudo cargar la lista de usuarios.')
  } finally {
    cargandoUsuarios.value = false
  }
}

async function cargarCatalogoEmpleados() {
  try {
    const { data } = await api.get('/usuarios')
    todosUsuarios.value = Array.isArray(data) ? data : []
  } catch {
    // El error principal se reporta en cargarUsuarios si falla el módulo.
  }
}

function abrirModalUsuarioCrear() {
  modoEditarUsuario.value = false
  usuarioEditandoId.value = null
  errorModalUsuario.value = ''
  formUsuario.nombre = ''
  formUsuario.email = ''
  formUsuario.password = ''
  formUsuario.rol = 'cajero'
  formUsuario.cargo = ''
  formUsuario.activo = true
  dialogUsuarioRef.value?.showModal()
}

function abrirModalUsuarioEditar(usuario) {
  modoEditarUsuario.value = true
  usuarioEditandoId.value = usuario.id
  errorModalUsuario.value = ''
  formUsuario.nombre = usuario.nombre
  formUsuario.email = usuario.email
  formUsuario.password = ''
  formUsuario.rol = usuario.rol
  formUsuario.cargo = usuario.cargo || ''
  formUsuario.activo = Boolean(usuario.activo)
  dialogUsuarioRef.value?.showModal()
}

function cerrarModalUsuario() {
  dialogUsuarioRef.value?.close()
}

async function guardarUsuario() {
  errorModalUsuario.value = ''
  mensajeExito.value = ''
  guardandoUsuario.value = true

  const payload = {
    nombre: formUsuario.nombre.trim(),
    email: formUsuario.email.trim(),
    rol: formUsuario.rol,
    cargo: formUsuario.cargo.trim() || null,
    activo: Boolean(formUsuario.activo),
  }

  if (!modoEditarUsuario.value || formUsuario.password.trim() !== '') {
    payload.password = formUsuario.password
  }

  try {
    if (modoEditarUsuario.value && usuarioEditandoId.value) {
      await api.put(`/usuarios/${usuarioEditandoId.value}`, payload)
      mensajeExito.value = `Usuario "${payload.nombre}" actualizado.`
    } else {
      await api.post('/usuarios', payload)
      mensajeExito.value = `Usuario "${payload.nombre}" creado.`
    }
    cerrarModalUsuario()
    await Promise.all([cargarUsuarios(), cargarCatalogoEmpleados(), cargarTurnos()])
  } catch (err) {
    errorModalUsuario.value = extraerMensajeError(err, 'No se pudo guardar el usuario.')
  } finally {
    guardandoUsuario.value = false
  }
}

function abrirConfirmacionEliminarUsuario(usuario) {
  objetivoEliminar.value = {
    tipo: 'usuario',
    id: usuario.id,
    etiqueta: `${usuario.nombre} (${usuario.email})`,
  }
  errorGeneral.value = ''
  dialogConfirmarEliminarRef.value?.showModal()
}

function abrirConfirmacionEliminarTurno(turno) {
  objetivoEliminar.value = {
    tipo: 'turno',
    id: turno.id,
    etiqueta: `turno del ${formatearFecha(turno.fecha)} (${normalizarHoraHM(turno.hora_inicio)} – ${normalizarHoraHM(turno.hora_fin)})`,
  }
  errorGeneral.value = ''
  dialogConfirmarEliminarRef.value?.showModal()
}

function cerrarModalEliminar() {
  dialogConfirmarEliminarRef.value?.close()
  objetivoEliminar.value = null
}

async function confirmarEliminacion() {
  const objetivo = objetivoEliminar.value
  if (!objetivo) return
  cerrarModalEliminar()
  errorGeneral.value = ''
  mensajeExito.value = ''

  try {
    if (objetivo.tipo === 'usuario') {
      await api.delete(`/usuarios/${objetivo.id}`)
      mensajeExito.value = `Usuario eliminado correctamente.`
      await Promise.all([cargarUsuarios(), cargarCatalogoEmpleados(), cargarTurnos()])
    } else {
      await api.delete(`/turnos/${objetivo.id}`)
      mensajeExito.value = 'Turno eliminado correctamente.'
      await cargarTurnos()
    }
  } catch (err) {
    errorGeneral.value = extraerMensajeError(
      err,
      objetivo.tipo === 'usuario' ? 'No se pudo eliminar el usuario.' : 'No se pudo eliminar el turno.',
    )
  }
}

// Turnos
const turnos = ref([])
const cargandoTurnos = ref(false)
const filtrosTurno = reactive({
  empleado_id: '',
  fecha: '',
})
const dialogTurnoRef = ref(null)
const modoEditarTurno = ref(false)
const turnoEditandoId = ref(null)
const guardandoTurno = ref(false)
const errorModalTurno = ref('')

const formTurno = reactive({
  empleado_id: '',
  fecha: '',
  hora_inicio: '08:00',
  hora_fin: '14:00',
  observaciones: '',
})

async function cargarTurnos() {
  cargandoTurnos.value = true
  try {
    const params = {}
    if (filtrosTurno.empleado_id) params.empleado_id = filtrosTurno.empleado_id
    if (filtrosTurno.fecha) params.fecha = filtrosTurno.fecha
    const { data } = await api.get('/turnos', { params })
    turnos.value = Array.isArray(data) ? data : []
  } catch (err) {
    errorGeneral.value = extraerMensajeError(err, 'No se pudieron cargar los turnos.')
  } finally {
    cargandoTurnos.value = false
  }
}

function abrirModalTurnoCrear() {
  modoEditarTurno.value = false
  turnoEditandoId.value = null
  errorModalTurno.value = ''
  formTurno.empleado_id = empleadosOperativos.value[0]?.id ?? ''
  formTurno.fecha = fechaHoyLocal()
  formTurno.hora_inicio = '08:00'
  formTurno.hora_fin = '14:00'
  formTurno.observaciones = ''
  dialogTurnoRef.value?.showModal()
}

function abrirModalTurnoEditar(turno) {
  modoEditarTurno.value = true
  turnoEditandoId.value = turno.id
  errorModalTurno.value = ''
  formTurno.empleado_id = turno.empleado_id
  formTurno.fecha = String(turno.fecha).slice(0, 10)
  formTurno.hora_inicio = normalizarHoraHM(turno.hora_inicio)
  formTurno.hora_fin = normalizarHoraHM(turno.hora_fin)
  formTurno.observaciones = turno.observaciones || ''
  dialogTurnoRef.value?.showModal()
}

function cerrarModalTurno() {
  dialogTurnoRef.value?.close()
}

async function guardarTurno() {
  errorModalTurno.value = ''
  mensajeExito.value = ''
  guardandoTurno.value = true

  const payload = {
    empleado_id: Number(formTurno.empleado_id),
    fecha: formTurno.fecha,
    hora_inicio: normalizarHoraHM(formTurno.hora_inicio),
    hora_fin: normalizarHoraHM(formTurno.hora_fin),
    observaciones: formTurno.observaciones.trim() || null,
  }

  try {
    if (modoEditarTurno.value && turnoEditandoId.value) {
      await api.put(`/turnos/${turnoEditandoId.value}`, payload)
      mensajeExito.value = 'Turno actualizado correctamente.'
    } else {
      await api.post('/turnos', payload)
      mensajeExito.value = 'Turno asignado correctamente.'
    }
    cerrarModalTurno()
    await cargarTurnos()
  } catch (err) {
    errorModalTurno.value = extraerMensajeError(err, 'No se pudo guardar el turno.')
  } finally {
    guardandoTurno.value = false
  }
}

onMounted(async () => {
  await Promise.all([cargarUsuarios(), cargarTurnos()])
})
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#E7E2D8] pb-4">
      <div>
        <h1 class="font-serif text-2xl font-semibold tracking-tight text-[#1C1917] sm:text-3xl">
          Personal y Turnos
        </h1>
        <p class="mt-1 text-sm text-[#57534E]">
          Administración de cuentas por rol y programación de horarios laborales.
        </p>
      </div>

      <div class="inline-flex rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-1">
        <button
          type="button"
          class="inline-flex items-center gap-1.5 rounded-md px-3.5 py-1.5 text-sm font-semibold transition"
          :class="tabActiva === 'usuarios' ? 'bg-[#1B4332] text-white' : 'text-[#57534E] hover:bg-[#F5F2EB] hover:text-[#1C1917]'"
          @click="cambiarTab('usuarios')"
        >
          <Users class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
          <span>Usuarios</span>
        </button>
        <button
          type="button"
          class="inline-flex items-center gap-1.5 rounded-md px-3.5 py-1.5 text-sm font-semibold transition"
          :class="tabActiva === 'turnos' ? 'bg-[#1B4332] text-white' : 'text-[#57534E] hover:bg-[#F5F2EB] hover:text-[#1C1917]'"
          @click="cambiarTab('turnos')"
        >
          <CalendarClock class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
          <span>Turnos</span>
        </button>
      </div>
    </div>

    <div v-if="errorGeneral" role="alert" class="flex items-center gap-2 rounded-md border border-[#FECACA] bg-[#FEF2F2] px-4 py-3 text-sm text-[#991B1B]">
      <AlertCircle class="h-4 w-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
      <span>{{ errorGeneral }}</span>
    </div>

    <div v-if="mensajeExito" role="status" class="flex items-center gap-2 rounded-md border border-[#BBDEC8] bg-[#EEF6F1] px-4 py-3 text-sm text-[#166534]">
      <CheckCircle2 class="h-4 w-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
      <span>{{ mensajeExito }}</span>
    </div>

    <!-- TAB USUARIOS -->
    <section v-if="tabActiva === 'usuarios'" class="space-y-4">
      <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-4">
        <div class="flex items-center gap-2">
          <label for="filtro-rol-usuario" class="text-xs font-semibold uppercase tracking-wider text-[#57534E]">
            Filtrar por rol:
          </label>
          <select
            id="filtro-rol-usuario"
            v-model="filtroRol"
            class="rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-1.5 text-sm text-[#1C1917] focus:border-[#1B4332] focus:outline-none"
            @change="cargarUsuarios"
          >
            <option value="">Todos</option>
            <option value="gerente">Gerente</option>
            <option value="cajero">Cajero</option>
            <option value="invitado">Invitado</option>
          </select>
        </div>

        <button
          type="button"
          class="inline-flex items-center gap-1.5 rounded-md bg-[#1B4332] px-4 py-2 text-sm font-semibold text-white transition hover:bg-[#143326]"
          @click="abrirModalUsuarioCrear"
        >
          <Plus class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
          <span>Nuevo usuario</span>
        </button>
      </div>

      <div class="rounded-lg border border-[#E7E2D8] bg-[#FFFFFF]">
        <div tabindex="0" role="region" aria-label="Listado de usuarios" class="overflow-x-auto">
          <table class="min-w-full divide-y divide-[#E7E2D8] text-sm">
            <thead class="border-b border-[#E7E2D8] bg-[#FAF8F5] text-left text-xs font-semibold uppercase tracking-wider text-[#57534E]">
              <tr>
                <th scope="col" class="px-4 py-2.5">Nombre</th>
                <th scope="col" class="px-4 py-2.5">Correo</th>
                <th scope="col" class="px-4 py-2.5">Rol</th>
                <th scope="col" class="px-4 py-2.5">Cargo</th>
                <th scope="col" class="px-4 py-2.5">Estado</th>
                <th scope="col" class="px-4 py-2.5 text-right">Acciones</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-[#E7E2D8] bg-[#FFFFFF]">
              <tr v-if="cargandoUsuarios">
                <td colspan="6" class="px-4 py-6 text-center text-[#57534E]">Cargando usuarios...</td>
              </tr>
              <tr v-else-if="usuarios.length === 0">
                <td colspan="6" class="px-4 py-6 text-center text-[#57534E]">No hay usuarios encontrados.</td>
              </tr>
              <tr v-for="u in usuarios" :key="u.id" class="transition-colors hover:bg-[#F5F2EB]">
                <td class="whitespace-nowrap px-4 py-2.5 font-semibold text-[#1C1917]">{{ u.nombre }}</td>
                <td class="whitespace-nowrap px-4 py-2.5 text-xs text-[#57534E]">{{ u.email }}</td>
                <td class="whitespace-nowrap px-4 py-2.5">
                  <span
                    class="rounded-md border px-2 py-0.5 text-xs font-semibold"
                    :class="{
                      'border-[#BBDEC8] bg-[#EEF6F1] text-[#1B4332]': u.rol === 'gerente',
                      'border-[#FDE68A] bg-[#FEF3C7] text-[#B45309]': u.rol === 'cajero',
                      'border-[#E7E2D8] bg-[#FAF8F5] text-[#57534E]': u.rol === 'invitado',
                    }"
                  >
                    {{ etiquetaRol(u.rol) }}
                  </span>
                </td>
                <td class="px-4 py-2.5 text-xs text-[#57534E]">{{ u.cargo || '—' }}</td>
                <td class="whitespace-nowrap px-4 py-2.5">
                  <span
                    class="rounded-md border px-2 py-0.5 text-xs font-semibold"
                    :class="
                      u.activo
                        ? 'border-[#BBDEC8] bg-[#EEF6F1] text-[#166534]'
                        : 'border-[#FECACA] bg-[#FEF2F2] text-[#991B1B]'
                    "
                  >
                    {{ u.activo ? 'Activo' : 'Inactivo' }}
                  </span>
                </td>
                <td class="whitespace-nowrap px-4 py-2.5 text-right">
                  <div class="inline-flex gap-1.5">
                    <button
                      type="button"
                      class="inline-flex items-center gap-1 rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-2.5 py-1 text-xs font-medium text-[#1C1917] hover:bg-[#F5F2EB]"
                      @click="abrirModalUsuarioEditar(u)"
                    >
                      <Pencil class="h-3.5 w-3.5 text-[#57534E]" :stroke-width="1.75" aria-hidden="true" />
                      <span>Editar</span>
                    </button>
                    <button
                      type="button"
                      class="inline-flex items-center gap-1 rounded-md border border-[#FECACA] bg-[#FEF2F2] px-2.5 py-1 text-xs font-medium text-[#991B1B] hover:bg-[#FEE2E2]"
                      @click="abrirConfirmacionEliminarUsuario(u)"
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
      </div>
    </section>

    <!-- TAB TURNOS -->
    <section v-else class="space-y-4">
      <div class="flex flex-wrap items-end justify-between gap-3 rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-4">
        <div class="flex flex-wrap items-end gap-3">
          <div>
            <label for="filtro-turno-emp" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-[#57534E]">
              Empleado
            </label>
            <select
              id="filtro-turno-emp"
              v-model="filtrosTurno.empleado_id"
              class="rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-1.5 text-sm text-[#1C1917] focus:border-[#1B4332] focus:outline-none"
              @change="cargarTurnos"
            >
              <option value="">Todos</option>
              <option v-for="emp in empleadosOperativos" :key="emp.id" :value="emp.id">
                {{ emp.nombre }} ({{ etiquetaRol(emp.rol) }})
              </option>
            </select>
          </div>

          <div>
            <label for="filtro-turno-fecha" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-[#57534E]">
              Fecha
            </label>
            <input
              id="filtro-turno-fecha"
              v-model="filtrosTurno.fecha"
              type="date"
              class="rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-1.5 text-sm text-[#1C1917] tabular-nums focus:border-[#1B4332] focus:outline-none"
              @change="cargarTurnos"
            />
          </div>

          <button
            type="button"
            class="rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-1.5 text-sm font-medium text-[#57534E] hover:bg-[#F5F2EB] hover:text-[#1C1917]"
            @click="
              filtrosTurno.empleado_id = '';
              filtrosTurno.fecha = '';
              cargarTurnos();
            "
          >
            Limpiar
          </button>
        </div>

        <button
          type="button"
          class="inline-flex items-center gap-1.5 rounded-md bg-[#1B4332] px-4 py-2 text-sm font-semibold text-white transition hover:bg-[#143326]"
          @click="abrirModalTurnoCrear"
        >
          <Plus class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
          <span>Asignar turno</span>
        </button>
      </div>

      <div class="rounded-lg border border-[#E7E2D8] bg-[#FFFFFF]">
        <div tabindex="0" role="region" aria-label="Listado de turnos" class="overflow-x-auto">
          <table class="min-w-full divide-y divide-[#E7E2D8] text-sm">
            <thead class="border-b border-[#E7E2D8] bg-[#FAF8F5] text-left text-xs font-semibold uppercase tracking-wider text-[#57534E]">
              <tr>
                <th scope="col" class="px-4 py-2.5">Fecha</th>
                <th scope="col" class="px-4 py-2.5">Empleado</th>
                <th scope="col" class="px-4 py-2.5">Horario</th>
                <th scope="col" class="px-4 py-2.5">Observaciones</th>
                <th scope="col" class="px-4 py-2.5 text-right">Acciones</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-[#E7E2D8] bg-[#FFFFFF]">
              <tr v-if="cargandoTurnos">
                <td colspan="5" class="px-4 py-6 text-center text-[#57534E]">Cargando turnos...</td>
              </tr>
              <tr v-else-if="turnos.length === 0">
                <td colspan="5" class="px-4 py-6 text-center text-[#57534E]">No hay turnos registrados.</td>
              </tr>
              <tr v-for="t in turnos" :key="t.id" class="transition-colors hover:bg-[#F5F2EB]">
                <td class="whitespace-nowrap px-4 py-2.5 font-semibold text-[#1C1917] tabular-nums">
                  {{ formatearFecha(t.fecha) }}
                </td>
                <td class="px-4 py-2.5">
                  <p class="font-medium text-[#1C1917]">{{ t.empleado?.nombre || `Empleado #${t.empleado_id}` }}</p>
                  <p class="text-xs text-[#57534E]">{{ t.empleado?.cargo || etiquetaRol(t.empleado?.rol) }}</p>
                </td>
                <td class="whitespace-nowrap px-4 py-2.5 font-mono text-xs font-semibold text-[#1B4332] tabular-nums">
                  {{ normalizarHoraHM(t.hora_inicio) }} – {{ normalizarHoraHM(t.hora_fin) }}
                </td>
                <td class="px-4 py-2.5 text-xs text-[#57534E]">{{ t.observaciones || '—' }}</td>
                <td class="whitespace-nowrap px-4 py-2.5 text-right">
                  <div class="inline-flex gap-1.5">
                    <button
                      type="button"
                      class="inline-flex items-center gap-1 rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-2.5 py-1 text-xs font-medium text-[#1C1917] hover:bg-[#F5F2EB]"
                      @click="abrirModalTurnoEditar(t)"
                    >
                      <Pencil class="h-3.5 w-3.5 text-[#57534E]" :stroke-width="1.75" aria-hidden="true" />
                      <span>Editar</span>
                    </button>
                    <button
                      type="button"
                      class="inline-flex items-center gap-1 rounded-md border border-[#FECACA] bg-[#FEF2F2] px-2.5 py-1 text-xs font-medium text-[#991B1B] hover:bg-[#FEE2E2]"
                      @click="abrirConfirmacionEliminarTurno(t)"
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
      </div>
    </section>

    <!-- Modal Usuario -->
    <dialog
      ref="dialogUsuarioRef"
      aria-labelledby="dialog-usuario-titulo"
      class="w-full max-w-lg rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-6 text-[#1C1917]"
    >
      <div class="flex items-center justify-between border-b border-[#E7E2D8] pb-3">
        <h1 id="dialog-usuario-titulo" class="font-serif text-xl font-semibold text-[#1C1917]">
          {{ modoEditarUsuario ? 'Editar usuario' : 'Nuevo usuario' }}
        </h1>
        <button
          type="button"
          class="rounded-md p-1.5 text-[#57534E] hover:bg-[#F5F2EB] hover:text-[#1C1917]"
          aria-label="Cerrar"
          @click="cerrarModalUsuario"
        >
          <X class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
        </button>
      </div>

      <div v-if="errorModalUsuario" role="alert" class="mt-3 rounded-md border border-[#FECACA] bg-[#FEF2F2] px-3 py-2 text-xs text-[#991B1B]">
        {{ errorModalUsuario }}
      </div>

      <form class="mt-4 space-y-3.5" @submit.prevent="guardarUsuario">
        <div>
          <label for="u-nombre" class="mb-1 block text-xs font-semibold text-[#1C1917]">Nombre completo</label>
          <input
            id="u-nombre"
            v-model="formUsuario.nombre"
            type="text"
            maxlength="120"
            required
            autofocus
            class="w-full rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1C1917] focus:border-[#1B4332] focus:outline-none"
          />
        </div>

        <div>
          <label for="u-email" class="mb-1 block text-xs font-semibold text-[#1C1917]">Correo electrónico</label>
          <input
            id="u-email"
            v-model="formUsuario.email"
            type="email"
            maxlength="150"
            required
            class="w-full rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1C1917] focus:border-[#1B4332] focus:outline-none"
          />
        </div>

        <div>
          <label for="u-pass" class="mb-1 block text-xs font-semibold text-[#1C1917]">
            Contraseña {{ modoEditarUsuario ? '(dejar vacío para conservar actual)' : '(mínimo 8 caracteres)' }}
          </label>
          <input
            id="u-pass"
            v-model="formUsuario.password"
            type="password"
            minlength="8"
            :required="!modoEditarUsuario"
            class="w-full rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1C1917] focus:border-[#1B4332] focus:outline-none"
          />
        </div>

        <div class="grid gap-3 sm:grid-cols-2">
          <div>
            <label for="u-rol" class="mb-1 block text-xs font-semibold text-[#1C1917]">Rol</label>
            <select
              id="u-rol"
              v-model="formUsuario.rol"
              class="w-full rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1C1917] focus:border-[#1B4332] focus:outline-none"
            >
              <option value="gerente">Gerente</option>
              <option value="cajero">Cajero</option>
              <option value="invitado">Invitado</option>
            </select>
          </div>
          <div>
            <label for="u-cargo" class="mb-1 block text-xs font-semibold text-[#1C1917]">Cargo (opcional)</label>
            <input
              id="u-cargo"
              v-model="formUsuario.cargo"
              type="text"
              maxlength="80"
              placeholder="Ej. Cajero Vespertino"
              class="w-full rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1C1917] focus:border-[#1B4332] focus:outline-none"
            />
          </div>
        </div>

        <label class="inline-flex cursor-pointer items-center gap-2 text-sm text-[#1C1917]">
          <input v-model="formUsuario.activo" type="checkbox" class="h-4 w-4 rounded border-[#E7E2D8] accent-[#1B4332]" />
          <span>Cuenta activa</span>
        </label>

        <div class="flex justify-end gap-2 border-t border-[#E7E2D8] pt-4">
          <button
            type="button"
            class="rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-4 py-2 text-sm font-medium text-[#1C1917] hover:bg-[#F5F2EB]"
            @click="cerrarModalUsuario"
          >
            Cancelar
          </button>
          <button
            type="submit"
            :disabled="guardandoUsuario"
            class="rounded-md bg-[#1B4332] px-4 py-2 text-sm font-semibold text-white hover:bg-[#143326] disabled:opacity-60"
          >
            {{ guardandoUsuario ? 'Guardando...' : 'Guardar usuario' }}
          </button>
        </div>
      </form>
    </dialog>

    <!-- Modal Turno -->
    <dialog
      ref="dialogTurnoRef"
      aria-labelledby="dialog-turno-titulo"
      class="w-full max-w-lg rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-6 text-[#1C1917]"
    >
      <div class="flex items-center justify-between border-b border-[#E7E2D8] pb-3">
        <h1 id="dialog-turno-titulo" class="font-serif text-xl font-semibold text-[#1C1917]">
          {{ modoEditarTurno ? 'Editar turno' : 'Asignar nuevo turno' }}
        </h1>
        <button
          type="button"
          class="rounded-md p-1.5 text-[#57534E] hover:bg-[#F5F2EB] hover:text-[#1C1917]"
          aria-label="Cerrar"
          @click="cerrarModalTurno"
        >
          <X class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
        </button>
      </div>

      <div v-if="errorModalTurno" role="alert" class="mt-3 rounded-md border border-[#FECACA] bg-[#FEF2F2] px-3 py-2 text-xs text-[#991B1B]">
        {{ errorModalTurno }}
      </div>

      <form class="mt-4 space-y-3.5" @submit.prevent="guardarTurno">
        <div>
          <label for="t-emp" class="mb-1 block text-xs font-semibold text-[#1C1917]">Empleado (Gerente o Cajero)</label>
          <select
            id="t-emp"
            v-model="formTurno.empleado_id"
            required
            autofocus
            class="w-full rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1C1917] focus:border-[#1B4332] focus:outline-none"
          >
            <option v-for="emp in empleadosOperativos" :key="emp.id" :value="emp.id">
              {{ emp.nombre }} ({{ etiquetaRol(emp.rol) }})
            </option>
          </select>
        </div>

        <div class="grid gap-3 sm:grid-cols-3">
          <div>
            <label for="t-fecha" class="mb-1 block text-xs font-semibold text-[#1C1917]">Fecha</label>
            <input
              id="t-fecha"
              v-model="formTurno.fecha"
              type="date"
              required
              class="w-full rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1C1917] tabular-nums focus:border-[#1B4332] focus:outline-none"
            />
          </div>
          <div>
            <label for="t-inicio" class="mb-1 block text-xs font-semibold text-[#1C1917]">Hora inicio</label>
            <input
              id="t-inicio"
              v-model="formTurno.hora_inicio"
              type="time"
              required
              class="w-full rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1C1917] tabular-nums focus:border-[#1B4332] focus:outline-none"
            />
          </div>
          <div>
            <label for="t-fin" class="mb-1 block text-xs font-semibold text-[#1C1917]">Hora fin</label>
            <input
              id="t-fin"
              v-model="formTurno.hora_fin"
              type="time"
              required
              class="w-full rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1C1917] tabular-nums focus:border-[#1B4332] focus:outline-none"
            />
          </div>
        </div>

        <div>
          <label for="t-obs" class="mb-1 block text-xs font-semibold text-[#1C1917]">Observaciones</label>
          <textarea
            id="t-obs"
            v-model="formTurno.observaciones"
            rows="2"
            maxlength="1000"
            class="w-full rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1C1917] focus:border-[#1B4332] focus:outline-none"
          ></textarea>
        </div>

        <div class="flex justify-end gap-2 border-t border-[#E7E2D8] pt-4">
          <button
            type="button"
            class="rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-4 py-2 text-sm font-medium text-[#1C1917] hover:bg-[#F5F2EB]"
            @click="cerrarModalTurno"
          >
            Cancelar
          </button>
          <button
            type="submit"
            :disabled="guardandoTurno"
            class="rounded-md bg-[#1B4332] px-4 py-2 text-sm font-semibold text-white hover:bg-[#143326] disabled:opacity-60"
          >
            {{ guardandoTurno ? 'Guardando...' : 'Guardar turno' }}
          </button>
        </div>
      </form>
    </dialog>

    <!-- Modal Confirmar Eliminación -->
    <dialog
      ref="dialogConfirmarEliminarRef"
      aria-labelledby="dialog-confirmar-eliminar-titulo"
      class="w-full max-w-md rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-6 text-[#1C1917]"
    >
      <h1 id="dialog-confirmar-eliminar-titulo" class="font-serif text-xl font-semibold text-[#1C1917]">
        {{ objetivoEliminar?.tipo === 'usuario' ? '¿Eliminar usuario?' : '¿Eliminar turno?' }}
      </h1>
      <p class="mt-2 text-sm text-[#57534E]">
        Se eliminará <strong class="font-semibold text-[#1C1917]">{{ objetivoEliminar?.etiqueta }}</strong>.
        Esta acción no se puede deshacer.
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
          @click="confirmarEliminacion"
        >
          Eliminar
        </button>
      </div>
    </dialog>
  </div>
</template>
