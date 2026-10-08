<script setup>
import { ref, computed, onMounted } from 'vue'
import { GraduationCap, CheckCircle, RotateCcw, ChevronDown, Loader2, Download, Info } from '@lucide/vue'
import { api, telechargerCsv } from '../services/api.js'
import { toastInfo, toastSucces, toastErreur } from '../stores/toasts.js'

const classeId = ref('')
const trimestreId = ref('')
const enCours = ref(false)
const delibere = ref(false)

const classes = ref([])
const trimestres = ref([])
const eleves = ref([])
const comptes = ref({ admis: 0, redouble: 0, reoriente: 0, total: 0 })
const seuils = ref({ admis: 10, redouble: 6.5 })

onMounted(async () => {
  try {
    const [cRes, tRes] = await Promise.all([api.get('/classes'), api.get('/trimestres')])
    classes.value = cRes.data ?? []
    trimestres.value = tRes.data ?? []
    if (trimestres.value.length) trimestreId.value = trimestres.value[0].id
  } catch (e) {
    toastErreur(e.message)
  }
})

async function chargerDeliberation() {
  if (!classeId.value || !trimestreId.value) return
  enCours.value = true
  delibere.value = false
  try {
    const res = await api.get(`/classes/${classeId.value}/deliberation?trimestre_id=${trimestreId.value}`)
    eleves.value = (res.data ?? []).map(e => ({
      eleve_id: e.eleve_id,
      matricule: e.matricule,
      nom: e.nom,
      prenoms: e.prenoms,
      moyenne_generale: Number(e.moyenne_generale),
      rang: e.rang,
      decision: e.decision,
    }))
    comptes.value = res.comptes ?? { admis: 0, redouble: 0, reoriente: 0, total: 0 }
    if (res.seuils) seuils.value = res.seuils
    delibere.value = true
  } catch (e) {
    toastErreur(e.message)
  } finally {
    enCours.value = false
  }
}

function setDecision(eleve, decision) {
  eleve.decision = decision
}

function valider() {
  toastInfo('Aperçu uniquement. L\'enregistrement officiel se fera via la vue Classements.')
}

function exporterPV() {
  if (!delibere.value || !eleves.value.length) {
    toastErreur('Lancez d\'abord la délibération de la classe.')
    return
  }

  const classe = classes.value.find((c) => String(c.id) === String(classeId.value))?.nom ?? 'classe'
  const trimestre = trimestres.value.find((t) => String(t.id) === String(trimestreId.value))?.numero ?? ''
  const nomFichier = `pv-deliberation-${classe}-tr${trimestre}.csv`
    .replace(/[^\w\-]+/g, '-')
    .toLowerCase()

  const lignes = eleves.value.map((e) => [
    e.rang ?? '',
    `${e.nom} ${e.prenoms}`.trim(),
    e.matricule,
    Number(e.moyenne_generale).toFixed(2),
    afficherDecision(e.decision),
  ])

  telechargerCsv(nomFichier, ['Rang', 'Élève', 'Matricule', 'Moy. Générale', 'Décision'], lignes)
  toastSucces('PV de délibération exporté au format CSV.')
}

const classeLabel = computed(() => {
  const c = classes.value.find(c => c.id == classeId.value)
  return c ? `${c.nom}${c.effectif ? ' (' + c.effectif + ' élèves)' : ''}` : ''
})

const trimestreLabel = computed(() => {
  const t = trimestres.value.find(t => t.id == trimestreId.value)
  return t ? `Trimestre ${t.numero}` : ''
})

const afficherDecision = (d) => {
  if (d === 'admis') return 'Admis'
  if (d === 'redouble') return 'Redouble'
  if (d === 'reoriente') return 'Réorienté'
  return d
}

function decisionStyle(d) {
  if (d === 'admis') return 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/25'
  if (d === 'redouble') return 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-500/25'
  return 'bg-red-50 text-red-700 border-red-200 dark:bg-red-500/15 dark:text-red-300 dark:border-red-500/25'
}

