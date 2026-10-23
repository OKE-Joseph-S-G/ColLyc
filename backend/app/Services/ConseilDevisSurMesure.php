<?php

namespace App\Services;

use App\Models\DemandeReabonnement;

final class ConseilDevisSurMesure
{
    public function __construct(
        private readonly DevisSurMesure $devis,
    ) {}

    /**
     * Conseil factuel à destination de la plateforme. L'IA conseille, l'opérateur
     * décide et saisit lui-même le montant négocié.
     *
     * @return array{
     *     situation: array{eleves_actifs:int, plan_minimal:string, plan_minimal_label:string},
     *     justifie: bool,
     *     analyse: string,
     *     points_a_verifier: list<string>,
     *     questions: list<string>,
     *     recommandation: string
     * }
     */
    public function conseiller(DemandeReabonnement $demande): array
    {
        $ecole = $demande->etablissement;
        $situation = $this->devis->situation($ecole);
        $elevesActifs = $situation['eleves_actifs'];
        $planMinimal = $situation['plan_minimal'];
        $estJustifie = $this->devis->estJustifie($demande->note, $elevesActifs);
        $contientMarque = $this->devis->contientMarque($demande->note);

        $fragments = [];
        $fragments[] = "École : {$ecole->nom} — Effectif actif de l'année en cours : {$elevesActifs} élève(s).";
        $fragments[] = "Plan demandé : {$demande->plan->label()} ({$demande->periode->label()}).";
        $fragments[] = "Plan minimum requis par la grille : {$planMinimal->label()}.";

        if ($elevesActifs > DevisSurMesure::PlafondCatalogue) {
            $fragments[] = 'Au-delà du plafond du catalogue (> '.DevisSurMesure::PlafondCatalogue." élèves), aucun plan du catalogue ne couvre cet effectif. Le sur mesure est justifié par l'effectif.";
        } elseif ($contientMarque) {
            $fragments[] = "La note fait état d'un besoin contractuel (multi-sites, contrat, périmètre négocié ou intégration particulière). Le sur mesure peut être recevable, sous réserve d'accord commercial.";
        } elseif (! $estJustifie) {
            $fragments[] = "Critères non remplis : l'effectif est inférieur au plafond du catalogue et aucun besoin contractuel explicite n'est identifié dans la note. La grille suffit déjà — orienter vers le plan minimum plutôt que de négocier un contrat « sur mesure » à prix inférieur.";
        }

        $pointsAVerifier = [];
        $pointsAVerifier[] = "Vérifier l'effectif actif utilisé par le calcul (même arithmétique que le plafond de scolarité).";
        if ($contientMarque) {
            $pointsAVerifier[] = 'Préciser le périmètre exact (nombre de sites, structure juridique) et la durée souhaitée pour chiffrer.';
        }
        if ($elevesActifs > DevisSurMesure::PlafondCatalogue) {
            $pointsAVerifier[] = "S'assurer qu'il n'existe pas déjà un montage contractuel existant à faire évoluer.";
        }
        $pointsAVerifier[] = 'Confirmer que le montant négocié couvre bien le périmètre (et non un simple changement de plan).';

        $questions = [];
        if (! $contientMarque && $elevesActifs <= DevisSurMesure::PlafondCatalogue) {
            $questions[] = 'Quel besoin contractuel justifie un devis hors grille (multi-sites, contrat cadre, intégration, formation) ?';
        }
        if ($elevesActifs > DevisSurMesure::PlafondCatalogue) {
            $questions[] = 'Combien de sites ? Y a-t-il un besoin spécifique à chiffrer (SSO, reporting groupe, etc.) ?';
        }
        $questions[] = 'Est-ce un renouvellement avec évolution ou une première demande de montage sur mesure ?';

        $recommandation = $estJustifie ? 'etudier' : 'orienter_vers_plan_minimal';

        return [
            'situation' => [
                'eleves_actifs' => $elevesActifs,
                'plan_minimal' => $planMinimal->value,
                'plan_minimal_label' => $planMinimal->label(),
            ],
            'justifie' => $estJustifie,
            'analyse' => implode(' ', $fragments),
            'points_a_verifier' => $pointsAVerifier,
            'questions' => $questions,
            'recommandation' => $recommandation,
        ];
    }
}
