<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { api, apiUpload, ouvrirPdfUrl } from '../services/api.js'
import {
  Building2, Users, School, GraduationCap, RefreshCw, Loader2,
  X, Save, History, AlertTriangle, CheckCircle2, Search,
  CreditCard, FileDown, Stamp, Signature, Phone, Mail, Plus,
} from '@lucide/vue'

const indicateurs = ref(null)
const etablissements = ref([])
const chargement = ref(true)
const erreur = ref('')
const recherche = ref('')

const messageSucces = ref('')

const pilotage = ref(null)
const enregistrement = ref(false)
const erreurPilotage = ref('')
const historique = ref([])

// Facturation des abonnements : encaissement manuel + reçu PDF.
const plans = ref([])
const paiements = ref([])
const facturation = ref(null)
const encaissement = ref(false)
const erreurFacturation = ref('')
// Un renouvellement pendant une période couverte est volontaire : il doit être
// confirmé, sinon un second clic produit un second mois sans qu'on l'ait voulu.
const renouvellementConfirme = ref(false)

// Identité visuelle de ColLyc : cachet et signature sur les reçus d'abonnement.
const identiteUrls = ref({ cachet_url: null, signature_url: null })
const envoiIdentite = ref({ cachet: false, signature: false })
const champsIdentite = {}

const MODES_PAIEMENT = [
  { value: 'especes', label: 'Espèces' },
  { value: 'mobile_money', label: 'Mobile Money' },
  { value: 'celtiis', label: 'Celtiis' },
  { value: 'virement', label: 'Virement bancaire' },
  { value: 'cheque', label: 'Chèque' },
  { value: 'autre', label: 'Autre' },
]

const PERIODES = [
  { value: 'mensuel', label: 'Mensuel' },
  { value: 'annuel', label: 'Annuel (−15 %)' },
]

const STATUTS = [
  { value: 'en_attente', label: 'En attente de validation' },
  { value: 'actif', label: 'Actif' },
  { value: 'bloque', label: 'Bloqué (paiement)' },
  { value: 'suspendu', label: 'Suspendu' },
]

const PLANS = [
  { value: 'decouverte', label: 'Découverte', plafond: 60 },
  { value: 'standard', label: 'Standard', plafond: 150 },
  { value: 'pro', label: 'Pro', plafond: 400 },
  { value: 'premium', label: 'Premium', plafond: 1000 },
  { value: 'sur_mesure', label: 'Sur mesure', plafond: null },
]

// Mêmes transitions que StatutEtablissement côté API : on ne propose que des
// passages acceptés, mais le serveur reste seul juge et peut encore refuser.
const TRANSITIONS = {
  en_attente: ['actif', 'bloque', 'suspendu'],
  actif: ['bloque', 'suspendu'],
  bloque: ['actif', 'suspendu'],
  suspendu: ['actif', 'bloque'],
}

const COULEURS_STATUT = {
  en_attente: 'bg-amber-100 text-amber-700 dark:bg-amber-500/10 dark:text-amber-400',
  actif: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-400',
  bloque: 'bg-red-100 text-red-700 dark:bg-red-500/10 dark:text-red-400',
  suspendu: 'bg-slate-200 text-slate-700 dark:bg-slate-700/50 dark:text-slate-300',
}

function libelleStatut (value) {
  return STATUTS.find((s) => s.value === value)?.label ?? value
}

function libellePlan (value) {
  return PLANS.find((p) => p.value === value)?.label ?? value
}

const COULEURS_PLAN = {
  decouverte: '#94a3b8',
  standard: '#3b82f6',
  pro: '#8b5cf6',
  premium: '#f59e0b',
  sur_mesure: '#10b981',
}

const COULEURS_STATUT_HEX = {
  en_attente: '#f59e0b',
  actif: '#10b981',
  bloque: '#ef4444',
  suspendu: '#64748b',
}

const nomParEtablissement = computed(() => Object.fromEntries(
  etablissements.value.map((e) => [e.id, e.nom]),
))

// Courbe de croissance : le parc cumulé (aire) et les arrivées du mois
// (barres). Les deux séries disent deux choses différentes et ne doivent pas
// être additionnées à l'œil.
const croissanceOptions = computed(() => ({
  chart: { type: 'area', toolbar: { show: false }, fontFamily: 'Inter, sans-serif', stacked: false },
  stroke: { curve: 'smooth', width: 3 },
  colors: ['#10b981', '#6366f1'],
  fill: { type: 'gradient', gradient: { shadeIntensity: 1, opacityFrom: 0.35, opacityTo: 0.02 } },
  xaxis: {
    categories: (indicateurs.value?.croissance ?? []).map((c) => c.libelle),
    labels: { style: { colors: '#94a3b8', fontSize: '11px' } },
  },
  yaxis: { labels: { style: { colors: '#94a3b8', fontSize: '11px' } }, min: 0 },
  legend: { position: 'top', fontSize: '12px' },
  grid: { borderColor: '#f1f5f9', strokeDashArray: 4 },
  dataLabels: { enabled: false },
  tooltip: { theme: 'light' },
}))

const croissanceSeries = computed(() => {
  const serie = indicateurs.value?.croissance ?? []
  return [
    { name: 'Parc cumulé', data: serie.map((c) => c.total) },
    { name: 'Nouveaux', data: serie.map((c) => c.nouveaux) },
  ]
})

const planOptions = computed(() => ({
  chart: { type: 'donut', fontFamily: 'Inter, sans-serif' },
  labels: (indicateurs.value?.repartition_plan ?? []).map((p) => p.libelle),
  colors: (indicateurs.value?.repartition_plan ?? []).map((p) => COULEURS_PLAN[p.plan] ?? '#94a3b8'),
  legend: { position: 'bottom', fontSize: '12px' },
  plotOptions: { pie: { donut: { size: '65%', labels: { show: true, total: { show: true, label: 'Écoles', color: '#64748b', fontSize: '12px' } } } } },
  dataLabels: { enabled: false },
  stroke: { width: 0 },
}))

const planSeries = computed(() => (indicateurs.value?.repartition_plan ?? []).map((p) => p.etablissements))

