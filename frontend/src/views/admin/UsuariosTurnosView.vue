<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import {
  AlertCircle,
  CalendarClock,
  CheckCircle2,
  Clock,
  Pencil,
  Plus,
  Printer,
  ScanBarcode,
  Trash2,
  Users,
  X,
} from 'lucide-vue-next'
import CodigoBarrasSvg from '../../components/CodigoBarrasSvg.vue'
import HorarioNegocioPanel from '../../components/HorarioNegocioPanel.vue'
import api, { extraerMensajeError } from '../../services/api'
import { abrirDialogo, cerrarDialogo, manejarCancelDialogo, manejarClickBackdrop } from '../../utils/dialog'
import { etiquetaRol, fechaHoyLocal, formatearFecha, normalizarHoraHM } from '../../utils/format'
import {
  MENSAJE_CARGO,
  MENSAJE_NOMBRE_PERSONA,
  PATRON_CARGO,
  PATRON_NOMBRE_PERSONA,
  aplicarSanitizacionInput,
  sanitizarNombrePersona,
} from '../../utils/validacion'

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

const TABS_PERSONAL = ['usuarios', 'turnos', 'horarios']

function cambiarTab(tab) {
  tabActiva.value = tab
  if (tab === 'turnos') {
    router.replace('/admin/turnos')
  } else if (tab === 'usuarios') {
    router.replace('/admin/usuarios')
  }
}

