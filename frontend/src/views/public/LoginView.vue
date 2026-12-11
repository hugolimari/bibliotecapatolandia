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

const cuentasDemo = [
  { rol: 'Gerente', email: 'gerente@patolandia.bo', password: 'Gerente123!' },
  { rol: 'Cajero', email: 'cajero1@patolandia.bo', password: 'Cajero123!' },
  { rol: 'Invitado', email: 'invitado@patolandia.bo', password: 'Invitado123!' },
]

function autocompletar(cuenta) {
  form.email = cuenta.email
  form.password = cuenta.password
  errorLocal.value = ''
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

    const redirect = typeof route.query.redirect === 'string' ? route.query.redirect : null
    router.push(redirect || rutaInicioPorRol(user.rol))
  } catch {
    errorLocal.value = authStore.error || 'No se pudo iniciar sesión.'
  }
}
</script>

<template>
  <div class="mx-auto max-w-md space-y-6 py-4">
    <section class="card-editorial p-6 sm:p-8">
      <div class="text-center">
        <h1 class="font-serif text-3xl font-semibold tracking-tight text-tinta">Iniciar sesión</h1>
        <p class="mt-1 text-sm text-secundario">
          Accede a Biblioteca Patolandia según tu rol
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
          <label for="login-email" class="mb-1.5 block text-sm font-medium text-tinta">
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
          <div class="mb-1.5 flex items-center justify-between">
            <label for="login-password" class="block text-sm font-medium text-tinta">
              Contraseña
            </label>
            <button
              type="button"
              :aria-pressed="mostrarPassword"
              class="inline-flex items-center gap-1 text-xs font-medium text-biblioteca hover:text-biblioteca-hover"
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
          <LogIn class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
          <span>{{ authStore.cargando ? 'Ingresando...' : 'Iniciar sesión' }}</span>
        </button>
      </form>

      <p class="mt-5 text-center text-sm text-secundario">
        ¿Eres visitante nuevo?
        <RouterLink to="/registro" class="font-semibold text-biblioteca hover:text-biblioteca-hover">
          Crear cuenta de invitado
        </RouterLink>
      </p>
    </section>

    <section class="card-editorial p-4">
      <p class="flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wider text-secundario">
        <KeyRound class="h-3.5 w-3.5 text-lectura" :stroke-width="1.75" aria-hidden="true" />
        <span>Accesos rápidos de demostración (Seeder)</span>
      </p>
      <div class="mt-2.5 grid gap-2 sm:grid-cols-3">
        <button
          v-for="cuenta in cuentasDemo"
          :key="cuenta.email"
          type="button"
          class="rounded-md border border-borde bg-papel px-3 py-2 text-left transition hover:border-biblioteca/50 hover:bg-hover"
          @click="autocompletar(cuenta)"
        >
          <span class="block text-xs font-bold text-tinta">{{ cuenta.rol }}</span>
          <span class="block truncate text-[0.6875rem] text-secundario">{{ cuenta.email }}</span>
        </button>
      </div>
    </section>
  </div>
</template>
