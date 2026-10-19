<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cadre la modification des notes : date limite annuelle (avec le mode de
     * blocage choisi par la direction) et pièces justificatives des hausses et
     * baisses significatives.
     */
    public function up(): void
    {
        Schema::table('annee_scolaires', function (Blueprint $table) {
            // Fenêtre relative : une note reste modifiable N semaines après sa
            // saisie (le temps des réclamations), puis se verrouille.
            $table->unsignedSmallInteger('delai_modification_notes_semaines')->default(2)->after('date_fin');
            // Garde-fou absolu optionnel : au-delà de cette date, plus aucune
            // modification (ex. clôture de fin d'année). Nulle = pas de limite fixe.
            $table->date('date_limite_modification_notes')->nullable()->after('delai_modification_notes_semaines');
            $table->string('blocage_notes', 20)->default('tous')->after('date_limite_modification_notes');
        });

        Schema::create('note_justificatifs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evaluation_id')->constrained('evaluations')->cascadeOnDelete();
            $table->foreignId('depose_par')->nullable()->constrained('users')->nullOnDelete();

            // La pièce (photo de la feuille d'interro ou du devoir, scan, PDF)
            // vit sur le disque privé : elle n'a pas d'URL publique et n'est
            // servie qu'à la direction, via une route protégée.
            $table->string('chemin');
            $table->string('nom_original', 255)->nullable();
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('taille')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('note_justificatifs');

        Schema::table('annee_scolaires', function (Blueprint $table) {
            $table->dropColumn(['delai_modification_notes_semaines', 'date_limite_modification_notes', 'blocage_notes']);
        });
    }
};
