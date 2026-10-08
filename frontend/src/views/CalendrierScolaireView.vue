<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { motion } from 'motion-v'
import { api } from '../services/api.js'
import { useAuth } from '../stores/auth.js'
import { toastSucces, toastErreur } from '../stores/toasts.js'
import UiModal from '../components/ui/UiModal.vue'
import {
  CalendarDays, Flag, PartyPopper, Umbrella, Loader2, RefreshCw, CheckCircle2, AlertTriangle, Info, Plus, Pencil, Trash2,
} from '@lucide/vue'

/**
 * Calendrier scolaire officiel : année active, trimestres, jours fériés et
 * périodes non-cours. Toutes les données proviennent de
 * `GET /calendrier-scolaire` ; le frontend n'invente aucun volume de jours de
 * cours (l'endpoint ne l'expose pas) ni aucune date.
 *
 * La direction (super_admin, directeur, censeur) peut créer, modifier et
 * supprimer jours fériés, périodes non-cours et trimestres.
 */

const { state } = useAuth()
const estDirection = computed(() => ['super_admin', 'directeur', 'censeur'].includes(state.user?.role))

const annee = ref(null)
const regles = ref(null)
const trimestres = ref([])
const joursFeries = ref([])
const periodesNonCours = ref([])
const options = ref({ categories_jour_ferie: [], types_periode: [] })
const jour = ref(null)
const prochainJourOuvre = ref('')
const dateDemandee = ref('')
const chargement = ref(false)

const joursSemaine = ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche']

function formatDate (iso) {
  if (!iso) return '—'
  const date = new Date(`${iso}T00:00:00`)
  if (Number.isNaN(date.getTime())) return iso
  return date.toLocaleDateString('fr-FR', { day: '2-digit', month: '2-digit', year: 'numeric' })
}

function formatJourLong (iso) {
  if (!iso) return '—'
  const date = new Date(`${iso}T00:00:00`)
  if (Number.isNaN(date.getTime())) return iso
  return date.toLocaleDateString('fr-FR', { weekday: 'long', day: '2-digit', month: 'long', year: 'numeric' })
}

const joursOuvresLibelles = computed(() => {
  const ids = regles.value?.jours_ouvres ?? []
  return ids.map((id) => joursSemaine[id - 1]).filter(Boolean)
})

const jourEstCours = computed(() => jour.value?.jour_cours === true)

async function charger () {
  chargement.value = true
  try {
    const suffixe = dateDemandee.value ? `?date=${dateDemandee.value}` : ''
    const reponse = await api.get(`/calendrier-scolaire${suffixe}`)
    const data = reponse.data ?? {}
    annee.value = data.annee ?? null
    regles.value = data.regles ?? null
    trimestres.value = data.trimestres ?? []
    joursFeries.value = data.jours_feries ?? []
    periodesNonCours.value = data.periodes_non_cours ?? []
    options.value = data.options ?? { categories_jour_ferie: [], types_periode: [] }
    jour.value = data.jour ?? null
    prochainJourOuvre.value = data.prochain_jour_ouvre ?? ''
    dateDemandee.value = data.jour?.date ?? ''
  } catch (e) {
    toastErreur(e.message)
  } finally {
    chargement.value = false
  }
}

// ---- Jours fériés ----
const jourFerieOuvert = ref(false)
const jourFerieEnEdition = ref(null)
const jourFerieForm = reactive({ date: '', libelle: '', categorie: '', chome: true, annee_scolaire_id: null })

function ouvrirCreationJourFerie () {
  jourFerieEnEdition.value = null
  jourFerieForm.date = ''
  jourFerieForm.libelle = ''
  jourFerieForm.categorie = options.value.categories_jour_ferie[0]?.value ?? ''
  jourFerieForm.chome = true
  jourFerieForm.annee_scolaire_id = annee.value?.id ?? null
  jourFerieOuvert.value = true
}

function ouvrirEditionJourFerie (f) {
  jourFerieEnEdition.value = f
  jourFerieForm.date = f.date ?? ''
  jourFerieForm.libelle = f.libelle ?? ''
  jourFerieForm.categorie = f.categorie ?? ''
  jourFerieForm.chome = f.chome !== false
  jourFerieForm.annee_scolaire_id = f.annee_scolaire_id ?? annee.value?.id ?? null
  jourFerieOuvert.value = true
}

