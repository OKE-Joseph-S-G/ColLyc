<?php

namespace App\Services;

use App\Models\Classe;
use App\Models\ClasseMatiere;
use App\Models\EmploiDuTemps;
use Illuminate\Support\Collection;

/**
 * Génère la grille hebdomadaire d'emploi du temps de toutes les classes.
 *
 * C'est un outil de PRÉPARATION pour la direction : il produit une grille
 * cohérente que l'admin relit et corrige ensuite dans l'interface. Il ne
 * publie rien (`edt_publie_le` reste nul) et ne notifie aucun professeur.
 *
 * Règles de remplissage :
 *  - 1 coefficient = 1 heure hebdomadaire, découpée en séances d'1 h ;
 *  - lundi → vendredi uniquement, le samedi reste réservé aux RATTRAPAGES
 *    (cf. `JourDeCours`), comme l'impose le modèle métier ;
 *  - pause déjeuner respectée : aucun cours entre 12:00 et 15:00 ;
 *  - la Conduite est enseignée par le professeur principal de la classe
 *    (`classes.professeur_principal_id`), ce qui est déduit de
 *    `matieres.est_conduite` : l'affectation est écrite dans
 *    `classe_matieres.enseignant_id`, sans quoi la séance n'aurait pas de
 *    professeur et l'API de la direction la refuserait.
 *
 * Chaque créneau candidat est validé par `ConflitsEmploiDuTemps` AVANT
 * écriture : les données produites passent donc exactement la même
 * validation que celle appliquée par l'interface.
 */
final class GenerateurEmploiDuTemps
{
    /** Jours de la grille hebdomadaire. */
    private const JOURS = ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi'];

    /** Créneaux d'1 h : la pause déjeuner (12:00 → 15:00) reste vide. */
    private const CRENEAUX = [
        '08:00' => '09:00',
        '09:00' => '10:00',
        '10:00' => '11:00',
        '11:00' => '12:00',
        '15:00' => '16:00',
        '16:00' => '17:00',
    ];

    /**
     * Salles banalisées tournantes. Le parc doit couvrir la simultanéité
     * maximale : 411 h / 30 créneaux ≈ 14 salles en parallèle.
     */
    private const SALLES = [
        'B01', 'B02', 'B03', 'B04', 'B05', 'B06', 'B07', 'B08',
        'B09', 'B10', 'B11', 'B12', 'B13', 'B14', 'B15', 'B16',
    ];

    /** L'EPS se passe au gymnase, la Conduite n'a pas de salle banalisée. */
    private const SALLE_EPS = 'Gymnase';

    /** Poids du coût : étaler la classe, puis le professeur, puis sa matière. */
    private const POIDS_CLASSE = 20;

    private const POIDS_ENSEIGNANT = 5;

    private const POIDS_MATIERE = 3;

    /**
     * Occupations en mémoire : évite N requêtes par créneau candidat.
     *
     * @var array<string, array<int, true>>
     */
    private array $occupationsClasses = [];

    /** @var array<string, array<int, true>> */
    private array $occupationsEnseignants = [];

    /** @var array<string, array<string, true>> */
    private array $occupationsSalles = [];

    /** @var array<int, array<string, int>> */
    private array $seancesParJourClasse = [];

    /** @var array<int, array<string, int>> */
    private array $seancesParJourEnseignant = [];

    /** @var array<int, array<string, array<int, int>>> */
    private array $seancesParJourMatiere = [];

    /** Rotation des horaires : compte les séances d'une classe par heure de début. */
    private array $seancesParHeureClasse = [];

    /** @var array<string, int> */
    private array $chargeParSalleJour = [];

