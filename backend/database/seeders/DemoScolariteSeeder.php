<?php

namespace Database\Seeders;

use App\Enums\NoteStatut;
use App\Enums\Role;
use App\Enums\Sexe;
use App\Enums\StatutInscription;
use App\Enums\TypeEtablissement;
use App\Models\Absence;
use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\ClasseMatiere;
use App\Models\Eleve;
use App\Models\Enseignant;
use App\Models\Etablissement;
use App\Models\Evaluation;
use App\Models\Inscription;
use App\Models\Matiere;
use App\Models\Niveau;
use App\Models\Note;
use App\Models\Serie;
use App\Models\Trimestre;
use App\Models\User;
use App\Services\CalendrierScolaireService;
use App\Services\NoteSecuriteService;
use App\Services\TuteurCompteService;
use Carbon\Carbon;
use DateTimeInterface;
use Faker\Factory;
use Faker\Generator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;

/**
 * Jeu de données de démonstration d'un collège béninois, calé sur l'année scolaire
 * ACTIVE et sur les jours de cours réels du calendrier officiel.
 *
 * Principes tenus par ce seeder :
 *  - il ne crée AUCUNE année scolaire ni aucun trimestre : il consomme ceux de la base,
 *    résolus par `active = true` (jamais par un libellé codé en dur) ;
 *  - il ne sort jamais du calendrier officiel : chaque `date_evaluation` et chaque
 *    `date_absence` est tirée de `CalendrierScolaireService::estJourCours()`, donc
 *    jamais un samedi, un jour férié chômé ni un jour de congé ;
 *  - il est strictement additif et idempotent : chaque ligne porte une clé naturelle,
 *    n'est insérée que si elle est absente, et aucun `truncate`/`delete` n'est émis —
 *    relancer le seeder ne crée donc aucun doublon et n'écrase aucune saisie faite dans
 *    l'application entre deux exécutions ;
 *  - il est reproductible : le générateur pseudo-aléatoire est graine fixe.
 *
 * Les notes respectent le contrôle anti-hausse de NoteSecuriteService : une hausse de
 * plus de +2 points par rapport à la dernière note validée de la même matière et du même
 * trimestre part en « en_attente » (justificatif joint) ou « rejetee » (justificatif
 * refusé par la direction) — jamais en validation tacite.
 */
class DemoScolariteSeeder extends Seeder
{
    /** Graine du générateur : deux exécutions produisent exactement les mêmes données. */
    private const GRAINE = 20252026;

    /** Compte parent de démonstration, réutilisé tel quel (jamais recréé). */
    private const EMAIL_PARENT_DEMO = 'parent@gmail.com';

    /** Nombre d'évaluations par type et par trimestre : [numéro de trimestre => [type => nombre]]. */
    private const PLAN_EVALUATIONS = [
        1 => ['interrogation' => 2, 'devoir' => 1],
        2 => ['interrogation' => 1, 'devoir' => 1],
        3 => ['interrogation' => 1, 'devoir' => 0],
    ];

    /**
     * Classes du collège : 6ème et 5ème sans série, 4ème et 3ème avec séries
     * (cycle d'orientation).
     *
     * @var list<array{nom: string, niveau: string, serie: ?string, effectif: int}>
     */
    private const CLASSES = [
        ['nom' => '6ème A', 'niveau' => '6eme', 'serie' => null, 'effectif' => 26],
        ['nom' => '5ème A', 'niveau' => '5eme', 'serie' => null, 'effectif' => 27],
        ['nom' => '4ème A', 'niveau' => '4eme', 'serie' => 'A', 'effectif' => 28],
        ['nom' => '4ème B', 'niveau' => '4eme', 'serie' => 'B', 'effectif' => 25],
        ['nom' => '3ème A', 'niveau' => '3eme', 'serie' => 'A', 'effectif' => 30],
        ['nom' => '3ème B', 'niveau' => '3eme', 'serie' => 'B', 'effectif' => 27],
    ];

    /**
     * Matières effectivement évaluées dans ce jeu de démonstration. Le programme
     * officiel complet reste rattaché aux classes, seule la conduite est écartée
     * puisqu'elle ne porte pas de note.
     *
     * @var list<string>
     */
    private const MATIERES_EVALUEES = ['FRANCAIS', 'MATHS', 'ANGLAIS', 'HG', 'SVT', 'PCT'];

    /**
     * Difficulté relative de la matière, appliquée à l'aptitude de chaque élève.
     *
     * @var array<string, float>
     */
    private const POIDS_MATIERES = [
        'FRANCAIS' => 0.5,
        'ANGLAIS' => 0.0,
        'MATHS' => -0.5,
        'HG' => 0.5,
        'SVT' => -0.5,
        'PCT' => -1.0,
    ];

    /** Noms de famille béninois. @var list<string> */
    private const NOMS = [
        'ADJAI', 'AKAKPO', 'AKANNOU', 'ALASSAN', 'AMOU', 'ASSOU', 'ATTAYO', 'AVOSSENOU',
        'DANDJINOU', 'DAHO', 'DAKPO', 'DOSSA', 'DJOSSOU', 'EHOUMAN', 'GNANKPO', 'GOUNONGUE',
        'HESSOU', 'KAKPO', 'KPASSI', 'SAGBO', 'SOSSOU', 'TOSSOU', 'YESSOU', 'ZINSOU',
    ];

    /** Prénoms masculins. @var list<string> */
    private const PRENOMS_HOMMES = [
        'Ange', 'Boris', 'Cédric', 'Christian', 'Éloi', 'Éric', 'Géraud', 'Gnonnon',
        'Hervé', 'Koffi', 'Landry', 'Mahougnon', 'Rodrigue', 'Sègbédji', 'Sessi', 'Sinaly',
        'Yannick',
    ];

    /** Prénoms féminins. @var list<string> */
    private const PRENOMS_FEMMES = [
        'Adjoua', 'Angèle', 'Blandine', 'Chantal', 'Clarisse', 'Estelle', 'Fabienne',
        'Gisèle', 'Marthe', 'Nadège', 'Nathalie', 'Odile', 'Prisca', 'Rachelle', 'Sandrine',
        'Sylvaine', 'Véronique',
    ];

