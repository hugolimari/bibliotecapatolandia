<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import api, { extraerMensajeError } from '../../services/api'
import { etiquetaRol, formatearFecha, normalizarHoraHM } from '../../utils/format'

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
const cargandoUsuarios = ref(false)
const filtroRol = ref('')
const dialogUsuarioRef = ref(null)
const modoEditarUsuario = ref(false)
const usuarioEditandoId = ref(null)
const guardandoUsuario = ref(false)
const errorModalUsuario = ref('')

const formUsuario = reactive({
  nombre: '',
  email: '',
  password: '',
  rol: 'cajero',
  cargo: '',
  activo: true,
})

const empleadosOperativos = computed(() =>
  usuarios.value.filter((u) => u.rol === 'gerente' || u.rol === 'cajero'),
)

async function cargarUsuarios() {
  cargandoUsuarios.value = true
  try {
    const params = {}
    if (filtroRol.value) params.rol = filtroRol.value
    const { data } = await api.get('/usuarios', { params })
    usuarios.value = Array.isArray(data) ? data : []
  } catch (err) {
    errorGeneral.value = extraerMensajeError(err, 'No se pudo cargar la lista de usuarios.')
  } finally {
    cargandoUsuarios.value = false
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
    await Promise.all([cargarUsuarios(), cargarTurnos()])
  } catch (err) {
    errorModalUsuario.value = extraerMensajeError(err, 'No se pudo guardar el usuario.')
  } finally {
    guardandoUsuario.value = false
  }
}

