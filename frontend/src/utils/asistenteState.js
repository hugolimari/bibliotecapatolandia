import { ref } from 'vue'

const asistenteAbierto = ref(false)

export function useAsistente() {
  function abrirAsistente() {
    asistenteAbierto.value = true
  }

  function cerrarAsistente() {
    asistenteAbierto.value = false
  }

  return {
    asistenteAbierto,
    abrirAsistente,
    cerrarAsistente,
  }
}
