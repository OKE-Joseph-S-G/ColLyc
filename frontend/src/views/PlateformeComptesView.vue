<script setup>
import { onMounted, reactive, ref } from 'vue'
import { api } from '../services/api.js'
import { RefreshCw, Loader2, AlertTriangle, Plus, UserCog, ShieldCheck, ShieldOff, X, KeyRound } from '@lucide/vue'

const comptes = ref([])
const chargement = ref(true)
const erreur = ref('')
const message = ref('')

const creation = ref(false)
const enregistrement = ref(false)
const erreurForm = ref('')
const formulaire = reactive({ name: '', email: '', password: '' })

// Réinitialisation du mot de passe d'un compte plateforme.
const reinitialisation = ref(null)
const nouveauMotDePasse = ref('')
const envoiReset = ref(false)
const erreurReset = ref('')

async function charger () {
  chargement.value = true
  erreur.value = ''
  try {
    const rep = await api.get('/plateforme/utilisateurs')
    comptes.value = rep.data ?? []
  } catch (e) {
    erreur.value = e.message
  } finally {
    chargement.value = false
  }
}

function ouvrirCreation () {
  Object.assign(formulaire, { name: '', email: '', password: '' })
  erreurForm.value = ''
  creation.value = true
}

async function creer () {
  enregistrement.value = true
  erreurForm.value = ''
  try {
    await api.post('/plateforme/utilisateurs', { ...formulaire })
    message.value = 'Compte créé. Le mot de passe devra être changé à la première connexion.'
    creation.value = false
    await charger()
  } catch (e) {
    erreurForm.value = e.message
  } finally {
    enregistrement.value = false
  }
}

async function basculer (compte) {
  erreur.value = ''
  message.value = ''
  try {
    const rep = await api.patch(`/plateforme/utilisateurs/${compte.id}`)
    message.value = rep.message
    await charger()
  } catch (e) {
    erreur.value = e.message
  }
}

function ouvrirReinitialisation (compte) {
  nouveauMotDePasse.value = ''
  erreurReset.value = ''
  reinitialisation.value = compte
}

async function reinitialiser () {
  if (!reinitialisation.value) return
  envoiReset.value = true
  erreurReset.value = ''
  try {
    const rep = await api.post(`/plateforme/utilisateurs/${reinitialisation.value.id}/reinitialiser-mot-de-passe`, {
      password: nouveauMotDePasse.value,
    })
    message.value = rep.message
    reinitialisation.value = null
    await charger()
  } catch (e) {
    erreurReset.value = e.message
  } finally {
    envoiReset.value = false
  }
}

