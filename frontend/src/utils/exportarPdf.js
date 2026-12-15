import { jsPDF } from 'jspdf'
import autoTable from 'jspdf-autotable'
import {
  etiquetaMetodoPago,
  etiquetaOrigenMovimiento,
  formatearBs,
  formatearFecha,
  formatearFechaHora,
} from './format.js'

const NEGRO = [0, 0, 0]
const BLANCO = [255, 255, 255]

const MARGEN = {
  top: 18,
  right: 16,
  bottom: 20,
  left: 16,
}

function formatearPeriodo(filtros) {
  const desde = filtros?.desde ? formatearFecha(filtros.desde) : null
  const hasta = filtros?.hasta ? formatearFecha(filtros.hasta) : null
  if (desde && hasta) return `${desde} al ${hasta}`
  if (desde) return `Desde ${desde}`
  if (hasta) return `Hasta ${hasta}`
  return 'Todo el historial'
}

function crearDocumentoCartaVertical() {
  return new jsPDF({
    orientation: 'portrait',
    unit: 'mm',
    format: 'letter',
    compress: true,
  })
}

function anchoUtil(doc) {
  return doc.internal.pageSize.getWidth() - MARGEN.left - MARGEN.right
}

function asegurarEspacio(doc, cursorY, alturaRequerida) {
  const limiteY = doc.internal.pageSize.getHeight() - MARGEN.bottom
  if (cursorY + alturaRequerida > limiteY) {
    doc.addPage()
    return MARGEN.top
  }
  return cursorY
}

function dibujarEncabezado(doc, { titulo, subtituloFiltro }) {
  const ancho = anchoUtil(doc)
  const xInicio = MARGEN.left
  const xFin = xInicio + ancho
  const ahora = formatearFechaHora(new Date().toISOString())

  doc.setTextColor(...NEGRO)
  doc.setDrawColor(...NEGRO)

  // Identidad institucional superior
  doc.setFont('helvetica', 'bold')
  doc.setFontSize(9)
  doc.text('BIBLIOTECA PATOLANDIA', xInicio, MARGEN.top)

  doc.setFont('helvetica', 'normal')
  doc.setFontSize(8)
  doc.text('Librería & Sala de Lectura', xInicio, MARGEN.top + 4)

  // Metadatos a la derecha
  doc.setFont('helvetica', 'bold')
  doc.setFontSize(8)
  doc.text('REPORTE GERENCIAL', xFin, MARGEN.top, { align: 'right' })

  doc.setFont('helvetica', 'normal')
  doc.setFontSize(8)
  doc.text(`Emitido: ${ahora}`, xFin, MARGEN.top + 4, { align: 'right' })

  // Línea superior fuerte
  const yLinea1 = MARGEN.top + 7.5
  doc.setLineWidth(0.55)
  doc.line(xInicio, yLinea1, xFin, yLinea1)

  // Título principal del reporte
  const yTitulo = yLinea1 + 8
  doc.setFont('helvetica', 'bold')
  doc.setFontSize(15)
  doc.text(titulo, xInicio, yTitulo)

  doc.setFont('helvetica', 'normal')
  doc.setFontSize(8.5)
  doc.text(subtituloFiltro, xFin, yTitulo, { align: 'right' })

  // Línea delgada inferior del encabezado
  const yLinea2 = yTitulo + 3.5
  doc.setLineWidth(0.2)
  doc.line(xInicio, yLinea2, xFin, yLinea2)

  return yLinea2 + 6
}

function dibujarKpis(doc, cursorY, kpis) {
  const altoCaja = 18
  const y = asegurarEspacio(doc, cursorY, altoCaja + 4)
  const anchoTotal = anchoUtil(doc)
  const columnas = kpis.length
  const anchoCelda = anchoTotal / columnas
  const anchoTextoMax = Math.max(20, anchoCelda - 6)

  doc.setDrawColor(...NEGRO)
  doc.setTextColor(...NEGRO)
  doc.setLineWidth(0.25)
  doc.rect(MARGEN.left, y, anchoTotal, altoCaja)

  kpis.forEach((kpi, indice) => {
    const xCelda = MARGEN.left + indice * anchoCelda
    if (indice > 0) {
      doc.setLineWidth(0.15)
      doc.line(xCelda, y + 2.5, xCelda, y + altoCaja - 2.5)
    }

    doc.setFont('helvetica', 'normal')
    doc.setFontSize(6.5)
    doc.text(String(kpi.etiqueta).toUpperCase(), xCelda + 3, y + 5.2, {
      maxWidth: anchoTextoMax,
    })

    doc.setFont('helvetica', 'bold')
    doc.setFontSize(10)
    doc.text(String(kpi.valor), xCelda + 3, y + 13.5, {
      maxWidth: anchoTextoMax,
    })
  })

  return y + altoCaja + 7
}

