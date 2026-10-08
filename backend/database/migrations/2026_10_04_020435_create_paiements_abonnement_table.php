<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('paiements_abonnement', function (Blueprint $table) {
            $table->id();
            $table->foreignId('etablissement_id')->constrained('etablissements')->cascadeOnDelete();

            // Le plan et la période sont figés sur le reçu : un changement
            // tarifaire ultérieur ne doit pas réécrire ce qu'une école a payé.
            $table->string('plan', 30);
            $table->string('periode', 20);
            $table->unsignedBigInteger('montant_fcfa');

            $table->date('date_paiement');
            $table->date('periode_debut');
            $table->date('periode_fin');

            $table->string('mode_paiement', 30)->default('especes');
            $table->string('reference', 100)->nullable();
            $table->string('recu_numero', 30)->nullable()->unique();
            $table->string('note', 255)->nullable();

            // Qui, côté ColLyc, a encaissé : sans cette colonne, un reçu
            // contesté ne renvoie à personne.
            $table->foreignId('enregistre_par')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('paiements_abonnement');
    }
};
