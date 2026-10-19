<script setup>
import { computed, onMounted, ref, reactive, watch } from 'vue'
import { motion, AnimatePresence } from 'motion-v'
import { useRoute } from 'vue-router'
import { api } from '../services/api.js'
import { apiUpload } from '../services/api.js'
import { useAuth } from '../stores/auth.js'
import { toastSucces, toastErreur } from '../stores/toasts.js'
import { Save, PenTool, Plus, Loader2, CheckCircle2, Calculator, School, ClipboardList, FileSpreadsheet, UploadCloud, Download, Paperclip, X, AlertTriangle } from '@lucide/vue'
import UiModal from '../components/ui/UiModal.vue'
import AlerteJourNonOuvre from '../components/AlerteJourNonOuvre.vue'

const { state } = useAuth()
const estEnseignant = computed(() => state.user?.role === 'enseignant')
const route = useRoute()

const classes = ref([])
const classeId = ref('')
const programme = ref([])
const coursEnseignant = ref([])
const inscriptions = ref([])
const matiereId = ref('')
const enCours = ref(false)
const chargement = ref(false)
const recapOuvert = ref(false)

const nbInterros = ref(2)
const nbDevoirs = ref(2)
const MAX_INTERROS = 5
const MAX_DEVOIRS = 4

const notes = ref({})

const matieresSaisissables = computed(() => programme.value.filter(m => !m.est_conduite))
const matiereActive = computed(() => programme.value.find(m => m.id === Number(matiereId.value)))

const nbRenseignees = computed(() => {
  let n = 0
  notes.value && Object.values(notes.value).forEach(ligne => {
    Object.values(ligne).forEach(v => { if (v !== null && v !== undefined && v !== '') n++ })
  })
  return n
})

const modeImport = ref(false)
const fichierCsv = ref(null)
const fichierInputRef = ref(null)
const resultatsImport = ref(null)
const importType = ref('interrogation')
const importNumero = ref(1)

const dateEvaluation = ref(new Date().toISOString().slice(0, 10))
const rattrapage = ref(false)
const etatJour = ref(null)

const justificatif = ref('')
const captures = ref([])
const capturesInputRef = ref(null)

function onCapturesChange (e) {
  captures.value = Array.from(e.target.files || [])
}

function retirerCapture (index) {
  captures.value.splice(index, 1)
  if (capturesInputRef.value && captures.value.length === 0) capturesInputRef.value.value = ''
}

function reporterEvaluation (date) {
  dateEvaluation.value = date
  rattrapage.value = false
}

async function chargerClasses () {
  classes.value = (await api.get('/classes')).data
}

function coursDeLaClasse (clId) {
  if (!estEnseignant.value) return []
  return coursEnseignant.value
    .filter(c => c.classe_id === Number(clId))
    .map(c => ({
      id: c.classe_matiere_id,
      matiere_id: c.matiere_id,
      code: c.code,
      nom: c.matiere,
      est_conduite: false,
      coefficient: c.coefficient,
    }))
}

async function chargerClasse () {
  if (!classeId.value) return
  chargement.value = true
  try {
    if (estEnseignant.value) {
      // Le prof n'accède qu'aux matières qui lui sont affectées dans cette classe
      programme.value = coursDeLaClasse(classeId.value)
      const p = await api.get(`/classes/${classeId.value}/inscriptions`)
      inscriptions.value = p.data.filter(x => x.statut === 'actif')
      matiereId.value = programme.value.length ? String(programme.value[0].id) : ''
      reinitialiserNotes()
    } else {
      const [p, i] = await Promise.all([
        api.get(`/classes/${classeId.value}/programme`),
        api.get(`/classes/${classeId.value}/inscriptions`),
      ])
      programme.value = p.data
      inscriptions.value = i.data.filter(x => x.statut === 'actif')
      matiereId.value = ''
      reinitialiserNotes()
    }
  } catch (e) { toastErreur(e.message) } finally { chargement.value = false }
}

function reinitialiserNotes () {
  notes.value = {}
  nbInterros.value = 2
  nbDevoirs.value = 2
}

async function chargerNotesExistantes () {
  if (!matiereActive.value) return

  const trimestresRes = await api.get('/trimestres')
  const trimestre = (trimestresRes.data || []).find(t => t.actif)
  if (!trimestre) return

  try {
    const res = await api.get(`/classe-matieres/${matiereActive.value.id}/evaluations?trimestre_id=${trimestre.id}`)
    const evaluations = res.data || []

    let maxInterro = 0
    let maxDevoir = 0

    for (const ev of evaluations) {
      const prefix = ev.type === 'interrogation' ? 'int' : 'dev'
      if (ev.type === 'interrogation' && ev.numero > maxInterro) maxInterro = ev.numero
      if (ev.type === 'devoir' && ev.numero > maxDevoir) maxDevoir = ev.numero

      for (const note of (ev.notes || [])) {
        if (!notes.value[note.inscription_id]) notes.value[note.inscription_id] = {}
        notes.value[note.inscription_id][`${prefix}_${ev.numero}`] = note.valeur
      }
    }

    if (maxInterro > 0) nbInterros.value = maxInterro
    if (maxDevoir > 0) nbDevoirs.value = maxDevoir
  } catch { /* première fois, pas d'évaluations encore */ }
}

