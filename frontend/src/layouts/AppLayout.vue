<script setup>
import { computed, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import {
  BarChart3,
  BookOpen,
  CalendarClock,
  ChevronLeft,
  ChevronRight,
  ClipboardCheck,
  ExternalLink,
  LogOut,
  Menu,
  ShoppingBag,
  Sparkles,
  Ticket,
  TrendingUp,
  Users,
  Wallet,
  X,
} from 'lucide-vue-next'
import CajaStatusBanner from '../components/CajaStatusBanner.vue'
import { useAuthStore } from '../stores/authStore'
import { useCajaStore } from '../stores/cajaStore'
import { useAsistente } from '../utils/asistenteState'
import { abrirDialogo, cerrarDialogo, manejarCancelDialogo, manejarClickBackdrop } from '../utils/dialog'
import { etiquetaRol } from '../utils/format'

const authStore = useAuthStore()
const cajaStore = useCajaStore()
const route = useRoute()
const router = useRouter()
const { abrirAsistente } = useAsistente()

const sidebarColapsado = ref(false)
const drawerMovilRef = ref(null)
const drawerMovilAbierto = ref(false)

const esVistaPos = computed(() => route.path === '/pos')

const gruposNavegacion = computed(() => {
  const grupos = []

  if (authStore.esPersonalOperativo) {
    grupos.push({
      titulo: 'OPERACIÓN',
      items: [
        { to: '/pos', label: 'POS Ventas', icon: ShoppingBag },
        { to: '/caja', label: 'Caja', icon: Wallet },
        { to: '/pases', label: 'Pases Sala', icon: Ticket },
      ],
    })
  }

  const catalogoEquipo = []
  if (authStore.esGerente) {
    catalogoEquipo.push(
      { to: '/admin/libros', label: 'Libros', icon: BookOpen },
      { to: '/admin/auditoria', label: 'Auditoría Física', icon: ClipboardCheck },
      { to: '/admin/usuarios', label: 'Personal y Turnos', icon: Users },
    )
  }
  if (authStore.esPersonalOperativo) {
    catalogoEquipo.push({ to: '/mis-turnos', label: 'Mis Turnos', icon: CalendarClock })
  }
  catalogoEquipo.push({ to: '/catalogo', label: 'Ver Catálogo Público', icon: ExternalLink })

  grupos.push({
    titulo: 'CATÁLOGO Y EQUIPO',
    items: catalogoEquipo,
  })

  if (authStore.esGerente) {
    grupos.push({
      titulo: 'INTELIGENCIA',
      items: [
        { to: '/admin/reportes', label: 'Reportes', icon: BarChart3 },
        { to: '/admin/predicciones', label: 'Predicciones IA', icon: TrendingUp },
      ],
    })
  }

  return grupos
})

function esRutaActiva(to) {
  if (to === '/admin/usuarios') {
    return route.path === '/admin/usuarios' || route.path === '/admin/turnos'
  }
  return route.path === to
}

function abrirDrawerMovil() {
  drawerMovilAbierto.value = true
  abrirDialogo(drawerMovilRef.value)
}

function cerrarDrawerMovil() {
  cerrarDialogo(drawerMovilRef.value, () => {
    drawerMovilAbierto.value = false
  })
}

watch(
  () => route.fullPath,
  () => {
    if (drawerMovilAbierto.value) {
      cerrarDrawerMovil()
    }
  },
)

function abrirAsistenteDesdeSidebar() {
  if (drawerMovilAbierto.value) {
    cerrarDrawerMovil()
  }
  abrirAsistente()
}

async function cerrarSesion() {
  if (drawerMovilAbierto.value) {
    cerrarDrawerMovil()
  }
  await authStore.logout()
  cajaStore.limpiar()
  router.push('/catalogo')
}
</script>

<template>
  <div class="print-shell flex h-screen w-full overflow-hidden bg-papel text-espresso">
    <a
      href="#contenido-principal"
      class="no-print sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-[4px] focus:border focus:border-midnight focus:bg-superficie focus:px-3 focus:py-2 text-sm font-medium text-midnight"
    >
      Saltar al contenido
    </a>
    <!-- Sidebar Desktop (#111B2F, 240px expandido / 68px colapsado) -->
    <aside
      aria-label="Navegación del panel interno"
      class="no-print hidden h-screen shrink-0 flex-col border-r border-borde-oscuro bg-midnight text-superficie transition-[width] duration-200 lg:flex"
      :class="sidebarColapsado ? 'w-[68px]' : 'w-[240px]'"
    >
      <!-- Cabecera Sidebar -->
      <div class="flex h-12 shrink-0 items-center justify-between border-b border-borde-oscuro px-3">
        <RouterLink
          to="/pos"
          class="flex min-w-0 items-center gap-2.5 overflow-hidden"
          :title="sidebarColapsado ? 'Biblioteca Patolandia' : undefined"
        >
          <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-[2px] border border-parchment/40 bg-midnight-elevated font-serif text-xs font-semibold text-parchment">
            BP
          </span>
          <span
            v-if="!sidebarColapsado"
            class="truncate font-serif text-base font-semibold tracking-tight text-superficie"
          >
            Patolandia
          </span>
        </RouterLink>

        <button
          type="button"
          class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-[4px] text-parchment/70 transition-colors hover:bg-midnight-elevated hover:text-parchment"
          :aria-label="sidebarColapsado ? 'Expandir menú lateral' : 'Colapsar menú lateral'"
          :title="sidebarColapsado ? 'Expandir menú' : 'Colapsar menú'"
          @click="sidebarColapsado = !sidebarColapsado"
        >
          <ChevronRight v-if="sidebarColapsado" class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
          <ChevronLeft v-else class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
        </button>
      </div>

      <!-- Grupos de navegación -->
      <nav class="scroller-oscuro flex-1 overflow-y-auto py-4">
        <div
          v-for="(grupo, gIdx) in gruposNavegacion"
          :key="grupo.titulo"
          :class="gIdx > 0 ? 'mt-5' : ''"
        >
          <p
            v-if="!sidebarColapsado"
            class="mb-1.5 px-4 font-mono text-[0.625rem] font-medium uppercase tracking-[0.12em] text-parchment/55"
          >
            {{ grupo.titulo }}
          </p>
          <div v-else class="mx-3 mb-2 border-t border-borde-oscuro/60" aria-hidden="true"></div>

          <ul class="space-y-0.5">
            <li v-for="item in grupo.items" :key="item.to">
              <RouterLink
                :to="item.to"
                :aria-current="esRutaActiva(item.to) ? 'page' : undefined"
                :title="sidebarColapsado ? item.label : undefined"
                class="relative flex items-center gap-3 whitespace-nowrap px-4 py-2 text-[0.8125rem] font-medium transition-colors"
                :class="[
                  esRutaActiva(item.to)
                    ? 'bg-parchment/10 text-superficie'
                    : 'text-superficie/70 hover:bg-midnight-elevated hover:text-superficie',
                  sidebarColapsado ? 'justify-center px-0' : '',
                ]"
              >
                <span
                  v-if="esRutaActiva(item.to)"
                  class="absolute inset-y-0 left-0 w-[2px] bg-parchment"
                  aria-hidden="true"
                ></span>
                <component
                  :is="item.icon"
                  class="h-4 w-4 shrink-0"
                  :class="esRutaActiva(item.to) ? 'text-parchment' : 'text-superficie/55'"
                  :stroke-width="1.75"
                  aria-hidden="true"
                />
                <span v-if="!sidebarColapsado" class="truncate">{{ item.label }}</span>
              </RouterLink>
            </li>
          </ul>
        </div>
      </nav>

      <!-- Anclaje del Asistente IA + Perfil limpio al pie -->
      <div class="shrink-0 border-t border-borde-oscuro p-3">
        <button
          type="button"
          :title="sidebarColapsado ? 'Asistente IA' : undefined"
          class="flex w-full items-center gap-2.5 whitespace-nowrap rounded-[4px] border border-parchment/25 bg-midnight-elevated px-3 py-2 text-xs font-medium text-parchment transition-colors hover:border-parchment/50 hover:text-superficie"
          :class="sidebarColapsado ? 'justify-center px-0' : ''"
          @click="abrirAsistenteDesdeSidebar"
        >
          <Sparkles class="h-4 w-4 shrink-0 text-parchment" :stroke-width="1.75" aria-hidden="true" />
          <span v-if="!sidebarColapsado" class="truncate">Asistente IA</span>
        </button>

        <div
          class="mt-3 flex items-center justify-between gap-2 border-t border-borde-oscuro pt-3"
          :class="sidebarColapsado ? 'flex-col' : ''"
        >
          <div v-if="!sidebarColapsado" class="min-w-0 flex-1">
            <p class="truncate text-xs font-semibold text-superficie">
              {{ authStore.user?.nombre }}
            </p>
            <span class="mt-1 inline-block rounded-[2px] border border-parchment/35 bg-parchment/10 px-1.5 py-0.5 font-mono text-[0.625rem] font-medium uppercase tracking-wider text-parchment">
              {{ etiquetaRol(authStore.rol) }}
            </span>
          </div>

          <button
            type="button"
            class="inline-flex h-8 shrink-0 items-center justify-center gap-1 rounded-[4px] border border-borde-oscuro px-2 text-xs font-medium text-superficie/75 transition-colors hover:border-parchment/40 hover:bg-midnight-elevated hover:text-superficie"
            :title="sidebarColapsado ? 'Salir' : 'Cerrar sesión'"
            @click="cerrarSesion"
          >
            <LogOut class="h-3.5 w-3.5 shrink-0" :stroke-width="1.75" aria-hidden="true" />
            <span v-if="!sidebarColapsado">Salir</span>
          </button>
        </div>
      </div>
    </aside>

    <!-- Drawer Sidebar Móvil/Tablet (< lg) -->
    <dialog
      ref="drawerMovilRef"
      closedby="any"
      aria-label="Menú del panel interno"
      class="drawer-editorial drawer-editorial-left no-print lg:hidden"
      style="--drawer-max-w: 16.5rem"
      @cancel="manejarCancelDialogo($event, drawerMovilRef, () => (drawerMovilAbierto = false))"
      @click="manejarClickBackdrop($event, drawerMovilRef, () => (drawerMovilAbierto = false))"
    >
      <div class="flex h-12 shrink-0 items-center justify-between border-b border-borde-oscuro px-4">
        <div class="flex items-center gap-2.5">
          <span class="flex h-7 w-7 items-center justify-center rounded-[2px] border border-parchment/40 font-serif text-xs font-semibold text-parchment">
            BP
          </span>
          <span class="font-serif text-base font-semibold text-superficie">Patolandia</span>
        </div>
        <button
          type="button"
          class="inline-flex h-8 w-8 items-center justify-center rounded-[4px] text-parchment hover:bg-midnight-elevated"
          aria-label="Cerrar menú"
          @click="cerrarDrawerMovil"
        >
          <X class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
        </button>
      </div>

      <nav class="scroller-oscuro flex-1 overflow-y-auto py-4">
        <div
          v-for="(grupo, gIdx) in gruposNavegacion"
          :key="grupo.titulo"
          :class="gIdx > 0 ? 'mt-5' : ''"
        >
          <p class="mb-1.5 px-4 font-mono text-[0.625rem] font-medium uppercase tracking-[0.12em] text-parchment/55">
            {{ grupo.titulo }}
          </p>
          <ul class="space-y-0.5">
            <li v-for="item in grupo.items" :key="item.to">
              <RouterLink
                :to="item.to"
                :aria-current="esRutaActiva(item.to) ? 'page' : undefined"
                class="relative flex items-center gap-3 whitespace-nowrap px-4 py-2.5 text-sm font-medium transition-colors"
                :class="
                  esRutaActiva(item.to)
                    ? 'bg-parchment/10 text-superficie'
                    : 'text-superficie/75 hover:bg-midnight-elevated hover:text-superficie'
                "
              >
                <span
                  v-if="esRutaActiva(item.to)"
                  class="absolute inset-y-0 left-0 w-[2px] bg-parchment"
                  aria-hidden="true"
                ></span>
                <component
                  :is="item.icon"
                  class="h-4 w-4 shrink-0"
                  :class="esRutaActiva(item.to) ? 'text-parchment' : 'text-superficie/55'"
                  :stroke-width="1.75"
                  aria-hidden="true"
                />
                <span>{{ item.label }}</span>
              </RouterLink>
            </li>
          </ul>
        </div>
      </nav>

      <div class="shrink-0 space-y-3 border-t border-borde-oscuro p-3">
        <button
          type="button"
          class="flex w-full items-center gap-2.5 rounded-[4px] border border-parchment/25 bg-midnight-elevated px-3 py-2 text-xs font-medium text-parchment"
          @click="abrirAsistenteDesdeSidebar"
        >
          <Sparkles class="h-4 w-4 text-parchment" :stroke-width="1.75" aria-hidden="true" />
          <span>Asistente IA</span>
        </button>

        <div class="flex items-center justify-between gap-2 border-t border-borde-oscuro pt-3">
          <div class="min-w-0">
            <p class="truncate text-xs font-semibold text-superficie">{{ authStore.user?.nombre }}</p>
            <span class="mt-0.5 inline-block rounded-[2px] border border-parchment/35 bg-parchment/10 px-1.5 py-0.5 font-mono text-[0.625rem] uppercase text-parchment">
              {{ etiquetaRol(authStore.rol) }}
            </span>
          </div>
          <button
            type="button"
            class="inline-flex h-8 items-center gap-1 rounded-[4px] border border-borde-oscuro px-2.5 text-xs font-medium text-superficie/80 hover:bg-midnight-elevated"
            @click="cerrarSesion"
          >
            <LogOut class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
            <span>Salir</span>
          </button>
        </div>
      </div>
    </dialog>

    <!-- Área Principal (flex-1 flex flex-col h-screen overflow-hidden) -->
    <div class="flex min-w-0 flex-1 flex-col overflow-hidden bg-papel">
      <!-- Topbar Móvil (< lg) -->
      <header class="no-print flex h-12 shrink-0 items-center justify-between border-b border-borde-oscuro bg-midnight px-4 text-superficie lg:hidden">
        <div class="flex items-center gap-2.5">
          <button
            type="button"
            class="inline-flex h-8 w-8 items-center justify-center rounded-[4px] border border-borde-oscuro text-parchment"
            :aria-expanded="drawerMovilAbierto"
            aria-label="Abrir navegación"
            @click="abrirDrawerMovil"
          >
            <Menu class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
          </button>
          <span class="font-serif text-base font-semibold text-superficie">Biblioteca Patolandia</span>
        </div>

        <button
          type="button"
          class="inline-flex items-center gap-1.5 rounded-[4px] border border-parchment/30 bg-midnight-elevated px-2.5 py-1 text-xs font-medium text-parchment"
          @click="abrirAsistente"
        >
          <Sparkles class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
          <span>IA</span>
        </button>
      </header>

      <!-- Barra Compacta de Estado de Caja (h-12) -->
      <CajaStatusBanner />

      <!-- Contenido de la vista -->
      <main
        id="contenido-principal"
        tabindex="-1"
        class="min-h-0 flex-1 focus:outline-none"
        :class="esVistaPos ? 'flex flex-col overflow-hidden' : 'scroller-papel overflow-y-auto px-4 py-6 sm:px-6 lg:px-8'"
      >
        <div v-if="!esVistaPos" class="mx-auto max-w-7xl">
          <slot />
        </div>
        <slot v-else />
      </main>
    </div>
  </div>
</template>
