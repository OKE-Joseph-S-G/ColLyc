<?php

namespace App\Enums;

/**
 * Grille tarifaire de ColLyc.
 *
 * Chaque plan porte un plafond d'élèves et un prix. Le plafond est la donnée la
 * plus importante de cet enum : le prix se renégocie, lui est la promesse faite
 * à l'école sur ce que son abonnement lui garantit, et c'est lui qui décide
 * quand il faut lui vendre un plan supérieur.
 *
 * Le plafond porte sur les élèves actifs de l'année en cours, pas sur le
 * nombre de dossiers conservés. Une école qui archive dix ans de dossiers ne
 * paie pas plus cher pour autant : c'est son année présente qui la fait vivre.
 *
 * `SurMesure` n'a ni prix ni plafond : au-delà du Premium, le contrat se fait
 * au cas par cas, et un plafond figé en dur ferait passer un accord négocié
 * pour une règle automatique.
 */
enum PlanColLyc: string
{
    case Decouverte = 'decouverte';
    case Standard = 'standard';
    case Pro = 'pro';
    case Premium = 'premium';
    case SurMesure = 'sur_mesure';

    /** Réduction appliquée au paiement annuel : deux mois offerts. */
    private const RemiseAnnuelle = 0.85;

    public function label(): string
    {
        return match ($this) {
            self::Decouverte => 'Découverte',
            self::Standard => 'Standard',
            self::Pro => 'Pro',
            self::Premium => 'Premium',
            self::SurMesure => 'Sur mesure',
        };
    }

    /**
     * Nombre maximum d'élèves actifs garantis par le plan, `null` si le plan
     * n'en fixe aucun.
     */
    public function plafondEleves(): ?int
    {
        return match ($this) {
            self::Decouverte => 60,
            self::Standard => 150,
            self::Pro => 400,
            self::Premium => 1000,
            self::SurMesure => null,
        };
    }

    /** Prix mensuel en FCFA, `null` si le tarif se négocie. */
    public function prixMensuelFcfa(): ?int
    {
        return match ($this) {
            self::Decouverte => 0,
            self::Standard => 15_000,
            self::Pro => 35_000,
            self::Premium => 65_000,
            self::SurMesure => null,
        };
    }

    /** Prix annuel en FCFA, deux mois offerts. */
    public function prixAnnuelFcfa(): ?int
    {
        $mensuel = $this->prixMensuelFcfa();

        return $mensuel === null ? null : (int) round($mensuel * 12 * self::RemiseAnnuelle);
    }

    /** Le plan couvre-t-il ce nombre d'élèves actifs ? */
    public function suffitPour(int $elevesActifs): bool
    {
        $plafond = $this->plafondEleves();

        return $plafond === null || $elevesActifs <= $plafond;
    }

    /**
     * Plan à proposer quand l'école dépasse le sien.
     *
     * Une école qui dépasse son plafond passe au plan supérieur le moins cher
     * qui la contienne : lui facturer Premium parce qu'elle a 12 élèves de
     * plus sur Standard serait une sanction.
     */
    public function planSuivant(): ?self
    {
        return match ($this) {
            self::Decouverte => self::Standard,
            self::Standard => self::Pro,
            self::Pro => self::Premium,
            self::Premium, self::SurMesure => null,
        };
    }

    /**
     * Le plan le moins cher qui accueille ce nombre d'élèves.
     *
     * `planSuivant()` suppose qu'on doive passer exactement d'un cran au-dessus,
     * ce qui vaut pour une école payante mais pas pour un essai : une école de
     * 200 élèves en essai aurait droit à la proposition « Standard », plafonné à
     * 150. On ne vend pas à une école un plan qui ne contiendrait pas ses élèves.
     *
     * La méthode est statique : elle parle de la grille entière, pas d'un plan
     * particulier. L'appelant n'a pas de plan sous la main au moment où il
     * cherche le plan minimal.
     */
    public static function planMinimalPour(int $elevesActifs): self
    {
        foreach (self::cases() as $plan) {
            if ($plan->suffitPour($elevesActifs)) {
                return $plan;
            }
        }

        // `SurMesure` n'ayant pas de plafond, la boucle aboutit toujours : ce
        // retour n'existe que pour que l'appelant n'ait pas à le démontrer.
        return self::SurMesure;
    }

    /**
     * @return array{value: string, label: string, plafond_eleves: ?int, prix_mensuel_fcfa: ?int, prix_annuel_fcfa: ?int}
     */
    public function offre(): array
    {
        return [
            'value' => $this->value,
            'label' => $this->label(),
            'plafond_eleves' => $this->plafondEleves(),
            'prix_mensuel_fcfa' => $this->prixMensuelFcfa(),
            'prix_annuel_fcfa' => $this->prixAnnuelFcfa(),
        ];
    }
}
