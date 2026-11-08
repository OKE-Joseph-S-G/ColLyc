<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { api } from '../services/api.js'
import { useAuth } from '../stores/auth.js'
import { toastSucces, toastErreur } from '../stores/toasts.js'
import UiModal from '../components/ui/UiModal.vue'
import { RefreshCw, Loader2, UserCog, KeyRound, ShieldCheck, ShieldOff, Plus, AlertTriangle, Pencil } from '@lucide/vue'

const { state } = useAuth()
const monId = computed(() => state.user?.id ?? null)

const comptes = ref([])
const chargement = ref(true)
const erreur = ref('')

const creationOuvert = ref(false)
const enCours = ref(false)
const formulaire = reactive({ name: '', email: '', password: '', role: 'censeur' })
const erreurForm = ref('')

const rolesDisponibles = [
  { valeur: 'censeur', libelle: 'Censeur / Surveillant général', description: 'Valide les notes et suit la discipline.' },
  { valeur: 'comptable', libelle: 'Comptable', description: 'Encaisse les frais, relance les impayés et tient la caisse.' },
]

const libelleRole = computed(() => formulaire.role === 'comptable' ? 'comptable' : 'censeur')

const reinitOuvert = ref(false)
const compteReinit = ref(null)
const motDePasseProvisoire = ref('')

async function charger () {
  chargement.value = true
  erreur.value = ''
  try {
    const rep = await api.get('/comptes-ecole')
    comptes.value = rep.data ?? []
  } catch (e) {
    erreur.value = e.message
  } finally {
    chargement.value = false
  }
}

function ouvrirCreation () {
  Object.assign(formulaire, { name: '', email: '', password: '', role: 'censeur' })
  erreurForm.value = ''
  creationOuvert.value = true
}

async function creer () {
  enCours.value = true
  erreurForm.value = ''
  try {
    await api.post('/comptes-ecole', { ...formulaire })
    creationOuvert.value = false
    toastSucces(`Compte ${libelleRole.value} créé. Le mot de passe provisoire doit être communiqué en main propre.`)
    await charger()
  } catch (e) {
    erreurForm.value = e.message
  } finally {
    enCours.value = false
  }
}

function ouvrirReinitialisation (compte) {
  compteReinit.value = compte
  motDePasseProvisoire.value = ''
  erreurForm.value = ''
  reinitOuvert.value = true
}

async function reinitialiser () {
  enCours.value = true
  erreurForm.value = ''
  try {
    await api.post(`/comptes-ecole/${compteReinit.value.id}/mot-de-passe`, { password: motDePasseProvisoire.value })
    reinitOuvert.value = false
    toastSucces('Mot de passe provisoire émis. L\'intéressé devra le changer à la prochaine connexion.')
    await charger()
  } catch (e) {
    erreurForm.value = e.message
  } finally {
    enCours.value = false
  }
}

async function basculer (compte) {
  erreur.value = ''
  try {
    await api.patch(`/comptes-ecole/${compte.id}`)
    toastSucces(compte.desactive_le ? 'Compte réactivé.' : 'Compte désactivé.')
    await charger()
  } catch (e) {
    erreur.value = e.message
  }
}

