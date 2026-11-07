<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { api, apiUpload, ouvrirFichierUrl } from '../services/api.js'
import { toastInfo, toastSucces } from '../stores/toasts.js'
import { RefreshCw, Loader2, AlertTriangle, LifeBuoy, Plus, X, MessageSquare, Wallet, Copy, ImagePlus, Eye, Clock, CornerDownLeft } from '@lucide/vue'

const tickets = ref([])
const chargement = ref(true)
const erreur = ref('')
const message = ref('')

// --- Fil de discussion d'un ticket ---------------------------------------
const fil = ref(null)
const filChargement = ref(false)
const envoiFil = ref(false)
const filReponse = ref('')
const erreurFil = ref('')

const creation = ref(false)
const enregistrement = ref(false)
const erreurForm = ref('')
const formulaire = reactive({ sujet: '', message: '', priorite: 'normale' })

// --- Réabonnement --------------------------------------------------------
const demandes = ref([])
const demandesChargement = ref(true)
const depots = ref([])
const offres = ref(null)
const depotsCharges = ref(false)

const reabonnementOuvert = ref(false)
const reabonnementChargement = ref(false)
const envoiReabonnement = ref(false)
const erreurReabonnement = ref('')
const form = reactive({ plan: '', periode: 'mensuel', mode_paiement: 'mobile_money', reference_transfert: '', note: '' })
const capture = ref(null)
const captureApercu = ref('')

// --- Paiement en ligne (Chariow) -----------------------------------------
const paiementEnLigne = ref(false)
const erreurPaiementEnLigne = ref('')
const checkoutsEnLigne = ref([])

// --- Licence Chariow en cours ----------------------------------------------
// La clé n'arrive qu'avec les événements de licence de Chariow : elle peut
// donc être absente, ce qui n'est pas une erreur.
const licence = ref(null)

