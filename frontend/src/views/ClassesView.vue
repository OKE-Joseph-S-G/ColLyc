<script setup>
import { onMounted, reactive, ref, computed, watch } from 'vue'
import { motion, AnimatePresence } from 'motion-v'
import { api } from '../services/api.js'
import { useAuth } from '../stores/auth.js'
import { toastSucces, toastErreur } from '../stores/toasts.js'
import { Plus, Pencil, Trash2, School, Users, BookOpen, ChevronRight, X, Loader2, GraduationCap, ShieldCheck, UserCheck, Save } from '@lucide/vue'
import UiModal from '../components/ui/UiModal.vue'

const classes = ref([])
const niveaux = ref([])
const formulaireOuvert = ref(false)
const enCours = ref(false)
const chargement = ref(false)

const detailOuvert = ref(false)
const classeDetail = ref(null)
const classeProgramme = ref([])
const classeInscrits = ref([])
const chargementDetail = ref(false)

const { state } = useAuth()
const estDirection = computed(() => ['super_admin', 'directeur', 'censeur'].includes(state.user?.role))
const enseignants = ref([])
const principalId = ref('')
const selectionMatiere = reactive({})
const enregistrementAffectations = ref(false)

// Profs réellement affectés à une matière de la classe (pour le repère visuel).
// Seuls les enseignants dont la matière standard correspond à la matière du pivot
// de la colonne sont proposés dans la modale d'affectation (la règle métier interdit
// d'affecter un prof à une matière autre que sa matière standard).
const enseignantsDeLaMatiere = (mod) => enseignants.value.filter(ens => Number(ens.matiere_id) === Number(mod.matiere_id))

const profsDeLaClasse = computed(() => {
  if (!classeDetail.value) return []
  const ids = new Set(classeProgramme.value.map(m => selectionMatiere[m.id]).filter(Boolean))
  return enseignants.value.filter(e => ids.has(String(e.id)))
})

const principalChoisi = computed(() => {
  if (!principalId.value) return null
  return enseignants.value.find(e => String(e.id) === String(principalId.value)) ?? null
})

function estPrincipal (ens) {
  return String(principalId.value) === String(ens.id)
}

function enseigneIci (ensId) {
  return classeProgramme.value.some(m => String(selectionMatiere[m.id]) === String(ensId))
}

// Auto par défaut : le premier enseignant affecté à une matière devient PP si aucun n'est choisi.
watch(selectionMatiere, () => {
  if (principalId.value) return
  const premier = classeProgramme.value.find(m => selectionMatiere[m.id])
  if (premier) principalId.value = selectionMatiere[premier.id]
}, { deep: true })

// Profs déjà retenus sur une autre matière de la classe (bloqués sur cette ligne).
function profsPris (matId) {
  const pris = new Set()
  classeProgramme.value.forEach(m => {
    if (m.id !== matId && selectionMatiere[m.id]) pris.add(Number(selectionMatiere[m.id]))
  })
  return pris
}

const nouveau = reactive({ nom: '', niveau_id: '', effectif_max: 60 })

const editionOuvert = ref(false)
const classeEnEdition = ref(null)
const edition = reactive({ nom: '', niveau_id: '', effectif_max: 60 })

const suppressionOuvert = ref(false)
const classeASupprimer = ref(null)
const enSuppression = ref(false)

const palettes = {
  emerald: {
    gradient: 'from-emerald-500 to-teal-600',
    soft: 'bg-emerald-100/70 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-400 border-emerald-200/70 dark:border-emerald-500/20',
    shadow: 'shadow-emerald-600/25',
  },
  blue: {
    gradient: 'from-blue-500 to-indigo-600',
    soft: 'bg-blue-100/70 dark:bg-blue-500/15 text-blue-700 dark:text-blue-400 border-blue-200/70 dark:border-blue-500/20',
    shadow: 'shadow-blue-600/25',
  },
  slate: {
    gradient: 'from-slate-500 to-slate-700',
    soft: 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 border-slate-200 dark:border-slate-700',
    shadow: 'shadow-slate-600/25',
  },
}

const couleursCycle = { 'Premier cycle': 'emerald', 'Second cycle': 'blue' }

