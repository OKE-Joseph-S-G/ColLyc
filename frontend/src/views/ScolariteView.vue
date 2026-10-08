<script setup>
import { onMounted, ref, reactive, computed } from 'vue'
import { api, ouvrirPdfUrl, telechargerCsv } from '../services/api.js'
import { toastSucces, toastErreur } from '../stores/toasts.js'
import { Wallet, Receipt, AlertTriangle, Plus, Trash2, Loader2, Search, Download, CalendarDays, Send } from '@lucide/vue'
import UiModal from '../components/ui/UiModal.vue'

const onglet = ref('frais')
const enCours = ref(false)
const chargement = ref(false)

const frais = ref([])
const paiements = ref([])
const impayes = ref([])
const classes = ref([])
const eleves = ref([])

const filtreClasse = ref('')
const rechercheEleve = ref('')

const fraisModalOuvert = ref(false)
const paiementModalOuvert = ref(false)

const nouveauFrais = reactive({ libelle: '', montant: 0, obligatoire: true, annee_scolaire_id: null, echeance: '' })
const nouveauPaiement = reactive({ eleve_id: '', frais_id: '', montant: 0, date_paiement: new Date().toISOString().slice(0, 10), mode_paiement: 'especes', reference: '' })

function formatMontant(n) {
  return Number(n).toLocaleString('fr-FR') + ' FCFA'
}

const today = new Date().toISOString().slice(0, 10)

const elevesFiltres = computed(() => {
  if (!rechercheEleve.value) return eleves.value
  const q = rechercheEleve.value.toLowerCase()
  return eleves.value.filter(e => {
    const nom = (e.nom || '').toLowerCase()
    const prenoms = (e.prenoms || '').toLowerCase()
    const matricule = (e.matricule || '').toLowerCase()
    return nom.includes(q) || prenoms.includes(q) || matricule.includes(q)
  })
})

const paiementsFiltres = computed(() => {
  if (!rechercheEleve.value) return paiements.value
  const q = rechercheEleve.value.toLowerCase()
  return paiements.value.filter(p =>
    (p.eleve_nom || '').toLowerCase().includes(q) || (p.matricule || '').toLowerCase().includes(q)
  )
})

const totalRestant = ref(0)
const pageImpayes = ref(1)
const metaImpayes = ref({ total: 0, derniere_page: 1 })

const rappelEnCours = ref(false)

// Relance manuelle : l'automatique tourne à J-7/J-1/J, le bouton couvre le cas
// particulier (une famille revenue s'expliquer, un retard à rappeler tout de
// suite). Sans eleveId, toutes les familles en retard de l'année sont relancées.
async function envoyerRappel (eleveId = null) {
  if (rappelEnCours.value) return
  const question = eleveId ? 'Envoyer un rappel immédiat à cette famille ?' : 'Envoyer un rappel immédiat à toutes les familles en retard ?'
  if (!confirm(question)) return
  rappelEnCours.value = true
  try {
    const r = await api.post('/paiements/impayes/rappels', eleveId ? { eleve_id: eleveId } : {})
    toastSucces(r.message)
  } catch (e) { toastErreur(e.message) } finally { rappelEnCours.value = false }
}

async function chargerAnneeScolaire() {
  try {
    const r = await api.get('/trimestres')
    const annees = r.data || []
    if (annees.length > 0) nouveauFrais.annee_scolaire_id = annees[0].annee_scolaire_id || null
  } catch (e) {}
}

async function chargerFrais() {
  chargement.value = true
  try {
    const r = await api.get('/frais')
    frais.value = r.data || []
  } catch (e) { toastErreur(e.message) } finally { chargement.value = false }
}

async function chargerPaiements() {
  chargement.value = true
  try {
    const params = new URLSearchParams()
    if (filtreClasse.value) params.set('classe_id', filtreClasse.value)
    const q = params.toString()
    const r = await api.get('/paiements' + (q ? '?' + q : ''))
    paiements.value = r.data || []
  } catch (e) { toastErreur(e.message) } finally { chargement.value = false }
}

