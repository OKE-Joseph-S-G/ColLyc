<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import { api } from '../services/api.js'
import { toastSucces, toastErreur } from '../stores/toasts.js'
import { useAuth } from '../stores/auth.js'
import {
  MessageSquare, Megaphone, Send, Users, UserCheck, Baby,
  Loader2, Trash2, ChevronDown, CheckCheck, Clock, Eye,
} from '@lucide/vue'

const auth = useAuth()
const estDirection = computed(() => ['directeur', 'censeur'].includes(auth.state.user?.role))

const enCours = ref(false)
const annonces = ref([])
const nonLues = ref(0)
const ouverte = ref(null)
const details = ref({})
const chargementDetail = ref({})
let battement = null

const formulaire = reactive({ titre: '', contenu: '', audience: 'tous' })

const audiences = [
  { valeur: 'enseignants', label: 'Enseignants', icone: UserCheck },
  { valeur: 'parents', label: 'Parents', icone: Baby },
  { valeur: 'tous', label: 'Enseignants et parents', icone: Users },
]

function iconeAudience (audience) {
  return audiences.find((a) => a.valeur === audience)?.icone ?? Users
}

async function charger () {
  try {
    const res = await api.get('/annonces')
    annonces.value = res.data ?? []
  } catch (e) {
    toastErreur(e.message || 'Impossible de charger les annonces')
  }
}

async function chargerNonLues () {
  if (estDirection.value) return
  try {
    const res = await api.get('/annonces/non-lues')
    nonLues.value = res.nombre ?? 0
  } catch { /* silencieux */ }
}

async function publier () {
  if (!formulaire.titre || !formulaire.contenu) return
  enCours.value = true
  try {
    await api.post('/annonces', { ...formulaire })
    toastSucces('Annonce publiée : les destinataires la verront immédiatement.')
    formulaire.titre = ''
    formulaire.contenu = ''
    formulaire.audience = 'tous'
    await charger()
  } catch (e) {
    toastErreur(e.message || "Erreur lors de la publication")
  } finally {
    enCours.value = false
  }
}

async function supprimer (annonce) {
  try {
    await api.delete(`/annonces/${annonce.id}`)
    toastSucces('Annonce supprimée.')
    annonces.value = annonces.value.filter((a) => a.id !== annonce.id)
    if (ouverte.value?.id === annonce.id) ouverte.value = null
  } catch (e) {
    toastErreur(e.message || 'Suppression impossible')
  }
}

async function basculer (annonce) {
  if (ouverte.value?.id === annonce.id) {
    ouverte.value = null
    return
  }
  ouverte.value = annonce
  await chargerDetail(annonce)
  if (!estDirection.value && !annonce.lue) await marquerLue(annonce)
}

async function chargerDetail (annonce) {
  if (details.value[annonce.id]) return
  chargementDetail.value[annonce.id] = true
  try {
    const res = await api.get(`/annonces/${annonce.id}`)
    details.value[annonce.id] = res.data ?? null
  } catch (e) {
    toastErreur(e.message || "Impossible d'ouvrir cette annonce")
  } finally {
    chargementDetail.value[annonce.id] = false
  }
}

async function marquerLue (annonce) {
  try {
    await api.post(`/annonces/${annonce.id}/lue`)
    annonce.lue = true
    nonLues.value = Math.max(0, nonLues.value - 1)
    if (details.value[annonce.id]) details.value[annonce.id].lue = true
  } catch { /* silencieux */ }
}

function dateHumaine (annonce) {
  return annonce.publie_le_humain
    ?? (annonce.publie_le ? new Date(annonce.publie_le).toLocaleString('fr-FR') : '')
}

function tauxLecture (annonce) {
  const total = annonce.destinataires_count ?? 0
  if (total === 0) return 0
  return Math.round(((annonce.lectures_count ?? 0) / total) * 100)
}

onMounted(() => {
  charger()
  chargerNonLues()
  battement = setInterval(chargerNonLues, 30000)
})

onBeforeUnmount(() => {
  if (battement) clearInterval(battement)
})
</script>

