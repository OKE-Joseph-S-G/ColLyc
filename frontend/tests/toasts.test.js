import { describe, it, expect, beforeEach } from 'vitest'
import { toast, retirer, toastsState, toastSucces } from '../src/stores/toasts.js'

describe('store toasts', () => {
  beforeEach(() => {
    toastsState.liste.splice(0, toastsState.liste.length)
  })

  it('ajoute un toast puis le retire par son id', () => {
    const id = toast('Bonjour', 'succes', { duree: 0 })

    expect(toastsState.liste).toHaveLength(1)
    expect(toastsState.liste[0]).toMatchObject({ message: 'Bonjour', type: 'succes' })

    retirer(id)

    expect(toastsState.liste).toHaveLength(0)
  })

  it('applique le type "succes" par défaut', () => {
    toastSucces('Enregistré')

    expect(toastsState.liste[0].type).toBe('succes')
  })

  it('ignore la suppression d\'un id inconnu', () => {
    toast('Unique', 'info', { duree: 0 })

    retirer(999999)

    expect(toastsState.liste).toHaveLength(1)
  })
})
