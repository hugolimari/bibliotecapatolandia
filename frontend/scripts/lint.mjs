import { readdirSync, readFileSync, statSync } from 'node:fs'
import { join, extname } from 'node:path'
import { parse } from 'vue/compiler-sfc'
import { execFileSync } from 'node:child_process'

const ROOT = process.cwd()
const SRC_DIR = join(ROOT, 'src')

function listarArchivos(dir, resultado = []) {
  for (const nombre of readdirSync(dir)) {
    const ruta = join(dir, nombre)
    const st = statSync(ruta)
    if (st.isDirectory()) {
      listarArchivos(ruta, resultado)
    } else {
      resultado.push(ruta)
    }
  }
  return resultado
}

const archivos = listarArchivos(SRC_DIR)
const errores = []

for (const ruta of archivos) {
  const ext = extname(ruta)
  if (ext === '.js' || ext === '.mjs') {
    try {
      execFileSync(process.execPath, ['--check', ruta], { stdio: 'pipe' })
    } catch (err) {
      errores.push(`Sintaxis JS inválida en ${ruta}: ${err.stderr?.toString() || err.message}`)
    }
  } else if (ext === '.vue') {
    const contenido = readFileSync(ruta, 'utf8')
    const { descriptor, errors } = parse(contenido, { filename: ruta })
    if (errors.length > 0) {
      for (const e of errors) {
        errores.push(`Error SFC en ${ruta}: ${e.message}`)
      }
    }
    const tpl = descriptor.template?.content || ''
    // Verificar que no existan <h1> dentro de <dialog>
    const dialogs = tpl.match(/<dialog[\s\S]*?<\/dialog>/g) || []
    for (const d of dialogs) {
      if (/<h1\b/i.test(d)) {
        errores.push(`Accesibilidad en ${ruta}: no debe usarse <h1> dentro de <dialog>; usa <h2>.`)
      }
    }
  }
}

if (errores.length > 0) {
  console.error('Lint falló con los siguientes problemas:\n- ' + errores.join('\n- '))
  process.exit(1)
}

console.log(`Lint OK: ${archivos.length} archivos verificados sin errores.`)
