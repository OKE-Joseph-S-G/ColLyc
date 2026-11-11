<script setup>
import { computed } from 'vue'
import { RouterView, useRoute } from 'vue-router'
import { useComptabilite } from '../composables/useComptabilite.js'
import UiModal from '../components/ui/UiModal.vue'
import {
  Wallet, Receipt, AlertTriangle, Plus, TrendingDown, Loader2,
} from '@lucide/vue'

const route = useRoute()
const {
  etat, fmtCourt, libelleMode, modesPaiementDisponibles,
  initialiser, ouvrirPaiement, choisirFrais, encaisser,
  ouvrirDepense, enregistrerDepense, elevesFiltres,
} = useComptabilite()

// Les listes de choix et le tableau de bord sont chargés une seule fois, avant
// même que l'écran fils ne monte : l'en-tête peut ainsi ouvrir un encaissement
// sans attendre.
initialiser()

const sections = {
  'espace-comptable': {
    titre: 'Tableau de bord',
    sousTitre: "Vue d'ensemble de la caisse, des encaissements et des dépenses.",
    icone: Wallet,
  },
  'espace-comptable-encaissements': {
    titre: 'Encaissements',
    sousTitre: 'Paiements reçus, reçus émis et répartition par mode de règlement.',
    icone: Receipt,
  },
  'espace-comptable-impayes': {
    titre: 'Impayés & relances',
    sousTitre: 'Familles en retard de paiement et relances à envoyer.',
    icone: AlertTriangle,
  },
  'espace-comptable-depenses': {
    titre: 'Dépenses',
    sousTitre: 'Sorties de caisse de l\'établissement, justificatifs à l\'appui.',
    icone: TrendingDown,
  },
}

const section = computed(() => sections[route.name] ?? sections['espace-comptable'])
</script>

