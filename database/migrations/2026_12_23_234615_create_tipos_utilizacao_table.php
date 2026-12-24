<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tipos_utilizacao')) {
            return;
        }

        Schema::create('tipos_utilizacao', function (Blueprint $table): void {
            $table->id();
            $table->string('codigo', 30)->unique();
            $table->string('nome', 100);
            $table->unsignedInteger('prioridade')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tipos_utilizacao');
    }
};
