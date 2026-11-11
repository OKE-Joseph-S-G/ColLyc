/**
 * L'API suit l'hôte utilisé pour ouvrir le frontend.
 *
 * Indispensable pour le PNA (Private Network Access) des navigateurs : depuis
 * http://<ip-lan>:5174, un appel vers http://127.0.0.1:8000 est bloqué, car
 * 127.0.0.1 est un espace d'adresses plus privé que celui de l'origine. En
 * ciblant le même hôte, la requête reste dans le même espace et passe.
 * VITE_API_URL permet de surcharger ce comportement (build,.proxy, etc.).
 */
const API_BASE = import.meta.env.VITE_API_URL ?? `http://${window.location.hostname}:8000/api/v1`

/** Notifie la perte de session (401) à l'application, qui doit vider le store. */
const abonnesSessionExpiree = new Set()

export function surSessionExpiree (rappel) {
  abonnesSessionExpiree.add(rappel)
  return () => abonnesSessionExpiree.delete(rappel)
}

function sessionExpiree () {
  localStorage.removeItem('collyc_token')
  localStorage.removeItem('collyc_user')

  for (const rappel of abonnesSessionExpiree) rappel()
}

function token () {
  return localStorage.getItem('collyc_token') ?? ''
}

async function request (chemin, { method = 'GET', body } = {}) {
  const reponse = await fetch(`${API_BASE}${chemin}`, {
    method,
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
      ...(token() ? { Authorization: `Bearer ${token()}` } : {}),
    },
    body: body === undefined ? undefined : JSON.stringify(body),
  })

  if (reponse.status === 401) {
    sessionExpiree()
    throw new Error('Session expirée. Reconnectez-vous.')
  }

  const contentType = reponse.headers.get('Content-Type') ?? ''

  if (!reponse.ok) {
    const payload = contentType.includes('json') ? await reponse.json() : {}
    // `erreur` est la clé des refus métier (calendrier, autorisations) ;
    // `message` et `errors` sont les réponses natives de Laravel.
    const message = payload.erreur
      ?? payload.message
      ?? Object.values(payload.errors ?? {}).flat()[0]
      ?? `Erreur ${reponse.status}`

    // Le payload reste attaché : la connexion d'un compte à mot de passe
    // provisoire répond 403 avec un jeton restreint, ce que le store doit
    // pouvoir distinguer d'un vrai refus.
    const erreur = new Error(message)
    erreur.statut = reponse.status
    erreur.payload = payload
    throw erreur
  }

  return contentType.includes('json') ? reponse.json() : reponse.blob()
}

export const api = {
  get: (chemin) => request(chemin),
  post: (chemin, corps) => request(chemin, { method: 'POST', body: corps }),
  put: (chemin, corps) => request(chemin, { method: 'PUT', body: corps }),
  patch: (chemin, corps) => request(chemin, { method: 'PATCH', body: corps }),
  delete: (chemin) => request(chemin, { method: 'DELETE' }),
  jeton: token,
}

/** Envoie un fichier multipart (FormData) authentifié. */
export async function apiUpload (chemin, formData) {
  const reponse = await fetch(`${API_BASE}${chemin}`, {
    method: 'POST',
    headers: { Accept: 'application/json', ...(token() ? { Authorization: `Bearer ${token()}` } : {}) },
    body: formData,
  })

  if (reponse.status === 401) {
    sessionExpiree()
    throw new Error('Session expirée. Reconnectez-vous.')
  }

  if (!reponse.ok) {
    const payload = await reponse.json().catch(() => ({}))
    throw new Error(payload.erreur ?? payload.message ?? `Erreur ${reponse.status}`)
  }

  return reponse.json()
}

/** Télécharge un PDF authentifié et ouvre l'aperçu navigateur. */
export async function ouvrirPdf (id) {
  const reponse = await fetch(`${API_BASE}/bulletins/${id}/pdf`, {
    headers: { Authorization: `Bearer ${token()}` },
  })

  if (!reponse.ok) throw new Error('Impossible de générer le PDF.')

  const blob = await reponse.blob()
  window.open(URL.createObjectURL(blob), '_blank')
}

export async function ouvrirPdfUrl (chemin) {
  const reponse = await fetch(`${API_BASE}${chemin}`, {
    headers: { Authorization: `Bearer ${token()}` },
  })

  if (!reponse.ok) throw new Error('Impossible de générer le PDF.')

  const blob = await reponse.blob()
  window.open(URL.createObjectURL(blob), '_blank')
}

/** Ouvre un fichier servi par une route protégée (capture, image) dans un onglet. */
export async function ouvrirFichierUrl (chemin) {
  window.open(await apiFichierUrl(chemin), '_blank')
}

/**
 * Récupère un fichier servi par une route protégée sous forme d'URL objet,
 * pour l'afficher en aperçu dans la page. L'appelant doit révoquer l'URL
 * (`URL.revokeObjectURL`) quand il n'en a plus besoin.
 */
export async function apiFichierUrl (chemin) {
  const reponse = await fetch(`${API_BASE}${chemin}`, {
    headers: { Authorization: `Bearer ${token()}` },
  })

  if (reponse.status === 401) {
    sessionExpiree()
    throw new Error('Session expirée. Reconnectez-vous.')
  }

  if (!reponse.ok) throw new Error('Impossible d\'ouvrir ce fichier.')

  return URL.createObjectURL(await reponse.blob())
}

/**
 * Télécharge des données au format CSV (séparateur « ; ») côté client.
 * Le BOM (U+FEFF) est ajouté pour que Excel ouvre le fichier correctement.
 * @param {string} nomFichier Nom du fichier téléchargé.
 * @param {string[]} titres En-têtes de colonnes.
 * @param {Array<Array<string|number|null>>} lignes Valeurs des lignes.
 */
export function telechargerCsv (nomFichier, titres, lignes) {
  const echapper = (valeur) => {
    const texte = String(valeur ?? '')
    return /[";\n\\r]/.test(texte) ? `"${texte.replace(/"/g, '""')}"` : texte
  }
  const contenu = [titres, ...lignes]
    .map((l) => l.map(echapper).join(';'))
    .join('\r\n')
  const blob = new Blob(['\uFEFF' + contenu], { type: 'text/csv;charset=utf-8;' })
  const lien = document.createElement('a')
  lien.href = URL.createObjectURL(blob)
  lien.download = nomFichier
  document.body.appendChild(lien)
  lien.click()
  lien.remove()
  URL.revokeObjectURL(lien.href)
}

/** Télécharge un fichier (Excel/PDF) authentifié en tant qu'attachement. */
export async function telechargerFichier (chemin, nomParDefaut) {
  const reponse = await fetch(`${API_BASE}${chemin}`, {
    headers: { Authorization: `Bearer ${token()}` },
  })

  if (!reponse.ok) {
    const payload = await reponse.json().catch(() => ({}))
    throw new Error(payload.erreur ?? payload.message ?? `Erreur ${reponse.status}`)
  }

  const blob = await reponse.blob()
  const disposition = reponse.headers.get('Content-Disposition') ?? ''
  const extrait = disposition.match(/filename="?([^"]+)"?/)
  const nom = extrait?.[1] ?? nomParDefaut

  const lien = document.createElement('a')
  lien.href = URL.createObjectURL(blob)
  lien.download = nom
  document.body.appendChild(lien)
  lien.click()
  lien.remove()
  URL.revokeObjectURL(lien.href)
}
