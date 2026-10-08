<?php

namespace App\Models;

use App\Enums\Sexe;
use App\Models\Concerns\AppartientAUnEtablissement;
use Database\Factories\EnseignantFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Enseignant extends Model
{
    /** @use HasFactory<EnseignantFactory> */
    use AppartientAUnEtablissement, HasFactory, SoftDeletes;

    protected $fillable = [
        'matricule',
        'nom',
        'prenoms',
        'sexe',
        'date_naissance',
        'telephone',
        'email',
        'diplome',
        'matiere_id',
        'etablissement_id',
        'user_id',
    ];

    /** @return BelongsTo<Etablissement, $this> */
    public function etablissement(): BelongsTo
    {
        return $this->belongsTo(Etablissement::class);
    }

    /** @return BelongsTo<Matiere, $this> */
    public function matiere(): BelongsTo
    {
        return $this->belongsTo(Matiere::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<ClasseMatiere, $this> */
    public function classeMatieres(): HasMany
    {
        return $this->hasMany(ClasseMatiere::class);
    }

    /** @return HasMany<Classe, $this> */
    public function classesPrincipales(): HasMany
    {
        return $this->hasMany(Classe::class, 'professeur_principal_id');
    }

    /** @return HasMany<EmploiDuTemps, $this> */
    public function emploiDuTemps(): HasMany
    {
        return $this->hasMany(EmploiDuTemps::class);
    }

    protected function casts(): array
    {
        return [
            'sexe' => Sexe::class,
            'date_naissance' => 'date',
        ];
    }

    /**
     * Adresse de connexion proposée à partir du nom, sans doublons :
     * « prenom.nom@gmail.com » (accents retirés, minuscules).
     */
    public static function proposerEmail(string $nom, string $prenoms): string
    {
        $local = Str::slug(trim($prenoms.' '.$nom), '.');

        return mb_strtolower($local).'@gmail.com';
    }
}
