import type { PropsWithChildren, ReactNode } from 'react';
import {
  ActivityIndicator,
  Pressable,
  StyleSheet,
  Text,
  View,
  type StyleProp,
  type ViewStyle,
} from 'react-native';

import { Espacement, Palette, Rayon, Typo } from '@/lib/theme';

export function Ecran({ children, style }: PropsWithChildren<{ style?: StyleProp<ViewStyle> }>) {
  return <View style={[styles.ecran, style]}>{children}</View>;
}

export function Carte({ children, style }: PropsWithChildren<{ style?: StyleProp<ViewStyle> }>) {
  return <View style={[styles.carte, style]}>{children}</View>;
}

export function TitreSection({ children }: { children: ReactNode }) {
  return <Text style={styles.titreSection}>{children}</Text>;
}

export function Badge({
  texte,
  ton = 'neutre',
}: {
  texte: string;
  ton?: 'neutre' | 'succes' | 'alerte' | 'danger';
}) {
  const couleurs = {
    neutre: { fond: '#F1F5F9', texte: Palette.gris },
    succes: { fond: Palette.emeraudeClair, texte: Palette.emeraudeFonce },
    alerte: { fond: '#FEF3C7', texte: Palette.ambre },
    danger: { fond: '#FEE2E2', texte: Palette.rouge },
  }[ton];

  return (
    <View style={[styles.badge, { backgroundColor: couleurs.fond }]}>
      <Text style={[styles.badgeTexte, { color: couleurs.texte }]}>{texte}</Text>
    </View>
  );
}

export function Bouton({
  titre,
  onPress,
  variante = 'plein',
  ton = 'succes',
  enCours = false,
  desactive = false,
  large = false,
}: {
  titre: string;
  onPress: () => void;
  variante?: 'plein' | 'contour';
  ton?: 'succes' | 'danger';
  enCours?: boolean;
  desactive?: boolean;
  large?: boolean;
}) {
  const fond = ton === 'danger' ? Palette.rouge : Palette.emeraude;
  const inactif = enCours || desactive;

  return (
    <Pressable
      accessibilityRole="button"
      disabled={inactif}
      onPress={onPress}
      style={[
        styles.bouton,
        large ? styles.boutonLarge : null,
        variante === 'contour'
          ? { backgroundColor: Palette.blanc, borderWidth: 1, borderColor: Palette.bordure }
          : { backgroundColor: fond },
        inactif ? styles.inactif : null,
      ]}
    >
      {enCours ? (
        <ActivityIndicator color={variante === 'contour' ? fond : Palette.blanc} />
      ) : (
        <Text style={[styles.boutonTexte, variante === 'contour' ? { color: fond } : null]}>
          {titre}
        </Text>
      )}
    </Pressable>
  );
}

export function EtatVide({ titre, message }: { titre: string; message?: string }) {
  return (
    <View style={styles.etatVide}>
      <Text style={styles.etatVideTitre}>{titre}</Text>
      {message ? <Text style={styles.etatVideMessage}>{message}</Text> : null}
    </View>
  );
}

export function Chargement({ message }: { message?: string }) {
  return (
    <View style={styles.chargement}>
      <ActivityIndicator color={Palette.emeraude} />
      {message ? <Text style={styles.chargementTexte}>{message}</Text> : null}
    </View>
  );
}

const styles = StyleSheet.create({
  ecran: {
    flex: 1,
    backgroundColor: Palette.fond,
  },
  carte: {
    backgroundColor: Palette.blanc,
    borderRadius: Rayon.lg,
    borderWidth: 1,
    borderColor: Palette.bordure,
    padding: Espacement.lg,
  },
  titreSection: {
    fontSize: Typo.sousTitre,
    fontWeight: '700',
    color: Palette.ardoise,
    marginBottom: Espacement.md,
  },
  badge: {
    alignSelf: 'flex-start',
    paddingHorizontal: Espacement.md,
    paddingVertical: Espacement.xs,
    borderRadius: Rayon.pilule,
  },
  badgeTexte: {
    fontSize: Typo.minuscule,
    fontWeight: '700',
  },
  bouton: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    borderRadius: Rayon.md,
    paddingVertical: Espacement.md,
    paddingHorizontal: Espacement.lg,
  },
  boutonLarge: {
    width: '100%',
  },
  boutonTexte: {
    fontSize: Typo.corps,
    fontWeight: '700',
    color: Palette.blanc,
  },
  inactif: {
    opacity: 0.5,
  },
  etatVide: {
    alignItems: 'center',
    paddingVertical: Espacement.xxl,
    paddingHorizontal: Espacement.lg,
  },
  etatVideTitre: {
    fontSize: Typo.corps,
    fontWeight: '700',
    color: Palette.ardoise,
  },
  etatVideMessage: {
    fontSize: Typo.petit,
    color: Palette.gris,
    marginTop: Espacement.sm,
    textAlign: 'center',
  },
  chargement: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'center',
    gap: Espacement.md,
    paddingVertical: Espacement.xxl,
  },
  chargementTexte: {
    color: Palette.gris,
    fontSize: Typo.petit,
  },
});
