<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Dépenses de l'établissement : la sortie de caisse que le comptable doit
     * pouvoir justifier, distincte des frais scolaires (qui sont des recettes
     * attendues) et des paiements d'abonnement ColLyc (qui appartiennent à la
     * plateforme).
     */
    public function up(): void
    {
        Schema::create('depenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('etablissement_id')->constrained('etablissements')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('categorie', 40);
            $table->string('libelle', 150);
            $table->unsignedInteger('montant');
            $table->date('date_depense');
            $table->string('mode_paiement', 30)->default('especes');
            $table->string('reference', 100)->nullable();
            $table->timestamps();

            $table->index(['etablissement_id', 'date_depense']);
            $table->index(['etablissement_id', 'categorie']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('depenses');
    }
};
