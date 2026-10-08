<?php

namespace Tests\Feature;

use App\Enums\JourFerieCategorie;
use App\Enums\PeriodeNonCoursType;
use App\Enums\Role;
use App\Models\AnneeScolaire;
use App\Models\Evaluation;
use App\Models\JourFerie;
use App\Models\PeriodeNonCours;
use App\Models\Trimestre;
use App\Models\User;
use App\Services\CalendrierScolaireService;
use Database\Seeders\AnneeScolaireSeeder;
use Database\Seeders\JourFerieSeeder;
use Database\Seeders\PeriodeNonCoursSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/**
 * CRUD du calendrier scolaire, réservé à la direction (super_admin, directeur,
 * censeur) : jours fériés, périodes non-cours et trimestres.
 */
class CalendrierAdministrationTest extends TestCase
{
    use RefreshDatabase;

    /** Mardi du premier trimestre officiel : jour de cours garanti. */
    private const JOUR_DE_COURS = '2025-10-07';

    private AnneeScolaire $annee;

    private User $direction;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([AnneeScolaireSeeder::class, JourFerieSeeder::class, PeriodeNonCoursSeeder::class]);
        $this->annee = AnneeScolaire::query()->where('libelle', '2025-2026')->firstOrFail();
        $this->direction = User::factory()->create(['role' => Role::Directeur->value]);
        Auth::forgetGuards();
    }

    public function test_la_direction_cree_un_jour_ferie(): void
    {
        $reponse = $this->actingAs($this->direction)
            ->postJson('/api/v1/calendrier-scolaire/jours-feries', [
                'date' => '2025-11-14',
                'libelle' => 'Journée de la femme',
                'categorie' => JourFerieCategorie::FeteCivique->value,
                'chome' => true,
                'annee_scolaire_id' => $this->annee->getKey(),
            ])
            ->assertCreated();

        $this->assertDatabaseHas('jours_feries', [
            'date' => '2025-11-14',
            'libelle' => 'Journée de la femme',
            'annee_scolaire_id' => $this->annee->getKey(),
        ]);

        $this->assertSame(JourFerieCategorie::FeteCivique->value, $reponse->json('data.categorie'));
    }

    public function test_un_jour_ferie_ne_peut_pas_etre_cree_deux_fois(): void
    {
        $existant = JourFerie::query()->firstOrFail();

        $this->actingAs($this->direction)
            ->postJson('/api/v1/calendrier-scolaire/jours-feries', [
                'date' => $existant->date->toDateString(),
                'libelle' => 'Doublon',
                'categorie' => JourFerieCategorie::FeteReligieuse->value,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('date');
    }

    public function test_la_categorie_du_jour_ferie_est_validee(): void
    {
        $this->actingAs($this->direction)
            ->postJson('/api/v1/calendrier-scolaire/jours-feries', [
                'date' => '2025-11-15',
                'libelle' => 'Catégorie inconnue',
                'categorie' => 'inconnue',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('categorie');
    }

    public function test_la_direction_modifie_et_supprime_un_jour_ferie(): void
    {
        $jourFerie = JourFerie::factory()->create(['date' => '2025-11-14']);

        $this->actingAs($this->direction)
            ->putJson("/api/v1/calendrier-scolaire/jours-feries/{$jourFerie->getKey()}", [
                'date' => '2025-11-14',
                'libelle' => 'Libellé corrigé',
                'categorie' => JourFerieCategorie::FeteCivique->value,
            ])
            ->assertOk()
            ->assertJsonPath('data.libelle', 'Libellé corrigé');

        $this->actingAs($this->direction)
            ->deleteJson("/api/v1/calendrier-scolaire/jours-feries/{$jourFerie->getKey()}")
            ->assertNoContent();

        $this->assertDatabaseMissing('jours_feries', ['id' => $jourFerie->getKey()]);
    }

    public function test_la_creation_dun_jour_ferie_invalide_le_cache_du_calendrier(): void
    {
        $calendrier = app(CalendrierScolaireService::class);
        $this->assertTrue($calendrier->estJourCours(self::JOUR_DE_COURS));

        $this->actingAs($this->direction)
            ->postJson('/api/v1/calendrier-scolaire/jours-feries', [
                'date' => self::JOUR_DE_COURS,
                'libelle' => 'Journée chômée exceptionnelle',
                'categorie' => JourFerieCategorie::FeteCivique->value,
                'chome' => true,
            ])
            ->assertCreated();

        $this->assertFalse($calendrier->estJourCours(self::JOUR_DE_COURS));
    }

    public function test_la_direction_cree_une_periode_non_cours(): void
    {
        $this->actingAs($this->direction)
            ->postJson('/api/v1/calendrier-scolaire/periodes-non-cours', [
                'libelle' => 'Journée pédagogique',
                'type' => PeriodeNonCoursType::CongeDetente->value,
                'date_debut' => '2025-11-17',
                'date_fin' => '2025-11-18',
                'annee_scolaire_id' => $this->annee->getKey(),
                'jours_ouvres_inclus' => false,
            ])
            ->assertCreated();

        $this->assertDatabaseHas('periodes_non_cours', [
            'libelle' => 'Journée pédagogique',
            'date_debut' => '2025-11-17',
            'annee_scolaire_id' => $this->annee->getKey(),
        ]);
    }

    public function test_une_periode_non_cours_refuse_une_date_de_fin_anterieure(): void
    {
        $this->actingAs($this->direction)
            ->postJson('/api/v1/calendrier-scolaire/periodes-non-cours', [
                'libelle' => 'Bornes incohérentes',
                'type' => PeriodeNonCoursType::CongeDetente->value,
                'date_debut' => '2025-11-18',
                'date_fin' => '2025-11-17',
                'annee_scolaire_id' => $this->annee->getKey(),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('date_fin');
    }

    public function test_la_creation_dune_periode_non_cours_invalide_le_cache_du_calendrier(): void
    {
        $calendrier = app(CalendrierScolaireService::class);
        $this->assertTrue($calendrier->estJourCours(self::JOUR_DE_COURS));

        $this->actingAs($this->direction)
            ->postJson('/api/v1/calendrier-scolaire/periodes-non-cours', [
                'libelle' => 'Fermeture exceptionnelle',
                'type' => PeriodeNonCoursType::CongeDetente->value,
                'date_debut' => self::JOUR_DE_COURS,
                'date_fin' => self::JOUR_DE_COURS,
                'annee_scolaire_id' => $this->annee->getKey(),
            ])
            ->assertCreated();

        $this->assertFalse($calendrier->estJourCours(self::JOUR_DE_COURS));
    }

    public function test_la_direction_modifie_et_supprime_une_periode_non_cours(): void
    {
        $periode = PeriodeNonCours::factory()->create([
            'annee_scolaire_id' => $this->annee->getKey(),
            'date_debut' => '2025-11-17',
            'date_fin' => '2025-11-18',
        ]);

        $this->actingAs($this->direction)
            ->putJson("/api/v1/calendrier-scolaire/periodes-non-cours/{$periode->getKey()}", [
                'libelle' => 'Libellé corrigé',
                'type' => $periode->type->value,
                'date_debut' => '2025-11-17',
                'date_fin' => '2025-11-19',
                'annee_scolaire_id' => $this->annee->getKey(),
            ])
            ->assertOk()
            ->assertJsonPath('data.fin', '2025-11-19');

        $this->actingAs($this->direction)
            ->deleteJson("/api/v1/calendrier-scolaire/periodes-non-cours/{$periode->getKey()}")
            ->assertNoContent();

        $this->assertDatabaseMissing('periodes_non_cours', ['id' => $periode->getKey()]);
    }

    public function test_activer_un_trimestre_desactive_les_autres_de_la_meme_annee(): void
    {
        $premier = $this->trimestre(1);
        $deuxieme = $this->trimestre(2);

        $this->actingAs($this->direction)
            ->putJson("/api/v1/trimestres/{$deuxieme->getKey()}", [
                'annee_scolaire_id' => $this->annee->getKey(),
                'numero' => 2,
                'date_debut' => $deuxieme->date_debut->toDateString(),
                'date_fin' => $deuxieme->date_fin->toDateString(),
                'actif' => true,
            ])
            ->assertOk();

        $this->assertTrue($deuxieme->fresh()->actif);
        $this->assertFalse($premier->fresh()->actif);
    }

    public function test_la_direction_cree_et_supprime_un_trimestre(): void
    {
        $annee = AnneeScolaire::factory()->create(['libelle' => '2026-2027']);

        $reponse = $this->actingAs($this->direction)
            ->postJson('/api/v1/trimestres', [
                'annee_scolaire_id' => $annee->getKey(),
                'numero' => 1,
                'date_debut' => '2026-09-15',
                'date_fin' => '2026-12-18',
                'actif' => true,
            ])
            ->assertCreated();

        $id = $reponse->json('data.id');

        $this->actingAs($this->direction)
            ->deleteJson("/api/v1/trimestres/{$id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('trimestres', ['id' => $id]);
    }

    public function test_un_trimestre_portant_des_evaluations_ne_peut_pas_etre_supprime(): void
    {
        $trimestre = $this->trimestre(1);

        Evaluation::factory()->create(['trimestre_id' => $trimestre->getKey()]);

        $this->actingAs($this->direction)
            ->deleteJson("/api/v1/trimestres/{$trimestre->getKey()}")
            ->assertStatus(422)
            ->assertJsonPath(
                'message',
                'Impossible de supprimer ce trimestre : des évaluations, conduites ou bulletins y sont rattachés.',
            );

        $this->assertDatabaseHas('trimestres', ['id' => $trimestre->getKey()]);
    }

    public function test_les_ecritures_du_calendrier_sont_refusees_hors_direction(): void
    {
        $enseignant = User::factory()->create(['role' => Role::Enseignant->value]);
        Auth::forgetGuards();

        $this->actingAs($enseignant)
            ->postJson('/api/v1/calendrier-scolaire/jours-feries', [
                'date' => '2025-11-14',
                'libelle' => 'Interdit',
                'categorie' => JourFerieCategorie::FeteCivique->value,
            ])
            ->assertForbidden();

        $this->actingAs($enseignant)
            ->postJson('/api/v1/trimestres', [
                'annee_scolaire_id' => $this->annee->getKey(),
                'numero' => 1,
                'date_debut' => '2025-09-15',
                'date_fin' => '2025-12-19',
            ])
            ->assertForbidden();
    }

    public function test_lindex_expose_les_options_des_enums(): void
    {
        $this->actingAs($this->direction)
            ->getJson('/api/v1/calendrier-scolaire')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'options' => [
                        'categories_jour_ferie' => [['value', 'label']],
                        'types_periode' => [['value', 'label']],
                    ],
                ],
            ]);
    }

    private function trimestre(int $numero): Trimestre
    {
        return Trimestre::query()
            ->where('annee_scolaire_id', $this->annee->getKey())
            ->where('numero', $numero)
            ->firstOrFail();
    }
}
