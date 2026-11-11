<script setup>
import { RouterLink } from 'vue-router'
import { useEspaceParent } from '../../composables/useEspaceParent.js'
import {
  Users, School, FileText, Wallet, AlertTriangle, FileCheck, ArrowRight,
} from '@lucide/vue'

const {
  etat, initiale, moyenneColor, mentionColor, formatMontant,
  resteEnfant, resteTotal, alertesEnfant, alertesTotal,
} = useEspaceParent()
</script>

<template>
  <div class="space-y-6">
    <!-- Synthèse -->
    <div class="grid gap-4 sm:grid-cols-3">
      <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
        <div class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-slate-400">
          <Users class="w-4 h-4 text-emerald-500" /> Enfants
        </div>
        <div class="mt-2 text-2xl font-black text-slate-900 dark:text-white tabular-nums">{{ etat.enfants.length }}</div>
        <div class="text-[11px] text-slate-400 mt-1">rattachés à votre compte</div>
      </div>

      <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
        <div class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-slate-400">
          <Wallet class="w-4 h-4 text-amber-500" /> Reste à payer
        </div>
        <div class="mt-2 text-2xl font-black tabular-nums" :class="resteTotal > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-emerald-600 dark:text-emerald-400'">
          {{ formatMontant(resteTotal) }}
        </div>
        <div class="text-[11px] text-slate-400 mt-1">toutes scolarités confondues</div>
      </div>

      <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
        <div class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-slate-400">
          <AlertTriangle class="w-4 h-4 text-red-500" /> Alertes
        </div>
        <div class="mt-2 text-2xl font-black tabular-nums" :class="alertesTotal > 0 ? 'text-red-600 dark:text-red-400' : 'text-slate-900 dark:text-white'">{{ alertesTotal }}</div>
        <div class="text-[11px] text-slate-400 mt-1">signalements en cours</div>
      </div>
    </div>

    <!-- Cartes enfants -->
    <div v-if="etat.enfants.length" class="grid md:grid-cols-2 gap-5">
      <div
        v-for="eleve in etat.enfants"
        :key="eleve.id"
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

          <div class="mt-5 grid grid-cols-2 gap-3">
            <div class="rounded-2xl bg-slate-50 dark:bg-slate-800/60 border border-slate-100 dark:border-slate-700 p-4">
              <div class="text-[10px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500">Dernier bulletin</div>
              <template v-if="eleve.dernier_bulletin">
                <div class="mt-1 flex items-baseline gap-1.5">
                  <span class="text-2xl font-black" :class="moyenneColor(eleve.dernier_bulletin.moyenne_generale)">
                    {{ Number(eleve.dernier_bulletin.moyenne_generale).toFixed(2) }}
                  </span>
                  <span class="text-[11px] font-bold text-slate-400 dark:text-slate-500">/ 20</span>
                </div>
                <div class="mt-1">
                  <span class="inline-flex rounded-full px-2.5 py-1 text-[11px] font-bold" :class="mentionColor(eleve.dernier_bulletin.mention)">
                    {{ eleve.dernier_bulletin.mention ?? 'Non classé' }}
                  </span>
                </div>
              </template>
              <div v-else class="mt-2 text-sm text-slate-400 dark:text-slate-500">Aucun bulletin publié.</div>
            </div>

            <div class="rounded-2xl bg-slate-50 dark:bg-slate-800/60 border border-slate-100 dark:border-slate-700 p-4">
              <div class="text-[10px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500">Scolarité</div>
              <div class="mt-2 text-xl font-black tabular-nums" :class="resteEnfant(eleve.id) > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-emerald-600 dark:text-emerald-400'">
                {{ formatMontant(resteEnfant(eleve.id)) }}
              </div>
              <div class="mt-1 text-[11px] font-bold text-slate-400">
                {{ resteEnfant(eleve.id) > 0 ? 'reste à payer' : 'à jour' }}
              </div>
            </div>
          </div>

          <div v-if="alertesEnfant(eleve.id).length" class="mt-4 flex items-center gap-2 rounded-xl bg-red-50 dark:bg-red-500/10 border border-red-200 dark:border-red-500/20 px-3.5 py-2.5">
            <AlertTriangle class="w-4 h-4 text-red-500 shrink-0" />
            <span class="text-xs font-bold text-red-700 dark:text-red-400">
              {{ alertesEnfant(eleve.id).length }} alerte{{ alertesEnfant(eleve.id).length > 1 ? 's' : '' }} à consulter
            </span>
          </div>
        </div>

        <div class="px-6 py-4 border-t border-slate-100 dark:border-slate-800 flex flex-wrap gap-2">
          <RouterLink to="/espace/bulletins" class="inline-flex items-center gap-1.5 rounded-xl px-3 py-2 text-xs font-bold text-emerald-700 dark:text-emerald-400 bg-emerald-50 dark:bg-emerald-500/10 hover:bg-emerald-100 dark:hover:bg-emerald-500/20 transition-colors">
            <FileText class="w-3.5 h-3.5" /> Bulletins <ArrowRight class="w-3.5 h-3.5" />
          </RouterLink>
          <RouterLink to="/espace/scolarite" class="inline-flex items-center gap-1.5 rounded-xl px-3 py-2 text-xs font-bold text-slate-600 dark:text-slate-300 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 transition-colors">
            <Wallet class="w-3.5 h-3.5" /> Scolarité <ArrowRight class="w-3.5 h-3.5" />
          </RouterLink>
          <RouterLink to="/espace/recap" class="inline-flex items-center gap-1.5 rounded-xl px-3 py-2 text-xs font-bold text-slate-600 dark:text-slate-300 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 transition-colors">
            <FileCheck class="w-3.5 h-3.5" /> Récap <ArrowRight class="w-3.5 h-3.5" />
          </RouterLink>
        </div>
      </div>
    </div>

    <div v-else-if="!etat.chargement" class="rounded-3xl border border-dashed border-slate-300 dark:border-slate-700 p-10 text-center">
      <Users class="w-10 h-10 text-slate-300 dark:text-slate-600 mx-auto mb-3" />
      <p class="text-slate-600 dark:text-slate-300 font-bold">Aucun enfant rattaché à ce compte.</p>
      <p class="text-sm text-slate-400 dark:text-slate-500 mt-1">Contactez la direction pour lier votre profil à un élève.</p>
    </div>
  </div>
</template>
