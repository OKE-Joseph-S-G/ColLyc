<script setup>
import { computed, onMounted, ref } from 'vue'
import { motion, AnimatePresence } from 'motion-v'
import { api } from '../services/api.js'
import { toastErreur } from '../stores/toasts.js'
import { ClipboardList, GraduationCap, School, Users, Loader2, Calculator } from '@lucide/vue'

const fiches = ref([])
const chargement = ref(true)
const coursIdActif = ref('')

const coursActif = computed(() => fiches.value.find(c => c.classe_matiere_id === Number(coursIdActif.value)) ?? fiches.value[0])

onMounted(async () => {
  try {
    const res = await api.get('/espace-prof/fiche-de-notes')
    fiches.value = res.data ?? []
    if (fiches.value.length) coursIdActif.value = String(fiches.value[0].classe_matiere_id)
  } catch (e) {
    toastErreur(e.message)
  } finally {
    chargement.value = false
  }
})

function valeurTrimestre (eleveLigne, trimestreId, champ) {
  const t = eleveLigne.par_trimestre?.[trimestreId]
  if (!t) return null
  return t[champ]
}

function moyClass (val) {
  if (val === null || val === undefined) return 'text-slate-400 dark:text-slate-600'
  const n = Number(val)
  if (n < 10) return 'text-red-600 dark:text-red-400 font-black'
  if (n >= 14) return 'text-emerald-600 dark:text-emerald-400 font-black'
  return 'text-amber-600 dark:text-amber-400 font-black'
}

function afficher (val) {
  if (val === null || val === undefined) return '—'
  return Number(val).toFixed(2)
}
</script>

