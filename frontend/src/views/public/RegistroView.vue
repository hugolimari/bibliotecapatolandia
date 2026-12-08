<script setup>
import { reactive, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import { Eye, EyeOff, UserPlus } from 'lucide-vue-next'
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
    <section class="rounded-lg border border-[#E7E2D8] bg-[#FFFFFF] p-6 sm:p-8">
      <div class="text-center">
        <h1 class="font-serif text-3xl font-semibold tracking-tight text-[#1C1917]">Crear cuenta</h1>
        <p class="mt-1 text-sm text-[#57534E]">
          Registro público como invitado de Biblioteca Patolandia
        </p>
      </div>

      <div
        v-if="errorLocal"
        role="alert"
        class="mt-5 rounded-md border border-[#FECACA] bg-[#FEF2F2] px-4 py-3 text-sm text-[#991B1B]"
      >
        {{ errorLocal }}
      </div>

      <form class="mt-6 space-y-4" @submit.prevent="registrar">
        <div>
          <label for="reg-nombre" class="mb-1.5 block text-sm font-medium text-[#1C1917]">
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
            class="w-full rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3.5 py-2.5 text-sm text-[#1C1917] placeholder:text-[#57534E]/70 focus:border-[#1B4332] focus:outline-none"
          />
        </div>

        <div>
          <label for="reg-email" class="mb-1.5 block text-sm font-medium text-[#1C1917]">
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
            class="w-full rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3.5 py-2.5 text-sm text-[#1C1917] placeholder:text-[#57534E]/70 focus:border-[#1B4332] focus:outline-none"
          />
        </div>

        <div>
          <div class="mb-1.5 flex items-center justify-between">
            <label for="reg-password" class="block text-sm font-medium text-[#1C1917]">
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
            id="reg-password"
            v-model="form.password"
            name="password"
            :type="mostrarPassword ? 'text' : 'password'"
            minlength="8"
            autocomplete="new-password"
            enterkeyhint="next"
            required
            aria-describedby="reg-password-help"
            class="w-full rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3.5 py-2.5 text-sm text-[#1C1917] focus:border-[#1B4332] focus:outline-none"
          />
          <p id="reg-password-help" class="mt-1 text-xs text-[#57534E]">Mínimo 8 caracteres.</p>
        </div>

        <div>
          <label for="reg-password-confirm" class="mb-1.5 block text-sm font-medium text-[#1C1917]">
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
            class="w-full rounded-md border border-[#E7E2D8] bg-[#FFFFFF] px-3.5 py-2.5 text-sm text-[#1C1917] focus:border-[#1B4332] focus:outline-none"
          />
        </div>

        <button
          type="submit"
          :disabled="authStore.cargando"
          class="inline-flex w-full items-center justify-center gap-2 rounded-md bg-[#1B4332] px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-[#143326] disabled:cursor-not-allowed disabled:opacity-60"
        >
          <UserPlus class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
          <span>{{ authStore.cargando ? 'Creando cuenta...' : 'Crear cuenta' }}</span>
        </button>
      </form>

      <p class="mt-5 text-center text-sm text-[#57534E]">
        ¿Ya tienes una cuenta?
        <RouterLink to="/login" class="font-semibold text-[#1B4332] hover:text-[#143326]">
          Inicia sesión aquí
        </RouterLink>
      </p>
    </section>
  </div>
</template>
