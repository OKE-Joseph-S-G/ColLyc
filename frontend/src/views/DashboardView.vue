<script setup>
import { onMounted, ref, computed } from 'vue'
import { motion } from 'motion-v'
import { api } from '../services/api.js'
import { useAuth } from '../stores/auth.js'
import { useAnimatedNumber } from '../composables/useAnimatedNumber.js'
import {
  Calendar, Users, School, TrendingUp, PenTool, Brain, Activity, Sparkles, Wallet,
} from '@lucide/vue'

const { state } = useAuth()
const isProf = computed(() => {
  const r = state.user?.role_libelle?.toLowerCase() || ''
  return r.includes('enseignant') || r.includes('professeur')
})

const stats = ref({ classes: 0, eleves: 0, notes: 0, annee: '—', trimestreActif: '—', taux_reussite: null, moy_generale: null })
const scolarite = ref(null)
const chargement = ref(true)
const erreur = ref('')

function asNombre (v) {
  const n = Number(v)
  return Number.isFinite(n) ? n : null
}

function fmtFcfa (n) {
  return (Number(n) || 0).toLocaleString('fr-FR')
}

const nbClasses = useAnimatedNumber(computed(() => Number(stats.value.classes) || 0))
const nbEleves = useAnimatedNumber(computed(() => Number(stats.value.eleves) || 0))
const nbNotes = useAnimatedNumber(computed(() => Number(stats.value.notes) || 0))
const taux = useAnimatedNumber(computed(() => asNombre(stats.value.taux_reussite) ?? 0), { decimales: 1 })

// Graphiques
const graphMoyennesOptions = {
  chart: { type: 'area', toolbar: { show: false }, fontFamily: 'Inter, sans-serif' },
  stroke: { curve: 'smooth', width: 3 },
  colors: ['#10b981', '#6366f1'],
  fill: { type: 'gradient', gradient: { shadeIntensity: 1, opacityFrom: 0.3, opacityTo: 0.02 } },
  xaxis: { categories: ['Sept', 'Oct', 'Nov', 'Déc', 'Jan', 'Fév', 'Mar', 'Avr', 'Mai', 'Juin'], labels: { style: { colors: '#94a3b8', fontSize: '11px' } } },
  yaxis: { min: 0, max: 20, labels: { style: { colors: '#94a3b8', fontSize: '11px' }, formatter: (v) => v.toFixed(1) } },
  legend: { position: 'top', fontSize: '12px' },
  grid: { borderColor: '#f1f5f9', strokeDashArray: 4 },
  tooltip: { theme: 'light' },
}
const graphMoyennesSeries = ref([])

const graphMentionsOptions = {
  chart: { type: 'donut', fontFamily: 'Inter, sans-serif' },
  labels: ['Très Bien', 'Bien', 'Assez Bien', 'Passable', 'Insuffisant'],
  colors: ['#10b981', '#6366f1', '#f59e0b', '#f97316', '#ef4444'],
  legend: { position: 'bottom', fontSize: '12px' },
  plotOptions: { pie: { donut: { size: '70%', labels: { show: true, total: { show: true, label: 'Élèves', color: '#64748b', fontSize: '13px' } } } } },
  dataLabels: { enabled: false },
  stroke: { width: 0 },
}
const graphMentionsSeries = ref([0, 0, 0, 0, 0])

const graphSeriesOptions = ref({
  chart: { toolbar: { show: false } },
  colors: ['#0f172a'],
  plotOptions: { bar: { borderRadius: 6, columnWidth: '55%' } },
  xaxis: { categories: [] },
  grid: { borderColor: '#f1f5f9', strokeDashArray: 4 },
  legend: { show: false },
  dataLabels: { enabled: false },
  tooltip: { theme: 'light' },
})
const graphSeriesSeries = ref([])

const graphGenreOptions = {
  chart: { type: 'donut', fontFamily: 'Inter, sans-serif' },
  labels: ['Garçons', 'Filles'],
  colors: ['#3b82f6', '#ec4899'],
  legend: { position: 'bottom', fontSize: '12px' },
  plotOptions: { pie: { donut: { size: '70%', labels: { show: true, total: { show: true, label: 'Élèves', color: '#64748b', fontSize: '13px' } } } } },
  dataLabels: { enabled: false },
  stroke: { width: 0 },
}
const graphGenreSeries = ref([0, 0])

