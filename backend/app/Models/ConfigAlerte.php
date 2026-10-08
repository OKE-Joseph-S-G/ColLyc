<?php

namespace App\Models;

use App\Models\Concerns\AppartientAUnEtablissement;
use App\Services\ContexteEtablissement;
use Illuminate\Database\Eloquent\Model;

class ConfigAlerte extends Model
{
    use AppartientAUnEtablissement;

    protected $table = 'config_alertes';

    protected $fillable = [
        'etablissement_id',
        'seuil_moyenne',
        'seuil_conduite',
        'seuil_absences',
        'notifier_absences',
        'notifier_decrochage',
        'canal',
        'actif',
    ];

    protected function casts(): array
    {
        return [
            'seuil_moyenne' => 'float',
            'seuil_conduite' => 'float',
            'seuil_absences' => 'integer',
            'notifier_absences' => 'boolean',
            'notifier_decrochage' => 'boolean',
            'actif' => 'boolean',
        ];
    }

    /**
     * Seuils d'alerte de l'école du compte connecté.
     *
     * Partagés par une ligne unique d'id 1, ils aujourd'hui les réglages de tous
     * les collèges : un seuil de décrochage choisi par une direction s'imposait
     * à toutes les autres. Une ligne par établissement.
     */
    public static function configuration(): self
    {
        return static::query()->firstOrCreate(
            ['etablissement_id' => static::etablissementCible()],
            self::defauts(),
        );
    }

    /**
     * École dont on lit la configuration : celle du compte connecté ; à défaut,
     * la première de la base, pour les seeders et les traitements console.
     */
    protected static function etablissementCible(): ?int
    {
        return ContexteEtablissement::etablissementId()
            ?? Etablissement::query()->value('id');
    }

    public static function defauts(): array
    {
        return [
            'seuil_moyenne' => 10,
            'seuil_conduite' => 8,
            'seuil_absences' => 3,
            'notifier_absences' => true,
            'notifier_decrochage' => true,
            'canal' => 'sms',
            'actif' => false,
        ];
    }
}
