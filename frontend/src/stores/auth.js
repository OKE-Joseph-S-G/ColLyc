import { reactive } from 'vue'
import { api, surSessionExpiree } from '../services/api.js'

// Le profil est gardé pour repeindre l'interface sans attendre le réseau. La
// preuve de connexion, elle, est le cookie HttpOnly posé par Sanctum : elle
// n'est jamais lisible depuis ce fichier. `verifierSession()` la valide au
// démarrage et efface un profil devenu orphelin.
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
  // La session est un cookie HttpOnly : le store ne peut pas la lire, il fait
  // confiance au profil chargé. Toute réponse 401 le vide via api.js.
  const connecte = () => Boolean(state.user)

  /**
   * Valide la session auprès de l'API au démarrage.
   *
   * Sans cet appel, un profil resté en localStorage ferait croire à une
   * connexion alors que le cookie a expiré : l'utilisateur verrait un écran
   * vide jusqu'au premier refus 401.
   */
  async function verifierSession () {
    if (!state.user) return

    try {
      const donnees = await api.get('/auth/me')
      state.user = donnees.data
      localStorage.setItem('collyc_user', JSON.stringify(state.user))
    } catch {
      // 401 déjà traité par api.js (surSessionExpiree vide le store).
      state.user = null
    }
  }

  async function login (identifiant, password) {
    try {
      const donnees = await api.post('/auth/login', { identifiant, password })
      state.user = donnees.user
      localStorage.setItem('collyc_user', JSON.stringify(donnees.user))
    } catch (e) {
      // Premier accès avec un mot de passe provisoire : l'API répond 403 mais
      // ouvre la session et livre le compte, précisément pour permettre le
      // changement. C'est une étape du parcours, pas un échec de connexion.
      if (e.payload?.doit_changer_mot_de_passe && e.payload?.user) {
        state.user = e.payload.user
        localStorage.setItem('collyc_user', JSON.stringify(e.payload.user))
        return
      }
      throw e
    }
  }

  async function inscription (donnees) {
    const d = await api.post('/auth/register', donnees)
    state.user = d.user
    localStorage.setItem('collyc_user', JSON.stringify(d.user))
  }

  async function premiereConnexion (password) {
    await api.post('/auth/premiere-connexion', { password, password_confirmation: password })
    state.user.doit_changer_mot_de_passe = false
    localStorage.setItem('collyc_user', JSON.stringify(state.user))
  }

  async function logout () {
    try { await api.post('/auth/logout', {}) } catch { /* session déjà expirée */ }
    localStorage.removeItem('collyc_user')
    state.user = null
  }

  async function mettreAJourProfil (donnees) {
    const d = await api.post('/auth/profile', donnees)
    state.user = d.user
    localStorage.setItem('collyc_user', JSON.stringify(state.user))
    return d
  }

  return { state, login, inscription, verifierSession, premiereConnexion, logout, mettreAJourProfil, connecte, estParent, estComptable, estPlateforme, accueil }
}
