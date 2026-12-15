import ExcelJS from 'exceljs'
import {
  aCentavos,
  deCentavos,
  etiquetaMetodoPago,
  etiquetaOrigenMovimiento,
  formatearFecha,
  formatearFechaHora,
} from './format.js'

const COLOR_MIDNIGHT = 'FF111B2F'
const COLOR_PARCHMENT = 'FFCDB58E'
const COLOR_PAPEL = 'FFFAF7F0'
const COLOR_BORDE = 'FFE2D9C8'
const COLOR_ESPRESSO = 'FF2A1B15'
const COLOR_MIST = 'FF5C514B'
const COLOR_ALERTA_FONDO = 'FFFDF2E9'

const FORMATO_MONEDA = '"Bs" #,##0.00'
const FORMATO_ENTERO = '#,##0'

function aNumero(valor) {
  const num = Number(valor ?? 0)
  return Number.isFinite(num) ? num : 0
}

function sumarMontosCentavos(items, selector) {
  const totalCentavos = items.reduce((acc, item) => acc + aCentavos(selector(item)), 0)
  return deCentavos(totalCentavos)
}

function celdaConFormato(valor, numFmt) {
  return { __valor: valor, __numFmt: numFmt }
}

function formatearPeriodo(filtros) {
  const desde = filtros?.desde ? formatearFecha(filtros.desde) : null
  const hasta = filtros?.hasta ? formatearFecha(filtros.hasta) : null
  if (desde && hasta) return `${desde} al ${hasta}`
  if (desde) return `Desde ${desde}`
  if (hasta) return `Hasta ${hasta}`
  return 'Todo el historial'
}

function selloArchivo() {
  const ahora = new Date()
  const y = ahora.getFullYear()
  const m = String(ahora.getMonth() + 1).padStart(2, '0')
  const d = String(ahora.getDate()).padStart(2, '0')
  return `${y}${m}${d}`
}

function aplicarBordeCelda(celda, color = COLOR_BORDE) {
  celda.border = {
    top: { style: 'thin', color: { argb: color } },
    left: { style: 'thin', color: { argb: color } },
    bottom: { style: 'thin', color: { argb: color } },
    right: { style: 'thin', color: { argb: color } },
  }
}

function estilizarEncabezadoHoja(hoja, titulo, subtitulo, columnasSpan) {
  const ultimaCol = Math.max(2, columnasSpan)

  hoja.mergeCells(1, 1, 1, ultimaCol)
  const fila1 = hoja.getCell(1, 1)
  fila1.value = `Biblioteca Patolandia — ${titulo}`
  fila1.font = { name: 'Calibri', size: 14, bold: true, color: { argb: COLOR_MIDNIGHT } }
  fila1.alignment = { vertical: 'middle', horizontal: 'left' }
  hoja.getRow(1).height = 24

  hoja.mergeCells(2, 1, 2, ultimaCol)
  const fila2 = hoja.getCell(2, 1)
  fila2.value = `${subtitulo} | Emitido: ${formatearFechaHora(new Date().toISOString())}`
  fila2.font = { name: 'Calibri', size: 10, color: { argb: COLOR_MIST } }
  fila2.alignment = { vertical: 'middle', horizontal: 'left' }
  hoja.getRow(2).height = 18

  return 4
}

