import {
  createContext,
  use,
  useCallback,
  useEffect,
  useMemo,
  useState,
  type PropsWithChildren,
} from 'react';
import * as SecureStore from 'expo-secure-store';
import { Platform } from 'react-native';

import { ApiError, requete } from '@/lib/api';

export type Utilisateur = {
  id: number;
  nom_complet: string;
  email: string | null;
  role: string;
  role_libelle: string | null;
  telephone: string | null;
  etablissement_id: number | null;
  doit_changer_mot_de_passe: boolean;
};

type ContexteAuth = {
  token: string | null;
  utilisateur: Utilisateur | null;
  chargement: boolean;
  doitChangerMotDePasse: boolean;
  connecte: boolean;
  estParent: boolean;
  estEnseignant: boolean;
  connexion: (identifiant: string, motDePasse: string) => Promise<void>;
  changerMotDePasse: (nouveau: string, confirmation: string) => Promise<void>;
  deconnexion: () => Promise<void>;
};

const CLE_JETON = 'collyc_token';
const CLE_PROFIL = 'collyc_user';

const AuthContext = createContext<ContexteAuth | null>(null);

type StockageNavigateur = {
  getItem: (cle: string) => string | null;
  setItem: (cle: string, valeur: string) => void;
  removeItem: (cle: string) => void;
};

function stockageNavigateur(): StockageNavigateur | null {
  return (globalThis as { localStorage?: StockageNavigateur }).localStorage ?? null;
}

async function lireStockage(cle: string): Promise<string | null> {
  if (Platform.OS === 'web') {
    try {
      return stockageNavigateur()?.getItem(cle) ?? null;
    } catch {
      return null;
    }
  }

  return SecureStore.getItemAsync(cle);
}

async function ecrireStockage(cle: string, valeur: string | null): Promise<void> {
  if (Platform.OS === 'web') {
    try {
      if (valeur === null) {
        stockageNavigateur()?.removeItem(cle);
      } else {
        stockageNavigateur()?.setItem(cle, valeur);
      }
    } catch {
      // localStorage indisponible : on continue sans persistance.
    }
    return;
  }

  if (valeur === null) {
    await SecureStore.deleteItemAsync(cle);
  } else {
    await SecureStore.setItemAsync(cle, valeur);
  }
}

export function AuthProvider({ children }: PropsWithChildren) {
  const [token, setToken] = useState<string | null>(null);
  const [utilisateur, setUtilisateur] = useState<Utilisateur | null>(null);
  const [doitChangerMotDePasse, setDoitChangerMotDePasse] = useState(false);
  const [chargement, setChargement] = useState(true);

  const enregistrer = useCallback(
    async (jeton: string, profil: Utilisateur, changementRequis = false) => {
      setToken(jeton);
      setUtilisateur(profil);
      setDoitChangerMotDePasse(changementRequis);
      await Promise.all([
        ecrireStockage(CLE_JETON, jeton),
        ecrireStockage(CLE_PROFIL, JSON.stringify(profil)),
      ]);
    },
    [],
  );

  const vider = useCallback(async () => {
    setToken(null);
    setUtilisateur(null);
    setDoitChangerMotDePasse(false);
    await Promise.all([ecrireStockage(CLE_JETON, null), ecrireStockage(CLE_PROFIL, null)]);
  }, []);

  useEffect(() => {
    let actif = true;

    (async () => {
      try {
        const [jeton, profilBrut] = await Promise.all([
          lireStockage(CLE_JETON),
          lireStockage(CLE_PROFIL),
        ]);

        if (!jeton) {
          return;
        }

        if (actif) {
          setToken(jeton);
          if (profilBrut) {
            try {
              setUtilisateur(JSON.parse(profilBrut) as Utilisateur);
            } catch {
              // Profil local illisible : /auth/me le reconstruira.
            }
          }
        }

        try {
          const reponse = await requete<{ data: Utilisateur }>('/auth/me', { token: jeton });
          if (actif) {
            setUtilisateur(reponse.data);
            setDoitChangerMotDePasse(Boolean(reponse.data.doit_changer_mot_de_passe));
          }
        } catch (erreur) {
          if (actif && erreur instanceof ApiError && erreur.status === 401) {
            await vider();
          }
        }
      } finally {
        if (actif) {
          setChargement(false);
        }
      }
    })();

    return () => {
      actif = false;
    };
  }, [vider]);

  const connexion = useCallback(
    async (identifiant: string, motDePasse: string) => {
      try {
        const reponse = await requete<{ user: Utilisateur; token: string }>('/auth/login', {
          method: 'POST',
          body: { identifiant, password: motDePasse, device_name: 'collyc-mobile' },
        });

        await enregistrer(reponse.token, reponse.user);
      } catch (erreur) {
        // Première connexion d'un parent : le serveur impose un mot de passe
        // personnel avant d'ouvrir l'accès, mais livre un jeton restreint pour
        // accomplir ce changement.
        if (
          erreur instanceof ApiError &&
          erreur.status === 403 &&
          erreur.data?.doit_changer_mot_de_passe
        ) {
          await enregistrer(String(erreur.data.token ?? ''), erreur.data.user as Utilisateur, true);
          return;
        }

        throw erreur;
      }
    },
    [enregistrer],
  );

  const changerMotDePasse = useCallback(
    async (nouveau: string, confirmation: string) => {
      await requete('/auth/premiere-connexion', {
        method: 'POST',
        token,
        body: { password: nouveau, password_confirmation: confirmation },
      });
      setDoitChangerMotDePasse(false);
      setUtilisateur((precedent) =>
        precedent ? { ...precedent, doit_changer_mot_de_passe: false } : precedent,
      );
    },
    [token],
  );

  const deconnexion = useCallback(async () => {
    try {
      if (token) {
        await requete('/auth/logout', { method: 'POST', token });
      }
    } catch {
      // La session locale doit disparaître même si le serveur est injoignable.
    } finally {
      await vider();
    }
  }, [token, vider]);

  const valeur = useMemo<ContexteAuth>(
    () => ({
      token,
      utilisateur,
      chargement,
      doitChangerMotDePasse,
      connecte: Boolean(token),
      estParent: utilisateur?.role === 'parent' || utilisateur?.role === 'eleve',
      estEnseignant: utilisateur?.role === 'enseignant',
      connexion,
      changerMotDePasse,
      deconnexion,
    }),
    [
      token,
      utilisateur,
      chargement,
      doitChangerMotDePasse,
      connexion,
      changerMotDePasse,
      deconnexion,
    ],
  );

  return <AuthContext value={valeur}>{children}</AuthContext>;
}

export function useAuth(): ContexteAuth {
  const contexte = use(AuthContext);
  if (!contexte) {
    throw new Error('useAuth doit être utilisé dans un <AuthProvider />');
  }
  return contexte;
}
