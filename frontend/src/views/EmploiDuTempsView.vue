<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { motion } from 'motion-v'
import { api } from '../services/api.js'
import { useAuth } from '../stores/auth.js'
import { toastSucces, toastErreur } from '../stores/toasts.js'
import UiModal from '../components/ui/UiModal.vue'
import {
  CalendarDays, CalendarClock, Clock, MapPin, UserCheck, BookOpen, Plus,
  Pencil, Trash2, Loader2, Send, RefreshCw, AlertTriangle, CheckCircle2, Info, Save,
} from '@lucide/vue'

const { state } = useAuth()
const estDirection = computed(() => ['super_admin', 'directeur', 'censeur'].includes(state.user?.role))

const classes = ref([])
const classeId = ref('')
const creneaux = ref([])
const programme = ref([])

const chargementClasses = ref(false)
const chargementGrille = ref(false)

/** Semaine officielle : le samedi reste le jour de rattrapage, jamais un jour de cours. */
const joursOfficiels = ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi']
const joursSemaine = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi']

const modaleOuverte = ref(false)
const modeEdition = ref(null)
const enregistrement = ref(false)
const form = reactive({
  matiere_id: '',
  jour: 'lundi',
  date: '',
  heure_debut: '08:00',
  heure_fin: '09:00',
  salle: '',
})

const suppressionOuvert = ref(false)
const creneauASupprimer = ref(null)
const suppressionEnCours = ref(false)

const publierOuvert = ref(false)
const envoiSms = ref(true)
const publicationEnCours = ref(false)

const classeCourante = computed(() => classes.value.find((c) => String(c.id) === String(classeId.value)) ?? null)

/** Matières réellement affectées à un enseignant : seules celles-ci sont plaçables. */
const matieresAffectees = computed(() => programme.value.filter((m) => m.enseignant_id))

const matiereChoise = computed(() => matieresAffectees.value.find((m) => String(m.matiere_id) === String(form.matiere_id)) ?? null)

const creneauxHebdo = computed(() => creneaux.value.filter((c) => !c.date))
const creneauxDates = computed(() => creneaux.value
  .filter((c) => Boolean(c.date))
  .sort((a, b) => a.date.localeCompare(b.date)))

const grille = computed(() => joursOfficiels.map((jour) => ({
  jour,
  seances: creneauxHebdo.value
    .filter((c) => c.jour === jour)
    .sort((a, b) => (a.heure_debut ?? '').localeCompare(b.heure_debut ?? '')),
})))

const nbHebdo = computed(() => creneauxHebdo.value.length)
const nbEnseignants = computed(() => new Set(creneauxHebdo.value.map((c) => c.enseignant_id)).size)

const publieLe = computed(() => classeCourante.value?.edt_publie_le ?? null)

async function chargerClasses () {
  chargementClasses.value = true
  try {
    const rep = await api.get('/classes')
    classes.value = rep.data ?? []
    if (!classeId.value && classes.value.length) classeId.value = String(classes.value[0].id)
  } catch (e) {
    toastErreur(e.message)
  } finally {
    chargementClasses.value = false
  }
}

async function chargerGrille () {
  if (!classeId.value) return
  chargementGrille.value = true
  try {
    const [creneauxRep, programmeRep] = await Promise.all([
      api.get(`/classes/${classeId.value}/emploi-du-temps`),
      api.get(`/classes/${classeId.value}/programme`),
    ])
    creneaux.value = creneauxRep.data ?? []
    programme.value = programmeRep.data ?? []
  } catch (e) {
    toastErreur(e.message)
  } finally {
    chargementGrille.value = false
  }
}

function libelleJour (jour) {
  const nom = String(jour ?? '').toLowerCase()
  return nom ? nom.charAt(0).toUpperCase() + nom.slice(1) : '—'
}

function dateLisible (date) {
  const jour = new Date(`${date}T00:00:00`)
  if (Number.isNaN(jour.getTime())) return date
  return jour.toLocaleDateString('fr-FR', { weekday: 'long', day: '2-digit', month: 'long', year: 'numeric' })
}

function dateHeureLisible (iso) {
  if (!iso) return null
  const d = new Date(iso)
  if (Number.isNaN(d.getTime())) return null
  return d.toLocaleDateString('fr-FR', { day: '2-digit', month: 'long', year: 'numeric' }) +
    ' à ' + d.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' })
}

