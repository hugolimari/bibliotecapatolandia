import test from 'node:test'
import assert from 'node:assert/strict'
import {
  clasificarCodigoBarra,
  coincideIsbn,
  esChecksumEan13Valido,
  isbn10AIsbn13,
  isbn13AIsbn10,
  normalizarIsbnCompacto,
  normalizarPrefijoLayout,
} from '../src/utils/codigosBarra.js'

test('normalizarIsbnCompacto limpia guiones, espacios y recorta suplemento EAN-5', () => {
  assert.equal(normalizarIsbnCompacto('978-0-13-235088-4'), '9780132350884')
  assert.equal(normalizarIsbnCompacto('978013235088452999'), '9780132350884')
  assert.equal(normalizarIsbnCompacto(' 0-8044-2957-x '), '080442957X')
})

test('esChecksumEan13Valido e ISBN-10 <-> ISBN-13 funcionan correctamente', () => {
  assert.equal(esChecksumEan13Valido('9780132350884'), true)
  assert.equal(esChecksumEan13Valido('9780132350885'), false)
  assert.equal(esChecksumEan13Valido('12345'), false)

  assert.equal(isbn10AIsbn13('0132350882'), '9780132350884')
  assert.equal(isbn13AIsbn10('9780132350884'), '0132350882')
  assert.equal(coincideIsbn('978-0132350884', '9780132350884'), true)
  assert.equal(coincideIsbn('978-0132350884', '0132350882'), true)
  assert.equal(coincideIsbn('978-0132350884', '978-0135957059'), false)
})

test('normalizarPrefijoLayout corrige separadores de teclado US en Windows ES', () => {
  assert.equal(normalizarPrefijoLayout("PL'A1B2C3D4"), 'PL-A1B2C3D4')
  assert.equal(normalizarPrefijoLayout('PL/A1B2C3D4'), 'PL-A1B2C3D4')
  assert.equal(normalizarPrefijoLayout("usr'4"), 'USR-4')
  assert.equal(normalizarPrefijoLayout('vnt/22'), 'VNT-22')
})

test('clasificarCodigoBarra reconoce pase, usuario, venta, isbn y desconocido', () => {
  assert.deepEqual(clasificarCodigoBarra("PL'A1B2C3D4"), {
    tipo: 'pase',
    codigo: 'PL-A1B2C3D4',
    raw: "PL'A1B2C3D4",
  })

  assert.deepEqual(clasificarCodigoBarra("PR'Z9Y8X7W6"), {
    tipo: 'prestamo',
    codigo: 'PR-Z9Y8X7W6',
    raw: "PR'Z9Y8X7W6",
  })

  assert.deepEqual(clasificarCodigoBarra('USR/42'), {
    tipo: 'usuario',
    usuarioId: 42,
    codigo: 'USR-42',
    raw: 'USR/42',
  })

  assert.deepEqual(clasificarCodigoBarra('VNT-15'), {
    tipo: 'venta',
    ventaId: 15,
    codigo: 'VNT-15',
    raw: 'VNT-15',
  })

  assert.deepEqual(clasificarCodigoBarra('978013235088452999'), {
    tipo: 'isbn',
    isbn: '9780132350884',
    raw: '978013235088452999',
  })

  assert.equal(clasificarCodigoBarra('ABC-XYZ').tipo, 'desconocido')
})
