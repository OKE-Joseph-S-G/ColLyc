<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('classes', function (Blueprint $table) {
            $table->id();
            $table->string('nom', 50)->comment('Ex: 3ème A');
            $table->foreignId('niveau_id')->constrained()->restrictOnDelete();
            $table->foreignId('serie_id')->nullable()->constrained()->nullOnDelete()->comment('Uniquement pour le second cycle');
            $table->foreignId('etablissement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('annee_scolaire_id')->constrained('annee_scolaires')->cascadeOnDelete();
            $table->unsignedSmallInteger('effectif_max')->default(60);
            $table->unsignedBigInteger('professeur_principal_id')->nullable();
            $table->timestamps();

            $table->unique(['nom', 'etablissement_id', 'annee_scolaire_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('classes');
    }
};
