<?php

use App\Enums\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', array_column(Role::cases(), 'value'))->after('password');
            $table->string('telephone', 30)->nullable()->after('role');
            $table->foreignId('etablissement_id')->nullable()->after('telephone')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['etablissement_id']);
            $table->dropColumn(['role', 'telephone', 'etablissement_id']);
        });
    }
};
