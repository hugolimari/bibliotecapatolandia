import test from 'node:test'
import assert from 'node:assert/strict'
import {
  PATRON_AUTOR_LIBRO,
  PATRON_CARGO,
  PATRON_NOMBRE_PERSONA,
  PATRON_TITULO_LIBRO,
  esIsbnValido,
  sanitizarAutorLibro,
  sanitizarIsbn,
  sanitizarNombrePersona,
} from '../src/utils/validacion.js'

test('patrones HTML son válidos en modo Unicode v y u', () => {
  for (const patron of [PATRON_NOMBRE_PERSONA, PATRON_AUTOR_LIBRO, PATRON_TITULO_LIBRO, PATRON_CARGO]) {
    assert.doesNotThrow(() => new RegExp(`^(?:${patron})$`, 'v'))
    assert.doesNotThrow(() => new RegExp(`^(?:${patron})$`, 'u'))
  }
  const regexCargo = new RegExp(`^(?:${PATRON_CARGO})$`, 'v')
  assert.equal(regexCargo.test('Cajero/Bibliotecario (Turno 1)'), true)
  assert.equal(regexCargo.test('12345'), false)
})

test('nombre de persona acepta nombres bolivianos e internacionales y rechaza números o símbolos', () => {
  const regex = new RegExp(`^(?:${PATRON_NOMBRE_PERSONA})$`, 'v')
  assert.equal(regex.test('Ana María Torrez Quispe'), true)
  assert.equal(regex.test("K'anchay Mamani"), true)
  assert.equal(regex.test('Suárez-Arana Vda. de Paz'), true)
  assert.equal(regex.test("Patrick O'Connor"), true)
  assert.equal(regex.test('Ñandutí'), true)
  assert.equal(regex.test('Juan 123'), false)
  assert.equal(regex.test('...'), false)
  assert.equal(regex.test('A'), false)
  assert.equal(regex.test('Elena (Gerente)'), false)
  assert.equal(sanitizarNombrePersona('María 2026 @#$'), 'María  ')
})

test('autor y título de libro aplican reglas esperadas', () => {
  const regexAutor = new RegExp(`^(?:${PATRON_AUTOR_LIBRO})$`, 'v')
  assert.equal(regexAutor.test('Robert C. Martin'), true)
  assert.equal(regexAutor.test('Erich Gamma et al.'), true)
  assert.equal(regexAutor.test('García, M. & López'), true)
  assert.equal(regexAutor.test('Autor 1'), false)
  assert.equal(sanitizarAutorLibro('Autor 99!'), 'Autor ')

  const regexTitulo = new RegExp(`^(?:${PATRON_TITULO_LIBRO})$`, 'v')
  assert.equal(regexTitulo.test('1984'), true)
  assert.equal(regexTitulo.test('Código Limpio (Clean Code)'), true)
  assert.equal(regexTitulo.test('---'), false)
})

test('validación y sanitización de ISBN soporta ISBN-10 e ISBN-13', () => {
  assert.equal(esIsbnValido('978-99954-18-21-2'), true)
  assert.equal(esIsbnValido('9788499890944'), true)
  assert.equal(esIsbnValido('0-306-40615-2'), true)
  assert.equal(esIsbnValido('0-8044-2957-x'), true)
  assert.equal(esIsbnValido('12345'), false)
  assert.equal(esIsbnValido('970-99954-18-21-2'), false)
  assert.equal(esIsbnValido('ABC-1234567890'), false)
  assert.equal(sanitizarIsbn('978-abc-123x'), '978--123X')
})
