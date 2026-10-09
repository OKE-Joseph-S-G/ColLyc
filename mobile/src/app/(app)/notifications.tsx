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

type Notification = {
  id: string;
  titre: string;
  message: string;
  icone: string;
  type: string;
  lue: boolean;
  cree_le: string | null;
};

export default function Notifications() {
  const { token } = useAuth();
  const [notifications, setNotifications] = useState<Notification[]>([]);
  const [chargement, setChargement] = useState(true);
  const [rafraichissement, setRafraichissement] = useState(false);
  const [erreur, setErreur] = useState<string | null>(null);

  const charger = useCallback(async () => {
    try {
      const reponse = await requete<{ data: Notification[] }>('/notifications', { token });
      setNotifications(reponse.data ?? []);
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

  const marquerLue = useCallback(
    async (notification: Notification) => {
      if (notification.lue) {
        return;
      }

      setNotifications((precedentes) =>
        precedentes.map((item) => (item.id === notification.id ? { ...item, lue: true } : item)),
      );

      try {
        await requete(`/notifications/${notification.id}/lue`, { method: 'POST', token });
      } catch {
        // La notification restera affichée comme non lue et sera rejouée.
      }
    },
    [token],
  );

  const toutMarquerLues = useCallback(async () => {
    setNotifications((precedentes) => precedentes.map((item) => ({ ...item, lue: true })));
    try {
      await requete('/notifications/lues-toutes', { method: 'POST', token });
    } catch {
      await charger();
    }
  }, [token, charger]);

  if (chargement) {
    return (
      <Ecran>
        <View style={styles.centre}>
          <ActivityIndicator color={Palette.emeraude} />
        </View>
      </Ecran>
    );
  }

  const aDesNonLues = notifications.some((item) => !item.lue);

  return (
    <Ecran>
      <FlatList
        data={notifications}
        keyExtractor={(item) => item.id}
        contentContainerStyle={styles.contenu}
        refreshControl={<RefreshControl refreshing={rafraichissement} onRefresh={rafraichir} tintColor={Palette.emeraude} />}
        ListHeaderComponent={
          aDesNonLues ? (
            <Pressable onPress={toutMarquerLues} style={styles.actionTout}>
              <Text style={styles.actionToutTexte}>Tout marquer comme lu</Text>
            </Pressable>
          ) : null
        }
        ListEmptyComponent={
          erreur ? (
            <Carte>
              <EtatVide titre="Impossible de charger" message={erreur} />
            </Carte>
          ) : (
            <Carte>
              <EtatVide titre="Aucune notification" message="Les alertes et rappels de l'école apparaîtront ici." />
            </Carte>
          )
        }
        renderItem={({ item }) => (
          <Pressable onPress={() => marquerLue(item)}>
            <Carte style={[styles.carte, !item.lue ? styles.nonLue : null]}>
              <View style={styles.entete}>
                <Text style={styles.titre}>{item.titre}</Text>
                {!item.lue ? <View style={styles.pastille} /> : null}
              </View>
              <Text style={styles.message}>{item.message}</Text>
              {item.cree_le ? <Text style={styles.meta}>{item.cree_le}</Text> : null}
            </Carte>
          </Pressable>
        )}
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
  actionTout: {
    alignSelf: 'flex-end',
    paddingVertical: Espacement.xs,
  },
  actionToutTexte: {
    color: Palette.emeraude,
    fontWeight: '700',
    fontSize: Typo.petit,
  },
  carte: {
    gap: Espacement.xs,
  },
  nonLue: {
    borderColor: Palette.emeraude,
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
  message: {
    fontSize: Typo.petit,
    color: Palette.ardoiseMoyenne,
    lineHeight: 20,
  },
  meta: {
    fontSize: Typo.minuscule,
    color: Palette.gris,
  },
});
