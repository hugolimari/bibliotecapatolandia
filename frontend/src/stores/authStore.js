import { computed, ref } from 'vue'
import { defineStore } from 'pinia'
import api, {
  TOKEN_STORAGE_KEY,
  USER_STORAGE_KEY,
  extraerMensajeError,
} from '../services/api'

function leerUsuarioGuardado() {
  try {
    const raw = localStorage.getItem(USER_STORAGE_KEY)
    return raw ? JSON.parse(raw) : null
  } catch {
    localStorage.removeItem(USER_STORAGE_KEY)
    return null
  }
}

export const useAuthStore = defineStore('auth', () => {
  const token = ref(localStorage.getItem(TOKEN_STORAGE_KEY) || '')
  const user = ref(leerUsuarioGuardado())
  const cargando = ref(false)
  const error = ref('')
  const inicializado = ref(false)

  const estaAutenticado = computed(() => Boolean(token.value && user.value))
  const rol = computed(() => user.value?.rol ?? null)
  const esGerente = computed(() => rol.value === 'gerente')
  const esCajero = computed(() => rol.value === 'cajero')
  const esInvitado = computed(() => rol.value === 'invitado')
  const esPersonalOperativo = computed(() => esGerente.value || esCajero.value)

  function guardarSesion(nuevoToken, nuevoUsuario) {
    token.value = nuevoToken
    user.value = nuevoUsuario
    localStorage.setItem(TOKEN_STORAGE_KEY, nuevoToken)
    localStorage.setItem(USER_STORAGE_KEY, JSON.stringify(nuevoUsuario))
  }

  function limpiarSesion() {
    token.value = ''
    user.value = null
    error.value = ''
    localStorage.removeItem(TOKEN_STORAGE_KEY)
    localStorage.removeItem(USER_STORAGE_KEY)
  }

  async function login(credenciales) {
    cargando.value = true
    error.value = ''
    try {
      const { data } = await api.post('/auth/login', credenciales)
      guardarSesion(data.token, data.user)
      inicializado.value = true
      return data.user
    } catch (err) {
      error.value = extraerMensajeError(err, 'Credenciales inválidas.')
      throw err
    } finally {
      cargando.value = false
    }
  }

  async function register(datos) {
    cargando.value = true
    error.value = ''
    try {
      const { data } = await api.post('/auth/register', datos)
      guardarSesion(data.token, data.user)
      inicializado.value = true
      return data.user
    } catch (err) {
      error.value = extraerMensajeError(err, 'No se pudo completar el registro.')
      throw err
    } finally {
      cargando.value = false
    }
  }

  async function fetchMe() {
    if (!token.value) {
      inicializado.value = true
      return null
    }

    try {
      const { data } = await api.get('/auth/me')
      user.value = data
      localStorage.setItem(USER_STORAGE_KEY, JSON.stringify(data))
      return data
    } catch (err) {
      const status = err?.response?.status
      if (status === 401 || status === 403) {
        limpiarSesion()
        return null
      }
      return user.value
    } finally {
      inicializado.value = true
    }
  }

  async function logout() {
    try {
      if (token.value) {
        await api.post('/auth/logout')
      }
    } catch {
      // Si el token ya expiró o fue revocado, igual limpiamos la sesión local.
    } finally {
      limpiarSesion()
    }
  }

  return {
    token,
    user,
    cargando,
    error,
    inicializado,
    estaAutenticado,
    rol,
    esGerente,
    esCajero,
    esInvitado,
    esPersonalOperativo,
    login,
    register,
    fetchMe,
    logout,
    limpiarSesion,
  }
})
