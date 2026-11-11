import { reactive } from 'vue'
import { api, surSessionExpiree } from '../services/api.js'

const state = reactive({
  user: JSON.parse(localStorage.getItem('collyc_user') ?? 'null'),
})

// Un 401 vide le stockage côté api.js : on aligne le store et on ramène vers /login,
// sinon connecte() resterait vrai et la vue protégée s'afficherait hors layout.
surSessionExpiree(() => { state.user = null })

function estParent () {
  return state.user?.role === 'parent'
}

// Le comptable n'a ni notes ni bulletins : son accueil est la caisse.
function estComptable () {
  return state.user?.role === 'comptable'
}

// L'administration ColLyc ne gère aucune école : elle pilote la flotte. Son
// accueil n'est donc pas le tableau de bord scolaire, dont l'API lui ferme
// l'accès pour ne pas exposer les données d'un client.
function estPlateforme () {
  return state.user?.role === 'super_admin'
}

function accueil () {
  if (estPlateforme()) return '/plateforme'
  if (estParent()) return '/espace'
  if (estComptable()) return '/espace-comptable'
  return '/tableau-de-bord'
}

export function useAuth () {
  const connecte = () => Boolean(state.user && api.jeton())

  async function login (identifiant, password) {
    try {
      const donnees = await api.post('/auth/login', { identifiant, password })
      localStorage.setItem('collyc_token', donnees.token)
      localStorage.setItem('collyc_user', JSON.stringify(donnees.user))
      state.user = donnees.user
    } catch (e) {
      // Premier accès avec un mot de passe provisoire : l'API répond 403 mais
      // livre un jeton restreint et le compte, précisément pour permettre le
      // changement. C'est une étape du parcours, pas un échec de connexion.
      if (e.payload?.doit_changer_mot_de_passe && e.payload?.token) {
        localStorage.setItem('collyc_token', e.payload.token)
        localStorage.setItem('collyc_user', JSON.stringify(e.payload.user))
        state.user = e.payload.user
        return
      }
      throw e
    }
  }

  async function inscription (donnees) {
    const d = await api.post('/auth/register', donnees)
    localStorage.setItem('collyc_token', d.token)
    localStorage.setItem('collyc_user', JSON.stringify(d.user))
    state.user = d.user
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

  return { state, login, inscription, premiereConnexion, logout, mettreAJourProfil, connecte, estParent, estComptable, estPlateforme, accueil }
}