onMounted(charger)
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
      <div>
        <h1 class="text-2xl font-black tracking-tight text-slate-900 dark:text-white flex items-center gap-2">
          <UserCog class="w-6 h-6 text-slate-400" /> Comptes de l'école
        </h1>
        <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">
          Les comptes d'administration du collège : le censeur, qui valide les notes et suit la
          discipline, et le comptable, qui encaisse les frais et tient la caisse. Ces comptes
          naissent ici, jamais par le support.
        </p>
      </div>
      <div class="flex items-center gap-2">
        <button class="inline-flex items-center gap-2 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-4 py-2.5 text-sm font-bold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors disabled:opacity-60" :disabled="chargement" @click="charger">
          <RefreshCw class="w-4 h-4" :class="chargement && 'animate-spin'" /> Rafraîchir
        </button>
        <button class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white transition-colors" @click="ouvrirCreation">
          <Plus class="w-4 h-4" /> Nouveau compte
        </button>
      </div>
    </div>

    <div v-if="erreur" class="flex items-center gap-3 rounded-2xl border border-red-200 dark:border-red-500/30 bg-red-50 dark:bg-red-500/10 px-4 py-3">
      <AlertTriangle class="w-5 h-5 text-red-600 dark:text-red-400 shrink-0" />
      <p class="text-sm font-bold text-red-800 dark:text-red-300">{{ erreur }}</p>
    </div>

    <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 overflow-hidden">
      <div v-if="chargement" class="flex items-center justify-center gap-3 py-16 text-slate-400">
        <Loader2 class="w-5 h-5 animate-spin" /><span class="text-sm font-bold">Chargement…</span>
      </div>
      <div v-else-if="comptes.length === 0" class="py-16 text-center text-sm text-slate-400">Aucun compte d'administration.</div>
      <div v-else class="divide-y divide-slate-100 dark:divide-slate-800">
        <div v-for="c in comptes" :key="c.id" class="flex flex-wrap items-center justify-between gap-4 px-5 py-4">
          <div class="flex items-center gap-3 min-w-0">
            <span class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0" :class="c.desactive_le ? 'bg-slate-100 dark:bg-slate-800 text-slate-400' : 'bg-emerald-100 dark:bg-emerald-500/10 text-emerald-600 dark:text-emerald-400'">
              <component :is="c.desactive_le ? ShieldOff : ShieldCheck" class="w-5 h-5" />
            </span>
            <div class="min-w-0">
              <div class="font-bold text-slate-800 dark:text-slate-200 truncate">
                {{ c.nom }}
                <span v-if="c.id === monId" class="ml-2 text-[11px] font-bold uppercase tracking-wider text-slate-400">Vous</span>
              </div>
              <div class="text-xs text-slate-400 truncate">{{ c.email }} · {{ c.role_libelle }} · créé le {{ c.cree_le }}</div>
              <span v-if="c.email_modifie_le" class="inline-flex items-center gap-1 mt-1 text-[11px] font-bold text-amber-500" :title="'Email modifié par le compte le ' + c.email_modifie_le">
                <Pencil class="w-3 h-3" /> Email modifié le {{ c.email_modifie_le }}
              </span>
            </div>
          </div>
          <div class="flex items-center gap-3 shrink-0">
            <span v-if="c.doit_changer_mot_de_passe" class="text-[11px] font-bold uppercase tracking-wider text-amber-500">Mot de passe à changer</span>
            <span class="text-[11px] font-bold uppercase tracking-wider" :class="c.desactive_le ? 'text-red-500' : 'text-emerald-500'">
              {{ c.desactive_le ? 'Désactivé' : 'Actif' }}
            </span>
            <button class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 dark:border-slate-700 px-3 py-1.5 text-xs font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors" @click="ouvrirReinitialisation(c)">
              <KeyRound class="w-3.5 h-3.5" /> Mot de passe
            </button>
            <button
              class="rounded-lg border px-3 py-1.5 text-xs font-bold transition-colors disabled:opacity-40 disabled:cursor-not-allowed"
              :class="c.desactive_le ? 'border-emerald-200 text-emerald-600 hover:bg-emerald-50 dark:hover:bg-emerald-500/10' : 'border-red-200 text-red-600 hover:bg-red-50 dark:hover:bg-red-500/10'"
              :disabled="c.id === monId"
              :title="c.id === monId ? 'Vous ne pouvez pas désactiver votre propre compte.' : ''"
              @click="basculer(c)"
            >
              {{ c.desactive_le ? 'Réactiver' : 'Désactiver' }}
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Création d'un compte censeur ou comptable -->
    <UiModal :ouvert="creationOuvert" @fermer="!enCours && (creationOuvert = false)" titre="Nouveau compte d'administration" sous-titre="Choisissez le poste : censeur ou comptable. La direction reste unique.">
      <form class="space-y-4" @submit.prevent="creer">
        <div v-if="erreurForm" class="rounded-xl border border-red-200 dark:border-red-500/30 bg-red-50 dark:bg-red-500/10 px-3 py-2">
          <p class="text-xs font-bold text-red-700 dark:text-red-300">{{ erreurForm }}</p>
        </div>
        <div class="grid gap-2 sm:grid-cols-2">
          <button
            v-for="r in rolesDisponibles"
            :key="r.valeur"
            type="button"
            class="rounded-xl border px-3 py-3 text-left transition-colors"
            :class="formulaire.role === r.valeur
              ? 'border-emerald-500 bg-emerald-50 dark:bg-emerald-500/10'
              : 'border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800'"
            @click="formulaire.role = r.valeur"
          >
            <span class="block text-sm font-bold text-slate-800 dark:text-slate-100">{{ r.libelle }}</span>
            <span class="block text-[11px] leading-relaxed text-slate-500 dark:text-slate-400 mt-0.5">{{ r.description }}</span>
          </button>
        </div>
        <label class="block">
          <span class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Nom complet</span>
          <input v-model="formulaire.name" type="text" required class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40" />
        </label>
        <label class="block">
          <span class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Adresse e-mail</span>
          <input v-model="formulaire.email" type="email" required class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40" />
        </label>
        <label class="block">
          <span class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Mot de passe provisoire</span>
          <input v-model="formulaire.password" type="text" required minlength="8" class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40" />
          <span class="mt-1 block text-[11px] text-slate-400">8 caractères minimum. Le {{ libelleRole }} devra le changer à la première connexion.</span>
        </label>
      </form>
      <template #pied>
        <button class="rounded-xl px-4 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800" :disabled="enCours" @click="creationOuvert = false">Annuler</button>
        <button class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white disabled:opacity-60" :disabled="enCours" @click="creer">
          <Loader2 v-if="enCours" class="w-4 h-4 animate-spin" /><Plus v-else class="w-4 h-4" /> Créer le compte
        </button>
      </template>
    </UiModal>

    <!-- Réinitialisation du mot de passe -->
    <UiModal :ouvert="reinitOuvert" @fermer="!enCours && (reinitOuvert = false)" titre="Nouveau mot de passe provisoire" :sous-titre="compteReinit?.nom ?? ''">
      <form class="space-y-4" @submit.prevent="reinitialiser">
        <div v-if="erreurForm" class="rounded-xl border border-red-200 dark:border-red-500/30 bg-red-50 dark:bg-red-500/10 px-3 py-2">
          <p class="text-xs font-bold text-red-700 dark:text-red-300">{{ erreurForm }}</p>
        </div>
        <p class="text-sm text-slate-500 dark:text-slate-400">
          L'ancien mot de passe devient immédiatement invalide. Communiquez le nouveau en dehors du
          système : l'intéressé devra le remplacer dès sa prochaine connexion.
        </p>
        <label class="block">
          <span class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Mot de passe provisoire</span>
          <input v-model="motDePasseProvisoire" type="text" required minlength="8" class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-emerald-500/40" />
        </label>
      </form>
      <template #pied>
        <button class="rounded-xl px-4 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800" :disabled="enCours" @click="reinitOuvert = false">Annuler</button>
        <button class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white disabled:opacity-60" :disabled="enCours" @click="reinitialiser">
          <Loader2 v-if="enCours" class="w-4 h-4 animate-spin" /><KeyRound v-else class="w-4 h-4" /> Émettre
        </button>
      </template>
    </UiModal>
  </div>
</template>
