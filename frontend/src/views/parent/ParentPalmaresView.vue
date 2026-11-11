<script setup>
import { motion } from 'motion-v'
import { useEspaceParent } from '../../composables/useEspaceParent.js'
import { Users, Trophy, Medal, Award, Crown, TrendingUp, Loader2 } from '@lucide/vue'

const {
  etat, palmaresEnfant, topClasses, premiersClasses, premierEtablissement,
  moyenneColor, chargerPalmares,
} = useEspaceParent()
</script>

<template>
  <motion.div
    :initial="{ opacity: 0, y: 20 }"
    :animate="{ opacity: 1, y: 0 }"
    class="rounded-3xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm overflow-hidden"
  >
    <div class="p-6 sm:p-8 flex flex-col sm:flex-row sm:items-center gap-4 border-b border-slate-100 dark:border-slate-800">
      <div class="flex items-center gap-3">
        <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-amber-500 to-orange-600 flex items-center justify-center shadow-lg shadow-amber-500/20">
          <Trophy class="w-5 h-5 text-white" />
        </div>
        <div>
          <h2 class="text-lg font-black text-slate-900 dark:text-white">Classements du lycée</h2>
          <p class="text-xs text-slate-400 dark:text-slate-500 font-medium">Résultats par trimestre et par promotion</p>
        </div>
      </div>
      <div class="sm:ml-auto flex flex-wrap items-center gap-2">
        <select
          v-model="etat.trimestreIdPalmares"
          class="rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm font-semibold text-slate-600 dark:text-slate-300 px-3 py-2 focus:border-emerald-400/50 focus:ring-2 focus:ring-emerald-500/20 outline-none"
        >
          <option v-for="t in etat.trimestres" :key="t.id" :value="t.id">Trimestre {{ t.numero }} — {{ t.annee_scolaire }}</option>
        </select>
        <select
          v-model="etat.enfantIdPalmares"
          class="rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm font-semibold text-slate-600 dark:text-slate-300 px-3 py-2 focus:border-emerald-400/50 focus:ring-2 focus:ring-emerald-500/20 outline-none"
        >
          <option value="">Tous mes enfants</option>
          <option v-for="e in etat.enfants" :key="e.id" :value="e.id">{{ e.prenoms }} {{ e.nom }}</option>
        </select>
        <button
          class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 text-white text-sm font-bold shadow-lg shadow-emerald-600/20 hover:shadow-emerald-600/35 transition-shadow"
          :disabled="etat.chargementPalmares"
          @click="chargerPalmares"
        >
          <Loader2 v-if="etat.chargementPalmares" class="w-4 h-4 animate-spin" />
          <TrendingUp v-else class="w-4 h-4" />
          Afficher
        </button>
      </div>
    </div>

    <div v-if="etat.chargementPalmares" class="p-12 flex justify-center">
      <Loader2 class="w-8 h-8 animate-spin text-emerald-500" />
    </div>

    <template v-else-if="etat.palmares">
      <div class="p-6 sm:p-8 grid lg:grid-cols-3 gap-5">
        <!-- Mon enfant -->
        <div class="rounded-2xl border border-slate-200 dark:border-slate-700 p-5">
          <div class="flex items-center gap-2 mb-4 text-xs font-black uppercase tracking-widest text-slate-400 dark:text-slate-500">
            <Users class="w-4 h-4" /> Mes enfants
          </div>
          <div v-if="palmaresEnfant.length === 0" class="text-sm text-slate-400 dark:text-slate-500 py-4">
            Aucune donnée pour ce trimestre.
          </div>
          <div v-for="(p, i) in palmaresEnfant" :key="i" class="flex items-center justify-between gap-3 py-2.5 border-b border-slate-100 dark:border-slate-800 last:border-0">
            <div class="min-w-0">
              <div class="text-sm font-bold text-slate-800 dark:text-slate-200 truncate">{{ p.eleve.prenoms }} {{ p.eleve.nom }}</div>
              <div class="text-xs text-slate-400 dark:text-slate-500">{{ p.eleve.classe }}</div>
            </div>
            <div class="text-right">
              <div class="text-sm font-black text-slate-700 dark:text-slate-300">{{ p.rang }}<sup>e</sup> / {{ p.effectif_classe }}</div>
              <div class="text-xs font-bold" :class="moyenneColor(p.moyenne_generale)">{{ Number(p.moyenne_generale).toFixed(2) }}/20</div>
            </div>
          </div>
        </div>

        <!-- Top 3 de la classe -->
        <div class="rounded-2xl border border-slate-200 dark:border-slate-700 p-5">
          <div class="flex items-center gap-2 mb-4 text-xs font-black uppercase tracking-widest text-slate-400 dark:text-slate-500">
            <Medal class="w-4 h-4" /> Top 3 de la classe
          </div>
          <div v-if="topClasses.length === 0" class="text-sm text-slate-400 dark:text-slate-500 py-4">
            Aucune donnée pour ce trimestre.
          </div>
          <div v-for="b in topClasses" :key="b.id" class="flex items-center gap-3 py-2.5 border-b border-slate-100 dark:border-slate-800 last:border-0">
            <Medal class="w-5 h-5 shrink-0 text-amber-400" />
            <div class="min-w-0 flex-1">
              <div class="text-sm font-bold text-slate-800 dark:text-slate-200 truncate">{{ b.eleve.prenoms }} {{ b.eleve.nom }}</div>
              <div class="text-xs text-slate-400 dark:text-slate-500">{{ b.eleve.classe }}</div>
            </div>
            <div class="text-right">
              <div class="text-sm font-black text-slate-700 dark:text-slate-300">{{ b.rang }}</div>
              <div class="text-xs font-bold" :class="moyenneColor(b.moyenne_generale)">{{ Number(b.moyenne_generale).toFixed(2) }}/20</div>
            </div>
          </div>
        </div>

        <!-- 1ers de chaque promotion -->
        <div class="rounded-2xl border border-slate-200 dark:border-slate-700 p-5">
          <div class="flex items-center gap-2 mb-4 text-xs font-black uppercase tracking-widest text-slate-400 dark:text-slate-500">
            <Award class="w-4 h-4" /> 1ers des promotions
          </div>
          <div v-if="premiersClasses.length === 0" class="text-sm text-slate-400 dark:text-slate-500 py-4">
            Aucune donnée pour ce trimestre.
          </div>
          <div v-for="b in premiersClasses" :key="b.id" class="flex items-center gap-3 py-2.5 border-b border-slate-100 dark:border-slate-800 last:border-0">
            <Award class="w-5 h-5 shrink-0 text-emerald-500" />
            <div class="min-w-0 flex-1">
              <div class="text-sm font-bold text-slate-800 dark:text-slate-200 truncate">{{ b.eleve.prenoms }} {{ b.eleve.nom }}</div>
              <div class="text-xs text-slate-400 dark:text-slate-500">{{ b.eleve.classe }}</div>
            </div>
            <div class="text-xs font-black text-slate-600 dark:text-slate-300">{{ Number(b.moyenne_generale).toFixed(2) }}/20</div>
          </div>
        </div>
      </div>

      <!-- Meilleur élève de l'établissement -->
      <div v-if="premierEtablissement" class="px-6 sm:px-8 pb-8">
        <div class="rounded-2xl bg-gradient-to-br from-amber-500/15 via-orange-500/10 to-slate-950 border border-amber-400/30 p-5 flex items-center gap-4">
          <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-amber-500 to-orange-600 flex items-center justify-center shadow-lg shadow-amber-500/30 shrink-0">
            <Crown class="w-6 h-6 text-white" />
          </div>
          <div class="min-w-0 flex-1">
            <div class="text-[10px] font-black uppercase tracking-widest text-amber-500">Meilleur élève de l'établissement</div>
            <div class="text-base font-black text-slate-900 dark:text-white truncate mt-0.5">
              {{ premierEtablissement.eleve.prenoms }} {{ premierEtablissement.eleve.nom }}
              <span class="text-sm font-bold text-slate-500 dark:text-slate-400">— {{ premierEtablissement.eleve.classe }}</span>
            </div>
          </div>
          <div class="text-right shrink-0">
            <div class="text-2xl font-black text-amber-600 dark:text-amber-400">{{ Number(premierEtablissement.moyenne_generale).toFixed(2) }}</div>
            <div class="text-[10px] font-bold text-amber-500/80 uppercase tracking-widest">/ 20</div>
          </div>
        </div>
      </div>
    </template>
  </motion.div>
</template>
