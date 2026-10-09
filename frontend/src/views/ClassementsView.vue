<script setup>
import { onMounted, ref, computed } from 'vue'
import { motion, AnimatePresence } from 'motion-v'
import { api, telechargerFichier } from '../services/api.js'
import { toastErreur, toastSucces } from '../stores/toasts.js'
import { Trophy, Star, BarChart2, Medal, Crown, TrendingUp, Loader2, GraduationCap, Award, FileDown } from '@lucide/vue'

const classes = ref([])
const trimestres = ref([])
const classeId = ref('')
const trimestreId = ref('')
const palmares = ref([])
const premierEtablissement = ref(null)
const chargement = ref(false)
const classeActive = ref('')
const telechargement = ref('')

const top3 = computed(() => palmares.value.slice(0, 3))

const medailles = [
  { rang: 2, emoji: '🥈', couleur: 'from-slate-300 to-slate-500', ombre: 'shadow-slate-400/40', hauteur: '120px', suffixe: 'e' },
  { rang: 1, emoji: '🥇', couleur: 'from-amber-400 to-amber-600', ombre: 'shadow-amber-500/50', hauteur: '150px', suffixe: 'er' },
  { rang: 3, emoji: '🥉', couleur: 'from-orange-300 to-orange-500', ombre: 'shadow-orange-400/40', hauteur: '100px', suffixe: 'e' },
]

function rangNumerique (e) {
  const n = parseInt(String(e.rang ?? ''), 10)
  return Number.isNaN(n) ? null : n
}

function eleveMedaille (m) {
  const trouve = top3.value.find(e => rangNumerique(e) === m.rang)
  if (trouve) return trouve
  return top3.value[m.rang - 1] || null
}

function rangAffiche (e) {
  const n = rangNumerique(e)
  return n === null ? '—' : n + ordinale(n)
}

function ordinale (n) {
  if (n === 1) return 'er'
  return 'e'
}

function trimestreActif () {
  return trimestres.value.find(t => t.actif)?.id ?? trimestres.value[0]?.id
}

async function charger () {
  const [c, t] = await Promise.all([api.get('/classes'), api.get('/trimestres')])
  classes.value = c.data
  trimestres.value = t.data
}

async function chargerClassements () {
  if (!classeId.value) return
  chargement.value = true
  palmares.value = []
  premierEtablissement.value = null
  classeActive.value = classes.value.find(c => c.id === Number(classeId.value))?.nom ?? ''
  try {
    const tid = trimestreId.value || trimestreActif()
    try {
      const p = await api.get(`/classes/${classeId.value}/palmares?trimestre_id=${tid}`)
      palmares.value = p.data || []
    } catch (e) {}

    if (palmares.value.length === 0) {
      const insc = await api.get(`/classes/${classeId.value}/inscriptions`)
      const inscrits = (insc.data || []).filter(i => i.statut === 'actif')
      palmares.value = inscrits.map((i, idx) => ({
        rang: idx + 1,
        eleve_id: i.eleve_id,
        nom: i.nom || 'Élève',
        prenoms: i.prenoms || '',
        moyenne_generale: null,
        mention: 'Notes non saisies',
        decision: 'En attente',
      }))
    }

    try {
      const h = await api.get(`/tableau-honneur?trimestre_id=${tid}`)
      if (h.data && h.data.length > 0) premierEtablissement.value = h.data[0]
    } catch {}
  } catch (e) { toastErreur(e.message) } finally { chargement.value = false }
}

async function telechargerAttestation (type) {
  if (!classeId.value) return
  const tid = trimestreId.value || trimestreActif()
  telechargement.value = type
  try {
    await telechargerFichier(
      `/classes/${classeId.value}/attestations/premier-de-${type}?trimestre_id=${tid}`,
      type === 'cycle' ? 'attestation-1er-cycle.pdf' : 'attestation-1er-classe.pdf',
    )
    toastSucces('Attestation téléchargée.')
  } catch (e) {
    toastErreur(e.message)
  } finally {
    telechargement.value = ''
  }
}

function nomEleve (e) { return e.eleve?.nom || e.nom || 'Élève' }
function prenomsEleve (e) { return e.eleve?.prenoms || e.prenoms || '' }

