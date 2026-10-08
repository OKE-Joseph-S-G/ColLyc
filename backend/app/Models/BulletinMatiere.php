<?php

namespace App\Models;

use App\Models\Concerns\AppartientAUnEtablissementVia;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BulletinMatiere extends Model
{
    use AppartientAUnEtablissementVia;

    protected $fillable = [
        'bulletin_id',
        'matiere_id',
        'total_interros',
        'nb_interros',
        'moyenne_interros',
        'total_devoirs',
        'nb_devoirs',
        'moyenne_devoirs',
        'moyenne_matiere',
        'coefficient',
        'moyenne_ponderee',
        'rang_matiere',
        'appreciation',
        'est_conduite',
    ];

    /**
     * Cette table ne porte pas de colonne `etablissement_id` : elle appartient
     * à l'établissement de l'élève du bulletin.
     *
     * @return list<array{0: string, 1: class-string<Model>}>
     */
    public static function cheminVersEtablissement(): array
    {
        return static::via('bulletin_id', Bulletin::class);
    }

    /** @return BelongsTo<Bulletin, $this> */
    public function bulletin(): BelongsTo
    {
        return $this->belongsTo(Bulletin::class);
    }

    /** @return BelongsTo<Matiere, $this> */
    public function matiere(): BelongsTo
    {
        return $this->belongsTo(Matiere::class);
    }

    protected function casts(): array
    {
        return [
            'est_conduite' => 'boolean',
        ];
    }
}
