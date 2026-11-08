<?php

namespace App\Models;

use App\Enums\Role;
use App\Models\Concerns\AppartientAUnEtablissement;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use AppartientAUnEtablissement, HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'telephone',
        'etablissement_id',
        'doit_changer_mot_de_passe',
        'code_reinitialisation',
        'code_reinitialisation_expire_le',
        'code_reinitialisation_tentatives',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    public function etablissement(): BelongsTo
    {
        return $this->belongsTo(Etablissement::class);
    }

    /** Enfants liés manuellement au tuteur (pivot tuteur_eleves). */
    public function eleves(): BelongsToMany
    {
        return $this->belongsToMany(Eleve::class, 'tuteur_eleves')
            ->withTimestamps();
    }

    public function hasRole(Role $role): bool
    {
        return $this->role === $role;
    }

    /**
     * Admin de la plateforme SaaS : il supervise tous les collèges et n'est
     * rattaché à aucun établissement en particulier. C'est lui qui valide les
     * inscriptions, gère les abonnements et voit les métriques globales.
     *
     * Un compte d'école (directeur, censeur, comptable, enseignant, parent,
     * élève) est borné à son établissement, sans exception.
     */
    public function estAdminPlateforme(): bool
    {
        return $this->role === Role::SuperAdmin;
    }

    /**
     * Usager de l'école, destinataire du service plutôt que client de ColLyc.
     *
     * Les parents et les élèves n'ont pas souscrit d'abonnement : ils utilisent
     * l'école. C'est pourquoi un blocage d'abonnement ne les atteint pas, alors
     * qu'il atteint la direction. Un élève privé de ses résultats parce que son
     * collège n'a pas réglé sa facture n'aurait aucun recours.
     */
    public function estUsagerDeLEcole(): bool
    {
        return $this->role === Role::Parent || $this->role === Role::Eleve;
    }

    /**
     * Personnel de l'établissement : ses comptes font partie de l'abonnement.
     */
    public function estPersonnelDeLEcole(): bool
    {
        return in_array($this->role, [Role::Directeur, Role::Censeur, Role::Comptable, Role::Enseignant], true);
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'doit_changer_mot_de_passe' => 'boolean',
            'desactive_le' => 'datetime',
            'email_modifie_le' => 'datetime',
            'code_reinitialisation_expire_le' => 'datetime',
            'code_reinitialisation_tentatives' => 'integer',
        ];
    }
}
