import { useEffect, useState } from 'react';
import { ScrollView, StyleSheet, Text, View } from 'react-native';

import { Badge, Carte, Chargement, Ecran, EtatVide, TitreSection } from '@/components/ui';
import { useAuth } from '@/context/auth';
import { requete } from '@/lib/api';
import { Espacement, Palette, Typo } from '@/lib/theme';

type ClassePrincipale = {
  classe_id: number;
  classe: string;
  effectif: number;
  moyenne_generale: number | null;
  taux_reussite: number | null;
};

type Cours = {
  classe_matiere_id: number;
  classe: string;
  matiere: string;
  code: string;
  coefficient: number;
  nb_evaluations: number;
  notes_saisies: number;
  eleves: number;
};

type Apercu = {
  annee_scolaire: string | null;
  enseignant: { matricule: string; nom: string; diplome: string | null } | null;
  classes_principales: ClassePrincipale[];
  cours: Cours[];
  message?: string;
};

export function AccueilEnseignant() {
  const { token, utilisateur } = useAuth();
  const [apercu, setApercu] = useState<Apercu | null>(null);
  const [chargement, setChargement] = useState(true);
  const [erreur, setErreur] = useState<string | null>(null);

  useEffect(() => {
    let actif = true;

    (async () => {
      try {
        const reponse = await requete<{ data: Apercu }>('/espace-prof/apercu', { token });
        if (actif) {
          setApercu(reponse.data);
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
    return <Chargement message="Chargement de votre espace..." />;
  }

  return (
    <Ecran>
      <ScrollView contentContainerStyle={styles.contenu}>
        <Text style={styles.bonjour}>Bonjour {utilisateur?.nom_complet ?? ''}</Text>
        <Text style={styles.sousTitre}>
          {apercu?.annee_scolaire ? `Année scolaire ${apercu.annee_scolaire}` : 'Votre espace enseignant'}
        </Text>

        {erreur ? <Text style={styles.erreur}>{erreur}</Text> : null}

        {apercu?.message ? (
          <Carte>
            <EtatVide titre="Fiche enseignant absente" message={apercu.message} />
          </Carte>
        ) : null}

        {apercu && apercu.classes_principales.length > 0 ? (
          <View>
            <TitreSection>Mes classes principales</TitreSection>
            {apercu.classes_principales.map((classe) => (
              <Carte key={classe.classe_id} style={styles.carte}>
                <View style={styles.entete}>
                  <Text style={styles.titreCarte}>{classe.classe}</Text>
                  <Badge texte={`${classe.effectif} élèves`} ton="neutre" />
                </View>
                <Text style={styles.details}>
                  Moyenne : {classe.moyenne_generale !== null ? classe.moyenne_generale.toFixed(2) : '—'}
                  {'  ·  '}
                  Réussite : {classe.taux_reussite !== null ? `${classe.taux_reussite}%` : '—'}
                </Text>
              </Carte>
            ))}
          </View>
        ) : null}

        {apercu && apercu.cours.length > 0 ? (
          <View>
            <TitreSection>Mes cours</TitreSection>
            {apercu.cours.map((cours) => (
              <Carte key={cours.classe_matiere_id} style={styles.carte}>
                <View style={styles.entete}>
                  <Text style={styles.titreCarte}>{cours.matiere} <Text style={styles.code}>({cours.code})</Text></Text>
                  <Badge texte={`Coef. ${cours.coefficient}`} ton="succes" />
                </View>
                <Text style={styles.details}>{cours.classe} · {cours.eleves} élèves</Text>
                <Text style={styles.details}>
                  {cours.nb_evaluations} évaluation(s) · {cours.notes_saisies} note(s) saisie(s)
                </Text>
              </Carte>
            ))}
          </View>
        ) : null}

        {apercu && !apercu.message && apercu.classes_principales.length === 0 && apercu.cours.length === 0 ? (
          <Carte>
            <EtatVide titre="Aucune affectation" message="Aucune classe ni aucun cours ne vous est encore attribué." />
          </Carte>
        ) : null}
      </ScrollView>
    </Ecran>
  );
}

const styles = StyleSheet.create({
  contenu: {
    padding: Espacement.lg,
    gap: Espacement.lg,
  },
  bonjour: {
    fontSize: 24,
    fontWeight: '800',
    color: Palette.ardoise,
  },
  sousTitre: {
    fontSize: Typo.petit,
    color: Palette.gris,
    marginTop: -Espacement.md,
  },
  erreur: {
    color: Palette.rouge,
    fontSize: Typo.petit,
  },
  carte: {
    marginBottom: Espacement.md,
  },
  entete: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: Espacement.sm,
  },
  titreCarte: {
    fontSize: Typo.corps,
    fontWeight: '800',
    color: Palette.ardoise,
    flex: 1,
  },
  code: {
    color: Palette.gris,
    fontWeight: '600',
  },
  details: {
    fontSize: Typo.petit,
    color: Palette.gris,
    marginTop: Espacement.xs,
  },
});