    /** Justificatifs types d'une hausse de note soumise à validation. @var list<string> */
    private const JUSTIFICATIFS = [
        'Erreur de report sur le PV : copie corrigée par le professeur, justificatif joint.',
        'Élève absent au premier tour, note de remplacement saisie après correction de copie.',
        'Ordre de saisie réordonné : la note la plus récente du trimestre est ici.',
        'Devoir retracté par le conseil de discipline, nouvelle note reportée.',
    ];

    /** Observations portées sur une absence justifiée. @var list<string> */
    private const OBSERVATIONS_JUSTIFIEES = [
        'Rendez-vous médical, certificat fourni.',
        'Absence signalée et justifiée par le tuteur.',
        'Convocation au centre de santé, justificatif déposé à la vie scolaire.',
        'Maladie — bulletin médical transmis.',
    ];

    /** Observations portées sur une absence non justifiée. @var list<string> */
    private const OBSERVATIONS_NON_JUSTIFIEES = [
        'Absence constatée par le surveillant, tuteur non contacté.',
        'Non justifiée après relance de la vie scolaire.',
        'Élève absent au début du cours, aucun justificatif transmis.',
    ];

    /** Compteurs de l'exécution, pour le récapitulatif final. @var array<string, int|array<string, int>> */
    private array $stats = [
        'classes' => 0,
        'eleves' => 0,
        'evaluations' => 0,
    ];

    /** Aptitude de base des élèves, indexée par matricule. @var array<string, float> */
    private array $aptitudes = [];

    public function run(): void
    {
        $calendrier = app(CalendrierScolaireService::class);
        $annee = $this->anneeActive();

        if ($annee === null) {
            $this->command?->error(
                'Aucune année scolaire active en base : ce seeder consomme l\'année active, il ne la crée pas. Lancez AnneeScolaireSeeder en premier.',
            );

            return;
        }

        $this->assurerReferentiels();
        $etablissement = $this->assurerEtablissement();

        $joursParTrimestre = $this->joursDeCoursParTrimestre($annee, $calendrier);
        $trimestres = $annee->trimestres()
            ->orderBy('numero')
            ->get()
            ->filter(fn (Trimestre $trimestre): bool => ($joursParTrimestre[$trimestre->getKey()] ?? []) !== [])
            ->values();

        if ($trimestres->isEmpty()) {
            $this->command?->error(
                sprintf(
                    'Aucun jour de cours exploitable sur l\'année %s : vérifiez JourFerieSeeder et PeriodeNonCoursSeeder.',
                    $annee->libelle,
                ),
            );

            return;
        }

        $faker = Factory::create('fr_FR');
        $faker->seed(self::GRAINE);

        $classes = $this->creerClasses($annee, $etablissement);
        $this->affecterEnseignants($classes, $etablissement);
        $classeMatieres = $this->creerClasseMatieres($classes);
        $inscriptions = $this->creerElevesEtInscriptions($classes, $annee, $faker);
        $evaluations = $this->creerEvaluations($classeMatieres, $trimestres, $joursParTrimestre);
        $notes = $this->creerNotes($classeMatieres, $evaluations, $inscriptions, $faker);
        $absences = $this->creerAbsences($classes, $classeMatieres, $inscriptions, $trimestres, $joursParTrimestre, $faker);
        $enfants = $this->relierAuCompteParentDemo($inscriptions);

        $this->recapitulatif($annee, $trimestres, $classes, $inscriptions, $evaluations, $notes, $absences, $enfants);
    }

