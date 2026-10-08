<?php

namespace App\Http\Controllers;

use App\Models\IdentitePlateforme;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Identité visuelle de ColLyc sur ses propres documents.
 *
 * Distincte de l'identité d'une école : celle-ci est un réglage de la
 * plateforme, réservé au rôle SuperAdmin, et ne touche à aucune donnée
 * scolaire. Elle s'appose sur le reçu d'abonnement, pas sur les quittances des
 * familles.
 */
final class IdentitePlateformeController extends Controller
{
    /** État courant de l'identité ColLyc (URLs), pour l'écran de réglage. */
    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->ressource(IdentitePlateforme::courant())]);
    }

    /** Dépose (ou remplace) le cachet de ColLyc. */
    public function cachet(Request $request): JsonResponse
    {
        return $this->deposerImage($request, 'cachet', 'plateforme/cachets', 'Cachet ColLyc mis à jour.');
    }

    /** Dépose (ou remplace) la signature de ColLyc. */
    public function signature(Request $request): JsonResponse
    {
        return $this->deposerImage($request, 'signature', 'plateforme/signatures', 'Signature ColLyc mise à jour.');
    }

    /**
     * Enregistre une des deux images de la plateforme.
     *
     * Même validation et même remplacement que l'identité d'une école : le
     * format de réponse est identique pour que le frontend relise les deux URLs
     * après chaque dépôt.
     */
    private function deposerImage(Request $request, string $champ, string $dossier, string $message): JsonResponse
    {
        $request->validate([
            $champ => ['required', 'image', 'mimes:png,jpg,jpeg', 'max:2048'],
        ]);

        $identite = IdentitePlateforme::courant();
        $colonne = $champ.'_path';

        if (filled($identite->{$colonne})) {
            Storage::disk('public')->delete($identite->{$colonne});
        }

        $identite->update([
            $colonne => $request->file($champ)->store($dossier, 'public'),
        ]);

        return response()->json([
            'data' => $this->ressource($identite->refresh()),
            'message' => $message,
        ]);
    }

    /**
     * Représentation minimale de l'identité : deux URLs, rien de plus.
     *
     * @return array{cachet_url: ?string, signature_url: ?string}
     */
    private function ressource(IdentitePlateforme $identite): array
    {
        return [
            'cachet_url' => $identite->cachetUrl(),
            'signature_url' => $identite->signatureUrl(),
        ];
    }
}
