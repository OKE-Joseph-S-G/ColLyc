<script setup>
import { ref } from 'vue'
import { useAuth } from '../stores/auth.js'
import { User, Lock, Mail, Phone, Shield, Save, CheckCircle2, XCircle, Loader2, KeyRound } from '@lucide/vue'

const { state, mettreAJourProfil } = useAuth()

const infos = ref({
  nom: state.user?.nom_complet || state.user?.name || '',
  email: state.user?.email || '',
  telephone: state.user?.telephone || '',
})

const mdp = ref({
  actuel: '',
  nouveau: '',
  confirmation: ''
})

const enCours = ref(false)
const message = ref('')
const erreur = ref('')

function afficherMessage (texte) {
  message.value = texte
  erreur.value = ''
  setTimeout(() => message.value = '', 3000)
}

function afficherErreur (texte) {
  erreur.value = texte
  message.value = ''
}

async function sauvegarderInfos() {
  enCours.value = true
  erreur.value = ''
  try {
    await mettreAJourProfil({
      name: infos.value.nom,
      email: infos.value.email,
      telephone: infos.value.telephone,
    })
    afficherMessage('Informations personnelles mises à jour avec succès.')
  } catch (e) {
    afficherErreur(e.message)
  } finally {
    enCours.value = false
  }
}

async function sauvegarderMdp() {
  if (mdp.value.nouveau !== mdp.value.confirmation) {
    afficherErreur('Les nouveaux mots de passe ne correspondent pas.')
    return
  }
  enCours.value = true
  erreur.value = ''
  try {
    const { api } = await import('../services/api.js')
    await api.post('/auth/mot-de-passe', {
      actuel: mdp.value.actuel,
      nouveau: mdp.value.nouveau,
      nouveau_confirmation: mdp.value.confirmation,
    })
    mdp.value = { actuel: '', nouveau: '', confirmation: '' }
    afficherMessage('Mot de passe modifié avec succès.')
  } catch (e) {
    afficherErreur(e.message)
  } finally {
    enCours.value = false
  }
}
</script>

<template>
  <div class="animate-in fade-in duration-500 max-w-4xl mx-auto space-y-8">
    <div class="flex items-center gap-4 mb-8">
      <div class="w-16 h-16 rounded-2xl bg-emerald-100 dark:bg-emerald-500/20 text-emerald-600 dark:text-emerald-400 flex items-center justify-center text-2xl font-bold shadow-sm">
        {{ (state.user?.nom_complet || state.user?.name || 'U').charAt(0) }}
      </div>
      <div>
        <h1 class="text-2xl sm:text-3xl font-bold text-slate-900 dark:text-white tracking-tight">Mon Profil</h1>
        <p class="text-slate-500 dark:text-slate-400 mt-1 text-sm flex items-center gap-2">
          <Shield class="w-4 h-4 text-emerald-500" /> Rôle : {{ state.user?.role_libelle || 'Administrateur' }}
        </p>
      </div>
    </div>

    <div v-if="message" class="bg-emerald-50 dark:bg-emerald-500/10 border border-emerald-200 dark:border-emerald-500/20 text-emerald-700 dark:text-emerald-400 px-4 py-3 rounded-xl flex items-center gap-3">
      <CheckCircle2 class="w-5 h-5" /> {{ message }}
    </div>
    <div v-if="erreur" class="bg-red-50 dark:bg-red-500/10 border border-red-200 dark:border-red-500/20 text-red-700 dark:text-red-400 px-4 py-3 rounded-xl flex items-center gap-3">
      <XCircle class="w-5 h-5" /> {{ erreur }}
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
      <!-- Informations personnelles -->
      <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-sm overflow-hidden">
        <div class="p-5 border-b border-slate-100 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-800/50 flex items-center gap-2">
          <User class="w-5 h-5 text-slate-400" />
          <h2 class="font-bold text-slate-900 dark:text-white">Informations personnelles</h2>
        </div>
        <form @submit.prevent="sauvegarderInfos" class="p-6 space-y-5">
          <div class="space-y-1.5">
            <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300">Nom complet</label>
            <div class="relative">
              <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400"><User class="w-4 h-4" /></div>
              <input v-model="infos.nom" type="text" required class="block w-full pl-10 pr-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none">
            </div>
          </div>
          <div class="space-y-1.5">
            <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300">Adresse Email</label>
            <div class="relative">
              <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400"><Mail class="w-4 h-4" /></div>
              <input v-model="infos.email" type="email" required class="block w-full pl-10 pr-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none">
            </div>
          </div>
          <div class="space-y-1.5">
            <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300">Téléphone</label>
            <div class="relative">
              <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400"><Phone class="w-4 h-4" /></div>
              <input v-model="infos.telephone" type="text" class="block w-full pl-10 pr-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none">
            </div>
          </div>
          <button type="submit" :disabled="enCours" class="w-full flex items-center justify-center gap-2 rounded-xl bg-slate-900 dark:bg-emerald-600 hover:bg-slate-800 dark:hover:bg-emerald-700 text-white py-2.5 text-sm font-bold disabled:opacity-50 transition-all">
            <Loader2 v-if="enCours" class="w-4 h-4 animate-spin" />
            <Save v-else class="w-4 h-4" /> Sauvegarder les infos
          </button>
        </form>
      </div>

      <!-- Sécurité -->
      <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-sm overflow-hidden">
        <div class="p-5 border-b border-slate-100 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-800/50 flex items-center gap-2">
          <KeyRound class="w-5 h-5 text-slate-400" />
          <h2 class="font-bold text-slate-900 dark:text-white">Mot de passe & Sécurité</h2>
        </div>
        <form @submit.prevent="sauvegarderMdp" class="p-6 space-y-5">
          <div class="space-y-1.5">
            <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300">Mot de passe actuel</label>
            <div class="relative">
              <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400"><Lock class="w-4 h-4" /></div>
              <input v-model="mdp.actuel" type="password" required class="block w-full pl-10 pr-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none">
            </div>
          </div>
          <div class="space-y-1.5">
            <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300">Nouveau mot de passe</label>
            <div class="relative">
              <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400"><Lock class="w-4 h-4" /></div>
              <input v-model="mdp.nouveau" type="password" required class="block w-full pl-10 pr-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none">
            </div>
          </div>
          <div class="space-y-1.5">
            <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300">Confirmer le mot de passe</label>
            <div class="relative">
              <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400"><Lock class="w-4 h-4" /></div>
              <input v-model="mdp.confirmation" type="password" required class="block w-full pl-10 pr-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none">
            </div>
          </div>
          <button type="submit" :disabled="enCours || !mdp.actuel || !mdp.nouveau" class="w-full flex items-center justify-center gap-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white py-2.5 text-sm font-bold disabled:opacity-50 transition-all">
            <Loader2 v-if="enCours" class="w-4 h-4 animate-spin" />
            <Save v-else class="w-4 h-4" /> Modifier le mot de passe
          </button>
        </form>
      </div>
    </div>
  </div>
</template>
