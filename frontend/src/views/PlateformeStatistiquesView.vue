<script setup>
import { computed, onMounted, ref } from 'vue'
import { api } from '../services/api.js'
import { RefreshCw, Loader2, AlertTriangle, Building2, Users, School, TrendingUp, Wallet } from '@lucide/vue'

const donnees = ref(null)
const chargement = ref(true)
const erreur = ref('')

const COULEURS_PLAN = {
  decouverte: '#94a3b8', standard: '#3b82f6', pro: '#8b5cf6', premium: '#f59e0b', sur_mesure: '#10b981',
}
const COULEURS_STATUT = {
  en_attente: '#f59e0b', actif: '#10b981', bloque: '#ef4444', suspendu: '#64748b',
}

const croissanceOptions = computed(() => ({
  chart: { type: 'area', toolbar: { show: false }, fontFamily: 'Inter, sans-serif' },
  stroke: { curve: 'smooth', width: 3 },
  colors: ['#10b981', '#6366f1'],
  fill: { type: 'gradient', gradient: { shadeIntensity: 1, opacityFrom: 0.35, opacityTo: 0.02 } },
  xaxis: {
    categories: (donnees.value?.croissance ?? []).map((c) => c.libelle),
    labels: { style: { colors: '#94a3b8', fontSize: '11px' } },
  },
  yaxis: { labels: { style: { colors: '#94a3b8', fontSize: '11px' } }, min: 0 },
  legend: { position: 'top', fontSize: '12px' },
  grid: { borderColor: '#f1f5f9', strokeDashArray: 4 },
  dataLabels: { enabled: false },
  tooltip: { theme: 'light' },
}))
const croissanceSeries = computed(() => [
  { name: 'Parc cumulé', data: (donnees.value?.croissance ?? []).map((c) => c.total) },
  { name: 'Nouveaux', data: (donnees.value?.croissance ?? []).map((c) => c.nouveaux) },
])

function donut (liste, couleurs, total) {
  return {
    chart: { type: 'donut', fontFamily: 'Inter, sans-serif' },
    labels: liste.map((x) => x.libelle),
    colors: liste.map((x) => couleurs[x.plan ?? x.statut ?? x.type] ?? '#94a3b8'),
    legend: { position: 'bottom', fontSize: '12px' },
    plotOptions: { pie: { donut: { size: '62%', labels: { show: true, total: { show: true, label: total, color: '#64748b', fontSize: '12px' } } } } },
    dataLabels: { enabled: false },
    stroke: { width: 0 },
  }
}

const planOptions = computed(() => donut(donnees.value?.repartition_plan ?? [], COULEURS_PLAN, 'Écoles'))
const planSeries = computed(() => (donnees.value?.repartition_plan ?? []).map((x) => x.etablissements))
const statutOptions = computed(() => donut(donnees.value?.repartition_statut ?? [], COULEURS_STATUT, 'Écoles'))
const statutSeries = computed(() => (donnees.value?.repartition_statut ?? []).map((x) => x.etablissements))

const typeLabels = { public: 'Public', prive: 'Privé' }
const typeRepartition = computed(() => (donnees.value?.repartition_type ?? []).map((x) => ({ ...x, libelle: typeLabels[x.type] ?? x.type })))
const typeOptions = computed(() => donut(typeRepartition.value, { public: '#3b82f6', prive: '#f59e0b' }, 'Écoles'))
const typeSeries = computed(() => typeRepartition.value.map((x) => x.etablissements))

function fcfa (valeur) {
  if (valeur == null) return '—'
  return new Intl.NumberFormat('fr-FR').format(valeur) + ' F'
}

async function charger () {
  chargement.value = true
  erreur.value = ''
  try {
    const rep = await api.get('/plateforme/statistiques')
    donnees.value = rep.data
  } catch (e) {
    erreur.value = e.message
  } finally {
    chargement.value = false
  }
}

