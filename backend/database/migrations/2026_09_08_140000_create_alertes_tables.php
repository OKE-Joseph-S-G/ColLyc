<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('config_alertes', function (Blueprint $table) {
            $table->id();
            $table->decimal('seuil_moyenne', 5, 2)->default(10);
            $table->decimal('seuil_conduite', 5, 2)->default(8);
            $table->unsignedSmallInteger('seuil_absences')->default(3);
            $table->boolean('notifier_absences')->default(true);
            $table->boolean('notifier_decrochage')->default(true);
            $table->string('canal', 10)->default('sms');
            $table->boolean('actif')->default(false);
            $table->timestamps();
        });

        Schema::create('alertes_envoyees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('eleve_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('canal', 10);
            $table->string('periode', 20);
            $table->foreignId('message_id')->nullable()->constrained('messages')->nullOnDelete();
            $table->string('detail', 500)->nullable();
            $table->string('destinataire', 60)->nullable();
            $table->timestamps();

            $table->unique(['eleve_id', 'type', 'periode']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alertes_envoyees');
        Schema::dropIfExists('config_alertes');
    }
};
