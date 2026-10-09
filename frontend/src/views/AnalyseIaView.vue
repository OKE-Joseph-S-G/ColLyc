<script setup>
import { computed, onMounted, ref } from 'vue'
import { motion, AnimatePresence } from 'motion-v'
import { api } from '../services/api.js'
import { toastErreur } from '../stores/toasts.js'
import { useAuth } from '../stores/auth.js'
import {
  Sparkles, TrendingUp, TrendingDown, Minus, ShieldAlert,
  Shield, ShieldCheck, CheckCircle2, GraduationCap, Target, Loader2,
  BrainCircuit, CalendarDays, Users, ClipboardList, Lightbulb, Activity,
} from '@lucide/vue'

const { state } = useAuth()

const role = computed(() => state.user?.role ?? '')
const estEnseignant = computed(() => role.value === 'enseignant')
const direction = computed(() => role.value === 'directeur' || role.value === 'censeur')

const eleves = ref([])
const trimestres = ref([])
const eleveId = ref('')
const trimestreId = ref('')
const fiche = ref(null)
const chargementFiche = ref(false)
const chargementInitial = ref(true)

const pilotage = ref(null)
const chargementPilotage = ref(false)

const libelleRisque = {
  eleve: 'Risque élevé',
  moyen: 'Risque moyen',
  faible: 'Risque faible',
  aucun: 'Aucun risque',
}

const styleRisque = {
  eleve: 'bg-red-100 dark:bg-red-500/20 text-red-700 dark:text-red-400',
  moyen: 'bg-amber-100 dark:bg-amber-500/20 text-amber-700 dark:text-amber-400',
  faible: 'bg-yellow-100 dark:bg-yellow-500/20 text-yellow-700 dark:text-yellow-500',
  aucun: 'bg-emerald-100 dark:bg-emerald-500/20 text-emerald-700 dark:text-emerald-400',
}

const styleRisquePlein = {
  eleve: 'from-red-500 to-rose-600 shadow-red-500/30',
  moyen: 'from-amber-500 to-orange-600 shadow-amber-500/30',
  faible: 'from-yellow-500 to-amber-600 shadow-yellow-500/30',
  aucun: 'from-emerald-500 to-teal-600 shadow-emerald-500/30',
}

const styleTendance = {
  progression: { icone: TrendingUp, classe: 'text-emerald-600 dark:text-emerald-400', label: 'En progression' },
  regression: { icone: TrendingDown, classe: 'text-red-600 dark:text-red-400', label: 'En régression' },
  stabilite: { icone: Minus, classe: 'text-slate-500 dark:text-slate-400', label: 'Stable' },
  inconnue: { icone: Activity, classe: 'text-slate-400 dark:text-slate-500', label: 'Tendance inconnue' },
}

function libelleTendance (sens) {
  return styleTendance[sens]?.label ?? 'Tendance inconnue'
}

function couleurMoyenne (n) {
  n = Number(n)
  if (n >= 14) return 'text-emerald-600 dark:text-emerald-400'
  if (n >= 10) return 'text-amber-600 dark:text-amber-400'
  return 'text-red-600 dark:text-red-400'
}

function libelleAppreciation (a) {
  return {
    critique: 'Critique',
    faible: 'Faible',
    satisfaisant: 'Satisfaisant',
    fort: 'Force',
  }[a] ?? a
}

function badgeAppreciation (a) {
  return {
    critique: 'bg-red-100 dark:bg-red-500/20 text-red-700 dark:text-red-400',
    faible: 'bg-amber-100 dark:bg-amber-500/20 text-amber-700 dark:text-amber-400',
    satisfaisant: 'bg-blue-100 dark:bg-blue-500/20 text-blue-700 dark:text-blue-400',
    fort: 'bg-emerald-100 dark:bg-emerald-500/20 text-emerald-700 dark:text-emerald-400',
  }[a] ?? 'bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400'
}

