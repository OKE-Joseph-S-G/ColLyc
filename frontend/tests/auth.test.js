import { describe, it, expect, vi, beforeEach } from 'vitest'

vi.mock('../src/services/api.js', () => ({
  api: { get: vi.fn(), post: vi.fn() },
  surSessionExpiree: vi.fn(),
}))

import { api } from '../src/services/api.js'
import { useAuth } from '../src/stores/auth.js'

describe('store auth — aiguillage d\'accueil', () => {
  const auth = useAuth()

  beforeEach(() => {
    auth.state.user = null
    localStorage.clear()
  })

  it('envoie un parent vers son espace dédié', () => {
    auth.state.user = { role: 'parent' }

    expect(auth.estParent()).toBe(true)
    expect(auth.estPlateforme()).toBe(false)
    expect(auth.accueil()).toBe('/espace')
  })

  it('envoie la plateforme vers la console d\'administration', () => {
    auth.state.user = { role: 'super_admin' }

    expect(auth.estPlateforme()).toBe(true)
    expect(auth.accueil()).toBe('/plateforme')
  })

  it('envoie le personnel vers le tableau de bord scolaire', () => {
    auth.state.user = { role: 'enseignant' }

    expect(auth.estParent()).toBe(false)
    expect(auth.accueil()).toBe('/tableau-de-bord')
  })

  it('considère "connecte" vrai dès qu\'un utilisateur est chargé', () => {
    expect(auth.connecte()).toBe(false)

    auth.state.user = { role: 'parent' }

    expect(auth.connecte()).toBe(true)
  })

  it('valide la session au démarrage et efface un profil orphelin', async () => {
    auth.state.user = { role: 'parent' }

    api.get.mockResolvedValueOnce({ data: { role: 'enseignant' } })
    await auth.verifierSession()

    expect(auth.state.user).toEqual({ role: 'enseignant' })
    expect(api.get).toHaveBeenCalledWith('/auth/me')

    api.get.mockRejectedValueOnce(new Error('Session expirée. Reconnectez-vous.'))
    await auth.verifierSession()

    expect(auth.state.user).toBeNull()
  })
})