const statutOptions = computed(() => ({
  chart: { type: 'donut', fontFamily: 'Inter, sans-serif' },
  labels: (indicateurs.value?.repartition_statut ?? []).map((s) => s.libelle),
  colors: (indicateurs.value?.repartition_statut ?? []).map((s) => COULEURS_STATUT_HEX[s.statut] ?? '#94a3b8'),
  legend: { position: 'bottom', fontSize: '12px' },
  plotOptions: { pie: { donut: { size: '65%', labels: { show: true, total: { show: true, label: 'Écoles', color: '#64748b', fontSize: '12px' } } } } },
  dataLabels: { enabled: false },
  stroke: { width: 0 },
}))

const statutSeries = computed(() => (indicateurs.value?.repartition_statut ?? []).map((s) => s.etablissements))

const topElevesOptions = computed(() => ({
  chart: { type: 'bar', toolbar: { show: false }, fontFamily: 'Inter, sans-serif' },
  colors: ['#10b981'],
  plotOptions: { bar: { horizontal: true, borderRadius: 6, barHeight: '60%' } },
  xaxis: {
    categories: (indicateurs.value?.base_facturation ?? []).map(
      (b) => nomParEtablissement.value[b.etablissement_id] ?? `École #${b.etablissement_id}`,
    ),
    labels: { style: { colors: '#94a3b8', fontSize: '11px' } },
  },
  grid: { borderColor: '#f1f5f9', strokeDashArray: 4 },
  dataLabels: { enabled: false },
  legend: { show: false },
  tooltip: { theme: 'light' },
}))

const topElevesSeries = computed(() => [{
  name: 'Élèves actifs',
  data: (indicateurs.value?.base_facturation ?? []).map((b) => b.eleves_actifs),
}])

function formaterFcfa (valeur) {
  if (valeur == null) return '—'
  return new Intl.NumberFormat('fr-FR').format(valeur) + ' F'
}

function prixPlan (planValue, periode) {
  const offre = plans.value.find((p) => p.value === planValue)
  if (!offre) return null
  return periode === 'annuel' ? offre.prix_annuel_fcfa : offre.prix_mensuel_fcfa
}

// Montant conseillé selon le plan et la période. L'administrateur peut le
// corriger pour honorer un tarif négocié : le champ montant reste éditable.
const montantSuggere = computed(() => {
  if (!facturation.value) return null
  return prixPlan(facturation.value.plan, facturation.value.periode)
})

// Ce que le plan facturé autorise comme effectif. L'afficher avant
// l'encaissement et non après : l'acheteur doit savoir ce qu'il achète.
const plafondFacturation = computed(() => {
  const plan = PLANS.find((p) => p.value === facturation.value?.plan)
  return plan?.plafond ?? null
})

function isoDate (date) {
  return date.toISOString().slice(0, 10)
}

function ajouterJours (iso, jours) {
  const [y, m, d] = iso.split('-').map(Number)
  return isoDate(new Date(Date.UTC(y, m - 1, d + jours)))
}

// Ajoute des mois en gardant le quantième quand le mois cible est plus court
// (le 31 janvier + 1 mois donne le 28/29 février, pas le 3 mars).
function ajouterMois (iso, mois) {
  const [y, m, d] = iso.split('-').map(Number)
  const cible = new Date(Date.UTC(y, m - 1 + mois, 1))
  const dernierJour = new Date(Date.UTC(cible.getUTCFullYear(), cible.getUTCMonth() + 1, 0)).getUTCDate()
  cible.setUTCDate(Math.min(d, dernierJour))
  return isoDate(cible)
}

// Une école déjà couverte n'est pas bloquée : on renouvelle, mais on le dit.
// Ce calcul reproduit celui de l'API (couverture future → la période suivante
// commence le lendemain) pour annoncer la date réelle avant l'envoi.
const couvertureEnCours = computed(() => {
  const couverture = pilotage.value?.etablissement?.abonnement_jusqua
  if (!couverture) return null
  return couverture > isoDate(new Date()) ? couverture : null
})

// Aperçu de la période que couvrira l'encaissement, calculé comme l'API :
// un renouvellement repart du lendemain d'une couverture encore valable, sinon
// de la date de paiement. Évite de découvrir la période après coup.
const periodePrevue = computed(() => {
  if (!facturation.value || !pilotage.value) return null
  const mois = facturation.value.periode === 'annuel' ? 12 : 1
  const aujourdhui = isoDate(new Date())
  const couverture = pilotage.value.etablissement.abonnement_jusqua
  const debut = (couverture && couverture > aujourdhui)
    ? ajouterJours(couverture, 1)
    : (facturation.value.date_paiement || aujourdhui)
  const fin = ajouterJours(ajouterMois(debut, mois), -1)
  return { debut, fin }
})

// Pour un plan au tarif catalogue, le montant affiché suit le plan et la
// période ; il n'est pas éditable. Seul le sur-mesure ouvre la saisie.
watch(
  () => [facturation.value?.plan, facturation.value?.periode],
  () => {
    if (!facturation.value) return
    facturation.value.montant_fcfa = montantSuggere.value ?? ''
  },
)


function libelleType (value) {
  if (value === 'public') return 'Public'
  if (value === 'prive') return 'Privé'
  return '—'
}

const etablissementsFiltres = computed(() => {
  const terme = recherche.value.trim().toLowerCase()
  if (!terme) return etablissements.value

  return etablissements.value.filter((e) =>
    [e.nom, e.code, e.ville, libelleType(e.type)].some((v) => (v ?? '').toLowerCase().includes(terme)),
  )
})

const statutsDisponibles = computed(() => {
  if (!pilotage.value) return []
  const actuel = pilotage.value.etablissement.statut
  return STATUTS.filter((s) => s.value === actuel || (TRANSITIONS[actuel] ?? []).includes(s.value))
})

async function charger () {
  chargement.value = true
  erreur.value = ''
  try {
    const [ind, etabs, grille, ident] = await Promise.all([
      api.get('/plateforme/indicateurs'),
      api.get('/plateforme/etablissements'),
      api.get('/plateforme/plans'),
      api.get('/plateforme/identite'),
    ])
    indicateurs.value = ind.data
    etablissements.value = etabs.data ?? []
    plans.value = grille.data ?? []
    identiteUrls.value = ident.data ?? { cachet_url: null, signature_url: null }
  } catch (e) {
    erreur.value = e.message
  } finally {
    chargement.value = false
  }
}

// Création manuelle d'une école par l'administration ColLyc.
// Ouverte au téléphone pour un client convaincu, le mot de passe du directeur
// est posé comme provisoire (changement à la première connexion).
const creationEcole = ref(false)
const enregistrementEcole = ref(false)
const erreurEcole = ref('')
const ecoleForm = reactive({
  nom: '', type: 'prive', ville: '', adresse: '', telephone: '',
  directeur_nom: '', directeur_email: '', directeur_telephone: '',
  password: '', password_confirmation: '',
})

