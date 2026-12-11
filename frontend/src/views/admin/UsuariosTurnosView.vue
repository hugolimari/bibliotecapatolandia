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
import { abrirDialogo, cerrarDialogo, manejarCancelDialogo, manejarClickBackdrop } from '../../utils/dialog'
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
  abrirDialogo(dialogUsuarioRef.value)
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
  abrirDialogo(dialogUsuarioRef.value)
}

function cerrarModalUsuario() {
  cerrarDialogo(dialogUsuarioRef.value)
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
    await cerrarDialogo(dialogUsuarioRef.value)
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
  abrirDialogo(dialogConfirmarEliminarRef.value)
}

function abrirConfirmacionEliminarTurno(turno) {
  objetivoEliminar.value = {
    tipo: 'turno',
    id: turno.id,
    etiqueta: `turno del ${formatearFecha(turno.fecha)} (${normalizarHoraHM(turno.hora_inicio)} – ${normalizarHoraHM(turno.hora_fin)})`,
  }
  errorGeneral.value = ''
  abrirDialogo(dialogConfirmarEliminarRef.value)
}

function limpiarObjetivoEliminar() {
  objetivoEliminar.value = null
}

function cerrarModalEliminar() {
  cerrarDialogo(dialogConfirmarEliminarRef.value, limpiarObjetivoEliminar)
}