const STATUTS = {
  ouvert: { label: 'Ouvert', classe: 'bg-amber-100 text-amber-700 dark:bg-amber-500/10 dark:text-amber-400' },
  en_cours: { label: 'En cours', classe: 'bg-blue-100 text-blue-700 dark:bg-blue-500/10 dark:text-blue-400' },
  resolu: { label: 'Résolu', classe: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-400' },
  ferme: { label: 'Fermé', classe: 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300' },
}
const PRIORITES = {
  basse: { label: 'Basse', classe: 'text-slate-400' },
  normale: { label: 'Normale', classe: 'text-blue-500' },
  haute: { label: 'Haute', classe: 'text-red-500' },
}
const STATUTS_REABONNEMENT = {
  en_attente: { label: 'En attente', classe: 'bg-amber-100 text-amber-700 dark:bg-amber-500/10 dark:text-amber-400' },
  validee: { label: 'Validée', classe: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-400' },
  rejetee: { label: 'Refusée', classe: 'bg-red-100 text-red-700 dark:bg-red-500/10 dark:text-red-400' },
}
const MODES_PAIEMENT = [
  { value: 'mobile_money', label: 'Mobile Money (Moov / MTN)' },
  { value: 'celtiis', label: 'Celtiis' },
  { value: 'virement', label: 'Virement bancaire' },
  { value: 'especes', label: "Dépôt d'espèces en agence" },
]

function classeStatut (v) { return STATUTS[v]?.classe ?? '' }
function libelleStatut (v) { return STATUTS[v]?.label ?? v }
function libellePriorite (v) { return PRIORITES[v]?.label ?? v }
function classeStatutReabonnement (v) { return STATUTS_REABONNEMENT[v]?.classe ?? '' }
function libelleStatutReabonnement (v) { return STATUTS_REABONNEMENT[v]?.label ?? v }

function fcfa (valeur) {
  if (valeur == null) return '—'
  return new Intl.NumberFormat('fr-FR').format(valeur) + ' F'
}

/** Montant affiché : celui que le serveur calculera au dépôt, ni plus ni moins. */
const planChoisi = computed(() => offres.value?.plans.find((p) => p.value === form.plan) ?? null)
const montantDemande = computed(() => {
  if (!planChoisi.value) return null
  return form.periode === 'annuel' ? planChoisi.value.prix_annuel_fcfa : planChoisi.value.prix_mensuel_fcfa
})
const demandeEnAttente = computed(() => demandes.value.some((d) => d.statut === 'en_attente'))
const elevesActifsAffiches = computed(() => offres.value?.situation?.eleves_actifs ?? 0)
const planMinimalRecommande = computed(() => {
  const valeur = offres.value?.situation?.plan_minimal
  if (!valeur) return null
  return offres.value?.plans.find((p) => p.value === valeur) ?? null
})
const peutEnvoyer = computed(() => {
  if (!form.plan) return false
  if (demandeEnAttente.value) return false
  if (estSurDevis.value) {
    // La note porte le besoin particulier : sans elle, la plateforme n'a rien
    // à chiffrer. Le serveur reste le juge de la recevabilité.
    return form.note.trim().length >= 3
  }

  return Boolean(capture.value) && form.reference_transfert.trim() !== ''
})

function basculerVersPlanMinimal () {
  if (!planMinimalRecommande.value) return
  form.plan = planMinimalRecommande.value.value
}

/** Ce que le plan autorise : affiché avant le versement, jamais après. */
const plafondPlanChoisi = computed(() => planChoisi.value?.plafond_eleves ?? null)
const estSurDevis = computed(() => Boolean(planChoisi.value?.sur_devis))

/**
 * Le plan et la période choisis peuvent-ils être réglés en ligne ? On s'appuie
 * sur la présence d'un produit Chariow pour cette période précise : un plan
 * sans produit (gratuit, négocié, ou pas encore configuré) n'affiche pas le
 * bouton, plutôt qu'un bouton qui échouerait.
 */
const paiementEnLigneDisponible = computed(() => {
  if (estSurDevis.value) return false
  const plan = planChoisi.value
  if (!plan?.chariow_disponible) return false

  // Le serveur liste les périodes payables en ligne ; s'il n'en dit rien, on
  // se rabat sur l'information générale du plan.
  if (!Array.isArray(plan.chariow_periodes)) return true

  return plan.chariow_periodes.includes(form.periode)
})

async function charger () {
  chargement.value = true
  erreur.value = ''
  try {
    const rep = await api.get('/support/tickets')
    tickets.value = rep.data ?? []
  } catch (e) {
    erreur.value = e.message
  } finally {
    chargement.value = false
  }
}

async function chargerDemandes () {
  demandesChargement.value = true
  try {
    const rep = await api.get('/support/reabonnement')
    demandes.value = rep.data ?? []
  } catch (e) {
    erreur.value = e.message
  } finally {
    demandesChargement.value = false
  }
}

function ouvrirCreation () {
  Object.assign(formulaire, { sujet: '', message: '', priorite: 'normale' })
  erreurForm.value = ''
  creation.value = true
}

async function creer () {
  enregistrement.value = true
  erreurForm.value = ''
  try {
    await api.post('/support/tickets', { ...formulaire })
    message.value = 'Votre demande a été transmise à l\'équipe ColLyc.'
    creation.value = false
    await charger()
  } catch (e) {
    erreurForm.value = e.message
  } finally {
    enregistrement.value = false
  }
}

async function ouvrirFil (ticket) {
  fil.value = ticket
  filReponse.value = ''
  erreurFil.value = ''
  filChargement.value = true
  try {
    const rep = await api.get(`/support/tickets/${ticket.id}`)
    fil.value = rep.data
  } catch (e) {
    erreurFil.value = e.message
  } finally {
    filChargement.value = false
  }
}

async function repondre () {
  if (!fil.value || !filReponse.value.trim()) return
  envoiFil.value = true
  erreurFil.value = ''
  try {
    const rep = await api.post(`/support/tickets/${fil.value.id}/messages`, { message: filReponse.value.trim() })
    fil.value = rep.data
    filReponse.value = ''
    await charger()
  } catch (e) {
    erreurFil.value = e.message
  } finally {
    envoiFil.value = false
  }
}

/** Comptes ColLyc + grille tarifaire : tout ce qu'il faut pour verser juste. */
async function ouvrirReabonnement () {
  erreurReabonnement.value = ''
  reabonnementOuvert.value = true

  if (offres.value && depotsCharges.value) return

  reabonnementChargement.value = true
  try {
    const [repOffres, repDepots] = await Promise.all([
      api.get('/support/reabonnement/offres'),
      api.get('/support/depots'),
    ])
    offres.value = repOffres.data
    depots.value = repDepots.data ?? []
    depotsCharges.value = true
  } catch (e) {
    erreurReabonnement.value = e.message
  } finally {
    reabonnementChargement.value = false
  }
}

function fermerReabonnement () {
  if (envoiReabonnement.value) return
  reabonnementOuvert.value = false
  erreurReabonnement.value = ''
}

function reinitialiserReabonnement () {
  Object.assign(form, { plan: '', periode: 'mensuel', mode_paiement: 'mobile_money', reference_transfert: '', note: '' })
  capture.value = null
  if (captureApercu.value) URL.revokeObjectURL(captureApercu.value)
  captureApercu.value = ''
}

function choisirCapture (evenement) {
  const fichier = evenement.target.files?.[0]
  if (!fichier) return

  capture.value = fichier
  if (captureApercu.value) URL.revokeObjectURL(captureApercu.value)
  captureApercu.value = URL.createObjectURL(fichier)
}

async function envoyerReabonnement () {
  if (!peutEnvoyer.value) return
  envoiReabonnement.value = true
  erreurReabonnement.value = ''
  try {
    const donnees = new FormData()
    donnees.append('plan', form.plan)
    donnees.append('periode', form.periode)
    if (!estSurDevis.value) {
      donnees.append('mode_paiement', form.mode_paiement)
      donnees.append('reference_transfert', form.reference_transfert.trim())
      if (capture.value) {
        donnees.append('preuve', capture.value)
      }
    }
    if (form.note.trim()) donnees.append('note', form.note.trim())

    const { message: texte } = await apiUpload('/support/reabonnement', donnees)
    toastSucces(texte ?? (estSurDevis.value ? 'Demande de devis transmise.' : 'Demande de réabonnement transmise.'))
    reabonnementOuvert.value = false
    reinitialiserReabonnement()
    await chargerDemandes()
  } catch (e) {
    erreurReabonnement.value = e.message
  } finally {
    envoiReabonnement.value = false
  }
}

async function copier (texte) {
  try {
    await navigator.clipboard.writeText(texte)
    toastInfo(`Copié : ${texte}`)
  } catch {
    /* presse-papiers refusé : la valeur reste lisible et sélectionnable à l'écran */
  }
}

/**
 * Ouvre un paiement en ligne. Le montant n'est jamais envoyé : le serveur le
 * lit du catalogue. On ne redirige qu'avec l'URL renvoyée par le serveur —
 * c'est elle qui porte le préremplissage du paiement Chariow.
 */
async function payerEnLigne () {
  if (!form.plan) return
  paiementEnLigne.value = true
  erreurPaiementEnLigne.value = ''
  try {
    const rep = await api.post('/support/paiement-en-ligne', {
      plan: form.plan,
      periode: form.periode,
    })
    const url = rep?.data?.url_paiement
    if (!url) {
      erreurPaiementEnLigne.value = 'Le paiement n\'a pas pu être ouvert. Réessayez ou utilisez le virement.'
      return
    }
    // Ouvre le paiement Chariow dans un nouvel onglet : l'écran ColLyc reste
    // en place pour que la direction puisse suivre la confirmation.
    window.open(url, '_blank', 'noopener')
    toastInfo('Paiement ouvert dans un nouvel onglet. Votre abonnement s\'activera dès confirmation.')
    await chargerCheckouts()
    await chargerLicence()
  } catch (e) {
    erreurPaiementEnLigne.value = e.message
  } finally {
    paiementEnLigne.value = false
  }
}

async function chargerCheckouts () {
  try {
    const rep = await api.get('/support/paiement-en-ligne')
    checkoutsEnLigne.value = rep.data ?? []
  } catch {
    /* le suivi est un confort : un échec ne doit pas bloquer l'écran */
  }
}

/**
 * Licence en cours de l'école. Absente tant que Chariow n'a pas émis
 * d'événement de licence : l'écran ne montre alors rien, sans erreur.
 */
async function chargerLicence () {
  try {
    const rep = await api.get('/support/licence')
    licence.value = rep.data ?? null
  } catch {
    /* l'affichage de la licence est un confort : un échec ne doit pas bloquer l'écran */
  }
}

function formatDate (iso) {
  if (!iso) return '—'
  const date = new Date(iso)
  if (Number.isNaN(date.getTime())) return iso
  return date.toLocaleDateString('fr-FR', { day: '2-digit', month: '2-digit', year: 'numeric' })
}

onMounted(() => {
  charger()
  chargerDemandes()
  chargerCheckouts()
  chargerLicence()
})
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
      <div>
        <h1 class="text-2xl font-black tracking-tight text-slate-900 dark:text-white flex items-center gap-2">
          <LifeBuoy class="w-6 h-6 text-slate-400" /> Support
        </h1>
        <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">Écrivez à l'équipe ColLyc et suivez ses réponses.</p>
      </div>
      <div class="flex items-center gap-2">
        <button class="inline-flex items-center gap-2 rounded-xl border border-amber-300 dark:border-amber-500/40 bg-amber-50 dark:bg-amber-500/10 px-4 py-2.5 text-sm font-bold text-amber-700 dark:text-amber-300 hover:bg-amber-100 dark:hover:bg-amber-500/20 transition-colors" @click="ouvrirReabonnement">
          <Wallet class="w-4 h-4" /> Réabonnement
        </button>
        <button class="inline-flex items-center gap-2 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-4 py-2.5 text-sm font-bold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors disabled:opacity-60" :disabled="chargement" @click="charger">
          <RefreshCw class="w-4 h-4" :class="chargement && 'animate-spin'" /> Rafraîchir
        </button>
        <button class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white transition-colors" @click="ouvrirCreation">
          <Plus class="w-4 h-4" /> Nouvelle demande
        </button>
      </div>
    </div>

    <div v-if="erreur" class="flex items-center gap-3 rounded-2xl border border-red-200 dark:border-red-500/30 bg-red-50 dark:bg-red-500/10 px-4 py-3">
      <AlertTriangle class="w-5 h-5 text-red-600 dark:text-red-400" />
      <p class="text-sm font-bold text-red-800 dark:text-red-300">{{ erreur }}</p>
    </div>
    <div v-if="message" class="rounded-2xl border border-emerald-200 dark:border-emerald-500/30 bg-emerald-50 dark:bg-emerald-500/10 px-4 py-3">
      <p class="text-sm font-bold text-emerald-800 dark:text-emerald-300">{{ message }}</p>
    </div>

    <!-- Réabonnement : le suivi du versement, à la même enseigne que les tickets -->
    <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 overflow-hidden">
      <div class="px-5 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center gap-2">
        <Wallet class="w-4 h-4 text-amber-500" />
        <h2 class="font-black text-slate-900 dark:text-white">Mes demandes de réabonnement</h2>
        <span class="ml-auto text-[11px] font-bold uppercase tracking-wider text-slate-400">{{ demandes.length }}</span>
      </div>
      <div v-if="demandesChargement" class="flex items-center justify-center gap-3 py-10 text-slate-400">
        <Loader2 class="w-5 h-5 animate-spin" /><span class="text-sm font-bold">Chargement…</span>
      </div>
      <div v-else-if="demandes.length === 0" class="px-5 py-10 text-center">
        <p class="text-sm font-bold text-slate-500 dark:text-slate-400">Aucune demande de réabonnement.</p>
        <p class="text-xs text-slate-400 mt-1">Un abonnement suspendu se règle depuis le bouton « Réabonnement ».</p>
      </div>
      <div v-else class="divide-y divide-slate-100 dark:divide-slate-800">
        <div v-for="d in demandes" :key="d.id" class="px-5 py-4">
          <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
              <div class="font-bold text-slate-800 dark:text-slate-200">{{ d.plan_libelle }} · {{ d.periode_libelle }}</div>
              <div class="mt-0.5 flex flex-wrap items-center gap-2 text-xs text-slate-400">
                <span class="font-bold text-slate-600 dark:text-slate-300">{{ fcfa(d.montant_fcfa) }}</span>
                <span>·</span>
                <span>{{ d.cree_le }}</span>
                <template v-if="d.reference_transfert">
                  <span>·</span>
                  <span class="font-mono">{{ d.reference_transfert }}</span>
                </template>
                <template v-if="d.traite_le">
                  <span>·</span>
                  <span>Traitée le {{ d.traite_le }}<span v-if="d.traiteur"> par {{ d.traiteur }}</span></span>
                </template>
              </div>
            </div>
            <span class="text-[11px] font-bold uppercase tracking-wider px-2 py-0.5 rounded-full shrink-0" :class="classeStatutReabonnement(d.statut)">{{ libelleStatutReabonnement(d.statut) }}</span>
          </div>
          <div v-if="d.statut === 'rejetee' && d.motif_rejet" class="mt-3 rounded-xl border border-red-200 dark:border-red-500/30 bg-red-50 dark:bg-red-500/10 p-3">
            <p class="text-[11px] font-bold uppercase tracking-wider text-red-600 dark:text-red-400 mb-1">Motif du refus</p>
            <p class="text-sm text-red-900 dark:text-red-200">{{ d.motif_rejet }}</p>
          </div>
          <div class="mt-3 flex items-center gap-2">
            <button v-if="d.preuve_chemin" class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 dark:border-slate-700 px-3 py-1.5 text-xs font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors" @click="ouvrirFichierUrl(d.preuve_chemin)">
              <Eye class="w-3.5 h-3.5" /> Voir la capture
            </button>
            <span v-if="d.statut === 'validee'" class="text-xs text-emerald-600 dark:text-emerald-400 font-bold">Abonnement réactivé</span>
            <span v-else-if="d.statut === 'en_attente' && d.plan === 'sur_mesure'" class="text-xs text-amber-600 dark:text-amber-400 font-bold flex items-center gap-1"><Clock class="w-3.5 h-3.5" /> Devis en étude</span>
            <span v-else-if="d.statut === 'en_attente'" class="text-xs text-amber-600 dark:text-amber-400 font-bold flex items-center gap-1"><Clock class="w-3.5 h-3.5" /> Vérification en cours</span>
          </div>
        </div>
      </div>
    </div>

    <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 overflow-hidden">
      <div v-if="chargement" class="flex items-center justify-center gap-3 py-16 text-slate-400">
        <Loader2 class="w-5 h-5 animate-spin" /><span class="text-sm font-bold">Chargement…</span>
      </div>
      <div v-else-if="tickets.length === 0" class="flex flex-col items-center justify-center py-16 text-slate-400">
        <MessageSquare class="w-8 h-8 mb-2" />
        <p class="text-sm font-bold">Aucune demande pour le moment.</p>
      </div>
      <div v-else class="divide-y divide-slate-100 dark:divide-slate-800">
        <div v-for="t in tickets" :key="t.id" class="px-5 py-4">
          <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
              <div class="font-bold text-slate-800 dark:text-slate-200">{{ t.sujet }}</div>
              <div class="mt-0.5 flex items-center gap-2 text-xs text-slate-400">
                <span :class="PRIORITES[t.priorite]?.classe">{{ libellePriorite(t.priorite) }}</span>
                <span>·</span>
                <span>{{ t.cree_le }}</span>
              </div>
            </div>
            <span class="text-[11px] font-bold uppercase tracking-wider px-2 py-0.5 rounded-full shrink-0" :class="classeStatut(t.statut)">{{ libelleStatut(t.statut) }}</span>
          </div>
          <p class="mt-2 text-sm text-slate-600 dark:text-slate-300 whitespace-pre-wrap">{{ t.message }}</p>
          <div v-if="t.reponse" class="mt-3 rounded-xl border border-emerald-200 dark:border-emerald-500/30 bg-emerald-50 dark:bg-emerald-500/10 p-3">
            <p class="text-[11px] font-bold uppercase tracking-wider text-emerald-600 dark:text-emerald-400 mb-1">Réponse ColLyc<span v-if="t.repondeur"> — {{ t.repondeur }}</span></p>
            <p class="text-sm text-emerald-900 dark:text-emerald-200 whitespace-pre-wrap">{{ t.reponse }}</p>
          </div>
          <div class="mt-3 flex items-center gap-2">
            <button class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 dark:border-slate-700 px-3 py-1.5 text-xs font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors" @click="ouvrirFil(t)">
              <MessageSquare class="w-3.5 h-3.5" /> Voir l'échange
            </button>
          </div>
        </div>
      </div>
    </div>

    <div v-if="creation" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-sm p-4" @click.self="!enregistrement && (creation = false)">
      <div class="w-full max-w-lg rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 shadow-2xl">
        <div class="flex items-center justify-between px-5 py-4 border-b border-slate-100 dark:border-slate-800">
          <h2 class="font-black text-slate-900 dark:text-white">Nouvelle demande</h2>
          <button class="p-1.5 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-400" :disabled="enregistrement" @click="creation = false"><X class="w-4 h-4" /></button>
        </div>
        <div class="p-5 space-y-4">
          <div v-if="erreurForm" class="rounded-xl border border-red-200 dark:border-red-500/30 bg-red-50 dark:bg-red-500/10 px-3 py-2">
            <p class="text-xs font-bold text-red-700 dark:text-red-300">{{ erreurForm }}</p>
          </div>
          <label class="block">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Sujet</span>
            <input v-model="formulaire.sujet" type="text" class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40" />
          </label>
          <label class="block">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Priorité</span>
            <select v-model="formulaire.priorite" class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40">
              <option value="basse">Basse</option>
              <option value="normale">Normale</option>
              <option value="haute">Haute</option>
            </select>
          </label>
          <label class="block">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Message</span>
            <textarea v-model="formulaire.message" rows="5" class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40" placeholder="Décrivez votre besoin…"></textarea>
          </label>
        </div>
        <div class="flex justify-end gap-2 px-5 py-4 border-t border-slate-100 dark:border-slate-800">
          <button class="rounded-xl px-4 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800" :disabled="enregistrement" @click="creation = false">Annuler</button>
          <button class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white disabled:opacity-60" :disabled="enregistrement || !formulaire.sujet.trim() || !formulaire.message.trim()" @click="creer">
            <Loader2 v-if="enregistrement" class="w-4 h-4 animate-spin" /><Plus v-else class="w-4 h-4" /> Envoyer
          </button>
        </div>
      </div>
    </div>

    <!-- Fil de discussion : la demande d'origine puis chaque réponse -->
    <div v-if="fil" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-sm p-4">
      <div class="w-full max-w-2xl max-h-[90vh] flex flex-col rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 shadow-2xl">
        <div class="flex items-center justify-between px-5 py-4 border-b border-slate-100 dark:border-slate-800">
          <div class="min-w-0">
            <h2 class="font-black text-slate-900 dark:text-white truncate">{{ fil.sujet }}</h2>
            <div class="mt-0.5 flex items-center gap-2 text-xs text-slate-400">
              <span :class="PRIORITES[fil.priorite]?.classe">{{ libellePriorite(fil.priorite) }}</span>
              <span>·</span>
              <span>{{ fil.cree_le }}</span>
            </div>
          </div>
          <button class="p-1.5 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-400" @click="fil = null"><X class="w-4 h-4" /></button>
        </div>

        <div class="flex-1 overflow-y-auto p-5 space-y-4">
          <div v-if="erreurFil" class="rounded-xl border border-red-200 dark:border-red-500/30 bg-red-50 dark:bg-red-500/10 px-3 py-2">
            <p class="text-xs font-bold text-red-700 dark:text-red-300">{{ erreurFil }}</p>
          </div>
          <div v-if="filChargement" class="flex items-center justify-center gap-3 py-6 text-slate-400">
            <Loader2 class="w-5 h-5 animate-spin" /><span class="text-sm font-bold">Chargement…</span>
          </div>

          <template v-else>
            <div class="rounded-xl border border-slate-200 dark:border-slate-700 p-3.5 rounded-tl-sm">
              <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-1">Ma demande<span v-if="fil.auteur"> — {{ fil.auteur }}</span></p>
              <p class="text-sm text-slate-700 dark:text-slate-200 whitespace-pre-wrap">{{ fil.message }}</p>
            </div>

            <div v-for="m in fil.messages ?? []" :key="m.id" class="rounded-xl p-3.5" :class="m.role === 'ecole' ? 'border border-slate-200 dark:border-slate-700' : 'border border-emerald-200 dark:border-emerald-500/30 bg-emerald-50 dark:bg-emerald-500/10'">
              <p class="text-[11px] font-bold uppercase tracking-wider mb-1" :class="m.role === 'plateforme' ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400'">
                Réponse ColLyc<span v-if="m.auteur"> — {{ m.auteur }}</span> · {{ m.cree_le }}
              </p>
              <p class="text-sm text-slate-700 dark:text-slate-200 whitespace-pre-wrap">{{ m.contenu }}</p>
            </div>

            <form class="flex items-end gap-2" @submit.prevent="repondre">
              <textarea v-model="filReponse" rows="2" class="flex-1 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40" placeholder="Votre réponse…"></textarea>
              <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white disabled:opacity-60" :disabled="envoiFil || !filReponse.trim()">
                <Loader2 v-if="envoiFil" class="w-4 h-4 animate-spin" /><CornerDownLeft v-else class="w-4 h-4" /> Envoyer
              </button>
            </form>
          </template>
        </div>
      </div>
    </div>

    <!-- Réabonnement : comptes ColLyc, plan, puis la capture du versement -->
    <div v-if="reabonnementOuvert" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-sm p-4" @click.self="fermerReabonnement()">
      <div class="w-full max-w-2xl max-h-[90vh] overflow-y-auto rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 shadow-2xl">
        <div class="sticky top-0 flex items-center justify-between px-5 py-4 border-b border-slate-100 dark:border-slate-800 bg-white dark:bg-slate-900 rounded-t-2xl">
          <div class="flex items-center gap-2">
            <Wallet class="w-5 h-5 text-amber-500" />
            <h2 class="font-black text-slate-900 dark:text-white">Demande de réabonnement</h2>
          </div>
          <button class="p-1.5 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-400" :disabled="envoiReabonnement" @click="fermerReabonnement()"><X class="w-4 h-4" /></button>
        </div>

        <div class="p-5 space-y-5">
          <div v-if="erreurReabonnement" class="rounded-xl border border-red-200 dark:border-red-500/30 bg-red-50 dark:bg-red-500/10 px-3 py-2">
            <p class="text-xs font-bold text-red-700 dark:text-red-300">{{ erreurReabonnement }}</p>
          </div>

          <div v-if="reabonnementChargement" class="flex items-center justify-center gap-3 py-6 text-slate-400">
            <Loader2 class="w-5 h-5 animate-spin" /><span class="text-sm font-bold">Chargement…</span>
          </div>

          <template v-else>
            <div v-if="demandeEnAttente" class="rounded-xl border border-amber-200 dark:border-amber-500/30 bg-amber-50 dark:bg-amber-500/10 px-3 py-2.5">
              <p class="text-xs font-bold text-amber-800 dark:text-amber-300">Une demande est déjà en attente de vérification : elle sera traitée avant la prochaine.</p>
            </div>

            <!-- Paiement en ligne : l'alternative instantanée au virement -->
            <div v-if="!estSurDevis" class="rounded-2xl border border-emerald-200 dark:border-emerald-500/30 overflow-hidden">
              <div class="px-4 py-3 border-b border-emerald-100 dark:border-emerald-500/20 bg-emerald-50 dark:bg-emerald-500/10">
                <p class="text-xs font-bold uppercase tracking-wider text-emerald-700 dark:text-emerald-300">Payer en ligne — activation immédiate</p>
              </div>
              <div class="p-4 space-y-3">
                <div v-if="erreurPaiementEnLigne" class="rounded-xl border border-red-200 dark:border-red-500/30 bg-red-50 dark:bg-red-500/10 px-3 py-2">
                  <p class="text-xs font-bold text-red-700 dark:text-red-300">{{ erreurPaiementEnLigne }}</p>
                </div>

                <template v-if="!form.plan">
                  <p class="text-xs text-slate-500 dark:text-slate-400">Choisissez un plan ci-dessous pour régler par carte ou mobile money.</p>
                </template>
                <template v-else-if="!paiementEnLigneDisponible">
                  <p class="text-xs text-slate-500 dark:text-slate-400">Le plan « {{ planChoisi?.label }} » n'est pas réglable en ligne. Utilisez le virement ci-dessous.</p>
                </template>
                <template v-else>
                  <div class="flex items-center justify-between rounded-xl bg-emerald-50 dark:bg-emerald-500/10 px-4 py-3">
                    <span class="text-xs font-bold uppercase tracking-wider text-emerald-700 dark:text-emerald-300">{{ planChoisi?.label }} · {{ form.periode === 'annuel' ? 'annuel' : 'mensuel' }}</span>
                    <span class="text-lg font-black text-emerald-700 dark:text-emerald-300">{{ montantDemande == null ? '—' : fcfa(montantDemande) }}</span>
                  </div>
                  <button class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white disabled:opacity-60 transition-colors" :disabled="paiementEnLigne" @click="payerEnLigne">
                    <Loader2 v-if="paiementEnLigne" class="w-4 h-4 animate-spin" /><Wallet v-else class="w-4 h-4" /> Payer maintenant
                  </button>
                  <p class="text-xs text-slate-400">Paiement sécurisé via Chariow (carte, mobile money). L'abonnement s'active automatiquement dès confirmation.</p>

                  <div v-if="checkoutsEnLigne.length" class="pt-1">
                    <p class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-1.5">Derniers paiements en ligne</p>
                    <ul class="divide-y divide-slate-100 dark:divide-slate-800 text-xs">
                      <li v-for="c in checkoutsEnLigne" :key="c.reference" class="flex items-center justify-between gap-2 py-1.5">
                        <span class="text-slate-500 dark:text-slate-400 truncate">{{ c.plan_libelle }} · {{ c.periode_libelle }} · {{ fcfa(c.montant_fcfa) }}</span>
                        <span class="font-bold" :class="c.statut === 'paye' ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400'">{{ c.statut_libelle }}</span>
                      </li>
                    </ul>
                  </div>
                </template>

                <!-- Licence en cours : la clé que l'école présente -->
                <div v-if="licence" class="rounded-xl border border-slate-200 dark:border-slate-700 px-4 py-3">
                  <div class="flex items-center justify-between gap-2">
                    <p class="text-xs font-bold uppercase tracking-wider text-slate-400">Licence en cours</p>
                    <span class="text-[10px] font-bold px-2 py-0.5 rounded-full" :class="licence.statut === 'active' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-400' : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300'">{{ licence.statut_libelle }}</span>
                  </div>
                  <div class="mt-2 flex items-center justify-between gap-2">
                    <code class="text-sm font-bold tracking-wider text-slate-700 dark:text-slate-200 truncate">{{ licence.cle }}</code>
                    <button v-if="licence.cle" class="inline-flex items-center gap-1 shrink-0 text-xs font-bold text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200" @click="copier(licence.cle)">
                      <Copy class="w-3.5 h-3.5" /> Copier
                    </button>
                  </div>
                  <p v-if="licence.expire_le" class="mt-1 text-[11px] text-slate-400">Expire le {{ formatDate(licence.expire_le) }}</p>
                </div>
              </div>
            </div>

            <!-- Où verser : les comptes saisis par la plateforme, au mot près -->
            <div v-if="!estSurDevis" class="rounded-2xl border border-slate-200 dark:border-slate-700 overflow-hidden">
              <div class="px-4 py-3 border-b border-slate-100 dark:border-slate-800 bg-slate-50 dark:bg-slate-800/60">
                <p class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">1. Verser sur un compte ColLyc</p>
              </div>
              <div v-if="depots.length === 0" class="px-4 py-3">
                <p class="text-xs font-bold text-amber-700 dark:text-amber-300">Aucun compte de dépôt publié pour le moment. Contactez l'équipe ColLyc avant de verser.</p>
              </div>
              <ul v-else class="divide-y divide-slate-100 dark:divide-slate-800">
                <li v-for="d in depots" :key="d.id" class="flex items-center gap-3 px-4 py-3">
                  <span class="text-sm font-bold text-slate-700 dark:text-slate-200 w-40 shrink-0">{{ d.label }}</span>
                  <span class="text-sm font-mono text-slate-600 dark:text-slate-300 flex-1 min-w-0 truncate">{{ d.valeur }}</span>
                  <button class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 dark:border-slate-700 px-2.5 py-1.5 text-xs font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors" @click="copier(d.valeur)">
                    <Copy class="w-3.5 h-3.5" /> Copier
                  </button>
                </li>
              </ul>
            </div>

            <!-- Ce qui est acheté -->
            <div class="rounded-2xl border border-slate-200 dark:border-slate-700 overflow-hidden">
              <div class="px-4 py-3 border-b border-slate-100 dark:border-slate-800 bg-slate-50 dark:bg-slate-800/60">
                <p class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">2. Choisir la couverture</p>
              </div>
              <div class="p-4 space-y-4">
                <label class="block">
                  <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Plan</span>
                  <select v-model="form.plan" class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40">
                    <option value="" disabled>Choisissez un plan…</option>
                    <option v-for="p in offres?.plans ?? []" :key="p.value" :value="p.value">
                      <template v-if="p.sur_devis">{{ p.label }} — Sur devis</template>
                      <template v-else>{{ p.label }} — {{ fcfa(form.periode === 'annuel' ? p.prix_annuel_fcfa : p.prix_mensuel_fcfa) }}<template v-if="p.plafond_eleves"> · {{ p.plafond_eleves }} élèves</template></template>
                    </option>
                  </select>
                  <p v-if="form.plan" class="mt-1.5 text-xs font-bold text-slate-500 dark:text-slate-400">
                    <template v-if="estSurDevis">Abonnement sans plafond : tarif négocié avec la plateforme.</template>
                    <template v-else-if="plafondPlanChoisi">Jusqu'à {{ plafondPlanChoisi }} élèves inscrits et actifs dans le système.</template>
                    <template v-else>Effectif sans plafond.</template>
                  </p>
                </label>

                <div v-if="offres?.situation" class="rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/60 px-4 py-3">
                  <div class="flex items-center justify-between">
                    <span class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Élèves actifs (année en cours)</span>
                    <span class="text-sm font-black text-slate-900 dark:text-white">{{ elevesActifsAffiches }}</span>
                  </div>
                  <p v-if="offres?.situation?.plan_minimal_libelle" class="mt-1.5 text-xs text-slate-600 dark:text-slate-300">
                    Pour {{ elevesActifsAffiches }} élèves actifs, le plan minimum requis est <span class="font-bold">{{ offres.situation.plan_minimal_libelle }}</span>.
                  </p>
                  <p v-if="estSurDevis && elevesActifsAffiches <= 1000" class="mt-1.5 text-xs font-bold text-amber-700 dark:text-amber-300">
                    Le plan Sur mesure est réservé aux établissements de plus de 1000 élèves, ou à un besoin contractuel particulier. Précisez-le dans la note : multi-sites, durée ou périmètre négocié, intégration spécifique.
                  </p>
                  <button v-if="estSurDevis && elevesActifsAffiches <= 1000 && planMinimalRecommande && planMinimalRecommande.value !== 'sur_mesure'" class="mt-2 inline-flex items-center gap-2 rounded-lg border border-emerald-200 dark:border-emerald-500/30 px-2.5 py-1.5 text-xs font-bold text-emerald-700 dark:text-emerald-300 hover:bg-emerald-50 dark:hover:bg-emerald-500/10" @click="basculerVersPlanMinimal">
                    Passer sur {{ planMinimalRecommande.label }}
                  </button>
                </div>

                <label class="block">
                  <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Période</span>
                  <select v-model="form.periode" class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40">
                    <option v-for="p in offres?.periodes ?? []" :key="p.value" :value="p.value">{{ p.label }} ({{ p.mois }} mois)</option>
                  </select>
                </label>

                <div v-if="!estSurDevis" class="rounded-xl border border-emerald-200 dark:border-emerald-500/30 bg-emerald-50 dark:bg-emerald-500/10 px-4 py-3 flex items-center justify-between">
                  <span class="text-xs font-bold uppercase tracking-wider text-emerald-700 dark:text-emerald-300">Montant à verser</span>
                  <span class="text-lg font-black text-emerald-700 dark:text-emerald-300">{{ montantDemande == null ? '—' : fcfa(montantDemande) }}</span>
                </div>
                <div v-else class="rounded-xl border border-amber-200 dark:border-amber-500/30 bg-amber-50 dark:bg-amber-500/10 px-4 py-3">
                  <span class="text-xs font-bold uppercase tracking-wider text-amber-700 dark:text-amber-300">Demande sur devis</span>
                  <p class="mt-1 text-xs text-amber-800 dark:text-amber-300">Aucun versement requis pour l'instant. La plateforme vous proposera un montant négocié.</p>
                </div>

                <template v-if="!estSurDevis">
                  <label class="block">
                    <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Mode de versement</span>
                    <select v-model="form.mode_paiement" class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40">
                      <option v-for="m in MODES_PAIEMENT" :key="m.value" :value="m.value">{{ m.label }}</option>
                    </select>
                  </label>

                  <label class="block">
                    <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Référence du transfert <span class="text-red-500">*</span></span>
                    <input v-model="form.reference_transfert" type="text" maxlength="100" class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40" placeholder="Ex. MM-2026-778811, TRF-2026-10455" />
                    <span class="block mt-1 text-xs text-slate-400">Le code renvoyé par Moov, MTN, Celtiis, votre banque ou le guichet après le versement : c'est lui qui permet de retrouver l'opération. Dépôt au guichet : c'est le n° du bordereau.</span>
                  </label>
                </template>

                <label class="block">
                  <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Note <span v-if="!estSurDevis" class="normal-case font-normal">(facultatif)</span><span v-else class="text-red-500">*</span></span>
                  <input v-model="form.note" type="text" maxlength="255" class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40" :placeholder="estSurDevis ? 'Besoin particulier : multi-sites, périmètre au-delà de 1000 élèves, durée négociée…' : 'Précision portée sur le reçu…'" />
                  <span v-if="estSurDevis" class="block mt-1 text-xs text-slate-400">C'est cette note qui permet à la plateforme d'étudier votre contrat et de vous proposer un montant.</span>
                </label>
              </div>
            </div>

            <!-- La pièce : sans elle, il n'y a rien à vérifier -->
            <div v-if="!estSurDevis" class="rounded-2xl border border-slate-200 dark:border-slate-700 overflow-hidden">
              <div class="px-4 py-3 border-b border-slate-100 dark:border-slate-800 bg-slate-50 dark:bg-slate-800/60">
                <p class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">3. Joindre la capture du versement</p>
              </div>
              <div class="p-4 space-y-3">
                <div class="h-40 rounded-xl border-2 border-dashed border-slate-200 dark:border-slate-700 flex items-center justify-center overflow-hidden bg-slate-50 dark:bg-slate-800">
                  <img v-if="captureApercu" :src="captureApercu" alt="Capture du versement" class="max-w-full max-h-full object-contain" />
                  <div v-else class="flex flex-col items-center gap-2 text-slate-400">
                    <ImagePlus class="w-8 h-8" />
                    <span class="text-xs font-bold">PNG ou JPEG, 2 Mo maximum</span>
                  </div>
                </div>
                <label class="block">
                  <span class="inline-flex w-full items-center justify-center gap-2 rounded-xl border border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800 text-slate-700 dark:text-slate-200 py-2.5 text-sm font-bold cursor-pointer transition-colors">
                    <ImagePlus class="w-4 h-4" /> {{ capture ? 'Changer la capture' : 'Choisir la capture' }}
                    <input type="file" accept="image/png,image/jpeg,image/webp" class="hidden" @change="choisirCapture" />
                  </span>
                </label>
                <p v-if="capture" class="text-xs text-slate-500 dark:text-slate-400 truncate">{{ capture.name }}</p>
              </div>
            </div>
          </template>
        </div>

        <div class="sticky bottom-0 flex items-center justify-between gap-3 px-5 py-4 border-t border-slate-100 dark:border-slate-800 bg-white dark:bg-slate-900 rounded-b-2xl">
          <p class="text-xs text-slate-400">{{ estSurDevis ? 'La plateforme vous proposera un montant négocié.' : 'La plateforme vérifie le versement puis réactive votre abonnement.' }}</p>
          <div class="flex gap-2">
            <button class="rounded-xl px-4 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800" :disabled="envoiReabonnement" @click="fermerReabonnement()">Annuler</button>
            <button class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white disabled:opacity-60" :disabled="reabonnementChargement || !peutEnvoyer || envoiReabonnement" @click="envoyerReabonnement">
              <Loader2 v-if="envoiReabonnement" class="w-4 h-4 animate-spin" /><Wallet v-else class="w-4 h-4" /> {{ estSurDevis ? 'Envoyer la demande de devis' : 'Envoyer la demande' }}
            </button>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
