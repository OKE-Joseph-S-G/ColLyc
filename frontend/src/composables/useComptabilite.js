import { computed, reactive } from 'vue'
import { api, ouvrirPdfUrl } from '../services/api.js'
import { toastErreur, toastSucces } from '../stores/toasts.js'

/**
 * État partagé de l'espace comptable.
 *
 * Le menu latéral éclate la caisse en plusieurs écrans : le tableau de bord,
 * les encaissements, les impayés et les dépenses. Ces écrans doivent pourtant
 * parler à la même caisse, aux mêmes filtres et aux mêmes fenêtres d'action.
 * L'état vit donc au niveau du module, une seule fois, et chaque écran y puise
 * ce dont il a besoin.
 */

const MODES_DEFAUT = ['especes', 'mobile_money', 'celtiis', 'cheque', 'virement', 'banque']
const today = new Date().toISOString().slice(0, 10)

const etat = reactive({
  chargement: true,
  enCours: false,
  erreur: '',

  tableau: null,
  paiements: [],
  impayes: [],
  depenses: [],
  depensesResume: { total: 0, par_categorie: [] },

  classes: [],
  eleves: [],
  frais: [],
  categories: [],
  modesPaiement: [],

  filtreClasse: '',
  rechercheEleve: '',
  pageImpayes: 1,
  metaImpayes: { total: 0, derniere_page: 1 },
  totalRestant: 0,
  rappelEnCours: false,

  filtreDepense: { date_debut: '', date_fin: '', categorie: '' },

  paiementOuvert: false,
  nouveauPaiement: {
    eleve_id: '', frais_id: '', montant: 0,
    date_paiement: today, mode_paiement: 'especes', reference: '',
  },

  depenseOuverte: false,
  nouvelleDepense: {
    categorie: 'fournitures', libelle: '', montant: 0,
    date_depense: today, mode_paiement: 'especes', reference: '',
  },
})

function fmt (n) {
  return Number(n || 0).toLocaleString('fr-FR') + ' FCFA'
}

function fmtCourt (n) {
  return Number(n || 0).toLocaleString('fr-FR')
}

function jourCourt (date) {
  const [, mois, jour] = String(date).split('-')
  return `${jour}/${mois}`
}

const libelleMode = (mode) => ({
  especes: 'Espèces', mobile_money: 'Mobile Money', celtiis: 'Celtiis Cash',
  cheque: 'Chèque', virement: 'Virement', banque: 'Banque',
}[mode] ?? mode)

const elevesFiltres = computed(() => {
  const q = etat.rechercheEleve.trim().toLowerCase()
  if (!q) return etat.eleves
  return etat.eleves.filter((e) =>
    (e.nom || '').toLowerCase().includes(q)
    || (e.prenoms || '').toLowerCase().includes(q)
    || (e.matricule || '').toLowerCase().includes(q))
})

const paiementsFiltres = computed(() => {
  const q = etat.rechercheEleve.trim().toLowerCase()
  if (!q) return etat.paiements
  return etat.paiements.filter((p) =>
    (p.eleve_nom || '').toLowerCase().includes(q)
    || (p.matricule || '').toLowerCase().includes(q))
})

const maxJournal = computed(() => {
  const lignes = etat.tableau?.journal_caisse ?? []
  return Math.max(1, ...lignes.map((j) => Math.max(j.entrees, j.sorties)))
})

const tauxRecouvrement = computed(() => etat.tableau?.recouvrement?.taux_recouvrement ?? 0)

const modesPaiementDisponibles = computed(() =>
  etat.modesPaiement.length ? etat.modesPaiement : MODES_DEFAUT)

async function chargerTableau () {
  etat.chargement = true
  etat.erreur = ''
  try {
    etat.tableau = await api.get('/espace-comptable')
    etat.categories = etat.tableau.categories ?? etat.categories
    etat.modesPaiement = etat.tableau.modes_paiement ?? etat.modesPaiement
  } catch (e) {
    etat.erreur = e.message
  } finally {
    etat.chargement = false
  }
}

async function chargerPaiements () {
  etat.chargement = true
  try {
    const params = new URLSearchParams()
    if (etat.filtreClasse) params.set('classe_id', etat.filtreClasse)
    const q = params.toString()
    const r = await api.get('/paiements' + (q ? '?' + q : ''))
    etat.paiements = r.data || []
  } catch (e) { toastErreur(e.message) } finally { etat.chargement = false }
}

async function chargerImpayes () {
  etat.chargement = true
  try {
    const params = new URLSearchParams()
    if (etat.filtreClasse) params.set('classe_id', etat.filtreClasse)
    params.set('page', etat.pageImpayes)
    const r = await api.get('/paiements/impayes?' + params.toString())
    etat.impayes = r.data || []
    etat.metaImpayes = r.meta ?? { total: etat.impayes.length, derniere_page: 1 }
    etat.totalRestant = r.total_restant ?? etat.impayes.reduce((s, i) => s + (i.restant || 0), 0)
  } catch (e) { toastErreur(e.message) } finally { etat.chargement = false }
}

async function chargerDepenses () {
  etat.chargement = true
  try {
    const params = new URLSearchParams()
    if (etat.filtreDepense.date_debut) params.set('date_debut', etat.filtreDepense.date_debut)
    if (etat.filtreDepense.date_fin) params.set('date_fin', etat.filtreDepense.date_fin)
    if (etat.filtreDepense.categorie) params.set('categorie', etat.filtreDepense.categorie)
    const q = params.toString()
    const r = await api.get('/depenses' + (q ? '?' + q : ''))
    etat.depenses = r.data || []
    etat.depensesResume = { total: r.total ?? 0, par_categorie: r.par_categorie ?? [] }
    etat.categories = r.categories ?? etat.categories
    etat.modesPaiement = r.modes_paiement ?? etat.modesPaiement
  } catch (e) { toastErreur(e.message) } finally { etat.chargement = false }
}