function escribirBloqueTabla(hoja, filaInicio, { tituloSeccion, columnas, filas, filaTotal = null }) {
  let filaActual = filaInicio

  if (tituloSeccion) {
    hoja.mergeCells(filaActual, 1, filaActual, columnas.length)
    const celdaTitulo = hoja.getCell(filaActual, 1)
    celdaTitulo.value = tituloSeccion
    celdaTitulo.font = { name: 'Calibri', size: 11, bold: true, color: { argb: COLOR_ESPRESSO } }
    hoja.getRow(filaActual).height = 20
    filaActual += 1
  }

  const rowHeader = hoja.getRow(filaActual)
  rowHeader.height = 22
  columnas.forEach((col, idx) => {
    const cell = rowHeader.getCell(idx + 1)
    cell.value = col.header
    cell.font = { name: 'Calibri', size: 10, bold: true, color: { argb: COLOR_PARCHMENT } }
    cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: COLOR_MIDNIGHT } }
    cell.alignment = {
      vertical: 'middle',
      horizontal: col.align || 'left',
      wrapText: true,
    }
    aplicarBordeCelda(cell, COLOR_MIDNIGHT)
  })
  filaActual += 1

  if (filas.length === 0) {
    hoja.mergeCells(filaActual, 1, filaActual, columnas.length)
    const emptyCell = hoja.getCell(filaActual, 1)
    emptyCell.value = 'Sin registros para el criterio seleccionado.'
    emptyCell.font = { name: 'Calibri', size: 10, italic: true, color: { argb: COLOR_MIST } }
    emptyCell.alignment = { vertical: 'middle', horizontal: 'center' }
    hoja.getRow(filaActual).height = 20
    aplicarBordeCelda(emptyCell)
    filaActual += 1
  } else {
    filas.forEach((datosFila, idxFila) => {
      const row = hoja.getRow(filaActual)
      row.height = 19
      const fondoZebra = idxFila % 2 === 1

      columnas.forEach((col, idxCol) => {
        const cell = row.getCell(idxCol + 1)
        const bruto = datosFila[idxCol]
        const esEnvuelto = bruto !== null && typeof bruto === 'object' && '__valor' in bruto
        const valor = esEnvuelto ? bruto.__valor : bruto
        const formato = esEnvuelto ? bruto.__numFmt : col.numFmt

        cell.value = valor
        cell.font = { name: 'Calibri', size: 10, color: { argb: COLOR_ESPRESSO } }
        if (fondoZebra) {
          cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: COLOR_PAPEL } }
        }
        cell.alignment = {
          vertical: 'middle',
          horizontal: col.align || 'left',
          wrapText: Boolean(col.wrapText),
        }
        if (formato && typeof valor === 'number') {
          cell.numFmt = formato
        }
        aplicarBordeCelda(cell)
      })
      filaActual += 1
    })
  }

  if (filaTotal) {
    const row = hoja.getRow(filaActual)
    row.height = 20
    columnas.forEach((col, idxCol) => {
      const cell = row.getCell(idxCol + 1)
      const valor = filaTotal[idxCol]
      cell.value = valor
      cell.font = { name: 'Calibri', size: 10, bold: true, color: { argb: COLOR_MIDNIGHT } }
      cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: COLOR_PAPEL } }
      cell.alignment = { vertical: 'middle', horizontal: col.align || 'left' }
      if (col.numFmt && typeof valor === 'number') {
        cell.numFmt = col.numFmt
      }
      aplicarBordeCelda(cell, COLOR_PARCHMENT)
    })
    filaActual += 1
  }

  return filaActual + 1
}

function ajustarAnchosColumnas(hoja, anchosMinimos = []) {
  hoja.columns.forEach((columna, idx) => {
    let maxLargo = anchosMinimos[idx] ?? 12
    columna.eachCell({ includeEmpty: false }, (cell) => {
      if (cell.row <= 2) return
      const texto = cell.value === null || cell.value === undefined ? '' : String(cell.value)
      const largo = texto.length + 4
      if (largo > maxLargo) {
        maxLargo = largo
      }
    })
    columna.width = Math.min(48, Math.max(10, maxLargo))
  })
}

