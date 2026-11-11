<script setup>
import { AnimatePresence, motion } from 'motion-v'
import { useEspaceParent } from '../../composables/useEspaceParent.js'
import {
  Users, FileText, ChevronDown, Download, Loader2, School, BarChart2,
} from '@lucide/vue'
import UiModal from '../../components/ui/UiModal.vue'

const {
  etat, initiale, moyenneColor, mentionColor,
  voirBulletins, voirDetail, ouvrirPdf,
} = useEspaceParent()
</script>

<template>
  <div class="space-y-6">
    <div v-if="etat.enfants.length" class="grid md:grid-cols-2 gap-5">
      <motion.div
        v-for="(eleve, i) in etat.enfants"
        :key="eleve.id"
        :initial="{ opacity: 0, y: 20 }"
        :animate="{ opacity: 1, y: 0 }"
        :transition="{ delay: i * 0.08 }"
        class="rounded-3xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm overflow-hidden"
      >
        <div class="p-6">
          <div class="flex items-start gap-4">
            <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-emerald-500 to-teal-600 text-white flex items-center justify-center font-black text-lg shadow-md shadow-emerald-600/20 shrink-0">
              {{ initiale(eleve) }}
            </div>
            <div class="min-w-0 flex-1">
              <h3 class="text-base font-black text-slate-900 dark:text-white truncate">{{ eleve.prenoms }} {{ eleve.nom }}</h3>
              <p class="text-xs text-slate-400 dark:text-slate-500 font-semibold mt-0.5">Matricule {{ eleve.matricule }}</p>
              <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 flex items-center gap-1.5">
                <School class="w-3.5 h-3.5" /> {{ eleve.classe ?? 'Non inscrit(e)' }}
              </p>
            </div>
          </div>

          <div v-if="eleve.dernier_bulletin" class="mt-5 rounded-2xl bg-slate-50 dark:bg-slate-800/60 border border-slate-100 dark:border-slate-700 p-4">
            <div class="flex items-center justify-between gap-3">
              <div>
                <div class="text-[10px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500">Dernier bulletin</div>
                <div class="mt-1 flex items-baseline gap-2">
                  <span class="text-3xl font-black" :class="moyenneColor(eleve.dernier_bulletin.moyenne_generale)">
                    {{ Number(eleve.dernier_bulletin.moyenne_generale).toFixed(2) }}
                  </span>
                  <span class="text-xs font-bold text-slate-400 dark:text-slate-500">/ 20</span>
                </div>
              </div>
              <div class="text-right">
                <span class="text-sm font-black text-slate-700 dark:text-slate-300">{{ eleve.dernier_bulletin.rang }}<sup>e</sup> / {{ eleve.dernier_bulletin.effectif_classe }}</span>
                <div class="mt-1">
                  <span class="inline-flex rounded-full px-2.5 py-1 text-[11px] font-bold" :class="mentionColor(eleve.dernier_bulletin.mention)">
                    {{ eleve.dernier_bulletin.mention ?? 'Non classé' }}
                  </span>
                </div>
              </div>
            </div>
          </div>
          <div v-else class="mt-5 rounded-2xl bg-slate-50 dark:bg-slate-800/60 border border-slate-100 dark:border-slate-700 p-4 text-center text-sm text-slate-400 dark:text-slate-500">
            Aucun bulletin publié pour le moment.
          </div>

          <button
            class="mt-4 w-full flex items-center justify-center gap-2 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 text-sm font-bold text-slate-600 dark:text-slate-300 hover:border-emerald-400/50 hover:text-emerald-600 dark:hover:text-emerald-400 transition-colors"
            @click="voirBulletins(eleve)"
          >
            <FileText class="w-4 h-4" />
            {{ etat.enfantSelectionne === eleve.id ? 'Masquer les bulletins' : 'Voir les bulletins' }}
            <ChevronDown class="w-4 h-4 transition-transform" :class="etat.enfantSelectionne === eleve.id ? 'rotate-180' : ''" />
          </button>
        </div>

        <AnimatePresence :initial="false">
          <motion.div
            v-if="etat.enfantSelectionne === eleve.id"
            :initial="{ height: 0, opacity: 0 }"
            :animate="{ height: 'auto', opacity: 1 }"
            :exit="{ height: 0, opacity: 0 }"
            :transition="{ duration: 0.25, ease: 'easeInOut' }"
            class="overflow-hidden"
          >
            <div class="px-6 pb-6 space-y-3">
              <Loader2 v-if="etat.chargementBulletins" class="w-6 h-6 animate-spin text-emerald-500 mx-auto my-6" />
              <template v-else>
                <div v-if="etat.bulletinsEnfant.length === 0" class="text-center py-6 text-sm text-slate-400 dark:text-slate-500">
                  Aucun bulletin disponible.
                </div>
                <div
                  v-for="b in etat.bulletinsEnfant"
                  :key="b.id"
                  class="rounded-xl border border-slate-200 dark:border-slate-700 p-3.5 flex items-center gap-3"
                >
                  <div class="w-10 h-10 rounded-xl bg-emerald-100 dark:bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 flex items-center justify-center text-xs font-black shrink-0">
                    T{{ b.trimestre }}
                  </div>
                  <div class="min-w-0 flex-1">
                    <div class="text-sm font-bold text-slate-800 dark:text-slate-200 truncate">{{ b.annee_scolaire }}</div>
                    <div class="text-xs text-slate-500 dark:text-slate-400">
                      <span class="font-black" :class="moyenneColor(b.moyenne_generale)">{{ Number(b.moyenne_generale).toFixed(2) }}</span>
                      /20 · Rang {{ b.rang }}
                    </div>
                  </div>
                  <div class="flex items-center gap-1.5">
                    <button
                      class="p-2 rounded-lg text-slate-500 hover:text-emerald-500 hover:bg-emerald-50 dark:hover:bg-emerald-500/10 transition-colors"
                      title="Voir le détail"
                      @click="voirDetail(b)"
                    >
                      <FileText class="w-4.5 h-4.5" style="width:1.1rem;height:1.1rem" />
                    </button>
                    <button
                      class="p-2 rounded-lg text-slate-500 hover:text-emerald-500 hover:bg-emerald-50 dark:hover:bg-emerald-500/10 transition-colors"
                      title="Télécharger le PDF"
                      @click="ouvrirPdf(b.id)"
                    >
                      <Download class="w-4 h-4" />
                    </button>
                  </div>
                </div>
              </template>
            </div>
          </motion.div>
        </AnimatePresence>
      </motion.div>
    </div>

    <div v-else-if="!etat.chargement" class="rounded-3xl border border-dashed border-slate-300 dark:border-slate-700 p-10 text-center">
      <Users class="w-10 h-10 text-slate-300 dark:text-slate-600 mx-auto mb-3" />
      <p class="text-slate-600 dark:text-slate-300 font-bold">Aucun enfant rattaché à ce compte.</p>
      <p class="text-sm text-slate-400 dark:text-slate-500 mt-1">Contactez la direction pour lier votre profil à un élève.</p>
    </div>

    <!-- Détail bulletin -->
    <UiModal
      :ouvert="Boolean(etat.detail)"
      titre="Détail du bulletin"
      :sous-titre="etat.detail ? `${etat.detail.eleve?.prenoms ?? ''} ${etat.detail.eleve?.nom ?? ''} — T${etat.detail.trimestre} · ${etat.detail.annee_scolaire ?? ''}` : ''"
      large
      @fermer="etat.detail = null"
    >
      <div v-if="etat.detail">
        <div class="flex items-center gap-4 mb-5">
          <div>
            <div class="text-3xl font-black" :class="moyenneColor(etat.detail.moyenne_generale)">{{ Number(etat.detail.moyenne_generale).toFixed(2) }}<span class="text-base font-bold text-slate-400">/20</span></div>
            <div class="text-xs font-bold text-slate-400 dark:text-slate-500">Moyenne générale</div>
          </div>
          <div class="w-px h-12 bg-slate-200 dark:bg-slate-700"></div>
          <div>
            <div class="text-3xl font-black text-slate-800 dark:text-white">{{ etat.detail.rang }}</div>
            <div class="text-xs font-bold text-slate-400 dark:text-slate-500">Rang</div>
          </div>
          <div class="ml-auto text-right">
            <span class="inline-flex rounded-full px-3 py-1.5 text-xs font-black" :class="mentionColor(etat.detail.mention)">
              {{ etat.detail.mention ?? 'Non classé' }}
            </span>
            <div class="text-xs font-bold text-slate-500 dark:text-slate-400 mt-1.5">{{ etat.detail.decision }}</div>
          </div>
        </div>

        <div class="overflow-x-auto rounded-2xl border border-slate-200 dark:border-slate-700">
          <table class="w-full text-sm">
            <thead>
              <tr class="bg-slate-50 dark:bg-slate-800/60 text-slate-500 dark:text-slate-400 text-[11px] font-black uppercase tracking-wider">
                <th class="px-4 py-3 text-left">Matière</th>
                <th class="px-4 py-3 text-center">Interros</th>
                <th class="px-4 py-3 text-center">Devoirs</th>
                <th class="px-4 py-3 text-center">Moyenne</th>
                <th class="px-4 py-3 text-center">Coef.</th>
                <th class="px-4 py-3 text-center">Rang</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="ligne in etat.detail.lignes_matieres" :key="ligne.matiere.code" class="border-t border-slate-100 dark:border-slate-800">
                <td class="px-4 py-3 font-bold text-slate-700 dark:text-slate-300">{{ ligne.matiere.nom }}</td>
                <td class="px-4 py-3 text-center text-slate-500 dark:text-slate-400">{{ ligne.interrogations.nombre ? `${ligne.interrogations.moyenne.toFixed(2)}` : '—' }}</td>
                <td class="px-4 py-3 text-center text-slate-500 dark:text-slate-400">{{ ligne.devoirs.nombre ? `${ligne.devoirs.moyenne.toFixed(2)}` : '—' }}</td>
                <td class="px-4 py-3 text-center font-black" :class="moyenneColor(ligne.moyenne_matiere)">{{ ligne.moyenne_matiere.toFixed(2) }}</td>
                <td class="px-4 py-3 text-center text-slate-500 dark:text-slate-400">{{ ligne.coefficient }}</td>
                <td class="px-4 py-3 text-center font-bold text-slate-600 dark:text-slate-300">{{ ligne.rang_matiere ?? '—' }}</td>
              </tr>
            </tbody>
          </table>
        </div>

        <div class="mt-5 flex items-center justify-between rounded-2xl bg-slate-50 dark:bg-slate-800/60 border border-slate-100 dark:border-slate-700 p-4">
          <div class="flex items-center gap-3">
            <BarChart2 class="w-5 h-5 text-emerald-500" />
            <div>
              <div class="text-xs font-black text-slate-500 dark:text-slate-400 uppercase tracking-widest">Total coefficients</div>
              <div class="text-lg font-black text-slate-800 dark:text-white">{{ etat.detail.total_coefficients }}</div>
            </div>
            <div class="w-px h-8 bg-slate-200 dark:bg-slate-700"></div>
            <div>
              <div class="text-xs font-black text-slate-500 dark:text-slate-400 uppercase tracking-widest">Total pondéré</div>
              <div class="text-lg font-black text-slate-800 dark:text-white">{{ Number(etat.detail.total_pondere).toFixed(2) }}</div>
            </div>
          </div>
          <button
            class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 text-white text-sm font-bold shadow-lg shadow-emerald-600/20"
            @click="ouvrirPdf(etat.detail.id)"
          >
            <Download class="w-4 h-4" /> Télécharger le PDF
          </button>
        </div>
      </div>
    </UiModal>
  </div>
</template>
