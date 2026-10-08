<?php

namespace App\Models;

use App\Enums\Sexe;
use App\Models\Concerns\AppartientAUnEtablissement;
use Database\Factories\EleveFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Eleve extends Model
{
    /** @use HasFactory<EleveFactory> */
    use AppartientAUnEtablissement, HasFactory, SoftDeletes;

    protected $fillable = [
        'matricule',
        'nom',
        'prenoms',
        'sexe',
        'date_naissance',
        'lieu_naissance',
        'nationalite',
        'adresse',
        'photo_path',
        'tuteur_nom',
        'tuteur_telephone',
        'tuteur_email',
        'user_id',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Tuteurs (comptes parents) liés manuellement via le pivot tuteur_eleves. */
    public function tuteurs(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'tuteur_eleves')
            ->withTimestamps();
    }

    /** @return HasMany<Inscription, $this> */
    public function inscriptions(): HasMany
    {
        return $this->hasMany(Inscription::class);
    }

    /** @return HasMany<Paiement, $this> */
    public function paiements(): HasMany
    {
        return $this->hasMany(Paiement::class);
    }

    protected function casts(): array
    {
        return [
            'sexe' => Sexe::class,
            'date_naissance' => 'date',
        ];
    }
}
