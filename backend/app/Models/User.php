<?php

namespace App\Models;

use App\Enums\Role;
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
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'telephone',
        'etablissement_id',
        'doit_changer_mot_de_passe',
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

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'doit_changer_mot_de_passe' => 'boolean',
        ];
    }
}
