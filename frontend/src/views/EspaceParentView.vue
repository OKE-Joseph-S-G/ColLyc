<script setup>
import { computed, onMounted, ref } from 'vue'
import { motion, AnimatePresence } from 'motion-v'
import { api, ouvrirPdf, ouvrirPdfUrl } from '../services/api.js'
import { toastErreur, toastSucces } from '../stores/toasts.js'
import { useAuth } from '../stores/auth.js'
import {
  Users, GraduationCap, FileText, Trophy, Loader2, ChevronDown,
  Download, Award, Medal, Crown, TrendingUp, BarChart2, School,
  Wallet, Receipt, AlertTriangle, FileCheck, CreditCard,
} from '@lucide/vue'
import UiModal from '../components/ui/UiModal.vue'

const { state } = useAuth()

const enfants = ref([])
const trimestres = ref([])
const chargement = ref(false)

const enfantSelectionne = ref(null)
const bulletinsEnfant = ref([])
const chargementBulletins = ref(false)

const detail = ref(null)

const palmares = ref(null)
const chargementPalmares = ref(false)
const trimestreIdPalmares = ref('')
const enfantIdPalmares = ref('')

const onglet = ref('bulletins')
const fraisParEnfant = ref({})
const alertesParEnfant = ref({})
const recapParEnfant = ref({})
const paiementModalOuvert = ref(false)
const paiementEnCours = ref(false)
const enfantPaiement = ref(null)
const fraisSelectionne = ref('')

const mentionColor = (mention) => {
  if (!mention) return 'bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400'
  if (mention.includes('Très Bien')) return 'bg-emerald-100 dark:bg-emerald-500/20 text-emerald-700 dark:text-emerald-400'
  if (mention.includes('Bien')) return 'bg-blue-100 dark:bg-blue-500/20 text-blue-700 dark:text-blue-400'
  if (mention.includes('Assez')) return 'bg-amber-100 dark:bg-amber-500/20 text-amber-700 dark:text-amber-400'
  if (mention.includes('Passable')) return 'bg-orange-100 dark:bg-orange-500/20 text-orange-700 dark:text-orange-400'
  return 'bg-red-100 dark:bg-red-500/20 text-red-600 dark:text-red-400'
}

const moyenneColor = (val) => {
  const n = Number(val)
  if (n >= 14) return 'text-emerald-600 dark:text-emerald-400'
  if (n >= 10) return 'text-amber-600 dark:text-amber-400'
  return 'text-red-600 dark:text-red-400'
}

const initiale = (eleve) => (eleve.prenoms ? eleve.prenoms[0] : (eleve.nom ?? 'A')[0])

const labelEnfants = computed(() => {
  if (enfants.value.length === 1) return '1 enfant'
  return `${enfants.value.length} enfants`
})

const palmaresEnfant = computed(() => palmares.value?.enfants ?? [])
const topClasses = computed(() => palmares.value?.top_classes ?? [])
const premiersClasses = computed(() => palmares.value?.premiers_classes ?? [])
const premierEtablissement = computed(() => palmares.value?.premier_etablissement ?? null)

async function charger () {
  chargement.value = true
  try {
    const [e, t] = await Promise.all([api.get('/espace/enfants'), api.get('/trimestres')])
    enfants.value = e.data ?? []
    trimestres.value = t.data ?? []
    if (trimestres.value.length) trimestreIdPalmares.value = String(trimestres.value[0].id)
    await chargerPalmares()
    await Promise.all([chargerScolarite(), chargerAlertes(), chargerRecap()])
  } catch (err) { toastErreur(err.message) } finally { chargement.value = false }
}

async function voirBulletins (eleve) {
  enfantSelectionne.value = enfantSelectionne.value === eleve.id ? null : eleve.id
  if (enfantSelectionne.value !== eleve.id) return
  chargementBulletins.value = true
  bulletinsEnfant.value = []
  try {
    const reponse = await api.get(`/espace/enfants/${eleve.id}/bulletins`)
    bulletinsEnfant.value = reponse.data ?? []
  } catch (err) { toastErreur(err.message) } finally { chargementBulletins.value = false }
}

async function voirDetail (bulletin) {
  try {
    detail.value = (await api.get(`/bulletins/${bulletin.id}`)).data
  } catch (err) { toastErreur(err.message) }
}

async function chargerPalmares () {
  chargementPalmares.value = true
  try {
    const p = new URLSearchParams()
    if (trimestreIdPalmares.value) p.set('trimestre_id', trimestreIdPalmares.value)
    if (enfantIdPalmares.value) p.set('eleve_id', enfantIdPalmares.value)
    const qs = p.toString() ? `?${p}` : ''
    const reponse = await api.get(`/espace/palmares${qs}`)
    palmares.value = reponse.data
  } catch (err) { toastErreur(err.message) } finally { chargementPalmares.value = false }
}

async function chargerScolarite () {
  for (const enfant of enfants.value) {
    try {
      const res = await api.get(`/espace/enfants/${enfant.id}/frais`)
      fraisParEnfant.value[enfant.id] = res.data
    } catch (e) {}
  }
}

function ouvrirPaiementModal (enfant) {
  enfantPaiement.value = enfant
  fraisSelectionne.value = ''
  paiementModalOuvert.value = true
}

async function payerEnLigne () {
  if (!enfantPaiement.value || !fraisSelectionne.value) return
  paiementEnCours.value = true
  try {
    await api.post(`/espace/enfants/${enfantPaiement.value.id}/payer`, { frais_id: Number(fraisSelectionne.value) })
    toastSucces('Paiement enregistré. Il sera validé par la direction.')
    paiementModalOuvert.value = false
    await chargerScolarite()
  } catch (e) { toastErreur(e.message) } finally { paiementEnCours.value = false }
}

