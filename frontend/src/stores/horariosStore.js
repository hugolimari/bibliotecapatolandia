import { computed, ref } from 'vue'
import { defineStore } from 'pinia'
import api from '../services/api'

const NOMBRES_DIAS = {
  1: 'Lunes',
  2: 'Martes',
  3: 'Miércoles',
  4: 'Jueves',
  5: 'Viernes',
  6: 'Sábado',
  7: 'Domingo',
}

function crearHorariosPorDefecto() {
  return [1, 2, 3, 4, 5, 6, 7].map((dia) => ({
    dia_semana: dia,
    nombre_dia: NOMBRES_DIAS[dia],
    abierto: true,
    abierto_todo_el_dia: true,
    hora_apertura: '00:00',
    hora_cierre: '23:59',
  }))
}

export function formatearRangoDia(dia) {
  if (!dia || !dia.abierto) return 'Cerrado'
  if (dia.abierto_todo_el_dia) return '24 h (todo el día)'
  return `${String(dia.hora_apertura || '08:30').slice(0, 5)} – ${String(dia.hora_cierre || '20:30').slice(0, 5)}`
}

export function agruparHorariosParaMostrar(lista) {
  if (!Array.isArray(lista) || lista.length === 0) return []
  const ordenados = [...lista].sort((a, b) => Number(a.dia_semana) - Number(b.dia_semana))
  const grupos = []
  let i = 0
  while (i < ordenados.length) {
    const rangoTexto = formatearRangoDia(ordenados[i])
    let j = i
    while (j + 1 < ordenados.length && formatearRangoDia(ordenados[j + 1]) === rangoTexto) {
      j += 1
    }
    const ini = ordenados[i].nombre_dia || NOMBRES_DIAS[ordenados[i].dia_semana]
    const fin = ordenados[j].nombre_dia || NOMBRES_DIAS[ordenados[j].dia_semana]
    grupos.push({
      etiqueta: i === j ? ini : `${ini} a ${fin}`,
      horario: rangoTexto,
    })
    i = j + 1
  }
  return grupos
}

export const useHorariosStore = defineStore('horarios', () => {
  const dias = ref(crearHorariosPorDefecto())
  const cargado = ref(false)
  const cargando = ref(false)
  let promesaCarga = null

  async function cargarHorarios(forzar = false) {
    if (cargado.value && !forzar) return dias.value
    if (promesaCarga && !forzar) return promesaCarga

    cargando.value = true
    promesaCarga = api
      .get('/horarios')
      .then(({ data }) => {
        if (Array.isArray(data) && data.length > 0) {
          dias.value = data
        }
        cargado.value = true
        return dias.value
      })
      .catch(() => dias.value)
      .finally(() => {
        cargando.value = false
        promesaCarga = null
      })

    return promesaCarga
  }

  async function guardarHorarios(payloadDias) {
    const { data } = await api.put('/horarios', { horarios: payloadDias })
    if (Array.isArray(data) && data.length > 0) {
      dias.value = data
      cargado.value = true
    }
    return dias.value
  }

  const gruposResumen = computed(() => agruparHorariosParaMostrar(dias.value))

  const textoResumenCorto = computed(() =>
    gruposResumen.value.map((g) => `${g.etiqueta}: ${g.horario}`).join(' · '),
  )

  const horarioHoy = computed(() => {
    const jsDay = new Date().getDay() // 0=Dom .. 6=Sab
    const isoDay = jsDay === 0 ? 7 : jsDay
    return dias.value.find((d) => Number(d.dia_semana) === isoDay) ?? null
  })

  const mensajeVigenciaHoy = computed(() => {
    const h = horarioHoy.value
    if (!h) return 'Válido solo hoy hasta la hora de cierre. No se guarda para el día siguiente.'
    if (!h.abierto) return `Hoy (${h.nombre_dia}) la sala figura cerrada.`
    if (h.abierto_todo_el_dia) {
      return `Hoy (${h.nombre_dia}) abierto todo el día (modo pruebas): vence a las 23:59 y no se guarda para mañana.`
    }
    return `Hoy (${h.nombre_dia}) vence al cierre (${String(h.hora_cierre).slice(0, 5)}). No se guarda para el día siguiente.`
  })

  return {
    dias,
    cargado,
    cargando,
    gruposResumen,
    textoResumenCorto,
    horarioHoy,
    mensajeVigenciaHoy,
    cargarHorarios,
    guardarHorarios,
  }
})
