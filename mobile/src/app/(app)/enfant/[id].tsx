import { useEffect, useState } from 'react';
import { ActivityIndicator, ScrollView, StyleSheet, Text, View } from 'react-native';
import { useLocalSearchParams } from 'expo-router';

import { Badge, Carte, Ecran, EtatVide } from '@/components/ui';
import { useAuth } from '@/context/auth';
import { requete } from '@/lib/api';
import { Espacement, Palette, Rayon, Typo } from '@/lib/theme';

type Trimestre = {
  trimestre: number | null;
  annee_scolaire: string | null;
  moyenne_generale: number;
  rang: number | null;
  effectif_classe: number | null;
  mention: string | null;
  decision: string | null;
};

type Recap = {
  eleve: {
    matricule: string;
    nom: string;
    prenoms: string;
    classe: string | null;
  };
  annee_scolaire: string | null;
  moyenne_annuelle: number | null;
  trimestres: Trimestre[];
};

type Alerte = {
  id: number;
  type: string;
  canal: string;
  detail: string;
  periode: string | null;
  cree_le: string | null;
};

export default function Enfant() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const { token } = useAuth();
  const [recap, setRecap] = useState<Recap | null>(null);
  const [alertes, setAlertes] = useState<Alerte[]>([]);
  const [chargement, setChargement] = useState(true);
  const [erreur, setErreur] = useState<string | null>(null);

  useEffect(() => {
    let actif = true;

    (async () => {
      try {
        const [recapReponse, alertesReponse] = await Promise.all([
          requete<{ data: Recap }>(`/espace/enfants/${id}/recap`, { token }),
          requete<{ data: Alerte[] }>(`/espace/enfants/${id}/alertes`, { token }).catch(() => ({ data: [] })),
        ]);

        if (actif) {
          setRecap(recapReponse.data);
          setAlertes(alertesReponse.data ?? []);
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
  }, [id, token]);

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
      <ScrollView contentContainerStyle={styles.contenu}>
        {erreur ? (
          <Carte>
            <EtatVide titre="Impossible de charger" message={erreur} />
          </Carte>
        ) : null}

        {recap ? (
          <>
            <Carte style={styles.carte}>
              <Text style={styles.nom}>{recap.eleve.nom} {recap.eleve.prenoms}</Text>
              <Text style={styles.meta}>
                {recap.eleve.classe ?? 'Classe non renseignée'} · {recap.eleve.matricule}
              </Text>
              <View style={styles.moyenne}>
                <Text style={styles.moyenneValeur}>
                  {recap.moyenne_annuelle !== null ? recap.moyenne_annuelle.toFixed(2) : '—'}
                </Text>
                <Text style={styles.moyenneLabel}>
                  Moyenne annuelle{recap.annee_scolaire ? ` · ${recap.annee_scolaire}` : ''}
                </Text>
              </View>
            </Carte>

            <Text style={styles.section}>Résultats par trimestre</Text>

            {recap.trimestres.length === 0 ? (
              <Carte>
                <EtatVide titre="Aucun bulletin" message="Les bulletins apparaîtront ici après publication par l'école." />
              </Carte>
            ) : (
              recap.trimestres.map((trimestre, index) => (
                <Carte key={`${trimestre.trimestre}-${index}`} style={styles.carte}>
                  <View style={styles.entete}>
                    <Text style={styles.titreTrimestre}>Trimestre {trimestre.trimestre ?? '—'}</Text>
                    <Text style={styles.note}>{trimestre.moyenne_generale.toFixed(2)}</Text>
                  </View>
                  <Text style={styles.meta}>
                    Rang : {trimestre.rang ?? '—'}
                    {trimestre.effectif_classe ? `/${trimestre.effectif_classe}` : ''}
                    {trimestre.mention ? ` · ${trimestre.mention}` : ''}
                  </Text>
                  {trimestre.decision ? <Badge texte={trimestre.decision} ton="neutre" /> : null}
                </Carte>
              ))
            )}

            {alertes.length > 0 ? (
              <>
                <Text style={styles.section}>Alertes récentes</Text>
                {alertes.map((alerte) => (
                  <Carte key={alerte.id} style={styles.carte}>
                    <Text style={styles.titreAlerte}>{alerte.detail}</Text>
                    <Text style={styles.meta}>
                      {alerte.periode ? `${alerte.periode} · ` : ''}
                      {alerte.cree_le ?? ''}
                    </Text>
                  </Carte>
                ))}
              </>
            ) : null}
          </>
        ) : null}
      </ScrollView>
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
  nom: {
    fontSize: Typo.sousTitre,
    fontWeight: '800',
    color: Palette.ardoise,
  },
  meta: {
    fontSize: Typo.petit,
    color: Palette.gris,
  },
  moyenne: {
    marginTop: Espacement.sm,
    backgroundColor: Palette.fond,
    borderRadius: Rayon.md,
    padding: Espacement.md,
    alignItems: 'center',
  },
  moyenneValeur: {
    fontSize: 30,
    fontWeight: '900',
    color: Palette.emeraudeFonce,
  },
  moyenneLabel: {
    fontSize: Typo.minuscule,
    color: Palette.gris,
    textTransform: 'uppercase',
    marginTop: Espacement.xs,
  },
  section: {
    fontSize: Typo.sousTitre,
    fontWeight: '700',
    color: Palette.ardoise,
    marginTop: Espacement.sm,
  },
  entete: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
  },
  titreTrimestre: {
    fontSize: Typo.corps,
    fontWeight: '800',
    color: Palette.ardoise,
  },
  note: {
    fontSize: 20,
    fontWeight: '900',
    color: Palette.emeraude,
  },
  titreAlerte: {
    fontSize: Typo.petit,
    fontWeight: '700',
    color: Palette.ardoise,
  },
});
