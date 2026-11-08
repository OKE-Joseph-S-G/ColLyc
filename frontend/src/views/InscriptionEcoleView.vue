<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '../services/api.js'
import { useAuth } from '../stores/auth.js'
import { Building, MapPin, Phone, User, Mail, Lock, Loader2, ArrowRight } from '@lucide/vue'

const router = useRouter()
const { accueil, state } = useAuth()

const form = ref({
  nom: '',
  type: 'COLLEGE_PUBLIC',
  ville: '',
  adresse: '',
  telephone: '',
  directeur_nom: '',
  directeur_email: '',
  directeur_telephone: '',
  password: '',
  password_confirmation: '',
})

const erreur = ref('')
const chargement = ref(false)
const resultat = ref(null)

const typesEtablissement = [
  { value: 'COLLEGE_PUBLIC', label: 'Collège public' },
  { value: 'COLLEGE_PRIVE', label: 'Collège privé' },
  { value: 'LYCEE', label: 'Lycée', disabled: true, info: 'En cours de réalisation' },
]

const niveauLyceeSelectionne = ref(false)

async function soumettre () {
  erreur.value = ''
  resultat.value = null

  if (form.value.type === 'LYCEE') {
    erreur.value = "Le Lycée n'est pas encore disponible. Il sera disponible prochainement."
    return
  }

  chargement.value = true
  try {
    const donneeEnvoyees = { ...form.value }
    if (form.value.type === 'COLLEGE_PUBLIC') {
      donneeEnvoyees.type = 'public'
    } else if (form.value.type === 'COLLEGE_PRIVE') {
      donneeEnvoyees.type = 'prive'
    }
    const reponse = await api.post('/inscription-ecole', donneeEnvoyees)
    localStorage.setItem('collyc_token', reponse.token)
    localStorage.setItem('collyc_user', JSON.stringify(reponse.user))
    state.user = reponse.user
    resultat.value = reponse
    setTimeout(() => router.push(accueil()), 1200)
  } catch (e) {
    erreur.value = e.message
  } finally {
    chargement.value = false
  }
}
</script>

