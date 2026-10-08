<script setup>
import { ref, onMounted } from 'vue'
import { UploadCloud, FileSpreadsheet, Download, CheckCircle2, AlertCircle, X, Loader2, FileDown, Printer } from '@lucide/vue'
import { api, telechargerFichier } from '../services/api.js'
import { toastSucces, toastErreur } from '../stores/toasts.js'
import UiModal from '../components/ui/UiModal.vue'

const fichier = ref(null)
const dragOver = ref(false)
const enCours = ref(false)
const resultat = ref(null)
const erreur = ref('')
const onglet = ref('import')

const classes = ref([])
const trimestres = ref([])
const classeImport = ref('')
const classeExport = ref('')
const trimestreExport = ref('')
const classeBordereau = ref(null)

const templateColonnes = [
  'matricule', 'nom', 'prenoms', 'sexe (M/F)', 'date_naissance (YYYY-MM-DD)',
  'lieu_naissance', 'tuteur_nom', 'tuteur_telephone'
]

onMounted(async () => {
  try {
    const [c, t] = await Promise.all([
      api.get('/classes'),
      api.get('/trimestres'),
    ])
    classes.value = c.data || []
    trimestres.value = t.data || []
  } catch (e) {
    toastErreur(e.message)
  }
})

function onDrop(e) {
  dragOver.value = false
  const f = e.dataTransfer.files[0]
  if (f && f.name.toLowerCase().endsWith('.csv')) {
    fichier.value = f
    resultat.value = null
  } else if (f) {
    toastErreur('Format non supporté : seul le format .csv est accepté.')
  }
}

function onFileChange(e) {
  fichier.value = e.target.files[0] || null
  resultat.value = null
}

function decouperCsv(ligne, sep) {
  const champs = []
  let courant = ''
  let guillemets = false
  for (let i = 0; i < ligne.length; i++) {
    const c = ligne[i]
    if (guillemets) {
      if (c === '"') {
        if (ligne[i + 1] === '"') { courant += '"'; i++ } else { guillemets = false }
      } else { courant += c }
    } else if (c === '"') {
      guillemets = true
    } else if (c === sep) {
      champs.push(courant)
      courant = ''
    } else {
      courant += c
    }
  }
  champs.push(courant)
  return champs.map((s) => s.trim())
}

function normaliserSexe(raw) {
  const s = String(raw ?? '').toLowerCase()
  if (s === 'm' || s === 'masculin' || s === 'male' || s === 'h') return 'M'
  if (s === 'f' || s === 'feminin' || s === 'female') return 'F'
  return s ? s.toUpperCase().slice(0, 1) : ''
}

async function importer() {
  if (!fichier.value) return
  enCours.value = true
  erreur.value = ''
  resultat.value = null
  try {
    const texte = await fichier.value.text()
    const lignes = texte.split(/\r?\n/).map((l) => l.trim()).filter(Boolean)
    if (!lignes.length) throw new Error('Le fichier est vide.')
    const sep = lignes[0].split(';').length > 1 ? ';' : ','
    const debut = lignes[0].toLowerCase().includes('matricule') ? 1 : 0
    const crees = []
    const echoues = []

    for (let i = debut; i < lignes.length; i++) {
      const numLigne = i + 1
      const champs = decouperCsv(lignes[i], sep)
      if (champs.length < 2) {
        echoues.push({ ligne: numLigne, nom: '', raison: 'Colonnes insuffisantes.' })
        continue
      }
      const [matricule, nom, prenoms, sexe, date_naissance, lieu_naissance, tuteur_nom, tuteur_telephone] = champs
      if (!matricule || !nom) {
        echoues.push({ ligne: numLigne, nom: nom || matricule, raison: 'Matricule ou nom manquant.' })
        continue
      }
      try {
        await api.post('/eleves', {
          matricule, nom, prenoms: prenoms || '', sexe: normaliserSexe(sexe),
          date_naissance: date_naissance || '', lieu_naissance: lieu_naissance || '',
          tuteur_nom: tuteur_nom || '', tuteur_telephone: tuteur_telephone || '',
          ...(classeImport.value ? { classe_id: classeImport.value } : {}),
        })
        crees.push({ ligne: numLigne, nom: `${prenoms} ${nom}`.trim() })
      } catch (e) {
        echoues.push({ ligne: numLigne, nom: `${prenoms} ${nom}`.trim(), raison: e.message })
      }
    }

    resultat.value = { total: lignes.length - debut, crees: crees.length, echoues }
    if (crees.length) toastSucces(`${crees.length} élève(s) créé(s) avec succès.`)
    if (echoues.length) toastErreur(`${echoues.length} ligne(s) en échec — voir le détail.`)
  } catch (e) {
    erreur.value = e.message
    toastErreur(e.message)
  } finally {
    enCours.value = false
  }
}

