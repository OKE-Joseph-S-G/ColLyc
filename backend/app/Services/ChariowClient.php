<?php

namespace App\Services;

use App\Enums\PeriodeFacturation;
use App\Enums\PlanColLyc;
use App\Exceptions\ChariowException;
use App\Models\ChariowProduit;
use App\Models\Etablissement;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Client de l'API publique Chariow (checkout).
 *
 * C'est le seul point qui parle à Chariow en sortie : la clé `sk_` ne circule
 * jamais ailleurs, et aucun appel n'est fait si elle est absente. Chariow
 * déclenche ensuite le paiement ; c'est un Pulse (webhook) — pas la réponse de
 * cet appel — qui confirmera la vente et activera l'abonnement.
 *
 * Le lien renvoyé (`checkout_url`) est une URL portant déjà le téléphone et le
 * pays de l'acheteur : on la transmet telle quelle, la reconstruire perdrait le
 * préremplissage et exposerait à une erreur de signature.
 */
final class ChariowClient
{
    /** La fonctionnalité est-elle configurée et utilisable ? */
    public function configure(): bool
    {
        return filled(config('chariow.api_key'));
    }

    /**
     * Le produit-licence Chariow correspondant à un plan et une période.
     *
     * La table `chariow_produits` fait foi : c'est elle qui permet d'ajouter un
     * produit côté boutique sans redéployer. La configuration sert de repli tant
     * que la ligne n'a pas été créée — le produit est alors renvoyé sans être
     * enregistré, la ligne de correspondance restant à créer.
     *
     * Un plan gratuit ou négocié n'a pas de produit : l'appelant doit alors
     * proposer le circuit manuel plutôt qu'un lien de paiement sans objet.
     */
    public function produit(PlanColLyc $plan, PeriodeFacturation $periode): ?ChariowProduit
    {
        $produit = ChariowProduit::query()
            ->where('plan', $plan->value)
            ->where('periode', $periode->value)
            ->where('actif', true)
            ->first();

        if ($produit !== null) {
            return $produit;
        }

        $id = config("chariow.produits.{$plan->value}.{$periode->value}");

        if (blank($id)) {
            return null;
        }

        return new ChariowProduit([
            'plan' => $plan,
            'periode' => $periode,
            'chariow_product_id' => (string) $id,
            'actif' => true,
        ]);
    }

    /**
     * L'identifiant de produit Chariow d'un plan pour une période, `null` si le
     * plan n'est pas vendu en ligne.
     */
    public function produitId(PlanColLyc $plan, PeriodeFacturation $periode): ?string
    {
        return $this->produit($plan, $periode)?->chariow_product_id;
    }

    /**
     * Ouvre une session de paiement Chariow pour une école.
     *
     * @param  array<string, string>  $metadonnees  Données jointes à la vente et
     *                                              renvoyées dans le Pulse
     *                                              (`custom_metadata`). On y met
     *                                              la référence du checkout,
     *                                              d'où le webhook retrouve
     *                                              l'école.
     * @param  string|null  $telephonePayeur  Mobile du payeur. Chariow refuse un
     *                                        numéro international et une ligne
     *                                        fixe : sans mobile exploitable,
     *                                        la demande ne peut pas aboutir.
     * @return array{step: string, checkout_url: ?string, transaction_id: ?string, purchase_id: ?string, message: ?string}
     */
    public function ouvrirCheckout(
        string $produitId,
        Etablissement $etablissement,
        array $metadonnees = [],
        ?string $redirectUrl = null,
        ?string $telephonePayeur = null,
    ): array {
        $telephone = ChariowTelephone::national(
            $telephonePayeur,
            (string) config('chariow.country_code'),
        );

        if ($telephone === null) {
            throw new ChariowException(
                "Aucun numéro mobile exploitable pour l'acheteur : renseignez un mobile au format 01 XX XX XX XX.",
            );
        }

        $reponse = Http::timeout(20)
            ->withOptions($this->optionsHttp())
            ->withToken((string) config('chariow.api_key'))
            ->acceptJson()
            ->post(rtrim((string) config('chariow.base_url'), '/').'/checkout', array_filter([
                'product_id' => $produitId,
                'email' => $this->emailClient($etablissement),
                'first_name' => $this->prenom($etablissement),
                'last_name' => $this->nom($etablissement),
                'phone' => [
                    'number' => $telephone,
                    'country_code' => (string) config('chariow.country_code'),
                ],
                'payment_currency' => (string) config('chariow.currency'),
                'redirect_url' => $redirectUrl,
                'custom_metadata' => $metadonnees,
            ], fn ($valeur): bool => $valeur !== null && $valeur !== ''));

        if (! $reponse->successful()) {
            Log::error('[Chariow · checkout] Réponse du fournisseur : {statut} {corps}', [
                'statut' => $reponse->status(),
                'corps' => mb_substr($reponse->body(), 0, 500),
            ]);

            throw new ChariowException(sprintf(
                'Chariow a refusé la création du paiement (statut %d).',
                $reponse->status(),
            ));
        }

        $donnees = $reponse->json('data') ?? [];

        return [
            'step' => (string) ($donnees['step'] ?? ''),
            'checkout_url' => $donnees['payment']['checkout_url'] ?? null,
            'transaction_id' => $donnees['payment']['transaction_id'] ?? null,
            'purchase_id' => $donnees['purchase']['id'] ?? null,
            'message' => $donnees['message'] ?? null,
        ];
    }

    /**
     * Options cURL : un certificat local si le projet en fournit un, comme le
     * service SMS. Sans certificat embarqué, on laisse cURL utiliser son magasin
     * système.
     *
     * @return array<string, string>
     */
    private function optionsHttp(): array
    {
        $ca = storage_path('certs/cacert.pem');

        return is_file($ca) ? ['verify' => $ca] : [];
    }

    /**
     * Email du client à porter côté Chariow.
     *
     * L'email de l'école est le contact le plus fiable dont on dispose ; à
     * défaut, un email de service rattaché à son code, pour que Chariow accepte
     * toujours la requête (le champ est obligatoire).
     */
    private function emailClient(Etablissement $etablissement): string
    {
        return filled($etablissement->email)
            ? (string) $etablissement->email
            : strtolower($etablissement->code).'@collyc.app';
    }

    private function prenom(Etablissement $etablissement): string
    {
        return 'Direction';
    }

    private function nom(Etablissement $etablissement): string
    {
        return mb_substr((string) ($etablissement->sigle ?: $etablissement->nom), 0, 50);
    }
}