async function chargerPilotage () {
  if (estEnseignant.value || chargementPilotage.value) return
  chargementPilotage.value = true
  try {
    const r = await api.get('/eleves/risques-ia')
    pilotage.value = r.data
  } catch {
    pilotage.value = null
  } finally {
    chargementPilotage.value = false
  }
}

async function analyser () {
  if (!eleveId.value) return
  chargementFiche.value = true
  fiche.value = null
  try {
    const tid = trimestreId.value ? `?trimestre_id=${trimestreId.value}` : ''
    const r = await api.get(`/eleves/${eleveId.value}/analyse-ia${tid}`)
    fiche.value = r.data
  } catch (e) {
    toastErreur(e.message)
  } finally {
    chargementFiche.value = false
  }
}

function ouvrirFiche (id) {
  eleveId.value = String(id)
  analyser()
}

function nomEleveFiche () {
  return fiche.value?.eleve?.nom_complet ?? ''
}

function classeFiche () {
  return fiche.value?.periode?.classe_nom ?? ''
}

async function charger () {
  chargementInitial.value = true
  const [e, t] = await Promise.all([api.get('/eleves'), api.get('/trimestres')])
  eleves.value = e.data ?? []
  trimestres.value = t.data ?? []
  trimestreId.value = trimestres.value.find(x => x.actif)?.id ?? ''
  chargementInitial.value = false
  await chargerPilotage()
}

onMounted(charger)
</script>

