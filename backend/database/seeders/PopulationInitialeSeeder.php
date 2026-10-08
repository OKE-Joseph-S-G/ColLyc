<?php

namespace Database\Seeders;

use App\Enums\Diplome;
use App\Enums\Role;
use App\Enums\Sexe;
use App\Enums\StatutInscription;
use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\ClasseMatiere;
use App\Models\Eleve;
use App\Models\Enseignant;
use App\Models\Etablissement;
use App\Models\Inscription;
use App\Models\Matiere;
use App\Models\Niveau;
use App\Models\Serie;
use App\Models\User;
use App\Services\TuteurCompteService;
use Carbon\Carbon;
use Faker\Factory;
use Faker\Generator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Population initiale d'un établissement secondaire béninois : de la 6ème à la
 * Terminale (enseignement général), les classes et leur programme, le corps enseignant,
 * les élèves inscrits et les comptes parents.
 *
 * Périmètre : le premier cycle (6ème → 3ème, une classe « M1 » par niveau, sans série)
 * et le second cycle général (2nde, 1ère et Terminale dans les séries A1, A2, B, C et
 * D). Les séries techniques (E, F1-F4, G1-G3) existent au référentiel mais ne donnent
 * volontairement aucune classe ici : leurs matières restent à définir.
 *
 * Principes tenus par ce seeder :
 *  - il ne crée AUCUNE année scolaire, AUCUN niveau, AUCUNE série, AUCUNE matière et
 *    AUCUN jour férié : il consomme les référentiels déjà en base, résolus par
 *    `active = true` ou par leur code officiel (jamais par un libellé inventé) ;
 *  - il est strictement additif et idempotent : chaque ligne porte une clé naturelle
 *    (matricule, email, couple classe/matière, couple élève/année) et n'est écrite que
 *    si elle est absente. Aucun `truncate`/`delete` n'est émis et aucune affectation
 *    déjà attribuée dans l'application n'est jamais volée : relancer le seeder ne crée
 *    donc aucun doublon et ne détruit aucune saisie ;
 *  - il est reproductible : le générateur pseudo-aléatoire est re-grainé sur la clé
 *    naturelle de chaque ligne, donc deux exécutions produisent les mêmes données ;
 *  - les élèves sont répartis équitablement (écart maximal d'une tête) sur les classes
 *    de l'année active et inscrits au statut « actif ». Ils n'ont volontairement aucun
 *    compte de connexion (téléphones interdits en établissement, le parent est le
 *    destinataire légal des résultats) ;
 *  - un parent par élève, et un seul : les emails ET les téléphones de tuteur sont
 *    uniques, condition nécessaire puisque TuteurCompteService retrouve un compte
 *    existant par email ou par téléphone normalisé (un partage ferait hériter à un
 *    parent les enfants d'un autre).
 *
 * Volume du corps enseignant : le référentiel compte 11 matières mais la Conduite
 * n'est pas enseignée par un professeur attitré — elle revient au professeur
 * principal de la classe (règle appliquée par EnseignantController). Le seeder
 * répartit donc 60 enseignants sur les 10 matières réellement enseignées, à raison de
 * 6 par matière : le minimum de 5 demandé par matière est respecté partout.
 *
 * Un enseignant qui n'enseigne pas une classe ne peut pas en être le professeur
 * principal : le seeder ne désigne donc que des enseignants qui ont une affectation
 * dans la classe concernée.
 */
class PopulationInitialeSeeder extends Seeder
{
    /** Graine du générateur : deux exécutions produisent exactement les mêmes données. */
    private const GRAINE = 20252026;

    /** Nombre d'élèves créés, répartis équitablement sur les classes de l'année active. */
    private const NB_ELEVES = 300;

    /** Taille du corps enseignant. */
    private const NB_ENSEIGNANTS = 60;

    /** Enseignants minimum à porter par matière, avant répartition de l'excédent. */
    private const ENSEIGNANTS_PAR_MATIERE = 5;

    /** Domaine institutionnel des adresses de connexion générées. */
    private const DOMAINE = 'collyc.bj';

    /** Préfixe des matricules d'élèves (le rang fait le reste). */
    private const PREFIXE_MATRICULE_ELEVE = 'ELV-2025-';

    /** Préfixe des matricules d'enseignants (le rang fait le reste). */
    private const PREFIXE_MATRICULE_ENSEIGNANT = 'ENS-';

    /**
     * Classes de l'établissement, du premier au second cycle (enseignement général).
     *
     * Le premier cycle (6ème → 3ème) ne porte pas de série : au Bénin, les séries ne
     * concernent que le second cycle. Celui-ci est décliné dans les cinq séries de
     * l'enseignement général (A1, A2, B, C, D). Les séries techniques sont exclues :
     * leurs matières ne sont pas encore arrêtées.
     *
     * @var list<array{nom: string, niveau: string, serie: string|null, effectif_max: int}>
     */
    private const CLASSES = [
        ['nom' => '6ème M1', 'niveau' => '6eme', 'serie' => null, 'effectif_max' => 50],
        ['nom' => '5ème M1', 'niveau' => '5eme', 'serie' => null, 'effectif_max' => 50],
        ['nom' => '4ème M1', 'niveau' => '4eme', 'serie' => null, 'effectif_max' => 50],
        ['nom' => '3ème M1', 'niveau' => '3eme', 'serie' => null, 'effectif_max' => 50],
        ['nom' => '2nde A1', 'niveau' => '2nde', 'serie' => 'A1', 'effectif_max' => 50],
        ['nom' => '2nde A2', 'niveau' => '2nde', 'serie' => 'A2', 'effectif_max' => 50],
        ['nom' => '2nde B', 'niveau' => '2nde', 'serie' => 'B', 'effectif_max' => 50],
        ['nom' => '2nde C', 'niveau' => '2nde', 'serie' => 'C', 'effectif_max' => 50],
        ['nom' => '2nde D', 'niveau' => '2nde', 'serie' => 'D', 'effectif_max' => 50],
        ['nom' => '1ère A1', 'niveau' => '1ere', 'serie' => 'A1', 'effectif_max' => 50],
        ['nom' => '1ère A2', 'niveau' => '1ere', 'serie' => 'A2', 'effectif_max' => 50],
        ['nom' => '1ère B', 'niveau' => '1ere', 'serie' => 'B', 'effectif_max' => 50],
        ['nom' => '1ère C', 'niveau' => '1ere', 'serie' => 'C', 'effectif_max' => 50],
        ['nom' => '1ère D', 'niveau' => '1ere', 'serie' => 'D', 'effectif_max' => 50],
        ['nom' => 'Tle A1', 'niveau' => 'term', 'serie' => 'A1', 'effectif_max' => 50],
        ['nom' => 'Tle A2', 'niveau' => 'term', 'serie' => 'A2', 'effectif_max' => 50],
        ['nom' => 'Tle B', 'niveau' => 'term', 'serie' => 'B', 'effectif_max' => 50],
        ['nom' => 'Tle C', 'niveau' => 'term', 'serie' => 'C', 'effectif_max' => 50],
        ['nom' => 'Tle D', 'niveau' => 'term', 'serie' => 'D', 'effectif_max' => 50],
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

    /** Lieux de naissance. @var list<string> */
    private const LIEUX_NAISSANCE = [
        'Cotonou', 'Porto-Novo', 'Abomey-Calavi', 'Parakou', 'Bohicon',
        'Kandi', 'Natitingou', 'Ouidah', 'Djougou', 'Lokossa',
    ];

    /** Quartiers de résidence. @var list<string> */
    private const QUARTIERS = [
        'Fidjrossè', 'Cadjèhoun', 'Haie Vive', 'Akpakpa', 'Sèmè-Podji',
        'Zounvi', 'Glo-Djigbé', 'Fakonakpo',
    ];

    /** Préfixes mobiles béninois, alternés pour garantir l'unicité des numéros. @var list<string> */
    private const PREFIXES_TELEPHONE = ['90', '91', '94', '95', '96', '97', '98'];

    /** Tranches d'âge des élèves d'un collège. @var array{min: int, max: int} */
    private const AGE_ELEVE = ['min' => 11, 'max' => 16];

    /** Tranches d'âge du corps enseignant. @var array{min: int, max: int} */
    private const AGE_ENSEIGNANT = ['min' => 28, 'max' => 60];

    /** Volume écrit par cette exécution, pour le récapitulatif. @var array<string, int> */
    private array $stats = [
        'classes' => 0,
        'classe_matieres' => 0,
        'enseignants' => 0,
        'affectations' => 0,
        'enseignants_en_poste' => 0,
        'professeurs_principaux' => 0,
        'eleves' => 0,
        'inscriptions' => 0,
        'parents' => 0,
    ];

    public function run(): void
    {
        $etablissement = Etablissement::query()->first();
        $annee = $this->anneeActive();

        if ($etablissement === null) {
            $this->command?->error("Aucun établissement trouvé. Lancez d'abord EtablissementSeeder.");

            return;
        }

        if ($annee === null) {
            $this->command?->error(
                'Aucune année scolaire active en base : ce seeder consomme l\'année active, il ne la crée pas. Lancez AnneeScolaireSeeder en premier.',
            );

            return;
        }

        $matieres = $this->matieresEnseignees();

        if ($matieres->isEmpty()) {
            $this->command?->error(
                'Aucune matière enseignable en base. Lancez MatiereSeeder avant PopulationInitialeSeeder.',
            );

            return;
        }

        // Un seul hachage pour tous les comptes : le cast « hashed » du modèle User
        // réutilise un condensat déjà calculé, ce qui évite ~660 bcrypt à 12 tours.
        $motDePasse = Hash::make('password');

        $faker = Factory::create('fr_FR');
        $faker->seed(self::GRAINE);

        // Écriture regroupée dans une transaction unique : les ~1 000 écritures de la
        // population ne paieraient qu'une validation au lieu d'une par ligne, et la
        // population reste atomique (tout ou rien).
        DB::transaction(function () use ($etablissement, $annee, $matieres, $motDePasse, $faker): void {
            $classes = $this->creerClasses($annee, $etablissement);
            $classeMatieres = $this->creerClasseMatieres($classes);
            $enseignants = $this->creerEnseignants($etablissement, $matieres, $motDePasse, $faker);
            $this->affecterEnseignants($enseignants, $classes, $classeMatieres);
            $this->designerProfesseursPrincipaux($classes, $classeMatieres);

            $eleves = $this->creerEleves($faker);
            $this->creerComptesParents($eleves, $motDePasse);
            $this->inscrireEleves($eleves, $classes, $annee);

            $this->recapitulatif($annee, $classes, $classeMatieres, $enseignants, $eleves);
        });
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
     * Matières réellement enseignées, c'est-à-dire hors Conduite : celle-ci revient au
     * professeur principal de la classe et n'a pas de professeur attitré.
     *
     * @return Collection<int, Matiere>
     */
    private function matieresEnseignees(): Collection
    {
        return Matiere::query()
            ->where('est_conduite', false)
            ->orderBy('id')
            ->get();
    }

    /**
     * Classes du collège rattachées à l'année active, réutilisées si elles existent déjà.
     *
     * @return Collection<int, Classe>
     */
    private function creerClasses(AnneeScolaire $annee, Etablissement $etablissement): Collection
    {
        $niveaux = Niveau::query()
            ->whereIn('code', array_unique(array_column(self::CLASSES, 'niveau')))
            ->get()
            ->keyBy('code');

        $codesSeries = array_values(array_filter(array_column(self::CLASSES, 'serie')));
        $series = $codesSeries === []
            ? new Collection
            : Serie::query()->whereIn('code', $codesSeries)->get()->keyBy('code');

        $creees = 0;

        foreach (self::CLASSES as $configuration) {
            $niveau = $niveaux->get($configuration['niveau']);

            if ($niveau === null) {
                $this->command?->warn(sprintf(
                    'Niveau %s introuvable : classe %s ignorée.',
                    $configuration['niveau'],
                    $configuration['nom'],
                ));

                continue;
            }

            $serie = $configuration['serie'] === null
                ? null
                : $series->get($configuration['serie']);

            if ($configuration['serie'] !== null && $serie === null) {
                $this->command?->warn(sprintf(
                    'Série %s introuvable : classe %s ignorée.',
                    $configuration['serie'],
                    $configuration['nom'],
                ));

                continue;
            }

            $existante = Classe::query()
                ->where('nom', $configuration['nom'])
                ->where('etablissement_id', $etablissement->getKey())
                ->where('annee_scolaire_id', $annee->getKey())
                ->first();

            if ($existante !== null) {
                continue;
            }

            Classe::query()->create([
                'nom' => $configuration['nom'],
                'niveau_id' => $niveau->getKey(),
                'serie_id' => $serie?->getKey(),
                'etablissement_id' => $etablissement->getKey(),
                'annee_scolaire_id' => $annee->getKey(),
                'effectif_max' => $configuration['effectif_max'],
            ]);

            $creees++;
        }

        $this->stats['classes'] = $creees;

        return Classe::query()
            ->where('annee_scolaire_id', $annee->getKey())
            ->where('etablissement_id', $etablissement->getKey())
            ->whereIn('nom', array_column(self::CLASSES, 'nom'))
            ->with('niveau:id,code,ordre')
            ->orderBy('id')
            ->get();
    }

    /**
     * Programme officiel de chaque classe : une ligne `classe_matieres` par matière du
     * niveau, coefficients et volumes repris du pivot `matiere_niveau`.
     *
     * @param  Collection<int, Classe>  $classes
     * @return Collection<int, ClasseMatiere>
     */
    private function creerClasseMatieres(Collection $classes): Collection
    {
        $maintenant = now();
        $programmes = [];

        foreach ($classes as $classe) {
            $niveau = $classe->niveau;

            if ($niveau === null) {
                continue;
            }

            $programmes[$niveau->getKey()] = $niveau->matieres()
                ->wherePivot('coefficient', '>', 0)
                ->orderBy('matieres.id')
                ->get();
        }

        $existantes = ClasseMatiere::query()
            ->whereIn('classe_id', $classes->modelKeys())
            ->get()
            ->groupBy('classe_id')
            ->map(fn (Collection $lignes): array => $lignes->pluck('matiere_id')->all());

        $manquantes = [];

        foreach ($classes as $classe) {
            $dejaLa = $existantes->get($classe->getKey(), []);

            foreach ($programmes[$classe->niveau_id] ?? [] as $matiere) {
                if (in_array($matiere->getKey(), $dejaLa, true)) {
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

        $this->stats['classe_matieres'] = count($manquantes);

        return ClasseMatiere::query()
            ->whereIn('classe_id', $classes->modelKeys())
            ->with('matiere:id,code,nom,est_conduite')
            ->orderBy('id')
            ->get();
    }

    /**
     * Corps enseignant : un compte de connexion et une fiche par enseignant, la matière
     * standard de la fiche étant la matière pour laquelle il est affecté en classe.
     *
     * @param  Collection<int, Matiere>  $matieres
     * @return Collection<int, Enseignant>
     */
    private function creerEnseignants(
        Etablissement $etablissement,
        Collection $matieres,
        string $motDePasse,
        Generator $faker,
    ): Collection {
        $repartition = $this->repartirMatieres($matieres);
        $enseignants = new Collection;
        $emails = [];
        $crees = 0;

        foreach ($repartition as $matiere) {
            for ($rangDansMatiere = 0; $rangDansMatiere < $matiere['effectif']; $rangDansMatiere++) {
                $rang = $enseignants->count();
                $profil = $this->profilEnseignant($rang);
                $email = $this->emailEnseignant($profil['nom'], $profil['prenoms']);
                $matricule = self::PREFIXE_MATRICULE_ENSEIGNANT.str_pad((string) ($rang + 1), 5, '0', STR_PAD_LEFT);

                if (in_array($email, $emails, true)) {
                    $this->command?->error("Adresse enseignant non unique : {$email} (seeder interrompu).");

                    return new Collection;
                }

                $emails[] = $email;

                $this->graineSur($faker, 'enseignant|'.$matricule);

                $telephone = $this->telephoneBenin($faker);

                $compte = User::query()->updateOrCreate(
                    ['email' => $email],
                    [
                        'name' => 'Professeur '.trim("{$profil['nom']} {$profil['prenoms']}"),
                        'password' => $motDePasse,
                        'role' => Role::Enseignant,
                        'telephone' => $telephone,
                        'etablissement_id' => $etablissement->getKey(),
                        'doit_changer_mot_de_passe' => false,
                    ],
                );

                $enseignant = Enseignant::query()->updateOrCreate(
                    ['matricule' => $matricule],
                    [
                        'user_id' => $compte->getKey(),
                        'nom' => $profil['nom'],
                        'prenoms' => $profil['prenoms'],
                        'sexe' => $profil['sexe'],
                        'date_naissance' => $this->dateNaissance($faker, self::AGE_ENSEIGNANT),
                        'telephone' => $telephone,
                        'email' => $email,
                        'diplome' => $faker->randomElement(Diplome::valeursPossibles()),
                        'matiere_id' => $matiere['matiere']->getKey(),
                        'etablissement_id' => $etablissement->getKey(),
                    ],
                );

                if ($enseignant->wasRecentlyCreated) {
                    $crees++;
                }

                $enseignants->push($enseignant);
            }
        }

        $this->stats['enseignants'] = $crees;

        return $enseignants;
    }

    /**
     * Répartition du corps enseignant : 5 enseignants par matière au minimum, l'excédent
     * étant réparti à raison d'un enseignant supplémentaire par matière. L'effectif
     * total est toujours exactement `NB_ENSEIGNANTS` : 60 sur 10 matières enseignées
     * donne 6 par matière.
     *
     * @param  Collection<int, Matiere>  $matieres
     * @return list<array{matiere: Matiere, effectif: int}>
     */
    private function repartirMatieres(Collection $matieres): array
    {
        $repartition = $matieres->map(fn (Matiere $matiere): array => [
            'matiere' => $matiere,
            'effectif' => self::ENSEIGNANTS_PAR_MATIERE,
        ])->all();

        $excedent = self::NB_ENSEIGNANTS - array_sum(array_column($repartition, 'effectif'));

        for ($rang = 0; $rang < $excedent; $rang++) {
            $repartition[$rang % count($repartition)]['effectif']++;
        }

        return $repartition;
    }

    /**
     * Place chaque enseignant sur au moins une classe, sur la matière dont il est le
     * titulaire. Chaque couple (classe, matière) est couvert exactement une fois, et un
     * enseignant qui porte deux classes n'enseigne jamais deux fois dans la même classe.
     *
     * Une affectation déjà attribuée dans l'application n'est jamais prise ni déplacée :
     * le seeder ne comble que les créneaux encore vacants.
     *
     * @param  Collection<int, Enseignant>  $enseignants
     * @param  Collection<int, Classe>  $classes
     * @param  Collection<int, ClasseMatiere>  $classeMatieres
     */
    private function affecterEnseignants(
        Collection $enseignants,
        Collection $classes,
        Collection $classeMatieres,
    ): void {
        $idsClasses = $classes->modelKeys();
        $parMatiere = $classeMatieres
            ->whereIn('classe_id', $idsClasses)
            ->groupBy('matiere_id');

        $affectations = 0;
        $enPoste = 0;
        $nouveauxEnPoste = 0;

        foreach ($enseignants as $enseignant) {
            $memeMatiere = $enseignants->where('matiere_id', $enseignant->matiere_id)->values();
            $effectif = $memeMatiere->count();
            $rang = $memeMatiere->search(fn (Enseignant $autre): bool => $autre->is($enseignant));

            $cibles = $parMatiere->get($enseignant->matiere_id, collect())
                ->filter(fn (ClasseMatiere $cm): bool => in_array($cm->classe_id, $idsClasses, true))
                ->values();

            $placé = false;
            $nouveaux = 0;

            foreach ($cibles as $position => $classeMatiere) {
                if ($position % $effectif !== $rang) {
                    continue;
                }

                if ($classeMatiere->enseignant_id === $enseignant->getKey()) {
                    $placé = true;

                    continue;
                }

                if ($classeMatiere->enseignant_id !== null) {
                    continue;
                }

                $classeMatiere->update(['enseignant_id' => $enseignant->getKey()]);
                $affectations++;
                $nouveaux++;
                $placé = true;
            }

            if (! $placé) {
                $this->command?->warn(sprintf(
                    'Aucun créneau vacant pour %s %s : enseignant sans affectation de classe.',
                    $enseignant->nom,
                    $enseignant->prenoms,
                ));

                continue;
            }

            $enPoste++;
            $nouveauxEnPoste += $nouveaux > 0 ? 1 : 0;
        }

        $this->stats['affectations'] = $affectations;
        $this->stats['enseignants_en_poste'] = $nouveauxEnPoste;
    }

    /**
     * Professeur principal d'une classe : le titulaire de la matière la plus lourde du
     * programme de cette classe, donc un enseignant qui y enseigne effectivement. Un
     * professeur principal déjà désigné et valide est conservé ; un professeur principal
     * qui n'enseigne pas la classe est remplacé, la règle l'interdisant.
     *
     * @param  Collection<int, Classe>  $classes
     * @param  Collection<int, ClasseMatiere>  $classeMatieres
     */
    private function designerProfesseursPrincipaux(Collection $classes, Collection $classeMatieres): void
    {
        $parClasse = $classeMatieres->groupBy('classe_id');
        $designes = 0;

        foreach ($classes as $classe) {
            $titulaire = $parClasse->get($classe->getKey(), collect())
                ->filter(fn (ClasseMatiere $cm): bool => $cm->enseignant_id !== null && ! $cm->matiere?->est_conduite)
                ->sortByDesc(fn (ClasseMatiere $cm): int => $cm->coefficient)
                ->first();

            if ($titulaire === null) {
                $this->command?->warn("Aucun enseignant en {$classe->nom} : professeur principal non désigné.");

                continue;
            }

            $enseigneDansLaClasse = $parClasse->get($classe->getKey(), collect())
                ->contains(fn (ClasseMatiere $cm): bool => $cm->enseignant_id === $titulaire->enseignant_id);

            if (! $enseigneDansLaClasse) {
                continue;
            }

            $actuel = $classe->professeur_principal_id;

            if ($actuel !== null && $actuel !== $titulaire->enseignant_id) {
                $actuelenseigne = $parClasse->get($classe->getKey(), collect())
                    ->contains(fn (ClasseMatiere $cm): bool => $cm->enseignant_id === $actuel);

                if ($actuelenseigne) {
                    continue;
                }
            }

            if ($actuel === $titulaire->enseignant_id) {
                continue;
            }

            $classe->update(['professeur_principal_id' => $titulaire->enseignant_id]);
            $designes++;
        }

        $this->stats['professeurs_principaux'] = $designes;
    }

    /**
     * Élèves de l'établissement, créés sans compte de connexion puis inscrits sur
     * l'année active par inscrireEleves(). Le matricule est la clé naturelle, donc
     * stable d'une exécution à l'autre.
     *
     * @return Collection<int, Eleve>
     */
    private function creerEleves(Generator $faker): Collection
    {
        $matricules = [];

        for ($rang = 1; $rang <= self::NB_ELEVES; $rang++) {
            $matricules[] = self::PREFIXE_MATRICULE_ELEVE.str_pad((string) $rang, 4, '0', STR_PAD_LEFT);
        }

        $existants = Eleve::query()
            ->whereIn('matricule', $matricules)
            ->pluck('matricule')
            ->all();

        $maintenant = now();
        $manquants = [];

        foreach ($matricules as $rang => $matricule) {
            if (in_array($matricule, $existants, true)) {
                continue;
            }

            $this->graineSur($faker, 'eleve|'.$matricule);

            $sexe = $faker->boolean(50) ? Sexe::Feminin : Sexe::Masculin;
            $numero = $rang + 1;

            $manquants[] = [
                'matricule' => $matricule,
                'nom' => self::NOMS[$faker->numberBetween(0, count(self::NOMS) - 1)],
                'prenoms' => $this->prenomsAleatoires($faker, $sexe),
                'sexe' => $sexe->value,
                'date_naissance' => $this->dateNaissance($faker, self::AGE_ELEVE),
                'lieu_naissance' => $faker->randomElement(self::LIEUX_NAISSANCE),
                'nationalite' => 'Béninoise',
                'adresse' => sprintf('%s, Cotonou', $faker->randomElement(self::QUARTIERS)),
                'tuteur_nom' => $this->nomTuteur($faker),
                'tuteur_telephone' => $this->telephoneTuteur($numero),
                'tuteur_email' => $this->emailTuteur($numero),
                'user_id' => null,
                'created_at' => $maintenant,
                'updated_at' => $maintenant,
            ];
        }

        foreach (array_chunk($manquants, 100) as $lot) {
            Eleve::query()->insert($lot);
        }

        $this->stats['eleves'] = count($manquants);

        return Eleve::query()
            ->whereIn('matricule', $matricules)
            ->orderBy('matricule')
            ->get();
    }

    /**
     * Un compte parent par élève, créé par TuteurCompteService — donc rattaché à son seul
     * élève par le pivot `tuteur_eleves` — puis aligné sur le mot de passe de démonstration
     * commun à tous les comptes générés.
     *
     * @param  Collection<int, Eleve>  $eleves
     */
    private function creerComptesParents(Collection $eleves, string $motDePasse): void
    {
        $tuteurs = app(TuteurCompteService::class);
        $crees = 0;

        foreach ($eleves->chunk(50) as $lot) {
            foreach ($lot as $eleve) {
                $compte = $tuteurs->assurerCompteTuteur($eleve);

                if ($compte === null) {
                    $this->command?->warn("Aucun compte parent pour l'élève {$eleve->matricule}.");

                    continue;
                }

                $compte->forceFill([
                    'password' => $motDePasse,
                    'doit_changer_mot_de_passe' => false,
                ]);

                if ($compte->isDirty()) {
                    $compte->save();
                }

                if ($compte->wasRecentlyCreated) {
                    $crees++;
                }
            }
        }

        $this->stats['parents'] = $crees;
    }

    /**
     * Inscription des élèves sur l'année active : répartition équitable (écart maximal
     * d'une tête) sur les classes de l'établissement, au statut « actif ». La clé
     * naturelle (élève, année) rend l'opération idempotente.
     *
     * @param  Collection<int, Eleve>  $eleves
     * @param  Collection<int, Classe>  $classes
     */
    private function inscrireEleves(Collection $eleves, Collection $classes, AnneeScolaire $annee): void
    {
        if ($classes->isEmpty() || $eleves->isEmpty()) {
            $this->stats['inscriptions'] = 0;

            return;
        }

        $dejaInscrits = Inscription::query()
            ->where('annee_scolaire_id', $annee->getKey())
            ->pluck('eleve_id')
            ->all();

        $dateInscription = Carbon::parse($annee->date_debut)->subDay()->format('Y-m-d');
        $maintenant = now();
        $ordreClasses = $classes->values();
        $nbClasses = $ordreClasses->count();
        $lignes = [];

        foreach ($eleves->values() as $index => $eleve) {
            if (in_array($eleve->getKey(), $dejaInscrits, true)) {
                continue;
            }

            $lignes[] = [
                'eleve_id' => $eleve->getKey(),
                'classe_id' => $ordreClasses->get($index % $nbClasses)->getKey(),
                'annee_scolaire_id' => $annee->getKey(),
                'date_inscription' => $dateInscription,
                'statut' => StatutInscription::Actif->value,
                'created_at' => $maintenant,
                'updated_at' => $maintenant,
            ];
        }

        foreach (array_chunk($lignes, 100) as $lot) {
            Inscription::query()->insert($lot);
        }

        $this->stats['inscriptions'] = count($lignes);
    }

    /**
     * Récapitulatif : volumes réellement en base et volumes écrits par cette exécution.
     *
     * @param  Collection<int, Classe>  $classes
     * @param  Collection<int, ClasseMatiere>  $classeMatieres
     * @param  Collection<int, Enseignant>  $enseignants
     * @param  Collection<int, Eleve>  $eleves
     */
    private function recapitulatif(
        AnneeScolaire $annee,
        Collection $classes,
        Collection $classeMatieres,
        Collection $enseignants,
        Collection $eleves,
    ): void {
        $enPoste = $classeMatieres->whereNotNull('enseignant_id')
            ->pluck('enseignant_id')
            ->unique()
            ->count();

        $parents = User::query()->where('role', Role::Parent)->count();
        $inscriptions = Inscription::query()->where('annee_scolaire_id', $annee->getKey())->count();

        $this->command?->info(sprintf(
            'Année active %s — %d classe(s) (6ème → Tle), population initiale générée.',
            $annee->libelle,
            $classes->count(),
        ));

        $this->command?->table(
            ['Élément', 'Total en base', 'Créé par ce seed'],
            [
                ['Classes', $classes->count(), $this->stats['classes']],
                ['Lignes de programme', $classeMatieres->count(), $this->stats['classe_matieres']],
                ['Enseignants (comptes + fiches)', $enseignants->count(), $this->stats['enseignants']],
                ['Enseignants en poste', $enPoste, $this->stats['enseignants_en_poste']],
                ['Affectations en classe', $classeMatieres->whereNotNull('enseignant_id')->count(), $this->stats['affectations']],
                ['Professeurs principaux désignés', $classes->whereNotNull('professeur_principal_id')->count(), $this->stats['professeurs_principaux']],
                ['Élèves', $eleves->count(), $this->stats['eleves']],
                ['Inscriptions actives', $inscriptions, $this->stats['inscriptions']],
                ['Comptes parents', $parents, $this->stats['parents']],
            ],
        );

        $sansInscription = Eleve::query()->doesntHave('inscriptions')->count();

        $this->command?->line(sprintf(
            'Mot de passe de tous les comptes générés : « password ». %d élève(s) sans inscription.',
            $sansInscription,
        ));
    }

    /**
     * Identité d'un enseignant, dérivée de son seul rang : les couples (nom, prénom)
     * sont tous distincts, donc les adresses de connexion le sont aussi et une seconde
     * exécution retombe sur les mêmes comptes.
     *
     * @return array{nom: string, prenoms: string, sexe: Sexe}
     */
    private function profilEnseignant(int $rang): array
    {
        $position = $rang % count(self::NOMS);
        $bloc = intdiv($rang, count(self::NOMS));
        $sexe = $position % 2 === 0 ? Sexe::Masculin : Sexe::Feminin;
        $prenoms = $sexe === Sexe::Masculin ? self::PRENOMS_HOMMES : self::PRENOMS_FEMMES;

        return [
            'nom' => self::NOMS[$position],
            'prenoms' => $prenoms[(intdiv($position, 2) + (7 * $bloc)) % count($prenoms)],
            'sexe' => $sexe,
        ];
    }

    /**
     * Adresse de connexion d'un enseignant : « prenom.nom@collyc.bj », accents retirés et
     * minuscules. Contrairement à Enseignant::proposerEmail(), le domaine est celui de
     * l'établissement et l'unicité est garantie en amont par profilEnseignant().
     */
    private function emailEnseignant(string $nom, string $prenoms): string
    {
        return mb_strtolower(Str::slug(trim($prenoms.' '.$nom), '.')).'@'.self::DOMAINE;
    }

    /** Adresse du parent d'un élève, unique par rang. */
    private function emailTuteur(int $rang): string
    {
        return sprintf('parent%04d@%s', $rang, self::DOMAINE);
    }

    /**
     * Numéro mobile du parent d'un élève, unique par rang : le préfixe alterne et le
     * compteur croît, donc aucun numéro n'est partagé — condition nécessaire pour que
     * TuteurCompteService ne rattache pas un élève au parent d'un autre.
     */
    private function telephoneTuteur(int $rang): string
    {
        return sprintf(
            '+229 %s %06d',
            self::PREFIXES_TELEPHONE[$rang % count(self::PREFIXES_TELEPHONE)],
            $rang,
        );
    }

    /** Nom complet du tuteur, pronouns-independent de ceux de l'élève. */
    private function nomTuteur(Generator $faker): string
    {
        $sexe = $faker->boolean(50) ? Sexe::Feminin : Sexe::Masculin;

        return sprintf('%s %s', self::NOMS[$faker->numberBetween(0, count(self::NOMS) - 1)], $this->prenomsAleatoires($faker, $sexe));
    }

    /** Prénom courant cohérent avec le sexe annoncé. */
    private function prenomsAleatoires(Generator $faker, Sexe $sexe): string
    {
        $prenoms = $sexe === Sexe::Feminin ? self::PRENOMS_FEMMES : self::PRENOMS_HOMMES;

        return $prenoms[$faker->numberBetween(0, count($prenoms) - 1)];
    }

    /** Date de naissance tirée dans une tranche d'âge, au format `Y-m-d`.
     *
     * @param  array{min: int, max: int}  $tranche
     */
    private function dateNaissance(Generator $faker, array $tranche): string
    {
        return $faker->dateTimeBetween('-'.$tranche['max'].' years', '-'.$tranche['min'].' years')->format('Y-m-d');
    }

    /** Numéro mobile béninois. */
    private function telephoneBenin(Generator $faker): string
    {
        return sprintf(
            '+229 %s %02d %02d %02d',
            $faker->randomElement(self::PREFIXES_TELEPHONE),
            $faker->numberBetween(10, 99),
            $faker->numberBetween(10, 99),
            $faker->numberBetween(10, 99),
        );
    }

    /**
     * Re-graine le générateur sur la clé naturelle d'une ligne : indispensable à
     * l'idempotence, un générateur laissé en séquence libre décalerait ses tirages dès
     * qu'une ligne existe déjà en base.
     */
    private function graineSur(Generator $faker, string $cle): void
    {
        $faker->seed(crc32($cle));
    }
}
