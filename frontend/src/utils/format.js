/**
 * Formatea un valor numérico o decimal string en Bolivianos (Bs).
 *
 * @param {string | number | null | undefined} valor
 * @returns {string}
 */
export function formatearBs(valor) {
  const numero = Number(valor ?? 0)
  if (Number.isNaN(numero)) {
    return 'Bs 0.00'
  }
  return `Bs ${numero.toFixed(2)}`
}

/**
 * Formatea una fecha ISO/TIMESTAMPTZ a formato local legible en español.
 *
 * @param {string | null | undefined} iso
 * @returns {string}
 */
export function formatearFechaHora(iso) {
  if (!iso) return '—'
  const fecha = new Date(iso)
  if (Number.isNaN(fecha.getTime())) return String(iso)
  return new Intl.DateTimeFormat('es-BO', {
    dateStyle: 'short',
    timeStyle: 'short',
  }).format(fecha)
}

/**
 * Formatea una fecha YYYY-MM-DD a formato corto local.
 *
 * @param {string | null | undefined} fechaStr
 * @returns {string}
 */
export function formatearFecha(fechaStr) {
  if (!fechaStr) return '—'
  const parteFecha = String(fechaStr).slice(0, 10)
  const [anio, mes, dia] = parteFecha.split('-')
  if (!anio || !mes || !dia) return String(fechaStr)
  return `${dia}/${mes}/${anio}`
}

/**
 * Normaliza HH:mm:ss a HH:mm para inputs <input type="time"> y TurnoRequest (date_format:H:i).
 *
 * @param {string | null | undefined} hora
 * @returns {string}
 */
export function normalizarHoraHM(hora) {
  if (!hora) return ''
  return String(hora).slice(0, 5)
}

export const METODOS_PAGO = [
  { value: 'efectivo', label: 'Efectivo' },
  { value: 'tarjeta', label: 'Tarjeta' },
  { value: 'transferencia', label: 'Transferencia' },
  { value: 'qr', label: 'QR' },
]

export function etiquetaMetodoPago(metodo) {
  return METODOS_PAGO.find((m) => m.value === metodo)?.label ?? metodo ?? '—'
}

export const TARIFAS_SALA = {
  por_hora: { label: 'Por hora', precio: '10.00', descripcion: 'Bs 10.00 / hora (activación el mismo día)' },
  por_dia: { label: 'Por día', precio: '35.00', descripcion: 'Bs 35.00 / día completo (hasta 23:59)' },
  mensual: { label: 'Mensual', precio: '200.00', descripcion: 'Bs 200.00 / 30 días continuos' },
}

export function etiquetaTipoPase(tipo) {
  return TARIFAS_SALA[tipo]?.label ?? tipo ?? '—'
}

export function claseEstadoPase(estado) {
  const mapa = {
    emitido: 'bg-[#F5F2EB] text-[#1B4332] border-[#C6DFCF]',
    activo: 'bg-[#EEF6F1] text-[#166534] border-[#BBDEC8]',
    pausado: 'bg-[#FEF3C7] text-[#B45309] border-[#FDE68A]',
    cancelado: 'bg-[#FEF2F2] text-[#991B1B] border-[#FECACA]',
    expirado: 'bg-[#F5F2EB] text-[#57534E] border-[#E7E2D8]',
  }
  return mapa[estado] ?? 'bg-[#F5F2EB] text-[#57534E] border-[#E7E2D8]'
}

/**
 * Devuelve tokens visuales sobrios y editoriales para portadas tipográficas según categoría.
 *
 * @param {string | null | undefined} categoria
 * @returns {{ lomo: string, banda: string, etiqueta: string, fondo: string }}
 */
export function estiloPortadaCategoria(categoria) {
  const variantes = [
    {
      lomo: 'bg-[#1B4332]',
      banda: 'border-t-[#1B4332]',
      etiqueta: 'text-[#1B4332]',
      fondo: 'bg-[#F5F2EB]',
    },
    {
      lomo: 'bg-[#B45309]',
      banda: 'border-t-[#B45309]',
      etiqueta: 'text-[#B45309]',
      fondo: 'bg-[#FEF8EB]',
    },
    {
      lomo: 'bg-[#1C1917]',
      banda: 'border-t-[#1C1917]',
      etiqueta: 'text-[#1C1917]',
      fondo: 'bg-[#F5F2EB]',
    },
    {
      lomo: 'bg-[#166534]',
      banda: 'border-t-[#166534]',
      etiqueta: 'text-[#166534]',
      fondo: 'bg-[#F3F6F4]',
    },
    {
      lomo: 'bg-[#57534E]',
      banda: 'border-t-[#57534E]',
      etiqueta: 'text-[#57534E]',
      fondo: 'bg-[#F7F5F0]',
    },
  ]

  const texto = String(categoria || 'General').trim().toLowerCase()
  let hash = 0
  for (let i = 0; i < texto.length; i += 1) {
    hash = (hash * 31 + texto.charCodeAt(i)) % 997
  }
  return variantes[hash % variantes.length]
}

export function etiquetaRol(rol) {
  const mapa = {
    gerente: 'Gerente',
    cajero: 'Cajero',
    invitado: 'Invitado',
  }
  return mapa[rol] ?? rol ?? '—'
}

export const ETIQUETAS_ORIGEN_MOVIMIENTO = {
  venta: 'Venta',
  pase_lectura: 'Pase de lectura',
  ajuste: 'Ajuste manual',
}

export function etiquetaOrigenMovimiento(origen) {
  return ETIQUETAS_ORIGEN_MOVIMIENTO[origen] ?? origen ?? '—'
}

/**
 * Devuelve la fecha local actual en formato YYYY-MM-DD (evita desfases UTC de toISOString).
 *
 * @returns {string}
 */
export function fechaHoyLocal() {
  const hoy = new Date()
  const anio = hoy.getFullYear()
  const mes = String(hoy.getMonth() + 1).padStart(2, '0')
  const dia = String(hoy.getDate()).padStart(2, '0')
  return `${anio}-${mes}-${dia}`
}

/**
 * Calcula el siguiente mes YYYY-MM para valores por defecto en predicciones IA.
 *
 * @returns {string}
 */
export function siguientePeriodoYYYYMM() {
  const hoy = new Date()
  const siguiente = new Date(hoy.getFullYear(), hoy.getMonth() + 1, 1)
  const anio = siguiente.getFullYear()
  const mes = String(siguiente.getMonth() + 1).padStart(2, '0')
  return `${anio}-${mes}`
}