    /**
     * Construit la grille complète.
     *
     * @param  bool  $purge  Vide la grille existante avant de regénérer, et
     *                       repasse les classes en « non publié ».
     * @return array{
     *     creneaux_crees: int,
     *     classes: int,
     *     heures_placees: int,
     *     heures_demandees: int,
     *     non_places: array<int, string>,
     *     conduites_affectees: array<int, string>,
     *     par_classe: array<int, array{nom: string, heures: int, creneaux: int}>,
     * }
     */
    public function generer(bool $purge = false): array
    {
        if ($purge) {
            // Purge strictement limitée à la grille hebdomadaire : la table
            // `emploi_du_temps` porte aussi les rattrapages, saisis par les
            // enseignants. Un `delete()` sans condition effaçait ces séances
            // — et, en multi-établissements, celles de tous les collèges.
            EmploiDuTemps::query()
                ->whereNull('date')
                ->delete();

            Classe::query()->update(['edt_publie_le' => null]);
        }

        $this->reinitialiserOccupations();

        $conduites = $this->affecterLesConduitesAuPp();
        $unites = $this->unitesAPlacer();

        // La grille change : toute classe touchée repart en « non publié ».
        // Sans cela, la direction recevrait une notification de publication
        // pour une grille qui n'est plus celle qu'elle a validée.
        $this->depublierLesClassesConcernees($unites);

        $nonPlaces = [];
        $crees = 0;

        foreach ($unites as $unite) {
            for ($rang = 0; $rang < $unite['heures']; $rang++) {
                $placement = $this->meilleurCreneau($unite);

                if ($placement === null) {
                    $nonPlaces[] = sprintf(
                        '%s — %s : aucune place libre pour la séance n°%d/%d.',
                        $unite['classe_nom'],
                        $unite['matiere_nom'],
                        $rang + 1,
                        $unite['heures'],
                    );

                    continue;
                }

                $this->ecrire($unite, $placement);
                $crees++;
            }
        }

        return [
            'creneaux_crees' => $crees,
            'classes' => count(array_unique(array_column($unites, 'classe_id'))),
            'heures_placees' => $crees,
            'heures_demandees' => array_sum(array_column($unites, 'heures')),
            'non_places' => $nonPlaces,
            'conduites_affectees' => $conduites,
            'par_classe' => $this->recapitulatifParClasse($unites),
        ];
    }

    /** @param array<int, array{classe_id: int}> $unites */
    private function depublierLesClassesConcernees(array $unites): void
    {
        $ids = array_values(array_unique(array_column($unites, 'classe_id')));

        if ($ids === []) {
            return;
        }

        Classe::query()->whereIn('id', $ids)->whereNotNull('edt_publie_le')->update(['edt_publie_le' => null]);
    }

    /**
     * La Conduite revient au professeur principal de la classe.
     *
     * @return array<int, string>
     */
    private function affecterLesConduitesAuPp(): array
    {
        $messages = [];

        $conduites = ClasseMatiere::query()
            ->whereNull('enseignant_id')
            ->with(['matiere:id,nom,est_conduite', 'classe:id,nom,professeur_principal_id'])
            ->get();

        foreach ($conduites as $cours) {
            if ($cours->matiere?->est_conduite !== true) {
                continue;
            }

            $pp = $cours->classe?->professeur_principal_id;

            if ($pp === null) {
                $messages[] = sprintf('Conduite sans professeur principal : %s (non placée).', $cours->classe?->nom);

                continue;
            }

            $cours->update(['enseignant_id' => $pp]);

            $messages[] = sprintf(
                'Conduite de %s → professeur principal (#%d).',
                $cours->classe->nom,
                $pp,
            );
        }

        return $messages;
    }

    /**
     * Liste ordonnée des séances à placer : les classes les plus chargées et
     * les matières les plus lourdes d'abord, ce qui réserve les meilleurs
     * créneaux avant que la grille ne se remplisse.
     *
     * @return array<int, array{classe_id: int, classe_nom: string, matiere_id: int, matiere_nom: string, enseignant_id: int, heures: int, salle: ?string}>
     */
    private function unitesAPlacer(): array
    {
        $cours = ClasseMatiere::query()
            ->with(['classe:id,nom', 'matiere:id,nom,code,est_conduite'])
            ->whereNotNull('enseignant_id')
            ->get();

        $chargeParClasse = [];

        foreach ($cours as $affectation) {
            $chargeParClasse[$affectation->classe_id] = ($chargeParClasse[$affectation->classe_id] ?? 0)
                + (int) $affectation->coefficient;
        }

        $unites = $cours->map(fn (ClasseMatiere $affectation): array => [
            'classe_id' => (int) $affectation->classe_id,
            'classe_nom' => (string) $affectation->classe?->nom,
            'matiere_id' => (int) $affectation->matiere_id,
            'matiere_nom' => (string) $affectation->matiere?->nom,
            'enseignant_id' => (int) $affectation->enseignant_id,
            'heures' => max(1, (int) $affectation->coefficient),
            'salle' => $this->salleParDefaut($affectation->matiere?->code ?? ''),
        ])->values()->all();

        usort($unites, function (array $a, array $b) use ($chargeParClasse): int {
            return [$chargeParClasse[$b['classe_id']], $b['heures'], $a['classe_id'], $a['matiere_id']]
                <=> [$chargeParClasse[$a['classe_id']], $a['heures'], $b['classe_id'], $b['matiere_id']];
        });

        return $unites;
    }