function palette (classe) {
  const cycle = classe.niveau?.cycle_libelle ?? ''
  return palettes[couleursCycle[cycle] ?? 'slate']
}

const totalEffectif = computed(() => classes.value.reduce((s, c) => s + (c.effectif ?? 0), 0))
const totalCoef = computed(() => {
  let n = 0
  classes.value.forEach(c => { if (c.niveau?.coef_total) n = c.niveau.coef_total })
  return n || '—'
})

async function charger () {
  chargement.value = true
  try {
    const [c, n] = await Promise.all([api.get('/classes'), api.get('/niveaux')])
    classes.value = c.data
    niveaux.value = n.data
    if (!nouveau.niveau_id && niveaux.value.length > 0) nouveau.niveau_id = niveaux.value[0].id
  } catch (e) { toastErreur(e.message) } finally { chargement.value = false }
}

async function ouvrirDetail (classe) {
  classeDetail.value = classe
  detailOuvert.value = true
  chargementDetail.value = true
  classeProgramme.value = []
  classeInscrits.value = []
  principalId.value = classe.professeur_principal?.id ?? ''
  try {
    const [p, i] = await Promise.all([
      api.get(`/classes/${classe.id}/programme`),
      api.get(`/classes/${classe.id}/inscriptions`),
    ])
    classeProgramme.value = p.data || []
    classeInscrits.value = (i.data || []).filter(x => x.statut === 'actif')
  } catch (e) { toastErreur(e.message) } finally { chargementDetail.value = false }

  classeProgramme.value.forEach(cm => {
    selectionMatiere[cm.id] = cm.enseignant_id ?? ''
  })

  if (!estDirection.value) return
  try {
    const ens = await api.get('/enseignants')
    enseignants.value = ens.data || []
  } catch { enseignants.value = [] }
}

const affectationsModifiees = computed(() => {
  if (!classeDetail.value) return false
  const ppDiff = principalId.value !== (classeDetail.value.professeur_principal?.id ?? '')
  const matDiff = classeProgramme.value.some(m => selectionMatiere[m.id] !== (m.enseignant_id ?? ''))
  return ppDiff || matDiff
})

async function enregistrerAffectations () {
  if (!classeDetail.value || !affectationsModifiees.value) return
  enregistrementAffectations.value = true
  try {
    const reponse = await api.post(`/classes/${classeDetail.value.id}/affectations-enseignants`, {
      professeur_principal_id: principalId.value ? Number(principalId.value) : null,
      affectations: classeProgramme.value.map(m => ({
        matiere_id: m.matiere_id,
        enseignant_id: selectionMatiere[m.id] ? Number(selectionMatiere[m.id]) : null,
      })),
    })
    const d = reponse.data
    classeDetail.value.professeur_principal = d.professeur_principal_id
      ? { id: d.professeur_principal_id, nom_complet: d.professeur_principal_nom }
      : null
    d.affectations.forEach(a => {
      const mat = classeProgramme.value.find(m => m.id === a.id)
      if (mat) {
        mat.enseignant_id = a.enseignant_id
        mat.enseignant_nom = a.enseignant_nom
        selectionMatiere[mat.id] = a.enseignant_id ?? ''
      }
    })
    toastSucces('Affectations enregistrées avec succès.')
  } catch (e) { toastErreur(e.message) } finally { enregistrementAffectations.value = false }
}

async function creer () {
  enCours.value = true
  try {
    const niveau = niveaux.value.find((nv) => nv.id === Number(nouveau.niveau_id))
    const annees = (await api.get('/trimestres')).data
    const anneeId = annees[0]?.annee_scolaire_id
    const reponse = await api.post('/classes', {
      nom: nouveau.nom,
      niveau_id: nouveau.niveau_id,
      annee_scolaire_id: anneeId,
      effectif_max: nouveau.effectif_max,
    })
    toastSucces(`Classe ${reponse.data.data?.nom ?? reponse.data.nom} créée — matières & coefficients copiés depuis ${niveau?.nom}.`)
    formulaireOuvert.value = false
    nouveau.nom = ''
    await charger()
  } catch (e) { toastErreur(e.message) } finally { enCours.value = false }
}

