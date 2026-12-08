<script setup>
import { computed, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '../stores/authStore'
import { useCajaStore } from '../stores/cajaStore'
import { etiquetaRol } from '../utils/format'

const authStore = useAuthStore()
const cajaStore = useCajaStore()
const router = useRouter()
const route = useRoute()

const menuMovilAbierto = ref(false)

watch(
  () => route.fullPath,
  () => {
    menuMovilAbierto.value = false
  },
)

const enlaces = computed(() => {
  const items = [
    { to: '/catalogo', label: 'Catálogo', visible: true },
  ]

  if (authStore.esPersonalOperativo) {
    items.push(
      { to: '/pos', label: 'POS Ventas', visible: true },
      { to: '/caja', label: 'Caja', visible: true },
      { to: '/pases', label: 'Pases Sala', visible: true },
    )
  }

  if (authStore.esGerente) {
    items.push(
      { to: '/admin/libros', label: 'Libros', visible: true },
      { to: '/admin/usuarios', label: 'Personal y Turnos', visible: true },
      { to: '/admin/reportes', label: 'Reportes', visible: true },
      { to: '/admin/predicciones', label: 'Predicciones IA', visible: true },
    )
  }

  return items.filter((item) => item.visible)
})

function esRutaActiva(to) {
  if (to === '/catalogo') {
    return route.path === '/' || route.path === '/catalogo' || route.path.startsWith('/libros/')
  }
  if (to === '/admin/usuarios') {
    return route.path === '/admin/usuarios' || route.path === '/admin/turnos'
  }
  return route.path === to
}

async function cerrarSesion() {
  await authStore.logout()
  cajaStore.limpiar()
  router.push('/catalogo')
}
</script>

<template>
  <header class="sticky top-0 z-30 border-b border-slate-200 bg-white/95 backdrop-blur">
    <div class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-3 sm:px-6 lg:px-8">
      <RouterLink
        to="/catalogo"
        class="flex items-center gap-2.5 rounded-lg text-slate-900 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600"
      >
        <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-indigo-600 text-white shadow-sm">
          <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253" />
          </svg>
        </span>
        <div class="leading-tight">
          <span class="block text-base font-bold tracking-tight">Patolandia</span>
          <span class="block text-[11px] font-medium text-slate-500">Librería &amp; Sala de Lectura</span>
        </div>
      </RouterLink>

      <nav aria-label="Navegación principal" class="hidden lg:flex lg:items-center lg:gap-1">
        <RouterLink
          v-for="item in enlaces"
          :key="item.to"
          :to="item.to"
          :aria-current="esRutaActiva(item.to) ? 'page' : undefined"
          class="rounded-lg px-3 py-2 text-sm font-medium transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600"
          :class="
            esRutaActiva(item.to)
              ? 'bg-indigo-50 text-indigo-700 ring-1 ring-inset ring-indigo-200'
              : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'
          "
        >
          {{ item.label }}
        </RouterLink>
      </nav>

      <div class="hidden lg:flex lg:items-center lg:gap-3">
        <template v-if="authStore.estaAutenticado">
          <div class="flex items-center gap-2 rounded-full border border-slate-200 bg-slate-50 px-3 py-1">
            <span class="text-xs font-medium text-slate-700">{{ authStore.user?.nombre }}</span>
            <span
              class="rounded-full px-2 py-0.5 text-[11px] font-semibold"
              :class="{
                'bg-indigo-100 text-indigo-800': authStore.esGerente,
                'bg-emerald-100 text-emerald-800': authStore.esCajero,
                'bg-slate-200 text-slate-700': authStore.esInvitado,
              }"
            >
              {{ etiquetaRol(authStore.rol) }}
            </span>
          </div>
          <button
            type="button"
            class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-sm font-medium text-slate-700 transition hover:bg-slate-50 hover:text-rose-700"
            @click="cerrarSesion"
          >
            Salir
          </button>
        </template>
        <template v-else>
          <RouterLink
            to="/login"
            class="rounded-lg px-3 py-1.5 text-sm font-medium text-slate-700 transition hover:bg-slate-100"
          >
            Iniciar sesión
          </RouterLink>
          <RouterLink
            to="/registro"
            class="rounded-lg bg-indigo-600 px-3.5 py-1.5 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-700"
          >
            Registrarse
          </RouterLink>
        </template>
      </div>

      <button
        type="button"
        class="inline-flex items-center justify-center rounded-lg border border-slate-200 p-2 text-slate-700 hover:bg-slate-100 lg:hidden"
        :aria-expanded="menuMovilAbierto"
        aria-controls="menu-movil"
        aria-label="Abrir menú de navegación"
        @click="menuMovilAbierto = !menuMovilAbierto"
      >
        <svg v-if="!menuMovilAbierto" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
        </svg>
        <svg v-else class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
        </svg>
      </button>
    </div>

    <div v-if="menuMovilAbierto" id="menu-movil" class="border-t border-slate-200 bg-white px-4 py-3 lg:hidden">
      <nav aria-label="Navegación móvil" class="flex flex-col gap-1">
        <RouterLink
          v-for="item in enlaces"
          :key="item.to"
          :to="item.to"
          :aria-current="esRutaActiva(item.to) ? 'page' : undefined"
          class="rounded-lg px-3 py-2.5 text-sm font-medium"
          :class="
            esRutaActiva(item.to)
              ? 'bg-indigo-50 text-indigo-700'
              : 'text-slate-700 hover:bg-slate-100'
          "
        >
          {{ item.label }}
        </RouterLink>
      </nav>

      <div class="mt-3 border-t border-slate-100 pt-3">
        <template v-if="authStore.estaAutenticado">
          <div class="mb-2 flex items-center justify-between text-sm">
            <span class="font-medium text-slate-800">{{ authStore.user?.nombre }}</span>
            <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700">
              {{ etiquetaRol(authStore.rol) }}
            </span>
          </div>
          <button
            type="button"
            class="w-full rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm font-medium text-rose-700"
            @click="cerrarSesion"
          >
            Cerrar sesión
          </button>
        </template>
        <div v-else class="flex gap-2">
          <RouterLink
            to="/login"
            class="flex-1 rounded-lg border border-slate-200 px-3 py-2 text-center text-sm font-medium text-slate-700"
          >
            Iniciar sesión
          </RouterLink>
          <RouterLink
            to="/registro"
            class="flex-1 rounded-lg bg-indigo-600 px-3 py-2 text-center text-sm font-semibold text-white"
          >
            Registrarse
          </RouterLink>
        </div>
      </div>
    </div>
  </header>
</template>
