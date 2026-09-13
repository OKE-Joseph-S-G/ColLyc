<script setup>
import { computed, onMounted, ref } from 'vue'
import { motion } from 'motion-v'
import { api } from '../services/api.js'
import { toastErreur } from '../stores/toasts.js'
import { useRouter } from 'vue-router'
import {
  BookOpen, Users, BarChart2, TrendingUp, ArrowRight, GraduationCap,
  ClipboardList, Loader2,
} from '@lucide/vue'

const router = useRouter()

const chargement = ref(true)
const apercu = ref(null)

const enseignant = computed(() => apercu.value?.enseignant ?? null)
const classes = computed(() => apercu.value?.classes_principales ?? [])
const cours = computed(() => apercu.value?.cours ?? [])

const totalEleves = computed(() => {
  const total = classes.value.reduce((s, c) => s + (c.effectif ?? 0), 0)
  return total
})

const tauxReussiteMoyen = computed(() => {
  if (classes.value.length === 0) return null
  const somme = classes.value.reduce((s, c) => s + (c.taux_reussite ?? 0), 0)
  return (somme / classes.value.length).toFixed(1)
})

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

function allerNotes (classeId, matiereId) {
  router.push({ path: '/notes', query: { classe_id: classeId, matiere_id: matiereId } })
}

function allerNotesClasse (classeId) {
  router.push({ path: '/notes', query: { classe_id: classeId } })
}

const moyenneColor = (val) => {
  const n = Number(val)
  if (n >= 14) return 'text-emerald-600 dark:text-emerald-400'
  if (n >= 10) return 'text-amber-600 dark:text-amber-400'
  return 'text-red-600 dark:text-red-400'
}

onMounted(charger)
</script>

