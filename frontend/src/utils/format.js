/**
 * Convierte un valor monetario (string o número) a enteros en centavos para evitar errores de coma flotante.
 *
 * @param {string | number | null | undefined} valor
 * @returns {number}
 */
export function aCentavos(valor) {
  if (valor === null || valor === undefined || valor === '') {
    return 0
  }
  const numero = Number(valor)
  if (!Number.isFinite(numero)) {
    return 0
  }
  return Math.round(numero * 100)
}

/**
 * Convierte centavos enteros a valor decimal exacto de 2 decimales (número).
 *
 * @param {number} centavos
 * @returns {number}
 */
export function deCentavos(centavos) {
  if (!Number.isFinite(centavos)) {
    return 0
  }
  return Math.round(centavos) / 100
}

/**
 * Formatea un valor numérico o decimal string en Bolivianos (Bs).
 *
 * @param {string | number | null | undefined} valor
 * @returns {string}
 */
export function formatearBs(valor) {
  const numero = Number(valor ?? 0)
  if (!Number.isFinite(numero)) {
    return 'Bs 0.00'
  }
  return `Bs ${(Math.round(numero * 100) / 100).toFixed(2)}`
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
 * Formatea únicamente la hora local corta en español (ej. "10:54 a. m.").
 *
 * @param {string | null | undefined} iso
 * @returns {string}
 */
export function formatearHora(iso) {
  if (!iso) return '—'
  const fecha = new Date(iso)
  if (Number.isNaN(fecha.getTime())) return String(iso)
  return new Intl.DateTimeFormat('es-BO', {
    timeStyle: 'short',
  }).format(fecha)
}

/**
 * Describe la fecha límite de vigencia de un pase (ej. "hoy hasta 8:30 p. m.").
 *
 * @param {string | null | undefined} iso
 * @param {number} [referenciaMs]
 * @returns {string}
 */
export function formatearLimiteVigencia(iso, referenciaMs = Date.now()) {
  if (!iso) return '—'
  const fecha = new Date(iso)
  if (Number.isNaN(fecha.getTime())) return String(iso)
  const ref = new Date(referenciaMs)
  const mismoDia =
    fecha.getFullYear() === ref.getFullYear() &&
    fecha.getMonth() === ref.getMonth() &&
    fecha.getDate() === ref.getDate()
  return mismoDia ? `hoy hasta ${formatearHora(iso)}` : `hasta ${formatearFechaHora(iso)}`
}

/**
 * Formatea una duración en segundos como MM:SS o H:MM:SS.
 *
 * @param {number} segundos
 * @returns {string}
 */
export function formatearCuentaRegresiva(segundos) {
  const total = Math.max(0, Math.floor(Number(segundos) || 0))
  const horas = Math.floor(total / 3600)
  const mins = Math.floor((total % 3600) / 60)
  const segs = total % 60
  const mm = String(mins).padStart(2, '0')
  const ss = String(segs).padStart(2, '0')
  return horas > 0 ? `${horas}:${mm}:${ss}` : `${mm}:${ss}`
}

export const UMBRAL_POCO_TIEMPO_MIN = 10

/**
 * Calcula en vivo el consumo, tiempo restante y alertas de un pase por hora.
 *
 * @param {Record<string, any> | null | undefined} pase
 * @param {number} [ahoraMs]
 * @returns {{
 *   totales: number,
 *   consumidosMin: number,
 *   restantesMin: number,
 *   restantesSeg: number,
 *   porcentaje: number,
 *   pocoTiempo: boolean,
 *   agotado: boolean,
 *   finEstimadoIso: string | null,
 * } | null}
 */
export function calcularTiempoPase(pase, ahoraMs = Date.now()) {
  if (!pase || pase.tipo !== 'por_hora' || !pase.minutos_totales) {
    return null
  }

  const totales = Math.max(1, Number(pase.minutos_totales))
  const baseConsumidos = Math.max(0, Number(pase.minutos_consumidos ?? 0))

  if (pase.estado === 'activo' && pase.ultima_entrada_at) {
    const entradaMs = new Date(pase.ultima_entrada_at).getTime()
    if (!Number.isNaN(entradaMs)) {
      const transcurridosSeg = Math.max(0, Math.floor((ahoraMs - entradaMs) / 1000))
      const consumidosMin = Math.min(totales, baseConsumidos + Math.floor(transcurridosSeg / 60))
      const restantesAlEntrarMin = Math.max(0, totales - baseConsumidos)
      const finPorMinutosMs = entradaMs + restantesAlEntrarMin * 60_000
      const finVigenciaRaw = pase.fecha_fin_vigencia ? new Date(pase.fecha_fin_vigencia).getTime() : Number.POSITIVE_INFINITY
      const finVigenciaMs = Number.isNaN(finVigenciaRaw) ? Number.POSITIVE_INFINITY : finVigenciaRaw
      const finEfectivoMs = Math.min(finPorMinutosMs, finVigenciaMs)
      const restantesSeg = Math.max(0, Math.ceil((finEfectivoMs - ahoraMs) / 1000))
      const restantesMin = Math.ceil(restantesSeg / 60)
      const agotado = restantesSeg <= 0
      const pocoTiempo = !agotado && restantesSeg <= UMBRAL_POCO_TIEMPO_MIN * 60
      const porcentaje = Math.min(100, Math.max(0, Math.round(((totales * 60 - restantesSeg) / (totales * 60)) * 100)))

      return {
        totales,
        consumidosMin,
        restantesMin,
        restantesSeg,
        porcentaje,
        pocoTiempo,
        agotado,
        finEstimadoIso: Number.isFinite(finEfectivoMs) ? new Date(finEfectivoMs).toISOString() : null,
      }
    }
  }

  const consumidosMin = Math.min(totales, baseConsumidos)
  const restantesMin = Math.max(0, totales - consumidosMin)
  const porcentaje = Math.min(100, Math.max(0, Math.round((consumidosMin / totales) * 100)))

  return {
    totales,
    consumidosMin,
    restantesMin,
    restantesSeg: restantesMin * 60,
    porcentaje,
    pocoTiempo: false,
    agotado: pase.estado === 'expirado',
    finEstimadoIso: null,
  }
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
  { value: 'qr', label: 'QR' },
  { value: 'tarjeta', label: 'Tarjeta' },
  { value: 'transferencia', label: 'Transferencia' },
]

export function etiquetaMetodoPago(metodo) {
  return METODOS_PAGO.find((m) => m.value === metodo)?.label ?? metodo ?? '—'
}

export const TARIFAS_SALA = {
  por_hora: {
    label: 'Por hora',
    precio: '5.00',
    descripcion: 'Acceso inmediato a sala y consulta de ejemplares hasta la hora de cierre de hoy',
    detalleCorto: 'Pausable · vence al cierre',
  },
  por_dia: {
    label: 'Hasta el cierre',
    precio: '15.00',
    descripcion: 'Acceso desde la compra hasta la hora de cierre del mismo día. No se guarda para el día siguiente.',
    detalleCorto: 'Solo hoy · vence al cierre',
  },
  mensual: {
    label: 'Mensual',
    precio: '100.00',
    descripcion: 'Acceso ilimitado, prioridad en novedades y eventos',
    detalleCorto: '30 días continuos de acceso',
  },
}

export function etiquetaTipoPase(tipo) {
  return TARIFAS_SALA[tipo]?.label ?? tipo ?? '—'
}

export function claseEstadoPase(estado) {
  const mapa = {
    emitido: 'bg-papel-alt text-midnight border-borde-fuerte',
    activo: 'bg-exito-fondo text-exito border-exito-borde',
    pausado: 'bg-advertencia-fondo text-advertencia border-advertencia-borde',
    cancelado: 'bg-alerta-fondo text-alerta border-alerta-borde',
    expirado: 'bg-papel-alt text-mist border-borde',
  }
  return mapa[estado] ?? 'bg-papel-alt text-mist border-borde'
}

/**
 * Devuelve una paleta editorial sobria para portadas tipográficas según categoría.
 * Variaciones: #111B2F, #603A2A, #2A1B15, #3A4A40, #4B3B47 con marco en #CDB58E.
 *
 * @param {string | null | undefined} categoria
 * @returns {{ fondoHex: string, lomoHex: string, acentoHex: string, motivo: string }}
 */
export function estiloPortadaCategoria(categoria) {
  const texto = String(categoria || 'General').trim().toLowerCase()

  const porCategoriaConocida = {
    'programación': {
      fondoHex: '#111B2F',
      lomoHex: '#0B1220',
      acentoHex: '#CDB58E',
      motivo: 'grid',
    },
    'literatura': {
      fondoHex: '#603A2A',
      lomoHex: '#46291D',
      acentoHex: '#CDB58E',
      motivo: 'frame',
    },
    'ciencia y tecnología': {
      fondoHex: '#3A4A40',
      lomoHex: '#28352D',
      acentoHex: '#CDB58E',
      motivo: 'orbital',
    },
    'historia y filosofía': {
      fondoHex: '#2A1B15',
      lomoHex: '#1C110D',
      acentoHex: '#CDB58E',
      motivo: 'pillar',
    },
    'negocios y economía': {
      fondoHex: '#4B3B47',
      lomoHex: '#352932',
      acentoHex: '#CDB58E',
      motivo: 'ledger',
    },
  }

  if (porCategoriaConocida[texto]) {
    return porCategoriaConocida[texto]
  }

  const variantes = Object.values(porCategoriaConocida)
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

const ETIQUETAS_ORIGEN_MOVIMIENTO = {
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

const MESES_CORTOS_ES = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic']

/**
 * Formatea un periodo YYYY-MM a etiqueta legible corta (ej. "2026-12" -> "Dic 2026").
 *
 * @param {string | null | undefined} periodo
 * @returns {string}
 */
export function formatearPeriodoMes(periodo) {
  if (!periodo) return '—'
  const match = /^(\d{4})-(0[1-9]|1[0-2])$/.exec(String(periodo).trim())
  if (!match) return String(periodo)
  const anio = match[1]
  const mesIdx = Number(match[2]) - 1
  return `${MESES_CORTOS_ES[mesIdx]} ${anio}`
}
