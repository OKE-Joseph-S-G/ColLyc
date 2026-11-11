<script setup>
import { useEspaceParent } from '../../composables/useEspaceParent.js'
import { AlertTriangle } from '@lucide/vue'

const { etat, initiale, alertesEnfant } = useEspaceParent()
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
      </div>
      <div class="p-6">
        <div v-if="alertesEnfant(eleve.id).length === 0" class="text-center py-8">
          <AlertTriangle class="w-10 h-10 text-slate-300 dark:text-slate-600 mx-auto mb-3" />
          <p class="text-sm text-slate-400 dark:text-slate-500">Aucune alerte pour le moment.</p>
        </div>
        <div v-else class="space-y-3">
          <div v-for="(alerte, idx) in alertesEnfant(eleve.id)" :key="idx" class="flex items-start gap-3 rounded-xl border border-slate-200 dark:border-slate-700 p-4">
            <div class="w-9 h-9 rounded-lg flex items-center justify-center shrink-0" :class="alerte.canal === 'email' ? 'bg-blue-100 dark:bg-blue-500/10 text-blue-600 dark:text-blue-400' : 'bg-emerald-100 dark:bg-emerald-500/10 text-emerald-600 dark:text-emerald-400'">
              <AlertTriangle class="w-4 h-4" />
            </div>
            <div class="min-w-0 flex-1">
              <div class="flex items-center gap-2 mb-1">
                <span class="text-sm font-bold text-slate-800 dark:text-slate-200">{{ alerte.type }}</span>
                <span class="inline-flex rounded-full px-2 py-0.5 text-[10px] font-bold" :class="alerte.canal === 'email' ? 'bg-blue-100 dark:bg-blue-500/10 text-blue-700 dark:text-blue-400' : 'bg-emerald-100 dark:bg-emerald-500/10 text-emerald-700 dark:text-emerald-400'">
                  {{ alerte.canal }}
                </span>
              </div>
              <p class="text-sm text-slate-600 dark:text-slate-400">{{ alerte.detail }}</p>
              <div class="flex items-center gap-2 mt-1.5 text-xs text-slate-400 dark:text-slate-500">
                <span v-if="alerte.periode">{{ alerte.periode }}</span>
                <span v-if="alerte.created_at">· {{ new Date(alerte.created_at).toLocaleDateString('fr-FR') }}</span>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <div v-if="etat.enfants.length === 0 && !etat.chargement" class="rounded-3xl border border-dashed border-slate-300 dark:border-slate-700 p-10 text-center">
      <AlertTriangle class="w-10 h-10 text-slate-300 dark:text-slate-600 mx-auto mb-3" />
      <p class="text-slate-600 dark:text-slate-300 font-bold">Aucun enfant rattaché à ce compte.</p>
      <p class="text-sm text-slate-400 dark:text-slate-500 mt-1">Contactez la direction pour lier votre profil à un élève.</p>
    </div>
  </div>
</template>
