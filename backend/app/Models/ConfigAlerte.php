<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ConfigAlerte extends Model
{
    public const ConfigurationId = 1;

    protected $table = 'config_alertes';

    protected $fillable = [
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

    public static function configuration(): self
    {
        return static::query()->firstOrCreate(
            ['id' => self::ConfigurationId],
            self::defauts()
        );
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
