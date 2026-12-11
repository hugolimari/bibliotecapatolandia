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
    <section class="card-editorial p-6 sm:p-8">
      <div class="text-center">
        <h1 class="font-serif text-3xl font-semibold tracking-tight text-tinta">Crear cuenta</h1>
        <p class="mt-1 text-sm text-secundario">
          Registro público como invitado de Biblioteca Patolandia
        </p>
      </div>

      <div
        v-if="errorLocal"
        role="alert"
        class="alerta-error mt-5"
      >
        {{ errorLocal }}
      </div>

      <form class="mt-6 space-y-4" @submit.prevent="registrar">
        <div>
          <label for="reg-nombre" class="mb-1.5 block text-sm font-medium text-tinta">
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
            class="input-editorial py-2.5"
          />
        </div>

        <div>
          <label for="reg-email" class="mb-1.5 block text-sm font-medium text-tinta">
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
            class="input-editorial py-2.5"
          />
        </div>

        <div>
          <div class="mb-1.5 flex items-center justify-between">
            <label for="reg-password" class="block text-sm font-medium text-tinta">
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
            id="reg-password"
            v-model="form.password"
            name="password"
            :type="mostrarPassword ? 'text' : 'password'"
            minlength="8"
            autocomplete="new-password"
            enterkeyhint="next"
            required
            aria-describedby="reg-password-help"
            class="input-editorial py-2.5"
          />
          <p id="reg-password-help" class="mt-1 text-xs text-secundario">Mínimo 8 caracteres.</p>
        </div>

        <div>
          <label for="reg-password-confirm" class="mb-1.5 block text-sm font-medium text-tinta">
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
            class="input-editorial py-2.5"
          />
        </div>

        <button
          type="submit"
          :disabled="authStore.cargando"
          class="btn-primario w-full py-2.5"
        >
          <UserPlus class="h-4 w-4" :stroke-width="1.75" aria-hidden="true" />
          <span>{{ authStore.cargando ? 'Creando cuenta...' : 'Crear cuenta' }}</span>
        </button>
      </form>

      <p class="mt-5 text-center text-sm text-secundario">
        ¿Ya tienes una cuenta?
        <RouterLink to="/login" class="font-semibold text-biblioteca hover:text-biblioteca-hover">
          Inicia sesión aquí
        </RouterLink>
      </p>
    </section>
  </div>
</template>