function reinitialiserForm (jour = 'lundi') {
  form.matiere_id = matieresAffectees.value[0] ? String(matieresAffectees.value[0].matiere_id) : ''
  form.jour = jour
  form.date = ''
  form.heure_debut = '08:00'
  form.heure_fin = '09:00'
  form.salle = ''
}

function ouvrirCreation (jour = 'lundi') {
  modeEdition.value = null
  reinitialiserForm(jour)
  modaleOuverte.value = true
}

function ouvrirEdition (creneau) {
  modeEdition.value = creneau
  form.matiere_id = String(creneau.matiere_id)
  form.jour = creneau.jour
  form.date = creneau.date ?? ''
  form.heure_debut = creneau.heure_debut
  form.heure_fin = creneau.heure_fin
  form.salle = creneau.salle ?? ''
  modaleOuverte.value = true
}

/** Un rattrapage porte une date précise : le jour de la semaine en découle. */
watch(() => form.date, (date) => {
  if (!date) return
  const jour = joursSemaine[new Date(`${date}T00:00:00`).getDay()]
  if (jour && joursOfficiels.includes(jour)) form.jour = jour
})

async function enregistrer () {
  if (!matiereChoise.value) {
    toastErreur('Choisissez une matière affectée à un enseignant.')
    return
  }

  const charge = {
    matiere_id: Number(form.matiere_id),
    jour: form.jour,
    date: form.date || null,
    heure_debut: form.heure_debut,
    heure_fin: form.heure_fin,
    salle: form.salle || null,
  }

  enregistrement.value = true
  try {
    if (modeEdition.value) {
      await api.put(`/emploi-du-temps/${modeEdition.value.id}`, charge)
      toastSucces('Créneau modifié.')
    } else {
      await api.post(`/classes/${classeId.value}/emploi-du-temps`, charge)
      toastSucces('Créneau ajouté à la grille.')
    }
    modaleOuverte.value = false
    await chargerGrille()
  } catch (e) {
    // Le backend renvoie ses motifs (conflit, férié, matière non affectée) : on les affiche tels quels.
    toastErreur(e.message)
  } finally {
    enregistrement.value = false
  }
}

function ouvrirSuppression (creneau) {
  creneauASupprimer.value = creneau
  suppressionOuvert.value = true
}

async function supprimer () {
  suppressionEnCours.value = true
  try {
    await api.delete(`/emploi-du-temps/${creneauASupprimer.value.id}`)
    toastSucces('Créneau supprimé.')
    suppressionOuvert.value = false
    creneauASupprimer.value = null
    await chargerGrille()
  } catch (e) {
    toastErreur(e.message)
  } finally {
    suppressionEnCours.value = false
  }
}

function ouvrirPublier () {
  envoiSms.value = true
  publierOuvert.value = true
}

async function publier () {
  publicationEnCours.value = true
  try {
    const rep = await api.post(`/classes/${classeId.value}/emploi-du-temps/publier`, { sms: envoiSms.value })
    const donnees = rep.data ?? rep
    if (classeCourante.value) classeCourante.value.edt_publie_le = donnees.edt_publie_le ?? new Date().toISOString()
    toastSucces(donnees.message ?? 'Grille publiée : les enseignants ont été notifiés.')
    publierOuvert.value = false
  } catch (e) {
    toastErreur(e.message)
  } finally {
    publicationEnCours.value = false
  }
}

watch(classeId, () => {
  creneaux.value = []
  programme.value = []
  if (classeId.value) void chargerGrille()
})

onMounted(chargerClasses)
</script>

