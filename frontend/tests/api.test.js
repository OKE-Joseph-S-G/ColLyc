import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest'
import { api, surSessionExpiree } from '../src/services/api.js'

function reponseFictive ({ status, json }) {
  return Promise.resolve({
    status,
    ok: status >= 200 && status < 300,
    headers: { get: () => 'application/json' },
    json: () => Promise.resolve(json),
  })
}

describe('service api', () => {
  beforeEach(() => {
    localStorage.setItem('collyc_token', 'jeton-de-test')
    localStorage.setItem('collyc_user', '{"role":"parent"}')
  })

  afterEach(() => {
    delete globalThis.fetch
    localStorage.clear()
  })

  it('vide la session et notifie sur une réponse 401', async () => {
    const rappel = vi.fn()
    const seDesabonner = surSessionExpiree(rappel)
    globalThis.fetch = vi.fn().mockReturnValue(reponseFictive({ status: 401, json: {} }))

    await expect(api.get('/espace/enfants')).rejects.toThrow()

    expect(localStorage.getItem('collyc_token')).toBeNull()
    expect(localStorage.getItem('collyc_user')).toBeNull()
    expect(rappel).toHaveBeenCalledTimes(1)

    seDesabonner()
  })

  it('remonte le message du champ "erreur" d\'une réponse 422', async () => {
    globalThis.fetch = vi.fn().mockReturnValue(reponseFictive({
      status: 422,
      json: { erreur: 'Classe déjà occupée' },
    }))

    await expect(api.post('/classes', {})).rejects.toThrow('Classe déjà occupée')
  })

  it('retourne le corps JSON en cas de succès', async () => {
    globalThis.fetch = vi.fn().mockReturnValue(reponseFictive({
      status: 200,
      json: { donnees: 42 },
    }))

    await expect(api.get('/peu-importe')).resolves.toEqual({ donnees: 42 })
  })
})
