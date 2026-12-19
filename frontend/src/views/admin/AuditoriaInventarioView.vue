<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'
import {
  AlertCircle,
  AlertTriangle,
  ArrowLeft,
  CheckCircle2,
  FileSpreadsheet,
  Minus,
  Plus,
  Printer,
  RefreshCw,
  RotateCcw,
  ScanBarcode,
  Search,
  Trash2,
} from 'lucide-vue-next'
import IndicadorLector from '../../components/IndicadorLector.vue'
import { useBarcodeScanner } from '../../composables/useBarcodeScanner'
import api, { extraerMensajeError } from '../../services/api'
import { coincideIsbn, emitirTonoLector, normalizarIsbnCompacto } from '../../utils/codigosBarra'
import { abrirDialogo, cerrarDialogo, manejarCancelDialogo, manejarClickBackdrop } from '../../utils/dialog'
import { formatearFechaHora } from '../../utils/format'

const CLAVE_BORRADOR = 'patolandia_auditoria_borrador_v1'

const libros = ref([])
const cargando = ref(false)
const errorGeneral = ref('')
const mensajeExito = ref('')
const exportandoExcel = ref(false)

const ambito = ref('venta') // 'venta' | 'sala' | 'total'
const conteos = ref({}) // { [libroId]: number }
const noRegistrados = ref({}) // { [isbn]: number }
const iniciadoEn = ref(null)

const filtroEstado = ref('todos') // 'todos' | 'diferencias' | 'faltantes' | 'sobrantes' | 'coinciden' | 'sin_escanear'
const busqueda = ref('')
const isbnManual = ref('')
const ultimoLibroEscaneado = ref(null)
const regularizandoId = ref(null)
const dialogReiniciarRef = ref(null)

function cargarBorrador() {
  if (typeof window === 'undefined' || !window.localStorage) return
  try {
    const raw = window.localStorage.getItem(CLAVE_BORRADOR)
    if (!raw) return
    const data = JSON.parse(raw)
    if (data && typeof data === 'object') {
      if (['venta', 'sala', 'total'].includes(data.ambito)) ambito.value = data.ambito
      if (data.conteos && typeof data.conteos === 'object') conteos.value = data.conteos
      if (data.noRegistrados && typeof data.noRegistrados === 'object') noRegistrados.value = data.noRegistrados
      if (typeof data.iniciadoEn === 'string') iniciadoEn.value = data.iniciadoEn
    }
  } catch {
    // Ignorar borrador corrupto
  }
}

function guardarBorrador() {
  if (typeof window === 'undefined' || !window.localStorage) return
  try {
    window.localStorage.setItem(
      CLAVE_BORRADOR,
      JSON.stringify({
        ambito: ambito.value,
        conteos: conteos.value,
        noRegistrados: noRegistrados.value,
        iniciadoEn: iniciadoEn.value,
      }),
    )
  } catch {
    // Ignorar errores de cuota
  }
}

watch([ambito, conteos, noRegistrados, iniciadoEn], guardarBorrador, { deep: true })

function stockEsperado(libro) {
  if (ambito.value === 'venta') return Number(libro.stock_venta ?? 0)
  if (ambito.value === 'sala') return Number(libro.stock_sala ?? 0)
  return Number(libro.stock_venta ?? 0) + Number(libro.stock_sala ?? 0)
}

const filasAuditoria = computed(() => {
  return libros.value.map((libro) => {
    const esperado = stockEsperado(libro)
    const tieneConteo = Object.prototype.hasOwnProperty.call(conteos.value, String(libro.id))
    const contado = Number(conteos.value[String(libro.id)] ?? 0)
    const diferencia = contado - esperado

    let estado = 'sin_escanear'
    let estadoEtiqueta = 'Sin escanear'
    if (tieneConteo && diferencia === 0) {
      estado = 'coincide'
      estadoEtiqueta = 'Coincide'
    } else if (tieneConteo && diferencia < 0) {
      estado = 'faltante'
      estadoEtiqueta = 'Faltante'
    } else if (tieneConteo && diferencia > 0) {
      estado = 'sobrante'
      estadoEtiqueta = 'Sobrante'
    }

    return {
      ...libro,
      esperado,
      contado,
      tieneConteo,
      diferencia,
      estado,
      estadoEtiqueta,
    }
  })
})