<template>
  <div class="min-h-screen relative flex items-center justify-center font-sans text-slate-800 p-4 lg:p-8">
    <RouterLink
      to="/"
      class="absolute left-4 top-4 z-20 inline-flex items-center gap-2 rounded-xl border border-white/20 bg-emerald-950/40 px-3.5 py-2 text-xs font-bold text-white backdrop-blur transition-colors hover:bg-emerald-950/60 sm:left-8 sm:top-8"
    >
      <ArrowRight class="w-3.5 h-3.5 rotate-180" />
      Accueil
    </RouterLink>

    <div class="absolute inset-0 bg-[url('/bg-ecoliers.jpg')] bg-cover bg-center"></div>
    <div class="absolute inset-0 bg-emerald-950/40 mix-blend-multiply"></div>
    <div class="absolute inset-0 bg-gradient-to-t from-emerald-950/80 via-emerald-900/40 to-transparent"></div>

    <div class="relative w-full max-w-2xl bg-white/10 backdrop-blur-md rounded-[2rem] shadow-[0_8px_32px_0_rgba(0,0,0,0.3)] border border-white/20 p-8 sm:p-10 animate-in fade-in slide-in-from-bottom-8 duration-700 text-white">
      <div class="text-center mb-8">
        <h1 class="text-3xl font-black text-white mb-2 tracking-tight drop-shadow-md">Inscrire votre école</h1>
        <p class="text-emerald-50/80 font-medium text-sm drop-shadow">
          Lancez votre essai ColLyc en quelques instants. Votre année scolaire est préconfigurée suivant l'arrêté national.
        </p>
      </div>

      <div v-if="resultat" class="mb-6 space-y-3 rounded-2xl bg-emerald-500/20 border border-emerald-400/40 p-6 text-center">
        <h2 class="text-lg font-bold">Inscription réussie !</h2>
        <p class="text-sm">{{ resultat.message }}</p>
        <p class="text-sm">Code établissement : <span class="font-bold">{{ resultat.etablissement.code }}</span></p>
        <p class="text-sm">Année scolaire : {{ resultat.etablissement.annee_scolaire }}</p>
        <p class="text-xs text-white/80">Redirection vers votre tableau de bord...</p>
      </div>

      <form v-else class="space-y-8" @submit.prevent="soumettre">
        <section class="space-y-5">
          <h2 class="text-lg font-bold flex items-center gap-2">
            <Building class="w-5 h-5" />
            Informations de l'établissement
          </h2>

          <div class="space-y-1.5">
            <label class="block text-sm font-bold drop-shadow-sm">Nom de l'établissement</label>
            <div class="relative group">
              <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none text-white/60 group-focus-within:text-white transition-colors">
                <Building class="w-5 h-5" />
              </div>
              <input v-model="form.nom" required maxlength="255" class="block w-full pl-12 pr-4 py-3.5 bg-white/10 border border-white/20 rounded-xl text-white placeholder-white/50 focus:outline-none focus:ring-2 focus:ring-emerald-400/50 focus:border-emerald-400 focus:bg-white/20 transition-all shadow-sm backdrop-blur-sm" placeholder="Collège LAMARTINE" />
            </div>
          </div>

          <div class="grid sm:grid-cols-2 gap-4">
            <div class="space-y-1.5">
              <label class="block text-sm font-bold drop-shadow-sm">Type d'établissement</label>
            <select
              v-model="form.type"
              required
              @change="niveauLyceeSelectionne = form.type === 'LYCEE'"
              class="block w-full px-4 py-3.5 bg-white/10 border border-white/20 rounded-xl text-white focus:outline-none focus:ring-2 focus:ring-emerald-400/50 focus:border-emerald-400 focus:bg-white/20 transition-all shadow-sm backdrop-blur-sm"
            >
              <option
                v-for="t in typesEtablissement"
                :key="t.value"
                :value="t.value"
                :disabled="t.disabled"
                class="bg-slate-900 text-white"
              >
                {{ t.label }}
                <span v-if="t.disabled"> — {{ t.info }}</span>
              </option>
            </select>
            <p v-if="niveauLyceeSelectionne" class="text-xs text-amber-200 mt-2">
              En cours de réalisation — l'inscription des lycées n'est pas encore disponible pour cette version.
            </p>
            </div>

            <div class="space-y-1.5">
              <label class="block text-sm font-bold drop-shadow-sm">Ville</label>
              <div class="relative group">
                <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none text-white/60 group-focus-within:text-white transition-colors">
                  <MapPin class="w-5 h-5" />
                </div>
                <input v-model="form.ville" maxlength="255" class="block w-full pl-12 pr-4 py-3.5 bg-white/10 border border-white/20 rounded-xl text-white placeholder-white/50 focus:outline-none focus:ring-2 focus:ring-emerald-400/50 focus:border-emerald-400 focus:bg-white/20 transition-all shadow-sm backdrop-blur-sm" placeholder="Cotonou" />
              </div>
            </div>
          </div>

          <div class="space-y-1.5">
            <label class="block text-sm font-bold drop-shadow-sm">Adresse</label>
            <input v-model="form.adresse" maxlength="255" class="block w-full px-4 py-3.5 bg-white/10 border border-white/20 rounded-xl text-white placeholder-white/50 focus:outline-none focus:ring-2 focus:ring-emerald-400/50 focus:border-emerald-400 focus:bg-white/20 transition-all shadow-sm backdrop-blur-sm" placeholder="Rue, quartier, BP..." />
          </div>

          <div class="space-y-1.5">
            <label class="block text-sm font-bold drop-shadow-sm">Téléphone de l'établissement (facultatif)</label>
            <div class="relative group">
              <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none text-white/60 group-focus-within:text-white transition-colors">
                <Phone class="w-5 h-5" />
              </div>
              <input v-model="form.telephone" maxlength="30" class="block w-full pl-12 pr-4 py-3.5 bg-white/10 border border-white/20 rounded-xl text-white placeholder-white/50 focus:outline-none focus:ring-2 focus:ring-emerald-400/50 focus:border-emerald-400 focus:bg-white/20 transition-all shadow-sm backdrop-blur-sm" placeholder="+229 XX XX XX XX" />
            </div>
          </div>
        </section>

        <section class="space-y-5">
          <h2 class="text-lg font-bold flex items-center gap-2">
            <User class="w-5 h-5" />
            Directeur / Responsable
          </h2>

          <div class="space-y-1.5">
            <label class="block text-sm font-bold drop-shadow-sm">Nom complet du directeur</label>
            <div class="relative group">
              <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none text-white/60 group-focus-within:text-white transition-colors">
                <User class="w-5 h-5" />
              </div>
              <input v-model="form.directeur_nom" required maxlength="255" class="block w-full pl-12 pr-4 py-3.5 bg-white/10 border border-white/20 rounded-xl text-white placeholder-white/50 focus:outline-none focus:ring-2 focus:ring-emerald-400/50 focus:border-emerald-400 focus:bg-white/20 transition-all shadow-sm backdrop-blur-sm" placeholder="M. ADANDE Koffi" />
            </div>
          </div>

          <div class="grid sm:grid-cols-2 gap-4">
            <div class="space-y-1.5">
              <label class="block text-sm font-bold drop-shadow-sm">Email du directeur</label>
              <div class="relative group">
                <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none text-white/60 group-focus-within:text-white transition-colors">
                  <Mail class="w-5 h-5" />
                </div>
                <input v-model="form.directeur_email" type="email" required maxlength="255" class="block w-full pl-12 pr-4 py-3.5 bg-white/10 border border-white/20 rounded-xl text-white placeholder-white/50 focus:outline-none focus:ring-2 focus:ring-emerald-400/50 focus:border-emerald-400 focus:bg-white/20 transition-all shadow-sm backdrop-blur-sm" placeholder="direction@etablissement.bj" />
              </div>
            </div>

            <div class="space-y-1.5">
              <label class="block text-sm font-bold drop-shadow-sm">Téléphone (facultatif)</label>
              <div class="relative group">
                <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none text-white/60 group-focus-within:text-white transition-colors">
                  <Phone class="w-5 h-5" />
                </div>
                <input v-model="form.directeur_telephone" maxlength="30" class="block w-full pl-12 pr-4 py-3.5 bg-white/10 border border-white/20 rounded-xl text-white placeholder-white/50 focus:outline-none focus:ring-2 focus:ring-emerald-400/50 focus:border-emerald-400 focus:bg-white/20 transition-all shadow-sm backdrop-blur-sm" placeholder="+229 XX XX XX XX" />
              </div>
            </div>
          </div>

          <div class="grid sm:grid-cols-2 gap-4">
            <div class="space-y-1.5">
              <label class="block text-sm font-bold drop-shadow-sm">Mot de passe</label>
              <div class="relative group">
                <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none text-white/60 group-focus-within:text-white transition-colors">
                  <Lock class="w-5 h-5" />
                </div>
                <input v-model="form.password" type="password" required minlength="8" class="block w-full pl-12 pr-4 py-3.5 bg-white/10 border border-white/20 rounded-xl text-white placeholder-white/50 focus:outline-none focus:ring-2 focus:ring-emerald-400/50 focus:border-emerald-400 focus:bg-white/20 transition-all shadow-sm backdrop-blur-sm" placeholder="8 caractères minimum" />
              </div>
            </div>

            <div class="space-y-1.5">
              <label class="block text-sm font-bold drop-shadow-sm">Confirmer le mot de passe</label>
              <div class="relative group">
                <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none text-white/60 group-focus-within:text-white transition-colors">
                  <Lock class="w-5 h-5" />
                </div>
                <input v-model="form.password_confirmation" type="password" required minlength="8" class="block w-full pl-12 pr-4 py-3.5 bg-white/10 border border-white/20 rounded-xl text-white placeholder-white/50 focus:outline-none focus:ring-2 focus:ring-emerald-400/50 focus:border-emerald-400 focus:bg-white/20 transition-all shadow-sm backdrop-blur-sm" placeholder="••••••••" />
              </div>
            </div>
          </div>
        </section>

        <div v-if="erreur" class="flex items-start gap-3 p-4 rounded-xl bg-red-500/20 backdrop-blur-sm border border-red-500/30 text-red-100 text-sm animate-in fade-in slide-in-from-top-2 shadow-sm">
          <div class="mt-0.5">⚠️</div>
          <div>{{ erreur }}</div>
        </div>

        <button type="submit" :disabled="chargement" class="mt-4 group relative w-full flex justify-center items-center gap-2 py-4 px-4 border border-emerald-400/50 text-base font-bold rounded-xl text-emerald-950 bg-emerald-400 hover:bg-emerald-300 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-emerald-400 focus:ring-offset-emerald-900 disabled:opacity-70 disabled:cursor-not-allowed transition-all duration-300 shadow-[0_0_15px_rgba(52,211,153,0.4)] hover:shadow-[0_0_25px_rgba(52,211,153,0.6)]">
          <Loader2 v-if="chargement" class="w-5 h-5 animate-spin" />
          <span v-else>Lancer mon essai gratuit</span>
          <ArrowRight v-if="!chargement" class="w-4 h-4 group-hover:translate-x-1 transition-transform" />
        </button>
      </form>

      <p class="mt-8 text-center text-sm text-white/80">
        Vous avez déjà un compte ?
        <RouterLink to="/login" class="font-bold text-emerald-300 hover:text-emerald-200 hover:underline transition-all">Connectez-vous</RouterLink>
      </p>
    </div>
  </div>
</template>
