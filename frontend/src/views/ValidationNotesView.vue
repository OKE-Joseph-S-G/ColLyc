<script setup>
import { onMounted, ref } from 'vue'
import { api, apiFichierUrl } from '../services/api.js'
import { toastSucces, toastErreur } from '../stores/toasts.js'
import UiModal from '../components/ui/UiModal.vue'
import { ClipboardCheck, Loader2, RefreshCw, TrendingUp, TrendingDown, AlertTriangle, CheckCircle2, XCircle, Paperclip, ExternalLink } from '@lucide/vue'

/**
 * File d'attente de validation direction.
 *
 * Toute modification de plus de ±2 points sur la dernière note d'une même
 * matière (hausse ou baisse) est mise en attente : la note existe, mais elle
 * n'entre dans aucun bulletin tant que la direction ne s'est pas prononcée.
 * Sans cet écran, la file reste invisible et les notes y dorment éternellement.
 */
const notes = ref([])
const chargement = ref(true)
const erreur = ref('')

const noteOuverte = ref(null)
const enCours = ref(false)

async function charger () {
  chargement.value = true
  erreur.value = ''
  try {
    const rep = await api.get('/notes/en-attente')
    notes.value = rep.data ?? []
  } catch (e) {
    erreur.value = e.message
  } finally {
    chargement.value = false
  }
}

async function traiter (action) {
  enCours.value = true
  try {
    const rep = await api.post(`/notes/${noteOuverte.value.id}/${action}`)
    toastSucces(rep.message ?? (action === 'valider' ? 'Note validée.' : 'Note rejetée.'))
    noteOuverte.value = null
    await charger()
  } catch (e) {
    toastErreur(e.message)
  } finally {
    enCours.value = false
  }
}

function formatNote (valeur) {
  return Number(valeur).toLocaleString('fr-FR')
}

function estBaisse (n) {
  return n.hausse !== null && Number(n.hausse) < 0
}

async function ouvrirFichier (piece) {
  try {
    window.open(await apiFichierUrl(piece.url), '_blank')
  } catch (e) {
    toastErreur(e.message)
  }
}

