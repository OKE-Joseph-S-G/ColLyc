<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conduites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inscription_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trimestre_id')->constrained()->restrictOnDelete();
            $table->decimal('note', 5, 2)->comment('Note sur 20 attribuée par la direction');
            $table->text('observation')->nullable();
            $table->foreignId('saisie_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['inscription_id', 'trimestre_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conduites');
    }
};
