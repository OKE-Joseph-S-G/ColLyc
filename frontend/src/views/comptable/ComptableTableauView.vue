<script setup>
import { computed } from 'vue'
import { useRouter } from 'vue-router'
import { useComptabilite } from '../../composables/useComptabilite.js'
import {
  TrendingUp, TrendingDown, Coins, Users, ArrowRightLeft, Banknote, CalendarDays,
} from '@lucide/vue'

const router = useRouter()
const {
  etat, fmt, fmtCourt, jourCourt, libelleMode, maxJournal, tauxRecouvrement,
} = useComptabilite()

const tableau = computed(() => etat.tableau)
</script>

<template>
  <div v-if="tableau" class="space-y-6">
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
      <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
        <div class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-slate-400">
          <TrendingUp class="w-4 h-4 text-emerald-500" /> Encaissé aujourd'hui
        </div>
        <div class="mt-2 text-2xl font-black text-slate-900 dark:text-white tabular-nums">{{ fmtCourt(tableau.aujourd_hui.encaissements) }}</div>
        <div class="text-[11px] text-slate-400 mt-1">FCFA · {{ jourCourt(tableau.aujourd_hui.date) }}</div>
      </div>

      <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
        <div class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-slate-400">
          <TrendingDown class="w-4 h-4 text-red-500" /> Dépensé aujourd'hui
        </div>
        <div class="mt-2 text-2xl font-black text-slate-900 dark:text-white tabular-nums">{{ fmtCourt(tableau.aujourd_hui.depenses) }}</div>
        <div class="text-[11px] text-slate-400 mt-1">FCFA · {{ jourCourt(tableau.aujourd_hui.date) }}</div>
      </div>

      <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
        <div class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-slate-400">
          <Coins class="w-4 h-4 text-emerald-500" /> Solde du jour
        </div>
        <div class="mt-2 text-2xl font-black tabular-nums" :class="tableau.aujourd_hui.solde >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-red-600 dark:text-red-400'">
          {{ fmtCourt(tableau.aujourd_hui.solde) }}
        </div>
        <div class="text-[11px] text-slate-400 mt-1">FCFA · espèces et banque confondus</div>
      </div>

      <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
        <div class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-slate-400">
          <Users class="w-4 h-4 text-amber-500" /> Recouvrement
        </div>
        <div class="mt-2 text-2xl font-black text-slate-900 dark:text-white tabular-nums">{{ tauxRecouvrement }} %</div>
        <div class="text-[11px] text-slate-400 mt-1">{{ tableau.recouvrement.eleves_impayes }} élève(s) avec un reste à payer</div>
      </div>
    </div>

    <!-- Journal de caisse 14 jours -->
    <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
      <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
        <div>
          <h2 class="font-black text-slate-900 dark:text-white flex items-center gap-2">
            <ArrowRightLeft class="w-5 h-5 text-slate-400" /> Journal de caisse — 14 derniers jours
          </h2>
          <p class="text-xs text-slate-400 mt-0.5">Entrées en vert, sorties en rouge.</p>
        </div>
        <div class="flex items-center gap-4 text-[11px] font-bold">
          <span class="flex items-center gap-1.5 text-emerald-600 dark:text-emerald-400"><span class="w-2.5 h-2.5 rounded-sm bg-emerald-500"></span> Entrées</span>
          <span class="flex items-center gap-1.5 text-red-500"><span class="w-2.5 h-2.5 rounded-sm bg-red-500"></span> Sorties</span>
        </div>
      </div>

      <div class="flex items-end gap-1.5 sm:gap-2 h-44 overflow-x-auto pb-1">
        <div v-for="j in tableau.journal_caisse" :key="j.jour" class="flex-1 min-w-[26px] flex flex-col items-center justify-end h-full gap-1">
          <div class="w-full flex items-end justify-center gap-0.5 h-36">
            <div
              class="w-1/2 max-w-[10px] rounded-t bg-emerald-500/80 hover:bg-emerald-500 transition-colors"
              :style="{ height: Math.max(2, (j.entrees / maxJournal) * 100) + '%' }"
              :title="'Entrées : ' + fmt(j.entrees)"
            ></div>
            <div
              class="w-1/2 max-w-[10px] rounded-t bg-red-500/80 hover:bg-red-500 transition-colors"
              :style="{ height: Math.max(2, (j.sorties / maxJournal) * 100) + '%' }"
              :title="'Sorties : ' + fmt(j.sorties)"
            ></div>
          </div>
          <span class="text-[9px] font-bold text-slate-400 whitespace-nowrap">{{ jourCourt(j.jour) }}</span>
          <span class="text-[9px] font-black tabular-nums" :class="j.solde >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-red-500'">
            {{ j.solde >= 0 ? '+' : '' }}{{ fmtCourt(j.solde) }}
          </span>
        </div>
      </div>
    </div>

    <!-- Recouvrement + répartition -->
    <div class="grid gap-4 lg:grid-cols-2">
      <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
        <h2 class="font-black text-slate-900 dark:text-white mb-4">Recouvrement de l'année</h2>
        <div class="space-y-3 text-sm">
          <div class="flex items-center justify-between">
            <span class="text-slate-500 dark:text-slate-400">Attendu</span>
            <span class="font-bold tabular-nums text-slate-900 dark:text-white">{{ fmt(tableau.recouvrement.total_attendu) }}</span>
          </div>
          <div class="flex items-center justify-between">
            <span class="text-slate-500 dark:text-slate-400">Encaissé</span>
            <span class="font-bold tabular-nums text-emerald-600 dark:text-emerald-400">{{ fmt(tableau.recouvrement.total_paye) }}</span>
          </div>
          <div class="flex items-center justify-between">
            <span class="text-slate-500 dark:text-slate-400">Reste dû</span>
            <span class="font-bold tabular-nums text-red-600 dark:text-red-400">{{ fmt(tableau.recouvrement.total_restant) }}</span>
          </div>
        </div>
        <div class="mt-4 h-3 rounded-full bg-slate-100 dark:bg-slate-800 overflow-hidden">
          <div class="h-full rounded-full bg-gradient-to-r from-emerald-500 to-teal-500 transition-all duration-700" :style="{ width: Math.min(100, tauxRecouvrement) + '%' }"></div>
        </div>
        <p class="mt-2 text-xs text-slate-400">{{ tableau.recouvrement.eleves }} élèves inscrits · {{ tableau.recouvrement.eleves_impayes }} en retard.</p>
      </div>

      <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
        <h2 class="font-black text-slate-900 dark:text-white mb-4">Répartition des encaissements</h2>
        <div v-if="tableau.repartition_modes.length === 0" class="text-sm text-slate-400">Aucun encaissement sur l'année.</div>
        <div v-else class="space-y-2">
          <div v-for="m in tableau.repartition_modes" :key="m.mode_paiement" class="flex items-center justify-between text-sm">
            <span class="flex items-center gap-2 text-slate-600 dark:text-slate-300">
              <Banknote class="w-4 h-4 text-slate-400" /> {{ libelleMode(m.mode_paiement) }}
              <span class="text-[10px] font-bold text-slate-400">({{ m.nombre }})</span>
            </span>
            <span class="font-bold tabular-nums text-slate-900 dark:text-white">{{ fmt(m.total) }}</span>
          </div>
        </div>
      </div>
    </div>

    <!-- Derniers mouvements -->
    <div class="grid gap-4 lg:grid-cols-2">
      <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
          <h2 class="font-black text-slate-900 dark:text-white">Derniers encaissements</h2>
          <button class="text-xs font-bold text-emerald-600 dark:text-emerald-400" @click="router.push('/espace-comptable/encaissements')">Tout voir</button>
        </div>
        <div v-if="tableau.derniers_paiements.length === 0" class="px-5 py-8 text-center text-sm text-slate-400">Aucun paiement.</div>
        <div v-else class="divide-y divide-slate-100 dark:divide-slate-800">
          <div v-for="p in tableau.derniers_paiements" :key="p.id" class="px-5 py-3 flex items-center justify-between gap-3">
            <div class="min-w-0">
              <div class="text-sm font-bold text-slate-800 dark:text-slate-200 truncate">{{ p.eleve_nom }}</div>
              <div class="text-[11px] text-slate-400 truncate">{{ p.frais_libelle }} · {{ jourCourt(p.date_paiement) }} · {{ libelleMode(p.mode_paiement) }}</div>
            </div>
            <div class="text-right shrink-0">
              <div class="text-sm font-black text-emerald-600 dark:text-emerald-400 tabular-nums">{{ fmtCourt(p.montant) }}</div>
              <div class="text-[10px] text-slate-400">{{ p.recu_numero }}</div>
            </div>
          </div>
        </div>
      </div>

      <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
          <h2 class="font-black text-slate-900 dark:text-white">Dernières dépenses</h2>
          <button class="text-xs font-bold text-emerald-600 dark:text-emerald-400" @click="router.push('/espace-comptable/depenses')">Tout voir</button>
        </div>
        <div v-if="tableau.dernieres_depenses.length === 0" class="px-5 py-8 text-center text-sm text-slate-400">Aucune dépense.</div>
        <div v-else class="divide-y divide-slate-100 dark:divide-slate-800">
          <div v-for="d in tableau.dernieres_depenses" :key="d.id" class="px-5 py-3 flex items-center justify-between gap-3">
            <div class="min-w-0">
              <div class="text-sm font-bold text-slate-800 dark:text-slate-200 truncate">{{ d.libelle }}</div>
              <div class="text-[11px] text-slate-400 truncate">{{ d.categorie_libelle }} · {{ jourCourt(d.date_depense) }}</div>
            </div>
            <div class="text-sm font-black text-red-600 dark:text-red-400 tabular-nums shrink-0">-{{ fmtCourt(d.montant) }}</div>
          </div>
        </div>
      </div>
    </div>

    <!-- Échéances proches -->
    <div v-if="tableau.echeances_proches.length" class="rounded-2xl border border-amber-200 dark:border-amber-500/30 bg-amber-50 dark:bg-amber-500/10 p-5">
      <h2 class="font-black text-amber-900 dark:text-amber-300 flex items-center gap-2 mb-3">
        <CalendarDays class="w-5 h-5" /> Échéances dans les 30 prochains jours
      </h2>
      <div class="flex flex-wrap gap-2">
        <span v-for="e in tableau.echeances_proches" :key="e.id" class="inline-flex items-center gap-2 rounded-xl bg-white dark:bg-slate-900 border border-amber-200 dark:border-amber-500/30 px-3 py-1.5 text-xs font-bold text-amber-800 dark:text-amber-300">
          {{ e.libelle }} · {{ fmtCourt(e.montant) }} FCFA · {{ jourCourt(e.echeance) }}
        </span>
      </div>
    </div>
  </div>
</template>