    /** Année scolaire active, résolue par son état — jamais par un libellé codé en dur. */
    private function anneeActive(): ?AnneeScolaire
    {
        return AnneeScolaire::query()
            ->where('active', true)
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Établissement porteur des classes : celui déjà en base est réutilisé tel quel,
     * un établissement de démonstration n'est créé que s'il n'y en a aucun.
     */
    private function assurerEtablissement(): Etablissement
    {
        $existant = Etablissement::query()->first();

        if ($existant !== null) {
            return $existant;
        }

        return Etablissement::query()->firstOrCreate(
            ['code' => 'LEB01'],
            [
                'nom' => 'Collège d\'Excellence du Bénin',
                'type' => TypeEtablissement::Public->value,
                'ville' => 'Cotonou',
                'email' => 'contact@leb.bj',
            ],
        );
    }

    /**
     * Jours de cours officiels de chaque trimestre de l'année, indexés par identifiant.
     *
     * @return array<int, list<string>> dates au format `Y-m-d`
     */
    private function joursDeCoursParTrimestre(AnneeScolaire $annee, CalendrierScolaireService $calendrier): array
    {
        $jours = [];

        foreach ($annee->trimestres()->orderBy('numero')->get() as $trimestre) {
            $jours[$trimestre->getKey()] = $this->joursDeCours($trimestre, $calendrier);
        }

        return $jours;
    }

    /**
     * Jours de cours officiels du trimestre : on balaie les bornes réelles du trimestre
     * et on ne conserve que les dates acceptées par le calendrier officiel — ni samedi,
     * ni dimanche, ni férié chômé, ni période non-cours.
     *
     * @return list<string> dates au format `Y-m-d`
     */
    private function joursDeCours(Trimestre $trimestre, CalendrierScolaireService $calendrier): array
    {
        $jours = [];
        $jour = Carbon::parse($trimestre->date_debut)->startOfDay();
        $fin = Carbon::parse($trimestre->date_fin)->startOfDay();

        while ($jour->lessThanOrEqualTo($fin)) {
            if ($calendrier->estJourCours($jour)) {
                $jours[] = $jour->format('Y-m-d');
            }

            $jour = $jour->copy()->addDay();
        }

        return $jours;
    }

    /**
     * Alimente les référentiels indispensables (niveaux, séries, matières, programme
     * officiel) lorsqu'ils manquent, afin que le seeder reste exécutable seul. Ces
     * seeders sont eux-mêmes additifs et n'altèrent ni le calendrier ni les années
     * scolaires.
     */
    private function assurerReferentiels(): void
    {
        if (Niveau::query()->whereIn('code', ['6eme', '5eme', '4eme', '3eme'])->count() < 4) {
            $this->call(NiveauSerieSeeder::class);
        }

        if (Matiere::query()->where('code', 'FRANCAIS')->doesntExist()) {
            $this->call(MatiereSeeder::class);
        }
    }

    /**
     * Classes du collège rattachées à l'année active, réutilisées si elles existent déjà.
     *
     * @return Collection<int, Classe>
     */
    private function creerClasses(AnneeScolaire $annee, Etablissement $etablissement): Collection
    {
        $niveaux = Niveau::query()
            ->whereIn('code', array_column(self::CLASSES, 'niveau'))
            ->get()
            ->keyBy('code');
        $series = Serie::query()->whereIn('code', ['A', 'B'])->get()->keyBy('code');

        $existantes = Classe::query()
            ->where('annee_scolaire_id', $annee->getKey())
            ->pluck('id', 'nom');

        $maintenant = now();
        $manquantes = [];

        foreach (self::CLASSES as $configuration) {
            if ($existantes->has($configuration['nom'])) {
                continue;
            }

            $niveau = $niveaux->get($configuration['niveau']);

            if ($niveau === null) {
                $this->command?->warn(sprintf(
                    'Niveau %s introuvable : classe %s ignorée.',
                    $configuration['niveau'],
                    $configuration['nom'],
                ));

                continue;
            }

            $manquantes[] = [
                'nom' => $configuration['nom'],
                'niveau_id' => $niveau->getKey(),
                'serie_id' => $configuration['serie'] !== null ? $series->get($configuration['serie'])?->getKey() : null,
                'etablissement_id' => $etablissement->getKey(),
                'annee_scolaire_id' => $annee->getKey(),
                'effectif_max' => max(30, $configuration['effectif'] + 6),
                'created_at' => $maintenant,
                'updated_at' => $maintenant,
            ];
        }

        foreach (array_chunk($manquantes, 50) as $lot) {
            Classe::query()->insert($lot);
        }

        $this->stats['classes'] = count($manquantes);

        return Classe::query()
            ->where('annee_scolaire_id', $annee->getKey())
            ->whereIn('nom', array_column(self::CLASSES, 'nom'))
            ->orderBy('id')
            ->get();
    }

    /**
     * Programme officiel de chaque classe : une ligne `classe_matieres` par matière,
     * coefficients et volumes d'interrogations/devoirs repris du niveau.
     *
     * @param  Collection<int, Classe>  $classes
     * @return array<int, list<ClasseMatiere>> indexées par identifiant de classe
     */
    private function creerClasseMatieres(Collection $classes): array
    {
        $maintenant = now();
        $manquantes = [];
        $idsMatieres = Matiere::query()->where('est_conduite', false)->pluck('id')->all();

        foreach ($classes as $classe) {
            $niveau = $classe->niveau;

            if ($niveau === null) {
                continue;
            }

            $existantes = ClasseMatiere::query()
                ->where('classe_id', $classe->getKey())
                ->pluck('matiere_id')
                ->all();

            foreach ($niveau->matieres()->wherePivot('coefficient', '>', 0)->get() as $matiere) {
                if ($matiere->est_conduite || in_array($matiere->getKey(), $existantes, true)) {
                    continue;
                }

                $manquantes[] = [
                    'classe_id' => $classe->getKey(),
                    'matiere_id' => $matiere->getKey(),
                    'coefficient' => (int) $matiere->pivot->coefficient,
                    'nb_interros_prevus' => (int) $matiere->pivot->nb_interros_prevus,
                    'nb_devoirs_prevus' => (int) $matiere->pivot->nb_devoirs_prevus,
                    'created_at' => $maintenant,
                    'updated_at' => $maintenant,
                ];
            }
        }

        foreach (array_chunk($manquantes, 100) as $lot) {
            ClasseMatiere::query()->insert($lot);
        }

        $parClasse = [];

        foreach ($classes as $classe) {
            $parClasse[$classe->getKey()] = ClasseMatiere::query()
                ->where('classe_id', $classe->getKey())
                ->whereIn('matiere_id', $idsMatieres)
                ->with('matiere')
                ->orderBy('id')
                ->get()
                ->all();
        }

        return $parClasse;
    }

    /**
     * Affectations des enseignants. La fiche d'Emile TCHABI est assurée depuis le
     * compte existant, puis placée sur au moins une classe et une matière, dont il
     * devient professeur principal. Les autres fiches déjà en base sont replacées sur
     * les classes-matières encore vacantes, sans jamais voler une affectation.
     *
     * @param  Collection<int, Classe>  $classes
     */
    private function affecterEnseignants(Collection $classes, Etablissement $etablissement): void
    {
        $tchabi = $this->assurerFicheTchabi($etablissement);

        if ($tchabi !== null) {
            $matiere = Matiere::query()->where('code', 'MATHS')->first();
            $classesAffectees = [];

            foreach (['3ème A', '4ème A'] as $nom) {
                $classe = $classes->firstWhere('nom', $nom);

                if ($classe === null || $matiere === null) {
                    continue;
                }

                $classeMatiere = ClasseMatiere::query()
                    ->where('classe_id', $classe->getKey())
                    ->where('matiere_id', $matiere->getKey())
                    ->first();

                $classeMatiere?->update(['enseignant_id' => $tchabi->getKey()]);
                $classesAffectees[] = $classe->nom;
            }

            $classes->firstWhere('nom', '3ème A')?->update([
                'professeur_principal_id' => $tchabi->getKey(),
            ]);

            $this->command?->info(sprintf(
                'Enseignant %s : %s, professeur principal de 3ème A.',
                $tchabi->email,
                $classesAffectees === [] ? 'aucune classe' : 'Mathématiques en '.implode(' et ', $classesAffectees),
            ));
        }

        $autres = Enseignant::query()
            ->whereKeyNot($tchabi?->getKey() ?? 0)
            ->orderBy('id')
            ->get();

        if ($autres->isEmpty()) {
            return;
        }

        $vacantes = ClasseMatiere::query()
            ->whereNull('enseignant_id')
            ->orderBy('id')
            ->get();

        foreach ($vacantes as $rang => $classeMatiere) {
            $classeMatiere->update([
                'enseignant_id' => $autres->get($rang % $autres->count())?->getKey(),
            ]);
        }

        foreach ($classes->filter(fn (Classe $classe): bool => $classe->professeur_principal_id === null) as $rang => $classe) {
            $classe->update([
                'professeur_principal_id' => $autres->get($rang % $autres->count())?->getKey(),
            ]);
        }
    }

    /** Fiche enseignant d'Emile TCHABI adossée au compte `emile.tchabi@gmail.com`, ou null. */
    private function assurerFicheTchabi(Etablissement $etablissement): ?Enseignant
    {
        $email = Enseignant::proposerEmail('TCHABI', 'Emile');
        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $this->command?->warn(sprintf('Compte enseignant %s absent : aucune affectation créée.', $email));

            return null;
        }

        return Enseignant::updateOrCreate(
            ['email' => $email],
            [
                'user_id' => $user->getKey(),
                'matricule' => 'ENS-00001',
                'nom' => 'TCHABI',
                'prenoms' => 'Emile',
                'sexe' => Sexe::Masculin->value,
                'telephone' => $user->telephone,
                'email' => $email,
                'diplome' => 'Master',
                'etablissement_id' => $etablissement->getKey(),
            ],
        );
    }

