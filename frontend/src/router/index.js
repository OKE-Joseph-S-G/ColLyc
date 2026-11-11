import { createRouter, createWebHistory } from 'vue-router'
import { useAuth } from '../stores/auth.js'

const routes = [
  { path: '/login', name: 'login', component: () => import('../views/LoginView.vue'), meta: { publique: true } },
  { path: '/register', name: 'register', component: () => import('../views/RegisterView.vue'), meta: { publique: true } },
  { path: '/inscription-ecole', name: 'inscription-ecole', component: () => import('../views/InscriptionEcoleView.vue'), meta: { publique: true } },
  { path: '/plateforme', name: 'plateforme', component: () => import('../views/PlateformeView.vue') },
  { path: '/plateforme/statistiques', name: 'plateforme-statistiques', component: () => import('../views/PlateformeStatistiquesView.vue') },
  { path: '/plateforme/abonnements', name: 'plateforme-abonnements', component: () => import('../views/PlateformeAbonnementsView.vue') },
  { path: '/plateforme/sms', name: 'plateforme-sms', component: () => import('../views/PlateformeSmsView.vue') },
  { path: '/plateforme/essais', name: 'plateforme-essais', component: () => import('../views/PlateformeEssaisView.vue') },
  { path: '/plateforme/journal', name: 'plateforme-journal', component: () => import('../views/PlateformeJournalView.vue') },
  { path: '/plateforme/comptes', name: 'plateforme-comptes', component: () => import('../views/PlateformeComptesView.vue') },
  { path: '/plateforme/support', name: 'plateforme-support', component: () => import('../views/PlateformeSupportView.vue') },
  { path: '/changer-mot-de-passe', name: 'changer-mot-de-passe', component: () => import('../views/ChangerMotDePasseView.vue') },
  {
    path: '/espace',
    component: () => import('../views/EspaceParentView.vue'),
    children: [
      { path: '', name: 'espace', component: () => import('../views/parent/ParentTableauView.vue') },
      { path: 'bulletins', name: 'espace-bulletins', component: () => import('../views/parent/ParentBulletinsView.vue') },
      { path: 'scolarite', name: 'espace-scolarite', component: () => import('../views/parent/ParentScolariteView.vue') },
      { path: 'alertes', name: 'espace-alertes', component: () => import('../views/parent/ParentAlertesView.vue') },
      { path: 'recap', name: 'espace-recap', component: () => import('../views/parent/ParentRecapView.vue') },
      { path: 'palmares', name: 'espace-palmares', component: () => import('../views/parent/ParentPalmaresView.vue') },
    ],
  },
  { path: '/espace-prof', name: 'espace-prof', component: () => import('../views/EspaceProfView.vue') },
  { path: '/espace-prof/cours', name: 'espace-prof-cours', component: () => import('../views/ProfCoursView.vue') },
  {
    path: '/espace-comptable',
    component: () => import('../views/EspaceComptableView.vue'),
    children: [
      { path: '', name: 'espace-comptable', component: () => import('../views/comptable/ComptableTableauView.vue') },
      { path: 'encaissements', name: 'espace-comptable-encaissements', component: () => import('../views/comptable/ComptableEncaissementsView.vue') },
      { path: 'impayes', name: 'espace-comptable-impayes', component: () => import('../views/comptable/ComptableImpayesView.vue') },
      { path: 'depenses', name: 'espace-comptable-depenses', component: () => import('../views/comptable/ComptableDepensesView.vue') },
    ],
  },
  { path: '/calendrier', name: 'calendrier', component: () => import('../views/CalendrierScolaireView.vue') },
  { path: '/emploi-du-temps', name: 'emploi-du-temps', component: () => import('../views/EmploiDuTempsView.vue') },
  { path: '/', name: 'accueil-public', component: () => import('../views/LandingView.vue'), meta: { publique: true } },
  { path: '/tableau-de-bord', name: 'dashboard', component: () => import('../views/DashboardView.vue') },
  { path: '/dashboard', redirect: '/tableau-de-bord' },
  { path: '/eleves', name: 'eleves', component: () => import('../views/ElevesView.vue') },
  { path: '/enseignants', name: 'enseignants', component: () => import('../views/EnseignantsView.vue') },
  { path: '/classes', name: 'classes', component: () => import('../views/ClassesView.vue') },
  { path: '/notes', name: 'notes', component: () => import('../views/NotesView.vue') },
  { path: '/fiche-de-notes', name: 'fiche-de-notes', component: () => import('../views/FicheDeNotesView.vue') },
  { path: '/bulletins', name: 'bulletins', component: () => import('../views/BulletinsView.vue') },
  { path: '/classements', name: 'classements', component: () => import('../views/ClassementsView.vue') },
  { path: '/analyse-ia', name: 'analyse-ia', component: () => import('../views/AnalyseIaView.vue') },
  { path: '/import', name: 'import', component: () => import('../views/ImportExportView.vue') },
  { path: '/scolarite', name: 'scolarite', component: () => import('../views/ScolariteView.vue') },
  { path: '/deliberation', name: 'deliberation', component: () => import('../views/DeliberationView.vue') },
  { path: '/communication', name: 'communication', component: () => import('../views/CommunicationView.vue') },
  { path: '/messagerie', name: 'messagerie', component: () => import('../views/AnnoncesView.vue') },
  { path: '/profil', name: 'profil', component: () => import('../views/ProfilView.vue') },
  { path: '/orchestrateur', name: 'orchestrateur', component: () => import('../views/OrchestrateurView.vue') },
  { path: '/etablissement', name: 'etablissement', component: () => import('../views/EtablissementView.vue') },
  { path: '/comptes-ecole', name: 'comptes-ecole', component: () => import('../views/ComptesEcoleView.vue') },
  { path: '/validation-notes', name: 'validation-notes', component: () => import('../views/ValidationNotesView.vue') },
  { path: '/support', name: 'support', component: () => import('../views/SupportView.vue') },
]

