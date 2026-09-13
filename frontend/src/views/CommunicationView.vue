<script setup>
import { onMounted, ref, reactive, computed } from 'vue'
import { api } from '../services/api.js'
import { toastSucces, toastErreur } from '../stores/toasts.js'
import { useAuth } from '../stores/auth.js'
import { Send, MessageSquare, Mail, Bell, Users, Clock, AlertCircle, Loader2, Search, X, Wallet, Settings, RefreshCw, ExternalLink, ShieldCheck } from '@lucide/vue'

const auth = useAuth()
const estDirection = computed(() => ['super_admin', 'directeur', 'censeur'].includes(auth.state.user?.role))

const onglet = ref('sms')
const enCours = ref(false)
const communications = ref([])
const eleves = ref([])
const rechercheEleve = ref('')
const elevesSelectionnes = ref([])

const modelesSMS = [
  { label: 'Bulletins disponibles', texte: 'Bonjour, les bulletins de votre enfant sont disponibles sur ColLyc. Connectez-vous sur collyc.bj' },
  { label: 'Réunion parents-profs', texte: 'Convocation : Réunion parents-professeurs le [DATE] à [HEURE]. Votre présence est indispensable.' },
  { label: 'Alerte conduite', texte: 'Votre enfant [NOM] présente des difficultés de comportement. Merci de contacter l\'établissement.' },
]

const smsConfig = reactive({ message: '' })
const emailConfig = reactive({ sujet: '', message: '' })

const alertesConfig = reactive({
  seuil_moyenne: 10,
  seuil_conduite: 8,
  seuil_absences: 3,
  notifier_absences: true,
  notifier_decrochage: true,
  canal: 'sms',
  actif: false,
})
const alertesHistorique = ref([])

const configSms = reactive({
  driver: 'log',
  sender: 'ColLyc',
  onoff_token: '',
  routesms_token: '',
  smspartner_api_key: '',
  prix_unitaire_fcfa: 0,
  commission_pourcentage: 10,
  solde_sms: 0,
  passeur: 'fedapay',
  passeur_public: '',
  passeur_secret: '',
})
const rechargements = ref([])
const montantRecharge = ref(1000)
const enCoursRecharge = ref(false)
const enCoursConfig = ref(false)

const passeurLibelle = computed(() => ({ fedapay: 'FedaPay', cinetpay: 'CinetPay', simulation: 'simulation (pas de paiement réel)' }[configSms.passeur] ?? configSms.passeur))

// Estimation exacte du nombre de SMS crédités (marge incluse) — affichée uniquement à la direction.
const nombreSms = computed(() => {
  const p = Number(configSms.prix_unitaire_fcfa) || 0
  if (p <= 0) return 0
  const marge = Math.min(90, Math.max(0, Number(configSms.commission_pourcentage) || 0))
  const net = montantRecharge.value - Math.round(montantRecharge.value * marge / 100)
  return Math.floor(net / p)
})

const configSmsTokenChamp = computed(() => ({ onoff: 'onoff_token', routesms: 'routesms_token', smspartner: 'smspartner_api_key' }[configSms.driver] ?? null))

async function chargerConfigSms () {
  try {
    const res = await api.get('/sms/configuration')
    const c = res.data ?? res ?? {}
    Object.assign(configSms, {
      driver: c.driver ?? 'log',
      sender: c.sender ?? 'ColLyc',
      onoff_token: c.onoff_token ?? '',
      routesms_token: c.routesms_token ?? '',
      smspartner_api_key: c.smspartner_api_key ?? '',
      prix_unitaire_fcfa: c.prix_unitaire_fcfa ?? 0,
      commission_pourcentage: c.commission_pourcentage ?? 10,
      solde_sms: c.solde_sms ?? 0,
      passeur: c.passeur ?? 'fedapay',
      passeur_public: c.passeur_public ?? '',
      passeur_secret: c.passeur_secret ?? '',
    })
  } catch (e) {
    toastErreur(e.message || 'Impossible de charger la configuration SMS')
  }
}

async function chargerRechargements () {
  try {
    const res = await api.get('/sms/rechargements')
    rechargements.value = res.data ?? res ?? []
  } catch (e) {}
}

async function sauvegarderConfigSms () {
  enCoursConfig.value = true
  try {
    await api.put('/sms/configuration', {
      driver: configSms.driver,
      sender: configSms.sender,
      onoff_token: configSms.onoff_token || null,
      routesms_token: configSms.routesms_token || null,
      smspartner_api_key: configSms.smspartner_api_key || null,
      prix_unitaire_fcfa: Number(configSms.prix_unitaire_fcfa) || 0,
      commission_pourcentage: Number(configSms.commission_pourcentage) || 0,
      solde_sms: Number(configSms.solde_sms) || 0,
      passeur: configSms.passeur,
      passeur_public: configSms.passeur_public || null,
      passeur_secret: configSms.passeur_secret || null,
    })
    toastSucces('Configuration SMS sauvegardée.')
    await Promise.all([chargerConfigSms(), chargerRechargements()])
  } catch (e) {
    toastErreur(e.message || 'Erreur lors de la sauvegarde')
  } finally {
    enCoursConfig.value = false
  }
}

async function payerRecharge () {
  if (montantRecharge.value < 100) {
    toastErreur('Montant minimum : 100 FCFA')
    return
  }
  enCoursRecharge.value = true
  try {
    const res = await api.post('/sms/rechargements', { montant_fcfa: montantRecharge.value })
    const r = res.data ?? {}
    toastSucces(`Demande de recharge ${r.reference ?? ''} créée.`)
    if (res.pay_url) window.open(res.pay_url, '_blank')
    montantRecharge.value = 1000
    await Promise.all([chargerRechargements(), chargerConfigSms()])
  } catch (e) {
    toastErreur(e.message || 'Erreur lors de la création de la recharge')
  } finally {
    enCoursRecharge.value = false
  }
}

