<script setup>
import { onMounted, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import { ArrowUpRight, LogOut, Menu, Sparkles, X } from 'lucide-vue-next'
import { useAuthStore } from '../stores/authStore'
import { useCajaStore } from '../stores/cajaStore'
import { useHorariosStore } from '../stores/horariosStore'
import { rutaInicioPorRol } from '../router'
import { useAsistente } from '../utils/asistenteState'
import { abrirDialogo, cerrarDialogo, manejarCancelDialogo, manejarClickBackdrop } from '../utils/dialog'

const authStore = useAuthStore()
const cajaStore = useCajaStore()
const horariosStore = useHorariosStore()
const router = useRouter()
const route = useRoute()
const { abrirAsistente } = useAsistente()

onMounted(() => {
  horariosStore.cargarHorarios()
})

const menuMovilRef = ref(null)
const menuAbierto = ref(false)

function abrirMenuMovil() {
  menuAbierto.value = true
  abrirDialogo(menuMovilRef.value)
}

function cerrarMenuMovil() {
  cerrarDialogo(menuMovilRef.value, () => {
    menuAbierto.value = false
  })
}

watch(
  () => route.fullPath,
  () => {
    if (menuAbierto.value) {
      cerrarMenuMovil()
    }
  },
)

async function irASeccion(hash) {
  if (menuAbierto.value) {
    cerrarMenuMovil()
  }
  if (route.path !== '/catalogo' && route.path !== '/') {
    await router.push({ path: '/catalogo', hash })
    return
  }
  const el = document.querySelector(hash)
  if (el) {
    el.scrollIntoView({ behavior: 'smooth', block: 'start' })
  }
}

async function cerrarSesion() {
  if (menuAbierto.value) {
    cerrarMenuMovil()
  }
  await authStore.logout()
  cajaStore.limpiar()
  router.push('/catalogo')
}
</script>

<template>
  <div class="flex min-h-screen flex-col bg-papel text-espresso">
    <a
      href="#contenido-principal"
      class="no-print sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-[4px] focus:border focus:border-midnight focus:bg-superficie focus:px-3 py-2 text-sm font-medium text-midnight"
    >
      Saltar al contenido
    </a>

    <!-- Header Editorial Limpio (h-16 / 64px) -->
    <header class="no-print sticky top-0 z-30 h-16 border-b border-borde bg-papel/95 backdrop-blur-sm">
      <div class="mx-auto flex h-full max-w-7xl items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
        <!-- Izquierda: Monograma minimalista + Marca tipográfica -->
        <RouterLink
          to="/catalogo"
          class="group flex items-center gap-3 text-espresso"
        >
          <span
            class="flex h-8 w-8 items-center justify-center rounded-[2px] bg-midnight font-serif text-sm font-semibold tracking-wider text-parchment transition-colors group-hover:bg-midnight-elevated"
            aria-hidden="true"
          >
            BP
          </span>
          <span class="font-serif text-xl font-semibold tracking-tight text-espresso sm:text-[1.35rem]">
            Biblioteca Patolandia
          </span>
        </RouterLink>

        <!-- Centro: Enlaces discretos -->
        <nav aria-label="Navegación editorial" class="hidden items-center gap-7 lg:flex">
          <button
            type="button"
            class="text-sm font-medium text-espresso/80 transition-colors hover:text-espresso hover:underline hover:underline-offset-4"
            @click="irASeccion('#catalogo')"
          >
            Catálogo
          </button>
          <button
            type="button"
            class="text-sm font-medium text-espresso/80 transition-colors hover:text-espresso hover:underline hover:underline-offset-4"
            @click="irASeccion('#sala-de-lectura')"
          >
            Sala de Lectura
          </button>
          <button
            type="button"
            class="text-sm font-medium text-espresso/80 transition-colors hover:text-espresso hover:underline hover:underline-offset-4"
            @click="irASeccion('#horarios-ubicacion')"
          >
            Horarios y Ubicación
          </button>
        </nav>

        <!-- Derecha: Acciones de sesión y Asistente -->
        <div class="hidden items-center gap-4 lg:flex">
          <button
            type="button"
            class="inline-flex items-center gap-1.5 rounded-[4px] border border-borde-fuerte bg-superficie px-3 py-1.5 text-xs font-medium text-espresso transition-colors hover:border-midnight hover:bg-papel-alt"
            @click="abrirAsistente"
          >
            <Sparkles class="h-3.5 w-3.5 text-leather" :stroke-width="1.75" aria-hidden="true" />
            <span>Asistente IA</span>
          </button>

          <template v-if="authStore.estaAutenticado">
            <RouterLink
              v-if="authStore.esPersonalOperativo"
              :to="rutaInicioPorRol(authStore.rol)"
              class="inline-flex items-center gap-1 rounded-[4px] bg-midnight px-3.5 py-1.5 text-xs font-medium text-superficie transition-colors hover:bg-midnight-elevated"
            >
              <span>Panel interno</span>
              <ArrowUpRight class="h-3.5 w-3.5 text-parchment" :stroke-width="1.75" aria-hidden="true" />
            </RouterLink>

            <span class="text-xs font-medium text-espresso/80">
              {{ authStore.user?.nombre }}
            </span>

            <button
              type="button"
              class="inline-flex items-center gap-1 text-xs font-medium text-mist transition-colors hover:text-alerta"
              @click="cerrarSesion"
            >
              <LogOut class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
              <span>Salir</span>
            </button>
          </template>

          <template v-else>
            <RouterLink
              to="/login"
              class="text-sm font-medium text-espresso transition-colors hover:underline hover:underline-offset-4"
            >
              Iniciar sesión
            </RouterLink>
            <RouterLink
              to="/registro"
              class="inline-flex items-center justify-center rounded-[4px] bg-midnight px-4 py-2 text-sm font-medium text-superficie transition-colors hover:bg-midnight-elevated"
            >
              Registrarse
            </RouterLink>
          </template>
        </div>

        <!-- Botón menú móvil -->
        <div class="flex items-center gap-2 lg:hidden">
          <button
            type="button"
            class="inline-flex h-9 w-9 items-center justify-center rounded-[4px] border border-borde-fuerte bg-superficie text-leather"
            aria-label="Abrir Asistente IA"
            @click="abrirAsistente"
          >
            <Sparkles class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
          </button>
          <button
            type="button"
            class="inline-flex h-9 w-9 items-center justify-center rounded-[4px] border border-borde-fuerte bg-superficie text-espresso"
            :aria-expanded="menuAbierto"
            aria-label="Abrir menú"
            @click="abrirMenuMovil"
          >
            <Menu class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
          </button>
        </div>
      </div>
    </header>

    <!-- Drawer móvil público -->
    <dialog
      ref="menuMovilRef"
      closedby="any"
      aria-label="Menú de navegación"
      class="drawer-editorial drawer-editorial-left no-print"
      style="--drawer-max-w: 18rem"
      @cancel="manejarCancelDialogo($event, menuMovilRef, () => (menuAbierto = false))"
      @click="manejarClickBackdrop($event, menuMovilRef, () => (menuAbierto = false))"
    >
      <div class="flex h-16 items-center justify-between border-b border-borde-oscuro px-5">
        <span class="font-serif text-lg font-semibold text-superficie">Patolandia</span>
        <button
          type="button"
          class="inline-flex h-8 w-8 items-center justify-center rounded-[4px] text-parchment hover:bg-midnight-elevated"
          aria-label="Cerrar menú"
          @click="cerrarMenuMovil"
        >
          <X class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
        </button>
      </div>

      <nav class="flex-1 space-y-1 p-4" aria-label="Navegación móvil">
        <button
          type="button"
          class="block w-full rounded-[2px] px-3 py-2.5 text-left text-sm font-medium text-superficie/90 hover:bg-midnight-elevated"
          @click="irASeccion('#catalogo')"
        >
          Catálogo
        </button>
        <button
          type="button"
          class="block w-full rounded-[2px] px-3 py-2.5 text-left text-sm font-medium text-superficie/90 hover:bg-midnight-elevated"
          @click="irASeccion('#sala-de-lectura')"
        >
          Sala de Lectura
        </button>
        <button
          type="button"
          class="block w-full rounded-[2px] px-3 py-2.5 text-left text-sm font-medium text-superficie/90 hover:bg-midnight-elevated"
          @click="irASeccion('#horarios-ubicacion')"
        >
          Horarios y Ubicación
        </button>
      </nav>

      <div class="space-y-2 border-t border-borde-oscuro p-4">
        <template v-if="authStore.estaAutenticado">
          <p class="truncate text-xs text-parchment">{{ authStore.user?.nombre }}</p>
          <RouterLink
            v-if="authStore.esPersonalOperativo"
            :to="rutaInicioPorRol(authStore.rol)"
            class="flex w-full items-center justify-center gap-1.5 rounded-[4px] bg-parchment px-3 py-2 text-xs font-semibold text-midnight"
          >
            <span>Ir al Panel Interno</span>
            <ArrowUpRight class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
          </RouterLink>
          <button
            type="button"
            class="flex w-full items-center justify-center gap-1.5 rounded-[4px] border border-borde-oscuro px-3 py-2 text-xs font-medium text-superficie/85 hover:bg-midnight-elevated"
            @click="cerrarSesion"
          >
            <LogOut class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
            <span>Cerrar sesión</span>
          </button>
        </template>
        <template v-else>
          <RouterLink
            to="/login"
            class="block w-full rounded-[4px] border border-borde-oscuro px-3 py-2 text-center text-sm font-medium text-superficie hover:bg-midnight-elevated"
          >
            Iniciar sesión
          </RouterLink>
          <RouterLink
            to="/registro"
            class="block w-full rounded-[4px] bg-parchment px-3 py-2 text-center text-sm font-semibold text-midnight"
          >
            Registrarse
          </RouterLink>
        </template>
      </div>
    </dialog>

    <!-- Contenido principal -->
    <main id="contenido-principal" tabindex="-1" class="flex-1 focus:outline-none">
      <slot />
    </main>

    <!-- Footer Editorial (#111B2F) -->
    <footer id="horarios-ubicacion" class="no-print border-t border-borde-oscuro bg-midnight text-superficie">
      <div class="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
        <div class="grid gap-10 border-b border-borde-oscuro pb-10 md:grid-cols-12">
          <div class="md:col-span-5">
            <div class="flex items-center gap-3">
              <span class="flex h-8 w-8 items-center justify-center rounded-[2px] border border-parchment/40 font-serif text-sm font-semibold text-parchment">
                BP
              </span>
              <span class="font-serif text-2xl font-semibold tracking-tight text-superficie">
                Biblioteca Patolandia
              </span>
            </div>
            <p class="mt-3 max-w-sm text-sm leading-relaxed text-superficie/70">
              Librería independiente y sala de lectura silenciosa en La Paz. Fondo editorial curado para compra directa y consulta en sala.
            </p>
          </div>

          <div class="md:col-span-4">
            <h2 class="font-mono text-[0.6875rem] font-medium uppercase tracking-[0.12em] text-parchment">
              Horarios y Ubicación
            </h2>
            <dl class="mt-4 space-y-2 text-sm text-superficie/80">
              <div
                v-for="grupo in horariosStore.gruposResumen"
                :key="grupo.etiqueta"
                class="flex justify-between gap-4 border-b border-borde-oscuro/60 pb-2"
              >
                <dt class="text-superficie/60">{{ grupo.etiqueta }}</dt>
                <dd class="font-mono text-xs text-superficie">{{ grupo.horario }}</dd>
              </div>
              <div class="pt-1 text-xs text-superficie/65">
                Zona Sopocachi, Calle Pedro Salazar · La Paz, Bolivia
              </div>
            </dl>
          </div>

          <div class="md:col-span-3">
            <h2 class="font-mono text-[0.6875rem] font-medium uppercase tracking-[0.12em] text-parchment">
              Navegación
            </h2>
            <ul class="mt-4 space-y-2.5 text-sm">
              <li>
                <button
                  type="button"
                  class="text-superficie/80 transition-colors hover:text-parchment"
                  @click="irASeccion('#catalogo')"
                >
                  Explorar catálogo
                </button>
              </li>
              <li>
                <button
                  type="button"
                  class="text-superficie/80 transition-colors hover:text-parchment"
                  @click="irASeccion('#sala-de-lectura')"
                >
                  Pases de Sala de Lectura
                </button>
              </li>
              <li>
                <button
                  type="button"
                  class="text-superficie/80 transition-colors hover:text-parchment"
                  @click="abrirAsistente"
                >
                  Consultar al Asistente IA
                </button>
              </li>
              <li class="pt-2">
                <RouterLink
                  :to="authStore.esPersonalOperativo ? rutaInicioPorRol(authStore.rol) : '/login'"
                  class="inline-flex items-center gap-1 font-mono text-xs uppercase tracking-wider text-parchment hover:underline"
                >
                  <span>Acceso sistema interno</span>
                  <ArrowUpRight class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
                </RouterLink>
              </li>
            </ul>
          </div>
        </div>

        <div class="mt-6 flex flex-wrap items-center justify-between gap-3 font-mono text-[0.6875rem] text-superficie/50">
          <span>© {{ new Date().getFullYear() }} Biblioteca Patolandia · Archivo y Librería</span>
          <span>Precios expresados en Bolivianos (Bs)</span>
        </div>
      </div>
    </footer>
  </div>
</template>