async function enregistrerJourFerie () {
  enCours.value = true
  try {
    const corps = {
      date: jourFerieForm.date,
      libelle: jourFerieForm.libelle,
      categorie: jourFerieForm.categorie,
      chome: jourFerieForm.chome,
      annee_scolaire_id: jourFerieForm.annee_scolaire_id,
    }
    if (jourFerieEnEdition.value) {
      await api.put(`/calendrier-scolaire/jours-feries/${jourFerieEnEdition.value.id}`, corps)
      toastSucces('Jour férié modifié.')
    } else {
      await api.post('/calendrier-scolaire/jours-feries', corps)
      toastSucces('Jour férié ajouté.')
    }
    jourFerieOuvert.value = false
    await charger()
  } catch (e) {
    toastErreur(e.message)
  } finally {
    enCours.value = false
  }
}

// ---- Périodes non-cours ----
const periodeOuvert = ref(false)
const periodeEnEdition = ref(null)
const periodeForm = reactive({ libelle: '', type: '', date_debut: '', date_fin: '', jours_ouvres_inclus: false, annee_scolaire_id: null })

function ouvrirCreationPeriode () {
  periodeEnEdition.value = null
  periodeForm.libelle = ''
  periodeForm.type = options.value.types_periode[0]?.value ?? ''
  periodeForm.date_debut = ''
  periodeForm.date_fin = ''
  periodeForm.jours_ouvres_inclus = false
  periodeForm.annee_scolaire_id = annee.value?.id ?? null
  periodeOuvert.value = true
}

function ouvrirEditionPeriode (p) {
  periodeEnEdition.value = p
  periodeForm.libelle = p.libelle ?? ''
  periodeForm.type = p.type ?? ''
  periodeForm.date_debut = p.debut ?? ''
  periodeForm.date_fin = p.fin ?? ''
  periodeForm.jours_ouvres_inclus = p.jours_ouvres_inclus === true
  periodeForm.annee_scolaire_id = p.annee_scolaire_id ?? annee.value?.id ?? null
  periodeOuvert.value = true
}

async function enregistrerPeriode () {
  enCours.value = true
  try {
    const corps = {
      libelle: periodeForm.libelle,
      type: periodeForm.type,
      date_debut: periodeForm.date_debut,
      date_fin: periodeForm.date_fin,
      jours_ouvres_inclus: periodeForm.jours_ouvres_inclus,
      annee_scolaire_id: periodeForm.annee_scolaire_id,
    }
    if (periodeEnEdition.value) {
      await api.put(`/calendrier-scolaire/periodes-non-cours/${periodeEnEdition.value.id}`, corps)
      toastSucces('Période non-cours modifiée.')
    } else {
      await api.post('/calendrier-scolaire/periodes-non-cours', corps)
      toastSucces('Période non-cours ajoutée.')
    }
    periodeOuvert.value = false
    await charger()
  } catch (e) {
    toastErreur(e.message)
  } finally {
    enCours.value = false
  }
}

// ---- Trimestres ----
const trimestreOuvert = ref(false)
const trimestreEnEdition = ref(null)
const trimestreForm = reactive({ numero: 1, date_debut: '', date_fin: '', actif: false, annee_scolaire_id: null })

function ouvrirCreationTrimestre () {
  trimestreEnEdition.value = null
  trimestreForm.numero = 1
  trimestreForm.date_debut = ''
  trimestreForm.date_fin = ''
  trimestreForm.actif = false
  trimestreForm.annee_scolaire_id = annee.value?.id ?? null
  trimestreOuvert.value = true
}

function ouvrirEditionTrimestre (t) {
  trimestreEnEdition.value = t
  trimestreForm.numero = t.numero
  trimestreForm.date_debut = t.debut ?? ''
  trimestreForm.date_fin = t.fin ?? ''
  trimestreForm.actif = t.actif === true
  trimestreForm.annee_scolaire_id = t.annee_scolaire_id ?? annee.value?.id ?? null
  trimestreOuvert.value = true
}

async function enregistrerTrimestre () {
  enCours.value = true
  try {
    const corps = {
      numero: trimestreForm.numero,
      date_debut: trimestreForm.date_debut,
      date_fin: trimestreForm.date_fin,
      actif: trimestreForm.actif,
      annee_scolaire_id: trimestreForm.annee_scolaire_id,
    }
    if (trimestreEnEdition.value) {
      await api.put(`/trimestres/${trimestreEnEdition.value.id}`, corps)
      toastSucces('Trimestre modifié.')
    } else {
      await api.post('/trimestres', corps)
      toastSucces('Trimestre ajouté.')
    }
    trimestreOuvert.value = false
    await charger()
  } catch (e) {
    toastErreur(e.message)
  } finally {
    enCours.value = false
  }
}

