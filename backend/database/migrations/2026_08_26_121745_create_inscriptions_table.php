<?php

use App\Enums\StatutInscription;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('eleve_id')->constrained()->cascadeOnDelete();
            $table->foreignId('classe_id')->constrained()->restrictOnDelete();
            $table->foreignId('annee_scolaire_id')->constrained('annee_scolaires')->restrictOnDelete();
            $table->date('date_inscription');
            $table->enum('statut', array_column(StatutInscription::cases(), 'value'))->default(StatutInscription::Actif->value);
            $table->timestamps();

            $table->unique(['eleve_id', 'annee_scolaire_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inscriptions');
    }
};