async function chargerImpayes() {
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

function pagePrecedenteImpayes() {
  if (pageImpayes.value <= 1) return
  pageImpayes.value--
  chargerImpayes()
}

function pageSuivanteImpayes() {
  if (pageImpayes.value >= (metaImpayes.value.derniere_page ?? 1)) return
  pageImpayes.value++
  chargerImpayes()
}

function telechargerRecu(paiementId) {
  ouvrirPdfUrl(`/paiements/${paiementId}/recu`)
}

function exporterPaiements() {
  if (!paiementsFiltres.value.length) {
    toastErreur('Aucun paiement à exporter.')
    return
  }
  telechargerCsv(
    'journal-paiements.csv',
    ['Date', 'Élève', 'Matricule', 'Frais', 'Montant', 'Mode', 'N° Reçu'],
    paiementsFiltres.value.map((p) => [p.date_paiement, p.eleve_nom, p.matricule, p.frais_libelle, p.montant, p.mode_paiement, p.recu_numero]),
  )
  toastSucces('Journal des paiements exporté au format CSV.')
}

function exporterImpayes() {
  if (!impayes.value.length) {
    toastErreur('Aucun impayé à exporter.')
    return
  }
  telechargerCsv(
    'liste-impayes.csv',
    ['Matricule', 'Nom', 'Prénoms', 'Classe', 'Total frais', 'Payé', 'Restant'],
    impayes.value.map((i) => [i.matricule, i.nom, i.prenoms, i.classe, i.total_frais, i.paye, i.restant]),
  )
  toastSucces('Liste des impayés exportée au format CSV.')
}

async function chargerClasses() {
  try {
    const r = await api.get('/classes')
    classes.value = r.data || []
  } catch (e) {}
}

async function chargerEleves() {
  try {
    const eleves = []
    let page = 1
    let dernierePage = 1
    // L'API pagine à 200 : on parcourt toutes les pages pour ne plafonner
    // aucune inscription lors du choix de l'élève dans un paiement.
    do {
      const r = await api.get(`/eleves?par_page=200&page=${page}`)
      eleves.push(...(r.data || []))
      dernierePage = r.meta?.derniere_page ?? r.meta?.last_page ?? page
      page++
    } while (page <= dernierePage && page < 100)
    eleves.value = eleves
  } catch (e) {}
}

function ouvrirFraisModal() {
  nouveauFrais.libelle = ''
  nouveauFrais.montant = 0
  nouveauFrais.obligatoire = true
  nouveauFrais.echeance = ''
  fraisModalOuvert.value = true
}

async function creerFrais() {
  enCours.value = true
  try {
    const payload = { libelle: nouveauFrais.libelle, montant: nouveauFrais.montant, obligatoire: nouveauFrais.obligatoire }
    if (nouveauFrais.annee_scolaire_id) payload.annee_scolaire_id = nouveauFrais.annee_scolaire_id
    if (nouveauFrais.echeance) payload.echeance = nouveauFrais.echeance
    await api.post('/frais', payload)
    toastSucces('Frais créé avec succès.')
    fraisModalOuvert.value = false
    await chargerFrais()
  } catch (e) { toastErreur(e.message) } finally { enCours.value = false }
}

async function supprimerFrais(id) {
  if (!confirm('Supprimer ce type de frais ?')) return
  try {
    await api.delete('/frais/' + id)
    toastSucces('Frais supprimé.')
    await chargerFrais()
  } catch (e) { toastErreur(e.message) }
}

function ouvrirPaiementModal() {
  nouveauPaiement.eleve_id = ''
  nouveauPaiement.frais_id = ''
  nouveauPaiement.montant = 0
  nouveauPaiement.date_paiement = today
  nouveauPaiement.mode_paiement = 'especes'
  nouveauPaiement.reference = ''
  paiementModalOuvert.value = true
}

async function creerPaiement() {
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
    toastSucces('Paiement enregistré. Reçu n° ' + (r.data?.recu_numero || ''))
    paiementModalOuvert.value = false
    await chargerPaiements()
  } catch (e) { toastErreur(e.message) } finally { enCours.value = false }
}

function chargerOnglet() {
  if (onglet.value === 'frais') chargerFrais()
  else if (onglet.value === 'paiements') chargerPaiements()
  else if (onglet.value === 'impayes') chargerImpayes()
}

