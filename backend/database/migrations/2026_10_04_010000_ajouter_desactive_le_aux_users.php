<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Désactivation d'un compte, plutôt que suppression.
     *
     * Un compte plateforme désactivé doit cesser de se connecter sans que ses
     * traces disparaissent : c'est lui qui a signé des changements d'abonnement,
     * et supprimer la ligne rendrait orphelins des actes qu'il faut pouvoir
     * attribuer. Un horodatage nullable dit quand la fermeture a été décidée,
     * et vaut `null` tant que le compte est ouvert.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('desactive_le')->nullable()->after('doit_changer_mot_de_passe');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('desactive_le');
        });
    }
};