function ouvrirCreationEcole () {
  Object.assign(ecoleForm, {
    nom: '', type: 'prive', ville: '', adresse: '', telephone: '',
    directeur_nom: '', directeur_email: '', directeur_telephone: '',
    password: '', password_confirmation: '',
  })
  erreurEcole.value = ''
  creationEcole.value = true
}

async function creerEcole () {
  if (ecoleForm.password.length < 8) {
    erreurEcole.value = 'Le mot de passe doit contenir au moins 8 caractères.'
    return
  }
  if (ecoleForm.password !== ecoleForm.password_confirmation) {
    erreurEcole.value = 'Les deux mots de passe ne correspondent pas.'
    return
  }
  enregistrementEcole.value = true
  erreurEcole.value = ''
  try {
    const reponse = await api.post('/plateforme/etablissements', { ...ecoleForm })
    messageSucces.value = reponse.message ?? 'École créée.'
    creationEcole.value = false
    await charger()
  } catch (e) {
    erreurEcole.value = e.message
  } finally {
    enregistrementEcole.value = false
  }
}

// Cachet et signature de ColLyc : même mécanique que l'identité d'une école,
// à ceci près que l'objet est global à la plateforme.
const imagesIdentite = computed(() => [
  { type: 'cachet', titre: 'Cachet ColLyc', icone: Stamp, url: identiteUrls.value.cachet_url, envoi: envoiIdentite.value.cachet, ajout: 'Ajouter un cachet', remplacement: 'Remplacer le cachet' },
  { type: 'signature', titre: 'Signature ColLyc', icone: Signature, url: identiteUrls.value.signature_url, envoi: envoiIdentite.value.signature, ajout: 'Ajouter une signature', remplacement: 'Remplacer la signature' },
])

async function deposerIdentite (evenement, type) {
  const fichier = evenement.target.files?.[0]
  if (!fichier) return

  envoiIdentite.value[type] = true
  try {
    const fd = new FormData()
    fd.append(type, fichier)
    const { data, message } = await apiUpload(`/plateforme/identite/${type}`, fd)
    identiteUrls.value = data
    messageSucces.value = message ?? 'Identité ColLyc mise à jour.'
  } catch (e) {
    erreur.value = e.message
  } finally {
    envoiIdentite.value[type] = false
    if (champsIdentite[type]) champsIdentite[type].value = ''
  }
}

async function ouvrirPilotage (etablissement) {
  erreurPilotage.value = ''
  erreurFacturation.value = ''
  renouvellementConfirme.value = false
  historique.value = []
  paiements.value = []
  facturation.value = {
    periode: 'mensuel',
    plan: etablissement.plan,
    montant_fcfa: '',
    mode_paiement: 'especes',
    note: '',
    date_paiement: new Date().toISOString().slice(0, 10),
  }
  pilotage.value = {
    etablissement,
    statut: etablissement.statut,
    plan: etablissement.plan,
    essai_jusqua: etablissement.essai_jusqua ?? '',
    motif: '',
  }
  await chargerDetail(etablissement.id)
}

// La fiche détaillée porte l'historique d'encaissement, absent de la liste
// agrégée : on la charge à l'ouverture pour ne pas alourdir le tableau. Elle
// porte aussi le contact de l'école — refusé à la liste, qui resterait sinon un
// annuaire inter-collèges — qu'on recopie sur la fiche pour l'afficher.
async function chargerDetail (etablissementId) {
  try {
    const reponse = await api.get(`/plateforme/etablissements/${etablissementId}`)
    paiements.value = reponse.paiements ?? []
    if (reponse.data && pilotage.value) {
      pilotage.value.etablissement.telephone = reponse.data.telephone ?? null
      pilotage.value.etablissement.email = reponse.data.email ?? null
    }
  } catch { /* silencieux : la fiche reste utilisable sans historique */ }
}

function fermerPilotage () {
  if (enregistrement.value) return
  pilotage.value = null
}

async function enregistrer () {
  if (!pilotage.value) return
  enregistrement.value = true
  erreurPilotage.value = ''

  const corps = { plan: pilotage.value.plan }
  const statutChange = pilotage.value.statut !== pilotage.value.etablissement.statut
  if (statutChange) {
    corps.statut = pilotage.value.statut
    corps.motif = pilotage.value.motif
  }
  if (pilotage.value.essai_jusqua) {
    corps.essai_jusqua = pilotage.value.essai_jusqua
  }

  try {
    const reponse = await api.patch(`/plateforme/etablissements/${pilotage.value.etablissement.id}`, corps)
    const maj = reponse.data
    const index = etablissements.value.findIndex((e) => e.id === maj.id)
    if (index !== -1) etablissements.value[index] = maj
    historique.value = reponse.historique ?? []
    pilotage.value.etablissement = maj
    pilotage.value.statut = maj.statut
    pilotage.value.plan = maj.plan
    pilotage.value.essai_jusqua = maj.essai_jusqua ?? ''
    pilotage.value.motif = ''
    messageSucces.value = `Abonnement de « ${maj.nom} » mis à jour.`
    setTimeout(() => { messageSucces.value = '' }, 4000)
    chargerIndicateurs()
  } catch (e) {
    erreurPilotage.value = e.message
  } finally {
    enregistrement.value = false
  }
}

async function chargerIndicateurs () {
  try {
    const ind = await api.get('/plateforme/indicateurs')
    indicateurs.value = ind.data
  } catch { /* silencieux */ }
}