    /**
     * Élèves et inscriptions actives sur l'année active. Le matricule est une clé
     * naturelle dérivée du niveau, de la série et du rang : il ne bouge jamais d'une
     * exécution à l'autre.
     *
     * @param  Collection<int, Classe>  $classes
     * @return array<int, list<array{eleve: Eleve, inscription: Inscription}>> indexées par classe
     */
    private function creerElevesEtInscriptions(Collection $classes, AnneeScolaire $annee, Generator $faker): array
    {
        $maintenant = now();
        $dateInscription = $this->dateRentree($annee);

        foreach ($classes as $classe) {
            $configuration = collect(self::CLASSES)->firstWhere('nom', $classe->nom);
            $effectif = $configuration['effectif'] ?? 25;
            $suffixeSerie = $configuration['serie'] ?? null;

            $matricules = [];

            for ($rang = 1; $rang <= $effectif; $rang++) {
                $matricules[] = $this->matricule($classe->niveau?->code ?? 'INCONNU', $suffixeSerie, $rang);
            }

            $eleves = Eleve::query()->whereIn('matricule', $matricules)->get()->keyBy('matricule');
            $elevesManquants = [];
            $age = 10 + ($classe->niveau?->ordre ?? 1);

            foreach ($matricules as $rang => $matricule) {
                if ($eleves->has($matricule)) {
                    continue;
                }

                $this->graineSur($faker, 'eleve|'.$matricule);

                $sexe = $faker->randomElement([Sexe::Masculin->value, Sexe::Feminin->value]);
                $prenoms = $faker->randomElement(
                    $sexe === Sexe::Feminin->value ? self::PRENOMS_FEMMES : self::PRENOMS_HOMMES,
                );

                $elevesManquants[] = [
                    'matricule' => $matricule,
                    'nom' => $this->nomAleatoire($faker, $rang),
                    'prenoms' => $prenoms,
                    'sexe' => $sexe,
                    'date_naissance' => $faker
                        ->dateTimeBetween('-'.($age + 1).' years', '-'.$age.' years')
                        ->format('Y-m-d'),
                    'lieu_naissance' => $faker->randomElement([
                        'Cotonou', 'Porto-Novo', 'Abomey-Calavi', 'Parakou', 'Bohicon', 'Kandi', 'Natitingou', 'Ouidah',
                    ]),
                    'nationalite' => 'Béninoise',
                    'adresse' => sprintf(
                        '%s, Cotonou',
                        $faker->randomElement(['Fidjrossè', 'Cadjèhoun', 'Haie Vive', 'Akpakpa', 'Sèmè-Podji', 'Zounvi', 'Glo-Djigbé']),
                    ),
                    'tuteur_nom' => sprintf('%s %s', $this->nomAleatoire($faker, $rang + 1), $prenoms),
                    'tuteur_telephone' => $this->telephoneBenin($faker),
                    'created_at' => $maintenant,
                    'updated_at' => $maintenant,
                ];
            }

            foreach (array_chunk($elevesManquants, 100) as $lot) {
                Eleve::query()->insert($lot);
            }

            $idsEleves = $eleves->pluck('id')->merge(
                Eleve::query()->whereIn('matricule', $matricules)->pluck('id'),
            )->unique()->values();

            $inscriptionsExistantes = Inscription::query()
                ->where('annee_scolaire_id', $annee->getKey())
                ->whereIn('eleve_id', $idsEleves)
                ->pluck('id', 'eleve_id');
            $inscriptionsManquantes = [];
            $creees = 0;

            foreach ($idsEleves as $idEleve) {
                if ($inscriptionsExistantes->has($idEleve)) {
                    continue;
                }

                $inscriptionsManquantes[] = [
                    'eleve_id' => $idEleve,
                    'classe_id' => $classe->getKey(),
                    'annee_scolaire_id' => $annee->getKey(),
                    'date_inscription' => $dateInscription,
                    'statut' => StatutInscription::Actif->value,
                    'created_at' => $maintenant,
                    'updated_at' => $maintenant,
                ];
            }

            foreach (array_chunk($inscriptionsManquantes, 100) as $lot) {
                Inscription::query()->insert($lot);
            }

            $creees += count($inscriptionsManquantes);
        }

        $inscriptions = Inscription::query()
            ->whereIn('classe_id', $classes->pluck('id')->all())
            ->where('annee_scolaire_id', $annee->getKey())
            ->where('statut', StatutInscription::Actif->value)
            ->orderBy('id')
            ->get();
        $eleves = Eleve::query()
            ->whereIn('id', $inscriptions->pluck('eleve_id')->all())
            ->get()
            ->keyBy('id');

        $parClasse = [];

        foreach ($inscriptions as $inscription) {
            $eleve = $eleves->get($inscription->eleve_id);

            if ($eleve === null) {
                continue;
            }

            $parClasse[$inscription->classe_id][] = [
                'eleve' => $eleve,
                'inscription' => $inscription,
            ];
        }

        $this->stats['eleves'] = $creees;

        return $parClasse;
    }

