<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { RouterLink, RouterView, useRoute } from 'vue-router'
import { AnimatePresence, motion, LayoutGroup } from 'motion-v'
import { useAuth } from './stores/auth.js'
import { api } from './services/api.js'
import ToastProvider from './components/ui/ToastProvider.vue'
import {
  LayoutDashboard, Users, School, PenTool, FileText, Trophy,
  LogOut, Bell, Search, Menu, ChevronDown, X,
  UploadCloud, GraduationCap, Send, Settings, Sun, Moon,
  School as SchoolLogo, Sparkles, Wallet,
  Info, AlertTriangle, XCircle, CheckCircle2, CheckCheck,
  ClipboardList, UserCheck, UserPlus, CalendarDays, ListChecks, CalendarClock,
  Building2, BarChart3, CreditCard, Clock, History, UserCog, LifeBuoy,
  ClipboardCheck, MessageSquare, PanelLeftClose, PanelLeftOpen,
  Receipt, TrendingDown, FileCheck,
} from '@lucide/vue'

const { state, logout, connecte, estPlateforme } = useAuth()
const route = useRoute()

const sidebarOpen = ref(false)
const sidebarReplie = ref(false)
const isDark = ref(false)
const userMenuOpen = ref(false)
const mainZone = ref(null)

const notifications = ref([])
const notifNonLues = ref(0)
const notifOuvert = ref(false)
let rafraichissementNotifs = null

function toggleTheme () {
  isDark.value = !isDark.value
  document.documentElement.classList.toggle('dark', isDark.value)
  localStorage.setItem('theme', isDark.value ? 'dark' : 'light')
}

// Replier le menu laisse un rail d'icônes : la colonne principale gagne de la
// place, et le repère de l'école qui pilote reste visible.
function basculerSidebar () {
  sidebarReplie.value = !sidebarReplie.value
  localStorage.setItem('sidebar', sidebarReplie.value ? 'replie' : 'deplie')
}

onMounted(() => {
  const pref = localStorage.getItem('theme')
  const systeme = window.matchMedia('(prefers-color-scheme: dark)').matches
  isDark.value = pref ? pref === 'dark' : systeme
  document.documentElement.classList.toggle('dark', isDark.value)

  sidebarReplie.value = localStorage.getItem('sidebar') === 'replie'

  rafraichissementNotifs = setInterval(async () => {
    // La plateforme reçoit aussi des notifications (demandes de réabonnement,
    // tickets) : sa cloche doit battre comme celle des écoles.
    if (!connecte() || notifOuvert.value) return
    try {
      const compte = await api.get('/notifications/non-lues')
      notifNonLues.value = compte.nombre ?? 0
    } catch { /* silencieux */ }
  }, 30000)

  // Compter les non lues dès l'ouverture : la cloche ne doit pas afficher 0
  // pendant les trente premières secondes.
  if (connecte()) chargerNotifications()
})

onBeforeUnmount(() => {
  if (rafraichissementNotifs) clearInterval(rafraichissementNotifs)
})

watch(() => route.path, () => {
  if (mainZone.value) mainZone.value.scrollTop = 0
  userMenuOpen.value = false
  notifOuvert.value = false
})

async function chargerNotifications () {
  try {
    const [liste, compte] = await Promise.all([
      api.get('/notifications'),
      api.get('/notifications/non-lues'),
    ])
    notifications.value = liste.data ?? []
    notifNonLues.value = compte.nombre ?? 0
  } catch { /* silencieux */ }
}

function basculerNotifications () {
  notifOuvert.value = !notifOuvert.value
  if (notifOuvert.value) chargerNotifications()
}

async function marquerNotifLue (n) {
  if (n.lue) return
  try {
    await api.post(`/notifications/${n.id}/lue`)
    n.lue = true
    notifNonLues.value = Math.max(0, notifNonLues.value - 1)
  } catch { /* silencieux */ }
}

async function toutMarquerLu () {
  if (notifNonLues.value === 0) return
  try {
    await api.post('/notifications/lues-toutes')
    notifications.value.forEach((n) => { n.lue = true })
    notifNonLues.value = 0
  } catch { /* silencieux */ }
}

