<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { api } from '../services/api.js'
import { toastErreur, toastSucces } from '../stores/toasts.js'
import AlerteJourNonOuvre from '../components/AlerteJourNonOuvre.vue'
import {
  BookOpen, Clock, Loader2, ListChecks, Save, Users, CheckCircle2, CalendarClock,
} from '@lucide/vue'

/**
 * Appel et cahier de textes d'une séance.
 *
 * Le cours est désigné par son `classe_matiere_id` (endpoint
 * `GET /espace-prof/emploi-du-temps`), la séance par ce cours et une date
 * (`GET /espace-prof/seances`). Les deux écritures passent par le serveur :
 * `POST /espace-prof/appels` et `POST /espace-prof/cahier`, qui refusent un jour
 * non ouvré avec le motif officiel du calendrier.
 */

const onglet = ref('appel')
const dateCours = ref(new Date().toISOString().slice(0, 10))
const coursId = ref('')
const cours = ref([])
const seance = ref(null)
const chargement = ref(false)
const enregistrement = ref(false)

const cahier = ref({ titre_chapitre: '', contenu: '', travail_a_faire: '' })
const observations = ref({})
const rattrapage = ref(false)
const etatJour = ref(null)

const coursChoisi = computed(() => cours.value.find((c) => String(c.classe_matiere_id) === coursId.value) ?? null)

const eleves = computed(() => {
  const liste = seance.value?.eleves ?? []
  return liste.map((e) => ({
    ...e,
    observations: observations.value[e.eleve_id] ?? e.observations ?? '',
  }))
})

const statsAppel = computed(() => {
  const presents = eleves.value.filter((e) => e.present).length
  return { presents, absents: eleves.value.length - presents, total: eleves.value.length }
})

function dateDuJour () {
  return new Date().toISOString().slice(0, 10)
}

async function chargerCours () {
  try {
    const reponse = await api.get('/espace-prof/emploi-du-temps')
    cours.value = reponse.data?.cours ?? []
    if (cours.value.length && !coursId.value) coursId.value = String(cours.value[0].classe_matiere_id)
  } catch (e) {
    toastErreur(e.message)
  }
}

async function chargerSeance () {
  if (!coursId.value) {
    seance.value = null
    return
  }

  chargement.value = true
  try {
    const reponse = await api.get(`/espace-prof/seances?classe_matiere_id=${coursId.value}&date=${dateCours.value}`)
    seance.value = reponse.data ?? null
    observations.value = Object.fromEntries(
      (seance.value?.eleves ?? [])
        .filter((e) => !e.present && e.observations)
        .map((e) => [e.eleve_id, e.observations]),
    )
    cahier.value = seance.value?.cahier
      ? {
          titre_chapitre: seance.value.cahier.titre_chapitre ?? '',
          contenu: seance.value.cahier.contenu ?? '',
          travail_a_faire: seance.value.cahier.travail_a_faire ?? '',
        }
      : { titre_chapitre: '', contenu: '', travail_a_faire: '' }
  } catch (e) {
    seance.value = null
    toastErreur(e.message)
  } finally {
    chargement.value = false
  }
}

async function enregistrerAppel () {
  if (!coursId.value) return
  enregistrement.value = true
  try {
    const reponse = await api.post('/espace-prof/appels', {
      classe_matiere_id: Number(coursId.value),
      date: dateCours.value,
      rattrapage: rattrapage.value,
      eleves: eleves.value.map((e) => ({
        eleve_id: e.eleve_id,
        present: e.present,
        observations: e.present ? null : (e.observations || null),
      })),
    })
    const data = reponse.data ?? {}
    toastSucces(`Appel enregistré : ${data.presents} présent(s), ${data.absents} absent(s).`)
    await chargerSeance()
  } catch (e) {
    toastErreur(e.message)
  } finally {
    enregistrement.value = false
  }
}

