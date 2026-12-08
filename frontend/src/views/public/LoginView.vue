<script setup>
import { reactive, ref } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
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
    <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
      <div class="text-center">
        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Iniciar sesión</h1>
        <p class="mt-1 text-sm text-slate-600">
          Accede a Biblioteca Patolandia según tu rol
        </p>
      </div>

      <div
        v-if="errorLocal"
        role="alert"
        class="mt-5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800"
      >
        {{ errorLocal }}
      </div>

      <form class="mt-6 space-y-4" @submit.prevent="iniciarSesion">
        <div>
          <label for="login-email" class="mb-1 block text-sm font-medium text-slate-700">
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
            class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-200"
          />
        </div>

        <div>
          <div class="mb-1 flex items-center justify-between">
            <label for="login-password" class="block text-sm font-medium text-slate-700">
              Contraseña
            </label>
            <button
              type="button"
              :aria-pressed="mostrarPassword"
              class="text-xs font-medium text-indigo-600 hover:text-indigo-800"
              @click="mostrarPassword = !mostrarPassword"
            >
              {{ mostrarPassword ? 'Ocultar' : 'Mostrar' }}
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
            class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-200"
          />
        </div>

        <button
          type="submit"
          :disabled="authStore.cargando"
          class="w-full rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-60"
        >
          {{ authStore.cargando ? 'Ingresando...' : 'Iniciar sesión' }}
        </button>
      </form>

      <p class="mt-5 text-center text-sm text-slate-600">
        ¿Eres visitante nuevo?
        <RouterLink to="/registro" class="font-semibold text-indigo-600 hover:text-indigo-800">
          Crear cuenta de invitado
        </RouterLink>
      </p>
    </section>

    <section class="rounded-2xl border border-slate-200 bg-slate-100/80 p-4">
      <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">
        Accesos rápidos de demostración (Seeder)
      </p>
      <div class="mt-2.5 grid gap-2 sm:grid-cols-3">
        <button
          v-for="cuenta in cuentasDemo"
          :key="cuenta.email"
          type="button"
          class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-left transition hover:border-indigo-300 hover:bg-indigo-50/40"
          @click="autocompletar(cuenta)"
        >
          <span class="block text-xs font-bold text-slate-800">{{ cuenta.rol }}</span>
          <span class="block truncate text-[11px] text-slate-500">{{ cuenta.email }}</span>
        </button>
      </div>
    </section>
  </div>
</template>
