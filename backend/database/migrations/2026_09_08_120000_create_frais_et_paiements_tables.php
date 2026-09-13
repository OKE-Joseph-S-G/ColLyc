<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('frais', function (Blueprint $table) {
            $table->id();
            $table->string('libelle');
            $table->unsignedBigInteger('montant');
            $table->foreignId('annee_scolaire_id')->constrained('annee_scolaires')->restrictOnDelete();
            $table->foreignId('trimestre_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('obligatoire')->default(true);
            $table->timestamps();
        });

        Schema::create('paiements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('eleve_id')->constrained()->cascadeOnDelete();
            $table->foreignId('frais_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('montant');
            $table->date('date_paiement');
            $table->string('mode_paiement', 30)->default('especes');
            $table->string('reference', 100)->nullable();
            $table->string('recu_numero', 30)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('paiements');
        Schema::dropIfExists('frais');
    }
};