const iconesNotifications = {
  bell: Bell,
  'file-text': FileText,
  'user-plus': UserPlus,
  'user-check': UserCheck,
}

const typesNotifications = {
  succes: 'succes',
  success: 'succes',
  alerte: 'alerte',
  warning: 'alerte',
  danger: 'danger',
  error: 'danger',
  info: 'info',
}

function styleNotification (n) {
  const styles = {
    succes: { classes: 'bg-emerald-100 dark:bg-emerald-500/10 text-emerald-600 dark:text-emerald-400', icone: CheckCircle2 },
    alerte: { classes: 'bg-amber-100 dark:bg-amber-500/10 text-amber-600 dark:text-amber-400', icone: AlertTriangle },
    danger: { classes: 'bg-red-100 dark:bg-red-500/10 text-red-600 dark:text-red-400', icone: XCircle },
  }

  const style = styles[typesNotifications[n.type] ?? 'info']
    ?? { classes: 'bg-blue-100 dark:bg-blue-500/10 text-blue-600 dark:text-blue-400', icone: Info }

  return { ...style, icone: iconesNotifications[n.icone] ?? style.icone }
}

const estEnseignant = computed(() => state.user?.role === 'enseignant')
const estComptable = computed(() => state.user?.role === 'comptable')

// État d'abonnement transmis à la connexion. Une école bloquée doit comprendre
// pourquoi elle ne peut plus saisir : un 403 sur chaque bouton, sans explication
// à l'écran, se traduit en appels au support plutôt qu'en règlements.
const abonnement = computed(() => state.user?.abonnement ?? null)

// Raison d'un accès en lecture seule : blocage, suspension ou essai terminé.
// Le message vient du serveur, c'est lui qui connaît la raison exacte.
const raisonRestriction = computed(() => abonnement.value?.raison ?? null)

// Plafond atteint : l'école peut encore travailler, mais plus inscrire d'élève.
// distinct de la restriction, et moins grave : celui-là se débloule en changeant
// de plan.
const plafondAtteint = computed(() => {
  const a = abonnement.value

  return Boolean(a?.acces_ecriture) && a?.places_restantes === 0
})

