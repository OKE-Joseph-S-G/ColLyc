<?php

namespace Tests\Unit;

use App\Services\ClassementService;
use PHPUnit\Framework\TestCase;

class ClassementServiceTest extends TestCase
{
    private ClassementService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new ClassementService;
    }

    public function test_attribue_les_rangs_dans_l_ordre_des_moyennes(): void
    {
        $resultat = $this->service->attribuerRangs([
            ['id' => 1, 'moyenne_generale' => 12.0],
            ['id' => 2, 'moyenne_generale' => 15.5],
            ['id' => 3, 'moyenne_generale' => 8.75],
        ]);

        $this->assertSame([2, 1, 3], $resultat->pluck('id')->all());
        $this->assertSame([1, 2, 3], $resultat->pluck('rang')->all());
    }

    public function test_ex_aequo_de_moyenne_departage_par_nb_matieres_admis(): void
    {
        // Même MG (14.00) : celui qui a plus de matières >= 10 prime
        $resultat = $this->service->attribuerRangs([
            ['id' => 10, 'moyenne_generale' => 14.0, 'nb_matieres_admis' => 5],
            ['id' => 20, 'moyenne_generale' => 14.0, 'nb_matieres_admis' => 7],
        ]);

        $this->assertSame(20, $resultat[0]['id']);
        $this->assertSame(1, $resultat[0]['rang']);
        $this->assertSame(2, $resultat[1]['rang']);
    }

    public function test_second_departage_par_la_note_de_maths(): void
    {
        // Même MG et même nb de matières admises : la note de Maths décide
        $resultat = $this->service->attribuerRangs([
            ['id' => 30, 'moyenne_generale' => 13.5, 'nb_matieres_admis' => 6, 'moyenne_maths' => 11.0],
            ['id' => 40, 'moyenne_generale' => 13.5, 'nb_matieres_admis' => 6, 'moyenne_maths' => 15.25],
            ['id' => 50, 'moyenne_generale' => 14.0, 'nb_matieres_admis' => 6, 'moyenne_maths' => 9.0],
        ]);

        $this->assertSame([50, 40, 30], $resultat->pluck('id')->all());
    }

    public function test_note_de_maths_null_est_traitee_comme_la_plus_faible(): void
    {
        $resultat = $this->service->attribuerRangs([
            ['id' => 60, 'moyenne_generale' => 11.0, 'moyenne_maths' => null],
            ['id' => 70, 'moyenne_generale' => 11.0, 'moyenne_maths' => 6.5],
        ]);

        $this->assertSame([70, 60], $resultat->pluck('id')->all());
    }

    public function test_egalite_parfaite_partage_le_rang_et_saute_le_suivant(): void
    {
        // Classement compétitif : 1er, 2e ex-æquo (rang 2), suivant rang 4
        $resultat = $this->service->attribuerRangs([
            ['id' => 1, 'moyenne_generale' => 15.0],
            ['id' => 2, 'moyenne_generale' => 14.0],
            ['id' => 3, 'moyenne_generale' => 14.0],
            ['id' => 4, 'moyenne_generale' => 12.0],
        ]);

        $this->assertSame([1, 2, 2, 4], $resultat->pluck('rang')->all());
    }

    public function test_premier_retourne_la_meilleure_ligne(): void
    {
        $premier = $this->service->premier([
            ['id' => 1, 'moyenne_generale' => 12.0],
            ['id' => 2, 'moyenne_generale' => 16.1],
            ['id' => 3, 'moyenne_generale' => 13.0],
        ]);

        $this->assertNotNull($premier);
        $this->assertSame(2, $premier['id']);
        $this->assertSame(1, $premier['rang']);
    }

    public function test_premier_sur_ensemble_vide_renvoie_null(): void
    {
        $this->assertNull($this->service->premier([]));
    }

    public function test_palmares_renvoie_le_top_trois(): void
    {
        $lignes = [];
        foreach (range(1, 30) as $i) {
            $lignes[] = ['id' => $i, 'moyenne_generale' => 20 - $i * 0.1];
        }

        $palmares = $this->service->palmares($lignes);

        $this->assertCount(3, $palmares);
        $this->assertSame(1, $palmares[0]['id']);
        $this->assertSame(2, $palmares[1]['id']);
        $this->assertSame(3, $palmares[2]['id']);
    }

    public function test_palmares_sadapte_si_moins_deleves_que_la_taille_demandee(): void
    {
        $palmares = $this->service->palmares([
            ['id' => 1, 'moyenne_generale' => 10.0],
            ['id' => 2, 'moyenne_generale' => 9.0],
        ], 3);

        $this->assertCount(2, $palmares);
    }

    public function test_tableau_honneur_filtre_au_seuil_inclus(): void
    {
        $honneur = $this->service->tableauHonneur([
            ['id' => 1, 'moyenne_generale' => 16.2],
            ['id' => 2, 'moyenne_generale' => 14.0],
            ['id' => 3, 'moyenne_generale' => 13.99],
            ['id' => 4, 'moyenne_generale' => 15.8],
        ]);

        $this->assertSame([1, 4, 2], $honneur->pluck('id')->all());
    }

    public function test_tableau_honneur_accepte_un_seuil_parametrable(): void
    {
        $honneur = $this->service->tableauHonneur([
            ['id' => 1, 'moyenne_generale' => 12.5],
            ['id' => 2, 'moyenne_generale' => 10.0],
        ], 12.0);

        $this->assertSame([1], $honneur->pluck('id')->all());
    }

    public function test_moyenne_annuelle_calcule_la_moyenne_des_trois_trimestres(): void
    {
        // Exemple du README : AGOSSOU Maxime → (15.20 + 14.80 + 15.50) / 3 = 15.17
        $this->assertSame(
            15.17,
            $this->service->moyenneAnnuelle([15.20, 14.80, 15.50]),
        );
    }

    public function test_moyenne_annuelle_ignore_les_trimestres_non_disponibles(): void
    {
        // T1 et T2 seulement
        $this->assertSame(14.95, $this->service->moyenneAnnuelle([15.20, 14.70, null]));
    }

    public function test_moyenne_annuelle_sans_trimestre_renvoie_null(): void
    {
        $this->assertNull($this->service->moyenneAnnuelle([null, null, null]));
    }
}
