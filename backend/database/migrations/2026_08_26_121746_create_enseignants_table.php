<?php

use App\Enums\Sexe;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enseignants', function (Blueprint $table) {
            $table->id();
            $table->string('matricule', 30)->unique();
            $table->string('nom');
            $table->string('prenoms');
            $table->enum('sexe', array_column(Sexe::cases(), 'value'));
            $table->date('date_naissance')->nullable();
            $table->string('telephone', 30)->nullable();
            $table->string('email')->nullable();
            $table->string('diplome')->nullable();
            $table->foreignId('etablissement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::table('classes', function (Blueprint $table) {
            $table->foreign('professeur_principal_id')
                ->references('id')
                ->on('enseignants')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('classes', function (Blueprint $table) {
            $table->dropForeign(['professeur_principal_id']);
        });

        Schema::dropIfExists('enseignants');
    }
};