async function chargerClasses () {
  try {
    const r = await api.get('/classes')
    etat.classes = r.data || []
  } catch { /* silencieux */ }
}

async function chargerEleves () {
  try {
    const tous = []
    let page = 1
    let derniere = 1
    do {
      const r = await api.get(`/eleves?par_page=200&page=${page}`)
      tous.push(...(r.data || []))
      derniere = r.meta?.derniere_page ?? r.meta?.last_page ?? page
      page++
    } while (page <= derniere && page < 100)
    etat.eleves = tous
  } catch { /* silencieux */ }
}

async function chargerFrais () {
  try {
    const r = await api.get('/frais')
    etat.frais = r.data || []
  } catch { /* silencieux */ }
}

function ouvrirPaiement () {
  Object.assign(etat.nouveauPaiement, {
    eleve_id: '', frais_id: '', montant: 0, date_paiement: today, mode_paiement: 'especes', reference: '',
  })
  etat.rechercheEleve = ''
  etat.paiementOuvert = true
}

function choisirFrais () {
  const f = etat.frais.find((x) => String(x.id) === String(etat.nouveauPaiement.frais_id))
  if (f) etat.nouveauPaiement.montant = f.montant
}

async function encaisser () {
  etat.enCours = true
  try {
    const payload = {
      eleve_id: etat.nouveauPaiement.eleve_id,
      frais_id: etat.nouveauPaiement.frais_id,
      montant: etat.nouveauPaiement.montant,
      date_paiement: etat.nouveauPaiement.date_paiement,
      mode_paiement: etat.nouveauPaiement.mode_paiement,
    }
    if (etat.nouveauPaiement.reference) payload.reference = etat.nouveauPaiement.reference
    const r = await api.post('/paiements', payload)
    toastSucces('Paiement encaissé. Reçu n° ' + (r.data?.recu_numero || ''))
    etat.paiementOuvert = false
    await Promise.all([chargerPaiements(), chargerTableau()])
  } catch (e) { toastErreur(e.message) } finally { etat.enCours = false }
}

function ouvrirDepense () {
  Object.assign(etat.nouvelleDepense, {
    categorie: 'fournitures', libelle: '', montant: 0, date_depense: today, mode_paiement: 'especes', reference: '',
  })
  etat.depenseOuverte = true
}

async function enregistrerDepense () {
  etat.enCours = true
  try {
    const payload = { ...etat.nouvelleDepense }
    if (!payload.reference) delete payload.reference
    await api.post('/depenses', payload)
    toastSucces('Dépense enregistrée.')
    etat.depenseOuverte = false
    await Promise.all([chargerDepenses(), chargerTableau()])
  } catch (e) { toastErreur(e.message) } finally { etat.enCours = false }
}

async function supprimerDepense (depense) {
  if (!confirm(`Supprimer la dépense « ${depense.libelle} » de ${fmt(depense.montant)} ?`)) return
  try {
    await api.delete('/depenses/' + depense.id)
    toastSucces('Dépense supprimée.')
    await Promise.all([chargerDepenses(), chargerTableau()])
  } catch (e) { toastErreur(e.message) }
}

async function relancerImpayes (eleveId = null) {
  if (etat.rappelEnCours) return
  const question = eleveId
    ? 'Envoyer un rappel immédiat à cette famille ?'
    : 'Envoyer un rappel immédiat à toutes les familles en retard ?'
  if (!confirm(question)) return
  etat.rappelEnCours = true
  try {
    const r = await api.post('/paiements/impayes/rappels', eleveId ? { eleve_id: eleveId } : {})
    toastSucces(r.message)
  } catch (e) { toastErreur(e.message) } finally { etat.rappelEnCours = false }
}

function telechargerRecu (id) {
  ouvrirPdfUrl(`/paiements/${id}/recu`)
}

function pageImpayesPrecedente () {
  if (etat.pageImpayes <= 1) return
  etat.pageImpayes--
  chargerImpayes()
}

function pageImpayesSuivante () {
  if (etat.pageImpayes >= (etat.metaImpayes.derniere_page ?? 1)) return
  etat.pageImpayes++
  chargerImpayes()
}

// Les listes de choix (classes, élèves, frais) servent aux fenêtres d'action
// de l'en-tête : elles n'ont pas à être rechargées à chaque changement d'écran.
let initialise = false
function initialiser () {
  if (initialise) return
  initialise = true
  chargerClasses()
  chargerEleves()
  chargerFrais()
  chargerTableau()
}

function reinitialiser () {
  initialise = false
  etat.erreur = ''
  etat.tableau = null
  etat.paiements = []
  etat.impayes = []
  etat.depenses = []
  etat.depensesResume = { total: 0, par_categorie: [] }
  etat.classes = []
  etat.eleves = []
  etat.frais = []
  etat.categories = []
  etat.modesPaiement = []
  etat.rechercheEleve = ''
  etat.filtreClasse = ''
  etat.pageImpayes = 1
  etat.chargement = true
}

export function useComptabilite () {
  return {
    etat,
    fmt, fmtCourt, jourCourt, libelleMode,
    elevesFiltres, paiementsFiltres, maxJournal, tauxRecouvrement, modesPaiementDisponibles,
    chargerTableau, chargerPaiements, chargerImpayes, chargerDepenses,
    ouvrirPaiement, choisirFrais, encaisser,
    ouvrirDepense, enregistrerDepense, supprimerDepense,
    relancerImpayes, telechargerRecu,
    pageImpayesPrecedente, pageImpayesSuivante,
    initialiser, reinitialiser,
  }
}
