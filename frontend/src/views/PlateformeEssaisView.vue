<script setup>
import { onMounted, ref } from 'vue'
import { api } from '../services/api.js'
import { RefreshCw, Loader2, AlertTriangle, Clock, CheckCircle2, XCircle, Gauge, Send, CalendarPlus } from '@lucide/vue'
import UiModal from '../components/ui/UiModal.vue'
import { toastSucces, toastErreur } from '../stores/toasts.js'

const donnees = ref(null)
const chargement = ref(true)
const erreur = ref('')
const actionEnCours = ref(false)

const prolongation = ref(null)
const dureeProlongation = ref(14)
const DUREES = [
  { valeur: 7, libelle: '7 jours' },
  { valeur: 14, libelle: '14 jours' },
  { valeur: 30, libelle: '30 jours' },
]

const SECTIONS = [
  { cle: 'expirant_bientot', titre: 'Essais expirant bientôt', description: 'À contacter sous une semaine', icone: Clock, couleur: 'text-amber-500' },
  { cle: 'en_cours', titre: 'Essais en cours', description: 'Plus d’une semaine restante', icone: CheckCircle2, couleur: 'text-emerald-500' },
  { cle: 'expires', titre: 'Essais expirés', description: 'Jamais convertis — lecture seule', icone: XCircle, couleur: 'text-red-500' },
  { cle: 'plafond_atteint', titre: 'Plafond atteint', description: 'Écoles bloquées à leur limite d’élèves', icone: Gauge, couleur: 'text-violet-500' },
]

async function charger () {
  chargement.value = true
  erreur.value = ''
  try {
    const rep = await api.get('/plateforme/essais')
    donnees.value = rep.data
  } catch (e) {
    erreur.value = e.message
  } finally {
    chargement.value = false
  }
}

onMounted(charger)

function ouvrirProlongation (ecole) {
  dureeProlongation.value = 14
  prolongation.value = ecole
}

async function prolonger () {
  if (!prolongation.value || actionEnCours.value) return
  const base = prolongation.value.essai_jusqua ? new Date(prolongation.value.essai_jusqua + 'T00:00:00') : new Date()
  const nouvelleFin = new Date(base.getTime() + dureeProlongation.value * 24 * 3600 * 1000)
  const iso = nouvelleFin.toISOString().slice(0, 10)
  if (!iso || iso <= new Date().toISOString().slice(0, 10)) return
  actionEnCours.value = true
  try {
    await api.patch(`/plateforme/etablissements/${prolongation.value.id}`, { essai_jusqua: iso })
    toastSucces(`Essai de ${prolongation.value.nom} prolongé jusqu'au ${iso}.`)
    prolongation.value = null
    await charger()
  } catch (e) { toastErreur(e.message) } finally { actionEnCours.value = false }
}

