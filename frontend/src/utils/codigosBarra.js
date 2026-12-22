export const CLAVE_SONIDO_LECTOR = 'patolandia_lector_sonido'

/**
 * Elimina caracteres fuera de [0-9Xx], pasa a mayúsculas y recorta
 * el suplemento EAN-5 (18 dígitos) cuando el lector devuelve EAN-13+5.
 *
 * @param {string | null | undefined} valor
 * @returns {string}
 */
export function normalizarIsbnCompacto(valor) {
  const compacto = String(valor ?? '')
    .toUpperCase()
    .replace(/[^0-9X]/g, '')
  if (/^(978|979)\d{15}$/.test(compacto)) {
    return compacto.slice(0, 13)
  }
  return compacto
}

/**
 * Verifica el dígito de control de un EAN-13 (13 dígitos numéricos).
 *
 * @param {string | null | undefined} digitos
 * @returns {boolean}
 */
export function esChecksumEan13Valido(digitos) {
  const limpio = String(digitos ?? '').trim()
  if (!/^\d{13}$/.test(limpio)) return false
  let suma = 0
  for (let i = 0; i < 12; i += 1) {
    const d = Number(limpio[i])
    suma += i % 2 === 0 ? d : d * 3
  }
  const esperado = (10 - (suma % 10)) % 10
  return esperado === Number(limpio[12])
}

/**
 * Convierte un ISBN-10 válido a ISBN-13 (prefijo 978).
 *
 * @param {string | null | undefined} isbn10
 * @returns {string | null}
 */
export function isbn10AIsbn13(isbn10) {
  const limpio = normalizarIsbnCompacto(isbn10)
  if (!/^\d{9}[\dX]$/.test(limpio)) return null
  const base = `978${limpio.slice(0, 9)}`
  let suma = 0
  for (let i = 0; i < 12; i += 1) {
    const d = Number(base[i])
    suma += i % 2 === 0 ? d : d * 3
  }
  const check = (10 - (suma % 10)) % 10
  return `${base}${check}`
}

/**
 * Convierte un ISBN-13 (prefijo 978) a ISBN-10.
 *
 * @param {string | null | undefined} isbn13
 * @returns {string | null}
 */
export function isbn13AIsbn10(isbn13) {
  const limpio = normalizarIsbnCompacto(isbn13)
  if (!/^978\d{10}$/.test(limpio)) return null
  const base = limpio.slice(3, 12)
  let suma = 0
  for (let i = 0; i < 9; i += 1) {
    suma += Number(base[i]) * (10 - i)
  }
  const resto = 11 - (suma % 11)
  const check = resto === 10 ? 'X' : resto === 11 ? '0' : String(resto)
  return `${base}${check}`
}

/**
 * Compara dos ISBN ignorando guiones/espacios y aceptando equivalencia ISBN-10 <-> ISBN-13.
 *
 * @param {string | null | undefined} isbnA
 * @param {string | null | undefined} isbnB
 * @returns {boolean}
 */
export function coincideIsbn(isbnA, isbnB) {
  const a = normalizarIsbnCompacto(isbnA)
  const b = normalizarIsbnCompacto(isbnB)
  if (!a || !b) return false
  if (a === b) return true
  if (a.length === 10 && b.length === 13) {
    return isbn10AIsbn13(a) === b
  }
  if (a.length === 13 && b.length === 10) {
    return isbn13AIsbn10(a) === b
  }
  return false
}

/**
 * Corrige separadores alterados cuando un lector HID en layout US escribe
 * sobre Windows en español (ej. PL'A1B2C3D4 -> PL-A1B2C3D4, USR/4 -> USR-4).
 *
 * @param {string | null | undefined} raw
 * @returns {string}
 */
