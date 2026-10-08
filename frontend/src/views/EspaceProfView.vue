<script setup>
import { computed, onMounted, ref } from 'vue'
import { motion } from 'motion-v'
import { api } from '../services/api.js'
import { toastErreur, toastSucces } from '../stores/toasts.js'
import { useRouter } from 'vue-router'
import AlerteJourNonOuvre from '../components/AlerteJourNonOuvre.vue'
import {
  BookOpen, Users, BarChart2, TrendingUp, ArrowRight, GraduationCap,
  ClipboardList, Loader2, CalendarDays, CalendarClock, UserCheck, CheckCircle2, ListChecks,
  Plus, Save, RefreshCw, Pencil, Trash2, X,
} from '@lucide/vue'

const router = useRouter()
const chargement = ref(true)
const apercu = ref(null)

const ongletActif = ref('apercu')
const edt = ref([])
const coursEdt = ref([])
const absences = ref([])
const chargementEdt = ref(false)
const chargementAbsences = ref(false)

const enregistrement = ref(false)
const elevesClasse = ref([])
const formAbsence = ref({
  classe_matiere_id: '',
  eleve_id: '',
  date_absence: new Date().toISOString().slice(0, 10),
  observations: '',
})

/** Semaine officielle : le samedi reste le jour de rattrapage, jamais un jour de cours. */
const joursOfficiels = ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi']

/** Rattrapages : l'enseignant planifie des séances DATÉES, la grille annuelle reste à la direction. */
const formulaireCreneauOuvert = ref(false)
const editionCreneauId = ref(null)
const suppressionEnCours = ref(false)
const formCreneau = ref({
  classe_matiere_id: '',
  date: '',
  heure_debut: '08:00',
  heure_fin: '09:00',
  salle: '',
})

const enseignant = computed(() => apercu.value?.enseignant ?? null)
const classes = computed(() => apercu.value?.classes_principales ?? [])
const cours = computed(() => apercu.value?.cours ?? [])

/** Année scolaire par défaut (année civile officielle béninoise : septembre → juillet). */
const anneeParDefaut = computed(() => {
  const maintenant = new Date()
  const annee = maintenant.getFullYear()
  return maintenant.getMonth() >= 8 ? `${annee} — ${annee + 1}` : `${annee - 1} — ${annee}`
})

/** Année scolaire affichée dans l'en-tête : celle renvoyée par l'aperçu. */
const anneeScolaire = computed(() =>
  apercu.value?.annee_scolaire
  ?? apercu.value?.classes_principales?.[0]?.annee_scolaire
  ?? anneeParDefaut.value,
)

const coursAbsence = computed(() => cours.value.find((c) => String(c.classe_matiere_id) === formAbsence.value.classe_matiere_id) ?? null)

/** Cours affectés proposals dans le formulaire de rattrapage. */
const coursCreneau = computed(() => coursEdt.value)

/** Remet le formulaire de rattrapage à zéro (mode création). */
function reinitialiserFormCreneau () {
  formCreneau.value = {
    classe_matiere_id: coursCreneau.value.length ? String(coursCreneau.value[0].classe_matiere_id) : '',
    date: '',
    heure_debut: '08:00',
    heure_fin: '09:00',
    salle: '',
  }
  editionCreneauId.value = null
}

function ouvrirFormulaireCreneau () {
  if (editionCreneauId.value === null) reinitialiserFormCreneau()
  formulaireCreneauOuvert.value = true
}

function fermerFormulaireCreneau () {
  formulaireCreneauOuvert.value = false
  reinitialiserFormCreneau()
}

/** Pré-remplit le formulaire pour modifier un rattrapage existant. */
function modifierCreneau (seance) {
  const cours = coursCreneau.value.find((c) =>
    String(c.classe_id) === String(seance.classe_id) && String(c.matiere_id) === String(seance.matiere_id))

  formCreneau.value = {
    classe_matiere_id: cours ? String(cours.classe_matiere_id) : '',
    date: seance.date ?? '',
    heure_debut: seance.heure_debut ?? '08:00',
    heure_fin: seance.heure_fin ?? '09:00',
    salle: seance.salle ?? '',
  }
  editionCreneauId.value = seance.id
  formulaireCreneauOuvert.value = true
}

/** Crée ou met à jour le rattrapage, selon qu'on édite ou non. */
async function planifierCreneau () {
  if (!formCreneau.value.classe_matiere_id) {
    toastErreur('Choisissez le cours concerné.')
    return
  }
  if (!formCreneau.value.date) {
    toastErreur('La date du rattrapage est obligatoire.')
    return
  }

  const charge = {
    date: formCreneau.value.date,
    heure_debut: formCreneau.value.heure_debut,
    heure_fin: formCreneau.value.heure_fin,
    salle: formCreneau.value.salle || null,
  }

  enregistrement.value = true
  try {
    if (editionCreneauId.value === null) {
      await api.post('/espace-prof/emploi-du-temps/creneaux', {
        classe_matiere_id: Number(formCreneau.value.classe_matiere_id),
        ...charge,
      })
      toastSucces('Rattrapage planifié. La direction a été notifiée.')
    } else {
      await api.put(`/espace-prof/emploi-du-temps/creneaux/${editionCreneauId.value}`, charge)
      toastSucces('Rattrapage mis à jour.')
    }
    reinitialiserFormCreneau()
    formulaireCreneauOuvert.value = false
    await chargerEdt()
  } catch (err) {
    toastErreur(err.message)
  } finally {
    enregistrement.value = false
  }
}

