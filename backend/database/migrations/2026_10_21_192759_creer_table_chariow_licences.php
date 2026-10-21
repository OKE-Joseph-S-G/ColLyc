<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Licences Chariow issues à l'achat d'un abonnement ColLyc.
     *
     * Chariow émet la licence au moment de la vente, puis l'active, l'avertit
     * avant son échéance et la révoque si besoin : ces événements portent la clé
     * de licence, information que le Pulse de vente, lui, ne contient pas. Cette
     * table les rassemble pour que l'école sache sous quelle licence elle
     * fonctionne, et pour qu'une réémission de licence soit rapprochable.
     *
     * La clé est unique : c'est elle que l'acheteur présente, et deux lignes
     * portant la même clé signifieraient que la même licence a été comptée deux
     * fois.
     */
    public function up(): void
    {
        Schema::create('chariow_licences', function (Blueprint $table) {
            $table->id();

            // Identifiants Chariow : l'un ou l'autre suffit, on garde les deux
            // car certains événements ne portent que la clé.
            $table->string('chariow_license_id')->nullable()->unique();
            $table->string('chariow_license_key')->nullable()->unique();

            $table->string('chariow_customer_id')->nullable()->index();
            $table->string('chariow_product_id')->nullable()->index();

            $table->foreignId('etablissement_id')->nullable()->constrained('etablissements')->nullOnDelete();
            $table->foreignId('chariow_checkout_id')->nullable()->constrained('chariow_checkouts')->nullOnDelete();

            $table->string('statut', 20)->default('active');

            $table->unsignedInteger('activation_count')->default(0);
            $table->unsignedInteger('max_activations')->nullable();

            $table->timestamp('expire_le')->nullable();
            $table->timestamp('active_le')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('chariow_licences');
    }
};