<template>
  <div class="animate-in fade-in duration-500">
    <div class="mb-8 flex flex-wrap items-start justify-between gap-4">
      <div>
        <h1 class="text-2xl sm:text-3xl font-bold text-slate-900 dark:text-white tracking-tight flex items-center gap-3">
          <MessageSquare class="w-8 h-8 text-emerald-500" />
          Messagerie interne
        </h1>
        <p class="text-slate-500 dark:text-slate-400 mt-1 text-sm">
          <template v-if="estDirection">Publiez une annonce à vos enseignants et aux parents, suivez qui l'a lue.</template>
          <template v-else>Retrouvez ici les annonces de la direction de votre établissement.</template>
        </p>
      </div>
      <span
        v-if="!estDirection && nonLues > 0"
        class="inline-flex items-center gap-2 rounded-full bg-red-100 dark:bg-red-500/15 text-red-700 dark:text-red-300 border border-red-200 dark:border-red-500/25 px-4 py-2 text-sm font-black"
      >
        <span class="w-2 h-2 rounded-full bg-red-500 animate-pulse"></span>
        {{ nonLues }} non lue{{ nonLues > 1 ? 's' : '' }}
      </span>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
      <!-- Publication (direction uniquement) -->
      <div v-if="estDirection" class="lg:col-span-1">
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-sm p-6 lg:sticky lg:top-24">
          <h2 class="font-bold text-lg text-slate-900 dark:text-white mb-5 flex items-center gap-2">
            <Megaphone class="w-5 h-5 text-emerald-500" /> Nouvelle annonce
          </h2>

          <form class="space-y-4" @submit.prevent="publier">
            <div class="space-y-1.5">
              <label class="block text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase">Titre</label>
              <input
                v-model="formulaire.titre"
                maxlength="150"
                placeholder="Ex : Réunion parents-professeurs"
                class="block w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 outline-none"
              >
            </div>

            <div class="space-y-1.5">
              <label class="block text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase">Destinataires</label>
              <div class="grid grid-cols-1 gap-2">
                <label
                  v-for="a in audiences"
                  :key="a.valeur"
                  class="flex items-center gap-3 px-3 py-2.5 border rounded-xl cursor-pointer transition-colors"
                  :class="formulaire.audience === a.valeur
                    ? 'border-emerald-400 bg-emerald-50 dark:bg-emerald-500/10 dark:border-emerald-500/40'
                    : 'border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800/60'"
                >
                  <input v-model="formulaire.audience" type="radio" :value="a.valeur" class="w-3.5 h-3.5 text-emerald-600">
                  <component :is="a.icone" class="w-4 h-4 text-slate-500 dark:text-slate-400" />
                  <span class="text-sm font-medium text-slate-700 dark:text-slate-300">{{ a.label }}</span>
                </label>
              </div>
            </div>

            <div class="space-y-1.5">
              <label class="block text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase">Message</label>
              <textarea
                v-model="formulaire.contenu"
                rows="5"
                maxlength="5000"
                placeholder="Rédigez votre annonce…"
                class="block w-full px-4 py-3 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 outline-none resize-none"
              ></textarea>
            </div>

            <button
              type="submit"
              :disabled="!formulaire.titre || !formulaire.contenu || enCours"
              class="w-full inline-flex justify-center items-center gap-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white px-6 py-2.5 text-sm font-bold shadow-sm shadow-emerald-600/20 disabled:opacity-50 transition-all"
            >
              <Loader2 v-if="enCours" class="w-4 h-4 animate-spin" />
              <Send v-else class="w-4 h-4" />
              Publier l'annonce
            </button>
          </form>
        </div>
      </div>

      <!-- Liste des annonces -->
      <div :class="estDirection ? 'lg:col-span-2' : 'lg:col-span-3'">
        <div v-if="annonces.length === 0" class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-sm p-12 text-center">
          <Megaphone class="w-10 h-10 text-slate-200 dark:text-slate-700 mx-auto mb-3" />
          <p class="text-sm font-bold text-slate-600 dark:text-slate-300">Aucune annonce pour le moment</p>
          <p class="text-xs text-slate-400 dark:text-slate-500 mt-1">
            {{ estDirection ? 'Publiez votre première annonce depuis le formulaire.' : 'Les annonces de la direction apparaîtront ici.' }}
          </p>
        </div>

        <div v-else class="space-y-4">
          <div
            v-for="annonce in annonces"
            :key="annonce.id"
            class="bg-white dark:bg-slate-900 border rounded-2xl shadow-sm overflow-hidden transition-colors"
            :class="!estDirection && !annonce.lue ? 'border-emerald-300 dark:border-emerald-500/40' : 'border-slate-200 dark:border-slate-800'"
          >
            <button
              class="w-full text-left p-5 flex items-start gap-4"
              @click="basculer(annonce)"
            >
              <span class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0" :class="!estDirection && !annonce.lue ? 'bg-emerald-100 dark:bg-emerald-500/15 text-emerald-600 dark:text-emerald-400' : 'bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400'">
                <component :is="iconeAudience(annonce.audience)" class="w-5 h-5" />
              </span>

              <span class="min-w-0 flex-1">
                <span class="flex items-center gap-2">
                  <span class="text-sm font-bold text-slate-900 dark:text-slate-100 truncate">{{ annonce.titre }}</span>
                  <span v-if="!estDirection && !annonce.lue" class="shrink-0 w-2 h-2 rounded-full bg-emerald-500"></span>
                </span>
                <span class="block text-xs text-slate-500 dark:text-slate-400 mt-1 line-clamp-2">{{ annonce.contenu }}</span>
                <span class="flex flex-wrap items-center gap-x-3 gap-y-1 mt-2 text-[11px] text-slate-400 dark:text-slate-500">
                  <span class="inline-flex items-center gap-1"><Clock class="w-3 h-3" /> {{ dateHumaine(annonce) }}</span>
                  <span class="inline-flex items-center gap-1 font-semibold text-slate-500 dark:text-slate-400">
                    <component :is="iconeAudience(annonce.audience)" class="w-3 h-3" /> {{ annonce.audience_libelle }}
                  </span>
                  <span v-if="annonce.auteur">par {{ annonce.auteur }}</span>
                </span>

                <span v-if="estDirection" class="block mt-3">
                  <span class="flex items-center justify-between text-[11px] font-semibold text-slate-500 dark:text-slate-400 mb-1">
                    <span class="inline-flex items-center gap-1"><Eye class="w-3 h-3" /> {{ annonce.lectures_count }} / {{ annonce.destinataires_count }} lecture(s)</span>
                    <span>{{ tauxLecture(annonce) }}%</span>
                  </span>
                  <span class="block h-1.5 rounded-full bg-slate-100 dark:bg-slate-800 overflow-hidden">
                    <span class="block h-full rounded-full bg-emerald-500 transition-all" :style="{ width: tauxLecture(annonce) + '%' }"></span>
                  </span>
                </span>
              </span>

              <ChevronDown
                class="w-5 h-5 text-slate-400 shrink-0 transition-transform"
                :class="ouverte?.id === annonce.id ? 'rotate-180' : ''"
              />
            </button>

            <div v-if="ouverte?.id === annonce.id" class="border-t border-slate-100 dark:border-slate-800 p-5 space-y-4">
              <p class="text-sm text-slate-700 dark:text-slate-300 whitespace-pre-line leading-relaxed">{{ annonce.contenu }}</p>

              <div v-if="chargementDetail[annonce.id]" class="flex items-center gap-2 text-xs text-slate-400">
                <Loader2 class="w-3.5 h-3.5 animate-spin" /> Chargement des accusés de lecture…
              </div>

              <!-- Direction : liste nominative des destinataires -->
              <div v-else-if="estDirection && details[annonce.id]?.destinataires">
                <p class="text-xs font-bold uppercase tracking-wide text-slate-500 dark:text-slate-400 mb-2">Accusés de lecture</p>
                <div class="max-h-72 overflow-y-auto divide-y divide-slate-100 dark:divide-slate-800 border border-slate-100 dark:border-slate-800 rounded-xl">
                  <div
                    v-for="dest in details[annonce.id].destinataires"
                    :key="dest.id"
                    class="flex items-center gap-3 px-3 py-2"
                  >
                    <span class="w-7 h-7 rounded-full flex items-center justify-center text-[11px] font-black shrink-0" :class="dest.lue ? 'bg-emerald-100 dark:bg-emerald-500/15 text-emerald-600 dark:text-emerald-400' : 'bg-slate-100 dark:bg-slate-800 text-slate-400'">
                      <CheckCheck v-if="dest.lue" class="w-3.5 h-3.5" />
                      <span v-else>{{ (dest.nom || '?').charAt(0).toUpperCase() }}</span>
                    </span>
                    <span class="min-w-0 flex-1">
                      <span class="block text-sm font-medium text-slate-700 dark:text-slate-300 truncate">{{ dest.nom }}</span>
                      <span class="block text-[10px] text-slate-400 dark:text-slate-500">{{ dest.role_libelle }}</span>
                    </span>
                    <span class="text-[10px] font-bold shrink-0" :class="dest.lue ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400 dark:text-slate-500'">
                      {{ dest.lue ? 'Lue' : 'Non lue' }}
                    </span>
                  </div>
                  <div v-if="details[annonce.id].destinataires.length === 0" class="px-3 py-4 text-center text-xs text-slate-400 dark:text-slate-500">
                    Aucun destinataire pour cette audience.
                  </div>
                </div>

                <div class="flex justify-end mt-4">
                  <button
                    class="inline-flex items-center gap-2 rounded-xl border border-red-200 dark:border-red-500/30 text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-500/10 px-4 py-2 text-xs font-bold transition-colors"
                    @click.stop="supprimer(annonce)"
                  >
                    <Trash2 class="w-3.5 h-3.5" /> Supprimer l'annonce
                  </button>
                </div>
              </div>

              <!-- Destinataire : marquer comme lue si ce n'est pas déjà fait -->
              <div v-else-if="!estDirection && !annonce.lue" class="flex justify-end">
                <button
                  class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white px-4 py-2 text-xs font-bold transition-colors"
                  @click.stop="marquerLue(annonce)"
                >
                  <CheckCheck class="w-3.5 h-3.5" /> Marquer comme lue
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
