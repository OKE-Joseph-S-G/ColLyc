import { StyleSheet, Text, View } from 'react-native';

import { AccueilEnseignant } from '@/components/AccueilEnseignant';
import { AccueilParent } from '@/components/AccueilParent';
import { Carte, Ecran, EtatVide } from '@/components/ui';
import { useAuth } from '@/context/auth';
import { Espacement, Palette, Typo } from '@/lib/theme';

export default function Accueil() {
  const { estParent, estEnseignant, utilisateur } = useAuth();

  if (estParent) {
    return <AccueilParent />;
  }

  if (estEnseignant) {
    return <AccueilEnseignant />;
  }

  return (
    <Ecran>
      <View style={styles.conteneur}>
        <Text style={styles.bonjour}>Bonjour {utilisateur?.nom_complet ?? ''}</Text>
        <Carte style={styles.carte}>
          <EtatVide
            titre="Espace mobile réservé"
            message="La version mobile accompagne les familles et les enseignants. Le pilotage de l'établissement reste sur la version web."
          />
        </Carte>
      </View>
    </Ecran>
  );
}

const styles = StyleSheet.create({
  conteneur: {
    flex: 1,
    padding: Espacement.lg,
    gap: Espacement.md,
  },
  bonjour: {
    fontSize: Typo.titre,
    fontWeight: '800',
    color: Palette.ardoise,
  },
  carte: {
    marginTop: Espacement.sm,
  },
});
