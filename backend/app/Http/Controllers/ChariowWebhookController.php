<?php

namespace App\Http\Controllers;

use App\Enums\ChariowEvenement;
use App\Models\ChariowLicence;
use App\Models\ChariowWebhookEvent;
use App\Models\Etablissement;
use App\Services\ChariowCheckoutService;
use App\Services\ChariowLicenceService;
use App\Services\ChariowPulse;
use App\Services\FacturationAbonnement;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Réception des Pulses Chariow (webhooks de vente).
 *
 * Route publique : l'URL est connue de Chariow, donc du monde. Rien n'est
 * traité avant deux garde-fous — la signature (`x-chariow-signature`, HMAC du
 * corps brut) et l'idempotence (`x-pulse-delivery-id`). Un Pulse sans signature
 * valide est rejeté en 401 sans écriture ; un Pulse déjà livré repart en 200
 * sans être rejoué, car Chariow réémet tant qu'il n'a pas reçu de 2xx.
 *
 * Le corps brut est lu avant tout parsing : la signature porte sur les octets
 * exacts transmis, qu'un `json_encode` du tableau relu ne reproduirait pas.
 */
final class ChariowWebhookController extends Controller
{
    public function __construct(
        private readonly ChariowCheckoutService $checkouts,
        private readonly ChariowLicenceService $licences,
        private readonly FacturationAbonnement $facturation,
        private readonly NotificationService $notifications,
    ) {}

    public function recevoir(Request $request): JsonResponse
    {
        $corpsBrut = $request->getContent();
        $signature = $request->header('x-chariow-signature');

        if (! ChariowPulse::signatureValide($corpsBrut, $signature, config('chariow.webhook_secret'))) {
            Log::warning('[Chariow · pulse] Signature invalide — livraison rejetée.');

            return response()->json(['message' => 'Signature invalide.'], 401);
        }

        $livraisonId = (string) $request->header('x-pulse-delivery-id');

        if ($livraisonId === '') {
            return response()->json(['message' => 'Identifiant de livraison manquant.'], 422);
        }

        // Idempotence : une livraison déjà enregistrée n'est jamais retraitée.
        if (ChariowWebhookEvent::query()->where('delivery_id', $livraisonId)->exists()) {
            return response()->json(['message' => 'Livraison déjà reçue.']);
        }

        $donnees = json_decode($corpsBrut, true) ?: [];
        $evenement = ChariowEvenement::tryFrom((string) ($donnees['event'] ?? ''));

        $event = ChariowWebhookEvent::query()->create([
            'delivery_id' => $livraisonId,
            'pulse_id' => $request->header('x-pulse-id'),
            'event' => $evenement ?? ChariowEvenement::VenteReussie,
            'payload' => $donnees,
        ]);

        if ($evenement === null) {
            $event->fill(['erreur' => 'Événement inconnu de ColLyc.'])->save();

            return response()->json(['message' => 'Événement ignoré.']);
        }

        if ($evenement->activeAbonnement()) {
            return $this->traiterVente($event, $donnees);
        }

        if ($evenement->estEvenementLicence()) {
            return $this->traiterLicence($event, $donnees, $evenement);
        }

        $event->fill(['traite_le' => now()])->save();

        return response()->json(['message' => 'Événement journalisé.']);
    }

    /**
     * Active l'abonnement d'une école à partir d'une vente réussie.
     *
     * La référence du checkout, posée dans `custom_metadata` au moment de
     * l'ouverture, est le seul lien fiable vers l'école. Si elle manque ou ne
     * correspond à rien, la vente est journalisée sans activation : activer au
     * hasard offrirait un abonnement à un inconnu, et la référence étant
     * toujours posée par nous, son absence est un signal d'alerte, pas un cas
     * normal.
     *
     * @param  array<string, mixed>  $donnees
     */
    private function traiterVente(ChariowWebhookEvent $event, array $donnees): JsonResponse
    {
        $reference = $donnees['sale']['custom_metadata']['collyc_reference'] ?? null;
        $checkout = $this->checkouts->retrouverParReference($reference);

        if ($checkout === null) {
            $event->fill(['erreur' => 'Référence de checkout inconnue : '.((string) $reference ?: 'absente')])->save();

            Log::warning('[Chariow · pulse] Vente sans référence de checkout connue.', [
                'reference' => $reference,
            ]);

            return response()->json(['message' => 'Vente journalisée, aucun abonnement activé.']);
        }

        $etablissement = Etablissement::query()->find($checkout->etablissement_id);

        if ($etablissement === null) {
            $event->fill(['erreur' => 'Établissement du checkout introuvable.'])->save();

            return response()->json(['message' => 'Vente journalisée, établissement introuvable.']);
        }

        // Le client Chariow de l'école est retenu dès la vente : c'est lui qui
        // permettra de rattacher ensuite la licence, qui arrive dans un autre
        // Pulse et ne porte ni l'identifiant du produit ni la référence.
        $this->licences->memoriserClient(
            $etablissement,
            is_array($donnees['customer'] ?? null) ? $donnees['customer'] : [],
        );

        $montant = (int) ($donnees['sale']['amount']['value'] ?? $checkout->montant_fcfa);
        $transactionId = (string) ($donnees['sale']['id'] ?? '');

        $paiement = $this->facturation->enregistrer(
            etablissement: $etablissement,
            plan: $checkout->plan,
            periode: $checkout->periode,
            datePaiement: now(),
            montant: $montant,
            modePaiement: 'chariow',
            reference: $checkout->reference,
            note: 'Paiement en ligne Chariow '.$transactionId,
        );

        $this->checkouts->marquerPaye($checkout, $transactionId ?: null);

        $event->fill([
            'etablissement_id' => $etablissement->id,
            'traite_le' => now(),
        ])->save();

        $fin = $paiement->periode_fin?->toDateString();
        $montantAffiche = number_format($montant, 0, ',', ' ').' F';

        $this->notifications->notifierDirectionDeLEtablissement(
            (int) $etablissement->id,
            titre: 'Abonnement activé (paiement en ligne)',
            message: "Paiement de {$montantAffiche} reçu via Chariow : votre abonnement "
                ."{$checkout->plan->label()} est actif jusqu'au {$fin}. Reçu {$paiement->recu_numero}.",
            icone: 'wallet',
            type: 'succes',
            details: [
                'Plan' => $checkout->plan->label(),
                'Jusqu\'au' => $fin,
                'Reçu' => (string) $paiement->recu_numero,
            ],
        );

        return response()->json([
            'message' => 'Abonnement activé.',
            'recu_numero' => $paiement->recu_numero,
        ]);
    }

