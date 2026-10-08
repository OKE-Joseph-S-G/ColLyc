<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Date de la dernière publication de l'emploi du temps de la classe.
 *
 * L'emploi du temps est la source officielle des séances : la direction le
 * construit puis le publie, ce qui notifie les enseignants concernés. Cette
 * colonne permet à l'écran de direction d'afficher « publié le … » et au job
 * `PublierEdtJob` d'horodater la publication.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('classes', function (Blueprint $table): void {
            $table->timestamp('edt_publie_le')->nullable()->after('effectif_max');
        });
    }

    public function down(): void
    {
        Schema::table('classes', function (Blueprint $table): void {
            $table->dropColumn('edt_publie_le');
        });
    }
};
