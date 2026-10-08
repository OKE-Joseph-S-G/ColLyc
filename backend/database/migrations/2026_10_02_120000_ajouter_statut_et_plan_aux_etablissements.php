<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('etablissements', function (Blueprint $table): void {
            $table->string('statut')->default('en_attente')->after('devise');
            $table->string('plan')->default('decouverte')->after('statut');
            $table->date('essai_jusqua')->nullable()->after('plan');

            // L'administration plateforme trie la flotte par statut pour
            // relancer les écoles en retard de paiement.
            $table->index('statut');
        });

        // Les écoles déjà en base précèdent l'abonnement : ce sont des clients
        // existants, pas des inscriptions à valider. Les laisser en attente les
        // ferait passer pour des essais à surveiller ; leur offrir un essai de
        // 30 jours de plus serait une cadeau commercial non prévu.
        DB::table('etablissements')->update(['statut' => 'actif']);
    }

    public function down(): void
    {
        Schema::table('etablissements', function (Blueprint $table): void {
            $table->dropIndex(['statut']);
            $table->dropColumn(['statut', 'plan', 'essai_jusqua']);
        });
    }
};
