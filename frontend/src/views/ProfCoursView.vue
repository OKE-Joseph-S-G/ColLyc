<script setup>
import { ref, computed } from 'vue'
import { Calendar, Users, BookOpen, Clock, CheckCircle2, AlertCircle, Save, Loader2, ListChecks, ArrowRight } from '@lucide/vue'

const onglet = ref('appel') // 'appel' | 'cahier'
const classeId = ref('1')
const matiereId = ref('1')
const dateCours = ref(new Date().toISOString().split('T')[0])
const enCours = ref(false)
const message = ref('')

const eleves = ref([
  { id: 1, nom: 'AHOUANNOU', prenoms: 'Fidèle', absent: false, justifie: false },
  { id: 2, nom: 'DOSSOU', prenoms: 'Rachelle', absent: false, justifie: false },
  { id: 3, nom: 'KPOTO', prenoms: 'Jean-Marc', absent: true, justifie: false },
  { id: 4, nom: 'AGBODJAN', prenoms: 'Sandra', absent: false, justifie: false },
  { id: 5, nom: 'BEHANZIN', prenoms: 'Franck', absent: false, justifie: false },
])

const cahier = ref({
  chapitre: 'Chapitre 3 : Théorème de Thalès',
  contenu: '1. Introduction et configuration de Thalès.\n2. Énoncé du théorème direct.\n3. Exemples d\'application : calcul de longueurs.\n\nTravaux dirigés : Exercices 12, 13 et 14 page 85.',
  devoirs: 'Faire l\'exercice 15 page 86 pour le prochain cours.'
})

const statsAppel = computed(() => {
  const presents = eleves.value.filter(e => !e.absent).length
  const absents = eleves.value.filter(e => e.absent).length
  return { presents, absents }
})

async function sauvegarderAppel() {
  enCours.value = true
  await new Promise(r => setTimeout(r, 800))
  message.value = 'Appel enregistré avec succès.'
  setTimeout(() => message.value = '', 3000)
  enCours.value = false
}

async function sauvegarderCahier() {
  enCours.value = true
  await new Promise(r => setTimeout(r, 1000))
  message.value = 'Cahier de textes mis à jour.'
  setTimeout(() => message.value = '', 3000)
  enCours.value = false
}

function marquerTousPresents() {
  eleves.value.forEach(e => e.absent = false)
}
</script>

