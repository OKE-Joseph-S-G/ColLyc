import { computed, reactive } from 'vue'
import { api, ouvrirPdf, ouvrirPdfUrl } from '../services/api.js'
import { toastErreur } from '../stores/toasts.js'

/**
 * État partagé de l'espace famille.
 *
 * Les écrans de la famille (mes enfants, bulletins, scolarité, alertes, récap,
 * palmarès) puisent tous dans les mêmes enfants, les mêmes trimestres et les
 * mêmes situations financières. Ces données vivent donc une seule fois au
 * niveau du module, et chaque écran y prend ce dont il a besoin.
 */

const etat = reactive({
  chargement: true,

  enfants: [],
  trimestres: [],
  rattachement: null,

  enfantSelectionne: null,
  bulletinsEnfant: [],
  chargementBulletins: false,
  detail: null,

  palmares: null,
  chargementPalmares: false,
  trimestreIdPalmares: '',
  enfantIdPalmares: '',

  fraisParEnfant: {},
  alertesParEnfant: {},
  recapParEnfant: {},
})

const mentionColor = (mention) => {
  if (!mention) return 'bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400'
  if (mention.includes('Très Bien')) return 'bg-emerald-100 dark:bg-emerald-500/20 text-emerald-700 dark:text-emerald-400'
  if (mention.includes('Bien')) return 'bg-blue-100 dark:bg-blue-500/20 text-blue-700 dark:text-blue-400'
  if (mention.includes('Assez')) return 'bg-amber-100 dark:bg-amber-500/20 text-amber-700 dark:text-amber-400'
  if (mention.includes('Passable')) return 'bg-orange-100 dark:bg-orange-500/20 text-orange-700 dark:text-orange-400'
  return 'bg-red-100 dark:bg-red-500/20 text-red-600 dark:text-red-400'
}

const moyenneColor = (val) => {
  const n = Number(val)
  if (n >= 14) return 'text-emerald-600 dark:text-emerald-400'
  if (n >= 10) return 'text-amber-600 dark:text-amber-400'
  return 'text-red-600 dark:text-red-400'
}

const initiale = (eleve) => (eleve.prenoms ? eleve.prenoms[0] : (eleve.nom ?? 'A')[0])

function formatMontant (n) {
  return Number(n).toLocaleString('fr-FR') + ' FCFA'
}

const labelEnfants = computed(() => {
  if (etat.enfants.length === 1) return '1 enfant'
  return `${etat.enfants.length} enfants`
})

const palmaresEnfant = computed(() => etat.palmares?.enfants ?? [])
const topClasses = computed(() => etat.palmares?.top_classes ?? [])
const premiersClasses = computed(() => etat.palmares?.premiers_classes ?? [])
const premierEtablissement = computed(() => etat.palmares?.premier_etablissement ?? null)

/** Année renvoyée par l'école, jamais codée en dur : 2025-2026 expire. */
const anneeScolaireVisible = computed(() => {
  const situations = Object.values(etat.fraisParEnfant)
  return situations.find((s) => s?.annee_scolaire)?.annee_scolaire ?? null
})

/** Reste à payer d'un enfant, toutes dépenses de scolarité confondues. */
function resteEnfant (eleveId) {
  const situation = etat.fraisParEnfant?.[eleveId]
  return (situation?.frais ?? []).reduce((total, f) => total + Number(f.restant || 0), 0)
}

const resteTotal = computed(() => etat.enfants.reduce((total, e) => total + resteEnfant(e.id), 0))

const alertesEnfant = (eleveId) => etat.alertesParEnfant?.[eleveId] ?? []

const alertesTotal = computed(() =>
  etat.enfants.reduce((total, e) => total + alertesEnfant(e.id).length, 0))

async function charger () {
  etat.chargement = true
  try {
    // `/auth/me` porte l'état de rattachement du compte : sans enfant lié, la
    // page resterait vide sans jamais dire pourquoi ni quoi faire.
    const [e, t, moi] = await Promise.all([api.get('/espace/enfants'), api.get('/trimestres'), api.get('/auth/me')])
    etat.enfants = e.data ?? []
    etat.trimestres = t.data ?? []
    etat.rattachement = moi.rattachement ?? null
    if (etat.trimestres.length) etat.trimestreIdPalmares = String(etat.trimestres[0].id)
    await chargerPalmares()
    await Promise.all([chargerScolarite(), chargerAlertes(), chargerRecap()])
  } catch (err) { toastErreur(err.message) } finally { etat.chargement = false }
}