async function confirmerPaiement (r) {
  if (r.id == null) return
  enCoursConfig.value = true
  try {
    await api.post(`/sms/rechargements/${r.id}/confirmer`)
    toastSucces('Paiement confirmé. Rechargez SMSPartner puis marquez la demande comme traitée.')
    await Promise.all([chargerRechargements(), chargerConfigSms()])
  } catch (e) {
    toastErreur(e.message || 'Erreur lors de la confirmation')
  } finally {
    enCoursConfig.value = false
  }
}

async function traiterRecharge (r) {
  if (r.id == null) return
  enCoursConfig.value = true
  try {
    const res = await api.post(`/sms/rechargements/${r.id}/traiter`)
    toastSucces('Rechargement traité — solde crédité de ' + (res.solde_sms ?? '') + ' SMS.')
    await Promise.all([chargerRechargements(), chargerConfigSms()])
  } catch (e) {
    toastErreur(e.message || 'Erreur lors du traitement')
  } finally {
    enCoursConfig.value = false
  }
}

function rechargeStatutBadge (s) {
  if (s === 'en_attente') return 'bg-amber-100 text-amber-700 border border-amber-200 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-500/25'
  if (s === 'payee') return 'bg-blue-100 text-blue-700 border border-blue-200 dark:bg-blue-500/15 dark:text-blue-300 dark:border-blue-500/25'
  if (s === 'traitee') return 'bg-emerald-100 text-emerald-700 border border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/25'
  return 'bg-slate-100 text-slate-700 border border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700'
}

const rechargeStatutsLibelles = { en_attente: 'En attente', payee: 'Payée', traitee: 'Traitée' }

const elevesFiltres = computed(() => {
  const r = rechercheEleve.value.toLowerCase().trim()
  const list = eleves.value
  if (!r) return list
  return list.filter(e => (e.nom || '').toLowerCase().includes(r) || (e.prenoms || '').toLowerCase().includes(r) || (e.classe_nom || '').toLowerCase().includes(r) || (e.matricule || '').toLowerCase().includes(r))
})

const nbSelectionnes = computed(() => elevesSelectionnes.value.length)

const selectionSansEmail = computed(() => elevesSelectionnes.value.filter(id => {
  const e = eleves.value.find(x => x.id === id)
  return !e?.tuteur_email
}).length)

function toggleEleve(id) {
  const idx = elevesSelectionnes.value.indexOf(id)
  if (idx === -1) elevesSelectionnes.value.push(id)
  else elevesSelectionnes.value.splice(idx, 1)
}

function toggleTous() {
  const filtreIds = new Set(elevesFiltres.value.map(e => e.id))
  if (nbSelectionnes.value === elevesFiltres.value.length) {
    elevesSelectionnes.value = elevesSelectionnes.value.filter(id => !filtreIds.has(id))
  } else {
    elevesSelectionnes.value = [...new Set([...elevesSelectionnes.value, ...filtreIds])]
  }
}

function retirerEleve(id) {
  const idx = elevesSelectionnes.value.indexOf(id)
  if (idx !== -1) elevesSelectionnes.value.splice(idx, 1)
}

function nomComplet(e) {
  return `${e.nom || ''} ${e.prenoms || ''}`.trim()
}

function coordonneesTuteur(e) {
  const pieces = []
  if (e.tuteur_nom) pieces.push(e.tuteur_nom)
  if (e.tuteur_telephone) pieces.push(e.tuteur_telephone)
  if (e.tuteur_email) pieces.push(e.tuteur_email)
  return pieces.join(' · ')
}

async function chargerCommunications() {
  try {
    const res = await api.get('/communications')
    communications.value = res.data || []
  } catch (e) {}
}

async function chargerEleves() {
  try {
    const res = await api.get('/eleves?recherche=&par_page=500')
    eleves.value = res.data || []
  } catch (e) {}
}

onMounted(() => {
  Promise.all([chargerCommunications(), chargerEleves(), chargerAlertes(), chargerConfigSms(), chargerRechargements()])
})

async function envoyerSMS() {
  if (!smsConfig.message || nbSelectionnes.value === 0) return
  enCours.value = true
  try {
    const res = await api.post('/communications/envoyer', {
      canal: 'sms',
      sujet: '',
      contenu: smsConfig.message,
      eleve_ids: [...elevesSelectionnes.value],
    })
    toastSucces(res.message || 'SMS enregistré')
    smsConfig.message = ''
    elevesSelectionnes.value = []
    await chargerCommunications()
  } catch (e) {
    toastErreur(e.message || 'Erreur lors de l\'envoi du SMS')
  } finally {
    enCours.value = false
  }
}

async function envoyerEmail() {
  if (!emailConfig.message || !emailConfig.sujet || nbSelectionnes.value === 0) return
  enCours.value = true
  try {
    const res = await api.post('/communications/envoyer', {
      canal: 'email',
      sujet: emailConfig.sujet,
      contenu: emailConfig.message,
      eleve_ids: [...elevesSelectionnes.value],
    })
    toastSucces(res.message || 'E-mail envoyé')
    emailConfig.message = ''
    emailConfig.sujet = ''
    elevesSelectionnes.value = []
    await chargerCommunications()
  } catch (e) {
    toastErreur(e.message || 'Erreur lors de l\'envoi de l\'e-mail')
  } finally {
    enCours.value = false
  }
}

async function chargerAlertes() {
  try {
    const [conf, hist] = await Promise.all([
      api.get('/alertes/configuration'),
      api.get('/alertes/historique'),
    ])
    const c = conf.data ?? conf
    Object.assign(alertesConfig, {
      seuil_moyenne: c.seuil_moyenne ?? 10,
      seuil_conduite: c.seuil_conduite ?? 8,
      seuil_absences: c.seuil_absences ?? 3,
      notifier_absences: c.notifier_absences ?? true,
      notifier_decrochage: c.notifier_decrochage ?? true,
      canal: c.canal ?? 'sms',
      actif: c.actif ?? false,
    })
    alertesHistorique.value = hist.data ?? hist ?? []
  } catch (e) {}
}

