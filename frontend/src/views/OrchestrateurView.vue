<script setup>
import { onMounted, reactive, ref } from 'vue'
import { Settings, Calendar, School, BookOpen, Calculator, Plus, Pencil, Trash2, Loader2, X, GraduationCap, CheckCircle2, AlertCircle } from '@lucide/vue'
import { api } from '../services/api.js'
import { toastSucces, toastErreur } from '../stores/toasts.js'
import UiModal from '../components/ui/UiModal.vue'

const activeTab = ref('coefficients')
const chargement = ref(false)
const erreur = ref('')

const promotions = ref([])
const classes = ref([])
const matieres = ref([])
const niveaux = ref([])

const tabs = [
  { id: 'promotions', label: 'Promotions', icon: Calendar },
  { id: 'classes', label: 'Classes & Niveaux', icon: School },
  { id: 'matieres', label: 'Matières', icon: BookOpen },
  { id: 'coefficients', label: 'Coefficients', icon: Calculator },
]

async function charger () {
  chargement.value = true
  erreur.value = ''
  try {
    const rep = await api.get('/orchestrateur')
    promotions.value = rep.promotions || []
    classes.value = rep.classes || []
    matieres.value = rep.matieres || []
    niveaux.value = rep.niveaux || []
  } catch (e) { toastErreur(e.message); erreur.value = e.message } finally { chargement.value = false }
}

onMounted(charger)

// ----------------------------------------------------------------
// Coefficient d'une matière : édition inline
// ----------------------------------------------------------------

const editionCoeff = ref(null)
const enEnregistrementCoeff = ref(false)

function ouvrirEditionCoeff (niveau, matiere) {
  editionCoeff.value = { cle: `${niveau.id}:${matiere.matiere_id}`, valeur: matiere.coefficient }
}

function annulerEditionCoeff () {
  editionCoeff.value = null
}

async function enregistrerCoeff (niveau, matiere) {
  const valeur = Number(editionCoeff.value.valeur)
  if (!valeur || valeur < 1 || valeur > 20) {
    toastErreur('Le coefficient doit être compris entre 1 et 20.')
    return
  }
  enEnregistrementCoeff.value = true
  try {
    const res = await api.put(`/orchestrateur/niveaux/${niveau.id}/matieres/${matiere.matiere_id}`, { coefficient: valeur })
    toastSucces(res.message || `Coefficient de ${matiere.nom} mis à jour en ${niveau.nom}.`)
    editionCoeff.value = null
    await charger()
  } catch (e) { toastErreur(e.message) } finally { enEnregistrementCoeff.value = false }
}

// ----------------------------------------------------------------
// Ajout d'une matière à un niveau (programme officiel)
// ----------------------------------------------------------------

const ajoutOuvert = ref(false)
const niveauAjout = ref(null)
const ajout = reactive({
  mode: 'existante',
  matiere_id: '',
  nom: '',
  code: '',
  abreviation: '',
  coefficient: 1,
  interros: null,
  devoirs: null,
})
const enAjout = ref(false)

function ouvrirAjout (niveau) {
  niveauAjout.value = niveau
  ajout.mode = 'existante'
  ajout.matiere_id = ''
  ajout.nom = ''
  ajout.code = ''
  ajout.abreviation = ''
  ajout.coefficient = 1
  ajout.interros = null
  ajout.devoirs = null
  ajoutOuvert.value = true
}

async function ajouterMatiere () {
  const coefficient = Number(ajout.coefficient)
  if (!coefficient || coefficient < 1 || coefficient > 20) {
    toastErreur('Le coefficient doit être compris entre 1 et 20.')
    return
  }
  const corps = { coefficient }
  if (ajout.mode === 'existante') {
    if (!ajout.matiere_id) {
      toastErreur('Sélectionnez une matière du référentiel.')
      return
    }
    corps.matiere_id = ajout.matiere_id
  } else {
    if (!ajout.nom.trim()) {
      toastErreur('Indiquez le nom de la nouvelle matière.')
      return
    }
    corps.nom = ajout.nom.trim()
    corps.abreviation = ajout.abreviation.trim() || undefined
    corps.code = ajout.code.trim() || undefined
  }
  if (ajout.interros !== null) corps.nb_interros_prevus = Number(ajout.interros)
  if (ajout.devoirs !== null) corps.nb_devoirs_prevus = Number(ajout.devoirs)

  enAjout.value = true
  try {
    const res = await api.post(`/orchestrateur/niveaux/${niveauAjout.value.id}/matieres`, corps)
    toastSucces(res.message || 'Matière ajoutée au programme et appliquée aux classes du niveau.')
    ajoutOuvert.value = false
    await charger()
  } catch (e) { toastErreur(e.message) } finally { enAjout.value = false }
}

// ----------------------------------------------------------------
// Retrait d'une matière d'un niveau
// ----------------------------------------------------------------

