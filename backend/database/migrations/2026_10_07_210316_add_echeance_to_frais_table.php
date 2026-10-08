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
        Schema::table('frais', function (Blueprint $table) {
            // Date à laquelle ce frais devient exigible : c'est elle qui déclenche
            // les rappels J-7, J-1 et J. Nullable : les frais déjà en circulation
            // n'ont pas d'échéance et ne déclenchent donc aucun rappel.
            $table->date('echeance')->nullable()->after('obligatoire');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('frais', function (Blueprint $table) {
            $table->dropColumn('echeance');
        });
    }
};
