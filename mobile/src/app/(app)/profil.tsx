import { Alert, ScrollView, StyleSheet, Text, View } from 'react-native';
import Constants from 'expo-constants';

import { Badge, Bouton, Carte, Ecran } from '@/components/ui';
import { useAuth } from '@/context/auth';
import { Espacement, Palette, Typo } from '@/lib/theme';

export default function Profil() {
  const { utilisateur, deconnexion } = useAuth();

  const confirmerDeconnexion = () => {
    Alert.alert('Se déconnecter', 'Voulez-vous fermer votre session sur cet appareil ?', [
      { text: 'Annuler', style: 'cancel' },
      { text: 'Se déconnecter', style: 'destructive', onPress: () => void deconnexion() },
    ]);
  };

  return (
    <Ecran>
      <ScrollView contentContainerStyle={styles.contenu}>
        <Carte style={styles.carte}>
          <View style={styles.entete}>
            <View style={styles.avatar}>
              <Text style={styles.avatarTexte}>
                {(utilisateur?.nom_complet ?? '?').charAt(0).toUpperCase()}
              </Text>
            </View>
            <View style={styles.identite}>
              <Text style={styles.nom}>{utilisateur?.nom_complet ?? 'Utilisateur'}</Text>
              {utilisateur?.role_libelle ? <Badge texte={utilisateur.role_libelle} ton="succes" /> : null}
            </View>
          </View>
        </Carte>

        <Carte style={styles.carte}>
          <Ligne label="Email" valeur={utilisateur?.email ?? 'Non renseigné'} />
          <Ligne label="Téléphone" valeur={utilisateur?.telephone ?? 'Non renseigné'} />
        </Carte>

        <Bouton titre="Se déconnecter" ton="danger" onPress={confirmerDeconnexion} large />

        <Text style={styles.version}>ColLyc Mobile · version {Constants.expoConfig?.version ?? '1.0.0'}</Text>
      </ScrollView>
    </Ecran>
  );
}

function Ligne({ label, valeur }: { label: string; valeur: string }) {
  return (
    <View style={styles.ligne}>
      <Text style={styles.ligneLabel}>{label}</Text>
      <Text style={styles.ligneValeur}>{valeur}</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  contenu: {
    padding: Espacement.lg,
    gap: Espacement.lg,
  },
  carte: {
    gap: Espacement.md,
  },
  entete: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: Espacement.md,
  },
  avatar: {
    width: 56,
    height: 56,
    borderRadius: 28,
    backgroundColor: Palette.emeraudeClair,
    alignItems: 'center',
    justifyContent: 'center',
  },
  avatarTexte: {
    fontSize: 24,
    fontWeight: '900',
    color: Palette.emeraudeFonce,
  },
  identite: {
    flex: 1,
    gap: Espacement.xs,
  },
  nom: {
    fontSize: Typo.sousTitre,
    fontWeight: '800',
    color: Palette.ardoise,
  },
  ligne: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    gap: Espacement.md,
  },
  ligneLabel: {
    fontSize: Typo.petit,
    color: Palette.gris,
  },
  ligneValeur: {
    flex: 1,
    textAlign: 'right',
    fontSize: Typo.petit,
    fontWeight: '700',
    color: Palette.ardoise,
  },
  version: {
    textAlign: 'center',
    fontSize: Typo.minuscule,
    color: Palette.gris,
    marginTop: Espacement.md,
  },
});
