<?php

namespace App\Services;

use App\Enums\PeriodeFacturation;
use App\Enums\PlanColLyc;
use App\Enums\StatutCheckoutChariow;
use App\Exceptions\ChariowException;
use App\Models\ChariowCheckout;
use App\Models\Etablissement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Prépare un paiement en ligne d'abonnement et suit son aboutissement.
 *
 * Un `ChariowCheckout` est créé *avant* l'appel à Chariow : sa `reference` est
 * posée dans les métadonnées de la vente, et c'est par elle que le Pulse
 * retrouvera l'école. Créer la ligne d'abord garantit qu'un lien de paiement ne
 * puisse pas exister sans son point de rattachement — même si l'appel réseau
 * échoue ensuite, la trace reste et pourra être réutilisée.
 *
 * Le montant figé sur la ligne est celui du catalogue au moment du clic : il
 * documente ce qui a été annoncé à l'école, il ne sert jamais à activer. Seul le
 * Pulse de vente fait foi, et c'est le montant encaissé côté Chariow qui est
 * enregistré comme reçu.
 */
final class ChariowCheckoutService
{
    public function __construct(private readonly ChariowClient $client) {}

    /**
     * Un plan est-il vendable en ligne pour cette période ?
     *
     * Découverte (gratuit) et SurMesure (négocié) n'ont pas de produit : la
     * réponse `false` invite l'appelant à proposer le circuit manuel.
     */
    public function planVendableEnLigne(PlanColLyc $plan, PeriodeFacturation $periode): bool
    {
        return $this->client->configure() && $this->client->produitId($plan, $periode) !== null;
    }

    /**
     * Ouvre un paiement Chariow pour une école et renvoie le lien à suivre.
     *
     * @throws ChariowException si l'intégration n'est pas configurée ou si
     *                          Chariow refuse l'ouverture.
     */
    public function ouvrir(
        Etablissement $etablissement,
        PlanColLyc $plan,
        PeriodeFacturation $periode,
        ?User $utilisateur = null,
        ?string $redirectUrl = null,
    ): ChariowCheckout {
        if (! $this->client->configure()) {
            throw ChariowException::nonConfigure();
        }

        $produit = $this->client->produit($plan, $periode);

        if ($produit === null) {
            throw new ChariowException(sprintf(
                "Le plan %s (%s) n'est pas disponible au paiement en ligne.",
                $plan->label(),
                $periode->label(),
            ));
        }

        $montant = $periode->montantCatalogue($plan) ?? 0;

        $checkout = ChariowCheckout::query()->create([
            'etablissement_id' => $etablissement->id,
            'utilisateur_id' => $utilisateur?->id,
            'chariow_produit_id' => $produit->exists ? $produit->id : null,
            'reference' => $this->nouvelleReference($etablissement),
            'plan' => $plan,
            'periode' => $periode,
            'montant_fcfa' => $montant,
            'statut' => StatutCheckoutChariow::EnAttente,
            'expire_le' => now()->addMinutes((int) config('chariow.expiration_checkout_minutes')),
        ]);

        $reponse = $this->client->ouvrirCheckout(
            produitId: $produit->chariow_product_id,
            etablissement: $etablissement,
            metadonnees: [
                'collyc_reference' => $checkout->reference,
                'collyc_etablissement' => (string) $etablissement->id,
            ],
            redirectUrl: $redirectUrl,
            telephonePayeur: $this->telephonePayeur($etablissement, $utilisateur),
        );

        $checkout->fill([
            'url_paiement' => $reponse['checkout_url'],
            'chariow_transaction_id' => $reponse['transaction_id'],
        ])->save();

        return $checkout;
    }

    /**
     * Le payeur dispose-t-il d'un mobile exploitable chez Chariow ?
     *
     * Chariow débite par mobile money : sans mobile, la demande est refusée
     * d'emblée. Mieux vaut le dire à la direction que renvoyer une erreur
     * opaque du fournisseur.
     */
    public function telephonePayeurDisponible(Etablissement $etablissement, ?User $utilisateur): bool
    {
        return $this->telephonePayeur($etablissement, $utilisateur) !== null;
    }

    /**
     * Mobile du payeur, à porter à Chariow.
     *
     * Chariow débite par mobile money : une ligne fixe est refusée. On prend
     * donc le mobile de la direction qui clique, qui est la personne qui paie,
     * et l'on retombe sur le téléphone de l'établissement s'il est un mobile.
     */
    private function telephonePayeur(Etablissement $etablissement, ?User $utilisateur): ?string
    {
        foreach ([$utilisateur?->telephone, $etablissement->telephone] as $telephone) {
            $national = ChariowTelephone::national($telephone, (string) config('chariow.country_code'));

            if ($national !== null) {
                return $national;
            }
        }

        return null;
    }

    /**
     * Retrouve le checkout visé par une vente, par sa référence.
     *
     * La recherche porte sur la référence, jamais sur l'email du client : une
     * même personne peut diriger deux écoles, et un email n'est pas un
     * identifiant d'école.
     */
    public function retrouverParReference(?string $reference): ?ChariowCheckout
    {
        if (blank($reference)) {
            return null;
        }

        return ChariowCheckout::query()->where('reference', $reference)->first();
    }

    /**
     * Marque un checkout comme payé et rattache la vente Chariow.
     *
     * Fait dans une transaction : c'est le seul endroit où la ligne passe à
     * « payé », et on ne veut pas d'un état payé sans identifiant de vente.
     */
    public function marquerPaye(ChariowCheckout $checkout, ?string $transactionId): ChariowCheckout
    {
        return DB::transaction(function () use ($checkout, $transactionId): ChariowCheckout {
            $checkout->fill([
                'statut' => StatutCheckoutChariow::Paye,
                'paye_le' => now(),
                'chariow_transaction_id' => $transactionId ?: $checkout->chariow_transaction_id,
            ])->save();

            return $checkout;
        });
    }

    /**
     * Référence unique d'un paiement, préfixée par le code de l'école.
     *
     * Lisible dans le tableau de bord Chariow (« COL-XXXX-... ») et non
     * devinable : elle circule dans une vente et ne doit pas permettre de
     * fabriquer la référence d'un autre établissement.
     */
    private function nouvelleReference(Etablissement $etablissement): string
    {
        return strtoupper(sprintf(
            'COL%s-%s',
            $etablissement->code,
            Str::random(12),
        ));
    }
}