function moyenneColor(v) {
  if (v >= 12) return 'text-emerald-600 font-bold dark:text-emerald-400'
  if (v >= 10) return 'text-amber-600 font-bold dark:text-amber-400'
  return 'text-red-600 font-bold dark:text-red-400'
}
</script>

<template>
  <div class="animate-in fade-in duration-500">
    <div class="mb-8">
      <h1 class="text-2xl sm:text-3xl font-bold text-slate-900 dark:text-white tracking-tight">Assistant de Délibération</h1>
      <p class="text-slate-500 dark:text-slate-400 mt-1 text-sm">Consultez les résultats par classe et gérez les propositions de décision.</p>
    </div>

    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-6 mb-6 shadow-sm">
      <div class="flex flex-wrap items-end gap-4">
        <div class="flex-1 min-w-56 space-y-1.5">
          <label class="block text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Classe à délibérer</label>
          <select v-model="classeId" class="block w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none">
            <option value="" disabled>Choisir une classe…</option>
            <option v-for="c in classes" :key="c.id" :value="c.id">{{ c.nom }}<template v-if="c.effectif"> ({{ c.effectif }} élèves)</template></option>
          </select>
        </div>
        <div class="flex-1 min-w-40 space-y-1.5">
          <label class="block text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Trimestre</label>
          <select v-model="trimestreId" class="block w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none">
            <option v-for="t in trimestres" :key="t.id" :value="t.id">Trimestre {{ t.numero }}</option>
          </select>
        </div>
        <button :disabled="!classeId || !trimestreId || enCours" @click="chargerDeliberation" class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white px-6 py-2.5 text-sm font-bold disabled:opacity-50 transition-all shadow-sm">
          <Loader2 v-if="enCours" class="w-4 h-4 animate-spin" />
          <GraduationCap v-else class="w-4 h-4" />
          {{ enCours ? 'Calcul...' : 'Lancer la délibération' }}
        </button>
      </div>
    </div>

    <template v-if="delibere">
      <div class="grid grid-cols-2 sm:grid-cols-3 gap-4 mb-6">
        <div class="bg-emerald-50 dark:bg-emerald-500/15 border border-emerald-100 dark:border-emerald-500/25 rounded-2xl p-4 text-center">
          <div class="text-3xl font-black text-emerald-600 dark:text-emerald-400">{{ comptes.admis }}</div>
          <div class="text-sm font-medium text-emerald-700 dark:text-emerald-300 mt-1">Admis</div>
        </div>
        <div class="bg-red-50 dark:bg-red-500/15 border border-red-100 dark:border-red-500/25 rounded-2xl p-4 text-center">
          <div class="text-3xl font-black text-red-600 dark:text-red-400">{{ comptes.reoriente }}</div>
          <div class="text-sm font-medium text-red-700 dark:text-red-300 mt-1">Réorientés</div>
        </div>
        <div class="bg-amber-50 dark:bg-amber-500/15 border border-amber-100 dark:border-amber-500/25 rounded-2xl p-4 text-center">
          <div class="text-3xl font-black text-amber-600 dark:text-amber-400">{{ comptes.redouble }}</div>
          <div class="text-sm font-medium text-amber-700 dark:text-amber-300 mt-1">Redoublants</div>
        </div>
      </div>

      <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-sm overflow-hidden mb-6">
        <div class="p-5 border-b border-slate-100 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-800/50 flex items-center justify-between">
          <div>
            <h2 class="font-bold text-slate-900 dark:text-white">Résultats — {{ classeLabel }} — {{ trimestreLabel }}</h2>
            <p class="text-xs text-slate-400 dark:text-slate-500 mt-0.5">Cliquez sur la décision pour la modifier localement (proposition modifiable).</p>
          </div>
          <button @click="exporterPV" class="inline-flex items-center gap-1.5 text-xs text-slate-500 dark:text-slate-400 hover:text-slate-700 dark:hover:text-slate-200">
            <Download class="w-3.5 h-3.5" /> PV de délibération
          </button>
        </div>
        <div class="overflow-x-auto">
          <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 dark:bg-slate-800/70 text-slate-500 dark:text-slate-400 text-xs uppercase font-semibold border-b border-slate-200 dark:border-slate-800">
              <tr>
                <th class="px-5 py-3">Élève</th>
                <th class="px-4 py-3 text-center">Matricule</th>
                <th class="px-4 py-3 text-center">Moy. Générale</th>
                <th class="px-4 py-3 text-center">Rang</th>
                <th class="px-4 py-3 text-center">Décision</th>
                <th class="px-4 py-3 text-center">Action</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
              <tr v-for="eleve in eleves" :key="eleve.eleve_id" class="hover:bg-slate-50/80 dark:hover:bg-slate-800/50 transition-colors">
                <td class="px-5 py-3">
                  <div class="font-bold text-slate-900 dark:text-white">{{ eleve.nom }}</div>
                  <div class="text-xs text-slate-400 dark:text-slate-500">{{ eleve.prenoms }}</div>
                </td>
                <td class="px-4 py-3 text-center text-slate-500 dark:text-slate-400 text-xs font-mono">{{ eleve.matricule }}</td>
                <td class="px-4 py-3 text-center text-xl" :class="moyenneColor(eleve.moyenne_generale)">{{ Number(eleve.moyenne_generale).toFixed(2) }}</td>
                <td class="px-4 py-3 text-center text-slate-600 dark:text-slate-300 font-semibold">{{ eleve.rang }}</td>
                <td class="px-4 py-3 text-center">
                  <span class="inline-flex px-2.5 py-1 rounded-full text-xs font-semibold border capitalize" :class="decisionStyle(eleve.decision)">
                    {{ afficherDecision(eleve.decision) }}
                  </span>
                </td>
                <td class="px-4 py-3">
                  <div class="flex items-center justify-center gap-1">
                    <button @click="setDecision(eleve, 'admis')" title="Admis" class="p-1.5 rounded-lg hover:bg-emerald-50 dark:hover:bg-emerald-500/15 transition-colors" :class="eleve.decision === 'admis' ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-300 dark:text-slate-600'"><CheckCircle class="w-5 h-5" /></button>
                    <button @click="setDecision(eleve, 'reoriente')" title="Réorienté" class="p-1.5 rounded-lg hover:bg-red-50 dark:hover:bg-red-500/15 transition-colors text-xs font-bold" :class="eleve.decision === 'reoriente' ? 'text-red-600 dark:text-red-400' : 'text-slate-300 dark:text-slate-600'">Ré</button>
                    <button @click="setDecision(eleve, 'redouble')" title="Redouble" class="p-1.5 rounded-lg hover:bg-amber-50 dark:hover:bg-amber-500/15 transition-colors" :class="eleve.decision === 'redouble' ? 'text-amber-600 dark:text-amber-400' : 'text-slate-300 dark:text-slate-600'"><RotateCcw class="w-4 h-4" /></button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <div class="bg-slate-900 text-white rounded-2xl p-5 shadow-lg">
        <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
          <div class="flex items-start gap-3">
            <Info class="w-5 h-5 text-slate-400 mt-0.5 shrink-0" />
            <div>
              <p class="font-bold">Aperçu de la délibération</p>
              <p class="text-sm text-slate-400 mt-0.5">L'enregistrement officiel des résultats se fera via la vue Classements — cette vue est un assistant de consultation.</p>
            </div>
          </div>
          <button @click="valider" class="inline-flex items-center gap-2 rounded-xl bg-slate-700 hover:bg-slate-600 text-white px-5 py-2.5 text-sm font-bold transition-all shrink-0">
            <Info class="w-4 h-4" />
            Info
          </button>
        </div>
      </div>
    </template>

    <div v-else class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-16 text-center shadow-sm">
      <div class="inline-flex items-center justify-center w-14 h-14 rounded-2xl bg-slate-100 dark:bg-slate-800 mb-4">
        <GraduationCap class="w-7 h-7 text-slate-400 dark:text-slate-500" />
      </div>
      <p class="text-slate-500 dark:text-slate-400 font-medium">Aucune délibération en cours</p>
      <p class="text-sm text-slate-400 dark:text-slate-500 mt-1">Sélectionnez une classe et un trimestre pour lancer l'assistant de délibération.</p>
    </div>
  </div>
</template>