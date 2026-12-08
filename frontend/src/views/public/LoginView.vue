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
    <section class="rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-6 sm:p-8">
      <div class="text-center">
        <h1 class="font-serif text-3xl font-semibold tracking-tight text-[#1C1917]">Iniciar sesión</h1>
        <p class="mt-1 text-sm text-[#57534E]">
          Accede a Biblioteca Patolandia según tu rol
        </p>
      </div>

      <div
        v-if="errorLocal"
        role="alert"
        class="mt-5 rounded-md border border-[#FECACA] bg-[#FEF2F2] px-4 py-3 text-sm text-[#991B1B]"
      >
        {{ errorLocal }}
      </div>

      <form class="mt-6 space-y-4" @submit.prevent="iniciarSesion">
        <div>
          <label for="login-email" class="mb-1.5 block text-sm font-medium text-[#1C1917]">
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
            class="w-full rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3.5 py-2.5 text-sm text-[#1C1917] placeholder:text-[#57534E]/70 focus:border-[#1B4332] focus:outline-none"
          />
        </div>

        <div>
          <div class="mb-1.5 flex items-center justify-between">
            <label for="login-password" class="block text-sm font-medium text-[#1C1917]">
              Contraseña
            </label>
            <button
              type="button"
              :aria-pressed="mostrarPassword"
              class="inline-flex items-center gap-1 text-xs font-medium text-[#1B4332] hover:text-[#143326]"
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
            class="w-full rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3.5 py-2.5 text-sm text-[#1C1917] focus:border-[#1B4332] focus:outline-none"
          />
        </div>

        <button
          type="submit"
          :disabled="authStore.cargando"
          class="inline-flex w-full items-center justify-center gap-2 rounded-md bg-[#1B4332] px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-[#143326] disabled:cursor-not-allowed disabled:opacity-60"
        >
          <LogIn class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
          <span>{{ authStore.cargando ? 'Ingresando...' : 'Iniciar sesión' }}</span>
        </button>
      </form>

      <p class="mt-5 text-center text-sm text-[#57534E]">
        ¿Eres visitante nuevo?
        <RouterLink to="/registro" class="font-semibold text-[#1B4332] hover:text-[#143326]">
          Crear cuenta de invitado
        </RouterLink>
      </p>
    </section>

    <section class="rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-4">
      <p class="flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wider text-[#57534E]">
        <KeyRound class="h-3.5 w-3.5 text-[#B45309]" :stroke-width="1.75" aria-hidden="true" />
        <span>Accesos rápidos de demostración (Seeder)</span>
      </p>
      <div class="mt-2.5 grid gap-2 sm:grid-cols-3">
        <button
          v-for="cuenta in cuentasDemo"
          :key="cuenta.email"
          type="button"
          class="rounded-md border border-[#E7E2D8] bg-[#FAF8F5] px-3 py-2 text-left transition hover:border-[#1B4332]/50 hover:bg-[#F5F2EB]"
          @click="autocompletar(cuenta)"
        >
          <span class="block text-xs font-bold text-[#1C1917]">{{ cuenta.rol }}</span>
          <span class="block truncate text-[11px] text-[#57534E]">{{ cuenta.email }}</span>
        </button>
      </div>
    </section>
  </div>
</template>
