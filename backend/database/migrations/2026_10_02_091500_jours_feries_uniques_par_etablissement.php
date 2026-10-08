<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Les jours fériés sont.unique par date, à l'échelle de toute la base.
 *
 * Le calendrier officiel béninois est le même pour tous les collèges, la
 * contrainte avait donc l'air d'être une simplification bénigne. Mais dès qu'une
 * direction ajoute une fête propre à son établissement — rentrée en dreadlocks,
 * lundi de rentrée décalée, fête locale — elle bloque tous les autres collèges
 * sur cette date : l'insertion échoue sur une clé qui appartient à une école
 * tierce, avec un message qui ne désigne aucun des deux Establishment.
 *
 * La contrainte devient ce qu'elle aurait toujours dû être : un jour férié est
 * unique *par établissement*.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('jours_feries', function (Blueprint $table): void {
            $table->dropUnique('jours_feries_date_unique');
            $table->unique(['etablissement_id', 'date'], 'jours_feries_etablissement_id_date_unique');
        });
    }

    public function down(): void
    {
        Schema::table('jours_feries', function (Blueprint $table): void {
            $table->dropUnique('jours_feries_etablissement_id_date_unique');
            $table->unique('date', 'jours_feries_date_unique');
        });
    }
};