function dibujarTituloSeccion(doc, cursorY, texto) {
  const y = asegurarEspacio(doc, cursorY, 16)
  doc.setTextColor(...NEGRO)
  doc.setFont('helvetica', 'bold')
  doc.setFontSize(10)
  doc.text(texto, MARGEN.left, y)
  return y + 2.5
}

function dibujarTablaMinimalista(
  doc,
  cursorY,
  { head, body, columnStyles, emptyText, fontSize = 8, headFontSize = 7.5, cellPadding = 2.2 },
) {
  const filas = body.length > 0
    ? body
    : [[{ content: emptyText || 'Sin registros disponibles.', colSpan: head[0].length, styles: { halign: 'center', fontStyle: 'italic' } }]]

  autoTable(doc, {
    startY: cursorY,
    head,
    body: filas,
    margin: MARGEN,
    tableWidth: anchoUtil(doc),
    theme: 'plain',
    showHead: 'everyPage',
    styles: {
      font: 'helvetica',
      fontSize,
      textColor: NEGRO,
      fillColor: BLANCO,
      cellPadding: { top: cellPadding, right: cellPadding, bottom: cellPadding, left: cellPadding },
      overflow: 'linebreak',
      valign: 'middle',
      lineColor: NEGRO,
      lineWidth: 0,
    },
    headStyles: {
      font: 'helvetica',
      fontSize: headFontSize,
      fontStyle: 'bold',
      textColor: NEGRO,
      fillColor: BLANCO,
      cellPadding: { top: 2.4, right: cellPadding, bottom: 2.4, left: cellPadding },
    },
    columnStyles,
    didDrawCell(data) {
      if (data.section === 'head') {
        // Borde superior fino y borde inferior firme para encabezado editorial negro
        doc.setDrawColor(...NEGRO)
        doc.setLineWidth(0.2)
        doc.line(data.cell.x, data.cell.y, data.cell.x + data.cell.width, data.cell.y)
        doc.setLineWidth(0.45)
        doc.line(
          data.cell.x,
          data.cell.y + data.cell.height,
          data.cell.x + data.cell.width,
          data.cell.y + data.cell.height,
        )
      } else if (data.section === 'body') {
        doc.setDrawColor(...NEGRO)
        doc.setLineWidth(0.12)
        doc.line(
          data.cell.x,
          data.cell.y + data.cell.height,
          data.cell.x + data.cell.width,
          data.cell.y + data.cell.height,
        )
      }
    },
  })

  return (doc.lastAutoTable?.finalY ?? cursorY) + 7
}

function agregarPiesDePagina(doc) {
  const totalPaginas = doc.getNumberOfPages()
  const ancho = doc.internal.pageSize.getWidth()
  const alto = doc.internal.pageSize.getHeight()
  const yLinea = alto - 13.5
  const yTexto = alto - 9.5

  for (let pagina = 1; pagina <= totalPaginas; pagina += 1) {
    doc.setPage(pagina)
    doc.setDrawColor(...NEGRO)
    doc.setTextColor(...NEGRO)
    doc.setLineWidth(0.2)
    doc.line(MARGEN.left, yLinea, ancho - MARGEN.right, yLinea)

    doc.setFont('helvetica', 'normal')
    doc.setFontSize(7.5)
    doc.text('Biblioteca Patolandia — Reporte oficial de gerencia', MARGEN.left, yTexto)
    doc.text(`Página ${pagina} de ${totalPaginas}`, ancho - MARGEN.right, yTexto, { align: 'right' })
  }
}

function selloArchivo() {
  const ahora = new Date()
  const y = ahora.getFullYear()
  const m = String(ahora.getMonth() + 1).padStart(2, '0')
  const d = String(ahora.getDate()).padStart(2, '0')
  return `${y}${m}${d}`
}

