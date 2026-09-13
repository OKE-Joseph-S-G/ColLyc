<?php

use App\Enums\TypeEvaluation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('evaluations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('classe_matiere_id')->constrained('classe_matieres')->cascadeOnDelete();
            $table->foreignId('trimestre_id')->constrained()->restrictOnDelete();
            $table->foreignId('enseignant_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('type', array_column(TypeEvaluation::cases(), 'value'));
            $table->unsignedTinyInteger('numero')->comment('Numéro de l\'interro ou du devoir dans le trimestre');
            $table->date('date_evaluation')->nullable();
            $table->unsignedSmallInteger('duree_minutes')->nullable();
            $table->decimal('note_max', 5, 2)->default(20);
            $table->string('titre')->nullable();
            $table->timestamps();

            $table->unique(['classe_matiere_id', 'trimestre_id', 'type', 'numero']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('evaluations');
    }
};
