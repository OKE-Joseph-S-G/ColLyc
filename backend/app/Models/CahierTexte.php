<?php

namespace App\Models;

use App\Models\Concerns\AppartientAUnEtablissementVia;
use Database\Factories\CahierTexteFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CahierTexte extends Model
{
    /** @use HasFactory<CahierTexteFactory> */
    use AppartientAUnEtablissementVia, HasFactory;

    protected $guarded = [];

    /**
     * Cette table ne porte pas de colonne `etablissement_id` : elle appartient
     * à l'établissement de la classe.
     *
     * @return list<array{0: string, 1: class-string<Model>}>
     */
    public static function cheminVersEtablissement(): array
    {
        return static::viaClasse('classe_id');
    }

    /** @return BelongsTo<Classe, $this> */
    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    /** @return BelongsTo<Matiere, $this> */
    public function matiere(): BelongsTo
    {
        return $this->belongsTo(Matiere::class);
    }

    /** @return BelongsTo<User, $this> */
    public function prof(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    protected function casts(): array
    {
        return [
            'date_cours' => 'date',
        ];
    }
}
