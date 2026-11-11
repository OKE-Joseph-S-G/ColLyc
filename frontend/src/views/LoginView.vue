<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { AnimatePresence, motion, useMotionValue, useSpring } from 'motion-v'
import { useAuth } from '../stores/auth.js'
import { useComptabilite } from '../composables/useComptabilite.js'
import { useEspaceParent } from '../composables/useEspaceParent.js'
import { api } from '../services/api.js'
import UiModal from '../components/ui/UiModal.vue'
import { Mail, Lock, Loader2, ArrowRight, School, ShieldCheck, TrendingUp, AlertTriangle, KeyRound, CheckCircle2 } from '@lucide/vue'

const { login, accueil } = useAuth()
const { reinitialiser: reinitialiserComptabilite } = useComptabilite()
const { reinitialiser: reinitialiserEspaceParent } = useEspaceParent()
const router = useRouter()

const identifiant = ref('admin@collyc.bj')
const password = ref('')
const erreur = ref('')
const chargement = ref(false)
const secousse = ref(0)

// Réinitialisation du mot de passe par code (demande → code → succès).
const oubliOuvert = ref(false)
const etapeOubli = ref('demande')
const oubliIdentifiant = ref('')
const oubliCode = ref('')
const nouveauMdp = ref('')
const confirmationMdp = ref('')
const oubliEnCours = ref(false)
const msgOubli = ref('')
const erreurOubli = ref('')

// Les adresses @collyc.bj sont des identifiants système : elles ne reçoivent
// pas de courrier. On le signale pour rediriger vers le téléphone.
const identifiantSysteme = computed(() => /@collyc\.bj$/i.test(oubliIdentifiant.value.trim()))

function ouvrirOubli () {
  oubliIdentifiant.value = identifiant.value || ''
  oubliCode.value = ''
  nouveauMdp.value = ''
  confirmationMdp.value = ''
  msgOubli.value = ''
  erreurOubli.value = ''
  etapeOubli.value = 'demande'
  oubliOuvert.value = true
}

function fermerOubli () {
  if (oubliEnCours.value) return
  oubliOuvert.value = false
}

async function demanderCode () {
  if (!oubliIdentifiant.value.trim()) {
    erreurOubli.value = 'Entrez l\'email ou le numéro de téléphone de votre compte.'
    return
  }
  oubliEnCours.value = true
  erreurOubli.value = ''
  try {
    const rep = await api.post('/auth/oubli-mdp', { identifiant: oubliIdentifiant.value.trim() })
    msgOubli.value = rep.message ?? 'Un code vous a été envoyé si un compte correspond.'
    etapeOubli.value = 'code'
  } catch (e) {
    erreurOubli.value = e.message
  } finally {
    oubliEnCours.value = false
  }
}

