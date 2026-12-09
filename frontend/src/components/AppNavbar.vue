<script setup>
import { computed, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import { BookOpen, LogOut, Menu, X } from 'lucide-vue-next'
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
      { to: '/mis-turnos', label: 'Mis Turnos', visible: true },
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
  <header class="sticky top-0 z-30 border-b border-[#E7E2D8] bg-[#FFFFFF]">
    <div class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-3 sm:px-6 lg:px-8">
      <RouterLink
        to="/catalogo"
        class="flex items-center gap-3 rounded-md text-[#1C1917] transition hover:opacity-90"
      >
        <span class="flex h-9 w-9 items-center justify-center rounded-md bg-[#1B4332] text-white">
          <BookOpen class="h-5 w-5" :stroke-width="1.75" aria-hidden="true" />
        </span>
        <div class="leading-tight">
          <span class="block font-serif text-lg font-semibold tracking-tight text-[#1C1917]">Biblioteca Patolandia</span>
          <span class="block text-[11px] font-medium tracking-wide text-[#57534E]">Librería &amp; Sala de Lectura</span>
        </div>
      </RouterLink>

      <nav aria-label="Navegación principal" class="hidden lg:flex lg:items-center lg:gap-1">
        <RouterLink
          v-for="item in enlaces"
          :key="item.to"
          :to="item.to"
          :aria-current="esRutaActiva(item.to) ? 'page' : undefined"
          class="rounded-md px-3 py-1.5 text-sm font-medium transition-colors"
          :class="
            esRutaActiva(item.to)
              ? 'border border-[#E7E2D8] bg-[#F5F2EB] font-semibold text-[#1B4332]'
              : 'border border-transparent text-[#57534E] hover:bg-[#F5F2EB] hover:text-[#1C1917]'
          "
        >
          {{ item.label }}
        </RouterLink>
      </nav>

      <div class="hidden lg:flex lg:items-center lg:gap-2.5">
        <template v-if="authStore.estaAutenticado">
          <div class="flex items-center gap-2 rounded-md border border-[#E7E2D8] bg-[#FAF8F5] px-3 py-1.5">
            <span class="text-xs font-medium text-[#1C1917]">{{ authStore.user?.nombre }}</span>
            <span
              class="rounded-md border px-2 py-0.5 text-[11px] font-semibold"
              :class="{
                'border-[#BBDEC8] bg-[#EEF6F1] text-[#1B4332]': authStore.esGerente,
                'border-[#FDE68A] bg-[#FEF3C7] text-[#B45309]': authStore.esCajero,
                'border-[#E7E2D8] bg-[#FFFFFF] text-[#57534E]': authStore.esInvitado,
              }"
            >
              {{ etiquetaRol(authStore.rol) }}
            </span>
          </div>
          <button
            type="button"
            class="inline-flex items-center gap-1.5 rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-1.5 text-sm font-medium text-[#1C1917] transition hover:bg-[#F5F2EB] hover:text-[#991B1B]"
            @click="cerrarSesion"
          >
            <LogOut class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
            <span>Salir</span>
          </button>
        </template>
        <template v-else>
          <RouterLink
            to="/login"
            class="rounded-md border border-transparent px-3 py-1.5 text-sm font-medium text-[#1C1917] transition hover:bg-[#F5F2EB]"
          >
            Iniciar sesión
          </RouterLink>
          <RouterLink
            to="/registro"
            class="rounded-md bg-[#1B4332] px-3.5 py-1.5 text-sm font-semibold text-white transition hover:bg-[#143326]"
          >
            Registrarse
          </RouterLink>
        </template>
      </div>

      <button
        type="button"
        class="inline-flex items-center justify-center rounded-md border border-[#E7E2D8] bg-[#FFFFFF] p-2 text-[#1C1917] hover:bg-[#F5F2EB] lg:hidden"
        :aria-expanded="menuMovilAbierto"
        aria-controls="menu-movil"
        aria-label="Abrir menú de navegación"
        @click="menuMovilAbierto = !menuMovilAbierto"
      >
        <Menu v-if="!menuMovilAbierto" class="h-5 w-5" :stroke-width="1.75" aria-hidden="true" />
        <X v-else class="h-5 w-5" :stroke-width="1.75" aria-hidden="true" />
      </button>
    </div>

    <div v-if="menuMovilAbierto" id="menu-movil" class="border-t border-[#E7E2D8] bg-[#FAF8F5] px-4 py-3 lg:hidden">
      <nav aria-label="Navegación móvil" class="flex flex-col gap-1">
        <RouterLink
          v-for="item in enlaces"
          :key="item.to"
          :to="item.to"
          :aria-current="esRutaActiva(item.to) ? 'page' : undefined"
          class="rounded-md px-3 py-2.5 text-sm font-medium transition-colors"
          :class="
            esRutaActiva(item.to)
              ? 'border border-[#E7E2D8] bg-[#FFFFFF] font-semibold text-[#1B4332]'
              : 'text-[#57534E] hover:bg-[#F5F2EB] hover:text-[#1C1917]'
          "
        >
          {{ item.label }}
        </RouterLink>
      </nav>

      <div class="mt-3 border-t border-[#E7E2D8] pt-3">
        <template v-if="authStore.estaAutenticado">
          <div class="mb-2.5 flex items-center justify-between text-sm">
            <span class="font-medium text-[#1C1917]">{{ authStore.user?.nombre }}</span>
            <span class="rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-2.5 py-0.5 text-xs font-semibold text-[#57534E]">
              {{ etiquetaRol(authStore.rol) }}
            </span>
          </div>
          <button
            type="button"
            class="inline-flex w-full items-center justify-center gap-1.5 rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-2 text-sm font-medium text-[#991B1B] hover:bg-[#FEF2F2]"
            @click="cerrarSesion"
          >
            <LogOut class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
            <span>Cerrar sesión</span>
          </button>
        </template>
        <div v-else class="flex gap-2">
          <RouterLink
            to="/login"
            class="flex-1 rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3 py-2 text-center text-sm font-medium text-[#1C1917] hover:bg-[#F5F2EB]"
          >
            Iniciar sesión
          </RouterLink>
          <RouterLink
            to="/registro"
            class="flex-1 rounded-md bg-[#1B4332] px-3 py-2 text-center text-sm font-semibold text-white hover:bg-[#143326]"
          >
            Registrarse
          </RouterLink>
        </div>
      </div>
    </div>
  </header>
</template>
