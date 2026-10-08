<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enseignants', function (Blueprint $table) {
            $table->foreignId('matiere_id')->nullable()->after('diplome')->constrained('matieres')->nullOnDelete();
        });

        // Rétro-affectation : chaque enseignant hérite de la première matière qu'il enseigne déjà.
        DB::statement(<<<'SQL'
            UPDATE enseignants e
            SET matiere_id = (
                SELECT cm.matiere_id
                FROM classe_matieres cm
                WHERE cm.enseignant_id = e.id
                  AND cm.matiere_id IS NOT NULL
                ORDER BY cm.id
                LIMIT 1
            )
            WHERE e.matiere_id IS NULL
              AND EXISTS (
                  SELECT 1 FROM classe_matieres cm2
                  WHERE cm2.enseignant_id = e.id
                    AND cm2.matiere_id IS NOT NULL
              )
        SQL);
    }

    public function down(): void
    {
        Schema::table('enseignants', function (Blueprint $table) {
            $table->dropConstrainedForeignId('matiere_id');
        });
    }
};
