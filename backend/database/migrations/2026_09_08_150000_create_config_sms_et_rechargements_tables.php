<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('config_sms', function (Blueprint $table): void {
            $table->id();
            $table->string('driver', 20)->default('log');
            $table->string('sender', 30)->default('ColLyc');
            $table->string('onoff_token')->nullable();
            $table->string('routesms_token')->nullable();
            $table->string('smspartner_api_key')->nullable();
            $table->unsignedInteger('prix_unitaire_fcfa')->default(0);
            $table->unsignedInteger('solde_sms')->default(0);
            $table->string('passeur', 20)->default('simulation');
            $table->string('passeur_public')->nullable();
            $table->string('passeur_secret')->nullable();
            $table->timestamps();
        });

        Schema::create('sms_rechargements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reference', 40)->unique();
            $table->unsignedInteger('montant_fcfa');
            $table->unsignedInteger('prix_unitaire_fcfa')->default(0);
            $table->unsignedInteger('quantite_sms')->default(0);
            $table->string('passeur', 20)->default('simulation');
            $table->string('statut', 20)->default('en_attente');
            $table->text('pay_url')->nullable();
            $table->string('transaction_id', 100)->nullable();
            $table->timestamp('payee_le')->nullable();
            $table->timestamp('traitee_le')->nullable();
            $table->foreignId('traite_par_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_rechargements');
        Schema::dropIfExists('config_sms');
    }
};