/**
 * Construye el documento jsPDF para el reporte indicado.
 *
 * @param {'ventas'|'inventario'|'caja'} tipo
 * @param {Record<string, any>} datos
 * @returns {{ doc: jsPDF, nombreArchivo: string }}
 */
export function construirReportePdf(tipo, datos) {
  const doc = crearDocumentoCartaVertical()
  const fechaSello = selloArchivo()

  if (tipo === 'ventas') {
    let y = dibujarEncabezado(doc, {
      titulo: 'Reporte de Ventas',
      subtituloFiltro: `Período: ${formatearPeriodo(datos.filtros)}`,
    })

    y = dibujarKpis(doc, y, [
      { etiqueta: 'Total de ventas', valor: String(datos.resumen?.total_ventas ?? 0) },
      { etiqueta: 'Monto total vendido', valor: formatearBs(datos.resumen?.monto_total) },
      { etiqueta: 'Unidades vendidas', valor: String(datos.resumen?.unidades_vendidas ?? 0) },
      { etiqueta: 'Ticket promedio', valor: formatearBs(datos.resumen?.ticket_promedio) },
    ])

    y = dibujarTituloSeccion(doc, y, 'Desglose por método de pago')
    y = dibujarTablaMinimalista(doc, y, {
      head: [['MÉTODO DE PAGO', 'CANTIDAD DE VENTAS', 'MONTO TOTAL']],
      body: (datos.por_metodo_pago ?? []).map((item) => [
        etiquetaMetodoPago(item.metodo_pago),
        String(item.cantidad_ventas ?? 0),
        formatearBs(item.monto_total),
      ]),
      columnStyles: {
        0: { cellWidth: 93.9, halign: 'left' },
        1: { cellWidth: 40, halign: 'center' },
        2: { cellWidth: 50, halign: 'right', fontStyle: 'bold' },
      },
      emptyText: 'Sin ventas registradas en el período.',
    })

    y = dibujarTituloSeccion(doc, y, 'Desglose por categoría')
    y = dibujarTablaMinimalista(doc, y, {
      head: [['CATEGORÍA', 'UNIDADES VENDIDAS', 'MONTO TOTAL']],
      body: (datos.por_categoria ?? []).map((cat) => [
        cat.categoria,
        String(cat.unidades_vendidas ?? 0),
        formatearBs(cat.monto_total),
      ]),
      columnStyles: {
        0: { cellWidth: 93.9, halign: 'left' },
        1: { cellWidth: 40, halign: 'center' },
        2: { cellWidth: 50, halign: 'right', fontStyle: 'bold' },
      },
      emptyText: 'Sin ventas por categoría en el período.',
    })

    y = dibujarTituloSeccion(doc, y, 'Top 10 libros más vendidos')
    y = dibujarTablaMinimalista(doc, y, {
      head: [['#', 'ISBN', 'LIBRO / AUTOR', 'CATEGORÍA', 'UNID.', 'INGRESOS']],
      body: (datos.top_libros ?? []).map((libro, index) => [
        String(index + 1),
        libro.isbn || '—',
        `${libro.titulo}\n${libro.autor}`,
        libro.categoria || '—',
        String(libro.unidades_vendidas ?? 0),
        formatearBs(libro.monto_total),
      ]),
      columnStyles: {
        0: { cellWidth: 10, halign: 'center' },
        1: { cellWidth: 31, halign: 'left' },
        2: { cellWidth: 70.9, halign: 'left' },
        3: { cellWidth: 30, halign: 'left' },
        4: { cellWidth: 15, halign: 'center', fontStyle: 'bold' },
        5: { cellWidth: 27, halign: 'right', fontStyle: 'bold' },
      },
      emptyText: 'Sin libros vendidos en el período.',
    })

    if ((datos.por_dia ?? []).length > 0) {
      y = dibujarTituloSeccion(doc, y, 'Evolución diaria de ventas')
      dibujarTablaMinimalista(doc, y, {
        head: [['FECHA', 'VENTAS REALIZADAS', 'MONTO TOTAL']],
        body: datos.por_dia.map((dia) => [
          formatearFecha(dia.dia),
          String(dia.cantidad_ventas ?? 0),
          formatearBs(dia.monto_total),
        ]),
        columnStyles: {
          0: { cellWidth: 63.9, halign: 'left' },
          1: { cellWidth: 55, halign: 'center' },
          2: { cellWidth: 65, halign: 'right', fontStyle: 'bold' },
        },
      })
    }

    agregarPiesDePagina(doc)
    return { doc, nombreArchivo: `reporte-ventas-${fechaSello}.pdf` }
  }

  if (tipo === 'inventario') {
    const umbral = datos.umbral_bajo_stock ?? 5
    let y = dibujarEncabezado(doc, {
      titulo: 'Reporte de Inventario',
      subtituloFiltro: `Umbral bajo stock: <= ${umbral} unid.`,
    })

    y = dibujarKpis(doc, y, [
      { etiqueta: 'Total de títulos', valor: String(datos.resumen?.total_titulos ?? 0) },
      { etiqueta: 'Valor inventario venta', valor: formatearBs(datos.resumen?.valor_inventario_venta) },
      {
        etiqueta: 'Unid. Venta / Sala',
        valor: `${datos.resumen?.total_unidades_venta ?? 0} / ${datos.resumen?.total_unidades_sala ?? 0}`,
      },
      {
        etiqueta: `Bajo stock (sin stock: ${datos.resumen?.libros_sin_stock_venta_count ?? 0})`,
        valor: String(datos.resumen?.libros_bajo_stock_count ?? 0),
      },
    ])

    y = dibujarTituloSeccion(doc, y, 'Inventario valorizado por categoría')
    y = dibujarTablaMinimalista(doc, y, {
      head: [['CATEGORÍA', 'TÍTULOS', 'STOCK VENTA', 'STOCK SALA', 'VALORIZADO']],
      body: (datos.por_categoria ?? []).map((cat) => [
        cat.categoria,
        String(cat.titulos ?? 0),
        String(cat.unidades_venta ?? 0),
        String(cat.unidades_sala ?? 0),
        formatearBs(cat.valor_inventario_venta),
      ]),
      columnStyles: {
        0: { cellWidth: 68.9, halign: 'left' },
        1: { cellWidth: 24, halign: 'center' },
        2: { cellWidth: 28, halign: 'center' },
        3: { cellWidth: 28, halign: 'center' },
        4: { cellWidth: 35, halign: 'right', fontStyle: 'bold' },
      },
      emptyText: 'Sin categorías registradas en inventario.',
    })

    y = dibujarTituloSeccion(doc, y, `Alertas de bajo stock para venta (<= ${umbral} unidades)`)
    dibujarTablaMinimalista(doc, y, {
      head: [['ISBN', 'LIBRO / AUTOR', 'CATEGORÍA', 'VENTA', 'SALA', 'PRECIO']],
      body: (datos.alertas_bajo_stock ?? []).map((libro) => [
        libro.isbn || '—',
        `${libro.titulo}\n${libro.autor}`,
        libro.categoria || '—',
        String(libro.stock_venta ?? 0),
        String(libro.stock_sala ?? 0),
        formatearBs(libro.precio_venta),
      ]),
      columnStyles: {
        0: { cellWidth: 30, halign: 'left' },
        1: { cellWidth: 69.9, halign: 'left' },
        2: { cellWidth: 28, halign: 'left' },
        3: { cellWidth: 16, halign: 'center', fontStyle: 'bold' },
        4: { cellWidth: 16, halign: 'center' },
        5: { cellWidth: 24, halign: 'right' },
      },
      emptyText: 'Todos los libros superan el umbral configurado.',
    })

    agregarPiesDePagina(doc)
    return { doc, nombreArchivo: `reporte-inventario-${fechaSello}.pdf` }
  }

  // Reporte de Caja
  let y = dibujarEncabezado(doc, {
    titulo: 'Reporte de Caja y Arqueos',
    subtituloFiltro: `Período: ${formatearPeriodo(datos.filtros)}`,
  })

  y = dibujarKpis(doc, y, [
    {
      etiqueta: 'Cajas (Abiertas / Cerradas)',
      valor: `${datos.resumen?.total_cajas ?? 0} (${datos.resumen?.cajas_abiertas ?? 0}/${datos.resumen?.cajas_cerradas ?? 0})`,
    },
    { etiqueta: 'Esperado acumulado', valor: formatearBs(datos.resumen?.total_monto_esperado) },
    { etiqueta: 'Declarado acumulado', valor: formatearBs(datos.resumen?.total_monto_final_declarado) },
    { etiqueta: 'Diferencia acumulada', valor: formatearBs(datos.resumen?.diferencia_acumulada) },
  ])

  y = dibujarTituloSeccion(doc, y, 'Movimientos por método de pago')
  y = dibujarTablaMinimalista(doc, y, {
    head: [['MÉTODO DE PAGO', 'INGRESOS', 'EGRESOS', 'NETO']],
    body: (datos.por_metodo_pago ?? []).map((item) => [
      etiquetaMetodoPago(item.metodo_pago),
      formatearBs(item.ingresos),
      formatearBs(item.egresos),
      formatearBs(item.neto),
    ]),
    columnStyles: {
      0: { cellWidth: 63.9, halign: 'left' },
      1: { cellWidth: 40, halign: 'right' },
      2: { cellWidth: 40, halign: 'right' },
      3: { cellWidth: 40, halign: 'right', fontStyle: 'bold' },
    },
    emptyText: 'Sin movimientos por método de pago.',
  })

  y = dibujarTituloSeccion(doc, y, 'Movimientos por origen')
  y = dibujarTablaMinimalista(doc, y, {
    head: [['ORIGEN', 'MOVIMIENTOS', 'INGRESOS', 'EGRESOS']],
    body: (datos.por_origen ?? []).map((origen) => [
      etiquetaOrigenMovimiento(origen.origen_tipo),
      String(origen.cantidad_movimientos ?? 0),
      formatearBs(origen.ingresos),
      formatearBs(origen.egresos),
    ]),
    columnStyles: {
      0: { cellWidth: 63.9, halign: 'left' },
      1: { cellWidth: 30, halign: 'center' },
      2: { cellWidth: 45, halign: 'right' },
      3: { cellWidth: 45, halign: 'right' },
    },
    emptyText: 'Sin movimientos por origen.',
  })

  y = dibujarTituloSeccion(doc, y, 'Historial de cajas')
  dibujarTablaMinimalista(doc, y, {
    head: [['CAJA', 'EMPLEADO', 'APERTURA / CIERRE', 'INICIAL', 'ESPERADO', 'DECLARADO', 'DIF.', 'ESTADO']],
    body: (datos.cajas ?? []).map((caja) => [
      `#${caja.id}`,
      caja.empleado?.nombre || `#${caja.empleado_id}`,
      `${formatearFechaHora(caja.fecha_apertura)}\n${caja.fecha_cierre ? formatearFechaHora(caja.fecha_cierre) : 'En curso'}`,
      formatearBs(caja.monto_inicial),
      caja.monto_esperado != null ? formatearBs(caja.monto_esperado) : '—',
      caja.monto_final_declarado != null ? formatearBs(caja.monto_final_declarado) : '—',
      caja.diferencia != null ? formatearBs(caja.diferencia) : '—',
      caja.abierta ? 'Abierta' : 'Cerrada',
    ]),
    fontSize: 7.2,
    headFontSize: 6.8,
    cellPadding: 1.5,
    columnStyles: {
      0: { cellWidth: 11.5, halign: 'left', fontStyle: 'bold' },
      1: { cellWidth: 28.5, halign: 'left' },
      2: { cellWidth: 34.9, halign: 'left' },
      3: { cellWidth: 22.5, halign: 'right' },
      4: { cellWidth: 22.5, halign: 'right' },
      5: { cellWidth: 22.5, halign: 'right' },
      6: { cellWidth: 23.5, halign: 'right', fontStyle: 'bold' },
      7: { cellWidth: 18, halign: 'center' },
    },
    emptyText: 'Sin cajas registradas en el período.',
  })

  agregarPiesDePagina(doc)
  return { doc, nombreArchivo: `reporte-caja-${fechaSello}.pdf` }
}

/**
 * Descarga el reporte actual en PDF (formato Carta, orientación vertical, monocromo negro).
 *
 * @param {'ventas'|'inventario'|'caja'} tipo
 * @param {Record<string, any>} datos
 */
export function exportarReportePdf(tipo, datos) {
  const { doc, nombreArchivo } = construirReportePdf(tipo, datos)
  doc.save(nombreArchivo)
}