<template>
  <div class="space-y-6">
    <!-- En-tête -->
    <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-5">
      <div class="flex items-center gap-3">
        <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-amber-500 to-orange-600 text-white flex items-center justify-center shadow-lg shadow-amber-600/25">
          <CalendarDays class="w-6 h-6" />
        </div>
        <div>
          <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-slate-900 dark:text-white">Emploi du temps</h1>
          <p class="text-slate-500 dark:text-slate-400 mt-0.5 text-sm font-medium">Grille hebdomadaire par classe — publiée et notifiée aux enseignants.</p>
        </div>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <select
          v-model="classeId"
          :disabled="chargementClasses"
          class="rounded-xl px-3 py-2.5 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-sm font-bold text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500"
        >
          <option v-if="classes.length === 0" value="">Aucune classe</option>
          <option v-for="c in classes" :key="c.id" :value="String(c.id)">{{ c.nom }}</option>
        </select>
        <button
          type="button"
          @click="chargerGrille"
          :disabled="chargementGrille || !classeId"
          class="inline-flex items-center gap-2 rounded-xl px-3 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-300 bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 hover:bg-slate-200 dark:hover:bg-slate-700 transition-colors disabled:opacity-50"
        >
          <Loader2 v-if="chargementGrille" class="w-4 h-4 animate-spin" />
          <RefreshCw v-else class="w-4 h-4" /> Actualiser
        </button>
        <motion.button
          v-if="estDirection"
          @click="ouvrirPublier"
          :disabled="!classeId || nbHebdo === 0"
          :while-tap="{ scale: 0.97 }"
          class="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 hover:from-emerald-600 hover:to-teal-700 text-white px-5 py-2.5 text-sm font-bold shadow-lg shadow-emerald-600/30 transition-all disabled:opacity-50"
        >
          <Send class="w-4 h-4" /> Publier
        </motion.button>
      </div>
    </div>

    <!-- État de publication -->
    <div v-if="classeCourante" class="rounded-3xl border p-4 sm:px-6 flex flex-wrap items-center gap-3"
      :class="publieLe
        ? 'border-emerald-200 dark:border-emerald-500/20 bg-emerald-50/70 dark:bg-emerald-500/5'
        : 'border-amber-200 dark:border-amber-500/20 bg-amber-50/70 dark:bg-amber-500/5'">
      <div class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0"
        :class="publieLe ? 'bg-emerald-100 dark:bg-emerald-500/15 text-emerald-600 dark:text-emerald-400' : 'bg-amber-100 dark:bg-amber-500/15 text-amber-600 dark:text-amber-400'">
        <CheckCircle2 v-if="publieLe" class="w-5 h-5" />
        <AlertTriangle v-else class="w-5 h-5" />
      </div>
      <div class="min-w-0">
        <div class="text-sm font-black text-slate-900 dark:text-white">
          <template v-if="publieLe">Grille publiée le {{ dateHeureLisible(publieLe) }}</template>
          <template v-else>Grille non publiée</template>
        </div>
        <div class="text-xs text-slate-500 dark:text-slate-400">
          <template v-if="publieLe">{{ nbHebdo }} séance(s) · {{ nbEnseignants }} enseignant(s) notifié(s).</template>
          <template v-else>Les enseignants ne voient la grille qu'après publication.</template>
        </div>
      </div>
      <div class="sm:ml-auto flex items-center gap-2 text-[11px] font-bold text-slate-500 dark:text-slate-400">
        <Info class="w-4 h-4" /> Classe {{ classeCourante.nom }}
      </div>
    </div>

    <Loader2 v-if="chargementGrille && creneaux.length === 0" class="w-8 h-8 animate-spin text-amber-500 mx-auto my-16" />

    <template v-else-if="classeId">
      <!-- Grille hebdomadaire -->
      <div class="rounded-3xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm overflow-hidden">
        <div class="p-6 sm:p-8 border-b border-slate-100 dark:border-slate-800 flex items-center gap-3">
          <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-amber-500 to-orange-600 flex items-center justify-center shadow-lg shadow-amber-600/25">
            <CalendarClock class="w-5 h-5 text-white" />
          </div>
          <div>
            <h2 class="text-lg font-black text-slate-900 dark:text-white">Grille hebdomadaire</h2>
            <p class="text-xs text-slate-400 dark:text-slate-500 font-medium">Créneaux récurrents, semaine après semaine</p>
          </div>
          <span v-if="nbHebdo > 0" class="ml-auto hidden sm:inline-flex text-[10px] font-bold text-amber-600 dark:text-amber-400 bg-amber-100/70 dark:bg-amber-500/10 border border-amber-200/60 dark:border-amber-500/20 rounded-full px-3 py-1.5">
            {{ nbHebdo }} séance(s) / semaine
          </span>
        </div>

        <div v-if="matieresAffectees.length === 0" class="p-10 text-center">
          <BookOpen class="w-10 h-10 text-slate-300 dark:text-slate-600 mx-auto mb-3" />
          <p class="text-slate-600 dark:text-slate-300 font-bold">Aucune matière affectée à un enseignant.</p>
          <p class="text-sm text-slate-400 dark:text-slate-500 mt-1">Affectez d'abord des enseignants aux matières de cette classe.</p>
        </div>

        <div v-else class="p-4 sm:p-6 grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-4">
          <div v-for="jour in grille" :key="jour.jour" class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-slate-50/60 dark:bg-slate-800/30 flex flex-col">
            <div class="flex items-center gap-2 px-4 pt-4 pb-2">
              <span class="text-xs font-black uppercase tracking-wider text-slate-700 dark:text-slate-200">{{ libelleJour(jour.jour) }}</span>
              <span class="text-[10px] font-bold text-slate-400 dark:text-slate-500">{{ jour.seances.length }}</span>
              <button
                v-if="estDirection"
                type="button"
                @click="ouvrirCreation(jour.jour)"
                class="ml-auto w-7 h-7 rounded-lg flex items-center justify-center text-emerald-600 dark:text-emerald-400 bg-emerald-100/70 dark:bg-emerald-500/10 hover:bg-emerald-100 dark:hover:bg-emerald-500/20 transition-colors"
                title="Ajouter un créneau"
              >
                <Plus class="w-4 h-4" />
              </button>
            </div>

            <div class="px-3 pb-3 space-y-2 flex-1">
              <p v-if="jour.seances.length === 0" class="px-1 py-4 text-center text-xs text-slate-400 dark:text-slate-500 font-medium">Aucun cours</p>
              <div
                v-for="seance in jour.seances"
                :key="seance.id"
                class="group rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 p-3"
              >
                <div class="flex items-center gap-1.5 text-xs font-black text-slate-900 dark:text-white tabular-nums">
                  <Clock class="w-3.5 h-3.5 text-amber-500" /> {{ seance.heure_debut }} — {{ seance.heure_fin }}
                </div>
                <div class="mt-1 text-sm font-bold text-slate-900 dark:text-white truncate" :title="seance.matiere">{{ seance.matiere }}</div>
                <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-slate-500 dark:text-slate-400">
                  <span class="inline-flex items-center gap-1"><UserCheck class="w-3 h-3" /> {{ seance.enseignant ?? '—' }}</span>
                  <span v-if="seance.salle" class="inline-flex items-center gap-1"><MapPin class="w-3 h-3" /> {{ seance.salle }}</span>
                </div>
                <div v-if="estDirection" class="mt-2 flex justify-end gap-1 sm:opacity-0 sm:group-hover:opacity-100 transition-opacity">
                  <button @click="ouvrirEdition(seance)" class="w-7 h-7 rounded-lg flex items-center justify-center text-blue-600 dark:text-blue-400 hover:bg-blue-50 dark:hover:bg-blue-500/10 transition-colors" title="Modifier">
                    <Pencil class="w-3.5 h-3.5" />
                  </button>
                  <button @click="ouvrirSuppression(seance)" class="w-7 h-7 rounded-lg flex items-center justify-center text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-500/10 transition-colors" title="Supprimer">
                    <Trash2 class="w-3.5 h-3.5" />
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Séances datées -->
      <div v-if="creneauxDates.length > 0" class="rounded-3xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm overflow-hidden">
        <div class="p-6 sm:p-8 border-b border-slate-100 dark:border-slate-800 flex items-center gap-3">
          <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-violet-500 to-purple-600 flex items-center justify-center shadow-lg shadow-violet-600/25">
            <CalendarClock class="w-5 h-5 text-white" />
          </div>
          <div>
            <h2 class="text-lg font-black text-slate-900 dark:text-white">Séances datées</h2>
            <p class="text-xs text-slate-400 dark:text-slate-500 font-medium">Rattrapages et cours exceptionnels</p>
          </div>
          <span class="ml-auto text-[10px] font-bold text-violet-600 dark:text-violet-400 bg-violet-100/70 dark:bg-violet-500/10 border border-violet-200/60 dark:border-violet-500/20 rounded-full px-3 py-1.5">
            {{ creneauxDates.length }}
          </span>
        </div>
        <div class="p-6 sm:p-8 space-y-2">
          <div
            v-for="seance in creneauxDates"
            :key="seance.id"
            class="flex flex-col sm:flex-row sm:items-center gap-3 p-4 rounded-2xl border border-violet-200/70 dark:border-violet-500/20 bg-violet-50/60 dark:bg-violet-500/5"
          >
            <div class="flex-1 min-w-0">
              <div class="font-black text-slate-900 dark:text-white text-sm capitalize">{{ dateLisible(seance.date) }}</div>
              <div class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                {{ libelleJour(seance.jour) }} · {{ seance.heure_debut }} — {{ seance.heure_fin }}
                <template v-if="seance.salle"> · Salle {{ seance.salle }}</template>
              </div>
            </div>
            <div class="shrink-0 text-xs font-bold text-slate-900 dark:text-white bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-1.5">
              {{ seance.matiere }} · {{ seance.enseignant ?? '—' }}
            </div>
            <div v-if="estDirection" class="flex items-center gap-1 shrink-0">
              <button @click="ouvrirEdition(seance)" class="w-8 h-8 rounded-lg flex items-center justify-center text-blue-600 dark:text-blue-400 hover:bg-blue-100 dark:hover:bg-blue-500/10 transition-colors" title="Modifier">
                <Pencil class="w-4 h-4" />
              </button>
              <button @click="ouvrirSuppression(seance)" class="w-8 h-8 rounded-lg flex items-center justify-center text-red-600 dark:text-red-400 hover:bg-red-100 dark:hover:bg-red-500/10 transition-colors" title="Supprimer">
                <Trash2 class="w-4 h-4" />
              </button>
            </div>
          </div>
        </div>
      </div>
    </template>

    <div v-else-if="!chargementClasses" class="rounded-3xl border border-dashed border-slate-300 dark:border-slate-700 bg-white/50 dark:bg-slate-900/50 p-16 text-center">
      <CalendarDays class="w-12 h-12 text-slate-300 dark:text-slate-600 mx-auto mb-4" />
      <p class="text-slate-600 dark:text-slate-300 font-bold">Aucune classe à configurer.</p>
      <p class="text-sm text-slate-400 dark:text-slate-500 mt-1">Créez d'abord une classe dans l'annuaire.</p>
    </div>

    <!-- Modale créneau -->
    <UiModal
      :ouvert="modaleOuverte"
      @fermer="modaleOuverte = false"
      :titre="modeEdition ? 'Modifier le créneau' : 'Nouveau créneau'"
      sous_titre="La matière détermine automatiquement l'enseignant affecté"
    >
      <form class="grid grid-cols-1 sm:grid-cols-2 gap-4" @submit.prevent="enregistrer">
        <div class="sm:col-span-2 space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Matière</label>
          <select
            v-model="form.matiere_id"
            required
            class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500"
          >
            <option v-for="m in matieresAffectees" :key="m.matiere_id" :value="String(m.matiere_id)">
              {{ m.nom }} — {{ m.enseignant_nom }}
            </option>
          </select>
          <p v-if="matiereChoise" class="text-[11px] text-slate-400 dark:text-slate-500 flex items-center gap-1">
            <UserCheck class="w-3 h-3" /> Enseignant : {{ matiereChoise.enseignant_nom }}
          </p>
        </div>

        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Date (rattrapage)</label>
          <input
            v-model="form.date"
            type="date"
            class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 dark:[color-scheme:dark]"
          >
          <p class="text-[11px] text-slate-400 dark:text-slate-500">Laisser vide pour un créneau hebdomadaire.</p>
        </div>

        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Jour</label>
          <select
            v-model="form.jour"
            :disabled="Boolean(form.date)"
            class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 capitalize disabled:opacity-60"
          >
            <option v-for="j in joursOfficiels" :key="j" :value="j">{{ j }}</option>
          </select>
        </div>

        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Heure de début</label>
          <input
            v-model="form.heure_debut"
            type="time"
            required
            class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 dark:[color-scheme:dark]"
          >
        </div>

        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Heure de fin</label>
          <input
            v-model="form.heure_fin"
            type="time"
            required
            class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 dark:[color-scheme:dark]"
          >
        </div>

        <div class="sm:col-span-2 space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Salle (facultatif)</label>
          <input
            v-model="form.salle"
            type="text"
            maxlength="60"
            placeholder="Ex : B12"
            class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 placeholder-slate-400 dark:placeholder-slate-500"
          >
        </div>

        <div class="sm:col-span-2 flex justify-end gap-3 pt-4 border-t border-slate-100 dark:border-slate-800 mt-2">
          <button type="button" @click="modaleOuverte = false" class="px-5 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white transition-colors">Annuler</button>
          <button
            type="submit"
            :disabled="enregistrement || matieresAffectees.length === 0"
            class="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 text-white px-6 py-2.5 text-sm font-bold disabled:opacity-60 shadow-lg shadow-emerald-600/25 transition-all"
          >
            <Loader2 v-if="enregistrement" class="w-4 h-4 animate-spin" />
            <Save v-else class="w-4 h-4" /> {{ modeEdition ? 'Enregistrer' : 'Ajouter' }}
          </button>
        </div>
      </form>
    </UiModal>

    <!-- Modale publication -->
    <UiModal :ouvert="publierOuvert" @fermer="publierOuvert = false" titre="Publier l'emploi du temps" sous-titre="Les enseignants sont notifiés une seule fois chacun">
      <template v-if="classeCourante">
        <div class="flex items-start gap-3 p-4 rounded-2xl bg-emerald-50 dark:bg-emerald-500/10 border border-emerald-100 dark:border-emerald-500/20 mb-4">
          <div class="w-10 h-10 rounded-xl bg-emerald-100 dark:bg-emerald-500/20 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0">
            <Send class="w-5 h-5" />
          </div>
          <p class="text-sm text-slate-700 dark:text-slate-300">
            La grille de <span class="font-black">{{ classeCourante.nom }}</span> compte
            <span class="font-black">{{ nbHebdo }}</span> séance(s) hebdomadaire(s) pour
            <span class="font-black">{{ nbEnseignants }}</span> enseignant(s).
          </p>
        </div>

        <label class="flex items-center gap-3 p-4 rounded-2xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/50 cursor-pointer">
          <input v-model="envoiSms" type="checkbox" class="w-4 h-4 rounded accent-emerald-600">
          <span class="text-sm font-bold text-slate-800 dark:text-slate-200">Envoyer également par SMS</span>
          <span class="text-[11px] text-slate-400 dark:text-slate-500 ml-auto">Décochez si le crédit SMS est épuisé.</span>
        </label>

        <div class="flex justify-end gap-3 mt-5">
          <button type="button" @click="publierOuvert = false" class="px-5 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white transition-colors">Annuler</button>
          <button
            type="button"
            :disabled="publicationEnCours"
            @click="publier"
            class="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 text-white px-6 py-2.5 text-sm font-bold disabled:opacity-60 shadow-lg shadow-emerald-600/25 transition-all"
          >
            <Loader2 v-if="publicationEnCours" class="w-4 h-4 animate-spin" />
            <Send v-else class="w-4 h-4" /> Publier et notifier
          </button>
        </div>
      </template>
    </UiModal>

    <!-- Modale suppression -->
    <UiModal :ouvert="suppressionOuvert && !!creneauASupprimer" @fermer="suppressionOuvert = false" titre="Supprimer le créneau ?" sous-titre="Cette action est irréversible">
      <template v-if="creneauASupprimer">
        <div class="flex items-start gap-3 p-4 rounded-2xl bg-red-50 dark:bg-red-500/10 border border-red-100 dark:border-red-500/20 mb-4">
          <div class="w-10 h-10 rounded-xl bg-red-100 dark:bg-red-500/20 text-red-600 dark:text-red-400 flex items-center justify-center shrink-0">
            <Trash2 class="w-5 h-5" />
          </div>
          <p class="text-sm font-bold text-slate-800 dark:text-slate-200">
            Supprimer le créneau <span class="text-red-600 dark:text-red-400">{{ creneauASupprimer.matiere }}</span>
            ({{ libelleJour(creneauASupprimer.jour) }} {{ creneauASupprimer.heure_debut }} — {{ creneauASupprimer.heure_fin }}) ?
          </p>
        </div>
        <div class="flex justify-end gap-3">
          <button @click="suppressionOuvert = false" class="px-5 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white transition-colors">Annuler</button>
          <button :disabled="suppressionEnCours" @click="supprimer" class="rounded-xl bg-red-600 hover:bg-red-700 text-white px-6 py-2.5 text-sm font-bold disabled:opacity-60 shadow-lg shadow-red-600/25 transition-all">
            {{ suppressionEnCours ? 'Suppression…' : 'Supprimer' }}
          </button>
        </div>
      </template>
    </UiModal>
  </div>
</template>
