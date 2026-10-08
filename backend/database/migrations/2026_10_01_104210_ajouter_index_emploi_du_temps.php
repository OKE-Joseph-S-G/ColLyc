<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Index de lecture de la grille : l'écran de direction filtre par classe puis
 * affiche les créneaux triés par jour et heure de début ; la détection de
 * conflits (classe / enseignant / salle) parcourt les mêmes axes.
 *
 * Aucune contrainte d'unicité n'est ajoutée : deux créneaux peuvent partager la
 * même heure de début tant qu'ils ne se chevauchent pas (10:00-11:00 et
 * 10:00-10:30 sont incompatibles, mais 10:00-10:30 et 10:30-11:00 sont
 * adjacents). Le non-chevauchement est vérifié en base de données par
 * `App\Services\ConflitsEmploiDuTemps`, qui produit un message exploitable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('emploi_du_temps', function (Blueprint $table): void {
            $table->index(['classe_id', 'jour', 'heure_debut'], 'emploi_du_temps_classe_jour_debut_index');
            $table->index(['enseignant_id', 'jour', 'heure_debut'], 'emploi_du_temps_enseignant_jour_debut_index');
            $table->index('date', 'emploi_du_temps_date_index');
        });
    }

    public function down(): void
    {
        Schema::table('emploi_du_temps', function (Blueprint $table): void {
            $table->dropIndex('emploi_du_temps_classe_jour_debut_index');
            $table->dropIndex('emploi_du_temps_enseignant_jour_debut_index');
            $table->dropIndex('emploi_du_temps_date_index');
        });
    }
};
