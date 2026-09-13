<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evaluation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('inscription_id')->constrained()->cascadeOnDelete();
            $table->decimal('valeur', 5, 2)->nullable()->comment('Note sur 20 — null si absent');
            $table->boolean('absent')->default(false);
            $table->timestamps();

            $table->unique(['evaluation_id', 'inscription_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notes');
    }
};