// ---- Suppression ----
const suppressionOuvert = ref(false)
const cibleSuppression = ref(null)
const enSuppression = ref(false)
const enCours = ref(false)

function demanderSuppression (url, label) {
  cibleSuppression.value = { url, label }
  suppressionOuvert.value = true
}

async function confirmerSuppression () {
  enSuppression.value = true
  try {
    await api.delete(cibleSuppression.value.url)
    toastSucces('Suppression effectuée.')
    suppressionOuvert.value = false
    cibleSuppression.value = null
    await charger()
  } catch (e) {
    toastErreur(e.message)
  } finally {
    enSuppression.value = false
  }
}

watch(dateDemandee, charger)

onMounted(charger)
</script>

<template>
  <div class="space-y-6">
    <!-- En-tête -->
    <div class="flex items-center gap-3">
      <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-emerald-500 to-teal-600 text-white flex items-center justify-center shadow-lg shadow-emerald-600/25">
        <CalendarDays class="w-6 h-6" />
      </div>
      <div>
        <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-slate-900 dark:text-white">Calendrier scolaire</h1>
        <p class="text-slate-500 dark:text-slate-400 mt-0.5 text-sm font-medium">
          Année active, trimestres, jours fériés et périodes non-cours — source officielle de toutes les saisies.
        </p>
      </div>
    </div>

    <!-- Sélecteur de date -->
    <div class="rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm p-6 flex flex-col sm:flex-row sm:items-end gap-4 justify-between">
      <div class="space-y-1.5">
        <label for="calendrier-date" class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Date à vérifier</label>
        <input
          id="calendrier-date"
          v-model="dateDemandee"
          type="date"
          class="block rounded-xl px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-sm text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 dark:[color-scheme:dark]"
        >
      </div>

      <button
        type="button"
        @click="dateDemandee = ''"
        :disabled="chargement"
        class="inline-flex items-center justify-center gap-2 rounded-xl px-4 py-2.5 text-sm font-semibold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 hover:bg-slate-200 dark:hover:bg-slate-700 transition-colors disabled:opacity-50"
      >
        <RefreshCw class="w-4 h-4" :class="chargement ? 'animate-spin' : ''" /> Revenir à aujourd'hui
      </button>
    </div>

    <!-- État du jour + année -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
      <motion.div
        v-if="jour"
        class="lg:col-span-2 rounded-3xl border bg-white dark:bg-slate-900 shadow-sm p-6"
        :class="jourEstCours
          ? 'border-emerald-200/80 dark:border-emerald-500/30'
          : 'border-amber-300/70 dark:border-amber-500/30'"
        :initial="{ opacity: 0, y: 16 }"
        :animate="{ opacity: 1, y: 0 }"
        :transition="{ type: 'spring', stiffness: 130, damping: 20 }"
      >
        <div class="flex items-start gap-4">
          <div
            class="w-12 h-12 rounded-2xl flex items-center justify-center shrink-0"
            :class="jourEstCours
              ? 'bg-emerald-100 dark:bg-emerald-500/15 text-emerald-600 dark:text-emerald-400'
              : 'bg-amber-100 dark:bg-amber-500/15 text-amber-600 dark:text-amber-400'"
          >
            <CheckCircle2 v-if="jourEstCours" class="w-6 h-6" />
            <AlertTriangle v-else class="w-6 h-6" />
          </div>
          <div class="min-w-0">
            <div class="text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">{{ formatJourLong(jour.date) }}</div>
            <h2 class="text-xl font-extrabold tracking-tight text-slate-900 dark:text-white mt-1">
              {{ jourEstCours ? 'Jour de cours officiel' : (jour.motif_refus ?? 'Journée non ouvrée') }}
            </h2>
            <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">
              <template v-if="jourEstCours">
                Les saisies d'appel, de notes et de créneaux sont autorisées.
              </template>
              <template v-else-if="jour.autorise_rattrapage">
                Journée non ouvrée mais rattrapable : une saisie reste possible si elle est déclarée « séance de rattrapage ».
              </template>
              <template v-else>
                Aucune saisie n'est possible ce jour-là, même en séance de rattrapage.
              </template>
            </p>
            <p v-if="prochainJourOuvre" class="text-sm font-semibold text-slate-700 dark:text-slate-200 mt-2">
              Prochain jour ouvré : {{ formatJourLong(prochainJourOuvre) }}
            </p>
          </div>
        </div>
      </motion.div>

      <div v-if="annee" class="rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm p-6">
        <div class="flex items-center gap-2 text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">
          <Info class="w-4 h-4" /> Année scolaire
        </div>
        <div class="text-2xl font-extrabold text-slate-900 dark:text-white mt-2">{{ annee.libelle }}</div>
        <div class="text-sm text-slate-500 dark:text-slate-400 mt-1">{{ formatDate(annee.debut) }} → {{ formatDate(annee.fin) }}</div>
        <div class="mt-3 inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-bold"
          :class="annee.actif
            ? 'bg-emerald-100/80 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border-emerald-200/70 dark:border-emerald-500/20'
            : 'bg-slate-100/80 dark:bg-slate-800/80 text-slate-600 dark:text-slate-300 border-slate-200/70 dark:border-slate-700'">
          {{ annee.actif ? 'Année active' : 'Année non active' }}
        </div>
        <div v-if="regles" class="mt-4 pt-4 border-t border-slate-100 dark:border-slate-800 text-xs text-slate-500 dark:text-slate-400 space-y-1">
          <div>Jours ouvrés : <span class="font-bold text-slate-700 dark:text-slate-200 capitalize">{{ joursOuvresLibelles.join(', ') }}</span></div>
          <div v-if="regles.samedi_rattrapage_autorise">Samedi autorisé en séance de rattrapage.</div>
        </div>
      </div>
    </div>

    <!-- Trimestres -->
    <div class="space-y-3">
      <div class="flex items-center justify-between gap-3">
        <h2 class="text-sm font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400 flex items-center gap-2">
          <Flag class="w-4 h-4" /> Trimestres
        </h2>
        <button
          v-if="estDirection && annee"
          type="button"
          @click="ouvrirCreationTrimestre"
          class="inline-flex items-center gap-1.5 rounded-xl px-3 py-1.5 text-xs font-bold bg-emerald-600 hover:bg-emerald-700 text-white shadow-sm transition-colors"
        >
          <Plus class="w-3.5 h-3.5" /> Ajouter
        </button>
      </div>
      <div class="grid grid-cols-1 sm:grid-cols-3 gap-6">
        <div
          v-for="t in trimestres"
          :key="t.id"
          class="rounded-3xl border bg-white dark:bg-slate-900 shadow-sm p-6"
          :class="t.actif ? 'border-emerald-300/70 dark:border-emerald-500/40' : 'border-slate-200/80 dark:border-slate-800'"
        >
          <div class="flex items-center justify-between gap-2">
            <div class="text-lg font-extrabold text-slate-900 dark:text-white">{{ t.libelle }}</div>
            <div class="flex items-center gap-1">
              <span
                v-if="t.actif"
                class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-bold bg-emerald-100/80 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border-emerald-200/70 dark:border-emerald-500/20"
              >
                En cours
              </span>
              <template v-if="estDirection">
                <button type="button" @click="ouvrirEditionTrimestre(t)" class="p-1.5 rounded-lg text-blue-600 dark:text-blue-400 hover:bg-blue-50 dark:hover:bg-blue-500/10 transition-colors" title="Modifier le trimestre">
                  <Pencil class="w-3.5 h-3.5" />
                </button>
                <button type="button" @click="demanderSuppression(`/trimestres/${t.id}`, t.libelle)" class="p-1.5 rounded-lg text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-500/10 transition-colors" title="Supprimer le trimestre">
                  <Trash2 class="w-3.5 h-3.5" />
                </button>
              </template>
            </div>
          </div>
          <div class="text-sm text-slate-500 dark:text-slate-400 mt-2">{{ formatDate(t.debut) }} → {{ formatDate(t.fin) }}</div>
        </div>
      </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
      <!-- Jours fériés -->
      <div class="rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm overflow-hidden">
        <div class="p-5 border-b border-slate-100 dark:border-slate-800 flex items-center gap-2">
          <PartyPopper class="w-5 h-5 text-rose-500" />
          <h2 class="font-extrabold text-slate-800 dark:text-slate-200">Jours fériés</h2>
          <span class="text-xs font-bold text-slate-400 dark:text-slate-500">{{ joursFeries.length }}</span>
          <button
            v-if="estDirection"
            type="button"
            @click="ouvrirCreationJourFerie"
            class="ml-auto inline-flex items-center gap-1 rounded-lg px-2.5 py-1 text-xs font-bold bg-rose-600 hover:bg-rose-700 text-white transition-colors"
          >
            <Plus class="w-3.5 h-3.5" /> Ajouter
          </button>
        </div>
        <div v-if="joursFeries.length === 0" class="p-6 text-sm text-slate-400 dark:text-slate-500">Aucun jour férié enregistré.</div>
        <ul v-else class="divide-y divide-slate-100 dark:divide-slate-800 max-h-96 overflow-y-auto">
          <li v-for="f in joursFeries" :key="f.id" class="px-5 py-3 flex items-center gap-3">
            <span class="text-sm font-bold text-slate-900 dark:text-white tabular-nums w-24 shrink-0">{{ formatDate(f.date) }}</span>
            <span class="text-sm text-slate-700 dark:text-slate-200 flex-1 min-w-0">{{ f.libelle }}</span>
            <span
              class="shrink-0 text-[11px] font-bold rounded-full border px-2 py-0.5"
              :class="f.chome
                ? 'bg-rose-100/80 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300 border-rose-200/70 dark:border-rose-500/20'
                : 'bg-slate-100/80 dark:bg-slate-800/80 text-slate-600 dark:text-slate-300 border-slate-200/70 dark:border-slate-700'"
            >
              {{ f.chome ? 'Chômé' : (f.categorie_libelle ?? 'Non chômé') }}
            </span>
            <template v-if="estDirection">
              <button type="button" @click="ouvrirEditionJourFerie(f)" class="p-1.5 rounded-lg text-blue-600 dark:text-blue-400 hover:bg-blue-50 dark:hover:bg-blue-500/10 transition-colors" title="Modifier">
                <Pencil class="w-3.5 h-3.5" />
              </button>
              <button type="button" @click="demanderSuppression(`/calendrier-scolaire/jours-feries/${f.id}`, f.libelle)" class="p-1.5 rounded-lg text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-500/10 transition-colors" title="Supprimer">
                <Trash2 class="w-3.5 h-3.5" />
              </button>
            </template>
          </li>
        </ul>
      </div>

      <!-- Périodes non-cours -->
      <div class="rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm overflow-hidden">
        <div class="p-5 border-b border-slate-100 dark:border-slate-800 flex items-center gap-2">
          <Umbrella class="w-5 h-5 text-amber-500" />
          <h2 class="font-extrabold text-slate-800 dark:text-slate-200">Périodes non-cours</h2>
          <span class="text-xs font-bold text-slate-400 dark:text-slate-500">{{ periodesNonCours.length }}</span>
          <button
            v-if="estDirection && annee"
            type="button"
            @click="ouvrirCreationPeriode"
            class="ml-auto inline-flex items-center gap-1 rounded-lg px-2.5 py-1 text-xs font-bold bg-amber-600 hover:bg-amber-700 text-white transition-colors"
          >
            <Plus class="w-3.5 h-3.5" /> Ajouter
          </button>
        </div>
        <div v-if="periodesNonCours.length === 0" class="p-6 text-sm text-slate-400 dark:text-slate-500">Aucune période non-cours enregistrée.</div>
        <ul v-else class="divide-y divide-slate-100 dark:divide-slate-800 max-h-96 overflow-y-auto">
          <li v-for="p in periodesNonCours" :key="p.id" class="px-5 py-3">
            <div class="flex items-center gap-3">
              <span class="text-sm font-bold text-slate-900 dark:text-white flex-1 min-w-0">{{ p.libelle }}</span>
              <span
                class="shrink-0 text-[11px] font-bold rounded-full border px-2 py-0.5 bg-amber-100/80 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 border-amber-200/70 dark:border-amber-500/20"
              >
                {{ p.type_libelle ?? p.type }}
              </span>
              <template v-if="estDirection">
                <button type="button" @click="ouvrirEditionPeriode(p)" class="p-1.5 rounded-lg text-blue-600 dark:text-blue-400 hover:bg-blue-50 dark:hover:bg-blue-500/10 transition-colors" title="Modifier">
                  <Pencil class="w-3.5 h-3.5" />
                </button>
                <button type="button" @click="demanderSuppression(`/calendrier-scolaire/periodes-non-cours/${p.id}`, p.libelle)" class="p-1.5 rounded-lg text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-500/10 transition-colors" title="Supprimer">
                  <Trash2 class="w-3.5 h-3.5" />
                </button>
              </template>
            </div>
            <div class="text-xs text-slate-500 dark:text-slate-400 mt-1 tabular-nums">
              {{ formatDate(p.debut) }} → {{ formatDate(p.fin) }}
              <span v-if="p.jours_ouvres_inclus"> · jours ouvres décomptés</span>
            </div>
          </li>
        </ul>
      </div>
    </div>

    <div v-if="chargement" class="flex items-center justify-center gap-2 py-6 text-sm font-semibold text-slate-400">
      <Loader2 class="w-4 h-4 animate-spin" /> Chargement du calendrier…
    </div>

    <!-- Modale Jour férié -->
    <UiModal
      :ouvert="jourFerieOuvert"
      @fermer="jourFerieOuvert = false"
      :titre="jourFerieEnEdition ? 'Modifier le jour férié' : 'Nouveau jour férié'"
      sous-titre="Chaque date ne peut être enregistrée qu'une seule fois"
    >
      <form class="space-y-4" @submit.prevent="enregistrerJourFerie">
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Libellé</label>
          <input v-model="jourFerieForm.libelle" required maxlength="150" placeholder="Ex : Fête du Travail"
            class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all placeholder-slate-400 dark:placeholder-slate-500">
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div class="space-y-1.5">
            <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Date</label>
            <input v-model="jourFerieForm.date" type="date" required
              class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all dark:[color-scheme:dark]">
          </div>
          <div class="space-y-1.5">
            <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Catégorie</label>
            <select v-model="jourFerieForm.categorie" required
              class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none transition-all">
              <option v-for="c in options.categories_jour_ferie" :key="c.value" :value="c.value">{{ c.label }}</option>
            </select>
          </div>
        </div>
        <label class="flex items-center gap-2 text-sm font-semibold text-slate-700 dark:text-slate-200">
          <input v-model="jourFerieForm.chome" type="checkbox" class="rounded border-slate-300 dark:border-slate-600 text-emerald-600 focus:ring-emerald-500/30">
          Journée chômée (aucun cours)
        </label>
        <div class="flex flex-col-reverse sm:flex-row items-center justify-end gap-3 pt-4 border-t border-slate-100 dark:border-slate-800">
          <button type="button" @click="jourFerieOuvert = false"
            class="w-full sm:w-auto px-5 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white transition-colors">Annuler</button>
          <button type="submit" :disabled="enCours"
            class="w-full sm:w-auto rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 text-white px-7 py-2.5 text-sm font-bold disabled:opacity-60 shadow-lg shadow-emerald-600/25 transition-all">
            {{ enCours ? 'Enregistrement…' : (jourFerieEnEdition ? 'Enregistrer' : 'Ajouter') }}
          </button>
        </div>
      </form>
    </UiModal>

    <!-- Modale Période non-cours -->
    <UiModal
      :ouvert="periodeOuvert"
      @fermer="periodeOuvert = false"
      :titre="periodeEnEdition ? 'Modifier la période' : 'Nouvelle période non-cours'"
      sous-titre="Les dates de début et de fin sont incluses"
    >
      <form class="space-y-4" @submit.prevent="enregistrerPeriode">
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Libellé</label>
          <input v-model="periodeForm.libelle" required maxlength="150" placeholder="Ex : Congés de fin du 1er trimestre"
            class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all placeholder-slate-400 dark:placeholder-slate-500">
        </div>
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Type</label>
          <select v-model="periodeForm.type" required
            class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none transition-all">
            <option v-for="t in options.types_periode" :key="t.value" :value="t.value">{{ t.label }}</option>
          </select>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div class="space-y-1.5">
            <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Début</label>
            <input v-model="periodeForm.date_debut" type="date" required
              class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all dark:[color-scheme:dark]">
          </div>
          <div class="space-y-1.5">
            <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Fin</label>
            <input v-model="periodeForm.date_fin" type="date" required
              class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all dark:[color-scheme:dark]">
          </div>
        </div>
        <label class="flex items-center gap-2 text-sm font-semibold text-slate-700 dark:text-slate-200">
          <input v-model="periodeForm.jours_ouvres_inclus" type="checkbox" class="rounded border-slate-300 dark:border-slate-600 text-emerald-600 focus:ring-emerald-500/30">
          Les jours ouvrés de la période sont décomptés
        </label>
        <div class="flex flex-col-reverse sm:flex-row items-center justify-end gap-3 pt-4 border-t border-slate-100 dark:border-slate-800">
          <button type="button" @click="periodeOuvert = false"
            class="w-full sm:w-auto px-5 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white transition-colors">Annuler</button>
          <button type="submit" :disabled="enCours"
            class="w-full sm:w-auto rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 text-white px-7 py-2.5 text-sm font-bold disabled:opacity-60 shadow-lg shadow-emerald-600/25 transition-all">
            {{ enCours ? 'Enregistrement…' : (periodeEnEdition ? 'Enregistrer' : 'Ajouter') }}
          </button>
        </div>
      </form>
    </UiModal>

    <!-- Modale Trimestre -->
    <UiModal
      :ouvert="trimestreOuvert"
      @fermer="trimestreOuvert = false"
      :titre="trimestreEnEdition ? 'Modifier le trimestre' : 'Nouveau trimestre'"
      sous-titre="Un seul trimestre peut être « en cours » par année scolaire"
    >
      <form class="space-y-4" @submit.prevent="enregistrerTrimestre">
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <div class="space-y-1.5">
            <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Numéro</label>
            <select v-model.number="trimestreForm.numero" required
              class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none transition-all">
              <option :value="1">T1</option>
              <option :value="2">T2</option>
              <option :value="3">T3</option>
            </select>
          </div>
          <div class="space-y-1.5">
            <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Début</label>
            <input v-model="trimestreForm.date_debut" type="date" required
              class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all dark:[color-scheme:dark]">
          </div>
          <div class="space-y-1.5">
            <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Fin</label>
            <input v-model="trimestreForm.date_fin" type="date" required
              class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all dark:[color-scheme:dark]">
          </div>
        </div>
        <label class="flex items-center gap-2 text-sm font-semibold text-slate-700 dark:text-slate-200">
          <input v-model="trimestreForm.actif" type="checkbox" class="rounded border-slate-300 dark:border-slate-600 text-emerald-600 focus:ring-emerald-500/30">
          Trimestre en cours (désactive les autres trimestres de l'année)
        </label>
        <div class="flex flex-col-reverse sm:flex-row items-center justify-end gap-3 pt-4 border-t border-slate-100 dark:border-slate-800">
          <button type="button" @click="trimestreOuvert = false"
            class="w-full sm:w-auto px-5 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white transition-colors">Annuler</button>
          <button type="submit" :disabled="enCours"
            class="w-full sm:w-auto rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 text-white px-7 py-2.5 text-sm font-bold disabled:opacity-60 shadow-lg shadow-emerald-600/25 transition-all">
            {{ enCours ? 'Enregistrement…' : (trimestreEnEdition ? 'Enregistrer' : 'Ajouter') }}
          </button>
        </div>
      </form>
    </UiModal>

    <!-- Modale Confirmation suppression -->
    <UiModal :ouvert="suppressionOuvert && !!cibleSuppression" @fermer="suppressionOuvert = false" titre="Confirmer la suppression ?" sous-titre="Cette action est irréversible">
      <template v-if="cibleSuppression">
        <div class="flex items-start gap-3 p-4 rounded-2xl bg-red-50 dark:bg-red-500/10 border border-red-100 dark:border-red-500/20">
          <div class="w-10 h-10 rounded-xl bg-red-100 dark:bg-red-500/20 text-red-600 dark:text-red-400 flex items-center justify-center shrink-0">
            <Trash2 class="w-5 h-5" />
          </div>
          <p class="text-sm font-bold text-slate-800 dark:text-slate-200">
            Êtes-vous sûr de vouloir supprimer <span class="text-red-600 dark:text-red-400">{{ cibleSuppression.label }}</span> ?
          </p>
        </div>
        <div class="flex justify-end gap-3 mt-4">
          <button @click="suppressionOuvert = false"
            class="px-5 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white transition-colors">Annuler</button>
          <button :disabled="enSuppression" @click="confirmerSuppression"
            class="rounded-xl bg-red-600 hover:bg-red-700 text-white px-6 py-2.5 text-sm font-bold disabled:opacity-60 shadow-lg shadow-red-600/25 transition-all">
            {{ enSuppression ? 'Suppression…' : 'Supprimer' }}
          </button>
        </div>
      </template>
    </UiModal>
  </div>
</template>
