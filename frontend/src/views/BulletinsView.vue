<script setup>
import { onMounted, ref, computed } from 'vue'
import { motion, AnimatePresence } from 'motion-v'
import { api, ouvrirPdf, telechargerCsv } from '../services/api.js'
import { toastErreur, toastSucces } from '../stores/toasts.js'
import { Zap, FileDown, Eye, FileText, X, Loader2, BarChart2, TrendingUp, GraduationCap, Printer } from '@lucide/vue'
import UiModal from '../components/ui/UiModal.vue'

const classes = ref([])
const trimestres = ref([])
const classeId = ref('')
const trimestreId = ref('')
const bulletins = ref([])
const detail = ref(null)
const enCours = ref(false)
const chargement = ref(false)

const estSemestre2 = computed(() => bulletins.value.some(b => b.est_semestre2))
const avenirAnnuelle = computed(() => bulletins.value.some(b => b.moyenne_annuelle != null))
const bilanComplet = computed(() => {
  const actifs = bulletins.value.filter(b => b.moyenne_generale != null)
  if (!actifs.length) return null
  const moy = actifs.reduce((s, b) => s + Number(b.moyenne_generale), 0) / actifs.length
  const admissibles = actifs.filter(b => Number(b.moyenne_generale) >= 10).length
  return { moyenne: moy.toFixed(2), taux: Math.round((admissibles / actifs.length) * 100), first: actifs[0] }
})

function mentionColor (mention) {
  if (!mention) return 'bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400'
  if (mention.includes('Très Bien')) return 'bg-emerald-100 dark:bg-emerald-500/20 text-emerald-700 dark:text-emerald-400'
  if (mention.includes('Bien')) return 'bg-blue-100 dark:bg-blue-500/20 text-blue-700 dark:text-blue-400'
  if (mention.includes('Assez')) return 'bg-amber-100 dark:bg-amber-500/20 text-amber-700 dark:text-amber-400'
  if (mention.includes('Passable')) return 'bg-orange-100 dark:bg-orange-500/20 text-orange-700 dark:text-orange-400'
  return 'bg-red-100 dark:bg-red-500/20 text-red-600 dark:text-red-400'
}

function decisionColor (d) {
  if (!d) return 'text-slate-500 dark:text-slate-400'
  if (d.toLowerCase().includes('admis')) return 'text-emerald-600 dark:text-emerald-400 font-bold'
  if (d.toLowerCase().includes('redoub')) return 'text-amber-600 dark:text-amber-400 font-bold'
  return 'text-red-600 dark:text-red-400 font-bold'
}

function moyenneColor (val) {
  const n = Number(val)
  if (n >= 14) return 'text-emerald-600 dark:text-emerald-400'
  if (n >= 10) return 'text-amber-600 dark:text-amber-400'
  return 'text-red-600 dark:text-red-400'
}

async function charger () {
  chargement.value = true
  try {
    const [c, t] = await Promise.all([api.get('/classes'), api.get('/trimestres')])
    classes.value = c.data
    trimestres.value = t.data
  } catch (e) { toastErreur(e.message) } finally { chargement.value = false }
}

async function generer () {
  if (!classeId.value || !trimestreId.value) return
  enCours.value = true
  try {
    bulletins.value = (await api.post('/bulletins/generer', {
      classe_id: classeId.value,
      trimestre_id: trimestreId.value,
    })).data
    bulletins.value.sort((a, b) => (a.rang || 99) - (b.rang || 99))
    detail.value = null
    toastSucces(`${bulletins.value.length} bulletins générés pour la classe.`)
  } catch (e) { toastErreur(e.message) } finally { enCours.value = false }
}

function telechargerPdf (id) {
  ouvrirPdf(id).catch((e) => toastErreur(e.message))
}