async function enregistrerCahier () {
  if (!coursId.value) return
  if (!cahier.value.titre_chapitre.trim() || !cahier.value.contenu.trim()) {
    toastErreur('Le titre du chapitre et le déroulement de la séance sont obligatoires.')
    return
  }
  enregistrement.value = true
  try {
    await api.post('/espace-prof/cahier', {
      classe_matiere_id: Number(coursId.value),
      date: dateCours.value,
      rattrapage: rattrapage.value,
      titre_chapitre: cahier.value.titre_chapitre,
      contenu: cahier.value.contenu,
      travail_a_faire: cahier.value.travail_a_faire || null,
    })
    toastSucces('Cahier de textes enregistré.')
    await chargerSeance()
  } catch (e) {
    toastErreur(e.message)
  } finally {
    enregistrement.value = false
  }
}

function marquerTousPresents () {
  seance.value = {
    ...seance.value,
    eleves: (seance.value?.eleves ?? []).map((e) => ({ ...e, present: true, observations: '' })),
  }
  observations.value = {}
}

function reporter (date) {
  dateCours.value = date
}

watch([coursId, dateCours], async () => {
  rattrapage.value = false
  await chargerSeance()
})

onMounted(async () => {
  await chargerCours()
  await chargerSeance()
})
</script>

