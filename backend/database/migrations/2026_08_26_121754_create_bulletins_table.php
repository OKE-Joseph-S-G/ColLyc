<?php

use App\Enums\Decision;
use App\Enums\Mention;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bulletins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inscription_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trimestre_id')->constrained()->restrictOnDelete();
            $table->decimal('total_coefficients', 6, 1)->default(0);
            $table->decimal('total_pondere', 7, 2)->default(0)->comment('Somme des moyennes pondérées');
            $table->decimal('moyenne_generale', 5, 2)->default(0);
            $table->unsignedSmallInteger('rang')->nullable();
            $table->unsignedSmallInteger('effectif_classe')->nullable();
            $table->enum('mention', array_column(Mention::cases(), 'value'))->nullable();
            $table->enum('decision', array_column(Decision::cases(), 'value'))->nullable();
            $table->text('appreciation_direction')->nullable();
            $table->timestamp('genere_le')->nullable();
            $table->timestamps();

            $table->unique(['inscription_id', 'trimestre_id']);
        });

        Schema::create('bulletin_matieres', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bulletin_id')->constrained()->cascadeOnDelete();
            $table->foreignId('matiere_id')->constrained()->restrictOnDelete();
            $table->decimal('total_interros', 6, 2)->default(0);
            $table->unsignedTinyInteger('nb_interros')->default(0);
            $table->decimal('moyenne_interros', 5, 2)->default(0);
            $table->decimal('total_devoirs', 6, 2)->default(0);
            $table->unsignedTinyInteger('nb_devoirs')->default(0);
            $table->decimal('moyenne_devoirs', 5, 2)->default(0);
            $table->decimal('moyenne_matiere', 5, 2)->default(0);
            $table->unsignedTinyInteger('coefficient');
            $table->decimal('moyenne_ponderee', 6, 2)->default(0);
            $table->unsignedSmallInteger('rang_matiere')->nullable();
            $table->string('appreciation')->nullable();
            $table->boolean('est_conduite')->default(false);
            $table->timestamps();

            $table->unique(['bulletin_id', 'matiere_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bulletin_matieres');
        Schema::dropIfExists('bulletins');
    }
};