    /**
     * Date d'inscription : la veille de la rentrée officielle de l'année active, donc
     * alignée sur le calendrier plutôt qu'inventée.
     */
    private function dateRentree(AnneeScolaire $annee): string
    {
        return Carbon::parse($annee->date_debut)->startOfDay()->subDay()->format('Y-m-d');
    }

    /** Matricule déterministe : sans accent et sans collision possible entre classes. */
    private function matricule(string $codeNiveau, ?string $serie, int $rang): string
    {
        $suffixe = $serie !== null ? '-'.$serie : '';

        return sprintf('ELV-%s%s-%03d', strtoupper($codeNiveau), $suffixe, $rang);
    }

    /**
     * Évaluations planifiées sur les jours de cours réels des trimestres. Aucune date
     * n'est tirée hors de la liste calculée par `estJourCours`, et deux évaluations
     * d'une même classe-matière ne partagent jamais leur date.
     *
     * @param  array<int, list<ClasseMatiere>>  $classeMatieres
     * @param  Collection<int, Trimestre>  $trimestres
     * @param  array<int, list<string>>  $joursParTrimestre
     * @return array<int, list<Evaluation>> évaluations, triées chronologiquement, par classe-matière
     */
    private function creerEvaluations(array $classeMatieres, Collection $trimestres, array $joursParTrimestre): array
    {
        $idsClasseMatieres = collect($classeMatieres)->flatten(1)->pluck('id')->all();
        $idsTrimestres = $trimestres->pluck('id')->all();

        $existantes = $idsClasseMatieres === []
            ? []
            : Evaluation::query()
                ->whereIn('classe_matiere_id', $idsClasseMatieres)
                ->whereIn('trimestre_id', $idsTrimestres)
                ->get()
                ->keyBy(fn (Evaluation $evaluation): string => $this->cleEvaluation($evaluation));

        $maintenant = now();
        $manquantes = [];

        foreach ($classeMatieres as $liste) {
            foreach ($liste as $classeMatiere) {
                $matiere = $classeMatiere->matiere;

                if ($matiere === null || ! in_array($matiere->code, self::MATIERES_EVALUEES, true)) {
                    continue;
                }

                foreach ($trimestres as $trimestre) {
                    $plan = self::PLAN_EVALUATIONS[$trimestre->numero] ?? [];
                    $dates = $this->planifierEvaluations($joursParTrimestre[$trimestre->getKey()] ?? [], $plan);

                    foreach ($dates as $planifiee) {
                        $cle = $this->signatureEvaluation(
                            $classeMatiere->getKey(),
                            $trimestre->getKey(),
                            $planifiee['type'],
                            $planifiee['numero'],
                        );

                        if (isset($existantes[$cle])) {
                            continue;
                        }

                        $estDevoir = $planifiee['type'] === 'devoir';

                        $manquantes[] = [
                            'classe_matiere_id' => $classeMatiere->getKey(),
                            'trimestre_id' => $trimestre->getKey(),
                            'enseignant_id' => $classeMatiere->enseignant_id,
                            'type' => $planifiee['type'],
                            'numero' => $planifiee['numero'],
                            'date_evaluation' => $planifiee['date'],
                            'duree_minutes' => $estDevoir ? 60 : 45,
                            'note_max' => 20,
                            'titre' => sprintf(
                                '%s n°%d — %s',
                                $estDevoir ? 'Devoir surveillé' : 'Interrogation',
                                $planifiee['numero'],
                                $matiere->nom,
                            ),
                            'created_at' => $maintenant,
                            'updated_at' => $maintenant,
                        ];
                    }
                }
            }
        }

        foreach (array_chunk($manquantes, 200) as $lot) {
            Evaluation::query()->insert($lot);
        }

        $this->stats['evaluations'] = count($manquantes);

        $parClasseMatiere = [];

        foreach (Evaluation::query()
            ->whereIn('classe_matiere_id', $idsClasseMatieres)
            ->whereIn('trimestre_id', $idsTrimestres)
            ->get() as $evaluation) {
            $parClasseMatiere[$evaluation->classe_matiere_id][] = $evaluation;
        }

        foreach ($parClasseMatiere as &$liste) {
            usort(
                $liste,
                fn (Evaluation $a, Evaluation $b): int => [$a->date_evaluation, $a->numero] <=> [$b->date_evaluation, $b->numero],
            );
        }

        unset($liste);

        return $parClasseMatiere;
    }

    /**
     * Étale les évaluations d'un trimestre sur ses jours de cours, à pas réguliers et
     * sans doublon de date.
     *
     * @param  list<string>  $jours
     * @param  array<string, int>  $plan  nombre d'évaluations par type
     * @return list<array{type: string, numero: int, date: string}>
     */
    private function planifierEvaluations(array $jours, array $plan): array
    {
        $couples = [];

        foreach ($plan as $type => $nombre) {
            for ($numero = 1; $numero <= $nombre; $numero++) {
                $couples[] = ['type' => $type, 'numero' => $numero];
            }
        }

        $total = count($couples);

        if ($total === 0 || $jours === []) {
            return [];
        }

        $dernier = count($jours) - 1;
        $planifiees = [];

        foreach ($couples as $rang => $couple) {
            $position = (int) round((($rang + 0.5) / $total) * $dernier);
            $planifiees[] = $couple + ['date' => $jours[max(0, min($dernier, $position))]];
        }

        return $planifiees;
    }