function construirExcelVentas(workbook, datos) {
  const periodo = `Período: ${formatearPeriodo(datos.filtros)}`

  // Hoja 1: Resumen, Métodos de pago y Categorías
  const hojaResumen = workbook.addWorksheet('Resumen Ventas')
  let fila = estilizarEncabezadoHoja(hojaResumen, 'Reporte de Ventas', periodo, 4)

  fila = escribirBloqueTabla(hojaResumen, fila, {
    tituloSeccion: 'Indicadores Generales',
    columnas: [
      { header: 'Indicador', align: 'left' },
      { header: 'Valor', align: 'right' },
    ],
    filas: [
      ['Total de ventas realizadas', celdaConFormato(aNumero(datos.resumen?.total_ventas), FORMATO_ENTERO)],
      ['Monto total vendido', celdaConFormato(aNumero(datos.resumen?.monto_total), FORMATO_MONEDA)],
      ['Unidades vendidas', celdaConFormato(aNumero(datos.resumen?.unidades_vendidas), FORMATO_ENTERO)],
      ['Ticket promedio', celdaConFormato(aNumero(datos.resumen?.ticket_promedio), FORMATO_MONEDA)],
    ],
  })

  const metodos = datos.por_metodo_pago ?? []
  fila = escribirBloqueTabla(hojaResumen, fila, {
    tituloSeccion: 'Ventas por Método de Pago',
    columnas: [
      { header: 'Método de Pago', align: 'left' },
      { header: 'Cantidad de Ventas', align: 'right', numFmt: FORMATO_ENTERO },
      { header: 'Monto Total (Bs)', align: 'right', numFmt: FORMATO_MONEDA },
    ],
    filas: metodos.map((m) => [
      etiquetaMetodoPago(m.metodo_pago),
      aNumero(m.cantidad_ventas),
      aNumero(m.monto_total),
    ]),
    filaTotal: metodos.length > 0
      ? [
          'Total',
          metodos.reduce((acc, m) => acc + aNumero(m.cantidad_ventas), 0),
          sumarMontosCentavos(metodos, (m) => m.monto_total),
        ]
      : null,
  })

  const categorias = datos.por_categoria ?? []
  escribirBloqueTabla(hojaResumen, fila, {
    tituloSeccion: 'Ventas por Categoría',
    columnas: [
      { header: 'Categoría', align: 'left' },
      { header: 'Unidades Vendidas', align: 'right', numFmt: FORMATO_ENTERO },
      { header: 'Monto Total (Bs)', align: 'right', numFmt: FORMATO_MONEDA },
    ],
    filas: categorias.map((c) => [
      c.categoria,
      aNumero(c.unidades_vendidas),
      aNumero(c.monto_total),
    ]),
    filaTotal: categorias.length > 0
      ? [
          'Total',
          categorias.reduce((acc, c) => acc + aNumero(c.unidades_vendidas), 0),
          sumarMontosCentavos(categorias, (c) => c.monto_total),
        ]
      : null,
  })
  ajustarAnchosColumnas(hojaResumen, [30, 22, 22])

  // Hoja 2: Top Libros
  const hojaTop = workbook.addWorksheet('Top Libros')
  const filaTop = estilizarEncabezadoHoja(hojaTop, 'Top 10 Libros Más Vendidos', periodo, 7)
  const topLibros = datos.top_libros ?? []
  escribirBloqueTabla(hojaTop, filaTop, {
    tituloSeccion: null,
    columnas: [
      { header: '#', align: 'center', numFmt: FORMATO_ENTERO },
      { header: 'ISBN', align: 'left' },
      { header: 'Título', align: 'left', wrapText: true },
      { header: 'Autor', align: 'left' },
      { header: 'Categoría', align: 'left' },
      { header: 'Unidades Vendidas', align: 'right', numFmt: FORMATO_ENTERO },
      { header: 'Ingresos (Bs)', align: 'right', numFmt: FORMATO_MONEDA },
    ],
    filas: topLibros.map((l, i) => [
      i + 1,
      l.isbn || '—',
      l.titulo,
      l.autor,
      l.categoria,
      aNumero(l.unidades_vendidas),
      aNumero(l.monto_total),
    ]),
    filaTotal: topLibros.length > 0
      ? [
          '',
          '',
          'Total Top 10',
          '',
          '',
          topLibros.reduce((acc, l) => acc + aNumero(l.unidades_vendidas), 0),
          sumarMontosCentavos(topLibros, (l) => l.monto_total),
        ]
      : null,
  })
  hojaTop.views = [{ state: 'frozen', ySplit: filaTop }]
  ajustarAnchosColumnas(hojaTop, [6, 18, 34, 24, 18, 18, 18])

  // Hoja 3: Ventas por Día
  const hojaDias = workbook.addWorksheet('Ventas por Día')
  const filaDias = estilizarEncabezadoHoja(hojaDias, 'Evolución Diaria de Ventas', periodo, 3)
  const porDia = datos.por_dia ?? []
  escribirBloqueTabla(hojaDias, filaDias, {
    tituloSeccion: null,
    columnas: [
      { header: 'Fecha', align: 'left' },
      { header: 'Cantidad de Ventas', align: 'right', numFmt: FORMATO_ENTERO },
      { header: 'Monto Total (Bs)', align: 'right', numFmt: FORMATO_MONEDA },
    ],
    filas: porDia.map((d) => [
      formatearFecha(d.dia),
      aNumero(d.cantidad_ventas),
      aNumero(d.monto_total),
    ]),
    filaTotal: porDia.length > 0
      ? [
          'Total',
          porDia.reduce((acc, d) => acc + aNumero(d.cantidad_ventas), 0),
          sumarMontosCentavos(porDia, (d) => d.monto_total),
        ]
      : null,
  })
  hojaDias.views = [{ state: 'frozen', ySplit: filaDias }]
  ajustarAnchosColumnas(hojaDias, [18, 22, 22])
}