    /**
     * Salle du cours : `null` = pas de salle banalisée (Conduite),
     * chaîne vide = à piocher dans le parc banalisé, sinon salle imposée (EPS).
     */
    private function salleParDefaut(string $codeMatiere): ?string
    {
        return match ($codeMatiere) {
            'EPS' => self::SALLE_EPS,
            'CONDUITE' => null,
            default => '',
        };
    }

    /**
     * Meilleur créneau disponible pour une séance : le moins « chargé » pour
     * la classe, puis pour le professeur, puis pour la matière (éviter deux
     * fois la même matière le même jour).
     *
     * @param  array{classe_id: int, classe_nom: string, matiere_id: int, matiere_nom: string, enseignant_id: int, heures: int, salle: ?string}  $unite
     * @return array{jour: string, heure_debut: string, heure_fin: string, salle: ?string}|null
     */
    private function meilleurCreneau(array $unite): ?array
    {
        $meilleur = null;
        $meilleurCout = null;

        foreach (self::JOURS as $jour) {
            foreach (self::CRENEAUX as $heureDebut => $heureFin) {
                $cle = $this->cle($jour, $heureDebut);

                if (isset($this->occupationsClasses[$cle][$unite['classe_id']])
                    || isset($this->occupationsEnseignants[$cle][$unite['enseignant_id']])) {
                    continue;
                }

                $salle = $this->salleLibre($unite, $jour, $heureDebut);

                if ($salle === false) {
                    continue;
                }

                if (! $this->conflitsAcceptables($unite, $jour, $heureDebut, $heureFin, $salle)) {
                    continue;
                }

                $cout = $this->cout($unite, $jour, $heureDebut, $salle);

                if ($meilleurCout === null || $cout < $meilleurCout) {
                    $meilleurCout = $cout;
                    $meilleur = ['jour' => $jour, 'heure_debut' => $heureDebut, 'heure_fin' => $heureFin, 'salle' => $salle];
                }
            }
        }

        return $meilleur;
    }

    /**
     * Salle libre au créneau. `null` = le cours n'a pas de salle, `false` = plus
     * aucune salle disponible.
     *
     * Pour un cours banalisé, on retient la salle la moins utilisée ce jour-là :
     * c'est ce qui fait tourner le parc au lieu de toujours saturer B01.
     *
     * @param  array{classe_id: int, matiere_id: int, salle: ?string}  $unite
     */
    private function salleLibre(array $unite, string $jour, string $heureDebut): string|false|null
    {
        if ($unite['salle'] === null) {
            return null;
        }

        $cle = $this->cle($jour, $heureDebut);

        if ($unite['salle'] !== '') {
            return isset($this->occupationsSalles[$cle][$unite['salle']]) ? false : $unite['salle'];
        }

        $candidates = [];

        foreach (self::SALLES as $salle) {
            if (isset($this->occupationsSalles[$cle][$salle])) {
                continue;
            }

            $candidates[$salle] = $this->chargeParSalleJour["{$salle}|{$jour}"] ?? 0;
        }

        if ($candidates === []) {
            return false;
        }

        asort($candidates);

        return (string) array_key_first($candidates);
    }

    /** Refuse tout conflit selon la règle métier, pas seulement selon nos cartes memoire. */
    private function conflitsAcceptables(
        array $unite,
        string $jour,
        string $heureDebut,
        string $heureFin,
        ?string $salle,
    ): bool {
        return app(ConflitsEmploiDuTemps::class)->detecter(
            classeId: $unite['classe_id'],
            enseignantId: $unite['enseignant_id'],
            jour: $jour,
            date: null,
            heureDebut: $heureDebut,
            heureFin: $heureFin,
            salle: $salle,
        ) === [];
    }

    /**
     * Étalement : on privilégie la journée la moins chargée pour la classe,
     * puis pour le professeur, puis une matière pas déjà vue ce jour-là, et
     * enfin des horaires qui ne sont pas déjà saturés pour cette classe.
     */
    private function cout(array $unite, string $jour, string $heureDebut, ?string $salle): int
    {
        $cout = (int) ($this->seancesParJourClasse[$unite['classe_id']][$jour] ?? 0) * self::POIDS_CLASSE;
        $cout += (int) ($this->seancesParJourEnseignant[$unite['enseignant_id']][$jour] ?? 0) * self::POIDS_ENSEIGNANT;
        $cout += (int) ($this->seancesParHeureClasse[$unite['classe_id']][$heureDebut] ?? 0);

        if (($this->seancesParJourMatiere[$unite['classe_id']][$jour][$unite['matiere_id']] ?? 0) > 0) {
            $cout += self::POIDS_MATIERE;
        }

        if ($salle !== null) {
            $cout += (int) ($this->chargeParSalleJour["{$salle}|{$jour}"] ?? 0);
        }

        return $cout;
    }

