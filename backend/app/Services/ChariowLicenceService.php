<?php

namespace App\Services;

use App\Enums\ChariowEvenement;
use App\Enums\StatutCheckoutChariow;
use App\Enums\StatutLicenceChariow;
use App\Models\ChariowCheckout;
use App\Models\ChariowLicence;
use App\Models\ChariowProduit;
use App\Models\Etablissement;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Rapprochement des clients et des licences Chariow avec les écoles ColLyc.
 *
 * Chariow ne connaît pas ColLyc : tout ce que nous lui avons donné en
 * ouverture de paiement — l'email du client et l'identifiant du produit — sert
 * ensuite de point de rapprochement. L'email est le plus sûr, car c'est nous
 * qui l'avons choisi à partir de l'école ; l'identifiant de client devient la
 * preuve la plus forte une fois la vente enregistrée.
 *
 * Aucune attribution n'est devinée. Une licence qui n'aboutit à aucune école
 * est conservée telle quelle et signalée : rattacher la licence d'une école à
 * une autre attribuerait à un inconnu un droit d'écriture.
 */
final class ChariowLicenceService
{
    /**
     * Retient le client Chariow d'une école.
     *
     * Les deux colonnes ne sont écrites que si la donnée est connue : une
     * valeur manquante ne doit pas effacer une information déjà obtenue.
     *
     * @param  array<string, mixed>  $customer
     */
    public function memoriserClient(Etablissement $etablissement, array $customer): void
    {
        $id = $this->texte($customer['id'] ?? null);
        $email = $this->texte($customer['email'] ?? null);

        if ($id === null && $email === null) {
            return;
        }

        $etablissement->chariow_customer_id = $id ?? $etablissement->chariow_customer_id;
        $etablissement->chariow_customer_email = $email ?? $etablissement->chariow_customer_email;
        $etablissement->save();
    }

    /**
     * Enregistre la licence d'un événement `license.*` et la rattache à l'école.
     *
     * Un même événement peut revenir (Chariow réémet, le client rejoue une
     * livraison) : la licence est alors mise à jour et non dupliquée, la clé
     * de licence étant unique.
     *
     * @param  array<string, mixed>  $donnees
     */
    public function enregistrerEvenementLicence(array $donnees, ChariowEvenement $evenement): ?ChariowLicence
    {
        $licence = $donnees['license'] ?? null;

        if (! is_array($licence)) {
            return null;
        }

        $licenseId = $this->texte($licence['id'] ?? null);
        $key = $this->texte($licence['key'] ?? null);

        if ($licenseId === null && $key === null) {
            return null;
        }

        $customer = is_array($donnees['customer'] ?? null) ? $donnees['customer'] : [];
        $productId = $this->texte($donnees['product']['id'] ?? null);
        $etablissement = $this->trouverEtablissement($customer);
        $checkout = $this->checkoutPaye($etablissement, $productId);

        return DB::transaction(function () use ($licenseId, $key, $customer, $productId, $etablissement, $checkout, $licence, $evenement): ChariowLicence {
            $existante = $this->licenceExistante($licenseId, $key);

            $attributs = [
                'chariow_license_id' => $licenseId ?? $existante?->chariow_license_id,
                'chariow_license_key' => $key ?? $existante?->chariow_license_key,
                'chariow_customer_id' => $this->texte($customer['id'] ?? null) ?? $existante?->chariow_customer_id,
                'chariow_product_id' => $productId ?? $existante?->chariow_product_id,
                'etablissement_id' => $etablissement?->id ?? $existante?->etablissement_id,
                'chariow_checkout_id' => $checkout?->id ?? $existante?->chariow_checkout_id,
                'statut' => $this->statutDepuisEvenement($evenement, $existante),
                'activation_count' => (int) ($licence['activation_count'] ?? $existante?->activation_count ?? 0),
                'max_activations' => isset($licence['max_activations'])
                    ? (int) $licence['max_activations']
                    : $existante?->max_activations,
                'expire_le' => $this->date($licence['expires_at'] ?? null) ?? $existante?->expire_le,
                'active_le' => $this->date($licence['activated_at'] ?? null) ?? $existante?->active_le,
            ];

            if ($existante !== null) {
                $existante->fill($attributs)->save();

                return $existante;
            }

            return ChariowLicence::query()->create($attributs);
        });
    }

