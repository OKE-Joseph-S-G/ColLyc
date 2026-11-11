<script setup>
import { onMounted } from 'vue'
import { useComptabilite } from '../../composables/useComptabilite.js'
import { TrendingDown, Plus, Trash2, Loader2 } from '@lucide/vue'

const {
  etat, fmt, fmtCourt, jourCourt, libelleMode,
  chargerDepenses, ouvrirDepense, supprimerDepense,
} = useComptabilite()

onMounted(chargerDepenses)
</script>

<template>
  <div class="space-y-5">
    <div class="flex flex-wrap items-end gap-3">
      <label class="block">
        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Du</span>
        <input v-model="etat.filtreDepense.date_debut" type="date" class="mt-1 block px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none" />
      </label>
      <label class="block">
        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Au</span>
        <input v-model="etat.filtreDepense.date_fin" type="date" class="mt-1 block px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none" />
      </label>
      <label class="block">
        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Catégorie</span>
        <select v-model="etat.filtreDepense.categorie" class="mt-1 block px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none">
          <option value="">Toutes</option>
          <option v-for="c in etat.categories" :key="c.value" :value="c.value">{{ c.label }}</option>
        </select>
      </label>
      <button class="inline-flex items-center gap-2 rounded-xl border border-slate-200 dark:border-slate-700 px-4 py-2.5 text-sm font-bold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors" @click="chargerDepenses">
        Filtrer
      </button>
      <button class="inline-flex items-center gap-2 rounded-xl bg-red-600 hover:bg-red-700 px-4 py-2.5 text-sm font-bold text-white transition-colors" @click="ouvrirDepense">
        <Plus class="w-4 h-4" /> Nouvelle dépense
      </button>
    </div>

    <div class="grid gap-4 sm:grid-cols-2">
      <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
        <div class="text-xs font-bold uppercase tracking-wider text-slate-400">Total sur la sélection</div>
        <div class="mt-2 text-2xl font-black text-red-600 dark:text-red-400 tabular-nums">{{ fmt(etat.depensesResume.total) }}</div>
      </div>
      <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
        <div class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-2">Par catégorie</div>
        <div v-if="etat.depensesResume.par_categorie.length === 0" class="text-sm text-slate-400">Aucune dépense sur la période.</div>
        <div v-else class="space-y-1.5 max-h-28 overflow-y-auto">
          <div v-for="c in etat.depensesResume.par_categorie" :key="c.categorie" class="flex items-center justify-between text-sm">
            <span class="text-slate-600 dark:text-slate-300">{{ c.libelle }}</span>
            <span class="font-bold tabular-nums text-slate-900 dark:text-white">{{ fmtCourt(c.total) }}</span>
          </div>
        </div>
      </div>
    </div>

    <div v-if="etat.chargement && etat.depenses.length === 0" class="flex justify-center py-12">
      <Loader2 class="w-8 h-8 text-emerald-500 animate-spin" />
    </div>
    <div v-else-if="etat.depenses.length === 0" class="rounded-3xl border border-dashed border-slate-300 dark:border-slate-700 bg-white/50 dark:bg-slate-900/50 p-16 text-center">
      <TrendingDown class="w-7 h-7 text-slate-400 mx-auto mb-3" />
      <p class="text-slate-600 dark:text-slate-300 font-bold">Aucune dépense enregistrée.</p>
    </div>
    <div v-else class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl overflow-hidden">
      <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
          <thead class="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-500 uppercase tracking-wider">
            <tr>
              <th class="px-4 py-3.5">Date</th>
              <th class="px-4 py-3.5">Catégorie</th>
              <th class="px-4 py-3.5">Libellé</th>
              <th class="px-4 py-3.5">Mode</th>
              <th class="px-4 py-3.5">Auteur</th>
              <th class="px-4 py-3.5 text-right">Montant</th>
              <th class="px-4 py-3.5 text-center">Action</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
            <tr v-for="d in etat.depenses" :key="d.id" class="hover:bg-red-50/30 dark:hover:bg-red-500/5 transition-colors">
              <td class="px-4 py-3 tabular-nums text-slate-500 dark:text-slate-400">{{ jourCourt(d.date_depense) }}</td>
              <td class="px-4 py-3">
                <span class="inline-flex px-2.5 py-0.5 rounded-full text-[10px] font-black bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-700">
                  {{ d.categorie_libelle }}
                </span>
              </td>
              <td class="px-4 py-3 font-bold text-slate-900 dark:text-white">
                {{ d.libelle }}
                <span v-if="d.reference" class="block text-[11px] font-normal text-slate-400">Réf. {{ d.reference }}</span>
              </td>
              <td class="px-4 py-3 text-slate-500 dark:text-slate-400">{{ libelleMode(d.mode_paiement) }}</td>
              <td class="px-4 py-3 text-xs text-slate-400">{{ d.auteur ?? '—' }}</td>
              <td class="px-4 py-3 text-right font-black text-red-600 dark:text-red-400 tabular-nums">-{{ fmtCourt(d.montant) }}</td>
              <td class="px-4 py-3 text-center">
                <button class="p-2 rounded-xl text-slate-400 hover:text-red-500 hover:bg-red-100 dark:hover:bg-red-500/10 transition-colors" title="Supprimer" @click="supprimerDepense(d)">
                  <Trash2 class="w-4 h-4" />
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>
