<?php

namespace Tests\Feature;

use App\Services\ChariowTelephone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class ChariowTelephoneTest extends TestCase
{
    /**
     * Chariow attend le format local d'affichage du pays : le préfixe `01`
     * béninois doit être rétabli, et une ligne fixe doit être refusée.
     */
    #[Test]
    #[DataProvider('numeros')]
    public function il_convertit_un_numero_collyc_en_numero_national(?string $attendu, ?string $telephone, string $pays = 'BJ'): void
    {
        $this->assertSame($attendu, ChariowTelephone::national($telephone, $pays));
    }

    /**
     * @return array<string, array{0: string|null, 1: string|null, 2?: string}>
     */
    public static function numeros(): array
    {
        return [
            // Mobile béninois : le préfixe 01 est rétabli depuis le format stocké.
            'mobile benin international' => ['0197000000', '+229 97 00 00 00'],
            'mobile benin international compact' => ['0197000000', '+22997000000'],
            'mobile benin deja national' => ['0197000000', '0197000000'],
            'mobile benin avec indicatif brut' => ['0197000000', '2290197000000'],
            'mobile benin sans prefixe local' => ['0197000000', '97000000'],
            'mobile benin avec zero interurbain' => ['0197000000', '097000000'],
            'mobile benin depuis un fixe international' => ['0197000000', '+229 01 97 00 00 00'],

            // Une ligne fixe n'est pas payable en mobile money.
            'fixe benin refuse' => [null, '+229 21 30 00 00'],
            'fixe benin sans indicatif refuse' => [null, '21300000'],

            // Numéro absent ou inexploitable.
            'telephone absent' => [null, null],
            'telephone vide' => [null, ''],
            'telephone sans chiffre' => [null, 'N/A'],

            // Un pays non couvert n'est pas deviné.
            'pays inconnu refuse' => [null, '+229 97 00 00 00', 'ZZ'],

            // Chaque pays a son propre format local : le Sénégal n'a pas de 0.
            'mobile ivory coast' => ['0707070707', '+225 07 07 07 07 07', 'CI'],
            'mobile senegal' => ['770000000', '+221 77 000 00 00', 'SN'],
            'mobile senegal avec zero en trop' => ['770000000', '0770000000', 'SN'],
            'mobile togo' => ['90000000', '+228 90 00 00 00', 'TG'],
            'mobile burkina' => ['70000000', '+226 70 00 00 00', 'BF'],
            'mobile mali' => ['70000000', '+223 70 00 00 00', 'ML'],
            'mobile france' => ['0698765432', '+33 6 98 76 54 32', 'FR'],
        ];
    }

    #[Test]
    public function la_conversion_est_idempotente(): void
    {
        $uneFois = ChariowTelephone::national('+229 97 00 00 00', 'BJ');

        $this->assertSame('0197000000', $uneFois);
        $this->assertSame($uneFois, ChariowTelephone::national($uneFois, 'BJ'));
    }
}
