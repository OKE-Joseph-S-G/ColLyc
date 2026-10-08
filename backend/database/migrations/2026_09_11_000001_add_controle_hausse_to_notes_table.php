<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notes', function (Blueprint $table) {
            $table->decimal('note_precedente', 5, 2)->nullable()
                ->comment('Dernière note saisie sur la même évaluation/origine : référence de la hausse');
            $table->text('justificatif')->nullable()
                ->comment('Justificatif obligatoire si la hausse dépasse +2 points');
            $table->string('statut', 20)->default('validee')
                ->comment('validee | en_attente | rejetee');
        });
    }

    public function down(): void
    {
        Schema::table('notes', function (Blueprint $table) {
            $table->dropColumn(['note_precedente', 'justificatif', 'statut']);
        });
    }
};