const retraitOuvert = ref(false)
const retraitCible = ref(null)
const enRetrait = ref(false)

function demanderRetrait (niveau, matiere) {
  retraitCible.value = { niveau, matiere }
  retraitOuvert.value = true
}

async function retirerMatiere () {
  enRetrait.value = true
  try {
    const res = await api.delete(`/orchestrateur/niveaux/${retraitCible.value.niveau.id}/matieres/${retraitCible.value.matiere.matiere_id}`)
    toastSucces(res.message || `Matière retirée du programme de ${retraitCible.value.niveau.nom}.`)
    retraitOuvert.value = false
    retraitCible.value = null
    await charger()
  } catch (e) { toastErreur(e.message) } finally { enRetrait.value = false }
}

// ----------------------------------------------------------------
// Référentiel : création / suppression d'une matière
// ----------------------------------------------------------------

const creationOuvert = ref(false)
const creation = reactive({ nom: '', code: '', abreviation: '' })
const enCreation = ref(false)

async function creerMatiere () {
  if (!creation.nom.trim()) {
    toastErreur('Indiquez le nom de la matière.')
    return
  }
  enCreation.value = true
  try {
    const corps = { nom: creation.nom.trim() }
    if (creation.code.trim()) corps.code = creation.code.trim()
    if (creation.abreviation.trim()) corps.abreviation = creation.abreviation.trim()
    const res = await api.post('/orchestrateur/matieres', corps)
    toastSucces(`Matière ${res.data?.nom ?? creation.nom} ajoutée au référentiel.`)
    creationOuvert.value = false
    creation.nom = ''
    creation.code = ''
    creation.abreviation = ''
    await charger()
  } catch (e) { toastErreur(e.message) } finally { enCreation.value = false }
}

const suppressionOuvert = ref(false)
const matiereASupprimer = ref(null)
const enSuppression = ref(false)

function demanderSuppression (matiere) {
  matiereASupprimer.value = matiere
  suppressionOuvert.value = true
}

async function supprimerMatiere () {
  enSuppression.value = true
  try {
    await api.delete('/matieres/' + matiereASupprimer.value.id)
    toastSucces(`Matière ${matiereASupprimer.value.nom} retirée du référentiel.`)
    suppressionOuvert.value = false
    matiereASupprimer.value = null
    await charger()
  } catch (e) { toastErreur(e.message) } finally { enSuppression.value = false }
}

// ----------------------------------------------------------------
// Années scolaires : création / édition des promotions
// ----------------------------------------------------------------

const creationAnneeOuvert = ref(false)
const creationAnnee = reactive({ libelle: '', debut: '', fin: '' })
const enCreationAnnee = ref(false)

function ouvrirCreationAnnee () {
  creationAnnee.libelle = ''
  creationAnnee.debut = ''
  creationAnnee.fin = ''
  creationAnneeOuvert.value = true
}

async function creerAnnee () {
  if (!creationAnnee.libelle.trim()) {
    toastErreur('Indiquez le libellé de l\'année, ex : 2026-2027.')
    return
  }
  enCreationAnnee.value = true
  try {
    const corps = { libelle: creationAnnee.libelle.trim() }
    if (creationAnnee.debut) corps.date_debut = creationAnnee.debut
    if (creationAnnee.fin) corps.date_fin = creationAnnee.fin
    const res = await api.post('/annees-scolaires', corps)
    toastSucces(res.message || `Année ${creationAnnee.libelle.trim()} créée.`)
    creationAnneeOuvert.value = false
    await charger()
  } catch (e) { toastErreur(e.message) } finally { enCreationAnnee.value = false }
}

const editionAnneeOuvert = ref(false)
const anneeEnEdition = ref(null)
const editionAnnee = reactive({
  libelle: '',
  debut: '',
  fin: '',
  statut: 'Terminée',
  delai_modification_notes_semaines: 2,
  date_limite_modification_notes: '',
  blocage_notes: 'tous',
})
const enEditionAnnee = ref(false)

function ouvrirEditionAnnee (promo) {
  anneeEnEdition.value = promo
  editionAnnee.libelle = promo.annee
  editionAnnee.debut = promo.debut || ''
  editionAnnee.fin = promo.fin || ''
  editionAnnee.statut = promo.statut
  editionAnnee.delai_modification_notes_semaines = promo.delai_modification_notes_semaines ?? 2
  editionAnnee.date_limite_modification_notes = promo.date_limite_modification_notes || ''
  editionAnnee.blocage_notes = promo.blocage_notes || 'tous'
  editionAnneeOuvert.value = true
}