onMounted(charger)
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
      <div>
        <h1 class="text-2xl font-black tracking-tight text-slate-900 dark:text-white flex items-center gap-2">
          <ClipboardCheck class="w-6 h-6 text-slate-400" /> Notes à valider
        </h1>
        <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">
          Toute <strong>hausse</strong> ou <strong>baisse</strong> de plus de ±2 points sur la dernière note d'une même
          matière attend votre décision. Une note validée entre dans les bulletins ; une note rejetée reste
          enregistrée mais n'y figure jamais.
        </p>
      </div>
      <button class="inline-flex items-center gap-2 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-4 py-2.5 text-sm font-bold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors disabled:opacity-60" :disabled="chargement" @click="charger">
        <RefreshCw class="w-4 h-4" :class="chargement && 'animate-spin'" /> Rafraîchir
      </button>
    </div>

    <div v-if="erreur" class="flex items-center gap-3 rounded-2xl border border-red-200 dark:border-red-500/30 bg-red-50 dark:bg-red-500/10 px-4 py-3">
      <AlertTriangle class="w-5 h-5 text-red-600 dark:text-red-400 shrink-0" />
      <p class="text-sm font-bold text-red-800 dark:text-red-300">{{ erreur }}</p>
    </div>

    <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 overflow-hidden">
      <div v-if="chargement" class="flex items-center justify-center gap-3 py-16 text-slate-400">
        <Loader2 class="w-5 h-5 animate-spin" /><span class="text-sm font-bold">Chargement…</span>
      </div>

      <div v-else-if="notes.length === 0" class="py-16 text-center px-6">
        <CheckCircle2 class="w-10 h-10 text-emerald-400 mx-auto mb-3" />
        <p class="text-sm font-bold text-slate-600 dark:text-slate-300">Aucune note en attente de validation.</p>
        <p class="text-xs text-slate-400 mt-1">Les hausses justifiées saisies par les enseignants apparaîtront ici.</p>
      </div>

      <div v-else class="divide-y divide-slate-100 dark:divide-slate-800">
        <div v-for="n in notes" :key="n.id" class="flex flex-wrap items-center justify-between gap-4 px-5 py-4">
          <div class="min-w-0 space-y-1">
            <div class="font-bold text-slate-800 dark:text-slate-200 truncate">
              {{ n.eleve }}
              <span class="ml-2 text-xs font-medium text-slate-400">{{ n.matricule }}</span>
            </div>
            <div class="text-xs text-slate-400 truncate">
              {{ n.classe }} · {{ n.matiere }} · {{ n.evaluation }}
              <span v-if="n.date_evaluation"> · {{ n.date_evaluation }}</span>
            </div>
            <div class="flex flex-wrap items-center gap-2 pt-0.5">
              <span class="inline-flex items-center gap-1 rounded-lg bg-slate-100 dark:bg-slate-800 px-2 py-0.5 text-xs font-bold text-slate-700 dark:text-slate-300">
                {{ formatNote(n.note) }} / {{ formatNote(n.note_max ?? 20) }}
              </span>
              <span v-if="n.hausse !== null" class="inline-flex items-center gap-1 rounded-lg px-2 py-0.5 text-xs font-bold"
                :class="estBaisse(n) ? 'bg-red-100 dark:bg-red-500/15 text-red-700 dark:text-red-300' : 'bg-amber-100 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300'">
                <TrendingDown v-if="estBaisse(n)" class="w-3.5 h-3.5" />
                <TrendingUp v-else class="w-3.5 h-3.5" />
                {{ n.hausse > 0 ? '+' : '' }}{{ formatNote(n.hausse) }} pts
                <span class="font-medium opacity-70">(était {{ formatNote(n.note_precedente) }})</span>
              </span>
              <span v-if="n.captures?.length" class="inline-flex items-center gap-1 rounded-lg bg-slate-100 dark:bg-slate-800 px-2 py-0.5 text-xs font-bold text-slate-600 dark:text-slate-300">
                <Paperclip class="w-3.5 h-3.5" /> {{ n.captures.length }}
              </span>
            </div>
            <p v-if="n.justificatif" class="text-xs text-slate-500 dark:text-slate-400 italic">
              « {{ n.justificatif }} »
            </p>
          </div>

          <div class="flex items-center gap-2 shrink-0">
            <button class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 px-3.5 py-2 text-xs font-bold text-white transition-colors" @click="noteOuverte = n">
              <CheckCircle2 class="w-4 h-4" /> Décider
            </button>
          </div>
        </div>
      </div>
    </div>

    <UiModal :ouvert="Boolean(noteOuverte)" @fermer="!enCours && (noteOuverte = null)" titre="Décision sur la note" :sous-titre="noteOuverte ? `${noteOuverte.eleve} · ${noteOuverte.matiere}` : ''">
      <div v-if="noteOuverte" class="space-y-4">
        <div class="rounded-2xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/60 p-4 space-y-2">
          <div class="flex items-center justify-between text-sm">
            <span class="text-slate-500 dark:text-slate-400">Évaluation</span>
            <span class="font-bold text-slate-800 dark:text-slate-200">{{ noteOuverte.evaluation }}</span>
          </div>
          <div class="flex items-center justify-between text-sm">
            <span class="text-slate-500 dark:text-slate-400">Note précédente</span>
            <span class="font-bold text-slate-800 dark:text-slate-200">{{ noteOuverte.note_precedente !== null ? formatNote(noteOuverte.note_precedente) : '—' }}</span>
          </div>
          <div class="flex items-center justify-between text-sm">
            <span class="text-slate-500 dark:text-slate-400">Note soumise</span>
            <span class="font-bold text-slate-800 dark:text-slate-200">{{ formatNote(noteOuverte.note) }} / {{ formatNote(noteOuverte.note_max ?? 20) }}</span>
          </div>
          <div v-if="noteOuverte.hausse !== null" class="flex items-center justify-between text-sm">
            <span class="text-slate-500 dark:text-slate-400">{{ estBaisse(noteOuverte) ? 'Baisse' : 'Hausse' }}</span>
            <span class="font-bold" :class="estBaisse(noteOuverte) ? 'text-red-600 dark:text-red-400' : 'text-amber-600 dark:text-amber-400'">
              {{ noteOuverte.hausse > 0 ? '+' : '' }}{{ formatNote(noteOuverte.hausse) }} points
            </span>
          </div>
        </div>

        <div v-if="noteOuverte.justificatif" class="rounded-2xl border border-amber-200 dark:border-amber-500/30 bg-amber-50 dark:bg-amber-500/10 p-4">
          <p class="text-[11px] font-bold uppercase tracking-wider text-amber-600 dark:text-amber-400 mb-1">Justificatif de l'enseignant</p>
          <p class="text-sm text-slate-700 dark:text-slate-300">{{ noteOuverte.justificatif }}</p>
        </div>

        <div v-if="noteOuverte.captures?.length" class="rounded-2xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/60 p-4">
          <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-2">Captures justificatives</p>
          <ul class="space-y-1.5">
            <li v-for="piece in noteOuverte.captures" :key="piece.id">
              <button class="inline-flex items-center gap-2 text-sm font-semibold text-emerald-700 dark:text-emerald-400 hover:underline" @click="ouvrirFichier(piece)">
                <Paperclip class="w-4 h-4" />
                <span class="truncate max-w-56">{{ piece.nom ?? ('Pièce #' + piece.id) }}</span>
                <ExternalLink class="w-3.5 h-3.5 opacity-60" />
              </button>
            </li>
          </ul>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs text-slate-500 dark:text-slate-400">
          <p class="rounded-xl border border-emerald-200 dark:border-emerald-500/30 bg-emerald-50 dark:bg-emerald-500/10 p-3">
            <strong class="block text-emerald-700 dark:text-emerald-300 mb-0.5">Valider</strong>
            La note entre immédiatement dans les bulletins de la classe.
          </p>
          <p class="rounded-xl border border-red-200 dark:border-red-500/30 bg-red-50 dark:bg-red-500/10 p-3">
            <strong class="block text-red-700 dark:text-red-300 mb-0.5">Rejeter</strong>
            La note reste tracée dans le dossier, mais n'entre jamais dans les bulletins.
          </p>
        </div>
      </div>

      <template #pied>
        <button class="rounded-xl px-4 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800" :disabled="enCours" @click="noteOuverte = null">Annuler</button>
        <button class="inline-flex items-center gap-2 rounded-xl border border-red-200 text-red-600 hover:bg-red-50 dark:hover:bg-red-500/10 px-4 py-2.5 text-sm font-bold transition-colors disabled:opacity-60" :disabled="enCours" @click="traiter('rejeter')">
          <Loader2 v-if="enCours" class="w-4 h-4 animate-spin" /><XCircle v-else class="w-4 h-4" /> Rejeter
        </button>
        <button class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white transition-colors disabled:opacity-60" :disabled="enCours" @click="traiter('valider')">
          <Loader2 v-if="enCours" class="w-4 h-4 animate-spin" /><CheckCircle2 v-else class="w-4 h-4" /> Valider
        </button>
      </template>
    </UiModal>
  </div>
</template>
