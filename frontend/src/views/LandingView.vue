<script setup>
import { computed, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import { motion } from 'motion-v'
import { api } from '../services/api.js'
import {
  ArrowRight, BarChart3, BookOpen, Building2, CalendarDays, Check,
  CheckCircle2, ChevronDown, FileText, GraduationCap, Landmark,
  Menu, MessageSquare, School, ShieldCheck, Sparkles, Users, Wallet, X,
} from '@lucide/vue'

const menuOuvert = ref(false)
const annuel = ref(false)
const offres = ref([])
const essai = ref({ duree_jours: 30, plafond_eleves: 200 })
const chargementOffres = ref(true)
const offresIndisponibles = ref(false)

/**
 * Repli si l'API ne répond pas. Les montants restent alignés sur
 * `PlanColLyc` : ce n'est qu'un filet pour que la vitrine ne s'affiche pas
 * vide pendant une coupure, jamais la source de vérité.
 */
const OFFRES_REPLI = [
  { value: 'decouverte', label: 'Découverte', plafond_eleves: 60, prix_mensuel_fcfa: 0, prix_annuel_fcfa: 0 },
  { value: 'standard', label: 'Standard', plafond_eleves: 150, prix_mensuel_fcfa: 15000, prix_annuel_fcfa: 153000 },
  { value: 'pro', label: 'Pro', plafond_eleves: 400, prix_mensuel_fcfa: 35000, prix_annuel_fcfa: 357000 },
  { value: 'premium', label: 'Premium', plafond_eleves: 1000, prix_mensuel_fcfa: 65000, prix_annuel_fcfa: 663000 },
  { value: 'sur_mesure', label: 'Sur mesure', plafond_eleves: null, prix_mensuel_fcfa: null, prix_annuel_fcfa: null },
]

const POSITIONNEMENT = {
  decouverte: 'Pour tester avec votre effectif réel.',
  standard: 'Pour un collège qui digitalise son quotidien.',
  pro: 'Pour un établissement en croissance.',
  premium: 'Pour les grands effectifs.',
  sur_mesure: 'Au-delà de 1 000 élèves ou besoin particulier.',
}

const POINTS_COMMUNS = [
  'Toutes les fonctions de gestion',
  'Comptes direction, enseignants et parents',
  'Mises à jour incluses',
]

onMounted(async () => {
  try {
    const reponse = await api.get('/offres')
    offres.value = reponse.data ?? []
    essai.value = reponse.essai ?? essai.value
  } catch {
    offres.value = OFFRES_REPLI
    offresIndisponibles.value = true
  } finally {
    chargementOffres.value = false
  }
})

const plans = computed(() => (offres.value.length > 0 ? offres.value : OFFRES_REPLI))

/** Découverte porte l'essai : ce n'est pas un abonnement gratuit à vie. */
function estEssai (plan) {
  return plan.value === 'decouverte'
}

function nombre (valeur) {
  return new Intl.NumberFormat('fr-FR').format(valeur)
}

function prix (plan) {
  if (estEssai(plan)) return 'Gratuit'
  if (plan.prix_mensuel_fcfa === null) return 'Sur devis'
  if (plan.prix_mensuel_fcfa === 0) return 'Gratuit'

  const montant = annuel.value ? plan.prix_annuel_fcfa : plan.prix_mensuel_fcfa

  return `${nombre(montant)} FCFA`
}

function unite (plan) {
  if (estEssai(plan)) return `pendant ${essai.value.duree_jours} jours`
  if (plan.prix_mensuel_fcfa === null || plan.prix_mensuel_fcfa === 0) return ''

  return annuel.value ? '/ an' : '/ mois'
}

function plafond (plan) {
  if (estEssai(plan)) {
    return `Jusqu’à ${nombre(essai.value.plafond_eleves)} élèves pendant l’essai`
  }

  return plan.plafond_eleves === null
    ? 'Plus de 1 000 élèves'
    : `Jusqu’à ${nombre(plan.plafond_eleves)} élèves actifs`
}

function actionPlan (plan) {
  if (estEssai(plan)) return 'Démarrer l’essai'
  return plan.value === 'sur_mesure' ? 'Demander un devis' : 'Commencer'
}

const fonctionnalites = [
  {
    icone: Users,
    titre: 'Élèves & inscriptions',
    texte: 'Dossiers complets, matricules, changement de classe, archives et import/export Excel. Le registre ne se perd plus dans un cahier.',
  },
  {
    icone: FileText,
    titre: 'Notes, bulletins & délibération',
    texte: 'Saisie par matière, contrôle des notes, moyennes, classements, bulletins PDF et délibération. Les calculs ne se refont plus à la main.',
  },
  {
    icone: CalendarDays,
    titre: 'Emploi du temps & calendrier',
    texte: 'Créneaux par classe et par enseignant, rattrapages, jours non ouvrés et emploi du temps consultable depuis l’espace professeur.',
  },
  {
    icone: Wallet,
    titre: 'Scolarité & reçus',
    texte: 'Frais scolaires, paiements, échéances et quittances. La direction sait qui a payé, et les familles gardent une trace.',
  },
  {
    icone: MessageSquare,
    titre: 'Communication aux familles',
    texte: 'SMS aux parents, annonces internes et notifications. Une information urgente ne dépend plus d’un appel après la classe.',
  },
  {
    icone: Sparkles,
    titre: 'Radar IA scolaire',
    texte: 'Analyse des résultats et détection des élèves à risque. La direction voit où intervenir avant que le trimestre ne soit perdu.',
  },
]

const etapes = [
  {
    numero: '01',
    titre: 'Inscrivez votre établissement',
    texte: 'Deux minutes suffisent. L’année scolaire et ses trois trimestres sont préconfigurés selon l’arrêté national.',
  },
  {
    numero: '02',
    titre: 'Importez vos élèves et vos classes',
    texte: 'Un fichier Excel ou une saisie guidée. Les niveaux, matières et coefficients officiels sont déjà en place.',
  },
  {
    numero: '03',
    titre: 'Chacun travaille dans son espace',
    texte: 'Direction, censeur, enseignants et parents voient uniquement ce qui les concerne. Le quotidien tourne sans courir après les informations.',
  },
]

const questions = [
  {
    titre: 'Faut-il installer un logiciel ?',
    texte: 'Non. ColLyc fonctionne dans un navigateur, sur ordinateur comme sur téléphone. Aucun serveur à acheter, aucune mise à jour à lancer.',
  },
  {
    titre: 'Nos données sont-elles visibles par les autres écoles ?',
    texte: 'Non. Chaque établissement dispose de son propre espace, isolé des autres. L’administration ColLyc ne voit que l’état des abonnements et des compteurs agrégés, jamais les dossiers, les notes ou les coordonnées de vos familles.',
  },
  {
    titre: 'Combien de temps prend la mise en route ?',
    texte: 'L’année scolaire est déjà découpée en trimestres. Avec un fichier Excel de vos élèves, un collège peut être opérationnel en une matinée.',
  },
  {
    titre: 'Que se passe-t-il quand le plafond d’élèves est atteint ?',
    texte: 'La consultation et la saisie restent possibles. Seules les nouvelles inscriptions sont bloquées, et la plateforme vous propose le plan supérieur qui contient votre effectif.',
  },
  {
    titre: 'Comment se passe le paiement ?',
    texte: 'Par paiement en ligne sécurisé, au mois ou à l’année. L’abonnement annuel offre deux mois. Pour le sur mesure, un accord commercial fixe le montant et les conditions.',
  },
  {
    titre: 'Les enseignants et les parents ont-ils un accès ?',
    texte: 'Oui. Les enseignants saisissent leurs notes et consultent leurs classes ; les parents suivent la scolarité, les bulletins et les annonces de leurs enfants.',
  },
]

function fermerMenu () {
  menuOuvert.value = false
}
</script>

<template>
  <div class="min-h-screen bg-slate-950 text-slate-100 antialiased">
    <!-- ================= NAVIGATION ================= -->
    <header class="fixed inset-x-0 top-0 z-50">
      <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <nav
          class="mt-4 flex items-center justify-between rounded-2xl border border-white/10 bg-slate-950/70 px-4 py-3 shadow-xl shadow-black/20 backdrop-blur-xl sm:px-5"
          aria-label="Navigation principale"
        >
          <RouterLink to="/" class="flex items-center gap-3" @click="fermerMenu">
            <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-gradient-to-br from-emerald-500 to-teal-600 shadow-lg shadow-emerald-500/30">
              <School class="h-5 w-5 text-white" />
            </span>
            <span class="leading-none">
              <span class="block text-xl font-black tracking-tight text-white">ColLyc<span class="text-emerald-400">.</span></span>
              <span class="mt-1 block text-[10px] font-semibold uppercase tracking-[0.18em] text-slate-500">Scolarité Bénin</span>
            </span>
          </RouterLink>

          <div class="hidden items-center gap-1 lg:flex">
            <a href="#fonctionnalites" class="rounded-lg px-3 py-2 text-sm font-semibold text-slate-300 transition-colors hover:bg-white/5 hover:text-white">Fonctionnalités</a>
            <a href="#comment" class="rounded-lg px-3 py-2 text-sm font-semibold text-slate-300 transition-colors hover:bg-white/5 hover:text-white">Comment ça marche</a>
            <a href="#tarifs" class="rounded-lg px-3 py-2 text-sm font-semibold text-slate-300 transition-colors hover:bg-white/5 hover:text-white">Tarifs</a>
            <a href="#faq" class="rounded-lg px-3 py-2 text-sm font-semibold text-slate-300 transition-colors hover:bg-white/5 hover:text-white">FAQ</a>
          </div>

          <div class="hidden items-center gap-2.5 lg:flex">
            <RouterLink
              to="/login"
              class="rounded-xl border border-white/10 px-4 py-2.5 text-sm font-bold text-slate-200 transition-all duration-200 hover:-translate-y-0.5 hover:scale-[1.02] hover:border-white/20 hover:bg-white/5 hover:text-white active:scale-95"
            >
              Se connecter
            </RouterLink>
            <RouterLink
              to="/inscription-ecole"
              class="group inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 px-4 py-2.5 text-sm font-bold text-white shadow-lg shadow-emerald-600/25 transition-all duration-200 hover:-translate-y-0.5 hover:scale-[1.02] hover:from-emerald-400 hover:to-teal-500 hover:shadow-xl hover:shadow-emerald-500/40 active:scale-95"
            >
              Essayer gratuitement
              <ArrowRight class="h-4 w-4 transition-transform group-hover:translate-x-0.5" />
            </RouterLink>
          </div>

          <button
            type="button"
            class="rounded-xl border border-white/10 p-2.5 text-slate-300 transition-colors hover:bg-white/5 lg:hidden"
            :aria-expanded="menuOuvert"
            aria-controls="menu-mobile"
            :aria-label="menuOuvert ? 'Fermer le menu' : 'Ouvrir le menu'"
            @click="menuOuvert = !menuOuvert"
          >
            <X v-if="menuOuvert" class="h-5 w-5" />
            <Menu v-else class="h-5 w-5" />
          </button>
        </nav>

        <!-- Menu mobile -->
        <transition
          enter-active-class="transition duration-200 ease-out"
          enter-from-class="-translate-y-2 opacity-0"
          enter-to-class="translate-y-0 opacity-100"
          leave-active-class="transition duration-150 ease-in"
          leave-from-class="translate-y-0 opacity-100"
          leave-to-class="-translate-y-2 opacity-0"
        >
          <div
            v-if="menuOuvert"
            id="menu-mobile"
            class="mt-2 rounded-2xl border border-white/10 bg-slate-950/95 p-3 shadow-xl backdrop-blur-xl lg:hidden"
          >
            <a href="#fonctionnalites" class="block rounded-xl px-4 py-3 text-sm font-semibold text-slate-200 hover:bg-white/5" @click="fermerMenu">Fonctionnalités</a>
            <a href="#comment" class="block rounded-xl px-4 py-3 text-sm font-semibold text-slate-200 hover:bg-white/5" @click="fermerMenu">Comment ça marche</a>
            <a href="#tarifs" class="block rounded-xl px-4 py-3 text-sm font-semibold text-slate-200 hover:bg-white/5" @click="fermerMenu">Tarifs</a>
            <a href="#faq" class="block rounded-xl px-4 py-3 text-sm font-semibold text-slate-200 hover:bg-white/5" @click="fermerMenu">FAQ</a>
            <div class="mt-2 grid gap-2 border-t border-white/10 pt-3">
              <RouterLink to="/login" class="rounded-xl border border-white/10 px-4 py-3 text-center text-sm font-bold text-slate-200 transition-all duration-200 hover:-translate-y-0.5 hover:scale-[1.02] hover:border-white/20 hover:bg-white/5 hover:text-white active:scale-95" @click="fermerMenu">Se connecter</RouterLink>
              <RouterLink to="/inscription-ecole" class="rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 px-4 py-3 text-center text-sm font-bold text-white shadow-lg shadow-emerald-600/20 transition-all duration-200 hover:-translate-y-0.5 hover:scale-[1.02] hover:from-emerald-400 hover:to-teal-500 hover:shadow-xl hover:shadow-emerald-500/40 active:scale-95" @click="fermerMenu">Essayer gratuitement</RouterLink>
            </div>
          </div>
        </transition>
      </div>
    </header>

    <!-- ================= HERO ================= -->
    <section class="relative overflow-hidden pb-20 pt-36 sm:pb-28 sm:pt-44">
      <div class="pointer-events-none absolute inset-0 bg-grid opacity-[0.12]"></div>
      <div class="pointer-events-none absolute -left-40 top-0 h-[38rem] w-[38rem] rounded-full bg-emerald-500/20 blur-3xl"></div>
      <div class="pointer-events-none absolute -right-40 top-24 h-[34rem] w-[34rem] rounded-full bg-teal-500/10 blur-3xl"></div>
      <div class="pointer-events-none absolute inset-x-0 bottom-0 h-40 bg-gradient-to-t from-slate-950 to-transparent"></div>

      <div class="relative mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="grid items-center gap-16 lg:grid-cols-[1.05fr_1fr]">
          <div>
            <motion.div
              :initial="{ opacity: 0, y: 16 }"
              :animate="{ opacity: 1, y: 0 }"
              :transition="{ duration: 0.5 }"
              class="inline-flex items-center gap-2 rounded-full border border-emerald-400/20 bg-emerald-500/10 px-3.5 py-1.5 text-[11px] font-bold uppercase tracking-[0.16em] text-emerald-300"
            >
              <span class="h-1.5 w-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
              Gestion scolaire · Bénin
            </motion.div>

            <motion.h1
              :initial="{ opacity: 0, y: 22 }"
              :animate="{ opacity: 1, y: 0 }"
              :transition="{ duration: 0.6, delay: 0.08 }"
              class="mt-6 text-4xl font-black leading-[1.05] tracking-tight text-white sm:text-6xl"
            >
              Toute votre école,
              <span class="block text-gradient">dans un seul tableau de bord.</span>
            </motion.h1>

            <motion.p
              :initial="{ opacity: 0, y: 18 }"
              :animate="{ opacity: 1, y: 0 }"
              :transition="{ duration: 0.6, delay: 0.18 }"
              class="mt-6 max-w-xl text-base leading-relaxed text-slate-300 sm:text-lg"
            >
              Élèves, notes, bulletins, emplois du temps, scolarité et communication aux familles :
              ColLyc réunit le quotidien d’un collège béninois dans une plateforme claire, rapide
              et pensée pour le terrain.
            </motion.p>

            <motion.div
              :initial="{ opacity: 0, y: 18 }"
              :animate="{ opacity: 1, y: 0 }"
              :transition="{ duration: 0.6, delay: 0.26 }"
              class="mt-8 flex flex-col gap-3 sm:flex-row"
            >
              <RouterLink
                to="/inscription-ecole"
                class="group inline-flex items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 px-6 py-4 text-sm font-bold text-white shadow-xl shadow-emerald-600/25 transition-all hover:from-emerald-400 hover:to-teal-500 hover:shadow-emerald-500/30"
              >
                Inscrire mon établissement
                <ArrowRight class="h-4 w-4 transition-transform group-hover:translate-x-1" />
              </RouterLink>
              <a
                href="#fonctionnalites"
                class="inline-flex items-center justify-center gap-2 rounded-xl border border-white/10 bg-white/5 px-6 py-4 text-sm font-bold text-white transition-colors hover:border-white/20 hover:bg-white/10"
              >
                Découvrir la plateforme
              </a>
            </motion.div>

            <motion.ul
              :initial="{ opacity: 0 }"
              :animate="{ opacity: 1 }"
              :transition="{ duration: 0.6, delay: 0.36 }"
              class="mt-8 flex flex-wrap gap-x-5 gap-y-2.5 text-xs font-semibold text-slate-400"
            >
              <li class="flex items-center gap-2"><CheckCircle2 class="h-4 w-4 text-emerald-400" /> Essai immédiat</li>
              <li class="flex items-center gap-2"><CheckCircle2 class="h-4 w-4 text-emerald-400" /> Année préconfigurée</li>
              <li class="flex items-center gap-2"><CheckCircle2 class="h-4 w-4 text-emerald-400" /> Support local</li>
            </motion.ul>
          </div>

          <!-- Aperçu produit décoratif -->
          <motion.div
            :initial="{ opacity: 0, y: 30, scale: 0.97 }"
            :animate="{ opacity: 1, y: 0, scale: 1 }"
            :transition="{ duration: 0.7, delay: 0.2 }"
            class="relative mx-auto w-full max-w-lg"
            aria-hidden="true"
          >
            <div class="absolute -inset-6 rounded-[2rem] bg-gradient-to-br from-emerald-500/20 via-teal-500/10 to-transparent blur-2xl"></div>

            <div class="relative overflow-hidden rounded-[1.5rem] border border-white/10 bg-slate-900/80 shadow-2xl shadow-black/50 backdrop-blur-xl">
              <div class="flex items-center gap-2 border-b border-white/10 px-4 py-3">
                <span class="h-2.5 w-2.5 rounded-full bg-red-400/80"></span>
                <span class="h-2.5 w-2.5 rounded-full bg-amber-400/80"></span>
                <span class="h-2.5 w-2.5 rounded-full bg-emerald-400/80"></span>
                <div class="ml-3 flex-1 rounded-md bg-slate-800/80 px-3 py-1.5 text-[10px] font-medium text-slate-500">app.collyc.bj</div>
              </div>

              <div class="flex">
                <div class="hidden w-32 shrink-0 border-r border-white/5 p-4 sm:block">
                  <div class="flex items-center gap-2">
                    <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-gradient-to-br from-emerald-500 to-teal-600">
                      <School class="h-3.5 w-3.5 text-white" />
                    </span>
                    <span class="text-xs font-black text-white">ColLyc<span class="text-emerald-400">.</span></span>
                  </div>
                  <div class="mt-5 space-y-2.5">
                    <div class="flex items-center gap-2 rounded-lg bg-emerald-500/15 px-2 py-1.5">
                      <BarChart3 class="h-3 w-3 text-emerald-400" />
                      <span class="text-[9px] font-bold text-emerald-300">Tableau de bord</span>
                    </div>
                    <div v-for="ligne in ['Élèves', 'Classes', 'Notes', 'Bulletins', 'Scolarité']" :key="ligne" class="flex items-center gap-2 px-2 py-1.5">
                      <span class="h-1.5 w-1.5 rounded-full bg-slate-600"></span>
                      <span class="text-[9px] font-medium text-slate-500">{{ ligne }}</span>
                    </div>
                  </div>
                </div>

                <div class="min-w-0 flex-1 p-4 sm:p-5">
                  <div class="flex items-center justify-between">
                    <div>
                      <div class="text-[10px] font-semibold uppercase tracking-widest text-slate-500">Tableau de bord</div>
                      <div class="mt-0.5 text-sm font-black text-white">Bonjour, Direction</div>
                    </div>
                    <span class="rounded-full border border-emerald-400/20 bg-emerald-500/10 px-2 py-1 text-[8px] font-bold uppercase tracking-wider text-emerald-300">2025 — 2026</span>
                  </div>

                  <div class="mt-4 grid grid-cols-3 gap-2">
                    <div class="rounded-xl border border-white/5 bg-slate-800/60 p-2.5">
                      <Users class="h-3.5 w-3.5 text-emerald-400" />
                      <div class="mt-1.5 text-base font-black text-white">412</div>
                      <div class="text-[8px] font-semibold text-slate-500">Élèves actifs</div>
                    </div>
                    <div class="rounded-xl border border-white/5 bg-slate-800/60 p-2.5">
                      <Building2 class="h-3.5 w-3.5 text-sky-400" />
                      <div class="mt-1.5 text-base font-black text-white">14</div>
                      <div class="text-[8px] font-semibold text-slate-500">Classes</div>
                    </div>
                    <div class="rounded-xl border border-white/5 bg-slate-800/60 p-2.5">
                      <GraduationCap class="h-3.5 w-3.5 text-amber-400" />
                      <div class="mt-1.5 text-base font-black text-white">76%</div>
                      <div class="text-[8px] font-semibold text-slate-500">Réussite</div>
                    </div>
                  </div>

                  <div class="mt-3 rounded-xl border border-white/5 bg-slate-800/40 p-3">
                    <div class="flex items-center justify-between">
                      <span class="text-[9px] font-bold text-slate-300">Moyennes par trimestre</span>
                      <span class="text-[8px] font-bold text-emerald-400">▲ +4,2%</span>
                    </div>
                    <div class="mt-3 flex h-16 items-end gap-1.5">
                      <div v-for="(h, i) in [38, 52, 46, 64, 58, 72, 68, 80, 74, 88]" :key="i" class="flex-1 rounded-t-sm bg-gradient-to-t from-emerald-600/50 to-emerald-400" :style="{ height: h + '%' }"></div>
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <!-- Cartes flottantes -->
            <div class="absolute -left-4 bottom-10 hidden w-44 rounded-2xl border border-white/10 bg-slate-900/90 p-3 shadow-xl shadow-black/40 backdrop-blur-xl sm:block">
              <div class="flex items-center gap-2">
                <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-emerald-500/15">
                  <ShieldCheck class="h-4 w-4 text-emerald-400" />
                </span>
                <div>
                  <div class="text-[10px] font-black text-white">Radar IA</div>
                  <div class="text-[8px] font-medium text-slate-500">3 élèves à suivre</div>
                </div>
              </div>
            </div>

            <div class="absolute -right-3 top-16 hidden w-40 rounded-2xl border border-white/10 bg-slate-900/90 p-3 shadow-xl shadow-black/40 backdrop-blur-xl sm:block">
              <div class="flex items-center gap-2">
                <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-teal-500/15">
                  <FileText class="h-4 w-4 text-teal-400" />
                </span>
                <div>
                  <div class="text-[10px] font-black text-white">Bulletins</div>
                  <div class="text-[8px] font-medium text-slate-500">PDF prêts à imprimer</div>
                </div>
              </div>
            </div>
          </motion.div>
        </div>
      </div>
    </section>

    <!-- ================= CE QUE COLLYC REMPLACE ================= -->
    <section class="relative border-y border-white/5 bg-slate-900/30">
      <div class="mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:px-8">
        <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
          <div v-for="element in [
            { avant: 'Cahiers et registres', apres: 'Dossiers centralisés' },
            { avant: 'Fichiers Excel éparpillés', apres: 'Une seule source' },
            { avant: 'Moyennes calculées à la main', apres: 'Bulletins automatiques' },
            { avant: 'Appels aux parents un par un', apres: 'SMS et annonces' },
          ]" :key="element.avant" class="flex items-start gap-3">
            <span class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-emerald-400/20 bg-emerald-500/10">
              <Check class="h-4 w-4 text-emerald-400" />
            </span>
            <div>
              <div class="text-xs font-semibold text-slate-500 line-through">{{ element.avant }}</div>
              <div class="text-sm font-bold text-white">{{ element.apres }}</div>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- ================= FONCTIONNALITÉS ================= -->
    <section id="fonctionnalites" class="relative scroll-mt-28 py-20 sm:py-28">
      <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="max-w-2xl">
          <div class="text-[11px] font-bold uppercase tracking-[0.2em] text-emerald-400">Fonctionnalités</div>
          <h2 class="mt-3 text-3xl font-black tracking-tight text-white sm:text-4xl">
            Les outils du quotidien, réunis au même endroit.
          </h2>
          <p class="mt-4 text-base leading-relaxed text-slate-400">
            Pas de modules à assembler, pas de tableaux à recopier. Chaque écran répond à une
            tâche concrète de la vie d’un collège.
          </p>
        </div>

        <div class="mt-12 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
          <motion.article
            v-for="(f, index) in fonctionnalites"
            :key="f.titre"
            :initial="{ opacity: 0, y: 20 }"
            :animate="{ opacity: 1, y: 0 }"
            :transition="{ duration: 0.45, delay: 0.05 * index }"
            class="group rounded-2xl border border-white/10 bg-white/[0.03] p-6 transition-colors hover:border-emerald-400/30 hover:bg-white/[0.05]"
          >
            <span class="flex h-11 w-11 items-center justify-center rounded-xl border border-emerald-400/20 bg-emerald-500/10 transition-colors group-hover:bg-emerald-500/15">
              <component :is="f.icone" class="h-5 w-5 text-emerald-400" />
            </span>
            <h3 class="mt-5 text-base font-black text-white">{{ f.titre }}</h3>
            <p class="mt-2 text-sm leading-relaxed text-slate-400">{{ f.texte }}</p>
          </motion.article>
        </div>
      </div>
    </section>

    <!-- ================= COMMENT ÇA MARCHE ================= -->
    <section id="comment" class="relative scroll-mt-28 border-y border-white/5 bg-slate-900/30 py-20 sm:py-28">
      <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="grid gap-14 lg:grid-cols-[0.9fr_1.1fr] lg:items-center">
          <div>
            <div class="text-[11px] font-bold uppercase tracking-[0.2em] text-emerald-400">Mise en route</div>
            <h2 class="mt-3 text-3xl font-black tracking-tight text-white sm:text-4xl">
              Opérationnel en une matinée, pas en un trimestre.
            </h2>
            <p class="mt-4 text-base leading-relaxed text-slate-400">
              L’année scolaire est déjà découpée en trois trimestres, les niveaux et les matières
              officielles sont en place. Vous apportez vos élèves, ColLyc s’occupe de la structure.
            </p>
            <RouterLink
              to="/inscription-ecole"
              class="mt-7 inline-flex items-center gap-2 rounded-xl border border-emerald-400/30 bg-emerald-500/10 px-5 py-3 text-sm font-bold text-emerald-300 transition-colors hover:bg-emerald-500/15 hover:text-emerald-200"
            >
              Commencer maintenant
              <ArrowRight class="h-4 w-4" />
            </RouterLink>
          </div>

          <ol class="relative space-y-4">
            <li
              v-for="etape in etapes"
              :key="etape.numero"
              class="flex gap-5 rounded-2xl border border-white/10 bg-slate-950/50 p-6"
            >
              <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-emerald-500 to-teal-600 text-sm font-black text-white shadow-lg shadow-emerald-600/25">
                {{ etape.numero }}
              </span>
              <div>
                <h3 class="text-base font-black text-white">{{ etape.titre }}</h3>
                <p class="mt-1.5 text-sm leading-relaxed text-slate-400">{{ etape.texte }}</p>
              </div>
            </li>
          </ol>
        </div>
      </div>
    </section>

    <!-- ================= TARIFS ================= -->
    <section id="tarifs" class="relative scroll-mt-28 overflow-hidden py-20 sm:py-28">
      <div class="pointer-events-none absolute left-1/2 top-0 h-72 w-[42rem] -translate-x-1/2 rounded-full bg-emerald-500/10 blur-3xl"></div>

      <div class="relative mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-2xl text-center">
          <div class="text-[11px] font-bold uppercase tracking-[0.2em] text-emerald-400">Tarifs</div>
          <h2 class="mt-3 text-3xl font-black tracking-tight text-white sm:text-4xl">
            Un prix clair, un plafond clair.
          </h2>
          <p class="mt-4 text-base leading-relaxed text-slate-400">
            Vous payez pour le nombre d’élèves actifs de l’année en cours, pas pour les archives.
            Toutes les fonctions sont incluses dans chaque plan, et l’essai ne demande aucune carte bancaire.
          </p>
        </div>

        <!-- Bascule mensuel / annuel -->
        <div class="mt-8 flex items-center justify-center">
          <div class="inline-flex items-center gap-1 rounded-xl border border-white/10 bg-white/5 p-1">
            <button
              type="button"
              class="rounded-lg px-4 py-2 text-xs font-bold transition-colors"
              :class="!annuel ? 'bg-emerald-500 text-white shadow-md shadow-emerald-600/30' : 'text-slate-400 hover:text-white'"
              @click="annuel = false"
            >
              Mensuel
            </button>
            <button
              type="button"
              class="flex items-center gap-2 rounded-lg px-4 py-2 text-xs font-bold transition-colors"
              :class="annuel ? 'bg-emerald-500 text-white shadow-md shadow-emerald-600/30' : 'text-slate-400 hover:text-white'"
              @click="annuel = true"
            >
              Annuel
              <span class="rounded-full bg-emerald-400/20 px-1.5 py-0.5 text-[9px] font-black text-emerald-300">2 mois offerts</span>
            </button>
          </div>
        </div>

        <p v-if="offresIndisponibles" class="mt-4 text-center text-[11px] font-medium text-amber-400/80">
          Tarifs affichés hors connexion. Rechargez la page pour retrouver la grille officielle.
        </p>

        <div v-if="chargementOffres" class="mt-12 grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
          <div v-for="i in 5" :key="i" class="skeleton h-96 rounded-2xl"></div>
        </div>

        <div v-else class="mt-12 grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
          <div
            v-for="plan in plans"
            :key="plan.value"
            class="relative flex flex-col rounded-2xl border p-6 transition-colors"
            :class="plan.value === 'pro'
              ? 'border-emerald-400/40 bg-gradient-to-b from-emerald-500/15 to-slate-900/40 shadow-xl shadow-emerald-950/50'
              : 'border-white/10 bg-white/[0.03] hover:border-white/20'"
          >
            <span
              v-if="plan.value === 'pro'"
              class="absolute -top-3 left-1/2 -translate-x-1/2 rounded-full bg-gradient-to-r from-emerald-500 to-teal-500 px-3 py-1 text-[9px] font-black uppercase tracking-wider text-white shadow-lg shadow-emerald-600/30"
            >
              Le plus équilibré
            </span>

            <div class="text-sm font-black text-white">{{ plan.label }}</div>
            <p class="mt-1 min-h-[2.5rem] text-xs leading-relaxed text-slate-400">{{ POSITIONNEMENT[plan.value] }}</p>

            <div class="mt-5 flex items-end gap-1.5">
              <span class="text-2xl font-black tracking-tight text-white">{{ prix(plan) }}</span>
              <span v-if="unite(plan)" class="pb-1 text-[10px] font-semibold text-slate-500">{{ unite(plan) }}</span>
            </div>

            <div class="mt-5 rounded-xl border border-white/5 bg-white/[0.03] px-3 py-2.5">
              <div class="flex items-center gap-2 text-xs font-bold text-emerald-300">
                <Users class="h-3.5 w-3.5" />
                {{ plafond(plan) }}
              </div>
            </div>

            <ul class="mt-5 flex-1 space-y-2.5">
              <li v-for="point in POINTS_COMMUNS" :key="point" class="flex items-start gap-2 text-xs leading-relaxed text-slate-300">
                <Check class="mt-0.5 h-3.5 w-3.5 shrink-0 text-emerald-400" />
                {{ point }}
              </li>
              <li v-if="plan.value === 'sur_mesure'" class="flex items-start gap-2 text-xs leading-relaxed text-slate-300">
                <Check class="mt-0.5 h-3.5 w-3.5 shrink-0 text-emerald-400" />
                Périmètre et accompagnement négociés
              </li>
            </ul>

            <RouterLink
              to="/inscription-ecole"
              class="mt-6 inline-flex items-center justify-center gap-2 rounded-xl px-4 py-3 text-xs font-bold transition-colors"
              :class="plan.value === 'pro'
                ? 'bg-gradient-to-r from-emerald-500 to-teal-600 text-white shadow-lg shadow-emerald-600/25 hover:from-emerald-400 hover:to-teal-500'
                : 'border border-white/10 bg-white/5 text-white hover:border-white/20 hover:bg-white/10'"
            >
              {{ actionPlan(plan) }}
            </RouterLink>
          </div>
        </div>

        <p class="mx-auto mt-8 max-w-3xl text-center text-[11px] leading-relaxed text-slate-500">
          Découverte correspond à l’essai gratuit de {{ essai.duree_jours }} jours, avec toutes les fonctions.
          Ensuite, l’école choisit un plan payant ; sans abonnement, l’espace reste consultable en lecture seule.
        </p>

        <div class="mt-6 grid gap-3 text-center text-[11px] font-medium text-slate-500 sm:grid-cols-3">
          <p class="flex items-center justify-center gap-2"><ShieldCheck class="h-3.5 w-3.5 text-emerald-400" /> Sans engagement de durée</p>
          <p class="flex items-center justify-center gap-2"><Landmark class="h-3.5 w-3.5 text-emerald-400" /> Paiement en ligne sécurisé</p>
          <p class="flex items-center justify-center gap-2"><CheckCircle2 class="h-3.5 w-3.5 text-emerald-400" /> Deux mois offerts à l’année</p>
        </div>
      </div>
    </section>

    <!-- ================= CONFIANCE ================= -->
    <section class="relative border-y border-white/5 bg-slate-900/30 py-20 sm:py-24">
      <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="grid gap-10 lg:grid-cols-[0.85fr_1.15fr] lg:items-start">
          <div>
            <div class="text-[11px] font-bold uppercase tracking-[0.2em] text-emerald-400">Confiance</div>
            <h2 class="mt-3 text-3xl font-black tracking-tight text-white sm:text-4xl">
              Les données d’une école restent à cette école.
            </h2>
            <p class="mt-4 text-base leading-relaxed text-slate-400">
              Un établissement ne voit jamais les élèves, les notes ou les coordonnées d’un autre.
              C’est une règle d’architecture, pas une option.
            </p>
          </div>

          <div class="grid gap-4 sm:grid-cols-2">
            <div class="rounded-2xl border border-white/10 bg-slate-950/50 p-5">
              <ShieldCheck class="h-5 w-5 text-emerald-400" />
              <h3 class="mt-3 text-sm font-black text-white">Espaces isolés</h3>
              <p class="mt-1.5 text-xs leading-relaxed text-slate-400">
                Chaque requête est filtrée par établissement. La direction ne voit que son école,
                les enseignants que leurs classes, les parents que leurs enfants.
              </p>
            </div>
            <div class="rounded-2xl border border-white/10 bg-slate-950/50 p-5">
              <BookOpen class="h-5 w-5 text-emerald-400" />
              <h3 class="mt-3 text-sm font-black text-white">Cadre scolaire béninois</h3>
              <p class="mt-1.5 text-xs leading-relaxed text-slate-400">
                Année en trois trimestres, niveaux, matières et coefficients officiels :
                la structure suit l’organisation nationale.
              </p>
            </div>
            <div class="rounded-2xl border border-white/10 bg-slate-950/50 p-5">
              <Users class="h-5 w-5 text-emerald-400" />
              <h3 class="mt-3 text-sm font-black text-white">Chacun son accès</h3>
              <p class="mt-1.5 text-xs leading-relaxed text-slate-400">
                Direction, censeur, enseignants, parents : des espaces distincts, avec les droits
                qui correspondent réellement à leur rôle.
              </p>
            </div>
            <div class="rounded-2xl border border-white/10 bg-slate-950/50 p-5">
              <Sparkles class="h-5 w-5 text-emerald-400" />
              <h3 class="mt-3 text-sm font-black text-white">Aide à la décision</h3>
              <p class="mt-1.5 text-xs leading-relaxed text-slate-400">
                Le Radar IA signale les élèves à risque et les tendances de résultats.
                Il éclaire la direction, il ne décide pas à sa place.
              </p>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- ================= FAQ ================= -->
    <section id="faq" class="relative scroll-mt-28 py-20 sm:py-28">
      <div class="mx-auto max-w-4xl px-4 sm:px-6 lg:px-8">
        <div class="text-center">
          <div class="text-[11px] font-bold uppercase tracking-[0.2em] text-emerald-400">Questions fréquentes</div>
          <h2 class="mt-3 text-3xl font-black tracking-tight text-white sm:text-4xl">
            Tout ce qu’un directeur demande avant de se lancer.
          </h2>
        </div>

        <div class="mt-10 space-y-3">
          <details
            v-for="question in questions"
            :key="question.titre"
            class="group rounded-2xl border border-white/10 bg-white/[0.03] px-5 py-4 transition-colors open:border-emerald-400/30 open:bg-white/[0.05]"
          >
            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 text-sm font-bold text-white">
              {{ question.titre }}
              <ChevronDown class="h-4 w-4 shrink-0 text-slate-500 transition-transform group-open:rotate-180" />
            </summary>
            <p class="mt-3 text-sm leading-relaxed text-slate-400">{{ question.texte }}</p>
          </details>
        </div>
      </div>
    </section>

    <!-- ================= APPEL FINAL ================= -->
    <section class="relative overflow-hidden py-20 sm:py-24">
      <div class="pointer-events-none absolute inset-0 bg-gradient-to-br from-emerald-600/20 via-teal-600/10 to-transparent"></div>
      <div class="pointer-events-none absolute left-1/2 top-1/2 h-96 w-[46rem] -translate-x-1/2 -translate-y-1/2 rounded-full bg-emerald-500/15 blur-3xl"></div>

      <div class="relative mx-auto max-w-4xl px-4 text-center sm:px-6 lg:px-8">
        <h2 class="text-3xl font-black tracking-tight text-white sm:text-5xl">
          Prêt à quitter le papier ?
        </h2>
        <p class="mx-auto mt-4 max-w-2xl text-base leading-relaxed text-slate-300">
          Créez l’espace de votre établissement, importez vos élèves et laissez la plateforme
          reprendre le travail répétitif.
        </p>
        <div class="mt-8 flex flex-col justify-center gap-3 sm:flex-row">
          <RouterLink
            to="/inscription-ecole"
            class="group inline-flex items-center justify-center gap-2 rounded-xl bg-white px-6 py-4 text-sm font-black text-emerald-900 shadow-xl shadow-black/20 transition-transform hover:-translate-y-0.5"
          >
            Inscrire mon établissement
            <ArrowRight class="h-4 w-4 transition-transform group-hover:translate-x-1" />
          </RouterLink>
          <RouterLink
            to="/login"
            class="inline-flex items-center justify-center gap-2 rounded-xl border border-white/20 bg-white/5 px-6 py-4 text-sm font-bold text-white backdrop-blur transition-colors hover:bg-white/10"
          >
            J’ai déjà un compte
          </RouterLink>
        </div>
      </div>
    </section>

    <!-- ================= PIED DE PAGE ================= -->
    <footer class="border-t border-white/5 bg-slate-950">
      <div class="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
        <div class="grid gap-10 sm:grid-cols-2 lg:grid-cols-[1.4fr_1fr_1fr_1.2fr]">
          <div>
            <RouterLink to="/" class="flex items-center gap-3">
              <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-gradient-to-br from-emerald-500 to-teal-600">
                <School class="h-5 w-5 text-white" />
              </span>
              <span class="text-xl font-black tracking-tight text-white">ColLyc<span class="text-emerald-400">.</span></span>
            </RouterLink>
            <p class="mt-4 max-w-xs text-xs leading-relaxed text-slate-500">
              La plateforme de gestion des collèges béninois : élèves, notes, bulletins,
              scolarité et communication, au même endroit.
            </p>
            <p class="mt-4 text-[11px] font-medium text-slate-600">
              Lycées : disponibilité prochaine.
            </p>
          </div>

          <div>
            <div class="text-[10px] font-bold uppercase tracking-[0.18em] text-slate-500">Produit</div>
            <ul class="mt-4 space-y-2.5 text-xs font-medium">
              <li><a href="#fonctionnalites" class="text-slate-400 transition-colors hover:text-white">Fonctionnalités</a></li>
              <li><a href="#comment" class="text-slate-400 transition-colors hover:text-white">Comment ça marche</a></li>
              <li><a href="#tarifs" class="text-slate-400 transition-colors hover:text-white">Tarifs</a></li>
              <li><a href="#faq" class="text-slate-400 transition-colors hover:text-white">Questions fréquentes</a></li>
            </ul>
          </div>

          <div>
            <div class="text-[10px] font-bold uppercase tracking-[0.18em] text-slate-500">Accès</div>
            <ul class="mt-4 space-y-2.5 text-xs font-medium">
              <li><RouterLink to="/login" class="text-slate-400 transition-colors hover:text-white">Se connecter</RouterLink></li>
              <li><RouterLink to="/inscription-ecole" class="text-slate-400 transition-colors hover:text-white">Inscrire mon école</RouterLink></li>
              <li><RouterLink to="/register" class="text-slate-400 transition-colors hover:text-white">Créer un compte parent</RouterLink></li>
            </ul>
          </div>

          <div>
            <div class="text-[10px] font-bold uppercase tracking-[0.18em] text-slate-500">Contact</div>
            <ul class="mt-4 space-y-2.5 text-xs font-medium">
              <li>
                <a href="mailto:contact@collyc.bj" class="inline-flex items-center gap-2 text-slate-400 transition-colors hover:text-white">
                  <MessageSquare class="h-3.5 w-3.5 text-emerald-400" />
                  contact@collyc.bj
                </a>
              </li>
              <li class="inline-flex items-center gap-2 text-slate-400">
                <ShieldCheck class="h-3.5 w-3.5 text-emerald-400" />
                Support intégré à la plateforme
              </li>
            </ul>
          </div>
        </div>

        <div class="mt-10 flex flex-col items-center justify-between gap-3 border-t border-white/5 pt-6 text-[11px] text-slate-600 sm:flex-row">
          <p>© {{ new Date().getFullYear() }} ColLyc. Tous droits réservés.</p>
          <p>Conçu pour les établissements scolaires du Bénin.</p>
        </div>
      </div>
    </footer>
  </div>
</template>
