<?php

namespace App\Services;

use App\Models\Bulletin;
use App\Models\Classe;
use App\Models\Trimestre;

/**
 * Sélection des lauréats des attestations d'honneur : 1er de la classe
 * et 1er du cycle (meilleure moyenne générale toutes classes du cycle
 * confondues).
 */
final class AttestationService
{
    public function premierDeClasse(Classe $classe, Trimestre $trimestre): ?Bulletin
    {
        return Bulletin::query()
            ->where('trimestre_id', $trimestre->getKey())
            ->whereIn('inscription_id', function ($sq) use ($classe): void {
                $sq->select('id')->from('inscriptions')->where('classe_id', $classe->getKey());
            })
            ->orderBy('rang')
            ->with($this->relations())
            ->first();
    }

    public function premierDuCycle(Classe $classe, Trimestre $trimestre): ?Bulletin
    {
        $cycle = $classe->niveau?->cycle;

        if ($cycle === null) {
            return null;
        }

        return Bulletin::query()
            ->where('trimestre_id', $trimestre->getKey())
            ->whereIn('inscription_id', function ($sq) use ($cycle): void {
                $sq->select('id')->from('inscriptions')
                    ->whereIn('classe_id', function ($c) use ($cycle): void {
                        $c->select('id')->from('classes')
                            ->whereIn('niveau_id', function ($n) use ($cycle): void {
                                $n->select('id')->from('niveaux')->where('cycle', $cycle->value);
                            });
                    });
            })
            ->with($this->relations())
            ->get()
            ->sortByDesc(fn (Bulletin $bulletin): float => (float) $bulletin->moyenne_generale)
            ->first();
    }

    /** @return string[] */
    private function relations(): array
    {
        return ['inscription.eleve', 'inscription.classe.niveau', 'trimestre.anneeScolaire'];
    }
}
