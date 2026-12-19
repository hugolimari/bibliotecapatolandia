import test from 'node:test'
import assert from 'node:assert/strict'
import { construirWorkbookAuditoria } from '../src/utils/exportarAuditoria.js'

test('construirWorkbookAuditoria genera 3 hojas con resumen, detalle y no registrados', () => {
  const wb = construirWorkbookAuditoria({
    ambito: 'venta',
    iniciadoEn: '2026-12-19T12:00:00.000Z',
    resumen: {
      totalTitulos: 2,
      auditados: 2,
      coinciden: 1,
      faltantes: 1,
      sobrantes: 0,
      unidadesEsperadas: 10,
      unidadesContadas: 8,
      diferenciaNeta: -2,
    },
    filas: [
      {
        isbn: '978-0132350884',
        titulo: 'Código Limpio',
        autor: 'Robert C. Martin',
        categoria: 'Programación',
        esperado: 5,
        contado: 5,
        diferencia: 0,
        estadoEtiqueta: 'Coincide',
      },
      {
        isbn: '978-0135957059',
        titulo: 'El Programador Pragmático',
        autor: 'David Thomas',
        categoria: 'Programación',
        esperado: 5,
        contado: 3,
        diferencia: -2,
        estadoEtiqueta: 'Faltante',
      },
    ],
    noRegistrados: [{ isbn: '9780000000001', cantidad: 2 }],
  })

  const nombres = wb.worksheets.map((ws) => ws.name)
  assert.deepEqual(nombres, ['Resumen', 'Detalle', 'No registrados'])

  const wsResumen = wb.getWorksheet('Resumen')
  assert.equal(wsResumen.getCell(5, 2).value, 2)
  assert.equal(wsResumen.getCell(12, 2).value, -2)

  const wsDetalle = wb.getWorksheet('Detalle')
  assert.equal(wsDetalle.getCell(2, 1).value, '978-0132350884')
  assert.equal(wsDetalle.getCell(3, 7).value, -2)

  const wsNoReg = wb.getWorksheet('No registrados')
  assert.equal(wsNoReg.getCell(2, 1).value, '9780000000001')
  assert.equal(wsNoReg.getCell(2, 2).value, 2)
})