export function normalizarPrefijoLayout(raw) {
  const limpio = String(raw ?? '')
    .replace(/[\u0000-\u001F\u007F]/g, '')
    .trim()
    .toUpperCase()
  return limpio.replace(/^(PL|PR|USR|VNT)[\s'\u2019`/_¡?¿-]+/, '$1-')
}

/**
 * Clasifica una lectura cruda de código de barras en dominio de la biblioteca.
 *
 * @param {string | null | undefined} raw
 */
export function clasificarCodigoBarra(raw) {
  const original = String(raw ?? '').trim()
  const normalizado = normalizarPrefijoLayout(original)

  if (/^PL-[A-Z0-9]{4,30}$/.test(normalizado)) {
    return { tipo: 'pase', codigo: normalizado, raw: original }
  }

  if (/^PR-[A-Z0-9]{4,30}$/.test(normalizado)) {
    return { tipo: 'prestamo', codigo: normalizado, raw: original }
  }

  const matchUsuario = normalizado.match(/^USR-(\d{1,10})$/)
  if (matchUsuario) {
    return {
      tipo: 'usuario',
      usuarioId: Number(matchUsuario[1]),
      codigo: `USR-${Number(matchUsuario[1])}`,
      raw: original,
    }
  }

  const matchVenta = normalizado.match(/^VNT-(\d{1,10})$/)
  if (matchVenta) {
    return {
      tipo: 'venta',
      ventaId: Number(matchVenta[1]),
      codigo: `VNT-${Number(matchVenta[1])}`,
      raw: original,
    }
  }

  // Solo tratar como ISBN si el texto original solo contiene caracteres válidos de ISBN
  if (/^[0-9Xx\-\s]+$/.test(normalizado)) {
    const isbn = normalizarIsbnCompacto(normalizado)
    if (/^\d{9}[\dX]$/.test(isbn) || /^(978|979)\d{10}$/.test(isbn)) {
      return { tipo: 'isbn', isbn, raw: original }
    }
  }

  return { tipo: 'desconocido', valor: normalizado, raw: original }
}

/**
 * Lee la preferencia de sonido del lector desde localStorage.
 *
 * @returns {boolean}
 */
export function sonidoLectorHabilitado() {
  if (typeof window === 'undefined' || !window.localStorage) return true
  try {
    const guardado = window.localStorage.getItem(CLAVE_SONIDO_LECTOR)
    return guardado === null ? true : guardado === '1'
  } catch {
    return true
  }
}

/**
 * Persiste la preferencia de sonido del lector en localStorage.
 *
 * @param {boolean} activo
 */
export function guardarPreferenciaSonidoLector(activo) {
  if (typeof window === 'undefined' || !window.localStorage) return
  try {
    window.localStorage.setItem(CLAVE_SONIDO_LECTOR, activo ? '1' : '0')
  } catch {
    // Ignorar errores de cuota o modo privado
  }
}

let audioCtxCompartido = null

function obtenerAudioContext() {
  if (typeof window === 'undefined') return null
  const Ctx = window.AudioContext || window.webkitAudioContext
  if (!Ctx) return null
  if (!audioCtxCompartido) {
    audioCtxCompartido = new Ctx()
  }
  if (audioCtxCompartido.state === 'suspended') {
    audioCtxCompartido.resume().catch(() => {})
  }
  return audioCtxCompartido
}

function reproducirBeep(ctx, frecuencia, inicio, duracionSeg, ganancia = 0.08) {
  const osc = ctx.createOscillator()
  const gain = ctx.createGain()
  osc.type = 'sine'
  osc.frequency.setValueAtTime(frecuencia, inicio)
  gain.gain.setValueAtTime(0.0001, inicio)
  gain.gain.exponentialRampToValueAtTime(ganancia, inicio + 0.01)
  gain.gain.exponentialRampToValueAtTime(0.0001, inicio + duracionSeg)
  osc.connect(gain)
  gain.connect(ctx.destination)
  osc.start(inicio)
  osc.stop(inicio + duracionSeg + 0.02)
}

/**
 * Emite un tono corto vía Web Audio API para confirmar escaneos.
 *
 * @param {'ok' | 'aviso' | 'error'} tipo
 */
export function emitirTonoLector(tipo = 'ok') {
  if (!sonidoLectorHabilitado()) return
  try {
    const ctx = obtenerAudioContext()
    if (!ctx) return
    const t = ctx.currentTime
    if (tipo === 'ok') {
      reproducirBeep(ctx, 1100, t, 0.085, 0.07)
    } else if (tipo === 'aviso') {
      reproducirBeep(ctx, 660, t, 0.08, 0.07)
      reproducirBeep(ctx, 660, t + 0.11, 0.08, 0.07)
    } else {
      reproducirBeep(ctx, 300, t, 0.11, 0.09)
      reproducirBeep(ctx, 240, t + 0.14, 0.14, 0.09)
    }
  } catch {
    // Nunca interrumpir el flujo operativo si el audio está bloqueado
  }
}