function construirExcelInventario(workbook, datos) {
  const umbral = datos.umbral_bajo_stock ?? 5
  const subtitulo = `Umbral de bajo stock: <= ${umbral} unidades`

  // Hoja 1: Resumen
  const hojaResumen = workbook.addWorksheet('Resumen Inventario')
  const filaResumen = estilizarEncabezadoHoja(hojaResumen, 'Reporte de Inventario', subtitulo, 3)

  escribirBloqueTabla(hojaResumen, filaResumen, {
    tituloSeccion: 'Indicadores Generales',
    columnas: [
      { header: 'Indicador', align: 'left' },
      { header: 'Valor', align: 'right' },
    ],
    filas: [
      ['Total de títulos registrados', celdaConFormato(aNumero(datos.resumen?.total_titulos), FORMATO_ENTERO)],
      ['Unidades disponibles para venta', celdaConFormato(aNumero(datos.resumen?.total_unidades_venta), FORMATO_ENTERO)],
      ['Unidades en sala de lectura', celdaConFormato(aNumero(datos.resumen?.total_unidades_sala), FORMATO_ENTERO)],
      ['Valorización de inventario de venta (Bs)', celdaConFormato(aNumero(datos.resumen?.valor_inventario_venta), FORMATO_MONEDA)],
      [`Títulos con bajo stock (<= ${umbral} unid.)`, celdaConFormato(aNumero(datos.resumen?.libros_bajo_stock_count), FORMATO_ENTERO)],
      ['Títulos sin stock para venta (0 unid.)', celdaConFormato(aNumero(datos.resumen?.libros_sin_stock_venta_count), FORMATO_ENTERO)],
    ],
  })
  ajustarAnchosColumnas(hojaResumen, [42, 22])

  // Hoja 2: Por Categoría
  const hojaCat = workbook.addWorksheet('Por Categoría')
  const filaCat = estilizarEncabezadoHoja(hojaCat, 'Inventario por Categoría', subtitulo, 5)
  const categorias = datos.por_categoria ?? []
  escribirBloqueTabla(hojaCat, filaCat, {
    tituloSeccion: null,
    columnas: [
      { header: 'Categoría', align: 'left' },
      { header: 'Títulos', align: 'right', numFmt: FORMATO_ENTERO },
      { header: 'Stock Venta', align: 'right', numFmt: FORMATO_ENTERO },
      { header: 'Stock Sala', align: 'right', numFmt: FORMATO_ENTERO },
      { header: 'Valorizado Venta (Bs)', align: 'right', numFmt: FORMATO_MONEDA },
    ],
    filas: categorias.map((c) => [
      c.categoria,
      aNumero(c.titulos),
      aNumero(c.unidades_venta),
      aNumero(c.unidades_sala),
      aNumero(c.valor_inventario_venta),
    ]),
    filaTotal: categorias.length > 0
      ? [
          'Total',
          categorias.reduce((acc, c) => acc + aNumero(c.titulos), 0),
          categorias.reduce((acc, c) => acc + aNumero(c.unidades_venta), 0),
          categorias.reduce((acc, c) => acc + aNumero(c.unidades_sala), 0),
          sumarMontosCentavos(categorias, (c) => c.valor_inventario_venta),
        ]
      : null,
  })
  hojaCat.views = [{ state: 'frozen', ySplit: filaCat }]
  ajustarAnchosColumnas(hojaCat, [26, 14, 16, 16, 24])

  // Hoja 3: Alertas Bajo Stock
  const hojaAlertas = workbook.addWorksheet('Alertas Bajo Stock')
  const filaAlertas = estilizarEncabezadoHoja(hojaAlertas, 'Alertas de Bajo Stock para Venta', subtitulo, 8)
  const alertas = datos.alertas_bajo_stock ?? []
  const filaFinAlertas = escribirBloqueTabla(hojaAlertas, filaAlertas, {
    tituloSeccion: null,
    columnas: [
      { header: 'ID', align: 'center', numFmt: FORMATO_ENTERO },
      { header: 'ISBN', align: 'left' },
      { header: 'Título', align: 'left', wrapText: true },
      { header: 'Autor', align: 'left' },
      { header: 'Categoría', align: 'left' },
      { header: 'Stock Venta', align: 'right', numFmt: FORMATO_ENTERO },
      { header: 'Stock Sala', align: 'right', numFmt: FORMATO_ENTERO },
      { header: 'Precio Venta (Bs)', align: 'right', numFmt: FORMATO_MONEDA },
    ],
    filas: alertas.map((a) => [
      aNumero(a.id),
      a.isbn || '—',
      a.titulo,
      a.autor,
      a.categoria,
      aNumero(a.stock_venta),
      aNumero(a.stock_sala),
      aNumero(a.precio_venta),
    ]),
  })

  // Resaltar visualmente celdas con stock_venta === 0 en la hoja de alertas
  if (alertas.length > 0) {
    for (let r = filaAlertas + 1; r < filaFinAlertas - 1; r += 1) {
      const celdaStock = hojaAlertas.getCell(r, 6)
      if (celdaStock.value === 0) {
        celdaStock.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: COLOR_ALERTA_FONDO } }
        celdaStock.font = { name: 'Calibri', size: 10, bold: true, color: { argb: 'FF991B1B' } }
      }
    }
  }
  hojaAlertas.views = [{ state: 'frozen', ySplit: filaAlertas }]
  ajustarAnchosColumnas(hojaAlertas, [8, 18, 34, 24, 18, 14, 14, 18])
}