    /**
     * Enregistre la licence d'un événement `license.*`.
     *
     * La clé de licence n'apparaît que dans ces événements : c'est le seul
     * endroit où l'on apprend sous quelle licence l'école fonctionne, et ce que
     * l'acheteur présente. Une licence qui n'aboutit à aucune école est
     * conservée et signalée, jamais attribuée au hasard — rattacher la licence
     * d'une école à une autre ouvrirait un accès à un inconnu.
     *
     * @param  array<string, mixed>  $donnees
     */
    private function traiterLicence(ChariowWebhookEvent $event, array $donnees, ChariowEvenement $evenement): JsonResponse
    {
        $licence = $this->licences->enregistrerEvenementLicence($donnees, $evenement);

        if ($licence === null) {
            $event->fill(['erreur' => 'Licence absente du payload.'])->save();

            return response()->json(['message' => 'Événement journalisé.']);
        }

        if ($licence->etablissement_id === null) {
            $event->fill(['traite_le' => now()])->save();

            Log::warning('[Chariow · pulse] Licence enregistrée sans école rattachée.', [
                'licence_id' => $licence->chariow_license_id,
                'customer_id' => $licence->chariow_customer_id,
            ]);

            return response()->json(['message' => 'Licence journalisée, aucune école rattachée.']);
        }

        $event->fill([
            'etablissement_id' => $licence->etablissement_id,
            'traite_le' => now(),
        ])->save();

        $this->notifierLicence($licence, $evenement);

        return response()->json(['message' => 'Licence rapprochée.']);
    }

    /**
     * Prévient la direction de l'état de sa licence.
     *
     * Seuls les événements qui changent quelque chose pour l'école parlent :
     * une licence émise ou activée lui donne sa clé, une licence qui approche
     * de son terme l'invite à renouveler.
     */
    private function notifierLicence(ChariowLicence $licence, ChariowEvenement $evenement): void
    {
        $titre = match ($evenement) {
            ChariowEvenement::LicenceActivee => 'Licence ColLyc activée',
            ChariowEvenement::LicenceProcheEcheance => 'Votre licence ColLyc arrive à échéance',
            ChariowEvenement::LicenceExpiree => 'Votre licence ColLyc est expirée',
            default => null,
        };

        if ($titre === null) {
            return;
        }

        $cle = (string) $licence->chariow_license_key;
        $fin = $licence->expire_le?->toDateString();

        $message = match ($evenement) {
            ChariowEvenement::LicenceActivee => "Votre licence ColLyc est active. Clé de licence : {$cle}.",
            ChariowEvenement::LicenceProcheEcheance => "Votre licence ColLyc expire le {$fin}. "
                .'Renouvelez votre abonnement depuis votre espace pour ne pas interrompre le service.',
            default => "Votre licence ColLyc a expiré le {$fin}. "
                .'Renouvelez votre abonnement depuis votre espace pour reprendre le service.',
        };

        $this->notifications->notifierDirectionDeLEtablissement(
            (int) $licence->etablissement_id,
            titre: $titre,
            message: $message,
            icone: 'key',
            type: $evenement === ChariowEvenement::LicenceActivee ? 'succes' : 'info',
            details: [
                'Clé de licence' => $cle,
                'Expire le' => $fin ?? '—',
            ],
        );
    }
}
