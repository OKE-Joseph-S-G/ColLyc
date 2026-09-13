<?php

namespace App\Services;

use App\Models\AnneeScolaire;
use App\Models\Eleve;
use App\Models\Frais;
use Illuminate\Support\Collection;

final class ScolariteService
{
    /**
     * Frais obligatoires non soldés de l'élève pour l'année en cours.
     *
     * @return Collection<int, array{frais_id: int, libelle: string, montant: int, paye: int, restant: int}>
     */
    public function fraisImpayes(Eleve $eleve): Collection
    {
        $annee = AnneeScolaire::query()->where('active', true)->first()
            ?? AnneeScolaire::query()->latest('id')->first();

        if ($annee === null) {
            return collect();
        }

        return Frais::query()
            ->where('annee_scolaire_id', $annee->id)
            ->where('obligatoire', true)
            ->get()
            ->map(fn (Frais $frais): array => [
                'frais_id' => $frais->getKey(),
                'libelle' => $frais->libelle,
                'montant' => (int) $frais->montant,
                'paye' => (int) $eleve->paiements()
                    ->where('frais_id', $frais->getKey())
                    ->where('statut', 'paye')
                    ->sum('montant'),
            ])
            ->map(fn (array $frais): array => $frais + [
                'restant' => max(0, $frais['montant'] - $frais['paye']),
            ])
            ->filter(fn (array $frais): bool => $frais['restant'] > 0)
            ->values();
    }

    /**
     * Bloque (403) si l'élève a des frais obligatoires non soldés.
     */
    public function bloquerSiFraisImpayes(Eleve $eleve): void
    {
        if ($this->aDesFraisImpayes($eleve)) {
            abort(403, 'Accès bloqué : frais de scolarité impayés. Veuillez régulariser votre situation pour consulter ces documents.');
        }
    }

    /**
     * @return Collection<int, array{frais_id: int, libelle: string, montant: int, paye: int, restant: int}>
     */
    public function aDesFraisImpayes(Eleve $eleve): bool
    {
        return $this->fraisImpayes($eleve)->isNotEmpty();
    }
}