watch(matiereId, async () => {
  reinitialiserNotes()
  if (matiereId.value) await chargerNotesExistantes()
})
watch(importType, () => { importNumero.value = 1 })

function getNote (inscriptionId, type, num) {
  const key = `${type}_${num}`
  return notes.value[inscriptionId]?.[key] ?? ''
}

function setNote (inscriptionId, type, num, val) {
  if (!notes.value[inscriptionId]) notes.value[inscriptionId] = {}
  const v = val === '' ? null : Math.min(20, Math.max(0, Number(val)))
  notes.value[inscriptionId][`${type}_${num}`] = v
}

function moyInterro (id) {
  const vals = []
  for (let i = 1; i <= nbInterros.value; i++) {
    const v = notes.value[id]?.[`int_${i}`]
    if (v !== null && v !== undefined && v !== '') vals.push(Number(v))
  }
  if (!vals.length) return null
  return (vals.reduce((a, b) => a + b, 0) / vals.length).toFixed(2)
}

function moyDevoir (id) {
  const vals = []
  for (let i = 1; i <= nbDevoirs.value; i++) {
    const v = notes.value[id]?.[`dev_${i}`]
    if (v !== null && v !== undefined && v !== '') vals.push(Number(v))
  }
  if (!vals.length) return null
  return (vals.reduce((a, b) => a + b, 0) / vals.length).toFixed(2)
}

function moyGenerale (id) {
  const mi = moyInterro(id)
  const md = moyDevoir(id)
  if (mi === null && md === null) return null
  const i = mi !== null ? Number(mi) : 0
  const d = md !== null ? Number(md) : 0
  if (mi !== null && md !== null) return ((i + d * 2) / 3).toFixed(2)
  if (mi !== null) return i.toFixed(2)
  return d.toFixed(2)
}

function noteCoeff (id) {
  const mg = moyGenerale(id)
  if (mg === null) return null
  const coef = matiereActive.value?.coefficient || 1
  return (Number(mg) * coef).toFixed(2)
}

function noteClass (val) {
  if (val === null || val === undefined || val === '') return 'border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-600 dark:text-slate-400'
  const n = Number(val)
  if (n < 10) return 'border-red-300 dark:border-red-700 bg-red-50 dark:bg-red-500/10 text-red-700 dark:text-red-400 font-bold'
  if (n >= 14) return 'border-emerald-300 dark:border-emerald-700 bg-emerald-50 dark:bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 font-bold'
  return 'border-amber-300 dark:border-amber-700 bg-amber-50 dark:bg-amber-500/10 text-amber-700 dark:text-amber-400 font-bold'
}

function moyClass (val) {
  if (!val) return 'text-slate-400 dark:text-slate-600'
  const n = Number(val)
  if (n < 10) return 'text-red-600 dark:text-red-400 font-bold'
  if (n >= 14) return 'text-emerald-600 dark:text-emerald-400 font-bold'
  return 'text-amber-600 dark:text-amber-400 font-bold'
}

function noteTouchee (id) {
  return Object.values(notes.value[id] ?? {}).some(v => v !== null && v !== undefined && v !== '')
}

async function enregistrer () {
  if (!classeId.value || !matiereId.value) return
  enCours.value = true
  try {
    const trimestresRes = await api.get('/trimestres')
    const trimestre = (trimestresRes.data || []).find(t => t.actif)
    if (!trimestre) throw new Error('Aucun trimestre actif.')

    const colonnes = []
    for (let i = 1; i <= nbInterros.value; i++) colonnes.push({ type: 'interrogation', numero: i, key: `int_${i}` })
    for (let i = 1; i <= nbDevoirs.value; i++) colonnes.push({ type: 'devoir', numero: i, key: `dev_${i}` })

    const evaluations = []
    for (const colonne of colonnes) {
      const notesRemplies = inscriptions.value.filter(insc => {
        const v = notes.value[insc.id]?.[colonne.key]
        return v !== null && v !== undefined && v !== ''
      })

      if (notesRemplies.length === 0) continue

      const evaluationRes = await api.post('/evaluations', {
        classe_matiere_id: matiereActive.value.id,
        trimestre_id: trimestre.id,
        type: colonne.type,
        numero: colonne.numero,
        date_evaluation: dateEvaluation.value,
        rattrapage: rattrapage.value,
      })
      evaluations.push({
        id: evaluationRes.data?.id ?? evaluationRes.id,
        payload: notesRemplies.map(insc => ({
          inscription_id: insc.id,
          valeur: Number(notes.value[insc.id][colonne.key]),
          ...(justificatif.value.trim() ? { justificatif: justificatif.value.trim() } : {}),
        })),
      })
    }

    if (evaluations.length === 0) {
      toastErreur('Aucune note à enregistrer.')
      return
    }

    let totalNotes = 0
    let totalEnAttente = 0
    for (const evaluation of evaluations) {
      const fd = new FormData()
      evaluation.payload.forEach((note, i) => {
        fd.append(`notes[${i}][inscription_id]`, note.inscription_id)
        fd.append(`notes[${i}][valeur]`, note.valeur)
        if (note.justificatif !== undefined) fd.append(`notes[${i}][justificatif]`, note.justificatif)
      })
      captures.value.forEach(file => fd.append('captures[]', file))

      const res = await apiUpload(`/evaluations/${evaluation.id}/notes`, fd)
      totalNotes += evaluation.payload.length
      totalEnAttente += Number(res.en_attente ?? 0)
    }

    const message = totalEnAttente > 0
      ? `${totalNotes} note(s) enregistrée(s) dans ${evaluations.length} évaluation(s) — ${totalEnAttente} en attente de validation direction.`
      : `${totalNotes} note(s) enregistrée(s) dans ${evaluations.length} évaluation(s) — ${matiereActive.value?.nom}.`
    toastSucces(message)
    justificatif.value = ''
    captures.value = []
    if (capturesInputRef.value) capturesInputRef.value.value = ''
  } catch (e) { toastErreur(e.message) } finally { enCours.value = false }
}

