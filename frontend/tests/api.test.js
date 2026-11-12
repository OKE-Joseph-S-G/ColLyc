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
    localStorage.setItem('collyc_user', '{"role":"parent"}')
    // Cookie CSRF déjà posé : les écritures ne déclenchent pas d'appel
    // supplémentaire vers /sanctum/csrf-cookie.
    document.cookie = 'XSRF-TOKEN=jeton-csrf; path=/'
  })

  afterEach(() => {
    delete globalThis.fetch
    localStorage.clear()
    document.cookie = 'XSRF-TOKEN=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/'
  })

  it('vide la session et notifie sur une réponse 401', async () => {
    const rappel = vi.fn()
    const seDesabonner = surSessionExpiree(rappel)
    globalThis.fetch = vi.fn().mockReturnValue(reponseFictive({ status: 401, json: {} }))

    await expect(api.get('/espace/enfants')).rejects.toThrow()

    expect(localStorage.getItem('collyc_user')).toBeNull()
    expect(localStorage.getItem('collyc_token')).toBeNull()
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

  it('s\'appuie sur le cookie de session et le jeton CSRF, jamais sur un Bearer', async () => {
    globalThis.fetch = vi.fn().mockReturnValue(reponseFictive({ status: 200, json: {} }))

    await api.post('/classes', { nom: '6e A' })

    const [, options] = globalThis.fetch.mock.calls[0]
    expect(options.credentials).toBe('include')
    expect(options.headers['X-XSRF-TOKEN']).toBe('jeton-csrf')
    expect(options.headers.Authorization).toBeUndefined()
  })

  it('demande un cookie CSRF avant la première écriture', async () => {
    document.cookie = 'XSRF-TOKEN=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/'
    globalThis.fetch = vi.fn()
      .mockResolvedValueOnce({ status: 204, ok: true, headers: { get: () => '' } })
      .mockReturnValueOnce(reponseFictive({ status: 200, json: { ok: true } }))

    await api.post('/classes', {})

    expect(globalThis.fetch.mock.calls[0][0]).toContain('/sanctum/csrf-cookie')
  })

  it('rejoue une seule fois une écriture après un 419 (cookie CSRF périmé)', async () => {
    globalThis.fetch = vi.fn()
      .mockReturnValueOnce(reponseFictive({ status: 419, json: {} }))
      .mockResolvedValueOnce({ status: 204, ok: true, headers: { get: () => '' } })
      .mockReturnValueOnce(reponseFictive({ status: 200, json: { ok: true } }))

    await expect(api.post('/classes', {})).resolves.toEqual({ ok: true })

    // Renouvellement CSRF, premier essai refusé, second essai accepté.
    expect(globalThis.fetch).toHaveBeenCalledTimes(3)
  })

  it('retourne le corps JSON en cas de succès', async () => {
    globalThis.fetch = vi.fn().mockReturnValue(reponseFictive({
      status: 200,
      json: { donnees: 42 },
    }))

    await expect(api.get('/peu-importe')).resolves.toEqual({ donnees: 42 })
  })
})
