<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { motion, AnimatePresence } from 'motion-v'
import { api } from '../services/api.js'
import { useAuth } from '../stores/auth.js'
import { toastSucces, toastErreur } from '../stores/toasts.js'
import { Plus, Pencil, Loader2, UserCheck, Phone, Mail, GraduationCap, BookOpen, ShieldCheck } from '@lucide/vue'
import UiModal from '../components/ui/UiModal.vue'

const { state } = useAuth()
const estDirection = computed(() => ['super_admin', 'directeur', 'censeur'].includes(state.user?.role))

const enseignants = ref([])
const chargement = ref(false)

const formulaireOuvert = ref(false)
const editionOuvert = ref(false)
const enseignantEnEdition = ref(null)
const enCours = ref(false)
const forme = ref('creation')

const nouveau = reactive({ nom: '', prenoms: '', sexe: 'M', date_naissance: '', telephone: '', email: '', diplome: '', matiere_id: '' })
const edition = reactive({ nom: '', prenoms: '', sexe: 'M', date_naissance: '', telephone: '', email: '', diplome: '', matiere_id: '' })

const matieres = ref([])
const diplomes = ref([])
const chargementOptions = ref(false)

async function chargerOptions () {
  chargementOptions.value = true
  try {
    const [reponseMatieres, reponseDiplomes] = await Promise.all([
      api.get('/orchestrateur'),
      api.get('/enseignants/diplomes'),
    ])
    matieres.value = reponseMatieres.matieres ?? reponseMatieres.data?.matieres ?? []
    diplomes.value = reponseDiplomes.data ?? reponseDiplomes.diplomes ?? []
  } catch (e) { /* liste secondaire : silencieux */ } finally { chargementOptions.value = false }
}

const totalMatieres = computed(() => enseignants.value.reduce((s, e) => s + (e.nb_matieres ?? 0), 0))
const avecCompte = computed(() => enseignants.value.filter(e => e.a_compte).length)

async function charger () {
  chargement.value = true
  try {
    const reponse = await api.get('/enseignants')
    enseignants.value = reponse.data ?? []
  } catch (e) { toastErreur(e.message) } finally { chargement.value = false }
}

function ouvrirNouveau () {
  Object.assign(nouveau, { nom: '', prenoms: '', sexe: 'M', date_naissance: '', telephone: '', email: '', diplome: '', matiere_id: '' })
  forme.value = 'creation'
  formulaireOuvert.value = true
}

function ouvrirEdition (enseignant) {
  enseignantEnEdition.value = enseignant
  Object.assign(edition, {
    nom: enseignant.nom ?? '',
    prenoms: enseignant.prenoms ?? '',
    sexe: enseignant.sexe ?? 'M',
    date_naissance: enseignant.date_naissance ? String(enseignant.date_naissance).slice(0, 10) : '',
    telephone: enseignant.telephone ?? '',
    email: enseignant.email ?? '',
    diplome: enseignant.diplome ?? '',
    matiere_id: String(enseignant.matiere_id ?? ''),
  })
  forme.value = 'edition'
  editionOuvert.value = true
}

function payload (donnees) {
  const corps = {
    nom: donnees.nom,
    prenoms: donnees.prenoms,
    sexe: donnees.sexe,
    diplome: donnees.diplome || null,
    matiere_id: donnees.matiere_id,
  }
  if (donnees.date_naissance) corps.date_naissance = donnees.date_naissance
  if (donnees.telephone) corps.telephone = donnees.telephone
  if (donnees.email) corps.email = donnees.email
  return corps
}

async function creer () {
  enCours.value = true
  try {
    await api.post('/enseignants', payload(nouveau))
    toastSucces('Enseignant créé avec son compte de connexion.')
    formulaireOuvert.value = false
    await charger()
  } catch (e) { toastErreur(e.message) } finally { enCours.value = false }
}

async function editer () {
  enCours.value = true
  try {
    await api.put(`/enseignants/${enseignantEnEdition.value.id}`, payload(edition))
    toastSucces('Enseignant mis à jour.')
    editionOuvert.value = false
    await charger()
  } catch (e) { toastErreur(e.message) } finally { enCours.value = false }
}

const initiale = (nomComplet) => (nomComplet ?? 'A').charAt(0).toUpperCase()

