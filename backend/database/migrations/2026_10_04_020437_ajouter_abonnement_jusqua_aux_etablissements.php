<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Date de fin d'abonnement payant, distincte de la fin d'essai.
     *
     * `essai_jusqua` raconte l'histoire commerciale (depuis quand l'école est
     * connue) et n'est jamais effacé ; `abonnement_jusqua` dit jusqu'à quand
     * elle a payé. Mélanger les deux empêcherait de savoir si une école est
     * encore couverte après avoir été cliente.
     */
    public function up(): void
    {
        Schema::table('etablissements', function (Blueprint $table) {
            $table->date('abonnement_jusqua')->nullable()->after('essai_jusqua');
        });
    }

    public function down(): void
    {
        Schema::table('etablissements', function (Blueprint $table) {
            $table->dropColumn('abonnement_jusqua');
        });
    }
};
