<script setup>
import { computed, onMounted, ref } from 'vue'
import { api, apiUpload, ouvrirPdfUrl } from '../services/api.js'
import { toastSucces, toastErreur } from '../stores/toasts.js'
import {
  Building2, Hash, MapPin, Phone, Mail, Save, Loader2,
  ImagePlus, Landmark, FileBadge, AlignLeft, Stamp, Signature,
  CreditCard, FileDown,
} from '@lucide/vue'

const chargement = ref(true)
const enregistrement = ref(false)
const envoiImage = ref({ logo: false, cachet: false, signature: false })
const logoUrl = ref(null)
const cachetUrl = ref(null)
const signatureUrl = ref(null)
const champsImages = {}

// Reçus d'abonnement : la facturation vient de ColLyc, l'école garde la preuve.
const recusAbonnement = ref([])
const abonnement = ref(null)
const chargementRecus = ref(true)

const form = ref({
  nom: '',
  sigle: '',
  adresse: '',
  ville: '',
  telephone: '',
  email: '',
  rccm: '',
  ineps: '',
  entete: '',
})

// L'API renvoie `''` là où l'école n'a rien saisi : on aligne les champs du
// formulaire sur des chaînes, sinon un `null` rendrait les `<input>` "non
// contrôlés" et React/Vue perdrait la saisie.
function hydrater (data) {
  form.value = {
    nom: data.nom ?? '',
    sigle: data.sigle ?? '',
    adresse: data.adresse ?? '',
    ville: data.ville ?? '',
    telephone: data.telephone ?? '',
    email: data.email ?? '',
    rccm: data.rccm ?? '',
    ineps: data.ineps ?? '',
    entete: data.entete ?? '',
  }
  appliquerUrls(data)
}

// Les trois images de l'identité partagent la même lecture : une réponse
// d'upload renvoie la ressource entière, on y relit les trois d'un coup.
function appliquerUrls (data) {
  logoUrl.value = data.logo_url ?? null
  cachetUrl.value = data.cachet_url ?? null
  signatureUrl.value = data.signature_url ?? null
}

onMounted(async () => {
  try {
    const { data } = await api.get('/etablissement')
    hydrater(data)
  } catch (e) {
    toastErreur(e.message)
  } finally {
    chargement.value = false
  }
  chargerRecusAbonnement()
})

async function chargerRecusAbonnement () {
  try {
    const reponse = await api.get('/etablissement/paiements-abonnement')
    recusAbonnement.value = reponse.data ?? []
    abonnement.value = reponse.abonnement ?? null
  } catch (e) {
    toastErreur(e.message)
  } finally {
    chargementRecus.value = false
  }
}

async function telechargerRecuAbonnement (paiementId) {
  try {
    await ouvrirPdfUrl(`/etablissement/paiements-abonnement/${paiementId}/recu`)
  } catch (e) {
    toastErreur(e.message)
  }
}

// Les dates arrivent en ISO (`2026-10-04`) : on les affiche à la française
// sans passer par `new Date()`, qui interprète la chaîne en UTC et ferait
// glisser d'un jour selon le fuseau du navigateur.
function formaterDate (valeur) {
  if (!valeur) return '—'
  const [annee, mois, jour] = valeur.split('-')
  return `${jour}/${mois}/${annee}`
}

function formaterMontant (valeur) {
  return new Intl.NumberFormat('fr-FR').format(valeur ?? 0)
}

async function enregistrer () {
  enregistrement.value = true
  try {
    const { data, message } = await api.put('/etablissement', form.value)
    hydrater(data)
    toastSucces(message ?? 'Identité mise à jour.')
  } catch (e) {
    toastErreur(e.message)
  } finally {
    enregistrement.value = false
  }
}

// Une seule mécanique pour les trois images : le type choisit la route et le
// nom du champ, la réponse nourrit les trois URLs.
const routesImages = {
  logo: '/etablissement/logo',
  cachet: '/etablissement/cachet',
  signature: '/etablissement/signature',
}

async function deposerImage (evenement, type) {
  const fichier = evenement.target.files?.[0]
  if (!fichier) return

  envoiImage.value[type] = true
  try {
    const fd = new FormData()
    fd.append(type, fichier)
    const { data, message } = await apiUpload(routesImages[type], fd)
    appliquerUrls(data)
    toastSucces(message ?? 'Image mise à jour.')
  } catch (e) {
    toastErreur(e.message)
  } finally {
    envoiImage.value[type] = false
    if (champsImages[type]) champsImages[type].value = ''
  }
}

const images = computed(() => [
  { type: 'logo', titre: 'Logo', icone: ImagePlus, url: logoUrl.value, envoi: envoiImage.value.logo, aide: 'Affiché en tête des bulletins et reçus. PNG ou JPEG, 2 Mo maximum.', ajout: 'Ajouter un logo', remplacement: 'Remplacer le logo' },
  { type: 'cachet', titre: 'Cachet', icone: Stamp, url: cachetUrl.value, envoi: envoiImage.value.cachet, aide: 'Tampon officiel apposé au bas des quittances. PNG ou JPEG, 2 Mo maximum.', ajout: 'Ajouter un cachet', remplacement: 'Remplacer le cachet' },
  { type: 'signature', titre: 'Signature', icone: Signature, url: signatureUrl.value, envoi: envoiImage.value.signature, aide: 'Signature de la direction au bas des quittances. PNG ou JPEG, 2 Mo maximum.', ajout: 'Ajouter une signature', remplacement: 'Remplacer la signature' },
])
</script>

