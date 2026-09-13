<?php

use App\Enums\Cycle;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('niveaux', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique()->comment('6eme, 5eme, 4eme, 3eme, 2nde, 1ere, term');
            $table->string('nom', 30)->comment('Ex: 6ème, Terminale');
            $table->enum('cycle', array_column(Cycle::cases(), 'value'));
            $table->unsignedTinyInteger('ordre')->comment('Ordre de progression dans la scolarité (1 à 7)');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('niveaux');
    }
};
