<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bulletins', function (Blueprint $table) {
            // Moyenne du semestre précédent (Sem 1), rappelée sur le bulletin du Sem 2
            $table->decimal('moyenne_semestre_precedent', 5, 2)->nullable()->after('moyenne_generale');
            // Moyenne annuelle = [(Moy.Sem1 × 1) + (Moy.Sem2 × 2)] / 3
            $table->decimal('moyenne_annuelle', 5, 2)->nullable()->after('moyenne_semestre_precedent');
            // Rang basé sur la moyenne annuelle (uniquement sur le Semestre 2)
            $table->unsignedSmallInteger('rang_annuel')->nullable()->after('rang');
            // Décision annuelle automatique basée sur la moyenne annuelle
            $table->string('decision_annuelle')->nullable()->after('decision');
        });
    }

    public function down(): void
    {
        Schema::table('bulletins', function (Blueprint $table) {
            $table->dropColumn([
                'moyenne_semestre_precedent',
                'moyenne_annuelle',
                'rang_annuel',
                'decision_annuelle',
            ]);
        });
    }
};