async function editerAnnee () {
  if (!editionAnnee.libelle.trim()) {
    toastErreur('Le libellé de l\'année est obligatoire.')
    return
  }
  enEditionAnnee.value = true
  try {
    const corps = { libelle: editionAnnee.libelle.trim() }
    if (editionAnnee.debut) corps.date_debut = editionAnnee.debut
    if (editionAnnee.fin) corps.date_fin = editionAnnee.fin
    corps.active = editionAnnee.statut === 'En cours'
    // Réglages du cadre de modification des notes.
    corps.delai_modification_notes_semaines = Number(editionAnnee.delai_modification_notes_semaines) || 0
    corps.date_limite_modification_notes = editionAnnee.date_limite_modification_notes || null
    corps.blocage_notes = editionAnnee.blocage_notes
    const res = await api.put(`/annees-scolaires/${anneeEnEdition.value.id}`, corps)
    toastSucces(res.message || 'Année scolaire mise à jour.')
    editionAnneeOuvert.value = false
    await charger()
  } catch (e) { toastErreur(e.message) } finally { enEditionAnnee.value = false }
}
</script>

<template>
  <div class="animate-in fade-in duration-500 space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4 mb-8">
      <div>
        <h1 class="text-2xl sm:text-3xl font-bold text-slate-900 dark:text-white tracking-tight flex items-center gap-3">
          <Settings class="w-8 h-8 text-emerald-500" />
          Orchestrateur
        </h1>
        <p class="text-slate-500 dark:text-slate-400 mt-1 text-sm">Centre de configuration globale de l'établissement.</p>
      </div>
    </div>

    <!-- Alert Erreur -->
    <div v-if="erreur" class="bg-red-50 dark:bg-red-500/10 text-red-600 dark:text-red-400 p-4 rounded-xl border border-red-100 dark:border-red-500/20 mb-6 flex items-center gap-3">
      <AlertCircle class="w-5 h-5 shrink-0" />
      {{ erreur }}
    </div>

    <!-- Navigation par Onglets -->
    <div class="flex overflow-x-auto hide-scrollbar bg-white dark:bg-slate-900 p-1.5 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-800">
      <button
        v-for="tab in tabs"
        :key="tab.id"
        @click="activeTab = tab.id"
        class="flex items-center gap-2 px-5 py-2.5 rounded-xl font-semibold text-sm transition-all whitespace-nowrap"
        :class="activeTab === tab.id ? 'bg-slate-900 dark:bg-emerald-500 text-white shadow-md' : 'text-slate-500 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-slate-200'"
      >
        <component :is="tab.icon" class="w-4 h-4" />
        {{ tab.label }}
      </button>
    </div>

    <!-- Loader Global -->
    <div v-if="chargement" class="flex justify-center items-center py-20">
      <Loader2 class="w-10 h-10 animate-spin text-emerald-500" />
    </div>

    <!-- =========================================================== -->
    <!-- COEFFICIENTS PAR NIVEAU (défaut)                            -->
    <!-- =========================================================== -->
    <div v-else-if="activeTab === 'coefficients'" class="space-y-6">
      <div class="flex items-center gap-3">
        <div>
          <h2 class="text-lg font-bold text-slate-900 dark:text-white">Coefficients par Niveau</h2>
          <p class="text-sm text-slate-500 dark:text-slate-400">Modifiez ici le programme officiel (6ème → Terminale). Les changements sont appliqués automatiquement aux classes du niveau.</p>
        </div>
      </div>

      <div v-if="niveaux.length === 0" class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 p-12 text-center text-slate-500 dark:text-slate-400">
        Aucun niveau configuré.
      </div>

      <div v-for="niveau in niveaux" :key="niveau.id" class="bg-white dark:bg-slate-900 rounded-3xl shadow-sm border border-slate-200 dark:border-slate-800 overflow-hidden">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 px-6 py-4 border-b border-slate-100 dark:border-slate-800 bg-slate-50/60 dark:bg-slate-800/40">
          <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-emerald-500 to-teal-600 text-white flex items-center justify-center shadow-lg shadow-emerald-600/25">
              <GraduationCap class="w-5 h-5" />
            </div>
            <div>
              <div class="flex items-center gap-2">
                <h3 class="text-lg font-black text-slate-900 dark:text-white">{{ niveau.nom }}</h3>
                <span class="text-[10px] font-black uppercase tracking-widest px-2 py-0.5 rounded-full bg-blue-100 dark:bg-blue-500/15 text-blue-700 dark:text-blue-400">{{ niveau.cycle }}</span>
              </div>
              <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                {{ niveau.classes.length > 0 ? 'Classes : ' + niveau.classes.join(' · ') : 'Aucune classe rattachée' }}
              </p>
            </div>
          </div>
          <button @click="ouvrirAjout(niveau)" class="inline-flex items-center gap-2 self-start sm:self-auto rounded-xl bg-emerald-500 hover:bg-emerald-600 text-white px-4 py-2 text-sm font-bold transition-colors">
            <Plus class="w-4 h-4" /> Ajouter une matière
          </button>
        </div>

        <div class="overflow-x-auto">
          <table class="w-full text-left border-collapse">
            <thead>
              <tr class="bg-slate-50 dark:bg-slate-800/50 text-slate-500 dark:text-slate-400 text-xs uppercase tracking-wider">
                <th class="p-4 font-semibold">Matière</th>
                <th class="p-4 font-semibold hidden md:table-cell">Code</th>
                <th class="p-4 font-semibold text-center">Coefficient</th>
                <th class="p-4 font-semibold text-right">Action</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
              <tr v-if="niveau.matieres.length === 0"><td colspan="4" class="p-6 text-center text-slate-500 dark:text-slate-400">Aucune matière programmée pour ce niveau.</td></tr>
              <tr v-for="matiere in niveau.matieres" :key="matiere.matiere_id" class="hover:bg-slate-50 dark:hover:bg-slate-800/50 transition-colors">
                <td class="p-4">
                  <div class="font-bold text-slate-900 dark:text-slate-200">{{ matiere.nom }}</div>
                  <div v-if="matiere.abreviation" class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">{{ matiere.abreviation }}</div>
                </td>
                <td class="p-4 hidden md:table-cell">
                  <span class="inline-flex px-2 py-1 rounded-md bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 text-xs font-black tracking-widest">{{ matiere.code }}</span>
                </td>
                <td class="p-4 text-center">
                  <div v-if="editionCoeff && editionCoeff.cle === `${niveau.id}:${matiere.matiere_id}`" class="inline-flex items-center gap-2">
                    <input
                      v-model.number="editionCoeff.valeur"
                      type="number"
                      min="1"
                      max="20"
                      class="w-20 text-center px-2 py-1.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg text-sm font-bold text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-emerald-500/20"
                    >
                    <button :disabled="enEnregistrementCoeff" @click="enregistrerCoeff(niveau, matiere)" class="p-1.5 rounded-lg bg-emerald-100 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-400 hover:bg-emerald-200 dark:hover:bg-emerald-500/25 transition-colors" title="Enregistrer">
                      <Loader2 v-if="enEnregistrementCoeff" class="w-4 h-4 animate-spin" />
                      <CheckCircle2 v-else class="w-4 h-4" />
                    </button>
                    <button @click="annulerEditionCoeff" class="p-1.5 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-500 hover:bg-slate-200 dark:hover:bg-slate-700 transition-colors" title="Annuler">
                      <X class="w-4 h-4" />
                    </button>
                  </div>
                  <div v-else class="inline-flex items-center gap-2">
                    <span class="inline-flex items-center justify-center min-w-8 h-8 px-2 rounded-full bg-indigo-100 dark:bg-indigo-500/20 text-indigo-700 dark:text-indigo-400 font-bold text-sm tabular-nums">×{{ matiere.coefficient }}</span>
                    <button @click="ouvrirEditionCoeff(niveau, matiere)" class="p-1.5 rounded-lg bg-blue-50 dark:bg-blue-500/10 text-blue-600 dark:text-blue-400 hover:bg-blue-100 dark:hover:bg-blue-500/20 transition-colors" title="Modifier le coefficient">
                      <Pencil class="w-4 h-4" />
                    </button>
                  </div>
                </td>
                <td class="p-4 text-right">
                  <button @click="demanderRetrait(niveau, matiere)" class="p-2 rounded-lg bg-red-50 dark:bg-red-500/10 text-red-600 dark:text-red-400 hover:bg-red-100 dark:hover:bg-red-500/20 transition-colors" title="Retirer du programme">
                    <Trash2 class="w-4 h-4" />
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- =========================================================== -->
    <!-- MATIÈRES (référentiel)                                      -->
    <!-- =========================================================== -->
    <div v-else-if="activeTab === 'matieres'" class="space-y-4">
      <div class="flex justify-between items-center mb-6">
        <div>
          <h2 class="text-lg font-bold text-slate-900 dark:text-white">Référentiel des Matières</h2>
          <p class="text-sm text-slate-500 dark:text-slate-400">Les matières utilisées par tous les programmes.</p>
        </div>
        <button @click="creationOuvert = true" class="bg-emerald-500 hover:bg-emerald-600 text-white px-4 py-2 rounded-xl text-sm font-bold flex items-center gap-2 transition-colors">
          <Plus class="w-4 h-4" /> Nouvelle matière
        </button>
      </div>

      <div v-if="matieres.length === 0" class="bg-white dark:bg-slate-900 rounded-2xl border border-dashed border-slate-300 dark:border-slate-700 p-12 text-center text-slate-500 dark:text-slate-400">
        Aucune matière dans le référentiel.
      </div>

      <div v-for="mat in matieres" :key="mat.id" class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-4 flex items-center justify-between shadow-sm hover:border-emerald-200 dark:hover:border-emerald-800 transition-colors">
        <div class="flex items-center gap-4">
          <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-emerald-100 to-teal-50 dark:from-emerald-900/30 dark:to-teal-900/10 flex items-center justify-center">
            <BookOpen class="w-6 h-6 text-emerald-600 dark:text-emerald-400" />
          </div>
          <div>
            <h3 class="font-bold text-slate-900 dark:text-white">{{ mat.nom }}</h3>
            <p class="text-xs text-slate-500 dark:text-slate-400 uppercase tracking-widest mt-0.5">{{ mat.code }}</p>
          </div>
        </div>
        <div class="flex gap-2">
          <button @click="demanderSuppression(mat)" class="p-2 bg-red-50 dark:bg-red-500/10 text-red-600 dark:text-red-400 hover:bg-red-100 dark:hover:bg-red-500/20 rounded-lg transition-colors" title="Supprimer">
            <Trash2 class="w-4 h-4" />
          </button>
        </div>
      </div>
    </div>

    <!-- =========================================================== -->
    <!-- PROMOTIONS (lecture)                                        -->
    <!-- =========================================================== -->
    <div v-else-if="activeTab === 'promotions'" class="p-6">
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-6">
        <div>
          <h2 class="text-lg font-bold text-slate-900 dark:text-white">Années Scolaires</h2>
          <p class="text-sm text-slate-500 dark:text-slate-400">Les promotions de votre école. Chaque année est créée avec ses trois trimestres.</p>
        </div>
        <button @click="ouvrirCreationAnnee" class="bg-emerald-500 hover:bg-emerald-600 text-white px-4 py-2 rounded-xl text-sm font-bold flex items-center gap-2 transition-colors">
          <Plus class="w-4 h-4" /> Nouvelle année
        </button>
      </div>
      <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse">
          <thead>
            <tr class="bg-slate-50 dark:bg-slate-800/50 text-slate-500 dark:text-slate-400 text-xs uppercase tracking-wider">
              <th class="p-4 font-semibold rounded-tl-xl">Année Scolaire</th>
              <th class="p-4 font-semibold hidden md:table-cell">Période</th>
              <th class="p-4 font-semibold">Statut</th>
              <th class="p-4 font-semibold text-right rounded-tr-xl">Action</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
            <tr v-if="promotions.length === 0"><td colspan="4" class="p-4 text-center text-slate-500 dark:text-slate-400">Aucune donnée</td></tr>
            <tr v-for="promo in promotions" :key="promo.id" class="hover:bg-slate-50 dark:hover:bg-slate-800/50 transition-colors">
              <td class="p-4 font-bold text-slate-900 dark:text-slate-200">{{ promo.annee }}</td>
              <td class="p-4 hidden md:table-cell text-sm text-slate-500 dark:text-slate-400">
                {{ promo.debut }} → {{ promo.fin }}
              </td>
              <td class="p-4">
                <span class="px-3 py-1 rounded-full text-xs font-bold" :class="promo.statut === 'En cours' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-400' : 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-400'">
                  {{ promo.statut }}
                </span>
              </td>
              <td class="p-4 text-right">
                <button @click="ouvrirEditionAnnee(promo)" class="p-2 bg-blue-50 dark:bg-blue-500/10 text-blue-600 dark:text-blue-400 hover:bg-blue-100 dark:hover:bg-blue-500/20 rounded-lg transition-colors" title="Modifier">
                  <Pencil class="w-4 h-4" />
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- =========================================================== -->
    <!-- CLASSES & NIVEAUX (lecture)                                 -->
    <!-- =========================================================== -->
    <div v-else-if="activeTab === 'classes'" class="p-6">
      <div class="mb-6">
        <h2 class="text-lg font-bold text-slate-900 dark:text-white">Classes & Niveaux</h2>
        <p class="text-sm text-slate-500 dark:text-slate-400">{{ classes.length }} classe(s) rattachée(s) aux programmes officiels.</p>
      </div>
      <div v-if="classes.length === 0" class="text-center text-slate-500 dark:text-slate-400 py-10">Aucune classe</div>
      <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
        <div v-for="classe in classes" :key="classe.id" class="p-5 rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900">
          <div class="flex justify-between items-start mb-3">
            <h3 class="text-xl font-bold text-slate-900 dark:text-white">{{ classe.nom }}</h3>
            <span class="text-xs font-semibold px-2 py-1 bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 rounded-lg">{{ classe.cycle }}</span>
          </div>
          <p class="text-sm text-slate-500 dark:text-slate-400">{{ classe.niveau }}</p>
          <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">
            Effectif : <span class="font-bold text-slate-900 dark:text-slate-300">{{ classe.effectif }}</span> / {{ classe.effectif_max }}
          </p>
        </div>
      </div>
    </div>

    <!-- =========================================================== -->
    <!-- Modales                                                     -->
    <!-- =========================================================== -->

    <!-- Ajout d'une matière à un niveau -->
    <UiModal :ouvert="ajoutOuvert" @fermer="ajoutOuvert = false" titre="Ajouter une matière" :sous-titre="`Programme officiel — ${niveauAjout?.nom ?? ''}`">
      <form class="grid grid-cols-1 sm:grid-cols-2 gap-4" @submit.prevent="ajouterMatiere">
        <div class="sm:col-span-2 space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Matière du référentiel</label>
          <div class="flex gap-2">
            <button type="button" @click="ajout.mode = 'existante'"
              class="flex-1 px-3 py-2.5 rounded-xl text-sm font-bold transition-colors border"
              :class="ajout.mode === 'existante' ? 'bg-emerald-500 border-emerald-500 text-white' : 'bg-slate-50 dark:bg-slate-800 border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300'">
              Existant
            </button>
            <button type="button" @click="ajout.mode = 'nouvelle'"
              class="flex-1 px-3 py-2.5 rounded-xl text-sm font-bold transition-colors border"
              :class="ajout.mode === 'nouvelle' ? 'bg-emerald-500 border-emerald-500 text-white' : 'bg-slate-50 dark:bg-slate-800 border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300'">
              Nouvelle matière
            </button>
          </div>
        </div>

        <template v-if="ajout.mode === 'existante'">
          <div class="sm:col-span-2 space-y-1.5">
            <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Choisir la matière</label>
            <select v-model="ajout.matiere_id" class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none transition-all">
              <option value="" disabled>Sélectionnez une matière…</option>
              <option v-for="m in matieres" :key="m.id" :value="String(m.id)">{{ m.nom }} ({{ m.code }})</option>
            </select>
          </div>
        </template>

        <template v-else>
          <div class="sm:col-span-2 space-y-1.5">
            <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Nom de la matière</label>
            <input v-model="ajout.nom" placeholder="Ex : Physique-Chimie" required
              class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white placeholder-slate-400 dark:placeholder-slate-500 outline-none transition-all focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500">
          </div>
          <div class="space-y-1.5">
            <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Abréviation</label>
            <input v-model="ajout.abreviation" placeholder="Ex : PCT"
              class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white placeholder-slate-400 dark:placeholder-slate-500 outline-none transition-all">
          </div>
          <div class="space-y-1.5">
            <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Code (optionnel)</label>
            <input v-model="ajout.code" placeholder="Auto si vide"
              class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white placeholder-slate-400 dark:placeholder-slate-500 outline-none transition-all">
          </div>
        </template>

        <div class="sm:col-span-2 grid grid-cols-1 sm:grid-cols-3 gap-4">
          <div class="space-y-1.5">
            <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Coefficient *</label>
            <input v-model.number="ajout.coefficient" type="number" min="1" max="20" required
              class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none transition-all focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500">
          </div>
          <div class="space-y-1.5">
            <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Interros prévues</label>
            <input v-model.number="ajout.interros" type="number" min="0" max="10" placeholder="2"
              class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white placeholder-slate-400 dark:placeholder-slate-500 outline-none transition-all">
          </div>
          <div class="space-y-1.5">
            <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Devoirs prévus</label>
            <input v-model.number="ajout.devoirs" type="number" min="0" max="10" placeholder="2"
              class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white placeholder-slate-400 dark:placeholder-slate-500 outline-none transition-all">
          </div>
        </div>

        <div class="sm:col-span-2 flex items-center justify-end gap-3 pt-4 border-t border-slate-100 dark:border-slate-800">
          <button type="button" @click="ajoutOuvert = false" class="px-5 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white transition-colors">Annuler</button>
          <button type="submit" :disabled="enAjout" class="rounded-xl bg-emerald-500 hover:bg-emerald-600 text-white px-6 py-2.5 text-sm font-bold disabled:opacity-60 transition-all inline-flex items-center gap-2">
            <Loader2 v-if="enAjout" class="w-4 h-4 animate-spin" />
            <Plus v-else class="w-4 h-4" />
            Ajouter & programmer
          </button>
        </div>
      </form>
    </UiModal>

    <!-- Création d'une matière du référentiel -->
    <UiModal :ouvert="creationOuvert" @fermer="creationOuvert = false" titre="Nouvelle matière" sous-titre="Ajout au référentiel global des matières">
      <form class="grid grid-cols-1 sm:grid-cols-2 gap-4" @submit.prevent="creerMatiere">
        <div class="sm:col-span-2 space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Nom de la matière *</label>
          <input v-model="creation.nom" placeholder="Ex : Mathématiques" required
            class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white placeholder-slate-400 dark:placeholder-slate-500 outline-none transition-all focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500">
        </div>
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Abréviation</label>
          <input v-model="creation.abreviation" placeholder="Ex : MATHS"
            class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white placeholder-slate-400 dark:placeholder-slate-500 outline-none transition-all">
        </div>
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Code (optionnel)</label>
          <input v-model="creation.code" placeholder="Auto si vide"
            class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white placeholder-slate-400 dark:placeholder-slate-500 outline-none transition-all">
        </div>
        <div class="sm:col-span-2 flex items-center justify-end gap-3 pt-4 border-t border-slate-100 dark:border-slate-800">
          <button type="button" @click="creationOuvert = false" class="px-5 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white transition-colors">Annuler</button>
          <button type="submit" :disabled="enCreation" class="rounded-xl bg-emerald-500 hover:bg-emerald-600 text-white px-6 py-2.5 text-sm font-bold disabled:opacity-60 transition-all inline-flex items-center gap-2">
            <Loader2 v-if="enCreation" class="w-4 h-4 animate-spin" />
            <Plus v-else class="w-4 h-4" />
            Créer la matière
          </button>
        </div>
      </form>
    </UiModal>

    <!-- Confirmation : retrait d'une matière d'un niveau -->
    <UiModal :ouvert="retraitOuvert && !!retraitCible" @fermer="retraitOuvert = false" titre="Retirer du programme ?" sous-titre="Cette action est irréversible">
      <template v-if="retraitCible">
        <div class="flex items-start gap-3 p-4 rounded-2xl bg-red-50 dark:bg-red-500/10 border border-red-100 dark:border-red-500/20 mb-4">
          <div class="w-10 h-10 rounded-xl bg-red-100 dark:bg-red-500/20 text-red-600 dark:text-red-400 flex items-center justify-center shrink-0">
            <Trash2 class="w-5 h-5" />
          </div>
          <div>
            <p class="text-sm font-bold text-slate-800 dark:text-slate-200">
              Retirer <span class="text-red-600 dark:text-red-400">{{ retraitCible.matiere.nom }}</span> du programme de <span class="text-red-600 dark:text-red-400">{{ retraitCible.niveau.nom }}</span> ?
            </p>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
              La matière disparaîtra de toutes les classes du niveau. S'il existe déjà des notes, le retrait sera refusé.
            </p>
          </div>
        </div>
        <div class="flex justify-end gap-3">
          <button @click="retraitOuvert = false" class="px-5 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white transition-colors">Annuler</button>
          <button :disabled="enRetrait" @click="retirerMatiere" class="rounded-xl bg-red-600 hover:bg-red-700 text-white px-6 py-2.5 text-sm font-bold disabled:opacity-60 shadow-lg shadow-red-600/25 transition-all">
            {{ enRetrait ? 'Retrait…' : 'Retirer' }}
          </button>
        </div>
      </template>
    </UiModal>

    <!-- Confirmation : suppression d'une matière du référentiel -->
    <UiModal :ouvert="suppressionOuvert && !!matiereASupprimer" @fermer="suppressionOuvert = false" titre="Supprimer la matière ?" sous-titre="Cette action est irréversible">
      <template v-if="matiereASupprimer">
        <div class="flex items-start gap-3 p-4 rounded-2xl bg-red-50 dark:bg-red-500/10 border border-red-100 dark:border-red-500/20 mb-4">
          <div class="w-10 h-10 rounded-xl bg-red-100 dark:bg-red-500/20 text-red-600 dark:text-red-400 flex items-center justify-center shrink-0">
            <Trash2 class="w-5 h-5" />
          </div>
          <div>
            <p class="text-sm font-bold text-slate-800 dark:text-slate-200">
              Supprimer <span class="text-red-600 dark:text-red-400">{{ matiereASupprimer.nom }}</span> du référentiel ?
            </p>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
              Impossible tant que la matière est encore utilisée dans un niveau (6ème → Terminale).
            </p>
          </div>
        </div>
        <div class="flex justify-end gap-3">
          <button @click="suppressionOuvert = false" class="px-5 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white transition-colors">Annuler</button>
          <button :disabled="enSuppression" @click="supprimerMatiere" class="rounded-xl bg-red-600 hover:bg-red-700 text-white px-6 py-2.5 text-sm font-bold disabled:opacity-60 shadow-lg shadow-red-600/25 transition-all">
            {{ enSuppression ? 'Suppression…' : 'Supprimer' }}
          </button>
        </div>
      </template>
    </UiModal>

    <!-- Création d'une année scolaire -->
    <UiModal :ouvert="creationAnneeOuvert" @fermer="creationAnneeOuvert = false" titre="Nouvelle année scolaire" sous-titre="La nouvelle année sera créée avec ses trois trimestres">
      <form class="grid grid-cols-1 sm:grid-cols-2 gap-4" @submit.prevent="creerAnnee">
        <div class="sm:col-span-2 space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Libellé de l'année *</label>
          <input v-model="creationAnnee.libelle" placeholder="Ex : 2026-2027" required
            class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white placeholder-slate-400 dark:placeholder-slate-500 outline-none transition-all focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500">
        </div>
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Date de début (optionnelle)</label>
          <input v-model="creationAnnee.debut" type="date"
            class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none transition-all">
        </div>
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Date de fin (optionnelle)</label>
          <input v-model="creationAnnee.fin" type="date"
            class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none transition-all">
        </div>
        <div class="sm:col-span-2 flex items-center justify-end gap-3 pt-4 border-t border-slate-100 dark:border-slate-800">
          <button type="button" @click="creationAnneeOuvert = false" class="px-5 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white transition-colors">Annuler</button>
          <button type="submit" :disabled="enCreationAnnee" class="rounded-xl bg-emerald-500 hover:bg-emerald-600 text-white px-6 py-2.5 text-sm font-bold disabled:opacity-60 transition-all inline-flex items-center gap-2">
            <Loader2 v-if="enCreationAnnee" class="w-4 h-4 animate-spin" />
            <Plus v-else class="w-4 h-4" />
            Créer l'année
          </button>
        </div>
      </form>
    </UiModal>

    <!-- Édition d'une année scolaire -->
    <UiModal :ouvert="editionAnneeOuvert && !!anneeEnEdition" @fermer="editionAnneeOuvert = false" titre="Modifier l'année scolaire" :sous-titre="`Promotion — ${anneeEnEdition?.annee ?? ''}`">
      <template v-if="anneeEnEdition">
        <form class="grid grid-cols-1 sm:grid-cols-2 gap-4" @submit.prevent="editerAnnee">
          <div class="sm:col-span-2 space-y-1.5">
            <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Libellé de l'année *</label>
            <input v-model="editionAnnee.libelle" required
              class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none transition-all focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500">
          </div>
          <div class="space-y-1.5">
            <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Date de début</label>
            <input v-model="editionAnnee.debut" type="date"
              class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none transition-all">
          </div>
          <div class="space-y-1.5">
            <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Date de fin</label>
            <input v-model="editionAnnee.fin" type="date"
              class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none transition-all">
          </div>
          <div class="sm:col-span-2 space-y-1.5">
            <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Statut</label>
            <select v-model="editionAnnee.statut"
              class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none transition-all">
              <option value="En cours">En cours</option>
              <option value="Terminée">Terminée</option>
            </select>
            <p class="text-xs text-slate-400 dark:text-slate-500">Passer à « En cours » désactive automatiquement les autres années.</p>
          </div>

          <div class="sm:col-span-2 pt-2 border-t border-slate-100 dark:border-slate-800">
            <h3 class="text-sm font-black text-slate-900 dark:text-white mb-1">Cadre de modification des notes</h3>
            <p class="text-xs text-slate-500 dark:text-slate-400">Contrôle la fenêtre pendant laquelle un enseignant peut corriger une note déjà saisie.</p>
          </div>

          <div class="space-y-1.5">
            <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Délai après saisie (semaines)</label>
            <input v-model.number="editionAnnee.delai_modification_notes_semaines" type="number" min="0" max="52"
              class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none transition-all focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500">
            <p class="text-xs text-slate-400 dark:text-slate-500">0 = pas de limite relative.</p>
          </div>

          <div class="space-y-1.5">
            <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Date limite absolue (optionnelle)</label>
            <input v-model="editionAnnee.date_limite_modification_notes" type="date"
              class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none transition-all focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500">
            <p class="text-xs text-slate-400 dark:text-slate-500">Garde-fou : au-delà, plus aucune modification.</p>
          </div>

          <div class="sm:col-span-2 space-y-1.5">
            <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Qui est bloqué hors délai ?</label>
            <select v-model="editionAnnee.blocage_notes"
              class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none transition-all">
              <option value="tous">Tout le monde (enseignants et direction)</option>
              <option value="enseignants">Enseignants uniquement (la direction garde la main)</option>
              <option value="aucun">Personne (jamais de verrouillage)</option>
            </select>
          </div>

          <div class="sm:col-span-2 flex items-center justify-end gap-3 pt-4 border-t border-slate-100 dark:border-slate-800">
            <button type="button" @click="editionAnneeOuvert = false" class="px-5 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white transition-colors">Annuler</button>
            <button type="submit" :disabled="enEditionAnnee" class="rounded-xl bg-emerald-500 hover:bg-emerald-600 text-white px-6 py-2.5 text-sm font-bold disabled:opacity-60 transition-all inline-flex items-center gap-2">
              <Loader2 v-if="enEditionAnnee" class="w-4 h-4 animate-spin" />
              Enregistrer
            </button>
          </div>
        </form>
      </template>
    </UiModal>
  </div>
</template>