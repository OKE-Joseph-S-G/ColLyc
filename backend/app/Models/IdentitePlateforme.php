<?php

namespace App\Models;

use App\Services\FichierImage;
use Illuminate\Database\Eloquent\Model;

/**
 * Identité visuelle de ColLyc sur les documents que la plateforme émet
 * elle-même (reçu d'abonnement) : le cachet et la signature de ColLyc.
 *
 * Réglage global : il n'y a qu'un ColLyc, donc une seule ligne. `courant()` la
 * crée à la première lecture plutôt que de dépendre d'un seeder, pour qu'un
 * environnement neuf puisse produire un reçu sans étape de préparation.
 */
class IdentitePlateforme extends Model
{
    protected $table = 'identites_plateforme';

    protected $fillable = [
        'cachet_path',
        'signature_path',
    ];

    /** La ligne unique de réglage, créée si elle n'existe pas encore. */
    public static function courant(): self
    {
        return static::query()->firstOrCreate([]);
    }

    /** URL publique du cachet ColLyc, `null` s'il n'est pas déposé. */
    public function cachetUrl(): ?string
    {
        return FichierImage::url($this->cachet_path);
    }

    /** Cachet ColLyc en data URI, pour le reçu d'abonnement PDF. */
    public function cachetDataUri(): ?string
    {
        return FichierImage::dataUri($this->cachet_path);
    }

    /** URL publique de la signature ColLyc, `null` si absente. */
    public function signatureUrl(): ?string
    {
        return FichierImage::url($this->signature_path);
    }

    /** Signature ColLyc en data URI, pour le reçu d'abonnement PDF. */
    public function signatureDataUri(): ?string
    {
        return FichierImage::dataUri($this->signature_path);
    }
}
