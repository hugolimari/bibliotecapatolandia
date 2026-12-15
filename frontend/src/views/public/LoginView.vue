<script setup>
import { reactive, ref } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import { Eye, EyeOff, KeyRound, LogIn } from 'lucide-vue-next'
import { useAuthStore } from '../../stores/authStore'
import { useCajaStore } from '../../stores/cajaStore'
import { rutaInicioPorRol } from '../../router'

const authStore = useAuthStore()
const cajaStore = useCajaStore()
const router = useRouter()
const route = useRoute()

const form = reactive({
  email: '',
  password: '',
})

const mostrarPassword = ref(false)
const errorLocal = ref('')

const mostrarCuentasDemo =
  import.meta.env.DEV || import.meta.env.VITE_SHOW_DEMO_ACCOUNTS === 'true'

const cuentasDemo = mostrarCuentasDemo
  ? [
      { rol: 'Gerente', email: 'gerente@patolandia.bo', password: 'Gerente123!' },
      { rol: 'Cajero', email: 'cajero1@patolandia.bo', password: 'Cajero123!' },
      { rol: 'Invitado', email: 'invitado@patolandia.bo', password: 'Invitado123!' },
    ]
  : []

function autocompletar(cuenta) {
  form.email = cuenta.email
  form.password = cuenta.password
  errorLocal.value = ''
}

function obtenerRedirectSeguro(raw) {
  if (typeof raw !== 'string') return null
  const limpio = raw.trim()
  if (!limpio.startsWith('/') || limpio.startsWith('//') || limpio.startsWith('/\\')) {
    return null
  }
  return limpio
}

async function iniciarSesion() {
  errorLocal.value = ''
  try {
    const user = await authStore.login({
      email: form.email.trim(),
      password: form.password,
    })

    if (user.rol === 'gerente' || user.rol === 'cajero') {
      await cajaStore.cargarCajaActual()
    } else {
      cajaStore.limpiar()
    }

    const redirect = obtenerRedirectSeguro(route.query.redirect)
    router.push(redirect || rutaInicioPorRol(user.rol))
  } catch {
    errorLocal.value = authStore.error || 'No se pudo iniciar sesión.'
  }
}
</script>

<template>
  <div class="mx-auto max-w-md space-y-6 px-4 py-12 sm:px-6">
    <section class="panel-editorial p-6 sm:p-8">
      <div class="border-b border-borde pb-5">
        <p class="font-mono text-[0.6875rem] uppercase tracking-[0.14em] text-leather">
          Acceso de miembros y equipo
        </p>
        <h1 class="mt-2 font-serif text-3xl font-semibold tracking-tight text-espresso">
          Iniciar sesión
        </h1>
        <p class="mt-1 text-sm text-mist">
          Ingresa con tu correo registrado en Biblioteca Patolandia.
        </p>
      </div>

      <div
        v-if="errorLocal"
        role="alert"
        class="alerta-error mt-5"
      >
        {{ errorLocal }}
      </div>

      <form class="mt-6 space-y-4" @submit.prevent="iniciarSesion">
        <div>
          <label for="login-email" class="label-editorial">
            Correo electrónico
          </label>
          <input
            id="login-email"
            v-model="form.email"
            name="email"
            type="email"
            autocomplete="username"
            spellcheck="false"
            enterkeyhint="next"
            required
            placeholder="usuario@patolandia.bo"
            class="input-editorial py-2.5"
          />
        </div>

        <div>
          <div class="mb-1 flex items-center justify-between">
            <label for="login-password" class="label-editorial mb-0">
              Contraseña
            </label>
            <button
              type="button"
              :aria-pressed="mostrarPassword"
              class="inline-flex items-center gap-1 text-xs font-medium text-espresso/75 hover:text-midnight"
              @click="mostrarPassword = !mostrarPassword"
            >
              <EyeOff v-if="mostrarPassword" class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
              <Eye v-else class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
              <span>{{ mostrarPassword ? 'Ocultar' : 'Mostrar' }}</span>
            </button>
          </div>
          <input
            id="login-password"
            v-model="form.password"
            name="password"
            :type="mostrarPassword ? 'text' : 'password'"
            autocomplete="current-password"
            enterkeyhint="done"
            required
            class="input-editorial py-2.5"
          />
        </div>

        <button
          type="submit"
          :disabled="authStore.cargando"
          class="btn-primario w-full py-2.5"
        >
          <LogIn class="h-4 w-4 text-parchment" :stroke-width="1.75" aria-hidden="true" />
          <span>{{ authStore.cargando ? 'Ingresando...' : 'Iniciar sesión' }}</span>
        </button>
      </form>

      <p class="mt-6 border-t border-borde pt-5 text-center text-sm text-mist">
        ¿Visitante nuevo?
        <RouterLink to="/registro" class="font-medium text-espresso underline underline-offset-4 hover:text-midnight">
          Crear cuenta de lector
        </RouterLink>
      </p>
    </section>

    <section v-if="mostrarCuentasDemo" class="panel-editorial p-4">
      <p class="flex items-center gap-1.5 font-mono text-[0.6875rem] uppercase tracking-[0.1em] text-mist">
        <KeyRound class="h-3.5 w-3.5 text-leather" :stroke-width="1.75" aria-hidden="true" />
        <span>Accesos de demostración</span>
      </p>
      <div class="mt-3 grid gap-2 sm:grid-cols-3">
        <button
          v-for="cuenta in cuentasDemo"
          :key="cuenta.email"
          type="button"
          class="rounded-[2px] border border-borde bg-papel px-3 py-2 text-left transition-colors hover:border-midnight hover:bg-papel-alt"
          @click="autocompletar(cuenta)"
        >
          <span class="block text-xs font-semibold text-espresso">{{ cuenta.rol }}</span>
          <span class="block truncate font-mono text-[0.625rem] text-mist">{{ cuenta.email }}</span>
        </button>
      </div>
    </section>
  </div>
</template>
