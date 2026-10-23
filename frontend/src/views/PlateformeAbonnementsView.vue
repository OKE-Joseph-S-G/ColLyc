<script setup>
import { computed, onMounted, ref } from 'vue'
import { api, apiFichierUrl } from '../services/api.js'
import { toastErreur, toastSucces } from '../stores/toasts.js'
import { RefreshCw, Loader2, AlertTriangle, Wallet, TrendingUp, AlertCircle, Plus, Trash2, Eye, X, CheckCircle2, XCircle, Save, Landmark } from '@lucide/vue'

const donnees = ref(null)
const chargement = ref(true)
const erreur = ref('')

// --- Demandes de réabonnement : la file de contrôle des captures ---------
const demandes = ref([])
const demandesChargement = ref(false)
const demandeOuverte = ref(null)
const captureUrl = ref('')
const captureChargement = ref(false)
const traitement = ref(false)
const erreurTraitement = ref('')
const refusOuvert = ref(false)
const motifRefus = ref('')
const conseillerChargement = ref(false)
const conseilDevis = ref(null)
const conseilErreur = ref('')

// --- Comptes sur lesquels les écoles versent ----------------------------
const depots = ref([])
const depotsChargement = ref(false)
const depotsEnregistrement = ref(false)
const formDepots = ref([])