function exporterBilan () {
  if (!bulletins.value.length) {
    toastErreur('Générez d\'abord les bulletins de la classe avant d\'exporter le bilan.')
    return
  }

  const label = (liste, id) => liste.value.find((x) => String(x.id) === String(id))?.nom?.trim()
    ?? liste.value.find((x) => String(x.id) === String(id))?.libelle?.trim() ?? ''

  const bases = ['Rang', 'Élève', 'Matricule']
  const matieres = matieresUniques.value.map((m) => m.nom)
  const extras = estSemestre2.value && avenirAnnuelle.value
    ? ['Sem 1', 'Annuelle', 'Rang Ann', 'Décision Ann']
    : []

  const titre = [...bases, ...matieres, 'Moy', 'Mention', 'Décision', ...extras]

  const lignes = bulletins.value.map((b) => [
    b.rang ?? '',
    `${b.eleve?.nom || ''} ${b.eleve?.prenoms || ''}`.trim(),
    b.eleve?.matricule || b.inscription?.matricule || '',
    ...matieresUniques.value.map((m) => getMoyMatiere(b, m.id)),
    b.moyenne_generale ?? '',
    b.mention ?? '',
    b.decision ?? '',
    ...(extras.length
      ? [b.moyenne_semestre_precedent ?? '', b.moyenne_annuelle ?? '', b.rang_annuel ?? '', b.decision_annuelle ?? '']
      : []),
  ])

  const classe = label(classes, classeId.value)
  const trimestre = label(trimestres, trimestreId.value)
  const nomFichier = `bilan-${classe || 'classe'}-${trimestre || 'trimestre'}.csv`
    .replace(/[^\w\-]+/g, '-')
    .toLowerCase()

  telechargerCsv(nomFichier, titre, lignes)
  toastSucces(`Bilan exporté pour ${classe || 'la classe'} — ${trimestre || ''}`.trim())
}

const matieresUniques = computed(() => {
  const map = new Map()
  bulletins.value.forEach(b => {
    b.lignes_matieres?.forEach(l => {
      if (l.matiere && !map.has(l.matiere.id)) map.set(l.matiere.id, l.matiere.nom)
    })
  })
  return Array.from(map.entries()).map(([id, nom]) => ({ id, nom }))
})

function getMoyMatiere (b, matiereId) {
  const ligne = b.lignes_matieres?.find(l => l.matiere?.id === matiereId)
  if (!ligne) return '—'
  return `${ligne.moyenne ?? '—'}/${ligne.moyenne_ponderee ?? '—'}`
}

onMounted(charger)
</script>

