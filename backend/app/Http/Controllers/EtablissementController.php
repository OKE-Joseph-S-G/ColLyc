<?php

namespace App\Http\Controllers;

use App\Http\Resources\EtablissementResource;
use App\Models\Etablissement;
use App\Models\IdentitePlateforme;
use App\Models\PaiementAbonnement;
use App\Services\PdfService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

final class EtablissementController extends Controller
{
    public function __construct(private readonly PdfService $pdf) {}

    /** Identité de l'établissement du compte connecté (nom, logo, RCCM, INEPS…). */
    public function show(Request $request): JsonResponse
    {
        return response()->json([
            'data' => new EtablissementResource($this->etablissementDuCompte($request)),
        ]);
    }

    /**
     * Met à jour l'identité officielle telle qu'elle apparaît sur les documents.
     *
     * Le code et le type ne sont pas modifiables : ils identifient l'école dans
     * le système et conditionnent la facturation, ce n'est pas du paramétrage.
     */
    public function update(Request $request): JsonResponse
    {
        $etablissement = $this->etablissementDuCompte($request);

        $donnees = $request->validate([
            'nom' => ['required', 'string', 'max:255'],
            'sigle' => ['nullable', 'string', 'max:30'],
            'adresse' => ['nullable', 'string', 'max:255'],
            'ville' => ['nullable', 'string', 'max:255'],
            'telephone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'rccm' => ['nullable', 'string', 'max:50'],
            'ineps' => ['nullable', 'string', 'max:50'],
            'entete' => ['nullable', 'string', 'max:255'],
        ]);

        $etablissement->update($donnees);

        return response()->json([
            'data' => new EtablissementResource($etablissement->refresh()),
            'message' => "Identité de l'établissement mise à jour.",
        ]);
    }

    /** Dépose (ou remplace) le logo affiché en tête des documents. */
    public function logo(Request $request): JsonResponse
    {
        return $this->deposerImage($request, 'logo', 'logos', 'Logo mis à jour.');
    }

    /** Dépose (ou remplace) le cachet de la direction, apposé sur les quittances. */
    public function cachet(Request $request): JsonResponse
    {
        return $this->deposerImage($request, 'cachet', 'cachets', 'Cachet mis à jour.');
    }

    /** Dépose (ou remplace) la signature de la direction, apposée sur les quittances. */
    public function signature(Request $request): JsonResponse
    {
        return $this->deposerImage($request, 'signature', 'signatures', 'Signature mise à jour.');
    }

    /**
     * Enregistre une image d'identité (logo, cachet, signature).
     *
     * Un seul chemin pour les trois : validation, remplacement de l'ancien
     * fichier et forme de la réponse sont identiques. Les dupliquer ferait
     * diverger la règle de poids ou de type le jour où elle change.
     */
    private function deposerImage(Request $request, string $champ, string $dossier, string $message): JsonResponse
    {
        $request->validate([
            $champ => ['required', 'image', 'mimes:png,jpg,jpeg', 'max:2048'],
        ]);

        $etablissement = $this->etablissementDuCompte($request);
        $colonne = $champ.'_path';

        if (filled($etablissement->{$colonne})) {
            Storage::disk('public')->delete($etablissement->{$colonne});
        }

        $etablissement->update([
            $colonne => $request->file($champ)->store($dossier, 'public'),
        ]);

        return response()->json([
            'data' => new EtablissementResource($etablissement->refresh()),
            'message' => $message,
        ]);
    }

    /**
     * Les reçus d'abonnement de l'établissement du compte connecté.
     *
     * La facturation est menée par ColLyc, mais la preuve de règlement reste
     * celle du client : sans cette route le directeur devrait demander par
     * mail un document qui lui est dû. Le filtre `etablissement_id` est posé
     * ici et non hérité — c'est la règle explicite annoncée sur le modèle.
     */
    public function paiementsAbonnement(Request $request): JsonResponse
    {
        $etablissement = $this->etablissementDuCompte($request);

        $paiements = PaiementAbonnement::query()
            ->where('etablissement_id', $etablissement->id)
            ->with('enregistrePar:id,name')
            ->latest('id')
            ->get()
            ->map(fn (PaiementAbonnement $paiement): array => $this->ressourceRecuAbonnement($paiement));

        return response()->json([
            'data' => $paiements,
            'abonnement' => $etablissement->resumeAbonnement(),
        ]);
    }

    /**
     * Reçu d'abonnement au format PDF, pour la seule école concernée.
     *
     * Le document porte l'identité ColLyc (cachet et signature de la
     * plateforme) : c'est le reçu de la plateforme, remis à son client.
     */
    public function recuAbonnement(Request $request, PaiementAbonnement $paiement): Response
    {
        $etablissement = $this->etablissementDuCompte($request);

        abort_if(
            $paiement->etablissement_id !== $etablissement->id,
            403,
            "Ce reçu d'abonnement n'appartient pas à votre établissement.",
        );

        $paiement->loadMissing('enregistrePar');

        return $this->pdf->depuisVue(
            view('plateforme.recu-abonnement', [
                'paiement' => $paiement,
                'etablissement' => $etablissement,
                'identite' => IdentitePlateforme::courant(),
            ]),
            'recu-abonnement-'.($paiement->recu_numero ?? $paiement->id).'.pdf',
        );
    }

    /**
     * Fiche d'un reçu d'abonnement telle que l'école en a besoin.
     *
     * @return array<string, mixed>
     */
    private function ressourceRecuAbonnement(PaiementAbonnement $paiement): array
    {
        return [
            'id' => $paiement->id,
            'plan' => $paiement->plan->value,
            'plan_libelle' => $paiement->plan->label(),
            'periode' => $paiement->periode->value,
            'periode_libelle' => $paiement->periode->label(),
            'montant_fcfa' => $paiement->montant_fcfa,
            'date_paiement' => $paiement->date_paiement?->toDateString(),
            'periode_debut' => $paiement->periode_debut?->toDateString(),
            'periode_fin' => $paiement->periode_fin?->toDateString(),
            'mode_paiement' => $paiement->mode_paiement,
            'reference' => $paiement->reference,
            'recu_numero' => $paiement->recu_numero,
            'note' => $paiement->note,
            'enregistre_par' => $paiement->enregistrePar?->name,
        ];
    }

    private function etablissementDuCompte(Request $request): Etablissement
    {
        $etablissement = $request->user()?->etablissement;

        abort_if($etablissement === null, 403, "Aucun établissement n'est rattaché à ce compte.");

        return $etablissement;
    }
}
