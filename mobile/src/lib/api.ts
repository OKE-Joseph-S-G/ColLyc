import Constants from 'expo-constants';

/**
 * L'API tourne sur le même ordinateur que le serveur de développement Expo.
 * On reconstruit donc l'URL à partir de l'hôte du bundler, ce qui évite de
 * coder en dur une adresse LAN qui change à chaque réseau. En production,
 * EXPO_PUBLIC_API_URL prend le relais.
 */
function resoudreBaseApi(): string {
  const explicite = process.env.EXPO_PUBLIC_API_URL;
  if (explicite) {
    return explicite.replace(/\/$/, '');
  }

  const hote = Constants.expoConfig?.hostUri?.split(':')[0];
  if (hote) {
    return `http://${hote}:8000/api/v1`;
  }

  return 'http://127.0.0.1:8000/api/v1';
}

export const BASE_API = resoudreBaseApi();

export class ApiError extends Error {
  constructor(
    message: string,
    public readonly status: number,
    public readonly data: Record<string, unknown>,
  ) {
    super(message);
    this.name = 'ApiError';
  }
}

/**
 * Chaque écran reçoit le jeton courant par le contexte d'authentification.
 * Le rafraîchissement d'un jeton expiré est signalé au provider, qui vide la
 * session et laisse la garde de navigation ramener l'utilisateur au login.
 */
export async function requete<T = unknown>(
  chemin: string,
  options: { method?: string; body?: unknown; token?: string | null } = {},
): Promise<T> {
  const { method = 'GET', body, token } = options;

  const reponse = await fetch(`${BASE_API}${chemin}`, {
    method,
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
      ...(token ? { Authorization: `Bearer ${token}` } : {}),
    },
    body: body === undefined ? undefined : JSON.stringify(body),
  });

  const typeContenu = reponse.headers.get('Content-Type') ?? '';
  const payload = typeContenu.includes('json') ? await reponse.json() : null;

  if (!reponse.ok) {
    const message =
      payload?.erreur ??
      payload?.message ??
      Object.values(payload?.errors ?? {}).flat()?.[0] ??
      `Erreur ${reponse.status}`;

    throw new ApiError(String(message), reponse.status, payload ?? {});
  }

  return payload as T;
}