async function eliminarUsuario(usuario) {
  errorGeneral.value = ''
  mensajeExito.value = ''
  try {
    await api.delete(`/usuarios/${usuario.id}`)
    mensajeExito.value = `Usuario "${usuario.nombre}" eliminado.`
    await Promise.all([cargarUsuarios(), cargarTurnos()])
  } catch (err) {
    errorGeneral.value = extraerMensajeError(err, 'No se pudo eliminar el usuario.')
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
  formTurno.fecha = new Date().toISOString().slice(0, 10)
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

async function eliminarTurno(turno) {
  errorGeneral.value = ''
  mensajeExito.value = ''
  try {
    await api.delete(`/turnos/${turno.id}`)
    mensajeExito.value = 'Turno eliminado correctamente.'
    await cargarTurnos()
  } catch (err) {
    errorGeneral.value = extraerMensajeError(err, 'No se pudo eliminar el turno.')
  }
}

onMounted(async () => {
  await Promise.all([cargarUsuarios(), cargarTurnos()])
})
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Personal y Turnos</h1>
        <p class="text-sm text-slate-600">
          Administración de cuentas por rol y programación de horarios laborales.
        </p>
      </div>

      <div class="inline-flex rounded-xl border border-slate-200 bg-white p-1 shadow-sm">
        <button
          type="button"
          class="rounded-lg px-4 py-1.5 text-sm font-semibold transition"
          :class="tabActiva === 'usuarios' ? 'bg-indigo-600 text-white' : 'text-slate-600 hover:bg-slate-100'"
          @click="cambiarTab('usuarios')"
        >
          Usuarios
        </button>
        <button
          type="button"
          class="rounded-lg px-4 py-1.5 text-sm font-semibold transition"
          :class="tabActiva === 'turnos' ? 'bg-indigo-600 text-white' : 'text-slate-600 hover:bg-slate-100'"
          @click="cambiarTab('turnos')"
        >
          Turnos
        </button>
      </div>
    </div>

    <div v-if="errorGeneral" role="alert" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
      {{ errorGeneral }}
    </div>

    <div v-if="mensajeExito" role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
      {{ mensajeExito }}
    </div>

    <!-- TAB USUARIOS -->
    <section v-if="tabActiva === 'usuarios'" class="space-y-4">
      <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
        <div class="flex items-center gap-2">
          <label for="filtro-rol-usuario" class="text-xs font-semibold uppercase tracking-wide text-slate-500">
            Filtrar por rol:
          </label>
          <select
            id="filtro-rol-usuario"
            v-model="filtroRol"
            class="rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-sm text-slate-800"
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
          class="rounded-xl bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700"
          @click="abrirModalUsuarioCrear"
        >
          + Nuevo usuario
        </button>
      </div>

      <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div tabindex="0" role="region" aria-label="Listado de usuarios" class="overflow-x-auto">
          <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
              <tr>
                <th class="px-4 py-3">Nombre</th>
                <th class="px-4 py-3">Correo</th>
                <th class="px-4 py-3">Rol</th>
                <th class="px-4 py-3">Cargo</th>
                <th class="px-4 py-3">Estado</th>
                <th class="px-4 py-3 text-right">Acciones</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 bg-white">
              <tr v-if="cargandoUsuarios">
                <td colspan="6" class="px-4 py-6 text-center text-slate-500">Cargando usuarios...</td>
              </tr>
              <tr v-else-if="usuarios.length === 0">
                <td colspan="6" class="px-4 py-6 text-center text-slate-500">No hay usuarios encontrados.</td>
              </tr>
              <tr v-for="u in usuarios" :key="u.id" class="hover:bg-slate-50/70">
                <td class="whitespace-nowrap px-4 py-3 font-semibold text-slate-900">{{ u.nombre }}</td>
                <td class="whitespace-nowrap px-4 py-3 text-xs text-slate-600">{{ u.email }}</td>
                <td class="whitespace-nowrap px-4 py-3">
                  <span
                    class="rounded-full px-2.5 py-0.5 text-xs font-semibold"
                    :class="{
                      'bg-indigo-100 text-indigo-800': u.rol === 'gerente',
                      'bg-emerald-100 text-emerald-800': u.rol === 'cajero',
                      'bg-slate-100 text-slate-700': u.rol === 'invitado',
                    }"
                  >
                    {{ etiquetaRol(u.rol) }}
                  </span>
                </td>
                <td class="px-4 py-3 text-xs text-slate-600">{{ u.cargo || '—' }}</td>
                <td class="whitespace-nowrap px-4 py-3">
                  <span
                    class="rounded-full px-2 py-0.5 text-xs font-semibold"
                    :class="u.activo ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700'"
                  >
                    {{ u.activo ? 'Activo' : 'Inactivo' }}
                  </span>
                </td>
                <td class="whitespace-nowrap px-4 py-3 text-right">
                  <div class="inline-flex gap-1.5">
                    <button
                      type="button"
                      class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                      @click="abrirModalUsuarioEditar(u)"
                    >
                      Editar
                    </button>
                    <button
                      type="button"
                      class="rounded-lg border border-rose-200 bg-rose-50 px-2.5 py-1 text-xs font-medium text-rose-700 hover:bg-rose-100"
                      @click="eliminarUsuario(u)"
                    >
                      Eliminar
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
      <div class="flex flex-wrap items-end justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
        <div class="flex flex-wrap items-end gap-3">
          <div>
            <label for="filtro-turno-emp" class="mb-1 block text-xs font-semibold uppercase tracking-wide text-slate-500">
              Empleado
            </label>
            <select
              id="filtro-turno-emp"
              v-model="filtrosTurno.empleado_id"
              class="rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-sm text-slate-800"
              @change="cargarTurnos"
            >
              <option value="">Todos</option>
              <option v-for="emp in empleadosOperativos" :key="emp.id" :value="emp.id">
                {{ emp.nombre }} ({{ etiquetaRol(emp.rol) }})
              </option>
            </select>
          </div>

          <div>
            <label for="filtro-turno-fecha" class="mb-1 block text-xs font-semibold uppercase tracking-wide text-slate-500">
              Fecha
            </label>
            <input
              id="filtro-turno-fecha"
              v-model="filtrosTurno.fecha"
              type="date"
              class="rounded-xl border border-slate-300 px-3 py-1.5 text-sm text-slate-800"
              @change="cargarTurnos"
            />
          </div>

          <button
            type="button"
            class="rounded-xl border border-slate-200 px-3 py-1.5 text-sm font-medium text-slate-600 hover:bg-slate-50"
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
          class="rounded-xl bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700"
          @click="abrirModalTurnoCrear"
        >
          + Asignar turno
        </button>
      </div>

      <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div tabindex="0" role="region" aria-label="Listado de turnos" class="overflow-x-auto">
          <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
              <tr>
                <th class="px-4 py-3">Fecha</th>
                <th class="px-4 py-3">Empleado</th>
                <th class="px-4 py-3">Horario</th>
                <th class="px-4 py-3">Observaciones</th>
                <th class="px-4 py-3 text-right">Acciones</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 bg-white">
              <tr v-if="cargandoTurnos">
                <td colspan="5" class="px-4 py-6 text-center text-slate-500">Cargando turnos...</td>
              </tr>
              <tr v-else-if="turnos.length === 0">
                <td colspan="5" class="px-4 py-6 text-center text-slate-500">No hay turnos registrados.</td>
              </tr>
              <tr v-for="t in turnos" :key="t.id" class="hover:bg-slate-50/70">
                <td class="whitespace-nowrap px-4 py-3 font-semibold text-slate-900">
                  {{ formatearFecha(t.fecha) }}
                </td>
                <td class="px-4 py-3">
                  <p class="font-medium text-slate-900">{{ t.empleado?.nombre || `Empleado #${t.empleado_id}` }}</p>
                  <p class="text-xs text-slate-500">{{ t.empleado?.cargo || etiquetaRol(t.empleado?.rol) }}</p>
                </td>
                <td class="whitespace-nowrap px-4 py-3 font-mono text-xs font-semibold text-indigo-700">
                  {{ normalizarHoraHM(t.hora_inicio) }} – {{ normalizarHoraHM(t.hora_fin) }}
                </td>
                <td class="px-4 py-3 text-xs text-slate-600">{{ t.observaciones || '—' }}</td>
                <td class="whitespace-nowrap px-4 py-3 text-right">
                  <div class="inline-flex gap-1.5">
                    <button
                      type="button"
                      class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                      @click="abrirModalTurnoEditar(t)"
                    >
                      Editar
                    </button>
                    <button
                      type="button"
                      class="rounded-lg border border-rose-200 bg-rose-50 px-2.5 py-1 text-xs font-medium text-rose-700 hover:bg-rose-100"
                      @click="eliminarTurno(t)"
                    >
                      Eliminar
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
      class="w-full max-w-lg rounded-2xl border border-slate-200 p-6 shadow-2xl"
    >
      <div class="flex items-center justify-between border-b border-slate-100 pb-3">
        <h1 id="dialog-usuario-titulo" class="text-lg font-bold text-slate-900">
          {{ modoEditarUsuario ? 'Editar usuario' : 'Nuevo usuario' }}
        </h1>
        <button type="button" class="rounded-lg p-1 text-slate-500 hover:bg-slate-100" @click="cerrarModalUsuario">
          &times;
        </button>
      </div>

      <div v-if="errorModalUsuario" role="alert" class="mt-3 rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-800">
        {{ errorModalUsuario }}
      </div>

      <form class="mt-4 space-y-3.5" @submit.prevent="guardarUsuario">
        <div>
          <label for="u-nombre" class="mb-1 block text-xs font-semibold text-slate-700">Nombre completo</label>
          <input
            id="u-nombre"
            v-model="formUsuario.nombre"
            type="text"
            maxlength="120"
            required
            autofocus
            class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-900"
          />
        </div>

        <div>
          <label for="u-email" class="mb-1 block text-xs font-semibold text-slate-700">Correo electrónico</label>
          <input
            id="u-email"
            v-model="formUsuario.email"
            type="email"
            maxlength="150"
            required
            class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-900"
          />
        </div>

        <div>
          <label for="u-pass" class="mb-1 block text-xs font-semibold text-slate-700">
            Contraseña {{ modoEditarUsuario ? '(dejar vacío para conservar actual)' : '(mínimo 8 caracteres)' }}
          </label>
          <input
            id="u-pass"
            v-model="formUsuario.password"
            type="password"
            minlength="8"
            :required="!modoEditarUsuario"
            class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-900"
          />
        </div>

        <div class="grid gap-3 sm:grid-cols-2">
          <div>
            <label for="u-rol" class="mb-1 block text-xs font-semibold text-slate-700">Rol</label>
            <select
              id="u-rol"
              v-model="formUsuario.rol"
              class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900"
            >
              <option value="gerente">Gerente</option>
              <option value="cajero">Cajero</option>
              <option value="invitado">Invitado</option>
            </select>
          </div>
          <div>
            <label for="u-cargo" class="mb-1 block text-xs font-semibold text-slate-700">Cargo (opcional)</label>
            <input
              id="u-cargo"
              v-model="formUsuario.cargo"
              type="text"
              maxlength="80"
              placeholder="Ej. Cajero Vespertino"
              class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-900"
            />
          </div>
        </div>

        <label class="inline-flex cursor-pointer items-center gap-2 text-sm text-slate-700">
          <input v-model="formUsuario.activo" type="checkbox" class="h-4 w-4 rounded border-slate-300 text-indigo-600" />
          <span>Cuenta activa</span>
        </label>

        <div class="flex justify-end gap-2 border-t border-slate-100 pt-4">
          <button
            type="button"
            class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700"
            @click="cerrarModalUsuario"
          >
            Cancelar
          </button>
          <button
            type="submit"
            :disabled="guardandoUsuario"
            class="rounded-xl bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700 disabled:opacity-60"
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
      class="w-full max-w-lg rounded-2xl border border-slate-200 p-6 shadow-2xl"
    >
      <div class="flex items-center justify-between border-b border-slate-100 pb-3">
        <h1 id="dialog-turno-titulo" class="text-lg font-bold text-slate-900">
          {{ modoEditarTurno ? 'Editar turno' : 'Asignar nuevo turno' }}
        </h1>
        <button type="button" class="rounded-lg p-1 text-slate-500 hover:bg-slate-100" @click="cerrarModalTurno">
          &times;
        </button>
      </div>

      <div v-if="errorModalTurno" role="alert" class="mt-3 rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-800">
        {{ errorModalTurno }}
      </div>

      <form class="mt-4 space-y-3.5" @submit.prevent="guardarTurno">
        <div>
          <label for="t-emp" class="mb-1 block text-xs font-semibold text-slate-700">Empleado (Gerente o Cajero)</label>
          <select
            id="t-emp"
            v-model="formTurno.empleado_id"
            required
            autofocus
            class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900"
          >
            <option v-for="emp in empleadosOperativos" :key="emp.id" :value="emp.id">
              {{ emp.nombre }} ({{ etiquetaRol(emp.rol) }})
            </option>
          </select>
        </div>

        <div class="grid gap-3 sm:grid-cols-3">
          <div>
            <label for="t-fecha" class="mb-1 block text-xs font-semibold text-slate-700">Fecha</label>
            <input
              id="t-fecha"
              v-model="formTurno.fecha"
              type="date"
              required
              class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-900"
            />
          </div>
          <div>
            <label for="t-inicio" class="mb-1 block text-xs font-semibold text-slate-700">Hora inicio</label>
            <input
              id="t-inicio"
              v-model="formTurno.hora_inicio"
              type="time"
              required
              class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-900"
            />
          </div>
          <div>
            <label for="t-fin" class="mb-1 block text-xs font-semibold text-slate-700">Hora fin</label>
            <input
              id="t-fin"
              v-model="formTurno.hora_fin"
              type="time"
              required
              class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-900"
            />
          </div>
        </div>

        <div>
          <label for="t-obs" class="mb-1 block text-xs font-semibold text-slate-700">Observaciones</label>
          <textarea
            id="t-obs"
            v-model="formTurno.observaciones"
            rows="2"
            maxlength="1000"
            class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-900"
          ></textarea>
        </div>

        <div class="flex justify-end gap-2 border-t border-slate-100 pt-4">
          <button
            type="button"
            class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700"
            @click="cerrarModalTurno"
          >
            Cancelar
          </button>
          <button
            type="submit"
            :disabled="guardandoTurno"
            class="rounded-xl bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700 disabled:opacity-60"
          >
            {{ guardandoTurno ? 'Guardando...' : 'Guardar turno' }}
          </button>
        </div>
      </form>
    </dialog>
  </div>
</template>