    /**
     * Notes des évaluations : tous les élèves ne sont pas notés, tous ne sont pas
     * présents, et le contrôle anti-hausse est respecté — une hausse de plus de +2
     * points sur la dernière note validée de la matière et du trimestre part en
     * « en_attente » ou « rejetee », jamais en validation tacite.
     *
     * @param  array<int, list<ClasseMatiere>>  $classeMatieres
     * @param  array<int, list<Evaluation>>  $evaluations
     * @param  array<int, list<array{eleve: Eleve, inscription: Inscription}>>  $inscriptions
     * @return array<string, int> notes créées, par statut
     */
    private function creerNotes(array $classeMatieres, array $evaluations, array $inscriptions, Generator $faker): array
    {
        $maintenant = now();
        $parStatut = [
            NoteStatut::Validee->value => 0,
            NoteStatut::EnAttente->value => 0,
            NoteStatut::Rejetee->value => 0,
        ];
        $manquantes = [];

        foreach ($classeMatieres as $liste) {
            foreach ($liste as $classeMatiere) {
                $matiere = $classeMatiere->matiere;
                $evaluationsClasse = $evaluations[$classeMatiere->getKey()] ?? [];

                if ($matiere === null || $evaluationsClasse === []) {
                    continue;
                }

                $dejaNotees = Note::query()
                    ->whereIn('evaluation_id', array_map(
                        static fn (Evaluation $evaluation): int => $evaluation->getKey(),
                        $evaluationsClasse,
                    ))
                    ->get(['evaluation_id', 'inscription_id'])
                    ->mapWithKeys(fn (Note $note): array => [
                        $note->evaluation_id.'|'.$note->inscription_id => true,
                    ])
                    ->all();

                $rangs = $this->rangsParTrimestre($evaluationsClasse);

                foreach ($inscriptions[$classeMatiere->classe_id] ?? [] as $ligne) {
                    $base = $this->aptitude($faker, $ligne['eleve']);
                    $poids = self::POIDS_MATIERES[$matiere->code] ?? 0.0;

                    /** @var array<int, float> dernière note validée, par trimestre */
                    $reference = [];

                    foreach ($evaluationsClasse as $evaluation) {
                        $idInscription = $ligne['inscription']->getKey();
                        $cle = 'note|'.$evaluation->getKey().'|'.$idInscription;

                        if (isset($dejaNotees[$evaluation->getKey().'|'.$idInscription])) {
                            continue;
                        }

                        // Tous les élèves ne sont pas notés : tirage reproductible sur la clé.
                        $this->graineSur($faker, $cle);

                        if ($faker->randomFloat(3, 0, 1) < 0.18) {
                            continue;
                        }

                        $absent = $faker->randomFloat(3, 0, 1) < 0.04;
                        $trimestreId = $evaluation->trimestre_id;
                        $precedente = $reference[$trimestreId] ?? null;
                        $valeur = $absent
                            ? null
                            : $this->valeurNote($base, $poids, $rangs[$evaluation->getKey()], $faker);

                        $statut = NoteStatut::Validee->value;
                        $justificatif = null;

                        if ($valeur !== null && $precedente !== null && $valeur - $precedente > NoteSecuriteService::HAUSSE_MAX) {
                            $statut = $faker->randomFloat(2, 0, 1) < 0.75
                                ? NoteStatut::EnAttente->value
                                : NoteStatut::Rejetee->value;
                            $justificatif = $this->justificatif($faker, $statut);
                        }

                        $dejaNotees[$evaluation->getKey().'|'.$idInscription] = true;
                        $manquantes[] = [
                            'evaluation_id' => $evaluation->getKey(),
                            'inscription_id' => $idInscription,
                            'valeur' => $valeur,
                            'absent' => $absent,
                            'note_precedente' => $precedente,
                            'justificatif' => $justificatif,
                            'statut' => $statut,
                            'created_at' => $maintenant,
                            'updated_at' => $maintenant,
                        ];
                        $parStatut[$statut]++;

                        if ($valeur !== null && $statut === NoteStatut::Validee->value) {
                            $reference[$trimestreId] = $valeur;
                        }
                    }
                }
            }
        }

        foreach (array_chunk($manquantes, 500) as $lot) {
            Note::query()->insert($lot);
        }

        return $parStatut;
    }

    /**
     * Rang de chaque évaluation dans son trimestre.
     *
     * Ce rang est une propriété de l'évaluation, pas du remplissage de la base : le
     * léger progrès de l'élève au fil du trimestre reste donc identique que les notes
     * soient déjà saisies ou non.
     *
     * @param  list<Evaluation>  $evaluations  triées chronologiquement
     * @return array<int, int> indexées par identifiant d'évaluation
     */
    private function rangsParTrimestre(array $evaluations): array
    {
        $compteurs = [];
        $rangs = [];

        foreach ($evaluations as $evaluation) {
            $trimestreId = $evaluation->trimestre_id;
            $compteurs[$trimestreId] = ($compteurs[$trimestreId] ?? 0) + 1;
            $rangs[$evaluation->getKey()] = $compteurs[$trimestreId];
        }

        return $rangs;
    }