async function relancer (ecole) {
  if (actionEnCours.value) return
  if (!confirm(`Envoyer une relance à la direction de ${ecole.nom} ?`)) return
  actionEnCours.value = true
  try {
    const r = await api.post(`/plateforme/etablissements/${ecole.id}/relancer-essai`)
    toastSucces(r.message || 'Relance envoyée.')
  } catch (e) { toastErreur(e.message) } finally { actionEnCours.value = false }
}
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
      <div>
        <h1 class="text-2xl font-black tracking-tight text-slate-900 dark:text-white">Essais & relances</h1>
        <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">Écoles en essai, fins proches, conversions manquées et plafonds atteints.</p>
      </div>
      <button class="inline-flex items-center gap-2 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-4 py-2.5 text-sm font-bold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors disabled:opacity-60" :disabled="chargement" @click="charger">
        <RefreshCw class="w-4 h-4" :class="chargement && 'animate-spin'" /> Rafraîchir
      </button>
    </div>

    <div v-if="erreur" class="flex items-center gap-3 rounded-2xl border border-red-200 dark:border-red-500/30 bg-red-50 dark:bg-red-500/10 px-4 py-3">
      <AlertTriangle class="w-5 h-5 text-red-600 dark:text-red-400" />
      <p class="text-sm font-bold text-red-800 dark:text-red-300">{{ erreur }}</p>
    </div>

    <div v-if="chargement" class="flex items-center justify-center gap-3 py-20 text-slate-400">
      <Loader2 class="w-5 h-5 animate-spin" /><span class="text-sm font-bold">Chargement…</span>
    </div>

    <template v-else-if="donnees">
      <div v-for="section in SECTIONS" :key="section.cle" class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 overflow-hidden">
        <div class="flex items-center justify-between px-5 py-4 border-b border-slate-100 dark:border-slate-800">
          <div class="flex items-center gap-2.5">
            <component :is="section.icone" class="w-4 h-4" :class="section.couleur" />
            <div>
              <h2 class="font-black text-slate-900 dark:text-white">{{ section.titre }}</h2>
              <p class="text-xs text-slate-400">{{ section.description }}</p>
            </div>
          </div>
          <span class="text-sm font-black text-slate-900 dark:text-white">{{ donnees[section.cle].length }}</span>
        </div>

        <div v-if="donnees[section.cle].length === 0" class="px-5 py-8 text-center text-sm text-slate-400">Aucune école.</div>
        <div v-else class="overflow-x-auto">
          <table class="w-full text-sm">
            <thead>
              <tr class="text-left text-[11px] font-bold uppercase tracking-wider text-slate-400 border-b border-slate-100 dark:border-slate-800">
                <th class="px-5 py-3">Établissement</th>
                <th class="px-3 py-3">Plan</th>
                <th class="px-3 py-3 text-right">Élèves actifs</th>
                <th class="px-3 py-3 text-right">Plafond</th>
                <th class="px-3 py-3 text-right">Essai restant</th>
                <th class="px-5 py-3 text-right">Actions</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="e in donnees[section.cle]" :key="e.id" class="border-b border-slate-50 dark:border-slate-800/60 last:border-0">
                <td class="px-5 py-3">
                  <div class="font-bold text-slate-800 dark:text-slate-200">{{ e.nom }}</div>
                  <div class="text-[11px] text-slate-400 font-mono">{{ e.code }}<span v-if="e.ville"> · {{ e.ville }}</span></div>
                </td>
                <td class="px-3 py-3 text-slate-600 dark:text-slate-300">{{ e.plan_libelle }}</td>
                <td class="px-3 py-3 text-right text-slate-600 dark:text-slate-300">{{ e.eleves_actifs }}</td>
                <td class="px-3 py-3 text-right text-slate-600 dark:text-slate-300">{{ e.plafond_eleves ?? '∞' }}</td>
                <td class="px-5 py-3 text-right font-bold" :class="e.jours_essai_restants <= 7 ? 'text-amber-600 dark:text-amber-400' : 'text-slate-600 dark:text-slate-300'">
                  {{ e.jours_essai_restants > 0 ? e.jours_essai_restants + ' j' : '—' }}
                </td>
                <td class="px-5 py-3 text-right">
                  <div class="inline-flex items-center gap-1.5">
                    <button
                      v-if="section.cle === 'expirant_bientot' || section.cle === 'expires'"
                      :disabled="actionEnCours"
                      class="inline-flex items-center gap-1.5 rounded-lg border border-blue-200 dark:border-blue-500/30 px-2.5 py-1.5 text-[11px] font-bold text-blue-700 dark:text-blue-300 hover:bg-blue-50 dark:hover:bg-blue-500/10 disabled:opacity-50 transition-colors"
                      @click="relancer(e)"
                    >
                      <Send class="w-3 h-3" /> Relancer
                    </button>
                    <button
                      v-if="section.cle === 'expirant_bientot'"
                      :disabled="actionEnCours"
                      class="inline-flex items-center gap-1.5 rounded-lg border border-emerald-200 dark:border-emerald-500/30 px-2.5 py-1.5 text-[11px] font-bold text-emerald-700 dark:text-emerald-300 hover:bg-emerald-50 dark:hover:bg-emerald-500/10 disabled:opacity-50 transition-colors"
                      @click="ouvrirProlongation(e)"
                    >
                      <CalendarPlus class="w-3 h-3" /> Prolonger
                    </button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </template>

    <UiModal :ouvert="!!prolongation" @fermer="!actionEnCours && (prolongation = null)" titre="Prolonger l'essai" :sous-titre="prolongation?.nom ?? ''">
      <p class="text-sm text-slate-600 dark:text-slate-300">
        Prolonger l'essai de <span class="font-bold text-slate-800 dark:text-slate-200">{{ prolongation?.nom }}</span>.
        <span v-if="prolongation?.essai_jusqua" class="block mt-1 text-xs text-slate-400">Fin actuelle : <span class="font-bold">{{ prolongation.essai_jusqua }}</span>.</span>
      </p>
      <div class="mt-4 grid grid-cols-3 gap-2">
        <button v-for="d in DUREES" :key="d.valeur" class="rounded-xl border px-3 py-2.5 text-sm font-bold transition-colors"
          :class="dureeProlongation === d.valeur ? 'border-emerald-500 bg-emerald-50 dark:bg-emerald-500/10 text-emerald-700 dark:text-emerald-300' : 'border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300'"
          @click="dureeProlongation = d.valeur">{{ d.libelle }}</button>
      </div>
      <div class="mt-5 flex justify-end gap-2">
        <button class="rounded-xl border border-slate-200 dark:border-slate-700 px-4 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-300 disabled:opacity-50"
          :disabled="actionEnCours" @click="prolongation = null">Annuler</button>
        <button class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white px-4 py-2.5 text-sm font-bold shadow-sm shadow-emerald-600/20 disabled:opacity-50 transition-colors"
          :disabled="actionEnCours" @click="prolonger">
          <Loader2 v-if="actionEnCours" class="w-4 h-4 animate-spin" />
          <CalendarPlus v-else class="w-4 h-4" />
          Prolonger l'essai
        </button>
      </div>
    </UiModal>
  </div>
</template>
