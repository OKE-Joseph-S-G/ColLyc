<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;

/**
 * Accès aux images déposées sur le disque `public` : logo, cachet, signature.
 *
 * Le frontend attend une URL à mettre dans une balise `<img>` ; les vues PDF
 * de Dompdf, qui n'ont pas accès au disque et tournent sans accès distant,
 * attendent un data URI embarqué. Les deux lectures vivent ici pour qu'aucun
 * modèle n'ait à réimplémenter la vérification d'existence du fichier.
 */
final class FichierImage
{
    /** URL publique du fichier, `null` s'il n'existe pas (ou n'est pas déposé). */
    public static function url(?string $chemin): ?string
    {
        if (blank($chemin) || ! Storage::disk('public')->exists($chemin)) {
            return null;
        }

        return Storage::disk('public')->url($chemin);
    }

    /** Fichier encodé en data URI, pour l'embarquer dans un document PDF. */
    public static function dataUri(?string $chemin): ?string
    {
        if (blank($chemin) || ! Storage::disk('public')->exists($chemin)) {
            return null;
        }

        $contenu = Storage::disk('public')->get($chemin);
        $type = Storage::disk('public')->mimeType($chemin) ?: 'image/png';

        return 'data:'.$type.';base64,'.base64_encode($contenu);
    }
}