const STATUTS_REABONNEMENT = {
  en_attente: { label: 'En attente', classe: 'bg-amber-100 text-amber-700 dark:bg-amber-500/10 dark:text-amber-400' },
  validee: { label: 'Validée', classe: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-400' },
  rejetee: { label: 'Refusée', classe: 'bg-red-100 text-red-700 dark:bg-red-500/10 dark:text-red-400' },
}

const MODES_PAIEMENT = {
  mobile_money: 'Mobile Money',
  celtiis: 'Celtiis',
  virement: 'Virement bancaire',
  especes: "Dépôt d'espèces",
  negotiation: 'Accord commercial',
}

const COULEURS_PLAN = {
  decouverte: '#94a3b8', standard: '#3b82f6', pro: '#8b5cf6', premium: '#f59e0b', sur_mesure: '#10b981',
}

const demandesEnAttente = computed(() => demandes.value.filter((d) => d.statut === 'en_attente'))
const depotsComplets = computed(() => formDepots.value.length > 0
  && formDepots.value.every((l) => l.label.trim() !== '' && l.valeur.trim() !== ''))

const revenusOptions = computed(() => ({
  chart: { type: 'bar', toolbar: { show: false }, fontFamily: 'Inter, sans-serif' },
  plotOptions: { bar: { borderRadius: 6, columnWidth: '50%' } },
  colors: [(donnees.value?.par_plan ?? []).map((p) => COULEURS_PLAN[p.plan] ?? '#10b981')],
  xaxis: {
    categories: (donnees.value?.par_plan ?? []).map((p) => p.libelle),
    labels: { style: { colors: '#94a3b8', fontSize: '11px' } },
  },
  yaxis: { labels: { style: { colors: '#94a3b8', fontSize: '11px' }, formatter: (v) => new Intl.NumberFormat('fr-FR').format(v) } },
  grid: { borderColor: '#f1f5f9', strokeDashArray: 4 },
  dataLabels: { enabled: false },
  legend: { show: false },
  tooltip: { theme: 'light' },
}))
const revenusSeries = computed(() => [{
  name: 'Revenu mensuel',
  data: (donnees.value?.par_plan ?? []).map((p) => p.revenus_mensuels_fcfa),
}])

function fcfa (valeur) {
  if (valeur == null) return '—'
  return new Intl.NumberFormat('fr-FR').format(valeur) + ' F'
}

async function charger () {
  chargement.value = true
  erreur.value = ''
  try {
    const rep = await api.get('/plateforme/abonnements')
    donnees.value = rep.data
  } catch (e) {
    erreur.value = e.message
  } finally {
    chargement.value = false
  }
}

async function chargerDemandes () {
  demandesChargement.value = true
  try {
    const rep = await api.get('/plateforme/reabonnements')
    demandes.value = rep.data ?? []
  } catch (e) {
    erreur.value = e.message
  } finally {
    demandesChargement.value = false
  }
}

async function chargerDepots () {
  depotsChargement.value = true
  try {
    const rep = await api.get('/plateforme/depots')
    depots.value = rep.data ?? []
    formDepots.value = depots.value.map((d) => ({ label: d.label, valeur: d.valeur }))
  } catch (e) {
    erreur.value = e.message
  } finally {
    depotsChargement.value = false
  }
}

function classeStatutReabonnement (v) { return STATUTS_REABONNEMENT[v]?.classe ?? '' }
function libelleStatutReabonnement (v) { return STATUTS_REABONNEMENT[v]?.label ?? v }

/**
 * La capture est servie par une route protégée : on la récupère en blob pour
 * l'afficher dans la modale, sans jamais exposer son chemin à un tiers.
 */
async function ouvrirDemande (demande) {
  if (captureUrl.value) URL.revokeObjectURL(captureUrl.value)
  demandeOuverte.value = demande
  erreurTraitement.value = ''
  refusOuvert.value = false
  motifRefus.value = ''
  montantNego.value = demande.montant_fcfa != null ? String(demande.montant_fcfa) : ''
  conseilDevis.value = null
  conseilErreur.value = ''
  conseillerChargement.value = false
  captureUrl.value = ''
  captureChargement.value = demande.plan !== 'sur_mesure'

  if (demande.plan === 'sur_mesure') {
    captureChargement.value = false
    await chargerConseilDevis()
    return
  }

  try {
    captureUrl.value = await apiFichierUrl(demande.preuve_chemin)
  } catch (e) {
    erreurTraitement.value = e.message
  } finally {
    captureChargement.value = false
  }
}

async function chargerConseilDevis () {
  if (!demandeOuverte.value || demandeOuverte.value.plan !== 'sur_mesure') return
  conseillerChargement.value = true
  conseilErreur.value = ''
  conseilDevis.value = null
  try {
    const rep = await api.get(`/plateforme/reabonnements/${demandeOuverte.value.id}/conseil-devis`)
    conseilDevis.value = rep.data
  } catch (e) {
    conseilErreur.value = e.message
  } finally {
    conseillerChargement.value = false
  }
}

function fermerDemande () {
  if (traitement.value) return
  if (captureUrl.value) URL.revokeObjectURL(captureUrl.value)
  captureUrl.value = ''
  montantNego.value = ''
  conseilDevis.value = null
  conseilErreur.value = ''
  conseillerChargement.value = false
  demandeOuverte.value = null
}

function agrandirCapture () {
  if (captureUrl.value) window.open(captureUrl.value, '_blank')
}

async function validerDemande () {
  if (!demandeOuverte.value) return

  traitement.value = true
  erreurTraitement.value = ''
  try {
    const payload = {}
    if (demandeOuverte.value.plan === 'sur_mesure') {
      const montant = montantNego.value === '' ? null : Number(montantNego.value)
      if (montant == null || Number.isNaN(montant) || montant < 0) {
        erreurTraitement.value = 'Indiquez le montant négocié.'
        traitement.value = false
        return
      }
      payload.montant_fcfa = montant
    }
    const { message } = await api.post(`/plateforme/reabonnements/${demandeOuverte.value.id}/valider`, payload)
    toastSucces(message ?? 'Abonnement activé.')
    fermerDemande()
    await Promise.all([chargerDemandes(), charger()])
  } catch (e) {
    erreurTraitement.value = e.message
  } finally {
    traitement.value = false
  }
}

async function refuserDemande () {
  if (!demandeOuverte.value) return

  traitement.value = true
  erreurTraitement.value = ''
  try {
    const { message } = await api.post(`/plateforme/reabonnements/${demandeOuverte.value.id}/rejeter`, {
      motif: motifRefus.value.trim(),
    })
    toastSucces(message ?? 'Demande refusée.')
    fermerDemande()
    await chargerDemandes()
  } catch (e) {
    erreurTraitement.value = e.message
  } finally {
    traitement.value = false
    refusOuvert.value = false
  }
}

function ajouterLigneDepot () {
  formDepots.value.push({ label: '', valeur: '' })
}

function retirerLigneDepot (rang) {
  formDepots.value.splice(rang, 1)
}

async function sauvegarderDepots () {
  depotsEnregistrement.value = true
  try {
    const { data } = await api.put('/plateforme/depots', {
      coordonnees: formDepots.value.map((l) => ({ label: l.label.trim(), valeur: l.valeur.trim() })),
    })
    depots.value = data ?? []
    formDepots.value = depots.value.map((d) => ({ label: d.label, valeur: d.valeur }))
    toastSucces('Comptes de dépôt mis à jour : les écoles les voient immédiatement.')
  } catch (e) {
    toastErreur(e.message)
  } finally {
    depotsEnregistrement.value = false
  }
}

onMounted(() => {
  charger()
  chargerDemandes()
  chargerDepots()
})
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
      <div>
        <h1 class="text-2xl font-black tracking-tight text-slate-900 dark:text-white">Abonnements & facturation</h1>
        <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">Revenus récurrents par plan et écoles à relancer.</p>
      </div>
      <button class="inline-flex items-center gap-2 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-4 py-2.5 text-sm font-bold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors disabled:opacity-60" :disabled="chargement" @click="charger">
        <RefreshCw class="w-4 h-4" :class="chargement && 'animate-spin'" /> Rafraîchir
      </button>
    </div>

    <div v-if="erreur" class="flex items-center gap-3 rounded-2xl border border-red-200 dark:border-red-500/30 bg-red-50 dark:bg-red-500/10 px-4 py-3">
      <AlertTriangle class="w-5 h-5 text-red-600 dark:text-red-400" />
      <p class="text-sm font-bold text-red-800 dark:text-red-300">{{ erreur }}</p>
    </div>

    <div v-if="chargement" class="flex items-center justify-center gap-3 py-20 text-slate-400">
      <Loader2 class="w-5 h-5 animate-spin" /><span class="text-sm font-bold">Chargement…</span>
    </div>

    <template v-else-if="donnees">
      <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
          <div class="flex items-center gap-2 text-slate-400 text-[11px] font-bold uppercase tracking-wider"><Wallet class="w-4 h-4" /> MRR estimé</div>
          <div class="text-3xl font-black text-slate-900 dark:text-white mt-2">{{ fcfa(donnees.mrr_fcfa) }}</div>
        </div>
        <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
          <div class="flex items-center gap-2 text-slate-400 text-[11px] font-bold uppercase tracking-wider"><TrendingUp class="w-4 h-4" /> ARR estimé</div>
          <div class="text-3xl font-black text-slate-900 dark:text-white mt-2">{{ fcfa(donnees.arr_fcfa) }}</div>
        </div>
        <div class="rounded-2xl border border-amber-200 dark:border-amber-500/30 bg-amber-50 dark:bg-amber-500/10 p-5">
          <div class="flex items-center gap-2 text-amber-600 dark:text-amber-400 text-[11px] font-bold uppercase tracking-wider"><AlertCircle class="w-4 h-4" /> À relancer</div>
          <div class="text-3xl font-black text-amber-700 dark:text-amber-300 mt-2">{{ donnees.a_relancer.length }}</div>
        </div>
      </div>

      <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
        <h2 class="font-black text-slate-900 dark:text-white">Revenu mensuel par plan</h2>
        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 mb-3">Seules les écoles actives sont facturées</p>
        <apexchart type="bar" height="280" :options="revenusOptions" :series="revenusSeries" />
      </div>

      <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 dark:border-slate-800">
          <h2 class="font-black text-slate-900 dark:text-white">Détail par plan</h2>
        </div>
        <div class="overflow-x-auto">
          <table class="w-full text-sm">
            <thead>
              <tr class="text-left text-[11px] font-bold uppercase tracking-wider text-slate-400 border-b border-slate-100 dark:border-slate-800">
                <th class="px-5 py-3">Plan</th>
                <th class="px-3 py-3 text-right">Écoles</th>
                <th class="px-3 py-3 text-right">Élèves actifs</th>
                <th class="px-3 py-3 text-right">Prix / mois</th>
                <th class="px-5 py-3 text-right">Revenu / mois</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="p in donnees.par_plan" :key="p.plan" class="border-b border-slate-50 dark:border-slate-800/60 last:border-0">
                <td class="px-5 py-3 font-bold text-slate-800 dark:text-slate-200">{{ p.libelle }}</td>
                <td class="px-3 py-3 text-right text-slate-600 dark:text-slate-300">{{ p.etablissements }}</td>
                <td class="px-3 py-3 text-right text-slate-600 dark:text-slate-300">{{ p.eleves_actifs }}</td>
                <td class="px-3 py-3 text-right text-slate-600 dark:text-slate-300">{{ p.prix_mensuel_fcfa == null ? 'Négocié' : fcfa(p.prix_mensuel_fcfa) }}</td>
                <td class="px-5 py-3 text-right font-bold text-slate-800 dark:text-slate-200">{{ fcfa(p.revenus_mensuels_fcfa) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center gap-2">
          <AlertCircle class="w-4 h-4 text-amber-500" />
          <h2 class="font-black text-slate-900 dark:text-white">Écoles à relancer</h2>
        </div>
        <div v-if="donnees.a_relancer.length === 0" class="px-5 py-10 text-center text-sm text-slate-400">Aucune école à relancer.</div>
        <div v-else class="overflow-x-auto">
          <table class="w-full text-sm">
            <thead>
              <tr class="text-left text-[11px] font-bold uppercase tracking-wider text-slate-400 border-b border-slate-100 dark:border-slate-800">
                <th class="px-5 py-3">Établissement</th>
                <th class="px-3 py-3">Statut</th>
                <th class="px-3 py-3">Plan</th>
                <th class="px-3 py-3 text-right">Élèves actifs</th>
                <th class="px-5 py-3 text-right">Essai restant</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="e in donnees.a_relancer" :key="e.id" class="border-b border-slate-50 dark:border-slate-800/60 last:border-0">
                <td class="px-5 py-3">
                  <div class="font-bold text-slate-800 dark:text-slate-200">{{ e.nom }}</div>
                  <div class="text-[11px] text-slate-400 font-mono">{{ e.code }}</div>
                </td>
                <td class="px-3 py-3 text-slate-600 dark:text-slate-300">{{ e.statut_libelle }}</td>
                <td class="px-3 py-3 text-slate-600 dark:text-slate-300">{{ e.plan_libelle }}</td>
                <td class="px-3 py-3 text-right text-slate-600 dark:text-slate-300">{{ e.eleves_actifs }}</td>
                <td class="px-5 py-3 text-right">
                  <span v-if="e.essai_expire" class="text-red-600 dark:text-red-400 font-bold">Expiré</span>
                  <span v-else-if="e.jours_essai_restants > 0" class="text-amber-600 dark:text-amber-400 font-bold">{{ e.jours_essai_restants }} j</span>
                  <span v-else class="text-slate-400">—</span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </template>

    <!-- Demandes de réabonnement : captures à contrôler, dans l'ordre d'arrivée -->
    <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 overflow-hidden">
      <div class="px-5 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center gap-2">
        <Wallet class="w-4 h-4 text-amber-500" />
        <h2 class="font-black text-slate-900 dark:text-white">Demandes de réabonnement</h2>
        <span v-if="demandesEnAttente.length" class="rounded-full bg-amber-100 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 text-[11px] font-bold px-2 py-0.5">{{ demandesEnAttente.length }} à traiter</span>
        <button class="ml-auto p-1.5 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-400 disabled:opacity-60" :disabled="demandesChargement" @click="chargerDemandes">
          <RefreshCw class="w-4 h-4" :class="demandesChargement && 'animate-spin'" />
        </button>
      </div>

      <div v-if="demandesChargement" class="flex items-center justify-center gap-3 py-10 text-slate-400">
        <Loader2 class="w-5 h-5 animate-spin" /><span class="text-sm font-bold">Chargement…</span>
      </div>
      <div v-else-if="demandes.length === 0" class="px-5 py-10 text-center text-sm text-slate-400">
        Aucune demande de réabonnement.
      </div>
      <div v-else class="overflow-x-auto">
        <table class="w-full text-sm">
          <thead>
            <tr class="text-left text-[11px] font-bold uppercase tracking-wider text-slate-400 border-b border-slate-100 dark:border-slate-800">
              <th class="px-5 py-3">Établissement</th>
              <th class="px-3 py-3">Couverture</th>
              <th class="px-3 py-3 text-right">Montant</th>
              <th class="px-3 py-3">Référence</th>
              <th class="px-3 py-3">Déposée le</th>
              <th class="px-3 py-3">Statut</th>
              <th class="px-5 py-3 text-right">Action</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="d in demandes" :key="d.id" class="border-b border-slate-50 dark:border-slate-800/60 last:border-0">
              <td class="px-5 py-3">
                <div class="font-bold text-slate-800 dark:text-slate-200">{{ d.etablissement?.nom ?? '—' }}</div>
                <div class="text-[11px] text-slate-400 font-mono">{{ d.etablissement?.code }}<span v-if="d.auteur"> · {{ d.auteur }}</span></div>
              </td>
              <td class="px-3 py-3 text-slate-600 dark:text-slate-300">{{ d.plan_libelle }} · {{ d.periode_libelle }}</td>
              <td class="px-3 py-3 text-right font-bold text-slate-800 dark:text-slate-200">{{ fcfa(d.montant_fcfa) }}</td>
              <td class="px-3 py-3 font-mono text-xs text-slate-500 dark:text-slate-400">{{ d.reference_transfert || '—' }}</td>
              <td class="px-3 py-3 text-slate-500 dark:text-slate-400 text-xs">{{ d.cree_le }}</td>
              <td class="px-3 py-3">
                <span class="text-[11px] font-bold uppercase tracking-wider px-2 py-0.5 rounded-full" :class="classeStatutReabonnement(d.statut)">{{ libelleStatutReabonnement(d.statut) }}</span>
                <div v-if="d.motif_rejet" class="text-[11px] text-red-500 mt-1 max-w-[14rem]">{{ d.motif_rejet }}</div>
              </td>
              <td class="px-5 py-3 text-right">
                <button class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 dark:border-slate-700 px-3 py-1.5 text-xs font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors" @click="ouvrirDemande(d)">
                  <Eye class="w-3.5 h-3.5" /> Contrôler
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Comptes ColLyc : ce que chaque école lira avant de verser -->
    <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 overflow-hidden">
      <div class="px-5 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center gap-2">
        <Landmark class="w-4 h-4 text-emerald-500" />
        <h2 class="font-black text-slate-900 dark:text-white">Coordonnées de dépôt</h2>
        <span class="text-xs text-slate-400">affichées aux écoles au moment du réabonnement</span>
      </div>

      <div v-if="depotsChargement" class="flex items-center justify-center gap-3 py-10 text-slate-400">
        <Loader2 class="w-5 h-5 animate-spin" /><span class="text-sm font-bold">Chargement…</span>
      </div>
      <div v-else class="p-5 space-y-3">
        <p v-if="formDepots.length === 0" class="text-xs font-bold text-amber-700 dark:text-amber-300">
          Aucun compte publié : les écoles ne savent pas où verser. Ajoutez au moins un compte.
        </p>

        <div v-for="(ligne, rang) in formDepots" :key="rang" class="flex flex-col sm:flex-row gap-2">
          <input v-model="ligne.label" type="text" maxlength="100" placeholder="Libellé (ex. Moov Money — ColLyc)" class="sm:w-64 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40" />
          <input v-model="ligne.valeur" type="text" maxlength="100" placeholder="Numéro ou compte (ex. +229 97 00 00 01)" class="flex-1 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2.5 text-sm font-mono text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40" />
          <button class="shrink-0 p-2.5 rounded-xl border border-slate-200 dark:border-slate-700 text-slate-400 hover:text-red-500 hover:bg-red-50 dark:hover:bg-red-500/10 transition-colors" :disabled="formDepots.length === 1" @click="retirerLigneDepot(rang)">
            <Trash2 class="w-4 h-4" />
          </button>
        </div>

        <div class="flex items-center justify-between pt-1">
          <button class="inline-flex items-center gap-2 rounded-xl border border-slate-200 dark:border-slate-700 px-3 py-2 text-sm font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors" @click="ajouterLigneDepot">
            <Plus class="w-4 h-4" /> Ajouter un compte
          </button>
          <button class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 px-4 py-2 text-sm font-bold text-white disabled:opacity-60 transition-colors" :disabled="depotsEnregistrement || !depotsComplets" @click="sauvegarderDepots">
            <Loader2 v-if="depotsEnregistrement" class="w-4 h-4 animate-spin" /><Save v-else class="w-4 h-4" /> Enregistrer
          </button>
        </div>
      </div>
    </div>

    <!-- Contrôle d'une demande : la capture à gauche, la décision à droite -->
    <div v-if="demandeOuverte" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-sm p-4" @click.self="fermerDemande()">
      <div class="w-full max-w-3xl max-h-[90vh] overflow-y-auto rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 shadow-2xl">
        <div class="sticky top-0 flex items-center justify-between gap-3 px-5 py-4 border-b border-slate-100 dark:border-slate-800 bg-white dark:bg-slate-900 rounded-t-2xl">
          <div class="min-w-0">
            <div class="flex items-center gap-2">
              <Wallet class="w-5 h-5 text-amber-500 shrink-0" />
              <h2 class="font-black text-slate-900 dark:text-white truncate">Contrôle du versement</h2>
            </div>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 truncate">{{ demandeOuverte.etablissement?.nom }} · {{ demandeOuverte.plan_libelle }} · {{ demandeOuverte.periode_libelle }}</p>
          </div>
          <button class="p-1.5 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-400 shrink-0" :disabled="traitement" @click="fermerDemande()"><X class="w-4 h-4" /></button>
        </div>

        <div class="p-5 grid grid-cols-1 md:grid-cols-2 gap-5">
          <div class="space-y-3">
            <template v-if="demandeOuverte.plan !== 'sur_mesure'">
              <div class="rounded-2xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 flex items-center justify-center min-h-[16rem] overflow-hidden">
                <Loader2 v-if="captureChargement" class="w-5 h-5 animate-spin text-slate-400" />
                <img v-else-if="captureUrl" :src="captureUrl" alt="Capture du virement" class="max-w-full max-h-[22rem] object-contain" />
                <p v-else class="text-xs font-bold text-slate-400 p-4 text-center">Capture indisponible.</p>
              </div>
              <button class="w-full inline-flex items-center justify-center gap-2 rounded-xl border border-slate-200 dark:border-slate-700 px-3 py-2 text-xs font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors disabled:opacity-60" :disabled="!captureUrl" @click="agrandirCapture">
                <Eye class="w-3.5 h-3.5" /> Ouvrir la capture en grand
              </button>
            </template>
            <div v-else class="rounded-2xl border border-amber-200 dark:border-amber-500/30 bg-amber-50 dark:bg-amber-500/10 flex items-center justify-center min-h-[16rem] p-4 text-center">
              <p class="text-sm font-bold text-amber-800 dark:text-amber-300">Demande de devis — aucun versement ni capture requis.</p>
            </div>
          </div>

          <div class="space-y-3">
            <div v-if="erreurTraitement" class="rounded-xl border border-red-200 dark:border-red-500/30 bg-red-50 dark:bg-red-500/10 px-3 py-2">
              <p class="text-xs font-bold text-red-700 dark:text-red-300">{{ erreurTraitement }}</p>
            </div>

            <dl class="rounded-2xl border border-slate-200 dark:border-slate-700 divide-y divide-slate-100 dark:divide-slate-800 text-sm">
              <div class="flex items-center justify-between gap-3 px-4 py-2.5">
                <dt class="text-slate-400 text-xs font-bold uppercase tracking-wider">Montant annoncé</dt>
                <dd class="font-black text-slate-900 dark:text-white">{{ demandeOuverte.montant_fcfa == null ? '— (sur devis)' : fcfa(demandeOuverte.montant_fcfa) }}</dd>
              </div>
              <div v-if="demandeOuverte.plan !== 'sur_mesure'">
                <div class="flex items-center justify-between gap-3 px-4 py-2.5">
                  <dt class="text-slate-400 text-xs font-bold uppercase tracking-wider">Mode</dt>
                  <dd class="text-slate-700 dark:text-slate-200">{{ MODES_PAIEMENT[demandeOuverte.mode_paiement] ?? demandeOuverte.mode_paiement }}</dd>
                </div>
                <div class="flex items-center justify-between gap-3 px-4 py-2.5">
                  <dt class="text-slate-400 text-xs font-bold uppercase tracking-wider">Référence</dt>
                  <dd class="font-mono text-xs text-slate-700 dark:text-slate-200">{{ demandeOuverte.reference_transfert || '—' }}</dd>
                </div>
              </div>
              <div class="flex items-center justify-between gap-3 px-4 py-2.5">
                <dt class="text-slate-400 text-xs font-bold uppercase tracking-wider">Déposée le</dt>
                <dd class="text-slate-700 dark:text-slate-200">{{ demandeOuverte.cree_le }}</dd>
              </div>
              <div class="flex items-center justify-between gap-3 px-4 py-2.5">
                <dt class="text-slate-400 text-xs font-bold uppercase tracking-wider">Par</dt>
                <dd class="text-slate-700 dark:text-slate-200">{{ demandeOuverte.auteur || '—' }}</dd>
              </div>
            </dl>

            <div v-if="demandeOuverte.note" class="rounded-xl border border-slate-200 dark:border-slate-700 p-3">
              <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-1">Note de l'école</p>
              <p class="text-sm text-slate-600 dark:text-slate-300">{{ demandeOuverte.note }}</p>
            </div>

            <div v-if="demandeOuverte.plan === 'sur_mesure' && demandeOuverte.statut === 'en_attente'" class="rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 overflow-hidden">
              <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-700 flex items-center justify-between">
                <div class="text-sm font-bold text-slate-800 dark:text-slate-100">Conseiller IA devis</div>
                <button class="text-xs text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200" @click="chargerConseilDevis">Actualiser</button>
              </div>
              <div class="p-4 space-y-3 text-sm">
                <div v-if="conseillerChargement" class="text-slate-500 dark:text-slate-400">Analyse en cours...</div>
                <div v-else-if="conseilErreur" class="text-red-600 dark:text-red-400">{{ conseilErreur }}</div>
                <template v-else-if="conseilDevis">
                  <div class="text-slate-700 dark:text-slate-200 whitespace-pre-wrap">{{ conseilDevis.analyse }}</div>
                  <div v-if="conseilDevis.points_a_verifier?.length">
                    <div class="text-xs font-bold uppercase tracking-widest text-slate-400 mb-1">Points à vérifier</div>
                    <ul class="list-disc pl-4 space-y-1 text-slate-600 dark:text-slate-300">
                      <li v-for="(p, i) in conseilDevis.points_a_verifier" :key="i">{{ p }}</li>
                    </ul>
                  </div>
                  <div v-if="conseilDevis.questions?.length">
                    <div class="text-xs font-bold uppercase tracking-widest text-slate-400 mb-1">Questions à poser</div>
                    <ul class="list-disc pl-4 space-y-1 text-slate-600 dark:text-slate-300">
                      <li v-for="(q, i) in conseilDevis.questions" :key="i">{{ q }}</li>
                    </ul>
                  </div>
                  <div class="text-xs text-slate-500 dark:text-slate-400">Recommandation : <span class="font-semibold">{{ conseilDevis.recommandation === 'etudier' ? 'Étudier la proposition' : 'Orienter vers le plan minimum' }}</span> — L'opérateur décide et saisit le montant.</div>
                </template>
                <div v-else class="text-slate-500 dark:text-slate-400">Aucun conseil chargé.</div>
              </div>
            </div>

            <div v-if="demandeOuverte.plan === 'sur_mesure' && demandeOuverte.statut === 'en_attente'" class="rounded-xl border border-amber-200 dark:border-amber-500/30 bg-amber-50 dark:bg-amber-500/10 p-3 space-y-2">
              <p class="text-[11px] font-bold uppercase tracking-wider text-amber-700 dark:text-amber-400">Montant négocié (à saisir avant validation)</p>
              <input v-model="montantNego" type="number" min="0" class="w-full rounded-xl border border-amber-200 dark:border-amber-500/30 bg-white dark:bg-slate-900 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-amber-500/40" placeholder="Ex. 85000" />
              <p class="text-xs text-amber-700 dark:text-amber-300">Le montant sera enregistré sur la demande et encaissé à la validation.</p>
              <p v-if="demandeOuverte.etablissement?.eleves_actifs != null" class="text-xs font-bold text-amber-800 dark:text-amber-300">
                Effectif actif de l'école : {{ demandeOuverte.etablissement.eleves_actifs }} élèves.
              </p>
            </div>

            <div v-if="demandeOuverte.statut !== 'en_attente'" class="rounded-xl border border-slate-200 dark:border-slate-700 p-3">
              <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-1">Déjà traitée</p>
              <p class="text-sm text-slate-600 dark:text-slate-300">
                {{ libelleStatutReabonnement(demandeOuverte.statut) }}<span v-if="demandeOuverte.traite_le"> le {{ demandeOuverte.traite_le }}</span><span v-if="demandeOuverte.traiteur"> par {{ demandeOuverte.traiteur }}</span>.
              </p>
            </div>

            <div v-if="refusOuvert" class="rounded-xl border border-red-200 dark:border-red-500/30 bg-red-50 dark:bg-red-500/10 p-3 space-y-2">
              <p class="text-[11px] font-bold uppercase tracking-wider text-red-600 dark:text-red-400">Motif du refus (transmis à l'école)</p>
              <textarea v-model="motifRefus" rows="3" maxlength="255" class="w-full rounded-xl border border-red-200 dark:border-red-500/30 bg-white dark:bg-slate-900 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-red-500/40" placeholder="Ex. Le versement n'apparaît pas sur le relevé."></textarea>
            </div>
          </div>
        </div>

        <div class="sticky bottom-0 flex flex-wrap items-center justify-end gap-2 px-5 py-4 border-t border-slate-100 dark:border-slate-800 bg-white dark:bg-slate-900 rounded-b-2xl">
          <template v-if="demandeOuverte.statut === 'en_attente'">
            <template v-if="!refusOuvert">
              <button class="rounded-xl px-4 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800" :disabled="traitement" @click="fermerDemande()">Fermer</button>
              <button class="inline-flex items-center gap-2 rounded-xl border border-red-200 dark:border-red-500/40 px-4 py-2.5 text-sm font-bold text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-500/10 transition-colors disabled:opacity-60" :disabled="traitement" @click="refusOuvert = true">
                <XCircle class="w-4 h-4" /> Refuser
              </button>
              <button class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white disabled:opacity-60 transition-colors" :disabled="traitement || captureChargement" @click="validerDemande">
                <Loader2 v-if="traitement" class="w-4 h-4 animate-spin" /><CheckCircle2 v-else class="w-4 h-4" /> Valider &amp; activer
              </button>
            </template>
            <template v-else>
              <button class="rounded-xl px-4 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800" :disabled="traitement" @click="refusOuvert = false">Retour</button>
              <button class="inline-flex items-center gap-2 rounded-xl bg-red-600 hover:bg-red-700 px-4 py-2.5 text-sm font-bold text-white disabled:opacity-60 transition-colors" :disabled="traitement || motifRefus.trim().length < 3" @click="refuserDemande">
                <Loader2 v-if="traitement" class="w-4 h-4 animate-spin" /><XCircle v-else class="w-4 h-4" /> Confirmer le refus
              </button>
            </template>
          </template>
          <button v-else class="rounded-xl px-4 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800" :disabled="traitement" @click="fermerDemande()">Fermer</button>
        </div>
      </div>
    </div>
  </div>
</template>
