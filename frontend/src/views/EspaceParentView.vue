<script setup>
import { computed } from 'vue'
import { RouterView, useRoute } from 'vue-router'
import { motion } from 'motion-v'
import { useEspaceParent } from '../composables/useEspaceParent.js'
import {
  Users, GraduationCap, FileText, Trophy, Loader2,
  Wallet, AlertTriangle, FileCheck, Info,
} from '@lucide/vue'

const route = useRoute()
const { etat, labelEnfants, anneeScolaireVisible, initialiser } = useEspaceParent()

// L'espace famille est éclaté en écrans : les données des enfants sont
// chargées une seule fois ici, avant même que l'écran fils ne monte.
initialiser()

const sections = {
  espace: {
    titre: 'Mes enfants',
    sousTitre: "Vue d'ensemble de la scolarité de vos enfants.",
    icone: Users,
  },
  'espace-bulletins': {
    titre: 'Bulletins',
    sousTitre: 'Résultats trimestriels de vos enfants.',
    icone: FileText,
  },
  'espace-scolarite': {
    titre: 'Scolarité',
    sousTitre: 'Frais, versements et restes à payer.',
    icone: Wallet,
  },
  'espace-alertes': {
    titre: 'Alertes',
    sousTitre: "Signalements de l'école et notifications.",
    icone: AlertTriangle,
  },
  'espace-recap': {
    titre: 'Récap annuel',
    sousTitre: "Synthèse de l'année scolaire de vos enfants.",
    icone: FileCheck,
  },
  'espace-palmares': {
    titre: 'Palmarès',
    sousTitre: 'Classements du lycée par trimestre.',
    icone: Trophy,
  },
}

const section = computed(() => sections[route.name] ?? sections.espace)
</script>

<template>
  <div class="space-y-6">
    <!-- En-tête -->
    <motion.div
      :initial="{ opacity: 0, y: 16 }"
      :animate="{ opacity: 1, y: 0 }"
      class="rounded-3xl border border-slate-200 dark:border-slate-800 bg-gradient-to-br from-emerald-600/10 via-teal-600/5 to-slate-950 p-6 sm:p-8"
    >
      <div class="flex flex-col sm:flex-row sm:items-center gap-4">
        <div class="flex items-center gap-4">
          <div class="w-14 h-14 rounded-2xl bg-gradient-to-br from-emerald-500 to-teal-600 flex items-center justify-center shadow-lg shadow-emerald-500/30">
            <component :is="section.icone" class="w-7 h-7 text-white" />
          </div>
          <div>
            <h1 class="text-xl sm:text-2xl font-black text-slate-900 dark:text-white">{{ section.titre }}</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">
              {{ section.sousTitre }}
            </p>
          </div>
        </div>
        <div class="sm:ml-auto flex flex-wrap items-center gap-2">
          <span class="inline-flex items-center gap-2 text-xs font-bold text-emerald-600 dark:text-emerald-400 bg-emerald-100/70 dark:bg-emerald-500/10 border border-emerald-200/60 dark:border-emerald-500/20 rounded-full px-3 py-1.5">
            <Users class="w-4 h-4" /> {{ labelEnfants }}
          </span>
          <span v-if="anneeScolaireVisible" class="inline-flex items-center gap-2 text-xs font-bold text-emerald-600 dark:text-emerald-400 bg-emerald-100/70 dark:bg-emerald-500/10 border border-emerald-200/60 dark:border-emerald-500/20 rounded-full px-3 py-1.5">
            <GraduationCap class="w-4 h-4" /> Année scolaire {{ anneeScolaireVisible }}
          </span>
        </div>
      </div>
    </motion.div>

    <!--
      Compte créé mais aucun enfant saisi par l'école : sans cette explication,
      la famille ne voit qu'une page vide et n'a d'autre issue que d'appeler le
      support. Le rattachement se fait toujours depuis l'école, jamais depuis
      le compte du parent : lui proposer de le faire lui-même ouvrirait la voie
      à un parent qui rattacherait l'élève d'une autre école.
    -->
    <div
      v-if="!etat.chargement && etat.rattachement && !etat.rattachement.complete"
      class="flex items-start gap-3 rounded-2xl border border-amber-300 bg-amber-50 dark:bg-amber-500/10 dark:border-amber-500/30 px-4 py-3.5"
    >
      <Info class="w-5 h-5 text-amber-600 dark:text-amber-400 shrink-0 mt-0.5" />
      <p class="text-sm text-amber-900 dark:text-amber-200">
        {{ etat.rattachement.message }}
      </p>
    </div>

    <Loader2 v-if="etat.chargement && etat.enfants.length === 0" class="w-8 h-8 animate-spin text-emerald-500 mx-auto my-12" />

    <!-- Écran de la section : mes enfants, bulletins, scolarité, alertes, récap ou palmarès -->
    <RouterView v-else />
  </div>
</template>