onMounted(() => {
  chargerAnneeScolaire()
  chargerClasses()
  chargerEleves()
  chargerOnglet()
})
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-5">
      <div>
        <div class="flex items-center gap-3">
          <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-emerald-500 to-teal-600 text-white flex items-center justify-center shadow-lg shadow-emerald-600/25">
            <Wallet class="w-6 h-6" />
          </div>
          <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-slate-900 dark:text-white">Scolarité</h1>
            <p class="text-slate-500 dark:text-slate-400 mt-0.5 text-sm font-medium">Gestion des frais scolaires, paiements et impayés.</p>
          </div>
        </div>
      </div>
      <div class="flex gap-3">
        <button v-if="onglet === 'frais'" @click="ouvrirFraisModal"
          class="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 hover:from-emerald-600 hover:to-teal-700 text-white px-5 py-2.5 text-sm font-bold shadow-lg shadow-emerald-600/30 transition-all">
          <Plus class="w-4 h-4" /> Nouveau frais
        </button>
        <button v-if="onglet === 'paiements'" @click="ouvrirPaiementModal"
          class="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 hover:from-emerald-600 hover:to-teal-700 text-white px-5 py-2.5 text-sm font-bold shadow-lg shadow-emerald-600/30 transition-all">
          <Plus class="w-4 h-4" /> Encaisser un paiement
        </button>
      </div>
    </div>

    <div class="flex flex-wrap gap-2 mb-6 p-1.5 bg-slate-100/80 dark:bg-slate-800/50 rounded-2xl w-fit border border-slate-200 dark:border-slate-700">
      <button @click="onglet = 'frais'; chargerOnglet()" :class="onglet === 'frais' ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-sm border border-slate-200 dark:border-slate-600' : 'text-slate-500 dark:text-slate-400 hover:text-slate-700 dark:hover:text-slate-200'" class="flex items-center gap-2 px-5 py-2.5 rounded-xl text-sm font-bold transition-all">
        <Wallet class="w-4 h-4" /> Frais
      </button>
      <button @click="onglet = 'paiements'; chargerOnglet()" :class="onglet === 'paiements' ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-sm border border-slate-200 dark:border-slate-600' : 'text-slate-500 dark:text-slate-400 hover:text-slate-700 dark:hover:text-slate-200'" class="flex items-center gap-2 px-5 py-2.5 rounded-xl text-sm font-bold transition-all">
        <Receipt class="w-4 h-4" /> Paiements
      </button>
      <button @click="onglet = 'impayes'; chargerOnglet()" :class="onglet === 'impayes' ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-sm border border-slate-200 dark:border-slate-600' : 'text-slate-500 dark:text-slate-400 hover:text-slate-700 dark:hover:text-slate-200'" class="flex items-center gap-2 px-5 py-2.5 rounded-xl text-sm font-bold transition-all">
        <AlertTriangle class="w-4 h-4" /> Impayés
      </button>
    </div>

    <div v-if="chargement" class="flex justify-center py-12">
      <Loader2 class="w-8 h-8 text-emerald-500 animate-spin" />
    </div>

    <!-- ONGLET FRAIS -->
    <div v-else-if="onglet === 'frais'">
      <div v-if="frais.length === 0" class="rounded-3xl border border-dashed border-slate-300 dark:border-slate-700 bg-white/50 dark:bg-slate-900/50 p-16 text-center">
        <div class="w-14 h-14 rounded-2xl bg-gradient-to-br from-slate-100 to-slate-200 dark:from-slate-800 dark:to-slate-700 flex items-center justify-center mx-auto mb-4">
          <Wallet class="w-7 h-7 text-slate-400 dark:text-slate-500" />
        </div>
        <p class="text-slate-600 dark:text-slate-300 font-bold">Aucun frais défini.</p>
        <p class="text-sm text-slate-400 dark:text-slate-500 mt-1">Créez le premier type de frais scolaire.</p>
      </div>
      <div v-else class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
          <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">
              <tr>
                <th class="px-5 py-3.5">Libellé</th>
                <th class="px-5 py-3.5 text-right">Montant</th>
                <th class="px-5 py-3.5">Échéance</th>
                <th class="px-5 py-3.5 text-center">Obligatoire</th>
                <th class="px-5 py-3.5 text-center">Paiements</th>
                <th class="px-5 py-3.5 text-right">Total encaissé</th>
                <th class="px-5 py-3.5 text-center">Action</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
              <tr v-for="f in frais" :key="f.id" class="hover:bg-emerald-50/40 dark:hover:bg-emerald-500/5 transition-colors">
                <td class="px-5 py-4 font-bold text-slate-900 dark:text-white">{{ f.libelle }}</td>
                <td class="px-5 py-4 text-right font-semibold text-slate-700 dark:text-slate-300 tabular-nums">{{ formatMontant(f.montant) }}</td>
                <td class="px-5 py-4">
                  <span v-if="f.echeance" class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-black bg-blue-100 dark:bg-blue-500/15 text-blue-700 dark:text-blue-400 border border-blue-200/70 dark:border-blue-500/20">
                    <CalendarDays class="w-3 h-3" /> {{ f.echeance }}
                  </span>
                  <span v-else class="text-slate-400 text-xs">—</span>
                </td>
                <td class="px-5 py-4 text-center">
                  <span v-if="f.obligatoire" class="inline-flex px-2.5 py-0.5 rounded-full text-[10px] font-black bg-red-100 dark:bg-red-500/15 text-red-700 dark:text-red-400 border border-red-200/70 dark:border-red-500/20">Oui</span>
                  <span v-else class="inline-flex px-2.5 py-0.5 rounded-full text-[10px] font-black bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400 border border-slate-200 dark:border-slate-700">Non</span>
                </td>
                <td class="px-5 py-4 text-center font-semibold text-slate-600 dark:text-slate-400 tabular-nums">{{ f.nb_paiements ?? 0 }}</td>
                <td class="px-5 py-4 text-right font-bold text-emerald-600 dark:text-emerald-400 tabular-nums">{{ formatMontant(f.total_encaisse ?? 0) }}</td>
                <td class="px-5 py-4 text-center">
                  <button @click="supprimerFrais(f.id)" class="p-2 rounded-xl hover:bg-red-100 dark:hover:bg-red-500/10 text-slate-400 hover:text-red-500 transition-colors">
                    <Trash2 class="w-4 h-4" />
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ONGLET PAIEMENTS -->
    <div v-else-if="onglet === 'paiements'">
      <div class="flex flex-wrap gap-3 mb-5 items-center">
        <select v-model="filtreClasse" @change="chargerPaiements()" class="px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none">
          <option value="">Toutes les classes</option>
          <option v-for="c in classes" :key="c.id" :value="c.id">{{ c.nom }}</option>
        </select>
        <div class="relative">
          <Search class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
          <input v-model="rechercheEleve" placeholder="Rechercher un élève..." class="pl-9 pr-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none w-64" />
        </div>
        <button :disabled="paiementsFiltres.length === 0" @click="exporterPaiements"
          class="inline-flex items-center gap-2 rounded-xl border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800 px-4 py-2.5 text-sm font-bold disabled:opacity-50 transition-colors">
          <Download class="w-4 h-4" /> Exporter CSV
        </button>
      </div>
      <div v-if="paiementsFiltres.length === 0" class="rounded-3xl border border-dashed border-slate-300 dark:border-slate-700 bg-white/50 dark:bg-slate-900/50 p-16 text-center">
        <div class="w-14 h-14 rounded-2xl bg-gradient-to-br from-slate-100 to-slate-200 dark:from-slate-800 dark:to-slate-700 flex items-center justify-center mx-auto mb-4">
          <Receipt class="w-7 h-7 text-slate-400 dark:text-slate-500" />
        </div>
        <p class="text-slate-600 dark:text-slate-300 font-bold">Aucun paiement enregistré.</p>
      </div>
      <div v-else class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
          <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">
              <tr>
                <th class="px-5 py-3.5">Date</th>
                <th class="px-5 py-3.5">Élève</th>
                <th class="px-5 py-3.5">Frais</th>
                <th class="px-5 py-3.5 text-right">Montant</th>
                <th class="px-5 py-3.5">Mode</th>
                <th class="px-5 py-3.5">N° Reçu</th>
                <th class="px-5 py-3.5 text-center">Reçu</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
              <tr v-for="p in paiementsFiltres" :key="p.id" class="hover:bg-emerald-50/40 dark:hover:bg-emerald-500/5 transition-colors">
                <td class="px-5 py-4 text-slate-600 dark:text-slate-400 font-medium">{{ p.date_paiement }}</td>
                <td class="px-5 py-4">
                  <div class="font-bold text-slate-900 dark:text-white">{{ p.eleve_nom }}</div>
                  <div class="text-xs text-slate-400 dark:text-slate-500">{{ p.matricule }}</div>
                </td>
                <td class="px-5 py-4 text-slate-700 dark:text-slate-300 font-medium">{{ p.frais_libelle }}</td>
                <td class="px-5 py-4 text-right font-bold text-emerald-600 dark:text-emerald-400 tabular-nums">{{ formatMontant(p.montant) }}</td>
                <td class="px-5 py-4">
                  <span class="inline-flex px-2.5 py-0.5 rounded-full text-[10px] font-black bg-blue-100 dark:bg-blue-500/15 text-blue-700 dark:text-blue-400 border border-blue-200/70 dark:border-blue-500/20">{{ p.mode_paiement }}</span>
                </td>
                <td class="px-5 py-4 font-mono text-xs text-slate-500 dark:text-slate-400">{{ p.recu_numero }}</td>
                <td v-if="p.recu_numero" class="px-5 py-4 text-center">
                  <button @click="telechargerRecu(p.id)" class="p-2 rounded-xl hover:bg-emerald-100 dark:hover:bg-emerald-500/10 text-slate-400 hover:text-emerald-500 transition-colors" title="Télécharger le reçu">
                    <Download class="w-4 h-4" />
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ONGLET IMPAYES -->
    <div v-else-if="onglet === 'impayes'">
      <div class="flex flex-wrap gap-3 mb-5 items-center">
        <select v-model="filtreClasse" @change="pageImpayes = 1; chargerImpayes()" class="px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none">
          <option value="">Toutes les classes</option>
          <option v-for="c in classes" :key="c.id" :value="c.id">{{ c.nom }}</option>
        </select>
        <button :disabled="impayes.length === 0" @click="exporterImpayes"
          class="inline-flex items-center gap-2 rounded-xl border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800 px-4 py-2.5 text-sm font-bold disabled:opacity-50 transition-colors">
          <Download class="w-4 h-4" /> Exporter CSV
        </button>
        <button
          :disabled="rappelEnCours || impayes.length === 0"
          class="inline-flex items-center gap-2 rounded-xl bg-blue-600 hover:bg-blue-700 disabled:opacity-50 text-white px-4 py-2.5 text-sm font-bold shadow-sm shadow-blue-600/20 transition-colors"
          @click="envoyerRappel()"
        >
          <Loader2 v-if="rappelEnCours" class="w-4 h-4 animate-spin" />
          <Send v-else class="w-4 h-4" />
          {{ rappelEnCours ? 'Envoi…' : 'Rappeler toutes les familles' }}
        </button>
      </div>
      <div v-if="impayes.length === 0" class="rounded-3xl border border-dashed border-slate-300 dark:border-slate-700 bg-white/50 dark:bg-slate-900/50 p-16 text-center">
        <div class="w-14 h-14 rounded-2xl bg-gradient-to-br from-slate-100 to-slate-200 dark:from-slate-800 dark:to-slate-700 flex items-center justify-center mx-auto mb-4">
          <AlertTriangle class="w-7 h-7 text-slate-400 dark:text-slate-500" />
        </div>
        <p class="text-slate-600 dark:text-slate-300 font-bold">Aucun impayé détecté.</p>
      </div>
      <div v-else>
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-sm overflow-hidden">
          <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
              <thead class="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">
                <tr>
                  <th class="px-5 py-3.5">Élève</th>
                  <th class="px-5 py-3.5">Classe</th>
                  <th class="px-5 py-3.5 text-right">Total frais</th>
                  <th class="px-5 py-3.5 text-right">Payé</th>
                  <th class="px-5 py-3.5 text-right">Restant</th>
                  <th class="px-5 py-3.5 text-right">Relance</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                <tr v-for="i in impayes" :key="i.eleve_id" class="hover:bg-emerald-50/40 dark:hover:bg-emerald-500/5 transition-colors">
                  <td class="px-5 py-4">
                    <div class="font-bold text-slate-900 dark:text-white">{{ i.nom }} {{ i.prenoms }}</div>
                    <div class="text-xs text-slate-400 dark:text-slate-500">{{ i.matricule }}</div>
                  </td>
                  <td class="px-5 py-4 text-slate-700 dark:text-slate-300 font-medium">{{ i.classe }}</td>
                  <td class="px-5 py-4 text-right font-semibold text-slate-700 dark:text-slate-300 tabular-nums">{{ formatMontant(i.total_frais) }}</td>
                  <td class="px-5 py-4 text-right font-semibold text-emerald-600 dark:text-emerald-400 tabular-nums">{{ formatMontant(i.paye) }}</td>
                  <td class="px-5 py-4 text-right font-bold tabular-nums" :class="i.restant > 0 ? 'text-red-600 dark:text-red-400' : 'text-emerald-600 dark:text-emerald-400'">{{ formatMontant(i.restant) }}</td>
                  <td class="px-5 py-4 text-right">
                    <button
                      v-if="i.restant > 0"
                      :disabled="rappelEnCours"
                      class="inline-flex items-center gap-1.5 rounded-lg border border-blue-200 dark:border-blue-500/30 px-3 py-1.5 text-xs font-bold text-blue-700 dark:text-blue-300 hover:bg-blue-50 dark:hover:bg-blue-500/10 disabled:opacity-50 transition-colors"
                      @click="envoyerRappel(i.eleve_id)"
                    >
                      <Send class="w-3.5 h-3.5" /> Rappeler
                    </button>
                    <span v-else class="text-[11px] font-bold text-emerald-600 dark:text-emerald-400">À jour</span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
        <div class="mt-4 flex flex-col sm:flex-row items-center justify-between gap-3">
          <div class="flex items-center gap-2">
            <button :disabled="pageImpayes <= 1" @click="pagePrecedenteImpayes"
              class="inline-flex items-center gap-1 rounded-xl border border-slate-200 dark:border-slate-700 px-3 py-2 text-sm font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800 disabled:opacity-50 transition-colors">
              ← Précédent
            </button>
            <span class="px-2 text-sm text-slate-500 dark:text-slate-400">Page {{ pageImpayes }} / {{ metaImpayes.derniere_page ?? 1 }} — {{ metaImpayes.total ?? impayes.length }} élève(s)</span>
            <button :disabled="pageImpayes >= (metaImpayes.derniere_page ?? 1)" @click="pageSuivanteImpayes"
              class="inline-flex items-center gap-1 rounded-xl border border-slate-200 dark:border-slate-700 px-3 py-2 text-sm font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800 disabled:opacity-50 transition-colors">
              Suivant →
            </button>
          </div>
          <div class="bg-red-50 dark:bg-red-500/10 border border-red-200 dark:border-red-500/20 rounded-xl px-5 py-3">
            <span class="text-sm font-bold text-red-700 dark:text-red-400">Total restant à recouvrer : {{ formatMontant(totalRestant) }}</span>
          </div>
        </div>
      </div>
    </div>

    <!-- MODALE FRAIS -->
    <UiModal :ouvert="fraisModalOuvert" @fermer="fraisModalOuvert = false" titre="Nouveau frais" sous-titre="Définir un nouveau type de frais scolaire">
      <form @submit.prevent="creerFrais" class="space-y-4">
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Libellé</label>
          <input v-model="nouveauFrais.libelle" placeholder="Ex : Minerval, Inscription..." required
            class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all placeholder-slate-400 dark:placeholder-slate-500">
        </div>
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Montant (FCFA)</label>
          <input v-model.number="nouveauFrais.montant" type="number" min="0" required
            class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all">
        </div>
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Échéance (optionnel)</label>
          <input v-model="nouveauFrais.echeance" type="date" :min="today"
            class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all">
          <p class="text-[11px] text-slate-400 dark:text-slate-500 leading-relaxed">À J-7, J-1 et le jour même, les tuteurs des élèves encore en retard reçoivent un rappel par SMS et dans l'application. Sans date, aucun rappel ne part.</p>
        </div>
        <label class="flex items-center gap-3 p-3 border border-slate-200 dark:border-slate-700 rounded-xl cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800/50 transition-colors">
          <input type="checkbox" v-model="nouveauFrais.obligatoire" class="w-4 h-4 text-emerald-600 rounded">
          <span class="text-sm font-bold text-slate-700 dark:text-slate-300">Frais obligatoire</span>
        </label>
        <div class="flex flex-col-reverse sm:flex-row items-center justify-end gap-3 pt-4 border-t border-slate-100 dark:border-slate-800 mt-2">
          <button type="button" @click="fraisModalOuvert = false"
            class="w-full sm:w-auto px-5 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white transition-colors">Annuler</button>
          <button :disabled="enCours" type="submit"
            class="w-full sm:w-auto rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 text-white px-7 py-2.5 text-sm font-bold disabled:opacity-60 shadow-lg shadow-emerald-600/25 transition-all inline-flex items-center gap-2">
            <Loader2 v-if="enCours" class="w-4 h-4 animate-spin" /> Créer le frais
          </button>
        </div>
      </form>
    </UiModal>

    <!-- MODALE PAIEMENT -->
    <UiModal :ouvert="paiementModalOuvert" @fermer="paiementModalOuvert = false" titre="Encaisser un paiement" sous-titre="Enregistrer un nouveau paiement">
      <form @submit.prevent="creerPaiement" class="space-y-4">
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Élève</label>
          <select v-model="nouveauPaiement.eleve_id" required
            class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none transition-all">
            <option value="">Choisir un élève...</option>
            <option v-for="e in elevesFiltres" :key="e.id" :value="e.id">{{ e.nom }} {{ e.prenoms }} ({{ e.matricule }})</option>
          </select>
        </div>
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Type de frais</label>
          <select v-model="nouveauPaiement.frais_id" required
            class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none transition-all">
            <option value="">Choisir un frais...</option>
            <option v-for="f in frais" :key="f.id" :value="f.id">{{ f.libelle }} — {{ formatMontant(f.montant) }}</option>
          </select>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div class="space-y-1.5">
            <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Montant (FCFA)</label>
            <input v-model.number="nouveauPaiement.montant" type="number" min="1" required
              class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all">
          </div>
          <div class="space-y-1.5">
            <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Date de paiement</label>
            <input v-model="nouveauPaiement.date_paiement" type="date" required
              class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all">
          </div>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div class="space-y-1.5">
            <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Mode de paiement</label>
            <select v-model="nouveauPaiement.mode_paiement" required
              class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none transition-all">
              <option value="especes">Espèces</option>
              <option value="mobile_money">Mobile Money</option>
              <option value="celtiis">Celtiis</option>
              <option value="cheque">Chèque</option>
              <option value="virement">Virement</option>
              <option value="banque">Banque</option>
            </select>
          </div>
          <div class="space-y-1.5">
            <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Référence (optionnel)</label>
            <input v-model="nouveauPaiement.reference" placeholder="N° chèque, transaction..."
              class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all placeholder-slate-400 dark:placeholder-slate-500">
          </div>
        </div>
        <div class="flex flex-col-reverse sm:flex-row items-center justify-end gap-3 pt-4 border-t border-slate-100 dark:border-slate-800 mt-2">
          <button type="button" @click="paiementModalOuvert = false"
            class="w-full sm:w-auto px-5 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white transition-colors">Annuler</button>
          <button :disabled="enCours" type="submit"
            class="w-full sm:w-auto rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 text-white px-7 py-2.5 text-sm font-bold disabled:opacity-60 shadow-lg shadow-emerald-600/25 transition-all inline-flex items-center gap-2">
            <Loader2 v-if="enCours" class="w-4 h-4 animate-spin" /> Enregistrer
          </button>
        </div>
      </form>
    </UiModal>
  </div>
</template>
