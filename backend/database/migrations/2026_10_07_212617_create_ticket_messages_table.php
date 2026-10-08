<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('ticket_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained('tickets_support')->cascadeOnDelete();
            $table->foreignId('auteur_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('role_auteur', 20)->nullable();
            $table->text('contenu');
            $table->timestamp('created_at')->nullable();
        });

        // Les réponses déjà saisies avant le fil de discussion deviennent le
        // premier message de celui-ci, sans détruire les colonnes historiques.
        DB::table('tickets_support')
            ->select(['id', 'reponse', 'reponse_auteur_id', 'repondu_le'])
            ->whereNotNull('reponse')
            ->where('reponse', '<>', '')
            ->orderBy('id')
            ->each(function (object $ticket): void {
                if ($ticket->repondu_le === null && $ticket->reponse_auteur_id === null) {
                    $ticket->repondu_le = now();
                }

                DB::table('ticket_messages')->insert([
                    'ticket_id' => $ticket->id,
                    'auteur_id' => $ticket->reponse_auteur_id,
                    'role_auteur' => 'plateforme',
                    'contenu' => $ticket->reponse,
                    'created_at' => $ticket->repondu_le ?? now(),
                ]);
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ticket_messages');
    }
};
