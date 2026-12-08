<script setup>
import { reactive, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import { useAuthStore } from '../../stores/authStore'

const authStore = useAuthStore()
const router = useRouter()

const form = reactive({
  nombre: '',
  email: '',
  password: '',
  password_confirmation: '',
})

const mostrarPassword = ref(false)
const errorLocal = ref('')

async function registrar() {
  errorLocal.value = ''

  if (form.password !== form.password_confirmation) {
    errorLocal.value = 'Las contraseñas no coinciden.'
    return
  }

  try {
    await authStore.register({
      nombre: form.nombre.trim(),
      email: form.email.trim(),
      password: form.password,
      password_confirmation: form.password_confirmation,
    })
    router.push('/catalogo')
  } catch {
    errorLocal.value = authStore.error || 'No se pudo crear la cuenta.'
  }
}
</script>

<template>
  <div class="mx-auto max-w-md py-4">
    <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
      <div class="text-center">
        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Crear cuenta</h1>
        <p class="mt-1 text-sm text-slate-600">
          Registro público como invitado de Biblioteca Patolandia
        </p>
      </div>

      <div
        v-if="errorLocal"
        role="alert"
        class="mt-5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800"
      >
        {{ errorLocal }}
      </div>

      <form class="mt-6 space-y-4" @submit.prevent="registrar">
        <div>
          <label for="reg-nombre" class="mb-1 block text-sm font-medium text-slate-700">
            Nombre completo
          </label>
          <input
            id="reg-nombre"
            v-model="form.nombre"
            name="nombre"
            type="text"
            maxlength="120"
            autocomplete="name"
            enterkeyhint="next"
            required
            placeholder="Ej. Ana María Torrez"
            class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-200"
          />
        </div>

        <div>
          <label for="reg-email" class="mb-1 block text-sm font-medium text-slate-700">
            Correo electrónico
          </label>
          <input
            id="reg-email"
            v-model="form.email"
            name="email"
            type="email"
            maxlength="150"
            autocomplete="username"
            spellcheck="false"
            enterkeyhint="next"
            required
            placeholder="ana@ejemplo.com"
            class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-200"
          />
        </div>

        <div>
          <div class="mb-1 flex items-center justify-between">
            <label for="reg-password" class="block text-sm font-medium text-slate-700">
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
            id="reg-password"
            v-model="form.password"
            name="password"
            :type="mostrarPassword ? 'text' : 'password'"
            minlength="8"
            autocomplete="new-password"
            enterkeyhint="next"
            required
            aria-describedby="reg-password-help"
            class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-200"
          />
          <p id="reg-password-help" class="mt-1 text-xs text-slate-500">Mínimo 8 caracteres.</p>
        </div>

        <div>
          <label for="reg-password-confirm" class="mb-1 block text-sm font-medium text-slate-700">
            Confirmar contraseña
          </label>
          <input
            id="reg-password-confirm"
            v-model="form.password_confirmation"
            name="password_confirmation"
            :type="mostrarPassword ? 'text' : 'password'"
            minlength="8"
            autocomplete="new-password"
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
          {{ authStore.cargando ? 'Creando cuenta...' : 'Crear cuenta' }}
        </button>
      </form>

      <p class="mt-5 text-center text-sm text-slate-600">
        ¿Ya tienes una cuenta?
        <RouterLink to="/login" class="font-semibold text-indigo-600 hover:text-indigo-800">
          Inicia sesión aquí
        </RouterLink>
      </p>
    </section>
  </div>
</template>