<template>
  <div class="space-y-6">
    <!-- En-tête -->
    <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-5">
      <div class="flex items-center gap-3">
        <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-emerald-500 to-teal-600 text-white flex items-center justify-center shadow-lg shadow-emerald-600/25">
          <component :is="section.icone" class="w-6 h-6" />
        </div>
        <div>
          <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-slate-900 dark:text-white">{{ section.titre }}</h1>
          <p class="text-slate-500 dark:text-slate-400 mt-0.5 text-sm font-medium">
            {{ section.sousTitre }}
            <span v-if="etat.tableau?.annee" class="font-bold text-slate-600 dark:text-slate-300">Année {{ etat.tableau.annee.libelle }}</span>
          </p>
        </div>
      </div>
      <div class="flex gap-3">
        <button
          class="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 hover:from-emerald-600 hover:to-teal-700 text-white px-5 py-2.5 text-sm font-bold shadow-lg shadow-emerald-600/30 transition-all"
          @click="ouvrirPaiement"
        >
          <Plus class="w-4 h-4" /> Encaisser
        </button>
        <button
          class="inline-flex items-center gap-2 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-4 py-2.5 text-sm font-bold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors"
          @click="ouvrirDepense"
        >
          <TrendingDown class="w-4 h-4" /> Dépense
        </button>
      </div>
    </div>

    <div v-if="etat.erreur" class="flex items-center gap-3 rounded-2xl border border-red-200 dark:border-red-500/30 bg-red-50 dark:bg-red-500/10 px-4 py-3">
      <AlertTriangle class="w-5 h-5 text-red-600 dark:text-red-400 shrink-0" />
      <p class="text-sm font-bold text-red-800 dark:text-red-300">{{ etat.erreur }}</p>
    </div>

    <div v-if="etat.chargement && !etat.tableau" class="flex justify-center py-12">
      <Loader2 class="w-8 h-8 text-emerald-500 animate-spin" />
    </div>

    <!-- Écran de la section : tableau de bord, encaissements, impayés ou dépenses -->
    <RouterView v-else />

    <!-- MODALE ENCAISSEMENT -->
    <UiModal :ouvert="etat.paiementOuvert" @fermer="!etat.enCours && (etat.paiementOuvert = false)" titre="Encaisser un paiement" sous-titre="Le reçu est émis automatiquement et reste consultable par la famille.">
      <form class="space-y-4" @submit.prevent="encaisser">
        <label class="block">
          <span class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Élève</span>
          <select v-model="etat.nouveauPaiement.eleve_id" required class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40">
            <option value="">Choisir un élève…</option>
            <option v-for="e in elevesFiltres" :key="e.id" :value="e.id">{{ e.nom }} {{ e.prenoms }} · {{ e.matricule }}</option>
          </select>
        </label>
        <label class="block">
          <span class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Frais</span>
          <select v-model="etat.nouveauPaiement.frais_id" required class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40" @change="choisirFrais">
            <option value="">Choisir un frais…</option>
            <option v-for="f in etat.frais" :key="f.id" :value="f.id">{{ f.libelle }} · {{ fmtCourt(f.montant) }} FCFA</option>
          </select>
        </label>
        <div class="grid gap-4 sm:grid-cols-2">
          <label class="block">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Montant (FCFA)</span>
            <input v-model.number="etat.nouveauPaiement.montant" type="number" min="1" required class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40" />
          </label>
          <label class="block">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Date</span>
            <input v-model="etat.nouveauPaiement.date_paiement" type="date" required class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40" />
          </label>
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
          <label class="block">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Mode de paiement</span>
            <select v-model="etat.nouveauPaiement.mode_paiement" required class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40">
              <option v-for="m in modesPaiementDisponibles" :key="m" :value="m">{{ libelleMode(m) }}</option>
            </select>
          </label>
          <label class="block">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Référence (facultatif)</span>
            <input v-model="etat.nouveauPaiement.reference" type="text" maxlength="100" class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40" />
          </label>
        </div>
      </form>
      <template #pied>
        <button class="rounded-xl px-4 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800" :disabled="etat.enCours" @click="etat.paiementOuvert = false">Annuler</button>
        <button class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white disabled:opacity-60" :disabled="etat.enCours" @click="encaisser">
          <Loader2 v-if="etat.enCours" class="w-4 h-4 animate-spin" /><Receipt v-else class="w-4 h-4" /> Encaisser
        </button>
      </template>
    </UiModal>

    <!-- MODALE DÉPENSE -->
    <UiModal :ouvert="etat.depenseOuverte" @fermer="!etat.enCours && (etat.depenseOuverte = false)" titre="Nouvelle dépense" sous-titre="Chaque sortie de caisse doit rester justifiable.">
      <form class="space-y-4" @submit.prevent="enregistrerDepense">
        <div class="grid gap-4 sm:grid-cols-2">
          <label class="block">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Catégorie</span>
            <select v-model="etat.nouvelleDepense.categorie" required class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40">
              <option v-for="c in etat.categories" :key="c.value" :value="c.value">{{ c.label }}</option>
            </select>
          </label>
          <label class="block">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Date</span>
            <input v-model="etat.nouvelleDepense.date_depense" type="date" required class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40" />
          </label>
        </div>
        <label class="block">
          <span class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Libellé</span>
          <input v-model="etat.nouvelleDepense.libelle" type="text" required maxlength="150" placeholder="Ex. Ramettes de papier pour le secrétariat" class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40" />
        </label>
        <div class="grid gap-4 sm:grid-cols-2">
          <label class="block">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Montant (FCFA)</span>
            <input v-model.number="etat.nouvelleDepense.montant" type="number" min="1" required class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40" />
          </label>
          <label class="block">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Mode de règlement</span>
            <select v-model="etat.nouvelleDepense.mode_paiement" required class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40">
              <option v-for="m in modesPaiementDisponibles" :key="m" :value="m">{{ libelleMode(m) }}</option>
            </select>
          </label>
        </div>
        <label class="block">
          <span class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Référence / justificatif (facultatif)</span>
          <input v-model="etat.nouvelleDepense.reference" type="text" maxlength="100" placeholder="N° de facture, bon de caisse…" class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40" />
        </label>
      </form>
      <template #pied>
        <button class="rounded-xl px-4 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800" :disabled="etat.enCours" @click="etat.depenseOuverte = false">Annuler</button>
        <button class="inline-flex items-center gap-2 rounded-xl bg-red-600 hover:bg-red-700 px-4 py-2.5 text-sm font-bold text-white disabled:opacity-60" :disabled="etat.enCours" @click="enregistrerDepense">
          <Loader2 v-if="etat.enCours" class="w-4 h-4 animate-spin" /><TrendingDown v-else class="w-4 h-4" /> Enregistrer
        </button>
      </template>
    </UiModal>
  </div>
</template>