<template>
  <div class="space-y-6">
    <!-- En-tête -->
    <div class="flex items-center gap-3">
      <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-violet-500 to-indigo-600 text-white flex items-center justify-center shadow-lg shadow-indigo-500/25">
        <BrainCircuit class="w-6 h-6" />
      </div>
      <div>
        <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-slate-900 dark:text-white">Analyse & prédiction des performances</h1>
        <p class="text-slate-500 dark:text-slate-400 mt-0.5 text-sm font-medium">
          Un moteur transparent, calculé sur les bulletins, la tendance, l'assiduité et l'historique de l'élève.
        </p>
      </div>
    </div>

    <!-- Vue de pilotage (direction uniquement) -->
    <AnimatePresence mode="wait">
      <motion.section
        v-if="direction && pilotage && !chargementPilotage"
        :key="'pilotage'"
        :initial="{ opacity: 0, y: 20 }" :animate="{ opacity: 1, y: 0 }" :exit="{ opacity: 0 }"
        class="space-y-6"
      >
        <div class="rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm p-6">
          <div class="flex items-center justify-between flex-wrap gap-3 mb-5">
            <h2 class="font-black text-slate-900 dark:text-white flex items-center gap-2">
              <ShieldAlert class="w-5 h-5 text-amber-500" /> Vue de pilotage
            </h2>
            <span class="text-xs font-bold text-slate-400 dark:text-slate-500">{{ pilotage.periode?.annee }} — trimestre {{ pilotage.periode?.trimestre }}</span>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-4 mb-6">
            <div v-for="cle in ['eleve', 'moyen', 'faible', 'aucun']" :key="cle"
              class="relative overflow-hidden rounded-2xl p-5 bg-white dark:bg-slate-800/60 border border-slate-200/80 dark:border-slate-700/60 shadow-sm">
              <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r" :class="styleRisquePlein[cle]"></div>
              <p class="text-4xl font-black tabular-nums text-slate-900 dark:text-white">{{ pilotage.repartition?.[cle] ?? 0 }}</p>
              <p class="text-xs font-black uppercase tracking-wider text-slate-400 dark:text-slate-500 mt-1">{{ libelleRisque[cle] }}</p>
            </div>
          </div>

          <div v-if="Object.keys(pilotage.par_classe ?? {}).length" class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div>
              <p class="text-xs font-black uppercase tracking-wider text-slate-400 dark:text-slate-500 mb-3">Par classe</p>
              <div class="space-y-2.5">
                <div v-for="(infos, nom) in pilotage.par_classe" :key="nom" class="flex items-center gap-3">
                  <span class="text-sm font-bold text-slate-700 dark:text-slate-300 w-28 truncate">{{ nom }}</span>
                  <div class="flex-1 h-2.5 rounded-full bg-slate-100 dark:bg-slate-800 overflow-hidden">
                    <div class="h-full rounded-full bg-gradient-to-r from-amber-500 to-red-500 transition-all duration-500"
                      :style="{ width: ((infos.a_risque ?? 0) / Math.max(infos.total ?? 1, 1)) * 100 + '%' }"></div>
                  </div>
                  <span class="text-xs font-bold tabular-nums text-slate-500 dark:text-slate-400">
                    {{ infos.a_risque ?? 0 }}/{{ infos.total ?? 0 }} à risque
                  </span>
                </div>
              </div>
            </div>

            <div v-if="pilotage.plus_a_risque?.length">
              <p class="text-xs font-black uppercase tracking-wider text-slate-400 dark:text-slate-500 mb-3">Élèves les plus à risque</p>
              <div class="space-y-2">
                <motion.button
                  v-for="(e, i) in pilotage.plus_a_risque" :key="e.id"
                  :while-hover="{ scale: 1.01 }" :while-tap="{ scale: 0.99 }"
                  class="w-full flex items-center gap-3 rounded-xl border border-slate-200/80 dark:border-slate-700/60 bg-slate-50 dark:bg-slate-800/40 px-4 py-2.5 text-left hover:border-amber-300 dark:hover:border-amber-500/40 transition-all"
                  @click="ouvrirFiche(e.id)"
                >
                  <span class="inline-flex items-center justify-center w-6 h-6 rounded-lg font-black text-white text-xs bg-gradient-to-br" :class="styleRisquePlein[e.risque]">
                    {{ i + 1 }}
                  </span>
                  <span class="flex-1 min-w-0">
                    <span class="block text-sm font-black text-slate-900 dark:text-white truncate">{{ e.nom_complet }}</span>
                    <span class="block text-xs text-slate-500 dark:text-slate-400 truncate">{{ e.classe_nom }} · rang {{ e.rang ?? '—' }}/{{ e.effectif }}</span>
                  </span>
                  <span class="text-sm font-black tabular-nums" :class="couleurMoyenne(e.moyenne)">{{ e.moyenne }}</span>
                </motion.button>
              </div>
            </div>
          </div>
        </div>
      </motion.section>
    </AnimatePresence>

    <!-- Sélecteur d'élève -->
    <div class="rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm p-6">
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 items-end">
        <div class="space-y-1.5 sm:col-span-2">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Élève</label>
          <div class="relative">
            <GraduationCap class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
            <select v-model="eleveId"
              class="w-full pl-9 pr-8 py-3 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-violet-500/20 focus:border-violet-500 outline-none transition-all appearance-none">
              <option value="" disabled>Choisir un élève…</option>
              <option v-for="e in eleves" :key="e.id" :value="e.id">{{ e.prenoms }} {{ e.nom }} — {{ e.classe_nom }}</option>
            </select>
          </div>
        </div>
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Trimestre</label>
          <div class="relative">
            <CalendarDays class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
            <select v-model="trimestreId"
              class="w-full pl-9 pr-3 py-3 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-violet-500/20 focus:border-violet-500 outline-none transition-all appearance-none">
              <option v-for="t in trimestres" :key="t.id" :value="t.id">T{{ t.numero }} — {{ t.annee_scolaire_libelle }}</option>
            </select>
          </div>
        </div>
      </div>
      <div class="mt-5">
        <motion.button
          :disabled="!eleveId || chargementFiche"
          :while-hover="{ scale: !chargementFiche && eleveId ? 1.02 : 1 }"
          :while-tap="{ scale: 0.98 }"
          class="inline-flex items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-violet-500 to-indigo-600 hover:from-violet-600 hover:to-indigo-700 text-white px-6 py-3 text-sm font-black disabled:opacity-50 shadow-lg shadow-violet-600/25 transition-all"
          @click="analyser"
        >
          <Loader2 v-if="chargementFiche" class="w-4 h-4 animate-spin" />
          <Sparkles v-else class="w-4 h-4" />
          Analyser le parcours
        </motion.button>
      </div>
    </div>

    <!-- Fiche d'analyse -->
    <AnimatePresence mode="wait">
      <motion.div
        v-if="chargementFiche"
        :key="'chargement'"
        :initial="{ opacity: 0 }" :animate="{ opacity: 1 }" :exit="{ opacity: 0 }"
        class="flex justify-center py-20"
      >
        <div class="w-10 h-10 border-[3px] border-violet-500 border-t-transparent rounded-full animate-spin"></div>
      </motion.div>

      <motion.div
        v-else-if="!fiche"
        :key="'vide'"
        :initial="{ opacity: 0 }" :animate="{ opacity: 1 }" :exit="{ opacity: 0 }"
        class="rounded-3xl border border-dashed border-slate-300 dark:border-slate-700 bg-white/50 dark:bg-slate-900/50 p-16 text-center"
      >
        <BrainCircuit class="w-12 h-12 text-slate-300 dark:text-slate-600 mx-auto mb-3" />
        <p class="text-slate-600 dark:text-slate-300 font-bold">Aucune analyse affichée</p>
        <p class="text-xs text-slate-400 dark:text-slate-500 mt-1">Sélectionnez un élève puis lancez l'analyse.</p>
      </motion.div>

      <motion.div
        v-else
        :key="'fiche'"
        :initial="{ opacity: 0, y: 24 }" :animate="{ opacity: 1, y: 0 }" :exit="{ opacity: 0 }"
        class="space-y-6"
      >
        <!-- Bandeau synthèse -->
        <div class="relative overflow-hidden rounded-3xl bg-gradient-to-r from-violet-600 via-indigo-600 to-violet-700 text-white shadow-2xl shadow-indigo-600/30 p-6 sm:p-8">
          <div class="absolute -top-10 -right-10 w-44 h-44 rounded-full bg-white/15 blur-2xl pointer-events-none"></div>
          <div class="relative flex flex-wrap items-center gap-x-6 gap-y-4">
            <div>
              <p class="text-violet-200 text-[10px] font-black uppercase tracking-[0.25em] mb-1">Analyse de</p>
              <h2 class="text-2xl sm:text-3xl font-black leading-tight">{{ nomEleveFiche() }} <span class="text-violet-200 text-base font-bold">· {{ fiche.eleve?.matricule }}</span></h2>
              <p class="text-violet-200 mt-1 font-semibold text-sm">
                {{ classeFiche() }} — {{ fiche.periode?.annee }}, trimestre {{ fiche.periode?.trimestre }}
                <template v-if="fiche.probabilites?.seuil_examen"> · classe d'examen {{ fiche.probabilites.seuil_examen }}</template>
              </p>
            </div>
            <div class="ml-auto flex items-center gap-3">
              <div class="text-right">
                <p class="text-violet-200 text-[10px] font-black uppercase tracking-wider mb-0.5">Moyenne générale</p>
                <p class="text-4xl font-black tabular-nums">{{ fiche.bulletin?.moyenne_generale }}<span class="text-lg font-bold text-violet-200">/20</span></p>
              </div>
              <span class="inline-flex items-center gap-1.5 rounded-full bg-white/20 border border-white/25 px-4 py-2 text-sm font-black uppercase tracking-wider backdrop-blur-sm">
                <Shield class="w-4 h-4" /> {{ libelleRisque[fiche.probabilites?.niveau_risque] ?? '—' }}
              </span>
            </div>
          </div>
        </div>

        <!-- Cartes indicateurs -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
          <div class="rounded-2xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm p-4">
            <div class="flex items-center gap-2 text-xs font-black uppercase tracking-wider text-slate-400 dark:text-slate-500 mb-2">
              <Users class="w-4 h-4" /> Rang
            </div>
            <p class="text-2xl font-black text-slate-900 dark:text-white">
              {{ fiche.bulletin?.rang ?? '—' }}<span class="text-sm font-bold text-slate-400">/{{ fiche.bulletin?.effectif_classe ?? '—' }}</span>
            </p>
            <p class="text-xs text-slate-400 dark:text-slate-500 mt-1 font-semibold">Décision : {{ fiche.bulletin?.decision ?? '—' }}</p>
          </div>
          <div class="rounded-2xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm p-4">
            <div class="flex items-center gap-2 text-xs font-black uppercase tracking-wider text-slate-400 dark:text-slate-500 mb-2">
              <Activity class="w-4 h-4" /> Tendance
            </div>
            <p class="text-2xl font-black text-slate-900 dark:text-white flex items-center gap-2">
              <component :is="styleTendance[fiche.tendance?.sens]?.icone ?? Activity" class="w-6 h-6" :class="styleTendance[fiche.tendance?.sens]?.classe ?? 'text-slate-400'" />
              {{ libelleTendance(fiche.tendance?.sens) }}
            </p>
            <p class="text-xs text-slate-400 dark:text-slate-500 mt-1 font-semibold">
              <template v-if="fiche.tendance?.ecart_points !== null && fiche.tendance?.ecart_points !== undefined">
                {{ fiche.tendance.ecart_points > 0 ? '+' : '' }}{{ fiche.tendance.ecart_points }} pt vs trimestre précédent
              </template>
              <template v-else>Premier bulletin disponible</template>
            </p>
          </div>
          <div class="rounded-2xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm p-4">
            <div class="flex items-center gap-2 text-xs font-black uppercase tracking-wider text-slate-400 dark:text-slate-500 mb-2">
              <Users class="w-4 h-4" /> Assiduité
            </div>
            <p class="text-2xl font-black text-slate-900 dark:text-white">
              {{ fiche.assiduite?.absences_non_justifiees ?? 0 }}
            </p>
            <p class="text-xs text-slate-400 dark:text-slate-500 mt-1 font-semibold">absences non justifiées</p>
          </div>
          <div class="rounded-2xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm p-4">
            <div class="flex items-center gap-2 text-xs font-black uppercase tracking-wider text-slate-400 dark:text-slate-500 mb-2">
              <Target class="w-4 h-4" /> Probabilité
            </div>
            <p class="text-2xl font-black tabular-nums text-slate-900 dark:text-white">
              {{ fiche.probabilites?.passage_annuel ?? '—' }}%
            </p>
            <p class="text-xs text-slate-400 dark:text-slate-500 mt-1 font-semibold">de passage annuel</p>
          </div>
        </div>

        <!-- Probabilités détaillées + recommandations -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
          <div class="rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm p-6">
            <h3 class="font-black text-slate-900 dark:text-white flex items-center gap-2 mb-4">
              <ShieldCheck class="w-5 h-5 text-violet-500" /> Chances de réussite
            </h3>
            <div class="space-y-4">
              <div>
                <div class="flex items-center justify-between text-sm font-bold mb-1.5">
                  <span class="text-slate-600 dark:text-slate-300">Passage en classe supérieure</span>
                  <span class="tabular-nums font-black text-slate-900 dark:text-white">{{ fiche.probabilites?.passage_annuel }}%</span>
                </div>
                <div class="h-3 rounded-full bg-slate-100 dark:bg-slate-800 overflow-hidden">
                  <div class="h-full rounded-full bg-gradient-to-r from-emerald-400 to-teal-500 transition-all duration-700"
                    :style="{ width: (fiche.probabilites?.passage_annuel ?? 0) + '%' }"></div>
                </div>
              </div>
              <div v-if="fiche.probabilites?.seuil_examen">
                <div class="flex items-center justify-between text-sm font-bold mb-1.5">
                  <span class="text-slate-600 dark:text-slate-300">Réussite au {{ fiche.probabilites.seuil_examen }}</span>
                  <span class="tabular-nums font-black text-slate-900 dark:text-white">{{ fiche.probabilites.examen }}%</span>
                </div>
                <div class="h-3 rounded-full bg-slate-100 dark:bg-slate-800 overflow-hidden">
                  <div class="h-full rounded-full bg-gradient-to-r from-amber-400 to-orange-500 transition-all duration-700"
                    :style="{ width: (fiche.probabilites?.examen ?? 0) + '%' }"></div>
                </div>
              </div>
              <p class="text-xs text-slate-400 dark:text-slate-500 leading-relaxed">
                Estimation fondée sur la moyenne actuelle, la tendance, les absences et l'historique des années précédentes. Ce chiffre guide le dialogue pédagogique ; il ne remplace pas la décision du conseil.
              </p>
            </div>
          </div>

          <div class="rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm p-6">
            <h3 class="font-black text-slate-900 dark:text-white flex items-center gap-2 mb-4">
              <Lightbulb class="w-5 h-5 text-amber-500" /> Recommandations
            </h3>
            <ul class="space-y-2.5">
              <li v-for="(r, i) in fiche.recommandations ?? []" :key="i"
                class="flex items-start gap-2.5 text-sm text-slate-600 dark:text-slate-300">
                <CheckCircle2 class="w-4 h-4 mt-0.5 shrink-0 text-emerald-500" />
                {{ r }}
              </li>
            </ul>
          </div>
        </div>

        <!-- Historique -->
        <div v-if="(fiche.historique ?? []).length" class="rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm overflow-hidden">
          <div class="px-6 py-4 border-b border-slate-200/80 dark:border-slate-800 bg-slate-50/60 dark:bg-slate-800/40 flex items-center gap-2">
            <h3 class="font-black text-slate-900 dark:text-white flex items-center gap-2">
              <ClipboardList class="w-5 h-5 text-violet-500" /> Historique des moyennes
            </h3>
          </div>
          <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
              <thead>
                <tr class="bg-slate-50 dark:bg-slate-800/50 text-slate-500 dark:text-slate-400 text-xs uppercase font-bold border-b border-slate-200 dark:border-slate-800">
                  <th class="px-6 py-3">Période</th>
                  <th class="px-4 py-3 text-center">Moyenne</th>
                  <th class="px-4 py-3 text-center">Rang</th>
                  <th class="px-4 py-3 text-center">Moyenne annuelle</th>
                  <th class="px-6 py-3">Décision</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                <tr v-for="h in fiche.historique" :key="h.periode" class="hover:bg-violet-50/40 dark:hover:bg-violet-500/5 transition-colors">
                  <td class="px-6 py-3 font-bold text-slate-700 dark:text-slate-300">{{ h.periode }}</td>
                  <td class="px-4 py-3 text-center font-black tabular-nums" :class="couleurMoyenne(h.moyenne)">{{ h.moyenne }}</td>
                  <td class="px-4 py-3 text-center font-bold text-slate-600 dark:text-slate-400">{{ h.rang ?? '—' }}</td>
                  <td class="px-4 py-3 text-center font-bold text-slate-600 dark:text-slate-400">{{ h.annee_annuelle ?? '—' }}</td>
                  <td class="px-6 py-3">
                    <span class="inline-block px-2.5 py-1 rounded-full text-xs font-black"
                      :class="h.decision?.toLowerCase().includes('admis') ? 'bg-emerald-100 dark:bg-emerald-500/20 text-emerald-700 dark:text-emerald-400' : 'bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400'">
                      {{ h.decision ?? '—' }}
                    </span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- Matières -->
        <div v-if="(fiche.matieres ?? []).length" class="rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm overflow-hidden">
          <div class="px-6 py-4 border-b border-slate-200/80 dark:border-slate-800 bg-slate-50/60 dark:bg-slate-800/40 flex items-center gap-2">
            <h3 class="font-black text-slate-900 dark:text-white flex items-center gap-2">
              <ClipboardList class="w-5 h-5 text-violet-500" /> Détail par matière
            </h3>
          </div>
          <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
              <thead>
                <tr class="bg-slate-50 dark:bg-slate-800/50 text-slate-500 dark:text-slate-400 text-xs uppercase font-bold border-b border-slate-200 dark:border-slate-800">
                  <th class="px-6 py-3">Matière</th>
                  <th class="px-4 py-3 text-center">Coef.</th>
                  <th class="px-4 py-3 text-center">Moyenne</th>
                  <th class="px-4 py-3 text-center">Rang</th>
                  <th class="px-4 py-3">Appréciation</th>
                  <th class="px-6 py-3">Recommandation</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                <tr v-for="m in fiche.matieres" :key="m.matiere + m.abreviation" class="hover:bg-violet-50/40 dark:hover:bg-violet-500/5 transition-colors">
                  <td class="px-6 py-3 font-bold text-slate-900 dark:text-white">{{ m.matiere }}</td>
                  <td class="px-4 py-3 text-center text-slate-500 dark:text-slate-400">{{ m.coefficient }}</td>
                  <td class="px-4 py-3 text-center font-black tabular-nums" :class="couleurMoyenne(m.moyenne)">{{ m.moyenne }}</td>
                  <td class="px-4 py-3 text-center text-slate-500 dark:text-slate-400">{{ m.rang ?? '—' }}/{{ m.effectif }}</td>
                  <td class="px-4 py-3">
                    <span class="inline-block px-2.5 py-1 rounded-full text-xs font-black" :class="badgeAppreciation(m.appreciation)">
                      {{ libelleAppreciation(m.appreciation) }}
                    </span>
                  </td>
                  <td class="px-6 py-3 text-xs text-slate-500 dark:text-slate-400 leading-relaxed">{{ m.recommandation }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- Simulations -->
        <div v-if="(fiche.simulations ?? []).length" class="rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm p-6">
          <h3 class="font-black text-slate-900 dark:text-white flex items-center gap-2 mb-1">
            <Target class="w-5 h-5 text-violet-500" /> « Et si… » : remonter les matières faibles
          </h3>
          <p class="text-xs text-slate-400 dark:text-slate-500 mb-5 font-semibold">Impact estimé sur la moyenne générale si la note remontait vers l'objectif.</p>
          <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div v-for="s in fiche.simulations" :key="s.matiere"
              class="rounded-2xl border border-slate-200/80 dark:border-slate-700/60 bg-slate-50 dark:bg-slate-800/40 p-4">
              <p class="text-sm font-black text-slate-900 dark:text-white">{{ s.matiere }}</p>
              <p class="text-xs text-slate-400 dark:text-slate-500 mt-0.5">{{ s.moyenne_actuelle }} → <strong class="text-emerald-600 dark:text-emerald-400">{{ s.moyenne_simulee }}</strong>/20</p>
              <div class="mt-3 flex items-center justify-between">
                <span class="text-lg font-black tabular-nums text-slate-700 dark:text-slate-200">{{ s.moyenne_generale_apres }}</span>
                <span class="text-xs font-black px-2 py-1 rounded-lg" :class="s.impact > 0 ? 'bg-emerald-100 dark:bg-emerald-500/20 text-emerald-700 dark:text-emerald-400' : 'bg-slate-100 dark:bg-slate-800 text-slate-500'">
                  <template v-if="s.impact > 0">+</template>{{ s.impact }}
                </span>
              </div>
            </div>
          </div>
        </div>
      </motion.div>
    </AnimatePresence>
  </div>
</template>