function ajouterInterro () { if (nbInterros.value < MAX_INTERROS) nbInterros.value++ }
function ajouterDevoir () { if (nbDevoirs.value < MAX_DEVOIRS) nbDevoirs.value++ }

function onFileChange (e) {
  const f = e.target.files?.[0] || null
  fichierCsv.value = f
  resultatsImport.value = null
}

function telechargerModeleCsv () {
  const lignes = ['matricule;valeur']
  inscriptions.value.forEach(insc => { if (insc.matricule) lignes.push(insc.matricule + ';') })
  const blob = new Blob([lignes.join('\n')], { type: 'text/csv;charset=utf-8;' })
  const url = URL.createObjectURL(blob)
  const a = document.createElement('a')
  a.href = url
  a.download = 'modele_notes.csv'
  document.body.appendChild(a)
  a.click()
  document.body.removeChild(a)
  URL.revokeObjectURL(url)
}

async function soumettreImport () {
  if (!fichierCsv.value || !matiereId.value) return
  enCours.value = true
  resultatsImport.value = null
  try {
    const trimestresRes = await api.get('/trimestres')
    const trimestre = (trimestresRes.data || []).find(t => t.actif)
    if (!trimestre) throw new Error('Aucun trimestre actif.')

    const evaluationRes = await api.post('/evaluations', {
      classe_matiere_id: matiereActive.value.id,
      trimestre_id: trimestre.id,
      type: importType.value,
      numero: importNumero.value,
      date_evaluation: dateEvaluation.value,
      rattrapage: rattrapage.value,
      titre: 'Import CSV',
    })
    const evaluationId = evaluationRes.data?.id ?? evaluationRes.id

    const fd = new FormData()
    fd.append('fichier', fichierCsv.value)
    captures.value.forEach(file => fd.append('captures[]', file))
    const res = await apiUpload(`/evaluations/${evaluationId}/notes/import`, fd)
    resultatsImport.value = res
    toastSucces(res.message)
    fichierCsv.value = null
    if (fichierInputRef.value) fichierInputRef.value.value = ''
  } catch (e) { toastErreur(e.message) } finally { enCours.value = false }
}