function moyenneColor (val) {
  if (!val || val === null) return 'text-slate-400 dark:text-slate-600'
  const n = Number(val)
  if (n >= 14) return 'text-emerald-600 dark:text-emerald-400'
  if (n >= 10) return 'text-amber-600 dark:text-amber-400'
  return 'text-red-600 dark:text-red-400'
}

function mentionBadge (mention) {
  if (!mention) return 'bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400'
  if (mention.includes('Très Bien')) return 'bg-emerald-100 dark:bg-emerald-500/20 text-emerald-700 dark:text-emerald-400'
  if (mention.includes('Bien')) return 'bg-blue-100 dark:bg-blue-500/20 text-blue-700 dark:text-blue-400'
  if (mention.includes('Assez')) return 'bg-amber-100 dark:bg-amber-500/20 text-amber-700 dark:text-amber-400'
  return 'bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400'
}

onMounted(async () => {
  await charger()
  trimestreId.value = trimestreActif() ?? ''
})
</script>

<template>
  <div class="space-y-6">
    <!-- En-tête -->
    <div>
      <div class="flex items-center gap-3">
        <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-amber-500 to-orange-600 text-white flex items-center justify-center shadow-lg shadow-amber-600/25">
          <Trophy class="w-6 h-6" />
        </div>
        <div>
          <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-slate-900 dark:text-white">Classements & Palmarès</h1>
          <p class="text-slate-500 dark:text-slate-400 mt-0.5 text-sm font-medium">Rangs, podium et tableau d'honneur — données en temps réel.</p>
        </div>
      </div>
    </div>

    <!-- Premier de l'établissement -->
    <AnimatePresence>
      <motion.div
        v-if="premierEtablissement"
        :initial="{ opacity: 0, y: -20, scale: 0.98 }"
        :animate="{ opacity: 1, y: 0, scale: 1 }"
        :exit="{ opacity: 0, y: -10 }"
        :transition="{ type: 'spring', stiffness: 120, damping: 16 }"
        class="relative overflow-hidden rounded-3xl bg-gradient-to-r from-amber-500 via-orange-500 to-amber-500 shadow-xl shadow-amber-500/30 text-white p-6 sm:p-8 flex items-center gap-5 sm:gap-8 animate-gradient bg-[length:200%_100%]"
      >
        <div class="absolute -top-10 -right-10 w-44 h-44 rounded-full bg-white/15 blur-2xl pointer-events-none"></div>
        <motion.div
          :initial="{ scale: 0, rotate: -30 }" :animate="{ scale: 1, rotate: 0 }" :transition="{ type: 'spring', stiffness: 200, damping: 12, delay: 0.2 }"
          class="w-20 h-20 sm:w-24 sm:h-24 rounded-3xl bg-white/20 backdrop-blur-sm border-2 border-white/30 flex items-center justify-center shadow-inner shrink-0"
        >
          <Crown class="w-10 h-10 sm:w-12 sm:h-12 text-white drop-shadow-lg" />
        </motion.div>
        <div class="relative">
          <p class="text-amber-100 text-[10px] font-black uppercase tracking-[0.25em] mb-1.5">Premier de l'Établissement</p>
          <h2 class="text-2xl sm:text-3xl font-black leading-tight">{{ nomEleve(premierEtablissement) }} {{ prenomsEleve(premierEtablissement) }}</h2>
          <p class="text-amber-100 mt-1 font-semibold text-sm">
            {{ premierEtablissement.eleve?.classe || premierEtablissement.classe || classeActive || 'Classe actuelle' }}
            · Moyenne <strong>{{ premierEtablissement.moyenne_generale || 'N/A' }}/20</strong>
          </p>
        </div>
        <div class="hidden sm:flex items-center gap-1.5 ml-auto bg-white/20 border border-white/25 rounded-full px-4 py-2 text-xs font-black uppercase tracking-wider backdrop-blur-sm">
          <Star class="w-4 h-4 text-amber-200 fill-amber-200" /> Tableau d'honneur
        </div>
      </motion.div>
    </AnimatePresence>

    <!-- Filtres -->
    <div class="rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm p-6">
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 items-end">
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Classe</label>
          <div class="relative">
            <GraduationCap class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
            <select v-model="classeId"
              class="w-full pl-9 pr-8 py-3 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all appearance-none">
              <option value="" disabled>Choisir une classe…</option>
              <option v-for="c in classes" :key="c.id" :value="c.id">{{ c.nom }}</option>
            </select>
          </div>
        </div>
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Trimestre</label>
          <select v-model="trimestreId"
            class="w-full px-3 py-3 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all appearance-none">
            <option v-for="t in trimestres" :key="t.id" :value="t.id">T{{ t.numero }} — {{ t.annee_scolaire_libelle }}</option>
          </select>
        </div>
        <motion.button
          :disabled="!classeId || chargement"
          :while-hover="{ scale: !chargement && classeId ? 1.02 : 1 }"
          :while-tap="{ scale: 0.98 }"
          class="inline-flex items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 hover:from-emerald-600 hover:to-teal-700 text-white px-6 py-3 text-sm font-black disabled:opacity-50 shadow-lg shadow-emerald-600/25 transition-all lg:col-span-1"
          @click="chargerClassements"
        >
          <Loader2 v-if="chargement" class="w-4 h-4 animate-spin" />
          <Trophy v-else class="w-4 h-4" />
          Afficher le classement
        </motion.button>
      </div>
    </div>

    <!-- Attestations -->
    <AnimatePresence>
      <motion.div
        v-if="classeId"
        :initial="{ opacity: 0, y: 16 }" :animate="{ opacity: 1, y: 0 }" :transition="{ type: 'spring', stiffness: 140, damping: 18 }"
        class="rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm p-6"
      >
        <div class="flex items-start gap-3 flex-wrap">
          <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-amber-500 to-orange-600 text-white flex items-center justify-center shadow-lg shadow-amber-600/25 shrink-0">
            <Award class="w-6 h-6" />
          </div>
          <div class="flex-1 min-w-[200px]">
            <h2 class="font-black text-slate-900 dark:text-white">Attestations d'honneur</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 font-medium">Délivrez un PDF au lauréat du trimestre — générez d'abord les bulletins.</p>
          </div>
          <div class="flex flex-wrap gap-2 ml-auto">
            <motion.button
              :disabled="!!telechargement"
              :while-hover="{ scale: telechargement ? 1 : 1.03 }" :while-tap="{ scale: 0.97 }"
              class="inline-flex items-center gap-2 rounded-xl border border-amber-200 dark:border-amber-500/30 bg-amber-50 dark:bg-amber-500/10 text-amber-700 dark:text-amber-400 px-4 py-2.5 text-sm font-black disabled:opacity-50 transition-all"
              @click="telechargerAttestation('classe')"
            >
              <Loader2 v-if="telechargement === 'classe'" class="w-4 h-4 animate-spin" />
              <FileDown v-else class="w-4 h-4" />
              1er de la classe
            </motion.button>
            <motion.button
              :disabled="!!telechargement"
              :while-hover="{ scale: telechargement ? 1 : 1.03 }" :while-tap="{ scale: 0.97 }"
              class="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-amber-500 to-orange-600 hover:from-amber-600 hover:to-orange-700 text-white px-4 py-2.5 text-sm font-black disabled:opacity-50 shadow-lg shadow-amber-600/25 transition-all"
              @click="telechargerAttestation('cycle')"
            >
              <Loader2 v-if="telechargement === 'cycle'" class="w-4 h-4 animate-spin" />
              <Crown v-else class="w-4 h-4" />
              1er du cycle
            </motion.button>
          </div>
        </div>
      </motion.div>
    </AnimatePresence>

    <!-- Podium -->
    <AnimatePresence>
      <motion.div
        v-if="!chargement && top3.length > 0"
        :initial="{ opacity: 0, y: 24 }" :animate="{ opacity: 1, y: 0 }" :transition="{ type: 'spring', stiffness: 120, damping: 18 }"
        class="rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm p-6 sm:p-10"
      >
        <div class="text-center mb-8">
          <h2 class="font-black text-slate-900 dark:text-white">Le Podium</h2>
          <p class="text-xs text-slate-400 dark:text-slate-500 font-semibold mt-1">Classe {{ classeActive }} — {{ classeActive ? 'trimestre en cours' : '' }}</p>
        </div>

        <div class="grid grid-cols-3 gap-3 sm:gap-6 items-end max-w-md mx-auto">
          <motion.div
            v-for="(m, i) in medailles"
            :key="m.rang"
            :initial="{ opacity: 0, y: 60 }"
            :animate="{ opacity: 1, y: 0, transition: { delay: 0.2 + i * 0.12, type: 'spring', stiffness: 140, damping: 16 } }"
            class="group"
          >
            <div class="text-center">
              <motion.div :while-hover="{ scale: 1.06, y: -4 }" class="rounded-2xl bg-slate-50 dark:bg-slate-800/60 border border-slate-100 dark:border-slate-700/60 p-3 sm:p-4 relative overflow-hidden">
                <div class="absolute top-0 left-0 right-0 h-1.5 bg-gradient-to-r" :class="m.couleur"></div>
                <template v-if="eleveMedaille(m)">
                  <div class="text-3xl sm:text-4xl mb-1.5 filter drop-shadow">{{ m.emoji }}</div>
                  <div class="font-black text-xs sm:text-sm text-slate-900 dark:text-white leading-tight truncate" :title="nomEleve(eleveMedaille(m))">{{ nomEleve(eleveMedaille(m)) }}</div>
                  <div class="text-[10px] text-slate-400 dark:text-slate-500 truncate">{{ prenomsEleve(eleveMedaille(m)) }}</div>
                  <div class="mt-2 text-lg sm:text-xl font-black tabular-nums" :class="moyenneColor(eleveMedaille(m).moyenne_generale)">
                    {{ eleveMedaille(m).moyenne_generale ? eleveMedaille(m).moyenne_generale : '—' }}
                  </div>
                  <div class="mt-1 inline-flex items-center justify-center text-white text-[10px] font-black rounded-full shadow-md px-2 py-0.5 bg-gradient-to-br" :class="m.couleur">
                    {{ m.rang }}<sup>{{ m.suffixe }}</sup> — {{ eleveMedaille(m).mention || '…' }}
                  </div>
                </template>
              </motion.div>
              <!-- Socle -->
              <div class="mx-2 rounded-b-xl bg-gradient-to-b flex items-center justify-center text-white font-black" :class="[m.couleur, m.ombre]" :style="{ height: m.hauteur }">
                <Medal class="w-5 h-5 opacity-80" />
              </div>
            </div>
          </motion.div>
        </div>
      </motion.div>
    </AnimatePresence>

    <!-- Tableau complet -->
    <AnimatePresence mode="wait">
      <motion.div
        v-if="!chargement && palmares.length > 0"
        :key="'table'"
        :initial="{ opacity: 0, y: 20 }" :animate="{ opacity: 1, y: 0 }" :exit="{ opacity: 0 }"
        class="rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm overflow-hidden"
      >
        <div class="px-6 py-4 border-b border-slate-200/80 dark:border-slate-800 bg-slate-50/60 dark:bg-slate-800/40 flex items-center justify-between flex-wrap gap-3">
          <h2 class="font-black text-slate-900 dark:text-white flex items-center gap-2">
            <BarChart2 class="w-5 h-5 text-emerald-500" /> Classement complet
          </h2>
          <span class="text-xs font-bold text-slate-400 dark:text-slate-500">{{ palmares.length }} élève(s)</span>
        </div>
        <div class="overflow-x-auto">
          <table class="w-full text-sm text-left">
            <thead>
              <tr class="bg-slate-50 dark:bg-slate-800/50 text-slate-500 dark:text-slate-400 text-xs uppercase font-bold border-b border-slate-200 dark:border-slate-800">
                <th class="px-4 py-3 text-center">Rang</th>
                <th class="px-6 py-3">Élève</th>
                <th class="px-4 py-3 text-center">Moyenne</th>
                <th class="px-4 py-3">Mention</th>
                <th class="px-4 py-3">Décision</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
              <motion.tr
                v-for="(eleve, i) in palmares"
                :key="eleve.eleve_id || i"
                :initial="{ opacity: 0, x: -12 }"
                :animate="{ opacity: 1, x: 0, transition: { delay: i * 0.03 } }"
                class="hover:bg-emerald-50/40 dark:hover:bg-emerald-500/5 transition-colors"
              >
                <td class="px-4 py-4 text-center">
                  <span class="inline-flex w-8 h-8 items-center justify-center rounded-lg text-sm font-black shadow-sm"
                    :class="rangNumerique(eleve) === 1 ? 'bg-gradient-to-br from-amber-400 to-amber-600 text-white shadow-amber-500/30' : rangNumerique(eleve) === 2 ? 'bg-gradient-to-br from-slate-300 to-slate-500 text-white' : rangNumerique(eleve) === 3 ? 'bg-gradient-to-br from-orange-300 to-orange-500 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400'">
                    {{ rangAffiche(eleve) }}
                  </span>
                </td>
                <td class="px-6 py-4">
                  <div class="font-black text-slate-900 dark:text-white">{{ nomEleve(eleve) }}</div>
                  <div class="text-xs text-slate-500 dark:text-slate-400">{{ prenomsEleve(eleve) }}</div>
                </td>
                <td class="px-4 py-4 text-center font-black text-lg tabular-nums" :class="moyenneColor(eleve.moyenne_generale)">
                  {{ eleve.moyenne_generale ? eleve.moyenne_generale : '—' }}
                </td>
                <td class="px-4 py-4">
                  <span class="inline-block px-2.5 py-1 rounded-full text-xs font-black" :class="mentionBadge(eleve.mention)">{{ eleve.mention || '—' }}</span>
                </td>
                <td class="px-4 py-4 text-sm font-bold"
                  :class="eleve.decision?.toLowerCase().includes('admis') ? 'text-emerald-600 dark:text-emerald-400' : eleve.decision?.toLowerCase().includes('redoub') ? 'text-amber-600 dark:text-amber-400' : eleve.decision?.toLowerCase().includes('réorient') ? 'text-red-600 dark:text-red-400' : 'text-slate-500 dark:text-slate-400'">
                  {{ eleve.decision || 'En attente' }}
                </td>
              </motion.tr>
            </tbody>
          </table>
        </div>
      </motion.div>

      <!-- États -->
      <motion.div
        v-if="chargement"
        :key="'chargement'"
        :initial="{ opacity: 0 }" :animate="{ opacity: 1 }" :exit="{ opacity: 0 }"
        class="flex justify-center py-20"
      >
        <div class="w-10 h-10 border-[3px] border-emerald-500 border-t-transparent rounded-full animate-spin"></div>
      </motion.div>
      <motion.div
        v-else-if="classeId && palmares.length === 0"
        :key="'vide'"
        :initial="{ opacity: 0 }" :animate="{ opacity: 1 }" :exit="{ opacity: 0 }"
        class="rounded-3xl border border-dashed border-slate-300 dark:border-slate-700 bg-white/50 dark:bg-slate-900/50 p-16 text-center"
      >
        <Trophy class="w-12 h-12 text-slate-300 dark:text-slate-600 mx-auto mb-3" />
        <p class="text-slate-600 dark:text-slate-300 font-bold">Aucun classement disponible</p>
        <p class="text-xs text-slate-400 dark:text-slate-500 mt-1">Saisissez d'abord les notes ou générez les bulletins.</p>
      </motion.div>
      <motion.div
        v-else-if="!classeId"
        :key="'attend'"
        :initial="{ opacity: 0 }" :animate="{ opacity: 1 }" :exit="{ opacity: 0 }"
        class="rounded-3xl border border-dashed border-slate-300 dark:border-slate-700 bg-white/50 dark:bg-slate-900/50 p-16 text-center"
      >
        <div class="w-14 h-14 rounded-2xl bg-gradient-to-br from-slate-100 to-slate-200 dark:from-slate-800 dark:to-slate-700 flex items-center justify-center mx-auto mb-4">
          <TrendingUp class="w-7 h-7 text-slate-400 dark:text-slate-500" />
        </div>
        <p class="text-slate-600 dark:text-slate-300 font-bold">Sélectionnez une classe</p>
        <p class="text-xs text-slate-400 dark:text-slate-500 mt-1">Pour afficher le podium et le classement complet.</p>
      </motion.div>
    </AnimatePresence>
  </div>
</template>