const resumen = computed(() => {
  const totalTitulos = filasAuditoria.value.length
  let auditados = 0
  let coinciden = 0
  let faltantes = 0
  let sobrantes = 0
  let unidadesEsperadas = 0
  let unidadesContadas = 0

  for (const f of filasAuditoria.value) {
    unidadesEsperadas += f.esperado
    unidadesContadas += f.contado
    if (f.tieneConteo) {
      auditados += 1
      if (f.diferencia === 0) coinciden += 1
      else if (f.diferencia < 0) faltantes += 1
      else sobrantes += 1
    }
  }

  return {
    totalTitulos,
    auditados,
    coinciden,
    faltantes,
    sobrantes,
    unidadesEsperadas,
    unidadesContadas,
    diferenciaNeta: unidadesContadas - unidadesEsperadas,
  }
})

const listaNoRegistrados = computed(() =>
  Object.entries(noRegistrados.value).map(([isbn, cantidad]) => ({
    isbn,
    cantidad: Number(cantidad),
  })),
)

const filasFiltradas = computed(() => {
  const q = busqueda.value.trim().toLowerCase()
  const qCompacto = normalizarIsbnCompacto(q).toLowerCase()
  const pareceIsbn = qCompacto.length >= 6 && /^[0-9x\-\s]+$/i.test(q)

  return filasAuditoria.value.filter((f) => {
    if (filtroEstado.value === 'diferencias' && f.diferencia === 0) return false
    if (filtroEstado.value === 'faltantes' && f.estado !== 'faltante') return false
    if (filtroEstado.value === 'sobrantes' && f.estado !== 'sobrante') return false
    if (filtroEstado.value === 'coinciden' && f.estado !== 'coincide') return false
    if (filtroEstado.value === 'sin_escanear' && f.estado !== 'sin_escanear') return false

    if (!q) return true
    if (
      f.titulo.toLowerCase().includes(q) ||
      f.autor.toLowerCase().includes(q) ||
      f.isbn.toLowerCase().includes(q)
    ) {
      return true
    }
    if (pareceIsbn) {
      return (
        normalizarIsbnCompacto(f.isbn).toLowerCase().includes(qCompacto) ||
        coincideIsbn(f.isbn, qCompacto)
      )
    }
    return false
  })
})

async function cargarCatalogo() {
  cargando.value = true
  errorGeneral.value = ''
  try {
    const { data } = await api.get('/catalogo')
    libros.value = Array.isArray(data) ? data : []
  } catch (err) {
    errorGeneral.value = extraerMensajeError(err, 'No se pudo cargar el catálogo para auditoría.')
  } finally {
    cargando.value = false
  }
}

function registrarEscaneoIsbn(isbnRaw) {
  const isbn = normalizarIsbnCompacto(isbnRaw)
  if (!isbn) return

  if (!iniciadoEn.value) {
    iniciadoEn.value = new Date().toISOString()
  }

  const libro = libros.value.find((l) => coincideIsbn(l.isbn, isbn)) ?? null
  if (!libro) {
    noRegistrados.value = {
      ...noRegistrados.value,
      [isbn]: (Number(noRegistrados.value[isbn]) || 0) + 1,
    }
    ultimoLibroEscaneado.value = {
      encontrado: false,
      isbn,
      contado: noRegistrados.value[isbn],
    }
    emitirTonoLector('error')
    notificarEscaneo(`No registrado: ${isbn}`, 'error')
    return
  }

  const clave = String(libro.id)
  const nuevoConteo = (Number(conteos.value[clave]) || 0) + 1
  conteos.value = { ...conteos.value, [clave]: nuevoConteo }

  const esperado = stockEsperado(libro)
  const estado = nuevoConteo > esperado ? 'aviso' : 'ok'
  ultimoLibroEscaneado.value = {
    encontrado: true,
    libro,
    contado: nuevoConteo,
    esperado,
    estado,
  }
  emitirTonoLector(estado)
  notificarEscaneo(
    `${libro.titulo} (${nuevoConteo}/${esperado})`,
    estado,
  )
}

