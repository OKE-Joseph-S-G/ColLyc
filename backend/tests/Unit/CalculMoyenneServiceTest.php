<?php

namespace Tests\Unit;

use App\Enums\Cycle;
use App\Enums\Decision;
use App\Enums\Mention;
use App\Services\CalculMoyenneService;
use PHPUnit\Framework\TestCase;

class CalculMoyenneServiceTest extends TestCase
{
    private CalculMoyenneService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new CalculMoyenneService;
    }

    public function test_moyenne_matiere_applique_la_formule_officielle(): void
    {
        // Exemple du README : interros 12 et 14, devoirs 11 et 13
        // Moy. interros = 13 ; Moy. devoirs = 12
        // (13 × 1 + 12 × 2) / 3 = 12,33
        $this->assertSame(12.33, $this->service->moyenneMatiere(13.0, 12.0));
    }

    public function test_moyenne_matiere_arrondit_a_deux_decimales(): void
    {
        // (10.5 + 11.25 × 2) / 3 = 11.0
        $this->assertSame(11.0, $this->service->moyenneMatiere(10.5, 11.25));

        // (7 + 8 × 2) / 3 = 7,666... → 7,67
        $this->assertSame(7.67, $this->service->moyenneMatiere(7.0, 8.0));
    }

    public function test_moyenne_matiere_sans_devoirs_reprend_les_interrogations(): void
    {
        $this->assertSame(15.0, $this->service->moyenneMatiere(15.0, null));
    }

    public function test_moyenne_matiere_sans_interrogations_reprend_les_devoirs(): void
    {
        $this->assertSame(12.5, $this->service->moyenneMatiere(null, 12.5));
    }

    public function test_moyenne_matiere_retourne_null_si_aucune_evaluation(): void
    {
        $this->assertNull($this->service->moyenneMatiere(null, null));
    }

    public function test_moyenne_generale_correspond_a_l_exemple_du_readme(): void
    {
        // Exemple complet d'un élève de 3ème (README §Calcul MG)
        $resultat = $this->service->moyenneGenerale([
            ['moyenne' => 11.50, 'coefficient' => 3],
            ['moyenne' => 12.33, 'coefficient' => 3],
            ['moyenne' => 9.00, 'coefficient' => 3],
            ['moyenne' => 13.00, 'coefficient' => 2],
            ['moyenne' => 10.50, 'coefficient' => 2],
            ['moyenne' => 11.00, 'coefficient' => 2],
            ['moyenne' => 12.00, 'coefficient' => 2],
            ['moyenne' => 15.00, 'coefficient' => 1],
            ['moyenne' => 17.00, 'coefficient' => 1], // Conduite
        ]);

        $this->assertSame(19.0, $resultat['total_coefficients']);
        $this->assertSame(223.49, $resultat['total_pondere']);
        $this->assertSame(11.76, $resultat['moyenne_generale']);
    }

    public function test_moyenne_generale_vide_renvoie_zero(): void
    {
        $resultat = $this->service->moyenneGenerale([]);

        $this->assertSame(0.0, $resultat['total_coefficients']);
        $this->assertSame(0.0, $resultat['total_pondere']);
        $this->assertSame(0.0, $resultat['moyenne_generale']);
    }

    public function test_moyenne_generale_accepte_une_collection(): void
    {
        $resultat = $this->service->moyenneGenerale(collect([
            ['moyenne' => 14.0, 'coefficient' => 2],
            ['moyenne' => 10.0, 'coefficient' => 2],
        ]));

        $this->assertSame(4.0, $resultat['total_coefficients']);
        $this->assertSame(48.0, $resultat['total_pondere']);
        $this->assertSame(12.0, $resultat['moyenne_generale']);
    }

    public function test_mentions_selon_les_seuils_officiels(): void
    {
        $cas = [
            [20.0, Mention::TresBien],
            [16.0, Mention::TresBien],
            [15.99, Mention::Bien],
            [14.0, Mention::Bien],
            [13.99, Mention::AssezBien],
            [12.0, Mention::AssezBien],
            [11.99, Mention::Passable],
            [10.0, Mention::Passable],
            [9.99, null],
            [0.0, null],
        ];

        foreach ($cas as [$moyenne, $attendu]) {
            $this->assertSame(
                $attendu,
                Mention::depuisMoyenne($moyenne),
                "Échec pour la moyenne {$moyenne}",
            );
        }
    }

    public function test_labels_des_mentions_sont_conformes(): void
    {
        $this->assertSame('Très Bien', Mention::TresBien->label());
        $this->assertSame('Bien', Mention::Bien->label());
        $this->assertSame('Assez Bien', Mention::AssezBien->label());
        $this->assertSame('Passable', Mention::Passable->label());
    }

    public function test_decisions_de_passage_selon_les_seuils_officiels(): void
    {
        // Premier cycle : plancher de redoublement à 6,50/20 (arrêté n°012).
        $casPremierCycle = [
            [20.0, Decision::Admis],
            [10.0, Decision::Admis],
            [9.99, Decision::Redoublant],
            [8.0, Decision::Redoublant],
            [6.5, Decision::Redoublant],
            [6.49, Decision::Reoriente],
            [0.0, Decision::Reoriente],
        ];

        foreach ($casPremierCycle as [$moyenne, $attendu]) {
            $this->assertSame(
                $attendu,
                Decision::depuisMoyenne($moyenne, Cycle::Premier),
                "Échec (1er cycle) pour la moyenne {$moyenne}",
            );
        }

        // Second cycle : plancher de redoublement à 7,50/20.
        $casSecondCycle = [
            [10.0, Decision::Admis],
            [9.99, Decision::Redoublant],
            [7.5, Decision::Redoublant],
            [7.49, Decision::Reoriente],
        ];

        foreach ($casSecondCycle as [$moyenne, $attendu]) {
            $this->assertSame(
                $attendu,
                Decision::depuisMoyenne($moyenne, Cycle::Second),
                "Échec (2nd cycle) pour la moyenne {$moyenne}",
            );
        }
    }

    public function test_planchers_de_redoublement_par_cycle(): void
    {
        $this->assertSame(6.5, Decision::plancher(Cycle::Premier));
        $this->assertSame(7.5, Decision::plancher(Cycle::Second));
    }

    public function test_labels_des_decisions_sont_conformes(): void
    {
        $this->assertSame('Admis(e)', Decision::Admis->label());
        $this->assertSame('Redoublant(e)', Decision::Redoublant->label());
        $this->assertSame('Réorienté(e)', Decision::Reoriente->label());
    }
}
