<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ConfigSms extends Model
{
    public const ConfigurationId = 1;

    protected $table = 'config_sms';

    protected $fillable = [
        'driver',
        'sender',
        'onoff_token',
        'routesms_token',
        'smspartner_api_key',
        'prix_unitaire_fcfa',
        'commission_pourcentage',
        'solde_sms',
        'passeur',
        'passeur_public',
        'passeur_secret',
    ];

    protected function casts(): array
    {
        return [
            'prix_unitaire_fcfa' => 'integer',
            'commission_pourcentage' => 'integer',
            'solde_sms' => 'integer',
        ];
    }

    public static function configuration(): self
    {
        // Réutilise la ligne existante (quel que soit son id : après un reset de base,
        // l'auto-increment peut ne plus correspondre à ConfigurationId).
        $config = static::query()->first();
        if ($config !== null) {
            return $config;
        }

        return static::query()->create(['id' => self::ConfigurationId] + self::defauts());
    }

    public static function defauts(): array
    {
        return [
            'driver' => env('SMS_DRIVER', 'log'),
            'sender' => env('SMS_SENDER', 'ColLyc'),
            'onoff_token' => env('ONOFF_API_TOKEN'),
            'routesms_token' => env('ROUTESMS_TOKEN'),
            'smspartner_api_key' => env('SMSPARTNER_API_KEY'),
            'prix_unitaire_fcfa' => 0,
            'commission_pourcentage' => (int) env('SMS_COMMISSION_POURCENTAGE', 10),
            'solde_sms' => 0,
            'passeur' => env('FEDAPAY_SECRET_KEY') ? 'fedapay' : 'simulation',
            'passeur_public' => env('FEDAPAY_PUBLIC_KEY'),
            'passeur_secret' => env('FEDAPAY_SECRET_KEY'),
        ];
    }
}