function procesarManual() {
  const q = isbnManual.value.trim()
  if (!q) return
  isbnManual.value = ''
  registrarEscaneoIsbn(q)
}

function fijarConteo(libroId, valor) {
  const n = Math.max(0, Math.floor(Number(valor) || 0))
  if (!iniciadoEn.value) {
    iniciadoEn.value = new Date().toISOString()
  }
  conteos.value = { ...conteos.value, [String(libroId)]: n }
}

function ajustarConteo(libroId, delta) {
  const actual = Number(conteos.value[String(libroId)] ?? 0)
  fijarConteo(libroId, actual + delta)
}

function quitarNoRegistrado(isbn) {
  const copia = { ...noRegistrados.value }
  delete copia[isbn]
  noRegistrados.value = copia
}

async function regularizarSobrante(fila) {
  if (ambito.value === 'total' || fila.diferencia <= 0 || regularizandoId.value) return
  regularizandoId.value = fila.id
  errorGeneral.value = ''
  mensajeExito.value = ''

  const payload =
    ambito.value === 'venta'
      ? { cantidad_venta: fila.diferencia }
      : { cantidad_sala: fila.diferencia }

  try {
    const { data } = await api.post(`/libros/${fila.id}/existencias`, payload)
    const idx = libros.value.findIndex((l) => l.id === fila.id)
    if (idx >= 0) {
      libros.value[idx] = data
    }
    mensajeExito.value = `Stock de ${ambito.value} actualizado para "${fila.titulo}" (+${fila.diferencia}).`
  } catch (err) {
    errorGeneral.value = extraerMensajeError(err, 'No se pudo regularizar el excedente.')
  } finally {
    regularizandoId.value = null
  }
}

function abrirConfirmacionReinicio() {
  abrirDialogo(dialogReiniciarRef.value)
}

function cerrarConfirmacionReinicio() {
  cerrarDialogo(dialogReiniciarRef.value)
}

function confirmarReinicio() {
  conteos.value = {}
  noRegistrados.value = {}
  iniciadoEn.value = null
  ultimoLibroEscaneado.value = null
  mensajeExito.value = 'Conteo físico reiniciado.'
  cerrarDialogo(dialogReiniciarRef.value)
}

async function descargarExcel() {
  if (exportandoExcel.value) return
  exportandoExcel.value = true
  errorGeneral.value = ''
  try {
    const { exportarAuditoriaExcel } = await import('../../utils/exportarAuditoria')
    await exportarAuditoriaExcel({
      ambito: ambito.value,
      resumen: resumen.value,
      filas: filasAuditoria.value,
      noRegistrados: listaNoRegistrados.value,
      iniciadoEn: iniciadoEn.value,
    })
  } catch (err) {
    errorGeneral.value = extraerMensajeError(err, 'No se pudo exportar la auditoría a Excel.')
  } finally {
    exportandoExcel.value = false
  }
}

function imprimirActa() {
  window.print()
}

const {
  sonidoActivo,
  alternarSonido,
  ultimoEscaneo,
  anuncioAccesible,
  notificarEscaneo,
} = useBarcodeScanner({
  ignorarConDialogoAbierto: true,
  onScan(scan) {
    if (scan.tipo === 'isbn') {
      registrarEscaneoIsbn(scan.isbn)
    } else {
      emitirTonoLector('error')
      notificarEscaneo(`Código no válido para auditoría: ${scan.raw || scan.valor}`, 'error')
    }
  },
})

onMounted(() => {
  cargarBorrador()
  cargarCatalogo()
})
</script>