const graphEffectifsOptions = ref({
  chart: { type: 'bar', toolbar: { show: false }, fontFamily: 'Inter, sans-serif' },
  colors: ['#0ea5e9'],
  plotOptions: { bar: { borderRadius: 6, columnWidth: '55%' } },
  xaxis: { categories: [], labels: { style: { colors: '#94a3b8', fontSize: '11px' } } },
  yaxis: { labels: { style: { colors: '#94a3b8', fontSize: '11px' } }, min: 0 },
  grid: { borderColor: '#f1f5f9', strokeDashArray: 4 },
  legend: { show: false },
  dataLabels: { enabled: false },
  tooltip: { theme: 'light' },
})
const graphEffectifsSeries = ref([])

const alertesIA = ref([])
const predictionsBEPC = ref([])

const typeAlerte = {
  critique: { pastille: 'bg-red-500/15 text-red-500', badge: 'bg-red-500/10 text-red-400 border-red-500/30' },
  risque: { pastille: 'bg-amber-500/15 text-amber-500', badge: 'bg-amber-500/10 text-amber-400 border-amber-500/30' },
}

async function charger() {
  chargement.value = true
  erreur.value = ''
  try {
    const rep = await api.get('/dashboard')
    if (rep.data?.stats) {
      stats.value = {
        classes: rep.data.stats.classes ?? 0,
        eleves: rep.data.stats.eleves ?? 0,
        notes: rep.data.stats.notes ?? 0,
        annee: rep.data.stats.annee ?? '—',
        trimestreActif: rep.data.stats.trimestreActif ?? '—',
        taux_reussite: rep.data.stats.taux_reussite ?? null,
        moy_generale: rep.data.stats.moy_generale ?? null,
      }
    } else if (rep.stats) {
      stats.value = {
        classes: rep.stats.classes ?? 0,
        eleves: rep.stats.eleves ?? 0,
        notes: rep.stats.notes ?? 0,
        annee: rep.stats.annee ?? '—',
        trimestreActif: rep.stats.trimestreActif ?? '—',
        taux_reussite: rep.stats.taux_reussite ?? null,
        moy_generale: rep.stats.moy_generale ?? null,
      }
    }
    graphMoyennesSeries.value = rep.data?.graphMoyennesSeries ?? rep.graphMoyennesSeries ?? []
    graphMentionsSeries.value = rep.data?.graphMentionsSeries ?? rep.graphMentionsSeries ?? [0, 0, 0, 0, 0]
    graphSeriesSeries.value = rep.data?.graphSeriesSeries ?? rep.graphSeriesSeries ?? []
    const labels = rep.data?.labelsNiveau ?? rep.labelsNiveau ?? []
    if (labels.length) {
      graphSeriesOptions.value = { ...graphSeriesOptions.value, xaxis: { ...graphSeriesOptions.value.xaxis, categories: labels } }
    }
    graphGenreSeries.value = rep.data?.graphGenreSeries ?? rep.graphGenreSeries ?? [0, 0]
    graphEffectifsSeries.value = rep.data?.graphEffectifsSeries ?? rep.graphEffectifsSeries ?? []
    const labelsEff = rep.data?.labelsEffectifs ?? rep.labelsEffectifs ?? []
    if (labelsEff.length) {
      graphEffectifsOptions.value = { ...graphEffectifsOptions.value, xaxis: { ...graphEffectifsOptions.value.xaxis, categories: labelsEff } }
    }
    alertesIA.value = rep.data?.alertesIA ?? rep.alertesIA ?? []
    scolarite.value = rep.data?.scolarite ?? rep.scolarite ?? null
    predictionsBEPC.value = rep.data?.predictionsBEPC ?? rep.predictionsBEPC ?? []
  } catch (e) {
    erreur.value = e.message
  } finally {
    chargement.value = false
  }
}

onMounted(charger)

function reconnecter() {
  window.location.href = '/login'
}
</script>

