<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('utilizadores', function (Blueprint $table): void {
            $table->string('morada')->nullable();
            $table->date('data_nascimento')->nullable();
            $table->string('profile_photo_path')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('utilizadores', function (Blueprint $table): void {
            $table->dropColumn(['morada', 'data_nascimento', 'profile_photo_path']);
        });
    }
};
