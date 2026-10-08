<?php

namespace App\Models;

use App\Models\Concerns\AppartientAUnEtablissement;
use App\Services\ContexteEtablissement;
use Illuminate\Database\Eloquent\Model;

class ConfigSms extends Model
{
    use AppartientAUnEtablissement;

    protected $table = 'config_sms';

    protected $fillable = [
        'etablissement_id',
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

    /**
     * Configuration SMS de l'école du compte connecté.
     *
     * Elle était portée par une ligne unique d'id 1, partagée par tous les
     * collèges : même solde, mêmes jetons fournisseur, même commission. La
     * recharge payée par une école alimentait le compte SMS de toutes les
     * autres. Une ligne par établissement, résolue à la demande.
     */
    public static function configuration(): self
    {
        return static::query()->firstOrCreate(
            ['etablissement_id' => static::etablissementCible()],
            static::defauts(),
        );
    }

    /**
     * Configuration d'une école précise, créée à la demande.
     *
     * La plateforme crédite le solde d'un collège sans y être connectée :
     * `configuration()` résoudrait alors « l'école courante », c'est-à-dire la
     * première de la table, et laisserait un client payer pour un autre. Le
     * chemin passe par le demandeur de la recharge, jamais par le contexte.
     */
    public static function deLEtablissement(int $etablissementId): self
    {
        return static::query()->firstOrCreate(
            ['etablissement_id' => $etablissementId],
            static::defauts(),
        );
    }

    /**
     * École dont on lit la configuration : celle du compte connecté ; à défaut,
     * la première de la base, pour les seeders et les traitements console qui
     * n'ont pas de compte connecté.
     */
    protected static function etablissementCible(): ?int
    {
        return ContexteEtablissement::etablissementId()
            ?? Etablissement::query()->value('id');
    }

    public static function defauts(): array
    {
        // Ni le tarif ni le solde ne se devinent : la plateforme les fixe. Le
        // prix par défaut est nul, ce qui bloque toute demande de crédit tant
        // que ColLyc n'a pas attribué un tarif à l'école.
        return [
            'driver' => env('SMS_DRIVER', 'log'),
            'sender' => env('SMS_SENDER', 'ColLyc'),
            'onoff_token' => env('ONOFF_API_TOKEN'),
            'routesms_token' => env('ROUTESMS_TOKEN'),
            'smspartner_api_key' => env('SMSPARTNER_API_KEY'),
            'prix_unitaire_fcfa' => 0,
            'solde_sms' => 0,
        ];
    }
}