async function supprimerCreneau (seance) {
  const ok = window.confirm(
    `Supprimer le rattrapage du ${dateLisible(seance.date)} (${seance.classe} · ${seance.matiere}) ?`)

  if (!ok) return

  suppressionEnCours.value = true
  try {
    await api.delete(`/espace-prof/emploi-du-temps/creneaux/${seance.id}`)
    toastSucces('Rattrapage supprimé.')
    if (String(editionCreneauId.value) === String(seance.id)) {
      formulaireCreneauOuvert.value = false
      reinitialiserFormCreneau()
    }
    await chargerEdt()
  } catch (err) {
    toastErreur(err.message)
  } finally {
    suppressionEnCours.value = false
  }
}

const totalEleves = computed(() => {
  const total = classes.value.reduce((s, c) => s + (c.effectif ?? 0), 0)
  return total
})

const tauxReussiteMoyen = computed(() => {
  if (classes.value.length === 0) return null
  const somme = classes.value.reduce((s, c) => s + (c.taux_reussite ?? 0), 0)
  return (somme / classes.value.length).toFixed(1)
})

/**
 * Programme habituel de l'enseignant : les créneaux récurrents (sans date),
 * regroupés par jour de semaine et triés par heure de début.
 * Les jours inconnus éventuels restent affichés, en fin de grille.
 */
const programmeAnnuel = computed(() => {
  const parJour = new Map()

  for (const seance of edt.value) {
    if (seance.date) continue
    const jour = String(seance.jour ?? '').toLowerCase()
    if (!parJour.has(jour)) parJour.set(jour, [])
    parJour.get(jour).push(seance)
  }

  const inattendus = [...parJour.keys()].filter((j) => !joursOfficiels.includes(j)).sort()

  return [...joursOfficiels, ...inattendus]
    .filter((jour) => parJour.has(jour))
    .map((jour) => ({
      jour,
      seances: parJour
        .get(jour)
        .sort((a, b) => (a.heure_debut ?? '').localeCompare(b.heure_debut ?? '')),
    }))
})

/** Créneaux datés : rattrapages décidés avec les élèves, hors programme habituel. */
const creneauxRattrapage = computed(() => edt.value
  .filter((seance) => Boolean(seance.date))
  .sort((a, b) => a.date.localeCompare(b.date)))

const nbCreneauxHebdo = computed(() => programmeAnnuel.value.reduce((n, groupe) => n + groupe.seances.length, 0))

async function charger () {
  chargement.value = true
  try {
    const rep = await api.get('/espace-prof/apercu')
    apercu.value = rep.data ?? rep
  } catch (err) {
    toastErreur(err.message)
  } finally {
    chargement.value = false
  }
}

async function chargerEdt () {
  chargementEdt.value = true
  try {
    const rep = await api.get('/espace-prof/emploi-du-temps')
    edt.value = rep.data?.seances ?? rep.data ?? []
    coursEdt.value = rep.data?.cours ?? []
  } catch (err) {
    toastErreur(err.message)
  } finally {
    chargementEdt.value = false
  }
}

async function chargerAbsences () {
  chargementAbsences.value = true
  try {
    const rep = await api.get('/espace-prof/absences')
    absences.value = rep.data?.absences ?? rep.data ?? []
  } catch (err) {
    toastErreur(err.message)
  } finally {
    chargementAbsences.value = false
  }
}

async function justifierAbsence (absence) {
  try {
    await api.post(`/espace-prof/absences/${absence.id}/justifier`)
    absence.justifiee = true
    toastSucces('Absence justifiée. Le parent a été notifié.')
  } catch (err) {
    toastErreur(err.message)
  }
}

/** Élèves inscrits de la classe du cours sélectionné dans le formulaire. */
async function chargerEleves (classeMatiereId) {
  const choisi = cours.value.find((c) => String(c.classe_matiere_id) === String(classeMatiereId))

  if (!choisi) {
    elevesClasse.value = []
    return
  }

  try {
    const rep = await api.get(`/classes/${choisi.classe_id}/inscriptions`)
    elevesClasse.value = rep.data ?? []
  } catch (err) {
    elevesClasse.value = []
    toastErreur(err.message)
  }
}

function selectionnerCoursAbsence (classeMatiereId) {
  formAbsence.value.eleve_id = ''
  void chargerEleves(classeMatiereId)
}

