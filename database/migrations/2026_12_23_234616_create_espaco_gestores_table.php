<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('espaco_gestores')) {
            return;
        }

        Schema::create('espaco_gestores', function (Blueprint $table): void {
            $table->foreignId('espaco_id')->constrained('espacos')->cascadeOnDelete();
            $table->foreignId('utilizador_id')->constrained('utilizadores')->cascadeOnDelete();
            $table->primary(['espaco_id', 'utilizador_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('espaco_gestores');
    }
};