async function reinitialiser () {
  if (!/^\d{6}$/.test(oubliCode.value)) {
    erreurOubli.value = 'Le code comporte 6 chiffres.'
    return
  }
  if (nouveauMdp.value.length < 8) {
    erreurOubli.value = 'Le nouveau mot de passe doit contenir au moins 8 caractères.'
    return
  }
  if (nouveauMdp.value !== confirmationMdp.value) {
    erreurOubli.value = 'Les deux mots de passe ne correspondent pas.'
    return
  }
  oubliEnCours.value = true
  erreurOubli.value = ''
  try {
    const rep = await api.post('/auth/reinitialiser-mot-de-passe', {
      identifiant: oubliIdentifiant.value.trim(),
      code: oubliCode.value,
      nouveau_mot_de_passe: nouveauMdp.value,
      nouveau_mot_de_passe_confirmation: confirmationMdp.value,
    })
    msgOubli.value = rep.message ?? 'Mot de passe réinitialisé.'
    etapeOubli.value = 'succes'
  } catch (e) {
    erreurOubli.value = e.message
  } finally {
    oubliEnCours.value = false
  }
}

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
    // Une session précédente a pu laisser la caisse ou les enfants d'une autre
    // école en mémoire : on repart d'un état vierge avant d'ouvrir l'espace.
    reinitialiserComptabilite()
    reinitialiserEspaceParent()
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
    <!-- Retour à la vitrine : un visiteur arrivé par erreur ne doit pas être
         enfermé dans l'écran de connexion. -->
    <RouterLink
      to="/"
      class="absolute left-4 top-4 z-20 inline-flex items-center gap-2 rounded-xl border border-white/10 bg-slate-900/60 px-3.5 py-2 text-xs font-bold text-slate-300 backdrop-blur transition-colors hover:border-white/20 hover:bg-slate-900/80 hover:text-white sm:left-8 sm:top-8"
    >
      <ArrowRight class="w-3.5 h-3.5 rotate-180" />
      Accueil
    </RouterLink>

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
                <a href="#mot-de-passe-oublie" @click.prevent="ouvrirOubli" class="text-xs font-semibold text-emerald-400 hover:text-emerald-300 transition-colors">Mot de passe oublié ?</a>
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
            Compte de démonstration — <span class="font-bold text-slate-300">admin@collyc.bj / parentXXXX@collyc.bj</span> (mot de passe : password)
          </motion.div>

          <p class="mt-4 text-center text-sm text-slate-400">
            Vous dirigez une école ?
            <RouterLink to="/inscription-ecole" class="font-bold text-emerald-400 hover:text-emerald-300 hover:underline transition-all">Inscrire votre établissement</RouterLink>
          </p>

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

    <!-- Modale « Mot de passe oublié » : demande du code puis réinitialisation -->
    <UiModal :ouvert="oubliOuvert" @fermer="fermerOubli" titre="Mot de passe oublié" sous-titre="Réinitialisation par code de sécurité">
      <template v-if="etapeOubli === 'demande'">
        <p class="text-sm text-slate-600 dark:text-slate-300 mb-4 leading-relaxed">
          Entrez la <strong>numéro de téléphone</strong> enregistré (recommandé) ou votre email : un code à 6 chiffres vous sera envoyé. Il expire après 15 minutes.
        </p>
        <label class="block text-xs font-bold text-slate-600 dark:text-slate-400 uppercase tracking-wide mb-2">Email ou téléphone</label>
        <input
          v-model="oubliIdentifiant"
          type="text"
          @keyup.enter="demanderCode"
          class="block w-full px-4 py-3 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-white text-sm focus:border-emerald-500/60 focus:ring-2 focus:ring-emerald-500/20 transition-all"
          placeholder="ex : 01 97 03 33 33 ou email fonctionnel"
        >
        <div v-if="identifiantSysteme" class="mt-3 flex items-start gap-2 p-3 rounded-xl bg-amber-50 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/20 text-amber-700 dark:text-amber-400 text-xs leading-relaxed">
          <AlertTriangle class="w-4 h-4 shrink-0 mt-0.5" />
          <span>
            Cette adresse (<span class="font-mono">@collyc.bj</span>) est un identifiant de connexion généré par le système : elle ne reçoit pas de courrier. Entrez plutôt le <strong>numéro de téléphone</strong> enregistré auprès de votre école, ou demandez à l'école de mettre à jour votre email.
          </span>
        </div>
      </template>

      <template v-else-if="etapeOubli === 'code'">
        <p class="text-sm text-slate-600 dark:text-slate-300 mb-4 leading-relaxed">{{ msgOubli }}</p>
        <div class="space-y-4">
          <div>
            <label class="block text-xs font-bold text-slate-600 dark:text-slate-400 uppercase tracking-wide mb-2">Code à 6 chiffres</label>
            <input
              v-model="oubliCode"
              type="text"
              inputmode="numeric"
              maxlength="6"
              class="block w-full px-4 py-3 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-white text-sm tracking-[0.5em] font-bold text-center focus:border-emerald-500/60 focus:ring-2 focus:ring-emerald-500/20 transition-all"
              placeholder="••••••"
            >
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-600 dark:text-slate-400 uppercase tracking-wide mb-2">Nouveau mot de passe</label>
            <input
              v-model="nouveauMdp"
              type="password"
              class="block w-full px-4 py-3 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-white text-sm focus:border-emerald-500/60 focus:ring-2 focus:ring-emerald-500/20 transition-all"
              placeholder="8 caractères minimum"
            >
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-600 dark:text-slate-400 uppercase tracking-wide mb-2">Confirmer le mot de passe</label>
            <input
              v-model="confirmationMdp"
              type="password"
              @keyup.enter="reinitialiser"
              class="block w-full px-4 py-3 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-white text-sm focus:border-emerald-500/60 focus:ring-2 focus:ring-emerald-500/20 transition-all"
              placeholder="Retapez le mot de passe"
            >
          </div>
        </div>
      </template>

      <template v-else>
        <div class="text-center py-6">
          <div class="w-16 h-16 rounded-full bg-emerald-100 dark:bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 flex items-center justify-center mx-auto mb-4">
            <CheckCircle2 class="w-8 h-8" />
          </div>
          <p class="text-slate-600 dark:text-slate-300 font-semibold">Mot de passe réinitialisé.</p>
          <p class="text-xs text-slate-400 dark:text-slate-500 mt-1">Connectez-vous avec votre nouveau mot de passe.</p>
        </div>
      </template>

      <div v-if="erreurOubli" class="mt-4 flex items-start gap-2 p-3 rounded-xl bg-red-50 dark:bg-red-500/10 border border-red-200 dark:border-red-500/20 text-red-600 dark:text-red-400 text-sm">
        <AlertTriangle class="w-4 h-4 shrink-0 mt-0.5" />
        <span>{{ erreurOubli }}</span>
      </div>

      <template #pied>
        <button
          v-if="etapeOubli !== 'succes'"
          @click="fermerOubli"
          :disabled="oubliEnCours"
          class="inline-flex items-center gap-2 rounded-xl border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800 px-5 py-2.5 text-sm font-bold disabled:opacity-50 transition-all"
        >
          Annuler
        </button>
        <button
          v-if="etapeOubli === 'demande'"
          @click="demanderCode"
          :disabled="oubliEnCours"
          class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white px-6 py-2.5 text-sm font-bold shadow-sm disabled:opacity-50 transition-all"
        >
          <Loader2 v-if="oubliEnCours" class="w-4 h-4 animate-spin" />
          <KeyRound v-else class="w-4 h-4" />
          Envoyer le code
        </button>
        <button
          v-if="etapeOubli === 'code'"
          @click="reinitialiser"
          :disabled="oubliEnCours"
          class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white px-6 py-2.5 text-sm font-bold shadow-sm disabled:opacity-50 transition-all"
        >
          <Loader2 v-if="oubliEnCours" class="w-4 h-4 animate-spin" />
          <Lock v-else class="w-4 h-4" />
          Réinitialiser
        </button>
        <button
          v-if="etapeOubli === 'succes'"
          @click="fermerOubli"
          class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white px-6 py-2.5 text-sm font-bold shadow-sm transition-all"
        >
          Se connecter
        </button>
      </template>
    </UiModal>
  </div>
</template>