async function chargerAlertes () {
  for (const enfant of enfants.value) {
    try {
      const res = await api.get(`/espace/enfants/${enfant.id}/alertes`)
      alertesParEnfant.value[enfant.id] = res.data
    } catch (e) {}
  }
}

async function chargerRecap () {
  for (const enfant of enfants.value) {
    try {
      const res = await api.get(`/espace/enfants/${enfant.id}/recap`)
      recapParEnfant.value[enfant.id] = res.data
    } catch (e) {}
  }
}

function telechargerRecapPdf (enfantId) {
  ouvrirPdfUrl(`/espace/enfants/${enfantId}/recap/pdf`)
}

function chargerOnglet () {
  if (onglet.value === 'scolarite') chargerScolarite()
  else if (onglet.value === 'alertes') chargerAlertes()
  else if (onglet.value === 'recap') chargerRecap()
}

function formatMontant (n) {
  return Number(n).toLocaleString('fr-FR') + ' FCFA'
}

onMounted(charger)
</script>

<template>
  <div class="space-y-6">
    <!-- En-tête -->
    <motion.div
      :initial="{ opacity: 0, y: 16 }"
      :animate="{ opacity: 1, y: 0 }"
      class="rounded-3xl border border-slate-200 dark:border-slate-800 bg-gradient-to-br from-emerald-600/10 via-teal-600/5 to-slate-950 p-6 sm:p-8"
    >
      <div class="flex flex-col sm:flex-row sm:items-center gap-4">
        <div class="flex items-center gap-4">
          <div class="w-14 h-14 rounded-2xl bg-gradient-to-br from-emerald-500 to-teal-600 flex items-center justify-center shadow-lg shadow-emerald-500/30">
            <Users class="w-7 h-7 text-white" />
          </div>
          <div>
            <h1 class="text-xl sm:text-2xl font-black text-slate-900 dark:text-white">Espace famille</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">
              {{ labelEnfants }} — suivi des résultats scolaire
            </p>
          </div>
        </div>
        <div class="sm:ml-auto hidden sm:flex items-center gap-2 text-xs font-bold text-emerald-600 dark:text-emerald-400 bg-emerald-100/70 dark:bg-emerald-500/10 border border-emerald-200/60 dark:border-emerald-500/20 rounded-full px-3 py-1.5">
          <GraduationCap class="w-4 h-4" /> Année scolaire 2025 — 2026
        </div>
      </div>
    </motion.div>

    <!-- Onglets -->
    <div class="flex flex-wrap gap-2 mb-2 p-1.5 bg-slate-100/80 dark:bg-slate-800/50 rounded-2xl w-fit border border-slate-200 dark:border-slate-700">
      <button @click="onglet = 'bulletins'; chargerOnglet()" :class="onglet === 'bulletins' ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-sm border border-slate-200 dark:border-slate-600' : 'text-slate-500 dark:text-slate-400 hover:text-slate-700 dark:hover:text-slate-200'" class="flex items-center gap-2 px-5 py-2.5 rounded-xl text-sm font-bold transition-all">
        <FileText class="w-4 h-4" /> Bulletins
      </button>
      <button @click="onglet = 'scolarite'; chargerOnglet()" :class="onglet === 'scolarite' ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-sm border border-slate-200 dark:border-slate-600' : 'text-slate-500 dark:text-slate-400 hover:text-slate-700 dark:hover:text-slate-200'" class="flex items-center gap-2 px-5 py-2.5 rounded-xl text-sm font-bold transition-all">
        <Wallet class="w-4 h-4" /> Scolarité
      </button>
      <button @click="onglet = 'alertes'; chargerOnglet()" :class="onglet === 'alertes' ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-sm border border-slate-200 dark:border-slate-600' : 'text-slate-500 dark:text-slate-400 hover:text-slate-700 dark:hover:text-slate-200'" class="flex items-center gap-2 px-5 py-2.5 rounded-xl text-sm font-bold transition-all">
        <AlertTriangle class="w-4 h-4" /> Alertes
      </button>
      <button @click="onglet = 'recap'; chargerOnglet()" :class="onglet === 'recap' ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-sm border border-slate-200 dark:border-slate-600' : 'text-slate-500 dark:text-slate-400 hover:text-slate-700 dark:hover:text-slate-200'" class="flex items-center gap-2 px-5 py-2.5 rounded-xl text-sm font-bold transition-all">
        <FileCheck class="w-4 h-4" /> Récap annuel
      </button>
    </div>

    <Loader2 v-if="chargement" class="w-8 h-8 animate-spin text-emerald-500 mx-auto my-12" />

    <template v-else-if="onglet === 'bulletins'">
      <!-- Cartes enfants -->
      <div class="grid md:grid-cols-2 gap-5">
        <motion.div
          v-for="(eleve, i) in enfants"
          :key="eleve.id"
          :initial="{ opacity: 0, y: 20 }"
          :animate="{ opacity: 1, y: 0 }"
          :transition="{ delay: i * 0.08 }"
          class="rounded-3xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm overflow-hidden"
        >
          <div class="p-6">
            <div class="flex items-start gap-4">
              <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-emerald-500 to-teal-600 text-white flex items-center justify-center font-black text-lg shadow-md shadow-emerald-600/20 shrink-0">
                {{ initiale(eleve) }}
              </div>
              <div class="min-w-0 flex-1">
                <h3 class="text-base font-black text-slate-900 dark:text-white truncate">{{ eleve.prenoms }} {{ eleve.nom }}</h3>
                <p class="text-xs text-slate-400 dark:text-slate-500 font-semibold mt-0.5">Matricule {{ eleve.matricule }}</p>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 flex items-center gap-1.5">
                  <School class="w-3.5 h-3.5" /> {{ eleve.classe ?? 'Non inscrit(e)' }}
                </p>
              </div>
            </div>

            <div v-if="eleve.dernier_bulletin" class="mt-5 rounded-2xl bg-slate-50 dark:bg-slate-800/60 border border-slate-100 dark:border-slate-700 p-4">
              <div class="flex items-center justify-between gap-3">
                <div>
                  <div class="text-[10px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500">Dernier bulletin</div>
                  <div class="mt-1 flex items-baseline gap-2">
                    <span class="text-3xl font-black" :class="moyenneColor(eleve.dernier_bulletin.moyenne_generale)">
                      {{ Number(eleve.dernier_bulletin.moyenne_generale).toFixed(2) }}
                    </span>
                    <span class="text-xs font-bold text-slate-400 dark:text-slate-500">/ 20</span>
                  </div>
                </div>
                <div class="text-right">
                  <span class="text-sm font-black text-slate-700 dark:text-slate-300">{{ eleve.dernier_bulletin.rang }}<sup>e</sup> / {{ eleve.dernier_bulletin.effectif_classe }}</span>
                  <div class="mt-1">
                    <span class="inline-flex rounded-full px-2.5 py-1 text-[11px] font-bold" :class="mentionColor(eleve.dernier_bulletin.mention)">
                      {{ eleve.dernier_bulletin.mention ?? 'Non classé' }}
                    </span>
                  </div>
                </div>
              </div>
            </div>
            <div v-else class="mt-5 rounded-2xl bg-slate-50 dark:bg-slate-800/60 border border-slate-100 dark:border-slate-700 p-4 text-center text-sm text-slate-400 dark:text-slate-500">
              Aucun bulletin publié pour le moment.
            </div>

            <button
              class="mt-4 w-full flex items-center justify-center gap-2 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 text-sm font-bold text-slate-600 dark:text-slate-300 hover:border-emerald-400/50 hover:text-emerald-600 dark:hover:text-emerald-400 transition-colors"
              @click="voirBulletins(eleve)"
            >
              <FileText class="w-4 h-4" />
              {{ enfantSelectionne === eleve.id ? 'Masquer les bulletins' : 'Voir les bulletins' }}
              <ChevronDown class="w-4 h-4 transition-transform" :class="enfantSelectionne === eleve.id ? 'rotate-180' : ''" />
            </button>
          </div>

          <AnimatePresence :initial="false">
            <motion.div
              v-if="enfantSelectionne === eleve.id"
              :initial="{ height: 0, opacity: 0 }"
              :animate="{ height: 'auto', opacity: 1 }"
              :exit="{ height: 0, opacity: 0 }"
              :transition="{ duration: 0.25, ease: 'easeInOut' }"
              class="overflow-hidden"
            >
              <div class="px-6 pb-6 space-y-3">
                <Loader2 v-if="chargementBulletins" class="w-6 h-6 animate-spin text-emerald-500 mx-auto my-6" />
                <template v-else>
                  <div v-if="bulletinsEnfant.length === 0" class="text-center py-6 text-sm text-slate-400 dark:text-slate-500">
                    Aucun bulletin disponible.
                  </div>
                  <div
                    v-for="b in bulletinsEnfant"
                    :key="b.id"
                    class="rounded-xl border border-slate-200 dark:border-slate-700 p-3.5 flex items-center gap-3"
                  >
                    <div class="w-10 h-10 rounded-xl bg-emerald-100 dark:bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 flex items-center justify-center text-xs font-black shrink-0">
                      T{{ b.trimestre }}
                    </div>
                    <div class="min-w-0 flex-1">
                      <div class="text-sm font-bold text-slate-800 dark:text-slate-200 truncate">{{ b.annee_scolaire }}</div>
                      <div class="text-xs text-slate-500 dark:text-slate-400">
                        <span class="font-black" :class="moyenneColor(b.moyenne_generale)">{{ Number(b.moyenne_generale).toFixed(2) }}</span>
                        /20 · Rang {{ b.rang }}
                      </div>
                    </div>
                    <div class="flex items-center gap-1.5">
                      <button
                        class="p-2 rounded-lg text-slate-500 hover:text-emerald-500 hover:bg-emerald-50 dark:hover:bg-emerald-500/10 transition-colors"
                        title="Voir le détail"
                        @click="voirDetail(b)"
                      >
                        <FileText class="w-4.5 h-4.5" style="width:1.1rem;height:1.1rem" />
                      </button>
                      <button
                        class="p-2 rounded-lg text-slate-500 hover:text-emerald-500 hover:bg-emerald-50 dark:hover:bg-emerald-500/10 transition-colors"
                        title="Télécharger le PDF"
                        @click="ouvrirPdf(b.id)"
                      >
                        <Download class="w-4 h-4" />
                      </button>
                    </div>
                  </div>
                </template>
              </div>
            </motion.div>
          </AnimatePresence>
        </motion.div>
      </div>

      <div v-if="enfants.length === 0" class="rounded-3xl border border-dashed border-slate-300 dark:border-slate-700 p-10 text-center">
        <Users class="w-10 h-10 text-slate-300 dark:text-slate-600 mx-auto mb-3" />
        <p class="text-slate-600 dark:text-slate-300 font-bold">Aucun enfant rattaché à ce compte.</p>
        <p class="text-sm text-slate-400 dark:text-slate-500 mt-1">Contactez la direction pour lier votre profil à un élève.</p>
      </div>

      <!-- Palmarès -->
      <motion.div
        :initial="{ opacity: 0, y: 20 }"
        :animate="{ opacity: 1, y: 0 }"
        :transition="{ delay: 0.15 }"
        class="rounded-3xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm overflow-hidden"
      >
        <div class="p-6 sm:p-8 flex flex-col sm:flex-row sm:items-center gap-4 border-b border-slate-100 dark:border-slate-800">
          <div class="flex items-center gap-3">
            <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-amber-500 to-orange-600 flex items-center justify-center shadow-lg shadow-amber-500/20">
              <Trophy class="w-5 h-5 text-white" />
            </div>
            <div>
              <h2 class="text-lg font-black text-slate-900 dark:text-white">Palmarès</h2>
              <p class="text-xs text-slate-400 dark:text-slate-500 font-medium">Classements du lycée par trimestre</p>
            </div>
          </div>
          <div class="sm:ml-auto flex flex-wrap items-center gap-2">
            <select
              v-model="trimestreIdPalmares"
              class="rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm font-semibold text-slate-600 dark:text-slate-300 px-3 py-2 focus:border-emerald-400/50 focus:ring-2 focus:ring-emerald-500/20 outline-none"
            >
              <option v-for="t in trimestres" :key="t.id" :value="t.id">Trimestre {{ t.numero }} — {{ t.annee_scolaire }}</option>
            </select>
            <select
              v-model="enfantIdPalmares"
              class="rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm font-semibold text-slate-600 dark:text-slate-300 px-3 py-2 focus:border-emerald-400/50 focus:ring-2 focus:ring-emerald-500/20 outline-none"
            >
              <option value="">Tous mes enfants</option>
              <option v-for="e in enfants" :key="e.id" :value="e.id">{{ e.prenoms }} {{ e.nom }}</option>
            </select>
            <button
              class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 text-white text-sm font-bold shadow-lg shadow-emerald-600/20 hover:shadow-emerald-600/35 transition-shadow"
              :disabled="chargementPalmares"
              @click="chargerPalmares"
            >
              <Loader2 v-if="chargementPalmares" class="w-4 h-4 animate-spin" />
              <TrendingUp v-else class="w-4 h-4" />
              Afficher
            </button>
          </div>
        </div>

        <div v-if="chargementPalmares" class="p-12 flex justify-center">
          <Loader2 class="w-8 h-8 animate-spin text-emerald-500" />
        </div>

        <template v-else-if="palmares">
          <div class="p-6 sm:p-8 grid lg:grid-cols-3 gap-5">
            <!-- Mon enfant -->
            <div class="rounded-2xl border border-slate-200 dark:border-slate-700 p-5">
              <div class="flex items-center gap-2 mb-4 text-xs font-black uppercase tracking-widest text-slate-400 dark:text-slate-500">
                <Users class="w-4 h-4" /> Mes enfants
              </div>
              <div v-if="palmaresEnfant.length === 0" class="text-sm text-slate-400 dark:text-slate-500 py-4">
                Aucune donnée pour ce trimestre.
              </div>
              <div v-for="(p, i) in palmaresEnfant" :key="i" class="flex items-center justify-between gap-3 py-2.5 border-b border-slate-100 dark:border-slate-800 last:border-0">
                <div class="min-w-0">
                  <div class="text-sm font-bold text-slate-800 dark:text-slate-200 truncate">{{ p.eleve.prenoms }} {{ p.eleve.nom }}</div>
                  <div class="text-xs text-slate-400 dark:text-slate-500">{{ p.eleve.classe }}</div>
                </div>
                <div class="text-right">
                  <div class="text-sm font-black text-slate-700 dark:text-slate-300">{{ p.rang }}<sup>e</sup> / {{ p.effectif_classe }}</div>
                  <div class="text-xs font-bold" :class="moyenneColor(p.moyenne_generale)">{{ Number(p.moyenne_generale).toFixed(2) }}/20</div>
                </div>
              </div>
            </div>

            <!-- Top 3 de la classe -->
            <div class="rounded-2xl border border-slate-200 dark:border-slate-700 p-5">
              <div class="flex items-center gap-2 mb-4 text-xs font-black uppercase tracking-widest text-slate-400 dark:text-slate-500">
                <Medal class="w-4 h-4" /> Top 3 de la classe
              </div>
              <div v-if="topClasses.length === 0" class="text-sm text-slate-400 dark:text-slate-500 py-4">
                Aucune donnée pour ce trimestre.
              </div>
              <div v-for="b in topClasses" :key="b.id" class="flex items-center gap-3 py-2.5 border-b border-slate-100 dark:border-slate-800 last:border-0">
                <Medal class="w-5 h-5 shrink-0 text-amber-400" />
                <div class="min-w-0 flex-1">
                  <div class="text-sm font-bold text-slate-800 dark:text-slate-200 truncate">{{ b.eleve.prenoms }} {{ b.eleve.nom }}</div>
                  <div class="text-xs text-slate-400 dark:text-slate-500">{{ b.eleve.classe }}</div>
                </div>
                <div class="text-right">
                  <div class="text-sm font-black text-slate-700 dark:text-slate-300">{{ b.rang }}</div>
                  <div class="text-xs font-bold" :class="moyenneColor(b.moyenne_generale)">{{ Number(b.moyenne_generale).toFixed(2) }}/20</div>
                </div>
              </div>
            </div>

            <!-- 1ers de chaque promotion -->
            <div class="rounded-2xl border border-slate-200 dark:border-slate-700 p-5">
              <div class="flex items-center gap-2 mb-4 text-xs font-black uppercase tracking-widest text-slate-400 dark:text-slate-500">
                <Award class="w-4 h-4" /> 1ers des promotions
              </div>
              <div v-if="premiersClasses.length === 0" class="text-sm text-slate-400 dark:text-slate-500 py-4">
                Aucune donnée pour ce trimestre.
              </div>
              <div v-for="b in premiersClasses" :key="b.id" class="flex items-center gap-3 py-2.5 border-b border-slate-100 dark:border-slate-800 last:border-0">
                <Award class="w-5 h-5 shrink-0 text-emerald-500" />
                <div class="min-w-0 flex-1">
                  <div class="text-sm font-bold text-slate-800 dark:text-slate-200 truncate">{{ b.eleve.prenoms }} {{ b.eleve.nom }}</div>
                  <div class="text-xs text-slate-400 dark:text-slate-500">{{ b.eleve.classe }}</div>
                </div>
                <div class="text-xs font-black text-slate-600 dark:text-slate-300">{{ Number(b.moyenne_generale).toFixed(2) }}/20</div>
              </div>
            </div>
          </div>

          <!-- Meilleur élève de l'établissement -->
          <div v-if="premierEtablissement" class="px-6 sm:px-8 pb-8">
            <div class="rounded-2xl bg-gradient-to-br from-amber-500/15 via-orange-500/10 to-slate-950 border border-amber-400/30 p-5 flex items-center gap-4">
              <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-amber-500 to-orange-600 flex items-center justify-center shadow-lg shadow-amber-500/30 shrink-0">
                <Crown class="w-6 h-6 text-white" />
              </div>
              <div class="min-w-0 flex-1">
                <div class="text-[10px] font-black uppercase tracking-widest text-amber-500">Meilleur élève de l'établissement</div>
                <div class="text-base font-black text-slate-900 dark:text-white truncate mt-0.5">
                  {{ premierEtablissement.eleve.prenoms }} {{ premierEtablissement.eleve.nom }}
                  <span class="text-sm font-bold text-slate-500 dark:text-slate-400">— {{ premierEtablissement.eleve.classe }}</span>
                </div>
              </div>
              <div class="text-right shrink-0">
                <div class="text-2xl font-black text-amber-600 dark:text-amber-400">{{ Number(premierEtablissement.moyenne_generale).toFixed(2) }}</div>
                <div class="text-[10px] font-bold text-amber-500/80 uppercase tracking-widest">/ 20</div>
              </div>
            </div>
          </div>
        </template>
      </motion.div>
    </template>

    <!-- Onglet Scolarité -->
    <template v-else-if="onglet === 'scolarite'">
      <div v-for="eleve in enfants" :key="eleve.id" class="rounded-3xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm overflow-hidden">
        <div class="p-6 border-b border-slate-100 dark:border-slate-800 flex items-center gap-4">
          <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-emerald-500 to-teal-600 text-white flex items-center justify-center font-black text-lg shadow-md shadow-emerald-600/20 shrink-0">
            {{ initiale(eleve) }}
          </div>
          <div class="min-w-0 flex-1">
            <h3 class="text-base font-black text-slate-900 dark:text-white truncate">{{ eleve.prenoms }} {{ eleve.nom }}</h3>
            <p class="text-xs text-slate-400 dark:text-slate-500 font-semibold">Matricule {{ eleve.matricule }}</p>
          </div>
          <div v-if="fraisParEnfant[eleve.id]" class="text-right shrink-0">
            <div class="text-[10px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500">Année</div>
            <div class="text-sm font-black text-slate-700 dark:text-slate-300">{{ fraisParEnfant[eleve.id].annee_scolaire }}</div>
          </div>
        </div>
        <div class="p-6">
          <div v-if="!fraisParEnfant[eleve.id]" class="text-center py-8 text-sm text-slate-400 dark:text-slate-500">
            Aucune donnée de scolarité disponible.
          </div>
          <template v-else>
            <div class="overflow-x-auto rounded-2xl border border-slate-200 dark:border-slate-700">
              <table class="w-full text-sm">
                <thead>
                  <tr class="bg-slate-50 dark:bg-slate-800/60 text-slate-500 dark:text-slate-400 text-[11px] font-black uppercase tracking-wider">
                    <th class="px-4 py-3 text-left">Libellé</th>
                    <th class="px-4 py-3 text-right">Montant</th>
                    <th class="px-4 py-3 text-right">Payé</th>
                    <th class="px-4 py-3 text-right">En attente</th>
                    <th class="px-4 py-3 text-right">Restant</th>
                    <th class="px-4 py-3 text-center">Action</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="f in fraisParEnfant[eleve.id].frais" :key="f.frais_id" class="border-t border-slate-100 dark:border-slate-800">
                    <td class="px-4 py-3 font-bold text-slate-700 dark:text-slate-300">
                      {{ f.libelle }}
                      <span v-if="f.obligatoire" class="ml-1.5 text-[10px] font-bold text-red-500 dark:text-red-400 uppercase">Obligatoire</span>
                    </td>
                    <td class="px-4 py-3 text-right text-slate-600 dark:text-slate-300 font-semibold">{{ formatMontant(f.montant) }}</td>
                    <td class="px-4 py-3 text-right font-bold" :class="f.paye > 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400 dark:text-slate-500'">{{ formatMontant(f.paye) }}</td>
                    <td class="px-4 py-3 text-right font-bold" :class="f.en_attente > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-slate-400 dark:text-slate-500'">{{ formatMontant(f.en_attente) }}</td>
                    <td class="px-4 py-3 text-right font-bold" :class="f.restant > 0 ? 'text-red-600 dark:text-red-400' : 'text-emerald-600 dark:text-emerald-400'">{{ formatMontant(f.restant) }}</td>
                    <td class="px-4 py-3 text-center">
                      <div class="flex items-center justify-center gap-1.5">
                        <button
                          v-if="f.restant > 0"
                          class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-emerald-100 dark:bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 text-xs font-bold hover:bg-emerald-200 dark:hover:bg-emerald-500/20 transition-colors"
                          @click="ouvrirPaiementModal(eleve)"
                        >
                          <CreditCard class="w-3.5 h-3.5" /> Payer
                        </button>
                        <button
                          v-if="f.paye > 0"
                          class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-blue-100 dark:bg-blue-500/10 text-blue-700 dark:text-blue-400 text-xs font-bold hover:bg-blue-200 dark:hover:bg-blue-500/20 transition-colors"
                          @click="ouvrirPdfUrl(`/paiements/${f.frais_id}/recu`)"
                        >
                          <Receipt class="w-3.5 h-3.5" /> Reçu
                        </button>
                      </div>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
            <div v-if="fraisParEnfant[eleve.id].paiements && fraisParEnfant[eleve.id].paiements.length" class="mt-5">
              <div class="text-xs font-black uppercase tracking-widest text-slate-400 dark:text-slate-500 mb-3">Historique des paiements</div>
              <div class="space-y-2">
                <div v-for="paiement in fraisParEnfant[eleve.id].paiements" :key="paiement.id" class="flex items-center gap-3 rounded-xl border border-slate-200 dark:border-slate-700 p-3.5">
                  <div class="w-9 h-9 rounded-lg flex items-center justify-center shrink-0" :class="paiement.statut === 'paye' ? 'bg-emerald-100 dark:bg-emerald-500/10 text-emerald-600 dark:text-emerald-400' : 'bg-amber-100 dark:bg-amber-500/10 text-amber-600 dark:text-amber-400'">
                    <Receipt class="w-4 h-4" />
                  </div>
                  <div class="min-w-0 flex-1">
                    <div class="text-sm font-bold text-slate-800 dark:text-slate-200">{{ paiement.frais_libelle }}</div>
                    <div class="text-xs text-slate-400 dark:text-slate-500">{{ paiement.recu_numero }} · {{ paiement.mode_paiement }}</div>
                  </div>
                  <div class="text-right shrink-0">
                    <div class="text-sm font-black text-slate-700 dark:text-slate-300">{{ formatMontant(paiement.montant) }}</div>
                    <span class="inline-flex rounded-full px-2 py-0.5 text-[10px] font-bold" :class="paiement.statut === 'paye' ? 'bg-emerald-100 dark:bg-emerald-500/10 text-emerald-700 dark:text-emerald-400' : 'bg-amber-100 dark:bg-amber-500/10 text-amber-700 dark:text-amber-400'">
                      {{ paiement.statut === 'paye' ? 'Payé' : 'En attente' }}
                    </span>
                  </div>
                </div>
              </div>
            </div>
          </template>
        </div>
      </div>
      <div v-if="enfants.length === 0" class="rounded-3xl border border-dashed border-slate-300 dark:border-slate-700 p-10 text-center">
        <Wallet class="w-10 h-10 text-slate-300 dark:text-slate-600 mx-auto mb-3" />
        <p class="text-slate-600 dark:text-slate-300 font-bold">Aucun enfant rattaché à ce compte.</p>
      </div>
    </template>

    <!-- Onglet Alertes -->
    <template v-else-if="onglet === 'alertes'">
      <div v-for="eleve in enfants" :key="eleve.id" class="rounded-3xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm overflow-hidden">
        <div class="p-6 border-b border-slate-100 dark:border-slate-800 flex items-center gap-4">
          <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-emerald-500 to-teal-600 text-white flex items-center justify-center font-black text-lg shadow-md shadow-emerald-600/20 shrink-0">
            {{ initiale(eleve) }}
          </div>
          <div class="min-w-0 flex-1">
            <h3 class="text-base font-black text-slate-900 dark:text-white truncate">{{ eleve.prenoms }} {{ eleve.nom }}</h3>
            <p class="text-xs text-slate-400 dark:text-slate-500 font-semibold">Matricule {{ eleve.matricule }}</p>
          </div>
        </div>
        <div class="p-6">
          <div v-if="!alertesParEnfant[eleve.id] || alertesParEnfant[eleve.id].length === 0" class="text-center py-8">
            <AlertTriangle class="w-10 h-10 text-slate-300 dark:text-slate-600 mx-auto mb-3" />
            <p class="text-sm text-slate-400 dark:text-slate-500">Aucune alerte pour le moment.</p>
          </div>
          <div v-else class="space-y-3">
            <div v-for="(alerte, idx) in alertesParEnfant[eleve.id]" :key="idx" class="flex items-start gap-3 rounded-xl border border-slate-200 dark:border-slate-700 p-4">
              <div class="w-9 h-9 rounded-lg flex items-center justify-center shrink-0" :class="alerte.canal === 'email' ? 'bg-blue-100 dark:bg-blue-500/10 text-blue-600 dark:text-blue-400' : 'bg-emerald-100 dark:bg-emerald-500/10 text-emerald-600 dark:text-emerald-400'">
                <AlertTriangle class="w-4 h-4" />
              </div>
              <div class="min-w-0 flex-1">
                <div class="flex items-center gap-2 mb-1">
                  <span class="text-sm font-bold text-slate-800 dark:text-slate-200">{{ alerte.type }}</span>
                  <span class="inline-flex rounded-full px-2 py-0.5 text-[10px] font-bold" :class="alerte.canal === 'email' ? 'bg-blue-100 dark:bg-blue-500/10 text-blue-700 dark:text-blue-400' : 'bg-emerald-100 dark:bg-emerald-500/10 text-emerald-700 dark:text-emerald-400'">
                    {{ alerte.canal }}
                  </span>
                </div>
                <p class="text-sm text-slate-600 dark:text-slate-400">{{ alerte.detail }}</p>
                <div class="flex items-center gap-2 mt-1.5 text-xs text-slate-400 dark:text-slate-500">
                  <span v-if="alerte.periode">{{ alerte.periode }}</span>
                  <span v-if="alerte.created_at">· {{ new Date(alerte.created_at).toLocaleDateString('fr-FR') }}</span>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
      <div v-if="enfants.length === 0" class="rounded-3xl border border-dashed border-slate-300 dark:border-slate-700 p-10 text-center">
        <AlertTriangle class="w-10 h-10 text-slate-300 dark:text-slate-600 mx-auto mb-3" />
        <p class="text-slate-600 dark:text-slate-300 font-bold">Aucun enfant rattaché à ce compte.</p>
      </div>
    </template>

    <!-- Onglet Récap annuel -->
    <template v-else-if="onglet === 'recap'">
      <div v-for="eleve in enfants" :key="eleve.id" class="rounded-3xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm overflow-hidden">
        <div class="p-6 border-b border-slate-100 dark:border-slate-800 flex items-center gap-4">
          <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-emerald-500 to-teal-600 text-white flex items-center justify-center font-black text-lg shadow-md shadow-emerald-600/20 shrink-0">
            {{ initiale(eleve) }}
          </div>
          <div class="min-w-0 flex-1">
            <h3 class="text-base font-black text-slate-900 dark:text-white truncate">{{ eleve.prenoms }} {{ eleve.nom }}</h3>
            <p class="text-xs text-slate-400 dark:text-slate-500 font-semibold">Matricule {{ eleve.matricule }}</p>
          </div>
          <button
            v-if="recapParEnfant[eleve.id]"
            class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 text-white text-sm font-bold shadow-lg shadow-emerald-600/20 hover:shadow-emerald-600/35 transition-shadow shrink-0"
            @click="telechargerRecapPdf(eleve.id)"
          >
            <Download class="w-4 h-4" /> PDF
          </button>
        </div>
        <div class="p-6">
          <div v-if="!recapParEnfant[eleve.id]" class="text-center py-8">
            <FileCheck class="w-10 h-10 text-slate-300 dark:text-slate-600 mx-auto mb-3" />
            <p class="text-sm text-slate-400 dark:text-slate-500">Aucun récapitulatif disponible.</p>
          </div>
          <template v-else>
            <div class="flex items-center gap-4 mb-5">
              <div>
                <div class="text-[10px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500">Moyenne annuelle</div>
                <div class="mt-1 flex items-baseline gap-1.5">
                  <span class="text-3xl font-black" :class="moyenneColor(recapParEnfant[eleve.id].moyenne_annuelle)">
                    {{ Number(recapParEnfant[eleve.id].moyenne_annuelle).toFixed(2) }}
                  </span>
                  <span class="text-xs font-bold text-slate-400 dark:text-slate-500">/ 20</span>
                </div>
              </div>
              <div class="w-px h-12 bg-slate-200 dark:bg-slate-700"></div>
              <div>
                <div class="text-[10px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500">Année scolaire</div>
                <div class="text-lg font-black text-slate-700 dark:text-slate-300 mt-1">{{ recapParEnfant[eleve.id].annee_scolaire }}</div>
              </div>
            </div>
            <div class="overflow-x-auto rounded-2xl border border-slate-200 dark:border-slate-700">
              <table class="w-full text-sm">
                <thead>
                  <tr class="bg-slate-50 dark:bg-slate-800/60 text-slate-500 dark:text-slate-400 text-[11px] font-black uppercase tracking-wider">
                    <th class="px-4 py-3 text-center">Trimestre</th>
                    <th class="px-4 py-3 text-center">Moyenne</th>
                    <th class="px-4 py-3 text-center">Rang</th>
                    <th class="px-4 py-3 text-center">Effectif</th>
                    <th class="px-4 py-3 text-center">Mention</th>
                    <th class="px-4 py-3 text-center">Décision</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="tri in recapParEnfant[eleve.id].trimestres" :key="tri.trimestre" class="border-t border-slate-100 dark:border-slate-800">
                    <td class="px-4 py-3 text-center font-black text-slate-700 dark:text-slate-300">T{{ tri.trimestre }}</td>
                    <td class="px-4 py-3 text-center font-black" :class="moyenneColor(tri.moyenne_generale)">{{ Number(tri.moyenne_generale).toFixed(2) }}</td>
                    <td class="px-4 py-3 text-center font-bold text-slate-600 dark:text-slate-300">{{ tri.rang }}<sup>e</sup></td>
                    <td class="px-4 py-3 text-center text-slate-500 dark:text-slate-400">{{ tri.effectif_classe }}</td>
                    <td class="px-4 py-3 text-center">
                      <span class="inline-flex rounded-full px-2.5 py-1 text-[11px] font-bold" :class="mentionColor(tri.mention)">
                        {{ tri.mention ?? 'Non classé' }}
                      </span>
                    </td>
                    <td class="px-4 py-3 text-center text-sm font-bold text-slate-600 dark:text-slate-300">{{ tri.decision }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </template>
        </div>
      </div>
      <div v-if="enfants.length === 0" class="rounded-3xl border border-dashed border-slate-300 dark:border-slate-700 p-10 text-center">
        <FileCheck class="w-10 h-10 text-slate-300 dark:text-slate-600 mx-auto mb-3" />
        <p class="text-slate-600 dark:text-slate-300 font-bold">Aucun enfant rattaché à ce compte.</p>
      </div>
    </template>

    <!-- Détail bulletin -->
    <UiModal
      :ouvert="Boolean(detail)"
      titre="Détail du bulletin"
      :sous_titre="detail ? `${detail.eleve?.prenoms ?? ''} ${detail.eleve?.nom ?? ''} — T${detail.trimestre} · ${detail.annee_scolaire ?? ''}` : ''"
      large
      @fermer="detail = null"
    >
      <div v-if="detail">
        <div class="flex items-center gap-4 mb-5">
          <div>
            <div class="text-3xl font-black" :class="moyenneColor(detail.moyenne_generale)">{{ Number(detail.moyenne_generale).toFixed(2) }}<span class="text-base font-bold text-slate-400">/20</span></div>
            <div class="text-xs font-bold text-slate-400 dark:text-slate-500">Moyenne générale</div>
          </div>
          <div class="w-px h-12 bg-slate-200 dark:bg-slate-700"></div>
          <div>
            <div class="text-3xl font-black text-slate-800 dark:text-white">{{ detail.rang }}</div>
            <div class="text-xs font-bold text-slate-400 dark:text-slate-500">Rang</div>
          </div>
          <div class="ml-auto text-right">
            <span class="inline-flex rounded-full px-3 py-1.5 text-xs font-black" :class="mentionColor(detail.mention)">
              {{ detail.mention ?? 'Non classé' }}
            </span>
            <div class="text-xs font-bold text-slate-500 dark:text-slate-400 mt-1.5">{{ detail.decision }}</div>
          </div>
        </div>

        <div class="overflow-x-auto rounded-2xl border border-slate-200 dark:border-slate-700">
          <table class="w-full text-sm">
            <thead>
              <tr class="bg-slate-50 dark:bg-slate-800/60 text-slate-500 dark:text-slate-400 text-[11px] font-black uppercase tracking-wider">
                <th class="px-4 py-3 text-left">Matière</th>
                <th class="px-4 py-3 text-center">Interros</th>
                <th class="px-4 py-3 text-center">Devoirs</th>
                <th class="px-4 py-3 text-center">Moyenne</th>
                <th class="px-4 py-3 text-center">Coef.</th>
                <th class="px-4 py-3 text-center">Rang</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="ligne in detail.lignes_matieres" :key="ligne.matiere.code" class="border-t border-slate-100 dark:border-slate-800">
                <td class="px-4 py-3 font-bold text-slate-700 dark:text-slate-300">{{ ligne.matiere.nom }}</td>
                <td class="px-4 py-3 text-center text-slate-500 dark:text-slate-400">{{ ligne.interrogations.nombre ? `${ligne.interrogations.moyenne.toFixed(2)}` : '—' }}</td>
                <td class="px-4 py-3 text-center text-slate-500 dark:text-slate-400">{{ ligne.devoirs.nombre ? `${ligne.devoirs.moyenne.toFixed(2)}` : '—' }}</td>
                <td class="px-4 py-3 text-center font-black" :class="moyenneColor(ligne.moyenne_matiere)">{{ ligne.moyenne_matiere.toFixed(2) }}</td>
                <td class="px-4 py-3 text-center text-slate-500 dark:text-slate-400">{{ ligne.coefficient }}</td>
                <td class="px-4 py-3 text-center font-bold text-slate-600 dark:text-slate-300">{{ ligne.rang_matiere ?? '—' }}</td>
              </tr>
            </tbody>
          </table>
        </div>

        <div class="mt-5 flex items-center justify-between rounded-2xl bg-slate-50 dark:bg-slate-800/60 border border-slate-100 dark:border-slate-700 p-4">
          <div class="flex items-center gap-3">
            <BarChart2 class="w-5 h-5 text-emerald-500" />
            <div>
              <div class="text-xs font-black text-slate-500 dark:text-slate-400 uppercase tracking-widest">Total coefficients</div>
              <div class="text-lg font-black text-slate-800 dark:text-white">{{ detail.total_coefficients }}</div>
            </div>
            <div class="w-px h-8 bg-slate-200 dark:bg-slate-700"></div>
            <div>
              <div class="text-xs font-black text-slate-500 dark:text-slate-400 uppercase tracking-widest">Total pondéré</div>
              <div class="text-lg font-black text-slate-800 dark:text-white">{{ Number(detail.total_pondere).toFixed(2) }}</div>
            </div>
          </div>
          <button
            class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 text-white text-sm font-bold shadow-lg shadow-emerald-600/20"
            @click="ouvrirPdf(detail.id)"
          >
            <Download class="w-4 h-4" /> Télécharger le PDF
          </button>
        </div>
      </div>
    </UiModal>

    <!-- Modal paiement en ligne -->
    <UiModal
      :ouvert="paiementModalOuvert"
      :titre="`Payer en ligne — ${enfantPaiement ? enfantPaiement.prenoms + ' ' + enfantPaiement.nom : ''}`"
      @fermer="paiementModalOuvert = false"
    >
      <div v-if="enfantPaiement && fraisParEnfant[enfantPaiement.id]" class="space-y-5">
        <div>
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-widest mb-2">Frais à payer</label>
          <select
            v-model="fraisSelectionne"
            class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm font-semibold text-slate-600 dark:text-slate-300 px-4 py-3 focus:border-emerald-400/50 focus:ring-2 focus:ring-emerald-500/20 outline-none"
          >
            <option value="">— Sélectionner un frais —</option>
            <option
              v-for="f in fraisParEnfant[enfantPaiement.id].frais.filter(x => x.restant > 0)"
              :key="f.frais_id"
              :value="f.frais_id"
            >
              {{ f.libelle }} — Restant : {{ formatMontant(f.restant) }}
            </option>
          </select>
        </div>
        <button
          class="w-full inline-flex items-center justify-center gap-2 px-5 py-3 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 text-white text-sm font-bold shadow-lg shadow-emerald-600/20 hover:shadow-emerald-600/35 transition-shadow disabled:opacity-50 disabled:cursor-not-allowed"
          :disabled="paiementEnCours || !fraisSelectionne"
          @click="payerEnLigne"
        >
          <Loader2 v-if="paiementEnCours" class="w-4 h-4 animate-spin" />
          <CreditCard v-else class="w-4 h-4" />
          {{ paiementEnCours ? 'Traitement en cours...' : 'Confirmer le paiement' }}
        </button>
      </div>
    </UiModal>
  </div>
</template>