async function sauvegarderAlertes() {
  enCours.value = true
  try {
    await api.put('/alertes/configuration', { ...alertesConfig })
    toastSucces('Configuration des alertes automatiques sauvegardée !')
    await chargerAlertes()
  } catch (e) {
    toastErreur(e.message || 'Erreur lors de la sauvegarde')
  } finally {
    enCours.value = false
  }
}

async function executerAlertes() {
  enCours.value = true
  try {
    const res = await api.post('/alertes/executer', { forcer: true })
    const d = res.data ?? res
    toastSucces(`${d.envoyees} alerte(s) envoyée(s)${d.ignorees ? `, ${d.ignorees} ignorée(s)` : ''}.`)
    await chargerAlertes()
  } catch (e) {
    toastErreur(e.message || 'Erreur lors de l\'exécution')
  } finally {
    enCours.value = false
  }
}

const typesAlertesLibelles = {
  moyenne: 'Moyenne faible',
  absences: 'Absences non justifiées',
  decrochage: 'Décrochage',
  conduite: 'Conduite',
}

function utiliserModele(texte) {
  smsConfig.message = texte
}

function statutBadge(s) {
  if (s === 'envoye') return 'bg-emerald-100 text-emerald-700 border border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/25'
  if (s === 'attente_fournisseur') return 'bg-amber-100 text-amber-700 border border-amber-200 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-500/25'
  if (s === 'partiel') return 'bg-amber-100 text-amber-700 border border-amber-200 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-500/25'
  if (s === 'aucun_destinataire_email') return 'bg-red-100 text-red-700 border border-red-200 dark:bg-red-500/15 dark:text-red-300 dark:border-red-500/25'
  if (s === 'aucun_destinataire_sms') return 'bg-red-100 text-red-700 border border-red-200 dark:bg-red-500/15 dark:text-red-300 dark:border-red-500/25'
  if (s === 'erreur') return 'bg-red-100 text-red-700 border border-red-200 dark:bg-red-500/15 dark:text-red-300 dark:border-red-500/25'
  return 'bg-slate-100 text-slate-700 border border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700'
}

const statutsLibelles = {
  envoye: 'Envoyé',
  partiel: 'Partiel',
  attente_fournisseur: 'En attente',
  aucun_destinataire_email: 'Aucun e-mail',
  aucun_destinataire_sms: 'Aucun n° SMS',
  erreur: 'Erreur',
}

function canalBadgeColor(canal) {
  if (canal === 'sms') return 'bg-blue-100 text-blue-700 border border-blue-200 dark:bg-blue-500/15 dark:text-blue-300 dark:border-blue-500/25'
  return 'bg-indigo-100 text-indigo-700 border border-indigo-200 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/25'
}
</script>

