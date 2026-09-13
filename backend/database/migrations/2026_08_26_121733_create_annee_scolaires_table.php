<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('annee_scolaires', function (Blueprint $table) {
            $table->id();
            $table->string('libelle', 15)->unique()->comment('Ex: 2025-2026');
            $table->date('date_debut');
            $table->date('date_fin');
            $table->boolean('active')->default(false);
            $table->timestamps();
        });

        Schema::create('trimestres', function (Blueprint $table) {
            $table->id();
            $table->foreignId('annee_scolaire_id')->constrained('annee_scolaires')->cascadeOnDelete();
            $table->unsignedTinyInteger('numero')->comment('1, 2 ou 3');
            $table->date('date_debut');
            $table->date('date_fin');
            $table->boolean('actif')->default(false);
            $table->timestamps();

            $table->unique(['annee_scolaire_id', 'numero']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trimestres');
        Schema::dropIfExists('annee_scolaires');
    }
};