<template>
  <div class="space-y-6">
    <!-- En-tête -->
    <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-5">
      <div>
        <div class="flex items-center gap-3">
          <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-rose-500 to-red-600 text-white flex items-center justify-center shadow-lg shadow-rose-600/25">
            <FileText class="w-6 h-6" />
          </div>
          <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-slate-900 dark:text-white">Bulletins Trimestriels</h1>
            <p class="text-slate-500 dark:text-slate-400 mt-0.5 text-sm font-medium">Génération, récapitulatif et export PDF — format officiel béninois.</p>
          </div>
        </div>
      </div>
    </div>

    <!-- Panneau de contrôle -->
    <div class="rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm p-6">
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 items-end">
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Classe</label>
          <div class="relative">
            <GraduationCap class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
            <select v-model="classeId"
              class="w-full pl-9 pr-3 py-3 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all appearance-none">
              <option value="" disabled>Choisir une classe…</option>
              <option v-for="c in classes" :key="c.id" :value="c.id">{{ c.nom }}</option>
            </select>
          </div>
        </div>
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Trimestre</label>
          <select v-model="trimestreId"
            class="w-full px-3 py-3 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all appearance-none">
            <option value="" disabled>Choisir un trimestre…</option>
            <option v-for="t in trimestres" :key="t.id" :value="t.id">{{ t.libelle }}</option>
          </select>
        </div>
        <motion.button
          :disabled="!classeId || !trimestreId || enCours"
          :while-hover="{ scale: !enCours && classeId && trimestreId ? 1.02 : 1 }"
          :while-tap="{ scale: 0.98 }"
          class="inline-flex items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 hover:from-emerald-600 hover:to-teal-700 text-white px-6 py-3 text-sm font-black disabled:opacity-50 shadow-lg shadow-emerald-600/25 transition-all sm:col-span-2 lg:col-span-1"
          @click="generer"
        >
          <Loader2 v-if="enCours" class="w-4 h-4 animate-spin" />
          <Zap v-else class="w-4 h-4" />
          {{ enCours ? 'Génération…' : 'Générer & Afficher' }}
        </motion.button>
      </div>
    </div>

    <!-- Bilan synthèse -->
    <AnimatePresence>
      <motion.div
        v-if="bilanComplet"
        :initial="{ opacity: 0, y: 16 }" :animate="{ opacity: 1, y: 0 }" :exit="{ opacity: 0 }"
        class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-slate-900 via-slate-900 to-emerald-900 p-6 sm:p-8 text-white shadow-xl border border-emerald-500/20"
      >
        <div class="absolute -top-16 -right-16 w-56 h-56 rounded-full bg-emerald-500/15 blur-3xl pointer-events-none"></div>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-6 relative">
          <div>
            <div class="text-[10px] font-black uppercase tracking-widest text-emerald-400/80 mb-2">Moyenne de classe</div>
            <div class="text-4xl font-black tabular-nums">{{ bilanComplet.moyenne }}/20</div>
            <div class="text-xs text-slate-400 mt-1 font-medium">{{ bulletins.length }} élèves</div>
          </div>
          <div class="sm:border-l sm:border-white/10 sm:pl-6">
            <div class="text-[10px] font-black uppercase tracking-widest text-emerald-400/80 mb-2">Taux de réussite</div>
            <div class="text-4xl font-black tabular-nums">{{ bilanComplet.taux }}%</div>
            <div class="mt-2 h-1.5 rounded-full bg-white/15 overflow-hidden max-w-48">
              <div class="h-full rounded-full bg-gradient-to-r from-emerald-400 to-teal-300" :style="{ width: bilanComplet.taux + '%' }"></div>
            </div>
          </div>
          <div class="sm:border-l sm:border-white/10 sm:pl-6">
            <div class="text-[10px] font-black uppercase tracking-widest text-amber-400/80 mb-2">Major de classe</div>
            <div class="text-xl font-black leading-tight">{{ bilanComplet.first.eleve?.nom }} {{ bilanComplet.first.eleve?.prenoms }}</div>
            <div class="text-xs text-slate-300 mt-1 font-medium">Moy. {{ bilanComplet.first.moyenne_generale }}/20 · {{ bilanComplet.first.mention }}</div>
          </div>
        </div>
      </motion.div>
    </AnimatePresence>

    <!-- Tableau récapitulatif -->
    <motion.div
      v-if="bulletins.length > 0"
      :initial="{ opacity: 0, y: 20 }" :animate="{ opacity: 1, y: 0 }" :transition="{ type: 'spring', stiffness: 120, damping: 20 }"
      class="rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm overflow-hidden"
    >
      <div class="px-6 py-4 border-b border-slate-200/80 dark:border-slate-800 bg-slate-50/60 dark:bg-slate-800/40 flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 class="font-black text-slate-900 dark:text-white flex items-center gap-2">
            <BarChart2 class="w-5 h-5 text-emerald-500" /> Bilan de la classe ({{ bulletins.length }} élèves)
          </h2>
          <div v-if="estSemestre2 && avenirAnnuelle" class="flex items-center gap-2 mt-1">
            <TrendingUp class="w-4 h-4 text-blue-500" />
            <span class="text-xs font-bold text-blue-600 dark:text-blue-400">Moyenne annuelle : (Moy.Sem1 × 1 + Moy.Sem2 × 2) ÷ 3</span>
          </div>
          <div v-else-if="estSemestre2 && !avenirAnnuelle" class="flex items-center gap-2 mt-1">
            <GraduationCap class="w-4 h-4 text-amber-500" />
            <span class="text-xs font-bold text-amber-600 dark:text-amber-400">Générez d'abord le Semestre 1 pour la moyenne annuelle.</span>
          </div>
        </div>
        <motion.button :while-tap="{ scale: 0.96 }" @click="exporterBilan"
          class="text-sm font-black text-emerald-600 dark:text-emerald-400 hover:text-emerald-700 flex items-center gap-1.5">
          <FileDown class="w-4 h-4" /> Exporter le bilan
        </motion.button>
      </div>

      <div class="overflow-x-auto max-h-96 2xl:max-h-[560px] relative">
        <table class="w-full text-xs text-left">
          <thead class="bg-slate-50 dark:bg-slate-800/90 backdrop-blur text-slate-500 dark:text-slate-400 uppercase font-bold sticky top-0 z-10 border-b border-slate-200 dark:border-slate-700">
            <tr>
              <th class="px-4 py-3 sticky left-0 bg-slate-50 dark:bg-slate-800 z-20 border-r border-slate-200 dark:border-slate-700">Rang</th>
              <th class="px-4 py-3 sticky left-[52px] bg-slate-50 dark:bg-slate-800 z-20 border-r border-slate-200 dark:border-slate-700 w-48">Élève</th>
              <th v-for="mat in matieresUniques" :key="mat.id" class="px-4 py-3 text-center border-r border-slate-200 dark:border-slate-700 whitespace-nowrap">{{ mat.nom }}</th>
              <th class="px-4 py-3 text-center border-r border-slate-200 dark:border-slate-700 font-black text-emerald-600">Moy</th>
              <th class="px-4 py-3 border-r border-slate-200 dark:border-slate-700">Mention</th>
              <th class="px-4 py-3 border-r border-slate-200 dark:border-slate-700">Décision</th>
              <template v-if="estSemestre2 && avenirAnnuelle">
                <th class="px-4 py-3 text-center border-r border-slate-200 dark:border-slate-700 text-slate-400 dark:text-slate-500 whitespace-nowrap">Sem 1</th>
                <th class="px-4 py-3 text-center border-r border-slate-200 dark:border-slate-700 font-black text-blue-600 dark:text-blue-400 bg-blue-50/50 dark:bg-blue-500/5 whitespace-nowrap">Annuelle</th>
                <th class="px-4 py-3 text-center border-r border-slate-200 dark:border-slate-700 text-blue-600 dark:text-blue-400 bg-blue-50/50 dark:bg-blue-500/5 whitespace-nowrap">Rang Ann</th>
                <th class="px-4 py-3 border-r border-slate-200 dark:border-slate-700 text-blue-600 dark:text-blue-400 bg-blue-50/50 dark:bg-blue-500/5 whitespace-nowrap">Décision Ann</th>
              </template>
              <th class="px-4 py-3 text-center">Actions</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 dark:divide-slate-800/50">
            <motion.tr
              v-for="(b, i) in bulletins"
              :key="b.id"
              :initial="{ opacity: 0, x: -8 }"
              :animate="{ opacity: 1, x: 0, transition: { delay: i * 0.025 } }"
              class="hover:bg-slate-50/80 dark:hover:bg-slate-800/50 transition-colors"
            >
              <td class="px-4 py-3 sticky left-0 bg-white dark:bg-slate-900 border-r border-slate-200 dark:border-slate-800 z-10 font-black text-center">
                <span class="inline-flex w-7 h-7 items-center justify-center rounded-lg text-sm"
                  :class="Number(b.rang) === 1 ? 'bg-gradient-to-br from-amber-400 to-amber-600 text-white shadow-md shadow-amber-500/30' : i < 3 ? 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300' : 'text-slate-500 dark:text-slate-400'">
                  {{ b.rang || '-' }}
                </span>
              </td>
              <td class="px-4 py-3 sticky left-[52px] bg-white dark:bg-slate-900 border-r border-slate-200 dark:border-slate-800 z-10">
                <div class="font-black text-slate-900 dark:text-white truncate">{{ b.eleve?.nom || 'Élève' }} {{ b.eleve?.prenoms || '' }}</div>
                <div class="text-[10px] text-slate-400 dark:text-slate-500 font-medium">{{ b.eleve?.matricule || b.inscription?.matricule || '' }}</div>
              </td>
              <td v-for="mat in matieresUniques" :key="mat.id" class="px-4 py-3 text-center border-r border-slate-200 dark:border-slate-800 font-semibold whitespace-nowrap text-slate-600 dark:text-slate-300">
                {{ getMoyMatiere(b, mat.id) }}
              </td>
              <td class="px-4 py-3 text-center font-black text-sm border-r border-slate-200 dark:border-slate-800 bg-emerald-50/50 dark:bg-emerald-500/5 tabular-nums" :class="moyenneColor(b.moyenne_generale)">
                {{ b.moyenne_generale || '—' }}
              </td>
              <td class="px-4 py-3 border-r border-slate-200 dark:border-slate-800">
                <span class="px-2 py-0.5 rounded-full text-[10px] font-black" :class="mentionColor(b.mention)">{{ b.mention || '—' }}</span>
              </td>
              <td class="px-4 py-3 font-bold text-xs border-r border-slate-200 dark:border-slate-800" :class="decisionColor(b.decision)">{{ b.decision || '—' }}</td>
              <template v-if="estSemestre2 && avenirAnnuelle">
                <td class="px-4 py-3 text-center border-r border-slate-200 dark:border-slate-800 text-slate-500 dark:text-slate-400 font-semibold">{{ b.moyenne_semestre_precedent ?? '—' }}</td>
                <td class="px-4 py-3 text-center font-black text-sm border-r border-slate-200 dark:border-slate-800 bg-blue-50/50 dark:bg-blue-500/5 tabular-nums" :class="moyenneColor(b.moyenne_annuelle)">{{ b.moyenne_annuelle ?? '—' }}</td>
                <td class="px-4 py-3 text-center font-bold border-r border-slate-200 dark:border-slate-800 bg-blue-50/50 dark:bg-blue-500/5 text-slate-700 dark:text-slate-300">{{ b.rang_annuel || '—' }}</td>
                <td class="px-4 py-3 font-bold text-xs border-r border-slate-200 dark:border-slate-800 bg-blue-50/50 dark:bg-blue-500/5" :class="decisionColor(b.decision_annuelle)">{{ b.decision_annuelle || '—' }}</td>
              </template>
              <td class="px-4 py-3 text-center">
                <div class="inline-flex items-center gap-1.5">
                  <motion.button @click="detail = b" :while-tap="{ scale: 0.9 }" title="Détails"
                    class="p-1.5 rounded-lg bg-blue-50 dark:bg-blue-500/10 text-blue-600 dark:text-blue-400 hover:bg-blue-100 dark:hover:bg-blue-500/20 transition-colors">
                    <Eye class="w-4 h-4" />
                  </motion.button>
                  <motion.button @click="telechargerPdf(b.id)" :while-tap="{ scale: 0.9 }" title="PDF"
                    class="p-1.5 rounded-lg bg-emerald-50 dark:bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 hover:bg-emerald-100 dark:hover:bg-emerald-500/20 transition-colors">
                    <FileDown class="w-4 h-4" />
                  </motion.button>
                </div>
              </td>
            </motion.tr>
          </tbody>
        </table>
      </div>
    </motion.div>

    <!-- État vide -->
    <AnimatePresence mode="wait">
      <motion.div
        v-if="chargement"
        :key="'chargement'"
        :initial="{ opacity: 0 }" :animate="{ opacity: 1 }" :exit="{ opacity: 0 }"
        class="rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 p-14 flex flex-col items-center gap-3 shadow-sm"
      >
        <Loader2 class="w-9 h-9 text-emerald-500 animate-spin" />
        <p class="text-sm text-slate-500 dark:text-slate-400 font-medium">Chargement des données…</p>
      </motion.div>
      <motion.div
        v-else-if="!classeId || !trimestreId"
        :key="'vide'"
        :initial="{ opacity: 0 }" :animate="{ opacity: 1 }" :exit="{ opacity: 0 }"
        class="rounded-3xl border border-dashed border-slate-300 dark:border-slate-700 bg-white/50 dark:bg-slate-900/50 p-16 text-center"
      >
        <div class="w-14 h-14 rounded-2xl bg-gradient-to-br from-slate-100 to-slate-200 dark:from-slate-800 dark:to-slate-700 flex items-center justify-center mx-auto mb-4">
          <FileText class="w-7 h-7 text-slate-400 dark:text-slate-500" />
        </div>
        <p class="text-slate-600 dark:text-slate-300 font-bold">Aucun bulletin généré</p>
        <p class="text-sm text-slate-400 dark:text-slate-500 mt-1">Sélectionnez une classe et un trimestre puis lancez la génération.</p>
      </motion.div>
    </AnimatePresence>

    <!-- Modale Détail bulletin -->
    <UiModal :ouvert="!!detail" @fermer="detail = null" titre="Détail du bulletin" :sous-titre="detail?.eleve?.nom + ' ' + (detail?.eleve?.prenoms || '')">
      <template v-if="detail">
        <div class="grid grid-cols-2 gap-3 mb-5">
          <div class="p-4 rounded-2xl bg-slate-50 dark:bg-slate-800/50 border border-slate-100 dark:border-slate-800">
            <p class="text-[10px] font-black uppercase tracking-wider text-slate-400">Décision</p>
            <p class="text-lg font-black mt-1" :class="decisionColor(detail.decision)">{{ detail.decision || 'En attente' }}</p>
          </div>
          <div class="p-4 rounded-2xl bg-slate-50 dark:bg-slate-800/50 border border-slate-100 dark:border-slate-800">
            <p class="text-[10px] font-black uppercase tracking-wider text-slate-400">Moyenne générale</p>
            <p class="text-lg font-black mt-1 tabular-nums" :class="moyenneColor(detail.moyenne_generale)">{{ detail.moyenne_generale || '—' }}/20</p>
          </div>
        </div>

        <h4 class="font-black text-slate-900 dark:text-white mb-2 text-sm">Détail des matières</h4>
        <div class="rounded-xl border border-slate-200 dark:border-slate-800 overflow-hidden max-h-72 overflow-y-auto">
          <table class="w-full text-sm">
            <thead class="bg-slate-50 dark:bg-slate-800 text-slate-500 dark:text-slate-400 text-xs uppercase font-bold border-b border-slate-200 dark:border-slate-800">
              <tr>
                <th class="px-4 py-2.5 text-left">Matière</th>
                <th class="px-4 py-2.5 text-center">Coef</th>
                <th class="px-4 py-2.5 text-center">Moyenne</th>
                <th class="px-4 py-2.5 text-center">Pondérée</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
              <tr v-for="l in detail.lignes_matieres" :key="l.id" class="hover:bg-slate-50 dark:hover:bg-slate-800/50 transition-colors">
                <td class="px-4 py-2.5 font-bold text-slate-800 dark:text-slate-200">{{ l.matiere?.nom || 'Matière' }}</td>
                <td class="px-4 py-2.5 text-center font-bold text-slate-500">×{{ l.coefficient ?? '—' }}</td>
                <td class="px-4 py-2.5 text-center font-black tabular-nums" :class="moyenneColor(l.moyenne)">{{ l.moyenne ?? '—' }}</td>
                <td class="px-4 py-2.5 text-center font-bold text-slate-700 dark:text-slate-300 tabular-nums">{{ l.moyenne_ponderee ?? '—' }}</td>
              </tr>
              <tr v-if="!detail.lignes_matieres?.length">
                <td colspan="4" class="px-4 py-6 text-center text-sm text-slate-400">Aucune ligne de matière disponible.</td>
              </tr>
            </tbody>
          </table>
        </div>
      </template>
      <template #pied>
        <motion.button :while-tap="{ scale: 0.97 }" @click="detail = null"
          class="px-5 py-2.5 rounded-xl font-black text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors">
          Fermer
        </motion.button>
        <motion.button :while-tap="{ scale: 0.97 }" @click="telechargerPdf(detail?.id)"
          class="px-5 py-2.5 rounded-xl font-black text-white bg-gradient-to-r from-emerald-500 to-teal-600 hover:from-emerald-600 hover:to-teal-700 shadow-lg shadow-emerald-600/25 flex items-center gap-2 transition-colors">
          <Printer class="w-4 h-4" /> Imprimer PDF
        </motion.button>
      </template>
    </UiModal>
  </div>
</template>