function manejarTecladoTabs(event) {
  const idxActual = TABS_PERSONAL.indexOf(tabActiva.value)
  let nuevoIdx = -1
  if (event.key === 'ArrowRight') nuevoIdx = (idxActual + 1) % TABS_PERSONAL.length
  else if (event.key === 'ArrowLeft') nuevoIdx = (idxActual - 1 + TABS_PERSONAL.length) % TABS_PERSONAL.length
  else if (event.key === 'Home') nuevoIdx = 0
  else if (event.key === 'End') nuevoIdx = TABS_PERSONAL.length - 1
  if (nuevoIdx === -1) return

  event.preventDefault()
  const siguiente = TABS_PERSONAL[nuevoIdx]
  cambiarTab(siguiente)
  document.getElementById(`tab-personal-${siguiente}`)?.focus()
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

const dialogCarnetRef = ref(null)
const usuarioCarnet = ref(null)

function abrirCarnetUsuario(usuario) {
  usuarioCarnet.value = usuario
  abrirDialogo(dialogCarnetRef.value)
}

function limpiarUsuarioCarnet() {
  usuarioCarnet.value = null
}

function cerrarCarnetUsuario() {
  cerrarDialogo(dialogCarnetRef.value, limpiarUsuarioCarnet)
}

function imprimirCarnet() {
  window.print()
}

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

const empleadosActivos = computed(() =>
  empleadosOperativos.value.filter((u) => u.activo),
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

async function refrescarUsuariosYTurnos() {
  const tareas = [cargarUsuarios(), cargarTurnos()]
  if (filtroRol.value) {
    tareas.push(cargarCatalogoEmpleados())
  }
  await Promise.all(tareas)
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
    await refrescarUsuariosYTurnos()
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
      await refrescarUsuariosYTurnos()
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
  formTurno.empleado_id = empleadosActivos.value[0]?.id ?? empleadosOperativos.value[0]?.id ?? ''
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
    <div class="space-y-6" :class="{ 'no-print': Boolean(usuarioCarnet) }">
    <header class="flex flex-wrap items-end justify-between gap-3 border-b border-borde pb-4">
      <div>
        <p class="font-mono text-[0.6875rem] uppercase tracking-[0.12em] text-mist">
          Gestión de equipo
        </p>
        <h1 class="mt-1 font-serif text-3xl font-semibold tracking-tight text-espresso">
          Personal y Turnos
        </h1>
        <p class="mt-1 text-sm text-mist">
          Administración de cuentas por rol y programación de horarios laborales.
        </p>
      </div>

      <div
        role="tablist"
        aria-label="Secciones de personal"
        class="inline-flex rounded-[4px] border border-borde-fuerte bg-superficie p-0.5"
        @keydown="manejarTecladoTabs"
      >
        <button
          id="tab-personal-usuarios"
          type="button"
          role="tab"
          :tabindex="tabActiva === 'usuarios' ? 0 : -1"
          :aria-selected="tabActiva === 'usuarios'"
          aria-controls="panel-personal-usuarios"
          class="inline-flex items-center gap-1.5 rounded-[2px] px-3.5 py-1.5 text-xs font-semibold transition-colors"
          :class="tabActiva === 'usuarios' ? 'bg-midnight text-superficie' : 'text-mist hover:bg-papel-alt hover:text-espresso'"
          @click="cambiarTab('usuarios')"
        >
          <Users class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
          <span>Usuarios</span>
        </button>
        <button
          id="tab-personal-turnos"
          type="button"
          role="tab"
          :tabindex="tabActiva === 'turnos' ? 0 : -1"
          :aria-selected="tabActiva === 'turnos'"
          aria-controls="panel-personal-turnos"
          class="inline-flex items-center gap-1.5 rounded-[2px] px-3.5 py-1.5 text-xs font-semibold transition-colors"
          :class="tabActiva === 'turnos' ? 'bg-midnight text-superficie' : 'text-mist hover:bg-papel-alt hover:text-espresso'"
          @click="cambiarTab('turnos')"
        >
          <CalendarClock class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
          <span>Turnos</span>
        </button>
        <button
          id="tab-personal-horarios"
          type="button"
          role="tab"
          :tabindex="tabActiva === 'horarios' ? 0 : -1"
          :aria-selected="tabActiva === 'horarios'"
          aria-controls="panel-personal-horarios"
          class="inline-flex items-center gap-1.5 rounded-[2px] px-3.5 py-1.5 text-xs font-semibold transition-colors"
          :class="tabActiva === 'horarios' ? 'bg-midnight text-superficie' : 'text-mist hover:bg-papel-alt hover:text-espresso'"
          @click="cambiarTab('horarios')"
        >
          <Clock class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
          <span>Horario del negocio</span>
        </button>
      </div>
    </header>

    <div v-if="errorGeneral" role="alert" class="alerta-error">
      <AlertCircle class="h-4 w-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
      <span>{{ errorGeneral }}</span>
    </div>

    <div v-if="mensajeExito" role="status" class="alerta-exito">
      <CheckCircle2 class="h-4 w-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
      <span>{{ mensajeExito }}</span>
    </div>

    <!-- TAB HORARIO DEL NEGOCIO -->
    <HorarioNegocioPanel v-if="tabActiva === 'horarios'" />

    <!-- TAB USUARIOS -->
    <section
      v-if="tabActiva === 'usuarios'"
      id="panel-personal-usuarios"
      role="tabpanel"
      aria-labelledby="tab-personal-usuarios"
      class="space-y-4"
    >
      <div class="panel-editorial flex flex-wrap items-center justify-between gap-3 p-4">
        <div class="flex items-center gap-2.5">
          <label for="filtro-rol-usuario" class="label-editorial mb-0">
            Filtrar por rol
          </label>
          <select
            id="filtro-rol-usuario"
            v-model="filtroRol"
            class="input-editorial w-auto py-1.5 text-xs"
            @change="cargarUsuarios"
          >
            <option value="">Todos</option>
            <option value="gerente">Gerente</option>
            <option value="cajero">Cajero</option>
            <option value="invitado">Invitado</option>
          </select>
        </div>

        <button type="button" class="btn-primario text-xs" @click="abrirModalUsuarioCrear">
          <Plus class="h-4 w-4 text-parchment" :stroke-width="1.75" aria-hidden="true" />
          <span>Nuevo usuario</span>
        </button>
      </div>

      <div class="panel-editorial overflow-hidden">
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
                <td colspan="6" class="py-6 text-center font-mono text-xs text-mist">Cargando usuarios...</td>
              </tr>
              <tr v-else-if="usuarios.length === 0">
                <td colspan="6" class="py-6 text-center text-sm text-mist">No hay usuarios encontrados.</td>
              </tr>
              <tr v-for="u in usuarios" :key="u.id">
                <td class="whitespace-nowrap font-semibold text-espresso">{{ u.nombre }}</td>
                <td class="whitespace-nowrap font-mono text-xs text-mist">{{ u.email }}</td>
                <td class="whitespace-nowrap">
                  <span
                    class="rounded-[2px] border px-2 py-0.5 font-mono text-[0.6875rem] font-semibold"
                    :class="{
                      'border-midnight bg-midnight text-parchment': u.rol === 'gerente',
                      'border-advertencia-borde bg-advertencia-fondo text-advertencia': u.rol === 'cajero',
                      'border-borde bg-papel text-mist': u.rol === 'invitado',
                    }"
                  >
                    {{ etiquetaRol(u.rol) }}
                  </span>
                </td>
                <td class="text-xs text-mist">{{ u.cargo || '—' }}</td>
                <td class="whitespace-nowrap">
                  <span
                    class="rounded-[2px] border px-2 py-0.5 font-mono text-[0.6875rem] font-semibold"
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
                      @click="abrirCarnetUsuario(u)"
                    >
                      <ScanBarcode class="h-3.5 w-3.5 text-mist" :stroke-width="1.75" aria-hidden="true" />
                      <span>Carnet</span>
                    </button>
                    <button
                      type="button"
                      class="btn-secundario px-2.5 py-1 text-xs"
                      @click="abrirModalUsuarioEditar(u)"
                    >
                      <Pencil class="h-3.5 w-3.5 text-mist" :stroke-width="1.75" aria-hidden="true" />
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
    <section
      v-else
      id="panel-personal-turnos"
      role="tabpanel"
      aria-labelledby="tab-personal-turnos"
      class="space-y-4"
    >
      <div class="panel-editorial flex flex-wrap items-end justify-between gap-3 p-4">
        <div class="flex flex-wrap items-end gap-3">
          <div>
            <label for="filtro-turno-emp" class="label-editorial">Empleado</label>
            <select
              id="filtro-turno-emp"
              v-model="filtrosTurno.empleado_id"
              class="input-editorial w-auto py-1.5 text-xs"
              @change="cargarTurnos"
            >
              <option value="">Todos</option>
              <option v-for="emp in empleadosOperativos" :key="emp.id" :value="emp.id">
                {{ emp.nombre }} ({{ etiquetaRol(emp.rol) }})
              </option>
            </select>
          </div>

          <div>
            <label for="filtro-turno-fecha" class="label-editorial">Fecha</label>
            <input
              id="filtro-turno-fecha"
              v-model="filtrosTurno.fecha"
              type="date"
              class="input-editorial w-auto py-1.5 font-mono text-xs"
              @change="cargarTurnos"
            />
          </div>

          <button
            type="button"
            class="btn-secundario px-3 py-1.5 text-xs text-mist hover:text-espresso"
            @click="
              filtrosTurno.empleado_id = '';
              filtrosTurno.fecha = '';
              cargarTurnos();
            "
          >
            Limpiar
          </button>
        </div>

        <button type="button" class="btn-primario text-xs" @click="abrirModalTurnoCrear">
          <Plus class="h-4 w-4 text-parchment" :stroke-width="1.75" aria-hidden="true" />
          <span>Asignar turno</span>
        </button>
      </div>

      <div class="panel-editorial overflow-hidden">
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
                <td colspan="5" class="py-6 text-center font-mono text-xs text-mist">Cargando turnos...</td>
              </tr>
              <tr v-else-if="turnos.length === 0">
                <td colspan="5" class="py-6 text-center text-sm text-mist">No hay turnos registrados.</td>
              </tr>
              <tr v-for="t in turnos" :key="t.id">
                <td class="whitespace-nowrap font-mono text-xs font-semibold text-espresso">
                  {{ formatearFecha(t.fecha) }}
                </td>
                <td>
                  <p class="font-medium text-espresso">{{ t.empleado?.nombre || `Empleado #${t.empleado_id}` }}</p>
                  <p class="text-xs text-mist">{{ t.empleado?.cargo || etiquetaRol(t.empleado?.rol) }}</p>
                </td>
                <td class="whitespace-nowrap font-mono text-xs font-semibold text-midnight">
                  {{ normalizarHoraHM(t.hora_inicio) }} – {{ normalizarHoraHM(t.hora_fin) }}
                </td>
                <td class="text-xs text-mist">{{ t.observaciones || '—' }}</td>
                <td class="whitespace-nowrap text-right">
                  <div class="inline-flex gap-1.5">
                    <button
                      type="button"
                      class="btn-secundario px-2.5 py-1 text-xs"
                      @click="abrirModalTurnoEditar(t)"
                    >
                      <Pencil class="h-3.5 w-3.5 text-mist" :stroke-width="1.75" aria-hidden="true" />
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
        <h2 id="dialog-usuario-titulo" class="font-serif text-2xl font-semibold text-espresso">
          {{ modoEditarUsuario ? 'Editar usuario' : 'Nuevo usuario' }}
        </h2>
        <button
          type="button"
          class="inline-flex h-8 w-8 items-center justify-center rounded-[4px] border border-borde-fuerte text-espresso hover:bg-papel-alt"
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
          <label for="u-nombre" class="label-editorial">Nombre completo</label>
          <input
            id="u-nombre"
            v-model="formUsuario.nombre"
            type="text"
            minlength="2"
            maxlength="120"
            :pattern="PATRON_NOMBRE_PERSONA"
            :title="MENSAJE_NOMBRE_PERSONA"
            required
            autofocus
            class="input-editorial"
            @input="aplicarSanitizacionInput($event, sanitizarNombrePersona, (v) => (formUsuario.nombre = v))"
          />
        </div>

        <div>
          <label for="u-email" class="label-editorial">Correo electrónico</label>
          <input
            id="u-email"
            v-model="formUsuario.email"
            type="email"
            maxlength="150"
            required
            class="input-editorial"
          />
        </div>

        <div>
          <label for="u-pass" class="label-editorial">
            Contraseña {{ modoEditarUsuario ? '(vacío para conservar actual)' : '(mín. 8 caracteres)' }}
          </label>
          <input
            id="u-pass"
            v-model="formUsuario.password"
            type="password"
            minlength="8"
            :required="!modoEditarUsuario"
            class="input-editorial"
          />
        </div>

        <div class="grid gap-3 sm:grid-cols-2">
          <div>
            <label for="u-rol" class="label-editorial">Rol</label>
            <select id="u-rol" v-model="formUsuario.rol" class="input-editorial">
              <option value="gerente">Gerente</option>
              <option value="cajero">Cajero</option>
              <option value="invitado">Invitado</option>
            </select>
          </div>
          <div>
            <label for="u-cargo" class="label-editorial">Cargo (opcional)</label>
            <input
              id="u-cargo"
              v-model="formUsuario.cargo"
              type="text"
              minlength="2"
              maxlength="80"
              :pattern="PATRON_CARGO"
              :title="MENSAJE_CARGO"
              placeholder="Ej. Cajero Vespertino"
              class="input-editorial"
            />
          </div>
        </div>

        <label class="inline-flex cursor-pointer items-center gap-2 text-sm text-espresso">
          <input v-model="formUsuario.activo" type="checkbox" class="h-4 w-4 rounded-[2px] border-borde-fuerte" />
          <span>Cuenta activa</span>
        </label>

        <div class="flex justify-end gap-2 border-t border-borde pt-4">
          <button type="button" class="btn-secundario" @click="cerrarModalUsuario">Cancelar</button>
          <button type="submit" :disabled="guardandoUsuario" class="btn-primario">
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
        <h2 id="dialog-turno-titulo" class="font-serif text-2xl font-semibold text-espresso">
          {{ modoEditarTurno ? 'Editar turno' : 'Asignar nuevo turno' }}
        </h2>
        <button
          type="button"
          class="inline-flex h-8 w-8 items-center justify-center rounded-[4px] border border-borde-fuerte text-espresso hover:bg-papel-alt"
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
          <label for="t-emp" class="label-editorial">Empleado (Gerente o Cajero)</label>
          <select id="t-emp" v-model="formTurno.empleado_id" required autofocus class="input-editorial">
            <option v-for="emp in empleadosActivos" :key="emp.id" :value="emp.id">
              {{ emp.nombre }} ({{ etiquetaRol(emp.rol) }})
            </option>
          </select>
        </div>

        <div class="grid gap-3 sm:grid-cols-3">
          <div>
            <label for="t-fecha" class="label-editorial">Fecha</label>
            <input id="t-fecha" v-model="formTurno.fecha" type="date" required class="input-editorial font-mono" />
          </div>
          <div>
            <label for="t-inicio" class="label-editorial">Hora inicio</label>
            <input id="t-inicio" v-model="formTurno.hora_inicio" type="time" required class="input-editorial font-mono" />
          </div>
          <div>
            <label for="t-fin" class="label-editorial">Hora fin</label>
            <input id="t-fin" v-model="formTurno.hora_fin" type="time" required class="input-editorial font-mono" />
          </div>
        </div>

        <div>
          <label for="t-obs" class="label-editorial">Observaciones</label>
          <textarea id="t-obs" v-model="formTurno.observaciones" rows="2" maxlength="1000" class="input-editorial"></textarea>
        </div>

        <div class="flex justify-end gap-2 border-t border-borde pt-4">
          <button type="button" class="btn-secundario" @click="cerrarModalTurno">Cancelar</button>
          <button type="submit" :disabled="guardandoTurno" class="btn-primario">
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
      <h2 id="dialog-confirmar-eliminar-titulo" class="font-serif text-2xl font-semibold text-espresso">
        {{ objetivoEliminar?.tipo === 'usuario' ? '¿Eliminar usuario?' : '¿Eliminar turno?' }}
      </h2>
      <p class="mt-2 text-sm text-mist">
        Se eliminará <strong class="font-semibold text-espresso">{{ objetivoEliminar?.etiqueta }}</strong>.
        Esta acción no se puede deshacer.
      </p>
      <div class="mt-6 flex justify-end gap-2 border-t border-borde pt-4">
        <button type="button" autofocus class="btn-secundario" @click="cerrarModalEliminar">
          Cancelar
        </button>
        <button type="button" class="btn-peligro" @click="confirmarEliminacion">
          Eliminar
        </button>
      </div>
    </dialog>
    </div>

    <!-- Modal Carnet de Usuario con Código de Barras -->
    <dialog
      ref="dialogCarnetRef"
      closedby="any"
      aria-labelledby="dialog-carnet-titulo"
      class="dialog-editorial print-area"
      style="--dialog-max-w: 26rem"
      @cancel="manejarCancelDialogo($event, dialogCarnetRef, limpiarUsuarioCarnet)"
      @click="manejarClickBackdrop($event, dialogCarnetRef, limpiarUsuarioCarnet)"
    >
      <template v-if="usuarioCarnet">
        <div class="flex items-start justify-between gap-3 border-b border-borde pb-3">
          <div>
            <p class="font-mono text-[0.625rem] uppercase tracking-[0.14em] text-leather">
              Biblioteca Patolandia
            </p>
            <h2 id="dialog-carnet-titulo" class="mt-0.5 font-serif text-2xl font-semibold text-espresso">
              Carnet de identificación
            </h2>
          </div>
          <button
            type="button"
            class="no-print inline-flex h-8 w-8 items-center justify-center rounded-[4px] border border-borde-fuerte text-espresso hover:bg-papel-alt"
            aria-label="Cerrar carnet"
            @click="cerrarCarnetUsuario"
          >
            <X class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
          </button>
        </div>

        <div class="mt-4 rounded-[2px] border border-borde-fuerte bg-papel p-4">
          <div class="flex items-start justify-between gap-2">
            <div class="min-w-0">
              <p class="truncate font-serif text-xl font-semibold text-espresso">{{ usuarioCarnet.nombre }}</p>
              <p class="mt-0.5 truncate font-mono text-xs text-mist">{{ usuarioCarnet.email }}</p>
              <p v-if="usuarioCarnet.cargo" class="mt-1 text-xs text-espresso/80">{{ usuarioCarnet.cargo }}</p>
            </div>
            <span
              class="shrink-0 rounded-[2px] border px-2 py-0.5 font-mono text-[0.6875rem] font-semibold"
              :class="{
                'border-midnight bg-midnight text-parchment': usuarioCarnet.rol === 'gerente',
                'border-advertencia-borde bg-advertencia-fondo text-advertencia': usuarioCarnet.rol === 'cajero',
                'border-borde bg-superficie text-mist': usuarioCarnet.rol === 'invitado',
              }"
            >
              {{ etiquetaRol(usuarioCarnet.rol) }}
            </span>
          </div>

          <div class="mt-4 flex flex-col items-center justify-center rounded-[2px] border border-borde bg-white px-3 py-3">
            <CodigoBarrasSvg
              :valor="`USR-${usuarioCarnet.id}`"
              formato="CODE128"
              :alto="48"
              :ancho-barra="1.6"
              :tamano-fuente="13"
              :etiqueta-aria="`Código de carnet USR-${usuarioCarnet.id}`"
            />
          </div>

          <p class="mt-2.5 text-center text-[0.6875rem] text-mist">
            Escanea este código en POS o Pases para identificar al titular.
          </p>
        </div>

        <div class="no-print mt-5 flex justify-end gap-2 border-t border-borde pt-4">
          <button type="button" class="btn-secundario text-xs" @click="cerrarCarnetUsuario">
            Cerrar
          </button>
          <button type="button" class="btn-primario text-xs" @click="imprimirCarnet">
            <Printer class="h-3.5 w-3.5 text-parchment" :stroke-width="1.75" aria-hidden="true" />
            <span>Imprimir carnet</span>
          </button>
        </div>
      </template>
    </dialog>
  </div>
</template>