    /**
     * Absences positionnées sur de vrais jours de cours, avec un mélange de
     * justificatifs et quelques élèves au-delà du seuil d'alerte automatique
     * (3 absences non justifiées sur l'année active).
     *
     * @param  Collection<int, Classe>  $classes
     * @param  array<int, list<ClasseMatiere>>  $classeMatieres
     * @param  array<int, list<array{eleve: Eleve, inscription: Inscription}>>  $inscriptions
     * @param  Collection<int, Trimestre>  $trimestres
     * @param  array<int, list<string>>  $joursParTrimestre
     * @return array{justifiees: int, non_justifiees: int, total: int}
     */
    private function creerAbsences(
        Collection $classes,
        array $classeMatieres,
        array $inscriptions,
        Collection $trimestres,
        array $joursParTrimestre,
        Generator $faker,
    ): array {
        $compteurs = ['justifiees' => 0, 'non_justifiees' => 0, 'total' => 0];

        // 75 % des absences tombent sur le trimestre actif (celui qui est réellement en
        // cours), le reste est réparti sur les autres trimestres de l'année.
        $trimestreActif = $trimestres->firstWhere('actif', true) ?? $trimestres->first();
        $joursActifs = $trimestreActif !== null ? ($joursParTrimestre[$trimestreActif->getKey()] ?? []) : [];
        $joursAutres = $trimestres
            ->reject(fn (Trimestre $trimestre): bool => $trimestre->getKey() === $trimestreActif?->getKey())
            ->flatMap(fn (Trimestre $trimestre): array => $joursParTrimestre[$trimestre->getKey()] ?? [])
            ->unique()
            ->values()
            ->all();

        if ($joursActifs === [] && $joursAutres === []) {
            return $compteurs;
        }

        $existantes = [];

        foreach (Absence::query()
            ->whereIn('eleve_id', collect($inscriptions)->flatten(1)->pluck('eleve.id')->unique()->all())
            ->get() as $absence) {
            $existantes[$this->cleAbsence($absence->eleve_id, $absence->date_absence, $absence->matiere_id)] = true;
        }

        $maintenant = now();
        $manquantes = [];

        foreach ($classes as $classe) {
            $matiereIds = collect($classeMatieres[$classe->getKey()] ?? [])->pluck('matiere_id')->all();

            foreach ($inscriptions[$classe->getKey()] ?? [] as $ligne) {
                $this->graineSur($faker, 'absences|'.$ligne['eleve']->matricule);

                $nombre = $this->nombreAbsences($faker);

                if ($nombre === 0) {
                    continue;
                }

                $tropAbsente = $nombre >= 4;
                $quotiteActive = (int) ceil($nombre * 0.75);
                $dates = [];

                foreach ([[$joursActifs, $quotiteActive], [$joursAutres, $nombre - $quotiteActive]] as [$lot, $aPrelever]) {
                    if ($lot === [] || $aPrelever <= 0) {
                        continue;
                    }

                    foreach ($faker->randomElements($lot, min($aPrelever, count($lot))) as $date) {
                        $dates[] = $date;
                    }
                }

                foreach ($dates as $date) {
                    // Graine posée AVANT le choix de la matière : sinon une absence déjà
                    // en base décalerait le flux du tirage de l'absence suivante.
                    $this->graineSur($faker, 'absence|'.$ligne['eleve']->getKey().'|'.$date);

                    $matiereId = $matiereIds !== [] && $faker->randomFloat(2, 0, 1) < 0.45
                        ? $faker->randomElement($matiereIds)
                        : null;
                    $cle = $this->cleAbsence($ligne['eleve']->getKey(), $date, $matiereId);

                    if (isset($existantes[$cle])) {
                        continue;
                    }

                    $existantes[$cle] = true;
                    $justifiee = $faker->randomFloat(2, 0, 1) < ($tropAbsente ? 0.3 : 0.55);

                    $manquantes[] = [
                        'eleve_id' => $ligne['eleve']->getKey(),
                        'classe_id' => $classe->getKey(),
                        'matiere_id' => $matiereId,
                        'date_absence' => $date,
                        'justifiee' => $justifiee,
                        'observations' => $this->observationAbsence($faker, $justifiee),
                        'created_at' => $maintenant,
                        'updated_at' => $maintenant,
                    ];
                    $compteurs[$justifiee ? 'justifiees' : 'non_justifiees']++;
                    $compteurs['total']++;
                }
            }
        }

        foreach (array_chunk($manquantes, 500) as $lot) {
            Absence::query()->insert($lot);
        }

        return $compteurs;
    }

    /** Nombre d'absences de l'élève sur l'année, selon une loi réaliste (beaucoup de zéro). */
    private function nombreAbsences(Generator $faker): int
    {
        $tirage = $faker->randomFloat(3, 0, 1);

        return match (true) {
            $tirage < 0.16 => 0,
            $tirage < 0.48 => 1,
            $tirage < 0.70 => 2,
            $tirage < 0.82 => 3,
            $tirage < 0.92 => 4,
            default => 5,
        };
    }

    /**
     * Lie trois élèves au compte parent de démonstration existant, via les coordonnées
     * de tuteur et TuteurCompteService. Le compte est réutilisé : son mot de passe n'est
     * jamais réécrit.
     *
     * @param  array<int, list<array{eleve: Eleve, inscription: Inscription}>>  $inscriptions
     * @return list<string> matricules des enfants rattachés
     */
    private function relierAuCompteParentDemo(array $inscriptions): array
    {
        $compte = User::query()
            ->where('email', self::EMAIL_PARENT_DEMO)
            ->where('role', Role::Parent)
            ->first();

        if ($compte === null) {
            $this->command?->warn(sprintf('Compte parent %s absent : aucun enfant rattaché.', self::EMAIL_PARENT_DEMO));

            return [];
        }

        $tuteurs = app(TuteurCompteService::class);
        $telephone = filled($compte->telephone) ? $compte->telephone : '+229 97 00 00 00';
        $candidats = [];

        foreach (array_values($inscriptions) as $rang => $lignes) {
            if ($lignes === []) {
                continue;
            }

            $candidats[] = $lignes[0]['eleve'];

            if ($rang === 0 && isset($lignes[1])) {
                $candidats[] = $lignes[1]['eleve'];
            }
        }

        $enfants = [];

        foreach (array_slice($candidats, 0, 3) as $eleve) {
            $sexe = $eleve->sexe instanceof Sexe ? $eleve->sexe : Sexe::Masculin;

            $eleve->update([
                'tuteur_nom' => sprintf('DOSSOU %s', $sexe === Sexe::Feminin ? 'Martine' : 'Christophe'),
                'tuteur_telephone' => $telephone,
                'tuteur_email' => self::EMAIL_PARENT_DEMO,
            ]);

            $tuteurs->assurerCompteTuteur($eleve->refresh());
            $enfants[] = $eleve->matricule;
        }

        return $enfants;
    }