const liens = computed(() => {
  // role_libelle est accentué ("Élève") : on compare le rôle canonique du store.
  const role = state.user?.role ?? ''
  const estParent = role === 'parent' || role === 'eleve'

  // L'administration ColLyc n'a aucun menu scolaire : ses seuls écrans portent
  // sur la flotte d'établissements.
  if (role === 'super_admin') {
    return [
      { vers: '/plateforme', label: 'Pilotage de la flotte', icone: LayoutDashboard },
      { vers: '/plateforme/statistiques', label: 'Statistiques & croissance', icone: BarChart3 },
      { vers: '/plateforme/abonnements', label: 'Abonnements & facturation', icone: CreditCard },
      { vers: '/plateforme/sms', label: 'Crédits SMS', icone: MessageSquare },
      { vers: '/plateforme/essais', label: 'Essais & relances', icone: Clock },
      { vers: '/plateforme/comptes', label: 'Comptes plateforme', icone: UserCog },
      { vers: '/plateforme/support', label: 'Support & tickets', icone: LifeBuoy },
      { vers: '/plateforme/journal', label: "Journal d'audit", icone: History },
      { vers: '/profil', label: 'Mon profil', icone: Settings },
    ]
  }

  if (estParent) {
    return [
      { vers: '/espace', label: 'Mes enfants', icone: Users },
      { vers: '/espace/bulletins', label: 'Bulletins', icone: FileText },
      { vers: '/espace/scolarite', label: 'Scolarité', icone: Wallet },
      { vers: '/espace/alertes', label: 'Alertes', icone: AlertTriangle },
      { vers: '/espace/recap', label: 'Récap annuel', icone: FileCheck },
      { vers: '/espace/palmares', label: 'Palmarès', icone: Trophy },
      { separateur: true, label: 'Communication' },
      { vers: '/messagerie', label: 'Annonces', icone: MessageSquare },
      { separateur: true, label: 'Compte' },
      { vers: '/profil', label: 'Mon profil', icone: Settings },
    ]
  }

  // La caisse est un métier à part : le comptable ne voit ni notes, ni
  // bulletins, ni calendrier. Chaque écran de la caisse a son entrée ; les
  // actions « Encaisser » et « Dépense » restent dans l'en-tête de l'espace.
  if (estComptable.value) {
    return [
      { vers: '/espace-comptable', label: 'Tableau de bord', icone: LayoutDashboard },
      { vers: '/espace-comptable/encaissements', label: 'Encaissements', icone: Receipt },
      { vers: '/espace-comptable/impayes', label: 'Impayés', icone: AlertTriangle },
      { vers: '/espace-comptable/depenses', label: 'Dépenses', icone: TrendingDown },
      { separateur: true, label: 'Compte' },
      { vers: '/profil', label: 'Mon profil', icone: Settings },
    ]
  }

  const base = []
  if (!estEnseignant.value) {
    base.push({ vers: '/tableau-de-bord', label: 'Tableau de bord', icone: LayoutDashboard })
  } else {
    base.push({ vers: '/espace-prof', label: 'Espace Prof', icone: GraduationCap })
  }

  if (estEnseignant.value) {
    // Le prof voit uniquement ses outils de saisie, pas les menus de gestion direction
    base.push(
      { vers: '/eleves', label: 'Élèves', icone: Users },
      { vers: '/classes', label: 'Classes', icone: School },
      { vers: '/espace-prof/cours', label: 'Appel & cahier', icone: ListChecks },
      { vers: '/notes', label: 'Saisie des notes', icone: PenTool },
      { vers: '/fiche-de-notes', label: 'Ma fiche de notes', icone: ClipboardList },
      { vers: '/classements', label: 'Classements', icone: Trophy },
      { vers: '/analyse-ia', label: 'Analyse IA', icone: Sparkles },
      { vers: '/messagerie', label: 'Annonces', icone: MessageSquare },
    )
  } else {
    base.push(
      { vers: '/eleves', label: 'Élèves', icone: Users },
      { vers: '/classes', label: 'Classes', icone: School },
      { vers: '/notes', label: 'Saisie des notes', icone: PenTool },
      { vers: '/bulletins', label: 'Bulletins', icone: FileText },
      { vers: '/classements', label: 'Classements', icone: Trophy },
      { vers: '/analyse-ia', label: 'Analyse IA', icone: Sparkles },
      { vers: '/calendrier', label: 'Calendrier scolaire', icone: CalendarDays },
      { vers: '/emploi-du-temps', label: 'Emploi du temps', icone: CalendarClock },
      { separateur: true, label: 'Gestion' },
      { vers: '/enseignants', label: 'Enseignants', icone: UserCheck },
      // Créer un censeur relève de la direction seule : c'est le compte qui
      // valide les notes saisies par les profs.
      ...(role === 'directeur' ? [{ vers: '/comptes-ecole', label: 'Comptes de l\'école', icone: UserCog }] : []),
      ...(role === 'directeur' ? [{ vers: '/espace-comptable', label: 'Comptabilité', icone: Wallet }] : []),
      { vers: '/etablissement', label: 'Établissement', icone: Building2 },
      { vers: '/orchestrateur', label: 'Orchestrateur', icone: Settings },
      { vers: '/import', label: 'Import / Export', icone: UploadCloud },
      { vers: '/scolarite', label: 'Scolarité', icone: Wallet },
      // Les hausses > +2 points dorment ici tant que personne ne les tranche :
      // sans cet écran, les notes validées par les profs n'entrent jamais
      // dans les bulletins.
      ...(role === 'directeur' || role === 'censeur'
        ? [{ vers: '/validation-notes', label: 'Notes à valider', icone: ClipboardCheck }]
        : []),
      { vers: '/deliberation', label: 'Délibération', icone: GraduationCap },
      { vers: '/communication', label: 'Communication', icone: Send },
      { vers: '/messagerie', label: 'Annonces internes', icone: MessageSquare },
      { vers: '/support', label: 'Support', icone: LifeBuoy },
    )
  }
  return base
})

