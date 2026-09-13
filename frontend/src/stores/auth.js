import { reactive } from 'vue'
import { api } from '../services/api.js'

const state = reactive({
  user: JSON.parse(localStorage.getItem('collyc_user') ?? 'null'),
})

function estParent () {
  return state.user?.role === 'parent'
}

function accueil () {
  return estParent() ? '/espace' : '/dashboard'
}

export function useAuth () {
  const connecte = () => Boolean(state.user && api.jeton())

  async function login (identifiant, password) {
    const donnees = await api.post('/auth/login', { identifiant, password })
    localStorage.setItem('collyc_token', donnees.token)
    localStorage.setItem('collyc_user', JSON.stringify(donnees.user))
    state.user = donnees.user
  }

  async function premiereConnexion (password) {
    await api.post('/auth/premiere-connexion', { password, password_confirmation: password })
    state.user.doit_changer_mot_de_passe = false
    localStorage.setItem('collyc_user', JSON.stringify(state.user))
  }

  async function logout () {
    try { await api.post('/auth/logout', {}) } catch { /* session déjà expirée */ }
    localStorage.removeItem('collyc_token')
    localStorage.removeItem('collyc_user')
    state.user = null
  }

  async function mettreAJourProfil (donnees) {
    const d = await api.post('/auth/profile', donnees)
    state.user = d.user
    localStorage.setItem('collyc_user', JSON.stringify(state.user))
    return d
  }

  return { state, login, premiereConnexion, logout, mettreAJourProfil, connecte, estParent, accueil }
}