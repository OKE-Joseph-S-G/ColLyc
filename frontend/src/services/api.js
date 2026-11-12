/**
 * L'API suit l'hôte utilisé pour ouvrir le frontend.
 *
 * Indispensable pour le PNA (Private Network Access) des navigateurs : depuis
 * http://<ip-lan>:5174, un appel vers http://127.0.0.1:8000 est bloqué, car
 * 127.0.0.1 est un espace d'adresses plus privé que celui de l'origine. En
 * ciblant le même hôte, la requête reste dans le même espace et passe.
 * VITE_API_URL permet de surcharger ce comportement (proxy, tunnel, build).
 *
 * Authentification : le SPA n'a plus de jeton en localStorage. Sanctum pose un
 * cookie de session HttpOnly, que le JavaScript ne peut pas lire ; seules les
 * requêtes `credentials: 'include'` le transmettent. Chaque écriture porte le
 * jeton CSRF de Sanctum (cookie XSRF-TOKEN → en-tête X-XSRF-TOKEN).
 */
const API_BASE = (import.meta.env.VITE_API_URL ?? `http://${window.location.hostname}:8000/api/v1`)
  .replace(/\/$/, '')

/** Racine de l'API, sans le préfixe /api ou /api/v1, pour la route CSRF. */
const API_ORIGINE = API_BASE.replace(/\/api(?:\/v1)?$/, '')

/** Notifie la perte de session (401) à l'application, qui doit vider le store. */
const abonnesSessionExpiree = new Set()

export function surSessionExpiree (rappel) {
  abonnesSessionExpiree.add(rappel)
  return () => abonnesSessionExpiree.delete(rappel)
}

function sessionExpiree () {
  localStorage.removeItem('collyc_user')

  for (const rappel of abonnesSessionExpiree) rappel()
}

/** Lit un cookie du document. Retourne '' si les cookies sont inaccessibles. */
function lireCookie (nom) {
  if (typeof document === 'undefined' || !document.cookie) return ''

  const prefixe = `${nom}=`

  for (const morceau of document.cookie.split(';')) {
    const net = morceau.trim()
    if (net.startsWith(prefixe)) return decodeURIComponent(net.slice(prefixe.length))
  }

  return ''
}

/** Demande un cookie CSRF neuf à Sanctum (utile avant toute écriture). */
async function renouvelerCsrf () {
  await fetch(`${API_ORIGINE}/sanctum/csrf-cookie`, {
    credentials: 'include',
    headers: { Accept: 'application/json' },
  })
}

/**
 * En-têtes communs. Le jeton CSRF n'est ajouté que s'il existe : une lecture
 * (GET) n'en a pas besoin, et une écriture le réclame.
 */
function entetes (json = true) {
  const xsrf = lireCookie('XSRF-TOKEN')

  return {
    ...(json ? { 'Content-Type': 'application/json' } : {}),
    Accept: 'application/json',
    ...(xsrf ? { 'X-XSRF-TOKEN': xsrf } : {}),
  }
}

async function request (chemin, { method = 'GET', body } = {}, reessai = true) {
  const ecriture = method !== 'GET' && method !== 'HEAD'

  // Premier appel d'une session : Sanctum doit d'abord poser son cookie CSRF,
  // sinon Laravel répond 419 à la moindre écriture.
  if (ecriture && !lireCookie('XSRF-TOKEN')) await renouvelerCsrf()

  const reponse = await fetch(`${API_BASE}${chemin}`, {
    method,
    credentials: 'include',
    headers: entetes(),
    body: body === undefined ? undefined : JSON.stringify(body),
  })

  // Cookie CSRF périmé (session expirée côté serveur) : on en redemande un et
  // on rejoue une seule fois, plutôt que d'afficher un 419 incompréhensible.
  if (reponse.status === 419 && ecriture && reessai) {
    await renouvelerCsrf()
    return request(chemin, { method, body }, false)
  }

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
}

/** Envoie un fichier multipart (FormData) authentifié. */
export async function apiUpload (chemin, formData) {
  if (!lireCookie('XSRF-TOKEN')) await renouvelerCsrf()

  const reponse = await fetch(`${API_BASE}${chemin}`, {
    method: 'POST',
    credentials: 'include',
    headers: entetes(false),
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
    credentials: 'include',
    headers: { Accept: 'application/json' },
  })

  if (!reponse.ok) throw new Error('Impossible de générer le PDF.')

  const blob = await reponse.blob()
  window.open(URL.createObjectURL(blob), '_blank')
}

export async function ouvrirPdfUrl (chemin) {
  const reponse = await fetch(`${API_BASE}${chemin}`, {
    credentials: 'include',
    headers: { Accept: 'application/json' },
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
    credentials: 'include',
    headers: { Accept: 'application/json' },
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
    credentials: 'include',
    headers: { Accept: 'application/json' },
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
