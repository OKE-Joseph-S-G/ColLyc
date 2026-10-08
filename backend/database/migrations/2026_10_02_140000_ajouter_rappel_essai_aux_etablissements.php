<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('etablissements', function (Blueprint $table): void {
            // Date du dernier rappel « votre essai se termine dans N jours ».
            // Elle rend le rappel unique : sans elle, la commande quotidienne
            // enverrait le même message sept fois à la même école.
            $table->date('essai_rapele_le')->nullable()->after('essai_jusqua');
        });
    }

    public function down(): void
    {
        Schema::table('etablissements', function (Blueprint $table): void {
            $table->dropColumn('essai_rapele_le');
        });
    }
};
