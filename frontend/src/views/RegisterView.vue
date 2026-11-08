<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuth } from '../stores/auth.js'
import { User, Mail, Lock, Loader2, ArrowRight } from '@lucide/vue'

const { inscription, accueil } = useAuth()
const router = useRouter()

const nom = ref('')
const email = ref('')
const password = ref('')
const confirmation = ref('')
const erreur = ref('')
const chargement = ref(false)

async function soumettre () {
  erreur.value = ''
  chargement.value = true
  try {
    await inscription({
      nom: nom.value,
      email: email.value,
      password: password.value,
      password_confirmation: confirmation.value,
    })
    router.push(accueil())
  } catch (e) {
    erreur.value = e.message
  } finally {
    chargement.value = false
  }
}
</script>

<template>
  <div class="min-h-screen relative flex items-center justify-center font-sans text-slate-800 p-4 lg:p-8">
    <RouterLink
      to="/"
      class="absolute left-4 top-4 z-20 inline-flex items-center gap-2 rounded-xl border border-white/20 bg-emerald-950/40 px-3.5 py-2 text-xs font-bold text-white backdrop-blur transition-colors hover:bg-emerald-950/60 sm:left-8 sm:top-8"
    >
      <ArrowRight class="w-3.5 h-3.5 rotate-180" />
      Accueil
    </RouterLink>

    <!-- Image d'arrière-plan globale -->
    <div class="absolute inset-0 bg-[url('/bg-ecoliers.jpg')] bg-cover bg-center"></div>
    
    <!-- Superpositions (Overlays) pour garantir la lisibilité -->
    <div class="absolute inset-0 bg-emerald-950/40 mix-blend-multiply"></div>
    <div class="absolute inset-0 bg-gradient-to-t from-emerald-950/80 via-emerald-900/40 to-transparent"></div>

    <!-- Carte Centrale de Connexion (Effet Verre / Glassmorphism) -->
    <div class="relative w-full max-w-md bg-white/10 backdrop-blur-md rounded-[2rem] shadow-[0_8px_32px_0_rgba(0,0,0,0.3)] border border-white/20 p-8 sm:p-10 animate-in fade-in slide-in-from-bottom-8 duration-700 text-white">
      
      <!-- En-tête -->
      <div class="text-center mb-8">
        <h1 class="text-3xl font-black text-white mb-2 tracking-tight drop-shadow-md">Créer un compte</h1>
        <p class="text-emerald-50/80 font-medium text-sm drop-shadow">Rejoignez la plateforme ColLyc en tant que parent d'élève. Vos identifiants vous sont transmis par l'établissement.</p>
      </div>

      <!-- Formulaire -->
      <form class="space-y-5" @submit.prevent="soumettre">
        <div class="space-y-1.5">
          <label class="block text-sm font-bold text-white drop-shadow-sm">Nom complet</label>
          <div class="relative group">
            <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none text-white/60 group-focus-within:text-white transition-colors">
              <User class="w-5 h-5" />
            </div>
            <input
              v-model="nom"
              type="text"
              required
              class="block w-full pl-12 pr-4 py-3.5 bg-white/10 border border-white/20 rounded-xl text-white placeholder-white/50 focus:outline-none focus:ring-2 focus:ring-emerald-400/50 focus:border-emerald-400 focus:bg-white/20 transition-all shadow-sm backdrop-blur-sm"
              placeholder="KOFFI Jean"
            >
          </div>
        </div>

        <div class="space-y-1.5">
          <label class="block text-sm font-bold text-white drop-shadow-sm">Adresse Email</label>
          <div class="relative group">
            <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none text-white/60 group-focus-within:text-white transition-colors">
              <Mail class="w-5 h-5" />
            </div>
            <input
              v-model="email"
              type="email"
              required
              class="block w-full pl-12 pr-4 py-3.5 bg-white/10 border border-white/20 rounded-xl text-white placeholder-white/50 focus:outline-none focus:ring-2 focus:ring-emerald-400/50 focus:border-emerald-400 focus:bg-white/20 transition-all shadow-sm backdrop-blur-sm"
              placeholder="vous@exemple.com"
            >
          </div>
        </div>
        
        <div class="space-y-1.5">
          <label class="block text-sm font-bold text-white drop-shadow-sm">Mot de passe</label>
          <div class="relative group">
            <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none text-white/60 group-focus-within:text-white transition-colors">
              <Lock class="w-5 h-5" />
            </div>
            <input
              v-model="password"
              type="password"
              required
              minlength="8"
              class="block w-full pl-12 pr-4 py-3.5 bg-white/10 border border-white/20 rounded-xl text-white placeholder-white/50 focus:outline-none focus:ring-2 focus:ring-emerald-400/50 focus:border-emerald-400 focus:bg-white/20 transition-all shadow-sm backdrop-blur-sm"
              placeholder="8 caractères minimum"
            >
          </div>
        </div>

        <div class="space-y-1.5">
          <label class="block text-sm font-bold text-white drop-shadow-sm">Confirmer le mot de passe</label>
          <div class="relative group">
            <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none text-white/60 group-focus-within:text-white transition-colors">
              <Lock class="w-5 h-5" />
            </div>
            <input
              v-model="confirmation"
              type="password"
              required
              minlength="8"
              class="block w-full pl-12 pr-4 py-3.5 bg-white/10 border border-white/20 rounded-xl text-white placeholder-white/50 focus:outline-none focus:ring-2 focus:ring-emerald-400/50 focus:border-emerald-400 focus:bg-white/20 transition-all shadow-sm backdrop-blur-sm"
              placeholder="••••••••"
            >
          </div>
        </div>

        <!-- Erreur -->
        <div v-if="erreur" class="flex items-start gap-3 p-4 rounded-xl bg-red-500/20 backdrop-blur-sm border border-red-500/30 text-red-100 text-sm animate-in fade-in slide-in-from-top-2 shadow-sm">
          <div class="mt-0.5">⚠️</div>
          <div>{{ erreur }}</div>
        </div>

        <!-- Bouton de validation -->
        <button
          type="submit"
          :disabled="chargement"
          class="mt-4 group relative w-full flex justify-center items-center gap-2 py-4 px-4 border border-emerald-400/50 text-base font-bold rounded-xl text-emerald-950 bg-emerald-400 hover:bg-emerald-300 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-emerald-400 focus:ring-offset-emerald-900 disabled:opacity-70 disabled:cursor-not-allowed transition-all duration-300 shadow-[0_0_15px_rgba(52,211,153,0.4)] hover:shadow-[0_0_25px_rgba(52,211,153,0.6)]"
        >
          <Loader2 v-if="chargement" class="w-5 h-5 animate-spin" />
          <span v-else>{{ chargement ? 'Création en cours...' : 'S\'inscrire' }}</span>
          <ArrowRight v-if="!chargement" class="w-4 h-4 group-hover:translate-x-1 transition-transform" />
        </button>
      </form>

      <div class="mt-6 flex items-center gap-4">
        <div class="flex-1 border-t border-white/20"></div>
        <span class="text-xs text-white/70 font-medium">OU</span>
        <div class="flex-1 border-t border-white/20"></div>
      </div>

      <!-- Bouton Google Auth -->
      <button class="mt-6 w-full flex items-center justify-center gap-3 py-3.5 px-4 bg-white hover:bg-slate-50 text-slate-700 font-bold rounded-xl transition-all shadow-sm border border-transparent">
        <svg class="w-5 h-5" viewBox="0 0 24 24">
          <path d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" fill="#4285F4"/>
          <path d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" fill="#34A853"/>
          <path d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z" fill="#FBBC05"/>
          <path d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z" fill="#EA4335"/>
        </svg>
        S'inscrire avec Google
      </button>

      <!-- Lien Connexion -->
      <p class="mt-8 text-center text-sm text-white/80">
        Vous avez déjà un compte ? 
        <RouterLink to="/login" class="font-bold text-emerald-300 hover:text-emerald-200 hover:underline transition-all">Connectez-vous</RouterLink>
      </p>
    </div>
  </div>
</template>