<template>
  <div class="space-y-6">
    <div>
      <div class="flex items-center gap-3">
        <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-emerald-500 to-teal-600 text-white flex items-center justify-center shadow-lg shadow-emerald-600/25">
          <ClipboardList class="w-6 h-6" />
        </div>
        <div>
          <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-slate-900 dark:text-white">Ma fiche de notes</h1>
          <p class="text-slate-500 dark:text-slate-400 mt-0.5 text-sm font-medium">Vos cours — moyennes d'interrogations, devoirs et moyenne matière par trimestre.</p>
        </div>
      </div>
    </div>

    <AnimatePresence mode="wait">
      <motion.div
        v-if="chargement"
        :key="'chargement'"
        :initial="{ opacity: 0 }" :animate="{ opacity: 1 }" :exit="{ opacity: 0 }"
        class="rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 p-16 flex flex-col items-center gap-3 shadow-sm"
      >
        <Loader2 class="w-9 h-9 text-emerald-500 animate-spin" />
        <p class="text-sm text-slate-500 dark:text-slate-400 font-medium">Chargement de votre fiche…</p>
      </motion.div>

      <motion.div
        v-else-if="fiches.length === 0"
        :key="'vide'"
        :initial="{ opacity: 0 }" :animate="{ opacity: 1 }" :exit="{ opacity: 0 }"
        class="rounded-3xl border border-dashed border-slate-300 dark:border-slate-700 bg-white/50 dark:bg-slate-900/50 p-16 text-center"
      >
        <div class="w-14 h-14 rounded-2xl bg-gradient-to-br from-slate-100 to-slate-200 dark:from-slate-800 dark:to-slate-700 flex items-center justify-center mx-auto mb-3">
          <GraduationCap class="w-7 h-7 text-slate-400 dark:text-slate-500" />
        </div>
        <p class="text-slate-600 dark:text-slate-300 font-bold">Aucun cours ne vous est affecté</p>
        <p class="text-xs text-slate-400 dark:text-slate-500 mt-1">Contactez la direction pour configurer vos classes et matières.</p>
      </motion.div>

      <motion.div
        v-else-if="coursActif"
        :key="'fiche'"
        :initial="{ opacity: 0, y: 20 }" :animate="{ opacity: 1, y: 0 }" :exit="{ opacity: 0, y: -10 }"
        :transition="{ type: 'spring', stiffness: 140, damping: 20 }"
        class="space-y-5"
      >
        <!-- Sélecteur de cours -->
        <div class="flex flex-wrap gap-2">
          <motion.button
            v-for="c in fiches"
            :key="c.classe_matiere_id"
            @click="coursIdActif = String(c.classe_matiere_id)"
            :while-tap="{ scale: 0.97 }"
            class="inline-flex items-center gap-2 px-4 py-2.5 rounded-2xl text-xs font-black border transition-all"
            :class="coursActif.classe_matiere_id === c.classe_matiere_id
              ? 'bg-gradient-to-r from-emerald-500 to-teal-600 text-white border-transparent shadow-lg shadow-emerald-600/25'
              : 'bg-white dark:bg-slate-900 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-800 hover:border-emerald-300 dark:hover:border-emerald-500/40'"
          >
            <School class="w-4 h-4" />
            {{ c.classe }} — {{ c.matiere }}
            <span class="opacity-70">Coef {{ c.coefficient }}</span>
          </motion.button>
        </div>

        <!-- En-tête du cours -->
        <div class="rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm p-5 flex flex-wrap items-center justify-between gap-3">
          <div>
            <div class="font-black text-slate-900 dark:text-white text-lg">{{ coursActif.classe }} — {{ coursActif.matiere }}</div>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">{{ coursActif.nb_eleves }} élève(s) · Coefficient {{ coursActif.coefficient }} · Moy = (In x 1 + Dev x 2) ÷ 3</p>
          </div>
          <div class="flex items-center gap-2 px-4 py-2.5 rounded-2xl glass border border-white/40 dark:border-slate-800">
            <Users class="w-4 h-4 text-emerald-500" />
            <span class="text-xs font-bold text-slate-600 dark:text-slate-300">{{ coursActif.nb_eleves }} élèves</span>
          </div>
        </div>

        <!-- Tableau des notes -->
        <div class="rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm overflow-hidden">
          <div class="overflow-x-auto">
            <table class="w-full text-xs min-w-[700px]">
              <thead>
                <tr class="border-b border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-800/60">
                  <th class="px-4 py-3 text-left font-black text-slate-500 dark:text-slate-400 uppercase tracking-wider w-52 sticky left-0 bg-slate-50 dark:bg-slate-800 z-10 border-r border-slate-200 dark:border-slate-700">Élève</th>
                  <template v-for="t in coursActif.trimestres" :key="'t'+t.id">
                    <th class="px-3 py-2 text-center font-black text-blue-600 dark:text-blue-400 bg-blue-50/60 dark:bg-blue-500/5 border-l border-blue-100 dark:border-blue-500/10 min-w-16" :colspan="3">
                      <span class="inline-flex items-center gap-1.5">
                        <Calculator class="w-3.5 h-3.5" />
                        T{{ t.numero }}
                        <span v-if="t.actif" class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse inline-block"></span>
                      </span>
                    </th>
                  </template>
                </tr>
                <tr class="border-b border-slate-200 dark:border-slate-800">
                  <th class="px-4 py-2 text-left font-bold text-slate-400 dark:text-slate-500 text-[10px] uppercase tracking-wider sticky left-0 bg-white dark:bg-slate-900 border-r border-slate-200 dark:border-slate-700">Matricule — Nom Prénoms</th>
                  <template v-for="t in coursActif.trimestres" :key="'h'+t.id">
                    <th class="px-2 py-2 text-center font-black text-blue-700 dark:text-blue-300 bg-blue-50 dark:bg-blue-500/10 border-l border-blue-200 dark:border-blue-500/20 min-w-14">Int</th>
                    <th class="px-2 py-2 text-center font-black text-purple-700 dark:text-purple-300 bg-purple-50 dark:bg-purple-500/10 border-l border-purple-200 dark:border-purple-500/20 min-w-14">Dev</th>
                    <th class="px-2 py-2 text-center font-black text-emerald-600 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-500/10 border-l-2 border-emerald-300 dark:border-emerald-500/30 min-w-14">Moy</th>
                  </template>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                <tr
                  v-for="(eleveLigne, i) in coursActif.eleves"
                  :key="eleveLigne.inscription_id"
                  class="hover:bg-slate-50/70 dark:hover:bg-slate-800/30 transition-colors"
                >
                  <td class="px-4 py-2.5 sticky left-0 bg-white dark:bg-slate-900 border-r border-slate-200 dark:border-slate-800 z-10">
                    <div class="font-black text-slate-900 dark:text-white text-xs leading-tight truncate w-44 max-w-44" :title="eleveLigne.nom + ' ' + (eleveLigne.prenoms || '')">{{ eleveLigne.nom }} {{ eleveLigne.prenoms }}</div>
                    <div class="text-[10px] text-slate-400 dark:text-slate-500 font-semibold">{{ eleveLigne.matricule || '' }}</div>
                  </td>
                  <template v-for="t in coursActif.trimestres" :key="'v'+eleveLigne.inscription_id+'-'+t.id">
                    <td class="px-2 py-2 text-center bg-blue-50/20 dark:bg-blue-500/[0.04] border-l border-blue-100 dark:border-blue-500/10 tabular-nums">
                      <span :class="moyClass(valeurTrimestre(eleveLigne, t.id, 'moy_interro'))">{{ afficher(valeurTrimestre(eleveLigne, t.id, 'moy_interro')) }}</span>
                    </td>
                    <td class="px-2 py-2 text-center bg-purple-50/20 dark:bg-purple-500/[0.04] border-l border-purple-100 dark:border-purple-500/10 tabular-nums">
                      <span :class="moyClass(valeurTrimestre(eleveLigne, t.id, 'moy_devoir'))">{{ afficher(valeurTrimestre(eleveLigne, t.id, 'moy_devoir')) }}</span>
                    </td>
                    <td class="px-2 py-2 text-center bg-emerald-50 dark:bg-emerald-500/10 border-l-2 border-emerald-300 dark:border-emerald-500/30 tabular-nums">
                      <span :class="moyClass(valeurTrimestre(eleveLigne, t.id, 'moyenne'))">{{ afficher(valeurTrimestre(eleveLigne, t.id, 'moyenne')) }}</span>
                    </td>
                  </template>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </motion.div>
    </AnimatePresence>
  </div>
</template>