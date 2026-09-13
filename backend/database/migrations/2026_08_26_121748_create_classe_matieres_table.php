<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('classe_matieres', function (Blueprint $table) {
            $table->id();
            $table->foreignId('classe_id')->constrained()->cascadeOnDelete();
            $table->foreignId('matiere_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('coefficient');
            $table->unsignedTinyInteger('nb_interros_prevus')->default(2);
            $table->unsignedTinyInteger('nb_devoirs_prevus')->default(2);
            $table->foreignId('enseignant_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->unique(['classe_id', 'matiere_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('classe_matieres');
    }
};
