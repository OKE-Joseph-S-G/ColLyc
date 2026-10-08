<script setup>
import { onMounted, ref, reactive, computed } from 'vue'
import { motion, AnimatePresence } from 'motion-v'
import { api, telechargerFichier } from '../services/api.js'
import { toastSucces, toastErreur } from '../stores/toasts.js'
import {
  Plus, Search, Users, FileSpreadsheet, FileText, Eye, User, UserPlus, X,
  FileDigit, Calendar, Phone, ChevronLeft, ChevronRight, Mail, MapPin, GraduationCap, Download,
  Pencil, Archive, Trash2, ArrowRightLeft, RotateCcw,
} from '@lucide/vue'
import UiModal from '../components/ui/UiModal.vue'
import { useAuth } from '../stores/auth.js'

const { state } = useAuth()
const estDirection = computed(() => ['super_admin', 'directeur', 'censeur'].includes(state.user?.role))

const eleves = ref([])
const classes = ref([])
const meta = ref({ total: 0, current_page: 1, last_page: 1 })
const chargement = ref(false)
const formulaireOuvert = ref(false)
const enCours = ref(false)
const exporting = ref(false)

const modification = reactive({
  id: null, matricule: '', nom: '', prenoms: '', sexe: 'M',
  date_naissance: '', lieu_naissance: '', tuteur_nom: '', tuteur_telephone: '', tuteur_email: '',
})
const modificationOuverte = ref(false)

const confirmation = ref(null)
const enSuppression = ref(false)

const filtres = reactive({ recherche: '', classe_id: '', sexe: '', page: 1 })

const nouveau = reactive({
  matricule: '', nom: '', prenoms: '', sexe: 'M', classe_id: '',
  date_naissance: '', lieu_naissance: '', tuteur_nom: '', tuteur_telephone: '', tuteur_email: '',
})

const dossier = ref(null)

const onglet = ref('actifs')
const archives = ref([])

const changement = ref(null)
const classeChoisie = ref('')

const totalAffiche = computed(() =>
  onglet.value === 'corbeille'
    ? archives.value.length
    : (meta.value.total ?? eleves.value.length)
)

const liste = computed(() => onglet.value === 'corbeille' ? archives.value : eleves.value)

async function charger () {
  chargement.value = true
  try {
    const params = new URLSearchParams()
    if (filtres.recherche) params.set('recherche', filtres.recherche)
    if (filtres.classe_id) params.set('classe_id', filtres.classe_id)
    if (filtres.sexe) params.set('sexe', filtres.sexe)
    params.set('par_page', '25')
    params.set('page', filtres.page)
    const rep = await api.get(`/eleves?${params.toString()}`)
    eleves.value = rep.data
    meta.value = rep.meta ?? { total: rep.data.length, current_page: 1, last_page: 1 }
  } catch (e) { toastErreur(e.message) } finally { chargement.value = false }
}

async function chargerArchives () {
  chargement.value = true
  try {
    const rep = await api.get(`/eleves/archives?recherche=${encodeURIComponent(filtres.recherche)}`)
    archives.value = rep.data
  } catch (e) { toastErreur(e.message) } finally { chargement.value = false }
}

async function changerOnglet (nouveau) {
  onglet.value = nouveau
  if (nouveau === 'actifs') { await charger() } else { await chargerArchives() }
}

async function chargerClasses () {
  try { classes.value = (await api.get('/classes')).data } catch {}
}

async function creer () {
  enCours.value = true
  try {
    await api.post('/eleves', nouveau)
    const classe = classes.value.find((c) => c.id === Number(nouveau.classe_id))
    toastSucces(classe
      ? `Élève ${nouveau.prenoms} ${nouveau.nom} inscrit(e) en ${classe.nom}.`
      : `Élève ${nouveau.prenoms} ${nouveau.nom} ajouté au registre.`)
    Object.keys(nouveau).forEach((c) => { nouveau[c] = c === 'sexe' ? 'M' : '' })
    formulaireOuvert.value = false
    await charger()
  } catch (e) { toastErreur(e.message) } finally { enCours.value = false }
}

function ouvrirModification (eleve) {
  Object.assign(modification, {
    id: eleve.id, matricule: eleve.matricule, nom: eleve.nom, prenoms: eleve.prenoms,
    sexe: eleve.sexe || 'M', date_naissance: eleve.date_naissance || '',
    lieu_naissance: eleve.lieu_naissance || '', tuteur_nom: eleve.tuteur_nom || '',
    tuteur_telephone: eleve.tuteur_telephone || '', tuteur_email: eleve.tuteur_email || '',
  })
  modificationOuverte.value = true
}

async function modifier () {
  enCours.value = true
  try {
    await api.patch(`/eleves/${modification.id}`, modification)
    toastSucces(`Les informations de ${modification.prenoms} ${modification.nom} ont été mises à jour.`)
    modificationOuverte.value = false
    await charger()
  } catch (e) { toastErreur(e.message) } finally { enCours.value = false }
}