export const router = createRouter({
  history: createWebHistory(),
  routes,
})

router.beforeEach((vers) => {
  const { state, connecte, accueil, estParent, estPlateforme, estComptable } = useAuth()

  if (!vers.meta.publique && !connecte()) return { name: 'login' }

  // L'accueil commercial reste accessible aux visiteurs ; un compte déjà
  // connecté n'a rien à y faire et retourne directement dans son espace.
  if (vers.name === 'accueil-public' && connecte()) return accueil()

  if (connecte() && state.user?.doit_changer_mot_de_passe && vers.name !== 'changer-mot-de-passe' && vers.name !== 'login' && !vers.meta.publique) {
    return { name: 'changer-mot-de-passe' }
  }

  if (vers.name === 'changer-mot-de-passe' && connecte() && !state.user?.doit_changer_mot_de_passe) {
    return accueil()
  }

  if (vers.name === 'login' && connecte()) return accueil()

  // L'administration plateforme ne voit que sa console : tout écran scolaire
  // lui renverrait un 403 de l'API, autant ne pas l'y laisser arriver.
  if (estPlateforme() && vers.meta.publique !== true && !vers.path.startsWith('/plateforme') && vers.name !== 'profil' && vers.name !== 'changer-mot-de-passe') {
    return { name: 'plateforme' }
  }

  if (!estPlateforme() && vers.path.startsWith('/plateforme')) return accueil()

  // L'espace famille est éclaté en plusieurs écrans : ils forment un même
  // périmètre, reconnu ici par le préfixe d'adresse.
  const estEspaceParent = vers.path === '/espace' || vers.path.startsWith('/espace/')

  if (estParent() && !estEspaceParent && vers.name !== 'messagerie' && vers.name !== 'profil' && vers.name !== 'changer-mot-de-passe') {
    return { name: 'espace' }
  }

  // L'espace comptable est éclaté en plusieurs écrans : ils forment un même
  // périmètre, reconnu ici par le préfixe d'adresse.
  const estEspaceComptable = vers.path === '/espace-comptable' || vers.path.startsWith('/espace-comptable/')

  // Le comptable n'a pas à ouvrir les écrans pédagogiques : son périmètre est
  // la caisse. L'API lui ferme déjà ces routes, autant ne pas l'y conduire.
  if (estComptable() && !estEspaceComptable && vers.name !== 'profil' && vers.name !== 'changer-mot-de-passe') {
    return { name: 'espace-comptable' }
  }

  if (estEspaceComptable && !['comptable', 'directeur'].includes(state.user?.role)) return accueil()

  if (!estParent() && estEspaceParent) return accueil()
})