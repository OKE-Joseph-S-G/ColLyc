<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Identité visuelle de ColLyc sur les documents que la plateforme émet
     * elle-même (reçu d'abonnement). Ligne unique : c'est un réglage global,
     * pas une entité qu'on liste ou filtre.
     */
    public function up(): void
    {
        Schema::create('identites_plateforme', function (Blueprint $table) {
            $table->id();
            $table->string('cachet_path')->nullable();
            $table->string('signature_path')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('identites_plateforme');
    }
};