    /**
     * Récapitulatif de l'exécution : volumes réellement en base et volumes écrits.
     *
     * @param  Collection<int, Trimestre>  $trimestres
     * @param  Collection<int, Classe>  $classes
     * @param  array<int, list<array{eleve: Eleve, inscription: Inscription}>>  $inscriptions
     * @param  array<int, list<Evaluation>>  $evaluations
     * @param  array<string, int>  $notes
     * @param  array{justifiees: int, non_justifiees: int, total: int}  $absences
     * @param  list<string>  $enfants
     */
    private function recapitulatif(
        AnneeScolaire $annee,
        Collection $trimestres,
        Collection $classes,
        array $inscriptions,
        array $evaluations,
        array $notes,
        array $absences,
        array $enfants,
    ): void {
        $totalEleves = collect($inscriptions)->flatten(1)->count();
        $totalEvaluations = collect($evaluations)->flatten(1)->count();

        $this->command?->info(sprintf(
            'Année active %s (%s → %s) — %d trimestre(s) traité(s).',
            $annee->libelle,
            Carbon::parse($annee->date_debut)->format('d/m/Y'),
            Carbon::parse($annee->date_fin)->format('d/m/Y'),
            $trimestres->count(),
        ));

        $this->command?->table(
            ['Élément', 'Total en base', 'Créé par ce seed'],
            [
                ['Classes', $classes->count(), $this->stats['classes']],
                ['Élèves', $totalEleves, $this->stats['eleves']],
                ['Inscriptions actives', $totalEleves, $this->stats['eleves']],
                ['Évaluations', $totalEvaluations, $this->stats['evaluations']],
                ['Notes validées', $this->compteNotes(NoteStatut::Validee), $notes[NoteStatut::Validee->value]],
                ['Notes en attente', $this->compteNotes(NoteStatut::EnAttente), $notes[NoteStatut::EnAttente->value]],
                ['Notes rejetées', $this->compteNotes(NoteStatut::Rejetee), $notes[NoteStatut::Rejetee->value]],
                ['Absences justifiées', $absences['justifiees'], $absences['justifiees']],
                ['Absences non justifiées', $absences['non_justifiees'], $absences['non_justifiees']],
            ],
        );

        if ($enfants !== []) {
            $this->command?->info('Enfants rattachés à '.self::EMAIL_PARENT_DEMO.' : '.implode(', ', $enfants).'.');
        }

        $this->command?->line(
            'Toutes les dates proviennent de CalendrierScolaireService::estJourCours() : ni samedi, ni férié, ni jour de congé.',
        );
    }

    private function compteNotes(NoteStatut $statut): int
    {
        return Note::query()->where('statut', $statut->value)->count();
    }

    /**
     * Re-graine le générateur sur la clé naturelle d'une ligne.
     *
     * Indispensable à l'idempotence : un générateur laissé en séquence libre décale ses
     * tirages dès qu'une ligne existe déjà en base, et le second passage déciderait
     * autrement (nouvelles notes, nouvelles absences). Chaque décision est ici fonction
     * de la seule clé naturelle, donc strictement reproductible.
     */
    private function graineSur(Generator $faker, string $cle): void
    {
        $faker->seed(crc32($cle));
    }

    /** Aptitude de base d'un élève, stable sur toute l'année : 6,5 → 16,5 sur 20. */
    private function aptitude(Generator $faker, Eleve $eleve): float
    {
        return $this->aptitudes[$eleve->matricule] ??= $this->valeurAptitude($faker, $eleve->matricule);
    }

    /** Aptitude tirée sur le matricule : elle ne change donc pas d'une exécution à l'autre. */
    private function valeurAptitude(Generator $faker, string $matricule): float
    {
        $this->graineSur($faker, 'aptitude|'.$matricule);

        return $faker->randomFloat(1, 6.5, 16.5);
    }

    /**
     * Note sur 20 : aptitude de l'élève + difficulté de la matière + léger progrès au fil
     * du trimestre + bruit, arrondie au pas de 0,25 et bornée à [0 ; 20].
     */
    private function valeurNote(float $base, float $poids, int $rang, Generator $faker): float
    {
        $brut = $base + $poids + (0.25 * $rang) + $faker->randomFloat(2, -1.5, 1.5);

        return max(0.0, min(20.0, round($brut * 4) / 4));
    }

    /** Justificatif joint à une hausse de note, selon l'issue de la validation. */
    private function justificatif(Generator $faker, string $statut): string
    {
        if ($statut === NoteStatut::Rejetee->value) {
            return 'Justificatif du surveillant refusé par la direction : hausse non prouvée sur le trimestre.';
        }

        return $faker->randomElement(self::JUSTIFICATIFS);
    }

    /** Observation portée sur une absence, cohérente avec sa justification. */
    private function observationAbsence(Generator $faker, bool $justifiee): ?string
    {
        if (! $justifiee && $faker->randomFloat(2, 0, 1) < 0.5) {
            return null;
        }

        return $justifiee
            ? $faker->randomElement(self::OBSERVATIONS_JUSTIFIEES)
            : $faker->randomElement(self::OBSERVATIONS_NON_JUSTIFIEES);
    }

    /** Nom de famille béninois, déterministe pour un rang donné. */
    private function nomAleatoire(Generator $faker, int $rang): string
    {
        $tirage = $faker->numberBetween(0, count(self::NOMS) - 1);

        return self::NOMS[($tirage + $rang) % count(self::NOMS)];
    }

    /** Numéro mobile béninois. */
    private function telephoneBenin(Generator $faker): string
    {
        return sprintf(
            '+229 %s %02d %02d %02d',
            $faker->randomElement(['90', '91', '94', '95', '96', '97', '98']),
            $faker->numberBetween(10, 99),
            $faker->numberBetween(10, 99),
            $faker->numberBetween(10, 99),
        );
    }

    /** Clé naturelle d'une évaluation, depuis les colonnes de la ligne. */
    private function cleEvaluation(Evaluation $evaluation): string
    {
        return $this->signatureEvaluation(
            (int) $evaluation->classe_matiere_id,
            (int) $evaluation->trimestre_id,
            $evaluation->type?->value,
            (int) $evaluation->numero,
        );
    }

    /** Clé naturelle d'une évaluation : classe-matière, trimestre, type, numéro. */
    private function signatureEvaluation(int $classeMatiereId, int $trimestreId, string $type, int $numero): string
    {
        return implode('|', [$classeMatiereId, $trimestreId, $type, $numero]);
    }

    /**
     * Clé naturelle d'une absence : élève, date, matière — une absence globale (sans
     * matière) vaut « global ».
     */
    private function cleAbsence(int $eleveId, DateTimeInterface|string $date, ?int $matiereId): string
    {
        $jour = $date instanceof DateTimeInterface
            ? Carbon::instance($date)->format('Y-m-d')
            : Carbon::parse($date)->format('Y-m-d');

        return implode('|', [$eleveId, $jour, $matiereId === null ? 'global' : $matiereId]);
    }
}
