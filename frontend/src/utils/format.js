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
    emitido: 'bg-sky-100 text-sky-800 border-sky-200',
    activo: 'bg-emerald-100 text-emerald-800 border-emerald-200',
    pausado: 'bg-amber-100 text-amber-800 border-amber-200',
    cancelado: 'bg-rose-100 text-rose-800 border-rose-200',
    expirado: 'bg-slate-200 text-slate-700 border-slate-300',
  }
  return mapa[estado] ?? 'bg-slate-100 text-slate-700 border-slate-200'
}

export function etiquetaRol(rol) {
  const mapa = {
    gerente: 'Gerente',
    cajero: 'Cajero',
    invitado: 'Invitado',
  }
  return mapa[rol] ?? rol ?? '—'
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