const initiale = computed(() => {
  const n = state.user?.nom_complet ?? state.user?.name ?? 'A'
  return n.charAt(0).toUpperCase()
})

// Les entrées de menu se comparent au chemin courant, sans tenir compte des
// filtres éventuels portés par l'adresse.
function estLienActif (lien) {
  return Boolean(lien.vers) && route.path === lien.vers
}

async function seDeconnecter () {
  await logout()
  window.location.href = '/login'
}
</script>

<template>
  <ToastProvider />

  <template v-if="connecte()">
    <div class="flex h-screen overflow-hidden bg-slate-50 dark:bg-slate-950 text-slate-900 dark:text-slate-100 transition-colors duration-300">

      <!-- Overlay mobile -->
      <AnimatePresence>
        <motion.div
          v-if="sidebarOpen"
          class="fixed inset-0 bg-slate-950/50 backdrop-blur-sm z-40 lg:hidden"
          :initial="{ opacity: 0 }"
          :animate="{ opacity: 1 }"
          :exit="{ opacity: 0 }"
          @click="sidebarOpen = false"
        />
      </AnimatePresence>

      <!-- Sidebar -->
      <motion.aside
        :initial="{ x: -280 }"
        :animate="{ x: 0 }"
        :transition="{ type: 'spring', stiffness: 120, damping: 20, delay: 0.05 }"
        :class="[
          sidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0',
          sidebarReplie ? 'lg:w-20' : 'lg:w-72',
        ]"
        class="fixed lg:static inset-y-0 left-0 z-50 w-72 transform transition-[transform,width] duration-300 ease-in-out shrink-0 flex flex-col border-r border-slate-800/80 bg-slate-950 text-slate-300"
      >
        <!-- Logo -->
        <div class="h-[4.5rem] flex items-center px-5 border-b border-slate-800/60 bg-slate-950/50" :class="sidebarReplie ? 'lg:px-0 lg:justify-center' : ''">
          <div class="flex items-center gap-3">
            <div class="relative">
              <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-emerald-500 to-teal-600 flex items-center justify-center shadow-lg shadow-emerald-500/30">
                <SchoolLogo class="w-5 h-5 text-white" />
              </div>
              <span class="absolute -right-0.5 -top-0.5 w-3 h-3 rounded-full bg-emerald-400 border-2 border-slate-950 animate-pulse"></span>
            </div>
            <div :class="sidebarReplie ? 'lg:hidden' : ''">
              <div class="text-xl font-black tracking-tight text-white leading-none">ColLyc<span class="text-emerald-400">.</span></div>
              <div class="text-[10px] text-slate-500 font-semibold uppercase tracking-widest mt-1">Scolarité Bénin</div>
            </div>
          </div>
          <button class="lg:hidden ml-auto p-2 text-slate-400 hover:text-white" @click="sidebarOpen = false">
            <X class="w-5 h-5" />
          </button>
        </div>

        <!-- Navigation -->
        <LayoutGroup>
          <nav class="flex-1 overflow-y-auto py-5 px-4 space-y-1 no-scrollbar">
            <template v-for="lien in liens" :key="lien.vers || lien.label">
              <div v-if="lien.separateur" class="px-3 pt-5 pb-1.5 mt-3 text-[10px] font-bold uppercase tracking-[0.18em] text-slate-600 border-t border-slate-800/60">
                <span :class="sidebarReplie ? 'lg:hidden' : ''">{{ lien.label }}</span>
              </div>
              <RouterLink
                v-else
                :to="lien.vers"
                class="relative flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition-colors"
                :class="[
                  estLienActif(lien) ? 'text-white' : 'text-slate-400 hover:text-slate-100 hover:bg-slate-800/50',
                  sidebarReplie ? 'lg:justify-center lg:px-0' : '',
                ]"
                @click="sidebarOpen = false"
              >
                <motion.span
                  v-if="estLienActif(lien)"
                  layoutId="nav-pill"
                  class="absolute inset-0 rounded-xl bg-gradient-to-r from-emerald-600/90 to-teal-600/80 shadow-lg shadow-emerald-600/30"
                  :transition="{ type: 'spring', stiffness: 400, damping: 32 }"
                />
                <component :is="lien.icone" class="w-5 h-5 shrink-0 relative z-10" :class="estLienActif(lien) ? 'text-white' : 'text-slate-500' " />
                <span class="relative z-10" :class="sidebarReplie ? 'lg:hidden' : ''">{{ lien.label }}</span>
                <Sparkles v-if="estLienActif(lien) && !sidebarReplie" class="w-3.5 h-3.5 relative z-10 ml-auto text-emerald-200/80" />
              </RouterLink>
            </template>

            <!-- Repli du menu : dernier élément de la liste, toujours visible -->
            <button
              type="button"
              class="sticky bottom-0 hidden lg:flex items-center gap-3 w-full px-3 pt-4 pb-2.5 rounded-xl text-sm font-medium text-slate-400 hover:text-slate-100 hover:bg-slate-800/50 bg-slate-950 border-t border-slate-800/60 transition-colors"
              :class="sidebarReplie ? 'justify-center px-0' : ''"
              :title="sidebarReplie ? 'Déplier le menu' : 'Replier le menu'"
              @click="basculerSidebar"
            >
              <component :is="sidebarReplie ? PanelLeftOpen : PanelLeftClose" class="w-5 h-5 shrink-0 text-slate-500" />
              <span :class="sidebarReplie ? 'hidden' : ''">Replier le menu</span>
            </button>
          </nav>
        </LayoutGroup>

        <!-- Bonus tableau d'honneur miniature -->
        <div v-if="state.user?.role !== 'super_admin'" class="mx-4 mb-4 rounded-2xl border border-emerald-500/20 bg-gradient-to-br from-emerald-600/15 to-teal-600/10 p-4" :class="sidebarReplie ? 'lg:hidden' : ''">
          <div class="text-[10px] font-bold uppercase tracking-widest text-emerald-500/80 mb-1">Année scolaire</div>
          <div class="text-white font-bold text-sm">2025 — 2026</div>
          <div class="text-[11px] text-slate-400 mt-0.5">Trimestre 1 · En cours</div>
        </div>

        <!-- Repère de la console plateforme -->
        <div v-else class="mx-4 mb-4 rounded-2xl border border-emerald-500/20 bg-gradient-to-br from-emerald-600/15 to-teal-600/10 p-4" :class="sidebarReplie ? 'lg:hidden' : ''">
          <div class="text-[10px] font-bold uppercase tracking-widest text-emerald-500/80 mb-1">Administration</div>
          <div class="text-white font-bold text-sm">ColLyc Platform</div>
          <div class="text-[11px] text-slate-400 mt-0.5">Pilotage des établissements</div>
        </div>
      </motion.aside>

      <!-- Zone principale -->
      <div class="flex-1 flex flex-col min-w-0 overflow-hidden">

        <!-- Header -->
        <header class="h-[4.5rem] shrink-0 glass-strong border-b border-slate-200/70 dark:border-slate-800/70 flex items-center gap-3 sm:gap-4 px-4 lg:px-8 sticky top-0 z-30">
          <motion.button
            class="lg:hidden p-2 text-slate-500 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800 rounded-xl"
            @click="sidebarOpen = true"
            :while-tap="{ scale: 0.9 }"
          >
            <Menu class="w-6 h-6" />
          </motion.button>

          <!-- Barre de recherche -->
          <div class="hidden md:flex items-center relative flex-1 max-w-md">
            <Search class="w-4 h-4 absolute left-3.5 text-slate-400" />
            <input
              type="text"
              placeholder="Rechercher un élève, une classe…"
              class="w-full pl-10 pr-4 py-2.5 rounded-xl bg-slate-100/70 dark:bg-slate-800/60 border border-transparent focus:border-emerald-400/40 text-sm placeholder-slate-400 dark:placeholder-slate-500 transition-all focus:bg-white dark:focus:bg-slate-800/90"
            >
            <kbd class="absolute right-3 text-[10px] font-bold text-slate-400 border border-slate-200 dark:border-slate-700 rounded-md px-1.5 py-0.5">⌘K</kbd>
          </div>

          <div class="ml-auto flex items-center gap-2 sm:gap-3">
            <!-- Badge IA -->
            <div class="hidden xl:flex items-center gap-2 text-[11px] font-bold text-emerald-600 dark:text-emerald-400 bg-emerald-100/70 dark:bg-emerald-500/10 border border-emerald-200/60 dark:border-emerald-500/20 rounded-full px-3 py-1.5">
              <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
              Radar IA actif
            </div>

            <!-- Thème -->
            <motion.button
              @click="toggleTheme"
              :while-hover="{ scale: 1.08 }"
              :while-tap="{ scale: 0.92 }"
              class="p-2.5 rounded-xl transition-colors"
              :class="isDark ? 'bg-amber-500/15 text-amber-400' : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300'"
            >
              <AnimatePresence mode="wait" :initial="false">
                <motion.span
                  :key="isDark ? 'sun' : 'moon'"
                  :initial="{ rotate: -120, opacity: 0 }"
                  :animate="{ rotate: 0, opacity: 1 }"
                  :exit="{ rotate: 120, opacity: 0 }"
                  :transition="{ type: 'spring', stiffness: 260, damping: 20 }"
                  class="block"
                >
                  <Sun v-if="isDark" class="w-5 h-5" />
                  <Moon v-else class="w-5 h-5" />
                </motion.span>
              </AnimatePresence>
            </motion.button>

            <!-- Notifications -->
            <div class="relative">
              <motion.button
                @click="basculerNotifications"
                :while-hover="{ scale: 1.08 }"
                :while-tap="{ scale: 0.92 }"
                class="relative p-2.5 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-300 transition-colors"
              >
                <Bell class="w-5 h-5" />
                <AnimatePresence :initial="false">
                  <motion.span
                    v-if="notifNonLues > 0"
                    key="notif-badge"
                    :initial="{ scale: 0, opacity: 0 }"
                    :animate="{ scale: 1, opacity: 1 }"
                    :exit="{ scale: 0, opacity: 0 }"
                    :transition="{ type: 'spring', stiffness: 500, damping: 18 }"
                    class="absolute -top-1 -right-1 min-w-[1.15rem] h-[1.15rem] px-1 rounded-full bg-red-500 border-2 border-white dark:border-slate-950 text-white text-[10px] font-black flex items-center justify-center"
                  >
                    {{ notifNonLues > 9 ? '9+' : notifNonLues }}
                  </motion.span>
                </AnimatePresence>
              </motion.button>

              <AnimatePresence>
                <motion.div
                  v-if="notifOuvert"
                  :initial="{ opacity: 0, y: -8, scale: 0.96 }"
                  :animate="{ opacity: 1, y: 0, scale: 1 }"
                  :exit="{ opacity: 0, y: -8, scale: 0.96, transition: { duration: 0.15 } }"
                  :transition="{ type: 'spring', stiffness: 400, damping: 30 }"
                  class="absolute right-0 mt-2 w-80 sm:w-96 rounded-2xl glass-strong border border-slate-200 dark:border-slate-700 shadow-xl z-50 overflow-hidden"
                >
                  <div class="flex items-center justify-between px-4 py-3 border-b border-slate-100 dark:border-slate-800">
                    <div class="font-black text-slate-900 dark:text-white text-sm flex items-center gap-2">
                      Notifications
                      <span v-if="notifNonLues > 0" class="text-[10px] font-black text-emerald-600 dark:text-emerald-400 bg-emerald-100 dark:bg-emerald-500/10 rounded-full px-2 py-0.5">{{ notifNonLues }} non lue(s)</span>
                    </div>
                    <motion.button
                      @click="toutMarquerLu"
                      :disabled="notifNonLues === 0"
                      :while-tap="{ scale: 0.95 }"
                      class="text-[11px] font-bold text-slate-500 dark:text-slate-400 hover:text-emerald-600 dark:hover:text-emerald-400 disabled:opacity-40 flex items-center gap-1"
                    >
                      <CheckCheck class="w-3.5 h-3.5" /> Tout lire
                    </motion.button>
                  </div>

                  <div class="max-h-[22rem] overflow-y-auto no-scrollbar">
                    <div v-if="notifications.length === 0" class="flex flex-col items-center gap-2 py-10">
                      <div class="w-12 h-12 rounded-2xl bg-slate-100 dark:bg-slate-800 flex items-center justify-center">
                        <Bell class="w-6 h-6 text-slate-400 dark:text-slate-500" />
                      </div>
                      <p class="text-sm font-bold text-slate-600 dark:text-slate-300">Aucune notification</p>
                      <p class="text-xs text-slate-400 dark:text-slate-500">Les événements scolaires apparaîtront ici.</p>
                    </div>

                    <AnimatePresence :initial="false">
                      <motion.button
                        v-for="n in notifications"
                        :key="n.id"
                        @click="marquerNotifLue(n)"
                        :initial="{ opacity: 0, y: 8 }"
                        :animate="{ opacity: 1, y: 0 }"
                        :exit="{ opacity: 0 }"
                        :transition="{ type: 'spring', stiffness: 300, damping: 26 }"
                        class="w-full flex items-start gap-3 px-4 py-3 text-left transition-colors"
                        :class="n.lue ? 'hover:bg-slate-50 dark:hover:bg-slate-800/50' : 'bg-emerald-50/60 dark:bg-emerald-500/5 hover:bg-emerald-50 dark:hover:bg-emerald-500/10'"
                      >
                        <span class="relative mt-0.5 shrink-0">
                          <span class="w-9 h-9 rounded-xl flex items-center justify-center" :class="styleNotification(n).classes">
                            <component :is="styleNotification(n).icone" class="w-[18px] h-[18px]" />
                          </span>
                          <span v-if="!n.lue" class="absolute -top-0.5 -right-0.5 w-2.5 h-2.5 rounded-full bg-emerald-500 border-2 border-white dark:border-slate-900"></span>
                        </span>
                        <span class="min-w-0 flex-1">
                          <span class="block text-sm font-bold text-slate-800 dark:text-slate-200 truncate">{{ n.titre }}</span>
                          <span class="block text-xs text-slate-500 dark:text-slate-400 mt-0.5 line-clamp-2">{{ n.message }}</span>
                          <span class="block text-[10px] font-bold text-slate-400 dark:text-slate-500 mt-1 uppercase tracking-wide">{{ n.cree_le }}</span>
                        </span>
                      </motion.button>
                    </AnimatePresence>
                  </div>
                </motion.div>
              </AnimatePresence>
            </div>

            <div class="h-8 w-px bg-slate-200 dark:bg-slate-800 hidden sm:block"></div>

            <!-- Menu utilisateur -->
            <div class="relative">
              <motion.button
                @click="userMenuOpen = !userMenuOpen"
                :while-hover="{ scale: 1.02 }"
                :while-tap="{ scale: 0.98 }"
                class="flex items-center gap-3 p-1.5 rounded-xl hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors"
              >
                <div class="w-9 h-9 rounded-full bg-gradient-to-br from-emerald-500 to-teal-600 text-white flex items-center justify-center font-black text-sm shadow-md shadow-emerald-600/30">
                  {{ initiale }}
                </div>
                <div class="hidden lg:block text-left">
                  <div class="text-sm font-bold leading-none pt-0.5">{{ state.user?.nom_complet ?? state.user?.name ?? 'Utilisateur' }}</div>
                  <div class="text-[11px] text-slate-400 mt-1">{{ state.user?.role_libelle ?? 'Direction' }}</div>
                </div>
                <motion.div :animate="{ rotate: userMenuOpen ? 180 : 0 }" :transition="{ type: 'spring', stiffness: 300 }">
                  <ChevronDown class="w-4 h-4 text-slate-400" />
                </motion.div>
              </motion.button>

              <AnimatePresence>
                <motion.div
                  v-if="userMenuOpen"
                  :initial="{ opacity: 0, y: -8, scale: 0.96 }"
                  :animate="{ opacity: 1, y: 0, scale: 1 }"
                  :exit="{ opacity: 0, y: -8, scale: 0.96, transition: { duration: 0.15 } }"
                  :transition="{ type: 'spring', stiffness: 400, damping: 30 }"
                  class="absolute right-0 mt-2 w-52 rounded-2xl glass-strong border border-slate-200 dark:border-slate-700 shadow-xl z-50 p-1.5"
                >
                  <RouterLink to="/profil" class="flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-sm text-slate-700 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors">
                    <Settings class="w-4 h-4" /> Mon profil
                  </RouterLink>
                  <div class="border-t border-slate-100 dark:border-slate-800 my-1"></div>
                  <button @click="seDeconnecter" class="w-full flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-sm text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-500/10 transition-colors">
                    <LogOut class="w-4 h-4" /> Se déconnecter
                  </button>
                </motion.div>
              </AnimatePresence>
            </div>
          </div>
        </header>

        <!-- Bandeau d'abonnement -->
        <div v-if="raisonRestriction || plafondAtteint" class="px-4 sm:px-6 lg:px-8 pt-4 shrink-0 space-y-2">
          <div
            v-if="raisonRestriction"
            class="max-w-7xl mx-auto flex items-start gap-3 rounded-2xl border border-red-200 dark:border-red-500/30 bg-red-50 dark:bg-red-500/10 px-4 py-3"
          >
            <AlertTriangle class="w-5 h-5 shrink-0 mt-0.5 text-red-600 dark:text-red-400" />
            <div class="min-w-0">
              <p class="text-sm font-black text-red-800 dark:text-red-300">
                {{ abonnement.statut_libelle }}
              </p>
              <p class="text-xs leading-relaxed text-red-700 dark:text-red-300/90 mt-0.5">
                {{ raisonRestriction.message }}
              </p>
            </div>
          </div>

          <div
            v-else
            class="max-w-7xl mx-auto flex items-start gap-3 rounded-2xl border border-amber-200 dark:border-amber-500/30 bg-amber-50 dark:bg-amber-500/10 px-4 py-3"
          >
            <AlertTriangle class="w-5 h-5 shrink-0 mt-0.5 text-amber-600 dark:text-amber-400" />
            <div class="min-w-0">
              <p class="text-sm font-black text-amber-900 dark:text-amber-300">
                Plan {{ abonnement.plan_libelle }} : plafond de {{ abonnement.plafond_eleves }} élèves atteint
              </p>
              <p class="text-xs leading-relaxed text-amber-800 dark:text-amber-300/90 mt-0.5">
                Vos {{ abonnement.eleves_actifs }} élèves sont enregistrés. La saisie reste possible,
                mais aucune inscription nouvelle n'est acceptée : contactez ColLyc pour changer de plan.
              </p>
            </div>
          </div>
        </div>

        <!-- Contenu avec transitions de page -->
        <main ref="mainZone" class="flex-1 overflow-y-auto p-4 sm:p-6 lg:p-8" @click="userMenuOpen = false; notifOuvert = false">
          <div class="max-w-7xl mx-auto">
            <RouterView v-slot="{ Component }">
              <motion.div
                :key="route.path"
                :initial="{ opacity: 0, y: 22 }"
                :animate="{ opacity: 1, y: 0 }"
                :transition="{ type: 'spring', stiffness: 160, damping: 24 }"
              >
                <component :is="Component" />
              </motion.div>
            </RouterView>
          </div>
        </main>
      </div>
    </div>
  </template>

  <!-- Écrans publics (login / register) -->
  <template v-else>
    <RouterView />
  </template>
</template>