onMounted(charger)
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
      <div>
        <h1 class="text-2xl font-black tracking-tight text-slate-900 dark:text-white flex items-center gap-2">
          <UserCog class="w-6 h-6 text-slate-400" /> Comptes plateforme
        </h1>
        <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">Administrateurs ColLyc. Une désactivation se fait sans suppression, pour préserver l'historique.</p>
      </div>
      <div class="flex items-center gap-2">
        <button class="inline-flex items-center gap-2 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-4 py-2.5 text-sm font-bold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors disabled:opacity-60" :disabled="chargement" @click="charger">
          <RefreshCw class="w-4 h-4" :class="chargement && 'animate-spin'" /> Rafraîchir
        </button>
        <button class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white transition-colors" @click="ouvrirCreation">
          <Plus class="w-4 h-4" /> Nouveau compte
        </button>
      </div>
    </div>

    <div v-if="erreur" class="flex items-center gap-3 rounded-2xl border border-red-200 dark:border-red-500/30 bg-red-50 dark:bg-red-500/10 px-4 py-3">
      <AlertTriangle class="w-5 h-5 text-red-600 dark:text-red-400" />
      <p class="text-sm font-bold text-red-800 dark:text-red-300">{{ erreur }}</p>
    </div>
    <div v-if="message" class="rounded-2xl border border-emerald-200 dark:border-emerald-500/30 bg-emerald-50 dark:bg-emerald-500/10 px-4 py-3">
      <p class="text-sm font-bold text-emerald-800 dark:text-emerald-300">{{ message }}</p>
    </div>

    <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 overflow-hidden">
      <div v-if="chargement" class="flex items-center justify-center gap-3 py-16 text-slate-400">
        <Loader2 class="w-5 h-5 animate-spin" /><span class="text-sm font-bold">Chargement…</span>
      </div>
      <div v-else-if="comptes.length === 0" class="py-16 text-center text-sm text-slate-400">Aucun compte plateforme.</div>
      <div v-else class="divide-y divide-slate-100 dark:divide-slate-800">
        <div v-for="c in comptes" :key="c.id" class="flex items-center justify-between gap-4 px-5 py-4">
          <div class="flex items-center gap-3 min-w-0">
            <span class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0" :class="c.desactive_le ? 'bg-slate-100 dark:bg-slate-800 text-slate-400' : 'bg-emerald-100 dark:bg-emerald-500/10 text-emerald-600 dark:text-emerald-400'">
              <component :is="c.desactive_le ? ShieldOff : ShieldCheck" class="w-5 h-5" />
            </span>
            <div class="min-w-0">
              <div class="font-bold text-slate-800 dark:text-slate-200 truncate">{{ c.nom }}</div>
              <div class="text-xs text-slate-400 truncate">{{ c.email }} · {{ c.role_libelle }}</div>
            </div>
          </div>
          <div class="flex items-center gap-3 shrink-0">
            <button class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 dark:border-slate-700 px-3 py-1.5 text-xs font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors" @click="ouvrirReinitialisation(c)">
              <KeyRound class="w-3.5 h-3.5" /> Réinitialiser
            </button>
            <span class="text-[11px] font-bold uppercase tracking-wider" :class="c.desactive_le ? 'text-red-500' : 'text-emerald-500'">
              {{ c.desactive_le ? 'Désactivé' : 'Actif' }}
            </span>
            <button class="rounded-lg border px-3 py-1.5 text-xs font-bold transition-colors" :class="c.desactive_le ? 'border-emerald-200 text-emerald-600 hover:bg-emerald-50 dark:hover:bg-emerald-500/10' : 'border-red-200 text-red-600 hover:bg-red-50 dark:hover:bg-red-500/10'" @click="basculer(c)">
              {{ c.desactive_le ? 'Réactiver' : 'Désactiver' }}
            </button>
          </div>
        </div>
      </div>
    </div>

    <div v-if="creation" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-sm p-4" @click.self="!enregistrement && (creation = false)">
      <div class="w-full max-w-md rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 shadow-2xl">
        <div class="flex items-center justify-between px-5 py-4 border-b border-slate-100 dark:border-slate-800">
          <h2 class="font-black text-slate-900 dark:text-white">Nouveau compte plateforme</h2>
          <button class="p-1.5 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-400" :disabled="enregistrement" @click="creation = false"><X class="w-4 h-4" /></button>
        </div>
        <div class="p-5 space-y-4">
          <div v-if="erreurForm" class="rounded-xl border border-red-200 dark:border-red-500/30 bg-red-50 dark:bg-red-500/10 px-3 py-2">
            <p class="text-xs font-bold text-red-700 dark:text-red-300">{{ erreurForm }}</p>
          </div>
          <label class="block">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Nom complet</span>
            <input v-model="formulaire.name" type="text" class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40" />
          </label>
          <label class="block">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Adresse e-mail</span>
            <input v-model="formulaire.email" type="email" class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40" />
          </label>
          <label class="block">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Mot de passe provisoire</span>
            <input v-model="formulaire.password" type="password" class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40" />
            <span class="mt-1 block text-[11px] text-slate-400">8 caractères minimum. Sera exigé au changement à la première connexion.</span>
          </label>
        </div>
        <div class="flex justify-end gap-2 px-5 py-4 border-t border-slate-100 dark:border-slate-800">
          <button class="rounded-xl px-4 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800" :disabled="enregistrement" @click="creation = false">Annuler</button>
          <button class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white disabled:opacity-60" :disabled="enregistrement" @click="creer">
            <Loader2 v-if="enregistrement" class="w-4 h-4 animate-spin" /><Plus v-else class="w-4 h-4" /> Créer
          </button>
        </div>
      </div>
    </div>

    <div v-if="reinitialisation" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-sm p-4" @click.self="!envoiReset && (reinitialisation = null)">
      <div class="w-full max-w-md rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 shadow-2xl">
        <div class="flex items-center justify-between px-5 py-4 border-b border-slate-100 dark:border-slate-800">
          <h2 class="font-black text-slate-900 dark:text-white">Réinitialiser le mot de passe</h2>
          <button class="p-1.5 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-400" :disabled="envoiReset" @click="reinitialisation = null"><X class="w-4 h-4" /></button>
        </div>
        <div class="p-5 space-y-4">
          <p class="text-sm text-slate-600 dark:text-slate-300">
            Émettre un mot de passe provisoire pour <strong class="font-black">{{ reinitialisation.nom }}</strong> ({{ reinitialisation.email }}). Il devra être changé à la première connexion.
          </p>
          <div v-if="erreurReset" class="rounded-xl border border-red-200 dark:border-red-500/30 bg-red-50 dark:bg-red-500/10 px-3 py-2">
            <p class="text-xs font-bold text-red-700 dark:text-red-300">{{ erreurReset }}</p>
          </div>
          <label class="block">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Nouveau mot de passe provisoire</span>
            <input v-model="nouveauMotDePasse" type="password" class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40" />
            <span class="mt-1 block text-[11px] text-slate-400">8 caractères minimum. Sera exigé au changement à la première connexion.</span>
          </label>
        </div>
        <div class="flex justify-end gap-2 px-5 py-4 border-t border-slate-100 dark:border-slate-800">
          <button class="rounded-xl px-4 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800" :disabled="envoiReset" @click="reinitialisation = null">Annuler</button>
          <button class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white disabled:opacity-60" :disabled="envoiReset" @click="reinitialiser">
            <Loader2 v-if="envoiReset" class="w-4 h-4 animate-spin" /><KeyRound v-else class="w-4 h-4" /> Réinitialiser
          </button>
        </div>
      </div>
    </div>
  </div>
</template>
