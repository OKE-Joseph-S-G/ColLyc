import { useState } from 'react';
import { Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { Espacement, Palette, Rayon, Typo } from '@/lib/theme';

import { useAuth } from '@/context/auth';

export default function Login() {
  const { connexion } = useAuth();
  const [identifiant, setIdentifiant] = useState('');
  const [motDePasse, setMotDePasse] = useState('');
  const [erreur, setErreur] = useState<string | null>(null);
  const [enCours, setEnCours] = useState(false);

  const soumettre = async () => {
    setErreur(null);
    setEnCours(true);
    try {
      await connexion(identifiant, motDePasse);
    } catch (probleme) {
      setErreur(probleme instanceof Error ? probleme.message : 'Connexion impossible.');
    } finally {
      setEnCours(false);
    }
  };

  return (
    <SafeAreaView style={styles.conteneur}>
      <View style={styles.entete}>
        <View style={styles.embleme}>
          <Text style={styles.emblemeTexte}>ColLyc</Text>
        </View>
        <Text style={styles.titre}>Bienvenue</Text>
        <Text style={styles.sousTitre}>Connectez-vous à l&apos;espace de votre établissement.</Text>
      </View>

      <View style={styles.formulaire}>
        <Text style={styles.etiquette}>Email ou téléphone</Text>
        <TextInput
          value={identifiant}
          onChangeText={setIdentifiant}
          autoCapitalize="none"
          autoCorrect={false}
          keyboardType="email-address"
          placeholder="vous@exemple.com"
          placeholderTextColor="#94A3B8"
          style={styles.champ}
        />

        <Text style={[styles.etiquette, styles.etiquetteSuivante]}>Mot de passe</Text>
        <TextInput
          value={motDePasse}
          onChangeText={setMotDePasse}
          secureTextEntry
          placeholder="Mot de passe"
          placeholderTextColor="#94A3B8"
          style={styles.champ}
        />

        {erreur ? <Text style={styles.erreur}>{erreur}</Text> : null}

        <Pressable
          disabled={enCours}
          onPress={soumettre}
          style={[styles.bouton, enCours ? styles.inactif : null]}
        >
          <Text style={styles.boutonTexte}>{enCours ? 'Connexion...' : 'Se connecter'}</Text>
        </Pressable>
      </View>

      <Text style={styles.note}>
        Un parent reçoit son premier mot de passe de l&apos;école (matricule de l&apos;enfant) et le modifie à la première connexion.
      </Text>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  conteneur: {
    flex: 1,
    backgroundColor: Palette.ardoise,
    padding: Espacement.xl,
    justifyContent: 'center',
  },
  entete: {
    alignItems: 'center',
    marginBottom: Espacement.xxl,
  },
  embleme: {
    width: 72,
    height: 72,
    borderRadius: 20,
    backgroundColor: Palette.emeraude,
    alignItems: 'center',
    justifyContent: 'center',
    marginBottom: Espacement.lg,
  },
  emblemeTexte: {
    color: Palette.blanc,
    fontWeight: '900',
    fontSize: 18,
  },
  titre: {
    color: Palette.blanc,
    fontSize: 28,
    fontWeight: '800',
  },
  sousTitre: {
    color: '#94A3B8',
    fontSize: Typo.petit,
    marginTop: Espacement.xs,
    textAlign: 'center',
  },
  formulaire: {
    backgroundColor: Palette.blanc,
    borderRadius: Rayon.lg,
    padding: Espacement.lg,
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
  bouton: {
    backgroundColor: Palette.emeraude,
    borderRadius: Rayon.md,
    paddingVertical: Espacement.md,
    alignItems: 'center',
    marginTop: Espacement.lg,
  },
  inactif: {
    opacity: 0.6,
  },
  boutonTexte: {
    color: Palette.blanc,
    fontWeight: '800',
    fontSize: Typo.corps,
  },
  note: {
    color: '#64748B',
    fontSize: Typo.minuscule,
    marginTop: Espacement.xl,
    textAlign: 'center',
    lineHeight: 16,
  },
});