async function confirmarEliminacion() {
  const objetivo = objetivoEliminar.value
  if (!objetivo) return
  await cerrarDialogo(dialogConfirmarEliminarRef.value, limpiarObjetivoEliminar)
  errorGeneral.value = ''
  mensajeExito.value = ''

  try {
    if (objetivo.tipo === 'usuario') {
      await api.delete(`/usuarios/${objetivo.id}`)
      mensajeExito.value = 'Usuario eliminado correctamente.'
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
  abrirDialogo(dialogTurnoRef.value)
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
  abrirDialogo(dialogTurnoRef.value)
}

function cerrarModalTurno() {
  cerrarDialogo(dialogTurnoRef.value)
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
    await cerrarDialogo(dialogTurnoRef.value)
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
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-borde pb-4">
      <div>
        <h1 class="font-serif text-2xl font-semibold tracking-tight text-tinta sm:text-3xl">
          Personal y Turnos
        </h1>
        <p class="mt-1 text-sm text-secundario">
          Administración de cuentas por rol y programación de horarios laborales.
        </p>
      </div>

      <div role="tablist" aria-label="Secciones de personal" class="inline-flex rounded-lg border border-borde bg-superficie p-1">
        <button
          type="button"
          role="tab"
          :aria-selected="tabActiva === 'usuarios'"
          class="inline-flex items-center gap-1.5 rounded-md px-3.5 py-1.5 text-sm font-semibold transition-colors"
          :class="tabActiva === 'usuarios' ? 'bg-biblioteca text-white' : 'text-secundario hover:bg-hover hover:text-tinta'"
          @click="cambiarTab('usuarios')"
        >
          <Users class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
          <span>Usuarios</span>
        </button>
        <button
          type="button"
          role="tab"
          :aria-selected="tabActiva === 'turnos'"
          class="inline-flex items-center gap-1.5 rounded-md px-3.5 py-1.5 text-sm font-semibold transition-colors"
          :class="tabActiva === 'turnos' ? 'bg-biblioteca text-white' : 'text-secundario hover:bg-hover hover:text-tinta'"
          @click="cambiarTab('turnos')"
        >
          <CalendarClock class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
          <span>Turnos</span>
        </button>
      </div>
    </div>

    <div v-if="errorGeneral" role="alert" class="alerta-error">
      <AlertCircle class="h-4 w-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
      <span>{{ errorGeneral }}</span>
    </div>

    <div v-if="mensajeExito" role="status" class="alerta-exito">
      <CheckCircle2 class="h-4 w-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
      <span>{{ mensajeExito }}</span>
    </div>

    <!-- TAB USUARIOS -->
    <section v-if="tabActiva === 'usuarios'" class="space-y-4">
      <div class="card-editorial flex flex-wrap items-center justify-between gap-3 p-4">
        <div class="flex items-center gap-2">
          <label for="filtro-rol-usuario" class="text-xs font-semibold uppercase tracking-wider text-secundario">
            Filtrar por rol:
          </label>
          <select
            id="filtro-rol-usuario"
            v-model="filtroRol"
            class="input-editorial w-auto px-3 py-1.5"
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
          class="btn-primario"
          @click="abrirModalUsuarioCrear"
        >
          <Plus class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
          <span>Nuevo usuario</span>
        </button>
      </div>

      <div class="card-editorial overflow-hidden">
        <div tabindex="0" role="region" aria-label="Listado de usuarios" class="tabla-wrapper">
          <table class="tabla-operativa">
            <thead>
              <tr>
                <th scope="col">Nombre</th>
                <th scope="col">Correo</th>
                <th scope="col">Rol</th>
                <th scope="col">Cargo</th>
                <th scope="col">Estado</th>
                <th scope="col" class="text-right">Acciones</th>
              </tr>
            </thead>
            <tbody class="bg-superficie">
              <tr v-if="cargandoUsuarios">
                <td colspan="6" class="py-6 text-center text-secundario">Cargando usuarios...</td>
              </tr>
              <tr v-else-if="usuarios.length === 0">
                <td colspan="6" class="py-6 text-center text-secundario">No hay usuarios encontrados.</td>
              </tr>
              <tr v-for="u in usuarios" :key="u.id">
                <td class="whitespace-nowrap font-semibold text-tinta">{{ u.nombre }}</td>
                <td class="whitespace-nowrap text-xs text-secundario">{{ u.email }}</td>
                <td class="whitespace-nowrap">
                  <span
                    class="rounded-md border px-2 py-0.5 text-xs font-semibold"
                    :class="{
                      'border-biblioteca-borde bg-biblioteca-suave text-biblioteca': u.rol === 'gerente',
                      'border-lectura-borde bg-lectura-fondo text-lectura': u.rol === 'cajero',
                      'border-borde bg-papel text-secundario': u.rol === 'invitado',
                    }"
                  >
                    {{ etiquetaRol(u.rol) }}
                  </span>
                </td>
                <td class="text-xs text-secundario">{{ u.cargo || '—' }}</td>
                <td class="whitespace-nowrap">
                  <span
                    class="rounded-md border px-2 py-0.5 text-xs font-semibold"
                    :class="
                      u.activo
                        ? 'border-exito-borde bg-exito-fondo text-exito'
                        : 'border-alerta-borde bg-alerta-fondo text-alerta'
                    "
                  >
                    {{ u.activo ? 'Activo' : 'Inactivo' }}
                  </span>
                </td>
                <td class="whitespace-nowrap text-right">
                  <div class="inline-flex gap-1.5">
                    <button
                      type="button"
                      class="btn-secundario px-2.5 py-1 text-xs"
                      @click="abrirModalUsuarioEditar(u)"
                    >
                      <Pencil class="h-3.5 w-3.5 text-secundario" :stroke-width="1.75" aria-hidden="true" />
                      <span>Editar</span>
                    </button>
                    <button
                      type="button"
                      class="btn-peligro-suave"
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
      <div class="card-editorial flex flex-wrap items-end justify-between gap-3 p-4">
        <div class="flex flex-wrap items-end gap-3">
          <div>
            <label for="filtro-turno-emp" class="label-editorial">
              Empleado
            </label>
            <select
              id="filtro-turno-emp"
              v-model="filtrosTurno.empleado_id"
              class="input-editorial w-auto px-3 py-1.5"
              @change="cargarTurnos"
            >
              <option value="">Todos</option>
              <option v-for="emp in empleadosOperativos" :key="emp.id" :value="emp.id">
                {{ emp.nombre }} ({{ etiquetaRol(emp.rol) }})
              </option>
            </select>
          </div>

          <div>
            <label for="filtro-turno-fecha" class="label-editorial">
              Fecha
            </label>
            <input
              id="filtro-turno-fecha"
              v-model="filtrosTurno.fecha"
              type="date"
              class="input-editorial w-auto px-3 py-1.5 tabular-nums"
              @change="cargarTurnos"
            />
          </div>

          <button
            type="button"
            class="btn-secundario px-3 py-1.5 text-secundario hover:text-tinta"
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
          class="btn-primario"
          @click="abrirModalTurnoCrear"
        >
          <Plus class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
          <span>Asignar turno</span>
        </button>
      </div>

      <div class="card-editorial overflow-hidden">
        <div tabindex="0" role="region" aria-label="Listado de turnos" class="tabla-wrapper">
          <table class="tabla-operativa">
            <thead>
              <tr>
                <th scope="col">Fecha</th>
                <th scope="col">Empleado</th>
                <th scope="col">Horario</th>
                <th scope="col">Observaciones</th>
                <th scope="col" class="text-right">Acciones</th>
              </tr>
            </thead>
            <tbody class="bg-superficie">
              <tr v-if="cargandoTurnos">
                <td colspan="5" class="py-6 text-center text-secundario">Cargando turnos...</td>
              </tr>
              <tr v-else-if="turnos.length === 0">
                <td colspan="5" class="py-6 text-center text-secundario">No hay turnos registrados.</td>
              </tr>
              <tr v-for="t in turnos" :key="t.id">
                <td class="whitespace-nowrap font-semibold text-tinta tabular-nums">
                  {{ formatearFecha(t.fecha) }}
                </td>
                <td>
                  <p class="font-medium text-tinta">{{ t.empleado?.nombre || `Empleado #${t.empleado_id}` }}</p>
                  <p class="text-xs text-secundario">{{ t.empleado?.cargo || etiquetaRol(t.empleado?.rol) }}</p>
                </td>
                <td class="whitespace-nowrap font-mono text-xs font-semibold text-biblioteca tabular-nums">
                  {{ normalizarHoraHM(t.hora_inicio) }} – {{ normalizarHoraHM(t.hora_fin) }}
                </td>
                <td class="text-xs text-secundario">{{ t.observaciones || '—' }}</td>
                <td class="whitespace-nowrap text-right">
                  <div class="inline-flex gap-1.5">
                    <button
                      type="button"
                      class="btn-secundario px-2.5 py-1 text-xs"
                      @click="abrirModalTurnoEditar(t)"
                    >
                      <Pencil class="h-3.5 w-3.5 text-secundario" :stroke-width="1.75" aria-hidden="true" />
                      <span>Editar</span>
                    </button>
                    <button
                      type="button"
                      class="btn-peligro-suave"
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
      closedby="any"
      aria-labelledby="dialog-usuario-titulo"
      class="dialog-editorial"
      style="--dialog-max-w: 32rem"
      @cancel="manejarCancelDialogo($event, dialogUsuarioRef)"
      @click="manejarClickBackdrop($event, dialogUsuarioRef)"
    >
      <div class="flex items-center justify-between border-b border-borde pb-3">
        <h2 id="dialog-usuario-titulo" class="font-serif text-xl font-semibold text-tinta">
          {{ modoEditarUsuario ? 'Editar usuario' : 'Nuevo usuario' }}
        </h2>
        <button
          type="button"
          class="rounded-md p-1.5 text-secundario transition hover:bg-hover hover:text-tinta"
          aria-label="Cerrar"
          @click="cerrarModalUsuario"
        >
          <X class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
        </button>
      </div>

      <div v-if="errorModalUsuario" role="alert" class="alerta-error mt-3 px-3 py-2 text-xs">
        {{ errorModalUsuario }}
      </div>

      <form class="mt-4 space-y-3.5" @submit.prevent="guardarUsuario">
        <div>
          <label for="u-nombre" class="mb-1 block text-xs font-semibold text-tinta">Nombre completo</label>
          <input
            id="u-nombre"
            v-model="formUsuario.nombre"
            type="text"
            maxlength="120"
            required
            autofocus
            class="input-editorial px-3"
          />
        </div>

        <div>
          <label for="u-email" class="mb-1 block text-xs font-semibold text-tinta">Correo electrónico</label>
          <input
            id="u-email"
            v-model="formUsuario.email"
            type="email"
            maxlength="150"
            required
            class="input-editorial px-3"
          />
        </div>

        <div>
          <label for="u-pass" class="mb-1 block text-xs font-semibold text-tinta">
            Contraseña {{ modoEditarUsuario ? '(dejar vacío para conservar actual)' : '(mínimo 8 caracteres)' }}
          </label>
          <input
            id="u-pass"
            v-model="formUsuario.password"
            type="password"
            minlength="8"
            :required="!modoEditarUsuario"
            class="input-editorial px-3"
          />
        </div>

        <div class="grid gap-3 sm:grid-cols-2">
          <div>
            <label for="u-rol" class="mb-1 block text-xs font-semibold text-tinta">Rol</label>
            <select
              id="u-rol"
              v-model="formUsuario.rol"
              class="input-editorial px-3"
            >
              <option value="gerente">Gerente</option>
              <option value="cajero">Cajero</option>
              <option value="invitado">Invitado</option>
            </select>
          </div>
          <div>
            <label for="u-cargo" class="mb-1 block text-xs font-semibold text-tinta">Cargo (opcional)</label>
            <input
              id="u-cargo"
              v-model="formUsuario.cargo"
              type="text"
              maxlength="80"
              placeholder="Ej. Cajero Vespertino"
              class="input-editorial px-3"
            />
          </div>
        </div>

        <label class="inline-flex cursor-pointer items-center gap-2 text-sm text-tinta">
          <input v-model="formUsuario.activo" type="checkbox" class="h-4 w-4 rounded border-borde" />
          <span>Cuenta activa</span>
        </label>

        <div class="flex justify-end gap-2 border-t border-borde pt-4">
          <button
            type="button"
            class="btn-secundario"
            @click="cerrarModalUsuario"
          >
            Cancelar
          </button>
          <button
            type="submit"
            :disabled="guardandoUsuario"
            class="btn-primario"
          >
            {{ guardandoUsuario ? 'Guardando...' : 'Guardar usuario' }}
          </button>
        </div>
      </form>
    </dialog>

    <!-- Modal Turno -->
    <dialog
      ref="dialogTurnoRef"
      closedby="any"
      aria-labelledby="dialog-turno-titulo"
      class="dialog-editorial"
      style="--dialog-max-w: 32rem"
      @cancel="manejarCancelDialogo($event, dialogTurnoRef)"
      @click="manejarClickBackdrop($event, dialogTurnoRef)"
    >
      <div class="flex items-center justify-between border-b border-borde pb-3">
        <h2 id="dialog-turno-titulo" class="font-serif text-xl font-semibold text-tinta">
          {{ modoEditarTurno ? 'Editar turno' : 'Asignar nuevo turno' }}
        </h2>
        <button
          type="button"
          class="rounded-md p-1.5 text-secundario transition hover:bg-hover hover:text-tinta"
          aria-label="Cerrar"
          @click="cerrarModalTurno"
        >
          <X class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
        </button>
      </div>

      <div v-if="errorModalTurno" role="alert" class="alerta-error mt-3 px-3 py-2 text-xs">
        {{ errorModalTurno }}
      </div>

      <form class="mt-4 space-y-3.5" @submit.prevent="guardarTurno">
        <div>
          <label for="t-emp" class="mb-1 block text-xs font-semibold text-tinta">Empleado (Gerente o Cajero)</label>
          <select
            id="t-emp"
            v-model="formTurno.empleado_id"
            required
            autofocus
            class="input-editorial px-3"
          >
            <option v-for="emp in empleadosOperativos" :key="emp.id" :value="emp.id">
              {{ emp.nombre }} ({{ etiquetaRol(emp.rol) }})
            </option>
          </select>
        </div>

        <div class="grid gap-3 sm:grid-cols-3">
          <div>
            <label for="t-fecha" class="mb-1 block text-xs font-semibold text-tinta">Fecha</label>
            <input
              id="t-fecha"
              v-model="formTurno.fecha"
              type="date"
              required
              class="input-editorial px-3 tabular-nums"
            />
          </div>
          <div>
            <label for="t-inicio" class="mb-1 block text-xs font-semibold text-tinta">Hora inicio</label>
            <input
              id="t-inicio"
              v-model="formTurno.hora_inicio"
              type="time"
              required
              class="input-editorial px-3 tabular-nums"
            />
          </div>
          <div>
            <label for="t-fin" class="mb-1 block text-xs font-semibold text-tinta">Hora fin</label>
            <input
              id="t-fin"
              v-model="formTurno.hora_fin"
              type="time"
              required
              class="input-editorial px-3 tabular-nums"
            />
          </div>
        </div>

        <div>
          <label for="t-obs" class="mb-1 block text-xs font-semibold text-tinta">Observaciones</label>
          <textarea
            id="t-obs"
            v-model="formTurno.observaciones"
            rows="2"
            maxlength="1000"
            class="input-editorial px-3"
          ></textarea>
        </div>

        <div class="flex justify-end gap-2 border-t border-borde pt-4">
          <button
            type="button"
            class="btn-secundario"
            @click="cerrarModalTurno"
          >
            Cancelar
          </button>
          <button
            type="submit"
            :disabled="guardandoTurno"
            class="btn-primario"
          >
            {{ guardandoTurno ? 'Guardando...' : 'Guardar turno' }}
          </button>
        </div>
      </form>
    </dialog>

    <!-- Modal Confirmar Eliminación -->
    <dialog
      ref="dialogConfirmarEliminarRef"
      closedby="any"
      aria-labelledby="dialog-confirmar-eliminar-titulo"
      class="dialog-editorial"
      style="--dialog-max-w: 28rem"
      @cancel="manejarCancelDialogo($event, dialogConfirmarEliminarRef, limpiarObjetivoEliminar)"
      @click="manejarClickBackdrop($event, dialogConfirmarEliminarRef, limpiarObjetivoEliminar)"
    >
      <h2 id="dialog-confirmar-eliminar-titulo" class="font-serif text-xl font-semibold text-tinta">
        {{ objetivoEliminar?.tipo === 'usuario' ? '¿Eliminar usuario?' : '¿Eliminar turno?' }}
      </h2>
      <p class="mt-2 text-sm text-secundario">
        Se eliminará <strong class="font-semibold text-tinta">{{ objetivoEliminar?.etiqueta }}</strong>.
        Esta acción no se puede deshacer.
      </p>
      <div class="mt-5 flex justify-end gap-2">
        <button
          type="button"
          autofocus
          class="btn-secundario"
          @click="cerrarModalEliminar"
        >
          Cancelar
        </button>
        <button
          type="button"
          class="btn-peligro"
          @click="confirmarEliminacion"
        >
          Eliminar
        </button>
      </div>
    </dialog>
  </div>
</template>