<template>
  <div class="animate-in fade-in duration-500">
    <div class="mb-8">
      <h1 class="text-2xl sm:text-3xl font-bold text-slate-900 dark:text-white tracking-tight flex items-center gap-3">
        <Send class="w-8 h-8 text-blue-500" />
        Centre de Communication
      </h1>
      <p class="text-slate-500 dark:text-slate-400 mt-1 text-sm">Envoyez des messages aux parents ({{ eleves.length }} élèves) et configurez les alertes IA.</p>
    </div>

    <div class="flex flex-wrap gap-2 mb-6 p-1.5 bg-slate-100/80 dark:bg-slate-900 rounded-2xl w-fit border border-slate-200 dark:border-slate-800">
      <button @click="onglet = 'sms'" :class="onglet === 'sms' ? 'bg-white text-slate-900 shadow-sm border border-slate-200 dark:bg-slate-800 dark:text-white dark:border-slate-700' : 'text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200 dark:hover:bg-slate-800/50'" class="flex items-center gap-2 px-5 py-2.5 rounded-xl text-sm font-bold transition-all">
        <MessageSquare class="w-4 h-4" /> SMS de masse
      </button>
      <button @click="onglet = 'email'" :class="onglet === 'email' ? 'bg-white text-slate-900 shadow-sm border border-slate-200 dark:bg-slate-800 dark:text-white dark:border-slate-700' : 'text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200 dark:hover:bg-slate-800/50'" class="flex items-center gap-2 px-5 py-2.5 rounded-xl text-sm font-bold transition-all">
        <Mail class="w-4 h-4" /> E-mails
      </button>
      <button @click="onglet = 'alertes'" :class="onglet === 'alertes' ? 'bg-white text-slate-900 shadow-sm border border-slate-200 dark:bg-slate-800 dark:text-white dark:border-slate-700' : 'text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200 dark:hover:bg-slate-800/50'" class="flex items-center gap-2 px-5 py-2.5 rounded-xl text-sm font-bold transition-all">
        <Bell class="w-4 h-4" /> Alertes IA auto
      </button>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
      <div class="lg:col-span-2 space-y-6">

        <div v-if="onglet === 'sms'" class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-sm p-6 animate-in slide-in-from-left-4 fade-in duration-300">
          <h2 class="font-bold text-lg text-slate-900 dark:text-white mb-5 flex items-center gap-2"><MessageSquare class="w-5 h-5 text-blue-500" /> Nouveau SMS</h2>

          <div class="space-y-5">
            <div class="space-y-1.5">
              <label class="block text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase">Destinataires — Tuteurs</label>
              <div class="relative">
                <Search class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-400" />
                <input v-model="rechercheEleve" placeholder="Rechercher un élève (nom, prénom, classe)..." class="block w-full pl-9 pr-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-blue-500/20 outline-none">
              </div>
              <div class="flex items-center justify-between mt-1">
                <label class="flex items-center gap-2 cursor-pointer text-xs text-slate-600 dark:text-slate-300">
                  <input type="checkbox" :checked="elevesFiltres.length > 0 && nbSelectionnes === elevesFiltres.length" @change="toggleTous" class="w-3.5 h-3.5 rounded text-blue-600">
                  Tout sélectionner ({{ elevesFiltres.length }})
                </label>
                <span class="text-xs font-semibold text-blue-600 dark:text-blue-400">{{ nbSelectionnes }} sélectionné{{ nbSelectionnes > 1 ? 's' : '' }}</span>
              </div>
              <div class="max-h-40 overflow-y-auto border border-slate-200 dark:border-slate-700 rounded-xl divide-y divide-slate-100 dark:divide-slate-800 bg-slate-50 dark:bg-slate-800">
                <label v-for="e in elevesFiltres.slice(0, 50)" :key="e.id" class="flex items-center gap-3 px-3 py-2 hover:bg-slate-100 dark:hover:bg-slate-700/70 cursor-pointer transition-colors">
                  <input type="checkbox" :checked="elevesSelectionnes.includes(e.id)" @change="toggleEleve(e.id)" class="w-3.5 h-3.5 rounded text-blue-600">
                  <div class="min-w-0 flex-1">
                    <p class="text-sm font-medium text-slate-800 dark:text-slate-200 truncate">{{ nomComplet(e) }}</p>
                    <p class="text-[10px] text-slate-500 dark:text-slate-400">{{ e.classe_nom }}</p>
                    <p class="text-[10px] text-slate-500 dark:text-slate-400 truncate">{{ coordonneesTuteur(e) || 'Tuteur' }}</p>
                  </div>
                </label>
                <div v-if="elevesFiltres.length === 0" class="px-3 py-4 text-center text-xs text-slate-500 dark:text-slate-400">Aucun élève trouvé</div>
                <div v-if="elevesFiltres.length > 50" class="px-3 py-2 text-center text-[10px] text-slate-400 dark:text-slate-500">Affichage limité à 50 résultats. Affinez la recherche.</div>
              </div>
              <div v-if="nbSelectionnes > 0" class="flex flex-wrap gap-1.5 mt-2">
                <span v-for="id in elevesSelectionnes.slice(0, 10)" :key="id" class="inline-flex items-center gap-1 px-2 py-0.5 bg-blue-50 dark:bg-blue-500/15 border border-blue-200 dark:border-blue-500/25 text-blue-700 dark:text-blue-300 rounded-full text-[10px] font-semibold">
                  {{ nomComplet(eleves.find(e => e.id === id) || {}) }}
                  <X class="w-3 h-3 cursor-pointer hover:text-blue-900 dark:hover:text-blue-200" @click="retirerEleve(id)" />
                </span>
                <span v-if="nbSelectionnes > 10" class="inline-flex items-center px-2 py-0.5 bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 rounded-full text-[10px] font-semibold">+{{ nbSelectionnes - 10 }}</span>
              </div>
            </div>

            <div class="space-y-1.5">
              <div class="flex items-center justify-between">
                <label class="block text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase">Message SMS</label>
                <span class="text-xs font-medium" :class="smsConfig.message.length > 160 ? 'text-red-500' : 'text-slate-400 dark:text-slate-500'">{{ smsConfig.message.length }} / 160 caractères</span>
              </div>
              <textarea v-model="smsConfig.message" rows="4" placeholder="Tapez votre message ici..." class="block w-full px-4 py-3 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-blue-500/20 outline-none resize-none"></textarea>
            </div>

            <div class="flex items-center justify-between pt-4 border-t border-slate-100 dark:border-slate-800">
              <div class="flex gap-2 hidden sm:flex">
                <button v-for="(m, i) in modelesSMS" :key="i" @click="utiliserModele(m.texte)" class="px-3 py-1.5 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 text-xs font-medium hover:bg-slate-200 dark:hover:bg-slate-700 transition-colors" :title="m.label">Modèle {{ i+1 }}</button>
              </div>
              <button @click="envoyerSMS" :disabled="!smsConfig.message || nbSelectionnes === 0 || enCours" class="ml-auto inline-flex items-center gap-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white px-6 py-2.5 text-sm font-bold shadow-sm shadow-blue-600/20 disabled:opacity-50 transition-all">
                <Loader2 v-if="enCours" class="w-4 h-4 animate-spin" />
                <Send v-else class="w-4 h-4" /> Envoyer ({{ nbSelectionnes }})
              </button>
            </div>
          </div>
        </div>

        <div v-if="onglet === 'email'" class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-sm p-6 animate-in slide-in-from-left-4 fade-in duration-300">
          <h2 class="font-bold text-lg text-slate-900 dark:text-white mb-5 flex items-center gap-2"><Mail class="w-5 h-5 text-indigo-500" /> Nouvel E-mail</h2>
          <div class="space-y-5">
            <div class="space-y-1.5">
              <label class="block text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase">Destinataires — Tuteurs</label>
              <div class="relative">
                <Search class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-400" />
                <input v-model="rechercheEleve" placeholder="Rechercher un élève (nom, prénom, classe)..." class="block w-full pl-9 pr-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-indigo-500/20 outline-none">
              </div>
              <div class="flex items-center justify-between mt-1">
                <label class="flex items-center gap-2 cursor-pointer text-xs text-slate-600 dark:text-slate-300">
                  <input type="checkbox" :checked="elevesFiltres.length > 0 && nbSelectionnes === elevesFiltres.length" @change="toggleTous" class="w-3.5 h-3.5 rounded text-indigo-600">
                  Tout sélectionner ({{ elevesFiltres.length }})
                </label>
                <span class="text-xs font-semibold text-indigo-600 dark:text-indigo-400">{{ nbSelectionnes }} sélectionné{{ nbSelectionnes > 1 ? 's' : '' }}</span>
              </div>
              <div class="max-h-40 overflow-y-auto border border-slate-200 dark:border-slate-700 rounded-xl divide-y divide-slate-100 dark:divide-slate-800 bg-slate-50 dark:bg-slate-800">
                <label v-for="e in elevesFiltres.slice(0, 50)" :key="e.id" class="flex items-center gap-3 px-3 py-2 hover:bg-slate-100 dark:hover:bg-slate-700/70 cursor-pointer transition-colors">
                  <input type="checkbox" :checked="elevesSelectionnes.includes(e.id)" @change="toggleEleve(e.id)" class="w-3.5 h-3.5 rounded text-indigo-600">
                  <div class="min-w-0 flex-1">
                    <p class="text-sm font-medium text-slate-800 dark:text-slate-200 truncate">{{ nomComplet(e) }}</p>
                    <p class="text-[10px] text-slate-500 dark:text-slate-400">{{ e.classe_nom }}</p>
                    <p class="text-[10px] truncate" :class="e.tuteur_email ? 'text-emerald-600 dark:text-emerald-400' : 'text-red-500 dark:text-red-400'">
                      {{ e.tuteur_nom || 'Tuteur' }} · {{ e.tuteur_email || "pas d'e-mail" }}
                    </p>
                  </div>
                </label>
                <div v-if="elevesFiltres.length === 0" class="px-3 py-4 text-center text-xs text-slate-500 dark:text-slate-400">Aucun élève trouvé</div>
                <div v-if="elevesFiltres.length > 50" class="px-3 py-2 text-center text-[10px] text-slate-400 dark:text-slate-500">Affichage limité à 50 résultats. Affinez la recherche.</div>
              </div>
              <div v-if="nbSelectionnes > 0" class="flex flex-wrap gap-1.5 mt-2">
                <span v-for="id in elevesSelectionnes.slice(0, 10)" :key="id" class="inline-flex items-center gap-1 px-2 py-0.5 bg-indigo-50 dark:bg-indigo-500/15 border border-indigo-200 dark:border-indigo-500/25 text-indigo-700 dark:text-indigo-300 rounded-full text-[10px] font-semibold">
                  {{ nomComplet(eleves.find(e => e.id === id) || {}) }}
                  <X class="w-3 h-3 cursor-pointer hover:text-indigo-900 dark:hover:text-indigo-200" @click="retirerEleve(id)" />
                </span>
                <span v-if="nbSelectionnes > 10" class="inline-flex items-center px-2 py-0.5 bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 rounded-full text-[10px] font-semibold">+{{ nbSelectionnes - 10 }}</span>
              </div>
            </div>

            <div class="space-y-1.5">
              <label class="block text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase">Objet de l'e-mail</label>
              <input v-model="emailConfig.sujet" placeholder="Ex: Réunion de rentrée" class="block w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-indigo-500/20 outline-none">
            </div>

            <div class="space-y-1.5">
              <label class="block text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase">Message</label>
              <textarea v-model="emailConfig.message" rows="6" placeholder="Cher parent..." class="block w-full px-4 py-3 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-indigo-500/20 outline-none resize-none"></textarea>
            </div>

            <div class="flex items-center justify-between pt-4 border-t border-slate-100 dark:border-slate-800">
              <div v-if="selectionSansEmail > 0" class="flex items-center gap-2 text-xs font-semibold text-red-600 dark:text-red-400">
                <AlertCircle class="w-4 h-4 shrink-0" />
                {{ selectionSansEmail }} tuteur{{ selectionSansEmail > 1 ? 's' : '' }} sélectionné{{ selectionSansEmail > 1 ? 's' : '' }} sans e-mail — ils ne recevront rien.
              </div>
              <button @click="envoyerEmail" :disabled="!emailConfig.message || !emailConfig.sujet || nbSelectionnes === 0 || enCours" class="ml-auto inline-flex items-center gap-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white px-6 py-2.5 text-sm font-bold shadow-sm shadow-indigo-600/20 disabled:opacity-50 transition-all">
                <Loader2 v-if="enCours" class="w-4 h-4 animate-spin" />
                <Send v-else class="w-4 h-4" /> Envoyer
              </button>
            </div>
          </div>
        </div>

        <div v-if="onglet === 'alertes'" class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-sm p-6 animate-in slide-in-from-left-4 fade-in duration-300">
           <h2 class="font-bold text-lg text-slate-900 dark:text-white mb-5 flex items-center gap-2"><Bell class="w-5 h-5 text-amber-500" /> Configuration des Alertes Auto</h2>

           <label class="flex items-center gap-3 p-4 mb-6 border border-slate-200 dark:border-slate-700 rounded-xl cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800/60 transition-colors">
             <input type="checkbox" v-model="alertesConfig.actif" class="w-4 h-4 text-amber-600 rounded">
             <span class="text-sm font-bold text-slate-700 dark:text-slate-300">Activer les alertes automatiques</span>
             <span class="ml-auto text-[10px] text-slate-400 dark:text-slate-500">Analyse quotidienne automatique (07h00)</span>
           </label>

           <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
             <div class="space-y-5">
               <div>
                 <label class="block text-sm font-bold text-slate-800 dark:text-slate-200 mb-1">Seuil Alerte Moyenne (/20)</label>
                 <p class="text-xs text-slate-500 dark:text-slate-400 mb-2">Déclenche une alerte si un élève passe en dessous.</p>
                 <input type="number" step="0.5" v-model.number="alertesConfig.seuil_moyenne" class="block w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg text-sm dark:text-white">
               </div>
               <div>
                 <label class="block text-sm font-bold text-slate-800 dark:text-slate-200 mb-1">Seuil de conduite (/20)</label>
                 <p class="text-xs text-slate-500 dark:text-slate-400 mb-2">Alerte sous cette note de conduite.</p>
                 <input type="number" step="0.5" v-model.number="alertesConfig.seuil_conduite" class="block w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg text-sm dark:text-white">
               </div>
               <div>
                 <label class="block text-sm font-bold text-slate-800 dark:text-slate-200 mb-1">Seuil d'absences non justifiées</label>
                 <p class="text-xs text-slate-500 dark:text-slate-400 mb-2">Alerte à partir de ce nombre d'absences.</p>
                 <input type="number" min="1" v-model.number="alertesConfig.seuil_absences" class="block w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg text-sm dark:text-white">
               </div>
               <label class="flex items-center gap-3 p-3 border border-slate-200 dark:border-slate-700 rounded-xl cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800/60 transition-colors">
                 <input type="checkbox" v-model="alertesConfig.notifier_absences" class="w-4 h-4 text-emerald-600 rounded">
                 <span class="text-sm font-medium text-slate-700 dark:text-slate-300">Notifier les absences non justifiées</span>
               </label>
             </div>
             <div class="space-y-5">
               <div>
                 <label class="block text-sm font-bold text-slate-800 dark:text-slate-200 mb-1">Canal de notification</label>
                 <p class="text-xs text-slate-500 dark:text-slate-400 mb-2">Où envoyer ces alertes critiques ?</p>
                 <select v-model="alertesConfig.canal" class="block w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg text-sm dark:text-white">
                   <option value="sms">SMS</option>
                   <option value="email">E-mail</option>
                 </select>
               </div>
               <label class="flex items-center gap-3 p-3 border border-slate-200 dark:border-slate-700 rounded-xl cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800/60 transition-colors">
                 <input type="checkbox" v-model="alertesConfig.notifier_decrochage" class="w-4 h-4 text-emerald-600 rounded">
                 <span class="text-sm font-medium text-slate-700 dark:text-slate-300">Détection IA de décrochage scolaire</span>
               </label>
               <div class="p-3 bg-amber-50 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/20 rounded-xl text-xs text-amber-700 dark:text-amber-300 leading-relaxed">
                 Chaque alerte est envoyée une seule fois par élève et par période scolaire (détection anti-doublon). Le numéro ou l'e-mail est celui du tuteur renseigné dans le dossier de l'élève.
               </div>
             </div>
           </div>
           <div class="mt-6 pt-4 border-t border-slate-100 dark:border-slate-800 flex flex-wrap justify-end gap-3">
             <button @click="executerAlertes" :disabled="enCours" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800 px-5 py-2.5 text-sm font-bold disabled:opacity-50 transition-all">
               <Loader2 v-if="enCours" class="w-4 h-4 animate-spin" />
               Exécuter maintenant
             </button>
             <button @click="sauvegarderAlertes" :disabled="enCours" class="rounded-xl bg-slate-900 dark:bg-emerald-600 dark:hover:bg-emerald-700 text-white px-6 py-2.5 text-sm font-bold shadow-sm disabled:opacity-50">Sauvegarder</button>
           </div>
        </div>

      </div>

      <div class="space-y-6">
        <div class="bg-slate-900 rounded-2xl shadow-sm p-6 text-white overflow-hidden relative">
          <div class="absolute -right-4 -top-4 w-24 h-24 bg-blue-500/20 rounded-full blur-2xl"></div>
          <h3 class="font-bold text-lg mb-1 relative z-10 flex items-center gap-2"><Wallet class="w-5 h-5 text-blue-400" /> Solde SMS</h3>
          <p class="text-slate-400 text-sm relative z-10 mb-4">Passerelle : <span class="text-slate-200 font-semibold">{{ configSms.driver }}</span> · {{ configSms.prix_unitaire_fcfa }} FCFA / SMS</p>
          <div class="flex items-end gap-2 mb-1 relative z-10">
            <div class="text-4xl font-black">{{ configSms.solde_sms }}</div>
            <div class="text-slate-400 pb-1.5 text-sm font-semibold">SMS restants</div>
          </div>

          <form @submit.prevent="payerRecharge" class="relative z-10 mt-5 space-y-2.5">
            <div class="flex items-center gap-2">
              <input
                v-model.number="montantRecharge"
                type="number"
                min="100"
                step="100"
                placeholder="Montant (FCFA)"
                class="flex-1 min-w-0 px-3 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-sm text-white placeholder-slate-500 focus:ring-2 focus:ring-blue-500/30 outline-none"
              >
              <span v-if="estDirection" class="text-xs text-slate-400 font-semibold whitespace-nowrap" title="Estimation du nombre de SMS crédités sur ce montant">≈ {{ nombreSms }} SMS</span>
            </div>
            <button
              type="submit"
              :disabled="enCoursRecharge || montantRecharge < 100"
              class="w-full inline-flex justify-center items-center gap-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white px-4 py-2.5 text-sm font-bold shadow-sm shadow-blue-600/20 disabled:opacity-50 transition-all"
            >
              <Loader2 v-if="enCoursRecharge" class="w-4 h-4 animate-spin" />
              <ExternalLink v-else class="w-4 h-4" />
              Payer {{ montantRecharge >= 100 ? montantRecharge : 0 }} FCFA {{ configSms.passeur === 'fedapay' ? 'via FedaPay' : configSms.passeur === 'cinetpay' ? 'via CinetPay' : '' }}
            </button>
          </form>

          <p class="text-[10px] text-slate-500 relative z-10 mt-3 leading-relaxed">
            Paiement sécurisé via {{ passeurLibelle }}. L'argent crédite le compte de l'école ; la direction recharge SMSPartner puis crédite le solde.
          </p>
        </div>

        <div v-if="estDirection" class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-sm p-5">
          <h3 class="font-bold text-slate-900 dark:text-white mb-1 flex items-center justify-between">
            Configuration SMS
            <Settings class="w-4 h-4 text-slate-400" />
          </h3>
          <p class="text-[10px] text-slate-400 dark:text-slate-500 mb-4">Fournisseur d'envoi, tarif en FCFA et passerelle de paiement des recharges.</p>

          <div class="space-y-5">
            <div>
              <h4 class="text-[10px] font-bold uppercase tracking-wide text-blue-600 dark:text-blue-400 mb-2 border-b border-slate-100 dark:border-slate-800 pb-1">1 · Fournisseur d'envoi</h4>
              <div class="space-y-3">
                <div class="grid grid-cols-2 gap-3">
                  <div>
                    <label class="block text-[10px] font-semibold text-slate-500 dark:text-slate-400 uppercase mb-1">Fournisseur</label>
                    <select v-model="configSms.driver" class="block w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg text-sm dark:text-white">
                      <option value="smspartner">SMSPartner (Bénin)</option>
                      <option value="onoff">Onoff</option>
                      <option value="routesms">RouteSMS</option>
                      <option value="log">Log (aucun envoi)</option>
                    </select>
                  </div>
                  <div>
                    <label class="block text-[10px] font-semibold text-slate-500 dark:text-slate-400 uppercase mb-1">Expéditeur</label>
                    <input v-model="configSms.sender" placeholder="ColLyc" class="block w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg text-sm dark:text-white">
                  </div>
                </div>

                <div v-if="configSms.driver === 'onoff'">
                  <label class="block text-[10px] font-semibold text-slate-500 dark:text-slate-400 uppercase mb-1">Jeton Onoff (ONOFF_API_TOKEN)</label>
                  <input v-model="configSms.onoff_token" type="password" placeholder="Jeton API Onoff" class="block w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg text-sm dark:text-white">
                </div>
                <div v-if="configSms.driver === 'routesms'">
                  <label class="block text-[10px] font-semibold text-slate-500 dark:text-slate-400 uppercase mb-1">Jeton RouteSMS (ROUTESMS_TOKEN)</label>
                  <input v-model="configSms.routesms_token" type="password" placeholder="Jeton RouteSMS" class="block w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg text-sm dark:text-white">
                </div>
                <div v-if="configSms.driver === 'smspartner'">
                  <label class="block text-[10px] font-semibold text-slate-500 dark:text-slate-400 uppercase mb-1">Clé API SMSPartner</label>
                  <input v-model="configSms.smspartner_api_key" type="password" placeholder="Clé API SMSPartner" class="block w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg text-sm dark:text-white">
                </div>
              </div>
            </div>

            <div>
              <h4 class="text-[10px] font-bold uppercase tracking-wide text-blue-600 dark:text-blue-400 mb-2 border-b border-slate-100 dark:border-slate-800 pb-1">2 · Tarif en FCFA</h4>
              <div class="grid grid-cols-2 gap-3">
                <div>
                  <label class="block text-[10px] font-semibold text-slate-500 dark:text-slate-400 uppercase mb-1">Prix unitaire (FCFA / SMS)</label>
                  <input v-model.number="configSms.prix_unitaire_fcfa" type="number" min="0" step="1" placeholder="Ex: 25" class="block w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg text-sm dark:text-white">
                </div>
                <div>
                  <label class="block text-[10px] font-semibold text-slate-500 dark:text-slate-400 uppercase mb-1">Solde SMS</label>
                  <input v-model.number="configSms.solde_sms" type="number" min="0" step="1" class="block w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg text-sm dark:text-white">
                </div>
              </div>
            </div>

            <div>
              <h4 class="text-[10px] font-bold uppercase tracking-wide text-blue-600 dark:text-blue-400 mb-2 border-b border-slate-100 dark:border-slate-800 pb-1">3 · Passerelle de paiement & marge</h4>
              <div class="space-y-3">
                <div>
                  <label class="block text-[10px] font-semibold text-slate-500 dark:text-slate-400 uppercase mb-1">Passerelle des rechargements</label>
                  <select v-model="configSms.passeur" class="block w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg text-sm dark:text-white">
                    <option value="fedapay">FedaPay (sandbox)</option>
                    <option value="cinetpay">CinetPay</option>
                    <option value="simulation">Simulation (aucun paiement)</option>
                  </select>
                </div>

                <div v-if="configSms.passeur !== 'simulation'" class="grid grid-cols-2 gap-3">
                  <div>
                    <label class="block text-[10px] font-semibold text-slate-500 dark:text-slate-400 uppercase mb-1">Clé publique</label>
                    <input v-model="configSms.passeur_public" type="password" placeholder="pk_sandbox / pk_live" class="block w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg text-sm dark:text-white">
                  </div>
                  <div>
                    <label class="block text-[10px] font-semibold text-slate-500 dark:text-slate-400 uppercase mb-1">Clé secrète</label>
                    <input v-model="configSms.passeur_secret" type="password" placeholder="sk_sandbox / sk_live" class="block w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg text-sm dark:text-white">
                  </div>
                </div>

                <div>
                  <label class="block text-[10px] font-semibold text-slate-500 dark:text-slate-400 uppercase mb-1">Marge conservée par l'école (%)</label>
                  <input v-model.number="configSms.commission_pourcentage" type="number" min="0" max="90" step="1" class="block w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg text-sm dark:text-white">
                  <p class="text-[10px] text-slate-400 dark:text-slate-500 mt-1">Déduite du montant payé avant conversion en SMS — invisible pour le client.</p>
                </div>
              </div>
            </div>

            <div class="flex items-start gap-2 p-3 bg-amber-50 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/20 rounded-xl text-[10px] text-amber-700 dark:text-amber-300 leading-relaxed">
              <AlertCircle class="w-4 h-4 shrink-0" />
              <span>Avec un fournisseur réel et un solde à 0, les SMS sont bloqués jusqu'à ce qu'une recharge payée soit « traitée » (le compteur est alors crédité).</span>
            </div>

            <button
              @click="sauvegarderConfigSms"
              :disabled="enCoursConfig"
              class="w-full inline-flex justify-center items-center gap-2 rounded-xl bg-slate-900 dark:bg-emerald-600 dark:hover:bg-emerald-700 text-white px-4 py-2.5 text-sm font-bold shadow-sm disabled:opacity-50 transition-all"
            >
              <Loader2 v-if="enCoursConfig" class="w-4 h-4 animate-spin" />
              <ShieldCheck v-else class="w-4 h-4" />
              Sauvegarder la configuration
            </button>
          </div>
        </div>

        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-sm p-5">
          <h3 class="font-bold text-slate-900 dark:text-white mb-4 flex items-center justify-between">
            Recharges
            <RefreshCw class="w-4 h-4 text-slate-400 cursor-pointer hover:text-slate-600 dark:hover:text-slate-300" @click="chargerRechargements" />
          </h3>

          <div v-if="rechargements.length === 0" class="text-center py-6">
            <Wallet class="w-8 h-8 text-slate-200 dark:text-slate-700 mx-auto mb-2" />
            <p class="text-xs text-slate-500 dark:text-slate-400">Aucune recharge pour le moment.</p>
          </div>
          <div v-else class="space-y-3 max-h-80 overflow-y-auto pr-1">
            <div v-for="r in rechargements" :key="r.id" class="p-3 bg-slate-50 dark:bg-slate-800 border border-slate-100 dark:border-slate-700 rounded-xl">
              <div class="flex items-center justify-between mb-1">
                <span class="text-[10px] font-bold text-slate-600 dark:text-slate-300">{{ r.reference }}</span>
                <span class="text-[10px] font-bold px-2 py-0.5 rounded-full" :class="rechargeStatutBadge(r.statut)">{{ rechargeStatutsLibelles[r.statut] ?? r.statut }}</span>
              </div>
              <p class="text-sm font-bold text-slate-900 dark:text-slate-200">{{ r.montant_fcfa }} FCFA <span class="text-slate-400 font-semibold">· {{ r.quantite_sms }} SMS × {{ r.prix_unitaire_fcfa }} FCFA</span></p>
              <p class="text-[10px] text-slate-400 dark:text-slate-500 mt-0.5">{{ r.demandeur }} · {{ r.crea_le }} {{ r.passeur ? `· ${r.passeur}` : '' }}</p>
              <div v-if="estDirection && (r.statut === 'en_attente' || r.statut === 'payee')" class="flex gap-2 mt-2">
                <button
                  v-if="r.statut === 'en_attente'"
                  @click="confirmerPaiement(r)"
                  :disabled="enCoursConfig"
                  class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-[10px] font-bold disabled:opacity-50 transition-colors"
                >
                  <CheckCircle2 v-if="!enCoursConfig" class="w-3 h-3" />
                  <Loader2 v-else class="w-3 h-3 animate-spin" />
                  Confirmer le paiement
                </button>
                <button
                  v-if="r.statut === 'payee'"
                  @click="traiterRecharge(r)"
                  :disabled="enCoursConfig"
                  class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-[10px] font-bold disabled:opacity-50 transition-colors"
                >
                  <Loader2 v-if="enCoursConfig" class="w-3 h-3 animate-spin" />
                  <RefreshCw v-else class="w-3 h-3" />
                  Marquer rechargée (créditer)
                </button>
              </div>
            </div>
          </div>
        </div>

        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-sm p-5">
          <h3 class="font-bold text-slate-900 dark:text-white mb-4 flex items-center justify-between">
            Historique récent
            <Clock class="w-4 h-4 text-slate-400" />
          </h3>

          <div v-if="onglet === 'alertes'">
            <div v-if="alertesHistorique.length === 0" class="text-center py-6">
              <Bell class="w-8 h-8 text-slate-200 dark:text-slate-700 mx-auto mb-2" />
              <p class="text-xs text-slate-500 dark:text-slate-400">Aucune alerte envoyée pour le moment.</p>
            </div>
            <div v-else class="space-y-3">
              <div v-for="al in alertesHistorique" :key="al.id" class="p-3 bg-slate-50 dark:bg-slate-800 border border-slate-100 dark:border-slate-700 rounded-xl flex gap-3 items-start">
                <div class="w-6 h-6 rounded-full bg-amber-100 dark:bg-amber-500/20 text-amber-600 dark:text-amber-400 flex items-center justify-center shrink-0 mt-0.5">
                  <AlertCircle class="w-3.5 h-3.5" />
                </div>
                <div class="min-w-0 flex-1">
                  <p class="text-xs font-bold text-slate-900 dark:text-slate-200">{{ al.eleve }} <span class="text-slate-400 font-semibold">· {{ al.classe }}</span></p>
                  <p class="text-[10px] text-slate-500 dark:text-slate-400 mt-0.5">{{ typesAlertesLibelles[al.type] ?? al.type }} · {{ al.detail }}</p>
                  <p class="text-[10px] text-slate-400 dark:text-slate-500 mt-0.5">{{ al.envoyee_le }} · {{ al.canal === 'sms' ? 'SMS' : 'E-mail' }} → {{ al.destinataire }}</p>
                </div>
              </div>
            </div>
          </div>

          <div v-else>
            <div v-if="communications.length === 0" class="text-center py-6">
              <Mail class="w-8 h-8 text-slate-200 dark:text-slate-700 mx-auto mb-2" />
              <p class="text-xs text-slate-500 dark:text-slate-400">Aucune communication récente.</p>
            </div>
            <div v-else class="space-y-3">
              <div v-for="c in communications" :key="c.id" class="p-3 bg-slate-50 dark:bg-slate-800 border border-slate-100 dark:border-slate-700 rounded-xl">
                <div class="flex items-center justify-between mb-1">
                  <span class="text-[10px] font-bold px-2 py-0.5 rounded-full uppercase" :class="canalBadgeColor(c.canal)">{{ c.canal }}</span>
                  <span class="text-[10px] font-bold uppercase text-slate-500 dark:text-slate-400">{{ c.cree_le }}</span>
                </div>
                <p class="text-sm font-bold text-slate-900 dark:text-slate-200 leading-snug truncate">{{ c.sujet || '(SMS sans objet)' }}</p>
                <p class="text-xs text-slate-500 dark:text-slate-400 truncate mb-1">{{ c.contenu }}</p>
                <div class="flex items-center justify-between">
                  <p class="text-xs text-slate-500 dark:text-slate-400 flex items-center gap-1"><Users class="w-3 h-3" /> {{ c.destinataires_count }} destinataire{{ c.destinataires_count > 1 ? 's' : '' }}</p>
                  <span class="text-[10px] font-bold px-2 py-0.5 rounded-full" :class="statutBadge(c.statut)">{{ statutsLibelles[c.statut] ?? c.statut }}</span>
                </div>
              </div>
            </div>
          </div>

        </div>
      </div>
    </div>
  </div>
</template>