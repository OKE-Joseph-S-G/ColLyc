import { useCallback, useEffect, useState } from 'react';
import {
  ActivityIndicator,
  FlatList,
  Pressable,
  RefreshControl,
  StyleSheet,
  Text,
  View,
} from 'react-native';

import { Carte, Ecran, EtatVide } from '@/components/ui';
import { useAuth } from '@/context/auth';
import { requete } from '@/lib/api';
import { Espacement, Palette, Rayon, Typo } from '@/lib/theme';

type Annonce = {
  id: number;
  titre: string;
  contenu: string;
  audience: string;
  audience_libelle: string;
  auteur: string | null;
  publie_le_humain: string | null;
  lue: boolean;
};

export default function Annonces() {
  const { token } = useAuth();
  const [annonces, setAnnonces] = useState<Annonce[]>([]);
  const [chargement, setChargement] = useState(true);
  const [rafraichissement, setRafraichissement] = useState(false);
  const [ouverte, setOuverte] = useState<number | null>(null);
  const [erreur, setErreur] = useState<string | null>(null);

  const charger = useCallback(async () => {
    try {
      const reponse = await requete<{ data: Annonce[] }>('/annonces', { token });
      setAnnonces(reponse.data ?? []);
      setErreur(null);
    } catch (probleme) {
      setErreur(probleme instanceof Error ? probleme.message : 'Chargement impossible.');
    }
  }, [token]);

  useEffect(() => {
    let actif = true;

    (async () => {
      await charger();
      if (actif) {
        setChargement(false);
      }
    })();

    return () => {
      actif = false;
    };
  }, [charger]);

  const rafraichir = useCallback(async () => {
    setRafraichissement(true);
    await charger();
    setRafraichissement(false);
  }, [charger]);

  const ouvrir = useCallback(
    async (annonce: Annonce) => {
      const ouverteMaintenant = ouverte !== annonce.id;
      setOuverte(ouverteMaintenant ? annonce.id : null);

      if (ouverteMaintenant && !annonce.lue) {
        setAnnonces((precedentes) =>
          precedentes.map((item) => (item.id === annonce.id ? { ...item, lue: true } : item)),
        );
        try {
          await requete(`/annonces/${annonce.id}/lue`, { method: 'POST', token });
        } catch {
          // La lecture sera rejouée au prochain affichage.
        }
      }
    },
    [ouverte, token],
  );

  if (chargement) {
    return (
      <Ecran>
        <View style={styles.centre}>
          <ActivityIndicator color={Palette.emeraude} />
        </View>
      </Ecran>
    );
  }

  return (
    <Ecran>
      <FlatList
        data={annonces}
        keyExtractor={(item) => String(item.id)}
        contentContainerStyle={styles.contenu}
        refreshControl={<RefreshControl refreshing={rafraichissement} onRefresh={rafraichir} tintColor={Palette.emeraude} />}
        ListEmptyComponent={
          erreur ? (
            <Carte>
              <EtatVide titre="Impossible de charger" message={erreur} />
            </Carte>
          ) : (
            <Carte>
              <EtatVide titre="Aucune annonce" message="Vous serez prévenu ici dès qu'un message sera publié." />
            </Carte>
          )
        }
        renderItem={({ item }) => {
          const estOuverte = ouverte === item.id;

          return (
            <Pressable onPress={() => ouvrir(item)}>
              <Carte style={styles.carte}>
                <View style={styles.entete}>
                  <Text style={styles.titre}>{item.titre}</Text>
                  {!item.lue ? <View style={styles.pastille} /> : null}
                </View>
                <Text style={styles.meta}>
                  {item.audience_libelle}
                  {item.auteur ? ` · ${item.auteur}` : ''}
                  {item.publie_le_humain ? ` · ${item.publie_le_humain}` : ''}
                </Text>
                <Text style={styles.texteContenu} numberOfLines={estOuverte ? undefined : 2}>
                  {item.contenu}
                </Text>
                <Text style={styles.action}>{estOuverte ? 'Réduire' : 'Lire'}</Text>
              </Carte>
            </Pressable>
          );
        }}
      />
    </Ecran>
  );
}

const styles = StyleSheet.create({
  centre: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  contenu: {
    padding: Espacement.lg,
    gap: Espacement.md,
  },
  carte: {
    gap: Espacement.sm,
  },
  entete: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: Espacement.sm,
  },
  titre: {
    flex: 1,
    fontSize: Typo.corps,
    fontWeight: '800',
    color: Palette.ardoise,
  },
  pastille: {
    width: 10,
    height: 10,
    borderRadius: Rayon.pilule,
    backgroundColor: Palette.emeraude,
    marginTop: 4,
  },
  meta: {
    fontSize: Typo.minuscule,
    color: Palette.gris,
  },
  texteContenu: {
    fontSize: Typo.petit,
    color: Palette.ardoiseMoyenne,
    lineHeight: 20,
  },
  action: {
    fontSize: Typo.petit,
    fontWeight: '700',
    color: Palette.emeraude,
    marginTop: Espacement.xs,
  },
});
