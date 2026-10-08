<?php

namespace Tests\Feature;

use App\Models\Classe;
use App\Models\ClasseMatiere;
use App\Models\EmploiDuTemps;
use App\Models\Enseignant;
use App\Models\Matiere;
use App\Models\User;
use Database\Seeders\AnneeScolaireSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GenererEmploiDuTempsCommandTest extends TestCase
{
    use RefreshDatabase;

    private Enseignant $profA;

    private Enseignant $profB;

    private Classe $classeA;

    private Classe $classeB;

    private Matiere $francais;

    private Matiere $maths;

    private Matiere $eps;

    private Matiere $conduite;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(AnneeScolaireSeeder::class);

        $this->francais = Matiere::factory()->create(['code' => 'FRANCAIS', 'est_conduite' => false]);
        $this->maths = Matiere::factory()->create(['code' => 'MATHS', 'est_conduite' => false]);
        $this->eps = Matiere::factory()->create(['code' => 'EPS', 'est_conduite' => false]);
        $this->conduite = Matiere::factory()->create(['code' => 'CONDUITE', 'est_conduite' => true]);

        $this->profA = $this->prof('AKAKPO');
        $this->profB = $this->prof('ZINSOU');

        $this->classeA = $this->classe('6ème A', $this->profA);
        $this->classeB = $this->classe('5ème A', $this->profB);
    }

    private function prof(string $nom): Enseignant
    {
        return Enseignant::factory()->create([
            'user_id' => User::factory()->create(['role' => 'enseignant'])->id,
            'nom' => $nom,
        ]);
    }

    private function classe(string $nom, Enseignant $pp): Classe
    {
        return Classe::factory()->create([
            'nom' => $nom,
            'professeur_principal_id' => $pp->id,
            'edt_publie_le' => now(),
        ]);
    }

    private function cours(Classe $classe, Matiere $matiere, int $coefficient, ?Enseignant $prof = null): ClasseMatiere
    {
        return ClasseMatiere::factory()->create([
            'classe_id' => $classe->id,
            'matiere_id' => $matiere->id,
            'coefficient' => $coefficient,
            'enseignant_id' => $prof?->id,
        ]);
    }

    public function test_il_genere_autant_de_creneaux_que_de_heures_demandees(): void
    {
        $this->cours($this->classeA, $this->francais, 3, $this->profA);
        $this->cours($this->classeA, $this->maths, 2, $this->profB);
        $this->cours($this->classeA, $this->eps, 1, $this->profB);
        $this->cours($this->classeA, $this->conduite, 1);
        $this->cours($this->classeB, $this->francais, 2, $this->profB);

        $this->artisan('edt:generer')->assertSuccessful();

        // 3 + 2 + 1 + 1 (classe A) + 2 (classe B) = 9 heures
        $this->assertSame(9, EmploiDuTemps::query()->count());
    }

    public function test_il_genere_uniquement_des_creneaux_hebdomadaires_non_publies(): void
    {
        $this->cours($this->classeA, $this->francais, 2, $this->profA);

        $this->artisan('edt:generer')->assertSuccessful();

        $this->assertSame(0, EmploiDuTemps::query()->whereNotNull('date')->count());
        $this->assertNull($this->classeA->fresh()->edt_publie_le);
    }

    public function test_aucun_eleve_n_a_deux_cours_en_meme_temps_ni_chaque_classe(): void
    {
        $this->cours($this->classeA, $this->francais, 4, $this->profA);
        $this->cours($this->classeA, $this->maths, 4, $this->profB);
        $this->cours($this->classeB, $this->francais, 4, $this->profA);
        $this->cours($this->classeB, $this->maths, 4, $this->profB);

        $this->artisan('edt:generer')->assertSuccessful();

        foreach (EmploiDuTemps::query()->get() as $reference) {
            foreach (EmploiDuTemps::query()
                ->where('jour', $reference->jour)
                ->where('heure_debut', '<', $reference->heure_fin->format('H:i:s'))
                ->where('heure_fin', '>', $reference->heure_debut->format('H:i:s'))
                ->whereKeyNot($reference->id)
                ->get() as $autre) {
                $conflitDeClasse = $autre->classe_id === $reference->classe_id;
                $conflitDeProf = $autre->enseignant_id === $reference->enseignant_id;

                $this->assertFalse(
                    $conflitDeClasse || $conflitDeProf,
                    sprintf(
                        'Conflit le %s de %s à %s : classe %d / prof %d contre classe %d / prof %d.',
                        $reference->jour,
                        $reference->heure_debut->format('H:i'),
                        $reference->heure_fin->format('H:i'),
                        $reference->classe_id,
                        $reference->enseignant_id,
                        $autre->classe_id,
                        $autre->enseignant_id,
                    ),
                );
            }
        }
    }

    public function test_la_conduite_recoit_le_professeur_principal_de_sa_classe(): void
    {
        $this->cours($this->classeA, $this->francais, 1, $this->profA);
        $this->cours($this->classeA, $this->conduite, 1);

        $this->artisan('edt:generer')->assertSuccessful();

        $this->assertSame($this->profA->id, ClasseMatiere::query()
            ->where('matiere_id', $this->conduite->id)
            ->where('classe_id', $this->classeA->id)
            ->value('enseignant_id'));

        $this->assertSame($this->profA->id, EmploiDuTemps::query()
            ->where('matiere_id', $this->conduite->id)
            ->value('enseignant_id'));
    }

    public function test_le_gymnase_est_reserve_a_l_eps_et_la_conduite_n_a_pas_de_salle(): void
    {
        $this->cours($this->classeA, $this->eps, 1, $this->profA);
        $this->cours($this->classeA, $this->conduite, 1);

        $this->artisan('edt:generer')->assertSuccessful();

        $this->assertSame('Gymnase', EmploiDuTemps::query()
            ->where('matiere_id', $this->eps->id)
            ->value('salle'));

        $this->assertNull(EmploiDuTemps::query()
            ->where('matiere_id', $this->conduite->id)
            ->value('salle'));
    }

    public function test_les_cours_banalises_occupent_une_salle_du_parc_qui_ne_double_pas(): void
    {
        $this->cours($this->classeA, $this->francais, 4, $this->profA);
        $this->cours($this->classeB, $this->maths, 4, $this->profB);

        $this->artisan('edt:generer')->assertSuccessful();

        $creneaux = EmploiDuTemps::query()->whereNotNull('salle')->get();

        $this->assertGreaterThan(0, $creneaux->count());

        foreach ($creneaux as $creneau) {
            $this->assertMatchesRegularExpression('/^(B\d{2}|Gymnase)$/', $creneau->salle);
        }

        // Une salle ne peut pas accueillir deux classes au même moment.
        $occupation = [];

        foreach ($creneaux as $creneau) {
            $cle = $creneau->jour.' '.$creneau->heure_debut->format('H:i').' '.$creneau->salle;
            $this->assertArrayNotHasKey($cle, $occupation, "Salle déjà réservée : $cle");
            $occupation[$cle] = $creneau->classe_id;
        }
    }

    public function test_option_purge_repart_de_zero(): void
    {
        $this->cours($this->classeA, $this->francais, 2, $this->profA);

        $this->artisan('edt:generer')->assertSuccessful();
        $this->assertSame(2, EmploiDuTemps::query()->count());

        $this->artisan('edt:generer', ['--purge' => true])->assertSuccessful();

        $this->assertSame(2, EmploiDuTemps::query()->count());
        $this->assertNull($this->classeA->fresh()->edt_publie_le);
    }

    public function test_sans_heures_a_placer_la_grille_rest_vide(): void
    {
        $this->artisan('edt:generer')->assertSuccessful();

        $this->assertSame(0, EmploiDuTemps::query()->count());
    }
}