async function declarerAbsence () {
  if (!coursAbsence.value || !formAbsence.value.eleve_id) {
    toastErreur('Choisissez un cours et un élève.')
    return
  }

  enregistrement.value = true
  try {
    await api.post('/espace-prof/absences', {
      eleve_id: Number(formAbsence.value.eleve_id),
      classe_id: coursAbsence.value.classe_id,
      matiere_id: coursAbsence.value.matiere_id,
      date_absence: formAbsence.value.date_absence,
      observations: formAbsence.value.observations || null,
    })
    toastSucces('Absence enregistrée.')
    formAbsence.value.eleve_id = ''
    formAbsence.value.observations = ''
    await chargerAbsences()
  } catch (err) {
    toastErreur(err.message)
  } finally {
    enregistrement.value = false
  }
}

function reporterAbsence (date) {
  formAbsence.value.date_absence = date
}

/** Libellé lisible d'une date `Y-m-d` renvoyée par l'API. */
function dateLisible (date) {
  const jour = new Date(`${date}T00:00:00`)
  if (Number.isNaN(jour.getTime())) return date
  return jour.toLocaleDateString('fr-FR', { weekday: 'long', day: '2-digit', month: 'long', year: 'numeric' })
}

/** Les jours de l'API sont en minuscules : on les affiche avec une initiale. */
function libelleJour (jour) {
  const nom = String(jour ?? '').toLowerCase()
  return nom ? nom.charAt(0).toUpperCase() + nom.slice(1) : '—'
}

function changerOnglet (onglet) {
  ongletActif.value = onglet
  if (onglet === 'emploi-du-temps') {
    if (edt.value.length === 0) void chargerEdt()
  }
  if (onglet === 'absences') {
    if (absences.value.length === 0) void chargerAbsences()
    if (!formAbsence.value.classe_matiere_id && cours.value.length) selectionnerCoursAbsence(String(cours.value[0].classe_matiere_id))
  }
}

function allerNotes (classeId, matiereId) {
  router.push({ path: '/notes', query: { classe_id: classeId, matiere_id: matiereId } })
}

function allerNotesClasse (classeId) {
  router.push({ path: '/notes', query: { classe_id: classeId } })
}

function moyenneColor (val) {
  const n = Number(val)
  if (n >= 14) return 'text-emerald-600 dark:text-emerald-400'
  if (n >= 10) return 'text-amber-600 dark:text-amber-400'
  return 'text-red-600 dark:text-red-400'
}

function couleurPresence (val) {
  return val ? 'text-emerald-600 dark:text-emerald-400' : 'text-red-600 dark:text-red-400'
}

onMounted(charger)
</script>

