export const LIMITE_TITULO_LIBRO = 200
export const LIMITE_SINOPSIS_LIBRO = 2000

// Patrones compatibles con el flag `v` de HTML `pattern` (el navegador ancla con ^(?:...)$).
export const PATRON_NOMBRE_PERSONA = String.raw`(?=.*\p{L}.*\p{L})[\p{L}\p{M}\s.'’\-]+`
export const PATRON_AUTOR_LIBRO = String.raw`(?=.*\p{L}.*\p{L})[\p{L}\p{M}\s.,'’\-&;]+`
export const PATRON_TITULO_LIBRO = String.raw`.*[\p{L}\p{N}].*`
export const PATRON_CARGO = String.raw`(?=.*\p{L}.*\p{L})[\p{L}\p{M}\p{N}\s.,\-\/\(\)]+`

export const MENSAJE_NOMBRE_PERSONA =
  'Solo letras (incluye tildes, ñ y apóstrofe), espacios, puntos y guiones. Mínimo 2 letras, sin números.'
export const MENSAJE_AUTOR_LIBRO =
  'Solo letras, espacios y signos de autoría (., -, \', &, ;). Mínimo 2 letras, sin números.'
export const MENSAJE_TITULO_LIBRO = 'Debe contener al menos una letra o un número.'
export const MENSAJE_CARGO = 'Debe contener al menos 2 letras y solo caracteres de texto válidos.'
export const MENSAJE_ISBN =
  'Ingresa un ISBN-10 o ISBN-13 válido (10 o 13 dígitos; ej. 978-99954-18-21-2).'

/**
 * Elimina caracteres no permitidos en nombres de personas (Bolivia: ñ, tildes, diéresis,
 * diacríticos combinados y apóstrofe para nombres en español, quechua, aymara y guaraní).
 *
 * @param {string | null | undefined} valor
 * @returns {string}
 */
export function sanitizarNombrePersona(valor) {
  return String(valor ?? '').replace(/[^\p{L}\p{M}\s.'’\-]/gu, '')
}

/**
 * Elimina caracteres no permitidos en el campo de autor de un libro.
 *
 * @param {string | null | undefined} valor
 * @returns {string}
 */
export function sanitizarAutorLibro(valor) {
  return String(valor ?? '').replace(/[^\p{L}\p{M}\s.,'’\-&;]/gu, '')
}

/**
 * Normaliza caracteres de ISBN a mayúsculas y conserva solo dígitos, X, guiones y espacios.
 *
 * @param {string | null | undefined} valor
 * @returns {string}
 */
export function sanitizarIsbn(valor) {
  return String(valor ?? '')
    .toUpperCase()
    .replace(/[^0-9X\-\s]/g, '')
}

/**
 * Valida la estructura de un ISBN-10 o ISBN-13 (nacional o importado).
 *
 * @param {string | null | undefined} valor
 * @returns {boolean}
 */
export function esIsbnValido(valor) {
  const limpio = String(valor ?? '').trim()
  if (!limpio || !/^[0-9Xx\-\s]+$/.test(limpio)) {
    return false
  }
  const compacto = limpio.replace(/[\-\s]+/g, '').toUpperCase()
  return /^[0-9]{9}[0-9X]$/.test(compacto) || /^(978|979)[0-9]{10}$/.test(compacto)
}

/**
 * Aplica un sanitizador a un evento `input` respetando teclas muertas/IME (`isComposing`).
 *
 * @param {InputEvent | Event} event
 * @param {(valor: string) => string} sanitizador
 * @param {(valor: string) => void} asignar
 */
export function aplicarSanitizacionInput(event, sanitizador, asignar) {
  if (event?.isComposing) return
  const target = event?.target
  if (!target || typeof target.value !== 'string') return

  const original = target.value
  const limpio = sanitizador(original)
  if (limpio === original) return

  const pos = target.selectionStart
  target.value = limpio
  asignar(limpio)

  if (typeof pos === 'number' && typeof target.setSelectionRange === 'function') {
    const nuevaPos = Math.max(0, sanitizador(original.slice(0, pos)).length)
    target.setSelectionRange(nuevaPos, nuevaPos)
  }
}
