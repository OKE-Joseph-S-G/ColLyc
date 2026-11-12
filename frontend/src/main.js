import './style.css'

import { createApp } from 'vue'
import VueApexCharts from 'vue3-apexcharts'
import App from './App.vue'
import { router } from './router/index.js'
import { useAuth } from './stores/auth.js'

const { verifierSession } = useAuth()

// La session vit dans un cookie HttpOnly : on demande à l'API si elle est
// encore valide avant d'afficher l'interface, sinon un profil périmé laisserait
// croire à une connexion qui n'existe plus.
verifierSession().finally(() => {
  createApp(App).use(router).use(VueApexCharts).mount('#app')
})
