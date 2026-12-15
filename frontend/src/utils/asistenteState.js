import { ref } from 'vue'

const asistenteAbierto = ref(false)

export function useAsistente() {
  function abrirAsistente() {
    asistenteAbierto.value = true
  }

  function cerrarAsistente() {
    asistenteAbierto.value = false
  }

  function alternarAsistente() {
    asistenteAbierto.value = !asistenteAbierto.value
  }

  return {
    asistenteAbierto,
    abrirAsistente,
    cerrarAsistente,
    alternarAsistente,
  }
}