<template>
  <div class="space-y-6">
    <!-- En-tête gradient -->
    <motion.div
      :initial="{ opacity: 0, y: 16 }"
      :animate="{ opacity: 1, y: 0 }"
      class="rounded-3xl border border-slate-200 dark:border-slate-800 bg-gradient-to-br from-blue-600/10 via-indigo-600/5 to-slate-950 p-6 sm:p-8"
    >
      <div class="flex flex-col sm:flex-row sm:items-center gap-4">
        <div class="flex items-center gap-4">
          <div class="w-14 h-14 rounded-2xl bg-gradient-to-br from-blue-500 to-indigo-600 flex items-center justify-center shadow-lg shadow-blue-500/30">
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
          <GraduationCap class="w-4 h-4" /> Année scolaire 2025 — 2026
        </div>
      </div>
    </motion.div>

    <!-- Chargement -->
    <Loader2 v-if="chargement" class="w-8 h-8 animate-spin text-blue-500 mx-auto my-12" />

    <template v-else>
      <!-- Stats row -->
      <div class="grid grid-cols-1 sm:grid-cols-3 gap-5">
        <motion.div
          :initial="{ opacity: 0, y: 20 }"
          :animate="{ opacity: 1, y: 0 }"
          :transition="{ type: 'spring', stiffness: 120, damping: 16, delay: 0.05 }"
          :while-hover="{ y: -5 }"
          class="relative overflow-hidden rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 p-6 shadow-sm hover:shadow-xl transition-shadow"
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
          class="relative overflow-hidden rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 p-6 shadow-sm hover:shadow-xl transition-shadow"
        >
          <div class="absolute -top-8 -right-8 w-28 h-28 rounded-full bg-amber-500/10 blur-2xl"></div>
          <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-amber-500 to-orange-600 text-white flex items-center justify-center mb-4 shadow-lg shadow-amber-600/25">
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
          class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-violet-600 to-indigo-700 p-6 shadow-lg shadow-violet-600/30"
        >
          <div class="w-11 h-11 rounded-2xl bg-white/15 text-white flex items-center justify-center mb-4">
            <TrendingUp class="w-5 h-5" />
          </div>
          <div class="text-xs font-bold uppercase tracking-wider text-violet-200/80">Taux de réussite moyen</div>
          <div class="text-4xl font-black text-white mt-1.5">{{ tauxReussiteMoyen != null ? tauxReussiteMoyen + '%' : '—' }}</div>
          <div class="mt-2 text-xs text-violet-100/80">moyenne de toutes mes classes</div>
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
          <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-blue-500 to-indigo-600 flex items-center justify-center shadow-lg shadow-blue-500/20">
            <ClipboardList class="w-5 h-5 text-white" />
          </div>
          <div>
            <h2 class="text-lg font-black text-slate-900 dark:text-white">Mes classes principales</h2>
            <p class="text-xs text-slate-400 dark:text-slate-500 font-medium">Vue d'ensemble de vos classes dirigeées</p>
          </div>
        </div>

        <div v-if="classes.length === 0" class="p-12 text-center">
          <ClipboardList class="w-10 h-10 text-slate-300 dark:text-slate-600 mx-auto mb-3" />
          <p class="text-slate-600 dark:text-slate-300 font-bold">Aucune classe principale assignée.</p>
          <p class="text-sm text-slate-400 dark:text-slate-500 mt-1">Contactez l'administration pour vous affecter une classe.</p>
        </div>

        <div v-else class="p-6 sm:p-8 grid sm:grid-cols-2 lg:grid-cols-3 gap-5">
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
                <div class="text-xl font-black text-slate-900 dark:text-white">{{ cl.taux_reussite }}%</div>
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

      <!-- Mes cours -->
      <motion.div
        :initial="{ opacity: 0, y: 20 }"
        :animate="{ opacity: 1, y: 0 }"
        :transition="{ delay: 0.25 }"
        class="rounded-3xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm overflow-hidden"
      >
        <div class="p-6 sm:p-8 border-b border-slate-100 dark:border-slate-800 flex items-center gap-3">
          <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-emerald-500 to-teal-600 flex items-center justify-center shadow-lg shadow-emerald-500/20">
            <BookOpen class="w-5 h-5 text-white" />
          </div>
          <div>
            <h2 class="text-lg font-black text-slate-900 dark:text-white">Mes cours</h2>
            <p class="text-xs text-slate-400 dark:text-slate-500 font-medium">Toutes vos matières par classe</p>
          </div>
        </div>

        <div v-if="cours.length === 0" class="p-12 text-center">
          <BookOpen class="w-10 h-10 text-slate-300 dark:text-slate-600 mx-auto mb-3" />
          <p class="text-slate-600 dark:text-slate-300 font-bold">Aucun cours assigné.</p>
          <p class="text-sm text-slate-400 dark:text-slate-500 mt-1">Vos matières apparaîtront ici une fois configurées.</p>
        </div>

        <div v-else class="overflow-x-auto">
          <table class="w-full text-sm">
            <thead>
              <tr class="bg-slate-50 dark:bg-slate-800/60 text-slate-500 dark:text-slate-400 text-[11px] font-black uppercase tracking-wider">
                <th class="px-6 py-3.5 text-left">Classe</th>
                <th class="px-6 py-3.5 text-left">Matière</th>
                <th class="px-6 py-3.5 text-center">Coef.</th>
                <th class="px-6 py-3.5 text-center">Évaluations</th>
                <th class="px-6 py-3.5 text-center">Notes saisies</th>
                <th class="px-6 py-3.5 text-center">Élèves</th>
                <th class="px-6 py-3.5 text-center">Action</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800/70">
              <tr
                v-for="c in cours"
                :key="c.classe_matiere_id"
                class="hover:bg-slate-50/80 dark:hover:bg-slate-800/40 transition-colors"
              >
                <td class="px-6 py-4 font-bold text-slate-700 dark:text-slate-300">{{ c.classe }}</td>
                <td class="px-6 py-4">
                  <div class="flex items-center gap-2">
                    <span class="inline-flex px-2 py-0.5 rounded-md text-[10px] font-black bg-emerald-100/70 dark:bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 border border-emerald-200/60 dark:border-emerald-500/20">
                      {{ c.code }}
                    </span>
                    <span class="font-bold text-slate-700 dark:text-slate-300">{{ c.matiere }}</span>
                  </div>
                </td>
                <td class="px-6 py-4 text-center font-black text-slate-600 dark:text-slate-300">{{ c.coefficient }}</td>
                <td class="px-6 py-4 text-center text-slate-500 dark:text-slate-400">{{ c.nb_evaluations }}</td>
                <td class="px-6 py-4 text-center">
                  <span class="font-bold" :class="c.notes_saisies === c.eleves ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400'">
                    {{ c.notes_saisies }}
                  </span>
                  <span class="text-slate-400 dark:text-slate-500"> / {{ c.eleves }}</span>
                </td>
                <td class="px-6 py-4 text-center text-slate-500 dark:text-slate-400">{{ c.eleves }}</td>
                <td class="px-6 py-4 text-center">
                  <button
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-gradient-to-r from-blue-500 to-indigo-600 text-white text-xs font-bold shadow-md shadow-blue-600/20 hover:shadow-blue-600/35 transition-shadow"
                    @click="allerNotes(c.classe_id, c.matiere_id)"
                  >
                    Saisir
                    <ArrowRight class="w-3.5 h-3.5" />
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </motion.div>
    </template>
  </div>
</template>
