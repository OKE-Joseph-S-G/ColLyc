<script setup>
import { onMounted } from 'vue'
import { useComptabilite } from '../../composables/useComptabilite.js'
import { AlertTriangle, Send, Loader2 } from '@lucide/vue'

const {
  etat, fmt, fmtCourt, chargerImpayes, relancerImpayes,
  pageImpayesPrecedente, pageImpayesSuivante,
} = useComptabilite()

onMounted(chargerImpayes)
</script>

<template>
  <div class="space-y-5">
    <div class="flex flex-wrap items-center gap-3">
      <select v-model="etat.filtreClasse" class="px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none" @change="etat.pageImpayes = 1; chargerImpayes()">
        <option value="">Toutes les classes</option>
        <option v-for="c in etat.classes" :key="c.id" :value="c.id">{{ c.nom }}</option>
      </select>
      <div class="rounded-xl bg-red-50 dark:bg-red-500/10 border border-red-200 dark:border-red-500/30 px-4 py-2.5 text-sm font-bold text-red-700 dark:text-red-300">
        Reste dû : {{ fmt(etat.totalRestant) }}
      </div>
      <button
        class="inline-flex items-center gap-2 rounded-xl bg-amber-500 hover:bg-amber-600 px-4 py-2.5 text-sm font-bold text-white transition-colors disabled:opacity-60"
        :disabled="etat.rappelEnCours"
        @click="relancerImpayes()"
      >
        <Loader2 v-if="etat.rappelEnCours" class="w-4 h-4 animate-spin" /><Send v-else class="w-4 h-4" /> Relancer toutes les familles
      </button>
    </div>

    <div v-if="etat.chargement && etat.impayes.length === 0" class="flex justify-center py-12">
      <Loader2 class="w-8 h-8 text-emerald-500 animate-spin" />
    </div>
    <div v-else-if="etat.impayes.length === 0" class="rounded-3xl border border-dashed border-slate-300 dark:border-slate-700 bg-white/50 dark:bg-slate-900/50 p-16 text-center">
      <AlertTriangle class="w-7 h-7 text-slate-400 mx-auto mb-3" />
      <p class="text-slate-600 dark:text-slate-300 font-bold">Aucun impayé pour cette sélection.</p>
    </div>
    <div v-else class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl overflow-hidden">
      <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
          <thead class="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-500 uppercase tracking-wider">
            <tr>
              <th class="px-4 py-3.5">Matricule</th>
              <th class="px-4 py-3.5">Élève</th>
              <th class="px-4 py-3.5">Classe</th>
              <th class="px-4 py-3.5 text-right">Attendu</th>
              <th class="px-4 py-3.5 text-right">Payé</th>
              <th class="px-4 py-3.5 text-right">Restant</th>
              <th class="px-4 py-3.5 text-center">Relance</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
            <tr v-for="i in etat.impayes" :key="i.eleve_id" class="hover:bg-amber-50/40 dark:hover:bg-amber-500/5 transition-colors">
              <td class="px-4 py-3 text-xs text-slate-400">{{ i.matricule }}</td>
              <td class="px-4 py-3 font-bold text-slate-900 dark:text-white">{{ i.nom }} {{ i.prenoms }}</td>
              <td class="px-4 py-3 text-slate-500 dark:text-slate-400">{{ i.classe ?? '—' }}</td>
              <td class="px-4 py-3 text-right tabular-nums text-slate-600 dark:text-slate-300">{{ fmtCourt(i.total_frais) }}</td>
              <td class="px-4 py-3 text-right tabular-nums text-emerald-600 dark:text-emerald-400">{{ fmtCourt(i.paye) }}</td>
              <td class="px-4 py-3 text-right tabular-nums font-black text-red-600 dark:text-red-400">{{ fmtCourt(i.restant) }}</td>
              <td class="px-4 py-3 text-center">
                <button
                  class="inline-flex items-center gap-1 rounded-lg border border-amber-200 dark:border-amber-500/30 px-2.5 py-1.5 text-[11px] font-bold text-amber-700 dark:text-amber-300 hover:bg-amber-50 dark:hover:bg-amber-500/10 transition-colors disabled:opacity-50"
                  :disabled="etat.rappelEnCours"
                  @click="relancerImpayes(i.eleve_id)"
                >
                  <Send class="w-3 h-3" /> Relancer
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <div class="flex items-center justify-between px-4 py-3 border-t border-slate-100 dark:border-slate-800 text-xs font-bold text-slate-500">
        <span>Page {{ etat.metaImpayes.page ?? etat.pageImpayes }} / {{ etat.metaImpayes.derniere_page ?? 1 }} · {{ etat.metaImpayes.total ?? etat.impayes.length }} élève(s)</span>
        <div class="flex gap-2">
          <button class="rounded-lg border border-slate-200 dark:border-slate-700 px-3 py-1.5 disabled:opacity-40" :disabled="etat.pageImpayes <= 1" @click="pageImpayesPrecedente">Précédent</button>
          <button class="rounded-lg border border-slate-200 dark:border-slate-700 px-3 py-1.5 disabled:opacity-40" :disabled="etat.pageImpayes >= (etat.metaImpayes.derniere_page ?? 1)" @click="pageImpayesSuivante">Suivant</button>
        </div>
      </div>
    </div>
  </div>
</template>
