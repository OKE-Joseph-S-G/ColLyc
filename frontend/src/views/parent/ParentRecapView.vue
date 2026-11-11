<script setup>
import { useEspaceParent } from '../../composables/useEspaceParent.js'
import { FileCheck, Download } from '@lucide/vue'

const { etat, initiale, moyenneColor, mentionColor, telechargerRecapPdf } = useEspaceParent()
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
        <button
          v-if="etat.recapParEnfant[eleve.id]"
          class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 text-white text-sm font-bold shadow-lg shadow-emerald-600/20 hover:shadow-emerald-600/35 transition-shadow shrink-0"
          @click="telechargerRecapPdf(eleve.id)"
        >
          <Download class="w-4 h-4" /> PDF
        </button>
      </div>
      <div class="p-6">
        <div v-if="!etat.recapParEnfant[eleve.id]" class="text-center py-8">
          <FileCheck class="w-10 h-10 text-slate-300 dark:text-slate-600 mx-auto mb-3" />
          <p class="text-sm text-slate-400 dark:text-slate-500">Aucun récapitulatif disponible.</p>
        </div>
        <template v-else>
          <div class="flex items-center gap-4 mb-5">
            <div>
              <div class="text-[10px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500">Moyenne annuelle</div>
              <div class="mt-1 flex items-baseline gap-1.5">
                <span class="text-3xl font-black" :class="moyenneColor(etat.recapParEnfant[eleve.id].moyenne_annuelle)">
                  {{ Number(etat.recapParEnfant[eleve.id].moyenne_annuelle).toFixed(2) }}
                </span>
                <span class="text-xs font-bold text-slate-400 dark:text-slate-500">/ 20</span>
              </div>
            </div>
            <div class="w-px h-12 bg-slate-200 dark:bg-slate-700"></div>
            <div>
              <div class="text-[10px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500">Année scolaire</div>
              <div class="text-lg font-black text-slate-700 dark:text-slate-300 mt-1">{{ etat.recapParEnfant[eleve.id].annee_scolaire }}</div>
            </div>
          </div>
          <div class="overflow-x-auto rounded-2xl border border-slate-200 dark:border-slate-700">
            <table class="w-full text-sm">
              <thead>
                <tr class="bg-slate-50 dark:bg-slate-800/60 text-slate-500 dark:text-slate-400 text-[11px] font-black uppercase tracking-wider">
                  <th class="px-4 py-3 text-center">Trimestre</th>
                  <th class="px-4 py-3 text-center">Moyenne</th>
                  <th class="px-4 py-3 text-center">Rang</th>
                  <th class="px-4 py-3 text-center">Effectif</th>
                  <th class="px-4 py-3 text-center">Mention</th>
                  <th class="px-4 py-3 text-center">Décision</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="tri in etat.recapParEnfant[eleve.id].trimestres" :key="tri.trimestre" class="border-t border-slate-100 dark:border-slate-800">
                  <td class="px-4 py-3 text-center font-black text-slate-700 dark:text-slate-300">T{{ tri.trimestre }}</td>
                  <td class="px-4 py-3 text-center font-black" :class="moyenneColor(tri.moyenne_generale)">{{ Number(tri.moyenne_generale).toFixed(2) }}</td>
                  <td class="px-4 py-3 text-center font-bold text-slate-600 dark:text-slate-300">{{ tri.rang }}<sup>e</sup></td>
                  <td class="px-4 py-3 text-center text-slate-500 dark:text-slate-400">{{ tri.effectif_classe }}</td>
                  <td class="px-4 py-3 text-center">
                    <span class="inline-flex rounded-full px-2.5 py-1 text-[11px] font-bold" :class="mentionColor(tri.mention)">
                      {{ tri.mention ?? 'Non classé' }}
                    </span>
                  </td>
                  <td class="px-4 py-3 text-center text-sm font-bold text-slate-600 dark:text-slate-300">{{ tri.decision }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </template>
      </div>
    </div>

    <div v-if="etat.enfants.length === 0 && !etat.chargement" class="rounded-3xl border border-dashed border-slate-300 dark:border-slate-700 p-10 text-center">
      <FileCheck class="w-10 h-10 text-slate-300 dark:text-slate-600 mx-auto mb-3" />
      <p class="text-slate-600 dark:text-slate-300 font-bold">Aucun enfant rattaché à ce compte.</p>
      <p class="text-sm text-slate-400 dark:text-slate-500 mt-1">Contactez la direction pour lier votre profil à un élève.</p>
    </div>
  </div>
</template>
