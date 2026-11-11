import http from 'k6/http'
import { check, sleep } from 'k6'
import { Counter } from 'k6/metrics'

/**
 * Charge et résistance de l'espace famille.
 *
 * Deux scénarios, deux questions :
 * - lecture : l'API tient-elle la charge quand plusieurs familles consultent
 *   leurs enfants en même temps ?
 * - bruteforce : le throttle du login coupe-t-il vraiment une série de mots
 *   de passe, ou laisse-t-il deviner un mot de passe court ?
 *
 * Lancer (compte parent de démonstration) :
 *   k6 run -e IDENTIFIANT=parent0001@collyc.bj -e MOT_DE_PASSE=password tests/Charge/espace-parent.js
 *
 * Le seuil de latence vaut pour un serveur d'application (php-fpm derrière
 * nginx). `php artisan serve` traite une requête à la fois : il dépassera
 * toujours ce seuil, et c'est le serveur de développement qui est mesuré, pas
 * l'application. Ajuster si besoin avec -e SEUIL_P95=3000.
 *
 * Ne vise que des routes en lecture : aucune donnée n'est créée ni modifiée.
 */

const BASE = __ENV.BASE_URL || 'http://127.0.0.1:8000/api/v1'
const IDENTIFIANT = __ENV.IDENTIFIANT || 'parent0001@collyc.bj'
const MOT_DE_PASSE = __ENV.MOT_DE_PASSE || 'password'
const SEUIL_P95 = Number(__ENV.SEUIL_P95 || 800)

const loginsBloques = new Counter('logins_bloques')

export const options = {
  scenarios: {
    lecture: {
      executor: 'ramping-vus',
      startVUs: 1,
      stages: [
        { duration: '10s', target: 5 },
        { duration: '20s', target: 10 },
        { duration: '5s', target: 0 },
      ],
      exec: 'lecture',
    },
    bruteforce: {
      executor: 'per-vu-iterations',
      vus: 1,
      iterations: 15,
      startTime: '40s',
      exec: 'bruteforce',
    },
  },
  thresholds: {
    'http_req_duration{scenario:lecture}': [`p(95)<${SEUIL_P95}`],
    'http_req_failed{scenario:lecture}': ['rate<0.01'],
    logins_bloques: ['count>=1'],
  },
}

export function setup() {
  const reponse = http.post(
    `${BASE}/auth/login`,
    JSON.stringify({ identifiant: IDENTIFIANT, password: MOT_DE_PASSE }),
    { headers: { 'Content-Type': 'application/json' } },
  )

  check(reponse, { 'connexion du compte de test': (r) => r.status === 200 })

  return { jeton: reponse.json('token') }
}

export function lecture (donnees) {
  const entetes = { headers: { Authorization: `Bearer ${donnees.jeton}` } }

  const enfants = http.get(`${BASE}/espace/enfants`, entetes)
  check(enfants, { 'liste des enfants': (r) => r.status === 200 })

  const moi = http.get(`${BASE}/auth/me`, entetes)
  check(moi, { 'profil': (r) => r.status === 200 })

  const enfantsLus = enfants.status === 200 ? enfants.json('data') ?? [] : []

  for (const enfant of enfantsLus) {
    const frais = http.get(`${BASE}/espace/enfants/${enfant.id}/frais`, entetes)
    check(frais, { 'scolarité': (r) => r.status === 200 })

    const alertes = http.get(`${BASE}/espace/enfants/${enfant.id}/alertes`, entetes)
    check(alertes, { 'alertes': (r) => r.status === 200 })
  }

  sleep(1)
}

export function bruteforce () {
  const reponse = http.post(
    `${BASE}/auth/login`,
    JSON.stringify({ identifiant: IDENTIFIANT, password: `faux-${__ITER}` }),
    { headers: { 'Content-Type': 'application/json' } },
  )

  if (reponse.status === 429) {
    loginsBloques.add(1)
  } else {
    check(reponse, { 'tentative refusée': (r) => r.status === 422 })
  }
}
