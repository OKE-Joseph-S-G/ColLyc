<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Le crédit SMS n'est plus acheté en ligne : le directeur verse sur un
     * compte ColLyc puis déclare son versement, et la plateforme attribue les
     * SMS. Deux colonnes manquent à ce récit : la référence que le directeur
     * donne pour être retrouvé (« OM 77123456 »), et le motif quand ColLyc
     * refuse faute de versement — sans lui, une demande refusée reste muette
     * et le directeur attend éternellement.
     */
    public function up(): void
    {
        Schema::table('sms_rechargements', function (Blueprint $table): void {
            $table->string('reference_versement', 60)->nullable()->after('passeur');
            $table->string('motif', 255)->nullable()->after('statut');
        });
    }

    public function down(): void
    {
        Schema::table('sms_rechargements', function (Blueprint $table): void {
            $table->dropColumn(['reference_versement', 'motif']);
        });
    }
};
