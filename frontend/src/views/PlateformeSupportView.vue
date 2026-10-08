<script setup>
import { computed, onMounted, ref } from 'vue'
import { api } from '../services/api.js'
import { RefreshCw, Loader2, AlertTriangle, LifeBuoy, Send, Check } from '@lucide/vue'

const tickets = ref([])
const chargement = ref(true)
const erreur = ref('')
const filtre = ref('')
const selection = ref(null)
const reponse = ref('')
const envoi = ref(false)
const chargementFil = ref(false)

const STATUTS = [
  { value: 'ouvert', label: 'Ouvert', classe: 'bg-amber-100 text-amber-700 dark:bg-amber-500/10 dark:text-amber-400' },
  { value: 'en_cours', label: 'En cours', classe: 'bg-blue-100 text-blue-700 dark:bg-blue-500/10 dark:text-blue-400' },
  { value: 'resolu', label: 'Résolu', classe: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-400' },
  { value: 'ferme', label: 'Fermé', classe: 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300' },
]
const PRIORITES = {
  basse: 'text-slate-400',
  normale: 'text-blue-500',
  haute: 'text-red-500',
}

function classeStatut (v) { return STATUTS.find((s) => s.value === v)?.classe ?? '' }
function libelleStatut (v) { return STATUTS.find((s) => s.value === v)?.label ?? v }

const ticketsFiltres = computed(() => tickets.value)

async function charger () {
  chargement.value = true
  erreur.value = ''
  try {
    const suffixe = filtre.value ? `?statut=${filtre.value}` : ''
    const rep = await api.get(`/plateforme/tickets${suffixe}`)
    tickets.value = rep.data ?? []
    if (selection.value) {
      selection.value = tickets.value.find((t) => t.id === selection.value.id) ?? null
    }
  } catch (e) {
    erreur.value = e.message
  } finally {
    chargement.value = false
  }
}

async function ouvrir (ticket) {
  selection.value = ticket
  reponse.value = ''
  chargementFil.value = true
  erreur.value = ''
  try {
    const rep = await api.get(`/plateforme/tickets/${ticket.id}`)
    selection.value = rep.data
  } catch (e) {
    erreur.value = e.message
  } finally {
    chargementFil.value = false
  }
}

async function repondre (statut) {
  if (!selection.value) return
  envoi.value = true
  erreur.value = ''
  try {
    const rep = await api.post(`/plateforme/tickets/${selection.value.id}/repondre`, {
      reponse: reponse.value,
      ...(statut ? { statut } : {}),
    })
    await charger()
    if (rep.data) selection.value = rep.data
    reponse.value = ''
  } catch (e) {
    erreur.value = e.message
  } finally {
    envoi.value = false
  }
}

async function changerStatut (statut) {
  if (!selection.value) return
  envoi.value = true
  erreur.value = ''
  try {
    await api.patch(`/plateforme/tickets/${selection.value.id}/statut`, { statut })
    await charger()
  } catch (e) {
    erreur.value = e.message
  } finally {
    envoi.value = false
  }
}

onMounted(charger)
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
      <div>
        <h1 class="text-2xl font-black tracking-tight text-slate-900 dark:text-white flex items-center gap-2">
          <LifeBuoy class="w-6 h-6 text-slate-400" /> Support & tickets
        </h1>
        <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">Demandes des écoles, toutes confondues. Répondre marque le ticket résolu par défaut.</p>
      </div>
      <button class="inline-flex items-center gap-2 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-4 py-2.5 text-sm font-bold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors disabled:opacity-60" :disabled="chargement" @click="charger">
        <RefreshCw class="w-4 h-4" :class="chargement && 'animate-spin'" /> Rafraîchir
      </button>
    </div>

    <div v-if="erreur" class="flex items-center gap-3 rounded-2xl border border-red-200 dark:border-red-500/30 bg-red-50 dark:bg-red-500/10 px-4 py-3">
      <AlertTriangle class="w-5 h-5 text-red-600 dark:text-red-400" />
      <p class="text-sm font-bold text-red-800 dark:text-red-300">{{ erreur }}</p>
    </div>

    <div class="flex flex-wrap gap-2">
      <button class="rounded-full px-4 py-1.5 text-xs font-bold transition-colors" :class="filtre === '' ? 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300'" @click="filtre = ''; charger()">Tous</button>
      <button v-for="s in STATUTS" :key="s.value" class="rounded-full px-4 py-1.5 text-xs font-bold transition-colors" :class="filtre === s.value ? 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300'" @click="filtre = s.value; charger()">{{ s.label }}</button>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-5 gap-5">
      <div class="lg:col-span-3 rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 overflow-hidden">
        <div v-if="chargement" class="flex items-center justify-center gap-3 py-16 text-slate-400">
          <Loader2 class="w-5 h-5 animate-spin" /><span class="text-sm font-bold">Chargement…</span>
        </div>
        <div v-else-if="ticketsFiltres.length === 0" class="py-16 text-center text-sm text-slate-400">Aucun ticket.</div>
        <div v-else class="divide-y divide-slate-100 dark:divide-slate-800 max-h-[70vh] overflow-y-auto">
          <button v-for="t in ticketsFiltres" :key="t.id" class="w-full text-left px-5 py-4 hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors" :class="selection?.id === t.id && 'bg-emerald-50/60 dark:bg-emerald-500/5'" @click="ouvrir(t)">
            <div class="flex items-center justify-between gap-2">
              <span class="font-bold text-slate-800 dark:text-slate-200 truncate">{{ t.sujet }}</span>
              <span class="text-[11px] font-bold uppercase tracking-wider px-2 py-0.5 rounded-full shrink-0" :class="classeStatut(t.statut)">{{ t.statut_libelle }}</span>
            </div>
            <div class="mt-1 flex items-center gap-2 text-xs text-slate-400">
              <span class="truncate">{{ t.etablissement?.nom ?? '—' }}</span>
              <span>·</span>
              <span :class="PRIORITES[t.priorite] ?? ''">{{ t.priorite_libelle }}</span>
            </div>
          </button>
        </div>
      </div>

      <div class="lg:col-span-2 rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
        <div v-if="!selection" class="flex flex-col items-center justify-center py-16 text-slate-400">
          <LifeBuoy class="w-8 h-8 mb-2" />
          <p class="text-sm font-bold">Sélectionnez un ticket</p>
        </div>
        <template v-else>
          <div class="flex items-start justify-between gap-2">
            <h2 class="font-black text-slate-900 dark:text-white">{{ selection.sujet }}</h2>
            <span class="text-[11px] font-bold uppercase tracking-wider px-2 py-0.5 rounded-full shrink-0" :class="classeStatut(selection.statut)">{{ selection.statut_libelle }}</span>
          </div>
          <p class="mt-1 text-xs text-slate-400">{{ selection.etablissement?.nom }} · {{ selection.auteur }} · {{ selection.cree_le }}</p>
          <p class="mt-3 text-sm text-slate-700 dark:text-slate-200 whitespace-pre-wrap rounded-xl bg-slate-50 dark:bg-slate-800/60 p-3">{{ selection.message }}</p>

          <div v-if="chargementFil" class="flex items-center justify-center gap-2 py-4 text-slate-400">
            <Loader2 class="w-4 h-4 animate-spin" /><span class="text-xs font-bold">Chargement du fil…</span>
          </div>

          <div v-for="m in selection.messages ?? []" :key="m.id" class="mt-3 rounded-xl p-3" :class="m.role === 'plateforme' ? 'border border-emerald-200 dark:border-emerald-500/30 bg-emerald-50 dark:bg-emerald-500/10' : 'border border-slate-200 dark:border-slate-700'">
            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-1">{{ m.role === 'plateforme' ? 'Réponse ColLyc' : "L'école" }}<span v-if="m.auteur"> — {{ m.auteur }}</span> · {{ m.cree_le }}</p>
            <p class="text-sm text-slate-700 dark:text-slate-200 whitespace-pre-wrap">{{ m.contenu }}</p>
          </div>

          <div v-if="selection.reponse && (selection.messages?.length ?? 0) === 0" class="mt-3 rounded-xl border border-emerald-200 dark:border-emerald-500/30 bg-emerald-50 dark:bg-emerald-500/10 p-3">
            <p class="text-[11px] font-bold uppercase tracking-wider text-emerald-600 dark:text-emerald-400 mb-1">Réponse — {{ selection.repondeur }}</p>
            <p class="text-sm text-emerald-900 dark:text-emerald-200 whitespace-pre-wrap">{{ selection.reponse }}</p>
          </div>

          <div class="mt-4">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Répondre</span>
            <textarea v-model="reponse" rows="4" class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40" placeholder="Votre réponse…"></textarea>
          </div>

          <div class="mt-3 flex flex-wrap gap-2">
            <button class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 px-3 py-2 text-xs font-bold text-white disabled:opacity-60" :disabled="envoi || !reponse.trim()" @click="repondre('resolu')">
              <Send class="w-3.5 h-3.5" /> Répondre & résoudre
            </button>
            <button v-for="s in ['en_cours', 'ferme']" :key="s" class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 dark:border-slate-700 px-3 py-2 text-xs font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800 disabled:opacity-60" :disabled="envoi" @click="changerStatut(s)">
              <Check class="w-3.5 h-3.5" /> {{ libelleStatut(s) }}
            </button>
          </div>
        </template>
      </div>
    </div>
  </div>
</template>