onMounted(async () => {
  await chargerClasses()

  if (estEnseignant.value) {
    try {
      const apercu = await api.get('/espace-prof/apercu')
      coursEnseignant.value = apercu.data?.cours ?? []
    } catch { /* la classe reste sur le sélecteur limité */ }
  }

  if (route.query.classe_id) {
    classeId.value = Number(route.query.classe_id)
    await chargerClasse()
    if (route.query.matiere_id) {
      matiereId.value = Number(route.query.matiere_id)
    }
  } else if (estEnseignant.value && classes.value.length > 0) {
    // Classe auto-déterminée : première de ses classes ; matière = la sienne
    classeId.value = classes.value[0].id
    await chargerClasse()
  }
})
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-5">
      <div>
        <div class="flex items-center gap-3">
          <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-emerald-500 to-teal-600 text-white flex items-center justify-center shadow-lg shadow-emerald-600/25">
            <PenTool class="w-6 h-6" />
          </div>
          <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-slate-900 dark:text-white">Saisie des Notes</h1>
            <p class="text-slate-500 dark:text-slate-400 mt-0.5 text-sm font-medium">Système béninois — moyenne = (Interros × 1 + Devoirs × 2) ÷ 3.</p>
          </div>
        </div>
      </div>
      <div class="flex items-center gap-2 px-4 py-2.5 rounded-2xl glass border border-white/40 dark:border-slate-800">
        <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
        <span class="text-xs font-bold text-slate-600 dark:text-slate-300">{{ nbRenseignees }} note(s) saisie(s)</span>
      </div>
    </div>

    <div class="rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm p-6">
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Classe</label>
          <div class="relative">
            <School class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
            <select v-model="classeId" @change="chargerClasse"
              class="w-full pl-9 pr-3 py-3 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all appearance-none">
              <option value="" disabled>Choisir une classe…</option>
              <option v-for="c in classes" :key="c.id" :value="c.id">{{ c.nom }}</option>
            </select>
          </div>
        </div>
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Matière</label>
          <div class="relative">
            <ClipboardList class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
            <select v-model="matiereId" :disabled="!classeId || !matieresSaisissables.length"
              class="w-full pl-9 pr-3 py-3 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all appearance-none disabled:opacity-50">
              <option value="" disabled>Choisir une matière…</option>
              <option v-for="m in matieresSaisissables" :key="m.id" :value="m.id">{{ m.nom }} — Coef {{ m.coefficient }}</option>
            </select>
          </div>
        </div>
      </div>
    </div>

    <AnimatePresence mode="wait">
      <motion.div
        v-if="chargement"
        :key="'chargement'"
        :initial="{ opacity: 0 }" :animate="{ opacity: 1 }" :exit="{ opacity: 0 }"
        class="rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 p-16 flex flex-col items-center gap-3 shadow-sm"
      >
        <Loader2 class="w-9 h-9 text-emerald-500 animate-spin" />
        <p class="text-sm text-slate-500 dark:text-slate-400 font-medium">Chargement de la classe…</p>
      </motion.div>

      <motion.div
        v-else-if="matiereId && inscriptions.length > 0"
        :key="'grille'"
        :initial="{ opacity: 0, y: 20 }" :animate="{ opacity: 1, y: 0 }" :exit="{ opacity: 0, y: -10 }"
        :transition="{ type: 'spring', stiffness: 140, damping: 20 }"
        class="rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm overflow-hidden"
      >
        <div class="px-6 py-4 border-b border-slate-200/80 dark:border-slate-800 bg-gradient-to-r from-emerald-50/80 via-transparent to-transparent dark:from-emerald-500/10 flex flex-wrap items-center justify-between gap-3">
          <div>
            <h2 class="font-black text-slate-900 dark:text-white flex items-center gap-2">{{ matiereActive?.nom }}</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">{{ inscriptions.length }} élèves · {{ nbInterros }} interro(s) · {{ nbDevoirs }} devoir(s) · Coef {{ matiereActive?.coefficient }}</p>
          </div>
          <div class="flex items-center gap-2">
            <motion.button @click="ajouterInterro" :disabled="nbInterros >= MAX_INTERROS" :while-tap="{ scale: 0.94 }"
              class="flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-blue-50 dark:bg-blue-500/10 text-blue-700 dark:text-blue-400 text-xs font-black border border-blue-200/80 dark:border-blue-500/20 hover:bg-blue-100 dark:hover:bg-blue-500/20 transition-all disabled:opacity-40 disabled:cursor-not-allowed">
              <Plus class="w-3 h-3" /> Interro
            </motion.button>
            <motion.button @click="ajouterDevoir" :disabled="nbDevoirs >= MAX_DEVOIRS" :while-tap="{ scale: 0.94 }"
              class="flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-purple-50 dark:bg-purple-500/10 text-purple-700 dark:text-purple-400 text-xs font-black border border-purple-200/80 dark:border-purple-500/20 hover:bg-purple-100 dark:hover:bg-purple-500/20 transition-all disabled:opacity-40 disabled:cursor-not-allowed">
              <Plus class="w-3 h-3" /> Devoir
            </motion.button>
            <motion.button @click="modeImport = !modeImport" :while-tap="{ scale: 0.94 }"
              class="flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-amber-50 dark:bg-amber-500/10 text-amber-700 dark:text-amber-400 text-xs font-black border border-amber-200/80 dark:border-amber-500/20 hover:bg-amber-100 dark:hover:bg-amber-500/20 transition-all">
              <FileSpreadsheet class="w-3 h-3" />
              {{ modeImport ? 'Saisie manuelle' : 'Importer CSV' }}
            </motion.button>
            <motion.button @click="recapOuvert = true" :while-tap="{ scale: 0.94 }" title="Récapitulatif de la classe"
              class="p-1.5 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700 transition-colors">
              <Calculator class="w-4 h-4" />
            </motion.button>
          </div>
        </div>

        <div v-if="modeImport" class="p-6">
          <div class="rounded-2xl border border-purple-200 dark:border-purple-500/30 bg-purple-50/30 dark:bg-purple-500/[0.03] p-6">
            <div class="flex items-center gap-3 mb-4">
              <div class="w-9 h-9 rounded-xl bg-purple-100 dark:bg-purple-500/20 flex items-center justify-center">
                <UploadCloud class="w-5 h-5 text-purple-600 dark:text-purple-400" />
              </div>
              <div>
                <h3 class="font-black text-slate-900 dark:text-white text-sm">Importer des notes depuis un fichier CSV</h3>
                <p class="text-xs text-slate-500 dark:text-slate-400">Format attendu : <code class="px-1 py-0.5 rounded bg-slate-100 dark:bg-slate-800 font-mono text-[10px] text-slate-700 dark:text-slate-300">matricule;valeur</code> — une ligne par élève</p>
              </div>
            </div>

            <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl p-5 mb-4">
              <h4 class="text-xs font-black text-slate-700 dark:text-slate-300 mb-3 uppercase tracking-wider">Format du fichier</h4>
              <ul class="space-y-2 text-xs text-slate-600 dark:text-slate-400">
                <li class="flex items-start gap-2">
                  <span class="w-1.5 h-1.5 rounded-full bg-purple-500 mt-1.5 shrink-0"></span>
                  <span>En-tête : <code class="px-1 py-0.5 rounded bg-slate-100 dark:bg-slate-700 font-mono text-[10px]">matricule;valeur</code></span>
                </li>
                <li class="flex items-start gap-2">
                  <span class="w-1.5 h-1.5 rounded-full bg-purple-500 mt-1.5 shrink-0"></span>
                  <span>Valeur = note sur note_max, ou <code class="px-1 py-0.5 rounded bg-slate-100 dark:bg-slate-700 font-mono text-[10px]">A</code> pour absent</span>
                </li>
                <li class="flex items-start gap-2">
                  <span class="w-1.5 h-1.5 rounded-full bg-purple-500 mt-1.5 shrink-0"></span>
                  <span>Séparateur point-virgule (<code class="px-1 py-0.5 rounded bg-slate-100 dark:bg-slate-700 font-mono text-[10px]">;</code>), virgule décimale française acceptée</span>
                </li>
              </ul>
            </div>

            <div class="grid grid-cols-2 gap-3 mb-4">
              <div class="space-y-1.5">
                <label class="block text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Type d'évaluation</label>
                <select v-model="importType"
                  class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-xs dark:text-white focus:ring-2 focus:ring-purple-500/20 focus:border-purple-500 outline-none">
                  <option value="interrogation">Interrogation</option>
                  <option value="devoir">Devoir</option>
                </select>
              </div>
              <div class="space-y-1.5">
                <label class="block text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Numéro</label>
                <select v-model.number="importNumero"
                  class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-xs dark:text-white focus:ring-2 focus:ring-purple-500/20 focus:border-purple-500 outline-none">
                  <option v-for="n in (importType === 'interrogation' ? MAX_INTERROS : MAX_DEVOIRS)" :key="n" :value="n">{{ n }}</option>
                </select>
              </div>
            </div>

            <div class="flex flex-wrap gap-3 items-center mb-5">
              <motion.button @click="telechargerModeleCsv" :while-tap="{ scale: 0.96 }"
                class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-purple-500 hover:bg-purple-600 text-white text-xs font-black transition-colors shadow-sm">
                <Download class="w-3.5 h-3.5" />
                Télécharger un modèle CSV
              </motion.button>
              <input ref="fichierInputRef" type="file" accept=".csv,.txt" class="hidden" @change="onFileChange" />
              <motion.button @click="fichierInputRef?.click()" :while-tap="{ scale: 0.96 }"
                class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl border-2 border-dashed border-purple-300 dark:border-purple-500/40 bg-white dark:bg-slate-800 text-purple-700 dark:text-purple-300 text-xs font-black hover:border-purple-400 dark:hover:border-purple-500/60 transition-all">
                <FileSpreadsheet class="w-3.5 h-3.5" />
                {{ fichierCsv ? fichierCsv.name : 'Choisir un fichier CSV' }}
              </motion.button>
            </div>

            <div v-if="fichierCsv" class="rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 p-4 mb-4">
              <div class="flex items-center gap-3">
                <div class="w-8 h-8 rounded-lg bg-emerald-100 dark:bg-emerald-500/20 flex items-center justify-center shrink-0">
                  <FileSpreadsheet class="w-4 h-4 text-emerald-600 dark:text-emerald-400" />
                </div>
                <div class="flex-1 min-w-0">
                  <p class="text-xs font-bold text-slate-900 dark:text-white truncate">{{ fichierCsv.name }}</p>
                  <p class="text-[10px] text-slate-400 dark:text-slate-500">{{ (fichierCsv.size / 1024).toFixed(1) }} Ko</p>
                </div>
                <button @click="fichierCsv = null; resultatsImport = null; if (fichierInputRef) fichierInputRef.value = ''"
                  class="p-1.5 rounded-lg text-slate-400 hover:text-slate-600 dark:hover:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700 transition-colors">
                  <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
                </button>
              </div>
            </div>

            <div v-if="resultatsImport" class="rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 p-5 mb-4">
              <h4 class="text-xs font-black text-slate-700 dark:text-slate-300 mb-3">Résultats de l'importation</h4>
              <div class="grid grid-cols-2 gap-3 mb-3">
                <div class="p-3 rounded-xl bg-emerald-50 dark:bg-emerald-500/10 border border-emerald-200 dark:border-emerald-500/20 text-center">
                  <div class="text-lg font-black text-emerald-600 dark:text-emerald-400">{{ resultatsImport.importees ?? 0 }}</div>
                  <div class="text-[10px] font-bold uppercase tracking-wider text-emerald-500/80 dark:text-emerald-400/60 mt-0.5">Importées</div>
                </div>
                <div class="p-3 rounded-xl bg-amber-50 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/20 text-center">
                  <div class="text-lg font-black text-amber-600 dark:text-amber-400">{{ resultatsImport.absents ?? 0 }}</div>
                  <div class="text-[10px] font-bold uppercase tracking-wider text-amber-500/80 dark:text-amber-400/60 mt-0.5">Absents</div>
                </div>
              </div>
              <div v-if="resultatsImport.ignores?.length" class="mt-2">
                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-1.5">Lignes ignorées :</p>
                <div class="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700 p-2.5 max-h-24 overflow-y-auto">
                  <p v-for="(ligne, idx) in resultatsImport.ignores" :key="idx" class="text-[11px] font-mono text-slate-600 dark:text-slate-400 leading-relaxed">{{ ligne }}</p>
                </div>
              </div>
            </div>

            <div class="flex flex-wrap items-center gap-3 mb-4">
              <div class="space-y-1">
                <label for="import-date-evaluation" class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Date de l'évaluation</label>
                <input
                  id="import-date-evaluation"
                  v-model="dateEvaluation"
                  type="date"
                  class="block rounded-xl px-3 py-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-purple-500/20 focus:border-purple-500 dark:[color-scheme:dark]"
                >
              </div>

              <label
                v-if="etatJour?.autorise_rattrapage"
                class="mt-5 inline-flex items-center gap-2 text-xs font-bold text-amber-700 dark:text-amber-400 cursor-pointer"
              >
                <input v-model="rattrapage" type="checkbox" class="w-4 h-4 rounded accent-amber-500">
                Séance de rattrapage
              </label>

              <div class="flex-1"></div>
            </div>

            <AlerteJourNonOuvre :date="dateEvaluation" @report="reporterEvaluation" @jour="etatJour = $event" />

            <div class="flex justify-end">
              <motion.button @click="soumettreImport" :disabled="!fichierCsv || enCours" :while-tap="{ scale: 0.97 }"
                class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-gradient-to-r from-purple-500 to-violet-600 hover:from-purple-600 hover:to-violet-700 text-white font-black text-xs shadow-lg shadow-purple-600/25 transition-all disabled:opacity-50 disabled:cursor-not-allowed">
                <Loader2 v-if="enCours" class="w-3.5 h-3.5 animate-spin" />
                <UploadCloud v-else class="w-3.5 h-3.5" />
                {{ enCours ? 'Importation…' : 'Importer les notes' }}
              </motion.button>
            </div>
          </div>
        </div>

        <div v-else class="overflow-x-auto pb-2">
          <table class="w-full text-xs min-w-[820px]">
            <thead>
              <tr class="border-b border-slate-200 dark:border-slate-800">
                <th class="px-4 py-3 text-left font-black text-slate-500 dark:text-slate-400 uppercase tracking-wider w-48 sticky left-0 bg-slate-50 dark:bg-slate-800/80 backdrop-blur z-10 border-r border-slate-200 dark:border-slate-700">Élève</th>
                <th v-for="n in nbInterros" :key="'int-h-'+n" class="px-2 py-3 text-center font-black text-blue-600 dark:text-blue-400 bg-blue-50/60 dark:bg-blue-500/5 border-l border-blue-100 dark:border-blue-500/10 min-w-14">Int {{ n }}</th>
                <th class="px-3 py-3 text-center font-black text-blue-700 dark:text-blue-300 bg-blue-50 dark:bg-blue-500/10 border-l border-blue-200 dark:border-blue-500/20 min-w-14">Moy</th>
                <th v-for="n in nbDevoirs" :key="'dev-h-'+n" class="px-2 py-3 text-center font-black text-purple-600 dark:text-purple-400 bg-purple-50/60 dark:bg-purple-500/5 border-l border-purple-100 dark:border-purple-500/10 min-w-14">Dev {{ n }}</th>
                <th class="px-3 py-3 text-center font-black text-purple-700 dark:text-purple-300 bg-purple-50 dark:bg-purple-500/10 border-l border-purple-200 dark:border-purple-500/20 min-w-14">Moy</th>
                <th class="px-3 py-3 text-center font-black text-emerald-600 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-500/10 border-l-2 border-emerald-300 dark:border-emerald-500/30 min-w-14">Moy Gén</th>
                <th class="px-3 py-3 text-center font-black text-amber-600 dark:text-amber-300 bg-amber-50 dark:bg-amber-500/10 border-l-2 border-amber-300 dark:border-amber-500/30 min-w-14">Coef</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
              <motion.tr
                v-for="(insc, i) in inscriptions"
                :key="insc.id"
                :initial="{ opacity: 0, y: 8 }"
                :animate="{ opacity: 1, y: 0, transition: { delay: i * 0.02 } }"
                class="hover:bg-slate-50/70 dark:hover:bg-slate-800/30 transition-colors"
                :class="noteTouchee(insc.id) ? 'bg-emerald-50/30 dark:bg-emerald-500/[0.03]' : ''"
              >
                <td class="px-4 py-2 sticky left-0 bg-white dark:bg-slate-900 border-r border-slate-200 dark:border-slate-800 z-10">
                  <div class="font-black text-slate-900 dark:text-white text-xs leading-tight truncate w-40 max-w-40" :title="insc.nom + ' ' + (insc.prenoms || '')">{{ insc.nom }} {{ insc.prenoms }}</div>
                  <div class="text-[10px] text-slate-400 dark:text-slate-500 font-semibold">{{ insc.matricule || '' }}</div>
                </td>
                <td v-for="n in nbInterros" :key="'int-'+n" class="px-1 py-1.5 bg-blue-50/20 dark:bg-blue-500/[0.04] border-l border-blue-100 dark:border-blue-500/10">
                  <input
                    type="number" min="0" max="20" step="0.25"
                    :value="getNote(insc.id, 'int', n)"
                    @change="setNote(insc.id, 'int', n, $event.target.value)"
                    class="w-full min-w-13 text-center rounded-lg border px-1.5 py-1.5 text-xs transition-all focus:outline-none focus:ring-2 focus:ring-blue-400/30 focus:scale-105 tabular-nums"
                    :class="noteClass(getNote(insc.id, 'int', n))"
                    placeholder="—"
                  >
                </td>
                <td class="px-2 py-2 text-center bg-blue-50 dark:bg-blue-500/10 border-l border-blue-200 dark:border-blue-500/20">
                  <span class="font-black text-sm tabular-nums" :class="moyClass(moyInterro(insc.id))">{{ moyInterro(insc.id) ?? '—' }}</span>
                </td>
                <td v-for="n in nbDevoirs" :key="'dev-'+n" class="px-1 py-1.5 bg-purple-50/20 dark:bg-purple-500/[0.04] border-l border-purple-100 dark:border-purple-500/10">
                  <input
                    type="number" min="0" max="20" step="0.25"
                    :value="getNote(insc.id, 'dev', n)"
                    @change="setNote(insc.id, 'dev', n, $event.target.value)"
                    class="w-full min-w-13 text-center rounded-lg border px-1.5 py-1.5 text-xs transition-all focus:outline-none focus:ring-2 focus:ring-purple-400/30 focus:scale-105 tabular-nums"
                    :class="noteClass(getNote(insc.id, 'dev', n))"
                    placeholder="—"
                  >
                </td>
                <td class="px-2 py-2 text-center bg-purple-50 dark:bg-purple-500/10 border-l border-purple-200 dark:border-purple-500/20">
                  <span class="font-black text-sm tabular-nums" :class="moyClass(moyDevoir(insc.id))">{{ moyDevoir(insc.id) ?? '—' }}</span>
                </td>
                <td class="px-3 py-2 text-center bg-emerald-50 dark:bg-emerald-500/10 border-l-2 border-emerald-300 dark:border-emerald-500/30">
                  <span class="font-black text-sm tabular-nums" :class="moyClass(moyGenerale(insc.id))">{{ moyGenerale(insc.id) ?? '—' }}</span>
                </td>
                <td class="px-3 py-2 text-center bg-amber-50 dark:bg-amber-500/10 border-l-2 border-amber-300 dark:border-amber-500/30">
                  <span class="font-black text-sm tabular-nums text-amber-700 dark:text-amber-400">{{ noteCoeff(insc.id) ?? '—' }}</span>
                </td>
              </motion.tr>
            </tbody>
          </table>
        </div>

        <div class="px-6 py-4 border-t border-slate-200 dark:border-slate-800 bg-slate-50/40 dark:bg-slate-800/30 space-y-3">
          <div class="rounded-2xl border border-amber-200 dark:border-amber-500/30 bg-amber-50/40 dark:bg-amber-500/[0.04] p-4 space-y-3">
            <div class="flex items-start gap-2">
              <AlertTriangle class="w-4 h-4 text-amber-500 mt-0.5 shrink-0" />
              <p class="text-xs text-amber-800 dark:text-amber-300 font-medium">
                Une hausse ou une baisse de plus de ±2 points exige un justificatif écrit <strong>et</strong> une capture
                (photo de la feuille d'interro/devoir, scan ou PDF). La note passe alors en validation direction.
              </p>
            </div>
            <div class="space-y-1.5">
              <label for="note-justificatif" class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Justificatif (texte)</label>
              <textarea
                id="note-justificatif"
                v-model="justificatif"
                rows="2"
                maxlength="2000"
                placeholder="Ex : révision complète, erreur de report corrigée…"
                class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl text-xs text-slate-900 dark:text-white placeholder-slate-400 outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500 resize-none"
              ></textarea>
            </div>
            <div class="space-y-2">
              <input ref="capturesInputRef" type="file" accept="image/jpeg,image/png,image/webp,application/pdf" multiple class="hidden" @change="onCapturesChange" />
              <button type="button" @click="capturesInputRef?.click()"
                class="inline-flex items-center gap-2 px-3 py-2 rounded-xl border-2 border-dashed border-amber-300 dark:border-amber-500/40 bg-white dark:bg-slate-800 text-amber-700 dark:text-amber-300 text-xs font-black hover:border-amber-400 transition-all">
                <Paperclip class="w-3.5 h-3.5" />
                {{ captures.length ? 'Ajouter / remplacer des captures' : 'Joindre une ou plusieurs captures' }}
              </button>
              <ul v-if="captures.length" class="flex flex-wrap gap-2">
                <li v-for="(f, idx) in captures" :key="idx" class="inline-flex items-center gap-1.5 rounded-lg bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 px-2.5 py-1 text-[11px] font-semibold text-slate-600 dark:text-slate-300">
                  <Paperclip class="w-3 h-3" />
                  <span class="max-w-40 truncate">{{ f.name }}</span>
                  <button type="button" @click="retirerCapture(idx)" class="text-slate-400 hover:text-red-500 transition-colors">
                    <X class="w-3 h-3" />
                  </button>
                </li>
              </ul>
            </div>
          </div>

          <div class="flex flex-col sm:flex-row sm:items-center gap-3">
            <div class="space-y-1">
              <label for="note-date-evaluation" class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Date de l'évaluation</label>
              <input
                id="note-date-evaluation"
                v-model="dateEvaluation"
                type="date"
                class="block rounded-xl px-3 py-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 dark:[color-scheme:dark]"
              >
            </div>

            <label
              v-if="etatJour?.autorise_rattrapage"
              class="sm:mt-5 inline-flex items-center gap-2 text-xs font-bold text-amber-700 dark:text-amber-400 cursor-pointer"
            >
              <input v-model="rattrapage" type="checkbox" class="w-4 h-4 rounded accent-amber-500">
              Séance de rattrapage
            </label>

            <p class="text-xs font-semibold text-slate-500 dark:text-slate-400 hidden lg:block flex items-center gap-1.5 sm:mt-5 sm:ml-auto">
              <CheckCircle2 class="w-3.5 h-3.5 text-emerald-500" /> Moy Gén = (Moy Int × 1 + Moy Dev × 2) ÷ 3
            </p>
          </div>

          <AlerteJourNonOuvre :date="dateEvaluation" @report="reporterEvaluation" @jour="etatJour = $event" />

          <div class="flex justify-end">
            <motion.button
              @click="enregistrer"
              :disabled="enCours"
              :while-hover="{ scale: 1.02 }" :while-tap="{ scale: 0.97 }"
              class="inline-flex items-center gap-2 px-6 py-2.5 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 hover:from-emerald-600 hover:to-teal-700 text-white font-black text-sm shadow-lg shadow-emerald-600/25 transition-all disabled:opacity-60"
            >
              <Loader2 v-if="enCours" class="w-4 h-4 animate-spin" />
              <Save v-else class="w-4 h-4" />
              {{ enCours ? 'Enregistrement…' : 'Enregistrer les notes' }}
            </motion.button>
          </div>
        </div>
      </motion.div>

      <motion.div
        v-else-if="classeId && matiereId && inscriptions.length === 0"
        :key="'vide-classe'"
        :initial="{ opacity: 0 }" :animate="{ opacity: 1 }" :exit="{ opacity: 0 }"
        class="rounded-3xl border border-dashed border-slate-300 dark:border-slate-700 bg-white/50 dark:bg-slate-900/50 p-16 text-center"
      >
        <School class="w-12 h-12 text-slate-300 dark:text-slate-600 mx-auto mb-3" />
        <p class="text-slate-600 dark:text-slate-300 font-bold">Aucun élève inscrit dans cette classe.</p>
      </motion.div>

      <motion.div
        v-else
        :key="'vide-selection'"
        :initial="{ opacity: 0 }" :animate="{ opacity: 1 }" :exit="{ opacity: 0 }"
        class="rounded-3xl border border-dashed border-slate-300 dark:border-slate-700 bg-white/50 dark:bg-slate-900/50 p-16 text-center"
      >
        <div class="w-14 h-14 rounded-2xl bg-gradient-to-br from-slate-100 to-slate-200 dark:from-slate-800 dark:to-slate-700 flex items-center justify-center mx-auto mb-3">
          <PenTool class="w-7 h-7 text-slate-400 dark:text-slate-500" />
        </div>
        <p class="text-slate-600 dark:text-slate-300 font-bold">Commencez la saisie</p>
        <p class="text-xs text-slate-400 dark:text-slate-500 mt-1">Sélectionnez une classe puis une matière.</p>
      </motion.div>
    </AnimatePresence>

    <UiModal :ouvert="recapOuvert" @fermer="recapOuvert = false" titre="Récapitulatif de saisie" :sous-titre="matiereActive?.nom + ' — ' + inscriptions.length + ' élèves'">
      <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 mb-5">
        <div class="p-4 rounded-2xl bg-blue-50 dark:bg-blue-500/10 border border-blue-100 dark:border-blue-500/20 text-center">
          <div class="text-2xl font-black text-blue-600 dark:text-blue-400 tabular-nums">{{ nbInterros }}</div>
          <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400 mt-1">Interrogations</div>
        </div>
        <div class="p-4 rounded-2xl bg-purple-50 dark:bg-purple-500/10 border border-purple-100 dark:border-purple-500/20 text-center">
          <div class="text-2xl font-black text-purple-600 dark:text-purple-400 tabular-nums">{{ nbDevoirs }}</div>
          <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400 mt-1">Devoirs</div>
        </div>
        <div class="p-4 rounded-2xl bg-emerald-50 dark:bg-emerald-500/10 border border-emerald-100 dark:border-emerald-500/20 text-center">
          <div class="text-2xl font-black text-emerald-600 dark:text-emerald-400 tabular-nums">{{ nbRenseignees }}</div>
          <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400 mt-1">Notes saisies</div>
        </div>
      </div>
      <div class="flex flex-wrap gap-2 text-xs font-bold text-slate-600 dark:text-slate-300">
        <span class="px-3 py-1.5 rounded-lg bg-blue-50 dark:bg-blue-500/10 text-blue-700 dark:text-blue-400 border border-blue-100 dark:border-blue-500/20">Interrogations : coef 1</span>
        <span class="px-3 py-1.5 rounded-lg bg-purple-50 dark:bg-purple-500/10 text-purple-700 dark:text-purple-400 border border-purple-100 dark:border-purple-500/20">Devoirs : coef 2</span>
        <span class="px-3 py-1.5 rounded-lg bg-emerald-50 dark:bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 border border-emerald-100 dark:border-emerald-500/20">Formule officielle béninoise</span>
      </div>
    </UiModal>
  </div>
</template>
