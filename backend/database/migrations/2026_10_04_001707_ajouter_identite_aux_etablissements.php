<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Identité officielle d'un établissement, telle qu'elle figure sur les
     * documents remis aux familles (bulletins, reçus).
     *
     * Tous les champs sont nullables : une école existe dès son inscription,
     * avant d'avoir renseigné son sigle ou son numéro d'agrément. `logo_path`
     * existe déjà depuis la création de la table ; cette migration n'ajoute
     * que l'encre.
     */
    public function up(): void
    {
        Schema::table('etablissements', function (Blueprint $table) {
            $table->string('sigle', 30)->nullable()->after('nom');
            $table->string('rccm', 50)->nullable()->after('email');
            $table->string('ineps', 50)->nullable()->after('rccm');
            $table->string('entete', 255)->nullable()->after('ineps');
        });
    }

    public function down(): void
    {
        Schema::table('etablissements', function (Blueprint $table) {
            $table->dropColumn(['sigle', 'rccm', 'ineps', 'entete']);
        });
    }
};
