<?php

use App\Enums\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ajoute le rôle comptable à la colonne ENUM des utilisateurs.
     *
     * La colonne a été créée à partir de `Role::cases()` : sur une base neuve,
     * elle contient déjà le rôle. Cette migration ne sert donc qu'aux bases
     * existantes, dont l'ENUM a été figé avant l'apparition du comptable.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', array_column(Role::cases(), 'value'))->change();
        });
    }

    public function down(): void
    {
        $roles = array_values(array_filter(
            array_column(Role::cases(), 'value'),
            static fn (string $role): bool => $role !== Role::Comptable->value,
        ));

        Schema::table('users', function (Blueprint $table) use ($roles) {
            $table->enum('role', $roles)->change();
        });
    }
};
