import test from 'node:test'
import assert from 'node:assert/strict'
import { construirWorkbookExcel } from '../src/utils/exportarExcel.js'

test('construirWorkbookExcel usa paleta Midnight/Parchment y suma exacta en centavos', () => {
  const { workbook, nombreArchivo } = construirWorkbookExcel('ventas', {
    filtros: { desde: '2026-12-01', hasta: '2026-12-15' },
    resumen: {
      total_ventas: 3,
      monto_total: '0.30',
      unidades_vendidas: 4,
      ticket_promedio: '0.10',
    },
    por_metodo_pago: [
      { metodo_pago: 'efectivo', cantidad_ventas: 1, monto_total: '0.10' },
      { metodo_pago: 'qr', cantidad_ventas: 2, monto_total: '0.20' },
    ],
    por_categoria: [],
    top_libros: [],
    por_dia: [],
  })

  assert.match(nombreArchivo, /^reporte-ventas-\d{8}\.xlsx$/)
  const hoja = workbook.getWorksheet('Resumen Ventas')
  assert.ok(hoja)

  // Encabezado con color Midnight Navy (#111B2F)
  assert.equal(hoja.getCell(1, 1).font.color.argb, 'FF111B2F')

  // Buscar la fila "Total" de métodos de pago y verificar suma exacta 0.3 (no 0.30000000000000004)
  let valorTotalEncontrado = null
  hoja.eachRow((row) => {
    if (row.getCell(1).value === 'Total') {
      valorTotalEncontrado = row.getCell(3).value
    }
  })
  assert.equal(valorTotalEncontrado, 0.3)
})
