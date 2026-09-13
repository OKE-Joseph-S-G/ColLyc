<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Marge en % que la direction conserve sur chaque recharge (invisible pour le client).
     */
    public function up(): void
    {
        Schema::table('config_sms', function (Blueprint $table) {
            $table->unsignedInteger('commission_pourcentage')->default(0)->after('passeur_secret');
        });
    }

    public function down(): void
    {
        Schema::table('config_sms', function (Blueprint $table) {
            $table->dropColumn('commission_pourcentage');
        });
    }
};