function demanderConfirmation (type, eleve) {
  confirmation.value = { type, eleve }
}

async function executerConfirmation () {
  if (!confirmation.value) return
  const { type, eleve } = confirmation.value
  enSuppression.value = true
  try {
    if (type === 'archiver') {
      await api.delete(`/eleves/${eleve.id}`)
      toastSucces(`${eleve.prenoms} ${eleve.nom} archivé(e) — plus visible dans les registres actifs.`)
    } else {
      await api.delete(`/eleves/${eleve.id}/definitif`)
      toastSucces(`Le dossier de ${eleve.prenoms} ${eleve.nom} a été supprimé définitivement.`)
    }
    confirmation.value = null
    dossier.value === eleve && (dossier.value = null)
    if (onglet.value === 'corbeille') { await chargerArchives() } else { await charger() }
  } catch (e) { toastErreur(e.message) } finally { enSuppression.value = false }
}

async function restaurer (eleve) {
  try {
    await api.post(`/eleves/${eleve.id}/restaurer`)
    toastSucces(`${eleve.prenoms} ${eleve.nom} a été restauré(e) dans les registres actifs.`)
    await chargerArchives()
  } catch (e) { toastErreur(e.message) }
}

function ouvrirChangementClasse (eleve) {
  changement.value = eleve
  classeChoisie.value = eleve.classe_id || ''
}

async function changerClasse () {
  if (!changement.value) return
  enCours.value = true
  try {
    await api.post(`/eleves/${changement.value.id}/changer-classe`, { classe_id: classeChoisie.value })
    toastSucces(`${changement.value.prenoms} ${changement.value.nom} a été transféré(e) dans sa nouvelle classe.`)
    changement.value = null
    await charger()
  } catch (e) { toastErreur(e.message) } finally { enCours.value = false }
}

function appliquerFiltres () {
  filtres.page = 1
  if (onglet.value === 'corbeille') { chargerArchives() } else { charger() }
}

function paramsActifs () {
  const params = new URLSearchParams()
  if (filtres.recherche) params.set('recherche', filtres.recherche)
  if (filtres.classe_id) params.set('classe_id', filtres.classe_id)
  if (filtres.sexe) params.set('sexe', filtres.sexe)
  return params.toString()
}

async function exporterPDF () {
  exporting.value = true
  try {
    await telechargerFichier(`/eleves/export/pdf?${paramsActifs()}`, 'eleves.pdf')
    toastSucces('Export PDF généré avec succès.')
  } catch (e) { toastErreur(e.message) } finally { exporting.value = false }
}

async function exporterExcel () {
  exporting.value = true
  try {
    await telechargerFichier(`/eleves/export/excel?${paramsActifs()}`, 'eleves.xlsx')
    toastSucces('Fichier Excel généré avec succès.')
  } catch (e) { toastErreur(e.message) } finally { exporting.value = false }
}

function pagePrecedente () { if (filtres.page > 1) { filtres.page--; charger() } }
function pageSuivante () { if (filtres.page < meta.value.last_page) { filtres.page++; charger() } }

function classeBadge (eleve) { return eleve.classe_nom || null }

function cycleClass (classe) {
  if (!classe) return 'bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400'
  const college = ['6', '5', '4', '3']
  if (college.some(n => classe.startsWith(n))) {
    return 'bg-emerald-100/80 dark:bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 border border-emerald-200/70 dark:border-emerald-500/20'
  }
  return 'bg-blue-100/80 dark:bg-blue-500/10 text-blue-700 dark:text-blue-400 border border-blue-200/70 dark:border-blue-500/20'
}

onMounted(async () => { await Promise.all([charger(), chargerClasses()]) })
</script>

