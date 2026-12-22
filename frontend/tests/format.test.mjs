import test from 'node:test'
import assert from 'node:assert/strict'
import {
  TARIFAS_SALA,
  aCentavos,
  calcularTiempoPase,
  deCentavos,
  etiquetaTipoPase,
  formatearBs,
  formatearCuentaRegresiva,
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

test('calcularTiempoPase calcula consumo en vivo, poco tiempo y agotado', () => {
  const base = Date.parse('2026-12-17T10:00:00-04:00')
  const paseBase = {
    tipo: 'por_hora',
    estado: 'activo',
    minutos_totales: 60,
    minutos_consumidos: 10,
    ultima_entrada_at: new Date(base).toISOString(),
    fecha_fin_vigencia: '2026-12-17T20:30:00-04:00',
  }

  // 15 minutos después: 25 consumidos, 35 restantes, sin alerta
  const normal = calcularTiempoPase(paseBase, base + 15 * 60_000)
  assert.equal(normal.consumidosMin, 25)
  assert.equal(normal.restantesMin, 35)
  assert.equal(normal.pocoTiempo, false)
  assert.equal(normal.agotado, false)

  // 42 minutos y 30 segundos después: 52 consumidos, 7:30 restantes -> alerta pocoTiempo
  const alerta = calcularTiempoPase(paseBase, base + (42 * 60 + 30) * 1000)
  assert.equal(alerta.consumidosMin, 52)
  assert.equal(alerta.restantesSeg, 450)
  assert.equal(formatearCuentaRegresiva(alerta.restantesSeg), '07:30')
  assert.equal(alerta.pocoTiempo, true)
  assert.equal(alerta.agotado, false)

  // 55 minutos después: agotado
  const agotado = calcularTiempoPase(paseBase, base + 55 * 60_000)
  assert.equal(agotado.consumidosMin, 60)
  assert.equal(agotado.restantesSeg, 0)
  assert.equal(agotado.pocoTiempo, false)
  assert.equal(agotado.agotado, true)

  // Emitido o hasta el cierre
  const emitido = calcularTiempoPase({ ...paseBase, estado: 'emitido', minutos_consumidos: 0 }, base + 20 * 60_000)
  assert.equal(emitido.consumidosMin, 0)
  assert.equal(emitido.pocoTiempo, false)
  assert.equal(calcularTiempoPase({ tipo: 'por_dia', estado: 'activo' }, base), null)
  assert.equal(etiquetaTipoPase('por_dia'), 'Hasta el cierre')
  assert.equal(TARIFAS_SALA.por_hora.precio, '5.00')
  assert.equal(TARIFAS_SALA.por_dia.precio, '15.00')
  assert.equal(TARIFAS_SALA.mensual.precio, '100.00')
})
