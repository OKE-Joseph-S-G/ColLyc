<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { api, ouvrirPdfUrl } from '../services/api.js'
import { toastSucces, toastErreur } from '../stores/toasts.js'
import UiModal from '../components/ui/UiModal.vue'
import {
  Wallet, Receipt, AlertTriangle, Plus, Trash2, Loader2, Search, Download,
  TrendingUp, TrendingDown, Coins, Users, Banknote, CalendarDays, Send, ArrowRightLeft,
} from '@lucide/vue'

const onglet = ref('tableau')
const chargement = ref(true)
const enCours = ref(false)
const erreur = ref('')

const tableau = ref(null)
const paiements = ref([])
const impayes = ref([])
const depenses = ref([])
const depensesResume = ref({ total: 0, par_categorie: [] })
const classes = ref([])
const eleves = ref([])
const frais = ref([])
const categories = ref([])
const modesPaiement = ref([])

const filtreClasse = ref('')
const rechercheEleve = ref('')
const pageImpayes = ref(1)
const metaImpayes = ref({ total: 0, derniere_page: 1 })
const totalRestant = ref(0)
const rappelEnCours = ref(false)

const filtreDepense = reactive({ date_debut: '', date_fin: '', categorie: '' })

const paiementOuvert = ref(false)
const nouveauPaiement = reactive({
  eleve_id: '', frais_id: '', montant: 0,
  date_paiement: new Date().toISOString().slice(0, 10),
  mode_paiement: 'especes', reference: '',
})

const depenseOuverte = ref(false)
const nouvelleDepense = reactive({
  categorie: 'fournitures', libelle: '', montant: 0,
  date_depense: new Date().toISOString().slice(0, 10),
  mode_paiement: 'especes', reference: '',
})

const today = new Date().toISOString().slice(0, 10)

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
  const q = rechercheEleve.value.trim().toLowerCase()
  if (!q) return eleves.value
  return eleves.value.filter((e) =>
    (e.nom || '').toLowerCase().includes(q)
    || (e.prenoms || '').toLowerCase().includes(q)
    || (e.matricule || '').toLowerCase().includes(q))
})

const paiementsFiltres = computed(() => {
  const q = rechercheEleve.value.trim().toLowerCase()
  if (!q) return paiements.value
  return paiements.value.filter((p) =>
    (p.eleve_nom || '').toLowerCase().includes(q)
    || (p.matricule || '').toLowerCase().includes(q))
})

const maxJournal = computed(() => {
  const lignes = tableau.value?.journal_caisse ?? []
  return Math.max(1, ...lignes.map((j) => Math.max(j.entrees, j.sorties)))
})

const tauxRecouvrement = computed(() => tableau.value?.recouvrement?.taux_recouvrement ?? 0)

async function chargerTableau () {
  chargement.value = true
  erreur.value = ''
  try {
    tableau.value = await api.get('/espace-comptable')
    categories.value = tableau.value.categories ?? []
    modesPaiement.value = tableau.value.modes_paiement ?? []
  } catch (e) {
    erreur.value = e.message
  } finally {
    chargement.value = false
  }
}

async function chargerPaiements () {
  chargement.value = true
  try {
    const params = new URLSearchParams()
    if (filtreClasse.value) params.set('classe_id', filtreClasse.value)
    const q = params.toString()
    const r = await api.get('/paiements' + (q ? '?' + q : ''))
    paiements.value = r.data || []
  } catch (e) { toastErreur(e.message) } finally { chargement.value = false }
}

async function chargerImpayes () {
  chargement.value = true
  try {
    const params = new URLSearchParams()
    if (filtreClasse.value) params.set('classe_id', filtreClasse.value)
    params.set('page', pageImpayes.value)
    const r = await api.get('/paiements/impayes?' + params.toString())
    impayes.value = r.data || []
    metaImpayes.value = r.meta ?? { total: impayes.value.length, derniere_page: 1 }
    totalRestant.value = r.total_restant ?? impayes.value.reduce((s, i) => s + (i.restant || 0), 0)
  } catch (e) { toastErreur(e.message) } finally { chargement.value = false }
}

async function chargerDepenses () {
  chargement.value = true
  try {
    const params = new URLSearchParams()
    if (filtreDepense.date_debut) params.set('date_debut', filtreDepense.date_debut)
    if (filtreDepense.date_fin) params.set('date_fin', filtreDepense.date_fin)
    if (filtreDepense.categorie) params.set('categorie', filtreDepense.categorie)
    const q = params.toString()
    const r = await api.get('/depenses' + (q ? '?' + q : ''))
    depenses.value = r.data || []
    depensesResume.value = { total: r.total ?? 0, par_categorie: r.par_categorie ?? [] }
    categories.value = r.categories ?? categories.value
    modesPaiement.value = r.modes_paiement ?? modesPaiement.value
  } catch (e) { toastErreur(e.message) } finally { chargement.value = false }
}