<template>
  <div class="space-y-6">
    <!-- En-tête gradient -->
    <motion.div
      :initial="{ opacity: 0, y: 16 }"
      :animate="{ opacity: 1, y: 0 }"
      class="relative overflow-hidden rounded-3xl border border-slate-200 dark:border-slate-800 bg-gradient-to-r from-blue-600/10 via-indigo-600/5 to-slate-950"
    >
      <div class="flex flex-col sm:flex-row sm:items-center gap-4 p-6 sm:p-8">
        <div class="flex items-center gap-4">
          <div class="w-14 h-14 rounded-2xl bg-gradient-to-br from-blue-500 to-indigo-600 flex items-center justify-center shadow-lg shadow-blue-600/25">
            <BookOpen class="w-7 h-7 text-white" />
          </div>
          <div>
            <h1 class="text-xl sm:text-2xl font-black text-slate-900 dark:text-white">
              <template v-if="enseignant">Bonjour, {{ enseignant.nom }}</template>
              <template v-else>Espace Professeur</template>
            </h1>
            <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5" v-if="enseignant">
              Matricule {{ enseignant.matricule }} — {{ enseignant.diplome }}
            </p>
          </div>
        </div>
        <div class="sm:ml-auto hidden sm:flex items-center gap-2 text-xs font-bold text-blue-600 dark:text-blue-400 bg-blue-100/70 dark:bg-blue-500/10 border border-blue-200/60 dark:border-blue-500/20 rounded-full px-3 py-1.5">
          <GraduationCap class="w-4 h-4" /> Année scolaire {{ anneeScolaire }}
        </div>
      </div>
    </motion.div>

    <!-- Barre de menus : Emploi du temps + Présences/absences -->
    <motion.div
      :initial="{ opacity: 0, y: 16 }"
      :animate="{ opacity: 1, y: 0 }"
      :transition="{ delay: 0.1 }"
      class="flex flex-wrap items-center gap-2 p-1.5 rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm"
    >
      <button
        v-for="onglet in [
          { id: 'apercu', label: 'Aperçu', icon: BarChart2 },
          { id: 'emploi-du-temps', label: '🗓️ Programme annuel', icon: CalendarDays },
          { id: 'absences', label: '📋 Présences & absences', icon: UserCheck },
        ]"
        :key="onglet.id"
        @click="changerOnglet(onglet.id)"
        class="flex-1 sm:flex-none inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl text-sm font-bold transition-all"
        :class="ongletActif === onglet.id
          ? 'bg-gradient-to-r from-blue-500 to-indigo-600 text-white shadow-lg shadow-blue-600/25'
          : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800'"
      >
        <component :is="onglet.icon" class="w-4 h-4" />
        {{ onglet.label }}
      </button>
    </motion.div>

    <!-- Chargement -->
    <Loader2 v-if="chargement" class="w-8 h-8 animate-spin text-blue-500 mx-auto my-12" />

    <!-- Onglet : Aperçu -->
    <div v-else-if="ongletActif === 'apercu'" class="space-y-6">
      <!-- Stats -->
      <div class="grid grid-cols-1 sm:grid-cols-3 gap-5">
        <motion.div
          :initial="{ opacity: 0, y: 20 }"
          :animate="{ opacity: 1, y: 0 }"
          :transition="{ type: 'spring', stiffness: 120, damping: 16, delay: 0.05 }"
          :while-hover="{ y: -5 }"
          class="rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 p-6 shadow-sm hover:shadow-xl transition-shadow"
        >
          <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-blue-500 to-indigo-600 text-white flex items-center justify-center mb-4 shadow-lg shadow-blue-600/25">
            <BookOpen class="w-5 h-5" />
          </div>
          <div class="text-xs font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500">Mes classes</div>
          <div class="text-4xl font-black text-slate-900 dark:text-white mt-1.5">{{ classes.length }}</div>
          <div class="mt-2 text-xs text-slate-500 dark:text-slate-400">classe(s) principale(s)</div>
        </motion.div>

        <motion.div
          :initial="{ opacity: 0, y: 20 }"
          :animate="{ opacity: 1, y: 0 }"
          :transition="{ type: 'spring', stiffness: 120, damping: 16, delay: 0.1 }"
          :while-hover="{ y: -5 }"
          class="rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 p-6 shadow-sm hover:shadow-xl transition-shadow"
        >
          <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-violet-500 to-purple-600 text-white flex items-center justify-center mb-4 shadow-lg shadow-violet-600/25">
            <Users class="w-5 h-5" />
          </div>
          <div class="text-xs font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500">Total élèves</div>
          <div class="text-4xl font-black text-slate-900 dark:text-white mt-1.5">{{ totalEleves }}</div>
          <div class="mt-2 text-xs text-slate-500 dark:text-slate-400">élève(s) dans mes classes</div>
        </motion.div>

        <motion.div
          :initial="{ opacity: 0, y: 20 }"
          :animate="{ opacity: 1, y: 0 }"
          :transition="{ type: 'spring', stiffness: 120, damping: 16, delay: 0.15 }"
          :while-hover="{ y: -5 }"
          class="rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 p-6 shadow-sm hover:shadow-xl transition-shadow"
        >
          <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-emerald-500 to-teal-600 text-white flex items-center justify-center mb-4 shadow-lg shadow-emerald-600/25">
            <TrendingUp class="w-5 h-5" />
          </div>
          <div class="text-xs font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500">Taux de réussite moyen</div>
          <div class="text-4xl font-black text-slate-900 dark:text-white mt-1.5">{{ tauxReussiteMoyen ?? '—' }}<span v-if="tauxReussiteMoyen != null" class="text-lg">%</span></div>
          <div class="mt-2 text-xs text-slate-500 dark:text-slate-400">moyenne de mes classes</div>
        </motion.div>
      </div>

      <!-- Mes classes principales -->
      <motion.div
        :initial="{ opacity: 0, y: 20 }"
        :animate="{ opacity: 1, y: 0 }"
        :transition="{ delay: 0.15 }"
        class="rounded-3xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm overflow-hidden"
      >
        <div class="p-6 sm:p-8 border-b border-slate-100 dark:border-slate-800 flex items-center gap-3">
          <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-blue-500 to-indigo-600 flex items-center justify-center shadow-lg shadow-blue-600/25">
            <ClipboardList class="w-5 h-5 text-white" />
          </div>
          <div>
            <h2 class="text-lg font-black text-slate-900 dark:text-white">Mes classes principales</h2>
            <p class="text-xs text-slate-400 dark:text-slate-500 font-medium">Vue d'ensemble de vos classes dirigées</p>
          </div>
        </div>

        <div v-if="classes.length === 0" class="p-12 text-center">
          <ClipboardList class="w-10 h-10 text-slate-300 dark:text-slate-600 mx-auto mb-3" />
          <p class="text-slate-600 dark:text-slate-300 font-bold">Aucune classe principale assignée.</p>
          <p class="text-sm text-slate-400 dark:text-slate-500 mt-1">Contactez l'administration pour vous affecter une classe.</p>
        </div>

        <div v-else class="p-6 sm:p-8 grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
          <motion.div
            v-for="(cl, i) in classes"
            :key="cl.classe_id"
            :initial="{ opacity: 0, y: 20 }"
            :animate="{ opacity: 1, y: 0 }"
            :transition="{ delay: 0.2 + i * 0.08 }"
            class="rounded-2xl border border-slate-200 dark:border-slate-700 p-5 hover:border-blue-400/40 dark:hover:border-blue-500/30 transition-colors"
          >
            <div class="flex items-center justify-between mb-4">
              <div class="text-sm font-black text-slate-900 dark:text-white">{{ cl.classe }}</div>
              <span class="text-[10px] font-bold text-blue-600 dark:text-blue-400 bg-blue-100/70 dark:bg-blue-500/10 border border-blue-200/60 dark:border-blue-500/20 rounded-full px-2 py-0.5">
                {{ cl.annee_scolaire }}
              </span>
            </div>

            <div class="grid grid-cols-2 gap-3 mb-4">
              <div class="rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-100 dark:border-slate-700 p-3 text-center">
                <div class="text-lg font-black text-slate-900 dark:text-white">{{ cl.effectif }}</div>
                <div class="text-[10px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500">Élèves</div>
              </div>
              <div class="rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-100 dark:border-slate-700 p-3 text-center">
                <div class="text-lg font-black text-slate-900 dark:text-white">{{ cl.nb_bulletins }}</div>
                <div class="text-[10px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500">Bulletins</div>
              </div>
            </div>

            <div class="flex items-center justify-between mb-4">
              <div>
                <div class="text-[10px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500">Moyenne</div>
                <div class="text-xl font-black" :class="moyenneColor(cl.moyenne_generale)">
                  {{ Number(cl.moyenne_generale).toFixed(2) }}<span class="text-xs font-bold text-slate-400 dark:text-slate-500">/20</span>
                </div>
              </div>
              <div class="text-right">
                <div class="text-[10px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500">Réussite</div>
                <div class="text-xl font-black text-slate-900 dark:text-white mt-0.5">{{ cl.taux_reussite }}%</div>
              </div>
            </div>

            <button
              class="w-full flex items-center justify-center gap-2 py-2.5 rounded-xl bg-gradient-to-r from-blue-500 to-indigo-600 text-white text-sm font-bold shadow-lg shadow-blue-600/20 hover:shadow-blue-600/35 transition-shadow"
              @click="allerNotesClasse(cl.classe_id)"
            >
              Saisir les notes
              <ArrowRight class="w-4 h-4" />
            </button>
          </motion.div>
        </div>
      </motion.div>
    </div>

    <!-- Onglet : Emploi du temps -->
    <div v-else-if="ongletActif === 'emploi-du-temps'" class="space-y-6">
      <motion.div
        :initial="{ opacity: 0, y: 20 }"
        :animate="{ opacity: 1, y: 0 }"
        :transition="{ delay: 0.1 }"
        class="rounded-3xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm overflow-hidden"
      >
        <div class="p-6 sm:p-8 border-b border-slate-100 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center gap-4">
          <div class="flex items-center gap-3">
            <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-amber-500 to-orange-600 flex items-center justify-center shadow-lg shadow-amber-600/25">
              <CalendarDays class="w-5 h-5 text-white" />
            </div>
            <div>
              <h2 class="text-lg font-black text-slate-900 dark:text-white">Programme de l'année</h2>
              <p class="text-xs text-slate-400 dark:text-slate-500 font-medium">Votre emploi du temps habituel, semaine après semaine</p>
            </div>
          </div>
          <div class="sm:ml-auto flex items-center gap-2">
            <span
              v-if="!chargementEdt && programmeAnnuel.length > 0"
              class="text-[10px] font-bold text-amber-600 dark:text-amber-400 bg-amber-100/70 dark:bg-amber-500/10 border border-amber-200/60 dark:border-amber-500/20 rounded-full px-3 py-1.5"
            >
              {{ nbCreneauxHebdo }} séance(s) par semaine
            </span>
            <button
              type="button"
              @click="formulaireCreneauOuvert ? fermerFormulaireCreneau() : ouvrirFormulaireCreneau()"
              :disabled="coursCreneau.length === 0"
              class="inline-flex items-center gap-2 rounded-xl px-3 py-2 text-xs font-bold bg-gradient-to-r from-violet-500 to-purple-600 text-white shadow-lg shadow-violet-600/20 hover:shadow-violet-600/35 transition-shadow disabled:opacity-50"
            >
              <X v-if="formulaireCreneauOuvert" class="w-4 h-4" />
              <Plus v-else class="w-4 h-4" />
              {{ formulaireCreneauOuvert ? 'Fermer' : 'Rattrapage' }}
            </button>
            <button
              type="button"
              @click="chargerEdt"
              :disabled="chargementEdt"
              class="inline-flex items-center gap-2 rounded-xl px-3 py-2 text-xs font-bold text-slate-600 dark:text-slate-300 bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 hover:bg-slate-200 dark:hover:bg-slate-700 transition-colors disabled:opacity-50"
            >
              <Loader2 v-if="chargementEdt" class="w-4 h-4 animate-spin" />
              <RefreshCw v-else class="w-4 h-4" /> Actualiser
            </button>
          </div>
        </div>

        <!-- Formulaire de rattrapage (séance datée) -->
        <div
          v-if="formulaireCreneauOuvert"
          class="p-6 sm:p-8 space-y-4 border-b border-slate-100 dark:border-slate-800 bg-violet-50/40 dark:bg-violet-500/5"
        >
          <div class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-violet-600 dark:text-violet-400">
            <CalendarClock class="w-4 h-4" />
            {{ editionCreneauId === null ? 'Planifier un rattrapage' : 'Modifier le rattrapage' }}
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="space-y-1.5">
              <label for="creneau-cours" class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Cours</label>
              <select
                id="creneau-cours"
                v-model="formCreneau.classe_matiere_id"
                :disabled="editionCreneauId !== null"
                class="block w-full rounded-xl px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-sm text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-violet-500/20 focus:border-violet-500 disabled:opacity-60"
              >
                <option v-if="coursCreneau.length === 0" value="">Aucun cours affecté</option>
                <option v-for="c in coursCreneau" :key="c.classe_matiere_id" :value="String(c.classe_matiere_id)">
                  {{ c.classe }} — {{ c.matiere }}
                </option>
              </select>
            </div>

            <div class="space-y-1.5">
              <label for="creneau-date" class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">
                Date <span class="text-red-500">*</span>
              </label>
              <input
                id="creneau-date"
                v-model="formCreneau.date"
                type="date"
                class="block w-full rounded-xl px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-sm text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-violet-500/20 focus:border-violet-500 dark:[color-scheme:dark]"
              >
            </div>

            <div class="space-y-1.5">
              <label for="creneau-debut" class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Début</label>
              <input
                id="creneau-debut"
                v-model="formCreneau.heure_debut"
                type="time"
                class="block w-full rounded-xl px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-sm text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-violet-500/20 focus:border-violet-500 dark:[color-scheme:dark]"
              >
            </div>

            <div class="space-y-1.5">
              <label for="creneau-fin" class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Fin</label>
              <input
                id="creneau-fin"
                v-model="formCreneau.heure_fin"
                type="time"
                class="block w-full rounded-xl px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-sm text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-violet-500/20 focus:border-violet-500 dark:[color-scheme:dark]"
              >
            </div>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="space-y-1.5">
              <label for="creneau-salle" class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Salle (facultatif)</label>
              <input
                id="creneau-salle"
                v-model="formCreneau.salle"
                type="text"
                maxlength="60"
                placeholder="Ex : Salle 3"
                class="block w-full rounded-xl px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-sm text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-violet-500/20 focus:border-violet-500"
              >
            </div>
          </div>

          <AlerteJourNonOuvre :date="formCreneau.date" />

          <p class="text-xs text-slate-500 dark:text-slate-400">
            Le jour de la semaine est déduit de la date. Votre programme hebdomadaire reste géré par la direction.
          </p>

          <div class="flex justify-end gap-2">
            <button
              type="button"
              @click="fermerFormulaireCreneau"
              class="inline-flex items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-300 bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 hover:bg-slate-200 dark:hover:bg-slate-700 transition-colors"
            >
              Annuler
            </button>
            <button
              type="button"
              @click="planifierCreneau"
              :disabled="enregistrement || coursCreneau.length === 0"
              class="inline-flex items-center gap-2 rounded-xl px-5 py-2.5 text-sm font-bold text-white bg-gradient-to-r from-violet-500 to-purple-600 shadow-lg shadow-violet-600/20 hover:shadow-violet-600/35 transition-shadow disabled:opacity-50"
            >
              <Loader2 v-if="enregistrement" class="w-4 h-4 animate-spin" />
              <Save v-else class="w-4 h-4" />
              {{ editionCreneauId === null ? 'Planifier le rattrapage' : 'Enregistrer les modifications' }}
            </button>
          </div>
        </div>

        <Loader2 v-if="chargementEdt" class="w-8 h-8 animate-spin text-blue-500 mx-auto my-12" />

        <div v-else-if="programmeAnnuel.length === 0" class="p-12 text-center">
          <CalendarDays class="w-10 h-10 text-slate-300 dark:text-slate-600 mx-auto mb-3" />
          <p class="text-slate-600 dark:text-slate-300 font-bold">Aucun créneau programmé pour le moment.</p>
          <p class="text-sm text-slate-400 dark:text-slate-500 mt-1">Votre programme habituel apparaîtra ici dès que la direction l'aura publié.</p>
        </div>

        <div v-else class="p-6 sm:p-8 space-y-6">
          <div v-for="groupe in programmeAnnuel" :key="groupe.jour">
            <div class="flex items-center gap-3 mb-3">
              <div class="w-10 h-10 rounded-xl bg-amber-100 dark:bg-amber-500/10 text-amber-600 dark:text-amber-400 flex items-center justify-center font-black text-xs shrink-0">
                {{ libelleJour(groupe.jour).slice(0, 3) }}
              </div>
              <h3 class="text-sm font-black uppercase tracking-wider text-slate-700 dark:text-slate-200">
                {{ libelleJour(groupe.jour) }}
              </h3>
              <span class="text-[10px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500">
                {{ groupe.seances.length }} séance(s)
              </span>
            </div>
            <div class="space-y-2 sm:ml-13">
              <div
                v-for="seance in groupe.seances"
                :key="seance.id"
                class="flex flex-col sm:flex-row sm:items-center gap-2 sm:gap-4 p-4 rounded-2xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/40"
              >
                <div class="w-28 shrink-0 text-xs font-black text-slate-900 dark:text-white tabular-nums">
                  {{ seance.heure_debut }} — {{ seance.heure_fin }}
                </div>
                <div class="flex-1 min-w-0">
                  <div class="font-black text-slate-900 dark:text-white text-sm">{{ seance.classe }} · {{ seance.matiere }}</div>
                  <div v-if="seance.salle" class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                    Salle {{ seance.salle }}
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </motion.div>

      <!-- Rattrapages déjà planifiés -->
      <motion.div
        v-if="!chargementEdt && creneauxRattrapage.length > 0"
        :initial="{ opacity: 0, y: 20 }"
        :animate="{ opacity: 1, y: 0 }"
        :transition="{ delay: 0.15 }"
        class="rounded-3xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm overflow-hidden"
      >
        <div class="p-6 sm:p-8 border-b border-slate-100 dark:border-slate-800 flex items-center gap-3">
          <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-violet-500 to-purple-600 flex items-center justify-center shadow-lg shadow-violet-600/25">
            <CalendarClock class="w-5 h-5 text-white" />
          </div>
          <div>
            <h2 class="text-lg font-black text-slate-900 dark:text-white">Rattrapages planifiés</h2>
            <p class="text-xs text-slate-400 dark:text-slate-500 font-medium">Séances supplémentaires décidées avec vos élèves</p>
          </div>
          <span class="ml-auto hidden sm:inline-flex text-[10px] font-bold text-violet-600 dark:text-violet-400 bg-violet-100/70 dark:bg-violet-500/10 border border-violet-200/60 dark:border-violet-500/20 rounded-full px-3 py-1.5">
            {{ creneauxRattrapage.length }}
          </span>
        </div>

        <div class="p-6 sm:p-8 space-y-2">
          <div
            v-for="seance in creneauxRattrapage"
            :key="seance.id"
            class="flex flex-col sm:flex-row sm:items-center gap-2 sm:gap-4 p-4 rounded-2xl border border-violet-200/70 dark:border-violet-500/20 bg-violet-50/60 dark:bg-violet-500/5"
          >
            <div class="w-11 h-11 rounded-xl bg-violet-100 dark:bg-violet-500/15 text-violet-600 dark:text-violet-300 flex items-center justify-center shrink-0">
              <CalendarClock class="w-5 h-5" />
            </div>
            <div class="flex-1 min-w-0">
              <div class="font-black text-slate-900 dark:text-white text-sm capitalize">{{ dateLisible(seance.date) }}</div>
              <div class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                {{ libelleJour(seance.jour) }} · {{ seance.heure_debut }} — {{ seance.heure_fin }}
                <template v-if="seance.salle"> · Salle {{ seance.salle }}</template>
              </div>
            </div>
            <div class="flex items-center gap-2 shrink-0">
              <div class="text-xs font-bold text-slate-900 dark:text-white bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-1.5">
                {{ seance.classe }} · {{ seance.matiere }}
              </div>
              <button
                type="button"
                title="Modifier ce rattrapage"
                @click="modifierCreneau(seance)"
                class="inline-flex items-center justify-center w-9 h-9 rounded-xl text-violet-600 dark:text-violet-300 bg-violet-100/70 dark:bg-violet-500/10 border border-violet-200/60 dark:border-violet-500/20 hover:bg-violet-200/70 dark:hover:bg-violet-500/20 transition-colors"
              >
                <Pencil class="w-4 h-4" />
              </button>
              <button
                type="button"
                title="Supprimer ce rattrapage"
                :disabled="suppressionEnCours"
                @click="supprimerCreneau(seance)"
                class="inline-flex items-center justify-center w-9 h-9 rounded-xl text-red-600 dark:text-red-300 bg-red-100/70 dark:bg-red-500/10 border border-red-200/60 dark:border-red-500/20 hover:bg-red-200/70 dark:hover:bg-red-500/20 transition-colors disabled:opacity-50"
              >
                <Loader2 v-if="suppressionEnCours" class="w-4 h-4 animate-spin" />
                <Trash2 v-else class="w-4 h-4" />
              </button>
            </div>
          </div>
        </div>
      </motion.div>
    </div>

    <!-- Onglet : Présences & absences -->
    <div v-else-if="ongletActif === 'absences'" class="space-y-6">
      <motion.div
        :initial="{ opacity: 0, y: 20 }"
        :animate="{ opacity: 1, y: 0 }"
        :transition="{ delay: 0.1 }"
        class="rounded-3xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm overflow-hidden"
      >
        <div class="p-6 sm:p-8 border-b border-slate-100 dark:border-slate-800 flex items-center gap-3">
          <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-rose-500 to-red-600 flex items-center justify-center shadow-lg shadow-rose-600/25">
            <UserCheck class="w-5 h-5 text-white" />
          </div>
          <div>
            <h2 class="text-lg font-black text-slate-900 dark:text-white">Suivi des présences & absences</h2>
            <p class="text-xs text-slate-400 dark:text-slate-500 font-medium">Justifiez ou constatez les absences de vos élèves</p>
          </div>
          <button
            type="button"
            @click="router.push('/espace-prof/cours')"
            class="ml-auto hidden sm:inline-flex items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-bold bg-gradient-to-r from-emerald-500 to-teal-600 text-white shadow-lg shadow-emerald-600/20 hover:shadow-emerald-600/35 transition-shadow"
          >
            <ListChecks class="w-4 h-4" /> Faire l'appel
          </button>
        </div>

        <!-- Déclarer une absence -->
        <div class="p-6 sm:p-8 space-y-4 border-b border-slate-100 dark:border-slate-800">
          <div class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
            <Plus class="w-4 h-4" /> Déclarer une absence
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="space-y-1.5">
              <label for="absence-cours" class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Cours</label>
              <select
                id="absence-cours"
                v-model="formAbsence.classe_matiere_id"
                @change="selectionnerCoursAbsence(formAbsence.classe_matiere_id)"
                class="block w-full rounded-xl px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-sm text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500"
              >
                <option v-if="cours.length === 0" value="">Aucun cours affecté</option>
                <option v-for="c in cours" :key="c.classe_matiere_id" :value="String(c.classe_matiere_id)">
                  {{ c.classe }} — {{ c.matiere }}
                </option>
              </select>
            </div>

            <div class="space-y-1.5">
              <label for="absence-eleve" class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Élève</label>
              <select
                id="absence-eleve"
                v-model="formAbsence.eleve_id"
                class="block w-full rounded-xl px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-sm text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500"
              >
                <option v-if="elevesClasse.length === 0" value="">Aucun élève</option>
                <option v-for="e in elevesClasse" :key="e.eleve_id" :value="String(e.eleve_id)">
                  {{ [e.prenoms, e.nom].filter(Boolean).join(' ') }}
                </option>
              </select>
            </div>

            <div class="space-y-1.5">
              <label for="absence-date" class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Date</label>
              <input
                id="absence-date"
                v-model="formAbsence.date_absence"
                type="date"
                class="block w-full rounded-xl px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-sm text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 dark:[color-scheme:dark]"
              >
            </div>

            <div class="space-y-1.5">
              <label for="absence-observations" class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Motif (facultatif)</label>
              <input
                id="absence-observations"
                v-model="formAbsence.observations"
                type="text"
                maxlength="2000"
                placeholder="Ex : maladie"
                class="block w-full rounded-xl px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-sm text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500"
              >
            </div>
          </div>

          <AlerteJourNonOuvre :date="formAbsence.date_absence" @report="reporterAbsence" />

          <div class="flex justify-end">
            <button
              type="button"
              @click="declarerAbsence"
              :disabled="enregistrement || cours.length === 0"
              class="inline-flex items-center gap-2 rounded-xl px-5 py-2.5 text-sm font-bold text-white bg-gradient-to-r from-rose-500 to-red-600 shadow-lg shadow-rose-600/20 hover:shadow-rose-600/35 transition-shadow disabled:opacity-50"
            >
              <Loader2 v-if="enregistrement" class="w-4 h-4 animate-spin" />
              <Save v-else class="w-4 h-4" /> Enregistrer l'absence
            </button>
          </div>
        </div>

        <Loader2 v-if="chargementAbsences" class="w-8 h-8 animate-spin text-blue-500 mx-auto my-12" />

        <div v-else-if="absences.length === 0" class="p-12 text-center">
          <UserCheck class="w-10 h-10 text-slate-300 dark:text-slate-600 mx-auto mb-3" />
          <p class="text-slate-600 dark:text-slate-300 font-bold">Aucune absence à traiter.</p>
          <p class="text-sm text-slate-400 dark:text-slate-500 mt-1">Les absences de vos élèves apparaîtront ici.</p>
        </div>

        <div v-else class="p-6 sm:p-8 space-y-3">
          <div
            v-for="(a, i) in absences"
            :key="a.id ?? i"
            class="flex items-center gap-4 p-4 rounded-2xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/40"
          >
            <div class="flex-1 min-w-0">
              <div class="font-black text-slate-900 dark:text-white text-sm">
                {{ [a.prenoms, a.nom].filter(Boolean).join(' ') || a.matricule }} <span v-if="a.classe">· {{ a.classe }}</span>
              </div>
              <div class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                {{ a.date_absence }}<template v-if="a.matiere"> · {{ a.matiere }}</template>
                <template v-if="a.observations"> · {{ a.observations }}</template>
                <template v-if="a.justifiee"> · <span class="text-emerald-600 dark:text-emerald-400 font-bold">justifiée</span></template>
              </div>
            </div>
            <button
              v-if="!a.justifiee"
              class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-gradient-to-r from-emerald-500 to-teal-600 text-white text-xs font-bold shadow-md shadow-emerald-600/20 hover:shadow-emerald-600/35 transition-shadow"
              @click="justifierAbsence(a)"
            >
              Justifier
            </button>
            <span v-else class="text-[10px] font-bold text-emerald-600 dark:text-emerald-400 bg-emerald-100/70 dark:bg-emerald-500/10 border border-emerald-200/60 dark:border-emerald-500/20 rounded-full px-2 py-1">✓ Justifiée</span>
          </div>
        </div>
      </motion.div>
    </div>
  </div>
</template>
