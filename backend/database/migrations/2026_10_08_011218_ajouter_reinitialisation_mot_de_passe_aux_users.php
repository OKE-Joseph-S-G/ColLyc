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
        Schema::table('users', function (Blueprint $table): void {
            $table->string('code_reinitialisation', 12)->nullable()->after('doit_changer_mot_de_passe');
            $table->timestamp('code_reinitialisation_expire_le')->nullable()->after('code_reinitialisation');
            $table->unsignedTinyInteger('code_reinitialisation_tentatives')
                ->default(0)
                ->after('code_reinitialisation_expire_le');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['code_reinitialisation', 'code_reinitialisation_expire_le', 'code_reinitialisation_tentatives']);
        });
    }
};
