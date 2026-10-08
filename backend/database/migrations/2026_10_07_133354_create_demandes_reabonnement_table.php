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
        Schema::create('demandes_reabonnement', function (Blueprint $table) {
            $table->id();
            $table->foreignId('etablissement_id')->constrained('etablissements')->cascadeOnDelete();
            $table->foreignId('auteur_id')->nullable()->constrained('users')->nullOnDelete();

            $table->string('plan', 30);
            $table->string('periode', 20);
            $table->unsignedBigInteger('montant_fcfa');
            $table->string('mode_paiement', 30)->default('mobile_money');
            $table->string('reference_transfert', 100)->nullable();
            $table->string('note', 255)->nullable();

            // La capture de la notification de transfert est la pièce qui justifie
            // la demande : elle est obligatoire à la création et rangée sur le
            // disque privé, jamais exposée par une URL publique.
            $table->string('preuve_path');

            $table->string('statut', 20)->default('en_attente')->index();
            $table->foreignId('traite_par')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('traite_le')->nullable();
            $table->string('motif_rejet', 255)->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('demandes_reabonnement');
    }
};
