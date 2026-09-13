import { reactive } from 'vue'

export const toastsState = reactive({ liste: [] })

let compteur = 0

export function toast (message, type = 'succes', { duree = 4000 } = {}) {
  const id = ++compteur
  toastsState.liste.push({ id, message, type })
  if (duree > 0) setTimeout(() => retirer(id), duree)
  return id
}

export function retirer (id) {
  const index = toastsState.liste.findIndex((t) => t.id === id)
  if (index !== -1) toastsState.liste.splice(index, 1)
}

export const toastSucces = (m) => toast(m, 'succes')
export const toastErreur = (m) => toast(m, 'erreur', { duree: 5000 })
export const toastInfo = (m) => toast(m, 'info')