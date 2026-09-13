<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BulletinMatiere extends Model
{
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
