<?php

namespace App\Http\Middleware;

use App\Services\ContexteEtablissement;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuse les données scolaires à l'administration plateforme.
 *
 * Le compte plateforme n'est pas le compte d'une école : il supervise une
 * flotte. Lui conserver l'accès à `/eleves`, aux bulletins ou aux reçus de
 * paiement donnerait à ColLyc la capacité de lire le dossier de chaque client
 * alors que le contrat commercial promet l'inverse. C'est aussi le risque le
 * plus grave du métier : une fuite ne serait pas un bug dans une école, elle
 * serait dans toutes les écoles à la fois.
 *
 * Le refus est explicite plutôt qu'absent : ne pas lister le rôle plateforme
 * dans `routes/api.php` suffit à oublier la protection dès la prochaine route
 * ajoutée ; ce middleware rend l'interdiction lisible et impossible à contourner
 * par mégarde. Son pendant est `role:super_admin`, qui réserve à l'administration
 * plateforme les seules routes `/plateforme/*`.
 *
 * Ces routes renvoient des compteurs et des moyennes par établissement. Le nom
 * d'un élève, sa note, son relevé, son reçu n'y a pas sa place.
 */
final class RefuserDonneesScolairesAuPlateforme
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (ContexteEtablissement::estAdminPlateforme()) {
            abort(403, 'Consultation réservée à l\'établissement. L\'administration plateforme dispose de ses propres indicateurs.');
        }

        return $next($request);
    }
}
