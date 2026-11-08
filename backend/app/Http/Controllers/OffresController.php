<?php

namespace App\Http\Controllers;

use App\Enums\PlanColLyc;
use App\Models\Etablissement;
use Illuminate\Http\JsonResponse;

/**
 * Grille tarifaire publique.
 *
 * La page d'accueil présente les plans avant toute création de compte : elle a
 * besoin des prix et des plafonds sans être authentifiée. Les valeurs restent
 * lues dans l'énumération, seule source de vérité ; dupliquer les montants dans
 * le frontend ferait diverger la vitrine du catalogue au premier changement.
 *
 * L'essai est publié avec la grille pour la même raison : la vitrine annonce
 * une durée et un plafond, qui doivent être ceux que le démarrage applique.
 */
final class OffresController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'data' => array_map(
                fn (PlanColLyc $plan): array => $plan->offre(),
                PlanColLyc::cases(),
            ),
            'essai' => [
                'duree_jours' => Etablissement::DureeEssaiJours,
                'plafond_eleves' => Etablissement::PlafondEssaiEleves,
            ],
        ]);
    }
}
