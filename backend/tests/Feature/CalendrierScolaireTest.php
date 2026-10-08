<?php

namespace Tests\Feature;

use App\Enums\PeriodeNonCoursType;
use App\Enums\Role;
use App\Models\Absence;
use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\Eleve;
use App\Models\Evaluation;
use App\Models\Inscription;
use App\Models\JourFerie;
use App\Models\Note;
use App\Models\PeriodeNonCours;
use App\Models\Trimestre;
use App\Models\User;
use App\Services\CalendrierScolaireService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\AnneeScolaireSeeder;
use Database\Seeders\DemoScolariteSeeder;
use Database\Seeders\JourFerieSeeder;
use Database\Seeders\PeriodeNonCoursSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Prouve les décisions produit du calendrier officiel 2025-2026
 * (arrêté interministériel n°010) :
 *  - le samedi n'est jamais un jour de cours, mais reste rattrapable ;
 *  - les jours fériés sont chômés sans exception ;
 *  - le congé de détente réduit le volume du T2 sans déplacer ses bornes.
 */
class CalendrierScolaireTest extends TestCase
{
    use RefreshDatabase;

    private CalendrierScolaireService $calendrier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([AnneeScolaireSeeder::class, JourFerieSeeder::class, PeriodeNonCoursSeeder::class]);
        $this->calendrier = app(CalendrierScolaireService::class);
    }

    public function test_le_mardi_de_rentree_est_un_jour_de_cours(): void
    {
        $this->assertTrue($this->calendrier->estJourOuvre('2025-09-16'));
        $this->assertTrue($this->calendrier->estJourCours('2025-09-16'));
        $this->assertNull($this->calendrier->motifRefus('2025-09-16'));
        $this->assertFalse($this->calendrier->estAutoriseRattrapage('2025-09-16'));
    }

    public function test_le_samedi_nest_jamais_un_jour_de_cours_mais_est_rattrapable(): void
    {
        // 13/09/2025 = samedi
        $this->assertFalse($this->calendrier->estJourOuvre('2025-09-13'));
        $this->assertFalse($this->calendrier->estJourCours('2025-09-13'));
        $this->assertTrue($this->calendrier->estAutoriseRattrapage('2025-09-13'));
        $this->assertStringContainsString('Samedi', (string) $this->calendrier->motifRefus('2025-09-13'));
    }

    public function test_le_samedi_ne_devient_jour_de_cours_que_si_la_configuration_autorise_le_rattrapage(): void
    {
        config(['calendrier.samedi_rattrapage_autorise' => false]);

        $this->assertFalse($this->calendrier->estAutoriseRattrapage('2025-09-13'));
        $this->assertFalse($this->calendrier->estJourOuvre('2025-09-13'));
    }

    public function test_le_dimanche_nest_ni_jour_de_cours_ni_rattrapable(): void
    {
        // 14/09/2025 = dimanche
        $this->assertFalse($this->calendrier->estJourOuvre('2025-09-14'));
        $this->assertFalse($this->calendrier->estJourCours('2025-09-14'));
        $this->assertFalse($this->calendrier->estAutoriseRattrapage('2025-09-14'));
        $this->assertSame('Week-end', $this->calendrier->motifRefus('2025-09-14'));
    }

    /**
     * Les cinq fêtes de l'année scolaire sont chômées, y compris les DEUX jours
     * distincts des cultes et traditions (08 ET 09/01/2026).
     */
    public function test_toutes_les_fetes_de_lannee_sont_chomees(): void
    {
        $fetes = [
            '2026-01-08' => 'Fêtes des cultes et traditions du Bénin',
            '2026-01-09' => 'Fêtes des cultes et traditions du Bénin',
            '2026-05-01' => 'Fête du Travail',
            '2026-05-14' => 'Fête de l\'Ascension',
            '2026-05-25' => 'Lundi de Pentecôte',
        ];

        foreach ($fetes as $date => $libelle) {
            $this->assertFalse($this->calendrier->estJourOuvre($date), "{$date} ne doit pas être un jour de cours");
            $this->assertFalse($this->calendrier->estJourCours($date), "{$date} ne doit pas porter de note");
            $this->assertFalse($this->calendrier->estAutoriseRattrapage($date), "{$date} est chômé, pas rattrapable");

            $motif = (string) $this->calendrier->motifRefus($date);
            $this->assertStringStartsWith('Férié chômé', $motif);
            $this->assertStringContainsString($libelle, $motif);
        }

        // Deux jours distincts, pas un jour de report
        $this->assertNotSame(
            $this->calendrier->feteDe('2026-01-08')?->getKey(),
            $this->calendrier->feteDe('2026-01-09')?->getKey(),
        );

        // Le surlendemain, le cours reprend normalement
        $this->assertTrue($this->calendrier->estJourOuvre('2026-01-12'));
    }

    public function test_le_conge_de_detente_ferme_le_conge_sans_deplacer_les_bornes_du_trimestre(): void
    {
        $trimestre2 = Trimestre::query()->where('numero', 2)->firstOrFail();

        $this->assertSame('2026-01-05', $trimestre2->date_debut?->toDateString());
        $this->assertSame('2026-04-01', $trimestre2->date_fin?->toDateString());

        foreach (['2026-02-23', '2026-02-24', '2026-02-25', '2026-02-26', '2026-02-27', '2026-03-01'] as $date) {
            $this->assertFalse($this->calendrier->estJourOuvre($date), "{$date} est en congé de détente");
            $this->assertTrue($this->calendrier->estAutoriseRattrapage($date), "{$date} reste rattrapable");
        }

        // Arrêté n°010 : « du 20/02/2026, après les cours de l'après-midi ».
        // Le 20/02 (vendredi) est donc un jour de cours, le congé ne commence que le 21.
        $this->assertTrue($this->calendrier->estJourOuvre('2026-02-20'));
        $this->assertTrue($this->calendrier->estJourCours('2026-02-20'));
        $this->assertFalse($this->calendrier->estJourOuvre('2026-02-21'));

        // Le congé est rattaché au T2 : c'est le décompte qui change, pas les bornes.
        $periode = $this->calendrier->periodeDe('2026-02-23');
        $this->assertNotNull($periode);
        $this->assertSame(PeriodeNonCoursType::CongeDetente, $periode->type);
        $this->assertSame($trimestre2->getKey(), $periode->trimestre_id);
        $this->assertFalse($periode->jours_ouvres_inclus);

        // Le lundi 02/03/2026, les cours reprennent
        $this->assertTrue($this->calendrier->estJourOuvre('2026-03-02'));
    }

    /**
     * Le dernier jour de chaque trimestre reste un jour de cours À PART ENTIÈRE.
     *
     * L'arrêté libelle les congés « du <date>, après les cours de l'après-midi » :
     * le jour cité est donc travaillé le matin et n'est pas retiré du volume. Une
     * période non-cours commencée le même jour volait une journée entière aux
     * trimestres.
     *
     * @return list<array{string, string, string, string}>
     */
    public static function dernierJourDeTrimestreProvider(): array
    {
        return [
            ['1er trimestre', '2025-12-19', '2025-12-20', '2026-01-04'],
            ['congé de détente', '2026-02-20', '2026-02-21', '2026-03-01'],
            ['2e trimestre', '2026-04-01', '2026-04-02', '2026-04-15'],
            ['3e trimestre', '2026-06-26', '2026-06-27', '2026-09-13'],
        ];
    }

    #[DataProvider('dernierJourDeTrimestreProvider')]
    public function test_le_dernier_jour_de_travail_reste_un_jour_de_cours(string $libelle, string $jourTravaille, string $debutConge, string $finConge): void
    {
        $this->assertTrue(
            $this->calendrier->estJourCours($jourTravaille),
            "Le {$jourTravaille} ({$libelle}) doit rester un jour de cours",
        );
        $this->assertNull($this->calendrier->motifRefus($jourTravaille));

        // Le lendemain, le congé s'ouvre et mange bien la journée.
        $this->assertFalse($this->calendrier->estJourOuvre($debutConge));
        $this->assertNotNull($this->calendrier->periodeDe($debutConge));

        $periode = $this->calendrier->periodeDe($jourTravaille);
        $this->assertNull($periode, "Le {$jourTravaille} ne doit plus appartenir à une période non-cours");

        $conge = PeriodeNonCours::query()
            ->whereDate('date_debut', $debutConge)
            ->whereDate('date_fin', $finConge)
            ->firstOrFail();
        $this->assertFalse($conge->jours_ouvres_inclus);
    }

    public function test_les_motifs_de_refus_sont_explicites_et_lisibles(): void
    {
        $this->assertNull($this->calendrier->motifRefus('2025-09-16'));
        $this->assertSame('Férié chômé : Fête du Travail', $this->calendrier->motifRefus('2026-05-01'));
        $this->assertSame('Week-end', $this->calendrier->motifRefus('2025-09-14'));
        $this->assertSame(
            CalendrierScolaireService::MOTIF_SAMEDI,
            $this->calendrier->motifRefus('2025-09-13'),
        );
        $this->assertStringContainsString('Congé de détente', (string) $this->calendrier->motifRefus('2026-02-23'));
        $this->assertStringContainsString('Pré-rentrée', (string) $this->calendrier->motifRefus('2025-09-10'));
        $this->assertStringContainsString('Grandes vacances', (string) $this->calendrier->motifRefus('2026-07-15'));
    }

    /**
     * Volumes de travail RÉELS, calculés jour par jour depuis les règles.
     *
     * Méthode : jours ouvrés (lundi → vendredi) de la plage, moins les fériés
     * chômés, moins les jours ouvrés des périodes non-cours. Le samedi n'entre
     * jamais dans un volume (cf. arrêté n°010 : c'est du rattrapage facultatif).
     *
     *   T1  15/09 → 19/12/2025 : 96 jours = 13 semaines pleines (65) + 5 jours
     *       (lun→ven) = 70 jours ouvrés. Aucun férié, aucun congé sur la plage.
     *       70 = les « 14 semaines » annoncées par l'arrêté. ✔
     *
     *   T2  05/01 → 01/04/2026 : 87 jours = 12 semaines pleines (60) + 3 jours
     *       (lun 30/03, mar 31/03, mer 01/04) = 63 jours ouvrés
     *       − 2 fériés (jeu 08/01 et ven 09/01, les deux cultes)
     *       − 5 jours ouvrés de congé de détente (lun 23 → ven 27/02 ; les 21 et
     *         22/02 tombent un samedi et un dimanche, le 28/02 un samedi, le
     *         01/03 un dimanche) = 56.
     *       ⚠ L'arrêté annonce « 11 semaines et 3 jours » (58) pour ce trimestre,
     *       mais ses propres bornes (05/01 → 01/04) couvrent 12 semaines et 3 jours
     *       de jours ouvrés. On fait foi des bornes : 56, pas 58.
     *
     *   T3  16/04 → 26/06/2026 : 72 jours = 10 semaines pleines (50) + 2 jours
     *       (jeu 25/06, ven 26/06) = 52 jours ouvrés
     *       − 3 fériés (ven 01/05 Fête du Travail, jeu 14/05 Ascension,
     *         lun 25/05 Lundi de Pentecôte) = 49.
     *       52 = les « 10 semaines et 2 jours » annoncées par l'arrêté. ✔
     */
    public function test_volume_de_travail_reel_de_chaque_trimestre(): void
    {
        $this->assertSame(70, $this->calendrier->joursTravailEntre('2025-09-15', '2025-12-19'));
        $this->assertSame(56, $this->calendrier->joursTravailEntre('2026-01-05', '2026-04-01'));
        $this->assertSame(49, $this->calendrier->joursTravailEntre('2026-04-16', '2026-06-26'));

        $total = $this->calendrier->joursTravailEntre('2025-09-15', '2026-06-26');
        $this->assertSame(175, $total);
    }

    /**
     * Découpage vérifiable de chaque volume : jours de la plage = jours ouvrés
     * + fériés chômés tombés dans la plage + jours ouvrés des périodes non-cours.
     * Verrouille l'explication ci-dessus chiffre par chiffre.
     */
    public function test_decomposition_de_chaque_volume_de_trimestre(): void
    {
        // [début, fin, jours de la plage, fériés chômés, jours ouvrés en congé]
        $attendus = [
            ['2025-09-15', '2025-12-19', 96, 0, 0, 70],
            ['2026-01-05', '2026-04-01', 87, 2, 5, 56],
            ['2026-04-16', '2026-06-26', 72, 3, 0, 49],
        ];

        foreach ($attendus as [$debut, $fin, $jours, $feries, $enConge, $volume]) {
            $feriesReels = 0;
            $enCongeReels = 0;
            $jour = CarbonImmutable::parse($debut);
            $dernier = CarbonImmutable::parse($fin);
            $joursDeLaPlage = 0;

            while ($jour->lessThanOrEqualTo($dernier)) {
                $joursDeLaPlage++;
                $motif = $this->calendrier->motifRefus($jour);

                if ($motif !== null && str_starts_with($motif, CalendrierScolaireService::MOTIF_FERIE)) {
                    $feriesReels++;
                } elseif ($motif !== null && $jour->dayOfWeekIso < Carbon::SATURDAY) {
                    $enCongeReels++;
                }

                $jour = $jour->addDay();
            }

            $this->assertSame($jours, $joursDeLaPlage, "Durée de la plage {$debut} → {$fin}");
            $this->assertSame($feries, $feriesReels, "Fériés chômés dans {$debut} → {$fin}");
            $this->assertSame($enConge, $enCongeReels, "Jours ouvrés en congé dans {$debut} → {$fin}");
            $this->assertSame($volume, $this->calendrier->joursTravailEntre($debut, $fin));
        }
    }

    public function test_le_conge_de_detente_retre_du_volume_du_second_trimestre(): void
    {
        $avecConge = $this->calendrier->joursTravailEntre('2026-01-05', '2026-04-01');

        PeriodeNonCours::query()->contenant('2026-02-23')->delete();
        $this->calendrier->oublierCache(2026);

        $sansConge = $this->calendrier->joursTravailEntre('2026-01-05', '2026-04-01');

        // 63 jours ouvrés − 2 fériés = 61 ; le congé de détente en retire 5
        // (lundi 23 → vendredi 27/02/2026).
        $this->assertSame(61, $sansConge);
        $this->assertSame(5, $sansConge - $avecConge);
    }

    public function test_le_decompte_peut_etre_restreint_aux_bornes_du_trimestre(): void
    {
        $trimestre1 = Trimestre::query()->where('numero', 1)->firstOrFail();

        // Une plage plus large que le T1 ne peut pas dépasser son volume.
        $this->assertSame(
            $this->calendrier->joursTravailEntre('2025-09-15', '2025-12-19'),
            $this->calendrier->joursTravailEntre('2025-09-15', '2026-01-15', $trimestre1->getKey()),
        );
    }

    public function test_le_cache_du_calendrier_ne_stocke_que_des_tableaux_simples(): void
    {
        $this->calendrier->estJourOuvre('2025-09-16');
        $this->calendrier->estJourOuvre('2026-05-01');

        $feries = Cache::get('calendrier.scolaire:jours-feries:2026');
        $this->assertIsArray($feries);
        $this->assertArrayHasKey('2026-05-01', $feries);
        $this->assertSame('Fête du Travail', $feries['2026-05-01']['libelle']);

        $periodes = Cache::get('calendrier.scolaire:periodes-non-cours:2026');
        $this->assertIsArray($periodes);
        $this->assertContainsOnly('array', $periodes);

        // Le magasin « database » sérialise ses valeurs : le cache doit survivre à un
        // aller-retour sérialisation, sans aucun modèle Eloquent ni Collection.
        $this->assertIsArray(unserialize(serialize($periodes)));
        $this->assertIsArray(unserialize(serialize($feries)));
    }

    public function test_trimestre_et_prochain_jour_ouvre(): void
    {
        $this->assertSame(1, $this->calendrier->trimestreDe('2025-10-07')?->numero);
        $this->assertSame(2, $this->calendrier->trimestreDe('2026-02-23')?->numero);
        $this->assertSame(3, $this->calendrier->trimestreDe('2026-05-20')?->numero);
        $this->assertNull($this->calendrier->trimestreDe('2026-07-15'));

        // Depuis un samedi de rattrapage, le report tombe sur le lundi suivant
        $this->assertSame('2025-09-15', $this->calendrier->prochainJourOuvre('2025-09-13')->toDateString());
        // Depuis la fête du Travail (vendredi), le report tombe sur le lundi
        $this->assertSame('2026-05-04', $this->calendrier->prochainJourOuvre('2026-05-01')->toDateString());
        // Depuis un jour de cours, le jour même reste valide
        $this->assertSame('2025-09-16', $this->calendrier->prochainJourOuvre('2025-09-16')->toDateString());
        $this->assertSame('2025-09-17', $this->calendrier->prochainJourOuvre('2025-09-16', false)->toDateString());
    }

    public function test_les_dates_en_base_sont_celles_de_larrete_officiel(): void
    {
        $annee = AnneeScolaire::query()->where('libelle', '2025-2026')->firstOrFail();

        $this->assertTrue($annee->active);
        $this->assertSame('2025-09-15', $annee->date_debut?->toDateString());
        $this->assertSame('2026-09-13', $annee->date_fin?->toDateString());

        $bornes = Trimestre::query()
            ->orderBy('numero')
            ->get()
            ->mapWithKeys(fn (Trimestre $t): array => [
                $t->numero => [$t->date_debut?->toDateString(), $t->date_fin?->toDateString(), $t->actif],
            ])
            ->all();

        $this->assertSame([
            1 => ['2025-09-15', '2025-12-19', true],
            2 => ['2026-01-05', '2026-04-01', false],
            3 => ['2026-04-16', '2026-06-26', false],
        ], $bornes);

        $this->assertSame(5, JourFerie::query()->count());
        $this->assertSame(5, PeriodeNonCours::query()->count());
    }

    public function test_le_seeder_du_calendrier_est_idempotent(): void
    {
        $this->seed([AnneeScolaireSeeder::class, JourFerieSeeder::class, PeriodeNonCoursSeeder::class]);

        $this->assertSame(1, AnneeScolaire::query()->where('libelle', '2025-2026')->count());
        $this->assertSame(3, Trimestre::query()->count());
        $this->assertSame(1, Trimestre::query()->where('actif', true)->count());
        $this->assertSame(5, JourFerie::query()->count());
        $this->assertSame(5, PeriodeNonCours::query()->count());
    }

    public function test_le_seeder_garantit_un_seul_trimestre_et_une_seule_annee_actifs(): void
    {
        // Pré-état dégradé laissé par un ancien jeu de données
        AnneeScolaire::query()->where('libelle', '2025-2026')->update(['active' => false]);
        Trimestre::query()->update(['actif' => true]);

        $this->seed(AnneeScolaireSeeder::class);

        $this->assertSame(1, AnneeScolaire::query()->where('active', true)->count());
        $this->assertSame(1, Trimestre::query()->where('actif', true)->count());
        $this->assertSame(1, Trimestre::query()->where('actif', true)->value('numero'));
    }

    public function test_le_seeder_de_demo_ne_detruit_rien_et_ne_laisse_qu_un_seul_actif(): void
    {
        $anneesAvant = AnneeScolaire::query()->count();
        $trimestresAvant = Trimestre::query()->count();

        $this->seed(DemoScolariteSeeder::class);

        // Le seeder de demo consomme l'année active : il n'en crée aucune.
        $this->assertSame($anneesAvant, AnneeScolaire::query()->count());
        $this->assertSame($trimestresAvant, Trimestre::query()->count());
        $this->assertSame(0, AnneeScolaire::query()->where('libelle', '2026-2027')->count());

        // Le calendrier officiel n'est ni tronqué ni écrasé
        $this->assertSame(5, JourFerie::query()->count());
        $this->assertSame(5, PeriodeNonCours::query()->count());

        // Une seule année active, un seul trimestre actif : les requêtes
        // Trimestre::where('actif', true)->first() restent déterministes.
        $this->assertSame(1, AnneeScolaire::query()->where('active', true)->count());
        $this->assertSame('2025-2026', AnneeScolaire::query()->where('active', true)->value('libelle'));
        $this->assertSame(1, Trimestre::query()->where('actif', true)->count());
        $this->assertSame(1, Trimestre::query()->where('actif', true)->value('numero'));

        // Les élèves sont produits sur l'année active uniquement
        $anneeActive = (int) AnneeScolaire::query()->where('active', true)->value('id');

        $this->assertGreaterThan(0, Eleve::query()->count());
        $this->assertSame(0, Inscription::query()->where('annee_scolaire_id', '!=', $anneeActive)->count());

        // Relancé : aucune duplication, sur aucune table alimentée par le seeder
        $eleves = Eleve::query()->count();
        $classes = Classe::query()->count();
        $inscriptions = Inscription::query()->count();
        $evaluations = Evaluation::query()->count();
        $notes = Note::query()->count();
        $absences = Absence::query()->count();

        $this->seed(DemoScolariteSeeder::class);

        $this->assertSame($eleves, Eleve::query()->count());
        $this->assertSame($classes, Classe::query()->count());
        $this->assertSame($inscriptions, Inscription::query()->count());
        $this->assertSame($evaluations, Evaluation::query()->count());
        $this->assertSame($notes, Note::query()->count());
        $this->assertSame($absences, Absence::query()->count());
        $this->assertSame($anneesAvant, AnneeScolaire::query()->count());
        $this->assertSame($trimestresAvant, Trimestre::query()->count());
        $this->assertSame(1, Trimestre::query()->where('actif', true)->count());
    }

    public function test_le_seeder_de_demo_positionne_tout_sur_des_jours_de_cours_officiels(): void
    {
        $this->seed(DemoScolariteSeeder::class);

        $datesEvaluations = Evaluation::query()->pluck('date_evaluation')->map(fn ($date): string => Carbon::parse($date)->format('Y-m-d'));
        $datesAbsences = Absence::query()->pluck('date_absence')->map(fn ($date): string => Carbon::parse($date)->format('Y-m-d'));

        $this->assertGreaterThan(0, $datesEvaluations->count());
        $this->assertGreaterThan(0, $datesAbsences->count());

        // Aucun samedi, aucun férié chômé, aucun jour de congé : tout est bien un jour de cours.
        foreach ($datesEvaluations->merge($datesAbsences)->unique() as $date) {
            $this->assertTrue(
                $this->calendrier->estJourCours($date),
                sprintf('La date %s n\'est pas un jour de cours officiel (%s).', $date, $this->calendrier->motifRefus($date)),
            );
        }
    }

    public function test_lendpoint_expose_la_structure_du_calendrier_actif(): void
    {
        $admin = User::factory()->create(['role' => Role::Directeur->value]);
        Auth::forgetGuards();

        $reponse = $this->actingAs($admin)
            ->getJson('/api/v1/calendrier-scolaire?date=2025-09-16')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'annee' => ['id', 'libelle', 'debut', 'fin', 'actif'],
                    'regles' => [
                        'jours_ouvres',
                        'samedi_rattrapage_autorise',
                        'autoriser_notes_jours_non_ouvres',
                        'autoriser_absences_jours_non_ouvres',
                    ],
                    'trimestres' => [['id', 'numero', 'libelle', 'actif', 'debut', 'fin']],
                    'jours_feries' => [['id', 'date', 'libelle', 'categorie', 'categorie_libelle', 'chome']],
                    'periodes_non_cours' => [['id', 'libelle', 'type', 'type_libelle', 'debut', 'fin', 'jours_ouvres_inclus']],
                    'jour' => ['date', 'jour_ouvre', 'jour_cours', 'samedi', 'autorise_rattrapage', 'motif_refus', 'trimestre'],
                    'prochain_jour_ouvre',
                ],
            ]);

        $donnees = $reponse->json('data');

        $this->assertSame('2025-2026', $donnees['annee']['libelle']);
        $this->assertTrue($donnees['annee']['actif']);
        $this->assertSame('2026-09-13', $donnees['annee']['fin']);
        $this->assertCount(3, $donnees['trimestres']);
        $this->assertCount(5, $donnees['jours_feries']);
        $this->assertCount(5, $donnees['periodes_non_cours']);

        // Le samedi n'est pas déclaré jour ouvré, mais le rattrapage est autorisé
        $this->assertSame([1, 2, 3, 4, 5], $donnees['regles']['jours_ouvres']);
        $this->assertTrue($donnees['regles']['samedi_rattrapage_autorise']);
        $this->assertFalse($donnees['regles']['autoriser_notes_jours_non_ouvres']);
        $this->assertFalse($donnees['regles']['autoriser_absences_jours_non_ouvres']);

        // Jour demandé = mardi de rentrée
        $this->assertSame('2025-09-16', $donnees['jour']['date']);
        $this->assertTrue($donnees['jour']['jour_ouvre']);
        $this->assertNull($donnees['jour']['motif_refus']);
        $this->assertSame(1, $donnees['jour']['trimestre']);
        $this->assertSame('2025-09-16', $donnees['prochain_jour_ouvre']);
    }

    public function test_lendpoint_refuse_les_roles_hors_direction(): void
    {
        $enseignant = User::factory()->create(['role' => Role::Enseignant->value]);
        Auth::forgetGuards();

        $this->actingAs($enseignant)->getJson('/api/v1/calendrier-scolaire')->assertForbidden();
    }

    public function test_lendpoint_jour_expose_le_motif_et_le_report_propose(): void
    {
        $admin = User::factory()->create(['role' => Role::Directeur->value]);
        Auth::forgetGuards();

        $reponse = $this->actingAs($admin)
            ->getJson('/api/v1/calendrier-scolaire/jour?date=2026-05-01')
            ->assertOk();

        $this->assertFalse($reponse->json('data.jour_ouvre'));
        $this->assertFalse($reponse->json('data.jour_cours'));
        $this->assertFalse($reponse->json('data.autorise_rattrapage'));
        $this->assertSame('Férié chômé : Fête du Travail', $reponse->json('data.motif_refus'));
        $this->assertSame(3, $reponse->json('data.trimestre'));
        $this->assertSame('Fête du Travail', $reponse->json('data.fete.libelle'));
        $this->assertSame('2026-05-04', $reponse->json('data.prochain_jour_ouvre'));
    }

    public function test_lendpoint_jour_signale_un_samedi_comme_rattrapable(): void
    {
        $admin = User::factory()->create(['role' => Role::Censeur->value]);
        Auth::forgetGuards();

        $reponse = $this->actingAs($admin)
            ->getJson('/api/v1/calendrier-scolaire/jour?date=2025-09-13')
            ->assertOk();

        $this->assertTrue($reponse->json('data.samedi'));
        $this->assertFalse($reponse->json('data.jour_cours'));
        $this->assertTrue($reponse->json('data.autorise_rattrapage'));
        $this->assertSame(CalendrierScolaireService::MOTIF_SAMEDI, $reponse->json('data.motif_refus'));
        $this->assertNull($reponse->json('data.fete'));
    }
}
