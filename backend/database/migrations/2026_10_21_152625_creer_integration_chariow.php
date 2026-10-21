<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Intégration Chariow : produits-licences vendus sur la boutique, paiements
     * en ligne et Pulses (webhooks) qui ramènent chaque vente jusqu'à l'école.
     *
     * Chariow reste la source de vérité du paiement ; ColLyc garde ici le strict
     * nécessaire pour (1) savoir quel produit correspond à quel plan, (2) relier
     * un paiement entrant à l'école qui l'a déclenché, et (3) ne jamais traiter
     * deux fois le même Pulse.
     */
    public function up(): void
    {
        // Correspondance plan ColLyc + période → produit-licence Chariow.
        // Une ligne par produit créé dans la boutique : c'est ce qui permet de
        // générer un lien de paiement sans coder en dur des identifiants.
        Schema::create('chariow_produits', function (Blueprint $table) {
            $table->id();
            $table->string('plan', 30);
            $table->string('periode', 20);
            $table->string('chariow_product_id')->unique();
            $table->string('nom_boutique')->nullable();
            $table->boolean('actif')->default(true);
            $table->timestamps();

            // Un plan ne peut viser qu'un seul produit par période : deux liens
            // différents pour la même offre rendraient la facturation imprévisible.
            $table->unique(['plan', 'periode']);
        });

        // Tentative de paiement en ligne initiée depuis ColLyc.
        //
        // Chariow ne connaît pas nos identifiants internes : on pose donc une
        // référence (`reference`) que l'on retrouve dans le Pulse de vente, et
        // c'est par elle que la vente se rattache à l'école. Garder aussi
        // l'identifiant de transaction Chariow permet de rapprocher les deux.
        Schema::create('chariow_checkouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('etablissement_id')->constrained('etablissements')->cascadeOnDelete();
            $table->foreignId('utilisateur_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('chariow_produit_id')->nullable()->constrained('chariow_produits')->nullOnDelete();

            $table->string('reference')->unique();
            $table->string('plan', 30);
            $table->string('periode', 20);
            $table->unsignedInteger('montant_fcfa');

            $table->string('url_paiement', 2048)->nullable();
            $table->string('chariow_transaction_id')->nullable()->index();
            $table->string('statut', 20)->default('en_attente');

            $table->timestamp('expire_le')->nullable();
            $table->timestamp('paye_le')->nullable();
            $table->timestamps();
        });

        // Pulse reçu de Chariow : journal d'audit et clé d'idempotence.
        //
        // `delivery_id` est unique : Chariow peut réémettre un Pulse tant qu'il
        // n'a pas reçu de 200, et rejouer un encaissement doublerait la couverture
        // de l'école. Le corps brut est conservé pour pouvoir rejouer un Pulse en
        // cas de bug, sans dépendre du fait que Chariow le réémette.
        Schema::create('chariow_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('delivery_id')->unique();
            $table->string('pulse_id')->nullable()->index();
            $table->string('event', 60)->index();
            $table->json('payload');
            $table->foreignId('etablissement_id')->nullable()->constrained('etablissements')->nullOnDelete();
            $table->timestamp('traite_le')->nullable();
            $table->string('erreur', 500)->nullable();
            $table->timestamps();
        });

        Schema::table('etablissements', function (Blueprint $table) {
            // Coordonnées du client côté Chariow, pour préremplir un prochain
            // paiement et rapprocher un client Chariow de son école.
            $table->string('chariow_customer_id')->nullable()->after('abonnement_jusqua');
            $table->string('chariow_customer_email')->nullable()->after('chariow_customer_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('etablissements', function (Blueprint $table) {
            $table->dropColumn(['chariow_customer_id', 'chariow_customer_email']);
        });

        Schema::dropIfExists('chariow_webhook_events');
        Schema::dropIfExists('chariow_checkouts');
        Schema::dropIfExists('chariow_produits');
    }
};
