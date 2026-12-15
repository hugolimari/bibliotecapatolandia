import axios from 'axios'

export const TOKEN_STORAGE_KEY = 'patolandia_token'
export const USER_STORAGE_KEY = 'patolandia_user'

const api = axios.create({
  baseURL: import.meta.env.VITE_API_BASE_URL || '/api',
  timeout: 15000,
  headers: {
    Accept: 'application/json',
    'Content-Type': 'application/json',
  },
})

let unauthorizedHandler = null
let forbiddenHandler = null
let manejando401 = false

/**
 * Registra un manejador para respuestas HTTP 401 sin generar dependencias circulares con Pinia/Router.
 *
 * @param {() => void | Promise<void>} handler
 */
export function setUnauthorizedHandler(handler) {
  unauthorizedHandler = handler
}

/**
 * Registra un manejador para respuestas HTTP 403 (cuenta desactivada o pérdida de permisos).
 *
 * @param {(error: unknown) => void | Promise<void>} handler
 */
export function setForbiddenHandler(handler) {
  forbiddenHandler = handler
}

api.interceptors.request.use((config) => {
  const token = localStorage.getItem(TOKEN_STORAGE_KEY)
  if (token) {
    config.headers.Authorization = `Bearer ${token}`
  }
  return config
})

api.interceptors.response.use(
  (response) => response,
  (error) => {
    const status = error?.response?.status
    const requestUrl = error?.config?.url ?? ''
    const esRutaAuthPublica = requestUrl.includes('/auth/login') || requestUrl.includes('/auth/register')

    if (status === 401 && !esRutaAuthPublica) {
      localStorage.removeItem(TOKEN_STORAGE_KEY)
      localStorage.removeItem(USER_STORAGE_KEY)
      if (!manejando401 && typeof unauthorizedHandler === 'function') {
        manejando401 = true
        Promise.resolve(unauthorizedHandler()).finally(() => {
          setTimeout(() => {
            manejando401 = false
          }, 500)
        })
      }
    } else if (status === 403 && !esRutaAuthPublica && typeof forbiddenHandler === 'function') {
      forbiddenHandler(error)
    }

    return Promise.reject(error)
  },
)

/**
 * Extrae un mensaje legible en español desde errores de validación o dominio de Laravel.
 *
 * @param {unknown} error
 * @param {string} fallback
 * @returns {string}
 */
export function extraerMensajeError(error, fallback = 'Ocurrió un error al procesar la solicitud.') {
  if (error?.code === 'ECONNABORTED') {
    return 'La solicitud excedió el tiempo de espera. Intenta nuevamente.'
  }

  const data = error?.response?.data
  if (!data) {
    return error?.message || fallback
  }

  if (data.errors && typeof data.errors === 'object') {
    const mensajes = Object.values(data.errors).flat().filter(Boolean)
    if (mensajes.length > 0) {
      return mensajes.join(' ')
    }
  }

  if (typeof data.message === 'string' && data.message.trim() !== '') {
    return data.message
  }

  return fallback
}

export default api