onMounted(() => { chargerOptions(); charger() })
</script>

<template>
  <div class="space-y-6" v-if="estDirection">
    <!-- En-tête -->
    <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-5">
      <div>
        <div class="flex items-center gap-3">
          <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-emerald-500 to-teal-600 text-white flex items-center justify-center shadow-lg shadow-emerald-600/25">
            <UserCheck class="w-6 h-6" />
          </div>
          <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-slate-900 dark:text-white">Enseignants</h1>
            <p class="text-slate-500 dark:text-slate-400 mt-0.5 text-sm font-medium">Fiches, coordonnées et comptes de connexion de l'équipe pédagogique.</p>
          </div>
        </div>
      </div>
      <motion.button
        @click="ouvrirNouveau"
        :while-hover="{ scale: 1.03 }"
        :while-tap="{ scale: 0.97 }"
        class="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 hover:from-emerald-600 hover:to-teal-700 text-white px-5 py-2.5 text-sm font-bold shadow-lg shadow-emerald-600/30 transition-all"
      >
        <Plus class="w-4 h-4" /> Nouvel enseignant
      </motion.button>
    </div>

    <!-- Micro KPI -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
      <div class="glass rounded-3xl p-5 flex items-center gap-4 border border-white/40 dark:border-slate-800">
        <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-emerald-500 to-teal-600 text-white flex items-center justify-center shadow-lg shadow-emerald-600/25">
          <GraduationCap class="w-5 h-5" />
        </div>
        <div>
          <div class="text-[10px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500">Enseignants</div>
          <div class="text-2xl font-black text-slate-900 dark:text-white tabular-nums">{{ enseignants.length }}</div>
        </div>
      </div>
      <div class="glass rounded-3xl p-5 flex items-center gap-4 border border-white/40 dark:border-slate-800">
        <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-blue-500 to-indigo-600 text-white flex items-center justify-center shadow-lg shadow-blue-600/25">
          <ShieldCheck class="w-5 h-5" />
        </div>
        <div>
          <div class="text-[10px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500">Avec compte</div>
          <div class="text-2xl font-black text-slate-900 dark:text-white tabular-nums">{{ avecCompte }}</div>
        </div>
      </div>
      <div class="glass rounded-3xl p-5 flex items-center gap-4 border border-white/40 dark:border-slate-800">
        <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-amber-500 to-orange-600 text-white flex items-center justify-center shadow-lg shadow-amber-600/25">
          <BookOpen class="w-5 h-5" />
        </div>
        <div>
          <div class="text-[10px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500">Matières assignées</div>
          <div class="text-2xl font-black text-slate-900 dark:text-white tabular-nums">{{ totalMatieres }}</div>
        </div>
      </div>
    </div>

    <!-- Liste -->
    <div class="glass rounded-3xl border border-white/40 dark:border-slate-800 overflow-hidden">
      <div v-if="chargement" class="p-10 flex items-center justify-center gap-3 text-slate-500 dark:text-slate-400 text-sm font-medium">
        <Loader2 class="w-5 h-5 animate-spin" /> Chargement des enseignants…
      </div>

      <div v-else-if="enseignants.length === 0" class="p-14 text-center">
        <div class="w-14 h-14 rounded-2xl bg-gradient-to-br from-slate-100 to-slate-200 dark:from-slate-800 dark:to-slate-700 flex items-center justify-center mx-auto mb-4">
          <UserCheck class="w-7 h-7 text-slate-400 dark:text-slate-500" />
        </div>
        <p class="text-slate-600 dark:text-slate-300 font-bold">Aucun enseignant pour le moment.</p>
        <p class="text-sm text-slate-400 dark:text-slate-500 mt-1">Créez le premier enseignant pour ouvrir son compte de connexion.</p>
      </div>

      <div v-else class="overflow-x-auto no-scrollbar">
        <table class="w-full text-sm text-left">
          <thead class="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-100 dark:border-slate-800 font-bold text-slate-500 dark:text-slate-400 text-xs uppercase tracking-wider">
            <tr>
              <th class="px-5 py-3.5">Enseignant</th>
              <th class="px-5 py-3.5"><span class="inline-flex items-center gap-1"><Phone class="w-3.5 h-3.5" /> Téléphone</span></th>
              <th class="px-5 py-3.5"><span class="inline-flex items-center gap-1"><Mail class="w-3.5 h-3.5" /> Email du compte</span></th>
              <th class="px-5 py-3.5"><span class="inline-flex items-center gap-1"><BookOpen class="w-3.5 h-3.5" /> Classes enseignées</span></th>
              <th class="px-5 py-3.5">Diplôme</th>
              <th class="px-5 py-3.5"><span class="inline-flex items-center gap-1"><BookOpen class="w-3.5 h-3.5" /> Matière standard</span></th>
              <th class="px-5 py-3.5 text-center">Matières</th>
              <th class="px-5 py-3.5 text-right">Actions</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-50 dark:divide-slate-800/60 bg-white dark:bg-slate-900">
            <motion.tr
              v-for="(ens, i) in enseignants"
              :key="ens.id"
              :initial="{ opacity: 0, y: 10 }"
              :animate="{ opacity: 1, y: 0, transition: { delay: i * 0.03 } }"
              class="hover:bg-emerald-50/40 dark:hover:bg-emerald-500/5 transition-colors"
            >
              <td class="px-5 py-3.5">
                <div class="flex items-center gap-3">
                  <div class="w-9 h-9 rounded-xl bg-gradient-to-br from-emerald-500 to-teal-600 text-white flex items-center justify-center font-black text-sm shadow-md shadow-emerald-600/25 shrink-0">
                    {{ initiale(ens.nom_complet) }}
                  </div>
                  <div class="min-w-0">
                    <div class="font-bold text-slate-900 dark:text-slate-200 truncate">{{ ens.nom_complet }}</div>
                    <div class="text-[11px] font-bold text-slate-400 dark:text-slate-500 flex items-center gap-1.5 mt-0.5">
                      <span class="inline-flex px-1.5 py-0.5 rounded-md bg-slate-100 dark:bg-slate-800">{{ ens.matricule }}</span>
                      <span class="inline-flex px-1.5 py-0.5 rounded-md bg-blue-50 dark:bg-blue-500/10 text-blue-600 dark:text-blue-400">{{ ens.sexe }}</span>
                    </div>
                  </div>
                </div>
              </td>
              <td class="px-5 py-3.5 font-semibold text-slate-600 dark:text-slate-300 whitespace-nowrap">{{ ens.telephone ?? '—' }}</td>
              <td class="px-5 py-3.5">
                <div class="flex items-center gap-2 min-w-0">
                  <span class="text-slate-600 dark:text-slate-300 truncate">{{ ens.compte_email ?? ens.email ?? '—' }}</span>
                  <span v-if="ens.a_compte" class="shrink-0 inline-flex items-center gap-0.5 text-[10px] font-black text-emerald-600 dark:text-emerald-400 px-1.5 py-0.5 rounded-full bg-emerald-100 dark:bg-emerald-500/10">
                    <ShieldCheck class="w-3 h-3" /> compte
                  </span>
                  <span v-if="ens.email_modifie_le" class="shrink-0 inline-flex items-center gap-0.5 text-[10px] font-black text-amber-600 dark:text-amber-400 px-1.5 py-0.5 rounded-full bg-amber-100 dark:bg-amber-500/10" :title="'Modifié par l’enseignant le ' + ens.email_modifie_le">
                    <Pencil class="w-3 h-3" /> modifié
                  </span>
                </div>
              </td>
              <td class="px-5 py-3.5">
                <div v-if="ens.classes_enseignees?.length" class="flex flex-wrap gap-1 max-w-44">
                  <span
                    v-for="cl in ens.classes_enseignees"
                    :key="cl.id"
                    class="text-[10px] font-black px-1.5 py-0.5 rounded-md bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300"
                    :class="cl.principale ? 'bg-amber-100 dark:bg-amber-500/15 text-amber-700 dark:text-amber-400' : ''"
                    :title="cl.principale ? 'Professeur principal' : ''"
                  >{{ cl.nom }}</span>
                </div>
                <span v-else class="text-slate-400 dark:text-slate-500 text-xs">—</span>
              </td>
              <td class="px-5 py-3.5 text-slate-500 dark:text-slate-400">{{ ens.diplome ?? '—' }}</td>
              <td class="px-5 py-3.5">
                <span v-if="ens.matiere_nom"
                  class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-violet-100 dark:bg-violet-500/20 text-violet-700 dark:text-violet-400 text-xs font-black">
                  <BookOpen class="w-3 h-3" /> {{ ens.matiere_nom }}
                </span>
                <span v-else class="text-slate-400 dark:text-slate-500 text-xs">{{ 'ND' }}</span>
              </td>
              <td class="px-5 py-3.5 text-center">
                <span class="inline-flex text-xs font-black bg-blue-100 dark:bg-blue-500/20 text-blue-700 dark:text-blue-400 px-2 py-0.5 rounded-lg">{{ ens.nb_matieres ?? 0 }}</span>
              </td>
              <td class="px-5 py-3.5 text-right">
                <motion.button
                  @click="ouvrirEdition(ens)"
                  :while-tap="{ scale: 0.95 }"
                  class="inline-flex items-center gap-1.5 text-xs font-black text-blue-600 dark:text-blue-400 hover:text-blue-800 dark:hover:text-blue-300 px-3 py-1.5 rounded-lg hover:bg-blue-50 dark:hover:bg-blue-500/10 transition-colors"
                >
                  <Pencil class="w-3.5 h-3.5" /> Modifier
                </motion.button>
              </td>
            </motion.tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Modale Création -->
    <UiModal :ouvert="formulaireOuvert" @fermer="formulaireOuvert = false" titre="Nouvel enseignant" sous-titre="Le compte de connexion est créé automatiquement">
      <form class="grid grid-cols-1 sm:grid-cols-2 gap-4" @submit.prevent="creer">
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Nom</label>
          <input v-model="nouveau.nom" required
            class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all placeholder-slate-400 dark:placeholder-slate-500">
        </div>
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Prénoms</label>
          <input v-model="nouveau.prenoms" required
            class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all placeholder-slate-400 dark:placeholder-slate-500">
        </div>
        <div class="grid grid-cols-2 gap-3 sm:col-span-2">
          <div class="space-y-1.5">
            <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Sexe</label>
            <select v-model="nouveau.sexe"
              class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none transition-all">
              <option value="M">Masculin</option>
              <option value="F">Féminin</option>
            </select>
          </div>
          <div class="space-y-1.5">
            <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Date de naissance</label>
            <input v-model="nouveau.date_naissance" type="date"
              class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none transition-all">
          </div>
        </div>
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Numéro de téléphone</label>
          <input v-model="nouveau.telephone" placeholder="+229 …"
            class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all placeholder-slate-400 dark:placeholder-slate-500">
        </div>
        <div class="space-y-1.5 sm:col-span-2 grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div class="space-y-1.5">
            <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Matière standard *</label>
            <select v-model="nouveau.matiere_id" required
              class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all">
              <option value="" disabled>Choisir une matière…</option>
              <option v-for="m in matieres" :key="m.id" :value="String(m.id)">{{ m.nom ?? m.libelle }}</option>
            </select>
          </div>
          <div class="space-y-1.5">
            <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Diplôme</label>
            <select v-model="nouveau.diplome"
              class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all">
              <option value="">— Non renseigné —</option>
              <option v-for="d in diplomes" :key="d" :value="d">{{ d }}</option>
            </select>
          </div>
        </div>
        <div class="sm:col-span-2 space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Email du compte (optionnel)</label>
          <input v-model="nouveau.email" type="email" placeholder="laissé vide → prenom.nom@collyc.bj"
            class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all placeholder-slate-400 dark:placeholder-slate-500">
        </div>
        <div class="sm:col-span-2 p-3 rounded-xl bg-emerald-50 dark:bg-emerald-500/10 border border-emerald-100 dark:border-emerald-500/20 text-xs text-emerald-700 dark:text-emerald-400 font-semibold">
          Un compte sera créé automatiquement avec ce login et le mot de passe <code class="font-black">password</code> — l'enseignant le changera à sa première connexion.
        </div>
        <div class="sm:col-span-2 flex flex-col-reverse sm:flex-row items-center justify-end gap-3 pt-4 border-t border-slate-100 dark:border-slate-800 mt-2">
          <button type="button" @click="formulaireOuvert = false"
            class="w-full sm:w-auto px-5 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white transition-colors">Annuler</button>
          <motion.button :disabled="enCours" type="submit" :while-tap="{ scale: 0.98 }"
            class="w-full sm:w-auto rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 text-white px-7 py-2.5 text-sm font-bold disabled:opacity-60 shadow-lg shadow-emerald-600/25 transition-all">
            <Loader2 v-if="enCours" class="w-4 h-4 inline animate-spin mr-1.5" />
            {{ enCours ? 'Création…' : 'Créer l\'enseignant' }}
          </motion.button>
        </div>
      </form>
    </UiModal>

    <!-- Modale Édition -->
    <UiModal v-if="enseignantEnEdition" :ouvert="editionOuvert" @fermer="editionOuvert = false" titre="Modifier l'enseignant" sous-titre="Les coordonnées du compte de connexion sont synchronisées">
      <form class="grid grid-cols-1 sm:grid-cols-2 gap-4" @submit.prevent="editer">
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Nom</label>
          <input v-model="edition.nom" required
            class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all placeholder-slate-400 dark:placeholder-slate-500">
        </div>
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Prénoms</label>
          <input v-model="edition.prenoms" required
            class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all placeholder-slate-400 dark:placeholder-slate-500">
        </div>
        <div class="grid grid-cols-2 gap-3 sm:col-span-2">
          <div class="space-y-1.5">
            <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Sexe</label>
            <select v-model="edition.sexe"
              class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none transition-all">
              <option value="M">Masculin</option>
              <option value="F">Féminin</option>
            </select>
          </div>
          <div class="space-y-1.5">
            <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Date de naissance</label>
            <input v-model="edition.date_naissance" type="date"
              class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none transition-all">
          </div>
        </div>
        <div class="space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Numéro de téléphone</label>
          <input v-model="edition.telephone" placeholder="+229 …"
            class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all placeholder-slate-400 dark:placeholder-slate-500">
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 sm:col-span-2">
          <div class="space-y-1.5">
            <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Matière standard *</label>
            <select v-model="edition.matiere_id" required
              class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none transition-all">
              <option value="" disabled>Choisir une matière…</option>
              <option v-for="m in matieres" :key="m.id" :value="String(m.id)">{{ m.nom }}</option>
            </select>
          </div>
          <div class="space-y-1.5">
            <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Diplôme</label>
            <select v-model="edition.diplome"
              class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white outline-none transition-all">
              <option value="">— Non renseigné —</option>
              <option v-for="d in diplomes" :key="d" :value="d">{{ d }}</option>
            </select>
          </div>
        </div>
        <div class="sm:col-span-2 space-y-1.5">
          <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Email du compte</label>
          <input v-model="edition.email" type="email" required
            class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none transition-all placeholder-slate-400 dark:placeholder-slate-500">
          <p class="text-[11px] font-semibold text-slate-400 dark:text-slate-500">C'est l'identifiant de connexion de l'enseignant (affiché sur son espace prof).</p>
        </div>
        <div class="sm:col-span-2 flex flex-col-reverse sm:flex-row items-center justify-end gap-3 pt-4 border-t border-slate-100 dark:border-slate-800 mt-2">
          <button type="button" @click="editionOuvert = false"
            class="w-full sm:w-auto px-5 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white transition-colors">Annuler</button>
          <motion.button :disabled="enCours" type="submit" :while-tap="{ scale: 0.98 }"
            class="w-full sm:w-auto rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 text-white px-7 py-2.5 text-sm font-bold disabled:opacity-60 shadow-lg shadow-emerald-600/25 transition-all">
            <Loader2 v-if="enCours" class="w-4 h-4 inline animate-spin mr-1.5" />
            {{ enCours ? 'Enregistrement…' : 'Enregistrer' }}
          </motion.button>
        </div>
      </form>
    </UiModal>
  </div>

  <div v-else class="space-y-6">
    <div class="rounded-3xl border border-dashed border-slate-300 dark:border-slate-700 bg-white/50 dark:bg-slate-900/50 p-16 text-center">
      <div class="w-14 h-14 rounded-2xl bg-gradient-to-br from-slate-100 to-slate-200 dark:from-slate-800 dark:to-slate-700 flex items-center justify-center mx-auto mb-4">
        <UserCheck class="w-7 h-7 text-slate-400 dark:text-slate-500" />
      </div>
      <p class="text-slate-600 dark:text-slate-300 font-bold">Réservé à la direction.</p>
    </div>
  </div>
</template>