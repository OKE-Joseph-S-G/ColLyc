<script setup>
import { onMounted, ref } from 'vue'
import { api } from '../services/api.js'
import { RefreshCw, Loader2, AlertTriangle, History, ChevronLeft, ChevronRight, KeyRound, MessageSquare, Send, Wallet, Users, LifeBuoy } from '@lucide/vue'

const onglet = ref('abonnements')
const categorie = ref('')

const lignes = ref([])
const meta = ref({ page: 1, derniere_page: 1, total: 0 })
const chargement = ref(true)
const erreur = ref('')

const evenements = ref([])
const metaEvenements = ref({ page: 1, derniere_page: 1, total: 0 })
const chargementEvenements = ref(false)

const STATUTS = {
  en_attente: 'En attente', actif: 'Actif', bloque: 'Bloqué', suspendu: 'Suspendu',
}
const PLANS = {
  decouverte: 'Découverte', standard: 'Standard', pro: 'Pro', premium: 'Premium', sur_mesure: 'Sur mesure',
}

const CATEGORIES = [
  { value: '', label: 'Tout', classe: 'bg-blue-100 text-blue-700 dark:bg-blue-500/15 dark:text-blue-300' },
  { value: 'connexions', label: 'Connexions', classe: 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300' },
  { value: 'sms', label: 'Crédits SMS', classe: 'bg-amber-100 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300' },
  { value: 'abonnement', label: 'Abonnement', classe: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300' },
  { value: 'paiements', label: 'Paiements', classe: 'bg-teal-100 text-teal-700 dark:bg-teal-500/15 dark:text-teal-300' },
  { value: 'comptes', label: 'Comptes', classe: 'bg-violet-100 text-violet-700 dark:bg-violet-500/15 dark:text-violet-300' },
  { value: 'tickets', label: 'Support', classe: 'bg-rose-100 text-rose-700 dark:bg-rose-500/15 dark:text-rose-300' },
]

function libelleStatut (v) { return STATUTS[v] ?? v }
function libellePlan (v) { return PLANS[v] ?? v }
function classeCategorie (v) { return CATEGORIES.find((c) => c.value === v)?.classe ?? '' }
function libelleCategorie (v) {
  if (v === 'connexions') return 'Connexion'
  if (v === 'sms') return 'Crédits SMS'
  if (v === 'abonnement') return 'Abonnement'
  if (v === 'paiements') return 'Paiements'
  if (v === 'comptes') return 'Comptes'
  if (v === 'tickets') return 'Support'
  return v
}
function iconeCategorie (v) {
  if (v === 'sms') return MessageSquare
  if (v === 'abonnement') return Send
  if (v === 'paiements') return Wallet
  if (v === 'comptes') return Users
  if (v === 'tickets') return LifeBuoy
  return KeyRound
}

async function charger (page = 1) {
  chargement.value = true
  erreur.value = ''
  try {
    const rep = await api.get(`/plateforme/journal?page=${page}`)
    lignes.value = rep.data ?? []
    meta.value = rep.meta ?? meta.value
  } catch (e) {
    erreur.value = e.message
  } finally {
    chargement.value = false
  }
}

async function chargerEvenements (page = 1) {
  chargementEvenements.value = true
  erreur.value = ''
  try {
    const suffixe = categorie.value ? `&categorie=${categorie.value}` : ''
    const rep = await api.get(`/plateforme/audit?page=${page}${suffixe}`)
    evenements.value = rep.data ?? []
    metaEvenements.value = rep.meta ?? metaEvenements.value
  } catch (e) {
    erreur.value = e.message
  } finally {
    chargementEvenements.value = false
  }
}

function choisirCategorie (v) {
  categorie.value = v
  chargerEvenements(1)
}

function changerOnglet (v) {
  onglet.value = v
  if (v === 'audit' && evenements.value.length === 0) chargerEvenements()
}

onMounted(() => charger())
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
      <div>
        <h1 class="text-2xl font-black tracking-tight text-slate-900 dark:text-white flex items-center gap-2">
          <History class="w-6 h-6 text-slate-400" /> Journal d'audit
        </h1>
        <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">Tout ce que ColLyc a décidé ou consigné, tous établissements confondus.</p>
      </div>
      <button class="inline-flex items-center gap-2 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-4 py-2.5 text-sm font-bold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors disabled:opacity-60"
        :disabled="chargement || chargementEvenements"
        @click="onglet === 'abonnements' ? charger(meta.page) : chargerEvenements(metaEvenements.page)">
        <RefreshCw class="w-4 h-4" :class="(chargement || chargementEvenements) && 'animate-spin'" /> Rafraîchir
      </button>
    </div>

    <div v-if="erreur" class="flex items-center gap-3 rounded-2xl border border-red-200 dark:border-red-500/30 bg-red-50 dark:bg-red-500/10 px-4 py-3">
      <AlertTriangle class="w-5 h-5 text-red-600 dark:text-red-400" />
      <p class="text-sm font-bold text-red-800 dark:text-red-300">{{ erreur }}</p>
    </div>

    <div class="flex gap-2">
      <button class="rounded-full px-4 py-1.5 text-xs font-bold transition-colors"
        :class="onglet === 'abonnements' ? 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300'"
        @click="changerOnglet('abonnements')">Abonnements</button>
      <button class="rounded-full px-4 py-1.5 text-xs font-bold transition-colors"
        :class="onglet === 'audit' ? 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300'"
        @click="changerOnglet('audit')">Audit</button>
    </div>

    <!-- Abonnements : décisions de changement de plan / statut -->
    <div v-if="onglet === 'abonnements'" class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 overflow-hidden">
      <div v-if="chargement" class="flex items-center justify-center gap-3 py-16 text-slate-400">
        <Loader2 class="w-5 h-5 animate-spin" /><span class="text-sm font-bold">Chargement…</span>
      </div>

      <div v-else-if="lignes.length === 0" class="py-16 text-center text-sm text-slate-400">
        Aucune décision d'abonnement enregistrée.
      </div>

      <div v-else class="divide-y divide-slate-100 dark:divide-slate-800">
        <div v-for="l in lignes" :key="l.id" class="px-5 py-4 hover:bg-slate-50/70 dark:hover:bg-slate-800/30 transition-colors">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="font-bold text-slate-800 dark:text-slate-200">
              {{ l.etablissement?.nom ?? '—' }}
              <span class="text-[11px] text-slate-400 font-mono ml-1">{{ l.etablissement?.code }}</span>
            </div>
            <div class="text-xs text-slate-400 font-mono">{{ l.date }}</div>
          </div>
          <div class="mt-1.5 text-sm text-slate-600 dark:text-slate-300">
            <span class="inline-flex items-center gap-1.5">
              {{ libelleStatut(l.statut_avant) }} → {{ libelleStatut(l.statut_apres) }}
            </span>
            <span class="text-slate-300 mx-1.5">·</span>
            <span>{{ libellePlan(l.plan_avant) }} → {{ libellePlan(l.plan_apres) }}</span>
          </div>
          <div v-if="l.motif" class="mt-1 text-xs italic text-slate-500 dark:text-slate-400">« {{ l.motif }} »</div>
          <div class="mt-1 text-[11px] text-slate-400">Par {{ l.auteur ?? 'ColLyc' }}</div>
        </div>
      </div>

      <div v-if="meta.derniere_page > 1" class="flex items-center justify-between px-5 py-3 border-t border-slate-100 dark:border-slate-800">
        <span class="text-xs text-slate-400">{{ meta.total }} décision(s)</span>
        <div class="flex items-center gap-2">
          <button class="inline-flex items-center gap-1 rounded-lg border border-slate-200 dark:border-slate-700 px-3 py-1.5 text-xs font-bold disabled:opacity-40"
            :disabled="meta.page <= 1 || chargement" @click="charger(meta.page - 1)">
            <ChevronLeft class="w-3.5 h-3.5" /> Précédent
          </button>
          <span class="text-xs font-bold text-slate-500">{{ meta.page }} / {{ meta.derniere_page }}</span>
          <button class="inline-flex items-center gap-1 rounded-lg border border-slate-200 dark:border-slate-700 px-3 py-1.5 text-xs font-bold disabled:opacity-40"
            :disabled="meta.page >= meta.derniere_page || chargement" @click="charger(meta.page + 1)">
            Suivant <ChevronRight class="w-3.5 h-3.5" />
          </button>
        </div>
      </div>
    </div>

    <!-- Audit : connexions aux comptes et mouvements de crédits SMS -->
    <div v-else class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 overflow-hidden">
      <div class="flex flex-wrap gap-2 px-5 py-3.5 border-b border-slate-100 dark:border-slate-800">
        <button v-for="c in CATEGORIES" :key="c.value" class="rounded-full px-3.5 py-1 text-xs font-bold transition-colors"
          :class="categorie === c.value ? c.classe : 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400 hover:bg-slate-200 dark:hover:bg-slate-700'"
          @click="choisirCategorie(c.value)">{{ c.label }}</button>
      </div>

      <div v-if="chargementEvenements" class="flex items-center justify-center gap-3 py-16 text-slate-400">
        <Loader2 class="w-5 h-5 animate-spin" /><span class="text-sm font-bold">Chargement…</span>
      </div>

      <div v-else-if="evenements.length === 0" class="py-16 text-center text-sm text-slate-400">
        Aucun événement à montrer ici pour le moment.
      </div>

      <div v-else class="divide-y divide-slate-100 dark:divide-slate-800">
        <div v-for="e in evenements" :key="e.id" class="px-5 py-4 hover:bg-slate-50/70 dark:hover:bg-slate-800/30 transition-colors">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2.5 min-w-0">
              <span class="inline-flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-wider px-2 py-0.5 rounded-full shrink-0" :class="classeCategorie(e.categorie)">
                <component :is="iconeCategorie(e.categorie)" class="w-3 h-3" /> {{ libelleCategorie(e.categorie) }}
              </span>
              <span class="font-bold text-slate-800 dark:text-slate-200 truncate">{{ e.code_libelle }}</span>
            </div>
            <div class="text-xs text-slate-400 font-mono">{{ e.date }}<span v-if="e.ip" class="ml-2">{{ e.ip }}</span></div>
          </div>
          <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-xs text-slate-500 dark:text-slate-400">
            <template v-if="e.etablissement?.nom">
              <span class="font-bold text-slate-600 dark:text-slate-300">{{ e.etablissement.nom }}</span>
              <span class="text-slate-400 font-mono">{{ e.etablissement.code }}</span>
              <span>·</span>
            </template>
            <span>{{ e.utilisateur ?? e.email ?? '—' }}</span>
          </div>
          <p v-if="e.detail" class="mt-1 text-sm text-slate-600 dark:text-slate-300">{{ e.detail }}</p>
        </div>
      </div>

      <div v-if="metaEvenements.derniere_page > 1" class="flex items-center justify-between px-5 py-3 border-t border-slate-100 dark:border-slate-800">
        <span class="text-xs text-slate-400">{{ metaEvenements.total }} événement(s)</span>
        <div class="flex items-center gap-2">
          <button class="inline-flex items-center gap-1 rounded-lg border border-slate-200 dark:border-slate-700 px-3 py-1.5 text-xs font-bold disabled:opacity-40"
            :disabled="metaEvenements.page <= 1 || chargementEvenements" @click="chargerEvenements(metaEvenements.page - 1)">
            <ChevronLeft class="w-3.5 h-3.5" /> Précédent
          </button>
          <span class="text-xs font-bold text-slate-500">{{ metaEvenements.page }} / {{ metaEvenements.derniere_page }}</span>
          <button class="inline-flex items-center gap-1 rounded-lg border border-slate-200 dark:border-slate-700 px-3 py-1.5 text-xs font-bold disabled:opacity-40"
            :disabled="metaEvenements.page >= metaEvenements.derniere_page || chargementEvenements" @click="chargerEvenements(metaEvenements.page + 1)">
            Suivant <ChevronRight class="w-3.5 h-3.5" />
          </button>
        </div>
      </div>
    </div>
  </div>
</template>