async function chargerClasses () {
  try {
    const r = await api.get('/classes')
    classes.value = r.data || []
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
    eleves.value = tous
  } catch { /* silencieux */ }
}

async function chargerFrais () {
  try {
    const r = await api.get('/frais')
    frais.value = r.data || []
  } catch { /* silencieux */ }
}

function ouvrirPaiement () {
  Object.assign(nouveauPaiement, {
    eleve_id: '', frais_id: '', montant: 0, date_paiement: today, mode_paiement: 'especes', reference: '',
  })
  paiementOuvert.value = true
}

function choisirFrais () {
  const f = frais.value.find((x) => String(x.id) === String(nouveauPaiement.frais_id))
  if (f) nouveauPaiement.montant = f.montant
}

async function encaisser () {
  enCours.value = true
  try {
    const payload = {
      eleve_id: nouveauPaiement.eleve_id,
      frais_id: nouveauPaiement.frais_id,
      montant: nouveauPaiement.montant,
      date_paiement: nouveauPaiement.date_paiement,
      mode_paiement: nouveauPaiement.mode_paiement,
    }
    if (nouveauPaiement.reference) payload.reference = nouveauPaiement.reference
    const r = await api.post('/paiements', payload)
    toastSucces('Paiement encaissé. Reçu n° ' + (r.data?.recu_numero || ''))
    paiementOuvert.value = false
    await Promise.all([chargerPaiements(), chargerTableau()])
  } catch (e) { toastErreur(e.message) } finally { enCours.value = false }
}

function ouvrirDepense () {
  Object.assign(nouvelleDepense, {
    categorie: 'fournitures', libelle: '', montant: 0, date_depense: today, mode_paiement: 'especes', reference: '',
  })
  depenseOuverte.value = true
}

async function enregistrerDepense () {
  enCours.value = true
  try {
    const payload = { ...nouvelleDepense }
    if (!payload.reference) delete payload.reference
    await api.post('/depenses', payload)
    toastSucces('Dépense enregistrée.')
    depenseOuverte.value = false
    await Promise.all([chargerDepenses(), chargerTableau()])
  } catch (e) { toastErreur(e.message) } finally { enCours.value = false }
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
  if (rappelEnCours.value) return
  const question = eleveId
    ? 'Envoyer un rappel immédiat à cette famille ?'
    : 'Envoyer un rappel immédiat à toutes les familles en retard ?'
  if (!confirm(question)) return
  rappelEnCours.value = true
  try {
    const r = await api.post('/paiements/impayes/rappels', eleveId ? { eleve_id: eleveId } : {})
    toastSucces(r.message)
  } catch (e) { toastErreur(e.message) } finally { rappelEnCours.value = false }
}

function telechargerRecu (id) {
  ouvrirPdfUrl(`/paiements/${id}/recu`)
}

function pageImpayesPrecedente () {
  if (pageImpayes.value <= 1) return
  pageImpayes.value--
  chargerImpayes()
}

function pageImpayesSuivante () {
  if (pageImpayes.value >= (metaImpayes.value.derniere_page ?? 1)) return
  pageImpayes.value++
  chargerImpayes()
}

function changerOnglet (nom) {
  onglet.value = nom
  if (nom === 'tableau') chargerTableau()
  else if (nom === 'encaissements') chargerPaiements()
  else if (nom === 'impayes') chargerImpayes()
  else if (nom === 'depenses') chargerDepenses()
}

onMounted(() => {
  chargerClasses()
  chargerEleves()
  chargerFrais()
  chargerTableau()
})
</script>

