import test from 'node:test'
import assert from 'node:assert/strict'
import {
  aCentavos,
  deCentavos,
  formatearBs,
  formatearPeriodoMes,
  normalizarHoraHM,
  etiquetaOrigenMovimiento,
} from '../src/utils/format.js'

test('aritmética monetaria en centavos evita imprecisiones de float', () => {
  assert.equal(aCentavos('0.1'), 10)
  assert.equal(aCentavos('0.2'), 20)
  assert.equal(deCentavos(aCentavos('0.1') + aCentavos('0.2')), 0.3)
  assert.equal(deCentavos(aCentavos('19.99') * 3), 59.97)
  assert.equal(aCentavos('invalido'), 0)
  assert.equal(formatearBs('85.5'), 'Bs 85.50')
  assert.equal(formatearBs(NaN), 'Bs 0.00')
})

test('normalizarHoraHM, formatearPeriodoMes y etiquetaOrigenMovimiento funcionan correctamente', () => {
  assert.equal(normalizarHoraHM('08:30:00'), '08:30')
  assert.equal(normalizarHoraHM('14:15'), '14:15')
  assert.equal(formatearPeriodoMes('2026-12'), 'Dic 2026')
  assert.equal(formatearPeriodoMes('2027-01'), 'Ene 2027')
  assert.equal(etiquetaOrigenMovimiento('venta'), 'Venta')
  assert.equal(etiquetaOrigenMovimiento('pase_lectura'), 'Pase de lectura')
})