function telechargerModele() {
  const blob = new Blob(['\uFEFF' + templateColonnes.join(';')], { type: 'text/csv;charset=utf-8;' })
  const url = URL.createObjectURL(blob)
  const a = document.createElement('a')
  a.href = url
  a.download = 'modele_eleves.csv'
  document.body.appendChild(a)
  a.click()
  document.body.removeChild(a)
  URL.revokeObjectURL(url)
  toastSucces('Modèle CSV téléchargé.')
}

async function exporterPDF() {
  if (!classeExport.value || !trimestreExport.value) return
  enCours.value = true
  try {
    const res = await api.get(`/classes/${classeExport.value}/inscriptions`)
    const eleves = (res.data || [])
      .filter((i) => (i.statut ? i.statut === 'actif' : true))
      .map((i) => {
        const e = i.eleve ?? i
        return {
          matricule: e.matricule ?? i.matricule ?? '',
          nom: e.nom ?? '',
          prenoms: e.prenoms ?? '',
          sexe: e.sexe ?? '',
        }
      })
    classeBordereau.value = {
      classe: classes.value.find((c) => String(c.id) === String(classeExport.value))?.nom || 'Classe',
      trimestre: trimestres.value.find((t) => String(t.id) === String(trimestreExport.value))?.numero ?? trimestreExport.value,
      eleves,
      date: new Date().toLocaleDateString('fr-FR'),
    }
    if (eleves.length) toastSucces(`${eleves.length} élève(s) prêt(s) à imprimer.`)
  } catch (e) {
    toastErreur(e.message)
  } finally {
    enCours.value = false
  }
}

function echapper(s) {
  return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;')
}

function imprimer() {
  const b = classeBordereau.value
  if (!b) return
  const lignes = b.eleves.map((e, i) => (
    `<tr><td class="num">${i + 1}</td><td>${echapper(e.matricule)}</td><td>${echapper(e.nom)}</td><td>${echapper(e.prenoms)}</td><td class="num">${echapper(e.sexe)}</td></tr>`
  )).join('')
  const html = `<!doctype html><html lang="fr"><head><meta charset="utf-8"><title>Bulletins ${b.classe}</title><style>
    body{font-family:Arial,sans-serif;color:#0f172a;margin:32px}
    h1{font-size:20px;margin:0}
    .meta{color:#475569;font-size:12px;margin:6px 0 20px}
    table{width:100%;border-collapse:collapse;font-size:12px}
    th,td{border:1px solid #cbd5e1;padding:8px 10px;text-align:left}
    th{background:#f1f5f9;font-size:11px;text-transform:uppercase;letter-spacing:.03em}
    .num{text-align:center}
  </style></head><body>
    <h1>Récapitulatif — ${echapper(b.classe)}</h1>
    <div class="meta">Trimestre ${b.trimestre} · ${b.date} · ${b.eleves.length} élève(s)</div>
    <table><thead><tr><th>N°</th><th>Matricule</th><th>Nom</th><th>Prénoms</th><th>Sexe</th></tr></thead><tbody>${lignes}</tbody></table>
  </body></html>`
  const w = window.open('', '_blank')
  w.document.write(html)
  w.document.close()
  w.focus()
  w.print()
}