<template>
  <div v-if="!isProf" class="space-y-8">
    <!-- En-tête -->
    <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4">
      <div>
        <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-slate-900 dark:text-white">Tableau de bord</h1>
        <p class="text-slate-500 dark:text-slate-400 mt-1 text-sm font-medium">Vue d'ensemble analytique & Radar IA de l'établissement.</p>
      </div>
      <motion.div
        :initial="{ opacity: 0, y: -8 }" :animate="{ opacity: 1, y: 0 }" :transition="{ delay: 0.3 }"
        class="flex items-center gap-2 text-xs font-bold text-emerald-700 dark:text-emerald-400 bg-emerald-50 dark:bg-emerald-500/10 border border-emerald-200/80 dark:border-emerald-500/20 rounded-full px-3.5 py-1.5"
      >
        <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
        Radar IA actif — temps réel
      </motion.div>
    </div>

    <!-- Bandeau d'erreur -->
    <div v-if="erreur && !chargement" class="rounded-2xl border border-red-200/80 dark:border-red-500/30 bg-red-50 dark:bg-red-500/10 p-4 flex flex-col sm:flex-row sm:items-center gap-3">
      <div class="flex-1">
        <p class="font-bold text-red-700 dark:text-red-300 text-sm">Impossible de charger les statistiques</p>
        <p class="text-xs text-red-600/80 dark:text-red-400/80 mt-0.5">La session a peut-être expiré ou le serveur n'est pas joignable : « {{ erreur }} »</p>
      </div>
      <div class="flex gap-2 shrink-0">
        <button @click="charger" class="inline-flex items-center gap-2 rounded-xl bg-red-600 hover:bg-red-700 text-white px-4 py-2 text-sm font-bold transition-colors">
          Réessayer
        </button>
        <button @click="reconnecter" class="inline-flex items-center gap-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white px-4 py-2 text-sm font-bold transition-colors">
          Se reconnecter
        </button>
      </div>
    </div>

    <!-- Skeletons pendant le chargement -->
    <div v-if="chargement" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
      <div v-for="i in 4" :key="i" class="skeleton h-36"></div>
    </div>

    <!-- KPI Cards -->
    <div v-else class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
      <motion.div
        :initial="{ opacity: 0, y: 20 }" :animate="{ opacity: 1, y: 0 }" :transition="{ type: 'spring', stiffness: 120, damping: 16, delay: 0.05 }"
        :while-hover="{ y: -5 }"
        class="relative overflow-hidden rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 p-6 shadow-sm hover:shadow-xl transition-shadow"
      >
        <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-emerald-500 to-teal-600 text-white flex items-center justify-center mb-4 shadow-lg shadow-emerald-600/25">
          <Calendar class="w-5 h-5" />
        </div>
        <div class="text-xs font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500">Année scolaire</div>
        <div class="text-2xl font-black text-slate-900 dark:text-white mt-1.5">{{ stats.annee }}</div>
        <div class="mt-3 inline-flex px-2.5 py-1 rounded-full text-xs font-bold bg-emerald-100/80 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300">
          Trimestre {{ stats.trimestreActif }}
        </div>
      </motion.div>

      <motion.div
        :initial="{ opacity: 0, y: 20 }" :animate="{ opacity: 1, y: 0 }" :transition="{ type: 'spring', stiffness: 120, damping: 16, delay: 0.1 }"
        :while-hover="{ y: -5 }"
        class="relative overflow-hidden rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 p-6 shadow-sm hover:shadow-xl transition-shadow"
      >
        <div class="absolute -top-8 -right-8 w-28 h-28 rounded-full bg-blue-500/10 blur-2xl"></div>
        <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-blue-500 to-indigo-600 text-white flex items-center justify-center mb-4 shadow-lg shadow-blue-600/25">
          <School class="w-5 h-5" />
        </div>
        <div class="text-xs font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500">Classes actives</div>
        <div class="text-4xl font-black text-slate-900 dark:text-white mt-1.5 tabular-nums">{{ nbClasses.afficheDec }}</div>
        <div class="mt-2 text-xs text-slate-500 dark:text-slate-400">{{ stats.classes }} classe(s) configurée(s)</div>
      </motion.div>

      <motion.div
        :initial="{ opacity: 0, y: 20 }" :animate="{ opacity: 1, y: 0 }" :transition="{ type: 'spring', stiffness: 120, damping: 16, delay: 0.15 }"
        :while-hover="{ y: -5 }"
        class="relative overflow-hidden rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 p-6 shadow-sm hover:shadow-xl transition-shadow"
      >
        <div class="absolute -top-8 -right-8 w-28 h-28 rounded-full bg-amber-500/10 blur-2xl"></div>
        <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-amber-500 to-orange-600 text-white flex items-center justify-center mb-4 shadow-lg shadow-amber-600/25">
          <Users class="w-5 h-5" />
        </div>
        <div class="text-xs font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500">Total élèves</div>
        <div class="text-4xl font-black text-slate-900 dark:text-white mt-1.5 tabular-nums">{{ nbEleves.afficheDec }}</div>
        <div class="mt-2 text-xs text-slate-500 dark:text-slate-400">{{ stats.classes ? Math.round(stats.eleves / stats.classes) + ' moy. / classe' : 'Aucun élève inscrit' }}</div>
      </motion.div>

      <motion.div
        :initial="{ opacity: 0, y: 20 }" :animate="{ opacity: 1, y: 0 }" :transition="{ type: 'spring', stiffness: 120, damping: 16, delay: 0.2 }"
        :while-hover="{ y: -5 }"
        class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-violet-600 to-indigo-700 p-6 shadow-lg shadow-violet-600/30"
      >
        <div class="w-11 h-11 rounded-2xl bg-white/15 text-white flex items-center justify-center mb-4">
          <TrendingUp class="w-5 h-5" />
        </div>
        <div class="text-xs font-bold uppercase tracking-wider text-violet-200/80">Taux de réussite</div>
        <div class="text-4xl font-black text-white mt-1.5 tabular-nums">{{ stats.taux_reussite != null ? taux.afficheDec + '%' : '—' }}</div>
        <div class="mt-2 text-xs text-violet-100/80">Moy. générale : <strong class="text-white">{{ stats.moy_generale ?? '—' }}/20</strong></div>
      </motion.div>
    </div>

    <!-- Recouvrement de la scolarité -->
    <motion.div
      :key="'scolarite'"
      v-if="scolarite !== null"
      :initial="{ opacity: 0, y: 24 }" :animate="{ opacity: 1, y: 0 }" :transition="{ type: 'spring', stiffness: 120, damping: 18, delay: 0.23 }"
      class="rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 p-6 shadow-sm"
    >
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-5">
        <div class="flex items-center gap-3.5">
          <div class="w-10 h-10 rounded-2xl bg-gradient-to-br from-amber-500 to-orange-600 text-white flex items-center justify-center shadow-lg shadow-amber-600/25">
            <Wallet class="w-5 h-5" />
          </div>
          <div>
            <h2 class="font-bold text-slate-900 dark:text-white text-base">Recouvrement de la scolarité</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Frais de l'année en cours — impayés compris</p>
          </div>
        </div>
        <span class="inline-flex items-center gap-1.5 text-xs font-bold bg-amber-100/80 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-200/70 dark:border-amber-500/20 px-3 py-1.5 rounded-full">
          {{ scolarite.eleves_impayes }} élève(s) en impayé
        </span>
      </div>
      <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="rounded-2xl bg-slate-50 dark:bg-slate-800/60 p-4">
          <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Total attendu</div>
          <div class="text-xl font-black text-slate-900 dark:text-white mt-1 tabular-nums">{{ fmtFcfa(scolarite.total_attendu) }} <span class="text-xs font-bold text-slate-400">FCFA</span></div>
        </div>
        <div class="rounded-2xl bg-emerald-50 dark:bg-emerald-500/10 p-4">
          <div class="text-[11px] font-bold uppercase tracking-wider text-emerald-600 dark:text-emerald-400">Total payé</div>
          <div class="text-xl font-black text-emerald-700 dark:text-emerald-300 mt-1 tabular-nums">{{ fmtFcfa(scolarite.total_paye) }} <span class="text-xs font-bold text-emerald-500">FCFA</span></div>
        </div>
        <div class="rounded-2xl bg-red-50 dark:bg-red-500/10 p-4">
          <div class="text-[11px] font-bold uppercase tracking-wider text-red-600 dark:text-red-400">Reste à recouvrer</div>
          <div class="text-xl font-black text-red-700 dark:text-red-300 mt-1 tabular-nums">{{ fmtFcfa(scolarite.total_restant) }} <span class="text-xs font-bold text-red-500">FCFA</span></div>
        </div>
        <div class="rounded-2xl bg-slate-50 dark:bg-slate-800/60 p-4">
          <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Élèves à jour</div>
          <div class="text-xl font-black text-slate-900 dark:text-white mt-1 tabular-nums">{{ scolarite.eleves - scolarite.eleves_impayes }} <span class="text-xs font-bold text-slate-400">/ {{ scolarite.eleves }}</span></div>
        </div>
      </div>
      <div class="mt-5">
        <div class="flex items-center justify-between text-xs font-bold text-slate-500 dark:text-slate-400 mb-1.5">
          <span>Taux de recouvrement</span>
          <span>{{ scolarite.taux_recouvrement != null ? scolarite.taux_recouvrement + '%' : '—' }}</span>
        </div>
        <div class="h-2.5 rounded-full bg-slate-100 dark:bg-slate-800 overflow-hidden">
          <div
            class="h-full rounded-full transition-all duration-700"
            :class="scolarite.taux_recouvrement == null ? 'bg-slate-300 dark:bg-slate-700' : scolarite.taux_recouvrement >= 90 ? 'bg-emerald-500' : scolarite.taux_recouvrement >= 70 ? 'bg-amber-500' : 'bg-red-500'"
            :style="{ width: (scolarite.taux_recouvrement ?? 0) + '%' }"
          ></div>
        </div>
      </div>
    </motion.div>

    <!-- Radar IA -->
    <motion.div
      :initial="{ opacity: 0, y: 24 }" :animate="{ opacity: 1, y: 0 }" :transition="{ type: 'spring', stiffness: 120, damping: 18, delay: 0.25 }"
      class="rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm overflow-hidden"
    >
      <div class="p-5 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between bg-gradient-to-r from-violet-50/60 to-transparent dark:from-violet-500/5">
        <div class="flex items-center gap-3.5">
          <div class="w-10 h-10 rounded-2xl bg-gradient-to-br from-violet-500 to-purple-600 text-white flex items-center justify-center shadow-lg shadow-violet-600/25">
            <Brain class="w-5 h-5" />
          </div>
          <div>
            <h2 class="font-bold text-slate-900 dark:text-white text-base">Radar IA — Élèves à risque</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Détection proactive des baisses de niveau</p>
          </div>
        </div>
        <span class="inline-flex items-center gap-1.5 text-xs font-bold bg-violet-100/80 dark:bg-violet-500/15 text-violet-700 dark:text-violet-300 border border-violet-200/70 dark:border-violet-500/20 px-3 py-1.5 rounded-full">
          <Activity class="w-3.5 h-3.5" />
          {{ alertesIA.length }} alerte(s)
        </span>
      </div>

      <div v-if="alertesIA.length > 0" class="divide-y divide-slate-100 dark:divide-slate-800/70">
        <motion.div
          v-for="(alerte, i) in alertesIA"
          :key="alerte.nom"
          :initial="{ opacity: 0, x: -16 }"
          :animate="{ opacity: 1, x: 0 }"
          :transition="{ delay: 0.3 + i * 0.07, type: 'spring', stiffness: 200, damping: 24 }"
          class="flex items-center gap-4 px-5 py-4 hover:bg-slate-50/80 dark:hover:bg-slate-800/40 transition-colors"
        >
          <div class="w-10 h-10 rounded-full flex items-center justify-center font-bold text-sm shrink-0" :class="(typeAlerte[alerte.type] ?? typeAlerte.risque).pastille">
            {{ alerte.nom.charAt(0) }}
          </div>
          <div class="flex-1 min-w-0">
            <div class="font-bold text-slate-900 dark:text-white text-sm truncate">{{ alerte.nom }}</div>
            <div class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">{{ alerte.raison }}</div>
          </div>
          <div class="shrink-0 text-right">
            <div class="text-sm font-black text-red-600 dark:text-red-400">{{ alerte.chute }}/20</div>
            <div class="text-xs text-slate-400 mt-0.5">{{ alerte.classe }}</div>
          </div>
          <span class="shrink-0 inline-flex px-3 py-1 rounded-full text-xs font-bold capitalize border"
            :class="(typeAlerte[alerte.type] ?? typeAlerte.risque).badge">{{ alerte.type }}</span>
        </motion.div>
      </div>
      <div v-else class="p-10 text-center text-slate-400 dark:text-slate-500">
        <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-emerald-100 to-teal-50 dark:from-emerald-500/10 dark:to-teal-500/5 flex items-center justify-center mx-auto mb-3">
          <Sparkles class="w-6 h-6 text-emerald-500" />
        </div>
        <p class="font-bold text-slate-800 dark:text-slate-200 text-sm">Aucun élève en situation de risque</p>
        <p class="text-xs text-slate-400 dark:text-slate-500 mt-1">Le radar IA analysera les performances dès que les notes seront saisies.</p>
      </div>
    </motion.div>

    <!-- Graphiques -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
      <motion.div
        :initial="{ opacity: 0, y: 24 }" :animate="{ opacity: 1, y: 0 }" :transition="{ type: 'spring', stiffness: 120, damping: 18, delay: 0.3 }"
        class="lg:col-span-2 rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 p-6 shadow-sm"
      >
        <h2 class="font-bold text-slate-900 dark:text-white text-base">Évolution des moyennes</h2>
        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 mb-4">Comparaison avec l'objectif de l'établissement</p>
        <div v-if="graphMoyennesSeries.length > 0">
          <apexchart type="area" height="240" :options="graphMoyennesOptions" :series="graphMoyennesSeries" />
        </div>
        <div v-else class="h-60 flex flex-col items-center justify-center text-slate-400 border border-dashed border-slate-200 dark:border-slate-700 rounded-2xl">
          <TrendingUp class="w-8 h-8 text-slate-300 mb-2" />
          <p class="text-sm font-semibold text-slate-600 dark:text-slate-300">Aucune donnée d'évolution</p>
        </div>
      </motion.div>

      <motion.div
        :initial="{ opacity: 0, y: 24 }" :animate="{ opacity: 1, y: 0 }" :transition="{ type: 'spring', stiffness: 120, damping: 18, delay: 0.35 }"
        class="rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 p-6 shadow-sm"
      >
        <h2 class="font-bold text-slate-900 dark:text-white text-base">Répartition des mentions</h2>
        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 mb-4">Trimestre en cours</p>
        <div v-if="stats.eleves > 0 && graphMentionsSeries.some(v => v > 0)">
          <apexchart type="donut" height="240" :options="graphMentionsOptions" :series="graphMentionsSeries" />
        </div>
        <div v-else class="h-60 flex flex-col items-center justify-center text-slate-400 border border-dashed border-slate-200 dark:border-slate-700 rounded-2xl">
          <Users class="w-8 h-8 text-slate-300 mb-2" />
          <p class="text-sm font-semibold text-slate-600 dark:text-slate-300">0 élève classé</p>
        </div>
      </motion.div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
      <motion.div
        :initial="{ opacity: 0, y: 24 }" :animate="{ opacity: 1, y: 0 }" :transition="{ type: 'spring', stiffness: 120, damping: 18, delay: 0.4 }"
        class="lg:col-span-2 rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 p-6 shadow-sm"
      >
        <h2 class="font-bold text-slate-900 dark:text-white text-base">Moyenne par classe</h2>
        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 mb-4">Comparaison inter-classes</p>
        <div v-if="graphSeriesSeries.length > 0 && graphSeriesOptions.xaxis.categories.length > 0">
          <apexchart type="bar" height="200" :options="graphSeriesOptions" :series="graphSeriesSeries" />
        </div>
        <div v-else class="h-48 flex flex-col items-center justify-center text-slate-400 border border-dashed border-slate-200 dark:border-slate-700 rounded-2xl">
          <School class="w-8 h-8 text-slate-300 mb-2" />
          <p class="text-sm font-semibold text-slate-600 dark:text-slate-300">Aucune classe avec notes</p>
        </div>
      </motion.div>

      <!-- Prédictions BEPC -->
      <motion.div
        :initial="{ opacity: 0, y: 24 }" :animate="{ opacity: 1, y: 0 }" :transition="{ type: 'spring', stiffness: 120, damping: 18, delay: 0.45 }"
        class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-violet-900 via-indigo-900 to-slate-900 p-6 text-white shadow-lg border border-violet-500/20"
      >
        <div class="absolute -right-6 -top-6 w-32 h-32 bg-violet-500/20 rounded-full blur-2xl pointer-events-none"></div>
        <div class="flex items-center gap-2.5 mb-4">
          <div class="w-8 h-8 rounded-xl bg-white/10 flex items-center justify-center border border-white/10">
            <Brain class="w-4 h-4 text-violet-300" />
          </div>
          <h2 class="font-bold text-base">Prédictions BEPC — IA</h2>
        </div>
        <div v-if="predictionsBEPC.length > 0" class="space-y-3">
          <div v-for="pred in predictionsBEPC" :key="pred.nom" class="flex items-center gap-3 p-3 rounded-2xl bg-white/10 border border-white/10 backdrop-blur-sm">
            <div class="flex-1 min-w-0">
              <div class="font-bold text-sm truncate">{{ pred.nom }}</div>
              <div class="text-xs text-violet-200 mt-0.5">{{ pred.classe }}</div>
            </div>
            <div class="text-right">
              <div class="text-lg font-black">{{ pred.score }}%</div>
              <div class="text-xs font-semibold" :class="pred.score >= 70 ? 'text-emerald-300' : pred.score >= 50 ? 'text-amber-300' : 'text-red-300'">{{ pred.probabilite }}</div>
            </div>
          </div>
        </div>
        <div v-else class="p-6 text-center text-violet-200 border border-white/10 rounded-2xl bg-white/5">
          <Brain class="w-8 h-8 mx-auto text-violet-300 opacity-60 mb-2" />
          <p class="text-xs font-bold text-white">Analyse IA en attente</p>
          <p class="text-[11px] text-violet-300/80 mt-1">Nécessite des classes de 3ème et des évaluations.</p>
        </div>
        <div class="pt-4 mt-4 border-t border-white/10 text-xs text-violet-300/80 font-medium">Moteur prédictif basé sur T1, T2 & devoirs blancs</div>
      </motion.div>
    </div>

    <!-- Effectifs & genres -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
      <motion.div
        :initial="{ opacity: 0, y: 24 }" :animate="{ opacity: 1, y: 0 }" :transition="{ type: 'spring', stiffness: 120, damping: 18, delay: 0.5 }"
        class="lg:col-span-2 rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 p-6 shadow-sm"
      >
        <h2 class="font-bold text-slate-900 dark:text-white text-base">Effectif par classe</h2>
        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 mb-4">Élèves inscrits (statut actif) de l'année en cours</p>
        <div v-if="graphEffectifsSeries.length > 0 && graphEffectifsOptions.xaxis.categories.length > 0">
          <apexchart type="bar" height="240" :options="graphEffectifsOptions" :series="graphEffectifsSeries" />
        </div>
        <div v-else class="h-60 flex flex-col items-center justify-center text-slate-400 border border-dashed border-slate-200 dark:border-slate-700 rounded-2xl">
          <Users class="w-8 h-8 text-slate-300 mb-2" />
          <p class="text-sm font-semibold text-slate-600 dark:text-slate-300">Aucune inscription active</p>
        </div>
      </motion.div>

      <motion.div
        :initial="{ opacity: 0, y: 24 }" :animate="{ opacity: 1, y: 0 }" :transition="{ type: 'spring', stiffness: 120, damping: 18, delay: 0.55 }"
        class="rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 p-6 shadow-sm"
      >
        <h2 class="font-bold text-slate-900 dark:text-white text-base">Répartition par sexe</h2>
        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 mb-4">Ensemble des élèves de l'établissement</p>
        <div v-if="(graphGenreSeries[0] || 0) + (graphGenreSeries[1] || 0) > 0">
          <apexchart type="donut" height="240" :options="graphGenreOptions" :series="graphGenreSeries" />
        </div>
        <div v-else class="h-60 flex flex-col items-center justify-center text-slate-400 border border-dashed border-slate-200 dark:border-slate-700 rounded-2xl">
          <Users class="w-8 h-8 text-slate-300 mb-2" />
          <p class="text-sm font-semibold text-slate-600 dark:text-slate-300">Aucun élève enregistré</p>
        </div>
      </motion.div>
    </div>
  </div>

  <!-- Dashboard professeur -->
  <div v-else class="space-y-8">
    <div>
      <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-slate-900 dark:text-white">Espace Professeur</h1>
      <p class="text-slate-500 dark:text-slate-400 mt-1 text-sm">Vue globale de vos classes et de l'évolution de votre matière.</p>
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-5">
      <div v-for="(c, i) in [['Mes classes', 'bg-blue-500 to-indigo-600', School], ['Élèves', 'bg-amber-500 to-orange-600', Users], ['Moy. générale', 'bg-emerald-500 to-teal-600', PenTool]]" :key="i"
        class="rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 p-6 shadow-sm">
        <div class="w-11 h-11 rounded-2xl bg-gradient-to-br text-white flex items-center justify-center mb-4 shadow-lg" :class="c[1]">
          <component :is="c[2]" class="w-5 h-5" />
        </div>
        <div class="text-xs font-bold uppercase tracking-wider text-slate-400 uppercase">{{ c[0] }}</div>
        <div class="text-3xl font-black text-slate-900 dark:text-white mt-1.5">{{ ['—', '—', stats.moy_generale ?? '—'][i] }}</div>
      </div>
    </div>
  </div>
</template>