function construirExcelCaja(workbook, datos) {
  const periodo = `Período: ${formatearPeriodo(datos.filtros)}`

  // Hoja 1: Resumen y Movimientos
  const hojaResumen = workbook.addWorksheet('Resumen Caja')
  let fila = estilizarEncabezadoHoja(hojaResumen, 'Reporte de Caja y Movimientos', periodo, 4)

  fila = escribirBloqueTabla(hojaResumen, fila, {
    tituloSeccion: 'Resumen de Arqueos',
    columnas: [
      { header: 'Indicador', align: 'left' },
      { header: 'Valor', align: 'right' },
    ],
    filas: [
      ['Total de cajas', celdaConFormato(aNumero(datos.resumen?.total_cajas), FORMATO_ENTERO)],
      ['Cajas abiertas', celdaConFormato(aNumero(datos.resumen?.cajas_abiertas), FORMATO_ENTERO)],
      ['Cajas cerradas', celdaConFormato(aNumero(datos.resumen?.cajas_cerradas), FORMATO_ENTERO)],
      ['Monto inicial acumulado', celdaConFormato(aNumero(datos.resumen?.total_monto_inicial), FORMATO_MONEDA)],
      ['Esperado acumulado (efectivo)', celdaConFormato(aNumero(datos.resumen?.total_monto_esperado), FORMATO_MONEDA)],
      ['Declarado acumulado', celdaConFormato(aNumero(datos.resumen?.total_monto_final_declarado), FORMATO_MONEDA)],
      ['Diferencia acumulada', celdaConFormato(aNumero(datos.resumen?.diferencia_acumulada), FORMATO_MONEDA)],
    ],
  })

  const metodos = datos.por_metodo_pago ?? []
  fila = escribirBloqueTabla(hojaResumen, fila, {
    tituloSeccion: 'Movimientos por Método de Pago',
    columnas: [
      { header: 'Método de Pago', align: 'left' },
      { header: 'Ingresos (Bs)', align: 'right', numFmt: FORMATO_MONEDA },
      { header: 'Egresos (Bs)', align: 'right', numFmt: FORMATO_MONEDA },
      { header: 'Neto (Bs)', align: 'right', numFmt: FORMATO_MONEDA },
    ],
    filas: metodos.map((m) => [
      etiquetaMetodoPago(m.metodo_pago),
      aNumero(m.ingresos),
      aNumero(m.egresos),
      aNumero(m.neto),
    ]),
    filaTotal: metodos.length > 0
      ? [
          'Total',
          sumarMontosCentavos(metodos, (m) => m.ingresos),
          sumarMontosCentavos(metodos, (m) => m.egresos),
          sumarMontosCentavos(metodos, (m) => m.neto),
        ]
      : null,
  })

  const origenes = datos.por_origen ?? []
  escribirBloqueTabla(hojaResumen, fila, {
    tituloSeccion: 'Movimientos por Origen',
    columnas: [
      { header: 'Origen', align: 'left' },
      { header: 'Cantidad de Movimientos', align: 'right', numFmt: FORMATO_ENTERO },
      { header: 'Ingresos (Bs)', align: 'right', numFmt: FORMATO_MONEDA },
      { header: 'Egresos (Bs)', align: 'right', numFmt: FORMATO_MONEDA },
    ],
    filas: origenes.map((o) => [
      etiquetaOrigenMovimiento(o.origen_tipo),
      aNumero(o.cantidad_movimientos),
      aNumero(o.ingresos),
      aNumero(o.egresos),
    ]),
    filaTotal: origenes.length > 0
      ? [
          'Total',
          origenes.reduce((acc, o) => acc + aNumero(o.cantidad_movimientos), 0),
          sumarMontosCentavos(origenes, (o) => o.ingresos),
          sumarMontosCentavos(origenes, (o) => o.egresos),
        ]
      : null,
  })
  ajustarAnchosColumnas(hojaResumen, [34, 22, 20, 20])

  // Hoja 2: Historial de Cajas
  const hojaCajas = workbook.addWorksheet('Historial de Cajas')
  const filaCajas = estilizarEncabezadoHoja(hojaCajas, 'Historial Detallado de Cajas', periodo, 10)
  const cajas = datos.cajas ?? []
  escribirBloqueTabla(hojaCajas, filaCajas, {
    tituloSeccion: null,
    columnas: [
      { header: 'Caja #', align: 'center', numFmt: FORMATO_ENTERO },
      { header: 'Empleado', align: 'left' },
      { header: 'Correo', align: 'left' },
      { header: 'Fecha Apertura', align: 'left' },
      { header: 'Fecha Cierre', align: 'left' },
      { header: 'Inicial (Bs)', align: 'right', numFmt: FORMATO_MONEDA },
      { header: 'Esperado (Bs)', align: 'right', numFmt: FORMATO_MONEDA },
      { header: 'Declarado (Bs)', align: 'right', numFmt: FORMATO_MONEDA },
      { header: 'Diferencia (Bs)', align: 'right', numFmt: FORMATO_MONEDA },
      { header: 'Estado', align: 'center' },
    ],
    filas: cajas.map((c) => [
      aNumero(c.id),
      c.empleado?.nombre || `#${c.empleado_id}`,
      c.empleado?.email || '—',
      formatearFechaHora(c.fecha_apertura),
      c.fecha_cierre ? formatearFechaHora(c.fecha_cierre) : 'En curso',
      aNumero(c.monto_inicial),
      c.monto_esperado != null ? aNumero(c.monto_esperado) : null,
      c.monto_final_declarado != null ? aNumero(c.monto_final_declarado) : null,
      c.diferencia != null ? aNumero(c.diferencia) : null,
      c.abierta ? 'Abierta' : 'Cerrada',
    ]),
  })
  hojaCajas.views = [{ state: 'frozen', ySplit: filaCajas }]
  ajustarAnchosColumnas(hojaCajas, [10, 24, 26, 20, 20, 16, 16, 16, 16, 12])
}

