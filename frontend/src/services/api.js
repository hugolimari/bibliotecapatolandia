import axios from 'axios'

export const TOKEN_STORAGE_KEY = 'patolandia_token'
export const USER_STORAGE_KEY = 'patolandia_user'

const api = axios.create({
  baseURL: '/api',
  headers: {
    Accept: 'application/json',
    'Content-Type': 'application/json',
  },
})

let unauthorizedHandler = null

/**
 * Registra un manejador para respuestas HTTP 401 sin generar dependencias circulares con Pinia/Router.
 *
 * @param {() => void} handler
 */
export function setUnauthorizedHandler(handler) {
  unauthorizedHandler = handler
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
      if (typeof unauthorizedHandler === 'function') {
        unauthorizedHandler()
      }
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