<template>
  <div class="animate-in fade-in duration-500 max-w-4xl mx-auto space-y-8">
    <div class="flex items-center gap-4 mb-8">
      <div class="w-16 h-16 rounded-2xl bg-emerald-100 dark:bg-emerald-500/20 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shadow-sm">
        <Building2 class="w-8 h-8" />
      </div>
      <div>
        <h1 class="text-2xl sm:text-3xl font-bold text-slate-900 dark:text-white tracking-tight">Identité de l'établissement</h1>
        <p class="text-slate-500 dark:text-slate-400 mt-1 text-sm">
          Ces mentions apparaissent en tête des bulletins et des reçus remis aux familles.
        </p>
      </div>
    </div>

    <div v-if="chargement" class="flex items-center gap-3 text-slate-500 dark:text-slate-400">
      <Loader2 class="w-5 h-5 animate-spin" /> Chargement…
    </div>

    <template v-else>
      <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
        <!-- Images officielles : logo, cachet, signature -->
        <div class="space-y-6">
          <div
            v-for="img in images"
            :key="img.type"
            class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-sm overflow-hidden"
          >
            <div class="p-4 border-b border-slate-100 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-800/50 flex items-center gap-2">
              <component :is="img.icone" class="w-5 h-5 text-slate-400" />
              <h2 class="font-bold text-slate-900 dark:text-white">{{ img.titre }}</h2>
            </div>
            <div class="p-5 flex flex-col items-center gap-3">
              <div class="w-full h-28 rounded-2xl border-2 border-dashed border-slate-200 dark:border-slate-700 flex items-center justify-center overflow-hidden bg-slate-50 dark:bg-slate-800">
                <img v-if="img.url" :src="img.url" :alt="img.titre" class="max-w-full max-h-full object-contain">
                <component :is="img.icone" v-else class="w-9 h-9 text-slate-300 dark:text-slate-600" />
              </div>
              <input :ref="(el) => { if (el) champsImages[img.type] = el }" type="file" accept="image/png,image/jpeg" class="hidden" @change="deposerImage($event, img.type)">
              <button
                type="button"
                :disabled="img.envoi"
                class="w-full flex items-center justify-center gap-2 rounded-xl border border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800 text-slate-700 dark:text-slate-200 py-2.5 text-sm font-bold disabled:opacity-50 transition-all"
                @click="champsImages[img.type]?.click()"
              >
                <Loader2 v-if="img.envoi" class="w-4 h-4 animate-spin" />
                <component :is="img.icone" v-else class="w-4 h-4" />
                {{ img.url ? img.remplacement : img.ajout }}
              </button>
              <p class="text-xs text-slate-400 text-center">{{ img.aide }}</p>
            </div>
          </div>
        </div>

        <!-- Informations -->
        <div class="md:col-span-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-sm overflow-hidden">
          <div class="p-5 border-b border-slate-100 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-800/50 flex items-center gap-2">
            <Landmark class="w-5 h-5 text-slate-400" />
            <h2 class="font-bold text-slate-900 dark:text-white">Informations officielles</h2>
          </div>
          <form class="p-6 space-y-5" @submit.prevent="enregistrer">
            <div class="space-y-1.5">
              <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300">Nom de l'établissement</label>
              <div class="relative">
                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400"><Building2 class="w-4 h-4" /></div>
                <input v-model="form.nom" type="text" required class="block w-full pl-10 pr-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none">
              </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
              <div class="space-y-1.5">
                <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300">Sigle</label>
                <div class="relative">
                  <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400"><FileBadge class="w-4 h-4" /></div>
                  <input v-model="form.sigle" type="text" maxlength="30" placeholder="Ex. CEG" class="block w-full pl-10 pr-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none">
                </div>
              </div>
              <div class="space-y-1.5">
                <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300">Ville</label>
                <div class="relative">
                  <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400"><MapPin class="w-4 h-4" /></div>
                  <input v-model="form.ville" type="text" class="block w-full pl-10 pr-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none">
                </div>
              </div>
            </div>

            <div class="space-y-1.5">
              <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300">Adresse</label>
              <div class="relative">
                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400"><MapPin class="w-4 h-4" /></div>
                <input v-model="form.adresse" type="text" class="block w-full pl-10 pr-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none">
              </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
              <div class="space-y-1.5">
                <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300">Téléphone</label>
                <div class="relative">
                  <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400"><Phone class="w-4 h-4" /></div>
                  <input v-model="form.telephone" type="text" class="block w-full pl-10 pr-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none">
                </div>
              </div>
              <div class="space-y-1.5">
                <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300">Email</label>
                <div class="relative">
                  <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400"><Mail class="w-4 h-4" /></div>
                  <input v-model="form.email" type="email" class="block w-full pl-10 pr-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none">
                </div>
              </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
              <div class="space-y-1.5">
                <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300">RCCM</label>
                <div class="relative">
                  <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400"><Hash class="w-4 h-4" /></div>
                  <input v-model="form.rccm" type="text" maxlength="50" placeholder="Registre du commerce" class="block w-full pl-10 pr-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none">
                </div>
              </div>
              <div class="space-y-1.5">
                <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300">INEPS</label>
                <div class="relative">
                  <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400"><Hash class="w-4 h-4" /></div>
                  <input v-model="form.ineps" type="text" maxlength="50" placeholder="N° d'identification" class="block w-full pl-10 pr-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none">
                </div>
              </div>
            </div>

            <div class="space-y-1.5">
              <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300">En-tête personnalisé</label>
              <div class="relative">
                <div class="absolute top-3 left-0 pl-3 flex items-center pointer-events-none text-slate-400"><AlignLeft class="w-4 h-4" /></div>
                <input v-model="form.entete" type="text" maxlength="255" placeholder="Ex. Collège d'enseignement général — Akpakpa" class="block w-full pl-10 pr-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none">
              </div>
            </div>

            <button type="submit" :disabled="enregistrement" class="w-full flex items-center justify-center gap-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white py-2.5 text-sm font-bold disabled:opacity-50 transition-all">
              <Loader2 v-if="enregistrement" class="w-4 h-4 animate-spin" />
              <Save v-else class="w-4 h-4" /> Enregistrer l'identité
            </button>
          </form>
        </div>
      </div>

      <!-- Abonnement & reçus : la facturation vient de ColLyc, la preuve reste à l'école -->
      <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-sm overflow-hidden">
        <div class="p-5 border-b border-slate-100 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-800/50 flex flex-wrap items-center justify-between gap-3">
          <div class="flex items-center gap-2">
            <CreditCard class="w-5 h-5 text-slate-400" />
            <h2 class="font-bold text-slate-900 dark:text-white">Abonnement & reçus</h2>
          </div>
          <p v-if="abonnement" class="text-xs text-slate-500 dark:text-slate-400">
            Plan <span class="font-bold text-slate-700 dark:text-slate-200">{{ abonnement.plan_libelle }}</span>
            · {{ abonnement.statut_libelle }}
            <span v-if="abonnement.abonnement_jusqua"> · actif jusqu'au {{ abonnement.abonnement_jusqua }}</span>
          </p>
        </div>

        <div v-if="chargementRecus" class="p-6 flex items-center gap-3 text-slate-500 dark:text-slate-400 text-sm">
          <Loader2 class="w-5 h-5 animate-spin" /> Chargement des reçus…
        </div>

        <div v-else-if="!recusAbonnement.length" class="p-6 text-sm text-slate-500 dark:text-slate-400">
          Aucun encaissement d'abonnement enregistré pour votre établissement.
        </div>

        <div v-else class="overflow-x-auto">
          <table class="w-full text-sm">
            <thead>
              <tr class="text-left text-xs uppercase tracking-wider text-slate-400 border-b border-slate-100 dark:border-slate-800">
                <th class="px-5 py-3 font-bold">Reçu</th>
                <th class="px-5 py-3 font-bold">Période couverte</th>
                <th class="px-5 py-3 font-bold">Montant</th>
                <th class="px-5 py-3 font-bold">Payé le</th>
                <th class="px-5 py-3 font-bold">Mode</th>
                <th class="px-5 py-3"></th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
              <tr v-for="recu in recusAbonnement" :key="recu.id" class="hover:bg-slate-50 dark:hover:bg-slate-800/50 transition-colors">
                <td class="px-5 py-3 whitespace-nowrap">
                  <span class="font-bold text-slate-900 dark:text-white">{{ recu.recu_numero || '—' }}</span>
                  <span class="block text-xs text-slate-400">Plan {{ recu.plan_libelle }}</span>
                </td>
                <td class="px-5 py-3 text-slate-600 dark:text-slate-300 whitespace-nowrap">
                  {{ recu.periode_libelle }}
                  <span class="block text-xs text-slate-400">du {{ formaterDate(recu.periode_debut) }} au {{ formaterDate(recu.periode_fin) }}</span>
                </td>
                <td class="px-5 py-3 font-bold text-slate-900 dark:text-white whitespace-nowrap">{{ formaterMontant(recu.montant_fcfa) }} F</td>
                <td class="px-5 py-3 text-slate-600 dark:text-slate-300 whitespace-nowrap">{{ formaterDate(recu.date_paiement) }}</td>
                <td class="px-5 py-3 text-slate-600 dark:text-slate-300 whitespace-nowrap capitalize">{{ recu.mode_paiement }}</td>
                <td class="px-5 py-3 text-right whitespace-nowrap">
                  <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800 text-slate-700 dark:text-slate-200 px-3 py-1.5 text-xs font-bold transition-all"
                    @click="telechargerRecuAbonnement(recu.id)"
                  >
                    <FileDown class="w-3.5 h-3.5" /> Reçu PDF
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </template>
  </div>
</template>