<template>
  <div class="space-y-6">
    <!-- En-tête -->
    <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-5">
      <div>
        <div class="flex items-center gap-3">
          <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-emerald-500 to-teal-600 text-white flex items-center justify-center shadow-lg shadow-emerald-600/25">
            <Users class="w-6 h-6" />
          </div>
          <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-slate-900 dark:text-white">Registre des Élèves</h1>
            <p class="text-slate-500 dark:text-slate-400 mt-0.5 text-sm font-medium">Gérez les inscriptions, filtrez et exportez les dossiers.</p>
          </div>
        </div>
      </div>
      <div class="flex items-center gap-3">
        <motion.button
          @click="exporterExcel"
          :disabled="exporting"
          :while-tap="{ scale: 0.97 }"
          class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl glass border border-white/40 dark:border-slate-700 text-slate-700 dark:text-slate-300 text-sm font-bold hover:bg-emerald-50 dark:hover:bg-emerald-500/10 hover:border-emerald-300 dark:hover:border-emerald-500/30 transition-all disabled:opacity-50"
        >
          <FileSpreadsheet class="w-4 h-4 text-emerald-600 dark:text-emerald-400" /> Excel
        </motion.button>
        <motion.button
          @click="exporterPDF"
          :disabled="exporting"
          :while-tap="{ scale: 0.97 }"
          class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl glass border border-white/40 dark:border-slate-700 text-slate-700 dark:text-slate-300 text-sm font-bold hover:bg-red-50 dark:hover:bg-red-500/10 hover:border-red-300 dark:hover:border-red-500/30 transition-all disabled:opacity-50"
        >
          <FileText class="w-4 h-4 text-red-500 dark:text-red-400" /> PDF
        </motion.button>
        <motion.button
          v-if="estDirection"
          @click="formulaireOuvert = true"
          :while-hover="{ scale: 1.03 }"
          :while-tap="{ scale: 0.97 }"
          class="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 hover:from-emerald-600 hover:to-teal-700 text-white px-5 py-2.5 text-sm font-bold shadow-lg shadow-emerald-600/30 transition-all"
        >
          <Plus class="w-4 h-4" /> Inscrire
        </motion.button>
      </div>
    </div>

    <!-- Onglets -->
    <div class="flex items-center gap-1 p-1 rounded-2xl bg-white/70 dark:bg-slate-900/70 border border-slate-200 dark:border-slate-800 w-fit shadow-sm">
      <button
        @click="changerOnglet('actifs')"
        class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-bold transition-all"
        :class="onglet === 'actifs'
          ? 'bg-gradient-to-r from-emerald-500 to-teal-600 text-white shadow-md shadow-emerald-600/25'
          : 'text-slate-500 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-slate-800'"
      >
        <Users class="w-4 h-4" /> Actifs
      </button>
      <button
        v-if="estDirection"
        @click="changerOnglet('corbeille')"
        class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-bold transition-all"
        :class="onglet === 'corbeille'
          ? 'bg-gradient-to-r from-emerald-500 to-teal-600 text-white shadow-md shadow-emerald-600/25'
          : 'text-slate-500 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-slate-800'"
      >
        <Trash2 class="w-4 h-4" /> Corbeille
        <span v-if="archives.length" class="text-xs font-black px-1.5 py-0.5 rounded-full" :class="onglet === 'corbeille' ? 'bg-white/25 text-white' : 'bg-slate-200 dark:bg-slate-700 text-slate-600 dark:text-slate-300'">{{ archives.length }}</span>
      </button>
    </div>

    <!-- Carte principale -->
    <div class="rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm overflow-hidden">
      <!-- Barre de filtres -->
      <div class="p-4 border-b border-slate-100 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-800/40 flex flex-wrap items-center gap-3">
        <div class="relative flex-1 min-w-48">
          <Search class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400" />
          <input
            v-model="filtres.recherche"
            @input="appliquerFiltres"
            placeholder="Rechercher un élève…"
            class="w-full pl-10 pr-4 py-2.5 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-sm text-slate-900 dark:text-white placeholder-slate-400 dark:placeholder-slate-500 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all"
          >
        </div>
        <select
          v-model="filtres.classe_id" @change="appliquerFiltres"
          class="px-3.5 py-2.5 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-sm text-slate-700 dark:text-slate-300 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all min-w-36"
        >
          <option value="">Toutes les classes</option>
          <option v-for="c in classes" :key="c.id" :value="c.id">{{ c.nom }}</option>
        </select>
        <select
          v-model="filtres.sexe" @change="appliquerFiltres"
          class="px-3.5 py-2.5 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-sm text-slate-700 dark:text-slate-300 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all"
        >
          <option value="">Tous sexes</option>
          <option value="M">Garçons</option>
          <option value="F">Filles</option>
        </select>
        <div class="text-sm font-bold text-slate-500 dark:text-slate-400 ml-auto px-2">
          <span class="text-slate-900 dark:text-white">{{ totalAffiche }}</span> élève(s)
        </div>
      </div>

      <!-- Tableau -->
      <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
          <thead>
            <tr class="text-slate-500 dark:text-slate-400 text-xs uppercase tracking-wider font-bold border-b border-slate-100 dark:border-slate-800 bg-slate-50/80 dark:bg-slate-800/40">
              <th class="px-6 py-4">Élève</th>
              <th class="px-6 py-4">Matricule</th>
              <th class="px-6 py-4">Classe</th>
              <th class="px-6 py-4">Sexe</th>
              <th class="px-6 py-4">Naissance</th>
              <th v-if="onglet === 'corbeille'" class="px-6 py-4">Archivé le</th>
              <th class="px-6 py-4 text-right">Actions</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-50 dark:divide-slate-800/70">
            <tr v-if="chargement">
              <td :colspan="onglet === 'corbeille' ? 7 : 6" class="px-6 py-16 text-center">
                <div class="flex flex-col items-center gap-3">
                  <div class="w-9 h-9 border-[3px] border-emerald-500 border-t-transparent rounded-full animate-spin"></div>
                  <span class="text-slate-400 dark:text-slate-500 text-sm font-medium">Chargement des dossiers…</span>
                </div>
              </td>
            </tr>
            <tr v-else-if="liste.length === 0">
              <td :colspan="onglet === 'corbeille' ? 7 : 6" class="px-6 py-16 text-center">
                <div class="flex flex-col items-center gap-2">
                  <div class="w-14 h-14 rounded-2xl bg-gradient-to-br from-slate-100 to-slate-200 dark:from-slate-800 dark:to-slate-700 flex items-center justify-center mb-1">
                    <Trash2 v-if="onglet === 'corbeille'" class="w-7 h-7 text-slate-400 dark:text-slate-500" />
                    <Users v-else class="w-7 h-7 text-slate-400 dark:text-slate-500" />
                  </div>
                  <p class="text-slate-600 dark:text-slate-300 font-bold">{{ onglet === 'corbeille' ? 'Corbeille vide' : 'Aucun élève trouvé' }}</p>
                  <p class="text-xs text-slate-400 dark:text-slate-500">{{ onglet === 'corbeille' ? 'Aucun élève archivé pour le moment' : 'Essayez de modifier vos filtres de recherche' }}</p>
                </div>
              </td>
            </tr>
            <motion.tr
              v-else
              v-for="(eleve, i) in liste"
              :key="eleve.id"
              :initial="{ opacity: 0, y: 12 }"
              :animate="{ opacity: 1, y: 0, transition: { delay: i * 0.03, type: 'spring', stiffness: 200, damping: 24 } }"
              class="group hover:bg-emerald-50/40 dark:hover:bg-emerald-500/5 transition-colors"
            >
              <td class="px-6 py-4">
                <div class="flex items-center gap-3">
                  <div class="relative w-10 h-10 shrink-0">
                    <div class="w-10 h-10 rounded-full bg-gradient-to-br from-emerald-500 to-teal-600 p-[2px]">
                      <div class="w-full h-full rounded-full bg-white dark:bg-slate-900 flex items-center justify-center text-slate-700 dark:text-white font-black text-sm">
                        {{ (eleve.nom || '?').charAt(0) }}{{ (eleve.prenoms || '?').charAt(0) }}
                      </div>
                    </div>
                    <span class="absolute -bottom-0.5 -right-0.5 w-3.5 h-3.5 rounded-full border-2 border-white dark:border-slate-900" :class="eleve.sexe === 'M' ? 'bg-blue-500' : 'bg-pink-500'"></span>
                  </div>
                  <div>
                    <div class="font-bold text-slate-900 dark:text-white">{{ eleve.nom }}</div>
                    <div class="text-xs text-slate-500 dark:text-slate-400">{{ eleve.prenoms }}</div>
                  </div>
                </div>
              </td>
              <td class="px-6 py-4">
                <span class="inline-flex px-2.5 py-1 rounded-lg text-xs font-mono font-bold bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 border border-slate-200/70 dark:border-slate-700">
                  {{ eleve.matricule }}
                </span>
              </td>
              <td class="px-6 py-4">
                <span v-if="classeBadge(eleve)" class="inline-flex px-2.5 py-1 rounded-full text-xs font-bold" :class="cycleClass(classeBadge(eleve))">
                  {{ classeBadge(eleve) }}
                </span>
                <span v-else class="text-slate-400 dark:text-slate-600 text-xs">—</span>
              </td>
              <td class="px-6 py-4">
                <span v-if="eleve.sexe === 'M'" class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold bg-blue-100/80 dark:bg-blue-500/10 text-blue-700 dark:text-blue-400">
                  ♂ Garçon
                </span>
                <span v-else class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold bg-pink-100/80 dark:bg-pink-500/10 text-pink-700 dark:text-pink-400">
                  ♀ Fille
                </span>
              </td>
              <td class="px-6 py-4">
                <div class="text-slate-900 dark:text-slate-200 text-sm">{{ eleve.date_naissance }}</div>
                <div class="text-xs text-slate-500 dark:text-slate-400">à {{ eleve.lieu_naissance || '—' }}</div>
              </td>
              <td v-if="onglet === 'corbeille'" class="px-6 py-4">
                <div v-if="eleve.deleted_at" class="text-slate-900 dark:text-slate-200 text-sm">{{ eleve.deleted_at }}</div>
                <div v-else class="text-slate-400 dark:text-slate-600 text-xs">—</div>
              </td>
              <td class="px-6 py-4 text-right">
                <div class="flex items-center justify-end gap-1 opacity-0 group-hover:opacity-100 transition-opacity duration-200">
                  <template v-if="onglet === 'actifs'">
                  <button
                    @click="dossier = eleve"
                    title="Voir le dossier"
                    class="inline-flex items-center gap-1.5 text-emerald-600 dark:text-emerald-400 font-bold text-xs px-2.5 py-1.5 rounded-lg hover:bg-emerald-50 dark:hover:bg-emerald-500/10 transition-colors"
                  >
                    <Eye class="w-4 h-4" />
                  </button>
                  <button
                    v-if="estDirection"
                    @click="ouvrirModification(eleve)"
                    title="Modifier les informations"
                    class="inline-flex items-center gap-1.5 text-blue-600 dark:text-blue-400 font-bold text-xs px-2.5 py-1.5 rounded-lg hover:bg-blue-50 dark:hover:bg-blue-500/10 transition-colors"
                  >
                    <Pencil class="w-4 h-4" />
                  </button>
                  <button
                    v-if="estDirection"
                    @click="ouvrirChangementClasse(eleve)"
                    title="Changer de classe"
                    class="inline-flex items-center gap-1.5 text-violet-600 dark:text-violet-400 font-bold text-xs px-2.5 py-1.5 rounded-lg hover:bg-violet-50 dark:hover:bg-violet-500/10 transition-colors"
                  >
                    <ArrowRightLeft class="w-4 h-4" />
                  </button>
                  <button
                    v-if="estDirection"
                    @click="demanderConfirmation('archiver', eleve)"
                    title="Archiver l'élève"
                    class="inline-flex items-center gap-1.5 text-amber-600 dark:text-amber-400 font-bold text-xs px-2.5 py-1.5 rounded-lg hover:bg-amber-50 dark:hover:bg-amber-500/10 transition-colors"
                  >
                    <Archive class="w-4 h-4" />
                  </button>
                  </template>
                  <template v-else>
                  <button
                    @click="restaurer(eleve)"
                    title="Restaurer l'élève"
                    class="inline-flex items-center gap-1.5 text-emerald-600 dark:text-emerald-400 font-bold text-xs px-2.5 py-1.5 rounded-lg hover:bg-emerald-50 dark:hover:bg-emerald-500/10 transition-colors"
                  >
                    <RotateCcw class="w-4 h-4" />
                  </button>
                  <button
                    @click="demanderConfirmation('supprimer', eleve)"
                    title="Supprimer définitivement"
                    class="inline-flex items-center gap-1.5 text-red-600 dark:text-red-400 font-bold text-xs px-2.5 py-1.5 rounded-lg hover:bg-red-50 dark:hover:bg-red-500/10 transition-colors"
                  >
                    <Trash2 class="w-4 h-4" />
                  </button>
                  </template>
                </div>
                <span class="text-[10px] font-bold text-slate-400 dark:text-slate-600 sm:hidden">Passez la souris pour les actions</span>
              </td>
            </motion.tr>
          </tbody>
        </table>
      </div>

      <!-- Pagination -->
      <div v-if="onglet === 'actifs' && meta.last_page > 1" class="flex items-center justify-between px-6 py-4 border-t border-slate-100 dark:border-slate-800 bg-slate-50/40 dark:bg-slate-800/30">
        <p class="text-sm text-slate-500 dark:text-slate-400">
          Page <span class="font-black text-slate-900 dark:text-white">{{ meta.current_page }}</span> sur <span class="font-black">{{ meta.last_page }}</span>
        </p>
        <div class="flex gap-2">
          <motion.button @click="pagePrecedente" :disabled="filtres.page <= 1" :while-tap="{ scale: 0.92 }"
            class="p-2 rounded-xl border border-slate-200 dark:border-slate-700 disabled:opacity-40 hover:bg-emerald-50 dark:hover:bg-emerald-500/10 transition-colors">
            <ChevronLeft class="w-4 h-4 text-slate-600 dark:text-slate-400" />
          </motion.button>
          <motion.button @click="pageSuivante" :disabled="filtres.page >= meta.last_page" :while-tap="{ scale: 0.92 }"
            class="p-2 rounded-xl border border-slate-200 dark:border-slate-700 disabled:opacity-40 hover:bg-emerald-50 dark:hover:bg-emerald-500/10 transition-colors">
            <ChevronRight class="w-4 h-4 text-slate-600 dark:text-slate-400" />
          </motion.button>
        </div>
      </div>
    </div>

    <!-- Modale Nouvelle Inscription -->
    <UiModal :ouvert="formulaireOuvert" @fermer="formulaireOuvert = false" titre="Nouvelle Inscription" sous-titre="Enregistrez un nouvel élève dans le registre">
      <form class="grid grid-cols-1 md:grid-cols-2 gap-4" @submit.prevent="creer">
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Matricule</label>
          <div class="relative">
            <FileDigit class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
            <input v-model="nouveau.matricule" required placeholder="Ex : 2025-001"
              class="w-full pl-9 pr-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all">
          </div>
        </div>
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Nom</label>
          <div class="relative">
            <User class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
            <input v-model="nouveau.nom" required placeholder="Nom de famille"
              class="w-full pl-9 pr-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all">
          </div>
        </div>
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Prénoms</label>
          <input v-model="nouveau.prenoms" required placeholder="Prénoms"
            class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all">
        </div>
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Sexe</label>
          <select v-model="nouveau.sexe"
            class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none transition-all">
            <option value="M">Masculin</option>
            <option value="F">Féminin</option>
          </select>
        </div>
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Classe</label>
          <div class="relative">
            <GraduationCap class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
            <select v-model="nouveau.classe_id"
              class="w-full pl-9 pr-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none transition-all">
              <option value="">Aucune (inscription ultérieure)</option>
              <option v-for="c in classes" :key="c.id" :value="c.id">{{ c.nom }}</option>
            </select>
          </div>
          <p class="text-[11px] text-slate-400 dark:text-slate-500">L'élève apparaîtra directement dans la liste de la classe choisie.</p>
        </div>
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Né(e) le</label>
          <div class="relative">
            <Calendar class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
            <input v-model="nouveau.date_naissance" type="date" required
              class="w-full pl-9 pr-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all">
          </div>
        </div>
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Lieu de naissance</label>
          <input v-model="nouveau.lieu_naissance" placeholder="Ville"
            class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all">
        </div>
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Tuteur légal</label>
          <input v-model="nouveau.tuteur_nom" placeholder="Nom du tuteur"
            class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all">
        </div>
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Tél. tuteur</label>
          <div class="relative">
            <Phone class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
            <input v-model="nouveau.tuteur_telephone" placeholder="+229 …"
              class="w-full pl-9 pr-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all">
          </div>
        </div>
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">E-mail tuteur</label>
          <div class="relative">
            <Mail class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
            <input v-model="nouveau.tuteur_email" type="email" placeholder="tuteur@exemple.com"
              class="w-full pl-9 pr-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all">
          </div>
        </div>
        <div class="md:col-span-2 flex flex-col-reverse sm:flex-row items-center justify-end gap-3 pt-4 border-t border-slate-100 dark:border-slate-800 mt-2">
          <button type="button" @click="formulaireOuvert = false"
            class="w-full sm:w-auto px-5 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white transition-colors">Annuler</button>
          <motion.button :disabled="enCours" type="submit" :while-tap="{ scale: 0.98 }"
            class="w-full sm:w-auto rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 text-white px-7 py-2.5 text-sm font-bold disabled:opacity-60 shadow-lg shadow-emerald-600/25 transition-all">
            {{ enCours ? 'Inscription en cours…' : "Valider l'inscription" }}
          </motion.button>
        </div>
      </form>
    </UiModal>

    <!-- Modale Modifier un élève -->
    <UiModal :ouvert="modificationOuverte" @fermer="modificationOuverte = false" titre="Modifier l'élève" sous-titre="Mettez à jour les informations du dossier">
      <form class="grid grid-cols-1 md:grid-cols-2 gap-4" @submit.prevent="modifier">
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Matricule</label>
          <div class="relative">
            <FileDigit class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
            <input v-model="modification.matricule" required placeholder="Ex : 2025-001"
              class="w-full pl-9 pr-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all">
          </div>
        </div>
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Nom</label>
          <div class="relative">
            <User class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
            <input v-model="modification.nom" required placeholder="Nom de famille"
              class="w-full pl-9 pr-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all">
          </div>
        </div>
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Prénoms</label>
          <input v-model="modification.prenoms" required placeholder="Prénoms"
            class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all">
        </div>
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Sexe</label>
          <select v-model="modification.sexe"
            class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none transition-all">
            <option value="M">Masculin</option>
            <option value="F">Féminin</option>
          </select>
        </div>
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Né(e) le</label>
          <div class="relative">
            <Calendar class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
            <input v-model="modification.date_naissance" type="date" required
              class="w-full pl-9 pr-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all">
          </div>
        </div>
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Lieu de naissance</label>
          <input v-model="modification.lieu_naissance" placeholder="Ville"
            class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all">
        </div>
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Tuteur légal</label>
          <input v-model="modification.tuteur_nom" placeholder="Nom du tuteur"
            class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all">
        </div>
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Tél. tuteur</label>
          <div class="relative">
            <Phone class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
            <input v-model="modification.tuteur_telephone" placeholder="+229 …"
              class="w-full pl-9 pr-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all">
          </div>
        </div>
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">E-mail tuteur</label>
          <div class="relative">
            <Mail class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
            <input v-model="modification.tuteur_email" type="email" placeholder="tuteur@exemple.com"
              class="w-full pl-9 pr-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all">
          </div>
        </div>
        <div class="md:col-span-2 flex flex-col-reverse sm:flex-row items-center justify-end gap-3 pt-4 border-t border-slate-100 dark:border-slate-800 mt-2">
          <button type="button" @click="modificationOuverte = false"
            class="w-full sm:w-auto px-5 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white transition-colors">Annuler</button>
          <motion.button :disabled="enCours" type="submit" :while-tap="{ scale: 0.98 }"
            class="w-full sm:w-auto rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 text-white px-7 py-2.5 text-sm font-bold disabled:opacity-60 shadow-lg shadow-emerald-600/25 transition-all">
            {{ enCours ? 'Enregistrement…' : 'Enregistrer les modifications' }}
          </motion.button>
        </div>
      </form>
    </UiModal>

    <!-- Modale Changer de classe -->
    <UiModal :ouvert="!!changement" @fermer="changement = null" titre="Changer de classe" sous-titre="Transférez l'élève dans une nouvelle classe">
      <div v-if="changement" class="space-y-5">
        <div class="flex items-center gap-4 p-5 rounded-2xl bg-gradient-to-br from-emerald-50 to-teal-50 dark:from-emerald-500/10 dark:to-teal-500/5 border border-emerald-100 dark:border-emerald-500/20">
          <div class="w-14 h-14 rounded-2xl bg-gradient-to-br from-emerald-500 to-teal-600 text-white flex items-center justify-center text-xl font-black shadow-lg shadow-emerald-600/25 shrink-0">
            {{ changement.nom.charAt(0) }}{{ (changement.prenoms || '?').charAt(0) }}
          </div>
          <div>
            <div class="text-lg font-black text-slate-900 dark:text-white">{{ changement.prenoms }} {{ changement.nom }}</div>
            <div class="text-xs font-bold text-slate-500 dark:text-slate-400 mt-0.5">
              Actuellement en <span v-if="classeBadge(changement)" class="text-emerald-600 dark:text-emerald-400">{{ classeBadge(changement) }}</span><span v-else>aucune classe</span>
            </div>
          </div>
        </div>
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Nouvelle classe</label>
          <div class="relative">
            <GraduationCap class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
            <select v-model="classeChoisie"
              class="w-full pl-9 pr-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none transition-all focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500">
              <option value="">Choisir une classe…</option>
              <option v-for="c in classes" :key="c.id" :value="c.id">{{ c.nom }}</option>
            </select>
          </div>
        </div>
        <div class="flex flex-col-reverse sm:flex-row items-center justify-end gap-3 pt-4 border-t border-slate-100 dark:border-slate-800">
          <button type="button" @click="changement = null"
            class="w-full sm:w-auto px-5 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white transition-colors">Annuler</button>
          <motion.button :disabled="enCours" @click="changerClasse" :while-tap="{ scale: 0.98 }"
            class="w-full sm:w-auto rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 text-white px-7 py-2.5 text-sm font-bold disabled:opacity-60 shadow-lg shadow-emerald-600/25 transition-all inline-flex items-center justify-center gap-2">
            <ArrowRightLeft class="w-4 h-4" /> {{ enCours ? 'Transfert en cours…' : 'Changer de classe' }}
          </motion.button>
        </div>
      </div>
    </UiModal>

    <!-- Modale de confirmation (archiver / supprimer) -->
    <UiModal :ouvert="!!confirmation" @fermer="confirmation = null" titre="Confirmation">
      <div v-if="confirmation" class="text-center sm:text-left">
        <div class="mx-auto sm:mx-0 w-14 h-14 rounded-2xl flex items-center justify-center mb-4"
          :class="confirmation.type === 'archiver'
            ? 'bg-amber-100 dark:bg-amber-500/10 text-amber-600 dark:text-amber-400'
            : 'bg-red-100 dark:bg-red-500/10 text-red-600 dark:text-red-400'">
          <Archive v-if="confirmation.type === 'archiver'" class="w-7 h-7" />
          <Trash2 v-else class="w-7 h-7" />
        </div>
        <p class="text-lg font-black text-slate-900 dark:text-white">
          {{ confirmation.type === 'archiver' ? 'Archiver cet élève ?' : 'Supprimer définitivement ?' }}
        </p>
        <p class="text-sm text-slate-500 dark:text-slate-400 mt-2">
          <span v-if="confirmation.type === 'archiver'">
            <span class="font-bold">{{ confirmation.eleve.prenoms }} {{ confirmation.eleve.nom }}</span> sera
            retiré(e) des registres et listes de classes actives (le dossier reste conservé).
          </span>
          <span v-else>
            Le dossier complet de <span class="font-bold">{{ confirmation.eleve.prenoms }} {{ confirmation.eleve.nom }}</span>
            (inscriptions, notes, bulletins) sera effacé pour toujours. Action irréversible.
          </span>
        </p>
        <div class="flex flex-col-reverse sm:flex-row items-center justify-end gap-3 mt-6 pt-4 border-t border-slate-100 dark:border-slate-800">
          <button @click="confirmation = null"
            class="w-full sm:w-auto px-5 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white transition-colors">Annuler</button>
          <motion.button
            @click="executerConfirmation"
            :disabled="enSuppression"
            :while-tap="{ scale: 0.98 }"
            class="w-full sm:w-auto rounded-xl text-white px-7 py-2.5 text-sm font-bold disabled:opacity-60 shadow-lg transition-all"
            :class="confirmation.type === 'archiver'
              ? 'bg-gradient-to-r from-amber-500 to-orange-600 shadow-amber-600/25'
              : 'bg-gradient-to-r from-red-500 to-rose-600 shadow-red-600/25'"
          >
            {{ enSuppression ? 'Traitement…' : (confirmation.type === 'archiver' ? 'Archiver' : 'Supprimer définitivement') }}
          </motion.button>
        </div>
      </div>
    </UiModal>

    <!-- Modale Dossier élève -->
    <UiModal :ouvert="!!dossier" @fermer="dossier = null" titre="Dossier de l'élève">
      <div v-if="dossier" class="space-y-5">
        <div class="flex items-center gap-4 p-5 rounded-2xl bg-gradient-to-br from-emerald-50 to-teal-50 dark:from-emerald-500/10 dark:to-teal-500/5 border border-emerald-100 dark:border-emerald-500/20">
          <div class="w-16 h-16 rounded-2xl bg-gradient-to-br from-emerald-500 to-teal-600 text-white flex items-center justify-center text-2xl font-black shadow-lg shadow-emerald-600/25 shrink-0">
            {{ dossier.nom.charAt(0) }}{{ dossier.prenoms?.charAt(0) }}
          </div>
          <div>
            <div class="text-lg font-black text-slate-900 dark:text-white">{{ dossier.prenoms }} {{ dossier.nom }}</div>
            <div class="flex items-center gap-2 mt-1">
              <span class="font-mono text-xs font-bold bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg px-2 py-0.5 text-slate-600 dark:text-slate-400">{{ dossier.matricule }}</span>
              <span v-if="classeBadge(dossier)" class="text-xs font-bold px-2 py-0.5 rounded-full" :class="cycleClass(classeBadge(dossier))">{{ classeBadge(dossier) }}</span>
            </div>
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div class="flex items-center gap-3 p-3.5 rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-100 dark:border-slate-800">
            <Calendar class="w-4 h-4 text-emerald-500 shrink-0" />
            <div>
              <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Naissance</div>
              <div class="text-sm font-bold text-slate-800 dark:text-slate-200">{{ dossier.date_naissance }} à {{ dossier.lieu_naissance || '—' }}</div>
            </div>
          </div>
          <div class="flex items-center gap-3 p-3.5 rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-100 dark:border-slate-800">
            <GraduationCap class="w-4 h-4 text-emerald-500 shrink-0" />
            <div>
              <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Sexe</div>
              <div class="text-sm font-bold text-slate-800 dark:text-slate-200">{{ dossier.sexe === 'M' ? 'Masculin' : 'Féminin' }}</div>
            </div>
          </div>
          <div class="flex items-center gap-3 p-3.5 rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-100 dark:border-slate-800">
            <User class="w-4 h-4 text-emerald-500 shrink-0" />
            <div>
              <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Tuteur légal</div>
              <div class="text-sm font-bold text-slate-800 dark:text-slate-200">{{ dossier.tuteur_nom || '—' }}</div>
            </div>
          </div>
          <div class="flex items-center gap-3 p-3.5 rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-100 dark:border-slate-800">
            <Phone class="w-4 h-4 text-emerald-500 shrink-0" />
            <div>
              <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Contact tuteur</div>
              <div class="text-sm font-bold text-slate-800 dark:text-slate-200">{{ dossier.tuteur_telephone || '—' }}</div>
            </div>
          </div>
          <div class="flex items-center gap-3 p-3.5 rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-100 dark:border-slate-800">
            <Mail class="w-4 h-4 text-emerald-500 shrink-0" />
            <div class="min-w-0">
              <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">E-mail tuteur</div>
              <div class="text-sm font-bold text-slate-800 dark:text-slate-200 truncate">{{ dossier.tuteur_email || '—' }}</div>
              <div v-if="dossier.tuteur_email_modifie_le" class="inline-flex items-center gap-1 mt-0.5 text-[10px] font-bold text-amber-600 dark:text-amber-400" :title="'Un compte parent lié a modifié son email le ' + dossier.tuteur_email_modifie_le">
                <Pencil class="w-3 h-3" /> mis à jour le {{ dossier.tuteur_email_modifie_le }}
              </div>
            </div>
          </div>
        </div>

        <div v-if="estDirection" class="border-t border-slate-100 dark:border-slate-800 pt-4 flex items-center justify-end">
          <button
            @click="demanderConfirmation('supprimer', dossier)"
            class="inline-flex items-center gap-1.5 text-xs font-bold text-red-500 dark:text-red-400 hover:text-red-600 dark:hover:text-red-300 hover:bg-red-50 dark:hover:bg-red-500/10 px-3 py-2 rounded-lg transition-colors"
          >
            <Trash2 class="w-4 h-4" /> Supprimer définitivement
          </button>
        </div>
      </div>
    </UiModal>
  </div>
</template>