<template>
  <div class="space-y-6">
    <!-- En-tête -->
    <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-5">
      <div class="flex items-center gap-3">
        <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-emerald-500 to-teal-600 text-white flex items-center justify-center shadow-lg shadow-emerald-600/25">
          <Wallet class="w-6 h-6" />
        </div>
        <div>
          <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-slate-900 dark:text-white">Espace comptable</h1>
          <p class="text-slate-500 dark:text-slate-400 mt-0.5 text-sm font-medium">
            Encaissements, impayés, dépenses et caisse de l'établissement.
            <span v-if="tableau?.annee" class="font-bold text-slate-600 dark:text-slate-300">Année {{ tableau.annee.libelle }}</span>
          </p>
        </div>
      </div>
      <div class="flex gap-3">
        <button
          class="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 hover:from-emerald-600 hover:to-teal-700 text-white px-5 py-2.5 text-sm font-bold shadow-lg shadow-emerald-600/30 transition-all"
          @click="ouvrirPaiement"
        >
          <Plus class="w-4 h-4" /> Encaisser
        </button>
        <button
          class="inline-flex items-center gap-2 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-4 py-2.5 text-sm font-bold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors"
          @click="ouvrirDepense"
        >
          <TrendingDown class="w-4 h-4" /> Dépense
        </button>
      </div>
    </div>

    <div v-if="erreur" class="flex items-center gap-3 rounded-2xl border border-red-200 dark:border-red-500/30 bg-red-50 dark:bg-red-500/10 px-4 py-3">
      <AlertTriangle class="w-5 h-5 text-red-600 dark:text-red-400 shrink-0" />
      <p class="text-sm font-bold text-red-800 dark:text-red-300">{{ erreur }}</p>
    </div>

    <!-- Onglets -->
    <div class="flex flex-wrap gap-2 p-1.5 bg-slate-100/80 dark:bg-slate-800/50 rounded-2xl w-fit border border-slate-200 dark:border-slate-700">
      <button
        v-for="t in [
          { id: 'tableau', label: 'Tableau de bord', icone: Wallet },
          { id: 'encaissements', label: 'Encaissements', icone: Receipt },
          { id: 'impayes', label: 'Impayés & relances', icone: AlertTriangle },
          { id: 'depenses', label: 'Dépenses', icone: TrendingDown },
        ]"
        :key="t.id"
        class="flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-bold transition-all"
        :class="onglet === t.id
          ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-sm border border-slate-200 dark:border-slate-600'
          : 'text-slate-500 dark:text-slate-400 hover:text-slate-700 dark:hover:text-slate-200'"
        @click="changerOnglet(t.id)"
      >
        <component :is="t.icone" class="w-4 h-4" /> {{ t.label }}
      </button>
    </div>

    <div v-if="chargement && !tableau" class="flex justify-center py-12">
      <Loader2 class="w-8 h-8 text-emerald-500 animate-spin" />
    </div>

    <!-- TABLEAU DE BORD -->
    <div v-else-if="onglet === 'tableau' && tableau" class="space-y-6">
      <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
          <div class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-slate-400">
            <TrendingUp class="w-4 h-4 text-emerald-500" /> Encaissé aujourd'hui
          </div>
          <div class="mt-2 text-2xl font-black text-slate-900 dark:text-white tabular-nums">{{ fmtCourt(tableau.aujourd_hui.encaissements) }}</div>
          <div class="text-[11px] text-slate-400 mt-1">FCFA · {{ jourCourt(tableau.aujourd_hui.date) }}</div>
        </div>

        <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
          <div class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-slate-400">
            <TrendingDown class="w-4 h-4 text-red-500" /> Dépensé aujourd'hui
          </div>
          <div class="mt-2 text-2xl font-black text-slate-900 dark:text-white tabular-nums">{{ fmtCourt(tableau.aujourd_hui.depenses) }}</div>
          <div class="text-[11px] text-slate-400 mt-1">FCFA · {{ jourCourt(tableau.aujourd_hui.date) }}</div>
        </div>

        <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
          <div class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-slate-400">
            <Coins class="w-4 h-4 text-emerald-500" /> Solde du jour
          </div>
          <div class="mt-2 text-2xl font-black tabular-nums" :class="tableau.aujourd_hui.solde >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-red-600 dark:text-red-400'">
            {{ fmtCourt(tableau.aujourd_hui.solde) }}
          </div>
          <div class="text-[11px] text-slate-400 mt-1">FCFA · espèces et banque confondus</div>
        </div>

        <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
          <div class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-slate-400">
            <Users class="w-4 h-4 text-amber-500" /> Recouvrement
          </div>
          <div class="mt-2 text-2xl font-black text-slate-900 dark:text-white tabular-nums">{{ tauxRecouvrement }} %</div>
          <div class="text-[11px] text-slate-400 mt-1">{{ tableau.recouvrement.eleves_impayes }} élève(s) avec un reste à payer</div>
        </div>
      </div>

      <!-- Journal de caisse 14 jours -->
      <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
          <div>
            <h2 class="font-black text-slate-900 dark:text-white flex items-center gap-2">
              <ArrowRightLeft class="w-5 h-5 text-slate-400" /> Journal de caisse — 14 derniers jours
            </h2>
            <p class="text-xs text-slate-400 mt-0.5">Entrées en vert, sorties en rouge.</p>
          </div>
          <div class="flex items-center gap-4 text-[11px] font-bold">
            <span class="flex items-center gap-1.5 text-emerald-600 dark:text-emerald-400"><span class="w-2.5 h-2.5 rounded-sm bg-emerald-500"></span> Entrées</span>
            <span class="flex items-center gap-1.5 text-red-500"><span class="w-2.5 h-2.5 rounded-sm bg-red-500"></span> Sorties</span>
          </div>
        </div>

        <div class="flex items-end gap-1.5 sm:gap-2 h-44 overflow-x-auto pb-1">
          <div v-for="j in tableau.journal_caisse" :key="j.jour" class="flex-1 min-w-[26px] flex flex-col items-center justify-end h-full gap-1">
            <div class="w-full flex items-end justify-center gap-0.5 h-36">
              <div
                class="w-1/2 max-w-[10px] rounded-t bg-emerald-500/80 hover:bg-emerald-500 transition-colors"
                :style="{ height: Math.max(2, (j.entrees / maxJournal) * 100) + '%' }"
                :title="'Entrées : ' + fmt(j.entrees)"
              ></div>
              <div
                class="w-1/2 max-w-[10px] rounded-t bg-red-500/80 hover:bg-red-500 transition-colors"
                :style="{ height: Math.max(2, (j.sorties / maxJournal) * 100) + '%' }"
                :title="'Sorties : ' + fmt(j.sorties)"
              ></div>
            </div>
            <span class="text-[9px] font-bold text-slate-400 whitespace-nowrap">{{ jourCourt(j.jour) }}</span>
            <span class="text-[9px] font-black tabular-nums" :class="j.solde >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-red-500'">
              {{ j.solde >= 0 ? '+' : '' }}{{ fmtCourt(j.solde) }}
            </span>
          </div>
        </div>
      </div>

      <!-- Recouvrement + répartition -->
      <div class="grid gap-4 lg:grid-cols-2">
        <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
          <h2 class="font-black text-slate-900 dark:text-white mb-4">Recouvrement de l'année</h2>
          <div class="space-y-3 text-sm">
            <div class="flex items-center justify-between">
              <span class="text-slate-500 dark:text-slate-400">Attendu</span>
              <span class="font-bold tabular-nums text-slate-900 dark:text-white">{{ fmt(tableau.recouvrement.total_attendu) }}</span>
            </div>
            <div class="flex items-center justify-between">
              <span class="text-slate-500 dark:text-slate-400">Encaissé</span>
              <span class="font-bold tabular-nums text-emerald-600 dark:text-emerald-400">{{ fmt(tableau.recouvrement.total_paye) }}</span>
            </div>
            <div class="flex items-center justify-between">
              <span class="text-slate-500 dark:text-slate-400">Reste dû</span>
              <span class="font-bold tabular-nums text-red-600 dark:text-red-400">{{ fmt(tableau.recouvrement.total_restant) }}</span>
            </div>
          </div>
          <div class="mt-4 h-3 rounded-full bg-slate-100 dark:bg-slate-800 overflow-hidden">
            <div class="h-full rounded-full bg-gradient-to-r from-emerald-500 to-teal-500 transition-all duration-700" :style="{ width: Math.min(100, tauxRecouvrement) + '%' }"></div>
          </div>
          <p class="mt-2 text-xs text-slate-400">{{ tableau.recouvrement.eleves }} élèves inscrits · {{ tableau.recouvrement.eleves_impayes }} en retard.</p>
        </div>

        <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
          <h2 class="font-black text-slate-900 dark:text-white mb-4">Répartition des encaissements</h2>
          <div v-if="tableau.repartition_modes.length === 0" class="text-sm text-slate-400">Aucun encaissement sur l'année.</div>
          <div v-else class="space-y-2">
            <div v-for="m in tableau.repartition_modes" :key="m.mode_paiement" class="flex items-center justify-between text-sm">
              <span class="flex items-center gap-2 text-slate-600 dark:text-slate-300">
                <Banknote class="w-4 h-4 text-slate-400" /> {{ libelleMode(m.mode_paiement) }}
                <span class="text-[10px] font-bold text-slate-400">({{ m.nombre }})</span>
              </span>
              <span class="font-bold tabular-nums text-slate-900 dark:text-white">{{ fmt(m.total) }}</span>
            </div>
          </div>
        </div>
      </div>

      <!-- Derniers mouvements -->
      <div class="grid gap-4 lg:grid-cols-2">
        <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 overflow-hidden">
          <div class="px-5 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
            <h2 class="font-black text-slate-900 dark:text-white">Derniers encaissements</h2>
            <button class="text-xs font-bold text-emerald-600 dark:text-emerald-400" @click="changerOnglet('encaissements')">Tout voir</button>
          </div>
          <div v-if="tableau.derniers_paiements.length === 0" class="px-5 py-8 text-center text-sm text-slate-400">Aucun paiement.</div>
          <div v-else class="divide-y divide-slate-100 dark:divide-slate-800">
            <div v-for="p in tableau.derniers_paiements" :key="p.id" class="px-5 py-3 flex items-center justify-between gap-3">
              <div class="min-w-0">
                <div class="text-sm font-bold text-slate-800 dark:text-slate-200 truncate">{{ p.eleve_nom }}</div>
                <div class="text-[11px] text-slate-400 truncate">{{ p.frais_libelle }} · {{ jourCourt(p.date_paiement) }} · {{ libelleMode(p.mode_paiement) }}</div>
              </div>
              <div class="text-right shrink-0">
                <div class="text-sm font-black text-emerald-600 dark:text-emerald-400 tabular-nums">{{ fmtCourt(p.montant) }}</div>
                <div class="text-[10px] text-slate-400">{{ p.recu_numero }}</div>
              </div>
            </div>
          </div>
        </div>

        <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 overflow-hidden">
          <div class="px-5 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
            <h2 class="font-black text-slate-900 dark:text-white">Dernières dépenses</h2>
            <button class="text-xs font-bold text-emerald-600 dark:text-emerald-400" @click="changerOnglet('depenses')">Tout voir</button>
          </div>
          <div v-if="tableau.dernieres_depenses.length === 0" class="px-5 py-8 text-center text-sm text-slate-400">Aucune dépense.</div>
          <div v-else class="divide-y divide-slate-100 dark:divide-slate-800">
            <div v-for="d in tableau.dernieres_depenses" :key="d.id" class="px-5 py-3 flex items-center justify-between gap-3">
              <div class="min-w-0">
                <div class="text-sm font-bold text-slate-800 dark:text-slate-200 truncate">{{ d.libelle }}</div>
                <div class="text-[11px] text-slate-400 truncate">{{ d.categorie_libelle }} · {{ jourCourt(d.date_depense) }}</div>
              </div>
              <div class="text-sm font-black text-red-600 dark:text-red-400 tabular-nums shrink-0">-{{ fmtCourt(d.montant) }}</div>
            </div>
          </div>
        </div>
      </div>

      <!-- Échéances proches -->
      <div v-if="tableau.echeances_proches.length" class="rounded-2xl border border-amber-200 dark:border-amber-500/30 bg-amber-50 dark:bg-amber-500/10 p-5">
        <h2 class="font-black text-amber-900 dark:text-amber-300 flex items-center gap-2 mb-3">
          <CalendarDays class="w-5 h-5" /> Échéances dans les 30 prochains jours
        </h2>
        <div class="flex flex-wrap gap-2">
          <span v-for="e in tableau.echeances_proches" :key="e.id" class="inline-flex items-center gap-2 rounded-xl bg-white dark:bg-slate-900 border border-amber-200 dark:border-amber-500/30 px-3 py-1.5 text-xs font-bold text-amber-800 dark:text-amber-300">
            {{ e.libelle }} · {{ fmtCourt(e.montant) }} FCFA · {{ jourCourt(e.echeance) }}
          </span>
        </div>
      </div>
    </div>

    <!-- ENCAISSEMENTS -->
    <div v-else-if="onglet === 'encaissements'" class="space-y-5">
      <div class="flex flex-wrap gap-3 items-center">
        <select v-model="filtreClasse" class="px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none" @change="chargerPaiements">
          <option value="">Toutes les classes</option>
          <option v-for="c in classes" :key="c.id" :value="c.id">{{ c.nom }}</option>
        </select>
        <div class="relative">
          <Search class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
          <input v-model="rechercheEleve" placeholder="Rechercher un élève..." class="pl-9 pr-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none w-64" />
        </div>
        <button
          class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white transition-colors"
          @click="ouvrirPaiement"
        >
          <Plus class="w-4 h-4" /> Encaisser un paiement
        </button>
      </div>

      <div v-if="paiementsFiltres.length === 0" class="rounded-3xl border border-dashed border-slate-300 dark:border-slate-700 bg-white/50 dark:bg-slate-900/50 p-16 text-center">
        <Receipt class="w-7 h-7 text-slate-400 mx-auto mb-3" />
        <p class="text-slate-600 dark:text-slate-300 font-bold">Aucun paiement enregistré.</p>
      </div>
      <div v-else class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl overflow-hidden">
        <div class="overflow-x-auto">
          <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-500 uppercase tracking-wider">
              <tr>
                <th class="px-4 py-3.5">Date</th>
                <th class="px-4 py-3.5">Élève</th>
                <th class="px-4 py-3.5">Frais</th>
                <th class="px-4 py-3.5">Mode</th>
                <th class="px-4 py-3.5 text-right">Montant</th>
                <th class="px-4 py-3.5">Reçu</th>
                <th class="px-4 py-3.5 text-center">Action</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
              <tr v-for="p in paiementsFiltres" :key="p.id" class="hover:bg-emerald-50/40 dark:hover:bg-emerald-500/5 transition-colors">
                <td class="px-4 py-3 tabular-nums text-slate-500 dark:text-slate-400">{{ jourCourt(p.date_paiement) }}</td>
                <td class="px-4 py-3">
                  <div class="font-bold text-slate-900 dark:text-white">{{ p.eleve_nom }}</div>
                  <div class="text-[11px] text-slate-400">{{ p.matricule }}</div>
                </td>
                <td class="px-4 py-3 text-slate-600 dark:text-slate-300">{{ p.frais_libelle }}</td>
                <td class="px-4 py-3 text-slate-500 dark:text-slate-400">{{ libelleMode(p.mode_paiement) }}</td>
                <td class="px-4 py-3 text-right font-black text-emerald-600 dark:text-emerald-400 tabular-nums">{{ fmtCourt(p.montant) }}</td>
                <td class="px-4 py-3 text-xs text-slate-400">{{ p.recu_numero }}</td>
                <td class="px-4 py-3 text-center">
                  <button class="p-2 rounded-xl text-slate-400 hover:text-emerald-600 hover:bg-emerald-100 dark:hover:bg-emerald-500/10 transition-colors" title="Télécharger le reçu" @click="telechargerRecu(p.id)">
                    <Download class="w-4 h-4" />
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- IMPAYÉS -->
    <div v-else-if="onglet === 'impayes'" class="space-y-5">
      <div class="flex flex-wrap items-center gap-3">
        <select v-model="filtreClasse" class="px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none" @change="pageImpayes = 1; chargerImpayes()">
          <option value="">Toutes les classes</option>
          <option v-for="c in classes" :key="c.id" :value="c.id">{{ c.nom }}</option>
        </select>
        <div class="rounded-xl bg-red-50 dark:bg-red-500/10 border border-red-200 dark:border-red-500/30 px-4 py-2.5 text-sm font-bold text-red-700 dark:text-red-300">
          Reste dû : {{ fmt(totalRestant) }}
        </div>
        <button
          class="inline-flex items-center gap-2 rounded-xl bg-amber-500 hover:bg-amber-600 px-4 py-2.5 text-sm font-bold text-white transition-colors disabled:opacity-60"
          :disabled="rappelEnCours"
          @click="relancerImpayes()"
        >
          <Loader2 v-if="rappelEnCours" class="w-4 h-4 animate-spin" /><Send v-else class="w-4 h-4" /> Relancer toutes les familles
        </button>
      </div>

      <div v-if="impayes.length === 0" class="rounded-3xl border border-dashed border-slate-300 dark:border-slate-700 bg-white/50 dark:bg-slate-900/50 p-16 text-center">
        <AlertTriangle class="w-7 h-7 text-slate-400 mx-auto mb-3" />
        <p class="text-slate-600 dark:text-slate-300 font-bold">Aucun impayé pour cette sélection.</p>
      </div>
      <div v-else class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl overflow-hidden">
        <div class="overflow-x-auto">
          <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-500 uppercase tracking-wider">
              <tr>
                <th class="px-4 py-3.5">Matricule</th>
                <th class="px-4 py-3.5">Élève</th>
                <th class="px-4 py-3.5">Classe</th>
                <th class="px-4 py-3.5 text-right">Attendu</th>
                <th class="px-4 py-3.5 text-right">Payé</th>
                <th class="px-4 py-3.5 text-right">Restant</th>
                <th class="px-4 py-3.5 text-center">Relance</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
              <tr v-for="i in impayes" :key="i.eleve_id" class="hover:bg-amber-50/40 dark:hover:bg-amber-500/5 transition-colors">
                <td class="px-4 py-3 text-xs text-slate-400">{{ i.matricule }}</td>
                <td class="px-4 py-3 font-bold text-slate-900 dark:text-white">{{ i.nom }} {{ i.prenoms }}</td>
                <td class="px-4 py-3 text-slate-500 dark:text-slate-400">{{ i.classe ?? '—' }}</td>
                <td class="px-4 py-3 text-right tabular-nums text-slate-600 dark:text-slate-300">{{ fmtCourt(i.total_frais) }}</td>
                <td class="px-4 py-3 text-right tabular-nums text-emerald-600 dark:text-emerald-400">{{ fmtCourt(i.paye) }}</td>
                <td class="px-4 py-3 text-right tabular-nums font-black text-red-600 dark:text-red-400">{{ fmtCourt(i.restant) }}</td>
                <td class="px-4 py-3 text-center">
                  <button
                    class="inline-flex items-center gap-1 rounded-lg border border-amber-200 dark:border-amber-500/30 px-2.5 py-1.5 text-[11px] font-bold text-amber-700 dark:text-amber-300 hover:bg-amber-50 dark:hover:bg-amber-500/10 transition-colors disabled:opacity-50"
                    :disabled="rappelEnCours"
                    @click="relancerImpayes(i.eleve_id)"
                  >
                    <Send class="w-3 h-3" /> Relancer
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <div class="flex items-center justify-between px-4 py-3 border-t border-slate-100 dark:border-slate-800 text-xs font-bold text-slate-500">
          <span>Page {{ metaImpayes.page ?? pageImpayes }} / {{ metaImpayes.derniere_page ?? 1 }} · {{ metaImpayes.total ?? impayes.length }} élève(s)</span>
          <div class="flex gap-2">
            <button class="rounded-lg border border-slate-200 dark:border-slate-700 px-3 py-1.5 disabled:opacity-40" :disabled="pageImpayes <= 1" @click="pageImpayesPrecedente">Précédent</button>
            <button class="rounded-lg border border-slate-200 dark:border-slate-700 px-3 py-1.5 disabled:opacity-40" :disabled="pageImpayes >= (metaImpayes.derniere_page ?? 1)" @click="pageImpayesSuivante">Suivant</button>
          </div>
        </div>
      </div>
    </div>

    <!-- DÉPENSES -->
    <div v-else-if="onglet === 'depenses'" class="space-y-5">
      <div class="flex flex-wrap items-end gap-3">
        <label class="block">
          <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Du</span>
          <input v-model="filtreDepense.date_debut" type="date" class="mt-1 block px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none" />
        </label>
        <label class="block">
          <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Au</span>
          <input v-model="filtreDepense.date_fin" type="date" class="mt-1 block px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none" />
        </label>
        <label class="block">
          <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Catégorie</span>
          <select v-model="filtreDepense.categorie" class="mt-1 block px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none">
            <option value="">Toutes</option>
            <option v-for="c in categories" :key="c.value" :value="c.value">{{ c.label }}</option>
          </select>
        </label>
        <button class="inline-flex items-center gap-2 rounded-xl border border-slate-200 dark:border-slate-700 px-4 py-2.5 text-sm font-bold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors" @click="chargerDepenses">
          Filtrer
        </button>
        <button class="inline-flex items-center gap-2 rounded-xl bg-red-600 hover:bg-red-700 px-4 py-2.5 text-sm font-bold text-white transition-colors" @click="ouvrirDepense">
          <Plus class="w-4 h-4" /> Nouvelle dépense
        </button>
      </div>

      <div class="grid gap-4 sm:grid-cols-2">
        <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
          <div class="text-xs font-bold uppercase tracking-wider text-slate-400">Total sur la sélection</div>
          <div class="mt-2 text-2xl font-black text-red-600 dark:text-red-400 tabular-nums">{{ fmt(depensesResume.total) }}</div>
        </div>
        <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
          <div class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-2">Par catégorie</div>
          <div v-if="depensesResume.par_categorie.length === 0" class="text-sm text-slate-400">Aucune dépense sur la période.</div>
          <div v-else class="space-y-1.5 max-h-28 overflow-y-auto">
            <div v-for="c in depensesResume.par_categorie" :key="c.categorie" class="flex items-center justify-between text-sm">
              <span class="text-slate-600 dark:text-slate-300">{{ c.libelle }}</span>
              <span class="font-bold tabular-nums text-slate-900 dark:text-white">{{ fmtCourt(c.total) }}</span>
            </div>
          </div>
        </div>
      </div>

      <div v-if="depenses.length === 0" class="rounded-3xl border border-dashed border-slate-300 dark:border-slate-700 bg-white/50 dark:bg-slate-900/50 p-16 text-center">
        <TrendingDown class="w-7 h-7 text-slate-400 mx-auto mb-3" />
        <p class="text-slate-600 dark:text-slate-300 font-bold">Aucune dépense enregistrée.</p>
      </div>
      <div v-else class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl overflow-hidden">
        <div class="overflow-x-auto">
          <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-500 uppercase tracking-wider">
              <tr>
                <th class="px-4 py-3.5">Date</th>
                <th class="px-4 py-3.5">Catégorie</th>
                <th class="px-4 py-3.5">Libellé</th>
                <th class="px-4 py-3.5">Mode</th>
                <th class="px-4 py-3.5">Auteur</th>
                <th class="px-4 py-3.5 text-right">Montant</th>
                <th class="px-4 py-3.5 text-center">Action</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
              <tr v-for="d in depenses" :key="d.id" class="hover:bg-red-50/30 dark:hover:bg-red-500/5 transition-colors">
                <td class="px-4 py-3 tabular-nums text-slate-500 dark:text-slate-400">{{ jourCourt(d.date_depense) }}</td>
                <td class="px-4 py-3">
                  <span class="inline-flex px-2.5 py-0.5 rounded-full text-[10px] font-black bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-700">
                    {{ d.categorie_libelle }}
                  </span>
                </td>
                <td class="px-4 py-3 font-bold text-slate-900 dark:text-white">
                  {{ d.libelle }}
                  <span v-if="d.reference" class="block text-[11px] font-normal text-slate-400">Réf. {{ d.reference }}</span>
                </td>
                <td class="px-4 py-3 text-slate-500 dark:text-slate-400">{{ libelleMode(d.mode_paiement) }}</td>
                <td class="px-4 py-3 text-xs text-slate-400">{{ d.auteur ?? '—' }}</td>
                <td class="px-4 py-3 text-right font-black text-red-600 dark:text-red-400 tabular-nums">-{{ fmtCourt(d.montant) }}</td>
                <td class="px-4 py-3 text-center">
                  <button class="p-2 rounded-xl text-slate-400 hover:text-red-500 hover:bg-red-100 dark:hover:bg-red-500/10 transition-colors" title="Supprimer" @click="supprimerDepense(d)">
                    <Trash2 class="w-4 h-4" />
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- MODALE ENCAISSEMENT -->
    <UiModal :ouvert="paiementOuvert" @fermer="!enCours && (paiementOuvert = false)" titre="Encaisser un paiement" sous-titre="Le reçu est émis automatiquement et reste consultable par la famille.">
      <form class="space-y-4" @submit.prevent="encaisser">
        <label class="block">
          <span class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Élève</span>
          <select v-model="nouveauPaiement.eleve_id" required class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40">
            <option value="">Choisir un élève…</option>
            <option v-for="e in elevesFiltres" :key="e.id" :value="e.id">{{ e.nom }} {{ e.prenoms }} · {{ e.matricule }}</option>
          </select>
        </label>
        <label class="block">
          <span class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Frais</span>
          <select v-model="nouveauPaiement.frais_id" required class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40" @change="choisirFrais">
            <option value="">Choisir un frais…</option>
            <option v-for="f in frais" :key="f.id" :value="f.id">{{ f.libelle }} · {{ fmtCourt(f.montant) }} FCFA</option>
          </select>
        </label>
        <div class="grid gap-4 sm:grid-cols-2">
          <label class="block">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Montant (FCFA)</span>
            <input v-model.number="nouveauPaiement.montant" type="number" min="1" required class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40" />
          </label>
          <label class="block">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Date</span>
            <input v-model="nouveauPaiement.date_paiement" type="date" required class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40" />
          </label>
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
          <label class="block">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Mode de paiement</span>
            <select v-model="nouveauPaiement.mode_paiement" required class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40">
              <option v-for="m in (modesPaiement.length ? modesPaiement : ['especes', 'mobile_money', 'celtiis', 'cheque', 'virement', 'banque'])" :key="m" :value="m">{{ libelleMode(m) }}</option>
            </select>
          </label>
          <label class="block">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Référence (facultatif)</span>
            <input v-model="nouveauPaiement.reference" type="text" maxlength="100" class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40" />
          </label>
        </div>
      </form>
      <template #pied>
        <button class="rounded-xl px-4 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800" :disabled="enCours" @click="paiementOuvert = false">Annuler</button>
        <button class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white disabled:opacity-60" :disabled="enCours" @click="encaisser">
          <Loader2 v-if="enCours" class="w-4 h-4 animate-spin" /><Receipt v-else class="w-4 h-4" /> Encaisser
        </button>
      </template>
    </UiModal>

    <!-- MODALE DÉPENSE -->
    <UiModal :ouvert="depenseOuverte" @fermer="!enCours && (depenseOuverte = false)" titre="Nouvelle dépense" sous-titre="Chaque sortie de caisse doit rester justifiable.">
      <form class="space-y-4" @submit.prevent="enregistrerDepense">
        <div class="grid gap-4 sm:grid-cols-2">
          <label class="block">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Catégorie</span>
            <select v-model="nouvelleDepense.categorie" required class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40">
              <option v-for="c in categories" :key="c.value" :value="c.value">{{ c.label }}</option>
            </select>
          </label>
          <label class="block">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Date</span>
            <input v-model="nouvelleDepense.date_depense" type="date" required class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40" />
          </label>
        </div>
        <label class="block">
          <span class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Libellé</span>
          <input v-model="nouvelleDepense.libelle" type="text" required maxlength="150" placeholder="Ex. Ramettes de papier pour le secrétariat" class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40" />
        </label>
        <div class="grid gap-4 sm:grid-cols-2">
          <label class="block">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Montant (FCFA)</span>
            <input v-model.number="nouvelleDepense.montant" type="number" min="1" required class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40" />
          </label>
          <label class="block">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Mode de règlement</span>
            <select v-model="nouvelleDepense.mode_paiement" required class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40">
              <option v-for="m in (modesPaiement.length ? modesPaiement : ['especes', 'mobile_money', 'celtiis', 'cheque', 'virement', 'banque'])" :key="m" :value="m">{{ libelleMode(m) }}</option>
            </select>
          </label>
        </div>
        <label class="block">
          <span class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Référence / justificatif (facultatif)</span>
          <input v-model="nouvelleDepense.reference" type="text" maxlength="100" placeholder="N° de facture, bon de caisse…" class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40" />
        </label>
      </form>
      <template #pied>
        <button class="rounded-xl px-4 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800" :disabled="enCours" @click="depenseOuverte = false">Annuler</button>
        <button class="inline-flex items-center gap-2 rounded-xl bg-red-600 hover:bg-red-700 px-4 py-2.5 text-sm font-bold text-white disabled:opacity-60" :disabled="enCours" @click="enregistrerDepense">
          <Loader2 v-if="enCours" class="w-4 h-4 animate-spin" /><TrendingDown v-else class="w-4 h-4" /> Enregistrer
        </button>
      </template>
    </UiModal>
  </div>
</template>
