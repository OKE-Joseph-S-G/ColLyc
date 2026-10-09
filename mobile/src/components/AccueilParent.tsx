import { useEffect, useState } from 'react';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { useRouter } from 'expo-router';

import { Badge, Carte, Chargement, Ecran, EtatVide } from '@/components/ui';
import { useAuth } from '@/context/auth';
import { requete } from '@/lib/api';
import { Espacement, Palette, Rayon, Typo } from '@/lib/theme';

type Bulletin = {
  moyenne_generale: number;
  rang: number | null;
  effectif_classe: number | null;
  mention: string | null;
};

type Enfant = {
  id: number;
  nom: string;
  prenoms: string;
  matricule: string;
  classe: string | null;
  dernier_bulletin: Bulletin | null;
};

export function AccueilParent() {
  const { token, utilisateur } = useAuth();
  const router = useRouter();
  const [enfants, setEnfants] = useState<Enfant[]>([]);
  const [chargement, setChargement] = useState(true);
  const [erreur, setErreur] = useState<string | null>(null);

  useEffect(() => {
    let actif = true;

    (async () => {
      try {
        const reponse = await requete<{ data: Enfant[] }>('/espace/enfants', { token });
        if (actif) {
          setEnfants(reponse.data ?? []);
        }
      } catch (probleme) {
        if (actif) {
          setErreur(probleme instanceof Error ? probleme.message : 'Chargement impossible.');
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
  }, [token]);

  if (chargement) {
    return <Chargement message="Chargement de vos enfants..." />;
  }

  return (
    <Ecran>
      <ScrollView contentContainerStyle={styles.contenu}>
        <Text style={styles.bonjour}>Bonjour {utilisateur?.nom_complet ?? ''}</Text>
        <Text style={styles.sousTitre}>Voici la situation de vos enfants.</Text>

        {erreur ? <Text style={styles.erreur}>{erreur}</Text> : null}

        {enfants.length === 0 && !erreur ? (
          <Carte>
            <EtatVide
              titre="Aucun enfant rattaché"
              message="Demandez à l'école de saisir votre email sur la fiche de votre enfant : le rattachement se fait depuis l'école."
            />
          </Carte>
        ) : null}

        {enfants.map((enfant) => {
          const bulletin = enfant.dernier_bulletin;

          return (
            <Pressable key={enfant.id} onPress={() => router.push(`/enfant/${enfant.id}`)}>
              <Carte style={styles.carteEnfant}>
                <View style={styles.enteteEnfant}>
                  <View style={styles.miniature}>
                    <Text style={styles.miniatureTexte}>{enfant.prenoms.charAt(0).toUpperCase()}</Text>
                  </View>
                  <View style={styles.identite}>
                    <Text style={styles.nom}>{enfant.nom} {enfant.prenoms}</Text>
                    <Text style={styles.details}>{enfant.classe ?? 'Classe non renseignée'} · {enfant.matricule}</Text>
                  </View>
                </View>

                {bulletin ? (
                  <View style={styles.resume}>
                    <View style={styles.mesure}>
                      <Text style={styles.mesureValeur}>{bulletin.moyenne_generale.toFixed(2)}</Text>
                      <Text style={styles.mesureLabel}>Moyenne</Text>
                    </View>
                    <View style={styles.mesure}>
                      <Text style={styles.mesureValeur}>
                        {bulletin.rang ?? '—'}
                        {bulletin.effectif_classe ? <Text style={styles.mesurePetit}>/{bulletin.effectif_classe}</Text> : null}
                      </Text>
                      <Text style={styles.mesureLabel}>Rang</Text>
                    </View>
                    <View style={styles.mesure}>
                      {bulletin.mention ? <Badge texte={bulletin.mention} ton="succes" /> : <Text style={styles.mesureValeur}>—</Text>}
                      <Text style={styles.mesureLabel}>Mention</Text>
                    </View>
                  </View>
                ) : (
                  <Text style={styles.aucunBulletin}>Aucun bulletin publié pour le moment.</Text>
                )}
              </Carte>
            </Pressable>
          );
        })}
      </ScrollView>
    </Ecran>
  );
}

const styles = StyleSheet.create({
  contenu: {
    padding: Espacement.lg,
    gap: Espacement.md,
  },
  bonjour: {
    fontSize: Typo.titre,
    fontWeight: '800',
    color: Palette.ardoise,
  },
  sousTitre: {
    fontSize: Typo.petit,
    color: Palette.gris,
    marginBottom: Espacement.sm,
  },
  erreur: {
    color: Palette.rouge,
    fontSize: Typo.petit,
  },
  carteEnfant: {
    gap: Espacement.md,
  },
  enteteEnfant: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: Espacement.md,
  },
  miniature: {
    width: 44,
    height: 44,
    borderRadius: Rayon.md,
    backgroundColor: Palette.emeraudeClair,
    alignItems: 'center',
    justifyContent: 'center',
  },
  miniatureTexte: {
    color: Palette.emeraudeFonce,
    fontWeight: '900',
    fontSize: 18,
  },
  identite: {
    flex: 1,
  },
  nom: {
    fontSize: Typo.corps,
    fontWeight: '800',
    color: Palette.ardoise,
  },
  details: {
    fontSize: Typo.petit,
    color: Palette.gris,
    marginTop: 2,
  },
  resume: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    backgroundColor: Palette.fond,
    borderRadius: Rayon.md,
    paddingVertical: Espacement.md,
    paddingHorizontal: Espacement.sm,
  },
  mesure: {
    flex: 1,
    alignItems: 'center',
    gap: Espacement.xs,
  },
  mesureValeur: {
    fontSize: 18,
    fontWeight: '800',
    color: Palette.ardoise,
  },
  mesurePetit: {
    fontSize: 12,
    color: Palette.gris,
    fontWeight: '600',
  },
  mesureLabel: {
    fontSize: Typo.minuscule,
    color: Palette.gris,
    textTransform: 'uppercase',
  },
  aucunBulletin: {
    fontSize: Typo.petit,
    color: Palette.gris,
    fontStyle: 'italic',
  },
});
