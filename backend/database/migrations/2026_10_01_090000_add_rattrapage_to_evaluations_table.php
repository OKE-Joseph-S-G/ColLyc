<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Séance de rattrapage : autorise à planifier une évaluation un jour qui n'est pas
 * un jour de cours officiel (samedi de rattrapage, congé, vacances).
 *
 * Le booléen est nullable pour distinguer « non demandé » de « demandé » : une
 * évaluation créée sans précision reste soumise à la règle du jour de cours.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('evaluations', function (Blueprint $table): void {
            $table->boolean('rattrapage')->nullable()->after('date_evaluation');
        });
    }

    public function down(): void
    {
        Schema::table('evaluations', function (Blueprint $table): void {
            $table->dropColumn('rattrapage');
        });
    }
};