async function exporterExcel() {
  enCours.value = true
  try {
    await telechargerFichier('/eleves/export/excel', 'eleves.xlsx')
    toastSucces('Classeur Excel généré avec succès.')
  } catch (e) {
    toastErreur(e.message)
  } finally {
    enCours.value = false
  }
}
</script>

<template>
  <div class="animate-in fade-in duration-500">
    <div class="mb-8">
      <h1 class="text-2xl sm:text-3xl font-bold text-slate-900 dark:text-white tracking-tight">Import / Export</h1>
      <p class="text-slate-500 dark:text-slate-400 mt-1 text-sm">Importez des élèves depuis un CSV, exportez les bulletins en liste imprimable.</p>
    </div>

    <!-- Onglets -->
    <div class="flex items-center gap-2 bg-slate-100 dark:bg-slate-900 p-1 rounded-xl mb-8 w-fit border border-slate-200 dark:border-slate-800">
      <button
        @click="onglet = 'import'"
        class="px-5 py-2 text-sm font-semibold rounded-lg transition-all"
        :class="onglet === 'import' ? 'bg-white text-slate-900 shadow-sm dark:bg-slate-800 dark:text-white' : 'text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200'"
      >
        <span class="flex items-center gap-2"><UploadCloud class="w-4 h-4" /> Import CSV</span>
      </button>
      <button
        @click="onglet = 'export'"
        class="px-5 py-2 text-sm font-semibold rounded-lg transition-all"
        :class="onglet === 'export' ? 'bg-white text-slate-900 shadow-sm dark:bg-slate-800 dark:text-white' : 'text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200'"
      >
        <span class="flex items-center gap-2"><Download class="w-4 h-4" /> Export groupé</span>
      </button>
    </div>

    <!-- ===== IMPORT ===== -->
    <div v-if="onglet === 'import'" class="space-y-6">

      <!-- Classe de destination -->
      <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-5 shadow-sm">
        <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-2">Classe de destination</label>
        <select v-model="classeImport" class="block w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none">
          <option value="">Inscrire sans affecter de classe</option>
          <option v-for="c in classes" :key="c.id" :value="c.id">{{ c.nom }}</option>
        </select>
        <p class="text-xs text-slate-400 dark:text-slate-500 mt-2">Les élèves importés seront inscrits directement dans cette classe pour l'année scolaire en cours.</p>
      </div>

      <!-- Zone de dépôt -->
      <div
        class="relative border-2 border-dashed rounded-2xl p-12 text-center transition-all cursor-pointer"
        :class="dragOver ? 'border-emerald-400 bg-emerald-50 dark:bg-emerald-500/10' : fichier ? 'border-emerald-400 bg-emerald-50/50 dark:bg-emerald-500/5' : 'border-slate-200 bg-white hover:border-slate-300 dark:border-slate-700 dark:bg-slate-900 dark:hover:border-slate-600'"
        @dragover.prevent="dragOver = true"
        @dragleave="dragOver = false"
        @drop.prevent="onDrop"
        @click="$refs.fileInput.click()"
      >
        <input ref="fileInput" type="file" accept=".csv" class="hidden" @change="onFileChange">

        <div v-if="!fichier">
          <div class="inline-flex items-center justify-center w-16 h-16 rounded-2xl bg-slate-100 dark:bg-slate-800 mb-4">
            <FileSpreadsheet class="w-8 h-8 text-slate-400 dark:text-slate-500" />
          </div>
          <p class="text-lg font-semibold text-slate-700 dark:text-slate-200 mb-1">Glissez votre fichier ici</p>
          <p class="text-sm text-slate-500 dark:text-slate-400">ou cliquez pour parcourir vos fichiers</p>
          <p class="text-xs text-slate-400 dark:text-slate-500 mt-3">Format accepté : .csv (séparateur « ; » ou « , »)</p>
        </div>
        <div v-else class="flex items-center justify-center gap-4">
          <div class="w-12 h-12 rounded-xl bg-emerald-100 dark:bg-emerald-500/15 flex items-center justify-center">
            <FileSpreadsheet class="w-6 h-6 text-emerald-600 dark:text-emerald-400" />
          </div>
          <div class="text-left">
            <div class="font-semibold text-slate-900 dark:text-white">{{ fichier.name }}</div>
            <div class="text-sm text-slate-500 dark:text-slate-400">{{ (fichier.size / 1024).toFixed(1) }} Ko</div>
          </div>
          <button class="ml-4 p-2 text-slate-400 hover:text-slate-700 hover:bg-slate-100 dark:hover:text-slate-200 dark:hover:bg-slate-700 rounded-lg" @click.stop="fichier = null">
            <X class="w-4 h-4" />
          </button>
        </div>
      </div>

      <!-- Format attendu -->
      <div class="bg-slate-50 dark:bg-slate-800/60 rounded-2xl border border-slate-200 dark:border-slate-700 p-5">
        <h3 class="font-bold text-slate-800 dark:text-slate-200 mb-3 flex items-center gap-2">
          <FileSpreadsheet class="w-4 h-4 text-slate-500 dark:text-slate-400" /> Format du fichier attendu
        </h3>
        <div class="flex flex-wrap gap-2">
          <span v-for="col in templateColonnes" :key="col" class="px-3 py-1 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-full text-xs font-mono text-slate-600 dark:text-slate-300 shadow-sm">
            {{ col }}
          </span>
        </div>
        <button @click="telechargerModele" class="mt-4 inline-flex items-center gap-2 text-sm text-emerald-600 dark:text-emerald-400 font-medium hover:text-emerald-700 dark:hover:text-emerald-300">
          <Download class="w-4 h-4" /> Télécharger le modèle Excel vide (CSV)
        </button>
      </div>

      <!-- Erreurs / Résultats -->
      <div v-if="erreur" class="rounded-xl bg-red-50 dark:bg-red-500/10 border border-red-100 dark:border-red-500/20 p-4 flex items-start gap-3">
        <AlertCircle class="w-5 h-5 text-red-500 mt-0.5" />
        <div class="text-red-700 dark:text-red-300 text-sm">{{ erreur }}</div>
      </div>

      <div v-if="resultat" class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl overflow-hidden shadow-sm">
        <div class="p-5 border-b border-slate-100 dark:border-slate-800 flex items-center gap-2">
          <CheckCircle2 class="w-5 h-5 text-emerald-500" />
          <h3 class="font-bold text-slate-900 dark:text-white">Résultats de l'importation</h3>
        </div>
        <div class="grid grid-cols-3 divide-x divide-slate-100 dark:divide-slate-800">
          <div class="p-5 text-center">
            <div class="text-3xl font-black text-slate-900 dark:text-white">{{ resultat.total }}</div>
            <div class="text-sm text-slate-500 dark:text-slate-400 mt-1">Lignes lues</div>
          </div>
          <div class="p-5 text-center">
            <div class="text-3xl font-black text-emerald-600 dark:text-emerald-400">{{ resultat.crees }}</div>
            <div class="text-sm text-slate-500 dark:text-slate-400 mt-1">Élèves créés</div>
          </div>
          <div class="p-5 text-center">
            <div class="text-3xl font-black text-amber-600 dark:text-amber-400">{{ resultat.echoues.length }}</div>
            <div class="text-sm text-slate-500 dark:text-slate-400 mt-1">Lignes en échec</div>
          </div>
        </div>
        <div v-if="resultat.echoues.length" class="border-t border-slate-100 dark:border-slate-800 p-5">
          <p class="text-sm font-semibold text-amber-700 dark:text-amber-300 mb-2">Détail des échecs :</p>
          <div class="space-y-1">
            <div v-for="(e, i) in resultat.echoues" :key="i" class="text-xs text-amber-600 dark:text-amber-400 bg-amber-50 dark:bg-amber-500/10 px-3 py-1.5 rounded-lg">
              Ligne {{ e.ligne }} : <strong>{{ e.nom || '—' }}</strong> — {{ e.raison }}
            </div>
          </div>
        </div>
      </div>

      <div class="flex justify-end">
        <button
          :disabled="!fichier || enCours"
          class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white px-8 py-3 font-bold text-sm disabled:opacity-50 transition-all shadow-sm shadow-emerald-600/20"
          @click="importer"
        >
          <Loader2 v-if="enCours" class="w-4 h-4 animate-spin" />
          <UploadCloud v-else class="w-4 h-4" />
          {{ enCours ? 'Importation en cours...' : 'Lancer l\'importation' }}
        </button>
      </div>
    </div>

    <!-- ===== EXPORT ===== -->
    <div v-else class="space-y-6">
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
        <!-- Liste imprimable des bulletins -->
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-6 shadow-sm">
          <div class="w-10 h-10 rounded-xl bg-red-50 dark:bg-red-500/15 text-red-600 dark:text-red-400 flex items-center justify-center mb-4">
            <FileDown class="w-5 h-5" />
          </div>
          <h3 class="font-bold text-slate-900 dark:text-white mb-2">Bulletins PDF en lot</h3>
          <p class="text-sm text-slate-500 dark:text-slate-400 mb-5">Génère une liste imprimable des élèves d'une classe pour le trimestre choisi, prête à exporter en PDF via le navigateur.</p>
          <div class="space-y-3 mb-5">
            <select v-model="classeExport" class="block w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg text-sm dark:text-white focus:ring-2 focus:ring-emerald-500/20 outline-none">
              <option value="" disabled>Choisir une classe…</option>
              <option v-for="c in classes" :key="c.id" :value="c.id">{{ c.nom }}</option>
            </select>
            <select v-model="trimestreExport" class="block w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm dark:text-white focus:ring-2 focus:ring-red-500/20 focus:border-red-500 outline-none">
              <option value="" disabled>Choisir un trimestre…</option>
              <option v-for="t in trimestres" :key="t.id" :value="t.id">Trimestre {{ t.numero ?? t.id }}</option>
            </select>
          </div>
          <button :disabled="!classeExport || !trimestreExport || enCours" @click="exporterPDF" class="w-full flex items-center justify-center gap-2 rounded-xl bg-red-500 hover:bg-red-600 text-white py-2.5 text-sm font-bold disabled:opacity-50 transition-all">
            <Loader2 v-if="enCours" class="w-4 h-4 animate-spin" />
            <FileDown v-else class="w-4 h-4" />
            {{ enCours ? 'Génération...' : 'Générer le PDF groupé' }}
          </button>
        </div>

        <!-- Export CSV Élèves -->
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-6 shadow-sm">
          <div class="w-10 h-10 rounded-xl bg-emerald-50 dark:bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 flex items-center justify-center mb-4">
            <FileSpreadsheet class="w-5 h-5" />
          </div>
          <h3 class="font-bold text-slate-900 dark:text-white mb-2">Export liste d'élèves (CSV)</h3>
          <p class="text-sm text-slate-500 dark:text-slate-400 mb-5">Exporte la liste complète des élèves au format CSV, ouvrable dans Excel.</p>
          <div class="space-y-3 mb-5">
            <div class="flex items-center gap-2 p-3 bg-slate-50 dark:bg-slate-800/60 rounded-xl text-sm dark:text-slate-200">
              <CheckCircle2 class="w-4 h-4 text-emerald-500" /><span>Informations personnelles</span>
            </div>
            <div class="flex items-center gap-2 p-3 bg-slate-50 dark:bg-slate-800/60 rounded-xl text-sm dark:text-slate-200">
              <CheckCircle2 class="w-4 h-4 text-emerald-500" /><span>Contacts tuteurs</span>
            </div>
            <div class="flex items-center gap-2 p-3 bg-slate-50 dark:bg-slate-800/60 rounded-xl text-sm dark:text-slate-200">
              <CheckCircle2 class="w-4 h-4 text-emerald-500" /><span>Classe et niveau</span>
            </div>
          </div>
          <button @click="exporterExcel" :disabled="enCours" class="w-full flex items-center justify-center gap-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white py-2.5 text-sm font-bold disabled:opacity-50 transition-all">
            <Download class="w-4 h-4" />
            Exporter en CSV
          </button>
        </div>
      </div>
    </div>

    <UiModal
      :ouvert="!!classeBordereau"
      @fermer="classeBordereau = null"
      titre="Récapitulatif imprimable"
      :sous-titre="classeBordereau ? `${classeBordereau.classe} · Trimestre ${classeBordereau.trimestre} · ${classeBordereau.eleves.length} élève(s)` : ''"
      large
    >
      <div v-if="classeBordereau">
        <p class="text-xs text-slate-500 dark:text-slate-400 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 mb-4">
          Aucun PDF groupé n'est encore disponible côté serveur : cette vue affiche la liste des bulletins de la sélection. Cliquez sur « Imprimer » pour générer le document via votre navigateur.
        </p>
        <div class="overflow-x-auto rounded-xl border border-slate-100 dark:border-slate-800">
          <table class="w-full text-sm">
            <thead>
              <tr class="bg-slate-50 dark:bg-slate-800/60 text-left text-xs uppercase text-slate-500 dark:text-slate-400">
                <th class="px-4 py-2.5">N°</th>
                <th class="px-4 py-2.5">Matricule</th>
                <th class="px-4 py-2.5">Nom</th>
                <th class="px-4 py-2.5">Prénoms</th>
                <th class="px-4 py-2.5 text-center">Sexe</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-50 dark:divide-slate-800">
              <tr v-for="(e, i) in classeBordereau.eleves" :key="i" class="hover:bg-emerald-50/40 dark:hover:bg-emerald-500/5 transition-colors">
                <td class="px-4 py-2 text-slate-400 dark:text-slate-500">{{ i + 1 }}</td>
                <td class="px-4 py-2 font-mono text-slate-500 dark:text-slate-400">{{ e.matricule }}</td>
                <td class="px-4 py-2 font-semibold text-slate-900 dark:text-white">{{ e.nom }}</td>
                <td class="px-4 py-2 text-slate-600 dark:text-slate-300">{{ e.prenoms }}</td>
                <td class="px-4 py-2 text-center">
                  <span v-if="e.sexe === 'M'" class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-black bg-blue-100/80 dark:bg-blue-500/15 text-blue-700 dark:text-blue-300">M</span>
                  <span v-else-if="e.sexe === 'F'" class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-black bg-pink-100/80 dark:bg-pink-500/15 text-pink-700 dark:text-pink-300">F</span>
                  <span v-else class="text-slate-400 dark:text-slate-500">-</span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <p v-if="classeBordereau.eleves.length === 0" class="text-sm text-slate-500 dark:text-slate-400 text-center py-4">Aucun élève dans cette classe.</p>
      </div>
      <template #pied>
        <button @click="classeBordereau = null" class="rounded-xl px-5 py-2.5 text-sm font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors">
          Fermer
        </button>
        <button @click="imprimer" class="inline-flex items-center gap-2 rounded-xl bg-red-500 hover:bg-red-600 text-white px-5 py-2.5 text-sm font-bold transition-all">
          <Printer class="w-4 h-4" /> Imprimer
        </button>
      </template>
    </UiModal>
  </div>
</template>