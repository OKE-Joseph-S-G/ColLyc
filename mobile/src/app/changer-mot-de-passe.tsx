import { useState } from 'react';
import { StyleSheet, Text, TextInput } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { Bouton } from '@/components/ui';
import { useAuth } from '@/context/auth';
import { Espacement, Palette, Rayon, Typo } from '@/lib/theme';

export default function ChangerMotDePasse() {
  const { changerMotDePasse } = useAuth();
  const [motDePasse, setMotDePasse] = useState('');
  const [confirmation, setConfirmation] = useState('');
  const [erreur, setErreur] = useState<string | null>(null);
  const [enCours, setEnCours] = useState(false);

  const valider = async () => {
    setErreur(null);

    if (motDePasse.length < 8) {
      setErreur('Le mot de passe doit contenir au moins 8 caractères.');
      return;
    }

    if (motDePasse !== confirmation) {
      setErreur('Les deux saisies ne correspondent pas.');
      return;
    }

    setEnCours(true);
    try {
      await changerMotDePasse(motDePasse, confirmation);
    } catch (probleme) {
      setErreur(probleme instanceof Error ? probleme.message : 'Modification impossible.');
    } finally {
      setEnCours(false);
    }
  };

  return (
    <SafeAreaView style={styles.conteneur}>
      <Text style={styles.titre}>Nouveau mot de passe</Text>
      <Text style={styles.texte}>
        Pour sécuriser votre compte, choisissez un mot de passe personnel. Il remplace le mot de passe provisoire fourni par l&apos;école.
      </Text>

      <Text style={styles.etiquette}>Nouveau mot de passe</Text>
      <TextInput
        value={motDePasse}
        onChangeText={setMotDePasse}
        secureTextEntry
        placeholder="Au moins 8 caractères"
        placeholderTextColor="#94A3B8"
        style={styles.champ}
      />

      <Text style={[styles.etiquette, styles.etiquetteSuivante]}>Confirmer le mot de passe</Text>
      <TextInput
        value={confirmation}
        onChangeText={setConfirmation}
        secureTextEntry
        placeholder="Ressaisissez le mot de passe"
        placeholderTextColor="#94A3B8"
        style={styles.champ}
      />

      {erreur ? <Text style={styles.erreur}>{erreur}</Text> : null}

      <Bouton titre="Valider" onPress={valider} enCours={enCours} large />
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  conteneur: {
    flex: 1,
    backgroundColor: Palette.blanc,
    padding: Espacement.xl,
    justifyContent: 'center',
  },
  titre: {
    fontSize: 24,
    fontWeight: '800',
    color: Palette.ardoise,
    marginBottom: Espacement.sm,
  },
  texte: {
    fontSize: Typo.petit,
    color: Palette.gris,
    lineHeight: 20,
    marginBottom: Espacement.xl,
  },
  etiquette: {
    fontSize: Typo.petit,
    fontWeight: '700',
    color: Palette.ardoiseMoyenne,
    marginBottom: Espacement.xs,
  },
  etiquetteSuivante: {
    marginTop: Espacement.lg,
  },
  champ: {
    borderWidth: 1,
    borderColor: Palette.bordure,
    borderRadius: Rayon.md,
    paddingHorizontal: Espacement.md,
    paddingVertical: Espacement.md,
    fontSize: Typo.corps,
    color: Palette.ardoise,
    backgroundColor: Palette.fond,
  },
  erreur: {
    color: Palette.rouge,
    fontSize: Typo.petit,
    marginTop: Espacement.md,
  },
});