    /**
     * @param  array{classe_id: int, classe_nom: string, matiere_id: int, matiere_nom: string, enseignant_id: int, heures: int, salle: ?string}  $unite
     * @param  array{jour: string, heure_debut: string, heure_fin: string, salle: ?string}  $placement
     */
    private function ecrire(array $unite, array $placement): void
    {
        EmploiDuTemps::query()->create([
            'enseignant_id' => $unite['enseignant_id'],
            'classe_id' => $unite['classe_id'],
            'matiere_id' => $unite['matiere_id'],
            'jour' => $placement['jour'],
            'date' => null,
            'heure_debut' => $placement['heure_debut'],
            'heure_fin' => $placement['heure_fin'],
            'salle' => $placement['salle'],
        ]);

        $this->marquerOccupation($unite, $placement);
    }

    /** @param array{classe_id: int, matiere_id: int, enseignant_id: int} $unite */
    private function marquerOccupation(array $unite, array $placement): void
    {
        $cle = $this->cle($placement['jour'], $placement['heure_debut']);

        $this->occupationsClasses[$cle][$unite['classe_id']] = true;
        $this->occupationsEnseignants[$cle][$unite['enseignant_id']] = true;
        $this->seancesParJourClasse[$unite['classe_id']][$placement['jour']] =
            (int) ($this->seancesParJourClasse[$unite['classe_id']][$placement['jour']] ?? 0) + 1;
        $this->seancesParJourEnseignant[$unite['enseignant_id']][$placement['jour']] =
            (int) ($this->seancesParJourEnseignant[$unite['enseignant_id']][$placement['jour']] ?? 0) + 1;
        $this->seancesParJourMatiere[$unite['classe_id']][$placement['jour']][$unite['matiere_id']] =
            (int) ($this->seancesParJourMatiere[$unite['classe_id']][$placement['jour']][$unite['matiere_id']] ?? 0) + 1;
        $this->seancesParHeureClasse[$unite['classe_id']][$placement['heure_debut']] =
            (int) ($this->seancesParHeureClasse[$unite['classe_id']][$placement['heure_debut']] ?? 0) + 1;

        if ($placement['salle'] !== null) {
            $this->occupationsSalles[$cle][$placement['salle']] = true;
            $salleJour = "{$placement['salle']}|{$placement['jour']}";
            $this->chargeParSalleJour[$salleJour] = (int) ($this->chargeParSalleJour[$salleJour] ?? 0) + 1;
        }
    }

    private function reinitialiserOccupations(): void
    {
        $this->occupationsClasses = [];
        $this->occupationsEnseignants = [];
        $this->occupationsSalles = [];
        $this->seancesParJourClasse = [];
        $this->seancesParJourEnseignant = [];
        $this->seancesParJourMatiere = [];
        $this->seancesParHeureClasse = [];
        $this->chargeParSalleJour = [];
    }

    private function cle(string $jour, string $heureDebut): string
    {
        return "{$jour}|{$heureDebut}";
    }

    /**
     * @param  array<int, array{classe_id: int, classe_nom: string}>  $unites
     * @return array<int, array{nom: string, heures: int, creneaux: int}>
     */
    private function recapitulatifParClasse(array $unites): array
    {
        $noms = [];
        $demande = [];

        foreach ($unites as $unite) {
            $noms[$unite['classe_id']] = $unite['classe_nom'];
            $demande[$unite['classe_id']] = ($demande[$unite['classe_id']] ?? 0) + $unite['heures'];
        }

        $place = EmploiDuTemps::query()
            ->get(['classe_id'])
            ->groupBy('classe_id')
            ->map(fn (Collection $lignes): int => $lignes->count());

        $recapitulatif = [];

        foreach ($noms as $classeId => $nom) {
            $recapitulatif[] = [
                'nom' => $nom,
                'heures' => $demande[$classeId],
                'creneaux' => (int) $place->get($classeId, 0),
            ];
        }

        usort($recapitulatif, fn (array $a, array $b): int => strnatcasecmp($a['nom'], $b['nom']));

        return $recapitulatif;
    }
}
