<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { api } from '../services/api.js'
import { toastErreur, toastSucces } from '../stores/toasts.js'
import { RefreshCw, Loader2, AlertTriangle, Wallet, MessageSquare, X, CheckCircle2, XCircle, Clock, Save, Landmark } from '@lucide/vue'

// Console ColLyc des crédits SMS : contrôle des versements et tarif par école.
// Le paiement en ligne ayant disparu, c'est ici qu'un versement Orange Money
// est regardé avant de devenir des SMS sur le compte d'une école.
const demandes = ref([])
const soldes = ref([])
const chargement = ref(true)
const erreur = ref('')

const traitement = ref(false)
const demandeOuverte = ref(null)
const refusOuvert = ref(false)
const motifRefus = ref('')
const erreurTraitement = ref('')

const tarifEnCours = ref(null)

const STATUTS = {
  en_attente: { label: 'À vérifier', classe: 'bg-amber-100 text-amber-700 dark:bg-amber-500/10 dark:text-amber-400' },
  traitee: { label: 'Activée', classe: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-400' },
  rejetee: { label: 'Refusée', classe: 'bg-red-100 text-red-700 dark:bg-red-500/10 dark:text-red-400' },
}

const enAttente = computed(() => demandes.value.filter((d) => d.statut === 'en_attente'))
const smsEnAttente = computed(() => enAttente.value.reduce((somme, d) => somme + (d.quantite_sms ?? 0), 0))
const soldeTotal = computed(() => soldes.value.reduce((somme, l) => somme + (l.solde_sms ?? 0), 0))

function fcfa (valeur) {
  if (valeur == null) return '—'
  return new Intl.NumberFormat('fr-FR').format(valeur) + ' F'
}

function libelleStatut (v) { return STATUTS[v]?.label ?? v }
function classeStatut (v) { return STATUTS[v]?.classe ?? '' }

async function charger () {
  chargement.value = true
  erreur.value = ''
  try {
    const [dem, sol] = await Promise.all([
      api.get('/plateforme/sms/rechargements'),
      api.get('/plateforme/sms/soldes'),
    ])
    demandes.value = dem.data ?? []
    soldes.value = sol.data ?? []
  } catch (e) {
    erreur.value = e.message
  } finally {
    chargement.value = false
  }
}

function ouvrirDemande (demande) {
  demandeOuverte.value = demande
  erreurTraitement.value = ''
  refusOuvert.value = false
  motifRefus.value = ''
}

function fermerDemande () {
  if (traitement.value) return
  demandeOuverte.value = null
  refusOuvert.value = false
  motifRefus.value = ''
}

async function activerDemande () {
  if (!demandeOuverte.value) return

  traitement.value = true
  erreurTraitement.value = ''
  try {
    const rep = await api.post(`/plateforme/sms/rechargements/${demandeOuverte.value.id}/activer`, {})
    toastSucces(`${demandeOuverte.value.quantite_sms} SMS crédités. Nouveau solde : ${rep.solde_sms ?? ''}.`)
    fermerDemande()
    await charger()
  } catch (e) {
    erreurTraitement.value = e.message
  } finally {
    traitement.value = false
  }
}

async function refuserDemande () {
  if (!demandeOuverte.value || !motifRefus.value.trim()) return

  traitement.value = true
  erreurTraitement.value = ''
  try {
    await api.post(`/plateforme/sms/rechargements/${demandeOuverte.value.id}/refuser`, {
      motif: motifRefus.value.trim(),
    })
    toastSucces('Demande refusée : le motif part à la direction de l\'école.')
    fermerDemande()
    await charger()
  } catch (e) {
    erreurTraitement.value = e.message
  } finally {
    traitement.value = false
    refusOuvert.value = false
  }
}

function editerTarif (ligne) {
  tarifEnCours.value = { etablissement_id: ligne.etablissement_id, ecole: ligne.ecole, prix_unitaire_fcfa: ligne.prix_unitaire_fcfa }
}

async function sauvegarderTarif () {
  const t = tarifEnCours.value
  if (!t) return
  const prix = Number(t.prix_unitaire_fcfa) || 0
  if (prix < 1) {
    toastErreur('Le prix du SMS doit être d\'au moins 1 FCFA.')
    return
  }

  try {
    await api.put(`/plateforme/sms/ecoles/${t.etablissement_id}/tarif`, { prix_unitaire_fcfa: prix })
    toastSucces(`Tarif de ${t.ecole} : ${prix} FCFA le SMS.`)
    tarifEnCours.value = null
    await charger()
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
        <h1 class="text-2xl font-black tracking-tight text-slate-900 dark:text-white">Crédits SMS</h1>
        <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">Versements déclarés par les écoles, crédités après vérification · tarif du SMS par collège.</p>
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

    <template v-else>
      <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="rounded-2xl border border-amber-200 dark:border-amber-500/30 bg-amber-50 dark:bg-amber-500/10 p-5">
          <div class="flex items-center gap-2 text-amber-600 dark:text-amber-400 text-[11px] font-bold uppercase tracking-wider"><Clock class="w-4 h-4" /> À vérifier</div>
          <div class="text-3xl font-black text-amber-700 dark:text-amber-300 mt-2">{{ enAttente.length }}</div>
          <p class="text-xs text-amber-700 dark:text-amber-400/80 mt-1">≈ {{ smsEnAttente }} SMS en jeu</p>
        </div>
        <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
          <div class="flex items-center gap-2 text-slate-400 text-[11px] font-bold uppercase tracking-wider"><Wallet class="w-4 h-4" /> Soldes cumulés</div>
          <div class="text-3xl font-black text-slate-900 dark:text-white mt-2">{{ soldeTotal }}</div>
          <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">SMS disponibles dans toutes les écoles</p>
        </div>
        <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5">
          <div class="flex items-center gap-2 text-slate-400 text-[11px] font-bold uppercase tracking-wider"><MessageSquare class="w-4 h-4" /> Demandes</div>
          <div class="text-3xl font-black text-slate-900 dark:text-white mt-2">{{ demandes.length }}</div>
          <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">historique complet, toutes écoles</p>
        </div>
      </div>

      <!-- File des versements déclarés -->
      <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 dark:border-slate-800">
          <h2 class="font-black text-slate-900 dark:text-white">Versements déclarés</h2>
          <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Vérifiez l'arrivée des fonds, puis activez ou refusez avec un motif.</p>
        </div>

        <div v-if="demandes.length === 0" class="text-center py-12">
          <Landmark class="w-8 h-8 text-slate-200 dark:text-slate-700 mx-auto mb-2" />
          <p class="text-sm text-slate-500 dark:text-slate-400">Aucune demande de crédit SMS pour le moment.</p>
        </div>

        <div v-else class="overflow-x-auto">
          <table class="w-full text-sm">
            <thead>
              <tr class="text-left text-[10px] uppercase tracking-wider text-slate-400 border-b border-slate-100 dark:border-slate-800">
                <th class="px-5 py-3 font-bold">Référence</th>
                <th class="px-5 py-3 font-bold">École</th>
                <th class="px-5 py-3 font-bold">Versement</th>
                <th class="px-5 py-3 font-bold text-right">Montant</th>
                <th class="px-5 py-3 font-bold text-right">SMS</th>
                <th class="px-5 py-3 font-bold">Statut</th>
                <th class="px-5 py-3"></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="d in demandes" :key="d.id" class="border-b border-slate-50 dark:border-slate-800/60 last:border-0 hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors">
                <td class="px-5 py-3">
                  <span class="font-bold text-slate-900 dark:text-slate-100">{{ d.reference }}</span>
                  <span class="block text-[11px] text-slate-400">{{ d.crea_le }}</span>
                </td>
                <td class="px-5 py-3">
                  <span class="font-semibold text-slate-700 dark:text-slate-200">{{ d.ecole ?? '—' }}</span>
                  <span class="block text-[11px] text-slate-400">{{ d.demandeur }}</span>
                </td>
                <td class="px-5 py-3 text-xs text-slate-500 dark:text-slate-400">
                  {{ d.reference_versement || 'non renseignée' }}
                </td>
                <td class="px-5 py-3 text-right font-bold text-slate-900 dark:text-slate-100">{{ fcfa(d.montant_fcfa) }}</td>
                <td class="px-5 py-3 text-right font-bold text-slate-900 dark:text-slate-100">{{ d.quantite_sms }}</td>
                <td class="px-5 py-3">
                  <span class="text-[11px] font-bold px-2 py-1 rounded-full" :class="classeStatut(d.statut)">{{ libelleStatut(d.statut) }}</span>
                  <span v-if="d.motif" class="block text-[11px] text-red-600 dark:text-red-400 mt-1 max-w-[16rem]">{{ d.motif }}</span>
                </td>
                <td class="px-5 py-3 text-right">
                  <button
                    v-if="d.statut === 'en_attente'"
                    @click="ouvrirDemande(d)"
                    class="inline-flex items-center gap-1.5 rounded-lg bg-slate-900 dark:bg-emerald-600 hover:bg-slate-800 dark:hover:bg-emerald-700 text-white px-3 py-1.5 text-[11px] font-bold transition-colors"
                  >
                    <CheckCircle2 class="w-3.5 h-3.5" /> Traiter
                  </button>
                  <span v-else class="text-[11px] text-slate-400">{{ d.traitee_le ?? '—' }}</span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Soldes et tarifs -->
      <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 dark:border-slate-800">
          <h2 class="font-black text-slate-900 dark:text-white">Soldes &amp; tarifs par école</h2>
          <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Le prix du SMS se fixe ici, collège par collège : c'est lui qui décide de ce que vaut chaque versement.</p>
        </div>

        <div class="overflow-x-auto">
          <table class="w-full text-sm">
            <thead>
              <tr class="text-left text-[10px] uppercase tracking-wider text-slate-400 border-b border-slate-100 dark:border-slate-800">
                <th class="px-5 py-3 font-bold">École</th>
                <th class="px-5 py-3 font-bold text-right">Solde</th>
                <th class="px-5 py-3 font-bold">Prix du SMS</th>
                <th class="px-5 py-3 font-bold">Fournisseur</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="l in soldes" :key="l.etablissement_id" class="border-b border-slate-50 dark:border-slate-800/60 last:border-0 hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors">
                <td class="px-5 py-3 font-semibold text-slate-700 dark:text-slate-200">{{ l.ecole }}</td>
                <td class="px-5 py-3 text-right">
                  <span class="font-black text-slate-900 dark:text-white">{{ l.solde_sms }}</span>
                  <span class="text-[11px] text-slate-400 ml-1">SMS</span>
                </td>
                <td class="px-5 py-3">
                  <div class="flex items-center gap-2">
                    <template v-if="tarifEnCours?.etablissement_id === l.etablissement_id">
                      <input
                        v-model.number="tarifEnCours.prix_unitaire_fcfa"
                        type="number"
                        min="1"
                        max="10000"
                        class="w-24 px-2 py-1.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg text-sm font-bold dark:text-white"
                      >
                      <button @click="sauvegarderTarif" class="inline-flex items-center gap-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white px-2.5 py-1.5 text-[11px] font-bold">
                        <Save class="w-3.5 h-3.5" /> Enregistrer
                      </button>
                      <button @click="tarifEnCours = null" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200"><X class="w-4 h-4" /></button>
                    </template>
                    <template v-else>
                      <span class="font-bold text-slate-900 dark:text-white">{{ l.prix_unitaire_fcfa }} FCFA</span>
                      <button @click="editerTarif(l)" class="text-[11px] font-bold text-blue-600 dark:text-blue-400 hover:underline">Modifier</button>
                    </template>
                  </div>
                </td>
                <td class="px-5 py-3 text-xs text-slate-500 dark:text-slate-400">{{ l.driver ?? '—' }}<span v-if="!l.configure" class="block text-[11px] text-amber-600 dark:text-amber-400">non configurée</span></td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </template>

    <!-- Traitement d'une demande : activer ou refuser avec motif -->
    <div v-if="demandeOuverte" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-sm p-4" @click.self="fermerDemande()">
      <div class="bg-white dark:bg-slate-900 rounded-2xl shadow-xl w-full max-w-lg p-6">
        <div class="flex items-start justify-between mb-4">
          <div>
            <h3 class="font-bold text-lg text-slate-900 dark:text-white">{{ demandeOuverte.reference }}</h3>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">{{ demandeOuverte.ecole }} · {{ demandeOuverte.demandeur }}</p>
          </div>
          <button @click="fermerDemande" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200"><X class="w-5 h-5" /></button>
        </div>

        <div class="rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-100 dark:border-slate-700 p-4 space-y-2 text-sm">
          <div class="flex justify-between"><span class="text-slate-500 dark:text-slate-400">Montant versé</span><span class="font-bold text-slate-900 dark:text-white">{{ fcfa(demandeOuverte.montant_fcfa) }}</span></div>
          <div class="flex justify-between"><span class="text-slate-500 dark:text-slate-400">SMS à créditer</span><span class="font-bold text-slate-900 dark:text-white">{{ demandeOuverte.quantite_sms }} SMS × {{ demandeOuverte.prix_unitaire_fcfa }} FCFA</span></div>
          <div class="flex justify-between"><span class="text-slate-500 dark:text-slate-400">Référence versement</span><span class="font-bold text-slate-900 dark:text-white">{{ demandeOuverte.reference_versement || '—' }}</span></div>
          <div class="flex justify-between"><span class="text-slate-500 dark:text-slate-400">Déclarée le</span><span class="font-bold text-slate-900 dark:text-white">{{ demandeOuverte.crea_le }}</span></div>
        </div>

        <div v-if="erreurTraitement" class="mt-4 flex items-start gap-2 rounded-xl border border-red-200 dark:border-red-500/30 bg-red-50 dark:bg-red-500/10 px-3 py-2.5">
          <AlertTriangle class="w-4 h-4 text-red-600 dark:text-red-400 shrink-0 mt-0.5" />
          <p class="text-xs font-bold text-red-800 dark:text-red-300">{{ erreurTraitement }}</p>
        </div>

        <template v-if="!refusOuvert">
          <div class="mt-4 flex items-start gap-2 p-3 bg-blue-50 dark:bg-blue-500/10 border border-blue-200 dark:border-blue-500/20 rounded-xl text-xs text-blue-800 dark:text-blue-300 leading-relaxed">
            <Wallet class="w-4 h-4 shrink-0" />
            <span>Ne validez que si le versement est bien arrivé sur le compte ColLyc : l'activation crédite immédiatement le solde de l'école.</span>
          </div>
          <div class="mt-5 flex justify-end gap-3">
            <button @click="refusOuvert = true" class="inline-flex items-center gap-2 rounded-xl border border-red-200 dark:border-red-500/30 text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-500/10 px-4 py-2.5 text-sm font-bold">
              <XCircle class="w-4 h-4" /> Refuser
            </button>
            <button @click="activerDemande" :disabled="traitement" class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white px-4 py-2.5 text-sm font-bold disabled:opacity-50 transition-colors">
              <Loader2 v-if="traitement" class="w-4 h-4 animate-spin" />
              <CheckCircle2 v-else class="w-4 h-4" />
              Activer {{ demandeOuverte.quantite_sms }} SMS
            </button>
          </div>
        </template>

        <template v-else>
          <div class="mt-4">
            <label class="block text-[10px] font-semibold text-slate-500 dark:text-slate-400 uppercase mb-1">Motif du refus (obligatoire)</label>
            <textarea
              v-model="motifRefus"
              rows="3"
              placeholder="Ex : versement introuvable sur le compte ColLyc."
              class="block w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg text-sm dark:text-white"
            ></textarea>
            <p class="text-[11px] text-slate-400 mt-1">Le motif part en notification chez le directeur de l'école.</p>
          </div>
          <div class="mt-5 flex justify-end gap-3">
            <button @click="refusOuvert = false" class="rounded-xl border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800 px-4 py-2.5 text-sm font-bold">Retour</button>
            <button @click="refuserDemande" :disabled="traitement || !motifRefus.trim()" class="inline-flex items-center gap-2 rounded-xl bg-red-600 hover:bg-red-700 text-white px-4 py-2.5 text-sm font-bold disabled:opacity-50 transition-colors">
              <Loader2 v-if="traitement" class="w-4 h-4 animate-spin" />
              <XCircle v-else class="w-4 h-4" />
              Confirmer le refus
            </button>
          </div>
        </template>
      </div>
    </div>
  </div>
</template>
