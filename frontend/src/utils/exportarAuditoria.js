import ExcelJS from 'exceljs'
import { formatearFechaHora } from './format.js'

const COLOR_MIDNIGHT = 'FF111B2F'
const COLOR_PARCHMENT = 'FFCDB58E'
const COLOR_PAPEL = 'FFFAF7F0'
const COLOR_BORDE = 'FFE2D9C8'
const COLOR_ESPRESSO = 'FF2A1B15'
const COLOR_MIST = 'FF5C514B'

const ETIQUETA_AMBITO = {
  venta: 'Stock de venta',
  sala: 'Stock de sala',
  total: 'Total (venta + sala)',
}

function selloArchivo() {
  const ahora = new Date()
  const y = ahora.getFullYear()
  const m = String(ahora.getMonth() + 1).padStart(2, '0')
  const d = String(ahora.getDate()).padStart(2, '0')
  return `${y}${m}${d}`
}

function aplicarBorde(celda) {
  celda.border = {
    top: { style: 'thin', color: { argb: COLOR_BORDE } },
    left: { style: 'thin', color: { argb: COLOR_BORDE } },
    bottom: { style: 'thin', color: { argb: COLOR_BORDE } },
    right: { style: 'thin', color: { argb: COLOR_BORDE } },
  }
}

function estilizarCabeceraTabla(hoja, fila, headers) {
  headers.forEach((h, idx) => {
    const c = hoja.getCell(fila, idx + 1)
    c.value = h.label
    c.font = { name: 'Calibri', size: 10, bold: true, color: { argb: COLOR_PARCHMENT } }
    c.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: COLOR_MIDNIGHT } }
    c.alignment = { vertical: 'middle', horizontal: h.align || 'left' }
    aplicarBorde(c)
  })
  hoja.getRow(fila).height = 22
}

/**
 * Construye un workbook ExcelJS con el resultado de una auditoría física de inventario.
 * Función pura testeable en Node sin APIs de navegador.
 *
 * @param {object} params
 * @param {'venta' | 'sala' | 'total'} params.ambito
 * @param {object} params.resumen
 * @param {Array<object>} params.filas
 * @param {Array<{ isbn: string, cantidad: number }>} params.noRegistrados
 * @param {string | null} [params.iniciadoEn]
 * @returns {ExcelJS.Workbook}
 */
