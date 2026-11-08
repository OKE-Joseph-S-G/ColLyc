<?php

namespace App\Models;

use App\Enums\CategorieDepense;
use App\Models\Concerns\AppartientAUnEtablissement;
use Database\Factories\DepenseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Sortie de caisse enregistrée par l'école.
 *
 * La dépense porte directement son `etablissement_id` : elle n'est pas la
 * contrepartie d'un élève, et le comptable doit pouvoir la consulter même si
 * l'élève concerné a quitté l'établissement.
 */
class Depense extends Model
{
    /** @use HasFactory<DepenseFactory> */
    use AppartientAUnEtablissement, HasFactory;

    protected $fillable = [
        'etablissement_id',
        'user_id',
        'categorie',
        'libelle',
        'montant',
        'date_depense',
        'mode_paiement',
        'reference',
    ];

    /** @return BelongsTo<Etablissement, $this> */
    public function etablissement(): BelongsTo
    {
        return $this->belongsTo(Etablissement::class);
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    protected function casts(): array
    {
        return [
            'categorie' => CategorieDepense::class,
            'date_depense' => 'date',
            'montant' => 'integer',
        ];
    }
}
