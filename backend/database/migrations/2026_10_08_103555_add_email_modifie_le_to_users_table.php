<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Marqueur du changement d'email depuis le profil : permet à la direction
     * de remarquer qu'un compte (enseignant, censeur, parent) a modifié son
     * adresse, sans avoir à la maintenir à la main.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('email_modifie_le')->nullable()->after('email');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('email_modifie_le');
        });
    }
};