/**
 * Construye el libro ExcelJS para el reporte indicado.
 *
 * @param {'ventas'|'inventario'|'caja'} tipo
 * @param {Record<string, any>} datos
 * @returns {{ workbook: ExcelJS.Workbook, nombreArchivo: string }}
 */
export function construirWorkbookExcel(tipo, datos) {
  const workbook = new ExcelJS.Workbook()
  workbook.creator = 'Biblioteca Patolandia'
  workbook.created = new Date()

  const fechaSello = selloArchivo()

  if (tipo === 'ventas') {
    construirExcelVentas(workbook, datos)
    return { workbook, nombreArchivo: `reporte-ventas-${fechaSello}.xlsx` }
  }

  if (tipo === 'inventario') {
    construirExcelInventario(workbook, datos)
    return { workbook, nombreArchivo: `reporte-inventario-${fechaSello}.xlsx` }
  }

  construirExcelCaja(workbook, datos)
  return { workbook, nombreArchivo: `reporte-caja-${fechaSello}.xlsx` }
}

/**
 * Genera y descarga el archivo .xlsx del reporte actual en el navegador.
 *
 * @param {'ventas'|'inventario'|'caja'} tipo
 * @param {Record<string, any>} datos
 */
export async function exportarReporteExcel(tipo, datos) {
  const { workbook, nombreArchivo } = construirWorkbookExcel(tipo, datos)
  const buffer = await workbook.xlsx.writeBuffer()
  const blob = new Blob([buffer], {
    type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
  })

  const url = URL.createObjectURL(blob)
  const enlace = document.createElement('a')
  enlace.href = url
  enlace.download = nombreArchivo
  document.body.appendChild(enlace)
  enlace.click()
  document.body.removeChild(enlace)
  setTimeout(() => URL.revokeObjectURL(url), 1000)
}
