const API_BASE = import.meta.env.VITE_API_URL ?? 'http://127.0.0.1:8000/api/v1'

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
    localStorage.removeItem('collyc_token')
    localStorage.removeItem('collyc_user')
    throw new Error('Session expirée. Reconnectez-vous.')
  }

  const contentType = reponse.headers.get('Content-Type') ?? ''

  if (!reponse.ok) {
    const payload = contentType.includes('json') ? await reponse.json() : {}
    const message = payload.message
      ?? Object.values(payload.errors ?? {}).flat()[0]
      ?? `Erreur ${reponse.status}`
    throw new Error(message)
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
    localStorage.removeItem('collyc_token')
    localStorage.removeItem('collyc_user')
    throw new Error('Session expirée. Reconnectez-vous.')
  }

  if (!reponse.ok) {
    const payload = await reponse.json().catch(() => ({}))
    throw new Error(payload.message ?? `Erreur ${reponse.status}`)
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

/** Télécharge un fichier (Excel/PDF) authentifié en tant qu'attachement. */
export async function telechargerFichier (chemin, nomParDefaut) {
  const reponse = await fetch(`${API_BASE}${chemin}`, {
    headers: { Authorization: `Bearer ${token()}` },
  })

  if (!reponse.ok) {
    const payload = await reponse.json().catch(() => ({}))
    throw new Error(payload.message ?? `Erreur ${reponse.status}`)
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
