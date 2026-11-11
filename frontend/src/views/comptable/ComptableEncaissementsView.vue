<script setup>
import { onMounted } from 'vue'
import { useComptabilite } from '../../composables/useComptabilite.js'
import { Receipt, Search, Download, Plus, Loader2 } from '@lucide/vue'

const {
  etat, fmtCourt, jourCourt, libelleMode, paiementsFiltres,
  chargerPaiements, ouvrirPaiement, telechargerRecu,
} = useComptabilite()

onMounted(chargerPaiements)
</script>

<template>
  <div class="space-y-5">
    <div class="flex flex-wrap gap-3 items-center">
      <select v-model="etat.filtreClasse" class="px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none" @change="chargerPaiements">
        <option value="">Toutes les classes</option>
        <option v-for="c in etat.classes" :key="c.id" :value="c.id">{{ c.nom }}</option>
      </select>
      <div class="relative">
        <Search class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
        <input v-model="etat.rechercheEleve" placeholder="Rechercher un élève..." class="pl-9 pr-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none w-64" />
      </div>
      <button
        class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white transition-colors"
        @click="ouvrirPaiement"
      >
        <Plus class="w-4 h-4" /> Encaisser un paiement
      </button>
    </div>

    <div v-if="etat.chargement && etat.paiements.length === 0" class="flex justify-center py-12">
      <Loader2 class="w-8 h-8 text-emerald-500 animate-spin" />
    </div>
    <div v-else-if="paiementsFiltres.length === 0" class="rounded-3xl border border-dashed border-slate-300 dark:border-slate-700 bg-white/50 dark:bg-slate-900/50 p-16 text-center">
      <Receipt class="w-7 h-7 text-slate-400 mx-auto mb-3" />
      <p class="text-slate-600 dark:text-slate-300 font-bold">Aucun paiement enregistré.</p>
    </div>
    <div v-else class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl overflow-hidden">
      <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
          <thead class="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-500 uppercase tracking-wider">
            <tr>
              <th class="px-4 py-3.5">Date</th>
              <th class="px-4 py-3.5">Élève</th>
              <th class="px-4 py-3.5">Frais</th>
              <th class="px-4 py-3.5">Mode</th>
              <th class="px-4 py-3.5 text-right">Montant</th>
              <th class="px-4 py-3.5">Reçu</th>
              <th class="px-4 py-3.5 text-center">Action</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
            <tr v-for="p in paiementsFiltres" :key="p.id" class="hover:bg-emerald-50/40 dark:hover:bg-emerald-500/5 transition-colors">
              <td class="px-4 py-3 tabular-nums text-slate-500 dark:text-slate-400">{{ jourCourt(p.date_paiement) }}</td>
              <td class="px-4 py-3">
                <div class="font-bold text-slate-900 dark:text-white">{{ p.eleve_nom }}</div>
                <div class="text-[11px] text-slate-400">{{ p.matricule }}</div>
              </td>
              <td class="px-4 py-3 text-slate-600 dark:text-slate-300">{{ p.frais_libelle }}</td>
              <td class="px-4 py-3 text-slate-500 dark:text-slate-400">{{ libelleMode(p.mode_paiement) }}</td>
              <td class="px-4 py-3 text-right font-black text-emerald-600 dark:text-emerald-400 tabular-nums">{{ fmtCourt(p.montant) }}</td>
              <td class="px-4 py-3 text-xs text-slate-400">{{ p.recu_numero }}</td>
              <td class="px-4 py-3 text-center">
                <button class="p-2 rounded-xl text-slate-400 hover:text-emerald-600 hover:bg-emerald-100 dark:hover:bg-emerald-500/10 transition-colors" title="Télécharger le reçu" @click="telechargerRecu(p.id)">
                  <Download class="w-4 h-4" />
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>
