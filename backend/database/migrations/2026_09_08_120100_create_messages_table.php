<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->string('canal', 10)->default('email');
            $table->string('sujet', 255);
            $table->text('contenu');
            $table->string('statut', 15)->default('envoye');
            $table->unsignedInteger('destinataires_count')->default(0);
            $table->json('destinataires');
            $table->foreignId('emetteur_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};