async function enregistrerPaiement () {
  if (!pilotage.value || !facturation.value) return
  if (couvertureEnCours.value && !renouvellementConfirme.value) return
  encaissement.value = true
  erreurFacturation.value = ''

  const corps = {
    periode: facturation.value.periode,
    plan: facturation.value.plan,
    mode_paiement: facturation.value.mode_paiement,
  }
  if (facturation.value.date_paiement) corps.date_paiement = facturation.value.date_paiement
  // Un plan au tarif catalogue est facturé au prix de la grille : le montant
  // est calculé par l'API. Seul le sur-mesure envoie un montant saisi.
  if (montantSuggere.value == null && facturation.value.montant_fcfa !== '' && facturation.value.montant_fcfa != null) {
    corps.montant_fcfa = Number(facturation.value.montant_fcfa)
  }
  if (facturation.value.note) corps.note = facturation.value.note

  try {
    const reponse = await api.post(`/plateforme/etablissements/${pilotage.value.etablissement.id}/paiements`, corps)
    paiements.value = reponse.paiements ?? []
    historique.value = reponse.historique ?? []
    messageSucces.value = reponse.message ?? 'Paiement enregistré.'
    setTimeout(() => { messageSucces.value = '' }, 5000)

    // La liste agrégée porte le statut, le plan et la fin d'abonnement : on la
    // relit pour que le tableau et la fiche restent d'accord avec l'encaissement.
    const liste = await api.get('/plateforme/etablissements')
    etablissements.value = liste.data ?? []
    const maj = etablissements.value.find((e) => e.id === pilotage.value.etablissement.id)
    if (maj) {
      pilotage.value.etablissement = maj
      pilotage.value.statut = maj.statut
      pilotage.value.plan = maj.plan
      pilotage.value.essai_jusqua = maj.essai_jusqua ?? ''
    }
    facturation.value.montant_fcfa = ''
    facturation.value.note = ''
    renouvellementConfirme.value = false
    chargerIndicateurs()
  } catch (e) {
    erreurFacturation.value = e.message
  } finally {
    encaissement.value = false
  }
}

async function telechargerRecu (paiementId) {
  try {
    await ouvrirPdfUrl(`/plateforme/paiements/${paiementId}/recu`)
  } catch (e) {
    erreurFacturation.value = e.message
  }
}

onMounted(charger)
</script>

