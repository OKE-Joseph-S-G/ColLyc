<script setup>
import { useEspaceParent } from '../../composables/useEspaceParent.js'
import { Wallet, Receipt, Store } from '@lucide/vue'

const {
  etat, initiale, formatMontant, recuDeFrais, imprimerRecu, paiementsRegles,
} = useEspaceParent()
</script>

<template>
  <div class="space-y-5">
    <div v-for="eleve in etat.enfants" :key="eleve.id" class="rounded-3xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm overflow-hidden">
      <div class="p-6 border-b border-slate-100 dark:border-slate-800 flex items-center gap-4">
        <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-emerald-500 to-teal-600 text-white flex items-center justify-center font-black text-lg shadow-md shadow-emerald-600/20 shrink-0">
          {{ initiale(eleve) }}
        </div>
        <div class="min-w-0 flex-1">
          <h3 class="text-base font-black text-slate-900 dark:text-white truncate">{{ eleve.prenoms }} {{ eleve.nom }}</h3>
          <p class="text-xs text-slate-400 dark:text-slate-500 font-semibold">Matricule {{ eleve.matricule }}</p>
        </div>
        <div v-if="etat.fraisParEnfant[eleve.id]" class="text-right shrink-0">
          <div class="text-[10px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500">Année</div>
          <div class="text-sm font-black text-slate-700 dark:text-slate-300">{{ etat.fraisParEnfant[eleve.id].annee_scolaire }}</div>
        </div>
      </div>
      <div class="p-6">
        <div v-if="!etat.fraisParEnfant[eleve.id]" class="text-center py-8 text-sm text-slate-400 dark:text-slate-500">
          Aucune donnée de scolarité disponible.
        </div>
        <template v-else>
          <div class="overflow-x-auto rounded-2xl border border-slate-200 dark:border-slate-700">
            <table class="w-full text-sm">
              <thead>
                <tr class="bg-slate-50 dark:bg-slate-800/60 text-slate-500 dark:text-slate-400 text-[11px] font-black uppercase tracking-wider">
                  <th class="px-4 py-3 text-left">Libellé</th>
                  <th class="px-4 py-3 text-right">Montant</th>
                  <th class="px-4 py-3 text-right">Payé</th>
                  <th class="px-4 py-3 text-right">Restant</th>
                  <th class="px-4 py-3 text-center">Action</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="f in etat.fraisParEnfant[eleve.id].frais" :key="f.frais_id" class="border-t border-slate-100 dark:border-slate-800">
                  <td class="px-4 py-3 font-bold text-slate-700 dark:text-slate-300">
                    {{ f.libelle }}
                    <span v-if="f.obligatoire" class="ml-1.5 text-[10px] font-bold text-red-500 dark:text-red-400 uppercase">Obligatoire</span>
                    <span v-if="f.echeance" class="block text-[11px] font-semibold text-slate-400 dark:text-slate-500 mt-0.5">Échéance : {{ f.echeance }}</span>
                  </td>
                  <td class="px-4 py-3 text-right text-slate-600 dark:text-slate-300 font-semibold">{{ formatMontant(f.montant) }}</td>
                  <td class="px-4 py-3 text-right font-bold" :class="f.paye > 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400 dark:text-slate-500'">{{ formatMontant(f.paye) }}</td>
                  <td class="px-4 py-3 text-right font-bold" :class="f.restant > 0 ? 'text-red-600 dark:text-red-400' : 'text-emerald-600 dark:text-emerald-400'">{{ formatMontant(f.restant) }}</td>
                  <td class="px-4 py-3 text-center">
                    <div class="flex items-center justify-center gap-1.5">
                      <span v-if="f.restant > 0" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-amber-100 dark:bg-amber-500/10 text-amber-700 dark:text-amber-400 text-xs font-bold">
                        <Store class="w-3.5 h-3.5" /> À régler à l'école
                      </span>
                      <button
                        v-if="recuDeFrais(eleve.id, f)"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-blue-100 dark:bg-blue-500/10 text-blue-700 dark:text-blue-400 text-xs font-bold hover:bg-blue-200 dark:hover:bg-blue-500/20 transition-colors"
                        title="Imprimer le reçu"
                        @click="imprimerRecu(recuDeFrais(eleve.id, f).id)"
                      >
                        <Receipt class="w-3.5 h-3.5" /> Reçu
                      </button>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <div v-if="paiementsRegles(eleve.id).length" class="mt-5">
            <div class="text-xs font-black uppercase tracking-widest text-slate-400 dark:text-slate-500 mb-3">Historique des paiements</div>
            <div class="space-y-2">
              <div v-for="paiement in paiementsRegles(eleve.id)" :key="paiement.id" class="flex items-center gap-3 rounded-xl border border-slate-200 dark:border-slate-700 p-3.5">
                <div class="w-9 h-9 rounded-lg flex items-center justify-center shrink-0 bg-emerald-100 dark:bg-emerald-500/10 text-emerald-600 dark:text-emerald-400">
                  <Receipt class="w-4 h-4" />
                </div>
                <div class="min-w-0 flex-1">
                  <div class="text-sm font-bold text-slate-800 dark:text-slate-200">{{ paiement.frais_libelle }}</div>
                  <div class="text-xs text-slate-400 dark:text-slate-500">{{ paiement.recu_numero }} · {{ paiement.mode_paiement }}</div>
                </div>
                <div class="text-right shrink-0">
                  <div class="text-sm font-black text-slate-700 dark:text-slate-300">{{ formatMontant(paiement.montant) }}</div>
                  <span class="inline-flex rounded-full px-2 py-0.5 text-[10px] font-bold bg-emerald-100 dark:bg-emerald-500/10 text-emerald-700 dark:text-emerald-400">
                    Payé
                  </span>
                </div>
              </div>
            </div>
          </div>
        </template>
      </div>
    </div>

    <div v-if="etat.enfants.length === 0 && !etat.chargement" class="rounded-3xl border border-dashed border-slate-300 dark:border-slate-700 p-10 text-center">
      <Wallet class="w-10 h-10 text-slate-300 dark:text-slate-600 mx-auto mb-3" />
      <p class="text-slate-600 dark:text-slate-300 font-bold">Aucun enfant rattaché à ce compte.</p>
      <p class="text-sm text-slate-400 dark:text-slate-500 mt-1">Contactez la direction pour lier votre profil à un élève.</p>
    </div>
  </div>
</template>
