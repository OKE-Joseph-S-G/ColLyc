<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Date d'une séance non récurrente (rattrapage, séance de rattrapage du samedi,
 * séance de récupération) : `emploi_du_temps.jour` décrit la grille hebdomadaire
 * et reste donc sans date, mais un créneau daté doit pouvoir être vérifié contre
 * le calendrier scolaire officiel.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('emploi_du_temps', function (Blueprint $table): void {
            $table->date('date')->nullable()->after('jour');
        });
    }

    public function down(): void
    {
        Schema::table('emploi_du_temps', function (Blueprint $table): void {
            $table->dropColumn('date');
        });
    }
};