<template>
  <div class="space-y-6">
    <!-- En-tête -->
    <div class="flex items-center gap-3">
      <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-emerald-500 to-teal-600 text-white flex items-center justify-center shadow-lg shadow-emerald-600/25">
        <ListChecks class="w-6 h-6" />
      </div>
      <div>
        <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-slate-900 dark:text-white">Appel &amp; Cahier de textes</h1>
        <p class="text-slate-500 dark:text-slate-400 mt-0.5 text-sm font-medium">Faites l'appel et signez le contenu de chaque séance.</p>
      </div>
    </div>

    <!-- Sélecteurs de séance -->
    <div class="rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm p-6 grid grid-cols-1 sm:grid-cols-3 gap-4">
      <div class="space-y-1.5">
        <label for="cours-select" class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Cours</label>
        <select
          id="cours-select"
          v-model="coursId"
          class="block w-full rounded-xl px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-sm text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500"
        >
          <option v-if="cours.length === 0" value="">Aucun cours affecté</option>
          <option v-for="c in cours" :key="c.classe_matiere_id" :value="String(c.classe_matiere_id)">
            {{ c.classe }} — {{ c.matiere }}
          </option>
        </select>
      </div>

      <div class="space-y-1.5">
        <label for="date-cours" class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Date du cours</label>
        <div class="flex gap-2">
          <input
            id="date-cours"
            v-model="dateCours"
            type="date"
            class="block w-full rounded-xl px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-sm text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 dark:[color-scheme:dark]"
          >
          <button
            type="button"
            @click="dateCours = dateDuJour()"
            class="shrink-0 rounded-xl px-3 py-2.5 text-xs font-bold bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700 transition-colors"
          >
            Aujourd'hui
          </button>
        </div>
      </div>

      <div class="space-y-1.5">
          <span class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Séance</span>
          <div class="flex items-center gap-3 h-[42px]">
            <label
              v-if="etatJour?.autorise_rattrapage"
              class="inline-flex items-center gap-2 text-sm font-semibold text-amber-700 dark:text-amber-300 cursor-pointer whitespace-nowrap"
            >
              <input v-model="rattrapage" type="checkbox" class="w-4 h-4 rounded accent-amber-500">
              Séance de rattrapage
            </label>
            <span v-else-if="coursChoisi" class="text-sm font-bold text-slate-700 dark:text-slate-200 truncate">{{ coursChoisi.classe }} · {{ coursChoisi.matiere }}</span>
            <span v-else class="text-sm text-slate-400">—</span>
          </div>
        </div>
    </div>

    <AlerteJourNonOuvre :date="dateCours" @report="reporter" @jour="etatJour = $event" />

    <!-- Onglets -->
    <div class="flex items-center gap-2 bg-slate-100 dark:bg-slate-900 p-1 rounded-xl w-fit border border-slate-200 dark:border-slate-800">
      <button
        type="button"
        @click="onglet = 'appel'"
        class="px-5 py-2 text-sm font-semibold rounded-lg transition-all flex items-center gap-2"
        :class="onglet === 'appel' ? 'bg-white text-slate-900 shadow-sm dark:bg-slate-800 dark:text-white' : 'text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200'"
      >
        <ListChecks class="w-4 h-4" /> Faire l'appel
      </button>
      <button
        type="button"
        @click="onglet = 'cahier'"
        class="px-5 py-2 text-sm font-semibold rounded-lg transition-all flex items-center gap-2"
        :class="onglet === 'cahier' ? 'bg-white text-slate-900 shadow-sm dark:bg-slate-800 dark:text-white' : 'text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200'"
      >
        <BookOpen class="w-4 h-4" /> Cahier de textes
      </button>
    </div>

    <!-- ===== ONGLET APPEL ===== -->
    <div v-if="onglet === 'appel'" class="grid grid-cols-1 lg:grid-cols-3 gap-6">
      <div class="lg:col-span-2 rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm overflow-hidden">
        <div class="p-4 border-b border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-800/60 flex items-center justify-between gap-3">
          <h2 class="font-extrabold text-slate-800 dark:text-slate-200 flex items-center gap-2">
            <Users class="w-4 h-4 text-emerald-600 dark:text-emerald-400" /> Liste des élèves
          </h2>
          <button
            type="button"
            @click="marquerTousPresents"
            :disabled="eleves.length === 0"
            class="text-xs font-semibold text-emerald-600 dark:text-emerald-400 hover:text-emerald-700 dark:hover:text-emerald-300 px-3 py-1.5 bg-emerald-50 dark:bg-emerald-500/10 rounded-lg disabled:opacity-40"
          >
            Tous présents
          </button>
        </div>

        <div v-if="chargement" class="p-10 flex items-center justify-center gap-2 text-sm font-semibold text-slate-400">
          <Loader2 class="w-4 h-4 animate-spin" /> Chargement de la séance…
        </div>

        <div v-else-if="eleves.length === 0" class="p-10 text-center text-sm text-slate-400 dark:text-slate-500">
          Aucun élève inscrit dans cette classe.
        </div>

        <div v-else class="divide-y divide-slate-100 dark:divide-slate-800">
          <div v-for="eleve in eleves" :key="eleve.eleve_id" class="p-4 flex flex-col sm:flex-row sm:items-center gap-3 sm:justify-between">
            <div class="min-w-0">
              <div class="font-bold text-slate-900 dark:text-white">{{ eleve.nom }} {{ eleve.prenoms }}</div>
              <div class="text-xs text-slate-400 dark:text-slate-500">{{ eleve.matricule }}</div>
              <input
                v-if="!eleve.present"
                v-model="eleve.observations"
                type="text"
                maxlength="2000"
                placeholder="Motif de l'absence (facultatif)"
                class="mt-2 w-full sm:w-72 rounded-lg px-3 py-1.5 text-xs bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 outline-none focus:ring-2 focus:ring-red-500/20"
              >
            </div>
            <div class="flex items-center gap-2 bg-slate-100 dark:bg-slate-800 rounded-xl p-1 shrink-0 self-start sm:self-auto">
              <button
                type="button"
                @click="eleve.present = true; eleve.observations = ''"
                class="px-4 py-1.5 rounded-lg text-sm font-bold transition-all"
                :class="eleve.present ? 'bg-emerald-500 text-white shadow-sm' : 'text-slate-500 dark:text-slate-400 hover:text-slate-700 dark:hover:text-slate-200'"
              >
                Présent
              </button>
              <button
                type="button"
                @click="eleve.present = false"
                class="px-4 py-1.5 rounded-lg text-sm font-bold transition-all"
                :class="!eleve.present ? 'bg-red-500 text-white shadow-sm' : 'text-slate-500 dark:text-slate-400 hover:text-slate-700 dark:hover:text-slate-200'"
              >
                Absent
              </button>
            </div>
          </div>
        </div>

        <div class="p-4 bg-slate-50 dark:bg-slate-800/60 border-t border-slate-200 dark:border-slate-800 flex justify-end">
          <button
            type="button"
            @click="enregistrerAppel"
            :disabled="enregistrement || chargement || eleves.length === 0"
            class="inline-flex items-center gap-2 bg-slate-900 dark:bg-slate-800 hover:bg-slate-800 dark:hover:bg-slate-700 text-white px-6 py-2.5 rounded-xl font-bold text-sm transition-all disabled:opacity-50"
          >
            <Loader2 v-if="enregistrement" class="w-4 h-4 animate-spin" />
            <Save v-else class="w-4 h-4" /> Enregistrer l'appel
          </button>
        </div>
      </div>

      <div class="rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm p-6 text-center">
        <div class="text-sm font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-4">Statistiques d'appel</div>
        <div class="flex items-center justify-center gap-8">
          <div>
            <div class="text-3xl font-black text-emerald-600 dark:text-emerald-400">{{ statsAppel.presents }}</div>
            <div class="text-xs font-semibold text-slate-500 dark:text-slate-400 mt-1">Présents</div>
          </div>
          <div class="w-px h-12 bg-slate-200 dark:bg-slate-700" />
          <div>
            <div class="text-3xl font-black" :class="statsAppel.absents > 0 ? 'text-red-500' : 'text-slate-300 dark:text-slate-600'">{{ statsAppel.absents }}</div>
            <div class="text-xs font-semibold text-slate-500 dark:text-slate-400 mt-1">Absents</div>
          </div>
        </div>
      </div>
    </div>

    <!-- ===== ONGLET CAHIER DE TEXTES ===== -->
    <div v-else class="rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm overflow-hidden">
      <div class="p-4 border-b border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-800/60 flex items-center justify-between gap-3">
        <h2 class="font-extrabold text-slate-800 dark:text-slate-200 flex items-center gap-2">
          <BookOpen class="w-4 h-4 text-blue-600 dark:text-blue-400" /> Contenu de la séance
        </h2>
        <span v-if="seance?.cahier" class="inline-flex items-center gap-1.5 text-xs font-bold text-emerald-600 dark:text-emerald-400">
          <CheckCircle2 class="w-3.5 h-3.5" /> Déjà signé
        </span>
      </div>

      <div class="p-6 space-y-6">
        <div class="space-y-2">
          <label for="cahier-titre" class="block text-sm font-semibold text-slate-700 dark:text-slate-300">Titre / Chapitre abordé</label>
          <input
            id="cahier-titre"
            v-model="cahier.titre_chapitre"
            type="text"
            maxlength="255"
            placeholder="Ex : Chapitre 2 — Les équations"
            class="w-full rounded-xl px-4 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-sm outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 text-slate-900 dark:text-white font-medium"
          >
        </div>

        <div class="space-y-2">
          <label for="cahier-contenu" class="block text-sm font-semibold text-slate-700 dark:text-slate-300">Déroulement du cours</label>
          <textarea
            id="cahier-contenu"
            v-model="cahier.contenu"
            rows="6"
            maxlength="20000"
            placeholder="Résumé de ce qui a été fait en classe…"
            class="w-full rounded-xl px-4 py-3 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-sm outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 text-slate-700 dark:text-slate-200 leading-relaxed"
          />
        </div>

        <div class="space-y-2">
          <label for="cahier-devoirs" class="block text-sm font-semibold text-amber-700 dark:text-amber-400 flex items-center gap-2">
            <Clock class="w-4 h-4" /> Travail à faire
          </label>
          <textarea
            id="cahier-devoirs"
            v-model="cahier.travail_a_faire"
            rows="2"
            maxlength="20000"
            placeholder="Exercices à préparer pour le prochain cours…"
            class="w-full rounded-xl px-4 py-3 bg-amber-50/50 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/25 text-sm outline-none focus:ring-2 focus:ring-amber-500/20 text-slate-700 dark:text-slate-200"
          />
        </div>
      </div>

      <div class="p-5 bg-slate-50 dark:bg-slate-800/60 border-t border-slate-200 dark:border-slate-800 flex justify-end">
        <button
          type="button"
          @click="enregistrerCahier"
          :disabled="enregistrement || !coursId"
          class="inline-flex items-center gap-2 bg-blue-600 hover:bg-blue-700 text-white px-8 py-2.5 rounded-xl font-bold text-sm transition-all disabled:opacity-50 shadow-sm"
        >
          <Loader2 v-if="enregistrement" class="w-4 h-4 animate-spin" />
          <CheckCircle2 v-else class="w-4 h-4" /> Signer le cahier
        </button>
      </div>
    </div>

    <p class="flex items-center gap-2 text-xs text-slate-400 dark:text-slate-500">
      <CalendarClock class="w-3.5 h-3.5" />
      Les dates hors jour de cours sont refusées par le serveur avec le motif officiel du calendrier.
    </p>
  </div>
</template>