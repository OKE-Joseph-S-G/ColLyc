<script setup>
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { AnimatePresence, motion, useMotionValue, useSpring } from 'motion-v'
import { useAuth } from '../stores/auth.js'
import { Mail, Lock, Loader2, ArrowRight, School, ShieldCheck, TrendingUp, AlertTriangle } from '@lucide/vue'

const { login, accueil } = useAuth()
const router = useRouter()

const identifiant = ref('admin@collyc.bj')
const password = ref('')
const erreur = ref('')
const chargement = ref(false)
const secousse = ref(0)

const profsDemo = [
  'emile.tchabi@collyc.bj',
  'koffi.agossa@collyc.bj',
  'edwige.hounsou@collyc.bj',
  'serges.gbaguidi@collyc.bj',
  'reine.dossou@collyc.bj',
  'fidele.tchibozo@collyc.bj',
  'lucrece.akpaki@collyc.bj',
  'judicael.koudjra@collyc.bj',
  'grace.sodabi@collyc.bj',
  'boris.mensah@collyc.bj',
  'mireille.adjovi@collyc.bj',
]

// Parallax à la souris
const sx = useMotionValue(0)
const sy = useMotionValue(0)
const rx = useSpring(sx, { stiffness: 60, damping: 20 })
const ry = useSpring(sy, { stiffness: 60, damping: 20 })

function surSouris (e) {
  const { innerWidth: w, innerHeight: h } = window
  sx.set(((e.clientX / w) - 0.5) * 24)
  sy.set(((e.clientY / h) - 0.5) * 24)
}

async function soumettre () {
  erreur.value = ''
  chargement.value = true
  try {
    await login(identifiant.value, password.value)
    router.push(accueil())
  } catch (e) {
    erreur.value = e.message
    secousse.value++
  } finally {
    chargement.value = false
  }
}

onMounted(() => window.addEventListener('mousemove', surSouris, { passive: true }))
</script>

