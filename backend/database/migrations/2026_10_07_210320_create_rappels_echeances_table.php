<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('rappels_echeances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('frais_id')->constrained('frais')->cascadeOnDelete();
            $table->foreignId('eleve_id')->constrained('eleves')->cascadeOnDelete();
            // 'j7', 'j1' ou 'j0' : le rappel du jour même s'écrit 'j0'.
            $table->string('delai', 10);
            $table->string('canal', 10)->default('sms');
            $table->string('statut', 20)->default('envoye');
            $table->string('destinataire', 30)->nullable();
            $table->timestamps();

            // Un même rappel ne part qu'une seule fois : la commande tourne tous
            // les jours, l'unicité est la garantie contre les doublons.
            $table->unique(['frais_id', 'eleve_id', 'delai']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('rappels_echeances');
    }
};