<template>
  <div class="animate-in fade-in duration-500">
    <div class="mb-8">
      <h1 class="text-2xl sm:text-3xl font-bold text-slate-900 dark:text-white tracking-tight">Espace Cours</h1>
      <p class="text-slate-500 dark:text-slate-400 mt-1 text-sm">Gérez l'appel et remplissez votre cahier de textes numérique.</p>
    </div>

    <!-- Filtres rapides -->
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-sm p-5 mb-6 flex flex-wrap items-center gap-4">
      <div class="flex-1 min-w-[200px]">
        <label class="block text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-1">Classe</label>
        <select v-model="classeId" class="block w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none">
          <option value="1">3ème A</option>
          <option value="2">3ème B</option>
        </select>
      </div>
      <div class="flex-1 min-w-[200px]">
        <label class="block text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-1">Matière</label>
        <select v-model="matiereId" class="block w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none">
          <option value="1">Mathématiques</option>
        </select>
      </div>
      <div class="flex-1 min-w-[200px]">
        <label class="block text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-1">Date du cours</label>
        <input type="date" v-model="dateCours" class="block w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none dark:[color-scheme:dark]">
      </div>
    </div>

    <!-- Onglets -->
    <div class="flex items-center gap-2 bg-slate-100 dark:bg-slate-900 p-1 rounded-xl mb-6 w-fit border border-slate-200 dark:border-slate-800">
      <button @click="onglet = 'appel'" class="px-5 py-2 text-sm font-semibold rounded-lg transition-all flex items-center gap-2" :class="onglet === 'appel' ? 'bg-white text-slate-900 shadow-sm dark:bg-slate-800 dark:text-white' : 'text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200'">
        <ListChecks class="w-4 h-4" /> Faire l'Appel
      </button>
      <button @click="onglet = 'cahier'" class="px-5 py-2 text-sm font-semibold rounded-lg transition-all flex items-center gap-2" :class="onglet === 'cahier' ? 'bg-white text-slate-900 shadow-sm dark:bg-slate-800 dark:text-white' : 'text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200'">
        <BookOpen class="w-4 h-4" /> Cahier de Textes
      </button>
    </div>

    <div v-if="message" class="mb-6 rounded-xl bg-emerald-50 dark:bg-emerald-500/10 border border-emerald-100 dark:border-emerald-500/25 p-4 flex items-start gap-3">
      <CheckCircle2 class="w-5 h-5 text-emerald-500 mt-0.5 shrink-0" />
      <div class="text-emerald-700 dark:text-emerald-300 text-sm font-medium">{{ message }}</div>
    </div>

    <!-- ===== ONGLET : APPEL ===== -->
    <div v-if="onglet === 'appel'" class="grid grid-cols-1 lg:grid-cols-4 gap-6">
      <div class="lg:col-span-3 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-sm overflow-hidden">
        <div class="p-4 border-b border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-800/60 flex items-center justify-between">
          <h2 class="font-bold text-slate-800 dark:text-slate-200 flex items-center gap-2"><Users class="w-4 h-4 text-emerald-600 dark:text-emerald-400" /> Liste des élèves</h2>
          <button @click="marquerTousPresents" class="text-xs font-semibold text-emerald-600 dark:text-emerald-400 hover:text-emerald-700 dark:hover:text-emerald-300 px-3 py-1.5 bg-emerald-50 dark:bg-emerald-500/10 rounded-lg">Tous présents</button>
        </div>
        <div class="divide-y divide-slate-100 dark:divide-slate-800">
          <div v-for="eleve in eleves" :key="eleve.id" class="p-4 flex items-center justify-between hover:bg-slate-50 dark:hover:bg-slate-800/50 transition-colors">
            <div>
              <div class="font-bold text-slate-900 dark:text-white">{{ eleve.nom }} {{ eleve.prenoms }}</div>
            </div>
            <div class="flex items-center gap-2 bg-slate-100 dark:bg-slate-800 rounded-xl p-1">
              <button @click="eleve.absent = false" class="px-4 py-1.5 rounded-lg text-sm font-bold transition-all" :class="!eleve.absent ? 'bg-emerald-500 text-white shadow-sm' : 'text-slate-500 dark:text-slate-400 hover:text-slate-700 dark:hover:text-slate-200'">
                Présent
              </button>
              <button @click="eleve.absent = true" class="px-4 py-1.5 rounded-lg text-sm font-bold transition-all" :class="eleve.absent ? 'bg-red-500 text-white shadow-sm' : 'text-slate-500 dark:text-slate-400 hover:text-slate-700 dark:hover:text-slate-200'">
                Absent
              </button>
            </div>
          </div>
        </div>
        <div class="p-4 bg-slate-50 dark:bg-slate-800/60 border-t border-slate-200 dark:border-slate-800 flex justify-end">
          <button @click="sauvegarderAppel" :disabled="enCours" class="flex items-center gap-2 bg-slate-900 dark:bg-slate-800 hover:bg-slate-800 dark:hover:bg-slate-700 text-white px-6 py-2.5 rounded-xl font-bold text-sm transition-all disabled:opacity-50">
            <Loader2 v-if="enCours" class="w-4 h-4 animate-spin" />
            <Save v-else class="w-4 h-4" /> Enregistrer l'appel
          </button>
        </div>
      </div>

      <!-- Stats du jour -->
      <div class="space-y-6">
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-sm p-5 text-center">
          <div class="text-sm font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-4">Statistiques d'appel</div>
          <div class="flex items-center justify-center gap-8">
            <div>
              <div class="text-3xl font-black text-emerald-600 dark:text-emerald-400">{{ statsAppel.presents }}</div>
              <div class="text-xs font-semibold text-slate-500 dark:text-slate-400 mt-1">Présents</div>
            </div>
            <div class="w-px h-12 bg-slate-200 dark:bg-slate-700"></div>
            <div>
              <div class="text-3xl font-black text-red-500" :class="statsAppel.absents > 0 ? 'text-red-500' : 'text-slate-300 dark:text-slate-600'">{{ statsAppel.absents }}</div>
              <div class="text-xs font-semibold text-slate-500 dark:text-slate-400 mt-1">Absents</div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- ===== ONGLET : CAHIER DE TEXTES ===== -->
    <div v-else class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-sm overflow-hidden">
      <div class="p-4 border-b border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-800/60">
        <h2 class="font-bold text-slate-800 dark:text-slate-200 flex items-center gap-2"><BookOpen class="w-4 h-4 text-blue-600 dark:text-blue-400" /> Contenu de la séance</h2>
      </div>
      <div class="p-6 space-y-6">
        <div class="space-y-2">
          <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300">Titre / Chapitre abordé</label>
          <input v-model="cahier.chapitre" type="text" placeholder="Ex: Chapitre 2 - Les équations..." class="w-full px-4 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all font-medium text-slate-900 dark:text-white">
        </div>

        <div class="space-y-2">
          <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300">Déroulement du cours</label>
          <textarea v-model="cahier.contenu" rows="6" placeholder="Résumé de ce qui a été fait en classe..." class="w-full px-4 py-3 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all text-slate-700 dark:text-slate-200 leading-relaxed"></textarea>
        </div>

        <div class="space-y-2">
          <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300 text-amber-700 dark:text-amber-400 flex items-center gap-2"><Clock class="w-4 h-4" /> Travail à faire (Devoirs)</label>
          <textarea v-model="cahier.devoirs" rows="2" placeholder="Exercices à préparer pour le prochain cours..." class="w-full px-4 py-3 bg-amber-50/50 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/25 rounded-xl text-sm focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500 outline-none transition-all text-slate-700 dark:text-slate-200"></textarea>
        </div>
      </div>
      <div class="p-5 bg-slate-50 dark:bg-slate-800/60 border-t border-slate-200 dark:border-slate-800 flex justify-end">
        <button @click="sauvegarderCahier" :disabled="enCours" class="flex items-center gap-2 bg-blue-600 hover:bg-blue-700 text-white px-8 py-3 rounded-xl font-bold text-sm transition-all disabled:opacity-50 shadow-sm">
          <Loader2 v-if="enCours" class="w-4 h-4 animate-spin" />
          <CheckCircle2 v-else class="w-4 h-4" /> Signer le cahier
        </button>
      </div>
    </div>

  </div>
</template>