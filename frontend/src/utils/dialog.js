let supportsDisplayTransition

function canTransitionDisplay() {
  if (supportsDisplayTransition !== undefined) return supportsDisplayTransition
  if (!window.CSS?.supports?.('transition-behavior', 'allow-discrete') || !document.body) {
    return false
  }
  const probe = document.createElement('div')
  probe.style.cssText = 'transition: display 1s allow-discrete !important; display: block;'
  document.body.appendChild(probe)
  getComputedStyle(probe).display
  probe.style.display = 'none'
  supportsDisplayTransition = getComputedStyle(probe).display === 'block'
  probe.remove()
  return supportsDisplayTransition
}

function supportsTopLayerExit() {
  return Boolean(window.CSS?.supports?.('overlay', 'auto') && canTransitionDisplay())
}

/**
 * Abre un <dialog> modal en el top layer asegurando estado limpio.
 *
 * @param {HTMLDialogElement | null | undefined} dialogEl
 */
export function abrirDialogo(dialogEl) {
  if (!dialogEl) return
  dialogEl.removeAttribute('data-closing')
  if (!dialogEl.open) {
    dialogEl.showModal()
  }
}

/**
 * Cierra un <dialog> con transición suave de salida (nativa o fallback data-closing).
 *
 * @param {HTMLDialogElement | null | undefined} dialogEl
 * @param {(() => void) | undefined} onClosed
 */
export async function cerrarDialogo(dialogEl, onClosed) {
  if (!dialogEl || !dialogEl.open) {
    onClosed?.()
    return
  }

  if (!supportsTopLayerExit()) {
    dialogEl.setAttribute('data-closing', '')
    const animations = dialogEl.getAnimations({ subtree: true })
    if (animations.length > 0) {
      await Promise.race([
        Promise.allSettled(animations.map((a) => a.finished)),
        new Promise((resolve) => setTimeout(resolve, 400)),
      ])
    }
    if (!dialogEl.hasAttribute('data-closing')) return
    dialogEl.removeAttribute('data-closing')
  }

  if (dialogEl.open) {
    dialogEl.close()
  }
  onClosed?.()
}

/**
 * Enruta el evento nativo `cancel` (Esc / closedby) por el cierre animado.
 *
 * @param {Event} event
 * @param {HTMLDialogElement | null | undefined} dialogEl
 * @param {(() => void) | undefined} onClosed
 */
export function manejarCancelDialogo(event, dialogEl, onClosed) {
  if (!dialogEl) return
  event.preventDefault()
  cerrarDialogo(dialogEl, onClosed)
}

/**
 * Fallback de light-dismiss para navegadores sin soporte de `closedby="any"` (ej. Safari).
 *
 * @param {MouseEvent} event
 * @param {HTMLDialogElement | null | undefined} dialogEl
 * @param {(() => void) | undefined} onClosed
 */
export function manejarClickBackdrop(event, dialogEl, onClosed) {
  if (!dialogEl || 'closedBy' in HTMLDialogElement.prototype) return
  if (event.target !== dialogEl) return

  const rect = dialogEl.getBoundingClientRect()
  const clickDentro =
    rect.top <= event.clientY &&
    event.clientY <= rect.top + rect.height &&
    rect.left <= event.clientX &&
    event.clientX <= rect.left + rect.width

  if (!clickDentro) {
    cerrarDialogo(dialogEl, onClosed)
  }
}