function ouvrirEdition (classe) {
  classeEnEdition.value = classe
  edition.nom = classe.nom
  edition.niveau_id = classe.niveau?.id ?? ''
  edition.effectif_max = classe.effectif_max ?? 60
  editionOuvert.value = true
}

async function editer () {
  enCours.value = true
  try {
    await api.put('/classes/' + classeEnEdition.value.id, {
      nom: edition.nom,
      niveau_id: edition.niveau_id,
      effectif_max: edition.effectif_max,
    })
    toastSucces('Classe modifiée.')
    editionOuvert.value = false
    await charger()
  } catch (e) { toastErreur(e.message) } finally { enCours.value = false }
}

function ouvrirSuppression (classe) {
  classeASupprimer.value = classe
  suppressionOuvert.value = true
}

async function supprimer () {
  enSuppression.value = true
  try {
    await api.delete('/classes/' + classeASupprimer.value.id)
    toastSucces(`Classe ${classeASupprimer.value.nom} supprimée.`)
    suppressionOuvert.value = false
    classeASupprimer.value = null
    await charger()
  } catch (e) { toastErreur(e.message) } finally { enSuppression.value = false }
}

onMounted(charger)
</script>

<template>
  <div class="space-y-6">
    <!-- En-tête -->
    <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-5">
      <div>
        <div class="flex items-center gap-3">
          <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-blue-500 to-indigo-600 text-white flex items-center justify-center shadow-lg shadow-blue-600/25">
            <School class="w-6 h-6" />
          </div>
          <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-slate-900 dark:text-white">Classes & Programmes</h1>
            <p class="text-slate-500 dark:text-slate-400 mt-0.5 text-sm font-medium">Les matières et coefficients officiels sont copiés automatiquement.</p>
          </div>
        </div>
      </div>
      <motion.button
        v-if="estDirection"
        @click="formulaireOuvert = true"
        :while-hover="{ scale: 1.03 }"
        :while-tap="{ scale: 0.97 }"
        class="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 hover:from-emerald-600 hover:to-teal-700 text-white px-5 py-2.5 text-sm font-bold shadow-lg shadow-emerald-600/30 transition-all"
      >
        <Plus class="w-4 h-4" /> Créer une classe
      </motion.button>
    </div>

    <!-- Micro KPI -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
      <div class="glass rounded-3xl p-5 flex items-center gap-4 border border-white/40 dark:border-slate-800">
        <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-emerald-500 to-teal-600 text-white flex items-center justify-center shadow-lg shadow-emerald-600/25">
          <School class="w-5 h-5" />
        </div>
        <div>
          <div class="text-[10px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500">Classes</div>
          <div class="text-2xl font-black text-slate-900 dark:text-white tabular-nums">{{ classes.length }}</div>
        </div>
      </div>
      <div class="glass rounded-3xl p-5 flex items-center gap-4 border border-white/40 dark:border-slate-800">
        <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-amber-500 to-orange-600 text-white flex items-center justify-center shadow-lg shadow-amber-600/25">
          <Users class="w-5 h-5" />
        </div>
        <div>
          <div class="text-[10px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500">Effectif total</div>
          <div class="text-2xl font-black text-slate-900 dark:text-white tabular-nums">{{ totalEffectif }}</div>
        </div>
      </div>
      <div class="glass rounded-3xl p-5 flex items-center gap-4 border border-white/40 dark:border-slate-800">
        <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-violet-500 to-purple-600 text-white flex items-center justify-center shadow-lg shadow-violet-600/25">
          <BookOpen class="w-5 h-5" />
        </div>
        <div>
          <div class="text-[10px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500">Cycles couverts</div>
          <div class="text-2xl font-black text-slate-900 dark:text-white">{{ ['6','5','4','3'].some(n => classes.some(c => c.nom?.startsWith(n))) ? 'Premier + ' : '' }}Second</div>
        </div>
      </div>
    </div>

    <!-- Skeletons -->
    <div v-if="chargement" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-5">
      <div v-for="i in 8" :key="i" class="skeleton h-56 rounded-3xl"></div>
    </div>

    <!-- Grille -->
    <div v-else-if="classes.length === 0" class="rounded-3xl border border-dashed border-slate-300 dark:border-slate-700 bg-white/50 dark:bg-slate-900/50 p-16 text-center">
      <div class="w-14 h-14 rounded-2xl bg-gradient-to-br from-slate-100 to-slate-200 dark:from-slate-800 dark:to-slate-700 flex items-center justify-center mx-auto mb-4">
        <School class="w-7 h-7 text-slate-400 dark:text-slate-500" />
      </div>
      <p class="text-slate-600 dark:text-slate-300 font-bold">Aucune classe pour le moment.</p>
      <p class="text-sm text-slate-400 dark:text-slate-500 mt-1">Commencez par créer la première classe de l'établissement.</p>
    </div>

    <div v-else class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-5">
      <motion.div
        v-for="(classe, i) in classes"
        :key="classe.id"
        :initial="{ opacity: 0, y: 24 }"
        :animate="{ opacity: 1, y: 0, transition: { delay: i * 0.06, type: 'spring', stiffness: 120, damping: 18 } }"
        @click="ouvrirDetail(classe)"
        class="group relative overflow-hidden rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm hover:shadow-2xl hover:shadow-slate-900/10 dark:hover:shadow-black/50 hover:-translate-y-1.5 transition-all duration-300 cursor-pointer"
      >
        <!-- Bandeau supérieur -->
        <div class="relative h-20 bg-gradient-to-br overflow-hidden" :class="palette(classe).gradient">
          <div class="absolute -right-6 -top-8 w-28 h-28 rounded-full bg-white/15 blur-xl"></div>
          <div class="absolute right-4 top-4 w-14 h-14 rounded-2xl bg-white/15 backdrop-blur-sm border border-white/20 flex items-center justify-center shadow-inner transition-transform duration-300 group-hover:scale-110 group-hover:rotate-6">
            <School class="w-7 h-7 text-white" />
          </div>
          <div class="absolute bottom-0 left-0 right-0 px-5 pb-3">
            <span class="inline-flex text-[10px] font-black uppercase tracking-widest bg-white/20 backdrop-blur-sm text-white px-2 py-0.5 rounded-full border border-white/20">
              {{ classe.niveau?.cycle_libelle ?? 'Cycle' }}
            </span>
          </div>
        </div>

        <div class="p-5">
          <div class="flex items-start justify-between">
            <div>
              <h3 class="text-xl font-black text-slate-900 dark:text-white tracking-tight">{{ classe.nom }}</h3>
              <span class="inline-flex mt-1.5 px-2.5 py-0.5 rounded-full text-xs font-bold" :class="palette(classe).soft">
                {{ classe.niveau?.nom }}
              </span>
            </div>
          </div>

          <!-- Effectif -->
          <div class="mt-4">
            <div class="flex items-center justify-between text-xs font-bold text-slate-500 dark:text-slate-400 mb-1.5">
              <span class="flex items-center gap-1.5"><Users class="w-3.5 h-3.5" /> Effectif</span>
              <span class="text-slate-900 dark:text-white">{{ classe.effectif ?? 0 }} / {{ classe.effectif_max }}</span>
            </div>
            <div class="w-full bg-slate-100 dark:bg-slate-800 rounded-full h-2 overflow-hidden">
              <motion.div
                class="h-2 rounded-full"
                :class="((classe.effectif ?? 0) / classe.effectif_max) > 0.9 ? 'bg-gradient-to-r from-red-500 to-orange-500' : 'bg-gradient-to-r from-emerald-400 to-teal-500'"
                :initial="{ width: 0 }"
                :animate="{ width: Math.min(100, ((classe.effectif ?? 0) / classe.effectif_max) * 100) + '%' }"
                :transition="{ delay: 0.3 + i * 0.05, duration: 0.9, ease: 'easeOut' }"
              />
            </div>
          </div>

          <div class="flex items-center justify-between pt-4 mt-4 border-t border-slate-100 dark:border-slate-800">
            <div class="flex items-center gap-1.5 text-xs font-semibold text-slate-400 dark:text-slate-500">
              <BookOpen class="w-3.5 h-3.5" />
              <span>{{ classe.serie ? `Série ${classe.serie.code}` : 'Tronc commun' }}</span>
            </div>
            <div class="flex items-center gap-3 opacity-0 group-hover:opacity-100 transition-opacity">
              <template v-if="estDirection">
                <button @click.stop="ouvrirSuppression(classe)" class="inline-flex items-center gap-1 text-xs font-black text-red-600 dark:text-red-400 hover:text-red-800 dark:hover:text-red-300 transition-colors" title="Supprimer la classe">
                  <Trash2 class="w-3.5 h-3.5" />
                </button>
                <button @click.stop="ouvrirEdition(classe)" class="inline-flex items-center gap-1 text-xs font-black text-blue-600 dark:text-blue-400 hover:text-blue-800 dark:hover:text-blue-300 transition-colors">
                  <Pencil class="w-3.5 h-3.5" />
                </button>
              </template>
              <span class="inline-flex items-center gap-1 text-xs font-black text-emerald-600 dark:text-emerald-400">
                Détails <ChevronRight class="w-3.5 h-3.5 group-hover:translate-x-0.5 transition-transform" />
              </span>
            </div>
          </div>
        </div>
      </motion.div>
    </div>

    <!-- Modale Création -->
    <UiModal :ouvert="formulaireOuvert" @fermer="formulaireOuvert = false" titre="Nouvelle Classe" sous-titre="Le programme officiel sera copié depuis le niveau sélectionné">
      <form class="grid grid-cols-1 sm:grid-cols-2 gap-4" @submit.prevent="creer">
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Nom de la classe</label>
          <input v-model="nouveau.nom" placeholder="Ex : 6ème M1" required
            class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all placeholder-slate-400 dark:placeholder-slate-500">
        </div>
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Effectif maximum</label>
          <input v-model.number="nouveau.effectif_max" type="number" min="1" max="200"
            class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all">
        </div>
        <div class="sm:col-span-2 space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Niveau officiel</label>
          <select v-model="nouveau.niveau_id"
            class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none transition-all">
            <option v-for="n in niveaux" :key="n.id" :value="n.id">{{ n.nom }} — {{ n.cycle_libelle }}</option>
          </select>
        </div>
        <div class="sm:col-span-2 flex flex-col-reverse sm:flex-row items-center justify-end gap-3 pt-4 border-t border-slate-100 dark:border-slate-800 mt-2">
          <button type="button" @click="formulaireOuvert = false"
            class="w-full sm:w-auto px-5 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white transition-colors">Annuler</button>
          <motion.button :disabled="enCours" type="submit" :while-tap="{ scale: 0.98 }"
            class="w-full sm:w-auto rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 text-white px-7 py-2.5 text-sm font-bold disabled:opacity-60 shadow-lg shadow-emerald-600/25 transition-all">
            {{ enCours ? 'Création…' : 'Créer la classe' }}
          </motion.button>
        </div>
      </form>
    </UiModal>

    <!-- Modale Édition -->
    <UiModal :ouvert="editionOuvert" @fermer="editionOuvert = false" titre="Modifier la Classe" sous-titre="Mettez à jour les informations de la classe">
      <form class="grid grid-cols-1 sm:grid-cols-2 gap-4" @submit.prevent="editer">
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Nom de la classe</label>
          <input v-model="edition.nom" placeholder="Ex : 6ème M1" required
            class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all placeholder-slate-400 dark:placeholder-slate-500">
        </div>
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Effectif maximum</label>
          <input v-model.number="edition.effectif_max" type="number" min="1" max="200"
            class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all">
        </div>
        <div class="sm:col-span-2 space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Niveau officiel</label>
          <select v-model="edition.niveau_id"
            class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none transition-all">
            <option v-for="n in niveaux" :key="n.id" :value="n.id">{{ n.nom }} — {{ n.cycle_libelle }}</option>
          </select>
        </div>
        <div class="sm:col-span-2 flex flex-col-reverse sm:flex-row items-center justify-end gap-3 pt-4 border-t border-slate-100 dark:border-slate-800 mt-2">
          <button type="button" @click="editionOuvert = false"
            class="w-full sm:w-auto px-5 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white transition-colors">Annuler</button>
          <motion.button :disabled="enCours" type="submit" :while-tap="{ scale: 0.98 }"
            class="w-full sm:w-auto rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 text-white px-7 py-2.5 text-sm font-bold disabled:opacity-60 shadow-lg shadow-emerald-600/25 transition-all">
            {{ enCours ? 'Modification…' : 'Enregistrer' }}
          </motion.button>
        </div>
      </form>
    </UiModal>

    <!-- Modale Détails de classe -->
    <UiModal :ouvert="detailOuvert && !!classeDetail" @fermer="detailOuvert = false" titre="Détail de la classe" sous-titre="Programme officiel & effectifs">
      <template v-if="classeDetail">
        <div class="flex items-center gap-4 mb-5 p-4 rounded-2xl bg-gradient-to-br from-blue-50 to-indigo-50 dark:from-blue-500/10 dark:to-indigo-500/5 border border-blue-100 dark:border-blue-500/20">
          <div class="w-14 h-14 rounded-2xl bg-gradient-to-br text-white flex items-center justify-center shadow-lg" :class="[palette(classeDetail).gradient, palette(classeDetail).shadow]">
            <School class="w-7 h-7" />
          </div>
          <div>
            <div class="text-xl font-black text-slate-900 dark:text-white">{{ classeDetail.nom }}</div>
            <div class="text-sm font-semibold text-slate-500 dark:text-slate-400 mt-0.5">{{ classeDetail.niveau?.nom }} · {{ classeInscrits.length }} élèves inscrits</div>
          </div>
        </div>

        <div v-if="chargementDetail" class="flex flex-col items-center justify-center py-14">
          <Loader2 class="w-9 h-9 text-emerald-500 animate-spin mb-3" />
          <p class="text-sm text-slate-500 dark:text-slate-400 font-medium">Chargement du programme…</p>
        </div>

        <template v-else>
          <!-- Affectation des enseignants (direction) -->
          <div v-if="estDirection" class="mb-6 p-4 rounded-2xl bg-gradient-to-br from-emerald-50 to-teal-50 dark:from-emerald-500/5 dark:to-teal-500/5 border border-emerald-100 dark:border-emerald-500/20">
            <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
              <h4 class="font-black text-slate-900 dark:text-white flex items-center gap-2 text-sm">
                <GraduationCap class="w-4 h-4 text-emerald-500" /> Professeur principal & affectations
              </h4>
              <div class="flex items-center gap-2">
                <span v-if="affectationsModifiees" class="text-[10px] font-black text-amber-600 dark:text-amber-400 px-2 py-1 rounded-lg bg-amber-50 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/20">
                  Modifications non enregistrées
                </span>
                <motion.button
                  :disabled="!affectationsModifiees || enregistrementAffectations"
                  @click="enregistrerAffectations"
                  :while-tap="{ scale: 0.98 }"
                  class="inline-flex items-center justify-center gap-1.5 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 hover:from-emerald-600 hover:to-teal-700 text-white px-4 py-2.5 text-xs font-bold disabled:opacity-50 disabled:cursor-not-allowed shadow-lg shadow-emerald-600/20 transition-all">
                  <Loader2 v-if="enregistrementAffectations" class="w-4 h-4 animate-spin" />
                  <Save v-else class="w-4 h-4" /> Enregistrer les affectations
                </motion.button>
              </div>
            </div>

            <div class="mb-4">
              <label class="block text-[10px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500 mb-1.5">Professeur principal <span class="normal-case text-slate-400">(choix libre — une matière lui sera attribuée automatiquement si besoin)</span></label>
              <select v-model="principalId"
                class="w-full px-3 py-2.5 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none transition-all focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 disabled:opacity-50">
                <option value="">— Aucun professeur principal —</option>
                <option v-for="ens in enseignants" :key="`pp-${ens.id}`" :value="ens.id">
                  {{ ens.nom_complet }}{{ enseigneIci(ens.id) ? ' — enseigne déjà ici' : ' — matière à attribuer' }}
                </option>
              </select>
              <div v-if="principalChoisi" class="mt-2 flex flex-wrap items-center gap-2">
                <span class="inline-flex items-center gap-1 text-[10px] font-black text-amber-700 dark:text-amber-400 px-2 py-1 rounded-lg bg-amber-100 dark:bg-amber-500/15 border border-amber-200 dark:border-amber-500/25">
                  <ShieldCheck class="w-3 h-3" /> Professeur principal — {{ principalChoisi.nom_complet }}
                </span>
                <span class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">
                  {{ enseigneIci(principalChoisi.id) ? `Enseigne déjà une matière de ${classeDetail.nom}.` : `Recevra automatiquement une matière libre de ${classeDetail.nom} à l'enregistrement.` }}
                </span>
              </div>
            </div>

            <div class="rounded-xl bg-white/60 dark:bg-slate-900/40 p-3 border border-white/40 dark:border-slate-800">
              <div class="text-[10px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500 mb-2.5">
                Affecter un enseignant par matière (un seul par matière)
              </div>
              <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                <div v-for="mat in classeProgramme" :key="`ens-${mat.id}`"
                  class="flex items-center gap-2 bg-white dark:bg-slate-800/60 border border-slate-100 dark:border-slate-700 rounded-xl p-1.5 pl-2">
                  <span class="shrink-0 px-1.5 py-0.5 rounded-md bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 text-[10px] font-black tracking-wide" :title="mat.nom">{{ mat.abreviation ?? mat.code ?? mat.nom }}</span>
                  <span class="flex-1 min-w-0 text-xs font-bold text-slate-700 dark:text-slate-300 truncate" :title="mat.nom">{{ mat.nom }}</span>
                  <select v-model="selectionMatiere[mat.id]"
                    class="w-32 shrink-0 px-2 py-1.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg text-xs dark:text-white outline-none transition-all">
                    <option value="">Aucun</option>
                    <option v-for="ens in enseignantsDeLaMatiere(mat)" :key="`${mat.id}-${ens.id}`" :value="ens.id" :disabled="profsPris(mat.id).has(ens.id)">{{ ens.nom_complet }}{{ estPrincipal(ens) ? ' ★ PP' : '' }}</option>
                  </select>
                </div>
              </div>
            </div>
          </div>

          <!-- Programme -->
          <div class="mb-6">
            <h4 class="font-black text-slate-900 dark:text-white mb-3 flex items-center gap-2 text-sm">
              <BookOpen class="w-4 h-4 text-blue-500" /> Programme — {{ classeProgramme.length }} matières
            </h4>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 max-h-52 overflow-y-auto pr-1 no-scrollbar">
              <motion.div
                v-for="(mat, i) in classeProgramme"
                :key="mat.id"
                :initial="{ opacity: 0, x: -10 }"
                :animate="{ opacity: 1, x: 0, transition: { delay: i * 0.04 } }"
                class="p-3 bg-slate-50 dark:bg-slate-800/50 border border-slate-100 dark:border-slate-800 rounded-xl group hover:border-emerald-300 dark:hover:border-emerald-500/30 transition-colors"
              >
                <div class="flex items-center justify-between">
                  <span class="flex items-center gap-1.5 min-w-0">
                    <span class="shrink-0 text-[10px] font-black text-blue-600 dark:text-blue-400 px-1.5 py-0.5 rounded-md bg-blue-50 dark:bg-blue-500/10" :title="mat.nom">{{ mat.abreviation ?? mat.code ?? mat.nom }}</span>
                    <span class="text-sm font-bold text-slate-700 dark:text-slate-300 truncate" :title="mat.nom">{{ mat.nom }}</span>
                  </span>
                  <span class="flex items-center gap-2 shrink-0">
                    <span v-if="mat.enseignant_nom" class="inline-flex items-center gap-1 text-[10px] font-black text-emerald-600 dark:text-emerald-400 px-2 py-0.5 rounded-full bg-emerald-100 dark:bg-emerald-500/10">
                      <UserCheck class="w-3 h-3" /> {{ mat.enseignant_nom }}
                    </span>
                    <span v-if="mat.enseignant_id && String(principalId.value) === String(mat.enseignant_id)" class="inline-flex text-[10px] font-black text-amber-700 dark:text-amber-400 px-2 py-0.5 rounded-full bg-amber-100 dark:bg-amber-500/15">
                      PP
                    </span>
                    <span class="text-xs font-black bg-blue-100 dark:bg-blue-500/20 text-blue-700 dark:text-blue-400 px-2 py-0.5 rounded-lg">×{{ mat.coefficient }}</span>
                  </span>
                </div>
              </motion.div>
            </div>
          </div>

          <!-- Inscrits -->
          <div>
            <h4 class="font-black text-slate-900 dark:text-white mb-3 flex items-center gap-2 text-sm">
              <Users class="w-4 h-4 text-emerald-500" /> Élèves inscrits ({{ classeInscrits.length }})
            </h4>
            <div v-if="classeInscrits.length === 0" class="p-6 bg-slate-50 dark:bg-slate-800/50 rounded-xl text-center text-sm text-slate-500 dark:text-slate-400 font-medium">
              Aucun élève n'est inscrit dans cette classe.
            </div>
            <div v-else class="max-h-56 overflow-y-auto rounded-xl border border-slate-100 dark:border-slate-800 no-scrollbar">
              <table class="w-full text-xs text-left">
                <thead class="bg-slate-50 dark:bg-slate-800/80 sticky top-0 border-b border-slate-100 dark:border-slate-800 font-bold text-slate-500 dark:text-slate-400">
                  <tr>
                    <th class="px-4 py-2.5">Nom & Prénoms</th>
                    <th class="px-4 py-2.5 text-center">Sexe</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-slate-50 dark:divide-slate-800/50 bg-white dark:bg-slate-900">
                  <tr v-for="insc in classeInscrits" :key="insc.id" class="hover:bg-emerald-50/40 dark:hover:bg-emerald-500/5 transition-colors">
                    <td class="px-4 py-2.5 font-bold text-slate-900 dark:text-slate-200">{{ insc.nom }} {{ insc.prenoms }}</td>
                    <td class="px-4 py-2.5 text-center">
                      <span v-if="(insc.sexe || insc.eleve?.sexe) === 'M'" class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-black bg-blue-100/80 dark:bg-blue-500/10 text-blue-700 dark:text-blue-400">M</span>
                      <span v-else-if="(insc.sexe || insc.eleve?.sexe) === 'F'" class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-black bg-pink-100/80 dark:bg-pink-500/10 text-pink-700 dark:text-pink-400">F</span>
                      <span v-else class="text-slate-400 dark:text-slate-500">-</span>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </template>
      </template>
    </UiModal>

    <!-- Modale Confirmation suppression -->
    <UiModal :ouvert="suppressionOuvert && !!classeASupprimer" @fermer="suppressionOuvert = false" titre="Supprimer la classe ?" sous-titre="Cette action est irréversible">
      <template v-if="classeASupprimer">
        <div class="flex items-start gap-3 p-4 rounded-2xl bg-red-50 dark:bg-red-500/10 border border-red-100 dark:border-red-500/20 mb-4">
          <div class="w-10 h-10 rounded-xl bg-red-100 dark:bg-red-500/20 text-red-600 dark:text-red-400 flex items-center justify-center shrink-0">
            <Trash2 class="w-5 h-5" />
          </div>
          <div>
            <p class="text-sm font-bold text-slate-800 dark:text-slate-200">
              Êtes-vous sûr de vouloir supprimer la classe <span class="text-red-600 dark:text-red-400">{{ classeASupprimer.nom }}</span> ?
            </p>
            <p v-if="(classeASupprimer.effectif ?? 0) > 0" class="text-xs text-slate-500 dark:text-slate-400 mt-1">
              Attention : {{ classeASupprimer.effectif }} élève(s) y sont encore inscrit(s) — la suppression sera refusée tant qu'ils n'auront pas été réaffectés.
            </p>
          </div>
        </div>
        <div class="flex justify-end gap-3">
          <button @click="suppressionOuvert = false"
            class="px-5 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white transition-colors">Annuler</button>
          <button :disabled="enSuppression" @click="supprimer"
            class="rounded-xl bg-red-600 hover:bg-red-700 text-white px-6 py-2.5 text-sm font-bold disabled:opacity-60 shadow-lg shadow-red-600/25 transition-all">
            {{ enSuppression ? 'Suppression…' : 'Supprimer' }}
          </button>
        </div>
      </template>
    </UiModal>
  </div>
</template>