<template>
  <div class="space-y-6">
    <header class="flex flex-wrap items-end justify-between gap-3 border-b border-borde pb-4">
      <div>
        <div class="no-print mb-1">
          <RouterLink
            to="/admin/libros"
            class="inline-flex items-center gap-1 font-mono text-[0.6875rem] uppercase tracking-wider text-mist hover:text-espresso"
          >
            <ArrowLeft class="h-3 w-3" :stroke-width="1.75" aria-hidden="true" />
            <span>Volver a Libros</span>
          </RouterLink>
        </div>
        <p class="font-mono text-[0.6875rem] uppercase tracking-[0.12em] text-mist">
          Control de inventario
        </p>
        <h1 class="mt-1 font-serif text-3xl font-semibold tracking-tight text-espresso">
          Auditoría Física de Inventario
        </h1>
        <p class="mt-1 text-sm text-mist">
          Escanea ejemplares en estantería para contrastar existencias físicas contra el sistema.
          <span v-if="iniciadoEn" class="font-mono text-xs text-espresso">
            Sesión iniciada: {{ formatearFechaHora(iniciadoEn) }}.
          </span>
        </p>
      </div>

      <div class="no-print flex flex-wrap items-center gap-2">
        <IndicadorLector
          :sonido-activo="sonidoActivo"
          :ultimo-escaneo="ultimoEscaneo"
          :anuncio-accesible="anuncioAccesible"
          etiqueta="Escaneo activo"
          @alternar-sonido="alternarSonido"
        />
        <button type="button" class="btn-secundario text-xs" @click="cargarCatalogo">
          <RefreshCw class="h-3.5 w-3.5 text-mist" :stroke-width="1.75" aria-hidden="true" />
          <span>Refrescar</span>
        </button>
        <button type="button" class="btn-secundario text-xs" :disabled="exportandoExcel" @click="descargarExcel">
          <FileSpreadsheet class="h-3.5 w-3.5 text-exito" :stroke-width="1.75" aria-hidden="true" />
          <span>{{ exportandoExcel ? 'Exportando...' : 'Excel' }}</span>
        </button>
        <button type="button" class="btn-secundario text-xs" @click="imprimirActa">
          <Printer class="h-3.5 w-3.5 text-mist" :stroke-width="1.75" aria-hidden="true" />
          <span>Imprimir acta</span>
        </button>
        <button type="button" class="btn-peligro-suave py-2 text-xs" @click="abrirConfirmacionReinicio">
          <RotateCcw class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
          <span>Reiniciar</span>
        </button>
      </div>
    </header>

    <div v-if="errorGeneral" role="alert" class="no-print alerta-error">
      <AlertCircle class="h-4 w-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
      <span>{{ errorGeneral }}</span>
    </div>
    <div v-if="mensajeExito" role="status" class="no-print alerta-exito">
      <CheckCircle2 class="h-4 w-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
      <span>{{ mensajeExito }}</span>
    </div>

    <!-- Barra de ámbito y escaneo rápido -->
    <section class="no-print panel-editorial space-y-4 p-4">
      <div class="flex flex-wrap items-end justify-between gap-4">
        <fieldset>
          <legend class="label-editorial">Ámbito a auditar</legend>
          <div class="inline-flex rounded-[4px] border border-borde-fuerte bg-papel p-0.5">
            <button
              v-for="op in [
                { id: 'venta', label: 'Stock venta' },
                { id: 'sala', label: 'Stock sala' },
                { id: 'total', label: 'Total (venta + sala)' },
              ]"
              :key="op.id"
              type="button"
              class="rounded-[2px] px-3 py-1.5 text-xs font-semibold transition-colors"
              :class="ambito === op.id ? 'bg-midnight text-superficie' : 'text-espresso hover:bg-papel-alt'"
              @click="ambito = op.id"
            >
              {{ op.label }}
            </button>
          </div>
        </fieldset>

        <form class="flex min-w-[18rem] flex-1 gap-2" @submit.prevent="procesarManual">
          <label for="auditoria-isbn" class="sr-only">Escanear o ingresar ISBN</label>
          <div class="relative flex-1">
            <ScanBarcode
              class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-mist"
              :stroke-width="1.75"
              aria-hidden="true"
            />
            <input
              id="auditoria-isbn"
              v-model="isbnManual"
              type="text"
              data-scanner-input="true"
              data-scanner-clear="true"
              placeholder="Escanea el código de barras o escribe el ISBN + Enter..."
              class="input-editorial pl-9 font-mono text-xs"
            />
          </div>
          <button type="submit" class="btn-primario px-4 text-xs">
            Contar +1
          </button>
        </form>
      </div>

      <div
        v-if="ultimoLibroEscaneado"
        class="flex flex-wrap items-center justify-between gap-2 rounded-[2px] border px-3.5 py-2.5 text-xs"
        :class="
          !ultimoLibroEscaneado.encontrado
            ? 'border-alerta-borde bg-alerta-fondo text-alerta'
            : ultimoLibroEscaneado.estado === 'aviso'
              ? 'border-advertencia-borde bg-advertencia-fondo text-advertencia'
              : 'border-exito-borde bg-exito-fondo text-exito'
        "
      >
        <template v-if="ultimoLibroEscaneado.encontrado">
          <span>
            <strong>Último escaneado:</strong> {{ ultimoLibroEscaneado.libro.titulo }}
            (<span class="font-mono">{{ ultimoLibroEscaneado.libro.isbn }}</span>)
          </span>
          <span class="font-mono font-semibold">
            Contado: {{ ultimoLibroEscaneado.contado }} / Esperado: {{ ultimoLibroEscaneado.esperado }}
          </span>
        </template>
        <template v-else>
          <span>
            <strong>Código no registrado:</strong>
            <span class="font-mono">{{ ultimoLibroEscaneado.isbn }}</span>
            (escaneado {{ ultimoLibroEscaneado.contado }} vez/veces)
          </span>
        </template>
      </div>
    </section>

    <!-- KPIs de progreso -->
    <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
      <div class="panel-editorial p-3.5">
        <p class="font-mono text-[0.625rem] uppercase tracking-wider text-mist">Auditados</p>
        <p class="mt-1 font-mono text-2xl font-semibold text-midnight">
          {{ resumen.auditados }}<span class="text-sm font-normal text-mist">/{{ resumen.totalTitulos }}</span>
        </p>
      </div>
      <div class="panel-editorial p-3.5">
        <p class="font-mono text-[0.625rem] uppercase tracking-wider text-mist">Coinciden</p>
        <p class="mt-1 font-mono text-2xl font-semibold text-exito">{{ resumen.coinciden }}</p>
      </div>
      <div class="panel-editorial p-3.5">
        <p class="font-mono text-[0.625rem] uppercase tracking-wider text-mist">Faltantes</p>
        <p class="mt-1 font-mono text-2xl font-semibold text-alerta">{{ resumen.faltantes }}</p>
      </div>
      <div class="panel-editorial p-3.5">
        <p class="font-mono text-[0.625rem] uppercase tracking-wider text-mist">Sobrantes</p>
        <p class="mt-1 font-mono text-2xl font-semibold text-advertencia">{{ resumen.sobrantes }}</p>
      </div>
      <div class="panel-editorial p-3.5">
        <p class="font-mono text-[0.625rem] uppercase tracking-wider text-mist">Diferencia neta</p>
        <p
          class="mt-1 font-mono text-2xl font-semibold"
          :class="
            resumen.diferenciaNeta === 0
              ? 'text-exito'
              : resumen.diferenciaNeta < 0
                ? 'text-alerta'
                : 'text-advertencia'
          "
        >
          {{ resumen.diferenciaNeta > 0 ? `+${resumen.diferenciaNeta}` : resumen.diferenciaNeta }}
        </p>
      </div>
    </section>

    <!-- Filtros de tabla -->
    <section class="panel-editorial overflow-hidden">
      <div class="no-print flex flex-wrap items-center justify-between gap-3 border-b border-borde px-4 py-3">
        <div class="flex flex-wrap gap-1.5" role="group" aria-label="Filtrar estado de auditoría">
          <button
            v-for="f in [
              { id: 'todos', label: 'Todos' },
              { id: 'diferencias', label: 'Con diferencias' },
              { id: 'faltantes', label: 'Faltantes' },
              { id: 'sobrantes', label: 'Sobrantes' },
              { id: 'coinciden', label: 'Coinciden' },
              { id: 'sin_escanear', label: 'Sin escanear' },
            ]"
            :key="f.id"
            type="button"
            class="rounded-full border px-2.5 py-1 text-xs font-medium transition-colors"
            :class="
              filtroEstado === f.id
                ? 'border-midnight bg-midnight text-superficie'
                : 'border-borde-fuerte bg-superficie text-espresso hover:bg-papel-alt'
            "
            @click="filtroEstado = f.id"
          >
            {{ f.label }}
          </button>
        </div>

        <div class="relative w-full sm:w-64">
          <Search
            class="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-mist"
            :stroke-width="1.75"
            aria-hidden="true"
          />
          <label for="auditoria-buscar" class="sr-only">Filtrar tabla</label>
          <input
            id="auditoria-buscar"
            v-model="busqueda"
            type="search"
            placeholder="Filtrar título, autor o ISBN..."
            class="input-editorial py-1.5 pl-8 text-xs"
          />
        </div>
      </div>

      <div tabindex="0" role="region" aria-label="Resultados de auditoría física" class="tabla-wrapper">
        <table class="tabla-operativa">
          <thead>
            <tr>
              <th scope="col">ISBN</th>
              <th scope="col">Título y Autor</th>
              <th scope="col" class="text-right">Esperado</th>
              <th scope="col" class="text-center">Conteo físico</th>
              <th scope="col" class="text-right">Diferencia</th>
              <th scope="col" class="text-center">Estado</th>
              <th scope="col" class="no-print text-right">Acción</th>
            </tr>
          </thead>
          <tbody class="bg-superficie">
            <tr v-if="cargando">
              <td colspan="7" class="py-8 text-center font-mono text-xs text-mist">Cargando catálogo...</td>
            </tr>
            <tr v-else-if="filasFiltradas.length === 0">
              <td colspan="7" class="py-8 text-center text-sm text-mist">No hay libros para mostrar con este filtro.</td>
            </tr>
            <tr v-for="fila in filasFiltradas" :key="fila.id">
              <td class="whitespace-nowrap font-mono text-xs text-mist">{{ fila.isbn }}</td>
              <td>
                <p class="font-semibold text-espresso">{{ fila.titulo }}</p>
                <p class="text-xs text-mist">{{ fila.autor }}</p>
              </td>
              <td class="whitespace-nowrap text-right font-mono text-xs font-semibold text-espresso">
                {{ fila.esperado }}
              </td>
              <td class="whitespace-nowrap text-center">
                <div class="no-print inline-flex items-center rounded-[4px] border border-borde-fuerte bg-papel">
                  <button
                    type="button"
                    aria-label="Restar unidad"
                    class="inline-flex h-6 w-6 items-center justify-center hover:bg-papel-alt"
                    @click="ajustarConteo(fila.id, -1)"
                  >
                    <Minus class="h-3 w-3" :stroke-width="2" aria-hidden="true" />
                  </button>
                  <input
                    :value="fila.contado"
                    type="number"
                    min="0"
                    :aria-label="`Conteo físico de ${fila.titulo}`"
                    class="w-12 border-x border-borde bg-superficie py-0.5 text-center font-mono text-xs font-semibold text-espresso focus:outline-none"
                    @change="fijarConteo(fila.id, $event.target.value)"
                  />
                  <button
                    type="button"
                    aria-label="Sumar unidad"
                    class="inline-flex h-6 w-6 items-center justify-center hover:bg-papel-alt"
                    @click="ajustarConteo(fila.id, 1)"
                  >
                    <Plus class="h-3 w-3" :stroke-width="2" aria-hidden="true" />
                  </button>
                </div>
                <span class="hidden font-mono text-xs font-semibold print:inline">{{ fila.contado }}</span>
              </td>
              <td
                class="whitespace-nowrap text-right font-mono text-xs font-semibold"
                :class="
                  fila.diferencia === 0
                    ? 'text-exito'
                    : fila.diferencia < 0
                      ? 'text-alerta'
                      : 'text-advertencia'
                "
              >
                {{ fila.diferencia > 0 ? `+${fila.diferencia}` : fila.diferencia }}
              </td>
              <td class="whitespace-nowrap text-center">
                <span
                  class="rounded-[2px] border px-2 py-0.5 font-mono text-[0.6875rem] font-semibold"
                  :class="{
                    'border-exito-borde bg-exito-fondo text-exito': fila.estado === 'coincide',
                    'border-alerta-borde bg-alerta-fondo text-alerta': fila.estado === 'faltante',
                    'border-advertencia-borde bg-advertencia-fondo text-advertencia': fila.estado === 'sobrante',
                    'border-borde bg-papel text-mist': fila.estado === 'sin_escanear',
                  }"
                >
                  {{ fila.estadoEtiqueta }}
                </span>
              </td>
              <td class="no-print whitespace-nowrap text-right">
                <button
                  v-if="ambito !== 'total' && fila.diferencia > 0"
                  type="button"
                  :disabled="regularizandoId === fila.id"
                  class="btn-secundario px-2.5 py-1 text-xs"
                  @click="regularizarSobrante(fila)"
                >
                  {{ regularizandoId === fila.id ? 'Aplicando...' : `+${fila.diferencia} al stock` }}
                </button>
                <span v-else class="font-mono text-xs text-mist">—</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <!-- Códigos no registrados -->
    <section v-if="listaNoRegistrados.length > 0" class="panel-editorial p-4">
      <div class="flex items-center justify-between gap-2 border-b border-borde pb-2.5">
        <div class="flex items-center gap-2">
          <AlertTriangle class="h-4 w-4 text-advertencia" :stroke-width="1.75" aria-hidden="true" />
          <h2 class="font-serif text-xl font-semibold text-espresso">
            Códigos escaneados no registrados ({{ listaNoRegistrados.length }})
          </h2>
        </div>
        <RouterLink to="/admin/libros" class="no-print btn-secundario px-2.5 py-1 text-xs">
          Ir a registrar libros
        </RouterLink>
      </div>
      <div class="mt-3 divide-y divide-borde border border-borde bg-papel">
        <div
          v-for="item in listaNoRegistrados"
          :key="item.isbn"
          class="flex items-center justify-between gap-3 px-3.5 py-2 text-xs"
        >
          <span class="font-mono font-semibold text-espresso">{{ item.isbn }}</span>
          <div class="flex items-center gap-3">
            <span class="font-mono text-mist">{{ item.cantidad }} escaneo(s)</span>
            <button
              type="button"
              class="no-print inline-flex h-6 w-6 items-center justify-center rounded-[4px] text-mist hover:bg-alerta-fondo hover:text-alerta"
              aria-label="Eliminar código no registrado"
              @click="quitarNoRegistrado(item.isbn)"
            >
              <Trash2 class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
            </button>
          </div>
        </div>
      </div>
    </section>

    <!-- Modal Confirmar Reinicio -->
    <dialog
      ref="dialogReiniciarRef"
      closedby="any"
      aria-labelledby="dialog-reiniciar-auditoria-titulo"
      class="dialog-editorial"
      style="--dialog-max-w: 28rem"
      @cancel="manejarCancelDialogo($event, dialogReiniciarRef)"
      @click="manejarClickBackdrop($event, dialogReiniciarRef)"
    >
      <h2 id="dialog-reiniciar-auditoria-titulo" class="font-serif text-2xl font-semibold text-espresso">
        ¿Reiniciar conteo físico?
      </h2>
      <p class="mt-2 text-sm text-mist">
        Se borrarán los conteos acumulados y la lista de códigos no registrados en esta sesión local. No afecta el stock real en PostgreSQL.
      </p>
      <div class="mt-6 flex justify-end gap-2 border-t border-borde pt-4">
        <button type="button" autofocus class="btn-secundario" @click="cerrarConfirmacionReinicio">
          Cancelar
        </button>
        <button type="button" class="btn-peligro" @click="confirmarReinicio">
          Reiniciar conteo
        </button>
      </div>
    </dialog>
  </div>
</template>
