<script setup>
import { computed, ref, watch } from 'vue'
import { api } from '../services/api.js'
import { AlertTriangle, CalendarClock } from '@lucide/vue'

/**
 * Bandeau d'alerte calendrier affiché au-dessus d'un écran de saisie.
 *
 * Interroge `GET /calendrier-scolaire/jour` (endpoint officiel du backend, aucune
 * règle de calendrier n'est réimplémentée ici) et :
 *  - n'affiche RIEN si le jour est un jour de cours officiel ;
 *  - affiche le motif exact renvoyé par le serveur le jour du refus ;
 *  - signale une journée « rattrapable » (samedi, congé, vacances), seule
 *    situation où la saisie reste possible côté serveur via `rattrapage: true`.
 *
 * Émet `report` avec la date de report proposée (`prochain_jour_ouvre`).
 */

const props = defineProps({
  date: { type: String, default: '' },
  compact: { type: Boolean, default: false },
})

const emit = defineEmits(['report', 'jour'])

// Cache simple par date : le calendrier ne bouge pas pendant une session de saisie.
const cache = new Map()

const etat = ref(null)
const chargement = ref(false)
let requeteEnCours = 0

/** Signale l'état du jour à l'écran parent (ex. pour proposer le rattrapage). */
function publier (jour) {
  etat.value = jour
  emit('jour', jour)
}

async function charger (date) {
  if (!date) {
    publier(null)
    return
  }

  if (cache.has(date)) {
    publier(cache.get(date))
    return
  }

  const numero = ++requeteEnCours
  chargement.value = true

  try {
    const reponse = await api.get(`/calendrier-scolaire/jour?date=${date}`)
    if (numero !== requeteEnCours) return
    const jour = reponse.data ?? null
    cache.set(date, jour)
    publier(jour)
  } catch {
    // Calendrier indisponible ou rôle sans accès : on n'affiche rien plutôt
    // qu'un avertissement faux. Le serveur refusera la saisie de toute façon.
    if (numero !== requeteEnCours) return
    publier(null)
  } finally {
    if (numero === requeteEnCours) chargement.value = false
  }
}

watch(() => props.date, charger, { immediate: true })

/** Le bandeau n'apparaît que sur un jour de saisie refusé. */
const visible = computed(() => Boolean(etat.value) && etat.value.jour_cours !== true)

const libelle = computed(() => {
  if (!etat.value) return ''
  if (etat.value.samedi) return 'Samedi — journée de rattrapage'
  return etat.value.motif_refus ?? 'Journée non ouvrée'
})

const detail = computed(() => {
  if (!etat.value) return ''
  const date = new Date(`${etat.value.date}T00:00:00`)
  const jour = Number.isNaN(date.getTime())
    ? etat.value.date
    : date.toLocaleDateString('fr-FR', { weekday: 'long', day: '2-digit', month: 'long', year: 'numeric' })
  return `Aucune saisie d'appel, de notes ou de créneau n'est possible le ${jour}.`
})

const dateReport = computed(() => {
  if (!etat.value?.prochain_jour_ouvre) return null
  const date = new Date(`${etat.value.prochain_jour_ouvre}T00:00:00`)
  if (Number.isNaN(date.getTime())) return etat.value.prochain_jour_ouvre
  return date.toLocaleDateString('fr-FR', { weekday: 'long', day: '2-digit', month: 'long' })
})

function reporter () {
  if (etat.value?.prochain_jour_ouvre) emit('report', etat.value.prochain_jour_ouvre)
}
</script>

<template>
  <div
    v-if="visible && !compact"
    class="rounded-2xl border border-amber-300/70 dark:border-amber-500/30 bg-amber-50 dark:bg-amber-500/10 p-4 flex items-start gap-3"
    role="alert"
  >
    <AlertTriangle class="w-5 h-5 text-amber-600 dark:text-amber-400 mt-0.5 shrink-0" />
    <div class="flex-1 min-w-0">
      <div class="text-sm font-bold text-amber-800 dark:text-amber-200">{{ libelle }}</div>
      <div class="text-sm text-amber-700/90 dark:text-amber-300/80 mt-0.5">{{ detail }}</div>
      <div v-if="etat.autorise_rattrapage" class="text-xs font-semibold text-amber-700/80 dark:text-amber-300/70 mt-1">
        Ce jour reste saisissable si vous le déclarez comme séance de rattrapage.
      </div>
    </div>
    <button
      v-if="dateReport"
      type="button"
      @click="reporter"
      class="shrink-0 inline-flex items-center gap-1.5 text-xs font-bold text-amber-700 dark:text-amber-200 hover:text-amber-900 dark:hover:text-amber-100 bg-white dark:bg-slate-900/60 border border-amber-300/70 dark:border-amber-500/30 rounded-xl px-3 py-1.5 transition-colors"
    >
      <CalendarClock class="w-3.5 h-3.5" /> Reporter au {{ dateReport }}
    </button>
  </div>

  <div
    v-else-if="visible && compact"
    class="inline-flex items-center gap-2 text-xs font-bold text-amber-700 dark:text-amber-300 bg-amber-50 dark:bg-amber-500/10 border border-amber-300/70 dark:border-amber-500/30 rounded-xl px-3 py-1.5"
    role="alert"
  >
    <AlertTriangle class="w-3.5 h-3.5" />
    {{ libelle }}
  </div>
</template>