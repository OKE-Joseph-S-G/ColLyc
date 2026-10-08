<?php

use App\Enums\JourFerieCategorie;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jours_feries', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->string('libelle');
            $table->enum('categorie', array_column(JourFerieCategorie::cases(), 'value'))
                ->default(JourFerieCategorie::FeteNationale->value);
            $table->foreignId('annee_scolaire_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('chome')->default(true);
            $table->timestamps();

            $table->index('date');
            $table->index('annee_scolaire_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jours_feries');
    }
};
