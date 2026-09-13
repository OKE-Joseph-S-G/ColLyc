import { createRouter, createWebHistory } from 'vue-router'
import { useAuth } from '../stores/auth.js'

const routes = [
  { path: '/login', name: 'login', component: () => import('../views/LoginView.vue'), meta: { publique: true } },
  { path: '/register', name: 'register', component: () => import('../views/RegisterView.vue'), meta: { publique: true } },
  { path: '/changer-mot-de-passe', name: 'changer-mot-de-passe', component: () => import('../views/ChangerMotDePasseView.vue') },
  { path: '/espace', name: 'espace', component: () => import('../views/EspaceParentView.vue') },
  { path: '/espace-prof', name: 'espace-prof', component: () => import('../views/EspaceProfView.vue') },
  { path: '/', name: 'dashboard', component: () => import('../views/DashboardView.vue') },
  { path: '/eleves', name: 'eleves', component: () => import('../views/ElevesView.vue') },
  { path: '/enseignants', name: 'enseignants', component: () => import('../views/EnseignantsView.vue') },
  { path: '/classes', name: 'classes', component: () => import('../views/ClassesView.vue') },
  { path: '/notes', name: 'notes', component: () => import('../views/NotesView.vue') },
  { path: '/fiche-de-notes', name: 'fiche-de-notes', component: () => import('../views/FicheDeNotesView.vue') },
  { path: '/bulletins', name: 'bulletins', component: () => import('../views/BulletinsView.vue') },
  { path: '/classements', name: 'classements', component: () => import('../views/ClassementsView.vue') },
  { path: '/import', name: 'import', component: () => import('../views/ImportExportView.vue') },
  { path: '/scolarite', name: 'scolarite', component: () => import('../views/ScolariteView.vue') },
  { path: '/deliberation', name: 'deliberation', component: () => import('../views/DeliberationView.vue') },
  { path: '/communication', name: 'communication', component: () => import('../views/CommunicationView.vue') },
  { path: '/profil', name: 'profil', component: () => import('../views/ProfilView.vue') },
  { path: '/orchestrateur', name: 'orchestrateur', component: () => import('../views/OrchestrateurView.vue') },
]

export const router = createRouter({
  history: createWebHistory(),
  routes,
})

router.beforeEach((vers) => {
  const { state, connecte, accueil, estParent } = useAuth()

  if (!vers.meta.publique && !connecte()) return { name: 'login' }

  if (connecte() && state.user?.doit_changer_mot_de_passe && vers.name !== 'changer-mot-de-passe' && vers.name !== 'login' && !vers.meta.publique) {
    return { name: 'changer-mot-de-passe' }
  }

  if (vers.name === 'changer-mot-de-passe' && connecte() && !state.user?.doit_changer_mot_de_passe) {
    return accueil()
  }

  if (vers.name === 'login' && connecte()) return accueil()

  if (estParent() && vers.name !== 'espace' && vers.name !== 'profil' && vers.name !== 'changer-mot-de-passe') {
    return { name: 'espace' }
  }

  if (!estParent() && vers.name === 'espace') return accueil()
})