async function voirBulletins (eleve) {
  etat.enfantSelectionne = etat.enfantSelectionne === eleve.id ? null : eleve.id
  if (etat.enfantSelectionne !== eleve.id) return
  etat.chargementBulletins = true
  etat.bulletinsEnfant = []
  try {
    const reponse = await api.get(`/espace/enfants/${eleve.id}/bulletins`)
    etat.bulletinsEnfant = reponse.data ?? []
  } catch (err) { toastErreur(err.message) } finally { etat.chargementBulletins = false }
}

async function voirDetail (bulletin) {
  try {
    etat.detail = (await api.get(`/bulletins/${bulletin.id}`)).data
  } catch (err) { toastErreur(err.message) }
}

async function chargerPalmares () {
  etat.chargementPalmares = true
  try {
    const p = new URLSearchParams()
    if (etat.trimestreIdPalmares) p.set('trimestre_id', etat.trimestreIdPalmares)
    if (etat.enfantIdPalmares) p.set('eleve_id', etat.enfantIdPalmares)
    const qs = p.toString() ? `?${p}` : ''
    const reponse = await api.get(`/espace/palmares${qs}`)
    etat.palmares = reponse.data
  } catch (err) { toastErreur(err.message) } finally { etat.chargementPalmares = false }
}

async function chargerScolarite () {
  for (const enfant of etat.enfants) {
    try {
      const res = await api.get(`/espace/enfants/${enfant.id}/frais`)
      etat.fraisParEnfant[enfant.id] = res.data
    } catch (e) {}
  }
}

async function chargerAlertes () {
  for (const enfant of etat.enfants) {
    try {
      const res = await api.get(`/espace/enfants/${enfant.id}/alertes`)
      etat.alertesParEnfant[enfant.id] = res.data
    } catch (e) {}
  }
}

async function chargerRecap () {
  for (const enfant of etat.enfants) {
    try {
      const res = await api.get(`/espace/enfants/${enfant.id}/recap`)
      etat.recapParEnfant[enfant.id] = res.data
    } catch (e) {}
  }
}

function telechargerRecapPdf (enfantId) {
  ouvrirPdfUrl(`/espace/enfants/${enfantId}/recap/pdf`)
}

// La route /paiements/{paiement}/recu attend l'ID d'un PAIEMENT, pas d'un frais.
async function imprimerRecu (paiementId) {
  try {
    await ouvrirPdfUrl(`/paiements/${paiementId}/recu`)
  } catch (e) {
    toastErreur(e.message)
  }
}

/** Dernier paiement réglé d'un frais, pour lequel un reçu existe. */
function recuDeFrais (eleveId, frais) {
  const paiements = etat.fraisParEnfant?.[eleveId]?.paiements ?? []

  return paiements.find((p) => p.statut === 'paye' && p.frais_id === frais.frais_id) ?? null
}

/** Seuls les versements encaissés par l'école apparaissent ici. */
function paiementsRegles (eleveId) {
  return (etat.fraisParEnfant?.[eleveId]?.paiements ?? []).filter((p) => p.statut === 'paye')
}

// Les données de la famille ne changent pas d'un écran à l'autre : on les
// charge une fois à l'ouverture de l'espace, pas à chaque changement de page.
let initialise = false
function initialiser () {
  if (initialise) return
  initialise = true
  charger()
}

function reinitialiser () {
  initialise = false
  etat.chargement = true
  etat.enfants = []
  etat.trimestres = []
  etat.rattachement = null
  etat.enfantSelectionne = null
  etat.bulletinsEnfant = []
  etat.chargementBulletins = false
  etat.detail = null
  etat.palmares = null
  etat.chargementPalmares = false
  etat.trimestreIdPalmares = ''
  etat.enfantIdPalmares = ''
  etat.fraisParEnfant = {}
  etat.alertesParEnfant = {}
  etat.recapParEnfant = {}
}

export function useEspaceParent () {
  return {
    etat,
    mentionColor, moyenneColor, initiale, formatMontant,
    labelEnfants, palmaresEnfant, topClasses, premiersClasses, premierEtablissement,
    anneeScolaireVisible, resteEnfant, resteTotal, alertesEnfant, alertesTotal,
    charger, voirBulletins, voirDetail, chargerPalmares,
    telechargerRecapPdf, imprimerRecu, recuDeFrais, paiementsRegles,
    initialiser, reinitialiser,
    ouvrirPdf,
  }
}