<template>
  <div class="space-y-6">
    <!-- En-tête -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
      <div>
        <h1 class="text-2xl font-black tracking-tight text-slate-900 dark:text-white">Console plateforme</h1>
        <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">
          Vue agrégée de la flotte ColLyc. Aucune donnée nominative : uniquement des compteurs par établissement.
        </p>
      </div>
      <button
        class="inline-flex items-center justify-center gap-2 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-4 py-2.5 text-sm font-bold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors disabled:opacity-60"
        :disabled="chargement"
        @click="charger"
      >
        <RefreshCw class="w-4 h-4" :class="chargement && 'animate-spin'" />
        Rafraîchir
      </button>
    </div>

    <div v-if="messageSucces" class="flex items-center gap-3 rounded-2xl border border-emerald-200 dark:border-emerald-500/30 bg-emerald-50 dark:bg-emerald-500/10 px-4 py-3">
      <CheckCircle2 class="w-5 h-5 text-emerald-600 dark:text-emerald-400" />
      <p class="text-sm font-bold text-emerald-800 dark:text-emerald-300">{{ messageSucces }}</p>
    </div>

    <div v-if="erreur" class="flex items-center gap-3 rounded-2xl border border-red-200 dark:border-red-500/30 bg-red-50 dark:bg-red-500/10 px-4 py-3">
      <AlertTriangle class="w-5 h-5 text-red-600 dark:text-red-400" />
      <p class="text-sm font-bold text-red-800 dark:text-red-300">{{ erreur }}</p>
    </div>

    <!-- Indicateurs -->
    <div v-if="indicateurs" class="grid grid-cols-2 lg:grid-cols-4 gap-4">
      <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
        <div class="flex items-center gap-3">
          <span class="w-10 h-10 rounded-xl bg-emerald-100 dark:bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 flex items-center justify-center">
            <Building2 class="w-5 h-5" />
          </span>
          <div>
            <div class="text-2xl font-black text-slate-900 dark:text-white leading-none">{{ indicateurs.etablissements }}</div>
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mt-1">Établissements</div>
          </div>
        </div>
      </div>
      <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
        <div class="flex items-center gap-3">
          <span class="w-10 h-10 rounded-xl bg-blue-100 dark:bg-blue-500/10 text-blue-600 dark:text-blue-400 flex items-center justify-center">
            <Users class="w-5 h-5" />
          </span>
          <div>
            <div class="text-2xl font-black text-slate-900 dark:text-white leading-none">{{ indicateurs.eleves_actifs }}</div>
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mt-1">Élèves actifs</div>
          </div>
        </div>
      </div>
      <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
        <div class="flex items-center gap-3">
          <span class="w-10 h-10 rounded-xl bg-violet-100 dark:bg-violet-500/10 text-violet-600 dark:text-violet-400 flex items-center justify-center">
            <School class="w-5 h-5" />
          </span>
          <div>
            <div class="text-2xl font-black text-slate-900 dark:text-white leading-none">{{ indicateurs.classes }}</div>
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mt-1">Classes</div>
          </div>
        </div>
      </div>
      <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
        <div class="flex items-center gap-3">
          <span class="w-10 h-10 rounded-xl bg-amber-100 dark:bg-amber-500/10 text-amber-600 dark:text-amber-400 flex items-center justify-center">
            <GraduationCap class="w-5 h-5" />
          </span>
          <div>
            <div class="text-2xl font-black text-slate-900 dark:text-white leading-none">{{ indicateurs.enseignants }}</div>
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mt-1">Enseignants</div>
          </div>
        </div>
      </div>
    </div>

    <!-- Graphiques de la flotte -->
    <div v-if="indicateurs" class="grid grid-cols-1 lg:grid-cols-3 gap-5">
      <div class="lg:col-span-2 rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
        <div class="flex items-center justify-between mb-3">
          <div>
            <h2 class="font-black text-slate-900 dark:text-white">Croissance de la flotte</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Écoles arrivées et parc cumulé sur 12 mois</p>
          </div>
          <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">MRR estimé : {{ formaterFcfa(indicateurs.mrr_fcfa) }}</span>
        </div>
        <apexchart type="area" height="260" :options="croissanceOptions" :series="croissanceSeries" />
      </div>

      <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
        <h2 class="font-black text-slate-900 dark:text-white">Répartition par plan</h2>
        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 mb-2">Abonnements souscrits</p>
        <apexchart type="donut" height="260" :options="planOptions" :series="planSeries" />
      </div>
    </div>

    <div v-if="indicateurs" class="grid grid-cols-1 lg:grid-cols-3 gap-5">
      <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
        <h2 class="font-black text-slate-900 dark:text-white">Répartition par statut</h2>
        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 mb-2">Santé des abonnements</p>
        <apexchart type="donut" height="260" :options="statutOptions" :series="statutSeries" />
      </div>

      <div class="lg:col-span-2 rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
        <h2 class="font-black text-slate-900 dark:text-white">Top 10 — base de facturation</h2>
        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 mb-2">Écoles classées par élèves actifs</p>
        <apexchart type="bar" height="260" :options="topElevesOptions" :series="topElevesSeries" />
      </div>
    </div>

    <!-- Tableau -->
    <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 overflow-hidden">
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 px-5 py-4 border-b border-slate-100 dark:border-slate-800">
        <h2 class="font-black text-slate-900 dark:text-white">Établissements</h2>
        <div class="flex items-center gap-2">
          <div class="relative">
            <Search class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
            <input
              v-model="recherche"
              type="text"
              placeholder="Nom, code, ville…"
              class="w-full sm:w-64 pl-9 pr-3 py-2 rounded-xl bg-slate-100 dark:bg-slate-800 border border-transparent focus:border-emerald-400/40 text-sm transition-colors"
            >
          </div>
          <button
            class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 px-3 py-2 text-sm font-bold text-white transition-colors"
            @click="ouvrirCreationEcole"
          >
            <Plus class="w-4 h-4" /> Créer une école
          </button>
        </div>
      </div>

      <div v-if="chargement" class="flex items-center justify-center gap-3 py-16 text-slate-400">
        <Loader2 class="w-5 h-5 animate-spin" />
        <span class="text-sm font-bold">Chargement de la flotte…</span>
      </div>

      <div v-else-if="etablissementsFiltres.length === 0" class="flex flex-col items-center gap-2 py-16">
        <Building2 class="w-8 h-8 text-slate-300 dark:text-slate-600" />
        <p class="text-sm font-bold text-slate-500 dark:text-slate-400">Aucun établissement</p>
      </div>

      <div v-else class="overflow-x-auto">
        <table class="w-full text-sm">
          <thead>
            <tr class="text-left text-[11px] font-bold uppercase tracking-wider text-slate-400 border-b border-slate-100 dark:border-slate-800">
              <th class="px-5 py-3">Établissement</th>
              <th class="px-3 py-3">Type</th>
              <th class="px-3 py-3">Année active</th>
              <th class="px-3 py-3 text-right">Élèves</th>
              <th class="px-3 py-3 text-right">Classes</th>
              <th class="px-3 py-3 text-right">Profs</th>
              <th class="px-3 py-3">Statut</th>
              <th class="px-3 py-3">Plan</th>
              <th class="px-5 py-3 text-right">Action</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="e in etablissementsFiltres"
              :key="e.id"
              class="border-b border-slate-50 dark:border-slate-800/60 last:border-0 hover:bg-slate-50/70 dark:hover:bg-slate-800/30 transition-colors"
            >
              <td class="px-5 py-3">
                <div class="font-bold text-slate-800 dark:text-slate-200">{{ e.nom }}</div>
                <div class="text-[11px] text-slate-400 font-mono">{{ e.code }}<span v-if="e.ville"> · {{ e.ville }}</span></div>
              </td>
              <td class="px-3 py-3 text-slate-600 dark:text-slate-300">{{ libelleType(e.type) }}</td>
              <td class="px-3 py-3 text-slate-600 dark:text-slate-300">{{ e.annee_active ?? '—' }}</td>
              <td class="px-3 py-3 text-right font-bold text-slate-800 dark:text-slate-200">{{ e.eleves_actifs }}</td>
              <td class="px-3 py-3 text-right text-slate-600 dark:text-slate-300">{{ e.classes }}</td>
              <td class="px-3 py-3 text-right text-slate-600 dark:text-slate-300">{{ e.enseignants }}</td>
              <td class="px-3 py-3">
                <span class="inline-flex rounded-full px-2.5 py-1 text-[11px] font-bold" :class="COULEURS_STATUT[e.statut]">
                  {{ e.statut_libelle }}
                </span>
              </td>
              <td class="px-3 py-3 text-slate-600 dark:text-slate-300">{{ e.plan_libelle }}</td>
              <td class="px-5 py-3 text-right">
                <button
                  class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 dark:border-slate-700 px-3 py-1.5 text-xs font-bold text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors"
                  @click="ouvrirPilotage(e)"
                >
                  Piloter
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Modale de création d'école -->
    <div v-if="creationEcole" class="fixed inset-0 z-50 flex items-center justify-center p-4">
      <div class="absolute inset-0 bg-slate-950/50 backdrop-blur-sm" @click="!enregistrementEcole && (creationEcole = false)"></div>
      <div class="relative w-full max-w-lg max-h-[90vh] overflow-y-auto rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 shadow-2xl">
        <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100 dark:border-slate-800">
          <div>
            <h3 class="font-black text-slate-900 dark:text-white">Créer une école</h3>
            <p class="text-xs text-slate-400 mt-0.5">Ouverture manuelle d'un établissement, comme sur la vitrine mais depuis ici.</p>
          </div>
          <button class="p-2 rounded-lg text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800" :disabled="enregistrementEcole" @click="creationEcole = false"><X class="w-5 h-5" /></button>
        </div>

        <div class="px-6 py-5 space-y-4">
          <div v-if="erreurEcole" class="rounded-xl border border-red-200 dark:border-red-500/30 bg-red-50 dark:bg-red-500/10 px-3 py-2">
            <p class="text-xs font-bold text-red-700 dark:text-red-300">{{ erreurEcole }}</p>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <label class="block sm:col-span-2">
              <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Nom de l'établissement</span>
              <input v-model="ecoleForm.nom" type="text" class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40" />
            </label>
            <label class="block">
              <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Type</span>
              <select v-model="ecoleForm.type" class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40">
                <option value="public">Public</option>
                <option value="prive">Privé</option>
              </select>
            </label>
            <label class="block">
              <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Ville</span>
              <input v-model="ecoleForm.ville" type="text" class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40" />
            </label>
            <label class="block">
              <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Adresse</span>
              <input v-model="ecoleForm.adresse" type="text" class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40" />
            </label>
            <label class="block">
              <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Téléphone</span>
              <input v-model="ecoleForm.telephone" type="text" class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40" />
            </label>
          </div>

          <div class="rounded-xl bg-slate-50 dark:bg-slate-800/60 p-4 space-y-4">
            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Directeur (le mot de passe sera provisoire)</p>
            <label class="block">
              <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Nom complet</span>
              <input v-model="ecoleForm.directeur_nom" type="text" class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40" />
            </label>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Adresse e-mail</span>
                <input v-model="ecoleForm.directeur_email" type="email" class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40" />
              </label>
              <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Téléphone</span>
                <input v-model="ecoleForm.directeur_telephone" type="text" class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40" />
              </label>
              <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Mot de passe provisoire</span>
                <input v-model="ecoleForm.password" type="password" class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40" />
              </label>
              <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Confirmation</span>
                <input v-model="ecoleForm.password_confirmation" type="password" class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40" />
              </label>
            </div>
          </div>
        </div>

        <div class="flex justify-end gap-2 px-6 py-4 border-t border-slate-100 dark:border-slate-800">
          <button class="rounded-xl px-4 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800" :disabled="enregistrementEcole" @click="creationEcole = false">Annuler</button>
          <button class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white disabled:opacity-60" :disabled="enregistrementEcole" @click="creerEcole">
            <Loader2 v-if="enregistrementEcole" class="w-4 h-4 animate-spin" /><Plus v-else class="w-4 h-4" /> Créer
          </button>
        </div>
      </div>
    </div>

    <!-- Modale de pilotage -->
    <div v-if="pilotage" class="fixed inset-0 z-50 flex items-center justify-center p-4">
      <div class="absolute inset-0 bg-slate-950/50 backdrop-blur-sm" @click="fermerPilotage"></div>
      <div class="relative w-full max-w-lg max-h-[90vh] overflow-y-auto rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 shadow-2xl">
        <div class="flex items-start justify-between gap-4 px-6 py-4 border-b border-slate-100 dark:border-slate-800">
          <div>
            <h3 class="font-black text-slate-900 dark:text-white">{{ pilotage.etablissement.nom }}</h3>
            <p class="text-xs text-slate-400 font-mono mt-0.5">{{ pilotage.etablissement.code }}</p>
            <div
              v-if="pilotage.etablissement.telephone || pilotage.etablissement.email"
              class="flex flex-wrap items-center gap-x-4 gap-y-1 mt-2 text-xs font-semibold text-slate-500 dark:text-slate-300"
            >
              <a
                v-if="pilotage.etablissement.telephone"
                :href="'tel:' + pilotage.etablissement.telephone"
                class="inline-flex items-center gap-1.5 hover:text-emerald-600 dark:hover:text-emerald-400 transition-colors"
              >
                <Phone class="w-3.5 h-3.5 text-emerald-500" />
                {{ pilotage.etablissement.telephone }}
              </a>
              <a
                v-if="pilotage.etablissement.email"
                :href="'mailto:' + pilotage.etablissement.email"
                class="inline-flex items-center gap-1.5 hover:text-emerald-600 dark:hover:text-emerald-400 transition-colors"
              >
                <Mail class="w-3.5 h-3.5 text-emerald-500" />
                {{ pilotage.etablissement.email }}
              </a>
            </div>
          </div>
          <button class="p-2 rounded-lg text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800" @click="fermerPilotage">
            <X class="w-5 h-5" />
          </button>
        </div>

        <div class="px-6 py-5 space-y-4">
          <div class="grid grid-cols-3 gap-3 text-center">
            <div class="rounded-xl bg-slate-50 dark:bg-slate-800/60 p-3">
              <div class="text-lg font-black text-slate-800 dark:text-slate-200">{{ pilotage.etablissement.eleves_actifs }}</div>
              <div class="text-[10px] font-bold uppercase tracking-wide text-slate-400">Élèves</div>
            </div>
            <div class="rounded-xl bg-slate-50 dark:bg-slate-800/60 p-3">
              <div class="text-lg font-black text-slate-800 dark:text-slate-200">{{ pilotage.etablissement.classes }}</div>
              <div class="text-[10px] font-bold uppercase tracking-wide text-slate-400">Classes</div>
            </div>
            <div class="rounded-xl bg-slate-50 dark:bg-slate-800/60 p-3">
              <div class="text-lg font-black text-slate-800 dark:text-slate-200">{{ pilotage.etablissement.enseignants }}</div>
              <div class="text-[10px] font-bold uppercase tracking-wide text-slate-400">Profs</div>
            </div>
          </div>

          <div class="flex items-center justify-between rounded-xl bg-slate-50 dark:bg-slate-800/60 px-3 py-2 text-xs">
            <span class="font-bold uppercase tracking-wider text-slate-400">Couverture abonnement</span>
            <span class="font-bold text-slate-700 dark:text-slate-200">
              {{ pilotage.etablissement.abonnement_jusqua ? "jusqu'au " + pilotage.etablissement.abonnement_jusqua : 'aucune période payée' }}
            </span>
          </div>

          <div>
            <label class="block text-xs font-bold uppercase tracking-wider text-slate-400 mb-1.5">Statut d'abonnement</label>
            <select
              v-model="pilotage.statut"
              class="w-full px-3 py-2.5 rounded-xl bg-slate-100 dark:bg-slate-800 border border-transparent focus:border-emerald-400/40 text-sm font-medium"
            >
              <option v-for="s in statutsDisponibles" :key="s.value" :value="s.value">{{ s.label }}</option>
            </select>
          </div>

          <div>
            <label class="block text-xs font-bold uppercase tracking-wider text-slate-400 mb-1.5">Plan</label>
            <select
              v-model="pilotage.plan"
              class="w-full px-3 py-2.5 rounded-xl bg-slate-100 dark:bg-slate-800 border border-transparent focus:border-emerald-400/40 text-sm font-medium"
            >
              <option v-for="p in PLANS" :key="p.value" :value="p.value">
                {{ p.label }}<span v-if="p.plafond"> — {{ p.plafond }} élèves</span><span v-else> — sans plafond</span>
              </option>
            </select>
          </div>

          <div>
            <label class="block text-xs font-bold uppercase tracking-wider text-slate-400 mb-1.5">Fin d'essai (facultatif)</label>
            <input
              v-model="pilotage.essai_jusqua"
              type="date"
              class="w-full px-3 py-2.5 rounded-xl bg-slate-100 dark:bg-slate-800 border border-transparent focus:border-emerald-400/40 text-sm font-medium"
            >
          </div>

          <div v-if="pilotage.statut !== pilotage.etablissement.statut">
            <label class="block text-xs font-bold uppercase tracking-wider text-slate-400 mb-1.5">
              Motif du changement de statut <span class="text-red-500">*</span>
            </label>
            <textarea
              v-model="pilotage.motif"
              rows="2"
              maxlength="500"
              placeholder="Ex : impayé depuis 2 mois, régularisation en cours…"
              class="w-full px-3 py-2.5 rounded-xl bg-slate-100 dark:bg-slate-800 border border-transparent focus:border-emerald-400/40 text-sm resize-none"
            ></textarea>
          </div>

          <div v-if="erreurPilotage" class="flex items-start gap-2 rounded-xl bg-red-50 dark:bg-red-500/10 border border-red-200 dark:border-red-500/30 px-3 py-2.5">
            <AlertTriangle class="w-4 h-4 text-red-600 dark:text-red-400 mt-0.5 shrink-0" />
            <p class="text-xs font-medium text-red-700 dark:text-red-300">{{ erreurPilotage }}</p>
          </div>

          <button
            class="w-full inline-flex items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-emerald-600 to-teal-600 px-4 py-3 text-sm font-black text-white shadow-lg shadow-emerald-600/30 hover:from-emerald-500 hover:to-teal-500 transition-all disabled:opacity-60 disabled:cursor-not-allowed"
            :disabled="enregistrement || (pilotage.statut !== pilotage.etablissement.statut && !pilotage.motif.trim())"
            @click="enregistrer"
          >
            <Loader2 v-if="enregistrement" class="w-4 h-4 animate-spin" />
            <Save v-else class="w-4 h-4" />
            Enregistrer
          </button>

          <!-- Facturation d'abonnement : encaissement manuel + reçu -->
          <div class="pt-4 border-t border-slate-100 dark:border-slate-800">
            <div class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-slate-400 mb-3">
              <CreditCard class="w-3.5 h-3.5" /> Facturer un abonnement
            </div>

            <div class="grid grid-cols-2 gap-3">
              <div>
                <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-1">Plan facturé</label>
                <select
                  v-model="facturation.plan"
                  class="w-full px-3 py-2 rounded-xl bg-slate-100 dark:bg-slate-800 border border-transparent focus:border-emerald-400/40 text-sm font-medium"
                >
                  <option v-for="p in PLANS" :key="p.value" :value="p.value">{{ p.label }}<span v-if="p.plafond"> — {{ p.plafond }} élèves</span><span v-else> — sans plafond</span></option>
                </select>
              </div>
              <div>
                <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-1">Période</label>
                <select
                  v-model="facturation.periode"
                  class="w-full px-3 py-2 rounded-xl bg-slate-100 dark:bg-slate-800 border border-transparent focus:border-emerald-400/40 text-sm font-medium"
                >
                  <option v-for="p in PERIODES" :key="p.value" :value="p.value">{{ p.label }}</option>
                </select>
              </div>
            </div>

            <div class="grid grid-cols-2 gap-3 mt-3">
              <div>
                <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-1">Montant (FCFA)</label>
                <input
                  v-if="montantSuggere == null"
                  v-model="facturation.montant_fcfa"
                  type="number"
                  min="0"
                  placeholder="Saisir le montant négocié"
                  class="w-full px-3 py-2 rounded-xl bg-slate-100 dark:bg-slate-800 border border-transparent focus:border-emerald-400/40 text-sm font-medium"
                >
                <div
                  v-else
                  class="w-full px-3 py-2 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-100 dark:border-slate-800 text-sm font-black text-slate-700 dark:text-slate-200"
                >
                  {{ formaterFcfa(montantSuggere) }}
                </div>
              </div>
              <div>
                <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-1">Mode de paiement</label>
                <select
                  v-model="facturation.mode_paiement"
                  class="w-full px-3 py-2 rounded-xl bg-slate-100 dark:bg-slate-800 border border-transparent focus:border-emerald-400/40 text-sm font-medium"
                >
                  <option v-for="m in MODES_PAIEMENT" :key="m.value" :value="m.value">{{ m.label }}</option>
                </select>
              </div>
            </div>

            <!-- Ce que le plan ouvre comme effectif, dit avant de payer -->
            <p
              v-if="facturation.plan"
              class="mt-3 text-xs font-bold text-slate-500 dark:text-slate-400"
            >
              <template v-if="plafondFacturation">Jusqu'à {{ plafondFacturation }} élèves actifs avec le plan {{ libellePlan(facturation.plan) }}.</template>
              <template v-else>Plan {{ libellePlan(facturation.plan) }} : effectif sans plafond.</template>
            </p>

            <!-- Aperçu calculé comme l'API : date de début et date de fin -->
            <div
              v-if="periodePrevue"
              class="flex items-center justify-between rounded-xl bg-blue-50 dark:bg-blue-500/10 border border-blue-100 dark:border-blue-500/20 px-3 py-2 mt-3 text-xs"
            >
              <span class="font-bold uppercase tracking-wider text-blue-500">Période couverte</span>
              <span class="font-bold text-blue-700 dark:text-blue-300">
                du {{ periodePrevue.debut }} au {{ periodePrevue.fin }}
              </span>
            </div>

            <div class="mt-3">
              <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-1">Date de paiement</label>
              <input
                v-model="facturation.date_paiement"
                type="date"
                class="w-full px-3 py-2 rounded-xl bg-slate-100 dark:bg-slate-800 border border-transparent focus:border-emerald-400/40 text-sm font-medium"
              >
            </div>

            <!-- Renouvellement pendant une période couverte : la période
                 suivante est calée au lendemain de l'actuelle, jamais dessus.
                 L'information et la confirmation remplacent le blocage. -->
            <div
              v-if="couvertureEnCours"
              class="rounded-xl bg-amber-50 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/30 px-3 py-2.5 mt-3"
            >
              <div class="flex items-start gap-2">
                <AlertTriangle class="w-4 h-4 text-amber-600 dark:text-amber-400 mt-0.5 shrink-0" />
                <p class="text-xs font-medium text-amber-700 dark:text-amber-300">
                  Abonnement couvert jusqu'au {{ couvertureEnCours }}. Ce nouvel encaissement ouvre la période suivante,
                  du {{ ajouterJours(couvertureEnCours, 1) }} au {{ periodePrevue?.fin }} — aucun jour n'est facturé deux fois.
                </p>
              </div>
              <label class="flex items-start gap-2 mt-2.5 text-xs font-bold text-amber-800 dark:text-amber-200 cursor-pointer">
                <input v-model="renouvellementConfirme" type="checkbox" class="mt-0.5 w-4 h-4 rounded border-amber-300 dark:border-amber-500 text-amber-600 focus:ring-amber-500/30">
                Je confirme le renouvellement de cet abonnement.
              </label>
            </div>

            <div class="mt-3">
              <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-1">Observation (facultatif)</label>
              <input
                v-model="facturation.note"
                type="text"
                maxlength="255"
                placeholder="Ex : tarif négocié pour 3 établissements"
                class="w-full px-3 py-2 rounded-xl bg-slate-100 dark:bg-slate-800 border border-transparent focus:border-emerald-400/40 text-sm font-medium"
              >
            </div>

            <div v-if="erreurFacturation" class="flex items-start gap-2 rounded-xl bg-red-50 dark:bg-red-500/10 border border-red-200 dark:border-red-500/30 px-3 py-2.5 mt-3">
              <AlertTriangle class="w-4 h-4 text-red-600 dark:text-red-400 mt-0.5 shrink-0" />
              <p class="text-xs font-medium text-red-700 dark:text-red-300">{{ erreurFacturation }}</p>
            </div>

            <button
              class="w-full mt-3 inline-flex items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-blue-600 to-indigo-600 px-4 py-2.5 text-sm font-black text-white shadow-lg shadow-blue-600/30 hover:from-blue-500 hover:to-indigo-500 transition-all disabled:opacity-60 disabled:cursor-not-allowed"
              :disabled="encaissement || (couvertureEnCours && !renouvellementConfirme)"
              @click="enregistrerPaiement"
            >
              <Loader2 v-if="encaissement" class="w-4 h-4 animate-spin" />
              <CreditCard v-else class="w-4 h-4" />
              {{ couvertureEnCours ? 'Renouveler et encaisser' : 'Encaisser et activer' }}
            </button>

            <div v-if="paiements.length" class="mt-4">
              <div class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-slate-400 mb-2">
                <FileDown class="w-3.5 h-3.5" /> Reçus d'abonnement
              </div>
              <ul class="space-y-2">
                <li
                  v-for="p in paiements"
                  :key="p.id"
                  class="flex items-center justify-between gap-3 rounded-xl border border-slate-100 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-800/40 px-3 py-2 text-xs"
                >
                  <div>
                    <div class="font-bold text-slate-700 dark:text-slate-200">
                      {{ formaterFcfa(p.montant_fcfa) }} · {{ p.periode_libelle }}
                    </div>
                    <div class="text-slate-400 font-mono">{{ p.recu_numero }} · {{ p.date_paiement }}</div>
                    <div class="text-slate-400">du {{ p.periode_debut }} au {{ p.periode_fin }}</div>
                  </div>
                  <button
                    class="p-2 rounded-lg text-slate-500 hover:bg-slate-200 dark:hover:bg-slate-700 transition-colors"
                    title="Télécharger le reçu"
                    @click="telechargerRecu(p.id)"
                  >
                    <FileDown class="w-4 h-4" />
                  </button>
                </li>
              </ul>
            </div>
          </div>

          <div v-if="historique.length" class="pt-2">
            <div class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-slate-400 mb-2">
              <History class="w-3.5 h-3.5" /> Historique récent
            </div>
            <ul class="space-y-2">
              <li
                v-for="(h, i) in historique"
                :key="i"
                class="rounded-xl border border-slate-100 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-800/40 px-3 py-2 text-xs"
              >
                <div class="flex items-center justify-between gap-2 text-slate-500 dark:text-slate-400">
                  <span class="font-mono">{{ h.date }}</span>
                  <span class="font-bold">{{ h.auteur ?? 'ColLyc' }}</span>
                </div>
                <div class="mt-1 text-slate-700 dark:text-slate-200">
                  {{ libelleStatut(h.statut_avant) }} → {{ libelleStatut(h.statut_apres) }}
                  <span class="text-slate-400">·</span>
                  {{ libellePlan(h.plan_avant) }} → {{ libellePlan(h.plan_apres) }}
                </div>
                <div v-if="h.motif" class="mt-0.5 italic text-slate-500 dark:text-slate-400">« {{ h.motif }} »</div>
              </li>
            </ul>
          </div>
        </div>
      </div>
    </div>

    <!-- Identité ColLyc sur ses propres documents -->
    <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 overflow-hidden">
      <div class="px-5 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center gap-3">
        <span class="w-10 h-10 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400 flex items-center justify-center">
          <Stamp class="w-5 h-5" />
        </span>
        <div>
          <h2 class="font-black text-slate-900 dark:text-white">Identité ColLyc</h2>
          <p class="text-xs text-slate-400">Cachet et signature apposés sur les reçus d'abonnement émis par la plateforme.</p>
        </div>
      </div>
      <div class="p-5 grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div
          v-for="img in imagesIdentite"
          :key="img.type"
          class="flex items-center gap-4 rounded-xl border border-slate-100 dark:border-slate-800 bg-slate-50/60 dark:bg-slate-800/40 p-4"
        >
          <div class="w-24 h-24 shrink-0 rounded-xl border-2 border-dashed border-slate-200 dark:border-slate-700 flex items-center justify-center overflow-hidden bg-white dark:bg-slate-900">
            <img v-if="img.url" :src="img.url" :alt="img.titre" class="max-w-full max-h-full object-contain">
            <component :is="img.icone" v-else class="w-8 h-8 text-slate-300 dark:text-slate-600" />
          </div>
          <div class="min-w-0 flex-1">
            <div class="text-sm font-bold text-slate-700 dark:text-slate-200">{{ img.titre }}</div>
            <input :ref="(el) => { if (el) champsIdentite[img.type] = el }" type="file" accept="image/png,image/jpeg" class="hidden" @change="deposerIdentite($event, img.type)">
            <button
              type="button"
              :disabled="img.envoi"
              class="mt-2 inline-flex items-center gap-2 rounded-lg border border-slate-200 dark:border-slate-700 px-3 py-2 text-xs font-bold text-slate-600 dark:text-slate-300 hover:bg-white dark:hover:bg-slate-800 disabled:opacity-50 transition-colors"
              @click="champsIdentite[img.type]?.click()"
            >
              <Loader2 v-if="img.envoi" class="w-3.5 h-3.5 animate-spin" />
              <component :is="img.icone" v-else class="w-3.5 h-3.5" />
              {{ img.url ? img.remplacement : img.ajout }}
            </button>
            <p class="text-[11px] text-slate-400 mt-1">PNG ou JPEG, 2 Mo maximum.</p>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
