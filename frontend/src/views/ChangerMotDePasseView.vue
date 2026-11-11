<script setup>
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'
import { motion } from 'motion-v'
import { useAuth } from '../stores/auth.js'
import { Lock, KeyRound, Loader2, ArrowRight, School, AlertTriangle } from '@lucide/vue'

const { state, premiereConnexion, accueil } = useAuth()
const router = useRouter()

// Le mot de passe provisoire n'a pas la même origine selon le compte : la
// famille reçoit le matricule de l'enfant, le personnel un mot de passe qui lui
// a été communiqué.
const origineProvisoire = computed(() => state.user?.role === 'parent'
  ? 'Première connexion : votre mot de passe provisoire était le matricule de votre enfant.'
  : 'Première connexion : utilisez le mot de passe provisoire qui vous a été communiqué, puis choisissez le vôtre.')

const motDePasse = ref('')
const confirmation = ref('')
const erreur = ref('')
const chargement = ref(false)

async function soumettre () {
  erreur.value = ''
  if (motDePasse.value.length < 8) {
    erreur.value = 'Le mot de passe doit contenir au moins 8 caractères.'
    return
  }
  if (motDePasse.value !== confirmation.value) {
    erreur.value = 'Les deux mots de passe ne correspondent pas.'
    return
  }
  chargement.value = true
  try {
    await premiereConnexion(motDePasse.value)
    router.push(accueil())
  } catch (e) {
    erreur.value = e.message
  } finally {
    chargement.value = false
  }
}
</script>

<template>
  <div class="min-h-screen bg-slate-950 flex items-center justify-center p-4">
    <div class="absolute inset-0 bg-grid opacity-[0.15]"></div>
    <motion.div
      :initial="{ opacity: 0, y: 30, scale: 0.96 }"
      :animate="{ opacity: 1, y: 0, scale: 1 }"
      :transition="{ type: 'spring', stiffness: 120, damping: 18 }"
      class="relative w-full max-w-md"
    >
      <div class="rounded-[1.75rem] glass-strong border border-white/10 shadow-2xl shadow-black/50 overflow-hidden">
        <div class="h-1.5 bg-gradient-to-r from-amber-400 via-orange-500 to-amber-400"></div>
        <div class="p-8 sm:p-10">
          <div class="text-center mb-8">
            <div class="inline-flex items-center justify-center w-[4.5rem] h-[4.5rem] rounded-2xl bg-gradient-to-br from-amber-500 to-orange-600 shadow-xl shadow-amber-500/30 mb-5">
              <KeyRound class="w-9 h-9 text-white" />
            </div>
            <h1 class="text-2xl font-black tracking-tight text-white">Définissez votre mot de passe</h1>
            <p class="text-sm text-slate-400 mt-2 font-medium">
              {{ origineProvisoire }}
            </p>
          </div>

          <form class="space-y-5" @submit.prevent="soumettre">
            <div>
              <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-2">Nouveau mot de passe</label>
              <div class="relative group">
                <Lock class="w-5 h-5 absolute left-4 top-1/2 -translate-y-1/2 text-slate-500 group-focus-within:text-emerald-400 transition-colors" />
                <input
                  v-model="motDePasse"
                  type="password"
                  required
                  minlength="8"
                  class="w-full pl-12 pr-4 py-3.5 rounded-xl bg-slate-900/60 border border-slate-700/80 text-white placeholder-slate-500 text-sm focus:border-emerald-500/60 focus:ring-2 focus:ring-emerald-500/20 focus:bg-slate-900/80 transition-all"
                  placeholder="8 caractères minimum"
                >
              </div>
            </div>

            <div>
              <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-2">Confirmation</label>
              <div class="relative group">
                <Lock class="w-5 h-5 absolute left-4 top-1/2 -translate-y-1/2 text-slate-500 group-focus-within:text-emerald-400 transition-colors" />
                <input
                  v-model="confirmation"
                  type="password"
                  required
                  minlength="8"
                  class="w-full pl-12 pr-4 py-3.5 rounded-xl bg-slate-900/60 border border-slate-700/80 text-white placeholder-slate-500 text-sm focus:border-emerald-500/60 focus:ring-2 focus:ring-emerald-500/20 focus:bg-slate-900/80 transition-all"
                  placeholder="Retapez le mot de passe"
                >
              </div>
            </div>

            <div v-if="erreur" class="flex items-start gap-3 p-3.5 rounded-xl bg-red-500/10 border border-red-500/30 text-red-300 text-sm">
              <AlertTriangle class="w-5 h-5 shrink-0 mt-0.5" />
              <span>{{ erreur }}</span>
            </div>

            <motion.button
              type="submit"
              :disabled="chargement"
              :while-hover="{ scale: chargement ? 1 : 1.02 }"
              :while-tap="{ scale: 0.98 }"
              class="group relative w-full flex items-center justify-center gap-2 py-4 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 text-white font-bold text-sm shadow-lg shadow-emerald-600/30 disabled:opacity-60 disabled:cursor-not-allowed transition-colors"
            >
              <Loader2 v-if="chargement" class="w-5 h-5 animate-spin" />
              <template v-else>
                <span>Enregistrer le mot de passe</span>
                <ArrowRight class="w-4 h-4 group-hover:translate-x-1 transition-transform" />
              </template>
            </motion.button>
          </form>

          <div class="mt-7 flex items-center gap-2 justify-center text-xs text-slate-500">
            <School class="w-4 h-4" />
            ColLyc — Espace parent
          </div>
        </div>
      </div>
    </motion.div>
  </div>
</template>