<template>
  <div class="relative min-h-screen overflow-hidden bg-slate-950 flex items-center justify-center p-4 lg:p-8" @mousemove="surSouris">
    <!-- Fond : grille + blobs -->
    <div class="absolute inset-0 bg-grid opacity-[0.15]"></div>
    <motion.div
      class="absolute -top-24 -left-24 w-[34rem] h-[34rem] rounded-full bg-gradient-to-br from-emerald-500/30 to-teal-500/20 blur-3xl animate-float"
      :style="{ x: rx, y: ry }"
    />
    <motion.div
      class="absolute -bottom-32 -right-20 w-[40rem] h-[40rem] rounded-full bg-gradient-to-br from-blue-600/20 to-violet-600/15 blur-3xl animate-float-slow"
      :style="{ x: rx, y: ry }"
    />
    <div class="absolute top-1/3 right-10 w-72 h-72 rounded-full bg-emerald-400/10 blur-3xl animate-float-slow" />

    <!-- Carte flottante décorative (gauche, desktop) -->
    <motion.div
      class="hidden xl:flex absolute left-16 top-1/2 -translate-y-1/2 flex-col gap-5"
      :initial="{ opacity: 0, x: -40 }"
      :animate="{ opacity: 1, x: 0 }"
      :transition="{ type: 'spring', stiffness: 80, delay: 0.4 }"
    >
      <div class="w-64 rounded-3xl glass-strong border border-white/10 p-6 animate-float">
        <div class="flex items-center gap-3 mb-4">
          <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-emerald-500 to-teal-600 flex items-center justify-center shadow-lg shadow-emerald-500/30">
            <TrendingUp class="w-5 h-5 text-white" />
          </div>
          <div>
            <div class="text-white font-bold text-sm">Taux de réussite</div>
            <div class="text-[11px] text-slate-400">Toutes classes confondues</div>
          </div>
        </div>
        <div class="flex items-end justify-between">
          <div class="text-4xl font-black text-white">76<span class="text-lg text-emerald-400">%</span></div>
          <div class="flex items-center gap-1 text-xs font-bold text-emerald-400 bg-emerald-500/15 rounded-full px-2 py-1">▲ +4,2%</div>
        </div>
        <div class="mt-4 h-2 rounded-full bg-slate-800 overflow-hidden">
          <motion.div class="h-full rounded-full bg-gradient-to-r from-emerald-500 to-teal-400"
            :initial="{ width: 0 }" :animate="{ width: '76%' }" :transition="{ delay: 1.2, duration: 1.4, ease: 'easeOut' }" />
        </div>
      </div>
      <div class="w-64 rounded-3xl glass-strong border border-white/10 p-6 animate-float" style="animation-delay: 1.4s">
        <div class="flex items-center gap-3 mb-3">
          <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-blue-500 to-indigo-600 flex items-center justify-center shadow-lg shadow-blue-500/30">
            <ShieldCheck class="w-5 h-5 text-white" />
          </div>
          <div class="text-white font-bold text-sm">Radar IA scolaire</div>
        </div>
        <div class="flex items-center gap-2 text-[11px] text-slate-300">
          <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
          Surveillance active · 12 classes
        </div>
      </div>
    </motion.div>

    <!-- Carte de connexion -->
    <motion.div
      :key="secousse"
      :initial="{ opacity: 0, y: 40, scale: 0.96 }"
      :animate="{ opacity: 1, y: 0, scale: 1 }"
      :transition="{ type: 'spring', stiffness: 120, damping: 18 }"
      :class="[secousse > 0 ? 'animate-shake' : '']"
      class="relative w-full max-w-md"
    >
      <div class="rounded-[1.75rem] glass-strong border border-white/10 shadow-2xl shadow-black/50 overflow-hidden">
        <!-- Bandeau dégradé supérieur -->
        <div class="h-1.5 bg-gradient-to-r from-emerald-400 via-teal-500 to-emerald-400 animate-gradient bg-[length:200%_100%]"></div>

        <div class="p-8 sm:p-10">
          <div class="text-center mb-8">
            <motion.div
              :initial="{ scale: 0, rotate: -20 }"
              :animate="{ scale: 1, rotate: 0 }"
              :transition="{ type: 'spring', stiffness: 200, damping: 14, delay: 0.15 }"
              class="inline-flex items-center justify-center w-[4.5rem] h-[4.5rem] rounded-2xl bg-gradient-to-br from-emerald-500 to-teal-600 shadow-xl shadow-emerald-500/40 mb-5"
            >
              <School class="w-9 h-9 text-white" />
            </motion.div>
            <motion.h1
              :initial="{ opacity: 0, y: 10 }" :animate="{ opacity: 1, y: 0 }" :transition="{ delay: 0.3 }"
              class="text-3xl font-black tracking-tight text-white"
            >
              ColLyc<span class="text-emerald-400">.</span>
            </motion.h1>
            <motion.p
              :initial="{ opacity: 0 }" :animate="{ opacity: 1 }" :transition="{ delay: 0.42 }"
              class="text-sm text-slate-400 mt-2 font-medium"
            >
              Plateforme de gestion des collèges & lycées du Bénin
            </motion.p>
          </div>

          <form class="space-y-5" @submit.prevent="soumettre">
            <motion.div :initial="{ opacity: 0, x: -20 }" :animate="{ opacity: 1, x: 0 }" :transition="{ delay: 0.5 }">
              <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-2">Email ou téléphone</label>
              <div class="relative group">
                <Mail class="w-5 h-5 absolute left-4 top-1/2 -translate-y-1/2 text-slate-500 group-focus-within:text-emerald-400 transition-colors" />
                <input
                  v-model="identifiant"
                  type="text"
                  required
                  class="w-full pl-12 pr-4 py-3.5 rounded-xl bg-slate-900/60 border border-slate-700/80 text-white placeholder-slate-500 text-sm focus:border-emerald-500/60 focus:ring-2 focus:ring-emerald-500/20 focus:bg-slate-900/80 transition-all"
                  placeholder="ex : admin@collyc.bj ou 01 97 03 33 33"
                >
              </div>
            </motion.div>

            <motion.div :initial="{ opacity: 0, x: -20 }" :animate="{ opacity: 1, x: 0 }" :transition="{ delay: 0.62 }">
              <div class="flex items-center justify-between mb-2">
                <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider">Mot de passe</label>
                <a href="#" class="text-xs font-semibold text-emerald-400 hover:text-emerald-300 transition-colors">Mot de passe oublié ?</a>
              </div>
              <div class="relative group">
                <Lock class="w-5 h-5 absolute left-4 top-1/2 -translate-y-1/2 text-slate-500 group-focus-within:text-emerald-400 transition-colors" />
                <input
                  v-model="password"
                  type="password"
                  required
                  class="w-full pl-12 pr-4 py-3.5 rounded-xl bg-slate-900/60 border border-slate-700/80 text-white placeholder-slate-500 text-sm focus:border-emerald-500/60 focus:ring-2 focus:ring-emerald-500/20 focus:bg-slate-900/80 transition-all"
                  placeholder="••••••••"
                >
              </div>
            </motion.div>

            <AnimatePresence>
              <motion.div
                v-if="erreur"
                :initial="{ opacity: 0, height: 0 }"
                :animate="{ opacity: 1, height: 'auto' }"
                :exit="{ opacity: 0, height: 0 }"
                class="overflow-hidden"
              >
                <div class="flex items-start gap-3 p-3.5 rounded-xl bg-red-500/10 border border-red-500/30 text-red-300 text-sm">
                  <AlertTriangle class="w-5 h-5 shrink-0 mt-0.5" />
                  <span>{{ erreur }}</span>
                </div>
              </motion.div>
            </AnimatePresence>

            <motion.button
              type="submit"
              :disabled="chargement"
              :while-hover="{ scale: chargement ? 1 : 1.02, boxShadow: '0 8px 30px rgba(16,185,129,0.35)' }"
              :while-tap="{ scale: 0.98 }"
              :initial="{ opacity: 0, y: 14 }"
              :animate="{ opacity: 1, y: 0 }"
              :transition="{ delay: 0.74 }"
              class="group relative w-full flex items-center justify-center gap-2 py-4 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 text-white font-bold text-sm shadow-lg shadow-emerald-600/30 disabled:opacity-60 disabled:cursor-not-allowed transition-colors"
            >
              <Loader2 v-if="chargement" class="w-5 h-5 animate-spin" />
              <template v-else>
                <span>Se connecter</span>
                <ArrowRight class="w-4 h-4 group-hover:translate-x-1 transition-transform" />
              </template>
            </motion.button>
          </form>

          <motion.div
            :initial="{ opacity: 0 }" :animate="{ opacity: 1 }" :transition="{ delay: 0.9 }"
            class="mt-7 text-center text-xs text-slate-500"
          >
            Compte de démonstration — <span class="font-bold text-slate-300">admin@collyc.bj / parent@collyc.bj</span> (mot de passe : password)
          </motion.div>

          <details class="mt-3 rounded-xl bg-slate-900/40 border border-slate-700/60 p-3">
            <summary class="text-[11px] font-bold text-slate-300 cursor-pointer select-none">
              Comptes professeurs — mot de passe : <code class="text-emerald-400">password</code> <span class="font-normal text-slate-500">(à changer à la 1re connexion)</span>
            </summary>
            <div class="mt-2 grid grid-cols-1 gap-1">
              <div v-for="m in profsDemo" :key="m" class="text-[11px] font-medium text-slate-400 truncate">{{ m }}</div>
            </div>
          </details>
        </div>
      </div>
    </motion.div>
  </div>
</template>