<?php

use App\Enums\PeriodeNonCoursType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('periodes_non_cours', function (Blueprint $table) {
            $table->id();
            $table->string('libelle');
            $table->enum('type', array_column(PeriodeNonCoursType::cases(), 'value'));
            $table->date('date_debut');
            $table->date('date_fin')->comment('Date incluse');
            $table->foreignId('annee_scolaire_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trimestre_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('jours_ouvres_inclus')->default(false)
                ->comment('Vrai si des jours ouvrés de la période restent des jours de cours');
            $table->timestamps();

            $table->index(['date_debut', 'date_fin']);
            $table->unique(['annee_scolaire_id', 'type', 'date_debut']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('periodes_non_cours');
    }
};
