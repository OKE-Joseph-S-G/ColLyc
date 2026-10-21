<?php

namespace App\Models;

use App\Enums\PlanColLyc;
use App\Enums\StatutEtablissement;
use App\Enums\TypeEtablissement;
use App\Services\FichierImage;
use Database\Factories\EtablissementFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Etablissement extends Model
{
    /** @use HasFactory<EtablissementFactory> */
    use HasFactory;

    protected $fillable = [
        'nom',
        'sigle',
        'code',
        'type',
        'adresse',
        'telephone',
        'email',
        'logo_path',
        'cachet_path',
        'signature_path',
        'ville',
        'devise',
        'rccm',
        'ineps',
        'entete',
        'statut',
        'plan',
        'essai_jusqua',
        'abonnement_jusqua',
        'chariow_customer_id',
        'chariow_customer_email',
    ];

    /**
     * Durée d'essai granted à une nouvelle école, en jours.
     *
     * Configurable plutôt que figée : l'essai est un argument commercial, et
     * une durée unique écrite dans le code ferait du code le décideur d'une
     * politique commerciale.
     */
    public const DureeEssaiJours = 30;

    /** Élèves actifs tolérés pendant l'essai, avant passage en lecture seule. */
    public const PlafondEssaiEleves = 200;

    /** @return HasMany<Classe, $this> */
    public function classes(): HasMany
    {
        return $this->hasMany(Classe::class);
    }

    /** @return HasMany<Enseignant, $this> */
    public function enseignants(): HasMany
    {
        return $this->hasMany(Enseignant::class);
    }

    /**
     * Comptes de l'établissement, tous rôles confondus.
     *
     * Utilisée notamment pour prévenir la direction de la fin d'essai : un
     * message d'abonnement qui n'atteint personne faute de destinataire est
     * un message qui n'a jamais été envoyé.
     *
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** @return HasMany<AnneeScolaire, $this> */
    public function anneesScolaires(): HasMany
    {
        return $this->hasMany(AnneeScolaire::class);
    }

    /**
     * Historique des décisions d'abonnement, de la plus récente à la plus
     * ancienne : ce qu'un client a demandé, ce qu'on lui a accordé, et pourquoi.
     *
     * @return HasMany<ChangementAbonnement, $this>
     */
    public function changementsAbonnement(): HasMany
    {
        return $this->hasMany(ChangementAbonnement::class)->latest('id');
    }

    /**
     * Encaissements d'abonnement, du plus récent au plus ancien.
     *
     * @return HasMany<PaiementAbonnement, $this>
     */
    public function paiementsAbonnement(): HasMany
    {
        return $this->hasMany(PaiementAbonnement::class)->latest('id');
    }

    /**
     * Tentatives de paiement en ligne Chariow, de la plus récente à la plus
     * ancienne : ce qui a été proposé à l'école, et ce qui a été payé.
     *
     * @return HasMany<ChariowCheckout, $this>
     */
    public function chariowCheckouts(): HasMany
    {
        return $this->hasMany(ChariowCheckout::class)->latest('id');
    }

    /**
     * Licences Chariow de l'école, de la plus récente à la plus ancienne.
     *
     * Une école peut avoir acheté plusieurs fois : chaque licence correspond
     * à un achat, et la plus récente est celle qui fait foi.
     *
     * @return HasMany<ChariowLicence, $this>
     */
    public function chariowLicences(): HasMany
    {
        return $this->hasMany(ChariowLicence::class)->latest('id');
    }

    /**
     * L'établissement est-il en période d'essai ?
     *
     * La date d'essai reste renseignée après son terme : elle dit depuis quand
     * l'école est cliente. C'est `essaiEnCours` qui répond à la question
     * operational.
     */
    public function estEnEssai(): bool
    {
        return $this->essai_jusqua !== null;
    }

    public function essaiEnCours(): bool
    {
        return $this->estEnEssai() && $this->essai_jusqua->isFuture();
    }

    /** L'essai a-t-il pris fin sans avoir donné lieu à un abonnement ? */
    public function essaiExpire(): bool
    {
        return $this->estEnEssai() && $this->essai_jusqua->isPast();
    }

    /** Jours restants d'essai ; 0 une fois l'essai terminé. */
    public function joursEssaiRestants(): int
    {
        return $this->estEnEssai() && $this->essai_jusqua->isFuture()
            ? (int) ceil(now()->diffInDays($this->essai_jusqua, false))
            : 0;
    }

    /**
     * Une période payée couvre-t-elle encore l'établissement aujourd'hui ?
     *
     * Distinct de `essaiEnCours` : un client peut avoir dépassé son essai et
     * être pourtant à jour de son abonnement. Ne pas confondre les deux ferait
     * passer un bon client pour un essai expiré.
     */
    public function abonnementEnCours(): bool
    {
        return $this->abonnement_jusqua !== null && $this->abonnement_jusqua->isFuture();
    }

    /**
     * Nombre d'élèves inscrits à l'année active : la base de facturation.
     *
     * Le comptage est ancré sur cet établissement et sur son année active, sans
     * passer par le périmètre global : appelé par l'administration plateforme,
     * il doit compter cette école et pas la flotte entière. C'est aussi
     * pourquoi les compteurs de la plateforme lui empruntent cette méthode
     * plutôt que d'écrire leur propre requête.
     */
    public function elevesActifs(): int
    {
        return Inscription::query()
            ->whereIn('annee_scolaire_id', $this->anneesScolaires()->where('active', true)->select('id'))
            ->count();
    }

    /**
     * Plafond d'élèves actifs applicable aujourd'hui, `null` si aucun.
     *
     * L'essai a son propre plafond, plus large que le plan Découverte : on
     * accepte une école pour qu'elle constate son parc, puis on la ramène au
     * plan qu'elle a choisi. Le plafond d'un plan payant ne s'applique qu'aux
     * établissements payants : un collège en attente de validation ne peut pas
     * être pénalisé pour une école qu'il n'a pas encore payée.
     *
     * Un établissement actif suit toujours son plan, même si une date d'essai
     * traîne encore dans son dossier : le plan acheté prime sur l'essai.
     */
    public function limiteScolarite(): ?int
    {
        if ($this->statut === StatutEtablissement::Actif) {
            return $this->plan->plafondEleves();
        }

        return $this->essaiEnCours() ? self::PlafondEssaiEleves : null;
    }

    /** Nombre d'élèves au-delà duquel la prochaine inscription est refusée. */
    public function placesRestantes(): ?int
    {
        $limite = $this->limiteScolarite();

        return $limite === null ? null : max(0, $limite - $this->elevesActifs());
    }

    public function aAtteintSonPlafond(): bool
    {
        $limite = $this->limiteScolarite();

        return $limite !== null && $this->elevesActifs() >= $limite;
    }

    /**
     * Raison refusant une écriture, `null` si l'établissement peut écrire.
     *
     * C'est le point unique de vérité sur ce que vaut un statut : le
     * middleware s'en sert, et l'interface lit le même mot pour expliquer la
     * même chose à la direction.
     *
     * @return array{code: string, message: string}|null
     */
    public function raisonEcritureRefusee(): ?array
    {
        if (! $this->statut->autoriseEcriture()) {
            return $this->statut->refusEcriture();
        }

        // La promesse faite à la vente était « 30 jours, puis lecture seule ».
        // Ne la tenir qu'avec un statut de blocage la rendrait fausse : la
        // plupart des essais se terminent sans que personne ne se rappelle de
        // changer un statut. Elle ne vaut que pour une école jamais convertie :
        // un établissement devenu client garde son accès, quelle que soit la
        // date d'essai restée dans son dossier.
        if ($this->statut === StatutEtablissement::EnAttente && $this->essaiExpire()) {
            return [
                'code' => 'essai_expire',
                'message' => sprintf(
                    "Votre période d'essai s'est terminée le %s. Vos données restent consultables et exportables ; contactez ColLyc pour activer votre abonnement.",
                    $this->essai_jusqua->format('d/m/Y'),
                ),
            ];
        }

        return null;
    }

    /**
     * Situation d'abonnement telle que l'école la voit.
     *
     * @return array<string, mixed>
     */
    public function resumeAbonnement(): array
    {
        return [
            'statut' => $this->statut->value,
            'statut_libelle' => $this->statut->label(),
            'acces_ecriture' => $this->statut->autoriseEcriture(),
            'raison' => $this->raisonEcritureRefusee(),
            'plan' => $this->plan->value,
            'plan_libelle' => $this->plan->label(),
            'essai_jusqua' => $this->essai_jusqua?->toDateString(),
            'essai_en_cours' => $this->essaiEnCours(),
            'essai_expire' => $this->essaiExpire(),
            'jours_essai_restants' => $this->joursEssaiRestants(),
            'abonnement_jusqua' => $this->abonnement_jusqua?->toDateString(),
            'abonnement_en_cours' => $this->abonnementEnCours(),
            'eleves_actifs' => $this->elevesActifs(),
            'plafond_eleves' => $this->limiteScolarite(),
            'places_restantes' => $this->placesRestantes(),
        ];
    }

    /**
     * URL publique du logo, `null` si l'école n'en a pas encore déposé.
     *
     * Le disque `public` sert les fichiers via le lien symbolique `/storage` :
     * c'est ce qu'une balise `<img>` du frontend attend.
     */
    public function logoUrl(): ?string
    {
        return FichierImage::url($this->logo_path);
    }

    /**
     * Logo encodé en data URI, pour l'en-tête des PDF.
     *
     * Dompdf est configuré sans accès distant (`isRemoteEnabled => false`) et
     * ne connaît pas le disque `public` : le seul moyen fiable d'y afficher le
     * logo est de l'embarquer dans le document.
     */
    public function logoDataUri(): ?string
    {
        return FichierImage::dataUri($this->logo_path);
    }

    /** URL publique du cachet de la direction, `null` s'il n'est pas déposé. */
    public function cachetUrl(): ?string
    {
        return FichierImage::url($this->cachet_path);
    }

    /** Cachet encodé en data URI, pour le bas des quittances PDF. */
    public function cachetDataUri(): ?string
    {
        return FichierImage::dataUri($this->cachet_path);
    }

    /** URL publique de la signature de la direction, `null` si absente. */
    public function signatureUrl(): ?string
    {
        return FichierImage::url($this->signature_path);
    }

    /** Signature encodée en data URI, pour le bas des quittances PDF. */
    public function signatureDataUri(): ?string
    {
        return FichierImage::dataUri($this->signature_path);
    }

    protected function casts(): array
    {
        return [
            'type' => TypeEtablissement::class,
            'statut' => StatutEtablissement::class,
            'plan' => PlanColLyc::class,
            'essai_jusqua' => 'date',
            'abonnement_jusqua' => 'date',
        ];
    }
}
