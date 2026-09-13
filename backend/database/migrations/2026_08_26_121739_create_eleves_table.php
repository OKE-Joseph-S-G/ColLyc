<?php

use App\Enums\Sexe;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('eleves', function (Blueprint $table) {
            $table->id();
            $table->string('matricule', 30)->unique();
            $table->string('nom');
            $table->string('prenoms');
            $table->enum('sexe', array_column(Sexe::cases(), 'value'));
            $table->date('date_naissance');
            $table->string('lieu_naissance')->nullable();
            $table->string('nationalite', 50)->default('Béninoise');
            $table->string('adresse')->nullable();
            $table->string('photo_path')->nullable();
            $table->string('tuteur_nom')->nullable();
            $table->string('tuteur_telephone', 30)->nullable();
            $table->string('tuteur_email')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->softDeletes();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('eleves');
    }
};