onMounted(charger)
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
      <div>
        <h1 class="text-2xl font-black tracking-tight text-slate-900 dark:text-white">Statistiques & croissance</h1>
        <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">Pulse de la flotte ColLyc : parc, conversion et revenus récurrents.</p>
      </div>
      <button class="inline-flex items-center gap-2 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-4 py-2.5 text-sm font-bold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors disabled:opacity-60" :disabled="chargement" @click="charger">
        <RefreshCw class="w-4 h-4" :class="chargement && 'animate-spin'" /> Rafraîchir
      </button>
    </div>

    <div v-if="erreur" class="flex items-center gap-3 rounded-2xl border border-red-200 dark:border-red-500/30 bg-red-50 dark:bg-red-500/10 px-4 py-3">
      <AlertTriangle class="w-5 h-5 text-red-600 dark:text-red-400" />
      <p class="text-sm font-bold text-red-800 dark:text-red-300">{{ erreur }}</p>
    </div>

    <div v-if="chargement" class="flex items-center justify-center gap-3 py-20 text-slate-400">
      <Loader2 class="w-5 h-5 animate-spin" /><span class="text-sm font-bold">Chargement…</span>
    </div>

    <template v-else-if="donnees">
      <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div v-for="c in [
          { label: 'Établissements', valeur: donnees.totaux.etablissements, icone: Building2, classe: 'bg-emerald-100 dark:bg-emerald-500/10 text-emerald-600 dark:text-emerald-400' },
          { label: 'Élèves actifs', valeur: donnees.totaux.eleves_actifs, icone: Users, classe: 'bg-blue-100 dark:bg-blue-500/10 text-blue-600 dark:text-blue-400' },
          { label: 'Classes', valeur: donnees.totaux.classes, icone: School, classe: 'bg-violet-100 dark:bg-violet-500/10 text-violet-600 dark:text-violet-400' },
          { label: 'Enseignants', valeur: donnees.totaux.enseignants, icone: TrendingUp, classe: 'bg-amber-100 dark:bg-amber-500/10 text-amber-600 dark:text-amber-400' },
        ]" :key="c.label" class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
          <div class="flex items-center gap-3">
            <span class="w-10 h-10 rounded-xl flex items-center justify-center" :class="c.classe"><component :is="c.icone" class="w-5 h-5" /></span>
            <div>
              <div class="text-2xl font-black text-slate-900 dark:text-white leading-none">{{ c.valeur }}</div>
              <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mt-1">{{ c.label }}</div>
            </div>
          </div>
        </div>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
          <div class="flex items-center gap-2 text-slate-400 text-[11px] font-bold uppercase tracking-wider"><Wallet class="w-4 h-4" /> MRR estimé</div>
          <div class="text-2xl font-black text-slate-900 dark:text-white mt-2">{{ fcfa(donnees.totaux.mrr_fcfa) }}</div>
        </div>
        <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
          <div class="flex items-center gap-2 text-slate-400 text-[11px] font-bold uppercase tracking-wider"><Wallet class="w-4 h-4" /> ARR estimé</div>
          <div class="text-2xl font-black text-slate-900 dark:text-white mt-2">{{ fcfa(donnees.totaux.arr_fcfa) }}</div>
        </div>
        <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
          <div class="flex items-center gap-2 text-slate-400 text-[11px] font-bold uppercase tracking-wider"><TrendingUp class="w-4 h-4" /> Taux de conversion</div>
          <div class="text-2xl font-black text-emerald-600 dark:text-emerald-400 mt-2">{{ donnees.conversion.taux }}%</div>
          <div class="text-xs text-slate-400 mt-1">{{ donnees.conversion.actifs }} actifs · {{ donnees.conversion.en_attente }} en attente</div>
        </div>
      </div>

      <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
        <h2 class="font-black text-slate-900 dark:text-white">Croissance sur 12 mois</h2>
        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 mb-3">Arrivées mensuelles et parc cumulé</p>
        <apexchart type="area" height="280" :options="croissanceOptions" :series="croissanceSeries" />
      </div>

      <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
          <h2 class="font-black text-slate-900 dark:text-white">Par type</h2>
          <apexchart type="donut" height="240" :options="typeOptions" :series="typeSeries" />
        </div>
        <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
          <h2 class="font-black text-slate-900 dark:text-white">Par plan</h2>
          <apexchart type="donut" height="240" :options="planOptions" :series="planSeries" />
        </div>
        <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
          <h2 class="font-black text-slate-900 dark:text-white">Par statut</h2>
          <apexchart type="donut" height="240" :options="statutOptions" :series="statutSeries" />
        </div>
      </div>
    </template>
  </div>
</template>
