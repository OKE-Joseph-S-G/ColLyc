<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Une demande de devis n'a ni montant, ni capture, ni mode de versement : le
     * tarif se négocie, rien n'a encore été versé, et le mode sera celui du
     * règlement effectif. Les trois colonnes deviennent donc facultatives.
     */
    public function up(): void
    {
        Schema::table('demandes_reabonnement', function (Blueprint $table): void {
            $table->unsignedBigInteger('montant_fcfa')->nullable()->change();
            $table->string('preuve_path')->nullable()->change();
            $table->string('mode_paiement')->nullable()->change();
        });
    }

    /**
     * Le retour à la règle d'origine ne peut pas se contenter de changer la
     * colonne : les lignes sans montant ni capture doivent d'abord être
     * supprimées, sinon MySQL refuse de resserrer la colonne.
     */
    public function down(): void
    {
        Schema::table('demandes_reabonnement', function (Blueprint $table): void {
            DB::table('demandes_reabonnement')
                ->whereNull('montant_fcfa')
                ->orWhereNull('preuve_path')
                ->orWhereNull('mode_paiement')
                ->delete();

            $table->unsignedBigInteger('montant_fcfa')->nullable(false)->change();
            $table->string('preuve_path')->nullable(false)->change();
            $table->string('mode_paiement')->nullable(false)->change();
        });
    }
};
