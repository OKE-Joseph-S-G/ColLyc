<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('changements_abonnement', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('etablissement_id')->constrained()->cascadeOnDelete();

            // L'état avant et après, et non seulement l'état final : sans
            // l'ancien, impossible de dire si un blocage a été levé ou si un
            // client vient d'être facturé deux fois pour la même période.
            $table->string('statut_avant');
            $table->string('statut_apres');
            $table->string('plan_avant');
            $table->string('plan_apres');
            $table->date('essai_jusqua_avant')->nullable();
            $table->date('essai_jusqua_apres')->nullable();

            // Le motif est la seule chose qui restera lisible dans six mois,
            // quand personne ne se souvient du dossier. Obligatoire à l'écriture
            // d'un statut, il est donc conservé tel quel.
            $table->text('motif')->nullable();

            $table->foreignId('auteur_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // Historique d'une école : toujours les événements les plus
            // récents, toujours d'une seule école.
            $table->index(['etablissement_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('changements_abonnement');
    }
};
