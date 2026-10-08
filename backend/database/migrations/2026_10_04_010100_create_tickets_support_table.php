<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Demandes de support ouvertes par les écoles et traitées par ColLyc.
     *
     * La réponse est stockée sur le ticket (`reponse`, `reponse_auteur_id`,
     * `repondu_le`) plutôt que dans une table de messages : à ce stade, un
     * échange = une réponse du support, et une table de fils complète serait
     * une infrastructure sans contenu. Le passage à un vrai fil de discussion
     * se fera le jour où une réponse ne suffira plus.
     */
    public function up(): void
    {
        Schema::create('tickets_support', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('etablissement_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('auteur_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('sujet');
            $table->text('message');
            $table->string('priorite')->default('normale');
            $table->string('statut')->default('ouvert');
            $table->text('reponse')->nullable();
            $table->foreignId('reponse_auteur_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('repondu_le')->nullable();
            $table->timestamps();

            // File de traitement : les demandes actives, les plus anciennes
            // d'abord. C'est la seule requête que fait le support au quotidien.
            $table->index(['statut', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tickets_support');
    }
};
