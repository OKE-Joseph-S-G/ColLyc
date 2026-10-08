<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cachet et signature de la direction, apposés au bas des quittances
     * remises aux familles. Nullables : une école peut émettre un reçu avant
     * d'avoir déposé ses images, et l'absence d'image ne doit pas bloquer
     * l'encaissement.
     */
    public function up(): void
    {
        Schema::table('etablissements', function (Blueprint $table) {
            $table->string('cachet_path')->nullable()->after('logo_path');
            $table->string('signature_path')->nullable()->after('cachet_path');
        });
    }

    public function down(): void
    {
        Schema::table('etablissements', function (Blueprint $table) {
            $table->dropColumn(['cachet_path', 'signature_path']);
        });
    }
};