export function construirWorkbookAuditoria({
  ambito = 'venta',
  resumen = {},
  filas = [],
  noRegistrados = [],
  iniciadoEn = null,
} = {}) {
  const wb = new ExcelJS.Workbook()
  wb.creator = 'Biblioteca Patolandia'
  wb.created = new Date()

  const etiquetaAmbito = ETIQUETA_AMBITO[ambito] || ambito
  const emitidoEn = formatearFechaHora(new Date().toISOString())

  // 1. Hoja Resumen
  const wsResumen = wb.addWorksheet('Resumen')
  wsResumen.columns = [{ width: 34 }, { width: 22 }]

  wsResumen.mergeCells(1, 1, 1, 2)
  const r1 = wsResumen.getCell(1, 1)
  r1.value = 'Biblioteca Patolandia — Auditoría Física de Inventario'
  r1.font = { name: 'Calibri', size: 14, bold: true, color: { argb: COLOR_MIDNIGHT } }
  wsResumen.getRow(1).height = 26

  wsResumen.mergeCells(2, 1, 2, 2)
  const r2 = wsResumen.getCell(2, 1)
  r2.value = `Ámbito: ${etiquetaAmbito} | Emitido: ${emitidoEn}${iniciadoEn ? ` | Inicio: ${formatearFechaHora(iniciadoEn)}` : ''}`
  r2.font = { name: 'Calibri', size: 10, color: { argb: COLOR_MIST } }
  wsResumen.getRow(2).height = 18

  estilizarCabeceraTabla(wsResumen, 4, [
    { label: 'Indicador', align: 'left' },
    { label: 'Valor', align: 'right' },
  ])

  const indicadores = [
    ['Títulos en catálogo', Number(resumen.totalTitulos ?? filas.length)],
    ['Títulos auditados (escaneados)', Number(resumen.auditados ?? 0)],
    ['Títulos exactos (coinciden)', Number(resumen.coinciden ?? 0)],
    ['Títulos con faltante', Number(resumen.faltantes ?? 0)],
    ['Títulos con sobrante', Number(resumen.sobrantes ?? 0)],
    ['Unidades esperadas', Number(resumen.unidadesEsperadas ?? 0)],
    ['Unidades contadas físicamente', Number(resumen.unidadesContadas ?? 0)],
    ['Diferencia neta (unidades)', Number(resumen.diferenciaNeta ?? 0)],
    ['Códigos no registrados (distintos)', noRegistrados.length],
  ]

  indicadores.forEach(([label, valor], i) => {
    const rowIdx = 5 + i
    const cLabel = wsResumen.getCell(rowIdx, 1)
    const cVal = wsResumen.getCell(rowIdx, 2)
    cLabel.value = label
    cLabel.font = { name: 'Calibri', size: 10, color: { argb: COLOR_ESPRESSO } }
    cVal.value = valor
    cVal.numFmt = '#,##0'
    cVal.font = { name: 'Calibri', size: 10, bold: true, color: { argb: COLOR_MIDNIGHT } }
    cVal.alignment = { horizontal: 'right' }
    if (i % 2 === 1) {
      cLabel.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: COLOR_PAPEL } }
      cVal.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: COLOR_PAPEL } }
    }
    aplicarBorde(cLabel)
    aplicarBorde(cVal)
  })

  // 2. Hoja Detalle
  const wsDetalle = wb.addWorksheet('Detalle')
  const headersDetalle = [
    { label: 'ISBN', width: 20, align: 'left' },
    { label: 'Título', width: 38, align: 'left' },
    { label: 'Autor', width: 26, align: 'left' },
    { label: 'Categoría', width: 22, align: 'left' },
    { label: 'Esperado', width: 12, align: 'right' },
    { label: 'Conteo físico', width: 14, align: 'right' },
    { label: 'Diferencia', width: 12, align: 'right' },
    { label: 'Estado', width: 16, align: 'center' },
  ]
  wsDetalle.columns = headersDetalle.map((h) => ({ width: h.width }))
  estilizarCabeceraTabla(wsDetalle, 1, headersDetalle)

  filas.forEach((f, idx) => {
    const rowIdx = 2 + idx
    const valores = [
      f.isbn,
      f.titulo,
      f.autor,
      f.categoria,
      Number(f.esperado ?? 0),
      Number(f.contado ?? 0),
      Number(f.diferencia ?? 0),
      f.estadoEtiqueta,
    ]
    valores.forEach((val, colIdx) => {
      const cell = wsDetalle.getCell(rowIdx, colIdx + 1)
      cell.value = val
      cell.font = { name: 'Calibri', size: 10, color: { argb: COLOR_ESPRESSO } }
      cell.alignment = { horizontal: headersDetalle[colIdx].align, vertical: 'middle' }
      if (colIdx >= 4 && colIdx <= 6) {
        cell.numFmt = '#,##0'
      }
      if (idx % 2 === 1) {
        cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: COLOR_PAPEL } }
      }
      aplicarBorde(cell)
    })
  })

  // 3. Hoja No registrados
  const wsNoReg = wb.addWorksheet('No registrados')
  wsNoReg.columns = [{ width: 26 }, { width: 18 }]
  estilizarCabeceraTabla(wsNoReg, 1, [
    { label: 'ISBN escaneado', align: 'left' },
    { label: 'Veces escaneado', align: 'right' },
  ])

  if (noRegistrados.length === 0) {
    wsNoReg.mergeCells(2, 1, 2, 2)
    const empty = wsNoReg.getCell(2, 1)
    empty.value = 'Sin códigos no registrados durante esta auditoría.'
    empty.font = { name: 'Calibri', size: 10, italic: true, color: { argb: COLOR_MIST } }
    aplicarBorde(empty)
  } else {
    noRegistrados.forEach((item, idx) => {
      const rowIdx = 2 + idx
      const c1 = wsNoReg.getCell(rowIdx, 1)
      const c2 = wsNoReg.getCell(rowIdx, 2)
      c1.value = item.isbn
      c1.font = { name: 'Calibri', size: 10, color: { argb: COLOR_ESPRESSO } }
      c2.value = Number(item.cantidad ?? 1)
      c2.numFmt = '#,##0'
      c2.alignment = { horizontal: 'right' }
      c2.font = { name: 'Calibri', size: 10, bold: true, color: { argb: COLOR_MIDNIGHT } }
      aplicarBorde(c1)
      aplicarBorde(c2)
    })
  }

  return wb
}

/**
 * Genera y descarga el archivo .xlsx de la auditoría física.
 *
 * @param {object} params
 */
export async function exportarAuditoriaExcel(params) {
  const wb = construirWorkbookAuditoria(params)
  const buffer = await wb.xlsx.writeBuffer()
  const blob = new Blob([buffer], {
    type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
  })
  const url = URL.createObjectURL(blob)
  const link = document.createElement('a')
  link.href = url
  link.download = `auditoria-inventario-${params.ambito || 'venta'}-${selloArchivo()}.xlsx`
  document.body.appendChild(link)
  link.click()
  link.remove()
  setTimeout(() => URL.revokeObjectURL(url), 1000)
}