    /**
     * Retrouve l'école correspondant à un client Chariow.
     *
     * Deux entrées, dans l'ordre de fiabilité : l'identifiant de client
     * (unique, posé par la vente) puis l'email (choisi par nous à l'ouverture
     * du paiement). L'email de repli `code@collyc.app` est reconnu : c'est lui
     * que nous avons envoyé pour une école sans email.
     *
     * @param  array<string, mixed>  $customer
     */
    public function trouverEtablissement(array $customer): ?Etablissement
    {
        $id = $this->texte($customer['id'] ?? null);
        $email = $this->texte($customer['email'] ?? null);

        if ($id !== null) {
            $ecole = Etablissement::query()->where('chariow_customer_id', $id)->first();

            if ($ecole !== null) {
                return $ecole;
            }
        }

        if ($email === null) {
            return null;
        }

        $ecole = Etablissement::query()->where('chariow_customer_email', $email)->first()
            ?? Etablissement::query()->where('email', $email)->first();

        if ($ecole !== null) {
            return $ecole;
        }

        if (Str::endsWith($email, '@collyc.app')) {
            $code = Str::before($email, '@');

            return Etablissement::query()->whereRaw('lower(code) = ?', [Str::lower($code)])->first();
        }

        return null;
    }

    /**
     * Le paiement qui a produit cette licence, s'il est connu.
     *
     * Le rattachement passe par le couple école + produit : c'est lui qui
     * identifie un achat, l'identifiant de licence n'ayant aucun lien direct
     * avec la référence de checkout posée dans la vente.
     */
    private function checkoutPaye(?Etablissement $etablissement, ?string $productId): ?ChariowCheckout
    {
        if ($etablissement === null || $productId === null) {
            return null;
        }

        $produit = ChariowProduit::query()->where('chariow_product_id', $productId)->first();

        if ($produit === null) {
            return null;
        }

        return ChariowCheckout::query()
            ->where('etablissement_id', $etablissement->id)
            ->where('chariow_produit_id', $produit->id)
            ->where('statut', StatutCheckoutChariow::Paye->value)
            ->latest('id')
            ->first();
    }

    /**
     * La licence en cours de l'école : active d'abord, la plus récente à défaut.
     */
    public function licenceCourante(Etablissement $etablissement): ?ChariowLicence
    {
        return ChariowLicence::query()
            ->where('etablissement_id', $etablissement->id)
            ->orderByRaw("CASE statut WHEN 'active' THEN 0 ELSE 1 END")
            ->latest('id')
            ->first();
    }

    /**
     * La licence déjà connue, par identifiant Chariow ou par clé.
     */
    private function licenceExistante(?string $licenseId, ?string $key): ?ChariowLicence
    {
        if ($licenseId !== null) {
            $licence = ChariowLicence::query()->where('chariow_license_id', $licenseId)->first();

            if ($licence !== null) {
                return $licence;
            }
        }

        if ($key === null) {
            return null;
        }

        return ChariowLicence::query()->where('chariow_license_key', $key)->first();
    }

    /**
     * Le statut d'une licence d'après l'événement reçu.
     *
     * « Proche de l'échéance » n'est pas un statut : la licence reste active
     * et l'avertissement se déduit de sa date d'expiration.
     */
    private function statutDepuisEvenement(ChariowEvenement $evenement, ?ChariowLicence $existante): StatutLicenceChariow
    {
        return match ($evenement) {
            ChariowEvenement::LicenceExpiree => StatutLicenceChariow::Expiree,
            ChariowEvenement::LicenceRevoquee => StatutLicenceChariow::Revoquee,
            ChariowEvenement::LicenceProcheEcheance => $existante?->statut ?? StatutLicenceChariow::Active,
            default => StatutLicenceChariow::Active,
        };
    }

    /** Un texte non vide, ou `null`. */
    private function texte(mixed $valeur): ?string
    {
        if (! is_string($valeur) && ! is_int($valeur)) {
            return null;
        }

        $texte = trim((string) $valeur);

        return $texte === '' ? null : $texte;
    }

    /** Une date lisible, ou `null` si elle ne l'est pas. */
    private function date(mixed $valeur): ?CarbonInterface
    {
        $texte = $this->texte($valeur);

        if ($texte === null) {
            return null;
        }

        try {
            return Carbon::parse($texte);
        } catch (\Throwable) {
            return null;
        }
    }
}
